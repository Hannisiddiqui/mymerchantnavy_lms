<?php

namespace App\Services\Otp;

use App\Models\OtpCode;
use App\Models\Setting;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Creates, sends and checks login codes, for email (default) or mobile phone OTP.
 * Supports dynamic configuration via Admin Settings:
 * - Login method: 'email', 'phone', or 'both'
 * - SMS Provider: 'log', 'twilio', 'fast2sms', 'msg91', 'twofactor'
 * - Configurable TTL, max attempts, and resend cooldown.
 */
class OtpService
{
    public function __construct(private ?OtpSender $sender = null) {}

    /**
     * Determines whether an identifier or system setting maps to 'phone' or 'email'.
     */
    public static function column(?string $to = null): string
    {
        if ($to !== null && $to !== '') {
            $cleaned = trim($to);
            if (preg_match('/^[6-9]\d{9}$/', $cleaned)) {
                return 'phone';
            }
            if (str_contains($cleaned, '@')) {
                return 'email';
            }
        }

        $method = Setting::get('login_method', config('lms.login_method', 'email'));
        return $method === 'phone' ? 'phone' : 'email';
    }

    /**
     * Resolves the appropriate sender for SMS or Email delivery.
     */
    public function resolveSender(string $column, bool $betaFallback = false): OtpSender
    {
        if ($column === 'phone') {
            $provider = Setting::get('otp_sms_provider', config('otp.driver', 'log'));
            $apiKey = Setting::get('otp_sms_api_key', '');
            $senderId = Setting::get('otp_sms_sender_id', '');
            $templateId = Setting::get('otp_sms_template_id', '');
            $twilioSid = Setting::get('otp_twilio_sid', config('otp.twilio.sid'));

            if ($betaFallback && ($provider === 'log' || ($provider === 'whatsapp' && (blank($apiKey) || blank($senderId))))) {
                return new FreeInstantOtpSender();
            }

            return match ($provider) {
                'free_instant' => new FreeInstantOtpSender(),
                'whatsapp'  => new WhatsAppOtpSender($apiKey, $senderId, $templateId),
                'fast2sms'  => new Fast2SmsSender($apiKey, $senderId, $templateId),
                'msg91'     => new Msg91Sender($apiKey, $templateId),
                'msg91_whatsapp' => new Msg91WhatsAppSender($apiKey, $senderId, $templateId),
                'twofactor' => new TwoFactorSender($apiKey, $templateId),
                'twilio'    => new TwilioSender($twilioSid, $apiKey, $senderId),
                default     => new LogSender(),
            };
        }

        if ($this->sender instanceof MailSender) {
            return $this->sender;
        }

        return app(MailSender::class);
    }

    /**
     * @param string $to the email address (lower case) or the 10-digit mobile number
     * @param string|null $explicitColumn 'email' or 'phone' (auto-detected if null)
     * @param bool $betaFallback fall back to FreeInstantOtpSender when WhatsApp/SMS credentials aren't configured yet
     */
    public function send(string $to, ?string $explicitColumn = null, bool $betaFallback = false): void
    {
        $column = $explicitColumn ?? self::column($to);
        // These two only write the code on the server or show it to the caller: on live that lets anyone sign in as any number.
        if ($column === 'phone' && app()->isProduction()
            && ($this->resolveSender('phone', $betaFallback) instanceof FreeInstantOtpSender || $this->resolveSender('phone') instanceof LogSender)) {
            throw ValidationException::withMessages(['phone' => 'Mobile login is not available yet. Please use your email.']);
        }
        $wait = (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30));
        $ttl = (int) Setting::get('otp_ttl_minutes', config('otp.ttl_minutes', 10));

        $latest = OtpCode::where($column, $to)->latest('id')->first();
        if ($latest && $latest->created_at->gt(now()->subSeconds($wait))) {
            throw ValidationException::withMessages([$column => "Please wait {$wait} seconds before requesting a new code."]);
        }

        $code = $this->generateCode($to);

        // Only the newest code for an address/phone is valid.
        OtpCode::where($column, $to)->whereNull('used_at')->delete();
        OtpCode::create([
            $column => $to,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttl),
        ]);

        $messageTemplate = Setting::get('otp_message_template', config('otp.message', 'Your My Merchant Navy login code is :code. Valid for :minutes minutes.'));
        $message = strtr($messageTemplate, [
            ':code' => $code,
            ':minutes' => $ttl,
        ]);

        // The store-review account has a fixed code, so there is nothing to send.
        if ($this->isReviewAccount($to)) {
            return;
        }

        $sender = $this->resolveSender($column, $betaFallback);
        $sender->send($to, $message, $code);
    }

    /**
     * The one account the app-store reviewers (Google Play) log in with. It is switched on only when BOTH
     * REVIEW_ACCOUNT_EMAIL and REVIEW_ACCOUNT_CODE are set in .env, and only that single email gets a fixed code.
     */
    private function isReviewAccount(string $to): bool
    {
        $email = (string) config('otp.review_account.email');
        $code = (string) config('otp.review_account.code');

        return $email !== '' && $code !== '' && strcasecmp(trim($to), $email) === 0;
    }

    /**
     * @throws ValidationException when the code is wrong, expired or locked
     */
    public function verify(string $to, string $code, ?string $explicitColumn = null): void
    {
        $column = $explicitColumn ?? self::column($to);
        $maxAttempts = (int) Setting::get('otp_max_attempts', config('otp.max_attempts', 5));

        $otp = OtpCode::where($column, $to)->whereNull('used_at')->latest('id')->first();

        if (! $otp || $otp->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Please request a new one.']);
        }
        if ($otp->attempts >= $maxAttempts) {
            throw ValidationException::withMessages(['code' => 'Too many wrong attempts. Please request a new code.']);
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => 'Incorrect code. Please try again.']);
        }

        $otp->update(['used_at' => now()]);
    }

    private function generateCode(string $to = ''): string
    {
        $length = (int) config('otp.length', 6);

        if ($this->isReviewAccount($to)) {
            return (string) config('otp.review_account.code');
        }

        if (config('otp.fixed_code') && ! app()->isProduction()) {
            return (string) config('otp.fixed_code');
        }

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }
}
