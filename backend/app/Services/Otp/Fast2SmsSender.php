<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Fast2SMS OTP gateway (India).
 * Supports both Quick OTP route and DLT template route.
 */
class Fast2SmsSender implements OtpSender
{
    public function __construct(
        private ?string $apiKey = null,
        private ?string $senderId = null,
        private ?string $templateId = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        $apiKey = $this->apiKey ?: config('otp.fast2sms.api_key');
        if (! $apiKey) {
            throw new RuntimeException('Fast2SMS is not configured. Please enter your API key in Admin Settings.');
        }

        $phone = preg_replace('/\D/', '', $to);
        if (strlen($phone) > 10) {
            $phone = substr($phone, -10);
        }

        $payload = [
            'variables_values' => $code ?? '',
            'route' => $this->templateId ? 'dlt' : 'otp',
            'numbers' => $phone,
        ];

        if ($this->templateId) {
            $payload['message'] = $this->templateId;
            if ($this->senderId) {
                $payload['sender_id'] = $this->senderId;
            }
        }

        $response = Http::withHeaders([
            'authorization' => $apiKey,
        ])->post('https://www.fast2sms.com/dev/bulkV2', $payload);

        if (! $response->successful()) {
            Log::error('Fast2SMS OTP delivery failed: ' . $response->body());
            throw new RuntimeException('Fast2SMS delivery failed: ' . ($response->json('message') ?? 'Unknown error'));
        }
    }
}

