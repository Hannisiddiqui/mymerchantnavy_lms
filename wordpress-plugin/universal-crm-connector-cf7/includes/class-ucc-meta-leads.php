<?php
/**
 * Meta (Facebook / Instagram) Lead Ads -> Odoo CRM.
 *
 * Two ways leads arrive, both feeding the same pipeline:
 *  1. Webhook (instant): Meta calls /wp-json/ucc/v1/meta-leads, the X-Hub-Signature-256
 *     HMAC is checked, and the full lead is fetched from the Graph API.
 *  2. Auto-pull (backup, every 15 minutes): for every connected campaign the plugin asks
 *     the Graph API for new leads on its lead forms. This also works before the webhook
 *     is approved, and catches anything a webhook missed.
 *
 * Several campaigns / lead forms / Facebook Pages can be connected at once. Each
 * "campaign connection" decides the course name, the Odoo source label, the salespeople
 * the leads rotate between, and how custom form questions map onto Odoo fields.
 *
 * Every lead is stored locally first (wp_ucc_meta_leads), so nothing is lost if Odoo is
 * down; failed leads can be retried from the admin screen. Leads are de-duplicated by
 * Meta leadgen_id here, and by phone/email in Odoo (the dispatcher merges repeats).
 *
 * Ships disabled and in BETA: leads are captured but only sent to Odoo once "Sync" is on,
 * and are tagged "(BETA)" in Odoo until the team switches to Live.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Meta_Leads
{
    const OPTION_ENABLED   = 'ucc_meta_leads_enabled';
    const OPTION_MODE      = 'ucc_meta_leads_mode';
    const OPTION_SETTINGS  = 'ucc_meta_leads_settings';
    const OPTION_CAMPAIGNS = 'ucc_meta_campaigns';

    const REST_NAMESPACE = 'ucc/v1';
    const REST_ROUTE     = '/meta-leads';

    const CRON_HOOK     = 'ucc_meta_pull_cron';
    const CRON_SCHEDULE = 'ucc_fifteen_minutes';

    /** Fields we ask the Graph API for. Campaign/ad names need the ads_read permission. */
    const LEAD_FIELDS_FULL  = 'id,created_time,ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,form_id,field_data,platform,is_organic';
    const LEAD_FIELDS_BASIC = 'id,created_time,ad_id,form_id,field_data';

    /** Odoo fields a custom Meta question can be mapped to. */
    const MAP_TARGETS = [
        'course'      => 'Course (x_course)',
        'eligibility' => 'Eligibility (x_eligibility)',
        'pcm'         => 'PCM % (x_pcm_percentage)',
        'city'        => 'City',
        'email'       => 'Email',
        'phone'       => 'Phone',
        'whatsapp'    => 'WhatsApp',
        'full_name'   => 'Full name',
    ];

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

        // Auto-pull backup
        add_filter('cron_schedules', [__CLASS__, 'add_cron_schedule']);
        add_action(self::CRON_HOOK, [$this, 'run_auto_pull']);
        add_action('init', [__CLASS__, 'ensure_cron'], 20);

        foreach ([
            'ucc_meta_save_settings'     => 'ajax_save_settings',
            'ucc_meta_toggle_sync'       => 'ajax_toggle_sync',
            'ucc_meta_set_mode'          => 'ajax_set_mode',
            'ucc_meta_regenerate_token'  => 'ajax_regenerate_verify_token',
            'ucc_meta_send_test'         => 'ajax_send_test_lead',
            'ucc_meta_retry_lead'        => 'ajax_retry_lead',
            'ucc_meta_save_campaign'     => 'ajax_save_campaign',
            'ucc_meta_delete_campaign'   => 'ajax_delete_campaign',
            'ucc_meta_toggle_campaign'   => 'ajax_toggle_campaign',
            'ucc_meta_pull_now'          => 'ajax_pull_now',
            'ucc_meta_fetch_forms'       => 'ajax_fetch_forms',
            'ucc_meta_check_token'       => 'ajax_check_token',
            'ucc_meta_subscribe_page'    => 'ajax_subscribe_page',
            'ucc_meta_odoo_users'        => 'ajax_odoo_users',
            'ucc_meta_retry_failed'      => 'ajax_retry_failed',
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
            'auto_pull'      => 'yes',     // run the 15-minute backup pull
            'unmatched'      => 'send',    // leads from forms not linked to any campaign: send | capture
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

    private static function graph_version()
    {
        $settings = self::get_settings();
        $version  = preg_replace('/[^0-9.]/', '', (string) $settings['graph_version']);
        if ($version === '') {
            $version = '21.0';
        }
        return 'v' . $version;
    }

    /**
     * Build a Graph API URL with every query value properly encoded.
     */
    private static function graph_url($path, array $params = [])
    {
        $url = 'https://graph.facebook.com/' . self::graph_version() . '/' . ltrim((string) $path, '/');
        return $params ? $url . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : $url;
    }

    // =========================================================================
    // Campaign connections (several campaigns / forms / pages)
    // =========================================================================

    public static function default_campaign()
    {
        return [
            'id'             => '',
            'label'          => '',
            'enabled'        => 'yes',
            'page_id'        => '',
            'page_token_enc' => '',
            'form_ids'       => [],
            'form_names'     => [],
            'campaign_ids'   => [],
            'course'         => '',
            'source_label'   => '',
            'odoo_user_ids'  => [],
            'field_map'      => '',
            'auto_pull'      => 'yes',
            'last_pull'      => 0,
            'last_pull_note' => '',
            'created_at'     => '',
        ];
    }

    public static function get_campaigns()
    {
        $rows = get_option(self::OPTION_CAMPAIGNS, []);
        if (! is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $id => $row) {
            if (! is_array($row)) {
                continue;
            }
            $row       = array_merge(self::default_campaign(), $row);
            $row['id'] = (string) ($row['id'] ?: $id);
            $out[$row['id']] = $row;
        }
        return $out;
    }

    public static function get_campaign($id)
    {
        $all = self::get_campaigns();
        return $all[(string) $id] ?? null;
    }

    private static function save_campaigns(array $campaigns)
    {
        update_option(self::OPTION_CAMPAIGNS, $campaigns, false);
    }

    private static function update_campaign_fields($id, array $fields)
    {
        $all = self::get_campaigns();
        if (! isset($all[$id])) {
            return;
        }
        $all[$id] = array_merge($all[$id], $fields);
        self::save_campaigns($all);
    }

    /**
     * Page token for a campaign: its own token, else the main token.
     */
    private static function campaign_token(array $campaign)
    {
        if (! empty($campaign['page_token_enc'])) {
            $token = (string) UCC_Database::decrypt_secret($campaign['page_token_enc']);
            if ($token !== '') {
                return $token;
            }
        }
        return self::get_secret('page_token');
    }

    /**
     * Best token to read a lead coming from a given Page.
     */
    private static function token_for_page($page_id)
    {
        $page_id = (string) $page_id;
        if ($page_id !== '') {
            foreach (self::get_campaigns() as $c) {
                if ((string) $c['page_id'] === $page_id && ! empty($c['page_token_enc'])) {
                    $token = (string) UCC_Database::decrypt_secret($c['page_token_enc']);
                    if ($token !== '') {
                        return $token;
                    }
                }
            }
        }
        return self::get_secret('page_token');
    }

    /**
     * Find which campaign connection a lead belongs to (form id first, then campaign id).
     * Returns the campaign array (enabled or not) or null.
     */
    public static function match_campaign($form_id, $campaign_id)
    {
        $form_id     = (string) $form_id;
        $campaign_id = (string) $campaign_id;
        $by_campaign = null;

        foreach (self::get_campaigns() as $c) {
            if ($form_id !== '' && in_array($form_id, (array) $c['form_ids'], true)) {
                return $c;
            }
            if (! $by_campaign && $campaign_id !== '' && in_array($campaign_id, (array) $c['campaign_ids'], true)) {
                $by_campaign = $c;
            }
        }

        return $by_campaign;
    }

    /**
     * Parse "question_key = target" lines into [meta_key => target].
     */
    private static function parse_field_map($text)
    {
        $map = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }
            list($from, $to) = array_map('trim', explode('=', $line, 2));
            $from = strtolower($from);
            $to   = sanitize_key($to);
            if ($from !== '' && $to !== '') {
                $map[$from] = $to;
            }
        }
        return $map;
    }

    /**
     * Pick the next salesperson for a campaign (simple round-robin).
     */
    private static function next_salesperson(array $campaign)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $campaign['odoo_user_ids'])));
        if (empty($ids)) {
            return 0;
        }
        if (count($ids) === 1) {
            return $ids[0];
        }
        $key  = 'ucc_meta_rr_' . md5((string) $campaign['id']);
        $next = (int) get_option($key, 0);
        update_option($key, ($next + 1) % 100000, false);
        return $ids[$next % count($ids)];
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

        update_option('ucc_meta_webhook_verified_at', current_time('mysql'), false);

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
            echo esc_html((string) $data['plain']);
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
            $this->log_webhook_problem(403, 'Meta App Secret is not configured, so the webhook cannot be authenticated. Save the App Secret in the Meta Leads tab.', '[rejected: no app secret]');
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
            $this->log_webhook_problem(401, 'Meta X-Hub-Signature-256 did not match the configured App Secret. Webhook rejected.', '[signature rejected]');
            return new WP_REST_Response(['error' => 'invalid signature'], 401);
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || (($data['object'] ?? '') !== 'page')) {
            return new WP_REST_Response(['error' => 'unsupported payload'], 400);
        }

        update_option('ucc_meta_last_webhook_at', current_time('mysql'), false);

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
                $value['_via'] = 'webhook';

                try {
                    $this->process_lead($value);
                } catch (\Throwable $e) {
                    $this->log_webhook_problem(500, 'Unexpected Meta lead processing error: ' . $e->getMessage(), '[unexpected error]', (string) ($value['leadgen_id'] ?? ''));
                }

                $handled++;
            }
        }

        return new WP_REST_Response(['status' => 'ok', 'handled' => $handled], 200);
    }

    private function log_webhook_problem($code, $message, $payload_note, $leadgen_id = '')
    {
        UCC_Logger::log_delivery([
            'submission_id'     => 'meta-' . ($leadgen_id !== '' ? sanitize_text_field($leadgen_id) : 'webhook-' . wp_generate_uuid4()),
            'cf7_form_id'       => 0,
            'cf7_form_title'    => 'Meta Lead Ads Webhook',
            'connection_name'   => 'Meta Lead Ads',
            'source_label'      => 'Meta Lead Ads',
            'endpoint_url'      => self::webhook_url(),
            'http_method'       => 'POST (Meta Webhook)',
            'http_code'         => (int) $code,
            'status'            => $code === 401 || $code === 403 ? 'rejected_signature' : 'failed',
            'execution_time_ms' => 0,
            'request_payload'   => $payload_note,
            'response_body'     => '',
            'error_message'     => $message,
            'retry_count'       => 0,
        ]);
    }

    // =========================================================================
    // Auto-pull (backup polling)
    // =========================================================================

    public static function add_cron_schedule($schedules)
    {
        if (! isset($schedules[self::CRON_SCHEDULE])) {
            $schedules[self::CRON_SCHEDULE] = [
                'interval' => 15 * MINUTE_IN_SECONDS,
                'display'  => __('Every 15 minutes (Meta lead pull)', 'universal-crm-connector-cf7'),
            ];
        }
        return $schedules;
    }

    public static function ensure_cron()
    {
        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK);
        }
    }

    public static function unschedule_cron()
    {
        $ts = wp_next_scheduled(self::CRON_HOOK);
        if ($ts) {
            wp_unschedule_event($ts, self::CRON_HOOK);
        }
    }

    /**
     * Cron callback: pull new leads for every campaign that has auto-pull on.
     */
    public function run_auto_pull()
    {
        $settings = self::get_settings();
        if (($settings['auto_pull'] ?? 'yes') !== 'yes') {
            return;
        }

        // Avoid overlapping runs.
        if (get_transient('ucc_meta_pull_lock')) {
            return;
        }
        set_transient('ucc_meta_pull_lock', 1, 10 * MINUTE_IN_SECONDS);

        foreach (self::get_campaigns() as $campaign) {
            if ($campaign['enabled'] !== 'yes' || $campaign['auto_pull'] !== 'yes' || empty($campaign['form_ids'])) {
                continue;
            }
            $this->pull_campaign($campaign);
        }

        delete_transient('ucc_meta_pull_lock');
    }

    /**
     * Pull leads for one campaign connection.
     *
     * @param array    $campaign
     * @param int|null $since_ts Unix time to read from. Null = since the last pull (first pull: last 24 hours).
     * @return array{found:int,new:int,errors:array}
     */
    public function pull_campaign(array $campaign, $since_ts = null)
    {
        $token  = self::campaign_token($campaign);
        $result = ['found' => 0, 'new' => 0, 'errors' => []];

        if ($token === '') {
            $result['errors'][] = 'No Page Access Token saved for this campaign (or as the main token).';
            self::update_campaign_fields($campaign['id'], ['last_pull_note' => $result['errors'][0]]);
            return $result;
        }

        $started = time();
        if ($since_ts === null) {
            $last     = (int) $campaign['last_pull'];
            $since_ts = $last > 0 ? $last - 10 * MINUTE_IN_SECONDS : $started - DAY_IN_SECONDS;
        }
        // Meta keeps leads for 90 days.
        $since_ts = max($since_ts, $started - 90 * DAY_IN_SECONDS);

        foreach ((array) $campaign['form_ids'] as $form_id) {
            $form_id = preg_replace('/[^0-9]/', '', (string) $form_id);
            if ($form_id === '') {
                continue;
            }

            $params = [
                'fields'       => self::LEAD_FIELDS_FULL,
                'limit'        => 100,
                'filtering'    => wp_json_encode([[
                    'field'    => 'time_created',
                    'operator' => 'GREATER_THAN',
                    'value'    => (int) $since_ts,
                ]]),
                'access_token' => $token,
            ];
            $url  = self::graph_url($form_id . '/leads', $params);
            $body = self::graph_get($url);

            if (is_wp_error($body)) {
                // Campaign/ad names need ads_read: retry with the basic field set.
                $params['fields'] = self::LEAD_FIELDS_BASIC;
                $body = self::graph_get(self::graph_url($form_id . '/leads', $params));
            }

            $pages = 0;
            while ($pages < 20) {
                $pages++;

                if (is_wp_error($body)) {
                    $result['errors'][] = 'Form ' . $form_id . ': ' . $body->get_error_message();
                    break;
                }

                foreach ((array) ($body['data'] ?? []) as $lead) {
                    $result['found']++;
                    $leadgen_id = (string) ($lead['id'] ?? '');
                    if ($leadgen_id === '') {
                        continue;
                    }
                    $existing = self::find_by_leadgen($leadgen_id);
                    if ($existing && $existing->status !== 'failed') {
                        // Already in Odoo, in progress, or captured while sync/campaign was off
                        // ("Send waiting leads to Odoo" handles those).
                        continue;
                    }

                    $value = [
                        'leadgen_id'  => $leadgen_id,
                        'form_id'     => $form_id,
                        'page_id'     => (string) $campaign['page_id'],
                        'ad_id'       => (string) ($lead['ad_id'] ?? ''),
                        'campaign_id' => (string) ($lead['campaign_id'] ?? ''),
                        '_via'        => 'auto-pull',
                    ];
                    $this->process_lead($value, (bool) $existing, $existing ? (int) $existing->id : 0, $lead);
                    $result['new']++;
                }

                if (empty($body['paging']['next'])) {
                    break;
                }
                $body = self::graph_get((string) $body['paging']['next']);
            }
        }

        $note = sprintf('%s · %d found, %d processed', wp_date('d M, h:i A'), $result['found'], $result['new']);
        if (! empty($result['errors'])) {
            $note .= ' · ' . implode(' | ', $result['errors']);
        }

        self::update_campaign_fields($campaign['id'], [
            'last_pull'      => empty($result['errors']) ? $started : (int) $campaign['last_pull'],
            'last_pull_note' => $note,
        ]);

        return $result;
    }

    // =========================================================================
    // Lead processing
    // =========================================================================

    /**
     * Fetch a Meta lead, normalise it and push it to Odoo.
     *
     * @param array      $value     Webhook "value" object (leadgen_id, form_id, page_id...)
     * @param bool       $force     Re-process even if a terminal status is already stored.
     * @param int        $row_id    Existing local row to update.
     * @param array|null $prefetched Lead already read from the Graph API (auto-pull).
     * @return bool|WP_Error
     */
    public function process_lead(array $value, $force = false, $row_id = 0, $prefetched = null)
    {
        $leadgen_id = sanitize_text_field((string) ($value['leadgen_id'] ?? ''));
        if ($leadgen_id === '') {
            return new WP_Error('meta_missing_leadgen', 'Webhook payload has no leadgen_id.');
        }

        $settings = self::get_settings();
        $page_id  = sanitize_text_field((string) ($value['page_id'] ?? ''));
        $filter   = trim((string) ($settings['page_id'] ?? ''));

        // Optional main-page filter: ignore events from other pages unless a campaign uses that page.
        if ($filter !== '' && $page_id !== '' && $filter !== $page_id) {
            $page_known = false;
            foreach (self::get_campaigns() as $c) {
                if ((string) $c['page_id'] === $page_id) {
                    $page_known = true;
                    break;
                }
            }
            if (! $page_known) {
                return true;
            }
        }

        // Concurrency guard: webhook and auto-pull can see the same lead at the same moment.
        $lock_key = 'ucc_meta_lock_' . md5($leadgen_id);
        if (get_transient($lock_key) && ! $force) {
            return true;
        }
        set_transient($lock_key, 1, 2 * MINUTE_IN_SECONDS);

        $existing = $row_id > 0 ? self::get_row($row_id) : self::find_by_leadgen($leadgen_id);
        if ($existing && ! $force && in_array((string) $existing->status, ['success', 'processing'], true)) {
            delete_transient($lock_key);
            return true;
        }
        // A lead captured while sync was OFF is pushed later only by Retry / "send captured leads".
        if ($existing && ! $force && strpos((string) $existing->status, 'ignored') === 0) {
            delete_transient($lock_key);
            return true;
        }

        $base = [
            'leadgen_id'   => $leadgen_id,
            'form_id'      => sanitize_text_field((string) ($value['form_id'] ?? '')),
            'page_id'      => $page_id,
            'ad_id'        => sanitize_text_field((string) ($value['ad_id'] ?? '')),
            'campaign_id'  => sanitize_text_field((string) ($value['campaign_id'] ?? '')),
            'via'          => sanitize_key((string) ($value['_via'] ?? 'webhook')),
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
            delete_transient($lock_key);
            return new WP_Error('meta_db_error', 'Could not store the Meta lead in the local table.');
        }

        $lead = is_array($prefetched) ? $prefetched : $this->fetch_lead($leadgen_id, $page_id);
        if (is_wp_error($lead)) {
            self::update_lead($row_id, [
                'status'        => 'failed',
                'error_message' => $lead->get_error_message(),
            ]);
            $this->log_meta_result($value, 'failed', 0, '', $lead->get_error_message());
            delete_transient($lock_key);
            return $lead;
        }

        $form_id     = sanitize_text_field((string) ($lead['form_id'] ?? $base['form_id']));
        $campaign_id = sanitize_text_field((string) ($lead['campaign_id'] ?? $base['campaign_id']));
        $form_name   = $this->fetch_form_name($form_id, $page_id);
        $campaign    = self::match_campaign($form_id, $campaign_id);
        $mapped      = $this->map_fields((array) ($lead['field_data'] ?? []), $campaign);

        self::update_lead($row_id, [
            'form_id'       => $form_id,
            'form_name'     => $form_name,
            'campaign_id'   => $campaign_id,
            'campaign_name' => sanitize_text_field((string) ($lead['campaign_name'] ?? '')),
            'ad_id'         => sanitize_text_field((string) ($lead['ad_id'] ?? $base['ad_id'])),
            'ad_name'       => sanitize_text_field((string) ($lead['ad_name'] ?? '')),
            'platform'      => sanitize_key((string) ($lead['platform'] ?? '')),
            'source_key'    => $campaign ? (string) $campaign['id'] : '',
            'source_name'   => $campaign ? (string) $campaign['label'] : '',
            'full_name'     => $mapped['full_name'],
            'email'         => $mapped['email'],
            'phone'         => $mapped['phone'],
            'city'          => $mapped['city'],
            'raw_payload'   => wp_json_encode($lead),
        ]);

        // Campaign switched off in the plugin: keep the lead, don't send it.
        if ($campaign && $campaign['enabled'] !== 'yes') {
            self::update_lead($row_id, ['status' => 'ignored_campaign_off']);
            delete_transient($lock_key);
            return true;
        }

        // Lead form not linked to any campaign and the team chose "capture only".
        if (! $campaign && ($settings['unmatched'] ?? 'send') === 'capture' && ! empty(self::get_campaigns())) {
            self::update_lead($row_id, ['status' => 'ignored_unmatched']);
            delete_transient($lock_key);
            return true;
        }

        // Beta capture: store the lead locally but do not touch Odoo until enabled.
        if (! self::is_enabled()) {
            self::update_lead($row_id, ['status' => 'ignored_disabled']);
            $this->log_meta_result(
                $value,
                'ignored_disabled',
                0,
                '',
                'Meta Lead Sync is off. Lead captured locally; turn on Meta Sync to send leads to Odoo.',
                $mapped,
                $form_name
            );
            delete_transient($lock_key);
            return true;
        }

        $connection = self::get_odoo_connection();
        if (! $connection) {
            self::update_lead($row_id, [
                'status'        => 'failed',
                'error_message' => 'No Odoo CRM connection configured.',
            ]);
            $this->log_meta_result($value, 'failed', 0, '', 'No Odoo CRM connection configured.', $mapped, $form_name);
            delete_transient($lock_key);
            return new WP_Error('meta_no_odoo', 'No Odoo CRM connection configured.');
        }

        $payload = $this->build_payload($mapped, $lead, $value, $form_name, $campaign);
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
            'page_url'       => ! empty($payload['meta_ad_id'])
                ? ('https://www.facebook.com/ads/library/?id=' . $payload['meta_ad_id'])
                : ($page_id !== '' ? ('https://www.facebook.com/ads/library/?active_status=all&ad_type=all&country=IN&view_all_page_id=' . $page_id) : 'https://www.facebook.com/'),
            'page_title'     => ($campaign ? $campaign['label'] . ' · ' : '') . ($form_name ?: 'Meta Lead Ads'),
        ];

        $result = UCC_Dispatcher::dispatch($connection, $payload, $mapping, $meta);
        delete_transient($lock_key);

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
     * GET a Graph API URL and decode it.
     *
     * @return array|WP_Error
     */
    private static function graph_get($url, $timeout = 20)
    {
        $response = wp_remote_get($url, [
            'timeout'   => $timeout,
            'sslverify' => true,
            'headers'   => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('meta_graph_network', 'Graph API network error: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || ! is_array($body) || isset($body['error'])) {
            $msg = is_array($body) && ! empty($body['error']['message'])
                ? (string) $body['error']['message']
                : 'Graph API returned HTTP ' . $code . '.';
            return new WP_Error('meta_graph_error', self::friendly_graph_error($msg));
        }

        return $body;
    }

    private static function graph_post($url, array $args)
    {
        $response = wp_remote_post($url, [
            'timeout'   => 20,
            'sslverify' => true,
            'body'      => $args,
        ]);
        if (is_wp_error($response)) {
            return new WP_Error('meta_graph_network', 'Graph API network error: ' . $response->get_error_message());
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || isset($body['error'])) {
            $msg = is_array($body) && ! empty($body['error']['message']) ? (string) $body['error']['message'] : 'Graph API error.';
            return new WP_Error('meta_graph_error', self::friendly_graph_error($msg));
        }
        return $body;
    }

    /**
     * Add a plain-language hint to the most common Graph API errors.
     */
    private static function friendly_graph_error($msg)
    {
        $hints = [
            'Error validating access token' => 'The Page Access Token has expired or was revoked. Generate a new one (see Setup Guide, step 3).',
            'Session has expired'           => 'The Page Access Token has expired. Use a System User token so it never expires (Setup Guide, step 3).',
            'leads_retrieval'               => 'The token is missing the leads_retrieval permission.',
            'Leads Access'                  => 'Give the app access in Meta Business Suite → Settings → Integrations → Leads access.',
            'does not have permission'      => 'The token cannot read this Page/form. Make sure it is a Page token for the Page that owns the form, and the app has Leads Access.',
            'Unsupported get request'       => 'The ID is wrong or the token cannot see it. Check the Page ID / Form ID.',
        ];
        foreach ($hints as $needle => $hint) {
            if (stripos($msg, $needle) !== false) {
                return $msg . ' — ' . $hint;
            }
        }
        return $msg;
    }

    /**
     * Fetch the full lead record from the Graph API.
     */
    private function fetch_lead($leadgen_id, $page_id = '')
    {
        $token = self::token_for_page($page_id);

        if ($token === '') {
            return new WP_Error('meta_no_token', 'Meta Page Access Token is not configured.');
        }

        $path = rawurlencode($leadgen_id);
        $body = self::graph_get(self::graph_url($path, [
            'fields'       => self::LEAD_FIELDS_FULL,
            'access_token' => $token,
        ]));

        if (is_wp_error($body)) {
            // Campaign/ad names need ads_read; fall back to the basic fields.
            $body = self::graph_get(self::graph_url($path, [
                'fields'       => self::LEAD_FIELDS_BASIC,
                'access_token' => $token,
            ]));
        }

        return $body;
    }

    /**
     * Resolve the Meta form name (cached for 12 hours).
     */
    private function fetch_form_name($form_id, $page_id = '')
    {
        $form_id = sanitize_text_field((string) $form_id);
        if ($form_id === '') {
            return '';
        }

        // Names saved with a campaign connection need no API call.
        foreach (self::get_campaigns() as $c) {
            if (! empty($c['form_names'][$form_id])) {
                return (string) $c['form_names'][$form_id];
            }
        }

        $cache_key = 'ucc_meta_form_name_' . md5($form_id);
        $cached    = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $token = self::token_for_page($page_id);
        if ($token === '') {
            return '';
        }

        $body = self::graph_get(self::graph_url(rawurlencode($form_id), [
            'fields'       => 'name',
            'access_token' => $token,
        ]), 15);

        $name = is_array($body) && ! empty($body['name']) ? sanitize_text_field((string) $body['name']) : '';

        if ($name !== '') {
            set_transient($cache_key, $name, 12 * HOUR_IN_SECONDS);
        }

        return $name;
    }

    /**
     * Convert Meta field_data into the flat shape used by the Odoo dispatcher.
     */
    private function map_fields(array $field_data, $campaign = null)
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

        // Campaign-specific "question = field" mapping.
        $custom = [];
        if (is_array($campaign) && ! empty($campaign['field_map'])) {
            foreach (self::parse_field_map($campaign['field_map']) as $from => $to) {
                if (isset($fields[$from]) && $fields[$from] !== '') {
                    $custom[$to] = $fields[$from];
                }
            }
        }

        $full_name = $custom['full_name'] ?? ($fields['full_name'] ?? ($fields['name'] ?? ''));
        if ($full_name === '') {
            $full_name = trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''));
        }

        $email = $custom['email'] ?? ($fields['email'] ?? ($fields['work_email'] ?? ($fields['email_address'] ?? '')));
        $email = is_email($email) ? $email : '';

        $phone = $custom['phone'] ?? ($fields['phone_number'] ?? ($fields['phone'] ?? ($fields['mobile'] ?? ($fields['mobile_number'] ?? ($fields['whatsapp'] ?? ($fields['whatsapp_number'] ?? ($fields['contact_number'] ?? '')))))));
        if (preg_replace('/\D/', '', (string) $phone) === '') {
            foreach ($fields as $k => $v) {
                if ($v === '') {
                    continue;
                }
                if (preg_match('/(whatsapp|phone|mobile|contact|number|tel|mob|wp_|call)/i', $k) && ! preg_match('/(roll|pin|zip|age|marks|pcm|id$)/i', $k)) {
                    if (strlen(preg_replace('/\D/', '', (string) $v)) >= 8) {
                        $phone = $v;
                        break;
                    }
                }
            }
        }
        if (preg_replace('/\D/', '', (string) $phone) === '') {
            foreach ($fields as $k => $v) {
                if ($v === '' || preg_match('/(id$|dob|date|year|age|pcm|pin|zip)/i', $k)) {
                    continue;
                }
                if (preg_match('/^\+?\d[\d\s\-]{8,15}\d$/', trim((string) $v))) {
                    $digits = preg_replace('/\D/', '', (string) $v);
                    if (strlen($digits) >= 10 && strlen($digits) <= 13) {
                        $phone = $v;
                        break;
                    }
                }
            }
        }
        $phone = self::clean_phone($phone);

        $whatsapp = isset($custom['whatsapp']) ? self::clean_phone($custom['whatsapp']) : $phone;

        $city = $custom['city'] ?? ($fields['city'] ?? ($fields['city_name'] ?? ($fields['location'] ?? '')));
        if ($city === '') {
            foreach ($fields as $k => $v) {
                if ($v !== '' && preg_match('/(city|location|town|district|state|hometown|address|live)/i', $k) && strpos($k, 'email') === false) {
                    $city = $v;
                    break;
                }
            }
        }

        $course_fb = $custom['course'] ?? ($fields['course'] ?? ($fields['preferred_course'] ?? ($fields['course_name'] ?? '')));
        if ($course_fb === '') {
            foreach ($fields as $k => $v) {
                if ($v !== '' && preg_match('/(course|program|stream)/i', $k)) {
                    $course_fb = $v;
                    break;
                }
            }
        }

        $elig_fb = $custom['eligibility'] ?? ($fields['eligibility'] ?? '');
        if ($elig_fb === '') {
            $elig_parts = [];
            foreach ($fields as $k => $v) {
                if ($v === '') {
                    continue;
                }
                if (strpos($k, 'eligib') !== false) {
                    $elig_fb = $v;
                    break;
                }
                if (strpos($k, 'class') !== false) {
                    $elig_parts[] = 'Class: ' . trim(str_replace('_', ' ', $v));
                } elseif (strpos($k, 'age') !== false && strpos($k, 'page') === false && strpos($k, 'stage') === false) {
                    $elig_parts[] = 'Age: ' . trim($v);
                }
            }
            if ($elig_fb === '' && ! empty($elig_parts)) {
                $elig_fb = implode(' | ', $elig_parts);
            }
        }

        return [
            'fields'      => $fields,
            'custom'      => $custom,
            'full_name'   => sanitize_text_field($full_name),
            'email'       => $email,
            'phone'       => $phone,
            'whatsapp'    => $whatsapp,
            'city'        => sanitize_text_field($city),
            'course'      => sanitize_text_field($course_fb),
            'eligibility' => sanitize_text_field($elig_fb),
        ];
    }

    private static function clean_phone($phone)
    {
        $phone = preg_replace('/[^0-9+]/', '', (string) $phone);
        if ($phone !== '' && class_exists('UCC_Security') && method_exists('UCC_Security', 'normalize_phone')) {
            $normalised = UCC_Security::normalize_phone($phone);
            if ($normalised !== '') {
                $phone = $normalised;
            }
        }
        return $phone;
    }

    /**
     * Build the dispatcher payload, tagged for Odoo.
     */
    private function build_payload(array $mapped, array $lead, array $value, $form_name, $campaign = null)
    {
        $settings = self::get_settings();
        $source   = '';
        if (is_array($campaign) && trim((string) $campaign['source_label']) !== '') {
            $source = trim((string) $campaign['source_label']);
        }
        if ($source === '') {
            $source = trim((string) $settings['source_label']);
        }
        if ($source === '') {
            $source = 'Meta Lead Ads';
        }

        $beta = self::is_beta();
        if ($beta) {
            $source .= ' (BETA)';
        }

        $name   = $mapped['full_name'] !== '' ? $mapped['full_name'] : 'Meta Lead';
        $custom = (array) ($mapped['custom'] ?? []);

        $course = $custom['course'] ?? ($mapped['course'] ?? '');
        if ($course === '' && is_array($campaign)) {
            $course = (string) $campaign['course'];
        }
        if ($course === '' && ! empty($form_name)) {
            $course = trim((string) preg_replace('/^UGC\s*\d+\s*[-–—]\s*/i', '', (string) $form_name));
        }

        $platform = strtolower((string) ($lead['platform'] ?? ''));
        $platform_label = $platform === 'ig' ? 'Instagram' : ($platform === 'fb' ? 'Facebook' : 'Facebook / Instagram');

        $payload = [
            'name'               => $name,
            'contact_name'       => $name,
            'email'              => $mapped['email'],
            'email_from'         => $mapped['email'],
            'phone'              => $mapped['phone'],
            'whatsapp'           => $mapped['whatsapp'] ?: $mapped['phone'],
            'city'               => $mapped['city'],
            'source'             => $source,
            'form-source'        => $form_name ?: $source,
            'course'             => $course,
            'eligibility'        => $custom['eligibility'] ?? ($mapped['eligibility'] ?? ''),
            'pcm'                => $custom['pcm'] ?? '',
            '_channel'           => 'meta',
            '_meta_mode'         => $beta ? 'beta' : 'live',
            '_assign_user_id'    => is_array($campaign) ? self::next_salesperson($campaign) : 0,
            'meta_leadgen_id'    => sanitize_text_field((string) ($value['leadgen_id'] ?? '')),
            'meta_form_id'       => sanitize_text_field((string) ($lead['form_id'] ?? ($value['form_id'] ?? ''))),
            'meta_form_name'     => sanitize_text_field((string) $form_name),
            'meta_page_id'       => sanitize_text_field((string) ($value['page_id'] ?? '')),
            'meta_ad_id'         => sanitize_text_field((string) ($lead['ad_id'] ?? ($value['ad_id'] ?? ''))),
            'meta_ad_name'       => sanitize_text_field((string) ($lead['ad_name'] ?? '')),
            'meta_adset_name'    => sanitize_text_field((string) ($lead['adset_name'] ?? '')),
            'meta_campaign_id'   => sanitize_text_field((string) ($lead['campaign_id'] ?? ($value['campaign_id'] ?? ''))),
            'meta_campaign_name' => sanitize_text_field((string) ($lead['campaign_name'] ?? '')),
            'meta_connection'    => is_array($campaign) ? sanitize_text_field((string) $campaign['label']) : '',
            'meta_created_time'  => sanitize_text_field((string) ($lead['created_time'] ?? ($value['created_time'] ?? ''))),
            'meta_platform'      => $platform_label . ' Lead Ads' . (! empty($lead['is_organic']) ? ' (organic)' : ''),
            'meta_via'           => sanitize_key((string) ($value['_via'] ?? 'webhook')),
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
        return $wpdb->get_row("SELECT * FROM $table WHERE crm_type = 'odoo' OR auth_type = 'odoo_api' ORDER BY id ASC LIMIT 1"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
            'http_method'       => 'POST (Meta ' . (($value['_via'] ?? '') === 'auto-pull' ? 'Auto-pull' : 'Webhook') . ')',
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
    // Odoo helper (salesperson list)
    // =========================================================================

    /**
     * Log in to Odoo and run one call. Returns the decoded "result" or WP_Error.
     */
    private static function odoo_call($model, $method, array $args, array $kwargs = [])
    {
        $connection = self::get_odoo_connection();
        if (! $connection) {
            return new WP_Error('no_odoo', 'No Odoo CRM connection configured.');
        }

        $endpoint = trim((string) $connection->endpoint_url);
        if (substr($endpoint, -8) !== '/jsonrpc') {
            $endpoint = rtrim($endpoint, '/') . '/jsonrpc';
        }

        $creds    = UCC_Database::get_decrypted_credentials($connection);
        $database = trim((string) ($creds['database'] ?? ''));
        $username = trim((string) ($creds['username'] ?? ''));
        $api_key  = trim((string) ($creds['api_key'] ?? ($creds['token'] ?? '')));

        $rpc = function ($service, $method, $args) use ($endpoint) {
            $res = wp_remote_post($endpoint, [
                'timeout' => 20,
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => wp_json_encode([
                    'jsonrpc' => '2.0',
                    'method'  => 'call',
                    'params'  => ['service' => $service, 'method' => $method, 'args' => $args],
                    'id'      => wp_rand(1, 99999),
                ]),
            ]);
            if (is_wp_error($res)) {
                return $res;
            }
            $json = json_decode((string) wp_remote_retrieve_body($res), true);
            if (! is_array($json) || isset($json['error'])) {
                $msg = $json['error']['data']['message'] ?? ($json['error']['message'] ?? 'Odoo error');
                return new WP_Error('odoo_error', (string) $msg);
            }
            return $json['result'] ?? null;
        };

        $uid = $rpc('common', 'authenticate', [$database, $username, $api_key, new stdClass()]);
        if (is_wp_error($uid)) {
            return $uid;
        }
        if (! $uid) {
            return new WP_Error('odoo_auth', 'Odoo login failed. Check the Odoo connection credentials.');
        }

        return $rpc('object', 'execute_kw', [$database, (int) $uid, $api_key, $model, $method, $args, (object) $kwargs]);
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

    public static function get_recent($limit = 25, $source_key = '', $status = '')
    {
        global $wpdb;
        $limit  = max(1, min(500, (int) $limit));
        $where  = '1=1';
        $params = [];
        if ($source_key !== '') {
            $where   .= ' AND source_key = %s';
            $params[] = $source_key;
        }
        if ($status !== '') {
            $where   .= ' AND status = %s';
            $params[] = $status;
        }
        $params[] = $limit;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . " WHERE $where ORDER BY id DESC LIMIT %d", $params));
        return is_array($rows) ? $rows : [];
    }

    public static function count_by_status($source_key = '')
    {
        global $wpdb;
        if ($source_key !== '') {
            $rows = $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) AS total FROM ' . self::table() . ' WHERE source_key = %s GROUP BY status', $source_key));
        } else {
            $rows = $wpdb->get_results('SELECT status, COUNT(*) AS total FROM ' . self::table() . ' GROUP BY status');
        }
        $out = [];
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

        $settings['page_id'] = preg_replace('/[^0-9]/', '', sanitize_text_field(wp_unslash($_POST['page_id'] ?? '')));
        $settings['source_label'] = sanitize_text_field(wp_unslash($_POST['source_label'] ?? 'Meta Lead Ads'));
        if ($settings['source_label'] === '') {
            $settings['source_label'] = 'Meta Lead Ads';
        }

        $settings['connection_id'] = (int) ($_POST['connection_id'] ?? 0);
        $settings['auto_pull']     = ! empty($_POST['auto_pull']) ? 'yes' : 'no';
        $settings['unmatched']     = (($_POST['unmatched'] ?? 'send') === 'capture') ? 'capture' : 'send';

        $verify_token = sanitize_text_field(wp_unslash($_POST['verify_token'] ?? ''));
        if ($verify_token !== '') {
            $settings['verify_token'] = $verify_token;
        }

        if (! empty($_POST['clear_app_secret'])) {
            $settings['app_secret_enc'] = '';
        } elseif (! empty($_POST['app_secret'])) {
            $settings['app_secret_enc'] = UCC_Database::encrypt_secret(trim(sanitize_text_field(wp_unslash($_POST['app_secret']))));
        }

        if (! empty($_POST['clear_page_token'])) {
            $settings['page_token_enc'] = '';
        } elseif (! empty($_POST['page_token'])) {
            $settings['page_token_enc'] = UCC_Database::encrypt_secret(trim(sanitize_text_field(wp_unslash($_POST['page_token']))));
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
                ? __('Meta Lead Sync is now ON. New Meta leads will be sent to Odoo (tagged BETA until you switch to Live).', 'universal-crm-connector-cf7')
                : __('Meta Lead Sync is OFF. New Meta leads are still captured here but not sent to Odoo.', 'universal-crm-connector-cf7'),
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

        $campaign = null;
        if (! empty($_POST['campaign'])) {
            $campaign = self::get_campaign(sanitize_key(wp_unslash($_POST['campaign'])));
        }

        $stamp = time();
        $phone = '9' . wp_rand(100000000, 999999999);
        $label = $campaign ? $campaign['label'] : 'Meta Beta Test Form';

        $payload = [
            'name'               => 'Meta Test Lead — delete me',
            'contact_name'       => 'Meta Test Lead — delete me',
            'email'              => 'meta-beta-test+' . $stamp . '@mymerchantnavy.com',
            'email_from'         => 'meta-beta-test+' . $stamp . '@mymerchantnavy.com',
            'phone'              => $phone,
            'whatsapp'           => $phone,
            'city'               => 'Mumbai',
            'source'             => ($campaign && $campaign['source_label'] ? $campaign['source_label'] : 'Meta Lead Ads') . ' (BETA TEST)',
            'form-source'        => $label,
            'course'             => $campaign ? (string) $campaign['course'] : '',
            'eligibility'        => '',
            '_channel'           => 'meta',
            '_meta_mode'         => 'beta',
            '_assign_user_id'    => $campaign ? self::next_salesperson($campaign) : 0,
            'meta_leadgen_id'    => 'TEST-' . $stamp,
            'meta_form_id'       => 'TEST-FORM',
            'meta_form_name'     => $label,
            'meta_page_id'       => (string) ($campaign ? $campaign['page_id'] : (self::get_settings()['page_id'] ?? '')),
            'meta_ad_id'         => 'TEST-AD',
            'meta_campaign_id'   => 'TEST-CAMPAIGN',
            'meta_campaign_name' => $label,
            'meta_connection'    => $label,
            'meta_created_time'  => current_time('mysql'),
            'meta_platform'      => 'Facebook / Instagram Lead Ads',
            'test_note'          => 'Manual test from the WordPress admin. Safe to delete.',
        ];

        $mapping = (object) [
            'cf7_form_id'  => 0,
            'source_label' => $payload['source'],
        ];
        $meta = [
            'submission_id'  => 'meta-test-' . $stamp,
            'cf7_form_id'    => 0,
            'cf7_form_title' => $label,
            'source_label'   => $payload['source'],
            'submitted_at'   => current_time('mysql'),
            'page_url'       => 'https://www.facebook.com/',
            'page_title'     => $label,
        ];

        $result = UCC_Dispatcher::dispatch($connection, $payload, $mapping, $meta);

        if (! empty($result['success'])) {
            $body    = json_decode((string) ($result['body'] ?? ''), true);
            $lead_id = is_array($body) ? (int) ($body['lead_id'] ?? 0) : 0;
            wp_send_json_success([
                'message' => sprintf(
                    /* translators: %d: Odoo lead ID */
                    __('Test lead sent to Odoo (Lead #%d). It is named "Meta Test Lead — delete me" so you can remove it after checking.', 'universal-crm-connector-cf7'),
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

        if (! self::is_enabled()) {
            wp_send_json_error(['message' => __('Turn Meta Lead Sync ON first — while it is off, leads are only captured here.', 'universal-crm-connector-cf7')]);
        }

        $result = $this->retry_row($row);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        $fresh = self::get_row((int) $row->id);
        wp_send_json_success([
            'message' => $fresh && $fresh->status === 'success'
                ? sprintf(__('Lead sent to Odoo (Lead #%d).', 'universal-crm-connector-cf7'), (int) $fresh->odoo_lead_id)
                : sprintf(__('Lead re-processed: %s', 'universal-crm-connector-cf7'), str_replace('_', ' ', (string) ($fresh->status ?? ''))),
        ]);
    }

    private function retry_row($row)
    {
        $stored = json_decode((string) $row->raw_payload, true);
        $prefetched = (is_array($stored) && isset($stored['field_data'])) ? $stored : null;

        return $this->process_lead([
            'leadgen_id'  => $row->leadgen_id,
            'form_id'     => $row->form_id,
            'page_id'     => $row->page_id,
            'ad_id'       => $row->ad_id,
            'campaign_id' => $row->campaign_id,
            '_via'        => 'retry',
        ], true, (int) $row->id, $prefetched);
    }

    /**
     * Send every failed / captured-only lead (optionally for one campaign) to Odoo.
     */
    public function ajax_retry_failed()
    {
        $this->guard_ajax();

        if (! self::is_enabled()) {
            wp_send_json_error(['message' => __('Turn Meta Lead Sync ON first.', 'universal-crm-connector-cf7')]);
        }

        $source = sanitize_key(wp_unslash($_POST['campaign'] ?? ''));
        $sent = 0;
        $fail = 0;
        foreach (['failed', 'ignored_disabled'] as $status) {
            foreach (self::get_recent(100, $source, $status) as $row) {
                $r = $this->retry_row($row);
                $fresh = self::get_row((int) $row->id);
                if (! is_wp_error($r) && $fresh && $fresh->status === 'success') {
                    $sent++;
                } else {
                    $fail++;
                }
            }
        }

        wp_send_json_success([
            'message' => sprintf(__('%1$d lead(s) sent to Odoo, %2$d still need attention.', 'universal-crm-connector-cf7'), $sent, $fail),
        ]);
    }

    // ---- Campaign connection AJAX -------------------------------------------

    private static function parse_id_list($raw)
    {
        $parts = preg_split('/[\s,;]+/', (string) $raw);
        $ids   = [];
        foreach ($parts as $p) {
            $p = preg_replace('/[^0-9]/', '', $p);
            if ($p !== '') {
                $ids[] = $p;
            }
        }
        return array_values(array_unique($ids));
    }

    public function ajax_save_campaign()
    {
        $this->guard_ajax();

        $all = self::get_campaigns();
        $id  = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        $row = ($id !== '' && isset($all[$id])) ? $all[$id] : self::default_campaign();

        if ($id === '' || ! isset($all[$id])) {
            $id                = 'c' . substr(md5(uniqid('', true)), 0, 10);
            $row['id']         = $id;
            $row['created_at'] = current_time('mysql');
        }

        $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
        if ($label === '') {
            wp_send_json_error(['message' => __('Give the campaign a name (e.g. "IMUCET Lead form").', 'universal-crm-connector-cf7')]);
        }

        $row['label']        = $label;
        $row['enabled']      = ! empty($_POST['enabled']) ? 'yes' : 'no';
        $row['page_id']      = preg_replace('/[^0-9]/', '', sanitize_text_field(wp_unslash($_POST['page_id'] ?? '')));
        $row['form_ids']     = self::parse_id_list(wp_unslash($_POST['form_ids'] ?? ''));
        $row['campaign_ids'] = self::parse_id_list(wp_unslash($_POST['campaign_ids'] ?? ''));
        $row['course']       = sanitize_text_field(wp_unslash($_POST['course'] ?? ''));
        $row['source_label'] = sanitize_text_field(wp_unslash($_POST['source_label'] ?? ''));
        $row['auto_pull']    = ! empty($_POST['auto_pull']) ? 'yes' : 'no';
        $row['field_map']    = sanitize_textarea_field(wp_unslash($_POST['field_map'] ?? ''));

        $users = isset($_POST['odoo_user_ids']) ? (array) wp_unslash($_POST['odoo_user_ids']) : [];
        if (count($users) === 1 && is_string($users[0]) && strpos($users[0], ',') !== false) {
            $users = explode(',', $users[0]);
        }
        $row['odoo_user_ids'] = array_values(array_filter(array_map('intval', $users)));

        $names = isset($_POST['form_names']) ? json_decode(wp_unslash((string) $_POST['form_names']), true) : null;
        if (is_array($names)) {
            $clean = [];
            foreach ($names as $fid => $fname) {
                $fid = preg_replace('/[^0-9]/', '', (string) $fid);
                if ($fid !== '' && in_array($fid, $row['form_ids'], true)) {
                    $clean[$fid] = sanitize_text_field((string) $fname);
                }
            }
            $row['form_names'] = array_merge(array_intersect_key((array) $row['form_names'], array_flip($row['form_ids'])), $clean);
        }

        if (! empty($_POST['clear_page_token'])) {
            $row['page_token_enc'] = '';
        } elseif (! empty($_POST['page_token'])) {
            $row['page_token_enc'] = UCC_Database::encrypt_secret(trim(sanitize_text_field(wp_unslash($_POST['page_token']))));
        }

        if (empty($row['form_ids']) && empty($row['campaign_ids'])) {
            wp_send_json_error(['message' => __('Pick at least one lead form (use "Load forms") or enter a Meta campaign ID.', 'universal-crm-connector-cf7')]);
        }

        // Each form can belong to one campaign only, so routing is never ambiguous.
        foreach ($all as $other) {
            if ($other['id'] === $id) {
                continue;
            }
            $clash = array_intersect((array) $other['form_ids'], $row['form_ids']);
            if (! empty($clash)) {
                wp_send_json_error(['message' => sprintf(__('Form %1$s is already linked to "%2$s". Remove it there first.', 'universal-crm-connector-cf7'), implode(', ', $clash), $other['label'])]);
            }
        }

        $all[$id] = $row;
        self::save_campaigns($all);

        wp_send_json_success(['id' => $id, 'message' => __('Campaign connection saved.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_delete_campaign()
    {
        $this->guard_ajax();
        $id  = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        $all = self::get_campaigns();
        unset($all[$id]);
        self::save_campaigns($all);
        wp_send_json_success(['message' => __('Campaign connection removed. Leads already sent stay in Odoo.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_toggle_campaign()
    {
        $this->guard_ajax();
        $id = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        $c  = self::get_campaign($id);
        if (! $c) {
            wp_send_json_error(['message' => __('Campaign not found.', 'universal-crm-connector-cf7')]);
        }
        $on = $c['enabled'] !== 'yes';
        self::update_campaign_fields($id, ['enabled' => $on ? 'yes' : 'no']);
        wp_send_json_success(['message' => $on ? __('Campaign turned on.', 'universal-crm-connector-cf7') : __('Campaign paused — its leads are kept here but not sent to Odoo.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_pull_now()
    {
        $this->guard_ajax();
        $id = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        $c  = self::get_campaign($id);
        if (! $c) {
            wp_send_json_error(['message' => __('Campaign not found.', 'universal-crm-connector-cf7')]);
        }
        if (empty($c['form_ids'])) {
            wp_send_json_error(['message' => __('This campaign has no lead forms selected, so there is nothing to pull.', 'universal-crm-connector-cf7')]);
        }

        $days  = max(0, min(90, (int) ($_POST['days'] ?? 0)));
        $since = $days > 0 ? time() - $days * DAY_IN_SECONDS : null;

        if (function_exists('set_time_limit')) {
            @set_time_limit(120); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        }

        $r = $this->pull_campaign($c, $since);

        if (! empty($r['errors']) && $r['found'] === 0) {
            wp_send_json_error(['message' => implode(' | ', $r['errors'])]);
        }

        $msg = sprintf(__('%1$d lead(s) found on Meta, %2$d new processed.', 'universal-crm-connector-cf7'), $r['found'], $r['new']);
        if (! self::is_enabled() && $r['new'] > 0) {
            $msg .= ' ' . __('Sync is OFF, so they were captured here only.', 'universal-crm-connector-cf7');
        }
        wp_send_json_success(['message' => $msg]);
    }

    /**
     * Resolve the token to use for an admin helper call.
     */
    private function helper_token()
    {
        $typed = trim(sanitize_text_field(wp_unslash($_POST['page_token'] ?? '')));
        if ($typed !== '') {
            return $typed;
        }
        $id = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        if ($id !== '') {
            $c = self::get_campaign($id);
            if ($c) {
                return self::campaign_token($c);
            }
        }
        return self::get_secret('page_token');
    }

    public function ajax_fetch_forms()
    {
        $this->guard_ajax();
        $page_id = preg_replace('/[^0-9]/', '', sanitize_text_field(wp_unslash($_POST['page_id'] ?? '')));
        $token   = $this->helper_token();

        if ($token === '') {
            wp_send_json_error(['message' => __('Paste a Page Access Token (here or in Settings) first.', 'universal-crm-connector-cf7')]);
        }

        if ($page_id === '') {
            $me = self::graph_get(self::graph_url('me', ['fields' => 'id,name', 'access_token' => $token]));
            if (is_wp_error($me)) {
                wp_send_json_error(['message' => $me->get_error_message()]);
            }
            $page_id = (string) ($me['id'] ?? '');
        }

        $body = self::graph_get(self::graph_url($page_id . '/leadgen_forms', [
            'fields'       => 'id,name,status,leads_count,created_time',
            'limit'        => 100,
            'access_token' => $token,
        ]));

        if (is_wp_error($body)) {
            wp_send_json_error(['message' => $body->get_error_message()]);
        }

        $taken = [];
        $self  = sanitize_key(wp_unslash($_POST['id'] ?? ''));
        foreach (self::get_campaigns() as $c) {
            if ($c['id'] === $self) {
                continue;
            }
            foreach ((array) $c['form_ids'] as $fid) {
                $taken[$fid] = $c['label'];
            }
        }

        $forms = [];
        foreach ((array) ($body['data'] ?? []) as $f) {
            $fid = (string) ($f['id'] ?? '');
            $forms[] = [
                'id'          => $fid,
                'name'        => sanitize_text_field((string) ($f['name'] ?? '')),
                'status'      => sanitize_text_field((string) ($f['status'] ?? '')),
                'leads_count' => (int) ($f['leads_count'] ?? 0),
                'taken_by'    => $taken[$fid] ?? '',
            ];
        }

        wp_send_json_success(['page_id' => $page_id, 'forms' => $forms]);
    }

    public function ajax_check_token()
    {
        $this->guard_ajax();
        $token = $this->helper_token();
        if ($token === '') {
            wp_send_json_error(['message' => __('No Page Access Token saved yet.', 'universal-crm-connector-cf7')]);
        }

        $me = self::graph_get(self::graph_url('me', ['fields' => 'id,name', 'access_token' => $token]));
        if (is_wp_error($me)) {
            wp_send_json_error(['message' => $me->get_error_message()]);
        }

        $note  = '';
        $debug = self::graph_get(self::graph_url('debug_token', [
            'input_token'  => $token,
            'access_token' => $token,
        ]));
        if (! is_wp_error($debug) && ! empty($debug['data'])) {
            $d       = $debug['data'];
            $expires = (int) ($d['expires_at'] ?? 0);
            $scopes  = (array) ($d['scopes'] ?? []);
            $note    = $expires === 0 ? __('Never expires.', 'universal-crm-connector-cf7') : sprintf(__('Expires %s — replace it with a System User token so it never expires.', 'universal-crm-connector-cf7'), wp_date('d M Y', $expires));
            if (! empty($scopes) && ! in_array('leads_retrieval', $scopes, true)) {
                $note .= ' ' . __('Missing permission: leads_retrieval.', 'universal-crm-connector-cf7');
            }
        }

        wp_send_json_success([
            'message' => sprintf(__('Token works for "%1$s" (ID %2$s). %3$s', 'universal-crm-connector-cf7'), $me['name'] ?? '?', $me['id'] ?? '?', $note),
            'page_id' => (string) ($me['id'] ?? ''),
        ]);
    }

    public function ajax_subscribe_page()
    {
        $this->guard_ajax();
        $page_id = preg_replace('/[^0-9]/', '', sanitize_text_field(wp_unslash($_POST['page_id'] ?? '')));
        $token   = $this->helper_token();
        if ($token === '' || $page_id === '') {
            wp_send_json_error(['message' => __('Need both the Page ID and its Page Access Token.', 'universal-crm-connector-cf7')]);
        }

        $res = self::graph_post(self::graph_url($page_id . '/subscribed_apps'), [
            'subscribed_fields' => 'leadgen',
            'access_token'      => $token,
        ]);

        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }

        wp_send_json_success(['message' => __('Page subscribed to instant lead webhooks.', 'universal-crm-connector-cf7')]);
    }

    public function ajax_odoo_users()
    {
        $this->guard_ajax();

        $cached = get_transient('ucc_meta_odoo_users');
        if (is_array($cached) && empty($_POST['refresh'])) {
            wp_send_json_success(['users' => $cached]);
        }

        $users = self::odoo_call('res.users', 'search_read', [[['share', '=', false], ['active', '=', true]]], ['fields' => ['id', 'name', 'login'], 'limit' => 200, 'order' => 'name asc']);
        if (is_wp_error($users)) {
            wp_send_json_error(['message' => $users->get_error_message()]);
        }

        $out = [];
        foreach ((array) $users as $u) {
            $out[] = [
                'id'    => (int) ($u['id'] ?? 0),
                'name'  => sanitize_text_field((string) ($u['name'] ?? '')),
                'login' => sanitize_text_field((string) ($u['login'] ?? '')),
            ];
        }
        set_transient('ucc_meta_odoo_users', $out, HOUR_IN_SECONDS);

        wp_send_json_success(['users' => $out]);
    }

    // =========================================================================
    // Admin screen
    // =========================================================================

    public function render_admin_tab()
    {
        $sub = isset($_GET['sub']) ? sanitize_key($_GET['sub']) : 'campaigns'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (! in_array($sub, ['campaigns', 'leads', 'settings', 'guide'], true)) {
            $sub = 'campaigns';
        }

        $settings    = self::get_settings();
        $enabled     = self::is_enabled();
        $beta        = self::is_beta();
        $counts      = self::count_by_status();
        $campaigns   = self::get_campaigns();
        $has_token   = self::get_secret('page_token') !== '';
        $has_secret  = self::get_secret('app_secret') !== '';
        $base_url    = admin_url('admin.php?page=universal-crm-connector&tab=meta_leads');
        $captured    = array_sum($counts);
        $last_hook   = (string) get_option('ucc_meta_last_webhook_at', '');
        $nonce       = wp_create_nonce('ucc_admin_nonce');
        ?>
        <style>
            .ucm-wrap{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f8fafc;--brand:#0B1F4A;--ok:#15803d;--warn:#b45309;--bad:#b91c1c}
            .ucm-top{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap}
            .ucm-top h2{margin:0;font-size:18px;color:var(--ink)}
            .ucm-top p{margin:6px 0 0;color:var(--muted);max-width:720px}
            .ucm-pills{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
            .ucm-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:700;border:1px solid var(--line);background:#fff;color:var(--muted)}
            .ucm-pill i{width:7px;height:7px;border-radius:50%;background:#cbd5e1;display:inline-block}
            .ucm-pill.on{color:var(--ok);border-color:#bbf7d0;background:#f0fdf4}.ucm-pill.on i{background:#22c55e}
            .ucm-pill.beta{color:var(--warn);border-color:#fde68a;background:#fffbeb}.ucm-pill.beta i{background:#f59e0b}
            .ucm-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px;align-items:center}
            .ucm-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:18px}
            .ucm-stat{border:1px solid var(--line);border-radius:10px;padding:12px 14px;background:var(--soft)}
            .ucm-stat b{display:block;font-size:22px;color:var(--ink)}.ucm-stat span{font-size:11.5px;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.03em}
            @media(max-width:900px){.ucm-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
            .ucm-sub{display:flex;gap:4px;border-bottom:1px solid var(--line);margin:0 0 18px}
            .ucm-sub a{padding:9px 14px;font-weight:600;color:var(--muted);text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px}
            .ucm-sub a.is-on{color:var(--brand);border-color:var(--brand)}
            .ucm-camp{border:1px solid var(--line);border-radius:12px;padding:16px 18px;margin-bottom:12px;background:#fff}
            .ucm-camp-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}
            .ucm-camp h3{margin:0;font-size:15px;color:var(--ink)}
            .ucm-meta{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:8px;font-size:12.5px;color:var(--muted)}
            .ucm-meta strong{color:#334155;font-weight:600}
            .ucm-note{font-size:12px;color:var(--muted);margin-top:8px}
            .ucm-form{display:none;border:1px solid #c7d2fe;background:#f8faff;border-radius:12px;padding:18px;margin-bottom:16px}
            .ucm-form.is-open{display:block}
            .ucm-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px 18px}
            @media(max-width:900px){.ucm-grid{grid-template-columns:1fr}}
            .ucm-field label{display:block;font-weight:700;margin-bottom:5px;color:#1e293b}
            .ucm-field input[type=text],.ucm-field input[type=password],.ucm-field textarea,.ucm-field select{width:100%}
            .ucm-field small{display:block;color:var(--muted);margin-top:4px}
            .ucm-forms-list{max-height:220px;overflow:auto;border:1px solid var(--line);border-radius:8px;background:#fff;margin-top:8px}
            .ucm-forms-list label{display:flex;gap:8px;align-items:center;padding:8px 10px;border-bottom:1px solid #f1f5f9;font-weight:500}
            .ucm-forms-list label:last-child{border-bottom:0}
            .ucm-forms-list em{color:var(--muted);font-style:normal;font-size:12px;margin-left:auto}
            .ucm-users{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
            .ucm-users label{display:inline-flex;gap:6px;align-items:center;border:1px solid var(--line);border-radius:999px;padding:4px 10px;background:#fff;font-weight:500}
            .ucm-guide h3{margin:22px 0 8px;font-size:15px;color:var(--ink)}
            .ucm-guide ol,.ucm-guide ul{margin:0 0 0 20px;line-height:1.75;color:#334155}
            .ucm-guide code{background:#f1f5f9;padding:1px 6px;border-radius:4px}
            .ucm-step{display:flex;gap:14px;padding:14px 0;border-bottom:1px solid #f1f5f9}
            .ucm-step:last-child{border-bottom:0}
            .ucm-step-n{flex:0 0 28px;height:28px;border-radius:50%;background:var(--brand);color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center}
            .ucm-step h4{margin:2px 0 6px;font-size:14px;color:var(--ink)}
            .ucm-callout{border-left:3px solid #f59e0b;background:#fffbeb;padding:10px 14px;border-radius:0 8px 8px 0;color:#78350f;margin:12px 0}
            .ucm-callout.info{border-color:#3b82f6;background:#eff6ff;color:#1e3a8a}
            #uccMetaNotice{display:none;margin-top:14px;padding:10px 14px;border-radius:8px;font-weight:600}
        </style>

        <div class="ucm-wrap">
        <div class="ucc-box">
            <div class="ucm-top">
                <div>
                    <h2><?php esc_html_e('Meta Lead Ads → Odoo CRM', 'universal-crm-connector-cf7'); ?> <span class="ucm-pill beta" style="margin-left:6px;vertical-align:middle;"><i></i>BETA</span></h2>
                    <p><?php esc_html_e('Facebook and Instagram lead-form leads go straight into the Odoo pipeline. Connect as many campaigns as you like; each one can have its own course, source label and salespeople.', 'universal-crm-connector-cf7'); ?></p>
                </div>
                <div class="ucm-pills">
                    <span class="ucm-pill <?php echo $enabled ? 'on' : ''; ?>"><i></i><?php echo $enabled ? esc_html__('Sync to Odoo: ON', 'universal-crm-connector-cf7') : esc_html__('Sync to Odoo: OFF', 'universal-crm-connector-cf7'); ?></span>
                    <span class="ucm-pill <?php echo $beta ? 'beta' : 'on'; ?>"><i></i><?php echo $beta ? esc_html__('Leads tagged BETA', 'universal-crm-connector-cf7') : esc_html__('Live', 'universal-crm-connector-cf7'); ?></span>
                </div>
            </div>

            <div class="ucm-actions">
                <button type="button" class="button <?php echo $enabled ? '' : 'button-primary'; ?>" id="uccMetaToggleSync" data-enable="<?php echo $enabled ? '0' : '1'; ?>">
                    <?php echo $enabled ? esc_html__('Turn sync off', 'universal-crm-connector-cf7') : esc_html__('Turn sync on', 'universal-crm-connector-cf7'); ?>
                </button>
                <button type="button" class="button" id="uccMetaToggleMode" data-mode="<?php echo $beta ? 'live' : 'beta'; ?>">
                    <?php echo $beta ? esc_html__('Go live (remove BETA tag)', 'universal-crm-connector-cf7') : esc_html__('Back to beta', 'universal-crm-connector-cf7'); ?>
                </button>
                <button type="button" class="button" id="uccMetaTestBtn"><?php esc_html_e('Send a test lead to Odoo', 'universal-crm-connector-cf7'); ?></button>
                <?php if (($counts['failed'] ?? 0) + ($counts['ignored_disabled'] ?? 0) > 0 && $enabled) : ?>
                    <button type="button" class="button" id="uccMetaRetryAll"><?php esc_html_e('Send waiting leads to Odoo', 'universal-crm-connector-cf7'); ?></button>
                <?php endif; ?>
            </div>

            <div class="ucm-stats">
                <div class="ucm-stat"><span><?php esc_html_e('Leads received', 'universal-crm-connector-cf7'); ?></span><b><?php echo (int) $captured; ?></b></div>
                <div class="ucm-stat"><span><?php esc_html_e('In Odoo', 'universal-crm-connector-cf7'); ?></span><b style="color:#15803d"><?php echo (int) ($counts['success'] ?? 0); ?></b></div>
                <div class="ucm-stat"><span><?php esc_html_e('Waiting (sync off)', 'universal-crm-connector-cf7'); ?></span><b style="color:#b45309"><?php echo (int) ($counts['ignored_disabled'] ?? 0); ?></b></div>
                <div class="ucm-stat"><span><?php esc_html_e('Failed', 'universal-crm-connector-cf7'); ?></span><b style="color:#b91c1c"><?php echo (int) ($counts['failed'] ?? 0); ?></b></div>
            </div>

            <div id="uccMetaNotice"></div>
        </div>

        <nav class="ucm-sub">
            <?php
            foreach ([
                'campaigns' => sprintf(__('Campaigns (%d)', 'universal-crm-connector-cf7'), count($campaigns)),
                'leads'     => __('Leads', 'universal-crm-connector-cf7'),
                'settings'  => __('Meta app & Odoo settings', 'universal-crm-connector-cf7'),
                'guide'     => __('Setup guide for the team', 'universal-crm-connector-cf7'),
            ] as $key => $label) {
                printf(
                    '<a href="%s" class="%s">%s</a>',
                    esc_url(add_query_arg('sub', $key, $base_url)),
                    $sub === $key ? 'is-on' : '',
                    esc_html($label)
                );
            }
            ?>
        </nav>

        <?php
        if ($sub === 'campaigns') {
            $this->render_campaigns($campaigns, $has_token);
        } elseif ($sub === 'leads') {
            $this->render_leads($campaigns);
        } elseif ($sub === 'settings') {
            $this->render_settings($settings, $has_secret, $has_token, $last_hook);
        } else {
            $this->render_guide();
        }
        ?>
        </div>

        <script>
        jQuery(function ($) {
            var ajaxUrl = (window.uccAdmin && uccAdmin.ajaxurl) ? uccAdmin.ajaxurl : <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
            var nonce   = (window.uccAdmin && uccAdmin.nonce) ? uccAdmin.nonce : <?php echo wp_json_encode($nonce); ?>;

            function notice(msg, isErr) {
                $('#uccMetaNotice')
                    .css({ display: 'block', background: isErr ? '#fee2e2' : '#dcfce7', color: isErr ? '#991b1b' : '#166534' })
                    .text(msg);
                $('html, body').animate({ scrollTop: $('#uccMetaNotice').offset().top - 80 }, 200);
            }
            window.uccMetaNotice = notice;

            function post(action, data, cb) {
                if ($.isArray(data)) {
                    data.push({ name: 'action', value: action }, { name: 'nonce', value: nonce });
                } else {
                    data.action = action;
                    data.nonce  = nonce;
                }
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
            window.uccMetaPost = post;

            function reloadSoon() { setTimeout(function () { location.reload(); }, 900); }

            $('#uccMetaToggleSync').on('click', function () {
                var enable = String($(this).data('enable')) === '1';
                if (enable && !window.confirm('Turn on sync? New Meta leads will be created in Odoo (tagged BETA until you go live).')) return;
                post('ucc_meta_toggle_sync', { enable: enable ? 1 : 0 }, function (err, d) {
                    if (err) return notice(err, true);
                    notice(d.message, false); reloadSoon();
                });
            });

            $('#uccMetaToggleMode').on('click', function () {
                var mode = $(this).data('mode');
                if (mode === 'live' && !window.confirm('Go live? New leads will no longer be tagged BETA in Odoo.')) return;
                post('ucc_meta_set_mode', { mode: mode }, function (err, d) {
                    if (err) return notice(err, true);
                    notice(d.message, false); reloadSoon();
                });
            });

            $('#uccMetaTestBtn').on('click', function () {
                var $btn = $(this).prop('disabled', true).text('Sending…');
                post('ucc_meta_send_test', {}, function (err, d) {
                    $btn.prop('disabled', false).text('Send a test lead to Odoo');
                    notice(err || d.message, !!err);
                });
            });

            $('#uccMetaRetryAll').on('click', function () {
                if (!window.confirm('Send all waiting and failed Meta leads to Odoo now? Existing Odoo leads with the same phone/email are updated, not duplicated.')) return;
                var $btn = $(this).prop('disabled', true).text('Sending…');
                post('ucc_meta_retry_failed', {}, function (err, d) {
                    $btn.prop('disabled', false);
                    notice(err || d.message, !!err);
                    if (!err) reloadSoon();
                });
            });

            $(document).on('click', '.ucc-meta-copy', function () {
                var txt = $(this).data('copy') || '';
                if (navigator.clipboard) navigator.clipboard.writeText(txt);
                notice('Copied.', false);
            });
        });
        </script>
        <?php
    }

    private function render_campaigns(array $campaigns, $has_main_token)
    {
        $counts_by = [];
        foreach ($campaigns as $c) {
            $counts_by[$c['id']] = self::count_by_status($c['id']);
        }
        ?>
        <div class="ucc-box">
            <div class="ucc-box-head">
                <h2><?php esc_html_e('Connected campaigns', 'universal-crm-connector-cf7'); ?></h2>
                <button type="button" class="button button-primary" id="ucmAdd">+ <?php esc_html_e('Connect a campaign', 'universal-crm-connector-cf7'); ?></button>
            </div>

            <?php if (! $has_main_token) : ?>
                <div class="ucm-callout"><?php esc_html_e('Tip: save one Page Access Token under "Meta app & Odoo settings" and every campaign on that Page can use it. You can also paste a token per campaign below.', 'universal-crm-connector-cf7'); ?></div>
            <?php endif; ?>

            <form class="ucm-form" id="ucmForm" autocomplete="off">
                <input type="hidden" name="id" value="">
                <input type="hidden" name="form_names" value="">
                <h3 style="margin:0 0 14px;" id="ucmFormTitle"><?php esc_html_e('Connect a campaign', 'universal-crm-connector-cf7'); ?></h3>

                <div class="ucm-grid">
                    <div class="ucm-field">
                        <label><?php esc_html_e('Name', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="label" placeholder="IMUCET Lead form">
                        <small><?php esc_html_e('Shown in Odoo and in this list. Use the campaign name from Ads Manager.', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field">
                        <label><?php esc_html_e('Facebook Page ID', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="page_id" placeholder="<?php esc_attr_e('Filled in automatically by “Load forms”', 'universal-crm-connector-cf7'); ?>">
                        <small><?php esc_html_e('The Page that runs the ad (My Merchant Navy).', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field">
                        <label><?php esc_html_e('Page Access Token (optional)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="page_token" autocomplete="new-password" placeholder="<?php esc_attr_e('Leave blank to use the main token', 'universal-crm-connector-cf7'); ?>">
                        <label style="font-weight:500;margin-top:6px;display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" name="clear_page_token" value="1"> <?php esc_html_e('Remove this campaign’s own token', 'universal-crm-connector-cf7'); ?></label>
                        <small><?php esc_html_e('Only needed when this campaign runs on a different Facebook Page.', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field">
                        <label><?php esc_html_e('Lead forms', 'universal-crm-connector-cf7'); ?></label>
                        <div style="display:flex;gap:8px;">
                            <input type="text" name="form_ids" placeholder="<?php esc_attr_e('Form IDs, comma separated', 'universal-crm-connector-cf7'); ?>">
                            <button type="button" class="button" id="ucmLoadForms"><?php esc_html_e('Load forms', 'universal-crm-connector-cf7'); ?></button>
                        </div>
                        <div class="ucm-forms-list" id="ucmFormsList" style="display:none;"></div>
                        <small><?php esc_html_e('Click “Load forms” and tick the instant forms this campaign uses.', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field">
                        <label><?php esc_html_e('Course (goes to the Odoo “Course” field)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="course" placeholder="IMU-CET 2026">
                    </div>
                    <div class="ucm-field">
                        <label><?php esc_html_e('Odoo source label (optional)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="source_label" placeholder="Meta - IMUCET">
                        <small><?php esc_html_e('Blank = the main label from settings.', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field" style="grid-column:1/-1;">
                        <label><?php esc_html_e('Assign leads to (round-robin)', 'universal-crm-connector-cf7'); ?></label>
                        <button type="button" class="button button-small" id="ucmLoadUsers"><?php esc_html_e('Load Odoo salespeople', 'universal-crm-connector-cf7'); ?></button>
                        <input type="hidden" name="odoo_user_ids" value="">
                        <div class="ucm-users" id="ucmUsers"></div>
                        <small><?php esc_html_e('Tick one person to give them every lead, or several to share leads in turn. None ticked = the Odoo API user, as before.', 'universal-crm-connector-cf7'); ?></small>
                    </div>
                    <div class="ucm-field" style="grid-column:1/-1;">
                        <label><?php esc_html_e('Extra question mapping (optional)', 'universal-crm-connector-cf7'); ?></label>
                        <textarea name="field_map" rows="3" placeholder="your_12th_pcm_percentage = pcm&#10;are_you_eligible? = eligibility"></textarea>
                        <small><?php printf(esc_html__('One per line: question key from Meta = %s. Every answer is also written into the Odoo lead notes anyway.', 'universal-crm-connector-cf7'), esc_html(implode(', ', array_keys(self::MAP_TARGETS)))); ?></small>
                    </div>
                    <div class="ucm-field" style="grid-column:1/-1;">
                        <details>
                            <summary style="cursor:pointer;color:#475569;"><?php esc_html_e('Advanced: match by Meta campaign ID instead of form', 'universal-crm-connector-cf7'); ?></summary>
                            <input type="text" name="campaign_ids" style="margin-top:8px;" placeholder="120210000000000000">
                            <small><?php esc_html_e('Use when several campaigns share one form. Needs a token with ads_read.', 'universal-crm-connector-cf7'); ?></small>
                        </details>
                    </div>
                </div>

                <div style="display:flex;gap:18px;margin:16px 0 4px;flex-wrap:wrap;">
                    <label style="display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" name="enabled" value="1" checked> <?php esc_html_e('Active', 'universal-crm-connector-cf7'); ?></label>
                    <label style="display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" name="auto_pull" value="1" checked> <?php esc_html_e('Auto-pull new leads every 15 minutes (backup to the webhook)', 'universal-crm-connector-cf7'); ?></label>
                </div>

                <div style="display:flex;gap:8px;margin-top:14px;">
                    <button type="submit" class="button button-primary"><?php esc_html_e('Save campaign', 'universal-crm-connector-cf7'); ?></button>
                    <button type="button" class="button" id="ucmCancel"><?php esc_html_e('Cancel', 'universal-crm-connector-cf7'); ?></button>
                </div>
            </form>

            <?php if (empty($campaigns)) : ?>
                <p class="description" style="margin:0;">
                    <?php esc_html_e('No campaigns connected yet. Without a campaign, leads still arrive by webhook and use the main settings. Connect a campaign to set its course, salespeople and the 15-minute auto-pull.', 'universal-crm-connector-cf7'); ?>
                    <a href="<?php echo esc_url(add_query_arg('sub', 'guide')); ?>"><?php esc_html_e('Read the setup guide →', 'universal-crm-connector-cf7'); ?></a>
                </p>
            <?php endif; ?>

            <?php foreach ($campaigns as $c) :
                $cc   = $counts_by[$c['id']] ?? [];
                $on   = $c['enabled'] === 'yes';
                $data = $c;
                unset($data['page_token_enc']);
                $data['has_token'] = ! empty($c['page_token_enc']);
                ?>
                <div class="ucm-camp">
                    <div class="ucm-camp-head">
                        <div>
                            <h3><?php echo esc_html($c['label']); ?>
                                <span class="ucm-pill <?php echo $on ? 'on' : ''; ?>" style="margin-left:6px;"><i></i><?php echo $on ? esc_html__('Active', 'universal-crm-connector-cf7') : esc_html__('Paused', 'universal-crm-connector-cf7'); ?></span>
                            </h3>
                            <div class="ucm-meta">
                                <span><strong><?php esc_html_e('Forms:', 'universal-crm-connector-cf7'); ?></strong>
                                    <?php
                                    $names = [];
                                    foreach ((array) $c['form_ids'] as $fid) {
                                        $names[] = ! empty($c['form_names'][$fid]) ? $c['form_names'][$fid] : $fid;
                                    }
                                    echo esc_html($names ? implode(', ', $names) : '—');
                                    ?>
                                </span>
                                <?php if ($c['course'] !== '') : ?><span><strong><?php esc_html_e('Course:', 'universal-crm-connector-cf7'); ?></strong> <?php echo esc_html($c['course']); ?></span><?php endif; ?>
                                <span><strong><?php esc_html_e('Salespeople:', 'universal-crm-connector-cf7'); ?></strong> <?php echo empty($c['odoo_user_ids']) ? esc_html__('default', 'universal-crm-connector-cf7') : esc_html(count($c['odoo_user_ids']) . ' (rotating)'); ?></span>
                                <span><strong><?php esc_html_e('Leads:', 'universal-crm-connector-cf7'); ?></strong> <?php echo (int) array_sum($cc); ?> · <?php echo (int) ($cc['success'] ?? 0); ?> <?php esc_html_e('in Odoo', 'universal-crm-connector-cf7'); ?><?php if (! empty($cc['failed'])) : ?> · <span style="color:#b91c1c"><?php echo (int) $cc['failed']; ?> <?php esc_html_e('failed', 'universal-crm-connector-cf7'); ?></span><?php endif; ?></span>
                            </div>
                            <div class="ucm-note">
                                <?php echo $c['auto_pull'] === 'yes' ? esc_html__('Auto-pull on.', 'universal-crm-connector-cf7') : esc_html__('Auto-pull off (webhook only).', 'universal-crm-connector-cf7'); ?>
                                <?php if (! empty($c['last_pull_note'])) : ?> <?php esc_html_e('Last pull:', 'universal-crm-connector-cf7'); ?> <?php echo esc_html($c['last_pull_note']); ?><?php endif; ?>
                            </div>
                        </div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <button type="button" class="button ucm-pull" data-id="<?php echo esc_attr($c['id']); ?>"><?php esc_html_e('Pull now', 'universal-crm-connector-cf7'); ?></button>
                            <button type="button" class="button ucm-import" data-id="<?php echo esc_attr($c['id']); ?>"><?php esc_html_e('Import past leads…', 'universal-crm-connector-cf7'); ?></button>
                            <button type="button" class="button ucm-edit" data-camp="<?php echo esc_attr(wp_json_encode($data)); ?>"><?php esc_html_e('Edit', 'universal-crm-connector-cf7'); ?></button>
                            <button type="button" class="button ucm-toggle" data-id="<?php echo esc_attr($c['id']); ?>"><?php echo $on ? esc_html__('Pause', 'universal-crm-connector-cf7') : esc_html__('Resume', 'universal-crm-connector-cf7'); ?></button>
                            <button type="button" class="button-link-delete ucm-delete" data-id="<?php echo esc_attr($c['id']); ?>" style="padding:0 6px;"><?php esc_html_e('Remove', 'universal-crm-connector-cf7'); ?></button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <script>
        jQuery(function ($) {
            var post = window.uccMetaPost, notice = window.uccMetaNotice;
            var $f = $('#ucmForm'), loadedForms = {}, selectedUsers = [];

            function resetForm() {
                $f[0].reset();
                $f.find('[name=id]').val('');
                $f.find('[name=form_names]').val('');
                $('#ucmFormsList').hide().empty();
                $('#ucmUsers').empty();
                selectedUsers = [];
                loadedForms = {};
            }

            $('#ucmAdd').on('click', function () {
                resetForm();
                $('#ucmFormTitle').text('Connect a campaign');
                $f.addClass('is-open');
                $f.find('[name=label]').trigger('focus');
            });
            $('#ucmCancel').on('click', function () { $f.removeClass('is-open'); });

            $(document).on('click', '.ucm-edit', function () {
                var c = $(this).data('camp');
                resetForm();
                $('#ucmFormTitle').text('Edit: ' + c.label);
                $f.find('[name=id]').val(c.id);
                $f.find('[name=label]').val(c.label);
                $f.find('[name=page_id]').val(c.page_id);
                $f.find('[name=form_ids]').val((c.form_ids || []).join(', '));
                $f.find('[name=campaign_ids]').val((c.campaign_ids || []).join(', '));
                $f.find('[name=course]').val(c.course);
                $f.find('[name=source_label]').val(c.source_label);
                $f.find('[name=field_map]').val(c.field_map);
                $f.find('[name=enabled]').prop('checked', c.enabled === 'yes');
                $f.find('[name=auto_pull]').prop('checked', c.auto_pull === 'yes');
                $f.find('[name=page_token]').attr('placeholder', c.has_token ? '•••••••• saved — leave blank to keep' : 'Leave blank to use the main token');
                loadedForms = c.form_names || {};
                $f.find('[name=form_names]').val(JSON.stringify(loadedForms));
                selectedUsers = (c.odoo_user_ids || []).map(String);
                $f.find('[name=odoo_user_ids]').val(selectedUsers.join(','));
                if (selectedUsers.length) loadUsers();
                $f.addClass('is-open');
                $('html, body').animate({ scrollTop: $f.offset().top - 60 }, 200);
            });

            $('#ucmLoadForms').on('click', function () {
                var $btn = $(this).prop('disabled', true).text('Loading…');
                post('ucc_meta_fetch_forms', {
                    id: $f.find('[name=id]').val(),
                    page_id: $f.find('[name=page_id]').val(),
                    page_token: $f.find('[name=page_token]').val()
                }, function (err, d) {
                    $btn.prop('disabled', false).text('Load forms');
                    if (err) return notice(err, true);
                    if (d.page_id) $f.find('[name=page_id]').val(d.page_id);
                    var current = $f.find('[name=form_ids]').val().split(/[\s,;]+/).filter(Boolean);
                    var $list = $('#ucmFormsList').empty().show();
                    if (!d.forms.length) $list.append('<div style="padding:10px;color:#64748b;">No lead forms found on this Page.</div>');
                    d.forms.forEach(function (fm) {
                        loadedForms[fm.id] = fm.name;
                        var $l = $('<label/>');
                        var $cb = $('<input type="checkbox" class="ucm-form-cb">').val(fm.id).prop('checked', current.indexOf(fm.id) !== -1);
                        if (fm.taken_by) { $cb.prop('disabled', true); }
                        $l.append($cb).append($('<span/>').text(fm.name));
                        $l.append($('<em/>').text((fm.taken_by ? 'used by ' + fm.taken_by + ' · ' : '') + fm.status.toLowerCase() + ' · ' + fm.leads_count + ' leads'));
                        $list.append($l);
                    });
                    $f.find('[name=form_names]').val(JSON.stringify(loadedForms));
                });
            });

            $(document).on('change', '.ucm-form-cb', function () {
                var ids = $('.ucm-form-cb:checked').map(function () { return this.value; }).get();
                $f.find('[name=form_ids]').val(ids.join(', '));
                if (!$f.find('[name=label]').val() && ids.length === 1) {
                    $f.find('[name=label]').val(loadedForms[ids[0]] || '');
                }
            });

            function loadUsers(refresh) {
                var $btn = $('#ucmLoadUsers').prop('disabled', true).text('Loading…');
                post('ucc_meta_odoo_users', { refresh: refresh ? 1 : 0 }, function (err, d) {
                    $btn.prop('disabled', false).text('Reload Odoo salespeople');
                    if (err) return notice(err, true);
                    var $u = $('#ucmUsers').empty();
                    d.users.forEach(function (u) {
                        var $cb = $('<input type="checkbox" class="ucm-user-cb">').val(u.id).prop('checked', selectedUsers.indexOf(String(u.id)) !== -1);
                        $u.append($('<label/>').append($cb).append($('<span/>').text(u.name)));
                    });
                });
            }
            $('#ucmLoadUsers').on('click', function () { loadUsers(true); });
            $(document).on('change', '.ucm-user-cb', function () {
                selectedUsers = $('.ucm-user-cb:checked').map(function () { return this.value; }).get();
                $f.find('[name=odoo_user_ids]').val(selectedUsers.join(','));
            });

            $f.on('submit', function (e) {
                e.preventDefault();
                post('ucc_meta_save_campaign', $f.serializeArray(), function (err, d) {
                    if (err) return notice(err, true);
                    notice(d.message, false);
                    setTimeout(function () { location.reload(); }, 800);
                });
            });

            $(document).on('click', '.ucm-pull', function () {
                var $btn = $(this).prop('disabled', true).text('Pulling…');
                post('ucc_meta_pull_now', { id: $(this).data('id') }, function (err, d) {
                    $btn.prop('disabled', false).text('Pull now');
                    notice(err || d.message, !!err);
                    if (!err) setTimeout(function () { location.reload(); }, 1400);
                });
            });

            $(document).on('click', '.ucm-import', function () {
                var days = window.prompt('Import leads from how many past days? (1–90)\nLeads already in Odoo with the same phone/email are updated, not duplicated.', '7');
                if (!days) return;
                var $btn = $(this).prop('disabled', true).text('Importing…');
                post('ucc_meta_pull_now', { id: $(this).data('id'), days: parseInt(days, 10) || 7 }, function (err, d) {
                    $btn.prop('disabled', false).text('Import past leads…');
                    notice(err || d.message, !!err);
                    if (!err) setTimeout(function () { location.reload(); }, 1400);
                });
            });

            $(document).on('click', '.ucm-toggle', function () {
                post('ucc_meta_toggle_campaign', { id: $(this).data('id') }, function (err, d) {
                    notice(err || d.message, !!err);
                    if (!err) setTimeout(function () { location.reload(); }, 700);
                });
            });

            $(document).on('click', '.ucm-delete', function () {
                if (!window.confirm('Remove this campaign connection? Leads already in Odoo are not touched.')) return;
                post('ucc_meta_delete_campaign', { id: $(this).data('id') }, function (err, d) {
                    notice(err || d.message, !!err);
                    if (!err) setTimeout(function () { location.reload(); }, 700);
                });
            });
        });
        </script>
        <?php
    }

    private function render_leads(array $campaigns)
    {
        $filter = isset($_GET['camp']) ? sanitize_key($_GET['camp']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $rows   = self::get_recent(100, $filter);
        $labels = [
            'success'              => ['In Odoo', 'success'],
            'failed'               => ['Failed', 'danger'],
            'processing'           => ['Processing', 'warning'],
            'ignored_disabled'     => ['Waiting — sync off', 'warning'],
            'ignored_campaign_off' => ['Campaign paused', 'muted'],
            'ignored_unmatched'    => ['Form not linked', 'muted'],
        ];
        ?>
        <div class="ucc-box">
            <div class="ucc-box-head">
                <h2><?php esc_html_e('Latest Meta leads', 'universal-crm-connector-cf7'); ?></h2>
                <form method="get" style="display:flex;gap:6px;align-items:center;">
                    <input type="hidden" name="page" value="universal-crm-connector">
                    <input type="hidden" name="tab" value="meta_leads">
                    <input type="hidden" name="sub" value="leads">
                    <select name="camp" onchange="this.form.submit()">
                        <option value=""><?php esc_html_e('All campaigns', 'universal-crm-connector-cf7'); ?></option>
                        <?php foreach ($campaigns as $c) : ?>
                            <option value="<?php echo esc_attr($c['id']); ?>" <?php selected($filter, $c['id']); ?>><?php echo esc_html($c['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if (empty($rows)) : ?>
                <p class="description"><?php esc_html_e('No Meta leads yet. Once a campaign is connected (or the webhook is verified), new lead-form submissions appear here.', 'universal-crm-connector-cf7'); ?></p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                    <table class="widefat striped" style="border-radius:8px;overflow:hidden;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Status', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Lead', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Contact', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Campaign / form', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Odoo', 'universal-crm-connector-cf7'); ?></th>
                                <th><?php esc_html_e('Received', 'universal-crm-connector-cf7'); ?></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row) :
                                $st = $labels[$row->status] ?? [ucfirst(str_replace('_', ' ', (string) $row->status)), 'muted'];
                                ?>
                                <tr>
                                    <td>
                                        <span class="ucc-badge-<?php echo esc_attr($st[1]); ?>"><?php echo esc_html($st[0]); ?></span>
                                        <?php if ($row->mode === 'beta') : ?><span class="ucc-badge-muted" style="margin-left:4px;">BETA</span><?php endif; ?>
                                        <div style="font-size:11px;color:#94a3b8;margin-top:3px;"><?php echo esc_html(isset($row->via) && $row->via ? str_replace('-', ' ', $row->via) : ''); ?><?php echo ! empty($row->platform) ? ' · ' . esc_html($row->platform === 'ig' ? 'Instagram' : 'Facebook') : ''; ?></div>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($row->full_name ?: '—'); ?></strong><br>
                                        <span style="font-size:11px;color:#94a3b8;"><?php echo esc_html($row->leadgen_id); ?></span>
                                    </td>
                                    <td>
                                        <?php echo esc_html($row->email ?: '—'); ?><br>
                                        <span style="color:#475569;"><?php echo esc_html($row->phone ?: '—'); ?></span>
                                    </td>
                                    <td>
                                        <?php echo esc_html(! empty($row->source_name) ? $row->source_name : (! empty($row->campaign_name) ? $row->campaign_name : '—')); ?><br>
                                        <span style="font-size:11.5px;color:#64748b;"><?php echo esc_html($row->form_name ?: ($row->form_id ?: '')); ?></span>
                                    </td>
                                    <td>
                                        <?php if (! empty($row->odoo_lead_id)) : ?>
                                            <?php if (! empty($row->odoo_url)) : ?>
                                                <a href="<?php echo esc_url($row->odoo_url); ?>" target="_blank" rel="noopener">#<?php echo (int) $row->odoo_lead_id; ?> ↗</a>
                                            <?php else : ?>
                                                #<?php echo (int) $row->odoo_lead_id; ?>
                                            <?php endif; ?>
                                        <?php else : ?>—<?php endif; ?>
                                        <?php if (! empty($row->error_message)) : ?>
                                            <div style="font-size:11px;color:#b91c1c;max-width:280px;margin-top:3px;"><?php echo esc_html($row->error_message); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;"><?php echo esc_html($row->created_at); ?></td>
                                    <td>
                                        <?php if ($row->status !== 'success') : ?>
                                            <button type="button" class="button button-small ucc-meta-retry" data-id="<?php echo (int) $row->id; ?>"><?php esc_html_e('Send to Odoo', 'universal-crm-connector-cf7'); ?></button>
                                        <?php else : ?>
                                            <span style="color:#15803d;">✓</span>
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
            $(document).on('click', '.ucc-meta-retry', function () {
                var $btn = $(this).prop('disabled', true).text('Sending…');
                window.uccMetaPost('ucc_meta_retry_lead', { id: $btn.data('id') }, function (err, d) {
                    if (err) { $btn.prop('disabled', false).text('Send to Odoo'); return window.uccMetaNotice(err, true); }
                    window.uccMetaNotice(d.message || 'Done.', false);
                    setTimeout(function () { location.reload(); }, 800);
                });
            });
        });
        </script>
        <?php
    }

    private function render_settings(array $settings, $has_secret, $has_token, $last_hook)
    {
        $connections = (array) UCC_Database::get_connections();
        $webhook     = self::webhook_url();
        $verified    = (string) get_option('ucc_meta_webhook_verified_at', '');
        ?>
        <div class="ucc-grid-two">
            <div class="ucc-box">
                <div class="ucc-box-head">
                    <h2><?php esc_html_e('Meta app', 'universal-crm-connector-cf7'); ?></h2>
                    <span class="ucc-badge-<?php echo ($has_secret && $has_token) ? 'success' : 'warning'; ?>">
                        <?php echo ($has_secret && $has_token) ? esc_html__('Connected', 'universal-crm-connector-cf7') : esc_html__('Needs setup', 'universal-crm-connector-cf7'); ?>
                    </span>
                </div>

                <form id="uccMetaSettingsForm" autocomplete="off">
                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Page Access Token (main)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="page_token" autocomplete="new-password" placeholder="<?php echo $has_token ? esc_attr__('•••••••• saved — leave blank to keep', 'universal-crm-connector-cf7') : esc_attr__('Paste the System User / Page token', 'universal-crm-connector-cf7'); ?>">
                        <div style="display:flex;gap:10px;align-items:center;margin-top:6px;">
                            <label style="font-weight:500;display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" name="clear_page_token" value="1"> <?php esc_html_e('Remove', 'universal-crm-connector-cf7'); ?></label>
                            <button type="button" class="button button-small" id="ucmCheckToken"><?php esc_html_e('Check token', 'universal-crm-connector-cf7'); ?></button>
                        </div>
                        <small><?php esc_html_e('Needed to read leads. Used by every campaign that has no token of its own.', 'universal-crm-connector-cf7'); ?></small>
                    </div>

                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Meta App Secret', 'universal-crm-connector-cf7'); ?></label>
                        <input type="password" name="app_secret" autocomplete="new-password" placeholder="<?php echo $has_secret ? esc_attr__('•••••••• saved — leave blank to keep', 'universal-crm-connector-cf7') : esc_attr__('Paste App Secret (App settings → Basic)', 'universal-crm-connector-cf7'); ?>">
                        <label style="font-weight:500;display:inline-flex;gap:6px;align-items:center;margin-top:6px;"><input type="checkbox" name="clear_app_secret" value="1"> <?php esc_html_e('Remove', 'universal-crm-connector-cf7'); ?></label>
                        <small><?php esc_html_e('Only needed for the instant webhook — proves the webhook really comes from Meta.', 'universal-crm-connector-cf7'); ?></small>
                    </div>

                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Only accept leads from Page ID (optional)', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="page_id" value="<?php echo esc_attr((string) $settings['page_id']); ?>" placeholder="<?php esc_attr_e('Blank = any Page connected to the app', 'universal-crm-connector-cf7'); ?>">
                        <div style="margin-top:6px;"><button type="button" class="button button-small" id="ucmSubscribe"><?php esc_html_e('Subscribe this Page to instant webhooks', 'universal-crm-connector-cf7'); ?></button></div>
                    </div>

                    <h3 style="margin:22px 0 10px;font-size:14px;"><?php esc_html_e('Odoo', 'universal-crm-connector-cf7'); ?></h3>

                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Odoo connection', 'universal-crm-connector-cf7'); ?></label>
                        <select name="connection_id">
                            <option value="0"><?php esc_html_e('Auto-detect Odoo connection', 'universal-crm-connector-cf7'); ?></option>
                            <?php foreach ($connections as $conn) : ?>
                                <option value="<?php echo (int) $conn->id; ?>" <?php selected((int) $settings['connection_id'], (int) $conn->id); ?>>
                                    #<?php echo (int) $conn->id; ?> — <?php echo esc_html($conn->name); ?> (<?php echo esc_html($conn->crm_type); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Default Odoo source label', 'universal-crm-connector-cf7'); ?></label>
                        <input type="text" name="source_label" value="<?php echo esc_attr((string) $settings['source_label']); ?>" placeholder="Meta Lead Ads">
                    </div>

                    <div class="ucm-field" style="margin-bottom:14px;">
                        <label><?php esc_html_e('Leads from forms not linked to a campaign', 'universal-crm-connector-cf7'); ?></label>
                        <select name="unmatched">
                            <option value="send" <?php selected($settings['unmatched'], 'send'); ?>><?php esc_html_e('Send to Odoo with the default settings', 'universal-crm-connector-cf7'); ?></option>
                            <option value="capture" <?php selected($settings['unmatched'], 'capture'); ?>><?php esc_html_e('Keep here only (don’t send)', 'universal-crm-connector-cf7'); ?></option>
                        </select>
                    </div>

                    <label style="display:inline-flex;gap:6px;align-items:center;margin-bottom:14px;"><input type="checkbox" name="auto_pull" value="1" <?php checked($settings['auto_pull'], 'yes'); ?>> <?php esc_html_e('Run the 15-minute auto-pull for campaigns', 'universal-crm-connector-cf7'); ?></label>

                    <details style="margin-bottom:14px;">
                        <summary style="cursor:pointer;color:#475569;"><?php esc_html_e('Advanced', 'universal-crm-connector-cf7'); ?></summary>
                        <div class="ucm-field" style="margin-top:10px;">
                            <label><?php esc_html_e('Graph API version', 'universal-crm-connector-cf7'); ?></label>
                            <input type="text" name="graph_version" value="<?php echo esc_attr((string) $settings['graph_version']); ?>" placeholder="v21.0">
                        </div>
                    </details>

                    <button type="submit" class="button button-primary"><?php esc_html_e('Save settings', 'universal-crm-connector-cf7'); ?></button>
                </form>
            </div>

            <div class="ucc-box">
                <div class="ucc-box-head">
                    <h2><?php esc_html_e('Instant webhook (optional but faster)', 'universal-crm-connector-cf7'); ?></h2>
                    <span class="ucc-badge-<?php echo $verified ? 'success' : 'muted'; ?>"><?php echo $verified ? esc_html__('Verified', 'universal-crm-connector-cf7') : esc_html__('Not verified yet', 'universal-crm-connector-cf7'); ?></span>
                </div>
                <div class="ucm-field" style="margin-bottom:14px;">
                    <label><?php esc_html_e('Callback URL', 'universal-crm-connector-cf7'); ?></label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" value="<?php echo esc_attr($webhook); ?>" readonly onclick="this.select();" style="flex:1;">
                        <button type="button" class="button ucc-meta-copy" data-copy="<?php echo esc_attr($webhook); ?>"><?php esc_html_e('Copy', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </div>
                <div class="ucm-field" style="margin-bottom:14px;">
                    <label><?php esc_html_e('Verify token', 'universal-crm-connector-cf7'); ?></label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" id="uccMetaVerifyToken" value="<?php echo esc_attr((string) $settings['verify_token']); ?>" readonly onclick="this.select();" style="flex:1;">
                        <button type="button" class="button ucc-meta-copy" id="uccMetaCopyToken" data-copy="<?php echo esc_attr((string) $settings['verify_token']); ?>"><?php esc_html_e('Copy', 'universal-crm-connector-cf7'); ?></button>
                        <button type="button" class="button" id="uccMetaRegenToken"><?php esc_html_e('New', 'universal-crm-connector-cf7'); ?></button>
                    </div>
                </div>
                <p class="description" style="margin:0;">
                    <?php if ($verified) : ?><?php printf(esc_html__('Meta verified this URL on %s.', 'universal-crm-connector-cf7'), esc_html($verified)); ?><br><?php endif; ?>
                    <?php echo $last_hook ? sprintf(esc_html__('Last lead webhook received: %s.', 'universal-crm-connector-cf7'), esc_html($last_hook)) : esc_html__('No lead webhook received yet. Auto-pull still brings leads in every 15 minutes.', 'universal-crm-connector-cf7'); ?>
                </p>
            </div>
        </div>

        <script>
        jQuery(function ($) {
            var post = window.uccMetaPost, notice = window.uccMetaNotice;

            $('#uccMetaSettingsForm').on('submit', function (e) {
                e.preventDefault();
                post('ucc_meta_save_settings', $(this).serializeArray(), function (err, d) {
                    notice(err || d.message, !!err);
                    if (!err) setTimeout(function () { location.reload(); }, 800);
                });
            });

            $('#ucmCheckToken').on('click', function () {
                var $btn = $(this).prop('disabled', true).text('Checking…');
                post('ucc_meta_check_token', { page_token: $('#uccMetaSettingsForm [name=page_token]').val() }, function (err, d) {
                    $btn.prop('disabled', false).text('Check token');
                    notice(err || d.message, !!err);
                    if (!err && d.page_id && !$('#uccMetaSettingsForm [name=page_id]').val()) {
                        $('#uccMetaSettingsForm [name=page_id]').val(d.page_id);
                    }
                });
            });

            $('#ucmSubscribe').on('click', function () {
                var $btn = $(this).prop('disabled', true);
                post('ucc_meta_subscribe_page', {
                    page_id: $('#uccMetaSettingsForm [name=page_id]').val(),
                    page_token: $('#uccMetaSettingsForm [name=page_token]').val()
                }, function (err, d) {
                    $btn.prop('disabled', false);
                    notice(err || d.message, !!err);
                });
            });

            $('#uccMetaRegenToken').on('click', function () {
                if (!window.confirm('Make a new verify token? You must paste it into the Meta app webhook settings again.')) return;
                post('ucc_meta_regenerate_token', {}, function (err, d) {
                    if (err) return notice(err, true);
                    $('#uccMetaVerifyToken').val(d.token);
                    $('#uccMetaCopyToken').data('copy', d.token);
                    notice(d.message, false);
                });
            });
        });
        </script>
        <?php
    }

    private function render_guide()
    {
        $webhook = self::webhook_url();
        ?>
        <div class="ucc-box ucm-guide">
            <div class="ucc-box-head">
                <h2><?php esc_html_e('How to connect a Meta lead campaign to Odoo', 'universal-crm-connector-cf7'); ?></h2>
                <span class="ucm-pill beta"><i></i>BETA</span>
            </div>

            <div class="ucm-callout info">
                <strong>Short version:</strong> one person sets up the Meta app and token once (steps 1–4, about 20 minutes). After that, anyone on the team can connect a new campaign in 1 minute (step 5).
            </div>

            <div class="ucm-step"><div class="ucm-step-n">1</div><div>
                <h4>Check you have the right access</h4>
                <ul>
                    <li>You are an <strong>admin</strong> of the Meta Business portfolio that owns the “My Merchant Navy” Page and ad account.</li>
                    <li>You can log in to this WordPress site as an administrator.</li>
                    <li>An Odoo connection exists under <em>CRM Connections</em> (it already does for the website forms).</li>
                </ul>
            </div></div>

            <div class="ucm-step"><div class="ucm-step-n">2</div><div>
                <h4>Create (or reuse) a Meta app</h4>
                <ol>
                    <li>Go to <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> → <strong>Create app</strong> → use case <strong>“Other”</strong> → type <strong>Business</strong> → pick the My Merchant Navy business portfolio.</li>
                    <li>In the app, open <strong>App settings → Basic</strong>. Copy the <strong>App Secret</strong> (click Show). Add a Privacy Policy URL (e.g. https://mymerchantnavy.com/privacy-policy) and save.</li>
                    <li>Switch the app to <strong>Live</strong> mode (top bar). Leads from your own Page work without App Review because you are an admin of both.</li>
                </ol>
            </div></div>

            <div class="ucm-step"><div class="ucm-step-n">3</div><div>
                <h4>Make a token that never expires (System User)</h4>
                <ol>
                    <li>Open <a href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business settings → Users → System users</a> → <strong>Add</strong> → name it “Odoo leads” → role <strong>Admin</strong>.</li>
                    <li>Click <strong>Assign assets</strong> → <em>Pages</em> → My Merchant Navy → turn on <strong>Full control</strong>. (Optional: also assign the ad account with “View performance” so campaign names come through.)</li>
                    <li>Click <strong>Generate new token</strong> → pick your app → expiry <strong>Never</strong> → tick <code>leads_retrieval</code>, <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>pages_manage_metadata</code>, <code>pages_manage_ads</code> (and <code>ads_read</code> for campaign names) → Generate → copy it.</li>
                    <li>That token is a user token for the System User. To turn it into a Page token, open <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Graph API Explorer</a>, paste it in “Access Token”, run <code>me/accounts</code>, and copy the <code>access_token</code> shown next to My Merchant Navy. That Page token also never expires.</li>
                </ol>
                <div class="ucm-callout">Never share this token on WhatsApp or email. Paste it only into this plugin — it is stored encrypted.</div>
            </div></div>

            <div class="ucm-step"><div class="ucm-step-n">4</div><div>
                <h4>Allow the app to read leads, then save in WordPress</h4>
                <ol>
                    <li>In Meta Business Suite: <strong>Settings → Integrations → Leads access</strong> → select the Page → <strong>CRMs</strong> tab → <strong>Assign CRM</strong> → choose your app. (If the list is empty, nothing is restricted and you can skip this.)</li>
                    <li>Here in WordPress: <strong>Meta Leads → Meta app &amp; Odoo settings</strong>. Paste the Page token, click <strong>Check token</strong> (it should say “Never expires”), paste the App Secret, and <strong>Save</strong>.</li>
                    <li>Optional, for instant delivery: in the Meta app open <strong>Webhooks</strong> → choose <strong>Page</strong> → <strong>Subscribe to this object</strong> → Callback URL <code><?php echo esc_html($webhook); ?></code> and the Verify token from the settings screen → <strong>Verify and save</strong> → subscribe to the <code>leadgen</code> field. Then click <strong>Subscribe this Page to instant webhooks</strong> in the plugin.</li>
                </ol>
                <p>Without the webhook, leads still arrive through the 15-minute auto-pull.</p>
            </div></div>

            <div class="ucm-step"><div class="ucm-step-n">5</div><div>
                <h4>Connect a campaign (repeat for every new campaign)</h4>
                <ol>
                    <li><strong>Meta Leads → Campaigns → Connect a campaign</strong>.</li>
                    <li>Click <strong>Load forms</strong> and tick the instant form the ad uses (e.g. the IMUCET form). The Page ID fills itself in.</li>
                    <li>Type the <strong>Course</strong> (e.g. “IMU-CET 2026”) and, if you like, a source label such as “Meta - IMUCET”.</li>
                    <li>Click <strong>Load Odoo salespeople</strong> and tick who should get these leads. Several ticked = leads are shared one by one.</li>
                    <li>Keep <strong>Auto-pull</strong> on and <strong>Save</strong>. Click <strong>Pull now</strong> to test.</li>
                    <li>To bring in leads that came before you connected, click <strong>Import past leads…</strong> and enter the number of days (Meta keeps leads for 90 days). Leads already in Odoo with the same phone or email are updated, not duplicated.</li>
                </ol>
            </div></div>

            <div class="ucm-step"><div class="ucm-step-n">6</div><div>
                <h4>Test, then go live</h4>
                <ol>
                    <li>Click <strong>Send a test lead to Odoo</strong> — a lead called “Meta Test Lead — delete me” should appear in the Odoo pipeline. Delete it after checking.</li>
                    <li>Optional real test: open the <a href="https://developers.facebook.com/tools/lead-ads-testing" target="_blank" rel="noopener">Lead Ads Testing Tool</a>, choose the Page and form, and submit a test lead. It should show up under <strong>Leads</strong> within seconds (webhook) or 15 minutes (auto-pull).</li>
                    <li>Click <strong>Turn sync on</strong>. Leads go to Odoo, tagged “(BETA)” in the source. Leads that arrived while sync was off show as “Waiting”; use <strong>Send waiting leads to Odoo</strong>.</li>
                    <li>When the team is happy, click <strong>Go live</strong> to remove the BETA tag.</li>
                </ol>
            </div></div>

            <h3>What lands in Odoo</h3>
            <ul>
                <li>Name, phone, WhatsApp, email and city in their own fields; the course in <em>Course</em>; the campaign/form in <em>Form source</em>.</li>
                <li>Status “Assigned Leads”, assigned to the salesperson(s) you picked.</li>
                <li>Every answer to every form question, plus campaign, ad set, ad and Facebook/Instagram, in the lead’s notes.</li>
                <li>If the same person already exists in Odoo (same phone or email), that lead is updated and the new enquiry is added to its history, so salespeople don’t call twice.</li>
            </ul>

            <h3>When something goes wrong</h3>
            <ul>
                <li><strong>“Error validating access token” / “Session has expired”</strong> — the token expired. Make a System User token (step 3).</li>
                <li><strong>“does not have permission” / “Leads Access”</strong> — do step 4.1, or the token is not for the Page that owns the form.</li>
                <li><strong>Leads show “Waiting — sync off”</strong> — click <em>Turn sync on</em>, then <em>Send waiting leads to Odoo</em>.</li>
                <li><strong>Leads show “Failed”</strong> — read the red message under the lead, fix it, then click <em>Send to Odoo</em> on that row.</li>
                <li><strong>Webhook never verifies</strong> — the verify token in Meta must match exactly; security plugins must allow <code>/wp-json/ucc/v1/meta-leads</code>.</li>
                <li><strong>Auto-pull doesn’t run</strong> — WordPress cron runs on site visits. On a quiet site, add a real cron job hitting <code><?php echo esc_html(site_url('wp-cron.php')); ?></code> every 5 minutes (Hostinger → Advanced → Cron Jobs).</li>
            </ul>
        </div>
        <?php
    }
}
