<?php
/**
 * Plugin Name: MMN LMS Sync
 * Description: Sends new WordPress students and successful payments to the My Merchant Navy LMS, and signs the student in to the LMS after paying.
 * Version:     1.0.0
 * Requires PHP: 7.4
 *
 * Setup and the two lines to add to your Razorpay success code: see docs/WORDPRESS.md in the LMS repository.
 */

if (! defined('ABSPATH')) {
    exit;
}

// ---------------------------------------------------------------------------------------------------- settings

/**
 * Settings come from Settings > LMS link, or from wp-config.php (which wins, and keeps the secret out of the database):
 *   define('MMN_LMS_API_URL', 'https://api.mymerchantnavy.com/api/v1');
 *   define('MMN_LMS_APP_URL', 'https://lms.mymerchantnavy.com');
 *   define('MMN_LMS_SECRET',  '...same value as LMS_WP_SECRET on the LMS server...');
 */
function mmn_lms_setting($key)
{
    $constant = 'MMN_LMS_' . strtoupper($key);
    if (defined($constant) && constant($constant) !== '') {
        return constant($constant);
    }

    return (string) get_option('mmn_lms_' . $key, '');
}

function mmn_lms_ready()
{
    return mmn_lms_setting('api_url') !== '' && mmn_lms_setting('secret') !== '' && mmn_lms_setting('app_url') !== '';
}

// ---------------------------------------------------------------------------------------------------- talking to the LMS

/** Sends one signed message. Returns [true, data] or [false, "what went wrong"]. */
function mmn_lms_send($path, array $payload)
{
    if (! mmn_lms_ready()) {
        return [false, 'The LMS link is not set up (Settings > LMS link).'];
    }
    $body      = wp_json_encode($payload);
    $timestamp = (string) time();
    $response  = wp_remote_post(rtrim(mmn_lms_setting('api_url'), '/') . '/integrations/wordpress/' . $path, [
        'timeout' => 10,
        'headers' => [
            'Content-Type'      => 'application/json',
            'Accept'            => 'application/json',
            'X-MMN-Timestamp'   => $timestamp,
            'X-MMN-Signature'   => hash_hmac('sha256', $timestamp . '.' . $body, mmn_lms_setting('secret')),
        ],
        'body'    => $body,
    ]);
    if (is_wp_error($response)) {
        return [false, $response->get_error_message()];
    }
    $code = wp_remote_retrieve_response_code($response);
    $json = json_decode(wp_remote_retrieve_body($response), true);
    if ($code >= 200 && $code < 300) {
        return [true, isset($json['data']) ? $json['data'] : []];
    }

    // 4xx means our message is wrong (retrying will not help); 5xx and timeouts are worth retrying.
    $message = isset($json['message']) ? $json['message'] : 'HTTP ' . $code;

    return [false, $message, $code >= 500 || $code === 429];
}

/** Sends now; when the LMS is unreachable, tries again later (1, 5, 30, 120, 720 minutes). */
function mmn_lms_send_with_retry($path, array $payload, $attempt = 0)
{
    $result = mmn_lms_send($path, $payload);
    if ($result[0]) {
        return $result;
    }
    error_log('[MMN LMS] ' . $path . ' failed: ' . $result[1]);
    $retryable = ! isset($result[2]) || $result[2];
    $delays    = [60, 300, 1800, 7200, 43200];
    if ($retryable && isset($delays[$attempt])) {
        wp_schedule_single_event(time() + $delays[$attempt], 'mmn_lms_retry', [$path, $payload, $attempt + 1]);
    }

    return $result;
}
add_action('mmn_lms_retry', 'mmn_lms_send_with_retry', 10, 3);

function mmn_lms_user($user)
{
    if ($user instanceof WP_User) {
        return $user;
    }
    if (is_numeric($user)) {
        return get_user_by('id', (int) $user);
    }

    return is_email($user) ? get_user_by('email', $user) : false;
}

