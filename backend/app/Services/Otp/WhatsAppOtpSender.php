<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * WhatsApp Cloud API OTP Gateway (Meta Official).
 * Meta grants 1,000 FREE service/authentication conversations per month.
 */
class WhatsAppOtpSender implements OtpSender
{
    public function __construct(
        private ?string $accessToken = null,
        private ?string $phoneNumberId = null,
        private ?string $templateName = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        $token = $this->accessToken;
        $phoneId = $this->phoneNumberId;

        if (! $token || ! $phoneId) {
            throw new RuntimeException('WhatsApp Cloud API is not configured. Please enter your Meta Access Token and Phone Number ID in Admin Settings.');
        }

        $phone = preg_replace('/\D/', '', $to);
        if (strlen($phone) === 10) {
            $phone = '91' . $phone; // Default to India prefix
        }

        // 1. If an approved authentication template name is provided, use template message
        if ($this->templateName && $code) {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => $this->templateName,
                    'language' => ['code' => 'en'],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $code],
                            ],
                        ],
                        [
                            'type' => 'button',
                            'sub_type' => 'url',
                            'index' => '0',
                            'parameters' => [
                                ['type' => 'text', 'text' => $code],
                            ],
                        ],
                    ],
                ],
            ];
        } else {
            // 2. Direct text message fallback
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $message,
                ],
            ];
        }

        $url = "https://graph.facebook.com/v19.0/{$phoneId}/messages";
        $response = Http::withToken($token)->post($url, $payload);

        if (! $response->successful()) {
            Log::error('WhatsApp Cloud API OTP delivery failed: ' . $response->body());
            $errorMsg = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("WhatsApp delivery failed: {$errorMsg}");
        }
    }
}

