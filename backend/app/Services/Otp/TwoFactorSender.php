<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 2Factor.in SMS OTP Gateway (India).
 */
class TwoFactorSender implements OtpSender
{
    public function __construct(
        private ?string $apiKey = null,
        private ?string $templateName = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        $apiKey = $this->apiKey ?: config('otp.twofactor.api_key');
        if (! $apiKey) {
            throw new RuntimeException('2Factor.in is not configured. Please enter your API key in Admin Settings.');
        }

        $phone = preg_replace('/\D/', '', $to);
        if (strlen($phone) > 10) {
            $phone = substr($phone, -10);
        }

        $url = "https://2factor.in/API/V1/{$apiKey}/SMS/{$phone}/{$code}";
        if ($this->templateName) {
            $url .= "/{$this->templateName}";
        }

        $response = Http::get($url);

        if (! $response->successful() || strtolower((string) $response->json('Status')) === 'error') {
            Log::error('2Factor OTP delivery failed: ' . $response->body());
            throw new RuntimeException('2Factor delivery failed: ' . ($response->json('Details') ?? 'Unknown error'));
        }
    }
}

