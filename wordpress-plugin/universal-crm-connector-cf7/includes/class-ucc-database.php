<?php
/**
 * Database management and table migrations for Universal CRM Connector.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Database
{
    public static function create_tables()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // 1. CRM Connections table
        $table_connections = $wpdb->prefix . 'ucc_crm_connections';
        $sql_connections = "CREATE TABLE $table_connections (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            crm_type varchar(50) NOT NULL DEFAULT 'generic_webhook',
            endpoint_url text NOT NULL,
            http_method varchar(10) NOT NULL DEFAULT 'POST',
            content_type varchar(50) NOT NULL DEFAULT 'application/json',
            auth_type varchar(30) NOT NULL DEFAULT 'none',
            auth_credentials text,
            custom_headers text,
            query_params text,
            timeout int(11) NOT NULL DEFAULT 10,
            retry_enabled tinyint(1) NOT NULL DEFAULT 1,
            max_retries int(11) NOT NULL DEFAULT 3,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        dbDelta($sql_connections);

        // 2. CF7 Form Mappings table
        $table_mappings = $wpdb->prefix . 'ucc_form_mappings';
        $sql_mappings = "CREATE TABLE $table_mappings (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            cf7_form_id bigint(20) unsigned NOT NULL,
            connection_id bigint(20) unsigned NOT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            source_label varchar(100) NOT NULL DEFAULT '',
            field_mappings longtext,
            static_fields text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY cf7_form_id (cf7_form_id),
            KEY connection_id (connection_id)
        ) $charset_collate;";
        dbDelta($sql_mappings);

        // 3. CRM Delivery Logs table
        $table_logs = $wpdb->prefix . 'ucc_crm_logs';
        $sql_logs = "CREATE TABLE $table_logs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            submission_id varchar(64) NOT NULL,
            cf7_form_id bigint(20) unsigned NOT NULL,
            cf7_form_title varchar(255) NOT NULL,
            connection_name varchar(100) NOT NULL,
            source_label varchar(100) NOT NULL,
            endpoint_url text NOT NULL,
            http_method varchar(10) NOT NULL,
            http_code int(11) DEFAULT 0,
            status varchar(20) NOT NULL,
            execution_time_ms int(11) DEFAULT 0,
            request_payload longtext,
            response_body longtext,
            error_message text,
            retry_count int(11) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY cf7_form_id (cf7_form_id),
            KEY created_at (created_at)
        ) $charset_collate;";
        dbDelta($sql_logs);

        // Run default seed if this is first installation
        self::seed_defaults();
        self::sync_live_odoo_and_forms();
        self::create_hub_tables();
    }

    /**
     * Create Unified Hub tables (Student Funnels + Secure OTP Challenges) and seed default options safely.
     */
    public static function create_hub_tables()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table_funnels = $wpdb->prefix . 'ucc_student_funnels';
        $sql_funnels = "CREATE TABLE $table_funnels (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            phone varchar(15) NOT NULL,
            name varchar(150) NOT NULL DEFAULT '',
            city varchar(150) NOT NULL DEFAULT '',
            age smallint(5) unsigned DEFAULT NULL,
            email varchar(191) NOT NULL DEFAULT '',
            page_id bigint(20) unsigned NOT NULL DEFAULT 0,
            page_slug varchar(150) NOT NULL DEFAULT '',
            page_title varchar(255) NOT NULL DEFAULT '',
            course_slug varchar(150) NOT NULL DEFAULT 'general',
            course_title varchar(255) NOT NULL DEFAULT '',
            product_id varchar(150) NOT NULL DEFAULT '',
            payment_url text,
            rzp_order_id varchar(150) NOT NULL DEFAULT '',
            rzp_payment_id varchar(150) NOT NULL DEFAULT '',
            amount decimal(10,2) NOT NULL DEFAULT 0.00,
            stage varchar(40) NOT NULL DEFAULT 'otp_verified',
            left_at_payment tinyint(1) NOT NULL DEFAULT 0,
            left_at datetime DEFAULT NULL,
            paid_at datetime DEFAULT NULL,
            lms_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            lms_funnel_id bigint(20) unsigned NOT NULL DEFAULT 0,
            wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            reminder_count int(11) NOT NULL DEFAULT 0,
            last_reminded_at datetime DEFAULT NULL,
            last_reminder_channel varchar(30) NOT NULL DEFAULT '',
            ip_hash varchar(64) NOT NULL DEFAULT '',
            meta longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY phone_course (phone, course_slug),
            KEY left_at_payment (left_at_payment),
            KEY stage (stage),
            KEY updated_at (updated_at)
        ) $charset_collate;";
        dbDelta($sql_funnels);

        $table_challenges = $wpdb->prefix . 'ucc_otp_challenges';
        $sql_challenges = "CREATE TABLE $table_challenges (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            challenge_id varchar(64) NOT NULL,
            phone varchar(15) NOT NULL,
            otp_hash varchar(255) NOT NULL DEFAULT '',
            proof_token_hash varchar(128) NOT NULL DEFAULT '',
            attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            expires_at datetime NOT NULL,
            verified_at datetime DEFAULT NULL,
            ip_hash varchar(64) NOT NULL DEFAULT '',
            ua_hash varchar(64) NOT NULL DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY challenge_id (challenge_id),
            KEY phone (phone),
            KEY expires_at (expires_at)
        ) $charset_collate;";
        dbDelta($sql_challenges);

        // 3. Meta Lead Ads capture table (Beta module)
        $table_meta_leads = $wpdb->prefix . 'ucc_meta_leads';
        $sql_meta_leads = "CREATE TABLE $table_meta_leads (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            leadgen_id varchar(64) NOT NULL,
            form_id varchar(64) NOT NULL DEFAULT '',
            form_name varchar(191) NOT NULL DEFAULT '',
            page_id varchar(64) NOT NULL DEFAULT '',
            ad_id varchar(64) NOT NULL DEFAULT '',
            campaign_id varchar(64) NOT NULL DEFAULT '',
            full_name varchar(191) NOT NULL DEFAULT '',
            email varchar(191) NOT NULL DEFAULT '',
            phone varchar(32) NOT NULL DEFAULT '',
            city varchar(191) NOT NULL DEFAULT '',
            status varchar(30) NOT NULL DEFAULT 'received',
            mode varchar(10) NOT NULL DEFAULT 'beta',
            odoo_lead_id bigint(20) unsigned DEFAULT NULL,
            odoo_url text,
            raw_payload longtext,
            response_body longtext,
            error_message text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY leadgen_id (leadgen_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        dbDelta($sql_meta_leads);

        self::seed_hub_defaults();
        self::seed_meta_defaults();
        update_option('ucc_hub_db_version', defined('UCC_DB_VERSION') ? UCC_DB_VERSION : '2.1.0');
    }

    /**
     * Seed Meta Lead Ads (Beta) options without overwriting existing configuration.
     */
    public static function seed_meta_defaults()
    {
        add_option('ucc_meta_leads_enabled', 'no');
        add_option('ucc_meta_leads_mode', 'beta');

        if (get_option('ucc_meta_leads_settings', null) === null) {
            add_option('ucc_meta_leads_settings', [
                'graph_version'  => 'v21.0',
                'verify_token'   => wp_generate_password(32, false, false),
                'app_secret_enc' => '',
                'page_token_enc' => '',
                'page_id'        => '',
                'source_label'   => 'Meta Lead Ads',
                'connection_id'  => 0,
            ]);
        }
    }

    /**
     * Seed Draft/Beta preview defaults, gp-rating + dns-imucet page rules, and reminder templates without overwriting existing configs.
     */
    public static function seed_hub_defaults()
    {
        add_option('ucc_hub_mode', 'draft'); // SAFE BY DEFAULT: stays in Draft/Beta until admin clicks Go Live
        add_option('ucc_hub_admin_auto_preview', 'yes');
        if (! get_option('ucc_beta_preview_token')) {
            add_option('ucc_beta_preview_token', wp_generate_password(24, false, false));
        }
        add_option('ucc_global_forms_otp_enabled', 'yes');
        add_option('ucc_otp_auto_advance_ms', 2000);
        add_option('ucc_otp_beta_helper', 'yes');
        add_option('ucc_hub_rate_limit_phone_15m', 5);
        add_option('ucc_hub_rate_limit_ip_15m', 12);

        if (get_option('ucc_page_pass_rules', null) === null) {
            $rules = [
                'rule_gp_rating' => [
                    'id'                   => 'rule_gp_rating',
                    'enabled'              => 'yes',
                    'page_id'              => 9741,
                    'page_slug'            => 'gp-rating',
                    'page_title'           => 'G.P Rating',
                    'course_slug'          => 'gp-rating-pass',
                    'course_title'         => 'GP Rating Foundation Pass',
                    'product_id'           => 'gp-rating-pass',
                    'price'                => 2999,
                    'trigger_selector'     => '[data-mnd-open], .mmn-start-prep',
                    'trigger_text'         => 'Start your preparation',
                    'match_all_triggers'   => 'no',
                    'payment_mode'         => 'both',
                    'external_payment_url' => '',
                    'require_email'        => 'yes',
                ],
                'rule_dns_imucet' => [
                    'id'                   => 'rule_dns_imucet',
                    'enabled'              => 'yes',
                    'page_id'              => 9881,
                    'page_slug'            => 'dns-imucet',
                    'page_title'           => 'DNS IMUCET',
                    'course_slug'          => 'dns-imucet-pass',
                    'course_title'         => 'DNS & IMU-CET Preparation Pass',
                    'product_id'           => 'dns-bsc-pass',
                    'price'                => 5499,
                    'trigger_selector'     => '[data-mnd-open], .mmn-start-prep',
                    'trigger_text'         => 'Start your preparation',
                    'match_all_triggers'   => 'no',
                    'payment_mode'         => 'both',
                    'external_payment_url' => '',
                    'require_email'        => 'yes',
                ],
            ];
            add_option('ucc_page_pass_rules', $rules);
        }

        if (get_option('ucc_reminder_settings', null) === null) {
            add_option('ucc_reminder_settings', [
                'auto_enabled'  => 'no',
                'delay_minutes' => 30,
                'channel'       => 'both',
                'max_reminders' => 2,
                'email_subject' => 'You are one step away from your {course_title}!',
                'email_body'    => "<p>Hi {name},</p>\n<p>You verified your mobile number and filled your details for <strong>{course_title}</strong> (&#8377;{price}). You are just <strong>one step away</strong> from activating your pass.</p>\n<p>Your details are already saved in our system &mdash; click below to jump straight back to payment without re-entering anything:</p>",
                'sms_template'  => 'Hi {name}, you are 1 step away from unlocking {course_title} (Rs.{price}) on My Merchant Navy. Complete payment here: {resume_url}',
            ]);
        }
    }

    /**
     * Synchronize live Odoo JSON-RPC API connection and real site Contact Form 7 forms (8612, 8795).
     */
    public static function sync_live_odoo_and_forms()
    {
        global $wpdb;
        $table_connections = $wpdb->prefix . 'ucc_crm_connections';
        $table_mappings    = $wpdb->prefix . 'ucc_form_mappings';

        $real_odoo_url = 'https://mmnin.odoo.com/jsonrpc';
        $odoo_creds_json = wp_json_encode([
            'database' => 'mmnin',
            'username' => 'support.mymerchantnavy@gmail.com',
            'api_key'  => 'aac08ac4a2b071a7fd2613b2d3cd08909eb07f5e_oak',
        ]);
        $encrypted_creds = self::encrypt_secret($odoo_creds_json);

        // 1. Update existing Odoo connection or insert direct JSON-RPC connection
        $existing_conn = $wpdb->get_row("SELECT * FROM $table_connections WHERE endpoint_url LIKE '%odoo.com%' OR endpoint_url LIKE '%myodoo.example.com%' OR crm_type = 'odoo' ORDER BY id ASC LIMIT 1");
        if ($existing_conn) {
            // Keep user's custom database and credentials if they have set them!
            $update_data = [
                'name'             => $existing_conn->name ?: 'MMN Odoo Enterprise CRM (Direct API)',
                'crm_type'         => 'odoo',
                'http_method'      => 'POST',
                'content_type'     => 'application/json',
                'auth_type'        => 'odoo_api',
                'timeout'          => 15,
                'retry_enabled'    => 1,
                'max_retries'      => 3,
            ];
            // Only populate defaults if currently empty or using dummy example
            if (empty($existing_conn->endpoint_url) || strpos($existing_conn->endpoint_url, 'myodoo.example.com') !== false) {
                $update_data['endpoint_url'] = $real_odoo_url;
            }
            if (empty($existing_conn->auth_credentials)) {
                $update_data['auth_credentials'] = $encrypted_creds;
            }
            $wpdb->update($table_connections, $update_data, ['id' => $existing_conn->id]);
            $conn_id = $existing_conn->id;
        } else {
            $wpdb->insert($table_connections, [
                'name'             => 'MMN Odoo Enterprise CRM (Direct API)',
                'crm_type'         => 'odoo',
                'endpoint_url'     => $real_odoo_url,
                'http_method'      => 'POST',
                'content_type'     => 'application/json',
                'auth_type'        => 'odoo_api',
                'auth_credentials' => $encrypted_creds,
                'timeout'          => 15,
                'retry_enabled'    => 1,
                'max_retries'      => 3,
                'created_at'       => current_time('mysql'),
            ]);
            $conn_id = $wpdb->insert_id;
        }

        // 2. Mappings for Form A (8612: "Data Needed")
        $mappings_a = [
            ['cf7_field' => 'full-name',   'crm_key' => 'name',         'transform' => 'trim',            'default_value' => 'Candidate'],
            ['cf7_field' => 'email',       'crm_key' => 'email_from',   'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'city',        'crm_key' => 'city',         'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'whatsapp',    'crm_key' => 'phone',        'transform' => 'clean_phone_10',  'default_value' => ''],
            ['cf7_field' => 'form-source', 'crm_key' => 'source',       'transform' => 'trim',            'default_value' => 'Data Needed'],
        ];
        $static_a = [
            ['key' => 'source', 'value' => 'Data Needed'],
            ['key' => '_model', 'value' => 'crm.lead'],
        ];

        // 3. Mappings for Form B (8795: "Sales Funnel")
        $mappings_b = [
            ['cf7_field' => 'full-name',        'crm_key' => 'name',              'transform' => 'trim',            'default_value' => 'Candidate'],
            ['cf7_field' => 'email',            'crm_key' => 'email_from',        'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'whatsapp',         'crm_key' => 'phone',             'transform' => 'clean_phone_10',  'default_value' => ''],
            ['cf7_field' => 'city',             'crm_key' => 'city',              'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'created-date',     'crm_key' => 'created_date',      'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'lead-status',      'crm_key' => 'lead_status',       'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'date',             'crm_key' => 'date',              'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'form-source',      'crm_key' => 'source',            'transform' => 'trim',            'default_value' => 'Sales Funnel / Eligibility Checker'],
            ['cf7_field' => 'qualfied',         'crm_key' => 'qualfied',          'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'wp-group-created', 'crm_key' => 'wp_group_created',  'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'meeting-status',   'crm_key' => 'meeting_status',    'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'payment-link',     'crm_key' => 'payment_link',      'transform' => 'trim',            'default_value' => ''],
        ];
        $static_b = [
            ['key' => 'source', 'value' => 'Sales Funnel / Eligibility Checker'],
            ['key' => '_model', 'value' => 'crm.lead'],
        ];

        // Ensure Form 8612 is mapped and enabled
        $exists_8612 = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_mappings WHERE cf7_form_id = %d", 8612));
        if ($exists_8612) {
            $wpdb->update($table_mappings, [
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Data Needed',
                'field_mappings' => wp_json_encode($mappings_a),
                'static_fields'  => wp_json_encode($static_a),
            ], ['id' => $exists_8612]);
        } else {
            $wpdb->insert($table_mappings, [
                'cf7_form_id'    => 8612,
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Data Needed',
                'field_mappings' => wp_json_encode($mappings_a),
                'static_fields'  => wp_json_encode($static_a),
                'created_at'     => current_time('mysql'),
            ]);
        }

        // Ensure Form 8795 is mapped and enabled
        $exists_8795 = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_mappings WHERE cf7_form_id = %d", 8795));
        if ($exists_8795) {
            $wpdb->update($table_mappings, [
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Sales Funnel / Eligibility Checker',
                'field_mappings' => wp_json_encode($mappings_b),
                'static_fields'  => wp_json_encode($static_b),
            ], ['id' => $exists_8795]);
        } else {
            $wpdb->insert($table_mappings, [
                'cf7_form_id'    => 8795,
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Sales Funnel / Eligibility Checker',
                'field_mappings' => wp_json_encode($mappings_b),
                'static_fields'  => wp_json_encode($static_b),
                'created_at'     => current_time('mysql'),
            ]);
        }

        // 4. Mappings for Form C (9947: "Data Needed (Age)")
        $mappings_c = [
            ['cf7_field' => 'full-name',   'crm_key' => 'name',         'transform' => 'trim',            'default_value' => 'Candidate'],
            ['cf7_field' => 'user-age',    'crm_key' => 'age',          'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'whatsapp',    'crm_key' => 'phone',        'transform' => 'clean_phone_10',  'default_value' => ''],
            ['cf7_field' => 'city',        'crm_key' => 'city',         'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'form-source', 'crm_key' => 'source',       'transform' => 'trim',            'default_value' => 'Course Lead (Age Form)'],
        ];
        $static_c = [
            ['key' => 'source', 'value' => 'Course Lead (Age Form)'],
            ['key' => '_model', 'value' => 'crm.lead'],
        ];

        // Ensure Form 9947 is mapped and enabled
        $exists_9947 = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_mappings WHERE cf7_form_id = %d", 9947));
        if ($exists_9947) {
            $wpdb->update($table_mappings, [
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Course Lead (Age Form)',
                'field_mappings' => wp_json_encode($mappings_c),
                'static_fields'  => wp_json_encode($static_c),
            ], ['id' => $exists_9947]);
        } else {
            $wpdb->insert($table_mappings, [
                'cf7_form_id'    => 9947,
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Course Lead (Age Form)',
                'field_mappings' => wp_json_encode($mappings_c),
                'static_fields'  => wp_json_encode($static_c),
                'created_at'     => current_time('mysql'),
            ]);
        }
    }

    /**
     * Seed initial demo connections and presets for Form A ("Data Needed") and Form B ("Sales Funnel")
     */
    public static function seed_defaults()
    {
        global $wpdb;
        $table_connections = $wpdb->prefix . 'ucc_crm_connections';
        $table_mappings    = $wpdb->prefix . 'ucc_form_mappings';

        // Check if connections already exist
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_connections");
        if ($count > 0) {
            return;
        }

        // 1. Create default Odoo CRM connection placeholder
        $wpdb->insert($table_connections, [
            'name'             => 'Odoo CRM Webhook',
            'crm_type'         => 'odoo',
            'endpoint_url'     => 'https://myodoo.example.com/website/lead-webhook',
            'http_method'      => 'POST',
            'content_type'     => 'application/json',
            'auth_type'        => 'none',
            'auth_credentials' => '',
            'custom_headers'   => '[]',
            'query_params'     => '[]',
            'timeout'          => 12,
            'retry_enabled'    => 1,
            'max_retries'      => 3,
            'created_at'       => current_time('mysql'),
        ]);
        $conn_id = $wpdb->insert_id;

        // Try to find CF7 forms to pre-link
        $cf7_forms = get_posts([
            'post_type'      => 'wpcf7_contact_form',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ]);

        $form_a_id = 0;
        $form_b_id = 0;

        foreach ($cf7_forms as $f) {
            $title = strtolower($f->post_title);
            if (strpos($title, 'data') !== false || strpos($title, 'needed') !== false) {
                $form_a_id = $f->ID;
            } elseif (strpos($title, 'funnel') !== false || strpos($title, 'eligibility') !== false) {
                $form_b_id = $f->ID;
            }
        }

        // Form A mappings ("Data Needed")
        $mappings_a = [
            ['cf7_field' => 'full-name',   'crm_key' => 'name',         'transform' => 'trim',            'default_value' => 'Candidate'],
            ['cf7_field' => 'email',       'crm_key' => 'email_from',   'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'city',        'crm_key' => 'city',         'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'whatsapp',    'crm_key' => 'phone',        'transform' => 'clean_phone_10',  'default_value' => ''],
            ['cf7_field' => 'form-source', 'crm_key' => 'source',       'transform' => 'trim',            'default_value' => 'Data Needed'],
        ];

        // Form B mappings ("Sales Funnel / Eligibility Checker")
        $mappings_b = [
            ['cf7_field' => 'full-name',        'crm_key' => 'name',              'transform' => 'trim',            'default_value' => 'Candidate'],
            ['cf7_field' => 'email',            'crm_key' => 'email_from',        'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'whatsapp',         'crm_key' => 'phone',             'transform' => 'clean_phone_10',  'default_value' => ''],
            ['cf7_field' => 'city',             'crm_key' => 'city',              'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'created-date',     'crm_key' => 'created_date',      'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'lead-status',      'crm_key' => 'lead_status',       'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'date',             'crm_key' => 'date',              'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'form-source',      'crm_key' => 'source',            'transform' => 'trim',            'default_value' => 'Sales Funnel / Eligibility Checker'],
            ['cf7_field' => 'qualfied',         'crm_key' => 'qualfied',          'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'wp-group-created', 'crm_key' => 'wp_group_created',  'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'meeting-status',   'crm_key' => 'meeting_status',    'transform' => 'trim',            'default_value' => ''],
            ['cf7_field' => 'payment-link',     'crm_key' => 'payment_link',      'transform' => 'trim',            'default_value' => ''],
        ];

        $static_a = [
            ['key' => 'source', 'value' => 'Data Needed'],
            ['key' => '_model', 'value' => 'crm.lead'],
        ];
        $static_b = [
            ['key' => 'source', 'value' => 'Sales Funnel / Eligibility Checker'],
            ['key' => '_model', 'value' => 'crm.lead'],
        ];

        if ($form_a_id) {
            $wpdb->insert($table_mappings, [
                'cf7_form_id'    => $form_a_id,
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Data Needed',
                'field_mappings' => wp_json_encode($mappings_a),
                'static_fields'  => wp_json_encode($static_a),
                'created_at'     => current_time('mysql'),
            ]);
        }

        if ($form_b_id) {
            $wpdb->insert($table_mappings, [
                'cf7_form_id'    => $form_b_id,
                'connection_id'  => $conn_id,
                'enabled'        => 1,
                'source_label'   => 'Sales Funnel / Eligibility Checker',
                'field_mappings' => wp_json_encode($mappings_b),
                'static_fields'  => wp_json_encode($static_b),
                'created_at'     => current_time('mysql'),
            ]);
        }
    }

    // ------------------------------------------------------------------------- CRUD: Connections

    public static function get_connections()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_crm_connections';
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id ASC");
    }

    public static function get_connection($id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_crm_connections';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", (int) $id));
    }

    public static function save_connection(array $data)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_crm_connections';

        $id = ! empty($data['id']) ? (int) $data['id'] : 0;
        $fields = [
            'name'             => sanitize_text_field($data['name'] ?? 'CRM Connection'),
            'crm_type'         => sanitize_text_field($data['crm_type'] ?? 'generic_webhook'),
            'endpoint_url'     => esc_url_raw(trim($data['endpoint_url'] ?? '')),
            'http_method'      => strtoupper(sanitize_text_field($data['http_method'] ?? 'POST')),
            'content_type'     => sanitize_text_field($data['content_type'] ?? 'application/json'),
            'auth_type'        => sanitize_text_field($data['auth_type'] ?? 'none'),
            'auth_credentials' => ! empty($data['auth_credentials']) ? self::encrypt_secret($data['auth_credentials']) : '',
            'custom_headers'   => is_string($data['custom_headers'] ?? '') ? $data['custom_headers'] : wp_json_encode($data['custom_headers'] ?? []),
            'query_params'     => is_string($data['query_params'] ?? '') ? $data['query_params'] : wp_json_encode($data['query_params'] ?? []),
            'timeout'          => max(3, min(60, (int) ($data['timeout'] ?? 10))),
            'retry_enabled'    => ! empty($data['retry_enabled']) ? 1 : 0,
            'max_retries'      => max(1, min(5, (int) ($data['max_retries'] ?? 3))),
        ];

        // Keep existing secret if input is left blank (when editing)
        if ($id > 0 && empty($data['auth_credentials'])) {
            $existing = self::get_connection($id);
            if ($existing) {
                $fields['auth_credentials'] = $existing->auth_credentials;
            }
        }

        if ($id > 0) {
            $wpdb->update($table, $fields, ['id' => $id]);
            return $id;
        }

        $fields['created_at'] = current_time('mysql');
        $wpdb->insert($table, $fields);
        return $wpdb->insert_id;
    }

    public static function delete_connection($id)
    {
        global $wpdb;
        $table_conn = $wpdb->prefix . 'ucc_crm_connections';
        $table_map  = $wpdb->prefix . 'ucc_form_mappings';
        $wpdb->delete($table_conn, ['id' => (int) $id]);
        $wpdb->delete($table_map, ['connection_id' => (int) $id]);
    }

    // ------------------------------------------------------------------------- CRUD: Form Mappings

    public static function get_form_mappings($cf7_form_id = 0)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_form_mappings';
        if ($cf7_form_id > 0) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE cf7_form_id = %d", (int) $cf7_form_id));
        }
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id ASC");
    }

    public static function get_mapping_by_id($id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_form_mappings';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", (int) $id));
    }

    public static function get_mapping_for_form($cf7_form_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_form_mappings';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE cf7_form_id = %d AND enabled = 1 LIMIT 1", (int) $cf7_form_id));
    }

    public static function save_form_mapping(array $data)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_form_mappings';

        $id = ! empty($data['id']) ? (int) $data['id'] : 0;
        $fields = [
            'cf7_form_id'    => (int) ($data['cf7_form_id'] ?? 0),
            'connection_id'  => (int) ($data['connection_id'] ?? 0),
            'enabled'        => ! empty($data['enabled']) ? 1 : 0,
            'source_label'   => sanitize_text_field($data['source_label'] ?? ''),
            'field_mappings' => is_string($data['field_mappings'] ?? '') ? $data['field_mappings'] : wp_json_encode($data['field_mappings'] ?? []),
            'static_fields'  => is_string($data['static_fields'] ?? '') ? $data['static_fields'] : wp_json_encode($data['static_fields'] ?? []),
        ];

        if ($id > 0) {
            $wpdb->update($table, $fields, ['id' => $id]);
            return $id;
        }

        $fields['created_at'] = current_time('mysql');
        $wpdb->insert($table, $fields);
        return $wpdb->insert_id;
    }

    public static function delete_form_mapping($id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ucc_form_mappings';
        return $wpdb->delete($table, ['id' => (int) $id]);
    }

    // ------------------------------------------------------------------------- Helpers: Security & Encryption

    public static function encrypt_secret($plain)
    {
        if (empty($plain)) {
            return '';
        }
        $key = substr(hash('sha256', wp_salt('auth')), 0, 32);
        $iv  = openssl_random_pseudo_bytes(16);
        $enc = openssl_encrypt((string) $plain, 'aes-256-cbc', $key, 0, $iv);
        return base64_encode($iv . '::' . $enc);
    }

    public static function decrypt_secret($encrypted)
    {
        if (empty($encrypted)) {
            return '';
        }
        $decoded = base64_decode((string) $encrypted);
        if (! str_contains($decoded, '::')) {
            return $encrypted; // Fallback if plain
        }
        [$iv, $ciphertext] = explode('::', $decoded, 2);
        $key = substr(hash('sha256', wp_salt('auth')), 0, 32);
        return openssl_decrypt($ciphertext, 'aes-256-cbc', $key, 0, $iv);
    }

    /**
     * Get decrypted credentials as structured array.
     */
    public static function get_decrypted_credentials($connection)
    {
        if (empty($connection) || empty($connection->auth_credentials)) {
            return [];
        }
        $raw = self::decrypt_secret($connection->auth_credentials);
        if (empty($raw)) {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        return ['token' => $raw, 'password' => $raw, 'api_key' => $raw];
    }
}

