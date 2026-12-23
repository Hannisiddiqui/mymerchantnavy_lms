<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\DeviceSessionService;
use App\Services\Auth\StudentTwoFactor;
use App\Services\Otp\OtpService;
use App\Services\Purchases\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Student Authentication Controller.
 * Supports Email OTP, Mobile Phone SMS OTP, or Hybrid login based on Super Admin settings.
 */
class AuthController extends Controller
{
    public function __construct(
        private OtpService $otp,
        private DeviceSessionService $devices,
        private StudentTwoFactor $twoFactor
    ) {}

    /** GET /api/v1/auth/config: Exposes active login, registration, and page appearance configuration to the student app. */
    public function config(): JsonResponse
    {
        $loginMethod = Setting::get('login_method', config('lms.login_method', 'phone'));
        $registrationMode = Setting::get('registration_mode', 'phone_otp');
        $requirePhone = filter_var(Setting::get('registration_require_phone', true), FILTER_VALIDATE_BOOLEAN);

        $featuresRaw = Setting::get('login_banner_features', null);
        $features = $featuresRaw ? json_decode($featuresRaw, true) : [
            'Chapterwise Basic Material',
            'Multiple Practice Tests for Each Chapter',
            'Practice Ladder for Each Chapter',
            'IMU-CET & Sponsorship Guidance',
        ];

        $otpEnabled = filter_var(Setting::get('otp_verification_enabled', true), FILTER_VALIDATE_BOOLEAN);

        return response()->json([
            'data' => [
                'login_method' => $loginMethod,
                'registration_mode' => $registrationMode,
                'require_phone' => $requirePhone,
                'otp_verification_enabled' => $otpEnabled,
                'wp_forms_otp_enabled' => filter_var(Setting::get('wp_forms_otp_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'wp_otp_channel' => Setting::get('wp_otp_channel', Setting::get('beta_otp_channel', 'whatsapp')),
                'beta_otp_enabled' => filter_var(Setting::get('beta_otp_login_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'beta_otp_channel' => Setting::get('beta_otp_channel', 'whatsapp'),
                'otp_provider' => Setting::get('otp_sms_provider', config('otp.driver', 'log')),
                'whatsapp_otp_ready' => in_array(Setting::get('otp_sms_provider', 'log'), ['whatsapp', 'msg91_whatsapp'], true)
                    && filled(Setting::get('otp_sms_api_key', ''))
                    && filled(Setting::get('otp_sms_sender_id', '')),
                'razorpay' => app(RazorpayClient::class)->publicConfig(),
                'maintenance_mode' => filter_var(Setting::get('lms_maintenance_mode', false), FILTER_VALIDATE_BOOLEAN),
                'maintenance_title' => Setting::get('lms_maintenance_title', 'Portal Under Scheduled Maintenance'),
                'maintenance_message' => Setting::get('lms_maintenance_message', 'We are upgrading your learning portal. Already registered & purchased students can continue accessing their courses normally.'),
                'otp_length' => (int) config('otp.length', 6),
                'otp_resend_seconds' => (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30)),
                // Login page customization
                'page_title' => Setting::get('login_page_title', 'Welcome aboard'),
                'page_subtitle' => Setting::get('login_page_subtitle', ''),
                'footer_notice' => Setting::get('login_page_footer_notice', ''),
                'whatsapp_support' => Setting::get('login_page_whatsapp_support', Setting::get('support_whatsapp_number', '919911223344')),
                'alert_banner' => Setting::get('login_page_alert_banner', ''),
                // Side banner showcase
                'banner_badge' => Setting::get('login_banner_badge', 'Student Dashboard'),
                'banner_heading' => Setting::get('login_banner_heading', 'From Aspirant to Officer.'),
                'banner_description' => Setting::get('login_banner_description', 'Your lectures, notes, practice tests and mock exams — all in one place.'),
                'banner_image_url' => Setting::get('login_banner_image_url', '/brand/hero.jpg'),
                'banner_features' => is_array($features) ? $features : [
                    'Chapterwise Basic Material',
                    'Multiple Practice Tests for Each Chapter',
                    'Practice Ladder for Each Chapter',
                    'IMU-CET & Sponsorship Guidance',
                ],
            ],
        ]);
    }

    /** POST /api/v1/auth/otp/send */
    public function sendOtp(SendOtpRequest $request): JsonResponse
    {
        $phone = $request->input('phone');
        $email = $request->input('email');
        $column = $phone ? 'phone' : 'email';
        $identifier = $phone ?? $email;
        $betaOtp = $request->boolean('beta_otp', false);
        $channel = (string) $request->input('channel', $column);
        $otpEnabled = filter_var(Setting::get('otp_verification_enabled', true), FILTER_VALIDATE_BOOLEAN);

        $this->otp->send($identifier, $column, $betaOtp || ! $otpEnabled);

        $provider = Setting::get('otp_sms_provider', config('otp.driver', 'log'));
        $data = [
            'channel' => $channel,
            'beta' => $betaOtp || ! $otpEnabled,
            'otp_verification_enabled' => $otpEnabled,
        ];
        if ($column === 'phone' && ($betaOtp || ! $otpEnabled || in_array($provider, ['free_instant', 'log']))) {
            $cleanPhone = preg_replace('/\D/', '', (string) $phone);
            $cachedCode = \Illuminate\Support\Facades\Cache::get("free_instant_otp_{$cleanPhone}");
            if ($cachedCode) {
                $data['free_code'] = $cachedCode;
            }
        }

        return response()->json([
            'data' => (object) $data,
            'message' => $column === 'email'
                ? 'Code emailed'
                : ($channel === 'whatsapp' && in_array($provider, ['whatsapp', 'msg91_whatsapp'], true) && filled(Setting::get('otp_sms_api_key', ''))
                    ? 'OTP sent on WhatsApp'
                    : ($betaOtp || $provider === 'free_instant' ? 'Beta OTP generated' : 'OTP sent to mobile number')),
        ]);
    }

    /** POST /api/v1/auth/otp/verify: creates the student on first login. The device stays logged in until they log out. */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $phone = $request->input('phone');
        $email = $request->input('email');
        $column = $phone ? 'phone' : 'email';
        $identifier = $phone ?? $email;

        $this->otp->verify($identifier, $request->validated('code'), $column);

        $user = $this->findOrCreate($column, $identifier);
        abort_unless($user->is_active, 403, 'Your account is disabled. Please contact support.');

        // Receiving the code proves the email/phone is theirs.
        if ($column === 'email' && ! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $deviceName = $request->validated('device_name') ?? 'Unknown device';

        // Two-step verification switched on by the student
        if (StudentTwoFactor::featureOn() && $this->twoFactor->enabledFor($user)) {
            return response()->json([
                'data' => [
                    'requiresTwoFactor' => true,
                    'challenge' => $this->twoFactor->startChallenge($user, $deviceName),
                ],
            ]);
        }

        $token = $this->devices->login($user, $deviceName);

        ActivityLog::record(
            event: 'student.login',
            description: "Student " . ($user->email ?: $user->phone) . " logged in on device: {$deviceName}",
            subject: $user,
            properties: ['device_name' => $deviceName, 'login_type' => $column],
            student: $user
        );

        $autoOdoo = filter_var(Setting::get('odoo_auto_sync_logins', '1'), FILTER_VALIDATE_BOOLEAN);
        if ($autoOdoo && ! $user->enrollments()->exists()) {
            \App\Models\Lead::capture([
                'name' => $user->name ?: ('Student ' . ($user->phone ?: $user->email)),
                'email' => $user->email ?? '',
                'phone' => $user->phone ?? '',
                'course' => $user->target_exam ?? '',
                'source' => 'LMS Login / Registration (' . strtoupper($column) . ')',
                'notes' => 'Auto-synced on LMS OTP login/signup',
            ], $user->id);
        }

        return response()->json([
            'data' => [
                'token' => $token,
                'needsProfile' => $user->needsProfile(),
            ],
        ]);
    }

    /** POST /api/v1/auth/logout: logs out this device only. */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $deviceName = $token?->name ?? 'Unknown device';

        ActivityLog::record(
            event: 'student.logout',
            description: "Student " . ($user->email ?: $user->phone) . " logged out from device: {$deviceName}",
            subject: $user,
            properties: ['device_name' => $deviceName],
            student: $user
        );

        $token?->delete();

        return response()->json(['data' => null]);
    }

    /** Emails are matched ignoring case; mobile numbers matched by digits. */
    private function findOrCreate(string $column, string $identifier): User
    {
        if ($column === 'phone') {
            $user = User::where('phone', $identifier)->first();
            if (! $user) {
                $user = User::create([
                    'phone' => $identifier,
                    'name' => 'Student ' . substr($identifier, -4),
                    'nickname' => 'Student ' . substr($identifier, -4),
                ]);
            }
            return $user;
        }

        $user = User::whereRaw('lower(email) = ?', [$identifier])->first();
        if (! $user) {
            $prefix = explode('@', $identifier)[0];
            $cleanName = ucwords(str_replace(['.', '_', '-'], ' ', preg_replace('/[0-9]+$/', '', $prefix)));
            $defaultName = filled($cleanName) ? $cleanName : $prefix;
            $user = User::create([
                'email' => $identifier,
                'name' => $defaultName,
                'nickname' => $defaultName,
            ]);
        }

        return $user;
    }
}