function mmn_lms_student_payload(WP_User $user)
{
    $phone = get_user_meta($user->ID, 'billing_phone', true);
    $phone = $phone ? $phone : get_user_meta($user->ID, 'phone', true);
    $name  = trim($user->first_name . ' ' . $user->last_name);
    if ($name === '') {
        $name = trim(get_user_meta($user->ID, 'billing_first_name', true) . ' ' . get_user_meta($user->ID, 'billing_last_name', true));
    }
    if ($name === '' && ! empty($user->display_name) && $user->display_name !== $user->user_login && $user->display_name !== $user->user_email) {
        $name = trim($user->display_name);
    }

    // No name yet (a bare registration) is sent empty: the LMS fills it in from the first payment or the student's profile.
    return [
        'email'      => $user->user_email,
        'name'       => $name,
        'phone'      => (string) $phone,
        'wp_user_id' => $user->ID,
        // true only for accounts made through [mmn_register], where the student typed back an emailed code
        'email_verified' => (bool) get_user_meta($user->ID, 'mmn_email_verified', true),
    ];
}

// ---------------------------------------------------------------------------------------------------- 1. registration

/** Every new WordPress account also gets an LMS account (without any course). */
function mmn_lms_on_register($user_id)
{
    $user = get_user_by('id', $user_id);
    if ($user && mmn_lms_ready()) {
        mmn_lms_send_with_retry('student', mmn_lms_student_payload($user));
    }
}
add_action('user_register', 'mmn_lms_on_register', 20);

/** Sends a "student" message without slowing the page down (WP-Cron runs it a few seconds later). */
function mmn_lms_queue_student(array $payload)
{
    if (! empty($payload['wp_user_id'])) {
        update_user_meta((int) $payload['wp_user_id'], 'mmn_lms_synced_at', time());
    }
    if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
        mmn_lms_send_with_retry('student', $payload);

        return;
    }
    wp_schedule_single_event(time() + 5, 'mmn_lms_retry', ['student', $payload, 0]);
}

/** A normal login also registers the student in the LMS (at most once a day), so they can be signed in over there. */
function mmn_lms_on_login($user_login, $user)
{
    if (! mmn_lms_ready() || ! ($user instanceof WP_User)) {
        return;
    }
    if (time() - (int) get_user_meta($user->ID, 'mmn_lms_synced_at', true) < DAY_IN_SECONDS) {
        return;
    }
    mmn_lms_queue_student(mmn_lms_student_payload($user));
}
add_action('wp_login', 'mmn_lms_on_login', 20, 2);

/**
 * For any other form or feature on the site (event sign-up, counselling request, webinar...):
 *
 *     do_action('mmn_lms_sync_user', $user_id_or_email, ['name' => 'Riya Shah', 'phone' => '9876543210']);
 *
 * registers that person in the LMS (no course). The second argument is optional.
 */
function mmn_lms_sync_user($who, $extra = [])
{
    if (! mmn_lms_ready()) {
        return;
    }
    $wp_user = mmn_lms_user($who);
    $payload = $wp_user
        ? mmn_lms_student_payload($wp_user)
        : ['email' => is_string($who) ? $who : '', 'name' => '', 'phone' => '', 'wp_user_id' => 0, 'email_verified' => false];
    foreach (['name', 'phone'] as $field) {
        if (! empty($extra[$field])) {
            $payload[$field] = sanitize_text_field($extra[$field]);
        }
    }
    if (is_email($payload['email'])) {
        mmn_lms_queue_student($payload);
    }
}
add_action('mmn_lms_sync_user', 'mmn_lms_sync_user', 10, 2);

// ---------------------------------------------------------------------------------------------------- 2. payment

/**
 * Call this when a payment has been VERIFIED as successful (after checking the Razorpay signature):
 *
 *     do_action('mmn_lms_payment_success', $user_id, $product_id, $order_id);
 *
 * $user_id: WordPress user id, WP_User or email. $product_id: the id you typed on the course in the LMS admin.
 * $order_id: the order id; the LMS uses it to ignore the same payment arriving twice.
 * $extra: optional ['amount' => rupees paid (0 = free), 'payment_id' => ..., 'purchase_date' => ISO 8601 time the payment was confirmed].
 */
