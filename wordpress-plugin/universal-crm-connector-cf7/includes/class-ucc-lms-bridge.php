<?php
/**
 * WordPress <-> Laravel LMS Signed Integration Client (HMAC-SHA256).
 * Reuses existing mmn_lms_* settings when present so Settings stay unified.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_LMS_Bridge
{
    public static function get_api_url()
    {
        $url = trim((string) get_option('ucc_lms_api_url', ''));
        if ($url === '') {
            $url = trim((string) get_option('mmn_lms_api_url', 'https://api.mymerchantnavy.com/api/v1'));
        }
        return rtrim($url, '/');
    }

    public static function get_app_url()
    {
        $url = trim((string) get_option('ucc_lms_app_url', ''));
        if ($url === '') {
            $url = trim((string) get_option('mmn_lms_app_url', 'https://lms.mymerchantnavy.com'));
        }
        return rtrim($url, '/');
    }

    public static function get_secret()
    {
        $secret = trim((string) get_option('ucc_lms_secret', ''));
        if ($secret === '') {
            $secret = trim((string) get_option('mmn_lms_secret', ''));
        }
        return $secret;
    }

    public static function is_configured()
    {
        return self::get_api_url() !== '' && self::get_secret() !== '';
    }

    /**
     * Send an HMAC-signed POST request to /api/v1/integrations/wordpress/{$path}.
     *
     * @return array [bool $ok, mixed $data_or_error, int $http_code]
     */
    public static function request($path, array $payload = [], $timeout = 15)
    {
        if (! self::is_configured()) {
            return [false, __('LMS connection is not configured (set API URL and Shared Secret).', 'universal-crm-connector-cf7'), 0];
        }

        $body      = wp_json_encode($payload);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, self::get_secret());
        $endpoint  = self::get_api_url() . '/integrations/wordpress/' . ltrim($path, '/');

        $response = wp_remote_post($endpoint, [
            'timeout' => $timeout,
            'headers' => [
                'Content-Type'    => 'application/json',
                'Accept'          => 'application/json',
                'X-MMN-Timestamp' => $timestamp,
                'X-MMN-Signature' => $signature,
            ],
            'body' => $body,
        ]);

        if (is_wp_error($response)) {
            return [false, $response->get_error_message(), 0];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = wp_remote_retrieve_body($response);
        $json = json_decode($raw, true);

        if ($code >= 200 && $code < 300) {
            return [true, isset($json['data']) ? $json['data'] : ($json ?: []), $code];
        }

        $err_msg = '';
        if (is_array($json)) {
            if (! empty($json['message'])) {
                $err_msg = (string) $json['message'];
            }
            if (! empty($json['errors']) && is_array($json['errors'])) {
                $first_group = reset($json['errors']);
                if (is_array($first_group) && ! empty($first_group[0])) {
                    $err_msg = (string) $first_group[0];
                }
            }
        }
        if ($err_msg === '') {
            $err_msg = 'LMS responded with HTTP ' . $code;
        }

        return [false, $err_msg, $code];
    }

    public static function send_phone_otp($phone, $allow_beta_code = false)
    {
        return self::request('otp/send', [
            'phone'           => $phone,
            'allow_beta_code' => (bool) $allow_beta_code,
        ], 15);
    }

    public static function verify_phone_otp($phone, $code, array $context = [])
    {
        return self::request('otp/verify', array_merge($context, [
            'phone' => $phone,
            'code'  => $code,
        ]), 15);
    }

    public static function sync_funnel_stage(array $data)
    {
        return self::request('funnel/stage', $data, 15);
    }

    public static function fetch_hub_students($search = '', $filter = 'all', $limit = 50)
    {
        return self::request('hub/students', [
            'search' => (string) $search,
            'filter' => (string) $filter,
            'limit'  => (int) $limit,
        ], 20);
    }

    public static function update_hub_student(array $data)
    {
        return self::request('hub/student/update', $data, 15);
    }

    public static function send_hub_reminder(array $data)
    {
        return self::request('hub/reminder', $data, 20);
    }
}

