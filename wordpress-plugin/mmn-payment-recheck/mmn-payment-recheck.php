<?php
/**
 * Plugin Name: MMN Payment Re-check
 * Description: If a buyer pays but the page closes before confirming (common with UPI apps), finds the payment at Razorpay and gives the course.
 */
if (! defined('ABSPATH')) {
    exit;
}

add_filter('cron_schedules', function ($s) {
    $s['mmn_five_minutes'] = ['interval' => 300, 'display' => 'Every 5 minutes'];

    return $s;
});
add_action('init', function () {
    if (! wp_next_scheduled('mmn_payment_recheck')) {
        wp_schedule_event(time() + 60, 'mmn_five_minutes', 'mmn_payment_recheck');
    }
});
add_action('mmn_payment_recheck', function () {
    if (! function_exists('mmn_lms_order_paid') || ! function_exists('mmn_lms_effective_rzp')) {
        return;
    }
    $rzp = mmn_lms_effective_rzp();
    if (empty($rzp['key_id']) || empty($rzp['key_secret'])) {
        return;
    }
    $orders = get_posts(['post_type' => 'mmn_order', 'post_status' => 'private', 'numberposts' => 50,
        'date_query' => [['after' => '2 days ago']], 'meta_key' => 'status', 'meta_value' => 'created']);
    foreach ($orders as $order) {
        $id = get_post_meta($order->ID, 'rzp_order_id', true);
        if (! $id) {
            continue;
        }
        $res = wp_remote_get('https://api.razorpay.com/v1/orders/' . rawurlencode($id) . '/payments', ['timeout' => 15,
            'headers' => ['Authorization' => 'Basic ' . base64_encode($rzp['key_id'] . ':' . $rzp['key_secret'])]]);
        foreach ((array) (json_decode(wp_remote_retrieve_body($res), true)['items'] ?? []) as $p) {
            if ($p['status'] === 'captured' && (int) $p['amount'] === (int) get_post_meta($order->ID, 'amount', true)) {
                mmn_lms_order_paid($order->ID, $p['id']);
                break;
            }
        }
    }
});
