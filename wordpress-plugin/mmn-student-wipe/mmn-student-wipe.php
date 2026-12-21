<?php
/**
 * Plugin Name: MMN Student Wipe
 * Description: Lets the LMS erase a student's website data when the student account is deleted there. Signed with the LMS link secret.
 */

if (! defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    register_rest_route('mmn/v1', '/wipe-student', [
        'methods' => 'POST',
        'permission_callback' => function (WP_REST_Request $r) {
            $secret = (string) get_option('mmn_lms_secret');
            $time = (string) $r->get_header('x-mmn-timestamp');

            return strlen($secret) >= 24 && abs(time() - (int) $time) <= 300
                && hash_equals(hash_hmac('sha256', "wipe.{$time}.{$r->get_body()}", $secret), (string) $r->get_header('x-mmn-signature'));
        },
        'callback' => 'mmn_student_wipe',
    ]);
});

function mmn_student_wipe(WP_REST_Request $r)
{
    global $wpdb;
    $email = sanitize_email((string) $r['email']);
    $phone = preg_replace('/\D/', '', (string) $r['phone']);
    $phone = strlen($phone) === 10 ? $phone : '';
    $user = $email ? get_user_by('email', $email) : false;
    if ($user && ($user->has_cap('edit_posts') || $user->has_cap('manage_options'))) {
        $user = false; // never remove a staff login
    }

    // WordPress's own privacy erasers (comments, shop orders and whatever plugins registered)
    if ($email) {
        foreach (apply_filters('wp_privacy_personal_data_erasers', []) as $eraser) {
            for ($page = 1; $page <= 20; $page++) {
                $out = call_user_func($eraser['callback'], $email, $page);
                if (! empty($out['done'])) {
                    break;
                }
            }
        }
    }

    // table => [email column, phone column, user id column]
    $tables = [
        'ucc_meta_leads' => ['email', 'phone', null], 'ucc_otp_challenges' => [null, 'phone', null],
        'ucc_student_funnels' => ['email', 'phone', 'wp_user_id'], 'cf7apps_form_entries' => ['email', null, null],
        'cartflows_ca_cart_abandonment' => ['email', null, null], 'hostinger_reach_carts' => ['customer_email', null, null],
        'srfm_payments' => ['customer_email', null, null], 'signups' => ['user_email', null, null],
        'tutor_customers' => ['billing_email', 'billing_phone', 'user_id'], 'e_submissions' => [null, null, 'user_id'],
        'wpforms_entries' => [null, null, 'user_id'], 'rcp_customers' => [null, null, 'user_id'],
        'tutor_quiz_attempts' => [null, null, 'user_id'], 'tutor_quiz_attempt_answers' => [null, null, 'user_id'],
    ];
    foreach ($tables as $name => [$emailColumn, $phoneColumn, $userColumn]) {
        $table = $wpdb->prefix.$name;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            continue;
        }
        if ($emailColumn && $email) {
            $wpdb->delete($table, [$emailColumn => $email]);
        }
        if ($userColumn && $user) {
            $wpdb->delete($table, [$userColumn => $user->ID]);
        }
        if ($phoneColumn && $phone) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE {$phoneColumn} LIKE %s", '%'.$phone));
        }
    }

    // Form entries that keep the answers as text (Contact Form 7 database, Elementor, WPForms)
    foreach (array_filter([$email, $phone]) as $needle) {
        $like = '%'.$wpdb->esc_like($needle).'%';
        foreach (['db7_forms' => 'form_value', 'wpforms_entries' => 'fields'] as $name => $column) {
            $table = $wpdb->prefix.$name;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
                $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE {$column} LIKE %s", $like));
            }
        }
        $values = $wpdb->prefix.'e_submissions_values';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($values))) === $values) {
            foreach ($wpdb->get_col($wpdb->prepare("SELECT DISTINCT submission_id FROM {$values} WHERE value LIKE %s", $like)) as $id) {
                $wpdb->delete($values, ['submission_id' => $id]);
                $wpdb->delete($wpdb->prefix.'e_submissions', ['id' => $id]);
            }
        }
    }

    if ($user) {
        require_once ABSPATH.'wp-admin/includes/user.php';
        wp_delete_user($user->ID);
    }

    return ['ok' => true];
}
