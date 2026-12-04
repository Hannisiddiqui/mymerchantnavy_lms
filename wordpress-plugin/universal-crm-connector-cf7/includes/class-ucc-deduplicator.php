<?php
/**
 * Smart Lead Deduplicator & Anti-Spam Rate Limiter for Contact Form 7.
 *
 * Prevents duplicate lead creation in Odoo / CRM when users submit the same form repeatedly on the same page.
 * Crucially, if the student submits on a DIFFERENT page (e.g. DNS IMU-CET vs GP Rating),
 * it is captured as a distinct, legitimate lead with its own page origin.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Deduplicator
{
    /**
     * Cache group prefix for WordPress transients
     */
    const TRANSIENT_PREFIX = 'ucc_dup_lead_';

    /**
     * Default deduplication window in seconds (2 hours = 7200s)
     */
    const DEFAULT_WINDOW_SECONDS = 7200;

    /**
     * Initialize hooks and frontend protections
     */
    public static function init()
    {
        // Enqueue frontend submit debouncing on public pages
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_frontend_protection'], 99);
    }

    /**
     * Check whether deduplication is globally active.
     * Filterable via 'ucc_deduplication_enabled'.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        $enabled = get_option('ucc_deduplication_enabled', 'yes') === 'yes';
        return (bool) apply_filters('ucc_deduplication_enabled', $enabled);
    }

    /**
     * Get deduplication time window in seconds.
     * Filterable via 'ucc_deduplication_window_seconds'.
     *
     * @return int Seconds (default: 7200 = 2 hours)
     */
    public static function get_window_seconds()
    {
        $window = (int) get_option('ucc_deduplication_window', self::DEFAULT_WINDOW_SECONDS);
        if ($window < 60) {
            $window = self::DEFAULT_WINDOW_SECONDS;
        }
        return (int) apply_filters('ucc_deduplication_window_seconds', $window);
    }

    /**
     * Extract normalized 10-digit phone number.
     *
     * @param string $phone
     * @return string
     */
    public static function normalize_phone($phone)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        // If length >= 10, take the last 10 digits (stripping country codes like +91 or 0)
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }
        return $digits;
    }

    /**
     * Extract normalized email.
     *
     * @param string $email
     * @return string
     */
    public static function normalize_email($email)
    {
        return strtolower(trim((string) $email));
    }

    /**
     * Extract normalized page path (ignoring query strings and protocol).
     * e.g. "https://mymerchantnavy.com/dns-imucet/?utm_source=fb" -> "/dns-imucet/"
     *
     * @param string $url
     * @return string
     */
    public static function normalize_page_path($url)
    {
        if (empty($url)) {
            return '/';
        }

        $parsed = wp_parse_url($url);
        $path = $parsed['path'] ?? '/';
        $path = '/' . trim($path, '/') . '/';
        return strtolower($path);
    }

    /**
     * Generate unique deduplication fingerprint.
     * Key is composed of: [Page Path] + [User Identifier (Phone or Email)] + [Form ID]
     *
     * @param string $page_url
     * @param string $phone
     * @param string $email
     * @param int    $form_id
     * @return string|false MD5/SHA256 fingerprint or false if no identifier available
     */
    public static function get_fingerprint($page_url, $phone, $email, $form_id = 0)
    {
        $norm_phone = self::normalize_phone($phone);
        $norm_email = self::normalize_email($email);

        // Require at least phone or email to track deduplication
        if (empty($norm_phone) && empty($norm_email)) {
            return false;
        }

        $norm_page = self::normalize_page_path($page_url);
        $id_token  = ! empty($norm_phone) ? 'p:' . $norm_phone : 'e:' . $norm_email;

        // Both phone and email included if both present to prevent evasion
        if (! empty($norm_phone) && ! empty($norm_email)) {
            $id_token = 'p:' . $norm_phone . '|e:' . $norm_email;
        }

        $raw_key = 'page:' . $norm_page . '|id:' . $id_token . '|form:' . (int) $form_id;

        return self::TRANSIENT_PREFIX . md5($raw_key);
    }

    /**
     * Check if this submission is a duplicate on the SAME page within the active window.
     *
     * @param string $page_url
     * @param string $phone
     * @param string $email
     * @param int    $form_id
     * @return array|false Returns cached submission info if duplicate, or false if new
     */
    public static function is_duplicate($page_url, $phone, $email, $form_id = 0)
    {
        if (! self::is_enabled()) {
            return false;
        }

        $fingerprint = self::get_fingerprint($page_url, $phone, $email, $form_id);
        if (! $fingerprint) {
            return false;
        }

        $cached = get_transient($fingerprint);
        if ($cached && is_array($cached)) {
            // Apply hook allowing custom overrides
            $is_dup = apply_filters('ucc_is_duplicate_lead', true, $cached, $page_url, $phone, $email);
            if ($is_dup) {
                do_action('ucc_duplicate_lead_detected', $cached, $page_url, $phone, $email);
                return $cached;
            }
        }

        return false;
    }

    /**
     * Record a successful lead submission in deduplication cache.
     *
     * @param string $page_url
     * @param string $phone
     * @param string $email
     * @param int    $form_id
     * @param int    $lead_id  Created CRM lead ID
     * @return bool
     */
    public static function record_submission($page_url, $phone, $email, $form_id = 0, $lead_id = 0)
    {
        $fingerprint = self::get_fingerprint($page_url, $phone, $email, $form_id);
        if (! $fingerprint) {
            return false;
        }

        $data = [
            'lead_id'      => $lead_id,
            'page_url'     => $page_url,
            'page_path'    => self::normalize_page_path($page_url),
            'phone'        => self::normalize_phone($phone),
            'email'        => self::normalize_email($email),
            'form_id'      => (int) $form_id,
            'timestamp'    => current_time('mysql'),
            'window_until' => time() + self::get_window_seconds(),
        ];

        return set_transient($fingerprint, $data, self::get_window_seconds());
    }

    /**
     * Inject lightweight JavaScript on frontend to debounce and disable submit button upon clicking,
     * preventing multiple simultaneous submissions from fast repeated clicks.
     */
    public static function enqueue_frontend_protection()
    {
        if (is_admin()) {
            return;
        }

        $script = <<<JS
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('form.wpcf7-form').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                var submitBtn = form.querySelector('input[type="submit"], button[type="submit"]');
                if (submitBtn) {
                    if (submitBtn.getAttribute('data-ucc-submitting') === 'true') {
                        e.preventDefault();
                        return false;
                    }
                    submitBtn.setAttribute('data-ucc-submitting', 'true');
                    submitBtn.style.opacity = '0.65';
                    submitBtn.style.pointerEvents = 'none';
                    if (submitBtn.tagName === 'INPUT') {
                        submitBtn.setAttribute('data-orig-val', submitBtn.value);
                        submitBtn.value = 'Submitting...';
                    }
                }
            });
        });

        // Re-enable submit button when CF7 completes or fails
        ['wpcf7submit', 'wpcf7mailsent', 'wpcf7mailfailed', 'wpcf7invalid', 'wpcf7spam'].forEach(function(evt) {
            document.addEventListener(evt, function(e) {
                var form = e.target;
                if (!form) return;
                var submitBtn = form.querySelector('input[type="submit"], button[type="submit"]');
                if (submitBtn) {
                    setTimeout(function() {
                        submitBtn.removeAttribute('data-ucc-submitting');
                        submitBtn.style.opacity = '';
                        submitBtn.style.pointerEvents = '';
                        var orig = submitBtn.getAttribute('data-orig-val');
                        if (orig && submitBtn.tagName === 'INPUT') {
                            submitBtn.value = orig;
                        }
                    }, 2000);
                }
            });
        });
    });
})();
JS;

        wp_add_inline_script('contact-form-7', $script);
    }
}

// Auto-initialize deduplicator
UCC_Deduplicator::init();

