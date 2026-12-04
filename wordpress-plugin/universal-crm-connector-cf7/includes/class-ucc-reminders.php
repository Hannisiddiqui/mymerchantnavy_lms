<?php
/**
 * Drop-off Recovery Engine (Manual & Scheduled Auto Email / SMS Reminders).
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Reminders
{
    public static function init()
    {
        add_filter('cron_schedules', [__CLASS__, 'add_cron_interval']);
        add_action('ucc_dropoff_recovery_cron', [__CLASS__, 'run_auto_recovery_sweep']);

        if (! wp_next_scheduled('ucc_dropoff_recovery_cron')) {
            wp_schedule_event(time() + 300, 'ucc_every_15_minutes', 'ucc_dropoff_recovery_cron');
        }
    }

    public static function add_cron_interval($schedules)
    {
        if (! isset($schedules['ucc_every_15_minutes'])) {
            $schedules['ucc_every_15_minutes'] = [
                'interval' => 900,
                'display'  => __('Every 15 Minutes (MMN Drop-off Recovery)', 'universal-crm-connector-cf7'),
            ];
        }
        return $schedules;
    }

    public static function get_settings()
    {
        $defaults = [
            'auto_enabled'  => 'no',
            'delay_minutes' => 30,
            'channel'       => 'both',
            'max_reminders' => 2,
            'email_subject' => 'You are one step away from your {course_title}!',
            'email_body'    => "<p>Hi {name},</p>\n<p>You verified your mobile number and filled your details for <strong>{course_title}</strong> (&#8377;{price}). You are just <strong>one step away</strong> from activating your pass.</p>\n<p>Your details are already saved &mdash; click below to jump straight back to payment without re-entering anything:</p>",
            'sms_template'  => 'Hi {name}, you are 1 step away from unlocking {course_title} (Rs.{price}) on My Merchant Navy. Complete payment here: {resume_url}',
        ];
        $saved = get_option('ucc_reminder_settings', []);
        return is_array($saved) ? array_merge($defaults, $saved) : $defaults;
    }

    /**
     * Build resume URL directly targeting the course page with a signed 7-day token.
     */
    public static function build_resume_url($funnel_row)
    {
        $base = '';
        if (! empty($funnel_row->page_id)) {
            $base = get_permalink((int) $funnel_row->page_id);
        }
        if (empty($base) && ! empty($funnel_row->page_slug)) {
            $base = home_url('/' . trim($funnel_row->page_slug, '/') . '/');
        }
        if (empty($base)) {
            $base = home_url('/');
        }

        $token = UCC_Security::issue_resume_token($funnel_row->phone, $funnel_row->course_slug);
        return add_query_arg('mmn_resume', $token, $base);
    }

    /**
     * Send recovery reminder for a single WordPress funnel row (and sync to LMS).
     */
    public static function send_for_funnel($funnel_id, $override_channel = '', $override_subject = '', $override_body = '', $override_sms = '')
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_student_funnels';
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d LIMIT 1", (int) $funnel_id));

        if (! $row) {
            return ['ok' => false, 'message' => __('Funnel record not found.', 'universal-crm-connector-cf7')];
        }
        if ($row->stage === 'paid' || ! empty($row->paid_at)) {
            return ['ok' => false, 'message' => __('Student already completed payment for this pass.', 'universal-crm-connector-cf7')];
        }

        $cfg     = self::get_settings();
        $channel = $override_channel !== '' ? $override_channel : $cfg['channel'];
        $name    = ! empty($row->name) ? $row->name : 'Aspirant';
        $course  = ! empty($row->course_title) ? $row->course_title : (! empty($row->page_title) ? $row->page_title : 'Course Pass');
        $price   = number_format((float) $row->amount, 0);
        $resume  = self::build_resume_url($row);

        $vars = [
            '{name}'         => esc_html($name),
            '{course_title}' => esc_html($course),
            '{price}'        => esc_html($price),
            '{resume_url}'   => esc_url($resume),
            '{phone}'        => esc_html($row->phone),
        ];

        $subject_tpl = $override_subject !== '' ? $override_subject : $cfg['email_subject'];
        $body_tpl    = $override_body !== '' ? $override_body : $cfg['email_body'];
        $sms_tpl     = $override_sms !== '' ? $override_sms : $cfg['sms_template'];

        $subject  = strtr(wp_strip_all_tags($subject_tpl), [
            '{name}' => $name, '{course_title}' => $course, '{price}' => $price, '{phone}' => $row->phone,
        ]);
        $raw_html = strtr($body_tpl, $vars);
        $email_html = self::wrap_email_html($subject, $raw_html, $resume, $course);
        $sms_text = strtr($sms_tpl, [
            '{name}'         => $name,
            '{course_title}' => $course,
            '{price}'        => $price,
            '{resume_url}'   => $resume,
            '{phone}'        => $row->phone,
        ]);

        $email_sent = false;
        $sms_sent   = false;
        $notes      = [];

        // 1. Send Email via WordPress wp_mail (uses WP Mail SMTP Pro on mymerchantnavy.com)
        if (in_array($channel, ['email', 'both'], true) && is_email($row->email)) {
            $headers = ['Content-Type: text/html; charset=UTF-8'];
            $sent    = wp_mail($row->email, $subject, $email_html, $headers);
            if ($sent) {
                $email_sent = true;
            } else {
                $notes[] = 'wp_mail failed';
            }
        }

        // 2. Ask LMS to dispatch SMS (and email fallback if wp_mail skipped) + log on LMS
        if (UCC_LMS_Bridge::is_configured()) {
            $lms_channel = $email_sent ? ($channel === 'both' ? 'sms' : '') : $channel;
            if ($lms_channel !== '') {
                [$ok, $res] = UCC_LMS_Bridge::send_hub_reminder([
                    'funnel_id'  => (int) $row->lms_funnel_id,
                    'student_id' => (int) $row->lms_user_id,
                    'phone'      => $row->phone,
                    'email'      => is_email($row->email) ? $row->email : null,
                    'channel'    => $lms_channel,
                    'subject'    => $subject,
                    'email_html' => $email_html,
                    'sms_text'   => $sms_text,
                ]);
                if ($ok && is_array($res)) {
                    if (! empty($res['email_sent'])) {
                        $email_sent = true;
                    }
                    if (! empty($res['sms_sent'])) {
                        $sms_sent = true;
                    }
                    if (! empty($res['errors'])) {
                        $notes = array_merge($notes, (array) $res['errors']);
                    }
                }
            }
        }

        if ($email_sent || $sms_sent) {
            $delivered_channel = ($email_sent && $sms_sent) ? 'both' : ($email_sent ? 'email' : 'sms');
            $wpdb->update(
                $table,
                [
                    'reminder_count'        => (int) $row->reminder_count + 1,
                    'last_reminded_at'      => current_time('mysql'),
                    'last_reminder_channel' => $delivered_channel,
                ],
                ['id' => (int) $row->id]
            );

            return [
                'ok'      => true,
                'channel' => $delivered_channel,
                'message' => sprintf(__('Reminder delivered via %s.', 'universal-crm-connector-cf7'), strtoupper($delivered_channel)),
            ];
        }

        return [
            'ok'      => false,
            'message' => __('No reminder could be delivered (missing valid email or active transactional SMS gateway).', 'universal-crm-connector-cf7') . ($notes ? ' ' . implode('; ', $notes) : ''),
        ];
    }

    /**
     * Automated cron sweep for payment drop-offs.
     */
    public static function run_auto_recovery_sweep($force = false)
    {
        $cfg = self::get_settings();
        if (! $force && $cfg['auto_enabled'] !== 'yes') {
            return ['checked' => 0, 'sent' => 0];
        }

        global $wpdb;
        $table         = $wpdb->prefix . 'ucc_student_funnels';
        $delay_minutes = max(5, (int) $cfg['delay_minutes']);
        $max_reminders = max(1, min(5, (int) $cfg['max_reminders']));
        $cutoff_mysql  = gmdate('Y-m-d H:i:s', time() - ($delay_minutes * 60));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table
             WHERE left_at_payment = 1
               AND paid_at IS NULL
               AND stage IN ('payment_initiated', 'payment_abandoned')
               AND reminder_count < %d
               AND updated_at <= %s
               AND (last_reminded_at IS NULL OR last_reminded_at <= %s)
             ORDER BY updated_at ASC
             LIMIT 25",
            $max_reminders,
            $cutoff_mysql,
            gmdate('Y-m-d H:i:s', time() - 86400)
        ));

        $sent_count = 0;
        foreach ($rows as $r) {
            $res = self::send_for_funnel($r->id);
            if (! empty($res['ok'])) {
                $sent_count++;
            }
        }

        return ['checked' => count($rows), 'sent' => $sent_count];
    }

    private static function wrap_email_html($subject, $body_html, $resume_url, $course_title)
    {
        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#0f172a;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:14px;border:1px solid #e2e8f0;overflow:hidden;">'
            . '<div style="background:#0b1e3d;color:#ffffff;padding:20px 24px;">'
            . '<div style="font-size:12px;letter-spacing:0.08em;text-transform:uppercase;opacity:0.8;">My Merchant Navy</div>'
            . '<h2 style="margin:6px 0 0;font-size:20px;line-height:1.3;">' . esc_html($subject) . '</h2>'
            . '</div>'
            . '<div style="padding:24px;font-size:15px;line-height:1.6;color:#334155;">'
            . $body_html
            . '<p style="margin:22px 0;"><a href="' . esc_url($resume_url) . '" style="display:inline-block;padding:13px 26px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:700;font-size:15px;">Resume ' . esc_html($course_title) . ' Payment &rarr;</a></p>'
            . '<p style="font-size:12.5px;color:#64748b;margin-top:20px;border-top:1px solid #e2e8f0;padding-top:14px;">This secure link pre-loads your verified details so you can finish your pass purchase in one step.</p>'
            . '</div></div></body></html>';
    }
}

