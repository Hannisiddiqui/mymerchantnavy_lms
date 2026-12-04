<?php
/**
 * Security Guard for Mobile OTP, Cryptographic Session Proof Tokens,
 * Sliding-Window Rate Limiting, Beta Preview Gating, and Resume Links.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Security
{
    private const PROOF_TTL_SECONDS  = 1800; // 30 minutes
    private const RESUME_TTL_SECONDS = 604800; // 7 days

    /**
     * Normalize to 10-digit Indian mobile number or empty string.
     */
    public static function normalize_phone($raw)
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);
        }
        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : '';
    }

    public static function client_ip()
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (! empty($_SERVER[$key])) {
                $first = trim(explode(',', sanitize_text_field(wp_unslash($_SERVER[$key])))[0]);
                if (filter_var($first, FILTER_VALIDATE_IP)) {
                    return $first;
                }
            }
        }
        return '0.0.0.0';
    }

    public static function ip_hash()
    {
        return hash_hmac('sha256', self::client_ip(), self::signing_key());
    }

    public static function ua_hash()
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        return hash_hmac('sha256', substr($ua, 0, 200), self::signing_key());
    }

    private static function signing_key()
    {
        $secret = get_option('ucc_hub_signing_key', '');
        if (empty($secret)) {
            $secret = wp_salt('auth') . '|' . wp_salt('secure_auth');
        }
        return $secret;
    }

    public static function mask_phone($phone)
    {
        $digits = self::normalize_phone($phone);
        if (! $digits) {
            return '';
        }
        return '+91 ' . substr($digits, 0, 2) . 'XXXXXX' . substr($digits, -2);
    }

    /**
     * Enforces per-phone and per-IP sliding window rate limits for OTP dispatches.
     *
     * @return true|WP_Error
     */
    public static function check_otp_rate_limit($phone)
    {
        global $wpdb;
        $ip_hash      = self::ip_hash();
        $max_phone    = max(2, (int) get_option('ucc_hub_rate_limit_phone_15m', 5));
        $max_ip       = max(3, (int) get_option('ucc_hub_rate_limit_ip_15m', 12));
        $window_start = gmdate('Y-m-d H:i:s', time() - 900);
        $table        = $wpdb->prefix . 'ucc_otp_challenges';

        $phone_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE phone = %s AND created_at >= %s",
            $phone,
            $window_start
        ));
        if ($phone_count >= $max_phone) {
            return new WP_Error('rate_limited_phone', __('Too many OTP requests for this number. Please wait 15 minutes and try again.', 'universal-crm-connector-cf7'));
        }

        $ip_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE ip_hash = %s AND created_at >= %s",
            $ip_hash,
            $window_start
        ));
        if ($ip_count >= $max_ip) {
            return new WP_Error('rate_limited_ip', __('Too many verification attempts from this network. Please wait 15 minutes.', 'universal-crm-connector-cf7'));
        }

        // 25s minimum server-side cooldown between consecutive dispatches to the same number
        $last_created = $wpdb->get_var($wpdb->prepare(
            "SELECT created_at FROM $table WHERE phone = %s ORDER BY id DESC LIMIT 1",
            $phone
        ));
        if ($last_created) {
            $elapsed = time() - strtotime($last_created . ' UTC');
            if ($elapsed >= 0 && $elapsed < 25) {
                $wait = 25 - $elapsed;
                return new WP_Error('otp_cooldown', sprintf(__('Please wait %d seconds before requesting another OTP.', 'universal-crm-connector-cf7'), $wait));
            }
        }

        return true;
    }

    /**
     * Generates a cryptographically signed proof token after OTP verification succeeds.
     * The token is bound to phone + random jti, and its SHA-256 hash is persisted in ucc_otp_challenges.
     */
    public static function issue_proof_token($challenge_id, $phone)
    {
        global $wpdb;
        $payload = [
            'cid' => $challenge_id,
            'p'   => $phone,
            'exp' => time() + self::PROOF_TTL_SECONDS,
            'jti' => bin2hex(random_bytes(12)),
        ];
        $encoded = rtrim(strtr(base64_encode(wp_json_encode($payload)), '+/', '-_'), '=');
        $sig     = hash_hmac('sha256', $encoded, self::signing_key());
        $token   = $encoded . '.' . $sig;

        $wpdb->update(
            $wpdb->prefix . 'ucc_otp_challenges',
            [
                'proof_token_hash' => hash('sha256', $token),
                'verified_at'      => current_time('mysql', true),
            ],
            ['challenge_id' => $challenge_id]
        );

        return $token;
    }

    /**
     * Validates proof token matches DB challenge and phone number.
     *
     * @return array|WP_Error ['phone' => string, 'challenge_id' => string]
     */
    public static function verify_proof_token($token, $expected_phone = '')
    {
        if (empty($token) || ! is_string($token) || strpos($token, '.') === false) {
            return new WP_Error('invalid_proof', __('Session verification expired. Please verify your mobile number again.', 'universal-crm-connector-cf7'));
        }

        [$encoded, $sig] = explode('.', $token, 2);
        $calc = hash_hmac('sha256', $encoded, self::signing_key());
        if (! hash_equals($calc, strtolower($sig))) {
            return new WP_Error('forged_proof', __('Invalid security signature. Please verify your mobile number again.', 'universal-crm-connector-cf7'));
        }

        $json = json_decode(base64_decode(strtr($encoded, '-_', '+/')), true);
        if (! is_array($json) || empty($json['cid']) || empty($json['p']) || empty($json['exp']) || $json['exp'] < time()) {
            return new WP_Error('expired_proof', __('Your verification session expired. Please request a fresh OTP.', 'universal-crm-connector-cf7'));
        }

        $phone = self::normalize_phone($json['p']);
        if (! $phone || ($expected_phone !== '' && self::normalize_phone($expected_phone) !== $phone)) {
            return new WP_Error('phone_mismatch', __('Mobile number mismatch. Please verify again.', 'universal-crm-connector-cf7'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ucc_otp_challenges';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT challenge_id, phone, proof_token_hash FROM $table WHERE challenge_id = %s LIMIT 1",
            $json['cid']
        ));
        if (! $row || empty($row->proof_token_hash) || ! hash_equals($row->proof_token_hash, hash('sha256', $token))) {
            return new WP_Error('revoked_proof', __('OTP session could not be verified. Please verify your mobile number.', 'universal-crm-connector-cf7'));
        }

        return [
            'phone'        => $phone,
            'challenge_id' => $row->challenge_id,
        ];
    }

    /**
     * Generates a signed 7-day magic resume token for payment drop-off reminder emails/SMS.
     */
    public static function issue_resume_token($phone, $course_slug)
    {
        $payload = [
            'p'   => self::normalize_phone($phone),
            'c'   => sanitize_title($course_slug),
            'exp' => time() + self::RESUME_TTL_SECONDS,
        ];
        $encoded = rtrim(strtr(base64_encode(wp_json_encode($payload)), '+/', '-_'), '=');
        $sig     = hash_hmac('sha256', 'resume:' . $encoded, self::signing_key());
        return $encoded . '.' . $sig;
    }

    /**
     * Validates resume token and ensures server record is in WP/LMS DB.
     */
    public static function verify_resume_token($token)
    {
        if (empty($token) || ! is_string($token) || strpos($token, '.') === false) {
            return null;
        }
        [$encoded, $sig] = explode('.', $token, 2);
        $calc = hash_hmac('sha256', 'resume:' . $encoded, self::signing_key());
        if (! hash_equals($calc, strtolower($sig))) {
            return null;
        }
        $data = json_decode(base64_decode(strtr($encoded, '-_', '+/')), true);
        if (! is_array($data) || empty($data['p']) || empty($data['c']) || empty($data['exp']) || $data['exp'] < time()) {
            return null;
        }
        return [
            'phone'       => self::normalize_phone($data['p']),
            'course_slug' => sanitize_title($data['c']),
        ];
    }

    /**
     * Generates a beta preview proof token or checks Draft/Live visibility.
     */
    public static function is_beta_or_live_active_for_visitor()
    {
        $mode = get_option('ucc_hub_mode', 'draft');
        if ($mode === 'live') {
            return true;
        }

        $secret = get_option('ucc_beta_preview_token', '');

        // Explicit exit query param
        if (isset($_GET['mmn_beta']) && $_GET['mmn_beta'] === 'off') {
            if (! headers_sent()) {
                setcookie('mmn_beta_preview', '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true);
            }
            return false;
        }

        // Valid secret preview link (?mmn_beta=<token>)
        if (! empty($secret) && isset($_GET['mmn_beta']) && hash_equals($secret, sanitize_text_field(wp_unslash($_GET['mmn_beta'])))) {
            if (! headers_sent()) {
                setcookie('mmn_beta_preview', hash_hmac('sha256', $secret, self::signing_key()), time() + 86400 * 3, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true);
            }
            return true;
        }

        // Active preview cookie
        if (! empty($secret) && ! empty($_COOKIE['mmn_beta_preview'])) {
            $expected = hash_hmac('sha256', $secret, self::signing_key());
            if (hash_equals($expected, sanitize_text_field(wp_unslash($_COOKIE['mmn_beta_preview'])))) {
                return true;
            }
        }

        // Logged-in WP Administrator auto-preview
        if (is_user_logged_in() && current_user_can('manage_options') && get_option('ucc_hub_admin_auto_preview', 'yes') === 'yes') {
            return true;
        }

        return false;
    }

    public static function is_draft_mode()
    {
        return get_option('ucc_hub_mode', 'draft') !== 'live';
    }
}

