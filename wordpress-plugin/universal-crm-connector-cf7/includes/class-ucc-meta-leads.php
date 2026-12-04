<?php
/**
 * Meta (Facebook / Instagram) Lead Ads -> Odoo CRM webhook receiver.
 *
 * Receives Meta leadgen webhooks, verifies the X-Hub-Signature-256 HMAC,
 * fetches the full lead from the Graph API, normalises the answers and
 * creates/updates the lead in Odoo CRM through the existing JSON-RPC gateway.
 *
 * Ships disabled by default ("Beta"). The owner can review captured leads,
 * run a test lead and then enable / switch to Live from the admin screen.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Meta_Leads
{
    const OPTION_ENABLED  = 'ucc_meta_leads_enabled';
    const OPTION_MODE     = 'ucc_meta_leads_mode';
    const OPTION_SETTINGS = 'ucc_meta_leads_settings';

    const REST_NAMESPACE = 'ucc/v1';
    const REST_ROUTE     = '/meta-leads';

    /** @var UCC_Meta_Leads|null */
    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function init()
    {
        self::instance();
    }

    private function __construct()
    {
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_filter('rest_pre_serve_request', [$this, 'serve_plain_verification'], 10, 4);

        foreach ([
            'ucc_meta_save_settings'     => 'ajax_save_settings',
            'ucc_meta_toggle_sync'       => 'ajax_toggle_sync',
            'ucc_meta_set_mode'          => 'ajax_set_mode',
            'ucc_meta_regenerate_token'  => 'ajax_regenerate_verify_token',
            'ucc_meta_send_test'         => 'ajax_send_test_lead',
            'ucc_meta_retry_lead'        => 'ajax_retry_lead',
        ] as $action => $method) {
            add_action('wp_ajax_' . $action, [$this, $method]);
        }
    }

    // =========================================================================
    // Settings
    // =========================================================================

    public static function default_settings()
    {
        return [
            'graph_version'  => 'v21.0',
            'verify_token'   => '',
            'app_secret_enc' => '',
            'page_token_enc' => '',
            'page_id'        => '',
            'source_label'   => 'Meta Lead Ads',
            'connection_id'  => 0,
        ];
    }

    public static function get_settings()
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        if (! is_array($saved)) {
            $saved = [];
        }

        $settings = array_merge(self::default_settings(), $saved);

        if (empty($settings['verify_token'])) {
            $settings['verify_token'] = wp_generate_password(32, false, false);
            update_option(self::OPTION_SETTINGS, $settings);
        }

        return $settings;
    }

    public static function get_secret($key)
    {
        $settings = self::get_settings();
        $option   = $key === 'app_secret' ? 'app_secret_enc' : 'page_token_enc';
        if (empty($settings[$option])) {
            return '';
        }
        return (string) UCC_Database::decrypt_secret($settings[$option]);
    }

    public static function webhook_url()
    {
        return rest_url(self::REST_NAMESPACE . self::REST_ROUTE);
    }

    public static function is_enabled()
    {
        return get_option(self::OPTION_ENABLED, 'no') === 'yes';
    }

    public static function is_beta()
    {
        return get_option(self::OPTION_MODE, 'beta') !== 'live';
    }

    // =========================================================================
    // REST webhook
    // =========================================================================

    public function register_rest_routes()
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'handle_verification'],
                'permission_callback' => '__return_true',
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'handle_webhook'],
                'permission_callback' => '__return_true',
            ],
        ]);
    }

    /**
     * Meta webhook verification handshake (hub.mode=subscribe).
     */
    public function handle_verification($request)
    {
        $params = $request->get_query_params();
        $mode      = isset($params['hub_mode']) ? (string) $params['hub_mode'] : (string) ($params['hub.mode'] ?? '');
        $token     = isset($params['hub_verify_token']) ? (string) $params['hub_verify_token'] : (string) ($params['hub.verify_token'] ?? '');
        $challenge = isset($params['hub_challenge']) ? (string) $params['hub_challenge'] : (string) ($params['hub.challenge'] ?? '');

        $settings = self::get_settings();
        $expected = (string) $settings['verify_token'];

        if ($mode !== 'subscribe' || $expected === '' || ! hash_equals($expected, $token)) {
            UCC_Logger::log_delivery([
                'submission_id'     => 'meta-verify-' . wp_generate_uuid4(),
                'cf7_form_id'       => 0,
                'cf7_form_title'    => 'Meta Webhook Verification',
                'connection_name'   => 'Meta Lead Ads',
                'source_label'      => 'Meta Lead Ads',
                'endpoint_url'      => self::webhook_url(),
                'http_method'       => 'GET (Meta Verification)',
                'http_code'         => 403,
                'status'            => 'failed',
                'execution_time_ms' => 0,
                'request_payload'   => wp_json_encode(['mode' => $mode]),
                'response_body'     => '',
                'error_message'     => 'Meta verification token mismatch. Copy the Verify Token from the plugin into the Meta App webhook settings.',
                'retry_count'       => 0,
            ]);
            return new WP_REST_Response(['error' => 'verification failed'], 403);
        }

        // Served as raw text by serve_plain_verification().
        return new WP_REST_Response(['plain' => $challenge], 200);
    }

    /**
     * Echo the hub.challenge exactly as Meta expects (not JSON encoded).
     */
    public function serve_plain_verification($served, $result, $request, $server)
    {
        if ($request->get_route() !== '/' . self::REST_NAMESPACE . self::REST_ROUTE || $request->get_method() !== 'GET') {
            return $served;
        }

        $data = $result instanceof WP_REST_Response ? $result->get_data() : null;
        if (is_array($data) && isset($data['plain'])) {
            if (! headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo (string) $data['plain']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            return true;
        }

        return $served;
    }

    /**
     * Receive a Meta leadgen event.
     */
    public function handle_webhook($request)
    {
        $raw    = (string) $request->get_body();
        $secret = self::get_secret('app_secret');

        if ($secret === '') {
            UCC_Logger::log_delivery([
                'submission_id'     => 'meta-webhook-' . wp_generate_uuid4(),
                'cf7_form_id'       => 0,
                'cf7_form_title'    => 'Meta Lead Ads Webhook',
                'connection_name'   => 'Meta Lead Ads',
                'source_label'      => 'Meta Lead Ads',
                'endpoint_url'      => self::webhook_url(),
                'http_method'       => 'POST (Meta Webhook)',
                'http_code'         => 403,
                'status'            => 'rejected_signature',
                'execution_time_ms' => 0,
                'request_payload'   => '[rejected: no app secret]',
                'response_body'     => '',
                'error_message'     => 'Meta App Secret is not configured, so the webhook cannot be authenticated. Save the App Secret in the Meta Leads tab.',
                'retry_count'       => 0,
            ]);
            return new WP_REST_Response(['error' => 'app secret not configured'], 403);
        }

        $sig256 = trim((string) $request->get_header('x-hub-signature-256'));
        $sig1   = trim((string) $request->get_header('x-hub-signature'));
        $valid  = false;

        if ($sig256 !== '') {
            $valid = hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig256);
        } elseif ($sig1 !== '') {
            $valid = hash_equals('sha1=' . hash_hmac('sha1', $raw, $secret), $sig1);
        }

        if (! $valid) {
            UCC_Logger::log_delivery([
                'submission_id'     => 'meta-webhook-' . wp_generate_uuid4(),
                'cf7_form_id'       => 0,
                'cf7_form_title'    => 'Meta Lead Ads Webhook',
                'connection_name'   => 'Meta Lead Ads',
                'source_label'      => 'Meta Lead Ads',
                'endpoint_url'      => self::webhook_url(),
                'http_method'       => 'POST (Meta Webhook)',
                'http_code'         => 401,
                'status'            => 'rejected_signature',
                'execution_time_ms' => 0,
                'request_payload'   => '[signature rejected]',
                'response_body'     => '',
                'error_message'     => 'Meta X-Hub-Signature-256 did not match the configured App Secret. Webhook rejected.',
                'retry_count'       => 0,
            ]);
            return new WP_REST_Response(['error' => 'invalid signature'], 401);
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || (($data['object'] ?? '') !== 'page')) {
            return new WP_REST_Response(['error' => 'unsupported payload'], 400);
        }

        $handled = 0;
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            $entry_page_id = sanitize_text_field((string) ($entry['id'] ?? ''));

            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'leadgen') {
                    continue;
                }

                $value = (array) ($change['value'] ?? []);
                if (empty($value['page_id']) && $entry_page_id !== '') {
                    $value['page_id'] = $entry_page_id;
                }

                try {
                    $this->process_lead($value);
                } catch (\Throwable $e) {
                    UCC_Logger::log_delivery([
                        'submission_id'     => 'meta-' . sanitize_text_field((string) ($value['leadgen_id'] ?? wp_generate_uuid4())),
                        'cf7_form_id'       => 0,
                        'cf7_form_title'    => 'Meta Lead Ads Webhook',
                        'connection_name'   => 'Meta Lead Ads',
                        'source_label'      => 'Meta Lead Ads',
                        'endpoint_url'      => self::webhook_url(),
                        'http_method'       => 'POST (Meta Webhook)',
                        'http_code'         => 500,
                        'status'            => 'failed',
                        'execution_time_ms' => 0,
                        'request_payload'   => '[unexpected error]',
                        'response_body'     => '',
                        'error_message'     => 'Unexpected Meta lead processing error: ' . $e->getMessage(),
                        'retry_count'       => 0,
                    ]);
                }

                $handled++;
            }
        }

        return new WP_REST_Response(['status' => 'ok', 'handled' => $handled], 200);
    }

    // =========================================================================
    // Lead processing
    // =========================================================================

    /**
     * Fetch a Meta lead, normalise it and push it to Odoo.
     *
     * @param array $value   Webhook "value" object (leadgen_id, form_id, page_id...)
     * @param bool  $force   Re-process even if a terminal status is already stored.
     * @param int   $row_id  Existing local row to update.
     * @return bool|WP_Error
     */
    public function process_lead(array $value, $force = false, $row_id = 0)
    {
        $leadgen_id = sanitize_text_field((string) ($value['leadgen_id'] ?? ''));
        if ($leadgen_id === '') {
            return new WP_Error('meta_missing_leadgen', 'Webhook payload has no leadgen_id.');
        }

        $settings = self::get_settings();
        $page_id  = sanitize_text_field((string) ($value['page_id'] ?? ''));
        $filter   = trim((string) ($settings['page_id'] ?? ''));

        // Optional page filter: ignore events from other pages.
        if ($filter !== '' && $page_id !== '' && $filter !== $page_id) {
            return true;
        }

        $existing = $row_id > 0 ? self::get_row($row_id) : self::find_by_leadgen($leadgen_id);
        if ($existing && ! $force && in_array((string) $existing->status, ['success', 'processing', 'ignored_disabled'], true)) {
            return true;
        }

        $base = [
            'leadgen_id'   => $leadgen_id,
            'form_id'      => sanitize_text_field((string) ($value['form_id'] ?? '')),
            'page_id'      => $page_id,
            'ad_id'        => sanitize_text_field((string) ($value['ad_id'] ?? '')),
            'campaign_id'  => sanitize_text_field((string) ($value['campaign_id'] ?? '')),
            'mode'         => self::is_beta() ? 'beta' : 'live',
            'status'       => 'processing',
            'raw_payload'  => wp_json_encode($value),
        ];

        if ($existing) {
            $row_id = (int) $existing->id;
            self::update_lead($row_id, $base);
        } else {
            $row_id = self::record_lead($base);
        }

        if (! $row_id) {
            return new WP_Error('meta_db_error', 'Could not store the Meta lead in the local table.');
        }

        $lead = $this->fetch_lead($leadgen_id);
        if (is_wp_error($lead)) {
            self::update_lead($row_id, [
                'status'        => 'failed',
                'error_message' => $lead->get_error_message(),
            ]);
            $this->log_meta_result($value, 'failed', 0, '', $lead->get_error_message());
            return $lead;
        }

        $form_id    = sanitize_text_field((string) ($lead['form_id'] ?? $base['form_id']));
        $form_name  = $this->fetch_form_name($form_id);
        $mapped     = $this->map_fields((array) ($lead['field_data'] ?? []));

        self::update_lead($row_id, [
            'form_id'      => $form_id,
            'form_name'    => $form_name,
            'full_name'    => $mapped['full_name'],
            'email'        => $mapped['email'],
            'phone'        => $mapped['phone'],
            'city'         => $mapped['city'],
            'raw_payload'  => wp_json_encode($lead),
        ]);

        // Beta capture: store the lead locally but do not touch Odoo until enabled.
        if (! self::is_enabled()) {
            self::update_lead($row_id, ['status' => 'ignored_disabled']);
            $this->log_meta_result(
                $value,
                'ignored_disabled',
                0,
                '',
                'Meta Lead Sync is disabled (Beta). Lead captured locally; enable Meta Sync to send new leads to Odoo.',
                $mapped,
                $form_name
            );
            return true;
        }

        $connection = self::get_odoo_connection();
        if (! $connection) {
            self::update_lead($row_id, [
                'status'        => 'failed',
                'error_message' => 'No Odoo CRM connection configured.',
            ]);
            $this->log_meta_result($value, 'failed', 0, '', 'No Odoo CRM connection configured.', $mapped, $form_name);
            return new WP_Error('meta_no_odoo', 'No Odoo CRM connection configured.');
        }

        $payload = $this->build_payload($mapped, $lead, $value, $form_name);
        $mapping = (object) [
            'cf7_form_id'  => 0,
            'source_label' => $payload['source'],
        ];
        $meta = [
            'submission_id'  => 'meta-' . $leadgen_id,
            'cf7_form_id'    => 0,
            'cf7_form_title' => $form_name ?: 'Meta Lead Ads',
            'source_label'   => $payload['source'],
            'submitted_at'   => current_time('mysql'),
            'page_url'       => 'https://www.facebook.com/',
            'page_title'     => $form_name ?: 'Meta Lead Ads',
        ];

        $result = UCC_Dispatcher::dispatch($connection, $payload, $mapping, $meta);

        if (! empty($result['success'])) {
            $body     = json_decode((string) ($result['body'] ?? ''), true);
            $lead_id  = is_array($body) ? (int) ($body['lead_id'] ?? 0) : 0;
            $odoo_url = is_array($body) ? (string) ($body['odoo_url'] ?? '') : '';

            self::update_lead($row_id, [
                'status'        => 'success',
                'odoo_lead_id'  => $lead_id,
                'odoo_url'      => $odoo_url,
                'response_body' => UCC_Dispatcher::sanitize_response_for_logging((string) ($result['body'] ?? '')),
                'error_message' => '',
            ]);

            return true;
        }

        $error = (string) ($result['error'] ?? 'Odoo dispatch failed.');
        self::update_lead($row_id, [
            'status'        => 'failed',
            'response_body' => UCC_Dispatcher::sanitize_response_for_logging((string) ($result['body'] ?? '')),
            'error_message' => $error,
        ]);

        return new WP_Error('meta_odoo_failed', $error);
    }

    /**
     * Fetch the full lead record from the Graph API.
     */
    private function fetch_lead($leadgen_id)
    {
        $settings = self::get_settings();
        $token    = self::get_secret('page_token');

        if ($token === '') {
            return new WP_Error('meta_no_token', 'Meta Page Access Token is not configured.');
        }

        $version = preg_replace('/[^0-9.]/', '', (string) $settings['graph_version']);
        if ($version === '') {
            $version = 'v21.0';
        }
        if (strpos($version, 'v') !== 0) {
            $version = 'v' . $version;
        }

        $url = 'https://graph.facebook.com/' . $version . '/' . rawurlencode($leadgen_id);
        $url = add_query_arg([
            'fields'       => 'id,created_time,ad_id,form_id,field_data',
            'access_token' => $token,
        ], $url);

        $response = wp_remote_get($url, [
            'timeout'   => 20,
            'sslverify' => true,
            'headers'   => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('meta_graph_network', 'Graph API network error: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || ! is_array($body)) {
            $msg = is_array($body) && ! empty($body['error']['message'])
                ? (string) $body['error']['message']
                : 'Graph API returned HTTP ' . $code . '.';
            return new WP_Error('meta_graph_error', $msg);
        }

        if (isset($body['error']['message'])) {
            return new WP_Error('meta_graph_error', (string) $body['error']['message']);
        }

        return $body;
    }

    /**
     * Resolve the Meta form name (cached for 12 hours).
     */
    private function fetch_form_name($form_id)
    {
        $form_id = sanitize_text_field((string) $form_id);
        if ($form_id === '') {
            return '';
        }

        $cache_key = 'ucc_meta_form_name_' . md5($form_id);
        $cached    = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $settings = self::get_settings();
        $token    = self::get_secret('page_token');
        if ($token === '') {
            return '';
        }

        $version = preg_replace('/[^0-9.]/', '', (string) $settings['graph_version']);
        if ($version === '') {
            $version = 'v21.0';
        }
        if (strpos($version, 'v') !== 0) {
            $version = 'v' . $version;
        }

        $url = add_query_arg([
            'fields'       => 'name',
            'access_token' => $token,
        ], 'https://graph.facebook.com/' . $version . '/' . rawurlencode($form_id));

        $response = wp_remote_get($url, ['timeout' => 15, 'sslverify' => true]);
        if (is_wp_error($response)) {
            return '';
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        $name = is_array($body) && ! empty($body['name']) ? sanitize_text_field((string) $body['name']) : '';

        if ($name !== '') {
            set_transient($cache_key, $name, 12 * HOUR_IN_SECONDS);
        }

        return $name;
    }

    /**
     * Convert Meta field_data into the flat shape used by the Odoo dispatcher.
     */
    private function map_fields(array $field_data)
    {
        $fields = [];

        foreach ($field_data as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = strtolower(trim((string) ($item['name'] ?? '')));
            if ($name === '') {
                continue;
            }
            $values = (array) ($item['values'] ?? []);
            $values = array_map('sanitize_text_field', $values);
            $fields[$name] = implode(', ', array_filter($values, 'strlen'));
        }

        $full_name = $fields['full_name'] ?? '';
        if ($full_name === '') {
            $full_name = trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''));
        }

        $email = $fields['email'] ?? ($fields['work_email'] ?? ($fields['email_address'] ?? ''));
        $email = is_email($email) ? $email : '';

        $phone = $fields['phone_number'] ?? ($fields['phone'] ?? ($fields['mobile'] ?? ($fields['whatsapp'] ?? '')));
        $phone = preg_replace('/[^0-9+]/', '', (string) $phone);
        if ($phone !== '' && class_exists('UCC_Security')) {
            $normalised = UCC_Security::normalize_phone($phone);
            if ($normalised !== '') {
                $phone = $normalised;
            }
        }

        $city = $fields['city'] ?? ($fields['city_name'] ?? '');

        return [
            'fields'    => $fields,
            'full_name' => sanitize_text_field($full_name),
            'email'     => $email,
            'phone'     => $phone,
            'city'      => sanitize_text_field($city),
        ];
    }

    /**
     * Build the dispatcher payload, tagged for Odoo.
     */
    private function build_payload(array $mapped, array $lead, array $value, $form_name)
    {
        $settings = self::get_settings();
        $source   = trim((string) $settings['source_label']);
        if ($source === '') {
            $source = 'Meta Lead Ads';
        }

        $beta = self::is_beta();
        if ($beta) {
            $source .= ' (BETA)';
        }

        $name = $mapped['full_name'] !== '' ? $mapped['full_name'] : 'Meta Lead';

        $payload = [
            'name'              => $name,
            'contact_name'      => $name,
            'email'             => $mapped['email'],
            'email_from'        => $mapped['email'],
            'phone'             => $mapped['phone'],
            'whatsapp'          => $mapped['phone'],
            'city'              => $mapped['city'],
            'source'            => $source,
            'form-source'       => $form_name ?: $source,
            'course'            => '',
            'eligibility'       => '',
            '_channel'          => 'meta',
            '_meta_mode'        => $beta ? 'beta' : 'live',
            'meta_leadgen_id'   => sanitize_text_field((string) ($value['leadgen_id'] ?? '')),
            'meta_form_id'      => sanitize_text_field((string) ($lead['form_id'] ?? ($value['form_id'] ?? ''))),
            'meta_form_name'    => sanitize_text_field((string) $form_name),
            'meta_page_id'      => sanitize_text_field((string) ($value['page_id'] ?? '')),
            'meta_ad_id'        => sanitize_text_field((string) ($lead['ad_id'] ?? ($value['ad_id'] ?? ''))),
            'meta_campaign_id'  => sanitize_text_field((string) ($value['campaign_id'] ?? '')),
            'meta_created_time' => sanitize_text_field((string) ($lead['created_time'] ?? ($value['created_time'] ?? ''))),
            'meta_platform'     => 'Facebook / Instagram Lead Ads',
        ];

        // Keep every custom question/answer in the Odoo description.
        foreach ((array) ($mapped['fields'] ?? []) as $key => $val) {
            $clean_key = preg_replace('/[^a-z0-9_]/', '_', strtolower((string) $key));
            if ($clean_key === '' || isset($payload[$clean_key]) || $clean_key[0] === '_') {
                continue;
            }
            $payload[$clean_key] = $val;
        }

        return $payload;
    }

    /**
     * Resolve the Odoo connection selected in the Meta settings (or auto-detect).
     */
    private static function get_odoo_connection()
    {
        $settings = self::get_settings();

        if (! empty($settings['connection_id'])) {
            $connection = UCC_Database::get_connection((int) $settings['connection_id']);
            if ($connection) {
                return $connection;
            }
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ucc_crm_connections';
        return $wpdb->get_row("SELECT * FROM $table WHERE crm_type = 'odoo' OR auth_type = 'odoo_api' ORDER BY id ASC LIMIT 1");
    }

    private function log_meta_result(array $value, $status, $http_code, $body, $error, array $mapped = [], $form_name = '')
    {
        UCC_Logger::log_delivery([
            'submission_id'     => 'meta-' . sanitize_text_field((string) ($value['leadgen_id'] ?? wp_generate_uuid4())),
            'cf7_form_id'       => 0,
            'cf7_form_title'    => $form_name ?: 'Meta Lead Ads',
            'connection_name'   => 'Odoo CRM (Meta Lead Ads)',
            'source_label'      => self::is_beta() ? 'Meta Lead Ads (BETA)' : 'Meta Lead Ads',
            'endpoint_url'      => self::webhook_url(),
            'http_method'       => 'POST (Meta Webhook)',
            'http_code'         => (int) $http_code,
            'status'            => $status,
            'execution_time_ms' => 0,
            'request_payload'   => UCC_Dispatcher::sanitize_payload_for_logging(array_merge([
                'leadgen_id' => sanitize_text_field((string) ($value['leadgen_id'] ?? '')),
                'form_id'    => sanitize_text_field((string) ($value['form_id'] ?? '')),
                'page_id'    => sanitize_text_field((string) ($value['page_id'] ?? '')),
            ], (array) ($mapped['fields'] ?? []))),
            'response_body'     => UCC_Dispatcher::sanitize_response_for_logging((string) $body),
            'error_message'     => $error,
            'retry_count'       => 0,
        ]);
    }

    // =========================================================================
    // Local storage
    // =========================================================================

    private static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ucc_meta_leads';
    }

    public static function record_lead(array $data)
    {
        global $wpdb;

        $row = array_merge([
            'leadgen_id'    => '',
            'form_id'       => '',
            'form_name'     => '',
            'page_id'       => '',
            'ad_id'         => '',
            'campaign_id'   => '',
            'full_name'     => '',
            'email'         => '',
            'phone'         => '',
            'city'          => '',
            'status'        => 'received',
            'mode'          => 'beta',
            'odoo_lead_id'  => 0,
            'odoo_url'      => '',
            'raw_payload'   => '',
            'response_body' => '',
            'error_message' => '',
        ], $data);

        $row['created_at'] = current_time('mysql');

        $wpdb->insert(self::table(), $row);
        return (int) $wpdb->insert_id;
    }

    public static function update_lead($id, array $data)
    {
        global $wpdb;
        $data['updated_at'] = current_time('mysql');
        return $wpdb->update(self::table(), $data, ['id' => (int) $id]);
    }

    public static function get_row($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id));
    }

    public static function find_by_leadgen($leadgen_id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE leadgen_id = %s', (string) $leadgen_id));
    }

    public static function get_recent($limit = 25)
    {
        global $wpdb;
        $limit = max(1, min(200, (int) $limit));
        $rows  = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit));
        return is_array($rows) ? $rows : [];
    }

    public static function count_by_status()
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT status, COUNT(*) AS total FROM ' . self::table() . ' GROUP BY status');
        $out  = [];
        foreach ((array) $rows as $row) {
            $out[(string) $row->status] = (int) $row->total;
        }
        return $out;
    }

    // =========================================================================
    // Admin AJAX
    // =========================================================================

    private function guard_ajax()
    {
        check_ajax_referer('ucc_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'universal-crm-connector-cf7')], 403);
        }
    }

    public function ajax_save_settings()
    {
        $this->guard_ajax();

        $settings = self::get_settings();

        $settings['graph_version'] = sanitize_text_field(wp_unslash($_POST['graph_version'] ?? 'v21.0'));
        if ($settings['graph_version'] === '') {
            $settings['graph_version'] = 'v21.0';
        }

        $settings['page_id'] = sanitize_text_field(wp_unslash($_POST['page_id'] ?? ''));
        $settings['source_label'] = sanitize_text_field(wp_unslash($_POST['source_label'] ?? 'Meta Lead Ads'));
        if ($settings['source_label'] === '') {
            $settings['source_label'] = 'Meta Lead Ads';
        }

        $settings['connection_id'] = (int) ($_POST['connection_id'] ?? 0);

        $verify_token = sanitize_text_field(wp_unslash($_POST['verify_token'] ?? ''));
        if ($verify_token !== '') {
            $settings['verify_token'] = $verify_token;
        }

        if (! empty($_POST['clear_app_secret'])) {
            $settings['app_secret_enc'] = '';
        } elseif (! empty($_POST['app_secret'])) {
            $settings['app_secret_enc'] = UCC_Database::encrypt_secret(sanitize_text_field(wp_unslash($_POST['app_secret'])));
        }

        if (! empty($_POST['clear_page_token'])) {
            $settings['page_token_enc'] = '';
        } elseif (! empty($_POST['page_token'])) {
            $settings['page_token_enc'] = UCC_Database::encrypt_secret(sanitize_text_field(wp_unslash($_POST['page_token'])));
        }

        update_option(self::OPTION_SETTINGS, $settings);

        wp_send_json_success([
            'message' => __('Meta Lead Ads settings saved.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_toggle_sync()
    {
        $this->guard_ajax();

        $enable = ! empty($_POST['enable']);
        update_option(self::OPTION_ENABLED, $enable ? 'yes' : 'no');

        wp_send_json_success([
            'enabled' => $enable,
            'message' => $enable
                ? __('Meta Lead Sync is now ON. New Meta leads will be pushed to Odoo (tagged BETA until you switch to Live).', 'universal-crm-connector-cf7')
                : __('Meta Lead Sync is OFF. New Meta leads are still captured locally but not sent to Odoo.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_set_mode()
    {
        $this->guard_ajax();

        $mode = sanitize_key($_POST['mode'] ?? 'beta');
        if (! in_array($mode, ['beta', 'live'], true)) {
            $mode = 'beta';
        }

        update_option(self::OPTION_MODE, $mode);

        wp_send_json_success([
            'mode'    => $mode,
            'message' => $mode === 'live'
                ? __('Meta Lead Ads is LIVE. Leads are no longer tagged BETA in Odoo.', 'universal-crm-connector-cf7')
                : __('Switched back to BETA. New Meta leads will be tagged BETA in Odoo so you can review them.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_regenerate_verify_token()
    {
        $this->guard_ajax();

        $settings = self::get_settings();
        $settings['verify_token'] = wp_generate_password(32, false, false);
        update_option(self::OPTION_SETTINGS, $settings);

        wp_send_json_success([
            'token'   => $settings['verify_token'],
            'message' => __('New Meta Verify Token generated. Paste it into your Meta App webhook settings and verify again.', 'universal-crm-connector-cf7'),
        ]);
    }

    public function ajax_send_test_lead()
    {
        $this->guard_ajax();

        $connection = self::get_odoo_connection();
        if (! $connection) {
            wp_send_json_error(['message' => __('No Odoo CRM connection found. Configure one under CRM Connections first.', 'universal-crm-connector-cf7')]);
        }

        $stamp = time();
        $phone = '9' . wp_rand(100000000, 999999999);

        $payload = [
            'name'              => 'Meta Beta Test Lead',
            'contact_name'      => 'Meta Beta Test Lead',
            'email'             => 'meta-beta-test+' . $stamp . '@mymerchantnavy.com',
            'email_from'        => 'meta-beta-test+' . $stamp . '@mymerchantnavy.com',
            'phone'             => $phone,
            'whatsapp'          => $phone,
            'city'              => 'Mumbai',
            'source'            => 'Meta Lead Ads (BETA TEST)',
            'form-source'       => 'Meta Beta Test Form',
            'course'            => '',
            'eligibility'       => '',
            '_channel'          => 'meta',
            '_meta_mode'        => 'beta',
            'meta_leadgen_id'   => 'TEST-' . $stamp,
            'meta_form_id'      => 'TEST-FORM',
            'meta_form_name'    => 'Meta Beta Test Form',
            'meta_page_id'      => (string) (self::get_settings()['page_id'] ?? ''),
            'meta_ad_id'        => 'TEST-AD',
            'meta_campaign_id'  => 'TEST-CAMPAIGN',
            'meta_created_time' => current_time('mysql'),
            'meta_platform'     => 'Facebook / Instagram Lead Ads',
            'test_note'         => 'Manual beta test from the WordPress admin.',
        ];

        $mapping = (object) [
            'cf7_form_id'  => 0,
            'source_label' => $payload['source'],
        ];
        $meta = [
            'submission_id'  => 'meta-test-' . $stamp,
            'cf7_form_id'    => 0,
            'cf7_form_title' => 'Meta Beta Test Form',
            'source_label'   => $payload['source'],
            'submitted_at'   => current_time('mysql'),
            'page_url'       => 'https://www.facebook.com/',
            'page_title'     => 'Meta Beta Test Form',
        ];

        $result = UCC_Dispatcher::dispatch($connection, $payload, $mapping, $meta);

        if (! empty($result['success'])) {
            $body    = json_decode((string) ($result['body'] ?? ''), true);
            $lead_id = is_array($body) ? (int) ($body['lead_id'] ?? 0) : 0;
            wp_send_json_success([
                'message' => sprintf(
                    __('Test lead sent to Odoo successfully (Lead #%d). It is tagged BETA TEST so you can delete it after checking.', 'universal-crm-connector-cf7'),
                    $lead_id
                ),
                'body' => $result['body'] ?? '',
            ]);
        }

        wp_send_json_error([
            'message' => (string) ($result['error'] ?? __('Odoo rejected the test lead.', 'universal-crm-connector-cf7')),
            'body'    => $result['body'] ?? '',
        ]);
    }

    public function ajax_retry_lead()
    {
        $this->guard_ajax();

        $row = self::get_row((int) ($_POST['id'] ?? 0));
        if (! $row) {
            wp_send_json_error(['message' => __('Meta lead not found.', 'universal-crm-connector-cf7')]);
        }

        if ($row->status === 'success') {
            wp_send_json_error(['message' => __('This lead was already created in Odoo.', 'universal-crm-connector-cf7')]);
        }

        $result = $this->process_lead([
            'leadgen_id' => $row->leadgen_id,
            'form_id'    => $row->form_id,
            'page_id'    => $row->page_id,
            'ad_id'      => $row->ad_id,
            'campaign_id' => $row->campaign_id,
        ], true, (int) $row->id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        $fresh = self::get_row((int) $row->id);
        wp_send_json_success([
            'message' => $fresh && $fresh->status === 'success'
                ? sprintf(__('Lead pushed to Odoo (Lead #%d).', 'universal-crm-connector-cf7'), (int) $fresh->odoo_lead_id)
                : __('Lead re-processed.', 'universal-crm-connector-cf7'),
        ]);
    }

    // =========================================================================
    // Admin screen
    // =========================================================================

    public function render_admin_tab()
    {
        $settings   = self::get_settings();
        $enabled    = self::is_enabled();
        $beta       = self::is_beta();
        $webhook    = self::webhook_url();
        $has_secret = self::get_secret('app_secret') !== '';
        $has_token  = self::get_secret('page_token') !== '';
        $connections = (array) UCC_Database::get_connections();
        $rows        = self::get_recent(25);
        $counts      = self::count_by_status();
        ?>
        <div class="ucc-box">
            <div class="ucc-box-head">
                <div>
                    <h2 style="margin:0;"><?php esc_html_e('Meta (Facebook / Instagram) Lead Ads → Odoo CRM', 'universal-crm-connector-cf7'); ?></h2>
                    <p class="description" style="margin:6px 0 0;">
                        <?php esc_html_e('Automatically capture Meta instant-form leads and create them in your Odoo CRM pipeline. This module ships in Beta and is disabled by default.', 'universal-crm-connector-cf7'); ?>
                    </p>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <span class="ucc-badge-<?php echo $enabled ? 'success' : 'muted'; ?>">
                        <?php echo $enabled ? esc_html__('SYNC ON', 'universal-crm-connector-cf7') : esc_html__('SYNC OFF', 'universal-crm-connector-cf7'); ?>
                    </span>
                    <span class="ucc-badge-<?php echo $beta ? 'warning' : 'success'; ?>">
                        <?php echo $beta ? esc_html__('BETA MODE', 'universal-crm-connector-cf7') : esc_html__('LIVE MODE', 'universal-crm-connector-cf7'); ?>
                    </span>
                </div>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="button" class="button <?php echo $enabled ? 'button-secondary' : 'button-primary'; ?>" id="uccMetaToggleSync" data-enable="<?php echo $enabled ? '0' : '1'; ?>">
                    <?php echo $enabled ? esc_html__('Disable Meta Lead Sync', 'universal-crm-connector-cf7') : esc_html__('Enable Meta Lead Sync', 'universal-crm-connector-cf7'); ?>
                </button>
                <button type="button" class="button" id="uccMetaToggleMode" data-mode="<?php echo $beta ? 'live' : 'beta'; ?>">
                    <?php echo $beta ? esc_html__('Go Live (remove BETA tag)', 'universal-crm-connector-cf7') : esc_html__('Switch back to Beta', 'universal-crm-connector-cf7'); ?>
                </button>
                <span style="align-self:center;color:#64748b;font-size:12.5px;">
                    <?php
                    printf(
                        /* translators: 1: captured count, 2: success count, 3: failed count */
                        esc_html__('Captured: %1$d · Sent to Odoo: %2$d · Failed: %3$d', 'universal-crm-connector-cf7'),
                        (int) (($counts['ignored_disabled'] ?? 0) + ($counts['success'] ?? 0) + ($counts['failed'] ?? 0) + ($counts['processing'] ?? 0)),
                        (int) ($counts['success'] ?? 0),
                        (int) ($counts['failed'] ?? 0)
                    );
                    ?>
                </span>
            </div>

            <div id="uccMetaNotice" style="display:none;margin-top:14px;padding:10px 14px;border-radius:8px;font-weight:600;"></div>
        </div>

        <div class="ucc-grid-two">
            <div class="ucc-box">
                <div class="ucc-box-head">
                    <h2><?php esc_html_e('1. Meta Webhook', 'universal-crm-connector-cf7'); ?></h2>
                    <span class="ucc-badge-<?php echo ($has_secret && $has_token) ? 'success' : 'warning'; ?>">
                        <?php echo ($has_secret && $has_token) ? esc_html__('Credentials set', 'universal-crm-connector-cf7') : esc_html__('Needs setup', 'universal-crm-connector-cf7'); ?>
                    </span>
                </div>

                <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Callback URL', 'universal-crm-connector-cf7'); ?></label>
                <div style="display:flex;gap:8px;">
                    <input type="text" id="uccMetaWebhookUrl" value="<?php echo esc_attr($webhook); ?>" readonly onclick="this.select();" style="flex:1;">
                    <button type="button" class="button ucc-meta-copy" data-copy="<?php echo esc_attr($webhook); ?>"><?php esc_html_e('Copy', 'universal-crm-connector-cf7'); ?></button>
                </div>
                <p class="description" style="margin:6px 0 18px;">
                    <?php esc_html_e('Paste this in Meta App Dashboard → Webhooks → Page → Subscribe to leadgen.', 'universal-crm-connector-cf7'); ?>
                </p>

                <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Verify Token', 'universal-crm-connector-cf7'); ?></label>
                <div style="display:flex;gap:8px;">
                    <input type="text" id="uccMetaVerifyToken" value="<?php echo esc_attr((string) $settings['verify_token']); ?>" readonly onclick="this.select();" style="flex:1;">
                    <button type="button" class="button ucc-meta-copy" data-copy="<?php echo esc_attr((string) $settings['verify_token']); ?>"><?php esc_html_e('Copy', 'universal-crm-connector-cf7'); ?></button>
                    <button type="button" class="button" id="uccMetaRegenToken"><?php esc_html_e('Regenerate', 'universal-crm-connector-cf7'); ?></button>
                </div>
                <p class="description" style="margin:6px 0 18px;">
                    <?php esc_html_e('Use the exact same token in the Meta webhook verification screen. Regenerating invalidates the old token.', 'universal-crm-connector-cf7'); ?>
                </p>

                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;">
                    <strong style="display:block;margin-bottom:8px;"><?php esc_html_e('Meta App setup checklist', 'universal-crm-connector-cf7'); ?></strong>
                    <ol style="margin:0 0 0 18px;line-height:1.75;font-size:13px;color:#334155;">
                        <li><?php esc_html_e('Meta App → Add Product → Webhooks → Page.', 'universal-crm-connector-cf7'); ?></li>
                        <li><?php esc_html_e('Subscribe to the "leadgen" field and paste the Callback URL + Verify Token above.', 'universal-crm-connector-cf7'); ?></li>
                        <li><?php esc_html_e('Grant the app leads_retrieval, pages_show_list, pages_read_engagement and pages_manage_ads permissions.', 'universal-crm-connector-cf7'); ?></li>
                        <li><?php esc_html_e('Generate a Page Access Token for the Facebook Page that owns the lead form and paste it on the right.', 'universal-crm-connector-cf7'); ?></li>
                        <li><?php esc_html_e('Subscribe the Page to the app (Meta App Dashboard → Webhooks → Page → Subscribe).', 'universal-crm-connector-cf7'); ?></li>
                    </ol>
                </div>
            </div>

            <div class="ucc-box">
                <div class="ucc-box-head">
                    <h2><?php esc_html_e('2. Credentials & Odoo target', 'universal-crm-connector-cf7'); ?></h2>
                </div>

                <form id="uccMetaSettingsForm">
                    <p style="margin-top:0;">
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Meta App Secret', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="app_secret" autocomplete="new-password" placeholder="<?php echo $has_secret ? esc_attr__('•••••••• (saved — leave blank to keep)', 'universal-crm-connector-cf7') : esc_attr__('Paste App Secret', 'universal-crm-connector-cf7'); ?>">
                        <label style="display:inline-flex;gap:6px;align-items:center;margin-top:6px;font-size:12.5px;color:#64748b;">
                            <input type="checkbox" name="clear_app_secret" value="1"> <?php esc_html_e('Remove saved App Secret', 'universal-crm-connector-cf7'); ?>
                        </label>
                    </p>

                    <p>
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Page Access Token', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="page_token" autocomplete="new-password" placeholder="<?php echo $has_token ? esc_attr__('•••••••• (saved — leave blank to keep)', 'universal-crm-connector-cf7') : esc_attr__('Paste Page Access Token', 'universal-crm-connector-cf7'); ?>">
                        <label style="display:inline-flex;gap:6px;align-items:center;margin-top:6px;font-size:12.5px;color:#64748b;">
                            <input type="checkbox" name="clear_page_token" value="1"> <?php esc_html_e('Remove saved Page Token', 'universal-crm-connector-cf7'); ?>
                        </label>
                    </p>

                    <p>
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Facebook Page ID (optional filter)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="page_id" value="<?php echo esc_attr((string) $settings['page_id']); ?>" placeholder="<?php esc_attr_e('e.g. 1234567890 — leave blank for all subscribed pages', 'universal-crm-connector-cf7'); ?>">
                    </p>

                    <p>
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Graph API Version', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="graph_version" value="<?php echo esc_attr((string) $settings['graph_version']); ?>" placeholder="v21.0">
                    </p>

                    <p>
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Odoo Lead Source Label', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="source_label" value="<?php echo esc_attr((string) $settings['source_label']); ?>" placeholder="Meta Lead Ads">
                    </p>

                    <p>
                        <label style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e('Odoo CRM Connection', 'universal-crm-connector-cf7'); ?></label>
                        <select name="connection_id">
                            <option value="0"><?php esc_html_e('Auto-detect Odoo connection', 'universal-crm-connector-cf7'); ?></option>
                            <?php foreach ($connections as $conn) : ?>
                                <option value="<?php echo (int) $conn->id; ?>" <?php selected((int) $settings['connection_id'], (int) $conn->id); ?>>
                                    #<?php echo (int) $conn->id; ?> — <?php echo esc_html($conn->name); ?> (<?php echo esc_html($conn->crm_type); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>

                    <button type="submit" class="button button-primary"><?php esc_html_e('Save Meta Settings', 'universal-crm-connector-cf7'); ?></button>
                    <span class="uccMetaSaveMsg" style="margin-left:10px;font-weight:600;"></span>
                </form>
            </div>
        </div>

        <div class="ucc-box">
            <div class="ucc-box-head">
                <h2><?php esc_html_e('3. Test the Odoo hand-off', 'universal-crm-connector-cf7'); ?></h2>
            </div>
            <p class="description" style="margin-top:0;">
                <?php esc_html_e('Sends a realistic sample lead straight to Odoo, tagged "Meta Lead Ads (BETA TEST)". Use this to confirm your Odoo fields and pipeline before enabling the live webhook.', 'universal-crm-connector-cf7'); ?>
            </p>
            <button type="button" class="button button-primary" id="uccMetaTestBtn"><?php esc_html_e('Send Test Lead to Odoo', 'universal-crm-connector-cf7'); ?></button>
            <span class="uccMetaTestMsg" style="margin-left:10px;font-weight:600;"></span>
        </div>

        <div class="ucc-box">
            <div class="ucc-box-head">
                <h2><?php esc_html_e('Recent Meta leads', 'universal-crm-connector-cf7'); ?></h2>
                <span class="ucc-badge-muted"><?php echo count($rows); ?> <?php esc_html_e('latest', 'universal-crm-connector-cf7'); ?></span>
            </div>

            <?php if (empty($rows)) : ?>
                <p class="description"><?php esc_html_e('No Meta leads captured yet. Once the webhook is verified, new lead-form submissions will appear here.', 'universal-crm-connector-cf7'); ?></p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                    <table class="widefat striped" style="border-radius:8px;overflow:hidden;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Status', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Lead', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Contact', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Form', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Odoo', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Received', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Action', 'universal-crm-connector-cf7'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row) : ?>
                                <?php
                                $badge = 'muted';
                                if ($row->status === 'success') {
                                    $badge = 'success';
                                } elseif ($row->status === 'failed') {
                                    $badge = 'danger';
                                } elseif (in_array($row->status, ['processing', 'ignored_disabled'], true)) {
                                    $badge = 'warning';
                                }
                                ?>
                                <tr>
                                    <td>
                                        <span class="ucc-badge-<?php echo esc_attr($badge); ?>"><?php echo esc_html(str_replace('_', ' ', (string) $row->status)); ?></span>
                                        <?php if ($row->mode === 'beta') : ?>
                                            <span class="ucc-badge-warning" style="margin-left:4px;">BETA</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($row->full_name ?: '—'); ?></strong><br>
                                        <span style="font-size:11px;color:#94a3b8;"><?php echo esc_html($row->leadgen_id); ?></span>
                                    </td>
                                    <td>
                                        <?php echo esc_html($row->email ?: '—'); ?><br>
                                        <span style="color:#475569;"><?php echo esc_html($row->phone ?: '—'); ?></span>
                                    </td>
                                    <td><?php echo esc_html($row->form_name ?: ($row->form_id ?: '—')); ?></td>
                                    <td>
                                        <?php if (! empty($row->odoo_lead_id)) : ?>
                                            <?php if (! empty($row->odoo_url)) : ?>
                                                <a href="<?php echo esc_url($row->odoo_url); ?>" target="_blank" rel="noopener">#<?php echo (int) $row->odoo_lead_id; ?> ↗</a>
                                            <?php else : ?>
                                                #<?php echo (int) $row->odoo_lead_id; ?>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            —
                                        <?php endif; ?>
                                        <?php if (! empty($row->error_message)) : ?>
                                            <div style="font-size:11px;color:#b91c1c;max-width:260px;margin-top:3px;"><?php echo esc_html($row->error_message); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;"><?php echo esc_html($row->created_at); ?></td>
                                    <td>
                                        <?php if ($row->status !== 'success') : ?>
                                            <button type="button" class="button button-small ucc-meta-retry" data-id="<?php echo (int) $row->id; ?>"><?php esc_html_e('Retry', 'universal-crm-connector-cf7'); ?></button>
                                        <?php else : ?>
                                            <span style="color:#15803d;font-size:12px;">✓</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <script>
        jQuery(function ($) {
            var ajaxUrl = (window.uccAdmin && uccAdmin.ajaxurl) ? uccAdmin.ajaxurl : '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
            var nonce   = (window.uccAdmin && uccAdmin.nonce) ? uccAdmin.nonce : '<?php echo esc_js(wp_create_nonce('ucc_admin_nonce')); ?>';

            function notice(msg, isErr) {
                $('#uccMetaNotice')
                    .css({ display: 'block', background: isErr ? '#fee2e2' : '#dcfce7', color: isErr ? '#991b1b' : '#166534' })
                    .text(msg);
            }

            function post(action, data, cb) {
                data.action = action;
                data.nonce  = nonce;
                $.post(ajaxUrl, data).done(function (res) {
                    if (res && res.success) {
                        cb(null, res.data || {});
                    } else {
                        cb((res && res.data && res.data.message) ? res.data.message : 'Request failed.');
                    }
                }).fail(function () {
                    cb('Network or server error.');
                });
            }

            $('#uccMetaToggleSync').on('click', function () {
                var enable = $(this).data('enable') === 1;
                if (enable && !window.confirm('Enable Meta Lead Sync? New Meta leads will be sent to Odoo (tagged BETA until you go Live).')) return;
                post('ucc_meta_toggle_sync', { enable: enable ? 1 : 0 }, function (err, d) {
                    if (err) return notice(err, true);
                    notice(d.message, false);
                    setTimeout(function () { location.reload(); }, 700);
                });
            });

            $('#uccMetaToggleMode').on('click', function () {
                var mode = $(this).data('mode');
                if (mode === 'live' && !window.confirm('Switch Meta Lead Ads to LIVE? New leads will no longer be tagged BETA in Odoo.')) return;
                post('ucc_meta_set_mode', { mode: mode }, function (err, d) {
                    if (err) return notice(err, true);
                    notice(d.message, false);
                    setTimeout(function () { location.reload(); }, 700);
                });
            });

            $('#uccMetaRegenToken').on('click', function () {
                if (!window.confirm('Generate a new Verify Token? You must update it in the Meta App dashboard afterwards.')) return;
                post('ucc_meta_regenerate_token', {}, function (err, d) {
                    if (err) return notice(err, true);
                    $('#uccMetaVerifyToken').val(d.token);
                    $('#uccMetaVerifyToken').next('.ucc-meta-copy').attr('data-copy', d.token);
                    notice(d.message, false);
                });
            });

            $('#uccMetaSettingsForm').on('submit', function (e) {
                e.preventDefault();
                var payload = $(this).serializeArray();
                var $msg = $('.uccMetaSaveMsg').text('Saving…').css('color', '#64748b');
                post('ucc_meta_save_settings', payload, function (err, d) {
                    if (err) {
                        $msg.text(err).css('color', '#b91c1c');
                        return;
                    }
                    $msg.text(d.message || 'Saved.').css('color', '#15803d');
                    notice(d.message || 'Saved.', false);
                });
            });

            $('#uccMetaTestBtn').on('click', function () {
                var $btn = $(this).prop('disabled', true);
                var $msg = $('.uccMetaTestMsg').text('Sending to Odoo…').css('color', '#64748b');
                post('ucc_meta_send_test', {}, function (err, d) {
                    $btn.prop('disabled', false);
                    if (err) {
                        $msg.text(err).css('color', '#b91c1c');
                        return;
                    }
                    $msg.text(d.message || 'Test lead sent.').css('color', '#15803d');
                });
            });

            $(document).on('click', '.ucc-meta-retry', function () {
                var $btn = $(this).prop('disabled', true).text('Retrying…');
                post('ucc_meta_retry_lead', { id: $btn.data('id') }, function (err, d) {
                    if (err) {
                        $btn.prop('disabled', false).text('Retry');
                        notice(err, true);
                        return;
                    }
                    notice(d.message || 'Retried.', false);
                    setTimeout(function () { location.reload(); }, 700);
                });
            });

            $(document).on('click', '.ucc-meta-copy', function () {
                var txt = $(this).data('copy') || '';
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(txt);
                }
                notice('Copied to clipboard.', false);
            });
        });
        </script>
        <?php
    }
}