function mmn_lms_payment_success($user, $product_id, $order_id = '', $extra = [])
{
    $wp_user = mmn_lms_user($user);
    if (! $wp_user) {
        error_log('[MMN LMS] payment for an unknown user');

        return false;
    }

    return mmn_lms_send_with_retry('enroll', mmn_lms_student_payload($wp_user) + [
        'product_id' => (string) $product_id,
        'order_id'   => (string) $order_id,
    ] + array_filter(is_array($extra) ? $extra : [], function ($v) {
        return $v !== null && $v !== '';
    }));
}
add_action('mmn_lms_payment_success', 'mmn_lms_payment_success', 10, 4);

// ---------------------------------------------------------------------------------------------------- 3. signing the student in to the LMS

/**
 * A one-time link that signs this student in to the LMS (valid for 2 minutes, works once).
 * $go: a page of the student site to open afterwards, e.g. "/my-courses/3" (the course they just bought).
 */
function mmn_lms_login_url($user, $go = '')
{
    $wp_user = mmn_lms_user($user);
    $email   = $wp_user ? $wp_user->user_email : (is_string($user) && is_email($user) ? $user : '');
    if ($email === '' || ! mmn_lms_ready()) {
        return rtrim(mmn_lms_setting('app_url'), '/') . '/login';
    }

    $name = '';
    $phone = '';
    if ($wp_user) {
        $name = trim($wp_user->first_name . ' ' . $wp_user->last_name);
        if ($name === '') {
            $name = trim(get_user_meta($wp_user->ID, 'billing_first_name', true) . ' ' . get_user_meta($wp_user->ID, 'billing_last_name', true));
        }
        if ($name === '') {
            $name = $wp_user->display_name;
        }
        $phone = get_user_meta($wp_user->ID, 'phone', true);
        if (! $phone) {
            $phone = get_user_meta($wp_user->ID, 'billing_phone', true);
        }
    }

    $token_data = [
        'e' => strtolower($email),
        'x' => time() + 120,
        'j' => bin2hex(random_bytes(8)),
        'v' => $wp_user ? (bool) get_user_meta($wp_user->ID, 'mmn_email_verified', true) : false,
        'g' => (is_string($go) && preg_match('#^/[A-Za-z0-9_/-]{0,100}$#', $go)) ? $go : null,
    ];
    if ($name !== '') {
        $token_data['n'] = $name;
    }
    if ($phone) {
        $token_data['p'] = (string) $phone;
    }

    $payload = rtrim(strtr(base64_encode(wp_json_encode($token_data)), '+/', '-_'), '=');

    return rtrim(mmn_lms_setting('app_url'), '/') . '/sso#t=' . $payload . '.' . hash_hmac('sha256', $payload, mmn_lms_setting('secret'));
}

/** A link for the logged-in student that creates the sign-in link at the moment it is clicked (so it never expires on the page). */
function mmn_lms_go_url()
{
    return wp_nonce_url(add_query_arg('mmn_lms_go', '1', home_url('/')), 'mmn_lms_go');
}

function mmn_lms_handle_go()
{
    if (! isset($_GET['mmn_lms_go'])) {
        return;
    }
    if (! is_user_logged_in()) {
        wp_safe_redirect(wp_login_url(mmn_lms_go_url()));
        exit;
    }
    if (! wp_verify_nonce(isset($_GET['_wpnonce']) ? $_GET['_wpnonce'] : '', 'mmn_lms_go')) {
        wp_safe_redirect(home_url('/'));
        exit;
    }
    // wp_redirect (not wp_safe_redirect): the LMS is a different site, on purpose.
    wp_redirect(mmn_lms_login_url(wp_get_current_user()));
    exit;
}
add_action('template_redirect', 'mmn_lms_handle_go');

/** [mmn_lms_button text="Go to my course"] for the thank-you page, "My account" and emails. */
function mmn_lms_button_shortcode($atts)
{
    $atts = shortcode_atts(['text' => 'Go to my course'], $atts);
    if (! is_user_logged_in() || ! mmn_lms_ready()) {
        return '';
    }

    return '<a class="button mmn-lms-button" style="display:inline-block;padding:12px 22px;background:#1d4ed8;color:#fff;border-radius:8px;text-decoration:none;font-weight:600" href="'
        . esc_url(mmn_lms_go_url()) . '">' . esc_html($atts['text']) . '</a>';
}
add_shortcode('mmn_lms_button', 'mmn_lms_button_shortcode');

