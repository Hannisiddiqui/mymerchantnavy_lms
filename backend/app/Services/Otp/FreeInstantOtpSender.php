<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Free Instant In-App OTP Mode (100% Free - Zero Gateway Bills / Zero DLT).
 * Codes are verified instantly in the application database and cached for UI display.
 */
class FreeInstantOtpSender implements OtpSender
{
    public function send(string $to, string $message, ?string $code = null): void
    {
        $phone = preg_replace('/\D/', '', $to);
        if ($code) {
            Cache::put("free_instant_otp_{$phone}", $code, now()->addMinutes(10));
        }

        Log::info("[FREE INSTANT OTP] Mobile: {$phone} | Code: {$code} | Message: {$message}");
    }
}

