<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Login codes on WhatsApp through MSG91, using an approved "authentication" template with a copy-code button.
 * Request shape: https://msg91.com/help/whatsapp/whatsapp-otp
 */
class Msg91WhatsAppSender implements OtpSender
{
    public function __construct(
        private ?string $authKey = null,
        private ?string $integratedNumber = null,
        private ?string $templateName = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        if (! $this->authKey || ! $this->integratedNumber || ! $this->templateName) {
            throw new RuntimeException('MSG91 WhatsApp is not configured. Enter the AuthKey, WhatsApp number and template name in Admin Settings.');
        }

        $template = [
            'name' => $this->templateName,
            'language' => ['code' => config('otp.msg91_whatsapp.language'), 'policy' => 'deterministic'],
            'to_and_components' => [[
                'to' => ['91'.substr(preg_replace('/\D/', '', $to), -10)],
                'components' => [
                    'body_1' => ['type' => 'text', 'value' => $code],
                    'button_1' => ['subtype' => 'url', 'type' => 'text', 'value' => $code],
                ],
            ]],
        ];
        if ($namespace = config('otp.msg91_whatsapp.namespace')) {
            $template['namespace'] = $namespace;
        }

        $response = Http::withHeaders(['authkey' => $this->authKey])->timeout(15)
            ->post('https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/', [
                'integrated_number' => preg_replace('/\D/', '', $this->integratedNumber),
                'content_type' => 'template',
                'payload' => ['messaging_product' => 'whatsapp', 'type' => 'template', 'template' => $template],
            ]);

        if ($response->failed() || $response->json('hasError') || $response->json('status') === 'fail') {
            Log::error('MSG91 WhatsApp OTP failed: '.$response->body());
            throw new RuntimeException('We could not send the code on WhatsApp. Please try again in a minute.');
        }
    }
}