// ---------------------------------------------------------------------------------------------------- admin screen

add_action('admin_menu', function () {
    add_options_page('LMS link', 'LMS link', 'manage_options', 'mmn-lms-sync', 'mmn_lms_settings_page');
});

add_action('admin_init', function () {
    foreach (['api_url', 'app_url', 'secret', 'auto_redirect', 'rzp_key_id', 'rzp_key_secret', 'rzp_webhook_secret', 'register_url', 'thanks_url', 'products'] as $key) {
        register_setting('mmn_lms', 'mmn_lms_' . $key, ['sanitize_callback' => $key === 'products' ? 'sanitize_textarea_field' : 'sanitize_text_field']);
    }
});

add_action('admin_post_mmn_lms_test', function () {
    if (! current_user_can('manage_options')) {
        wp_die('Not allowed');
    }
    check_admin_referer('mmn_lms_test');
    $me     = wp_get_current_user();
    $result = mmn_lms_send('student', mmn_lms_student_payload($me));
    $message = $result[0] ? 'Connected. Your account (' . $me->user_email . ') is now in the LMS.' : 'Failed: ' . $result[1];
    wp_safe_redirect(add_query_arg(['page' => 'mmn-lms-sync', 'mmn_msg' => rawurlencode($message)], admin_url('options-general.php')));
    exit;
});

