<?php

namespace App\Services\Phone;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Service to validate student mobile numbers via third-party telecom APIs
 * (Numverify, AbstractAPI, Twilio Lookup, or custom endpoints)
 * or local Indian DoT numbering plan validation.
 */
class PhoneValidationService
{
    /**
     * Validate a mobile phone number.
     *
     * @param string $rawPhone
     * @param string $countryCode
     * @return array
     */
    public function validate(string $rawPhone, string $countryCode = 'IN'): array
    {
        $digits = preg_replace('/[^0-9]/', '', $rawPhone);

        // Normalize Indian mobile numbers
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        $enabled = filter_var(Setting::get('phone_validation_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $provider = (string) Setting::get('phone_validation_provider', 'disabled');
        $apiKey = (string) Setting::get('phone_validation_api_key', '');
        $cacheEnabled = filter_var(Setting::get('phone_validation_cache_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $cacheTtlSeconds = (int) Setting::get('phone_validation_cache_ttl', 86400); // 24 hours

        // If validation is turned off, immediately allow through
        if (! $enabled || $provider === 'disabled' || empty($provider)) {
            return [
                'valid'       => true,
                'phone'       => $digits,
                'formatted'   => '+91' . $digits,
                'provider'    => 'disabled',
                'status'      => 'bypassed',
                'carrier'     => null,
                'line_type'   => 'mobile',
                'message'     => 'Third-party phone validation is currently disabled in system settings.',
            ];
        }

        // Cache lookup to prevent exhausting paid credits on repeated submissions
        $cacheKey = "phone_validation_{$countryCode}_{$digits}";
        if ($cacheEnabled) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        $result = match ($provider) {
            'numverify' => $this->validateNumverify($digits, $countryCode, $apiKey),
            'abstract'  => $this->validateAbstract($digits, $countryCode, $apiKey),
            'twilio'    => $this->validateTwilio($digits, $countryCode, $apiKey),
            'custom'    => $this->validateCustom($digits, $countryCode),
            default     => $this->validateLocal($digits),
        };

        if ($cacheEnabled && isset($result['valid'])) {
            Cache::put($cacheKey, $result, $cacheTtlSeconds);
        }

        return $result;
    }

    /**
     * Local algorithmic validation based on Indian DoT numbering plan.
     */
    public function validateLocal(string $digits): array
    {
        if (strlen($digits) !== 10) {
            return [
                'valid'     => false,
                'phone'     => $digits,
                'provider'  => 'local',
                'status'    => 'invalid_length',
                'message'   => 'Indian mobile number must be exactly 10 digits.',
            ];
        }

        if (! in_array($digits[0], ['6', '7', '8', '9'], true)) {
            return [
                'valid'     => false,
                'phone'     => $digits,
                'provider'  => 'local',
                'status'    => 'invalid_prefix',
                'message'   => 'Indian mobile numbers must start with 6, 7, 8, or 9.',
            ];
        }

        // All identical digits
        if (preg_match('/^(\d)\1{9}$/', $digits)) {
            return [
                'valid'     => false,
                'phone'     => $digits,
                'provider'  => 'local',
                'status'    => 'repetitive',
                'message'   => 'Repeated dummy digits are not permitted.',
            ];
        }

        // Repetitive twin/triple sequences (e.g. 9988877667)
        $adjacent_identical = 0;
        for ($i = 0; $i < 9; $i++) {
            if ($digits[$i] === $digits[$i + 1]) {
                $adjacent_identical++;
            }
        }
        if ($adjacent_identical >= 4) {
            return [
                'valid'     => false,
                'phone'     => $digits,
                'provider'  => 'local',
                'status'    => 'test_pattern',
                'message'   => 'This number appears to be a test pattern.',
            ];
        }

        // Low entropy check (< 4 unique digits)
        if (count(array_unique(str_split($digits))) < 4) {
            return [
                'valid'     => false,
                'phone'     => $digits,
                'provider'  => 'local',
                'status'    => 'low_entropy',
                'message'   => 'Please provide a genuine 10-digit mobile number.',
            ];
        }

        return [
            'valid'     => true,
            'phone'     => $digits,
            'formatted' => '+91' . $digits,
            'provider'  => 'local',
            'status'    => 'valid',
            'line_type' => 'mobile',
            'message'   => 'Mobile number structure is valid.',
        ];
    }

    /**
     * Numverify API (apilayer.com)
     */
    protected function validateNumverify(string $digits, string $countryCode, string $apiKey): array
    {
        if (empty($apiKey)) {
            return $this->validateLocal($digits);
        }

        try {
            $intlNumber = '91' . $digits;
            $response = Http::timeout(4)->get('https://apilayer.net/api/validate', [
                'access_key'   => $apiKey,
                'number'       => $intlNumber,
                'country_code' => $countryCode,
                'format'       => 1,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $isValid = (bool) ($data['valid'] ?? false);
                $lineType = strtolower((string) ($data['line_type'] ?? ''));

                // Block landlines if required, as we need WhatsApp / mobile reachability
                if ($isValid && $lineType === 'landline') {
                    return [
                        'valid'     => false,
                        'phone'     => $digits,
                        'provider'  => 'numverify',
                        'carrier'   => $data['carrier'] ?? null,
                        'line_type' => $lineType,
                        'status'    => 'landline_not_permitted',
                        'message'   => 'Landline numbers are not accepted. Please enter your mobile / WhatsApp number.',
                    ];
                }

                return [
                    'valid'     => $isValid,
                    'phone'     => $digits,
                    'formatted' => $data['international_format'] ?? ('+91' . $digits),
                    'provider'  => 'numverify',
                    'carrier'   => $data['carrier'] ?? null,
                    'line_type' => $lineType ?: 'mobile',
                    'location'  => $data['location'] ?? null,
                    'status'    => $isValid ? 'valid' : 'invalid',
                    'message'   => $isValid ? 'Number verified with carrier.' : 'Mobile number not recognized by carrier.',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Numverify API request failed: ' . $e->getMessage());
        }

        // Fail-open fallback so real students are not blocked when API is unreachable
        return $this->fallbackOnApiError($digits, 'numverify');
    }

    /**
     * Abstract Phone Validation API
     */
    protected function validateAbstract(string $digits, string $countryCode, string $apiKey): array
    {
        if (empty($apiKey)) {
            return $this->validateLocal($digits);
        }

        try {
            $intlNumber = '+91' . $digits;
            $response = Http::timeout(4)->get('https://phonevalidation.abstractapi.com/v1/', [
                'api_key' => $apiKey,
                'phone'   => $intlNumber,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $isValid = (bool) ($data['valid'] ?? false);
                $carrier = $data['carrier'] ?? null;
                $type = strtolower((string) ($data['type'] ?? ''));

                return [
                    'valid'     => $isValid,
                    'phone'     => $digits,
                    'formatted' => $data['format']['international'] ?? ('+91' . $digits),
                    'provider'  => 'abstract',
                    'carrier'   => $carrier,
                    'line_type' => $type ?: 'mobile',
                    'status'    => $isValid ? 'valid' : 'invalid',
                    'message'   => $isValid ? 'Number verified.' : 'Invalid mobile number according to telecom network.',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Abstract API request failed: ' . $e->getMessage());
        }

        return $this->fallbackOnApiError($digits, 'abstract');
    }

    /**
     * Twilio Lookup v2 API
     */
    protected function validateTwilio(string $digits, string $countryCode, string $apiKey): array
    {
        $accountSid = (string) Setting::get('phone_validation_twilio_sid', '');
        if (empty($accountSid) || empty($apiKey)) {
            return $this->validateLocal($digits);
        }

        try {
            $intlNumber = '+91' . $digits;
            $url = "https://lookups.twilio.com/v2/PhoneNumbers/{$intlNumber}?Fields=line_type_intelligence";
            $response = Http::withBasicAuth($accountSid, $apiKey)
                ->timeout(4)
                ->get($url);

            if ($response->successful()) {
                $data = $response->json();
                $isValid = (bool) ($data['valid'] ?? false);
                $lineType = strtolower((string) ($data['line_type_intelligence']['type'] ?? 'mobile'));
                $carrierName = $data['line_type_intelligence']['carrier_name'] ?? null;

                return [
                    'valid'     => $isValid,
                    'phone'     => $digits,
                    'formatted' => $data['phone_number'] ?? ('+91' . $digits),
                    'provider'  => 'twilio',
                    'carrier'   => $carrierName,
                    'line_type' => $lineType,
                    'status'    => $isValid ? 'valid' : 'invalid',
                    'message'   => $isValid ? 'Twilio lookup verified.' : 'Twilio flagged this number as invalid.',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Twilio Lookup API request failed: ' . $e->getMessage());
        }

        return $this->fallbackOnApiError($digits, 'twilio');
    }

    /**
     * Custom Webhook / Partner API Endpoint
     */
    protected function validateCustom(string $digits, string $countryCode): array
    {
        $endpoint = (string) Setting::get('phone_validation_custom_endpoint', '');
        $apiKey = (string) Setting::get('phone_validation_api_key', '');

        if (empty($endpoint)) {
            return $this->validateLocal($digits);
        }

        try {
            $req = Http::timeout(4);
            if (! empty($apiKey)) {
                $req = $req->withToken($apiKey);
            }

            $response = $req->post($endpoint, [
                'phone'        => $digits,
                'country_code' => $countryCode,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'valid'     => (bool) ($data['valid'] ?? true),
                    'phone'     => $digits,
                    'formatted' => $data['formatted'] ?? ('+91' . $digits),
                    'provider'  => 'custom',
                    'carrier'   => $data['carrier'] ?? null,
                    'line_type' => $data['line_type'] ?? 'mobile',
                    'status'    => $data['status'] ?? 'custom_response',
                    'message'   => $data['message'] ?? 'Custom endpoint validation complete.',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Custom phone validation webhook failed: ' . $e->getMessage());
        }

        return $this->fallbackOnApiError($digits, 'custom');
    }

    /**
     * Graceful fallback when remote third-party API is unreachable or rate-limited.
     */
    protected function fallbackOnApiError(string $digits, string $provider): array
    {
        // Run local structure check so blatant junk is still caught even if API is offline
        $local = $this->validateLocal($digits);
        if (! $local['valid']) {
            return $local;
        }

        return [
            'valid'     => true,
            'phone'     => $digits,
            'formatted' => '+91' . $digits,
            'provider'  => $provider,
            'status'    => 'api_offline_fallback',
            'carrier'   => null,
            'line_type' => 'mobile',
            'message'   => 'Third-party API was unreachable; local structural validation passed.',
        ];
    }
}

