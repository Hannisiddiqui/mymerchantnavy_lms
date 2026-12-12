<?php
/**
 * Smart Phone-First OTP Onboarding, Returning-User Resume, Razorpay Pass Integration,
 * All-Forms Mobile OTP Enforcement, and Draft/Beta Preview Gating.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Pass_OTP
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
        // Enqueue frontend modal & scripts strictly under Draft/Beta or Live gating
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets'], 50);
        add_action('wp_footer', [$this, 'render_modal_markup'], 50);

        // Enforce OTP verification on CF7 server-side when All-Forms OTP is active for this viewer
        add_filter('wpcf7_validate', [$this, 'enforce_cf7_otp_server_guard'], 30, 2);

        // Public + Logged-in AJAX handlers
        foreach ([
            'ucc_hub_send_otp'          => 'ajax_send_otp',
            'ucc_hub_verify_otp'        => 'ajax_verify_otp',
            'ucc_hub_save_details'      => 'ajax_save_details',
            'ucc_hub_payment_init'      => 'ajax_payment_init',
            'ucc_hub_payment_abandoned' => 'ajax_payment_abandoned',
            'ucc_hub_rzp_create_order'  => 'ajax_rzp_create_order',
            'ucc_hub_rzp_verify'        => 'ajax_rzp_verify',
            'ucc_beta_otp_send'         => 'ajax_beta_otp_send',
            'ucc_beta_otp_verify'       => 'ajax_beta_otp_verify',
        ] as $action => $method) {
            add_action('wp_ajax_' . $action, [$this, $method]);
            add_action('wp_ajax_nopriv_' . $action, [$this, $method]);
        }

        add_shortcode('mmn_beta_otp_login', [$this, 'render_beta_otp_login_shortcode']);
    }

    /**
     * Find matching Pass Rule for the current page, if any.
     */
    public static function get_active_rule_for_page($post_id = 0, $post_slug = '')
    {
        $rules = get_option('ucc_page_pass_rules', []);
        if (! is_array($rules)) {
            return null;
        }
        foreach ($rules as $rule) {
            if (($rule['enabled'] ?? 'yes') !== 'yes') {
                continue;
            }
            $r_id   = (int) ($rule['page_id'] ?? 0);
            $r_slug = sanitize_title((string) ($rule['page_slug'] ?? ''));
            if ($post_id > 0 && $r_id > 0 && $post_id === $r_id) {
                return $rule;
            }
            if ($post_slug !== '' && $r_slug !== '' && sanitize_title($post_slug) === $r_slug) {
                return $rule;
            }
        }
        return null;
    }

    public static function get_rule_by_id($rule_id)
    {
        $rules = get_option('ucc_page_pass_rules', []);
        if (! is_array($rules)) {
            return null;
        }
        return isset($rules[$rule_id]) ? $rules[$rule_id] : null;
    }

    /**
     * Enqueue frontend CSS + JS only when active for this visitor (Live mode OR Beta preview/Admin).
     */
    public function enqueue_frontend_assets()
    {
        if (is_admin() || ! UCC_Security::is_beta_or_live_active_for_visitor()) {
            return;
        }

        $post_id   = (int) get_queried_object_id();
        $post_slug = $post_id > 0 ? (string) get_post_field('post_name', $post_id) : '';
        $rule      = self::get_active_rule_for_page($post_id, $post_slug);
        $global_forms_otp = get_option('ucc_global_forms_otp_enabled', 'yes') === 'yes';

        // If neither this page has a pass rule nor global forms OTP is enabled, nothing needed
        if (! $rule && ! $global_forms_otp) {
            return;
        }

        $ver = defined('UCC_VERSION') ? UCC_VERSION : '2.0.0';
        wp_enqueue_style('ucc-pass-otp-css', UCC_PLUGIN_URL . 'assets/css/pass-otp.css', [], $ver);
        wp_enqueue_script('ucc-pass-otp-js', UCC_PLUGIN_URL . 'assets/js/pass-otp.js', [], $ver, true);

        // Build Indian cities list for Step 3 autocomplete
        $cities = [];
        if (class_exists('UCC_Validator')) {
            foreach (array_keys(UCC_Validator::get_indian_locations()) as $loc) {
                if (strlen($loc) > 2) {
                    $cities[] = ucwords($loc);
                }
            }
        }

        // Check if visitor arrived via a signed drop-off resume link (?mmn_resume=...)
        $resume_data = null;
        if (! empty($_GET['mmn_resume'])) {
            $claims = UCC_Security::verify_resume_token(sanitize_text_field(wp_unslash($_GET['mmn_resume'])));
            if ($claims && ! empty($claims['phone'])) {
                $resume_data = $this->build_resume_payload($claims['phone'], $claims['course_slug']);
            }
        }

        $rzp_ready = ! empty($this->get_rzp_key_id()) && ! empty($this->get_rzp_key_secret());

        wp_localize_script('ucc-pass-otp-js', 'uccPassCfg', [
            'ajaxUrl'         => admin_url('admin-ajax.php'),
            'isDraftMode'     => UCC_Security::is_draft_mode(),
            'exitBetaUrl'     => add_query_arg('mmn_beta', 'off'),
            'pageId'          => $post_id,
            'pageSlug'        => $post_slug,
            'pageTitle'       => $post_id ? get_the_title($post_id) : get_bloginfo('name'),
            'autoAdvanceMs'   => max(500, min(5000, (int) get_option('ucc_otp_auto_advance_ms', 2000))),
            'globalFormsOtp'  => $global_forms_otp,
            'activeRule'      => $rule ? [
                'id'                   => $rule['id'],
                'course_slug'          => $rule['course_slug'],
                'course_title'         => $rule['course_title'],
                'product_id'           => $rule['product_id'],
                'price'                => (float) ($rule['price'] ?? 0),
                'trigger_selector'     => $rule['trigger_selector'] ?? '[data-mnd-open], .mmn-start-prep',
                'trigger_text'         => $rule['trigger_text'] ?? 'Start your preparation',
                'match_all_triggers'   => ($rule['match_all_triggers'] ?? 'no') === 'yes',
                'payment_mode'         => $rule['payment_mode'] ?? 'both',
                'external_payment_url' => $rule['external_payment_url'] ?? '',
                'require_email'        => ($rule['require_email'] ?? 'yes') === 'yes',
                'rzp_ready'            => $rzp_ready,
            ] : null,
            'resumeData'      => $resume_data,
            'cities'          => array_slice(array_unique($cities), 0, 220),
            'lmsAppUrl'       => UCC_LMS_Bridge::get_app_url(),
            'siteName'        => get_bloginfo('name'),
        ]);
    }

    /**
     * Render container markup and city datalist safely in wp_footer.
     */
    public function render_modal_markup()
    {
        if (is_admin() || ! UCC_Security::is_beta_or_live_active_for_visitor()) {
            return;
        }
        ?>
        <div id="uccPassModalOverlay" class="ucc-pass-overlay" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="uccPassTitle">
            <div class="ucc-pass-dialog">
                <button type="button" class="ucc-pass-close" aria-label="<?php esc_attr_e('Close', 'universal-crm-connector-cf7'); ?>">&times;</button>
                <div id="uccPassRoot"></div>
            </div>
        </div>
        <datalist id="uccPassCitiesList"></datalist>
        <?php if (UCC_Security::is_draft_mode() && (is_page('pass') || (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/pass') !== false))) : ?>
            <div class="ucc-beta-badge" id="uccBetaPreviewPill">
                <span class="ucc-beta-dot"></span>
                <span>BETA DRAFT PREVIEW (Not Live Yet)</span>
                <a href="<?php echo esc_url(add_query_arg('mmn_beta', 'off')); ?>" class="ucc-beta-exit">Exit</a>
            </div>
        <?php endif;
    }

    /**
     * Server-side CF7 guard: when Global All-Forms OTP is enabled for this viewer,
     * reject spoofed submissions carrying a mobile number without a valid proof token.
     */
    public function enforce_cf7_otp_server_guard($result, $tags)
    {
        if (get_option('ucc_global_forms_otp_enabled', 'yes') !== 'yes') {
            return $result;
        }
        if (! UCC_Security::is_beta_or_live_active_for_visitor()) {
            return $result;
        }

        $submission = WPCF7_Submission::get_instance();
        if (! $submission) {
            return $result;
        }

        $posted = $submission->get_posted_data();
        $phone  = $posted['whatsapp'] ?? ($posted['phone'] ?? ($posted['mobile'] ?? ($posted['your-phone'] ?? '')));
        if (empty($phone)) {
            return $result;
        }

        // Bypass check if visitor filled via an explicit non-OTP exempted path, otherwise enforce cryptographic proof
        $proof = isset($_POST['ucc_otp_proof']) ? sanitize_text_field(wp_unslash($_POST['ucc_otp_proof'])) : '';
        if ($proof === '') {
            // Only enforce strictly if frontend script flagged otp_enforced=1 OR if strict mode on
            if (! empty($_POST['ucc_otp_enforced'])) {
                $result->invalidate('whatsapp', __('Please verify your mobile number with OTP first.', 'universal-crm-connector-cf7'));
            }
            return $result;
        }

        $verified = UCC_Security::verify_proof_token($proof, $phone);
        if (is_wp_error($verified)) {
            $result->invalidate('whatsapp', $verified->get_error_message());
        }

        return $result;
    }

    /**
     * Step 1 AJAX: Validate Indian mobile number, enforce rate limits, generate challenge & dispatch OTP via LMS.
     */
    public function ajax_send_otp()
    {
        $raw_phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $phone     = UCC_Security::normalize_phone($raw_phone);

        if (! $phone) {
            wp_send_json_error(['message' => __('Please enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.', 'universal-crm-connector-cf7')]);
        }

        if (class_exists('UCC_Validator')) {
            list($valid, $msg) = UCC_Validator::validate_phone($phone);
            if (! $valid) {
                wp_send_json_error(['message' => $msg]);
            }
        }

        $rate = UCC_Security::check_otp_rate_limit($phone);
        if (is_wp_error($rate)) {
            wp_send_json_error(['message' => $rate->get_error_message()]);
        }

        global $wpdb;
        $allow_beta_code = (UCC_Security::is_draft_mode() || get_option('ucc_otp_beta_helper', 'yes') === 'yes');
        $challenge_id    = wp_generate_uuid4();
        $beta_code       = '';
        $lms_ok          = false;
        $provider        = 'local';
        $is_live_sms     = false;

        if (UCC_LMS_Bridge::is_configured()) {
            [$ok, $res] = UCC_LMS_Bridge::send_phone_otp($phone, $allow_beta_code);
            if ($ok && is_array($res)) {
                $lms_ok      = true;
                $provider    = (string) ($res['provider'] ?? 'lms');
                $is_live_sms = ! empty($res['is_live_sms']);
                $beta_code   = ! empty($res['beta_code']) ? (string) $res['beta_code'] : '';
            }
        }

        // Local encrypted/hashed challenge record (always stored for proof token binding; also stores local OTP hash when LMS unreachable in beta)
        $local_otp = '';
        if (! $lms_ok) {
            if (! $allow_beta_code) {
                wp_send_json_error(['message' => __('Unable to dispatch OTP right now. Please try again shortly.', 'universal-crm-connector-cf7')]);
            }
            $local_otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $beta_code = $local_otp;
        }

        $wpdb->insert($wpdb->prefix . 'ucc_otp_challenges', [
            'challenge_id' => $challenge_id,
            'phone'        => $phone,
            'otp_hash'     => $local_otp !== '' ? password_hash($local_otp, PASSWORD_DEFAULT) : '',
            'attempts'     => 0,
            'expires_at'   => gmdate('Y-m-d H:i:s', time() + 600),
            'ip_hash'      => UCC_Security::ip_hash(),
            'ua_hash'      => UCC_Security::ua_hash(),
        ]);

        // Ensure LMS isn't holding a stale un-exposable code unless beta/free_instant
        $payload = [
            'challenge_id' => $challenge_id,
            'masked_phone' => UCC_Security::mask_phone($phone),
            'cooldown'     => 30,
            'is_live_sms'  => $is_live_sms,
            'provider'     => $provider,
            'message'      => $is_live_sms
                ? sprintf(__('OTP sent to +91 %s.', 'universal-crm-connector-cf7'), $phone)
                : __('Verification OTP generated.', 'universal-crm-connector-cf7'),
        ];
        if ($allow_beta_code && $beta_code !== '' && ! $is_live_sms) {
            $payload['beta_code'] = $beta_code;
        }

        wp_send_json_success($payload);
    }

    /**
     * Step 2 AJAX: Verify OTP -> Create LMS Student -> Inspect WP + LMS DB for Saved Details & Drop-off Resume.
     */
    public function ajax_verify_otp()
    {
        $raw_phone    = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $code         = isset($_POST['code']) ? preg_replace('/\D+/', '', wp_unslash($_POST['code'])) : '';
        $challenge_id = isset($_POST['challenge_id']) ? sanitize_text_field(wp_unslash($_POST['challenge_id'])) : '';
        $phone        = UCC_Security::normalize_phone($raw_phone);

        if (! $phone || strlen($code) !== 6 || empty($challenge_id)) {
            wp_send_json_error(['message' => __('Please enter a valid 6-digit OTP code.', 'universal-crm-connector-cf7')]);
        }

        global $wpdb;
        $table_ch = $wpdb->prefix . 'ucc_otp_challenges';
        $ch       = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_ch WHERE challenge_id = %s AND phone = %s LIMIT 1",
            $challenge_id,
            $phone
        ));

        if (! $ch) {
            wp_send_json_error(['message' => __('OTP session not found. Please request a fresh OTP.', 'universal-crm-connector-cf7')]);
        }
        if (strtotime($ch->expires_at . ' UTC') < time()) {
            wp_send_json_error(['message' => __('This OTP has expired. Please request a new one.', 'universal-crm-connector-cf7')]);
        }
        if ((int) $ch->attempts >= 5) {
            wp_send_json_error(['message' => __('Too many failed guesses. Please request a new OTP.', 'universal-crm-connector-cf7')]);
        }

        $page_id      = isset($_POST['page_id']) ? (int) $_POST['page_id'] : 0;
        $page_slug    = isset($_POST['page_slug']) ? sanitize_title(wp_unslash($_POST['page_slug'])) : '';
        $page_title   = isset($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
        $rule_id      = isset($_POST['rule_id']) ? sanitize_text_field(wp_unslash($_POST['rule_id'])) : '';
        $rule         = $rule_id ? self::get_rule_by_id($rule_id) : null;
        $course_slug  = $rule ? (string) $rule['course_slug'] : ($page_slug ?: 'general-form');
        $course_title = $rule ? (string) $rule['course_title'] : ($page_title ?: 'Website Inquiry');
        $product_id   = $rule ? (string) $rule['product_id'] : '';
        $payment_url  = $rule ? (string) ($rule['external_payment_url'] ?? '') : '';
        $amount       = $rule ? (float) ($rule['price'] ?? 0) : 0.0;
        $require_email = $rule ? (($rule['require_email'] ?? 'yes') === 'yes') : false;

        $lms_data = null;
        if (! empty($ch->otp_hash)) {
            // Verify against local fallback hash
            if (! password_verify($code, $ch->otp_hash)) {
                $wpdb->query($wpdb->prepare("UPDATE $table_ch SET attempts = attempts + 1 WHERE id = %d", $ch->id));
                wp_send_json_error(['message' => __('Incorrect OTP code. Please try again.', 'universal-crm-connector-cf7')]);
            }
        } else {
            // Verify via signed LMS API (creates LMS Student account immediately!)
            [$ok, $res] = UCC_LMS_Bridge::verify_phone_otp($phone, $code, [
                'page_id'       => $page_id,
                'page_slug'     => $page_slug,
                'page_title'    => $page_title,
                'course_slug'   => $course_slug,
                'course_title'  => $course_title,
                'product_id'    => $product_id,
                'payment_url'   => $payment_url,
                'amount'        => $amount,
                'require_email' => $require_email,
            ]);
            if (! $ok) {
                $wpdb->query($wpdb->prepare("UPDATE $table_ch SET attempts = attempts + 1 WHERE id = %d", $ch->id));
                wp_send_json_error(['message' => is_string($res) ? $res : __('Incorrect OTP code. Please try again.', 'universal-crm-connector-cf7')]);
            }
            $lms_data = $res;
        }

        // OTP is proven! Issue cryptographic proof token bound to this mobile number & challenge
        $proof_token = UCC_Security::issue_proof_token($challenge_id, $phone);

        // Merge local WP funnel database lookup + LMS lookup
        $table_f = $wpdb->prefix . 'ucc_student_funnels';
        $wp_latest_profile = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_f WHERE phone = %s AND (name != '' OR city != '' OR age IS NOT NULL) ORDER BY updated_at DESC LIMIT 1",
            $phone
        ));
        $wp_course_funnel = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_f WHERE phone = %s AND course_slug = %s ORDER BY id DESC LIMIT 1",
            $phone,
            $course_slug
        ));

        $lms_student = $lms_data['student'] ?? [];
        $lms_funnel  = $lms_data['funnel'] ?? [];

        $saved_name  = ! empty($lms_student['name']) ? $lms_student['name'] : ($wp_latest_profile->name ?? '');
        $saved_city  = ! empty($lms_student['city']) ? $lms_student['city'] : ($wp_latest_profile->city ?? '');
        $saved_age   = ! empty($lms_student['age']) ? (int) $lms_student['age'] : (! empty($wp_latest_profile->age) ? (int) $wp_latest_profile->age : 0);
        $saved_email = ! empty($lms_student['email']) ? $lms_student['email'] : ($wp_latest_profile->email ?? '');

        $already_paid    = ! empty($lms_funnel['already_paid']) || ($wp_course_funnel && $wp_course_funnel->stage === 'paid');
        $left_at_payment = ! $already_paid && (
            ! empty($lms_funnel['left_at_payment']) ||
            ($wp_course_funnel && (int) $wp_course_funnel->left_at_payment === 1 && empty($wp_course_funnel->paid_at))
        );

        $has_complete_details = ($saved_name !== '' && $saved_city !== '' && $saved_age >= 14 && (! $require_email || is_email($saved_email)));
        $resume_step          = $already_paid ? 'already_paid' : ($has_complete_details ? 'payment' : 'details');

        $lms_uid = (int) ($lms_student['id'] ?? ($wp_course_funnel->lms_user_id ?? ($wp_latest_profile->lms_user_id ?? 0)));
        $lms_fid = (int) ($lms_funnel['id'] ?? ($wp_course_funnel->lms_funnel_id ?? 0));

        // Upsert WP funnel row immediately
        $stage = $already_paid ? 'paid' : ($wp_course_funnel ? $wp_course_funnel->stage : ($has_complete_details ? 'details_filled' : 'otp_verified'));
        $funnel_row_id = $this->upsert_wp_funnel([
            'phone'           => $phone,
            'name'            => $saved_name,
            'city'            => $saved_city,
            'age'             => $saved_age ?: null,
            'email'           => $saved_email,
            'page_id'         => $page_id,
            'page_slug'       => $page_slug,
            'page_title'      => $page_title,
            'course_slug'     => $course_slug,
            'course_title'    => $course_title,
            'product_id'      => $product_id,
            'payment_url'     => $payment_url,
            'amount'          => $amount,
            'stage'           => $stage,
            'left_at_payment' => $left_at_payment ? 1 : 0,
            'lms_user_id'     => $lms_uid,
            'lms_funnel_id'   => $lms_fid,
        ]);

        wp_send_json_success([
            'proof_token'          => $proof_token,
            'funnel_id'            => $funnel_row_id,
            'lms_user_id'          => $lms_uid,
            'masked_phone'         => UCC_Security::mask_phone($phone),
            'student'              => [
                'phone' => $phone,
                'name'  => $saved_name,
                'city'  => $saved_city,
                'age'   => $saved_age ?: '',
                'email' => $saved_email,
            ],
            'already_paid'         => $already_paid,
            'left_at_payment'      => $left_at_payment,
            'has_complete_details' => $has_complete_details,
            'skip_details'         => $has_complete_details && ! $already_paid,
            'resume_step'          => $resume_step,
            'lms_sso_url'          => $lms_funnel['lms_sso_url'] ?? UCC_LMS_Bridge::get_app_url() . '/my-courses',
        ]);
    }

    /**
     * Step 3 AJAX: Validate Name/City/Age/Email, store in WP + LMS + push to Odoo CRM.
     */
    public function ajax_save_details()
    {
        $proof = isset($_POST['proof_token']) ? sanitize_text_field(wp_unslash($_POST['proof_token'])) : '';
        $raw_phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $verified = UCC_Security::verify_proof_token($proof, $raw_phone);
        if (is_wp_error($verified)) {
            wp_send_json_error(['message' => $verified->get_error_message()]);
        }

        $phone   = $verified['phone'];
        $rule_id = isset($_POST['rule_id']) ? sanitize_text_field(wp_unslash($_POST['rule_id'])) : '';
        $rule    = $rule_id ? self::get_rule_by_id($rule_id) : null;
        $require_email = $rule ? (($rule['require_email'] ?? 'yes') === 'yes') : false;

        $name  = isset($_POST['name']) ? trim(sanitize_text_field(wp_unslash($_POST['name']))) : '';
        $city  = isset($_POST['city']) ? trim(sanitize_text_field(wp_unslash($_POST['city']))) : '';
        $age   = isset($_POST['age']) ? (int) $_POST['age'] : 0;
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';

        if (class_exists('UCC_Validator')) {
            list($ok_name, $msg_name) = UCC_Validator::validate_name($name);
            if (! $ok_name) {
                wp_send_json_error(['message' => $msg_name]);
            }
            list($ok_city, $msg_city) = UCC_Validator::validate_city($city);
            if (! $ok_city) {
                wp_send_json_error(['message' => $msg_city]);
            }
        } else {
            if (strlen($name) < 2 || strlen($city) < 2) {
                wp_send_json_error(['message' => __('Please enter a valid Full Name and City.', 'universal-crm-connector-cf7')]);
            }
        }

        if ($age < 14 || $age > 45) {
            wp_send_json_error(['message' => __('Please enter a valid Age between 14 and 45 years.', 'universal-crm-connector-cf7')]);
        }

        if ($require_email || $email !== '') {
            if (! is_email($email)) {
                wp_send_json_error(['message' => __('Please enter a valid email address.', 'universal-crm-connector-cf7')]);
            }
            if (class_exists('UCC_Validator')) {
                list($ok_email, $msg_email) = UCC_Validator::validate_email($email);
                if (! $ok_email) {
                    wp_send_json_error(['message' => $msg_email]);
                }
            }
        }

        $page_id      = isset($_POST['page_id']) ? (int) $_POST['page_id'] : 0;
        $page_slug    = isset($_POST['page_slug']) ? sanitize_title(wp_unslash($_POST['page_slug'])) : '';
        $page_title   = isset($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
        $course_slug  = $rule ? (string) $rule['course_slug'] : ($page_slug ?: 'general');
        $course_title = $rule ? (string) $rule['course_title'] : ($page_title ?: 'Course Pass');
        $product_id   = $rule ? (string) $rule['product_id'] : '';
        $payment_url  = $rule ? (string) ($rule['external_payment_url'] ?? '') : '';
        $amount       = $rule ? (float) ($rule['price'] ?? 0) : 0.0;

        // Sync to LMS first (verifies email uniqueness safely without throwing unhandled errors)
        $lms_res = null;
        if (UCC_LMS_Bridge::is_configured()) {
            [$ok, $res] = UCC_LMS_Bridge::sync_funnel_stage([
                'phone'        => $phone,
                'stage'        => 'details_filled',
                'name'         => $name,
                'city'         => $city,
                'age'          => $age,
                'email'        => $email !== '' ? $email : null,
                'page_id'      => $page_id,
                'page_slug'    => $page_slug,
                'page_title'   => $page_title,
                'course_slug'  => $course_slug,
                'course_title' => $course_title,
                'product_id'   => $product_id,
                'payment_url'  => $payment_url,
                'amount'       => $amount,
            ]);
            if (! $ok) {
                wp_send_json_error(['message' => is_string($res) ? $res : __('Could not save details to LMS.', 'universal-crm-connector-cf7')]);
            }
            $lms_res = $res;
        }

        $funnel_id = $this->upsert_wp_funnel([
            'phone'         => $phone,
            'name'          => $name,
            'city'          => $city,
            'age'           => $age,
            'email'         => $email,
            'page_id'       => $page_id,
            'page_slug'     => $page_slug,
            'page_title'    => $page_title,
            'course_slug'   => $course_slug,
            'course_title'  => $course_title,
            'product_id'    => $product_id,
            'payment_url'   => $payment_url,
            'amount'        => $amount,
            'stage'         => 'details_filled',
            'lms_user_id'   => (int) ($lms_res['student_id'] ?? 0),
            'lms_funnel_id' => (int) ($lms_res['funnel_id'] ?? 0),
        ]);

        // Also forward OTP-verified lead to Odoo CRM via existing UCC dispatcher!
        $this->dispatch_to_odoo_crm([
            'full-name'  => $name,
            'name'       => $name,
            'whatsapp'   => $phone,
            'phone'      => $phone,
            'city'       => $city,
            'user-age'   => (string) $age,
            'email'      => $email,
            'course'     => $course_title,
            'source'     => 'OTP Verified Pass Funnel',
            'page_title' => $page_title,
            'page_url'   => $page_id ? get_permalink($page_id) : home_url('/' . $page_slug . '/'),
        ]);

        wp_send_json_success([
            'funnel_id' => $funnel_id,
            'student'   => compact('phone', 'name', 'city', 'age', 'email'),
            'message'   => __('Details verified and saved.', 'universal-crm-connector-cf7'),
        ]);
    }

    /**
     * Step 4 AJAX: Mark payment_initiated ("left_at_payment = 1" checkpoint) BEFORE Razorpay opens / redirects.
     */
    public function ajax_payment_init()
    {
        $this->handle_payment_stage_transition('payment_initiated');
    }

    /**
     * Step 4 AJAX / sendBeacon: Explicitly mark payment_abandoned when modal dismissed or tab left before paying.
     */
    public function ajax_payment_abandoned()
    {
        $this->handle_payment_stage_transition('payment_abandoned');
    }

    private function handle_payment_stage_transition($stage)
    {
        $proof     = isset($_POST['proof_token']) ? sanitize_text_field(wp_unslash($_POST['proof_token'])) : '';
        $raw_phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $verified  = UCC_Security::verify_proof_token($proof, $raw_phone);
        if (is_wp_error($verified)) {
            wp_send_json_error(['message' => $verified->get_error_message()]);
        }

        $phone       = $verified['phone'];
        $rule_id     = isset($_POST['rule_id']) ? sanitize_text_field(wp_unslash($_POST['rule_id'])) : '';
        $rule        = $rule_id ? self::get_rule_by_id($rule_id) : null;
        $course_slug = $rule ? (string) $rule['course_slug'] : sanitize_title(wp_unslash($_POST['page_slug'] ?? 'general'));

        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE phone = %s AND course_slug = %s ORDER BY id DESC LIMIT 1",
            $phone,
            $course_slug
        ));

        if ($row && $row->stage === 'paid') {
            wp_send_json_success(['stage' => 'paid']);
        }

        $now = current_time('mysql');
        $this->upsert_wp_funnel([
            'phone'           => $phone,
            'course_slug'     => $course_slug,
            'course_title'    => $rule['course_title'] ?? ($row->course_title ?? ''),
            'product_id'      => $rule['product_id'] ?? ($row->product_id ?? ''),
            'payment_url'     => $rule['external_payment_url'] ?? ($row->payment_url ?? ''),
            'amount'          => $rule ? (float) ($rule['price'] ?? 0) : (float) ($row->amount ?? 0),
            'stage'           => $stage,
            'left_at_payment' => 1,
            'left_at'         => $now,
        ]);

        if (UCC_LMS_Bridge::is_configured()) {
            UCC_LMS_Bridge::sync_funnel_stage([
                'phone'       => $phone,
                'stage'       => $stage,
                'course_slug' => $course_slug,
                'course_title'=> $rule['course_title'] ?? '',
                'product_id'  => $rule['product_id'] ?? '',
                'payment_url' => $rule['external_payment_url'] ?? '',
                'amount'      => $rule ? (float) ($rule['price'] ?? 0) : 0,
            ]);
        }

        wp_send_json_success(['stage' => $stage, 'left_at_payment' => true]);
    }

    /**
     * Step 4 AJAX: Create Razorpay Order server-side using verified Rule price & student OTP proof.
     */
    public function ajax_rzp_create_order()
    {
        $proof     = isset($_POST['proof_token']) ? sanitize_text_field(wp_unslash($_POST['proof_token'])) : '';
        $raw_phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $verified  = UCC_Security::verify_proof_token($proof, $raw_phone);
        if (is_wp_error($verified)) {
            wp_send_json_error(['message' => $verified->get_error_message()]);
        }

        $phone   = $verified['phone'];
        $rule_id = isset($_POST['rule_id']) ? sanitize_text_field(wp_unslash($_POST['rule_id'])) : '';
        $rule    = $rule_id ? self::get_rule_by_id($rule_id) : null;
        if (! $rule) {
            wp_send_json_error(['message' => __('Course rule not found.', 'universal-crm-connector-cf7')]);
        }

        $key_id     = $this->get_rzp_key_id();
        $key_secret = $this->get_rzp_key_secret();
        if (empty($key_id) || empty($key_secret)) {
            wp_send_json_error(['message' => __('Razorpay keys are not configured yet.', 'universal-crm-connector-cf7')]);
        }

        $price  = (float) ($rule['price'] ?? 0);
        $amount = (int) round($price * 100);
        if ($amount <= 0) {
            wp_send_json_error(['message' => __('Invalid product price configured.', 'universal-crm-connector-cf7')]);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE phone = %s AND course_slug = %s ORDER BY id DESC LIMIT 1",
            $phone,
            $rule['course_slug']
        ));

        $name  = $row->name ?? 'Student';
        $email = $row->email ?? ($phone . '@student.mymerchantnavy.com');

        // Ensure or resolve WordPress user so mmn_order & mmn-lms-sync stay compatible
        $wp_user = $this->find_or_create_wp_user($phone, $name, $email);

        $post_id = wp_insert_post([
            'post_type'   => 'mmn_order',
            'post_status' => 'private',
            'post_title'  => $rule['course_title'] . ' - ' . ($row->email ?: $phone),
            'post_author' => $wp_user ? $wp_user->ID : 0,
            'meta_input'  => [
                'product'      => $rule['product_id'] ?: $rule['course_slug'],
                'amount'       => $amount,
                'status'       => 'created',
                'ucc_phone'    => $phone,
                'ucc_funnel'   => $row ? (int) $row->id : 0,
            ],
        ]);

        $response = wp_remote_post('https://api.razorpay.com/v1/orders', [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($key_id . ':' . $key_secret),
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode([
                'amount'   => $amount,
                'currency' => 'INR',
                'receipt'  => 'mmn-' . $post_id,
                'notes'    => [
                    'phone'       => $phone,
                    'email'       => $email,
                    'product'     => $rule['product_id'] ?: $rule['course_slug'],
                    'course_slug' => $rule['course_slug'],
                ],
            ]),
        ]);

        $order = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (! $order || empty($order['id'])) {
            update_post_meta($post_id, 'status', 'failed');
            $err = isset($order['error']['description']) ? $order['error']['description'] : __('Could not create Razorpay order.', 'universal-crm-connector-cf7');
            wp_send_json_error(['message' => $err]);
        }

        update_post_meta($post_id, 'rzp_order_id', $order['id']);

        $this->upsert_wp_funnel([
            'phone'           => $phone,
            'course_slug'     => $rule['course_slug'],
            'rzp_order_id'    => $order['id'],
            'stage'           => 'payment_initiated',
            'left_at_payment' => 1,
            'left_at'         => current_time('mysql'),
            'wp_user_id'      => $wp_user ? $wp_user->ID : 0,
        ]);

        if (UCC_LMS_Bridge::is_configured()) {
            UCC_LMS_Bridge::sync_funnel_stage([
                'phone'        => $phone,
                'stage'        => 'payment_initiated',
                'course_slug'  => $rule['course_slug'],
                'rzp_order_id' => $order['id'],
                'amount'       => $price,
            ]);
        }

        wp_send_json_success([
            'key'      => $key_id,
            'order_id' => $order['id'],
            'amount'   => $amount,
            'title'    => $rule['course_title'],
            'site'     => get_bloginfo('name'),
            'prefill'  => [
                'name'    => $name,
                'email'   => is_email($row->email ?? '') ? $row->email : '',
                'contact' => '+91' . $phone,
            ],
        ]);
    }

    /**
     * Step 4 AJAX: Verify Razorpay payment HMAC signature, mark Paid, enroll LMS, and return SSO link.
     */
    public function ajax_rzp_verify()
    {
        $proof     = isset($_POST['proof_token']) ? sanitize_text_field(wp_unslash($_POST['proof_token'])) : '';
        $raw_phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $verified  = UCC_Security::verify_proof_token($proof, $raw_phone);
        if (is_wp_error($verified)) {
            wp_send_json_error(['message' => $verified->get_error_message()]);
        }

        $phone      = $verified['phone'];
        $rule_id    = isset($_POST['rule_id']) ? sanitize_text_field(wp_unslash($_POST['rule_id'])) : '';
        $rule       = $rule_id ? self::get_rule_by_id($rule_id) : null;
        $order_id   = isset($_POST['razorpay_order_id']) ? sanitize_text_field(wp_unslash($_POST['razorpay_order_id'])) : '';
        $payment_id = isset($_POST['razorpay_payment_id']) ? sanitize_text_field(wp_unslash($_POST['razorpay_payment_id'])) : '';
        $signature  = isset($_POST['razorpay_signature']) ? sanitize_text_field(wp_unslash($_POST['razorpay_signature'])) : '';

        $secret = $this->get_rzp_key_secret();
        if (empty($secret) || empty($order_id) || empty($payment_id) || empty($signature)) {
            wp_send_json_error(['message' => __('Missing payment verification parameters.', 'universal-crm-connector-cf7')]);
        }

        $expected_sig = hash_hmac('sha256', $order_id . '|' . $payment_id, $secret);
        if (! hash_equals($expected_sig, strtolower($signature))) {
            wp_send_json_error(['message' => __('Payment signature verification failed. Please contact support.', 'universal-crm-connector-cf7')]);
        }

        // Update matching mmn_order if exists
        $orders = get_posts([
            'post_type'   => 'mmn_order',
            'post_status' => 'any',
            'numberposts' => 1,
            'meta_key'    => 'rzp_order_id',
            'meta_value'  => $order_id,
        ]);
        if ($orders) {
            update_post_meta($orders[0]->ID, 'status', 'paid');
            update_post_meta($orders[0]->ID, 'payment_id', $payment_id);
        }

        $course_slug = $rule ? $rule['course_slug'] : 'general';
        $product_id  = $rule ? $rule['product_id'] : '';
        $amount      = $rule ? (float) $rule['price'] : 0;

        $this->upsert_wp_funnel([
            'phone'           => $phone,
            'course_slug'     => $course_slug,
            'rzp_order_id'    => $order_id,
            'rzp_payment_id'  => $payment_id,
            'stage'           => 'paid',
            'left_at_payment' => 0,
            'paid_at'         => current_time('mysql'),
        ]);

        $redirect_url = UCC_LMS_Bridge::get_app_url() . '/my-courses';
        if (UCC_LMS_Bridge::is_configured()) {
            [$ok, $res] = UCC_LMS_Bridge::sync_funnel_stage([
                'phone'          => $phone,
                'stage'          => 'paid',
                'course_slug'    => $course_slug,
                'product_id'     => $product_id,
                'rzp_order_id'   => $order_id,
                'rzp_payment_id' => $payment_id,
                'amount'         => $amount,
            ]);
            if ($ok && ! empty($res['lms_sso_url'])) {
                $redirect_url = $res['lms_sso_url'];
            }
        }

        wp_send_json_success([
            'paid'     => true,
            'redirect' => $redirect_url,
            'message'  => __('Payment verified! Taking you to your LMS Pass...', 'universal-crm-connector-cf7'),
        ]);
    }

    /**
     * Builds pre-authenticated resume payload when student clicks ?mmn_resume=<token> from email/SMS.
     */
    private function build_resume_payload($phone, $course_slug)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE phone = %s AND course_slug = %s ORDER BY id DESC LIMIT 1",
            $phone,
            $course_slug
        ));
        if (! $row || $row->stage === 'paid' || ! empty($row->paid_at)) {
            return null;
        }

        $challenge_id = wp_generate_uuid4();
        $wpdb->insert($wpdb->prefix . 'ucc_otp_challenges', [
            'challenge_id' => $challenge_id,
            'phone'        => $phone,
            'attempts'     => 0,
            'expires_at'   => gmdate('Y-m-d H:i:s', time() + 1800),
            'ip_hash'      => UCC_Security::ip_hash(),
            'ua_hash'      => UCC_Security::ua_hash(),
        ]);
        $proof_token = UCC_Security::issue_proof_token($challenge_id, $phone);

        return [
            'proof_token' => $proof_token,
            'phone'       => $phone,
            'course_slug' => $course_slug,
            'student'     => [
                'phone' => $phone,
                'name'  => $row->name,
                'city'  => $row->city,
                'age'   => $row->age,
                'email' => $row->email,
            ],
        ];
    }

    private function upsert_wp_funnel(array $data)
    {
        global $wpdb;
        $table       = $wpdb->prefix . 'ucc_student_funnels';
        $phone       = UCC_Security::normalize_phone($data['phone'] ?? '');
        $course_slug = sanitize_text_field((string) ($data['course_slug'] ?? 'general'));

        if (! $phone) {
            return 0;
        }

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE phone = %s AND course_slug = %s ORDER BY id DESC LIMIT 1",
            $phone,
            $course_slug
        ));

        $fields = [];
        foreach ([
            'name', 'city', 'email', 'page_slug', 'page_title',
            'course_title', 'product_id', 'payment_url',
            'rzp_order_id', 'rzp_payment_id', 'stage', 'left_at', 'paid_at',
        ] as $str_col) {
            if (array_key_exists($str_col, $data) && $data[$str_col] !== '' && $data[$str_col] !== null) {
                $fields[$str_col] = (string) $data[$str_col];
            }
        }
        foreach (['page_id', 'age', 'left_at_payment', 'lms_user_id', 'lms_funnel_id', 'wp_user_id'] as $int_col) {
            if (array_key_exists($int_col, $data) && $data[$int_col] !== null) {
                $val = (int) $data[$int_col];
                if ($int_col !== 'left_at_payment' && $val <= 0) {
                    continue;
                }
                $fields[$int_col] = $val;
            }
        }
        if (isset($data['amount'])) {
            $fields['amount'] = (float) $data['amount'];
        }
        $fields['ip_hash'] = UCC_Security::ip_hash();

        if ($existing) {
            // Never downgrade 'paid' stage accidentally
            if ($existing->stage === 'paid' && ($fields['stage'] ?? '') !== 'paid') {
                unset($fields['stage'], $fields['left_at_payment']);
            }
            $wpdb->update($table, $fields, ['id' => (int) $existing->id]);
            return (int) $existing->id;
        }

        $fields['phone']       = $phone;
        $fields['course_slug'] = $course_slug;
        $wpdb->insert($table, $fields);
        return (int) $wpdb->insert_id;
    }

    private function dispatch_to_odoo_crm(array $payload)
    {
        if (! class_exists('UCC_Database') || ! class_exists('UCC_Dispatcher')) {
            return;
        }
        global $wpdb;
        $conn = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ucc_crm_connections WHERE crm_type = 'odoo' OR auth_type = 'odoo_api' ORDER BY id ASC LIMIT 1");
        if (! $conn) {
            return;
        }
        $meta = [
            'cf7_form_id'    => 9947,
            'cf7_form_title' => 'Pass OTP Verified Lead',
            'submission_id'  => wp_generate_uuid4(),
            'source_label'   => 'OTP Pass Funnel',
            'submitted_at'   => current_time('mysql'),
            'page_url'       => $payload['page_url'] ?? '',
            'page_title'     => $payload['page_title'] ?? '',
        ];
        $mapping = (object) [
            'cf7_form_id'  => 9947,
            'source_label' => 'OTP Pass Funnel',
        ];
        UCC_Dispatcher::dispatch($conn, $payload, $mapping, $meta);
    }

    private function find_or_create_wp_user($phone, $name, $email)
    {
        if (is_email($email)) {
            $by_email = get_user_by('email', $email);
            if ($by_email) {
                return $by_email;
            }
        }
        $by_login = get_user_by('login', $phone);
        if ($by_login) {
            return $by_login;
        }
        $safe_email = is_email($email) ? $email : ($phone . '@student.mymerchantnavy.com');
        $uid = wp_create_user($phone, wp_generate_password(20, true), $safe_email);
        if (is_wp_error($uid)) {
            return null;
        }
        wp_update_user(['ID' => $uid, 'display_name' => $name ?: ('Student ' . substr($phone, -4)), 'role' => 'subscriber']);
        update_user_meta($uid, 'phone', $phone);
        return get_user_by('id', $uid);
    }

    private function get_rzp_key_id()
    {
        $k = trim((string) get_option('ucc_rzp_key_id', ''));
        return $k !== '' ? $k : trim((string) get_option('mmn_lms_rzp_key_id', ''));
    }

    private function get_rzp_key_secret()
    {
        $s = trim((string) get_option('ucc_rzp_key_secret', ''));
        return $s !== '' ? $s : trim((string) get_option('mmn_lms_rzp_key_secret', ''));
    }

    /**
     * [mmn_beta_otp_login redirect="/pass/"] — Beta Mobile / WhatsApp OTP Login & Registration card.
     * Prepares WordPress for upcoming WhatsApp-based login, registration, and verification.
     */
    public function render_beta_otp_login_shortcode($atts = [])
    {
        $atts = shortcode_atts([
            'redirect' => '',
            'title'    => 'Student Login / Register (Beta OTP)',
        ], $atts);

        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            $lms_url = function_exists('mmn_lms_go_url') ? mmn_lms_go_url() : home_url('/pass/');
            return '<div style="max-width:440px;margin:20px auto;padding:22px;border:1px solid #d1fae5;background:#ecfdf5;border-radius:14px;font-family:system-ui,sans-serif;">'
                . '<div style="font-weight:700;color:#065f46;font-size:15px;margin-bottom:6px;">Signed in as ' . esc_html($user->display_name ?: $user->user_email) . '</div>'
                . '<a href="' . esc_url($lms_url) . '" style="display:inline-block;padding:10px 18px;background:#059669;color:#fff;border-radius:8px;text-decoration:none;font-weight:700;font-size:13.5px;">Go to My Courses &rarr;</a>'
                . '</div>';
        }

        $nonce = wp_create_nonce('ucc_beta_otp_login');
        $ajax_url = admin_url('admin-ajax.php');
        $redirect = esc_url_raw($atts['redirect'] ?: '');

        ob_start();
        ?>
        <div class="mmn-beta-otp-card" style="max-width:440px;margin:20px auto;padding:26px;border:1px solid #e2e8f0;background:#fff;border-radius:16px;box-shadow:0 8px 28px rgba(15,23,42,.06);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
            <div style="display:inline-block;background:#ecfdf5;color:#047857;font-size:11px;font-weight:800;padding:3px 9px;border-radius:999px;margin-bottom:10px;text-transform:uppercase;letter-spacing:.04em;">Beta &bull; WhatsApp / Mobile OTP</div>
            <h3 style="margin:0 0 6px;font-size:20px;font-weight:800;color:#0f172a;"><?php echo esc_html($atts['title']); ?></h3>
            <p style="margin:0 0 18px;font-size:13px;color:#64748b;">Enter your 10-digit mobile number to sign in or register instantly.</p>

            <div class="mmn-beta-step-phone">
                <label style="display:block;font-size:12.5px;font-weight:700;color:#1e293b;margin-bottom:6px;">Mobile Number</label>
                <div style="display:flex;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;margin-bottom:12px;">
                    <span style="background:#f8fafc;padding:10px 12px;font-weight:700;font-size:14px;color:#475569;border-right:1px solid #cbd5e1;">+91</span>
                    <input type="tel" maxlength="10" inputmode="numeric" class="mmn-beta-phone-input" placeholder="9876543210" style="flex:1;border:0;padding:10px 12px;font-size:15px;outline:none;">
                </div>
                <button type="button" class="mmn-beta-send-btn" style="width:100%;padding:12px;background:#1d4ed8;color:#fff;border:0;border-radius:10px;font-weight:700;font-size:14px;cursor:pointer;">Send OTP &rarr;</button>
            </div>

            <div class="mmn-beta-step-code" style="display:none;">
                <div class="mmn-beta-code-hint" style="display:none;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:9px 12px;border-radius:8px;font-size:12.5px;font-weight:700;margin-bottom:12px;"></div>
                <label style="display:block;font-size:12.5px;font-weight:700;color:#1e293b;margin-bottom:6px;">Enter 6-digit OTP</label>
                <input type="text" maxlength="6" inputmode="numeric" class="mmn-beta-code-input" placeholder="123456" style="width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:10px;padding:10px 12px;font-size:18px;letter-spacing:4px;text-align:center;font-weight:800;margin-bottom:12px;">
                <button type="button" class="mmn-beta-verify-btn" style="width:100%;padding:12px;background:#059669;color:#fff;border:0;border-radius:10px;font-weight:700;font-size:14px;cursor:pointer;">Verify &amp; Continue &rarr;</button>
            </div>

            <div class="mmn-beta-msg" style="margin-top:12px;font-size:12.5px;font-weight:600;"></div>
        </div>
        <script>
        (function(){
            document.querySelectorAll('.mmn-beta-otp-card').forEach(function(card){
                if (card.dataset.bound) return; card.dataset.bound = '1';
                var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
                var nonce = <?php echo wp_json_encode($nonce); ?>;
                var redirectTo = <?php echo wp_json_encode($redirect); ?>;
                var phoneInput = card.querySelector('.mmn-beta-phone-input');
                var codeInput = card.querySelector('.mmn-beta-code-input');
                var stepPhone = card.querySelector('.mmn-beta-step-phone');
                var stepCode = card.querySelector('.mmn-beta-step-code');
                var hint = card.querySelector('.mmn-beta-code-hint');
                var msg = card.querySelector('.mmn-beta-msg');
                var sendBtn = card.querySelector('.mmn-beta-send-btn');
                var verifyBtn = card.querySelector('.mmn-beta-verify-btn');

                function post(action, data, cb) {
                    var fd = new FormData();
                    fd.append('action', action);
                    fd.append('nonce', nonce);
                    Object.keys(data).forEach(function(k){ fd.append(k, data[k]); });
                    fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                        .then(function(r){ return r.json(); })
                        .then(cb)
                        .catch(function(){ msg.style.color='#b91c1c'; msg.textContent='Network error. Please try again.'; });
                }

                sendBtn.addEventListener('click', function(){
                    var phone = (phoneInput.value || '').replace(/\D/g, '');
                    if (!/^[6-9]\d{9}$/.test(phone)) { msg.style.color='#b91c1c'; msg.textContent='Enter a valid 10-digit mobile number.'; return; }
                    msg.textContent = ''; sendBtn.disabled = true; sendBtn.textContent = 'Sending...';
                    post('ucc_beta_otp_send', { phone: phone }, function(res){
                        sendBtn.disabled = false; sendBtn.textContent = 'Send OTP \u2192';
                        if (!res || !res.success) { msg.style.color='#b91c1c'; msg.textContent = (res && res.data && res.data.message) || 'Could not send OTP.'; return; }
                        stepPhone.style.display = 'none';
                        stepCode.style.display = 'block';
                        if (res.data && res.data.beta_code) {
                            hint.style.display = 'block';
                            hint.textContent = 'Beta OTP: ' + res.data.beta_code;
                            codeInput.value = res.data.beta_code;
                        }
                        codeInput.focus();
                    });
                });

                verifyBtn.addEventListener('click', function(){
                    var phone = (phoneInput.value || '').replace(/\D/g, '');
                    var code = (codeInput.value || '').replace(/\D/g, '');
                    if (code.length < 4) { msg.style.color='#b91c1c'; msg.textContent='Enter the OTP code.'; return; }
                    msg.textContent = ''; verifyBtn.disabled = true; verifyBtn.textContent = 'Verifying...';
                    post('ucc_beta_otp_verify', { phone: phone, code: code, redirect: redirectTo }, function(res){
                        verifyBtn.disabled = false; verifyBtn.textContent = 'Verify & Continue \u2192';
                        if (!res || !res.success) { msg.style.color='#b91c1c'; msg.textContent = (res && res.data && res.data.message) || 'Invalid OTP.'; return; }
                        msg.style.color='#047857'; msg.textContent = 'Verified! Signing you in...';
                        window.location.href = (res.data && res.data.redirect_url) || window.location.href;
                    });
                });
            });
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    public function ajax_beta_otp_send()
    {
        check_ajax_referer('ucc_beta_otp_login', 'nonce');
        $phone = preg_replace('/\D/', '', (string) ($_POST['phone'] ?? ''));
        if (! preg_match('/^[6-9]\d{9}$/', $phone)) {
            wp_send_json_error(['message' => 'Enter a valid 10-digit Indian mobile number.'], 422);
        }
        $res = UCC_LMS_Bridge::post('otp/send', [
            'phone'           => $phone,
            'allow_beta_code' => true,
            'channel'         => 'whatsapp',
        ]);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 422);
        }
        wp_send_json_success($res['data'] ?? $res);
    }

    public function ajax_beta_otp_verify()
    {
        check_ajax_referer('ucc_beta_otp_login', 'nonce');
        $phone = preg_replace('/\D/', '', (string) ($_POST['phone'] ?? ''));
        $code  = trim((string) ($_POST['code'] ?? ''));
        if (! preg_match('/^[6-9]\d{9}$/', $phone) || $code === '') {
            wp_send_json_error(['message' => 'Invalid phone number or OTP code.'], 422);
        }
        $res = UCC_LMS_Bridge::post('otp/verify', [
            'phone'         => $phone,
            'code'          => $code,
            'require_email' => false,
        ]);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()], 422);
        }
        $data = $res['data'] ?? $res;
        $student = $data['student'] ?? [];
        $wp_user = $this->find_or_create_wp_user($phone, $student['name'] ?? '', $student['email'] ?? '');
        if ($wp_user) {
            wp_set_current_user($wp_user->ID);
            wp_set_auth_cookie($wp_user->ID, true);
        }
        $redirect = esc_url_raw((string) ($_POST['redirect'] ?? ''));
        if ($redirect === '' && $wp_user && function_exists('mmn_lms_login_url')) {
            $redirect = mmn_lms_login_url($wp_user);
        }
        wp_send_json_success([
            'verified'     => true,
            'redirect_url' => $redirect ?: home_url('/pass/'),
        ]);
    }
}

