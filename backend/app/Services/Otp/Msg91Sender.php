<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * MSG91 OTP Gateway (India DLT Compliant).
 */
class Msg91Sender implements OtpSender
{
    public function __construct(
        private ?string $authKey = null,
        private ?string $templateId = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        $authKey = $this->authKey ?: config('otp.msg91.auth_key');
        $templateId = $this->templateId ?: config('otp.msg91.template_id');

        if (! $authKey || ! $templateId) {
            throw new RuntimeException('MSG91 is not configured. Please enter AuthKey and Template ID in Admin Settings.');
        }

        $phone = preg_replace('/\D/', '', $to);
        if (strlen($phone) > 10) {
            $phone = substr($phone, -10);
        }

        $response = Http::withHeaders([
            'authkey' => $authKey,
        ])->post('https://control.msg91.com/api/v5/otp', [
            'template_id' => $templateId,
            'mobile' => '91' . $phone,
            'otp' => $code,
        ]);

        if (! $response->successful()) {
            Log::error('MSG91 OTP delivery failed: ' . $response->body());
            throw new RuntimeException('MSG91 delivery failed: ' . ($response->json('message') ?? 'Unknown error'));
        }
    }
}

