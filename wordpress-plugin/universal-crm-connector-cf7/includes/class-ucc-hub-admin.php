<?php
/**
 * Unified WordPress + LMS + OTP Pass Onboarding & Drop-off Recovery Admin Module.
 * Renders the Pass OTP & Beta Control, Unified WP+LMS Student Hub, and Drop-off Reminders tabs
 * inside MMN Unified Hub, with nonces, capability checks, and masked secret handling.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Hub_Admin
{
    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        foreach ([
            'ucc_hub_toggle_mode'             => 'ajax_toggle_mode',
            'ucc_hub_regenerate_beta_token'   => 'ajax_regenerate_beta_token',
            'ucc_hub_save_general_settings'   => 'ajax_save_general_settings',
            'ucc_hub_save_page_rule'          => 'ajax_save_page_rule',
            'ucc_hub_delete_page_rule'        => 'ajax_delete_page_rule',
            'ucc_hub_save_reminder_settings'  => 'ajax_save_reminder_settings',
            'ucc_hub_send_manual_reminder'    => 'ajax_send_manual_reminder',
            'ucc_hub_sweep_reminders'         => 'ajax_sweep_reminders',
            'ucc_hub_update_student'          => 'ajax_update_student',
            'ucc_hub_fetch_students'          => 'ajax_fetch_students',
            'ucc_hub_save_pass_product'       => 'ajax_save_pass_product',
            'ucc_hub_delete_pass_product'     => 'ajax_delete_pass_product',
            'ucc_hub_clear_all_cache'         => 'ajax_clear_all_cache',
        ] as $action => $method) {
            add_action('wp_ajax_' . $action, [$this, $method]);
        }
    }

    private function guard_ajax()
    {
        check_ajax_referer('ucc_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'universal-crm-connector-cf7')], 403);
        }
    }

    // =========================================================================
    // AJAX Handlers
    // =========================================================================

    public function ajax_toggle_mode()
    {
        $this->guard_ajax();
        $mode = sanitize_key($_POST['mode'] ?? 'draft');
        if (! in_array($mode, ['draft', 'live'], true)) {
            $mode = 'draft';
        }
        update_option('ucc_hub_mode', $mode);

        wp_send_json_success([
            'mode'    => $mode,
            'message' => $mode === 'live'
                ? __('LIVE MODE ACTIVATED! Mobile OTP & Pass Funnel are now active for all public visitors.', 'universal-crm-connector-cf7')
                : __('Switched back to DRAFT / BETA MODE. Public visitors will NOT see the new OTP flow until you Go Live again.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_save_pass_product()
    {
        $this->guard_ajax();
        $pass_id = sanitize_title((string) ($_POST['pass_id'] ?? ''));
        $title   = sanitize_text_field((string) ($_POST['title'] ?? ''));
        $price   = is_numeric($_POST['price'] ?? '') ? (float) $_POST['price'] : -1;

        if ($pass_id === '' || $title === '' || $price < 0) {
            wp_send_json_error(['message' => __('Please provide a valid Pass ID, Course Title, and Price.', 'universal-crm-connector-cf7')], 422);
        }

        $raw   = (string) get_option('mmn_lms_products', '');
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $out   = [];
        $found = false;
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $trim));
            if ($parts[0] === $pass_id) {
                $out[] = $pass_id . ' | ' . $title . ' | ' . (int) round($price);
                $found = true;
            } else {
                $out[] = $trim;
            }
        }
        if (! $found) {
            $out[] = $pass_id . ' | ' . $title . ' | ' . (int) round($price);
        }
        update_option('mmn_lms_products', implode("\n", $out));

        wp_send_json_success([
            'message' => sprintf(__('Saved "%s" (₹%s) to Razorpay! Now set WordPress Product ID = %s in LMS Course settings.', 'universal-crm-connector-cf7'), $title, number_format($price, 0), $pass_id),
        ]);
    }

    public function ajax_delete_pass_product()
    {
        $this->guard_ajax();
        $pass_id = sanitize_title((string) ($_POST['pass_id'] ?? ''));
        if ($pass_id === '') {
            wp_send_json_error(['message' => __('Invalid Pass ID.', 'universal-crm-connector-cf7')], 422);
        }
        $raw   = (string) get_option('mmn_lms_products', '');
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $out   = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $trim));
            if ($parts[0] !== $pass_id) {
                $out[] = $trim;
            }
        }
        update_option('mmn_lms_products', implode("\n", $out));
        wp_send_json_success(['message' => sprintf(__('Removed "%s" from Razorpay passes.', 'universal-crm-connector-cf7'), $pass_id)]);
    }

    public function ajax_clear_all_cache()
    {
        $this->guard_ajax();
        global $wpdb;
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%' OR option_name LIKE '\_site\_transient\_%'");
        do_action('litespeed_purge_all');
        if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }
        wp_send_json_success([
            'message' => __('All WordPress, Transients, LiteSpeed & Elementor caches cleared!', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_regenerate_beta_token()
    {
        $this->guard_ajax();
        $token = wp_generate_password(24, false, false);
        update_option('ucc_beta_preview_token', $token);

        wp_send_json_success([
            'token'       => $token,
            'gp_url'      => add_query_arg('mmn_beta', $token, home_url('/gp-rating/')),
            'dns_url'     => add_query_arg('mmn_beta', $token, home_url('/dns-imucet/')),
            'home_url'    => add_query_arg('mmn_beta', $token, home_url('/')),
            'message'     => __('New private Beta preview link generated. Previous preview links are now invalidated.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_save_general_settings()
    {
        $this->guard_ajax();

        $admin_preview = ! empty($_POST['admin_auto_preview']) ? 'yes' : 'no';
        $global_otp    = ! empty($_POST['global_forms_otp']) ? 'yes' : 'no';
        $forms_channel = in_array(($_POST['forms_otp_channel'] ?? 'whatsapp'), ['whatsapp', 'email', 'both'], true)
            ? sanitize_key($_POST['forms_otp_channel'])
            : 'whatsapp';
        $beta_helper   = ! empty($_POST['otp_beta_helper']) ? 'yes' : 'no';
        $advance_ms    = max(500, min(5000, (int) ($_POST['auto_advance_ms'] ?? 2000)));
        $rate_phone    = max(2, min(30, (int) ($_POST['rate_limit_phone'] ?? 5)));
        $rate_ip       = max(3, min(100, (int) ($_POST['rate_limit_ip'] ?? 12)));

        update_option('ucc_hub_admin_auto_preview', $admin_preview);
        update_option('ucc_global_forms_otp_enabled', $global_otp);
        update_option('ucc_forms_otp_channel', $forms_channel);
        update_option('ucc_otp_beta_helper', $beta_helper);
        update_option('ucc_otp_auto_advance_ms', $advance_ms);
        update_option('ucc_hub_rate_limit_phone_15m', $rate_phone);
        update_option('ucc_hub_rate_limit_ip_15m', $rate_ip);

        $lms_api = esc_url_raw(trim((string) ($_POST['lms_api_url'] ?? '')));
        $lms_app = esc_url_raw(trim((string) ($_POST['lms_app_url'] ?? '')));
        $lms_sec = trim((string) ($_POST['lms_secret'] ?? ''));
        $rzp_id  = sanitize_text_field(wp_unslash($_POST['rzp_key_id'] ?? ''));
        $rzp_sec = trim((string) ($_POST['rzp_key_secret'] ?? ''));

        if ($lms_api !== '') {
            update_option('ucc_lms_api_url', rtrim($lms_api, '/'));
        }
        if ($lms_app !== '') {
            update_option('ucc_lms_app_url', rtrim($lms_app, '/'));
        }
        if ($lms_sec !== '') {
            update_option('ucc_lms_secret', $lms_sec);
        }
        if ($rzp_id !== '') {
            update_option('ucc_rzp_key_id', $rzp_id);
        }
        if ($rzp_sec !== '') {
            update_option('ucc_rzp_key_secret', $rzp_sec);
        }

        wp_send_json_success([
            'message' => __('Hub OTP, Security, and LMS/Razorpay settings saved.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_save_page_rule()
    {
        $this->guard_ajax();

        $page_id    = (int) ($_POST['page_id'] ?? 0);
        $page_slug  = sanitize_title(wp_unslash($_POST['page_slug'] ?? ''));
        $page_title = sanitize_text_field(wp_unslash($_POST['page_title'] ?? ''));

        if ($page_id > 0 && ($page_slug === '' || $page_title === '')) {
            $post = get_post($page_id);
            if ($post) {
                if ($page_slug === '') {
                    $page_slug = $post->post_name;
                }
                if ($page_title === '') {
                    $page_title = $post->post_title;
                }
            }
        }

        if ($page_id <= 0 && $page_slug === '') {
            wp_send_json_error(['message' => __('Please select a WordPress page or enter a page slug.', 'universal-crm-connector-cf7')]);
        }

        $course_title = sanitize_text_field(wp_unslash($_POST['course_title'] ?? ''));
        $course_slug  = sanitize_title(wp_unslash($_POST['course_slug'] ?? ''));
        $product_id   = sanitize_text_field(wp_unslash($_POST['product_id'] ?? ''));
        if ($course_title === '') {
            $course_title = ($page_title ?: ucwords(str_replace('-', ' ', $page_slug))) . ' Pass';
        }
        if ($course_slug === '') {
            $course_slug = sanitize_title($page_slug ?: $course_title) . '-pass';
        }
        if ($product_id === '') {
            $product_id = $course_slug;
        }

        $rule_id = sanitize_key($_POST['rule_id'] ?? '');
        if ($rule_id === '') {
            $rule_id = 'rule_' . str_replace('-', '_', $page_slug ?: ('page_' . $page_id));
        }

        $payment_mode = sanitize_key($_POST['payment_mode'] ?? 'both');
        if (! in_array($payment_mode, ['both', 'razorpay_inline', 'external_url'], true)) {
            $payment_mode = 'both';
        }

        $ext_url = esc_url_raw(trim((string) wp_unslash($_POST['external_payment_url'] ?? '')));
        $trigger_selector = sanitize_text_field(wp_unslash($_POST['trigger_selector'] ?? '[data-mnd-open], .mmn-start-prep'));
        if ($trigger_selector === '') {
            $trigger_selector = '[data-mnd-open], .mmn-start-prep';
        }

        $rules = get_option('ucc_page_pass_rules', []);
        if (! is_array($rules)) {
            $rules = [];
        }

        $rules[$rule_id] = [
            'id'                   => $rule_id,
            'enabled'              => ! empty($_POST['enabled']) ? 'yes' : 'no',
            'page_id'              => $page_id,
            'page_slug'            => $page_slug,
            'page_title'           => $page_title ?: $page_slug,
            'course_slug'          => $course_slug,
            'course_title'         => $course_title,
            'product_id'           => $product_id,
            'price'                => max(0, (float) ($_POST['price'] ?? 0)),
            'trigger_selector'     => $trigger_selector,
            'trigger_text'         => sanitize_text_field(wp_unslash($_POST['trigger_text'] ?? 'Start your preparation')),
            'match_all_triggers'   => ! empty($_POST['match_all_triggers']) ? 'yes' : 'no',
            'payment_mode'         => $payment_mode,
            'external_payment_url' => $ext_url,
            'require_email'        => ! empty($_POST['require_email']) ? 'yes' : 'no',
        ];

        update_option('ucc_page_pass_rules', $rules);

        wp_send_json_success([
            'rule'    => $rules[$rule_id],
            'message' => __('Page OTP & Razorpay Pass rule saved.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_delete_page_rule()
    {
        $this->guard_ajax();
        $rule_id = sanitize_key($_POST['rule_id'] ?? '');
        if ($rule_id === '') {
            wp_send_json_error(['message' => __('Missing rule ID.', 'universal-crm-connector-cf7')]);
        }
        $rules = get_option('ucc_page_pass_rules', []);
        if (is_array($rules) && isset($rules[$rule_id])) {
            unset($rules[$rule_id]);
            update_option('ucc_page_pass_rules', $rules);
        }
        wp_send_json_success(['message' => __('Page rule removed.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_save_reminder_settings()
    {
        $this->guard_ajax();

        $channel = sanitize_key($_POST['channel'] ?? 'both');
        if (! in_array($channel, ['both', 'email', 'sms'], true)) {
            $channel = 'both';
        }

        $settings = [
            'auto_enabled'  => ! empty($_POST['auto_enabled']) ? 'yes' : 'no',
            'delay_minutes' => max(5, min(1440, (int) ($_POST['delay_minutes'] ?? 30))),
            'channel'       => $channel,
            'max_reminders' => max(1, min(5, (int) ($_POST['max_reminders'] ?? 2))),
            'email_subject' => sanitize_text_field(wp_unslash($_POST['email_subject'] ?? '')),
            'email_body'    => wp_kses_post(wp_unslash($_POST['email_body'] ?? '')),
            'sms_template'  => sanitize_textarea_field(wp_unslash($_POST['sms_template'] ?? '')),
        ];

        update_option('ucc_reminder_settings', $settings);

        wp_send_json_success([
            'message' => __('Drop-off recovery reminder templates & schedule saved.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_send_manual_reminder()
    {
        $this->guard_ajax();

        $funnel_id = (int) ($_POST['funnel_id'] ?? 0);
        $lms_funnel_id = (int) ($_POST['lms_funnel_id'] ?? 0);
        $channel   = sanitize_key($_POST['channel'] ?? '');
        $subject   = sanitize_text_field(wp_unslash($_POST['subject'] ?? ''));
        $body      = wp_kses_post(wp_unslash($_POST['body'] ?? ''));
        $sms       = sanitize_textarea_field(wp_unslash($_POST['sms'] ?? ''));

        if ($funnel_id > 0) {
            $res = UCC_Reminders::send_for_funnel($funnel_id, $channel, $subject, $body, $sms);
            if (! empty($res['ok'])) {
                wp_send_json_success($res);
            }
            wp_send_json_error(['message' => $res['message'] ?? __('Reminder could not be sent.', 'universal-crm-connector-cf7')]);
        }

        if ($lms_funnel_id > 0 && UCC_LMS_Bridge::is_configured()) {
            [$ok, $data] = UCC_LMS_Bridge::send_hub_reminder([
                'funnel_id'  => $lms_funnel_id,
                'phone'      => UCC_Security::normalize_phone($_POST['phone'] ?? ''),
                'email'      => sanitize_email(wp_unslash($_POST['email'] ?? '')),
                'channel'    => $channel ?: 'both',
                'subject'    => $subject ?: 'You are one step away from your pass!',
                'email_html' => $body ?: '<p>You are one step away from activating your course pass on My Merchant Navy.</p>',
                'sms_text'   => $sms ?: 'You are 1 step away from completing your My Merchant Navy course pass.',
            ]);
            if ($ok) {
                wp_send_json_success(['message' => __('Reminder sent via LMS bridge.', 'universal-crm-connector-cf7'), 'data' => $data]);
            }
            wp_send_json_error(['message' => is_string($data) ? $data : __('LMS reminder failed.', 'universal-crm-connector-cf7')]);
        }

        wp_send_json_error(['message' => __('No funnel record selected.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_sweep_reminders()
    {
        $this->guard_ajax();
        $res = UCC_Reminders::run_auto_recovery_sweep(true);
        wp_send_json_success([
            'checked' => (int) ($res['checked'] ?? 0),
            'sent'    => (int) ($res['sent'] ?? 0),
            'message' => sprintf(
                __('Recovery sweep complete: checked %1$d drop-offs, delivered %2$d reminders.', 'universal-crm-connector-cf7'),
                (int) ($res['checked'] ?? 0),
                (int) ($res['sent'] ?? 0)
            ),
        ]);
    }

    public function ajax_update_student()
    {
        $this->guard_ajax();

        global $wpdb;
        $table     = $wpdb->prefix . 'ucc_student_funnels';
        $funnel_id     = (int) ($_POST['funnel_id'] ?? 0);
        $lms_funnel_id = (int) ($_POST['lms_funnel_id'] ?? 0);
        $lms_id        = (int) ($_POST['lms_user_id'] ?? 0);
        $phone         = UCC_Security::normalize_phone($_POST['phone'] ?? '');
        $name          = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email         = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $city          = sanitize_text_field(wp_unslash($_POST['city'] ?? ''));
        $age           = ! empty($_POST['age']) ? max(14, min(60, (int) $_POST['age'])) : null;

        if ($phone === '' && $funnel_id <= 0 && $lms_id <= 0) {
            wp_send_json_error(['message' => __('Missing student identifier.', 'universal-crm-connector-cf7')]);
        }

        $wp_updated = 0;
        $update_fields = array_filter([
            'name'  => $name ?: null,
            'email' => is_email($email) ? $email : null,
            'city'  => $city ?: null,
        ], function ($v) {
            return $v !== null;
        });
        if ($age !== null) {
            $update_fields['age'] = $age;
        }

        if ($funnel_id > 0 && ! empty($update_fields)) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $funnel_id));
            if ($row) {
                $wpdb->update($table, $update_fields, ['id' => $funnel_id]);
                $wp_updated++;
                if ($phone === '') {
                    $phone = $row->phone;
                }
                if ($lms_id <= 0 && (int) $row->lms_user_id > 0) {
                    $lms_id = (int) $row->lms_user_id;
                }
                if ($lms_funnel_id <= 0 && (int) $row->lms_funnel_id > 0) {
                    $lms_funnel_id = (int) $row->lms_funnel_id;
                }
                if ((int) $row->wp_user_id > 0) {
                    $wp_user_args = ['ID' => (int) $row->wp_user_id];
                    if ($name !== '') {
                        $wp_user_args['display_name'] = $name;
                    }
                    wp_update_user($wp_user_args);
                    if ($city !== '') {
                        update_user_meta((int) $row->wp_user_id, 'city', $city);
                    }
                    if ($age !== null) {
                        update_user_meta((int) $row->wp_user_id, 'age', $age);
                    }
                }
            }
        }

        // Propagate profile changes to sibling WP funnel rows for the same phone
        if ($phone !== '' && ! empty($update_fields)) {
            $wpdb->update($table, $update_fields, ['phone' => $phone]);
        }

        $lms_msg = '';
        if (UCC_LMS_Bridge::is_configured() && ($lms_id > 0 || $phone !== '')) {
            [$ok, $res] = UCC_LMS_Bridge::update_hub_student([
                'student_id' => $lms_id ?: null,
                'funnel_id'  => $lms_funnel_id ?: null,
                'phone'      => $phone ?: null,
                'name'       => $name ?: null,
                'email'      => is_email($email) ? $email : null,
                'city'       => $city ?: null,
                'age'        => $age,
            ]);
            $lms_msg = $ok
                ? __(' + Synced to LMS.', 'universal-crm-connector-cf7')
                : ' ' . sprintf(__('(WP saved; LMS note: %s)', 'universal-crm-connector-cf7'), is_string($res) ? $res : 'sync skipped');
        }

        wp_send_json_success([
            'message' => __('Student profile updated in WordPress', 'universal-crm-connector-cf7') . $lms_msg,
        ]);
    }

    public function ajax_fetch_students()
    {
        $this->guard_ajax();
        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $filter = sanitize_key($_POST['filter'] ?? 'all');
        $rows   = $this->build_unified_rows($search, $filter, 80);

        wp_send_json_success([
            'rows' => $rows,
        ]);
    }

    // =========================================================================
    // Tab 1: Pass OTP, Per-Page Controls & Beta/Live Mode
    // =========================================================================

    public function render_tab_pass_otp()
    {
        $is_draft       = UCC_Security::is_draft_mode();
        $beta_token     = get_option('ucc_beta_preview_token', '');
        $gp_beta_url    = add_query_arg('mmn_beta', $beta_token, home_url('/gp-rating/'));
        $dns_beta_url   = add_query_arg('mmn_beta', $beta_token, home_url('/dns-imucet/'));
        $home_beta_url  = add_query_arg('mmn_beta', $beta_token, home_url('/'));

        $rules          = get_option('ucc_page_pass_rules', []);
        if (! is_array($rules)) {
            $rules = [];
        }
        $wp_pages = get_pages([
            'post_status' => ['publish', 'draft', 'private'],
            'sort_column' => 'post_title',
        ]);

        $admin_auto_preview = get_option('ucc_hub_admin_auto_preview', 'yes') === 'yes';
        $global_forms_otp   = get_option('ucc_global_forms_otp_enabled', 'yes') === 'yes';
        $forms_otp_channel  = get_option('ucc_forms_otp_channel', 'whatsapp');
        $otp_beta_helper    = get_option('ucc_otp_beta_helper', 'yes') === 'yes';
        $auto_advance_ms    = (int) get_option('ucc_otp_auto_advance_ms', 2000);
        $rate_phone         = (int) get_option('ucc_hub_rate_limit_phone_15m', 5);
        $rate_ip            = (int) get_option('ucc_hub_rate_limit_ip_15m', 12);

        $lms_api_url = UCC_LMS_Bridge::get_api_url();
        $lms_app_url = UCC_LMS_Bridge::get_app_url();
        $has_lms_sec = UCC_LMS_Bridge::get_secret() !== '';
        $rzp_key_id  = trim((string) get_option('ucc_rzp_key_id', '')) ?: trim((string) get_option('mmn_lms_rzp_key_id', ''));
        $has_rzp_sec = (trim((string) get_option('ucc_rzp_key_secret', '')) ?: trim((string) get_option('mmn_lms_rzp_key_secret', ''))) !== '';
        ?>
        <style>
            .ucc-hub-banner{border-radius:14px;padding:22px 24px;margin-bottom:22px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:18px;border:1px solid #cbd5e1;background:#fff}
            .ucc-hub-banner.is-draft{background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%);border-color:#f59e0b}
            .ucc-hub-banner.is-live{background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%);border-color:#10b981}
            .ucc-hub-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em}
            .ucc-hub-pill.draft{background:#f59e0b;color:#fff}
            .ucc-hub-pill.live{background:#059669;color:#fff}
            .ucc-hub-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 18px;border-radius:9px;font-weight:700;font-size:13.5px;border:none;cursor:pointer;text-decoration:none;transition:all .15s}
            .ucc-hub-btn-live{background:#059669;color:#fff;box-shadow:0 4px 12px rgba(5,150,105,.25)}
            .ucc-hub-btn-live:hover{background:#047857;color:#fff}
            .ucc-hub-btn-draft{background:#d97706;color:#fff}
            .ucc-hub-btn-primary{background:#2563eb;color:#fff}
            .ucc-hub-btn-primary:hover{background:#1d4ed8;color:#fff}
            .ucc-hub-btn-ghost{background:#f1f5f9;color:#334155;border:1px solid #cbd5e1}
            .ucc-hub-btn-ghost:hover{background:#e2e8f0;color:#0f172a}
            .ucc-hub-btn-danger{background:#fee2e2;color:#b91c1c;border:1px solid #fca5a5}
            .ucc-hub-preview-box{background:#fff;border:1px dashed #d97706;border-radius:10px;padding:14px 16px;margin-bottom:22px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
            .ucc-hub-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:#f8fafc;border:1px solid #e2e8f0;padding:6px 10px;border-radius:6px;font-size:12.5px;color:#0f172a;max-width:440px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle}
            .ucc-hub-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
            @media(max-width:960px){.ucc-hub-grid{grid-template-columns:1fr}}
            .ucc-hub-field label{display:block;font-weight:600;font-size:13px;color:#1e293b;margin-bottom:5px}
            .ucc-hub-field input[type="text"],.ucc-hub-field input[type="url"],.ucc-hub-field input[type="number"],.ucc-hub-field input[type="password"],.ucc-hub-field select,.ucc-hub-field textarea{width:100%;padding:8px 11px;border:1px solid #cbd5e1;border-radius:8px;font-size:13.5px;background:#fff}
            .ucc-hub-hint{font-size:12px;color:#64748b;margin-top:4px}
            .ucc-hub-notice{display:none;padding:11px 15px;border-radius:9px;margin-bottom:16px;font-weight:600;font-size:13.5px}
            .ucc-hub-notice.ok{display:block;background:#ecfdf5;color:#065f46;border:1px solid #6ee7b7}
            .ucc-hub-notice.err{display:block;background:#fef2f2;color:#991b1b;border:1px solid #fca5a5}
            .ucc-stage-pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700}
            .ucc-stage-drop{background:#fee2e2;color:#b91c1c}
            .ucc-stage-paid{background:#dcfce7;color:#166534}
            .ucc-stage-mid{background:#dbeafe;color:#1e40af}
            .ucc-hub-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:99999;align-items:center;justify-content:center;padding:20px}
            .ucc-hub-modal-bg.open{display:flex}
            .ucc-hub-modal{background:#fff;border-radius:14px;max-width:560px;width:100%;padding:24px;box-shadow:0 20px 50px rgba(15,23,42,.25);max-height:90vh;overflow-y:auto}
        </style>

        <div id="uccHubGlobalNotice" class="ucc-hub-notice"></div>

        <!-- 1. Draft / Beta Sandbox vs 1-Click Live Banner -->
        <div class="ucc-hub-banner <?php echo $is_draft ? 'is-draft' : 'is-live'; ?>" id="uccHubModeBanner">
            <div style="max-width:720px;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                    <span class="ucc-hub-pill <?php echo $is_draft ? 'draft' : 'live'; ?>">
                        <?php echo $is_draft ? 'Beta / Draft Mode (Safe Sandbox)' : 'Live Production Mode'; ?>
                    </span>
                    <span style="font-size:13px;color:#475569;font-weight:600;">
                        <?php echo $is_draft
                            ? esc_html__('Public visitors currently see ZERO changes — test first using your preview links below.', 'universal-crm-connector-cf7')
                            : esc_html__('OTP Verification & Per-Page Pass Checkouts are LIVE for all website visitors.', 'universal-crm-connector-cf7'); ?>
                    </span>
                </div>
                <h2 style="margin:0 0 6px;font-size:18px;color:#0f172a;">
                    <?php echo $is_draft
                        ? esc_html__('Test Safely in Draft/Beta Before Deploying Live', 'universal-crm-connector-cf7')
                        : esc_html__('Unified WordPress + LMS OTP Checkout is LIVE', 'universal-crm-connector-cf7'); ?>
                </h2>
                <p style="margin:0;font-size:13.5px;color:#334155;">
                    <?php esc_html_e('Verify the 2-second mobile OTP auto-advance, returning-student auto-resume, Razorpay Pass launch, and Odoo + LMS sync in an incognito tab via the Beta URL — then deploy with 1 click.', 'universal-crm-connector-cf7'); ?>
                </p>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <button type="button" id="uccBtnClearAllCache" class="ucc-hub-btn ucc-hub-btn-ghost" title="Clear WordPress, LiteSpeed, Transients &amp; Elementor cache">
                    &#129529; <?php esc_html_e('Clear All WP Cache', 'universal-crm-connector-cf7'); ?>
                </button>
                <?php if ($is_draft) : ?>
                    <button type="button" id="uccBtnToggleHubMode" data-next-mode="live" class="ucc-hub-btn ucc-hub-btn-live">
                        &#10003; <?php esc_html_e('Deploy Live in 1 Click', 'universal-crm-connector-cf7'); ?>
                    </button>
                <?php else : ?>
                    <button type="button" id="uccBtnToggleHubMode" data-next-mode="draft" class="ucc-hub-btn ucc-hub-btn-draft">
                        &#9208; <?php esc_html_e('Switch Back to Draft / Beta', 'universal-crm-connector-cf7'); ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Preview Links Strip -->
        <div class="ucc-hub-preview-box">
            <div style="flex:1 1 540px;">
                <strong style="display:block;font-size:13.5px;color:#0f172a;margin-bottom:6px;">
                    <?php esc_html_e('Private Beta / Incognito Testing Links:', 'universal-crm-connector-cf7'); ?>
                </strong>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:6px;">
                    <a href="<?php echo esc_url($gp_beta_url); ?>" target="_blank" class="ucc-hub-btn ucc-hub-btn-ghost" style="padding:6px 12px;font-size:12.5px;">
                        &#128279; <?php esc_html_e('Test GP Rating (/gp-rating/)', 'universal-crm-connector-cf7'); ?>
                    </a>
                    <a href="<?php echo esc_url($dns_beta_url); ?>" target="_blank" class="ucc-hub-btn ucc-hub-btn-ghost" style="padding:6px 12px;font-size:12.5px;">
                        &#128279; <?php esc_html_e('Test DNS IMUCET (/dns-imucet/)', 'universal-crm-connector-cf7'); ?>
                    </a>
                    <span class="ucc-hub-code" id="uccBetaPreviewCode"><?php echo esc_html($home_beta_url); ?></span>
                    <button type="button" class="button button-small" id="uccCopyBetaUrlBtn" data-copy-target="#uccBetaPreviewCode">
                        <?php esc_html_e('Copy URL', 'universal-crm-connector-cf7'); ?>
                    </button>
                </div>
            </div>
            <div>
                <button type="button" class="button" id="uccRegenBetaBtn">
                    &#8635; <?php esc_html_e('Regenerate Private Token', 'universal-crm-connector-cf7'); ?>
                </button>
            </div>
        </div>

        <!-- Easy Non-Technical Interactive Razorpay & Custom Pass Page Builder -->
        <?php
        $raw_products = (string) get_option('mmn_lms_products', '');
        $parsed_products = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw_products) as $line) {
            $part = array_map('trim', explode('|', $line));
            if (count($part) >= 3 && $part[0] !== '' && is_numeric($part[2])) {
                $parsed_products[$part[0]] = [
                    'id'    => $part[0],
                    'title' => $part[1],
                    'price' => (float) $part[2],
                ];
            }
        }
        ?>
        <div class="ucc-box" style="margin-bottom:22px;background:#f8fafc;border:1px solid #cbd5e1;border-left:4px solid #2563eb;border-radius:10px;padding:20px 22px;">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;">
                <div>
                    <h2 style="margin:0;font-size:17px;color:#0f172a;">&#128216; <?php esc_html_e('Easy Razorpay & Custom Pass Page Builder (No Coding Needed)', 'universal-crm-connector-cf7'); ?></h2>
                    <p style="margin:4px 0 0;font-size:13px;color:#475569;">
                        <?php esc_html_e('Created a new course or mock test in LMS? Add it below in 1 click, then paste the generated button into your custom Pass HTML page.', 'universal-crm-connector-cf7'); ?>
                    </p>
                </div>
                <a href="<?php echo esc_url(admin_url('options-general.php?page=mmn-lms-sync')); ?>" class="button" style="font-weight:600;">
                    <?php esc_html_e('Advanced: Settings → LMS link', 'universal-crm-connector-cf7'); ?> &rarr;
                </a>
            </div>

            <div class="ucc-hub-grid" style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:16px;">
                <div>
                    <div class="ucc-hub-field" style="margin-bottom:10px;">
                        <label for="ucc_quick_pass_title"><?php esc_html_e('1. Course / Pass Name', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" id="ucc_quick_pass_title" placeholder="e.g. IMU CET Mock Tests 2027">
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">
                        <div class="ucc-hub-field">
                            <label for="ucc_quick_pass_id"><?php esc_html_e('2. Pass ID (auto-filled)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" id="ucc_quick_pass_id" placeholder="e.g. imu-cet-mock-2027-pass">
                        </div>
                        <div class="ucc-hub-field">
                            <label for="ucc_quick_pass_price"><?php esc_html_e('3. Price (INR ₹)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" id="ucc_quick_pass_price" min="0" step="1" placeholder="1499">
                        </div>
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label for="ucc_quick_pass_btn_label"><?php esc_html_e('4. Button Text (Optional)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" id="ucc_quick_pass_btn_label" value="Get Mock Test Bundle Now →">
                    </div>
                    <button type="button" id="uccSaveQuickPassBtn" class="ucc-hub-btn ucc-hub-btn-primary">
                        &#10003; <?php esc_html_e('Save Pass to Razorpay', 'universal-crm-connector-cf7'); ?>
                    </button>
                </div>

                <div style="display:flex;flex-direction:column;justify-content:space-between;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;">
                    <div>
                        <strong style="display:block;font-size:13px;color:#0f172a;margin-bottom:6px;"><?php esc_html_e('How to put this on your Custom Coded Pass Page:', 'universal-crm-connector-cf7'); ?></strong>
                        <ol style="margin:0 0 12px;padding-left:18px;font-size:12.5px;line-height:1.6;color:#334155;">
                            <li><?php esc_html_e('Click "Save Pass to Razorpay" on the left.', 'universal-crm-connector-cf7'); ?></li>
                            <li><?php esc_html_e('In LMS Admin (api.mymerchantnavy.com) → Edit Course → set "WordPress Product ID" to the exact Pass ID.', 'universal-crm-connector-cf7'); ?></li>
                            <li><?php esc_html_e('Paste this button HTML into your Pass card (keep class="... mmn-buy" and data-product="..."):', 'universal-crm-connector-cf7'); ?></li>
                        </ol>
                        <textarea id="uccQuickPassHtmlPreview" readonly rows="2" style="width:100%;font-family:ui-monospace,monospace;font-size:12px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:8px;color:#0f172a;">&lt;button type="button" class="cta-btn mmn-buy" data-product="imu-cet-mock-2027-pass"&gt;Get Mock Test Bundle Now →&lt;/button&gt;</textarea>
                    </div>
                    <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
                        <button type="button" class="button ucc-copy-text-btn" data-copy-el="#uccQuickPassHtmlPreview">&#128203; <?php esc_html_e('Copy HTML Button', 'universal-crm-connector-cf7'); ?></button>
                        <button type="button" class="button ucc-copy-shortcode-btn">&#128203; <?php esc_html_e('Copy [mmn_buy] Shortcode', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </div>
            </div>

            <?php if (! empty($parsed_products)) : ?>
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;overflow-x:auto;">
                    <table class="widefat striped" style="border:0;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Pass ID (set this in LMS Course)', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Course / Pass Title', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Razorpay Price', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Quick Copy for Custom Pass Page', 'universal-crm-connector-cf7'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($parsed_products as $prod) :
                                $btn_html = '<button type="button" class="cta-btn mmn-buy" data-product="' . esc_attr($prod['id']) . '">Get Online Pass →</button>';
                                $sc_text  = '[mmn_buy product="' . esc_attr($prod['id']) . '" text="Get Online Pass →"]';
                            ?>
                                <tr>
                                    <td><code><?php echo esc_html($prod['id']); ?></code></td>
                                    <td><strong><?php echo esc_html($prod['title']); ?></strong></td>
                                    <td><strong>&#8377;<?php echo esc_html(number_format($prod['price'], 0)); ?></strong></td>
                                    <td style="display:flex;gap:6px;flex-wrap:wrap;">
                                        <button type="button" class="button button-small ucc-copy-raw" data-raw="<?php echo esc_attr($btn_html); ?>">Copy HTML Button</button>
                                        <button type="button" class="button button-small ucc-copy-raw" data-raw="<?php echo esc_attr($sc_text); ?>">Copy Shortcode</button>
                                        <button type="button" class="button button-small ucc-delete-pass-btn" data-pass-id="<?php echo esc_attr($prod['id']); ?>" style="color:#b91c1c;">Remove</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div style="margin-top:14px;padding:12px 14px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
                <div style="font-size:12.5px;color:#065f46;">
                    <strong>&#9889; <?php esc_html_e('Beta WhatsApp / Mobile OTP Login Ready:', 'universal-crm-connector-cf7'); ?></strong>
                    <?php esc_html_e('Use shortcode', 'universal-crm-connector-cf7'); ?> <code>[mmn_beta_otp_login]</code>
                    <?php esc_html_e('on any WordPress page (LMS also has the Beta WhatsApp/Mobile OTP tab active at /login).', 'universal-crm-connector-cf7'); ?>
                </div>
                <button type="button" class="button button-small ucc-copy-raw" data-raw="[mmn_beta_otp_login]">Copy [mmn_beta_otp_login]</button>
            </div>
        </div>

        <!-- 2. Per-Page Pass Rules Table & Editor -->
        <div class="ucc-box" style="margin-bottom:22px;">
            <div class="ucc-box-head">
                <div>
                    <h2 style="margin:0;"><?php esc_html_e('Per-Page "Start Your Preparation" Pass & OTP Rules', 'universal-crm-connector-cf7'); ?></h2>
                    <p style="margin:4px 0 0;font-size:12.5px;color:#64748b;">
                        <?php esc_html_e('Choose which pages open the Mobile OTP -> Saved Profile Check -> Razorpay Pass flow when students click the trigger button.', 'universal-crm-connector-cf7'); ?>
                    </p>
                </div>
                <button type="button" class="ucc-hub-btn ucc-hub-btn-primary" id="uccBtnNewPageRule">
                    + <?php esc_html_e('Add New Page Rule', 'universal-crm-connector-cf7'); ?>
                </button>
            </div>
            <div style="overflow-x:auto;">
                <table class="widefat striped" id="uccPageRulesTable">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('WordPress Page', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Trigger Button', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Course Pass / Product ID', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Price', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Checkout Mode', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Status', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Actions', 'universal-crm-connector-cf7'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rules)) : ?>
                        <tr><td colspan="7"><?php esc_html_e('No page rules configured yet.', 'universal-crm-connector-cf7'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($rules as $rid => $r) :
                            $r_preview = add_query_arg('mmn_beta', $beta_token, $r['page_id'] ? get_permalink((int) $r['page_id']) : home_url('/' . ($r['page_slug'] ?? '') . '/'));
                            $is_on     = ($r['enabled'] ?? 'yes') === 'yes';
                        ?>
                        <tr data-rule-id="<?php echo esc_attr($rid); ?>">
                            <td>
                                <strong><?php echo esc_html($r['page_title'] ?? $r['page_slug'] ?? $rid); ?></strong><br>
                                <code style="font-size:11.5px;">/<?php echo esc_html($r['page_slug'] ?? ''); ?>/</code>
                                <?php if (! empty($r['page_id'])) : ?>
                                    <span style="color:#64748b;font-size:11.5px;">(ID #<?php echo (int) $r['page_id']; ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code><?php echo esc_html($r['trigger_selector'] ?? '[data-mnd-open]'); ?></code><br>
                                <span style="font-size:12px;color:#475569;">Text: &ldquo;<?php echo esc_html($r['trigger_text'] ?? 'Start your preparation'); ?>&rdquo;</span>
                            </td>
                            <td>
                                <strong><?php echo esc_html($r['course_title'] ?? ''); ?></strong><br>
                                <code style="font-size:11.5px;"><?php echo esc_html($r['product_id'] ?? $r['course_slug'] ?? ''); ?></code>
                            </td>
                            <td><strong>&#8377;<?php echo esc_html(number_format_i18n((float) ($r['price'] ?? 0))); ?></strong></td>
                            <td>
                                <?php
                                $pm = $r['payment_mode'] ?? 'both';
                                if ($pm === 'external_url') {
                                    echo '<span class="ucc-stage-pill ucc-stage-mid">External URL</span>';
                                } elseif ($pm === 'razorpay_inline') {
                                    echo '<span class="ucc-stage-pill ucc-stage-paid">Inline Razorpay</span>';
                                } else {
                                    echo '<span class="ucc-stage-pill ucc-stage-paid">Razorpay + External Fallback</span>';
                                }
                                if (! empty($r['external_payment_url'])) {
                                    echo '<br><a href="' . esc_url($r['external_payment_url']) . '" target="_blank" style="font-size:11.5px;">Open Payment Link &nearr;</a>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php echo $is_on
                                    ? '<span class="ucc-stage-pill ucc-stage-paid">Enabled</span>'
                                    : '<span class="ucc-stage-pill ucc-stage-drop">Paused</span>'; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <a href="<?php echo esc_url($r_preview); ?>" target="_blank" class="button button-small"><?php esc_html_e('Beta Test', 'universal-crm-connector-cf7'); ?></a>
                                <button type="button" class="button button-small ucc-edit-rule-btn"
                                    data-rule="<?php echo esc_attr(wp_json_encode($r)); ?>">
                                    <?php esc_html_e('Edit', 'universal-crm-connector-cf7'); ?>
                                </button>
                                <button type="button" class="button button-small button-link-delete ucc-delete-rule-btn"
                                    data-rule-id="<?php echo esc_attr($rid); ?>">
                                    <?php esc_html_e('Delete', 'universal-crm-connector-cf7'); ?>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Add/Edit Rule Form -->
            <div style="margin-top:20px;padding:18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;" id="uccPageRuleEditorBox">
                <h3 style="margin:0 0 14px;" id="uccRuleFormHeading"><?php esc_html_e('Add / Edit Page Pass Rule', 'universal-crm-connector-cf7'); ?></h3>
                <form id="uccPageRuleForm">
                    <input type="hidden" name="rule_id" id="ucc_rule_id" value="">
                    <div class="ucc-hub-grid">
                        <div class="ucc-hub-field">
                            <label for="ucc_rule_page_select"><?php esc_html_e('Select Existing WordPress Page', 'universal-crm-connector-cf7'); ?></label>
                            <select id="ucc_rule_page_select">
                                <option value=""><?php esc_html_e('-- Custom / Enter Page ID or Slug Manually --', 'universal-crm-connector-cf7'); ?></option>
                                <?php foreach ($wp_pages as $p) : ?>
                                    <option value="<?php echo (int) $p->ID; ?>" data-slug="<?php echo esc_attr($p->post_name); ?>" data-title="<?php echo esc_attr($p->post_title); ?>">
                                        <?php echo esc_html($p->post_title . ' (/' . $p->post_name . '/ - #' . $p->ID . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ucc-hub-field" style="display:grid;grid-template-columns:100px 1fr 1fr;gap:10px;">
                            <div>
                                <label for="ucc_rule_page_id"><?php esc_html_e('Page ID', 'universal-crm-connector-cf7'); ?></label>
                                <input type="number" name="page_id" id="ucc_rule_page_id" min="0" placeholder="9741">
                            </div>
                            <div>
                                <label for="ucc_rule_page_slug"><?php esc_html_e('Page Slug *', 'universal-crm-connector-cf7'); ?></label>
                                <input type="text" name="page_slug" id="ucc_rule_page_slug" placeholder="gp-rating" required>
                            </div>
                            <div>
                                <label for="ucc_rule_page_title"><?php esc_html_e('Page Title', 'universal-crm-connector-cf7'); ?></label>
                                <input type="text" name="page_title" id="ucc_rule_page_title" placeholder="G.P Rating">
                            </div>
                        </div>

                        <div class="ucc-hub-field">
                            <label for="ucc_rule_course_title"><?php esc_html_e('Pass / Course Title (shown in Popup & Emails) *', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="course_title" id="ucc_rule_course_title" placeholder="GP Rating Foundation Pass" required>
                        </div>
                        <div class="ucc-hub-field" style="display:grid;grid-template-columns:1fr 1fr 120px;gap:10px;">
                            <div>
                                <label for="ucc_rule_course_slug"><?php esc_html_e('Funnel Course Slug *', 'universal-crm-connector-cf7'); ?></label>
                                <input type="text" name="course_slug" id="ucc_rule_course_slug" placeholder="gp-rating-pass" required>
                            </div>
                            <div>
                                <label for="ucc_rule_product_id"><?php esc_html_e('LMS Product Slug *', 'universal-crm-connector-cf7'); ?></label>
                                <input type="text" name="product_id" id="ucc_rule_product_id" placeholder="gp-rating-pass" required>
                            </div>
                            <div>
                                <label for="ucc_rule_price"><?php esc_html_e('Price (INR)', 'universal-crm-connector-cf7'); ?></label>
                                <input type="number" name="price" id="ucc_rule_price" min="0" step="1" value="2999">
                            </div>
                        </div>

                        <div class="ucc-hub-field">
                            <label for="ucc_rule_trigger_selector"><?php esc_html_e('Click Trigger CSS Selector', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="trigger_selector" id="ucc_rule_trigger_selector" value="[data-mnd-open], .mmn-start-prep">
                            <div class="ucc-hub-hint"><?php esc_html_e('Matches Hero "Start your preparation" button without editing Elementor.', 'universal-crm-connector-cf7'); ?></div>
                        </div>
                        <div class="ucc-hub-field">
                            <label for="ucc_rule_trigger_text"><?php esc_html_e('Button Text Match (optional)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="trigger_text" id="ucc_rule_trigger_text" value="Start your preparation">
                            <div class="ucc-hub-hint">
                                <label style="font-weight:500;"><input type="checkbox" name="match_all_triggers" id="ucc_rule_match_all" value="1"> <?php esc_html_e('Intercept ALL matching buttons on page regardless of label', 'universal-crm-connector-cf7'); ?></label>
                            </div>
                        </div>

                        <div class="ucc-hub-field">
                            <label for="ucc_rule_payment_mode"><?php esc_html_e('Payment Checkout Mode', 'universal-crm-connector-cf7'); ?></label>
                            <select name="payment_mode" id="ucc_rule_payment_mode">
                                <option value="both"><?php esc_html_e('Inline Razorpay Popup + External URL (Recommended)', 'universal-crm-connector-cf7'); ?></option>
                                <option value="razorpay_inline"><?php esc_html_e('Built-in Razorpay Checkout Only', 'universal-crm-connector-cf7'); ?></option>
                                <option value="external_url"><?php esc_html_e('Custom Razorpay Page URL Only', 'universal-crm-connector-cf7'); ?></option>
                            </select>
                        </div>
                        <div class="ucc-hub-field">
                            <label for="ucc_rule_ext_url"><?php esc_html_e('External Razorpay Payment Page URL (optional)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="url" name="external_payment_url" id="ucc_rule_ext_url" placeholder="https://pages.razorpay.com/pl_...">
                        </div>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;margin-top:16px;">
                        <label style="font-weight:600;"><input type="checkbox" name="enabled" id="ucc_rule_enabled" value="1" checked> <?php esc_html_e('Enable rule on this page', 'universal-crm-connector-cf7'); ?></label>
                        <label style="font-weight:600;"><input type="checkbox" name="require_email" id="ucc_rule_require_email" value="1" checked> <?php esc_html_e('Require Email (needed for auto drop-off recovery emails)', 'universal-crm-connector-cf7'); ?></label>
                        <button type="submit" class="ucc-hub-btn ucc-hub-btn-primary"><?php esc_html_e('Save Page Rule', 'universal-crm-connector-cf7'); ?></button>
                        <button type="button" class="button" id="uccResetRuleBtn"><?php esc_html_e('Clear / New', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 3. All-Forms OTP, 2s Timer, Rate Limits & LMS/Razorpay Credentials -->
        <div class="ucc-box">
            <div class="ucc-box-head">
                <h2 style="margin:0;"><?php esc_html_e('All-Forms OTP Gate, Security & WordPress <-> LMS Bridge', 'universal-crm-connector-cf7'); ?></h2>
            </div>
            <form id="uccHubGeneralSettingsForm">
                <div class="ucc-hub-grid">
                    <div class="ucc-hub-field" style="background:#f8fafc;padding:14px;border-radius:10px;border:1px solid #e2e8f0;">
                        <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:10px;">
                            <input type="checkbox" name="global_forms_otp" value="1" <?php checked($global_forms_otp); ?>>
                            <span>
                                <strong><?php esc_html_e('Enable OTP Verification on ALL WordPress Forms (CF7 & WPForms)', 'universal-crm-connector-cf7'); ?></strong><br>
                                <span class="ucc-hub-hint"><?php esc_html_e('Turn ON/OFF OTP verification for leads on WordPress forms. Auto-advances in 2s to OTP verification and creates/links the student LMS account.', 'universal-crm-connector-cf7'); ?></span>
                            </span>
                        </label>
                        <div style="margin-bottom:12px;">
                            <label for="ucc_forms_otp_channel" style="display:block;font-weight:700;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e('WordPress Form OTP Channel', 'universal-crm-connector-cf7'); ?></label>
                            <select name="forms_otp_channel" id="ucc_forms_otp_channel" style="width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;">
                                <option value="whatsapp" <?php selected($forms_otp_channel, 'whatsapp'); ?>><?php esc_html_e('WhatsApp OTP (Recommended for verified leads)', 'universal-crm-connector-cf7'); ?></option>
                                <option value="email" <?php selected($forms_otp_channel, 'email'); ?>><?php esc_html_e('Email OTP', 'universal-crm-connector-cf7'); ?></option>
                                <option value="both" <?php selected($forms_otp_channel, 'both'); ?>><?php esc_html_e('Both (WhatsApp + Email)', 'universal-crm-connector-cf7'); ?></option>
                            </select>
                        </div>
                        <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:10px;">
                            <input type="checkbox" name="admin_auto_preview" value="1" <?php checked($admin_auto_preview); ?>>
                            <span>
                                <strong><?php esc_html_e('Auto-enable Beta Preview for logged-in WP Administrators', 'universal-crm-connector-cf7'); ?></strong>
                            </span>
                        </label>
                        <label style="display:flex;gap:8px;align-items:flex-start;">
                            <input type="checkbox" name="otp_beta_helper" value="1" <?php checked($otp_beta_helper); ?>>
                            <span>
                                <strong><?php esc_html_e('Show Instant On-Screen Test OTP in Draft/Beta Mode', 'universal-crm-connector-cf7'); ?></strong><br>
                                <span class="ucc-hub-hint"><?php esc_html_e('Lets you test end-to-end when LMS SMS Gateway is in Local Logger (Zero-Cost Test) mode. Automatically hidden once live SMS gateway is enabled.', 'universal-crm-connector-cf7'); ?></span>
                            </span>
                        </label>
                    </div>

                    <div class="ucc-hub-field" style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;align-content:start;">
                        <div>
                            <label for="ucc_auto_advance_ms"><?php esc_html_e('Auto-Advance Delay (ms)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="auto_advance_ms" id="ucc_auto_advance_ms" min="500" max="5000" step="100" value="<?php echo (int) $auto_advance_ms; ?>">
                            <div class="ucc-hub-hint"><?php esc_html_e('2000 ms = 2 seconds', 'universal-crm-connector-cf7'); ?></div>
                        </div>
                        <div>
                            <label for="ucc_rate_phone"><?php esc_html_e('Max OTPs / Phone (15m)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="rate_limit_phone" id="ucc_rate_phone" min="2" max="30" value="<?php echo (int) $rate_phone; ?>">
                        </div>
                        <div>
                            <label for="ucc_rate_ip"><?php esc_html_e('Max OTPs / IP (15m)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="rate_limit_ip" id="ucc_rate_ip" min="3" max="100" value="<?php echo (int) $rate_ip; ?>">
                        </div>
                    </div>

                    <div class="ucc-hub-field">
                        <label for="ucc_lms_api_url"><?php esc_html_e('LMS API Base URL', 'universal-crm-connector-cf7'); ?></label>
                        <input type="url" name="lms_api_url" id="ucc_lms_api_url" value="<?php echo esc_attr($lms_api_url); ?>" placeholder="https://api.mymerchantnavy.com/api/v1">
                    </div>
                    <div class="ucc-hub-field">
                        <label for="ucc_lms_app_url"><?php esc_html_e('LMS Student Portal URL', 'universal-crm-connector-cf7'); ?></label>
                        <input type="url" name="lms_app_url" id="ucc_lms_app_url" value="<?php echo esc_attr($lms_app_url); ?>" placeholder="https://lms.mymerchantnavy.com">
                    </div>
                    <div class="ucc-hub-field">
                        <label for="ucc_lms_secret"><?php esc_html_e('LMS HMAC Shared Secret', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="lms_secret" id="ucc_lms_secret" autocomplete="new-password"
                            placeholder="<?php echo $has_lms_sec ? esc_attr__('Configured & Active (leave blank to keep existing)', 'universal-crm-connector-cf7') : esc_attr__('Paste shared HMAC secret', 'universal-crm-connector-cf7'); ?>">
                    </div>
                    <div class="ucc-hub-field" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div>
                            <label for="ucc_rzp_key_id"><?php esc_html_e('Razorpay Key ID', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="rzp_key_id" id="ucc_rzp_key_id" value="<?php echo esc_attr($rzp_key_id); ?>" placeholder="rzp_live_...">
                        </div>
                        <div>
                            <label for="ucc_rzp_key_secret"><?php esc_html_e('Razorpay Key Secret', 'universal-crm-connector-cf7'); ?></label>
                            <input type="password" name="rzp_key_secret" id="ucc_rzp_key_secret" autocomplete="new-password"
                                placeholder="<?php echo $has_rzp_sec ? esc_attr__('Configured (blank = keep)', 'universal-crm-connector-cf7') : esc_attr__('Enter Razorpay secret', 'universal-crm-connector-cf7'); ?>">
                        </div>
                    </div>
                </div>
                <div style="margin-top:16px;">
                    <button type="submit" class="ucc-hub-btn ucc-hub-btn-primary"><?php esc_html_e('Save All OTP, Security & Bridge Settings', 'universal-crm-connector-cf7'); ?></button>
                </div>
            </form>
        </div>

        <?php $this->render_hub_admin_script();
    }

    // =========================================================================
    // Tab 2: Unified WP + LMS Student Hub & Drop-off Management
    // =========================================================================

    public function render_tab_lms_hub()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';

        $filter = isset($_GET['hub_filter']) ? sanitize_key($_GET['hub_filter']) : 'all';
        $search = isset($_GET['hub_search']) ? sanitize_text_field(wp_unslash($_GET['hub_search'])) : '';

        $total_funnels = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $dropoffs      = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE left_at_payment = 1 AND paid_at IS NULL");
        $paid_count    = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE stage = 'paid' OR paid_at IS NOT NULL");
        $rem_sent      = (int) $wpdb->get_var("SELECT COALESCE(SUM(reminder_count),0) FROM $table");

        $rows     = $this->build_unified_rows($search, $filter, 80);
        $rem_cfg  = UCC_Reminders::get_settings();
        $lms_ok   = UCC_LMS_Bridge::is_configured();
        ?>
        <div id="uccHubGlobalNotice" class="ucc-hub-notice"></div>

        <div class="ucc-cards-grid">
            <div class="ucc-card-stat">
                <span class="ucc-stat-label"><?php esc_html_e('Total Verified Funnels', 'universal-crm-connector-cf7'); ?></span>
                <span class="ucc-stat-val"><?php echo esc_html(number_format_i18n($total_funnels)); ?></span>
            </div>
            <div class="ucc-card-stat">
                <span class="ucc-stat-label"><?php esc_html_e('Left at Payment (Drop-offs)', 'universal-crm-connector-cf7'); ?></span>
                <span class="ucc-stat-val <?php echo $dropoffs > 0 ? 'ucc-text-danger' : 'ucc-text-muted'; ?>"><?php echo esc_html(number_format_i18n($dropoffs)); ?></span>
            </div>
            <div class="ucc-card-stat">
                <span class="ucc-stat-label"><?php esc_html_e('Completed Pass Purchases', 'universal-crm-connector-cf7'); ?></span>
                <span class="ucc-stat-val ucc-text-success"><?php echo esc_html(number_format_i18n($paid_count)); ?></span>
            </div>
            <div class="ucc-card-stat">
                <span class="ucc-stat-label"><?php esc_html_e('Recovery Reminders Sent', 'universal-crm-connector-cf7'); ?></span>
                <span class="ucc-stat-val"><?php echo esc_html(number_format_i18n($rem_sent)); ?></span>
            </div>
        </div>

        <div class="ucc-box">
            <div class="ucc-box-head" style="flex-wrap:wrap;gap:12px;">
                <div>
                    <h2 style="margin:0;"><?php esc_html_e('WordPress + LMS Unified Student Control', 'universal-crm-connector-cf7'); ?></h2>
                    <p style="margin:4px 0 0;font-size:12.5px;color:#64748b;">
                        <?php echo $lms_ok
                            ? esc_html__('Live bi-directional link with api.mymerchantnavy.com: edits update both WordPress & LMS automatically.', 'universal-crm-connector-cf7')
                            : esc_html__('Configure LMS API credentials under Pass OTP & Beta to enable bi-directional LMS syncing.', 'universal-crm-connector-cf7'); ?>
                    </p>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <form method="get" style="display:flex;gap:8px;align-items:center;">
                        <input type="hidden" name="page" value="universal-crm-connector">
                        <input type="hidden" name="tab" value="lms_hub">
                        <select name="hub_filter">
                            <option value="all" <?php selected($filter, 'all'); ?>><?php esc_html_e('All Students & Funnels', 'universal-crm-connector-cf7'); ?></option>
                            <option value="left_at_payment" <?php selected($filter, 'left_at_payment'); ?>><?php esc_html_e('Left at Payment Only', 'universal-crm-connector-cf7'); ?></option>
                            <option value="paid" <?php selected($filter, 'paid'); ?>><?php esc_html_e('Paid Only', 'universal-crm-connector-cf7'); ?></option>
                            <option value="details_pending" <?php selected($filter, 'details_pending'); ?>><?php esc_html_e('OTP / Details Incomplete', 'universal-crm-connector-cf7'); ?></option>
                        </select>
                        <input type="search" name="hub_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search phone, name, email, city...', 'universal-crm-connector-cf7'); ?>">
                        <button type="submit" class="button"><?php esc_html_e('Filter', 'universal-crm-connector-cf7'); ?></button>
                    </form>
                    <button type="button" class="button button-primary" id="uccSweepRemindersNowBtn">
                        &#9993; <?php esc_html_e('Send Auto Drop-off Sweep', 'universal-crm-connector-cf7'); ?>
                    </button>
                </div>
            </div>

            <div style="overflow-x:auto;">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Student & Contact', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('City & Age', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Pass / Page', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Funnel Status', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('LMS Account', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Reminders', 'universal-crm-connector-cf7'); ?></th>
                            <th><?php esc_html_e('Actions', 'universal-crm-connector-cf7'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr><td colspan="7"><?php esc_html_e('No student funnel records found matching your filter.', 'universal-crm-connector-cf7'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) :
                            $stage = $row['stage'];
                            if (! empty($row['paid'])) {
                                $badge_cls = 'ucc-stage-paid';
                                $stage_txt = 'Paid (' . ($row['rzp_payment_id'] ?: 'Verified') . ')';
                            } elseif (! empty($row['left_at_payment'])) {
                                $badge_cls = 'ucc-stage-drop';
                                $stage_txt = 'Left at Payment';
                            } else {
                                $badge_cls = 'ucc-stage-mid';
                                $stage_txt = ucwords(str_replace('_', ' ', $stage ?: 'otp_verified'));
                            }
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($row['name'] ?: 'Verified Mobile User'); ?></strong><br>
                                <code>+91 <?php echo esc_html($row['phone']); ?></code>
                                <?php if (! empty($row['email'])) : ?>
                                    <br><span style="font-size:12px;color:#475569;"><?php echo esc_html($row['email']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html($row['city'] ?: '—'); ?>
                                <?php if (! empty($row['age'])) : ?>
                                    <br><span style="font-size:12px;color:#64748b;">Age: <?php echo (int) $row['age']; ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo esc_html($row['course_title'] ?: '—'); ?></strong>
                                <?php if ((float) $row['amount'] > 0) : ?>
                                    <br><span style="font-size:12px;color:#0f172a;">&#8377;<?php echo esc_html(number_format_i18n((float) $row['amount'])); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ucc-stage-pill <?php echo esc_attr($badge_cls); ?>"><?php echo esc_html($stage_txt); ?></span>
                                <?php if (! empty($row['updated_at'])) : ?>
                                    <br><span style="font-size:11.5px;color:#64748b;"><?php echo esc_html($row['updated_at']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (! empty($row['lms_user_id'])) : ?>
                                    <strong>LMS #<?php echo (int) $row['lms_user_id']; ?></strong>
                                    <?php if (! empty($row['courses_enrolled'])) : ?>
                                        <br><span style="font-size:11.5px;color:#059669;"><?php echo (int) $row['courses_enrolled']; ?> courses</span>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span style="color:#64748b;font-size:12px;"><?php esc_html_e('Pending / Local', 'universal-crm-connector-cf7'); ?></span>
                                <?php endif; ?>
                                <br><span style="font-size:11px;color:#64748b;"><?php echo esc_html($row['source_badge']); ?></span>
                            </td>
                            <td>
                                <strong><?php echo (int) $row['reminder_count']; ?></strong> sent
                                <?php if (! empty($row['last_reminded_at'])) : ?>
                                    <br><span style="font-size:11.5px;color:#64748b;"><?php echo esc_html($row['last_reminded_at']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <button type="button" class="button button-small ucc-open-edit-student"
                                    data-student="<?php echo esc_attr(wp_json_encode($row)); ?>">
                                    <?php esc_html_e('Edit WP+LMS', 'universal-crm-connector-cf7'); ?>
                                </button>
                                <?php if (empty($row['paid']) && (! empty($row['wp_funnel_id']) || ! empty($row['lms_funnel_id']))) : ?>
                                    <button type="button" class="button button-small button-primary ucc-open-reminder-modal"
                                        data-student="<?php echo esc_attr(wp_json_encode($row)); ?>">
                                        <?php esc_html_e('Send Reminder', 'universal-crm-connector-cf7'); ?>
                                    </button>
                                <?php endif; ?>
                                <?php if (! empty($row['resume_url']) && empty($row['paid'])) : ?>
                                    <button type="button" class="button button-small ucc-copy-text-btn"
                                        data-copy="<?php echo esc_attr($row['resume_url']); ?>">
                                        <?php esc_html_e('Copy Resume URL', 'universal-crm-connector-cf7'); ?>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Edit Student WP+LMS Modal -->
        <div class="ucc-hub-modal-bg" id="uccEditStudentModal">
            <div class="ucc-hub-modal">
                <h2 style="margin-top:0;"><?php esc_html_e('Edit Student in WordPress + LMS', 'universal-crm-connector-cf7'); ?></h2>
                <form id="uccEditStudentForm">
                    <input type="hidden" name="funnel_id" id="edit_st_funnel_id">
                    <input type="hidden" name="lms_funnel_id" id="edit_st_lms_funnel_id">
                    <input type="hidden" name="lms_user_id" id="edit_st_lms_id">
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Verified Mobile (10-digit)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="phone" id="edit_st_phone" readonly style="background:#f1f5f9;">
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Full Name', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="name" id="edit_st_name" required>
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Email Address', 'universal-crm-connector-cf7'); ?></label>
                        <input type="email" name="email" id="edit_st_email" style="width:100%;padding:8px 11px;border:1px solid #cbd5e1;border-radius:8px;">
                    </div>
                    <div class="ucc-hub-grid" style="margin-bottom:16px;">
                        <div class="ucc-hub-field">
                            <label><?php esc_html_e('City / State', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="city" id="edit_st_city">
                        </div>
                        <div class="ucc-hub-field">
                            <label><?php esc_html_e('Age', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="age" id="edit_st_age" min="13" max="85">
                        </div>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:10px;">
                        <button type="button" class="button ucc-close-modal"><?php esc_html_e('Cancel', 'universal-crm-connector-cf7'); ?></button>
                        <button type="submit" class="ucc-hub-btn ucc-hub-btn-primary"><?php esc_html_e('Save to WordPress + LMS', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Send Drop-off Reminder Modal -->
        <div class="ucc-hub-modal-bg" id="uccReminderModal">
            <div class="ucc-hub-modal">
                <h2 style="margin-top:0;"><?php esc_html_e('Send Pass Recovery Reminder', 'universal-crm-connector-cf7'); ?></h2>
                <p style="font-size:13px;color:#475569;margin-top:-6px;" id="remModalSubtitle"></p>
                <form id="uccSendReminderForm">
                    <input type="hidden" name="funnel_id" id="rem_st_funnel_id">
                    <input type="hidden" name="lms_funnel_id" id="rem_st_lms_funnel_id">
                    <input type="hidden" name="phone" id="rem_st_phone">
                    <input type="hidden" name="email" id="rem_st_email">
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Delivery Channel', 'universal-crm-connector-cf7'); ?></label>
                        <select name="channel" id="rem_channel">
                            <option value="both"><?php esc_html_e('Email + SMS (Recommended)', 'universal-crm-connector-cf7'); ?></option>
                            <option value="email"><?php esc_html_e('Email Only (via WP Mail / Brevo)', 'universal-crm-connector-cf7'); ?></option>
                            <option value="sms"><?php esc_html_e('SMS Only (via LMS Gateway)', 'universal-crm-connector-cf7'); ?></option>
                        </select>
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Email Subject', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="subject" id="rem_subject" value="<?php echo esc_attr($rem_cfg['email_subject']); ?>">
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:12px;">
                        <label><?php esc_html_e('Email Message (Resume button with 1-click link is auto-appended)', 'universal-crm-connector-cf7'); ?></label>
                        <textarea name="body" id="rem_body" rows="4"><?php echo esc_textarea($rem_cfg['email_body']); ?></textarea>
                    </div>
                    <div class="ucc-hub-field" style="margin-bottom:16px;">
                        <label><?php esc_html_e('SMS Message', 'universal-crm-connector-cf7'); ?></label>
                        <textarea name="sms" id="rem_sms" rows="3"><?php echo esc_textarea($rem_cfg['sms_template']); ?></textarea>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:10px;">
                        <button type="button" class="button ucc-close-modal"><?php esc_html_e('Cancel', 'universal-crm-connector-cf7'); ?></button>
                        <button type="submit" class="ucc-hub-btn ucc-hub-btn-primary"><?php esc_html_e('Send Recovery Reminder Now', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <?php $this->render_hub_admin_script();
    }

    // =========================================================================
    // Tab 3: Auto Drop-off Reminders & Templates
    // =========================================================================

    public function render_tab_reminders()
    {
        $cfg = UCC_Reminders::get_settings();
        ?>
        <div id="uccHubGlobalNotice" class="ucc-hub-notice"></div>

        <div class="ucc-box">
            <div class="ucc-box-head">
                <div>
                    <h2 style="margin:0;"><?php esc_html_e('Automated Payment Drop-off Recovery & Custom Message Templates', 'universal-crm-connector-cf7'); ?></h2>
                    <p style="margin:4px 0 0;font-size:12.5px;color:#64748b;">
                        <?php esc_html_e('Students who verify OTP and reach payment without paying receive a "You are one step away" reminder carrying their signed 1-click resume link.', 'universal-crm-connector-cf7'); ?>
                    </p>
                </div>
                <button type="button" class="button button-secondary" id="uccSweepRemindersNowBtn">
                    &#9654; <?php esc_html_e('Run Recovery Sweep Now', 'universal-crm-connector-cf7'); ?>
                </button>
            </div>

            <form id="uccReminderSettingsForm">
                <div class="ucc-hub-grid" style="margin-bottom:18px;">
                    <div class="ucc-hub-field" style="background:#f8fafc;padding:14px;border-radius:10px;border:1px solid #e2e8f0;">
                        <label style="display:flex;gap:8px;align-items:center;">
                            <input type="checkbox" name="auto_enabled" value="1" <?php checked($cfg['auto_enabled'], 'yes'); ?>>
                            <strong><?php esc_html_e('Enable Automatic Scheduled Drop-off Reminders (Every 15 min cron)', 'universal-crm-connector-cf7'); ?></strong>
                        </label>
                        <div class="ucc-hub-hint"><?php esc_html_e('Even when automatic mode is OFF, you can send manual 1-click reminders from the WP + LMS Hub tab anytime.', 'universal-crm-connector-cf7'); ?></div>
                    </div>
                    <div class="ucc-hub-field" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                        <div>
                            <label for="ucc_rem_delay"><?php esc_html_e('Wait Delay (minutes)', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="delay_minutes" id="ucc_rem_delay" min="5" max="1440" value="<?php echo (int) $cfg['delay_minutes']; ?>">
                        </div>
                        <div>
                            <label for="ucc_rem_channel"><?php esc_html_e('Channel', 'universal-crm-connector-cf7'); ?></label>
                            <select name="channel" id="ucc_rem_channel">
                                <option value="both" <?php selected($cfg['channel'], 'both'); ?>>Email + SMS</option>
                                <option value="email" <?php selected($cfg['channel'], 'email'); ?>>Email Only</option>
                                <option value="sms" <?php selected($cfg['channel'], 'sms'); ?>>SMS Only</option>
                            </select>
                        </div>
                        <div>
                            <label for="ucc_rem_max"><?php esc_html_e('Max Reminders / Drop-off', 'universal-crm-connector-cf7'); ?></label>
                            <input type="number" name="max_reminders" id="ucc_rem_max" min="1" max="5" value="<?php echo (int) $cfg['max_reminders']; ?>">
                        </div>
                    </div>
                </div>

                <div class="ucc-hub-field" style="margin-bottom:14px;">
                    <label for="ucc_rem_email_subject"><?php esc_html_e('Email Subject Line', 'universal-crm-connector-cf7'); ?></label>
                    <input type="text" name="email_subject" id="ucc_rem_email_subject" value="<?php echo esc_attr($cfg['email_subject']); ?>">
                </div>

                <div class="ucc-hub-field" style="margin-bottom:14px;">
                    <label for="ucc_rem_email_body"><?php esc_html_e('Email HTML Body (The styled "Resume Payment" button is automatically added below this)', 'universal-crm-connector-cf7'); ?></label>
                    <textarea name="email_body" id="ucc_rem_email_body" rows="5"><?php echo esc_textarea($cfg['email_body']); ?></textarea>
                </div>

                <div class="ucc-hub-field" style="margin-bottom:14px;">
                    <label for="ucc_rem_sms_tpl"><?php esc_html_e('SMS Recovery Template', 'universal-crm-connector-cf7'); ?></label>
                    <textarea name="sms_template" id="ucc_rem_sms_tpl" rows="3"><?php echo esc_textarea($cfg['sms_template']); ?></textarea>
                    <div class="ucc-hub-hint">
                        <?php esc_html_e('Placeholders: {name}, {course_title}, {price}, {resume_url}, {phone}', 'universal-crm-connector-cf7'); ?>
                    </div>
                </div>

                <button type="submit" class="ucc-hub-btn ucc-hub-btn-primary"><?php esc_html_e('Save Recovery Settings & Templates', 'universal-crm-connector-cf7'); ?></button>
            </form>
        </div>

        <?php $this->render_hub_admin_script();
    }

    // =========================================================================
    // Data Merger: Local WP Funnels + LMS /hub/students
    // =========================================================================

    private function build_unified_rows($search = '', $filter = 'all', $limit = 80)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';

        $where  = ['1=1'];
        $params = [];

        $api_filter = $filter;
        if ($api_filter === 'dropoff') {
            $api_filter = 'left_at_payment';
        } elseif ($api_filter === 'otp') {
            $api_filter = 'details_pending';
        }
        if (! in_array($api_filter, ['all', 'left_at_payment', 'paid', 'details_pending'], true)) {
            $api_filter = 'all';
        }

        if ($api_filter === 'left_at_payment') {
            $where[] = 'left_at_payment = 1 AND paid_at IS NULL';
        } elseif ($api_filter === 'paid') {
            $where[] = "(stage = 'paid' OR paid_at IS NOT NULL)";
        } elseif ($api_filter === 'details_pending') {
            $where[] = "stage IN ('otp_verified','details_filled') AND left_at_payment = 0 AND paid_at IS NULL";
        }

        if ($search !== '') {
            $like    = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(phone LIKE %s OR name LIKE %s OR email LIKE %s OR city LIKE %s)';
            array_push($params, $like, $like, $like, $like);
        }

        $sql = "SELECT * FROM $table WHERE " . implode(' AND ', $where) . ' ORDER BY updated_at DESC LIMIT %d';
        $params[] = $limit;
        $wp_rows = $wpdb->get_results($wpdb->prepare($sql, $params));

        $merged = [];
        foreach ($wp_rows as $r) {
            $key = $r->phone . '|' . ($r->course_slug ?: 'general');
            $resume_url = empty($r->paid_at) && $r->stage !== 'paid' ? UCC_Reminders::build_resume_url($r) : '';
            $merged[$key] = [
                'wp_funnel_id'     => (int) $r->id,
                'lms_funnel_id'    => (int) $r->lms_funnel_id,
                'lms_user_id'      => (int) $r->lms_user_id,
                'phone'            => $r->phone,
                'name'             => $r->name,
                'email'            => $r->email,
                'city'             => $r->city,
                'age'              => $r->age ? (int) $r->age : null,
                'course_slug'      => $r->course_slug,
                'course_title'     => $r->course_title ?: $r->page_title,
                'amount'           => (float) $r->amount,
                'stage'            => $r->stage,
                'left_at_payment'  => (bool) $r->left_at_payment,
                'paid'             => $r->stage === 'paid' || ! empty($r->paid_at),
                'rzp_payment_id'   => $r->rzp_payment_id,
                'reminder_count'   => (int) $r->reminder_count,
                'last_reminded_at' => $r->last_reminded_at,
                'updated_at'       => $r->updated_at,
                'courses_enrolled' => 0,
                'resume_url'       => $resume_url,
                'source_badge'     => (int) $r->lms_user_id > 0 ? 'WP + LMS Synced' : 'WordPress Only',
            ];
        }

        // Enrich & append from LMS /hub/students when configured
        if (UCC_LMS_Bridge::is_configured()) {
            [$ok, $lms_data] = UCC_LMS_Bridge::fetch_hub_students($search, $api_filter, min(100, (int) $limit));
            $lms_rows = ($ok && is_array($lms_data) && ! empty($lms_data['rows']) && is_array($lms_data['rows'])) ? $lms_data['rows'] : [];
            foreach ($lms_rows as $lf) {
                $st_phone  = UCC_Security::normalize_phone($lf['phone'] ?? '');
                $c_slug    = (string) ($lf['course_slug'] ?? 'general');
                $key       = ($st_phone ?: ('u' . (int) ($lf['student_id'] ?? 0))) . '|' . $c_slug;
                $enrolled  = ! empty($lf['enrolled_courses']) && is_array($lf['enrolled_courses']) ? count($lf['enrolled_courses']) : 0;

                if (isset($merged[$key])) {
                    $merged[$key]['lms_user_id']      = (int) ($lf['student_id'] ?? $merged[$key]['lms_user_id']);
                    $merged[$key]['lms_funnel_id']    = (int) ($lf['funnel_id'] ?? $merged[$key]['lms_funnel_id']);
                    $merged[$key]['courses_enrolled'] = $enrolled;
                    $merged[$key]['source_badge']     = 'WP + LMS Synced';
                    if (empty($merged[$key]['name']) && ! empty($lf['name'])) {
                        $merged[$key]['name'] = (string) $lf['name'];
                    }
                    if (empty($merged[$key]['email']) && ! empty($lf['email'])) {
                        $merged[$key]['email'] = (string) $lf['email'];
                    }
                    if (empty($merged[$key]['city']) && ! empty($lf['city'])) {
                        $merged[$key]['city'] = (string) $lf['city'];
                    }
                    if (empty($merged[$key]['age']) && ! empty($lf['age'])) {
                        $merged[$key]['age'] = (int) $lf['age'];
                    }
                    if (! empty($lf['left_at_payment']) && empty($merged[$key]['paid'])) {
                        $merged[$key]['left_at_payment'] = true;
                    }
                } else {
                    $merged[$key] = [
                        'wp_funnel_id'     => 0,
                        'lms_funnel_id'    => (int) ($lf['funnel_id'] ?? 0),
                        'lms_user_id'      => (int) ($lf['student_id'] ?? 0),
                        'phone'            => $st_phone ?: (string) ($lf['phone'] ?? ''),
                        'name'             => (string) ($lf['name'] ?? ''),
                        'email'            => (string) ($lf['email'] ?? ''),
                        'city'             => (string) ($lf['city'] ?? ''),
                        'age'              => ! empty($lf['age']) ? (int) $lf['age'] : null,
                        'course_slug'      => $c_slug,
                        'course_title'     => (string) ($lf['course_title'] ?? ''),
                        'amount'           => (float) ($lf['amount'] ?? 0),
                        'stage'            => (string) ($lf['stage'] ?? 'otp_verified'),
                        'left_at_payment'  => ! empty($lf['left_at_payment']),
                        'paid'             => ($lf['stage'] ?? '') === 'paid' || ! empty($lf['paid_at']),
                        'rzp_payment_id'   => '',
                        'reminder_count'   => (int) ($lf['reminder_count'] ?? 0),
                        'last_reminded_at' => $lf['last_reminded_at'] ?? null,
                        'updated_at'       => (string) ($lf['updated_at'] ?? ''),
                        'courses_enrolled' => $enrolled,
                        'resume_url'       => '',
                        'source_badge'     => 'LMS Only',
                    ];
                }
            }
        }

        return array_values($merged);
    }

    // =========================================================================
    // Inline Admin Interactions JS (shared across the 3 Hub tabs)
    // =========================================================================

    private function render_hub_admin_script()
    {
        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;
        ?>
        <script>
        jQuery(function ($) {
            var ajaxUrl = (window.uccAdmin && uccAdmin.ajaxurl) ? uccAdmin.ajaxurl : '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
            var nonce   = (window.uccAdmin && uccAdmin.nonce) ? uccAdmin.nonce : '<?php echo esc_js(wp_create_nonce('ucc_admin_nonce')); ?>';

            function notify(msg, isErr) {
                var $n = $('#uccHubGlobalNotice');
                $n.removeClass('ok err').addClass(isErr ? 'err' : 'ok').text(msg).show();
                $('html, body').animate({ scrollTop: Math.max(0, $n.offset().top - 80) }, 220);
            }

            function postHub(action, data, cb) {
                data.action = action;
                data.nonce  = nonce;
                $.post(ajaxUrl, data).done(function (res) {
                    if (res && res.success) {
                        cb(null, res.data || {});
                    } else {
                        cb((res && res.data && res.data.message) ? res.data.message : 'Request failed');
                    }
                }).fail(function () {
                    cb('Network or server error occurred.');
                });
            }

            // Draft / Live Toggle
            $('#uccBtnToggleHubMode').on('click', function () {
                var nextMode = $(this).data('next-mode');
                var promptMsg = nextMode === 'live'
                    ? 'Deploy Mobile OTP & Per-Page Pass Flows LIVE for all website visitors right now?'
                    : 'Switch back to Draft / Beta Mode so public visitors see zero changes?';
                if (!window.confirm(promptMsg)) return;
                postHub('ucc_hub_toggle_mode', { mode: nextMode }, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 650);
                });
            });

            // Regenerate Beta Token
            $('#uccRegenBetaBtn').on('click', function () {
                postHub('ucc_hub_regenerate_beta_token', {}, function (err, d) {
                    if (err) return notify(err, true);
                    $('#uccBetaPreviewCode').text(d.home_url);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 650);
                });
            });

            // Copy buttons
            $('#uccCopyBetaUrlBtn').on('click', function () {
                var txt = $('#uccBetaPreviewCode').text().trim();
                navigator.clipboard && navigator.clipboard.writeText(txt);
                notify('Copied Beta preview URL: ' + txt, false);
            });
            $(document).on('click', '.ucc-copy-text-btn', function () {
                var txt = $(this).data('copy');
                navigator.clipboard && navigator.clipboard.writeText(txt);
                notify('Resume link copied to clipboard.', false);
            });

            // Page dropdown auto-fill
            $('#ucc_rule_page_select').on('change', function () {
                var $opt = $(this).find('option:selected');
                var pid  = $(this).val();
                if (!pid) return;
                $('#ucc_rule_page_id').val(pid);
                $('#ucc_rule_page_slug').val($opt.data('slug') || '');
                $('#ucc_rule_page_title').val($opt.data('title') || '');
            });

            $('#uccBtnNewPageRule, #uccResetRuleBtn').on('click', function () {
                $('#uccPageRuleForm')[0].reset();
                $('#ucc_rule_id').val('');
                $('#ucc_rule_trigger_selector').val('[data-mnd-open], .mmn-start-prep');
                $('#ucc_rule_trigger_text').val('Start your preparation');
                $('#ucc_rule_enabled').prop('checked', true);
                $('#ucc_rule_require_email').prop('checked', true);
                $('#uccRuleFormHeading').text('Add New Page Pass Rule');
                $('html, body').animate({ scrollTop: $('#uccPageRuleEditorBox').offset().top - 60 }, 220);
            });

            $(document).on('click', '.ucc-edit-rule-btn', function () {
                var r = $(this).data('rule');
                if (typeof r === 'string') { try { r = JSON.parse(r); } catch (e) {} }
                if (!r) return;
                $('#ucc_rule_id').val(r.id || '');
                $('#ucc_rule_page_select').val(r.page_id || '');
                $('#ucc_rule_page_id').val(r.page_id || 0);
                $('#ucc_rule_page_slug').val(r.page_slug || '');
                $('#ucc_rule_page_title').val(r.page_title || '');
                $('#ucc_rule_course_title').val(r.course_title || '');
                $('#ucc_rule_course_slug').val(r.course_slug || '');
                $('#ucc_rule_product_id').val(r.product_id || '');
                $('#ucc_rule_price').val(r.price || 0);
                $('#ucc_rule_trigger_selector').val(r.trigger_selector || '[data-mnd-open], .mmn-start-prep');
                $('#ucc_rule_trigger_text').val(r.trigger_text || '');
                $('#ucc_rule_match_all').prop('checked', r.match_all_triggers === 'yes');
                $('#ucc_rule_payment_mode').val(r.payment_mode || 'both');
                $('#ucc_rule_ext_url').val(r.external_payment_url || '');
                $('#ucc_rule_enabled').prop('checked', r.enabled !== 'no');
                $('#ucc_rule_require_email').prop('checked', r.require_email !== 'no');
                $('#uccRuleFormHeading').text('Editing Rule: ' + (r.page_title || r.page_slug));
                $('html, body').animate({ scrollTop: $('#uccPageRuleEditorBox').offset().top - 60 }, 220);
            });

            $('#uccPageRuleForm').on('submit', function (e) {
                e.preventDefault();
                var payload = {};
                $(this).serializeArray().forEach(function (i) { payload[i.name] = i.value; });
                postHub('ucc_hub_save_page_rule', payload, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 600);
                });
            });

            $(document).on('click', '.ucc-delete-rule-btn', function () {
                if (!window.confirm('Delete this page pass rule?')) return;
                var rid = $(this).data('rule-id');
                postHub('ucc_hub_delete_page_rule', { rule_id: rid }, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 500);
                });
            });

            $('#uccHubGeneralSettingsForm').on('submit', function (e) {
                e.preventDefault();
                var payload = {};
                $(this).serializeArray().forEach(function (i) { payload[i.name] = i.value; });
                postHub('ucc_hub_save_general_settings', payload, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                });
            });

            $('#uccReminderSettingsForm').on('submit', function (e) {
                e.preventDefault();
                var payload = {};
                $(this).serializeArray().forEach(function (i) { payload[i.name] = i.value; });
                postHub('ucc_hub_save_reminder_settings', payload, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                });
            });

            $('#uccSweepRemindersNowBtn').on('click', function () {
                postHub('ucc_hub_sweep_reminders', {}, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                });
            });

            // Modals in LMS Hub tab
            $('.ucc-close-modal').on('click', function () {
                $('.ucc-hub-modal-bg').removeClass('open');
            });

            $(document).on('click', '.ucc-open-edit-student', function () {
                var st = $(this).data('student');
                if (typeof st === 'string') st = JSON.parse(st);
                $('#edit_st_funnel_id').val(st.wp_funnel_id || 0);
                $('#edit_st_lms_funnel_id').val(st.lms_funnel_id || 0);
                $('#edit_st_lms_id').val(st.lms_user_id || 0);
                $('#edit_st_phone').val(st.phone || '');
                $('#edit_st_name').val(st.name || '');
                $('#edit_st_email').val(st.email || '');
                $('#edit_st_city').val(st.city || '');
                $('#edit_st_age').val(st.age || '');
                $('#uccEditStudentModal').addClass('open');
            });

            $('#uccEditStudentForm').on('submit', function (e) {
                e.preventDefault();
                var payload = {};
                $(this).serializeArray().forEach(function (i) { payload[i.name] = i.value; });
                postHub('ucc_hub_update_student', payload, function (err, d) {
                    if (err) return notify(err, true);
                    $('#uccEditStudentModal').removeClass('open');
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 600);
                });
            });

            $(document).on('click', '.ucc-open-reminder-modal', function () {
                var st = $(this).data('student');
                if (typeof st === 'string') st = JSON.parse(st);
                $('#rem_st_funnel_id').val(st.wp_funnel_id || 0);
                $('#rem_st_lms_funnel_id').val(st.lms_funnel_id || 0);
                $('#rem_st_phone').val(st.phone || '');
                $('#rem_st_email').val(st.email || '');
                $('#remModalSubtitle').text('Student: ' + (st.name || st.phone) + ' | Course: ' + (st.course_title || 'Pass'));
                $('#uccReminderModal').addClass('open');
            });

            $('#uccSendReminderForm').on('submit', function (e) {
                e.preventDefault();
                var payload = {};
                $(this).serializeArray().forEach(function (i) { payload[i.name] = i.value; });
                postHub('ucc_hub_send_manual_reminder', payload, function (err, d) {
                    if (err) return notify(err, true);
                    $('#uccReminderModal').removeClass('open');
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 700);
                });
            });

            // Quick Pass & Razorpay Builder
            function updateQuickPassSnippet() {
                var pid = ($('#ucc_quick_pass_id').val() || 'your-pass-id').trim();
                var lbl = ($('#ucc_quick_pass_btn_label').val() || 'Get Online Pass →').trim();
                $('#uccQuickPassHtmlPreview').val('<button type="button" class="cta-btn mmn-buy" data-product="' + pid + '">' + lbl + '</button>');
            }
            $('#ucc_quick_pass_title').on('input', function () {
                var slug = ($(this).val() || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
                if (slug && !$('#ucc_quick_pass_id').data('manual')) {
                    $('#ucc_quick_pass_id').val(slug + (slug.endsWith('-pass') ? '' : '-pass'));
                }
                updateQuickPassSnippet();
            });
            $('#ucc_quick_pass_id').on('input', function () {
                $(this).data('manual', $(this).val().trim() !== '');
                updateQuickPassSnippet();
            });
            $('#ucc_quick_pass_btn_label').on('input', updateQuickPassSnippet);

            $('#uccSaveQuickPassBtn').on('click', function () {
                var title = ($('#ucc_quick_pass_title').val() || '').trim();
                var pid   = ($('#ucc_quick_pass_id').val() || '').trim();
                var price = ($('#ucc_quick_pass_price').val() || '').trim();
                if (!title || !pid || price === '') return notify('Please enter Pass Name, Pass ID, and Price.', true);
                postHub('ucc_hub_save_pass_product', { pass_id: pid, title: title, price: price }, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 600);
                });
            });

            $(document).on('click', '.ucc-delete-pass-btn', function () {
                var pid = $(this).data('pass-id');
                if (!window.confirm('Remove "' + pid + '" from Razorpay passes?')) return;
                postHub('ucc_hub_delete_pass_product', { pass_id: pid }, function (err, d) {
                    if (err) return notify(err, true);
                    notify(d.message, false);
                    setTimeout(function () { location.reload(); }, 500);
                });
            });

            $(document).on('click', '.ucc-copy-text-btn', function () {
                var txt = $($(this).data('copy-el')).val();
                if (navigator.clipboard) navigator.clipboard.writeText(txt);
                notify('Copied HTML button code to clipboard!', false);
            });
            $(document).on('click', '.ucc-copy-shortcode-btn', function () {
                var pid = ($('#ucc_quick_pass_id').val() || 'your-pass-id').trim();
                var lbl = ($('#ucc_quick_pass_btn_label').val() || 'Get Online Pass →').trim();
                var sc = '[mmn_buy product="' + pid + '" text="' + lbl + '"]';
                if (navigator.clipboard) navigator.clipboard.writeText(sc);
                notify('Copied shortcode: ' + sc, false);
            });
            $(document).on('click', '.ucc-copy-raw', function () {
                var raw = $(this).data('raw') || '';
                if (navigator.clipboard) navigator.clipboard.writeText(raw);
                notify('Copied to clipboard!', false);
            });

            $('#uccBtnClearAllCache').on('click', function () {
                var $btn = $(this);
                $btn.prop('disabled', true);
                postHub('ucc_hub_clear_all_cache', {}, function (err, d) {
                    $btn.prop('disabled', false);
                    if (err) return notify(err, true);
                    notify(d.message, false);
                });
            });
        });
        </script>
        <?php
    }
}

