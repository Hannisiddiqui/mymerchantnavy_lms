<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\DeviceService;
use App\Services\Courses\EnrollmentService;
use App\Services\Otp\OtpService;
use App\Services\Purchases\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class FreeCatalogController extends Controller
{
    /**
     * Normalize any Indian mobile input to 10 digits.
     */
    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Saves the student as a lead (and sends it to the CRM) when the Lead model exists on this server.
     * A missing model or a CRM problem must never break the student's payment or enrolment, so it is only reported.
     */
    private function captureLead(array $data, ?int $userId = null): void
    {
        if (! class_exists(Lead::class) || ! method_exists(Lead::class, 'capture')) {
            return;
        }

        try {
            Lead::capture($data, $userId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The Rs 1 / free mock tests are an offer for NEW students: anyone who has ever been enrolled in a regular
     * course (bought, assigned, or expired) is an existing student and does not get the offer.
     */
    private function hasPurchasedACourse(?User $user): bool
    {
        return $user !== null && $user->enrollments()
            ->whereHas('course', fn ($q) => $q->where('is_free_catalog', false))
            ->exists();
    }

    private function isBetaOrLive(Request $request): bool
    {
        $isLive = Setting::get('page_visibility_free_mock_tests', '0') === '1';
        $isBeta = $request->boolean('beta') || $request->header('X-MMN-Beta') === '1';

        return $isLive || $isBeta;
    }

    private function formatCourse(Course $course, ?User $user): array
    {
        $tests = $course->tests->where('is_published', true)->values();
        $firstTest = $tests->first();
        $totalQuestions = $tests->sum(fn ($t) => (int) ($t->questions_count ?? 0));
        $totalDuration = $tests->sum(fn ($t) => (int) $t->duration_minutes);

        $isEnrolled = false;
        if ($user) {
            $isEnrolled = $user->enrollments()
                ->where('course_id', $course->id)
                ->active()
                ->exists();
        }

        return [
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'description' => $course->description,
            'catalogType' => $course->catalog_type ?: 'mock_test',
            'priceInr' => (float) $course->price_inr,
            'compareAtPriceInr' => $course->compare_at_price_inr !== null ? (float) $course->compare_at_price_inr : null,
            'isFree' => (float) $course->price_inr <= 0,
            'isFeaturedPromo' => (bool) $course->is_featured_promo,
            'thumbnailUrl' => $course->thumbnail_path ? asset('storage/' . ltrim($course->thumbnail_path, '/')) : null,
            'startsAt' => $course->starts_at?->toIso8601String(),
            'endsAt' => $course->ends_at?->toIso8601String(),
            'maxAttempts' => $course->max_attempts,
            'testsCount' => $tests->count(),
            'questionsCount' => $totalQuestions,
            'durationMinutes' => $totalDuration,
            'isEnrolled' => $isEnrolled,
            'firstTestId' => $firstTest?->id,
            'tests' => $tests->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'durationMinutes' => (int) $t->duration_minutes,
                'questionsCount' => (int) ($t->questions_count ?? 0),
                'maxAttempts' => $t->max_attempts,
                'startsAt' => $t->starts_at?->toIso8601String(),
                'endsAt' => $t->ends_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /**
     * GET /api/v1/free-catalog
     * Publicly lists published Free & Low-Cost/₹1 Mock Tests when Live or Beta (?beta=1).
     */
    public function index(Request $request): JsonResponse
    {
        $isLive = Setting::get('page_visibility_free_mock_tests', '0') === '1';
        $allowed = $this->isBetaOrLive($request);

        if (! $allowed) {
            return response()->json([
                'data' => [
                    'live' => false,
                    'beta' => false,
                    'items' => [],
                    'promoStrip' => null,
                ],
            ]);
        }

        $user = $request->user('sanctum');

        $courses = Course::freeCatalog()
            ->where('is_active', true)
            ->where('is_published', true)
            ->with(['tests' => fn ($q) => $q->where('is_published', true)->withCount('questions')->orderBy('folder_position')->orderBy('id')])
            ->orderByDesc('is_featured_promo')
            ->orderBy('price_inr')
            ->orderBy('id')
            ->get();

        // Existing students (they have a regular course) do not see the offer, unless they already own that mock test.
        if ($this->hasPurchasedACourse($user)) {
            $owned = $user->enrollments()->pluck('course_id')->all();
            $courses = $courses->filter(fn (Course $c) => in_array($c->id, $owned, true))->values();
        }

        $items = $courses->map(fn (Course $c) => $this->formatCourse($c, $user))->values();

        $featured = $courses->firstWhere('is_featured_promo', true)
            ?? $courses->first(fn (Course $c) => (float) $c->price_inr > 0 && (float) $c->price_inr <= 1)
            ?? $courses->first();

        $promoStrip = null;
        if ($featured) {
            $price = (float) $featured->price_inr;
            $priceText = $price <= 0 ? 'FREE' : '₹' . number_format($price, 0);
            $promoStrip = [
                'enabled' => true,
                'slug' => $featured->slug,
                'title' => $featured->title,
                'priceInr' => $price,
                'badge' => $price <= 0 ? 'FREE MOCK TEST' : "{$priceText} MOCK TEST",
                'headline' => Setting::get('free_promo_strip_text', "Attempt {$featured->title} for just {$priceText}"),
                'ctaLabel' => Setting::get('free_promo_strip_cta', $price <= 0 ? 'Attempt Free Now' : "Unlock for {$priceText}"),
            ];
        }

        return response()->json([
            'data' => [
                'live' => $isLive,
                'beta' => ! $isLive,
                'items' => $items,
                'promoStrip' => $promoStrip,
            ],
        ]);
    }

    /**
     * GET /api/v1/free-catalog/{slug}
     */
    public function show(string $slug, Request $request): JsonResponse
    {
        abort_unless($this->isBetaOrLive($request), 404, 'Free mock test catalog is currently in beta mode.');

        $course = Course::freeCatalog()
            ->where('is_active', true)
            ->where('is_published', true)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug);
                if (is_numeric($slug)) {
                    $q->orWhere('id', (int) $slug);
                }
            })
            ->with(['tests' => fn ($q) => $q->where('is_published', true)->withCount('questions')->orderBy('folder_position')->orderBy('id')])
            ->firstOrFail();

        $viewer = $request->user('sanctum');
        abort_if(
            $this->hasPurchasedACourse($viewer) && ! $viewer->enrollments()->where('course_id', $course->id)->exists(),
            404,
            'This offer is for new students only.'
        );

        return response()->json([
            'data' => $this->formatCourse($course, $viewer),
        ]);
    }

    /**
     * POST /api/v1/free-catalog/checkout/otp-send
     */
    public function sendCheckoutOtp(Request $request, OtpService $otp): JsonResponse
    {
        $rawPhone = (string) $request->input('phone', '');
        $phone = $this->normalizePhone($rawPhone);

        if (! preg_match('/^[6-9]\d{9}$/', $phone)) {
            return response()->json([
                'message' => 'Please enter a valid 10-digit Indian mobile number.',
                'errors' => ['phone' => ['Please enter a valid 10-digit Indian mobile number.']],
            ], 422);
        }

        $otp->send($phone, 'phone', true);

        $provider = Setting::get('otp_sms_provider', config('otp.driver', 'log'));
        $apiKey = Setting::get('otp_sms_api_key', '');
        $senderId = Setting::get('otp_sms_sender_id', '');
        $isWhatsAppReady = in_array($provider, ['whatsapp', 'msg91_whatsapp'], true) && filled($apiKey) && filled($senderId);

        $data = [
            'phone' => $phone,
            'channel' => $isWhatsAppReady ? 'whatsapp' : 'beta_instant',
            'beta' => ! $isWhatsAppReady,
        ];

        if (! $isWhatsAppReady) {
            $cachedCode = Cache::get("free_instant_otp_{$phone}");
            if ($cachedCode) {
                $data['free_code'] = $cachedCode;
            }
        }

        return response()->json([
            'data' => $data,
            'message' => $isWhatsAppReady ? 'OTP sent to your WhatsApp number.' : 'Beta OTP generated for verification.',
        ]);
    }

    /**
     * POST /api/v1/free-catalog/checkout/otp-verify
     * Verifies phone OTP and checks if student already exists (without duplicating accounts).
     */
    public function verifyCheckoutOtp(Request $request, OtpService $otp, DeviceService $devices): JsonResponse
    {
        $phone = $this->normalizePhone((string) $request->input('phone', ''));
        $code = trim((string) $request->input('code', ''));

        if (! preg_match('/^[6-9]\d{9}$/', $phone)) {
            return response()->json(['message' => 'Invalid mobile number.'], 422);
        }
        if (! preg_match('/^\d{4,8}$/', $code)) {
            return response()->json(['message' => 'Please enter a valid OTP code.'], 422);
        }

        $otp->verify($phone, $code, 'phone');

        $user = User::where('phone', $phone)->first();
        if ($user) {
            abort_unless($user->is_active, 403, 'Your account is disabled. Please contact support.');
            $token = $devices->login($user, (string) ($request->input('device_name') ?: 'Mock Test Checkout'));

            return response()->json([
                'data' => [
                    'verified' => true,
                    'existing_student' => true,
                    'needs_details' => blank($user->name) || blank($user->email),
                    'token' => $token,
                    'student' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'existing_enrollments' => $user->enrollments()->active()->count(),
                    ],
                ],
            ]);
        }

        $checkoutToken = Str::random(48);
        Cache::put("free_checkout_verified_{$checkoutToken}", $phone, now()->addMinutes(30));

        return response()->json([
            'data' => [
                'verified' => true,
                'existing_student' => false,
                'needs_details' => true,
                'checkout_token' => $checkoutToken,
                'phone' => $phone,
            ],
        ]);
    }

    /**
     * POST /api/v1/free-catalog/checkout/identify
     * Completes new student registration (or safely links details) after server-side OTP verification
     * and captures lead in DB + Odoo CRM as "LMS Free Mock Test".
     */
    public function identifyOrRegister(Request $request, DeviceService $devices): JsonResponse
    {
        $validated = $request->validate([
            'checkout_token' => ['nullable', 'string', 'max:100'],
            'course_slug' => ['nullable', 'string', 'max:150'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
        ]);

        $email = strtolower(trim($validated['email']));
        $name = trim($validated['name']);
        $user = $request->user('sanctum');
        $token = null;

        if ($user) {
            // Preserve existing identity; only fill missing name/email
            $updates = [];
            if (blank($user->name)) {
                $updates['name'] = $name;
            }
            if (blank($user->email) && ! User::where('email', $email)->where('id', '!=', $user->id)->exists()) {
                $updates['email'] = $email;
            }
            if ($updates) {
                $user->update($updates);
            }
        } else {
            $checkoutToken = (string) ($validated['checkout_token'] ?? '');
            $verifiedPhone = $checkoutToken ? Cache::get("free_checkout_verified_{$checkoutToken}") : null;
            abort_unless($verifiedPhone, 422, 'Phone OTP verification expired. Please verify your mobile number again.');

            // Double-check existing phone or email to prevent duplicate student accounts
            $userByPhone = User::where('phone', $verifiedPhone)->first();
            $userByEmail = User::where('email', $email)->first();

            if ($userByPhone) {
                $user = $userByPhone;
                $updates = [];
                if (blank($user->name)) {
                    $updates['name'] = $name;
                }
                if (blank($user->email) && ! $userByEmail) {
                    $updates['email'] = $email;
                }
                if ($updates) {
                    $user->update($updates);
                }
            } elseif ($userByEmail) {
                if (filled($userByEmail->phone) && $userByEmail->phone !== $verifiedPhone) {
                    return response()->json([
                        'message' => 'This email is already registered with a different mobile number. Please use another email or log in with that number.',
                        'errors' => ['email' => ['Email is already linked to another mobile number.']],
                    ], 422);
                }
                $user = $userByEmail;
                $user->update(array_filter([
                    'phone' => $verifiedPhone,
                    'name' => blank($user->name) ? $name : null,
                ]));
            } else {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $verifiedPhone,
                    'is_active' => true,
                ]);
            }

            Cache::forget("free_checkout_verified_{$checkoutToken}");
            $token = $devices->login($user, (string) ($request->input('device_name') ?: 'Mock Test Checkout'));
        }

        $course = null;
        if (! empty($validated['course_slug'])) {
            $course = Course::freeCatalog()->where('slug', $validated['course_slug'])->first();
        }

        $this->captureLead([
            'name' => $user->name ?: $name,
            'email' => $user->email ?: $email,
            'phone' => $user->phone ?? '',
            'course' => $course?->title ?? 'Free / ₹1 Mock Test',
            'source' => 'LMS Free Mock Test',
            'notes' => "LMS Free Mock Test - " . ($user->name ?: $name) . " - " . ($user->phone ?? '') . " | OTP Verified",
        ], $user->id);

        return response()->json([
            'data' => [
                'token' => $token,
                'student' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/free-catalog/{slug}/enroll-free
     */
    public function enrollFree(
        string $slug,
        Request $request,
        EnrollmentService $enrollments
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 401, 'Please verify your mobile number first.');

        $course = Course::freeCatalog()
            ->where('is_active', true)
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with(['tests' => fn ($q) => $q->where('is_published', true)->orderBy('folder_position')->orderBy('id')])
            ->firstOrFail();

        abort_if((float) $course->price_inr > 0, 422, 'This mock test requires payment via Razorpay.');

        $already = $user->enrollments()->where('course_id', $course->id)->active()->exists();
        abort_if(! $already && $this->hasPurchasedACourse($user), 403, 'This offer is for new students only.');
        if (! $already) {
            $enrollments->assign(
                student: $user,
                course: $course,
                by: null,
                purchaseDate: now(),
                purchaseType: 'free',
                orderId: 'free_mock_' . $course->id . '_u_' . $user->id,
                paymentId: null,
                amount: 0.0,
                sendCourseEmail: false,
            );
        }

        $this->captureLead([
            'name' => $user->name ?: ('Student ' . $user->phone),
            'email' => $user->email ?? '',
            'phone' => $user->phone ?? '',
            'course' => $course->title,
            'source' => 'LMS Free Mock Test',
            'notes' => "LMS Free Mock Test - {$user->name} - {$user->phone} | Free Enrolment (₹0)",
        ], $user->id);

        $firstTest = $course->tests->first();

        return response()->json([
            'data' => [
                'enrolled' => true,
                'already_enrolled' => $already,
                'first_test_id' => $firstTest?->id,
                'redirect' => $firstTest ? "/tests/{$firstTest->id}" : '/free-mock-tests',
                'message' => 'Free access unlocked! You can start your mock test now.',
            ],
        ]);
    }

    /**
     * POST /api/v1/free-catalog/{slug}/razorpay/order
     */
    public function createRazorpayOrder(
        string $slug,
        Request $request,
        RazorpayClient $razorpay,
        EnrollmentService $enrollments
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 401, 'Please verify your mobile number first.');

        $course = Course::freeCatalog()
            ->where('is_active', true)
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with(['tests' => fn ($q) => $q->where('is_published', true)->orderBy('folder_position')->orderBy('id')])
            ->firstOrFail();

        if ($user->enrollments()->where('course_id', $course->id)->active()->exists()) {
            $firstTest = $course->tests->first();

            return response()->json([
                'data' => [
                    'already_enrolled' => true,
                    'first_test_id' => $firstTest?->id,
                    'redirect' => $firstTest ? "/tests/{$firstTest->id}" : '/free-mock-tests',
                    'message' => 'You already own this mock test!',
                ],
            ]);
        }

        abort_if($this->hasPurchasedACourse($user), 403, 'This offer is for new students only.');

        $price = (float) $course->price_inr;
        if ($price <= 0) {
            return $this->enrollFree($slug, $request, $enrollments);
        }

        abort_unless($razorpay->configured(), 503, 'Razorpay API keys are not configured yet.');

        $amountPaise = (int) round($price * 100);
        $receipt = 'fm_' . $course->id . '_u_' . $user->id . '_' . time();

        $res = $razorpay->createOrder($amountPaise, $receipt, [
            'source' => 'lms_free_mock_test',
            'course_id' => (string) $course->id,
            'course_slug' => $course->slug,
            'user_id' => (string) $user->id,
            'phone' => (string) ($user->phone ?? ''),
            'email' => (string) ($user->email ?? ''),
        ]);

        abort_unless($res['ok'] && ! empty($res['data']['id']), 502, (string) ($res['error'] ?: 'Could not create Razorpay order.'));
        $orderId = (string) $res['data']['id'];

        Cache::put("rzp_free_catalog_order_{$orderId}", [
            'user_id' => $user->id,
            'course_id' => $course->id,
            'course_slug' => $course->slug,
            'amount' => $price,
            'amount_paise' => $amountPaise,
        ], now()->addHours(6));

        $this->captureLead([
            'name' => $user->name ?: ('Student ' . $user->phone),
            'email' => $user->email ?? '',
            'phone' => $user->phone ?? '',
            'course' => $course->title,
            'source' => 'LMS Free Mock Test',
            'notes' => "LMS Free Mock Test - {$user->name} - {$user->phone} | Checkout Initiated ₹{$price} (Order: {$orderId})",
        ], $user->id);

        return response()->json([
            'data' => [
                'order_id' => $orderId,
                'amount' => $amountPaise,
                'final_price' => $price,
                'currency' => 'INR',
                'key' => $razorpay->keyId(),
                'mode' => $razorpay->rawMode(),
                'course_title' => $course->title,
                'prefill' => [
                    'name' => $user->name ?? '',
                    'email' => $user->email ?? '',
                    'contact' => $user->phone ?? '',
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/free-catalog/{slug}/razorpay/verify
     */
    public function verifyRazorpayOrder(
        string $slug,
        Request $request,
        RazorpayClient $razorpay,
        EnrollmentService $enrollments
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 401, 'Please verify your mobile number first.');

        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:120'],
            'razorpay_payment_id' => ['required', 'string', 'max:120'],
            'razorpay_signature' => ['required', 'string', 'max:256'],
        ]);

        $course = Course::freeCatalog()
            ->where('is_active', true)
            ->where('slug', $slug)
            ->with(['tests' => fn ($q) => $q->where('is_published', true)->orderBy('folder_position')->orderBy('id')])
            ->firstOrFail();

        abort_unless(
            $razorpay->verifyPaymentSignature($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']),
            422,
            'Payment signature verification failed. Please contact support if amount was deducted.'
        );

        $orderMeta = Cache::get('rzp_free_catalog_order_' . $data['razorpay_order_id']);
        if ($orderMeta) {
            abort_unless((int) $orderMeta['user_id'] === (int) $user->id && (int) $orderMeta['course_id'] === (int) $course->id, 403, 'Order does not match this student or mock test.');
        }

        $amount = isset($orderMeta['amount']) ? (float) $orderMeta['amount'] : (float) $course->price_inr;

        $enrollments->assign(
            student: $user,
            course: $course,
            by: null,
            purchaseDate: now(),
            purchaseType: $amount <= 0 ? 'free' : 'paid',
            orderId: $data['razorpay_order_id'],
            paymentId: $data['razorpay_payment_id'],
            amount: $amount,
            sendCourseEmail: false,
        );

        ActivityLog::record(
            event: 'free_catalog.purchased',
            description: "Student {$user->name} purchased '{$course->title}' for ₹{$amount} ({$data['razorpay_order_id']}).",
            subject: $course,
            properties: ['order_id' => $data['razorpay_order_id'], 'payment_id' => $data['razorpay_payment_id'], 'amount' => $amount],
            student: $user
        );

        $this->captureLead([
            'name' => $user->name ?: ('Student ' . $user->phone),
            'email' => $user->email ?? '',
            'phone' => $user->phone ?? '',
            'course' => $course->title,
            'source' => 'LMS Free Mock Test',
            'notes' => "LMS Free Mock Test - {$user->name} - {$user->phone} | Paid ₹{$amount} | Order {$data['razorpay_order_id']} | Payment {$data['razorpay_payment_id']}",
        ], $user->id);

        Cache::forget('rzp_free_catalog_order_' . $data['razorpay_order_id']);

        $firstTest = $course->tests->first();

        return response()->json([
            'data' => [
                'enrolled' => true,
                'first_test_id' => $firstTest?->id,
                'redirect' => $firstTest ? "/tests/{$firstTest->id}" : '/free-mock-tests',
                'message' => 'Payment verified! Your mock test is unlocked.',
            ],
        ]);
    }
}
