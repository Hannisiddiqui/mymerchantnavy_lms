<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Auth\DeviceSessionService;
use App\Services\Auth\StudentTwoFactor;
use App\Services\Purchases\RazorpayClient;
use App\Services\WordPress\WordPressFunnelService;
use App\Services\WordPress\WordPressLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The link with the WordPress site (mymerchantnavy.com), see docs/WORDPRESS.md.
 * The two /integrations/wordpress/* calls are signed server-to-server messages; /auth/sso signs a student in.
 */
class WordPressController extends Controller
{
    public function __construct(private WordPressLink $link) {}

    /** GET|POST /integrations/wordpress/config: centralized Razorpay & OTP configuration for WordPress plugins. */
    public function syncConfig(RazorpayClient $razorpay): JsonResponse
    {
        return response()->json([
            'data' => [
                'razorpay' => $razorpay->wpSyncConfig(),
                'otp' => [
                    'verification_enabled' => filter_var(Setting::get('otp_verification_enabled', true), FILTER_VALIDATE_BOOLEAN),
                    'login_method' => (string) Setting::get('login_method', config('lms.login_method', 'phone')),
                    'registration_mode' => (string) Setting::get('registration_mode', 'phone_otp'),
                    'beta_otp_enabled' => filter_var(Setting::get('beta_otp_login_enabled', true), FILTER_VALIDATE_BOOLEAN),
                    'beta_otp_channel' => (string) Setting::get('beta_otp_channel', 'whatsapp'),
                    'provider' => (string) Setting::get('otp_sms_provider', config('otp.driver', 'log')),
                    'wp_forms_otp_enabled' => filter_var(Setting::get('wp_forms_otp_enabled', false), FILTER_VALIDATE_BOOLEAN),
                    'wp_otp_channel' => (string) Setting::get('wp_otp_channel', Setting::get('beta_otp_channel', 'whatsapp')),
                    'ttl_minutes' => (int) Setting::get('otp_ttl_minutes', config('otp.ttl_minutes', 10)),
                    'resend_seconds' => (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30)),
                    'whatsapp_otp_ready' => in_array(Setting::get('otp_sms_provider', 'log'), ['whatsapp', 'msg91_whatsapp'], true)
                        && filled(Setting::get('otp_sms_api_key', ''))
                        && filled(Setting::get('otp_sms_sender_id', '')),
                ],
                'synced_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** POST /integrations/wordpress/check: check if a student exists and if they already purchased this product. */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'product_id' => ['nullable', 'string', 'max:191'],
        ]);

        $res = $this->link->check(
            email: $data['email'],
            productId: $data['product_id'] ?? null,
            phone: $data['phone'] ?? null
        );

        return response()->json(['data' => $res]);
    }

    /** POST /integrations/wordpress/student: a student registered on WordPress (before paying). No course is given. */
    public function student(Request $request): JsonResponse
    {
        $data = $request->validate($this->studentRules());
        $user = $this->link->student($data['email'], $data['name'] ?? null, $data['phone'] ?? null, $data['wp_user_id'] ?? null, (bool) ($data['email_verified'] ?? false));

        return response()->json(['data' => ['id' => $user->id, 'created' => $user->wasRecentlyCreated]]);
    }

