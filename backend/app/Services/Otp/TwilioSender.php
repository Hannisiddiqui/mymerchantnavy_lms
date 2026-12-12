<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Twilio Programmable SMS (REST API, no SDK needed). Keys: TWILIO_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM. */
class TwilioSender implements OtpSender
{
    public function __construct(
        private ?string $sid = null,
        private ?string $token = null,
        private ?string $from = null
    ) {}

    public function send(string $to, string $message, ?string $code = null): void
    {
        $sid = $this->sid ?: config('otp.twilio.sid');
        $token = $this->token ?: config('otp.twilio.token');
        $from = $this->from ?: config('otp.twilio.from');

        if (! $sid || ! $token || ! $from) {
            throw new RuntimeException('Twilio is not configured. Set TWILIO_SID, TWILIO_AUTH_TOKEN and TWILIO_FROM.');
        }

        Http::asForm()
            ->withBasicAuth($sid, $token)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => config('lms.default_country_code').$to,
                'From' => $from,
                'Body' => $message,
            ])
            ->throw();
    }
}
