<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use App\Services\Purchases\CouponService;
use App\Services\Purchases\PurchaseNotifier;
use App\Services\Purchases\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BatchController extends Controller
{
    /** Public payment gateway config for Student App & Web clients (never exposes secrets). */
    public function paymentConfig(RazorpayClient $razorpay): JsonResponse
    {
        return response()->json([
            'data' => $razorpay->publicConfig(),
        ]);
    }
    /**
     * Get batch store display settings and custom categories.
     */
    public function config(): JsonResponse
    {
        $showCategories = \App\Models\Setting::get('batch_page_show_categories', '1') !== '0';
        $savedCats = \App\Models\Setting::get('batch_custom_categories');
        $categories = $savedCats ? json_decode($savedCats, true) : null;
        if (! is_array($categories) || empty($categories)) {
            $categories = ['All Batches', 'IMU-CET', 'DNS Sponsorship', 'G.P. Rating', 'B.Tech Marine'];
        }

        return response()->json([
            'data' => [
                'show_categories' => $showCategories,
                'categories' => $categories,
            ],
        ]);
    }

    /**
     * List all live batches for student LMS.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        $query = Batch::where('is_live', true)
            ->with(['courses:id,title,slug,thumbnail_path', 'tests:id,title,duration_minutes'])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'desc');

        if ($targetExam = $request->query('target_exam')) {
            $cleanExam = trim((string) $targetExam);
            if (! in_array(strtolower($cleanExam), ['all', 'all batches', ''], true)) {
                $query->whereRaw('LOWER(target_exam) = ?', [strtolower($cleanExam)]);
            }
        }

        $batches = $query->get()->map(function (Batch $batch) use ($user) {
            return $this->formatBatch($batch, $user);
        });

        return response()->json(['data' => $batches]);
    }

    /**
     * Show a single batch by slug.
     */
    public function show(string $slug, Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        $batch = Batch::where('is_live', true)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug);
                if (is_numeric($slug)) {
                    $q->orWhere('id', (int) $slug);
                }
            })
            ->with(['courses:id,title,slug,thumbnail_path', 'tests:id,title,duration_minutes'])
            ->firstOrFail();

        return response()->json(['data' => $this->formatBatch($batch, $user)]);
    }

    /**
     * Create an in-app Razorpay order for purchasing a live batch directly from LMS Student App.
     */
    public function createRazorpayOrder(
        string $slug,
        Request $request,
        RazorpayClient $razorpay,
        CouponService $coupons,
        EnrollmentService $enrollments,
        PurchaseNotifier $notifier
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 401, 'Please sign in first.');

        $batch = Batch::where('is_live', true)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug);
                if (is_numeric($slug)) {
                    $q->orWhere('id', (int) $slug);
                }
            })
            ->with('courses')
            ->firstOrFail();

        if ($batch->isEnrolledByUser($user)) {
            return response()->json([
                'data' => [
                    'already_enrolled' => true,
                    'redirect' => '/my-courses',
                    'message' => 'You already own this batch!',
                ],
            ]);
        }

        $price = (float) $batch->price;
        $couponCode = strtoupper(trim((string) $request->input('coupon', '')));
        $discount = 0.0;

        if ($couponCode !== '') {
            $productRef = $batch->wp_product_id ?: $batch->slug;
            $quote = $coupons->quote($productRef, $price, $couponCode, $user->email);
            abort_if(empty($quote['valid']), 422, (string) ($quote['message'] ?? 'Invalid coupon code.'));
            $couponCode = (string) $quote['code'];
            $discount = (float) $quote['discount'];
            $price = (float) $quote['final'];
        }

        if ($price <= 0) {
            $this->grantBatchAccess($user, $batch, 'free_inapp_'.time(), null, 0.0, $couponCode ?: null, $discount ?: null, $enrollments, $notifier, $coupons);

            return response()->json([
                'data' => [
                    'enrolled' => true,
                    'free' => true,
                    'redirect' => '/my-courses',
                    'message' => 'Batch unlocked!',
                ],
            ]);
        }

        abort_unless($razorpay->enabled() && $razorpay->inAppEnabled(), 503, 'In-app Razorpay checkout is currently disabled by Admin.');
        abort_unless($razorpay->configured(), 503, 'Razorpay API keys are not configured yet.');

        $amountPaise = (int) round($price * 100);
        $receipt = 'batch_'.$batch->id.'_u_'.$user->id.'_'.time();
        $res = $razorpay->createOrder($amountPaise, $receipt, [
            'source' => 'lms_inapp',
            'batch_id' => (string) $batch->id,
            'batch_slug' => $batch->slug,
            'user_id' => (string) $user->id,
            'email' => (string) ($user->email ?? ''),
            'coupon' => $couponCode,
        ]);

        abort_unless($res['ok'] && ! empty($res['data']['id']), 502, (string) ($res['error'] ?: 'Could not create Razorpay order.'));
        $orderId = (string) $res['data']['id'];

        Cache::put("rzp_inapp_order_{$orderId}", [
            'user_id' => $user->id,
            'batch_id' => $batch->id,
            'batch_slug' => $batch->slug,
            'amount' => $price,
            'amount_paise' => $amountPaise,
            'coupon_code' => $couponCode ?: null,
            'discount' => $discount ?: null,
        ], now()->addHours(6));

        return response()->json([
            'data' => [
                'order_id' => $orderId,
                'amount' => $amountPaise,
                'final_price' => $price,
                'discount' => $discount,
                'coupon_code' => $couponCode,
                'currency' => 'INR',
                'key' => $razorpay->keyId(),
                'mode' => $razorpay->rawMode(),
                'batch_title' => $batch->title,
                'prefill' => [
                    'name' => $user->name ?? '',
                    'email' => $user->email ?? '',
                    'contact' => $user->phone ?? '',
                ],
            ],
        ]);
    }

    /**
     * Verify Razorpay in-app payment signature & enroll student into the batch + linked courses.
     */
    public function verifyRazorpayOrder(
        string $slug,
        Request $request,
        RazorpayClient $razorpay,
        CouponService $coupons,
        EnrollmentService $enrollments,
        PurchaseNotifier $notifier
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user, 401, 'Please sign in first.');

        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:120'],
            'razorpay_payment_id' => ['required', 'string', 'max:120'],
            'razorpay_signature' => ['required', 'string', 'max:256'],
        ]);

        $batch = Batch::where('is_live', true)
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug);
                if (is_numeric($slug)) {
                    $q->orWhere('id', (int) $slug);
                }
            })
            ->with('courses')
            ->firstOrFail();

        abort_unless(
            $razorpay->verifyPaymentSignature($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']),
            422,
            'Payment signature verification failed. Please contact support if amount was deducted.'
        );

        $orderMeta = Cache::get('rzp_inapp_order_'.$data['razorpay_order_id']);
        if ($orderMeta) {
            abort_unless((int) $orderMeta['user_id'] === (int) $user->id && (int) $orderMeta['batch_id'] === (int) $batch->id, 403, 'Order does not match this user or batch.');
        }

        $amount = isset($orderMeta['amount']) ? (float) $orderMeta['amount'] : (float) $batch->price;
        $couponCode = $orderMeta['coupon_code'] ?? null;
        $discount = isset($orderMeta['discount']) ? (float) $orderMeta['discount'] : null;

        $this->grantBatchAccess(
            $user,
            $batch,
            $data['razorpay_order_id'],
            $data['razorpay_payment_id'],
            $amount,
            $couponCode,
            $discount,
            $enrollments,
            $notifier,
            $coupons
        );

        Cache::forget('rzp_inapp_order_'.$data['razorpay_order_id']);

        return response()->json([
            'data' => [
                'enrolled' => true,
                'redirect' => '/my-courses',
                'message' => 'Payment verified! Your batch is now active.',
            ],
        ]);
    }

    private function grantBatchAccess(
        User $user,
        Batch $batch,
        string $orderId,
        ?string $paymentId,
        float $amount,
        ?string $couponCode,
        ?float $discount,
        EnrollmentService $enrollments,
        PurchaseNotifier $notifier,
        CouponService $coupons
    ): void {
        $batch->users()->syncWithoutDetaching([
            $user->id => [
                'enrolled_at' => now(),
                'expires_at' => $batch->ends_at,
            ],
        ]);

        $purchaseType = $amount <= 0 ? 'free' : 'paid';
        $givenIds = [];
        foreach ($batch->courses as $course) {
            if ($enrollments->assign(
                student: $user,
                course: $course,
                by: null,
                purchaseDate: now(),
                purchaseType: $purchaseType,
                orderId: $orderId,
                paymentId: $paymentId,
                amount: $amount,
                explicitExpiresAt: $batch->ends_at,
                couponCode: $couponCode,
                discountAmount: $discount,
                sendCourseEmail: false,
            )) {
                $givenIds[] = $course->id;
            }
        }

        if ($givenIds) {
            $coupons->markUsed($couponCode);
            $notifier->send(
                $user,
                Enrollment::where('user_id', $user->id)->whereIn('course_id', $givenIds)->with('course')->get()
            );
        }

        ActivityLog::record(
            event: 'batch.inapp_purchased',
            description: "Student {$user->name} purchased batch '{$batch->title}' in-app via Razorpay ({$orderId}).",
            subject: $batch,
            properties: ['order_id' => $orderId, 'payment_id' => $paymentId, 'amount' => $amount],
            student: $user
        );
    }

    /**
     * Helper to format batch data consistently.
     */
    protected function formatBatch(Batch $batch, $user): array
    {
        $isEnrolled = $batch->isEnrolledByUser($user);

        return [
            'id' => $batch->id,
            'title' => $batch->title,
            'slug' => $batch->slug,
            'batchCode' => $batch->batch_code,
            'targetExam' => $batch->target_exam,
            'imageUrl' => $batch->image_url,
            'description' => $batch->description,
            'highlights' => $batch->highlights ?: [],
            'mrpPrice' => (float) $batch->mrp_price,
            'price' => (float) $batch->price,
            'discountPercent' => $batch->effective_discount,
            'startsAt' => $batch->starts_at?->format('Y-m-d'),
            'validityText' => $batch->validity_text ?: 'Validity: Till Exam',
            'endsAt' => $batch->ends_at?->format('Y-m-d'),
            'purchaseUrl' => $batch->purchase_url ?: 'https://mymerchantnavy.com/pass/',
            'wpProductId' => $batch->wp_product_id,
            'footerTag' => $batch->footer_tag ?: 'Free Test Series & Question Bank Included',
            'isLive' => $batch->is_live,
            'status' => $batch->status,
            'isEnrolled' => $isEnrolled,
            'courses' => $batch->courses->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->title,
                'slug' => $c->slug,
            ]),
            'tests' => $batch->tests->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'durationMinutes' => $t->duration_minutes,
            ]),
        ];
    }
}