    /** POST /integrations/wordpress/enroll: a payment succeeded. Creates the student if needed and gives the course. Safe to repeat. */
    public function enroll(Request $request): JsonResponse
    {
        $data = $request->validate($this->studentRules() + [
            'product_id' => ['required', 'string', 'max:191'],
            'order_id' => ['nullable', 'string', 'max:191'],
            'payment_id' => ['nullable', 'string', 'max:191'],
            'amount' => ['nullable', 'numeric'],
            'purchase_date' => ['nullable', 'date'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        abort_if(! $this->link->coursesFor($data['product_id']), 422, "No course is linked to WordPress product {$data['product_id']}. Set it on the course in the admin panel.");
        $user = $this->link->student($data['email'], $data['name'] ?? null, $data['phone'] ?? null, $data['wp_user_id'] ?? null, (bool) ($data['email_verified'] ?? false));

        $newCourses = $this->link->enroll(
            student: $user,
            productId: $data['product_id'],
            orderId: $data['order_id'] ?? null,
            paymentId: $data['payment_id'] ?? null,
            amount: isset($data['amount']) ? (float) $data['amount'] : null,
            purchaseDate: isset($data['purchase_date']) ? new \DateTime($data['purchase_date']) : null,
            couponCode: $data['coupon_code'] ?? null,
            discountAmount: isset($data['discount_amount']) ? (float) $data['discount_amount'] : null
        );
        // every course this product gives (not only the new ones), so WordPress can send the student to it
        $courses = array_map(fn ($c) => ['id' => $c->id, 'title' => $c->title], $this->link->coursesFor($data['product_id']));

        return response()->json(['data' => ['id' => $user->id, 'newCourses' => $newCourses, 'courses' => $courses]]);
    }

    /** POST /integrations/wordpress/quote: the price after a coupon. WordPress sends the course price; the discount is decided here. */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:191'],
            'price' => ['required', 'numeric', 'min:0'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
        ]);

        return response()->json(['data' => $this->link->quote($data['product_id'], (float) $data['price'], $data['coupon'] ?? null, $data['email'] ?? null)]);
    }

    /** POST /auth/sso {token}: the "go to my course" link from WordPress. Same answer as the code login. */
    public function sso(Request $request, DeviceSessionService $devices, StudentTwoFactor $twoFactor): JsonResponse
    {
        abort_unless($this->link->enabled(), 503, 'The WordPress link is not set up.');
        $token = (string) $request->validate(['token' => ['required', 'string', 'max:1000']])['token'];
        $claims = $this->link->claimsFromToken($token);
        abort_unless($claims, 401, 'This sign-in link has expired. Please log in with your email.');

        $user = $this->link->student(
            email: $claims['email'],
            name: $claims['name'] ?? null,
            phone: $claims['phone'] ?? null,
            verified: $claims['verified']
        );
        abort_unless($user->is_active, 403, 'Your account is disabled. Please contact support.');
        // A link from a WordPress account whose email was NOT verified there (an old or other kind of registration) must
        // never open an account whose owner has proved the address; only the emailed code does that.
        abort_if($user->email_verified_at && ! $claims['verified'], 401, 'For your security, please log in with the code we email you.');

        // A student with two-step verification still has to type the code of their authenticator app.
        if (StudentTwoFactor::featureOn() && $twoFactor->enabledFor($user)) {
            return response()->json(['data' => [
                'requiresTwoFactor' => true,
                'challenge' => $twoFactor->startChallenge($user, (string) ($request->input('device_name') ?? 'Unknown device')),
                'redirect' => $claims['go'],
            ]]);
        }

        return response()->json(['data' => [
            'token' => $devices->login($user, $request->input('device_name') ?? 'Unknown device'),
            'needsProfile' => $user->needsProfile(),
            'redirect' => $claims['go'],
        ]]);
    }

    /** POST /integrations/wordpress/otp/send: dispatches mobile OTP via LMS SMS gateway (or beta fallback). */
    public function sendPhoneOtp(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'allow_beta_code' => ['nullable', 'boolean'],
        ]);

        $cleanPhone = WordPressFunnelService::normalizePhone($data['phone']);
        abort_unless($cleanPhone, 422, 'Please enter a valid 10-digit Indian mobile number.');

