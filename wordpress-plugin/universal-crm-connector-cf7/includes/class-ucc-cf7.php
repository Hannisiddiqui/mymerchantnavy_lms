<?php
/**
 * Contact Form 7 Form Detection and Submission Interceptor.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_CF7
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
        // Hook into CF7 when mail is sent successfully.
        // We use priority 20 so CF7's own mail and Google Sheets connector finish first.
        add_action('wpcf7_mail_sent', [$this, 'handle_cf7_submission'], 20, 1);
    }

    /**
     * Check whether Contact Form 7 is active.
     */
    public static function is_cf7_active()
    {
        return class_exists('WPCF7') || defined('WPCF7_VERSION');
    }

    /**
     * Get all Contact Form 7 forms on the site.
     *
     * @return array Array of objects with id, title, and tags
     */
    public static function get_forms()
    {
        $forms = [];

        if (class_exists('WPCF7_ContactForm')) {
            $cf7_forms = WPCF7_ContactForm::find([
                'posts_per_page' => -1,
                'post_status'    => 'any',
            ]);

            foreach ($cf7_forms as $item) {
                $form_id = $item->id();
                $forms[] = (object) [
                    'id'     => $form_id,
                    'title'  => $item->title(),
                    'tags'   => self::get_form_tags($item),
                ];
            }
        } else {
            // Fallback via post query if WPCF7 class not loaded yet in admin
            $posts = get_posts([
                'post_type'      => 'wpcf7_contact_form',
                'posts_per_page' => -1,
                'post_status'    => 'any',
            ]);
            foreach ($posts as $p) {
                $forms[] = (object) [
                    'id'     => $p->ID,
                    'title'  => $p->post_title,
                    'tags'   => [],
                ];
            }
        }

        return $forms;
    }

    /**
     * Extract all input tag names from a CF7 form.
     */
    public static function get_form_tags($contact_form)
    {
        $tags = [];
        if (! $contact_form instanceof WPCF7_ContactForm) {
            if (is_numeric($contact_form) && class_exists('WPCF7_ContactForm')) {
                $contact_form = WPCF7_ContactForm::get_instance($contact_form);
            } else {
                return $tags;
            }
        }

        if ($contact_form) {
            $manager = $contact_form->scan_form_tags();
            foreach ($manager as $tag) {
                if (! empty($tag->name)) {
                    $tags[] = [
                        'name'     => $tag->name,
                        'type'     => $tag->type,
                        'basetype' => $tag->basetype,
                        'required' => str_ends_with($tag->type, '*'),
                    ];
                }
            }
        }

        return $tags;
    }

    /**
     * Handles CF7 submission after mail has been sent.
     * Guaranteed not to interrupt CF7 mail sending or Google Sheets.
     *
     * @param WPCF7_ContactForm $contact_form
     */
    public function handle_cf7_submission($contact_form)
    {
        try {
            $submission = WPCF7_Submission::get_instance();
            if (! $submission) {
                return;
            }

            $form_id = $contact_form->id();
            $form_title = $contact_form->title();

            // Look up mapping configuration for this form
            $mapping = UCC_Database::get_mapping_for_form($form_id);
            if (! $mapping || ! $mapping->enabled) {
                return;
            }

            $connection = UCC_Database::get_connection($mapping->connection_id);
            if (! $connection) {
                return;
            }

            // Extract posted data safely
            $posted_data = $submission->get_posted_data();

            // 1. Resolve Lead Origin Page URL & Page Title
            $container_post_id = (int) $submission->get_meta('container_post_id');
            $page_url = $submission->get_meta('url');
            if (empty($page_url)) {
                $page_url = wp_get_referer() ?: (isset($_SERVER['HTTP_REFERER']) ? sanitize_url($_SERVER['HTTP_REFERER']) : '');
            }
            if (empty($page_url) && $container_post_id > 0) {
                $page_url = get_permalink($container_post_id);
            }
            if (empty($page_url)) {
                $page_url = home_url('/');
            }

            $page_title = '';
            if ($container_post_id > 0) {
                $page_title = get_the_title($container_post_id);
            }
            if (empty($page_title) && ! empty($page_url)) {
                $pid = url_to_postid($page_url);
                if ($pid > 0) {
                    $page_title = get_the_title($pid);
                }
            }
            if (empty($page_title) && ! empty($page_url)) {
                if (trailingslashit($page_url) === trailingslashit(home_url('/'))) {
                    $front_id = (int) get_option('page_on_front');
                    $page_title = $front_id ? get_the_title($front_id) : get_bloginfo('name');
                } else {
                    $path_part = trim(wp_parse_url($page_url, PHP_URL_PATH), '/');
                    if (! empty($path_part)) {
                        $segs = explode('/', $path_part);
                        $page_title = ucwords(str_replace(['-', '_'], ' ', end($segs)));
                    }
                }
            }
            if (empty($page_title)) {
                $page_title = $form_title ?: 'Website Lead';
            }

            // 2. Candidate Fields for Quality and Duplicate Validation
            $raw_name  = $posted_data['full-name'] ?? ($posted_data['name'] ?? ($posted_data['your-name'] ?? ''));
            $raw_phone = $posted_data['whatsapp'] ?? ($posted_data['phone'] ?? ($posted_data['mobile'] ?? ''));
            $raw_email = $posted_data['email'] ?? ($posted_data['your-email'] ?? ($posted_data['email_from'] ?? ''));
            $raw_city  = $posted_data['city'] ?? ($posted_data['your-city'] ?? '');

            // 3. Lead Quality Guard: Reject fake names, invalid phones, non-Indian cities, or junk emails
            if (class_exists('UCC_Validator')) {
                list($is_clean, $junk_reason) = UCC_Validator::validate_all_lead_data($raw_name, $raw_phone, $raw_city, $raw_email);
                if (! $is_clean) {
                    UCC_Logger::log_delivery([
                        'submission_id'     => wp_generate_uuid4(),
                        'cf7_form_id'       => $form_id,
                        'cf7_form_title'    => $form_title,
                        'connection_name'   => $connection->name,
                        'source_label'      => $mapping->source_label,
                        'endpoint_url'      => $connection->endpoint_url,
                        'http_method'       => $connection->http_method ?: 'POST',
                        'http_code'         => 422,
                        'status'            => 'rejected_junk_lead',
                        'execution_time_ms' => 0,
                        'request_payload'   => wp_json_encode([
                            'name'       => $raw_name,
                            'phone'      => $raw_phone,
                            'city'       => $raw_city,
                            'email'      => $raw_email,
                            'page_url'   => $page_url,
                            'reason'     => $junk_reason,
                        ]),
                        'response_body'     => 'Lead rejected by Quality Guard: ' . $junk_reason . '. Clutter prevented from entering CRM.',
                        'error_message'     => $junk_reason,
                        'retry_count'       => 0,
                    ]);
                    return; // Prevent junk lead from reaching Odoo CRM
                }
            }

            // 4. Smart Deduplication & History Tracking
            // Submissions on the same form are dispatched to Odoo CRM where they are
            // intelligently appended to the lead's Repeat Inquiry History rather than creating clutter.
            // Submissions on different forms create separate, distinct leads in the pipeline.
            if (class_exists('UCC_Deduplicator')) {
                $duplicate = UCC_Deduplicator::is_duplicate($page_url, $raw_phone, $raw_email, $form_id);
                if ($duplicate !== false) {
                    UCC_Logger::log_delivery([
                        'submission_id'     => wp_generate_uuid4(),
                        'cf7_form_id'       => $form_id,
                        'cf7_form_title'    => $form_title,
                        'connection_name'   => $connection->name,
                        'source_label'      => $mapping->source_label,
                        'endpoint_url'      => $connection->endpoint_url,
                        'http_method'       => $connection->http_method ?: 'POST',
                        'http_code'         => 200,
                        'status'            => 'repeat_submission_detected',
                        'execution_time_ms' => 0,
                        'request_payload'   => wp_json_encode([
                            'phone'      => $raw_phone,
                            'email'      => $raw_email,
                            'page_url'   => $page_url,
                            'page_title' => $page_title,
                            'action'     => 'Forwarding repeat submission to Odoo to update lead history',
                            'prev_lead'  => $duplicate['lead_id'] ?? 0,
                        ]),
                        'response_body'     => 'Repeat submission detected. Forwarding to CRM to capture in inquiry history.',
                        'error_message'     => '',
                        'retry_count'       => 0,
                    ]);
                }
            }

            // Build metadata
            $meta = [
                'cf7_form_id'    => $form_id,
                'cf7_form_title' => $form_title,
                'submission_id'  => wp_generate_uuid4(),
                'source_label'   => $mapping->source_label,
                'submitted_at'   => current_time('mysql'),
                'remote_ip'      => $submission->get_meta('remote_ip') ?: '',
                'page_url'       => $page_url,
                'page_title'     => $page_title,
            ];

            // Build payload using mapper
            $payload = UCC_Mapper::build_payload($posted_data, $mapping, $meta);

            // Pass resolved page details into payload if not already present
            if (empty($payload['page_url'])) {
                $payload['page_url'] = $page_url;
            }
            if (empty($payload['page_title'])) {
                $payload['page_title'] = $page_title;
            }

            // Dispatch HTTP request to CRM
            UCC_Dispatcher::dispatch($connection, $payload, $mapping, $meta);

        } catch (\Throwable $e) {
            // Never crash the submission flow
            error_log('[Universal CRM Connector] Error handling submission: ' . $e->getMessage());
        }
    }
}