function mmn_lms_settings_page()
{
    ?>
    <div class="wrap">
        <h1>LMS link</h1>
        <?php if (isset($_GET['mmn_msg'])) : ?>
            <div class="notice notice-info"><p><?php echo esc_html(wp_unslash(rawurldecode($_GET['mmn_msg']))); ?></p></div>
        <?php endif; ?>
        <form method="post" action="options.php">
            <?php settings_fields('mmn_lms'); ?>
            <table class="form-table">
                <tr><th>LMS API address</th><td><input class="regular-text" name="mmn_lms_api_url" value="<?php echo esc_attr(get_option('mmn_lms_api_url', 'https://api.mymerchantnavy.com/api/v1')); ?>"></td></tr>
                <tr><th>LMS student site</th><td><input class="regular-text" name="mmn_lms_app_url" value="<?php echo esc_attr(get_option('mmn_lms_app_url', 'https://lms.mymerchantnavy.com')); ?>"></td></tr>
                <tr><th>Shared secret</th><td><input class="regular-text" type="password" name="mmn_lms_secret" value="<?php echo esc_attr(get_option('mmn_lms_secret')); ?>" autocomplete="off">
                    <p class="description">The same value as LMS_WP_SECRET on the LMS server. Better: put it in wp-config.php as MMN_LMS_SECRET.</p></td></tr>
                <tr><th>After payment</th><td><select name="mmn_lms_auto_redirect">
                    <option value="yes" <?php selected(get_option('mmn_lms_auto_redirect', 'yes'), 'yes'); ?>>Send the student straight into the LMS, signed in</option>
                    <option value="no" <?php selected(get_option('mmn_lms_auto_redirect', 'yes'), 'no'); ?>>Show the normal thank-you page (with the [mmn_lms_button])</option>
                </select><p class="description">Used by the [mmn_buy] checkout.</p></td></tr>
            </table>
            <h2>Razorpay checkout</h2>
            <table class="form-table">
                <tr><th>Key ID</th><td><input class="regular-text" name="mmn_lms_rzp_key_id" value="<?php echo esc_attr(get_option('mmn_lms_rzp_key_id')); ?>" autocomplete="off"></td></tr>
                <tr><th>Key Secret</th><td><input class="regular-text" type="password" name="mmn_lms_rzp_key_secret" value="<?php echo esc_attr(get_option('mmn_lms_rzp_key_secret')); ?>" autocomplete="off"></td></tr>
                <tr><th>Webhook secret</th><td><input class="regular-text" type="password" name="mmn_lms_rzp_webhook_secret" value="<?php echo esc_attr(get_option('mmn_lms_rzp_webhook_secret')); ?>" autocomplete="off">
                    <p class="description">Webhook address to give Razorpay: <code><?php echo esc_html(rest_url('mmn-lms/v1/razorpay')); ?></code> (events: payment.captured, order.paid).</p></td></tr>
                <tr><th>Registration page address</th><td><input class="regular-text" name="mmn_lms_register_url" value="<?php echo esc_attr(get_option('mmn_lms_register_url')); ?>" placeholder="https://mymerchantnavy.com/register/">
                    <p class="description">The page with [mmn_register]. A student who is not logged in is sent here when they press Buy.</p></td></tr>
                <tr><th>Thank-you page address</th><td><input class="regular-text" name="mmn_lms_thanks_url" value="<?php echo esc_attr(get_option('mmn_lms_thanks_url')); ?>">
                    <p class="description">Only used when "After payment" is set to show the normal page.</p></td></tr>
                <tr><th>Courses for sale</th><td><textarea class="large-text" rows="5" name="mmn_lms_products" placeholder="imu-cet-2027 | IMU-CET 2027 Complete Course | 4999"><?php echo esc_textarea(get_option('mmn_lms_products')); ?></textarea>
                    <p class="description">One per line: <code>product id | course title | price in INR</code>. The product id is what you type on the course in the LMS admin ("WordPress product ID").</p></td></tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <hr>
        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-left:4px solid #2563eb;border-radius:8px;padding:18px 22px;margin:18px 0;max-width:860px;">
            <h2 style="margin-top:0;color:#0f172a;">How to Create &amp; Connect a New Pass (Easy Step-by-Step Guide)</h2>
            <p style="color:#475569;margin-bottom:12px;">Follow these 4 simple steps whenever you launch a new Course Pass or Mock Test Pass — no coding required:</p>
            <ol style="margin:0 0 12px 20px;line-height:1.8;color:#1e293b;">
                <li><strong>Create the Course in LMS Admin</strong> (<code>api.mymerchantnavy.com/admin</code>):<br>
                    Go to <strong>Courses</strong>, create or open the course, and type a short unique ID in <strong>WordPress Product ID</strong> (for example: <code>imu-cet-mock-2027-pass</code>).</li>
                <li><strong>Add the Pass &amp; Price in &ldquo;Courses for sale&rdquo; above</strong>:<br>
                    Add one new line in the <em>Courses for sale</em> box using this exact format:<br>
                    <code>product-id | Pass Name | Price in INR</code><br>
                    Example: <code>imu-cet-mock-2027-pass | IMU CET Mock Tests 2027 | 1499</code> &rarr; then click <strong>Save Changes</strong>.</li>
                <li><strong>Add the Buy Button on Your WordPress / Elementor Page</strong>:<br>
                    Paste either a shortcode or a button with the matching <code>data-product</code>:<br>
                    &bull; Shortcode: <code>[mmn_buy product="imu-cet-mock-2027-pass" text="Get Mock Pass &rarr;"]</code><br>
                    &bull; HTML Button: <code>&lt;button type="button" class="cta-btn mmn-buy" data-product="imu-cet-mock-2027-pass"&gt;Get Mock Pass &rarr;&lt;/button&gt;</code></li>
                <li><strong>What Happens Automatically When a Student Clicks Buy</strong>:<br>
                    The student verifies their details, Razorpay Checkout opens for the exact price you set above, and after payment the student is automatically enrolled in the linked LMS course, assigned their <code>MMN</code> Student ID, and redirected straight into the LMS.</li>
            </ol>
            <p style="margin:0;font-size:12.5px;color:#64748b;"><strong>Tip:</strong> Make sure the <em>product-id</em> matches in all 3 places (LMS Course &rarr; <em>Courses for sale</em> above &rarr; Page button <code>data-product</code>).</p>
        </div>
        <hr>
        <h2>Test the connection</h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="mmn_lms_test"><?php wp_nonce_field('mmn_lms_test'); submit_button('Send my own account to the LMS', 'secondary'); ?>
        </form>
    </div>
    <?php
}

require_once __DIR__ . '/includes/forms.php';
require_once __DIR__ . '/includes/razorpay.php';
