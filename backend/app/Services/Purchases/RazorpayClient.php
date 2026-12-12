<?php

namespace App\Services\Purchases;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Unified Razorpay client & central configuration store across:
 *   1. Laravel API / Admin lookups & in-app order verification
 *   2. Student LMS App (lms.mymerchantnavy.com) in-app purchases
 *   3. WordPress Website (mymerchantnavy.com) pass & course checkout
 *
 * Supports separate Test & Live key pairs so switching modes in Admin preserves both.
 */
class RazorpayClient
{
    private const BASE = 'https://api.razorpay.com/v1';

    public function enabled(): bool
    {
        return filter_var(Setting::get('razorpay_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public function inAppEnabled(): bool
    {
        return $this->enabled() && filter_var(Setting::get('razorpay_lms_inapp_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public function wpEnabled(): bool
    {
        return $this->enabled() && filter_var(Setting::get('razorpay_wp_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public function rawMode(): string
    {
        $explicit = strtolower(trim((string) Setting::get('razorpay_mode', '')));
        if (in_array($explicit, ['test', 'live'], true)) {
            return $explicit;
        }
        $legacyKey = (string) (Setting::get('razorpay_key_id') ?: config('services.razorpay.key_id'));

        return str_starts_with($legacyKey, 'rzp_live_') ? 'live' : 'test';
    }

    public function mode(): string
    {
        return $this->rawMode() === 'live' ? 'Live' : 'Test';
    }

    public function keyId(?string $forMode = null): string
    {
        $m = $forMode ?: $this->rawMode();
        $modeKey = trim((string) Setting::get("razorpay_{$m}_key_id", ''));
        if ($modeKey !== '') {
            return $modeKey;
        }
        $legacy = trim((string) (Setting::get('razorpay_key_id') ?: config('services.razorpay.key_id')));
        if ($legacy !== '') {
            if ($m === 'test' && str_starts_with($legacy, 'rzp_test_')) {
                return $legacy;
            }
            if ($m === 'live' && str_starts_with($legacy, 'rzp_live_')) {
                return $legacy;
            }
            if ($forMode === null) {
                return $legacy;
            }
        }

        return '';
    }

    private function decryptSetting(string $settingKey): string
    {
        $stored = Setting::get($settingKey);
        if (! $stored) {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable) {
            return is_string($stored) && ! str_starts_with($stored, 'eyJ') ? $stored : '';
        }
    }

    public function secret(?string $forMode = null): string
    {
        $m = $forMode ?: $this->rawMode();
        $modeSec = $this->decryptSetting("razorpay_{$m}_key_secret");
        if ($modeSec !== '') {
            return $modeSec;
        }

        // Backward fallback only when active key matches that legacy mode
        $legacyKey = trim((string) (Setting::get('razorpay_key_id') ?: config('services.razorpay.key_id')));
        $legacyPrefix = $m === 'live' ? 'rzp_live_' : 'rzp_test_';
        if ($legacyKey !== '' && ($forMode === null || str_starts_with($legacyKey, $legacyPrefix))) {
            $legacySec = $this->decryptSetting('razorpay_key_secret');
            if ($legacySec !== '') {
                return $legacySec;
            }

            return (string) config('services.razorpay.key_secret');
        }

        return '';
    }

    public function webhookSecret(?string $forMode = null): string
    {
        $m = $forMode ?: $this->rawMode();
        $sec = $this->decryptSetting("razorpay_{$m}_webhook_secret");
        if ($sec !== '') {
            return $sec;
        }

        return $this->decryptSetting('razorpay_webhook_secret');
    }

    public function hasSecret(string $forMode): bool
    {
        return $this->secret($forMode) !== '';
    }

    public function hasWebhookSecret(string $forMode): bool
    {
        return $this->webhookSecret($forMode) !== '';
    }

    public function configured(): bool
    {
        return $this->keyId() !== '' && $this->secret() !== '';
    }

    public static function saveKeys(string $keyId, ?string $secret): void
    {
        $mode = str_starts_with(trim($keyId), 'rzp_live_') ? 'live' : 'test';
        self::saveUnifiedConfig([
            'mode' => $mode,
            "{$mode}_key_id" => trim($keyId),
            "{$mode}_key_secret" => $secret,
        ]);
    }

    public static function saveUnifiedConfig(array $d): void
    {
        $mode = in_array(strtolower((string) ($d['mode'] ?? 'test')), ['test', 'live'], true)
            ? strtolower((string) $d['mode'])
            : 'test';

        Setting::set('razorpay_mode', $mode, 'Active Razorpay environment (test or live).');
        if (array_key_exists('enabled', $d)) {
            Setting::set('razorpay_enabled', ! empty($d['enabled']) ? '1' : '0', 'Master switch for Razorpay across API, LMS App, and WordPress.');
        }
        if (array_key_exists('lms_inapp_enabled', $d)) {
            Setting::set('razorpay_lms_inapp_enabled', ! empty($d['lms_inapp_enabled']) ? '1' : '0', 'Enable Razorpay in-app purchase on LMS Student App.');
        }
        if (array_key_exists('wp_enabled', $d)) {
            Setting::set('razorpay_wp_enabled', ! empty($d['wp_enabled']) ? '1' : '0', 'Enable Razorpay checkout on WordPress.');
        }

        foreach (['test', 'live'] as $m) {
            if (array_key_exists("{$m}_key_id", $d)) {
                Setting::set("razorpay_{$m}_key_id", trim((string) ($d["{$m}_key_id"] ?? '')), "Razorpay {$m} Key ID.");
            }
            if (filled($d["{$m}_key_secret"] ?? null)) {
                Setting::set("razorpay_{$m}_key_secret", Crypt::encryptString(trim((string) $d["{$m}_key_secret"])), "Razorpay {$m} Key Secret (encrypted).");
            }
            if (filled($d["{$m}_webhook_secret"] ?? null)) {
                Setting::set("razorpay_{$m}_webhook_secret", Crypt::encryptString(trim((string) $d["{$m}_webhook_secret"])), "Razorpay {$m} Webhook Secret (encrypted).");
            }
        }

        // Sync active pointers into legacy keys so older readers stay consistent
        $client = app(self::class);
        $activeKey = $client->keyId($mode);
        if ($activeKey !== '') {
            Setting::set('razorpay_key_id', $activeKey, 'Active Razorpay Key ID.');
        }
        $activeSec = $client->secret($mode);
        if ($activeSec !== '') {
            Setting::set('razorpay_key_secret', Crypt::encryptString($activeSec), 'Active Razorpay Key Secret (encrypted).');
        }
    }

    /** Public checkout configuration for Student App / frontend clients (never exposes secrets). */
    public function publicConfig(): array
    {
        return [
            'enabled' => $this->enabled(),
            'inapp_enabled' => $this->inAppEnabled() && $this->configured(),
            'wp_enabled' => $this->wpEnabled(),
            'mode' => $this->rawMode(),
            'key_id' => ($this->enabled() && $this->configured()) ? $this->keyId() : '',
            'currency' => 'INR',
        ];
    }

    /** Full configuration sent only over HMAC-signed WordPress sync endpoint. */
    public function wpSyncConfig(): array
    {
        return [
            'enabled' => $this->enabled(),
            'wp_enabled' => $this->wpEnabled(),
            'inapp_enabled' => $this->inAppEnabled(),
            'mode' => $this->rawMode(),
            'configured' => $this->configured(),
            'key_id' => $this->keyId(),
            'key_secret' => $this->secret(),
            'webhook_secret' => $this->webhookSecret(),
        ];
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'data' => [], 'error' => 'Razorpay keys are not configured for '.$this->mode().' mode.'];
        }

        try {
            $res = Http::withBasicAuth($this->keyId(), $this->secret())
                ->acceptJson()
                ->timeout(20)
                ->post(self::BASE.'/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => mb_substr($receipt, 0, 40),
                    'notes' => $notes,
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'data' => [], 'error' => 'Could not reach Razorpay: '.$e->getMessage()];
        }

        if (! $res->successful()) {
            return ['ok' => false, 'data' => [], 'error' => $res->json('error.description') ?: 'Razorpay answered with status '.$res->status().'.'];
        }

        return ['ok' => true, 'data' => $res->json() ?? [], 'error' => null];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = $this->secret();
        if ($secret === '' || $orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);

        return hash_equals($expected, strtolower(trim($signature)));
    }

    /** @return array{ok: bool, data: array, error: ?string} */
    private function get(string $path, array $query = []): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'data' => [], 'error' => 'Razorpay keys are not saved yet.'];
        }

        try {
            $res = Http::withBasicAuth($this->keyId(), $this->secret())->acceptJson()->timeout(15)->get(self::BASE.$path, $query);
        } catch (\Throwable $e) {
            return ['ok' => false, 'data' => [], 'error' => 'Could not reach Razorpay: '.$e->getMessage()];
        }

        if (! $res->successful()) {
            return ['ok' => false, 'data' => [], 'error' => $res->json('error.description') ?: 'Razorpay answered with status '.$res->status().'.'];
        }

        return ['ok' => true, 'data' => $res->json() ?? [], 'error' => null];
    }

    public function test(): array
    {
        return $this->get('/payments', ['count' => 1]);
    }

    /** @return array{ok: bool, data: array, error: ?string} newest payments first */
    public function recentPayments(int $count = 25): array
    {
        return $this->get('/payments', ['count' => max(1, min($count, 100))]);
    }

    /** Looks up a payment (pay_...) or an order (order_...) by its id. */
    public function lookup(string $id): array
    {
        $id = trim($id);
        if (str_starts_with($id, 'order_')) {
            $order = $this->get('/orders/'.rawurlencode($id));
            if ($order['ok']) {
                $order['data']['_payments'] = $this->get('/orders/'.rawurlencode($id).'/payments')['data']['items'] ?? [];
            }

            return $order;
        }

        return $this->get('/payments/'.rawurlencode($id));
    }
}
