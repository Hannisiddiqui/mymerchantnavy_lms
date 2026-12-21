<?php

namespace App\Services\WordPress;

use App\Mail\PurchaseMail;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\OtpCode;
use App\Models\Setting;
use App\Models\StudentFunnel;
use App\Models\User;
use App\Services\Otp\OtpService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Coordinates mobile-first OTP verification, returning-student lookup & resume state,
 * payment drop-off tracking, WP <-> LMS unified student management, and recovery reminders.
 */
class WordPressFunnelService
{
    public function __construct(
        private OtpService $otp,
        private WordPressLink $link,
    ) {}

    public static function normalizePhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
    }

    public function findUserByPhone(string $cleanPhone): ?User
    {
        return User::where('phone', $cleanPhone)
            ->orWhere('phone', '+91' . $cleanPhone)
            ->orWhere('phone', '91' . $cleanPhone)
            ->first();
    }

    public function findOrCreateUserByPhone(string $cleanPhone, ?int $wpUserId = null): array
    {
        $user = $this->findUserByPhone($cleanPhone);
        $created = false;

        if (! $user) {
            $user = User::create([
                'phone' => $cleanPhone,
                'name' => 'Student ' . substr($cleanPhone, -4),
                'nickname' => 'Student ' . substr($cleanPhone, -4),
                'wordpress_user_id' => $wpUserId,
                'phone_verified_at' => now(),
            ]);
            $created = true;
        } else {
            $dirty = false;
            if (! $user->phone_verified_at) {
                $user->phone_verified_at = now();
                $dirty = true;
            }
            if ($wpUserId && ! $user->wordpress_user_id) {
                $user->wordpress_user_id = $wpUserId;
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
        }

        return [$user, $created];
    }

    /**
     * Dispatches a 6-digit phone OTP via configured LMS SMS gateway.
     * In Draft/Beta mode or when provider is free_instant/log, optionally exposes test code ONLY to signed WP server.
     */
    public function sendOtp(string $cleanPhone, bool $allowBetaCode = false): array
    {
        $provider = (string) Setting::get('otp_sms_provider', config('otp.driver', 'log'));
        $isPaidGateway = in_array($provider, ['whatsapp', 'fast2sms', 'msg91', 'twofactor', 'twilio'], true);

        if (! $isPaidGateway && $provider === 'log') {
            $wait = (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30));
            $ttl = (int) Setting::get('otp_ttl_minutes', config('otp.ttl_minutes', 10));
            $latest = OtpCode::where('phone', $cleanPhone)->latest('id')->first();
            if ($latest && $latest->created_at->gt(now()->subSeconds($wait))) {
                throw ValidationException::withMessages(['phone' => "Please wait {$wait} seconds before requesting a new code."]);
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            OtpCode::where('phone', $cleanPhone)->whereNull('used_at')->delete();
            OtpCode::create([
                'phone' => $cleanPhone,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes($ttl),
            ]);

            if ($allowBetaCode) {
                Cache::put("free_instant_otp_{$cleanPhone}", $code, now()->addMinutes($ttl));
            }
            Log::info("[WP-HUB OTP] Mobile: {$cleanPhone} | Code: {$code} (log/beta fallback)");
        } else {
            $this->otp->send($cleanPhone, 'phone');
        }

        $betaCode = null;
        if ($allowBetaCode && ! $isPaidGateway) {
            $betaCode = Cache::get("free_instant_otp_{$cleanPhone}");
        }

        return [
            'sent' => true,
            'provider' => $provider,
            'is_live_sms' => $isPaidGateway,
            'beta_code' => $betaCode,
            'ttl_minutes' => (int) Setting::get('otp_ttl_minutes', config('otp.ttl_minutes', 10)),
            'cooldown_seconds' => (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30)),
        ];
    }

    /**
     * Verifies OTP, creates/finds LMS Student, inspects returning details & left-at-payment resume status.
     */
    public function verifyOtpAndInspect(string $cleanPhone, string $code, array $context = []): array
    {
        $this->otp->verify($cleanPhone, $code, 'phone');

        [$user, $created] = $this->findOrCreateUserByPhone(
            $cleanPhone,
            isset($context['wp_user_id']) ? (int) $context['wp_user_id'] : null
        );
        abort_unless($user->is_active, 403, 'Your student account is disabled. Please contact support.');

        $courseSlug = trim((string) ($context['course_slug'] ?? ($context['page_slug'] ?? 'general')));
        $productId = trim((string) ($context['product_id'] ?? ''));

        $latestProfileFunnel = StudentFunnel::where('phone', $cleanPhone)
            ->where(function ($q) {
                $q->whereNotNull('name')->orWhereNotNull('city')->orWhereNotNull('age');
            })
            ->latest('id')
            ->first();

        $savedName = $this->isPlaceholderName($user->name, $cleanPhone)
            ? ($latestProfileFunnel?->name ?: null)
            : $user->name;
        $savedCity = $user->city ?: ($latestProfileFunnel?->city ?: null);
        $savedAge = $user->age ?: ($latestProfileFunnel?->age ?: null);
        $savedEmail = $user->email ?: ($latestProfileFunnel?->email ?: null);

        // Hydrate empty columns on User from previous funnel if found
        $dirty = false;
        if (blank($user->city) && filled($savedCity)) {
            $user->city = $savedCity;
            $dirty = true;
        }
        if (! $user->age && $savedAge) {
            $user->age = (int) $savedAge;
            $dirty = true;
        }
        if ($this->isPlaceholderName($user->name, $cleanPhone) && filled($savedName)) {
            $user->name = $savedName;
            $user->nickname = explode(' ', trim($savedName))[0];
            $dirty = true;
        }
        if ($dirty) {
            $user->save();
        }

        $alreadyPaid = $this->hasActiveCourseAccess($user, $productId, $courseSlug);

        $funnel = StudentFunnel::where('phone', $cleanPhone)
            ->where('course_slug', $courseSlug)
            ->latest('id')
            ->first();

        if (! $funnel) {
            $funnel = new StudentFunnel([
                'phone' => $cleanPhone,
                'course_slug' => $courseSlug,
                'stage' => 'otp_verified',
            ]);
        }

        $funnel->fill([
            'user_id' => $user->id,
            'name' => $funnel->name ?: $savedName,
            'city' => $funnel->city ?: $savedCity,
            'age' => $funnel->age ?: $savedAge,
            'email' => $funnel->email ?: $savedEmail,
            'page_id' => $context['page_id'] ?? $funnel->page_id,
            'page_slug' => $context['page_slug'] ?? $funnel->page_slug,
            'page_title' => $context['page_title'] ?? $funnel->page_title,
            'course_title' => $context['course_title'] ?? $funnel->course_title,
            'product_id' => $productId ?: $funnel->product_id,
            'payment_url' => $context['payment_url'] ?? $funnel->payment_url,
            'amount' => isset($context['amount']) ? (float) $context['amount'] : $funnel->amount,
            'otp_verified_at' => $funnel->otp_verified_at ?: now(),
        ]);

        $requireEmail = (bool) ($context['require_email'] ?? false);
        $hasCompleteDetails = filled($savedName)
            && filled($savedCity)
            && (int) $savedAge >= 14
            && (! $requireEmail || filled($savedEmail));

        $leftAtSameCoursePayment = ! $alreadyPaid
            && ($funnel->left_at_payment || in_array($funnel->stage, ['payment_initiated', 'payment_abandoned'], true))
            && $funnel->paid_at === null;

        if ($alreadyPaid && $funnel->stage !== 'paid') {
            $funnel->stage = 'paid';
            $funnel->left_at_payment = false;
            $funnel->paid_at = $funnel->paid_at ?: now();
        } elseif (! $funnel->exists) {
            $funnel->stage = $hasCompleteDetails ? 'details_filled' : 'otp_verified';
            if ($hasCompleteDetails) {
                $funnel->details_filled_at = now();
            }
        }
        $funnel->save();

        $resumeStep = $alreadyPaid
            ? 'already_paid'
            : ($hasCompleteDetails ? 'payment' : 'details');

        ActivityLog::record(
            event: 'wp.otp_verified',
            description: "WordPress mobile OTP verified for {$cleanPhone} on {$courseSlug}.",
            subject: $user,
            properties: ['course_slug' => $courseSlug, 'created' => $created, 'resume_step' => $resumeStep],
            student: $user
        );

        $ssoUrl = $this->buildSsoUrl($user);

        return [
            'student' => [
                'id' => $user->id,
                'created' => $created,
                'phone' => $cleanPhone,
                'name' => $savedName,
                'city' => $savedCity,
                'age' => $savedAge,
                'email' => $savedEmail,
                'target_exam' => $user->getRawOriginal('target_exam') ?: $user->target_exam,
            ],
            'funnel' => [
                'id' => $funnel->id,
                'stage' => $funnel->stage,
                'stage_label' => $funnel->stageLabel(),
                'already_paid' => $alreadyPaid,
                'left_at_payment' => $leftAtSameCoursePayment,
                'has_complete_details' => $hasCompleteDetails,
                'skip_details' => $hasCompleteDetails && ! $alreadyPaid,
                'resume_step' => $resumeStep,
                'lms_sso_url' => $ssoUrl,
            ],
        ];
    }

    /**
     * Records details_filled, payment_initiated, payment_abandoned, or paid across User & StudentFunnel.
     */
    public function recordStage(string $cleanPhone, array $data): array
    {
        [$user] = $this->findOrCreateUserByPhone(
            $cleanPhone,
            isset($data['wp_user_id']) ? (int) $data['wp_user_id'] : null
        );

        $email = isset($data['email']) && filled($data['email']) ? mb_strtolower(trim((string) $data['email'])) : null;
        if ($email) {
            $existingByEmail = User::whereRaw('lower(email) = ?', [$email])->first();
            if ($existingByEmail && $existingByEmail->id !== $user->id) {
                $otherPhone = self::normalizePhone($existingByEmail->phone);
                if ($otherPhone && $otherPhone !== $cleanPhone) {
                    throw ValidationException::withMessages([
                        'email' => 'This email address is already linked to another mobile number.',
                    ]);
                }
                // Merge clean newly-created phone-only shell into the pre-existing email-only student account
                if ($user->enrollments()->count() === 0 && $user->attempts()->count() === 0 && blank($user->email)) {
                    $oldShell = $user;
                    $existingByEmail->phone = $cleanPhone;
                    $existingByEmail->phone_verified_at = $existingByEmail->phone_verified_at ?: now();
                    $user = $existingByEmail;
                    StudentFunnel::where('user_id', $oldShell->id)->update(['user_id' => $user->id]);
                    // First free the number. Quietly: this is tidying up, not a "delete this student everywhere" request.
                    $oldShell->deleteQuietly();
                    $user->save();
                }
            } elseif (blank($user->email)) {
                $user->email = $email;
            }
        }

        if (filled($data['name'] ?? null)) {
            $cleanName = mb_substr(trim((string) $data['name']), 0, 120);
            $user->name = $cleanName;
            $user->nickname = explode(' ', $cleanName)[0];
        }
        if (filled($data['city'] ?? null)) {
            $user->city = mb_substr(trim((string) $data['city']), 0, 120);
        }
        if (! empty($data['age'])) {
            $user->age = max(14, min(60, (int) $data['age']));
        }
        if (blank($user->getRawOriginal('target_exam')) && filled($data['course_title'] ?? null)) {
            $inferred = WordPressLink::inferTargetExam((string) $data['course_title']);
            if ($inferred) {
                $user->target_exam = $inferred;
            }
        }
        if (! $user->profile_completed_at && filled($user->name) && ! $this->isPlaceholderName($user->name, $cleanPhone)) {
            $user->profile_completed_at = now();
        }
        $user->save();

        $courseSlug = trim((string) ($data['course_slug'] ?? ($data['page_slug'] ?? 'general')));
        $funnel = StudentFunnel::where('phone', $cleanPhone)
            ->where('course_slug', $courseSlug)
            ->latest('id')
            ->first() ?? new StudentFunnel([
                'phone' => $cleanPhone,
                'course_slug' => $courseSlug,
            ]);

        $funnel->fill([
            'user_id' => $user->id,
            'email' => $user->email ?: ($email ?: $funnel->email),
            'name' => $this->isPlaceholderName($user->name, $cleanPhone) ? $funnel->name : $user->name,
            'city' => $user->city ?: $funnel->city,
            'age' => $user->age ?: $funnel->age,
            'page_id' => $data['page_id'] ?? $funnel->page_id,
            'page_slug' => $data['page_slug'] ?? $funnel->page_slug,
            'page_title' => $data['page_title'] ?? $funnel->page_title,
            'course_title' => $data['course_title'] ?? $funnel->course_title,
            'product_id' => $data['product_id'] ?? $funnel->product_id,
            'payment_url' => $data['payment_url'] ?? $funnel->payment_url,
            'rzp_order_id' => $data['rzp_order_id'] ?? $funnel->rzp_order_id,
            'rzp_payment_id' => $data['rzp_payment_id'] ?? $funnel->rzp_payment_id,
            'amount' => isset($data['amount']) ? (float) $data['amount'] : $funnel->amount,
        ]);

        $stage = (string) $data['stage'];
        if ($funnel->stage !== 'paid' || $stage === 'paid') {
            $funnel->stage = $stage;
        }

        if ($stage === 'details_filled') {
            $funnel->details_filled_at = $funnel->details_filled_at ?: now();
        } elseif ($stage === 'payment_initiated') {
            $funnel->details_filled_at = $funnel->details_filled_at ?: now();
            $funnel->payment_initiated_at = now();
            $funnel->left_at_payment = true;
            $funnel->left_at = now();
        } elseif ($stage === 'payment_abandoned') {
            $funnel->left_at_payment = true;
            $funnel->left_at = now();
        } elseif ($stage === 'paid') {
            $funnel->left_at_payment = false;
            $funnel->paid_at = now();
            $funnel->left_at = null;
        }
        $funnel->save();

        // Enroll into mapped course automatically if paid & product exists
        $enrolledCourses = [];
        if ($stage === 'paid' && filled($funnel->product_id) && $this->link->coursesFor($funnel->product_id)) {
            $enrolledCourses = $this->link->enroll(
                student: $user,
                productId: $funnel->product_id,
                orderId: $funnel->rzp_order_id,
                paymentId: $funnel->rzp_payment_id,
                amount: $funnel->amount ? (float) $funnel->amount : null,
                purchaseDate: now(),
            );
        }

        $ssoUrl = $this->buildSsoUrl($user);

        return [
            'student_id' => $user->id,
            'funnel_id' => $funnel->id,
            'stage' => $funnel->stage,
            'stage_label' => $funnel->stageLabel(),
            'left_at_payment' => (bool) $funnel->left_at_payment,
            'enrolled_courses' => $enrolledCourses,
            'lms_sso_url' => $ssoUrl,
        ];
    }

    /** Returns combined LMS + Funnel dashboard data for WordPress Admin Hub. */
    public function hubStudents(array $filters = []): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $filter = (string) ($filters['filter'] ?? 'all');
        $limit = max(10, min(100, (int) ($filters['limit'] ?? 50)));

        $query = StudentFunnel::with(['user.enrollments.course'])->latest('updated_at');

        if ($filter === 'left_at_payment') {
            $query->leftAtPayment();
        } elseif ($filter === 'paid') {
            $query->where('stage', 'paid');
        } elseif ($filter === 'details_pending') {
            $query->whereIn('stage', ['otp_sent', 'otp_verified']);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('phone', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('course_title', 'like', $like);
            });
        }

        $funnels = $query->take($limit)->get()->map(function (StudentFunnel $f) {
            return [
                'funnel_id' => $f->id,
                'student_id' => $f->user_id,
                'phone' => $f->phone,
                'email' => $f->email ?: $f->user?->email,
                'name' => $f->name ?: $f->user?->name,
                'city' => $f->city ?: $f->user?->city,
                'age' => $f->age ?: $f->user?->age,
                'is_active' => $f->user?->is_active ?? true,
                'page_slug' => $f->page_slug,
                'course_slug' => $f->course_slug,
                'course_title' => $f->course_title,
                'product_id' => $f->product_id,
                'amount' => $f->amount,
                'stage' => $f->stage,
                'stage_label' => $f->stageLabel(),
                'left_at_payment' => (bool) $f->left_at_payment,
                'left_at' => $f->left_at?->toDateTimeString(),
                'paid_at' => $f->paid_at?->toDateTimeString(),
                'reminder_count' => $f->reminder_count,
                'last_reminded_at' => $f->last_reminded_at?->toDateTimeString(),
                'last_reminder_channel' => $f->last_reminder_channel,
                'enrolled_courses' => $f->user ? $f->user->enrollments->map(fn ($e) => $e->course?->title)->filter()->values()->all() : [],
                'updated_at' => $f->updated_at?->toDateTimeString(),
            ];
        })->all();

        $totalStudents = User::real()->count();
        $totalDropoffs = StudentFunnel::leftAtPayment()->count();
        $totalPaidFunnels = StudentFunnel::where('stage', 'paid')->count();

        return [
            'stats' => [
                'total_lms_students' => $totalStudents,
                'left_at_payment' => $totalDropoffs,
                'paid_funnels' => $totalPaidFunnels,
                'total_funnels' => StudentFunnel::count(),
                'sms_provider' => (string) Setting::get('otp_sms_provider', config('otp.driver', 'log')),
            ],
            'rows' => $funnels,
        ];
    }

    /** Updates an LMS student & funnel directly from WordPress Unified Hub admin. */
    public function updateFromHub(array $data): array
    {
        $user = null;
        if (! empty($data['student_id'])) {
            $user = User::find((int) $data['student_id']);
        } elseif (! empty($data['phone']) && ($clean = self::normalizePhone((string) $data['phone']))) {
            $user = $this->findUserByPhone($clean);
        }
        abort_unless($user, 404, 'LMS Student not found.');

        $updates = [];
        foreach (['name', 'city', 'age', 'email', 'is_active'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                if ($field === 'email') {
                    $newEmail = mb_strtolower(trim((string) $data['email']));
                    $conflict = User::whereRaw('lower(email) = ?', [$newEmail])->where('id', '!=', $user->id)->exists();
                    abort_if($conflict, 422, 'Email already belongs to another student.');
                    $updates['email'] = $newEmail;
                } else {
                    $updates[$field] = $data[$field];
                }
            }
        }
        if (filled($updates['name'] ?? null)) {
            $updates['nickname'] = explode(' ', trim((string) $updates['name']))[0];
        }
        if ($updates) {
            $user->update($updates);
        }

        if (! empty($data['funnel_id'])) {
            $funnel = StudentFunnel::find((int) $data['funnel_id']);
            if ($funnel) {
                $fUp = array_intersect_key($updates, array_flip(['name', 'city', 'age', 'email']));
                if (isset($data['stage'])) {
                    $fUp['stage'] = $data['stage'];
                    $fUp['left_at_payment'] = in_array($data['stage'], ['payment_initiated', 'payment_abandoned'], true);
                    if ($data['stage'] === 'paid') {
                        $fUp['paid_at'] = $funnel->paid_at ?: now();
                    }
                }
                if ($fUp) {
                    $funnel->update($fUp);
                }
            }
        }

        return ['updated' => true, 'student_id' => $user->id];
    }

    /** Sends Email and/or SMS recovery reminder to a dropped-off student. */
    public function sendReminder(array $data): array
    {
        $funnel = ! empty($data['funnel_id']) ? StudentFunnel::find((int) $data['funnel_id']) : null;
        $user = $funnel?->user ?: (! empty($data['student_id']) ? User::find((int) $data['student_id']) : null);

        $phone = $data['phone'] ?? ($funnel?->phone ?? $user?->phone);
        $email = $data['email'] ?? ($funnel?->email ?? $user?->email);
        $channel = (string) ($data['channel'] ?? 'both');
        $subject = (string) ($data['subject'] ?? 'You are one step away from your Course Pass!');
        $emailHtml = (string) ($data['email_html'] ?? '<p>Hi! You are just one step away from completing your enrollment.</p>');
        $smsText = (string) ($data['sms_text'] ?? 'Hi! You are one step away from activating your pass at My Merchant Navy.');

        $emailSent = false;
        $smsSent = false;
        $errors = [];

        if (in_array($channel, ['email', 'both'], true) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($email)->send(new PurchaseMail(
                    $subject,
                    $emailHtml,
                    'Complete Your Course Pass',
                    Setting::get('support_email') ?: null
                ));
                $emailSent = true;
            } catch (\Throwable $e) {
                $errors[] = 'Email failed: ' . $e->getMessage();
                Log::error('[wp-hub-reminder] Email failed: ' . $e->getMessage());
            }
        }

        if (in_array($channel, ['sms', 'both'], true) && ($cleanPhone = self::normalizePhone((string) $phone))) {
            $provider = (string) Setting::get('otp_sms_provider', config('otp.driver', 'log'));
            if (in_array($provider, ['whatsapp', 'twilio'], true)) {
                try {
                    $this->otp->resolveSender('phone')->send($cleanPhone, $smsText, null);
                    $smsSent = true;
                } catch (\Throwable $e) {
                    $errors[] = 'SMS failed: ' . $e->getMessage();
                    Log::error('[wp-hub-reminder] SMS failed: ' . $e->getMessage());
                }
            } elseif ($provider === 'fast2sms' && filled(Setting::get('otp_sms_api_key'))) {
                try {
                    $resp = \Illuminate\Support\Facades\Http::withHeaders([
                        'authorization' => (string) Setting::get('otp_sms_api_key'),
                    ])->post('https://www.fast2sms.com/dev/bulkV2', [
                        'message' => $smsText,
                        'route' => 'q',
                        'numbers' => $cleanPhone,
                    ]);
                    if ($resp->successful()) {
                        $smsSent = true;
                    } else {
                        $errors[] = 'Fast2SMS failed: ' . ($resp->json('message') ?? $resp->status());
                    }
                } catch (\Throwable $e) {
                    $errors[] = 'Fast2SMS failed: ' . $e->getMessage();
                }
            } else {
                Log::info("[WP-HUB REMINDER SMS DRY] Phone: {$cleanPhone} | Provider: {$provider} | Text: {$smsText}");
            }
        }

        if ($funnel && ($emailSent || $smsSent)) {
            $sentChannel = ($emailSent && $smsSent) ? 'both' : ($emailSent ? 'email' : 'sms');
            $funnel->increment('reminder_count');
            $funnel->update([
                'last_reminded_at' => now(),
                'last_reminder_channel' => $sentChannel,
            ]);
        }

        return [
            'email_sent' => $emailSent,
            'sms_sent' => $smsSent,
            'errors' => $errors,
        ];
    }

    private function buildSsoUrl(User $user): ?string
    {
        if (blank($user->email)) {
            return null;
        }
        $base = rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/');
        if ($base === '' || str_contains($base, 'localhost')) {
            $base = 'https://lms.mymerchantnavy.com';
        }
        $ssoToken = $this->link->makeToken($user->email, null, true, '/my-courses');

        return $base . '/sso#t=' . $ssoToken;
    }

    private function hasActiveCourseAccess(User $user, ?string $productId, string $courseSlug): bool
    {
        if (filled($productId)) {
            $courses = $this->link->coursesFor($productId);
            if ($courses) {
                $ids = array_map(fn (Course $c) => $c->id, $courses);
                return $user->activeEnrollments()->whereIn('course_id', $ids)->exists();
            }
        }

        // Match by inferred exam / slug keywords if wordpress_product_id isn't linked yet
        $activeCourses = $user->activeCourses()->get();
        foreach ($activeCourses as $course) {
            $slug = mb_strtolower((string) $course->slug);
            $cSlug = mb_strtolower($courseSlug);
            if ($slug === $cSlug || (str_contains($cSlug, 'gp') && str_contains($slug, 'gp')) || (str_contains($cSlug, 'dns') && str_contains($slug, 'dns'))) {
                return true;
            }
        }

        return false;
    }

    private function isPlaceholderName(?string $name, string $phone): bool
    {
        if (blank($name)) {
            return true;
        }
        $trim = trim((string) $name);
        return $trim === ('Student ' . substr($phone, -4)) || $trim === 'Candidate';
    }
}