        return response()->json([
            'data' => $funnel->sendOtp($cleanPhone, (bool) ($data['allow_beta_code'] ?? false)),
        ]);
    }

    /** POST /integrations/wordpress/otp/verify: verifies mobile OTP, creates/links LMS student, returns returning-user resume state. */
    public function verifyPhoneOtp(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'min:4', 'max:10'],
            'wp_user_id' => ['nullable', 'integer'],
            'page_id' => ['nullable', 'integer'],
            'page_slug' => ['nullable', 'string', 'max:120'],
            'page_title' => ['nullable', 'string', 'max:191'],
            'course_slug' => ['nullable', 'string', 'max:120'],
            'course_title' => ['nullable', 'string', 'max:191'],
            'product_id' => ['nullable', 'string', 'max:120'],
            'payment_url' => ['nullable', 'string', 'max:500'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'require_email' => ['nullable', 'boolean'],
        ]);

        $cleanPhone = WordPressFunnelService::normalizePhone($data['phone']);
        abort_unless($cleanPhone, 422, 'Please enter a valid 10-digit Indian mobile number.');

        return response()->json([
            'data' => $funnel->verifyOtpAndInspect($cleanPhone, trim($data['code']), $data),
        ]);
    }

    /** POST /integrations/wordpress/funnel/stage: stores details (name, city, age, email) or payment drop-off/completion on LMS. */
    public function recordFunnelStage(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'stage' => ['required', 'string', 'in:details_filled,payment_initiated,payment_abandoned,paid'],
            'wp_user_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:14', 'max:60'],
            'email' => ['nullable', 'email:rfc', 'max:191', new \App\Rules\NotDisposableEmail()],
            'page_id' => ['nullable', 'integer'],
            'page_slug' => ['nullable', 'string', 'max:120'],
            'page_title' => ['nullable', 'string', 'max:191'],
            'course_slug' => ['nullable', 'string', 'max:120'],
            'course_title' => ['nullable', 'string', 'max:191'],
            'product_id' => ['nullable', 'string', 'max:120'],
            'payment_url' => ['nullable', 'string', 'max:500'],
            'rzp_order_id' => ['nullable', 'string', 'max:120'],
            'rzp_payment_id' => ['nullable', 'string', 'max:120'],
            'amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $cleanPhone = WordPressFunnelService::normalizePhone($data['phone']);
        abort_unless($cleanPhone, 422, 'Please enter a valid 10-digit Indian mobile number.');

        return response()->json([
            'data' => $funnel->recordStage($cleanPhone, $data),
        ]);
    }

    /** POST /integrations/wordpress/hub/students: unified WP+LMS dashboard listing & stats. */
    public function hubStudents(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', 'string', 'in:all,left_at_payment,paid,details_pending'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(['data' => $funnel->hubStudents($data)]);
    }

    /** POST /integrations/wordpress/hub/student/update: edit LMS student / funnel status from WordPress admin. */
    public function hubUpdateStudent(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer'],
            'funnel_id' => ['nullable', 'integer'],
            'phone' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'age' => ['nullable', 'integer', 'min:14', 'max:60'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'is_active' => ['nullable', 'boolean'],
            'stage' => ['nullable', 'string', 'in:otp_verified,details_filled,payment_initiated,payment_abandoned,paid'],
        ]);

        return response()->json(['data' => $funnel->updateFromHub($data)]);
    }

    /** POST /integrations/wordpress/hub/reminder: send recovery reminder email/SMS to dropped-off student. */
    public function hubSendReminder(Request $request, WordPressFunnelService $funnel): JsonResponse
    {
        $data = $request->validate([
            'funnel_id' => ['nullable', 'integer'],
            'student_id' => ['nullable', 'integer'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'channel' => ['nullable', 'string', 'in:email,sms,both'],
            'subject' => ['nullable', 'string', 'max:200'],
            'email_html' => ['nullable', 'string', 'max:20000'],
            'sms_text' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $funnel->sendReminder($data)]);
    }

    private function studentRules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:191', new \App\Rules\NotDisposableEmail()],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'wp_user_id' => ['nullable', 'integer'],
            'email_verified' => ['nullable', 'boolean'],
        ];
    }
}
