<?php
/**
 * Admin Controller for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Admin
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
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // AJAX Handlers
        add_action('wp_ajax_mmn_bap_sync_sheet', [$this, 'ajax_sync_sheet']);
        add_action('wp_ajax_mmn_bap_quick_connect_sheet', [$this, 'ajax_quick_connect_sheet']);
        add_action('wp_ajax_mmn_bap_publish_single', [$this, 'ajax_publish_single']);
        add_action('wp_ajax_mmn_bap_publish_batch', [$this, 'ajax_publish_batch']);
        add_action('wp_ajax_mmn_bap_get_item', [$this, 'ajax_get_item']);
        add_action('wp_ajax_mmn_bap_save_item', [$this, 'ajax_save_item']);
        add_action('wp_ajax_mmn_bap_upload_zip', [$this, 'ajax_upload_zip']);
        add_action('wp_ajax_mmn_bap_save_settings', [$this, 'ajax_save_settings']);
        add_action('wp_ajax_mmn_bap_regenerate_image', [$this, 'ajax_regenerate_image']);
        add_action('wp_ajax_mmn_bap_bulk_action', [$this, 'ajax_bulk_action']);
        add_action('wp_ajax_mmn_bap_sync_layout', [$this, 'ajax_sync_layout']);
        add_action('wp_ajax_mmn_bap_upgrade_realistic_images', [$this, 'ajax_upgrade_realistic_images']);
        add_action('wp_ajax_mmn_bap_search_stock_photos', [$this, 'ajax_search_stock_photos']);
        add_action('wp_ajax_mmn_bap_proxy_image', [$this, 'ajax_proxy_image']);
        add_action('wp_ajax_mmn_bap_save_studio_image', [$this, 'ajax_save_studio_image']);
        add_action('wp_ajax_mmn_bap_sync_links_to_sheet', [$this, 'ajax_sync_links_to_sheet']);
        add_action('wp_ajax_mmn_bap_test_sheet_webhook', [$this, 'ajax_test_sheet_webhook']);
        add_action('wp_ajax_mmn_bap_export_links_csv', [$this, 'ajax_export_links_csv']);
        add_action('wp_ajax_mmn_bap_bulk_edit_seo_data', [$this, 'ajax_bulk_edit_seo_data']);
        add_action('wp_ajax_mmn_bap_bulk_save_seo', [$this, 'ajax_bulk_save_seo']);
        add_action('wp_ajax_mmn_bap_bulk_regen_seo', [$this, 'ajax_bulk_regen_seo']);
        add_action('wp_ajax_mmn_bap_get_live_links_data', [$this, 'ajax_get_live_links_data']);
        add_action('wp_ajax_mmn_bap_save_sheet_webhook', [$this, 'ajax_save_sheet_webhook']);
        add_action('wp_ajax_mmn_bap_test_unsplash', [$this, 'ajax_test_unsplash']);
        add_action('wp_ajax_mmn_bap_bulk_convert_images', [$this, 'ajax_bulk_convert_images']);
        add_action('wp_ajax_mmn_bap_get_image_stats', [$this, 'ajax_get_image_stats']);

        // Google Docs Live Re-Sync Handlers
        add_action('wp_ajax_mmn_bap_sync_single_doc', [$this, 'ajax_sync_single_doc']);
        add_action('wp_ajax_mmn_bap_bulk_sync_docs', [$this, 'ajax_bulk_sync_docs']);

        // 1-Click URL Converter & Summary Cleaning
        add_action('wp_ajax_mmn_bap_convert_post_url', [$this, 'ajax_convert_post_url']);
        add_action('wp_ajax_mmn_bap_fix_all_summaries', [$this, 'ajax_fix_all_summaries']);

        // AI Blog Search Handlers (public & admin)
        add_action('wp_ajax_mmn_ai_blog_search', [$this, 'ajax_ai_blog_search']);
        add_action('wp_ajax_nopriv_mmn_ai_blog_search', [$this, 'ajax_ai_blog_search']);

        // Database & Content Backup Handlers
        add_action('wp_ajax_mmn_bap_create_backup', [$this, 'ajax_create_backup']);
        add_action('wp_ajax_mmn_bap_list_backups', [$this, 'ajax_list_backups']);
        add_action('wp_ajax_mmn_bap_restore_backup', [$this, 'ajax_restore_backup']);
        add_action('wp_ajax_mmn_bap_delete_backup', [$this, 'ajax_delete_backup']);
        add_action('wp_ajax_mmn_bap_download_backup', [$this, 'ajax_download_backup']);
        add_action('wp_ajax_mmn_bap_upload_backup', [$this, 'ajax_upload_backup']);
    }

    public function register_menu()
    {
        add_menu_page(
            'MMN Blog Auto Publisher',
            'Blog Publisher',
            'manage_options',
            'mmn-blog-publisher',
            [$this, 'render_dashboard'],
            'dashicons-media-document',
            26
        );

        add_submenu_page(
            'mmn-blog-publisher',
            'Articles Queue',
            'Articles Queue',
            'manage_options',
            'mmn-blog-publisher',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'mmn-blog-publisher',
            'User Guide & Instructions',
            '📖 User Guide',
            'manage_options',
            'mmn-blog-publisher-guide',
            [$this, 'render_guide']
        );

        add_submenu_page(
            'mmn-blog-publisher',
            'Publisher Settings',
            'Settings',
            'manage_options',
            'mmn-blog-publisher-settings',
            [$this, 'render_settings']
        );
    }

    public function enqueue_assets($hook)
    {
        if (strpos($hook, 'mmn-blog-publisher') === false) {
            return;
        }

        $js_ver  = MMN_BAP_VERSION . '.' . (file_exists(MMN_BAP_PLUGIN_DIR . 'assets/js/admin.js') ? filemtime(MMN_BAP_PLUGIN_DIR . 'assets/js/admin.js') : time());
        $css_ver = MMN_BAP_VERSION . '.' . (file_exists(MMN_BAP_PLUGIN_DIR . 'assets/css/admin.css') ? filemtime(MMN_BAP_PLUGIN_DIR . 'assets/css/admin.css') : time());

        wp_enqueue_style(
            'mmn-bap-admin-css',
            MMN_BAP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            $css_ver
        );

        wp_enqueue_script(
            'mmn-bap-admin-js',
            MMN_BAP_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            $js_ver,
            true
        );

        wp_localize_script('mmn-bap-admin-js', 'mmnBapData', [
            'ajax_url'              => admin_url('admin-ajax.php'),
            'nonce'                 => wp_create_nonce('mmn_bap_admin_nonce'),
            'export_csv_url'        => wp_nonce_url(admin_url('admin-ajax.php?action=mmn_bap_export_links_csv'), 'mmn_bap_export_nonce'),
            'download_backup_nonce' => wp_create_nonce('mmn_bap_download_nonce'),
        ]);
    }

    public function render_dashboard()
    {
        include MMN_BAP_PLUGIN_DIR . 'templates/admin-dashboard.php';
    }

    public function render_settings()
    {
        include MMN_BAP_PLUGIN_DIR . 'templates/admin-settings.php';
    }

    public function render_guide()
    {
        include MMN_BAP_PLUGIN_DIR . 'templates/admin-guide.php';
    }

    // =========================================================================
    // AJAX ENDPOINTS
    // =========================================================================

    public function ajax_sync_sheet()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $sheet_url = isset($_POST['sheet_url']) ? esc_url_raw($_POST['sheet_url']) : '';
        if (! empty($sheet_url)) {
            update_option('mmn_bap_sheet_url', $sheet_url);
        }

        $res = MMN_BAP_Sheet::sync_from_url($sheet_url);
        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    /**
     * AJAX: Easy 1-Click Connect to ANY Google Sheet
     * Auto-detects Sheet ID & GID, verifies accessibility, syncs queue, and checks two-way Webhook readiness.
     */
    public function ajax_quick_connect_sheet()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $sheet_url = esc_url_raw(trim($_POST['sheet_url'] ?? ''));
        if (empty($sheet_url)) {
            wp_send_json_error('Please enter a Google Sheet URL.');
        }

        $sheet_id = MMN_BAP_Sheet::extract_sheet_id($sheet_url);
        if (empty($sheet_id)) {
            wp_send_json_error('Could not detect a valid Google Sheet ID in the URL. Please provide a standard Google Sheets URL (e.g. https://docs.google.com/spreadsheets/d/.../edit).');
        }

        $gid = MMN_BAP_Sheet::extract_gid($sheet_url);

        // Save as active sheet in WordPress
        update_option('mmn_bap_sheet_url', $sheet_url);

        // Test reading data & sync items from this sheet
        $sync_result = MMN_BAP_Sheet::sync_from_url($sheet_url);

        if (! $sync_result['success']) {
            wp_send_json_error('Google Sheet URL saved, but could not read data rows: ' . ($sync_result['message'] ?? 'Please ensure the sheet sharing is set to "Anyone with the link can view".'));
        }

        $webhook_url = MMN_BAP_Sheet::get_webhook_url();
        $webhook_active = ! empty($webhook_url);

        wp_send_json_success([
            'message'        => sprintf('Successfully connected! Synced %d articles from tracker.', $sync_result['count'] ?? 0),
            'sheet_url'      => $sheet_url,
            'sheet_id'       => $sheet_id,
            'gid'            => $gid,
            'count'          => $sync_result['count'] ?? 0,
            'webhook_active' => $webhook_active,
        ]);
    }

    public function ajax_publish_single()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $mode = sanitize_text_field($_POST['mode'] ?? 'publish');
        $force_overwrite = ! empty($_POST['force_overwrite']);
        $image_theme = sanitize_text_field($_POST['image_theme'] ?? '');

        $res = MMN_BAP_Publisher::publish_item($id, [
            'mode'            => $mode,
            'force_overwrite' => $force_overwrite,
            'image_theme'     => $image_theme,
        ]);

        if (! empty($res['already_published'])) {
            wp_send_json([
                'success'           => false,
                'already_published' => true,
                'data'              => $res,
            ]);
            return;
        }

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_publish_batch()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 5;
        $mode = sanitize_text_field($_POST['mode'] ?? 'publish');
        $skip_published = isset($_POST['skip_published']) ? (bool) $_POST['skip_published'] : true;
        $force_overwrite = ! empty($_POST['force_overwrite']);
        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        $scope = sanitize_text_field($_POST['scope'] ?? '');

        // Scope resolution if specific IDs were not passed explicitly
        if (empty($ids) && ! empty($scope)) {
            global $wpdb;
            $table = MMN_BAP_DB::table();
            if ('pending_failed' === $scope) {
                $ids = $wpdb->get_col("SELECT id FROM {$table} WHERE status != 'published' ORDER BY id ASC");
            } elseif ('all' === $scope) {
                $ids = $wpdb->get_col("SELECT id FROM {$table} ORDER BY id ASC");
            }
            if (! empty($ids)) {
                $ids = array_map('intval', $ids);
            }
        }

        $res = MMN_BAP_Publisher::process_batch($limit, $mode, $skip_published, $force_overwrite, $ids);

        // If batch is finished, clear Elementor CSS cache so /blogs/ loop grid immediately updates!
        if (empty($res['remaining']) && class_exists('\Elementor\Plugin')) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        wp_send_json_success($res);
    }

    public function ajax_regenerate_image()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $queue_id = isset($_POST['queue_id']) ? (int) $_POST['queue_id'] : 0;
        $post_id  = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $theme    = sanitize_text_field($_POST['theme'] ?? '');

        $item = MMN_BAP_Queue::get_item($queue_id);
        if (! $item) {
            wp_send_json_error('Queue item not found.');
        }

        if (! $post_id) {
            $post_id = (int) ($item['post_id'] ?? 0);
        }

        if (! $post_id) {
            wp_send_json_error('No WordPress post attached to this article yet.');
        }

        $title = $item['post_title'] ?: $item['keyword'];
        $cat_obj = get_category($item['category_id']);
        $cat_name = ($cat_obj && ! is_wp_error($cat_obj)) ? $cat_obj->name : 'Courses & Training';

        $res = MMN_BAP_Image::regenerate_image($post_id, $title, $item['keyword'], $cat_name, $theme);
        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_bulk_action()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $bulk_action = sanitize_text_field($_POST['bulk_action'] ?? '');
        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];

        if (empty($ids)) {
            wp_send_json_error('No articles selected.');
        }

        $count = 0;
        switch ($bulk_action) {
            case 'delete':
                $trash_wp = ! empty($_POST['trash_wp_posts']);
                $deleted_queue = 0;
                $trashed_wp = 0;

                foreach ($ids as $id) {
                    $item = MMN_BAP_Queue::get_item($id);
                    if ($item) {
                        if ($trash_wp && ! empty($item['post_id'])) {
                            $pid = (int) $item['post_id'];
                            if (get_post($pid)) {
                                wp_trash_post($pid);
                                $trashed_wp++;
                            }
                        }
                        MMN_BAP_Queue::delete_item($id);
                        $deleted_queue++;
                    }
                }

                $msg = "Deleted {$deleted_queue} article(s) from queue.";
                if ($trashed_wp > 0) {
                    $msg .= " Also moved {$trashed_wp} live WordPress post(s) to Trash.";
                }
                wp_send_json_success($msg);
                break;

            case 'regen_images':
                $regen_cnt = 0;
                foreach ($ids as $id) {
                    $item = MMN_BAP_Queue::get_item($id);
                    if ($item && ! empty($item['post_id'])) {
                        $pid = (int) $item['post_id'];
                        $title = $item['post_title'] ?: $item['keyword'];
                        $cat_obj = get_category($item['category_id']);
                        $cat_name = ($cat_obj && ! is_wp_error($cat_obj)) ? $cat_obj->name : 'Courses & Training';
                        MMN_BAP_Image::regenerate_image($pid, $title, $item['keyword'], $cat_name);
                        $regen_cnt++;
                    }
                }
                wp_send_json_success("Regenerated keyword-themed banner images for {$regen_cnt} post(s).");
                break;

            case 'reset_pending':
                foreach ($ids as $id) {
                    MMN_BAP_Queue::update_item($id, ['status' => 'pending', 'error_message' => null]);
                    $count++;
                }
                wp_send_json_success("Reset {$count} items to pending.");
                break;

            case 'mark_draft':
                foreach ($ids as $id) {
                    MMN_BAP_Queue::update_item($id, ['status' => 'draft']);
                    $count++;
                }
                wp_send_json_success("Marked {$count} items as draft.");
                break;

            case 'sync_layout':
                $res = MMN_BAP_Publisher::reapply_batch_layout($ids);
                if ($res['success']) {
                    wp_send_json_success($res['message']);
                } else {
                    wp_send_json_error($res['message'] ?: 'Failed to update layout.');
                }
                break;

            default:
                wp_send_json_error('Invalid bulk action.');
        }
    }

    public function ajax_sync_layout()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $all = ! empty($_POST['all_published']);
        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        $queue_id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

        if ($queue_id) {
            $ids = [$queue_id];
        }

        if ($all) {
            $res = MMN_BAP_Elementor::apply_master_layout_to_all_posts();
        } elseif (! empty($ids)) {
            $updated = 0;
            $failed  = 0;
            foreach ($ids as $qid) {
                $item = MMN_BAP_Queue::get_item($qid);
                $pid  = ! empty($item['post_id']) ? (int) $item['post_id'] : (int) $qid;
                if ($pid) {
                    $r = MMN_BAP_Elementor::apply_master_layout_to_post($pid);
                    if ($r['success']) {
                        $updated++;
                    } else {
                        $failed++;
                    }
                }
            }
            if (class_exists("\Elementor\Plugin")) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
            $res = [
                'success' => $updated > 0,
                'message' => "Master Layout applied to {$updated} article(s)." . ($failed > 0 ? " ({$failed} failed)" : ""),
            ];
        } else {
            wp_send_json_error('No articles selected for layout update.');
            return;
        }

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_upgrade_realistic_images()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $batch_size = (int) ($_POST['batch_size'] ?? 2);
        if ($batch_size < 1) $batch_size = 2;
        $offset     = (int) ($_POST['offset'] ?? 0);
        $force_all  = ! empty($_POST['force_all']);
        $ids        = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];

        // If specific IDs given
        if (! empty($ids)) {
            $all_target_ids = $ids;
            if (! isset($_POST['batch_size'])) {
                $batch_size = max(1, min(count($ids), 20));
            }
        } else {
            // Get all published post IDs
            global $wpdb;
            $all_target_ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' ORDER BY ID DESC");
        }

        $total_count = count($all_target_ids);
        $batch_ids   = array_slice($all_target_ids, $offset, $batch_size);

        $results = [];
        $updated = 0;

        foreach ($batch_ids as $pid) {
            $p = get_post($pid);
            if (! $p) continue;

            try {
                $old_thumb_id  = get_post_thumbnail_id($pid);
                $old_thumb_url = $old_thumb_id ? wp_get_attachment_url($old_thumb_id) : '';

                // If force_all is true, or no thumb, or old mmn-featured banner
                if ($force_all || empty($old_thumb_url) || strpos($old_thumb_url, 'mmn-featured-') !== false) {
                    if ($old_thumb_id) {
                        wp_delete_attachment($old_thumb_id, true);
                        delete_post_thumbnail($pid);
                    }

                    $res = MMN_BAP_Image::fetch_realistic_maritime_image($pid, $p->post_title, $p->post_title);
                    if (! empty($res['success'])) {
                        $updated++;
                        // Reapply master layout so Elementor featured image widget gets new photo
                        MMN_BAP_Elementor::apply_master_layout_to_post($pid);
                        $results[] = [
                            'id'      => $pid,
                            'title'   => $p->post_title,
                            'success' => true,
                            'url'     => $res['url'] ?? '',
                        ];
                    } else {
                        $results[] = [
                            'id'      => $pid,
                            'title'   => $p->post_title,
                            'success' => false,
                            'message' => $res['message'] ?? 'Failed to fetch photo',
                        ];
                    }
                } else {
                    $results[] = [
                        'id'      => $pid,
                        'title'   => $p->post_title,
                        'skipped' => true,
                        'message' => 'Already has realistic photo',
                    ];
                }
            } catch (Throwable $e) {
                $results[] = [
                    'id'      => $pid,
                    'title'   => $p->post_title,
                    'success' => false,
                    'message' => 'Error: ' . $e->getMessage(),
                ];
            }
        }

        if (class_exists("\Elementor\Plugin")) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        $next_offset = $offset + count($batch_ids);
        $has_more    = $next_offset < $total_count;

        wp_send_json_success([
            'message'     => sprintf('Upgraded %d photos in this batch (%d/%d processed).', $updated, min($next_offset, $total_count), $total_count),
            'total'       => $total_count,
            'offset'      => $next_offset,
            'processed'   => count($batch_ids),
            'updated'     => $updated,
            'has_more'    => $has_more,
            'results'     => $results,
        ]);
    }

    /**
     * AJAX: Search Free Stock Photos (Curated, Unsplash, Pexels, Wikimedia Commons)
     */
    public function ajax_search_stock_photos()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        $query    = sanitize_text_field($_POST['query'] ?? 'cargo ship');
        $provider = sanitize_text_field($_POST['provider'] ?? 'curated');

        $curated_pool = [
            ['id' => 'photo-1544620347-c4fd4a3d5957', 'title' => 'Cargo Ship in Ocean Waves', 'tags' => ['ship', 'cargo', 'sea', 'ocean', 'deck']],
            ['id' => 'photo-1559136555-9303baea8ebd', 'title' => 'Modern Navigation Bridge & Helm', 'tags' => ['bridge', 'navigation', 'helm', 'captain', 'radar']],
            ['id' => 'photo-1548574505-5e239809ee19', 'title' => 'Deep Ocean Container Freighter', 'tags' => ['container', 'cargo', 'ship', 'salary', 'career']],
            ['id' => 'photo-1563861826100-9cb868fdbe1c', 'title' => 'Commercial Ship Open Sea Voyage', 'tags' => ['commercial', 'ship', 'ocean', 'voyage']],
            ['id' => 'photo-1605745341112-85968b19335b', 'title' => 'Giant Commercial Container Ship', 'tags' => ['container', 'vessel', 'cargo', 'harbor']],
            ['id' => 'photo-1518241353330-0f7941c2d9b5', 'title' => 'Ocean Vessel Sailing Full Speed', 'tags' => ['vessel', 'ocean', 'speed', 'navy']],
            ['id' => 'photo-1581091226825-a6a2a5aee158', 'title' => 'Engine Room Control Monitoring', 'tags' => ['engine', 'machinery', 'control', 'eto']],
            ['id' => 'photo-1581092160607-ee22621dd758', 'title' => 'Marine Industrial Machinery & Piping', 'tags' => ['engine', 'machinery', 'piping', 'technical']],
            ['id' => 'photo-1504917599217-d4dc5ebe6122', 'title' => 'Marine Engineer Maintenance Check', 'tags' => ['engineer', 'engine', 'maintenance', 'cadet']],
            ['id' => 'photo-1494412574643-ff11b0a5c1c3', 'title' => 'Container Terminal Logistics & Cranes', 'tags' => ['port', 'terminal', 'cranes', 'logistics', 'rating']],
            ['id' => 'photo-1569263979104-865ab7cd8d13', 'title' => 'Container Cargo Stack on Deck', 'tags' => ['cargo', 'deck', 'containers', 'ratings', 'gp']],
            ['id' => 'photo-1616423640778-28d1b53229bd', 'title' => 'Deepwater Ocean Container Port', 'tags' => ['port', 'harbor', 'terminal', 'dock']],
            ['id' => 'photo-1578575437130-527eed3abbec', 'title' => 'Ship Wake & Endless Horizon', 'tags' => ['wake', 'horizon', 'sea', 'ocean', 'sunset']],
            ['id' => 'photo-1573496359142-b8d87734a5a2', 'title' => 'Professional Officer in Uniform', 'tags' => ['officer', 'female', 'girls', 'uniform', 'cadet']],
            ['id' => 'photo-1523240795612-9a054b0db644', 'title' => 'Maritime Academy Cadet Preparation', 'tags' => ['academy', 'students', 'imu', 'cet', 'college']],
            ['id' => 'photo-1505705694340-019e1e335916', 'title' => 'Blue Ocean Commercial Vessel', 'tags' => ['ship', 'blue', 'ocean', 'voyage']],
            ['id' => 'photo-1500382017468-9049fed747ef', 'title' => 'Golden Sunrise from Ship Deck', 'tags' => ['sunrise', 'sunset', 'ocean', 'golden', 'morning']],
            ['id' => 'photo-1509316975850-ff9c5deb0cd9', 'title' => 'Open Sea Waves & Clean Horizon', 'tags' => ['ocean', 'waves', 'water', 'sea']],
            ['id' => 'photo-1516214104703-d870798883c5', 'title' => 'Vessel Navigating Open Waves', 'tags' => ['ship', 'storm', 'ocean', 'navigation']],
        ];

        $results = [];

        if ($provider === 'curated' || empty($provider)) {
            $q_lower = strtolower($query);
            foreach ($curated_pool as $item) {
                $match = false;
                if (empty($query) || $query === 'all' || strpos(strtolower($item['title']), $q_lower) !== false) {
                    $match = true;
                } else {
                    foreach ($item['tags'] as $t) {
                        if (strpos($t, $q_lower) !== false || strpos($q_lower, $t) !== false) {
                            $match = true;
                            break;
                        }
                    }
                }
                if ($match) {
                    $results[] = [
                        'id'       => $item['id'],
                        'title'    => $item['title'],
                        'thumb'    => "https://images.unsplash.com/{$item['id']}?w=300&h=170&fit=crop&q=75",
                        'full'     => "https://images.unsplash.com/{$item['id']}?w=1200&h=630&fit=crop&q=85&auto=format",
                        'provider' => 'Curated Maritime',
                    ];
                }
            }
            if (empty($results)) {
                foreach ($curated_pool as $item) {
                    $results[] = [
                        'id'       => $item['id'],
                        'title'    => $item['title'],
                        'thumb'    => "https://images.unsplash.com/{$item['id']}?w=300&h=170&fit=crop&q=75",
                        'full'     => "https://images.unsplash.com/{$item['id']}?w=1200&h=630&fit=crop&q=85&auto=format",
                        'provider' => 'Curated Maritime',
                    ];
                }
            }
        } elseif ($provider === 'commons') {
            $url = "https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch=" . urlencode($query . " ship") . "&gsrlimit=12&prop=imageinfo&iiprop=url|thumburl&iiurlwidth=300&format=json";
            $r = wp_remote_get($url, ['timeout' => 8]);
            if (! is_wp_error($r)) {
                $data = json_decode(wp_remote_retrieve_body($r), true);
                if (! empty($data['query']['pages'])) {
                    foreach ($data['query']['pages'] as $page) {
                        if (! empty($page['imageinfo'][0])) {
                            $info = $page['imageinfo'][0];
                            $results[] = [
                                'id'       => $page['pageid'] ?? uniqid(),
                                'title'    => str_replace(['File:', '.jpg', '.png', '_'], ['', '', '', ' '], $page['title']),
                                'thumb'    => $info['thumburl'] ?? $info['url'],
                                'full'     => $info['url'],
                                'provider' => 'Wikimedia Commons',
                            ];
                        }
                    }
                }
            }
        } elseif ($provider === 'pexels') {
            $key = get_option('mmn_bap_pexels_api_key', '');
            if (! empty($key)) {
                $url = "https://api.pexels.com/v1/search?query=" . urlencode($query) . "&per_page=16";
                $r = wp_remote_get($url, [
                    'headers' => ['Authorization' => $key],
                    'timeout' => 8,
                ]);
                if (! is_wp_error($r)) {
                    $data = json_decode(wp_remote_retrieve_body($r), true);
                    if (! empty($data['photos'])) {
                        foreach ($data['photos'] as $p) {
                            $results[] = [
                                'id'       => $p['id'],
                                'title'    => $p['alt'] ?: 'Pexels Maritime Photo',
                                'thumb'    => $p['src']['medium'] ?? $p['src']['small'],
                                'full'     => $p['src']['large2x'] ?? $p['src']['large'],
                                'provider' => 'Pexels',
                            ];
                        }
                    }
                }
            }
            if (empty($results)) {
                // Fallback to curated pool
                foreach ($curated_pool as $item) {
                    $results[] = [
                        'id'       => $item['id'],
                        'title'    => $item['title'] . ' (Pexels Fallback)',
                        'thumb'    => "https://images.unsplash.com/{$item['id']}?w=300&h=170&fit=crop&q=75",
                        'full'     => "https://images.unsplash.com/{$item['id']}?w=1200&h=630&fit=crop&q=85&auto=format",
                        'provider' => 'Pexels Library',
                    ];
                }
            }
        } elseif ($provider === 'unsplash') {
            $key = get_option('mmn_bap_unsplash_access_key', '');
            if (! empty($key)) {
                $url = "https://api.unsplash.com/search/photos?query=" . urlencode($query) . "&per_page=16";
                $r = wp_remote_get($url, [
                    'headers' => ['Authorization' => 'Client-ID ' . $key],
                    'timeout' => 8,
                ]);
                if (! is_wp_error($r)) {
                    $data = json_decode(wp_remote_retrieve_body($r), true);
                    if (! empty($data['results'])) {
                        foreach ($data['results'] as $p) {
                            $results[] = [
                                'id'       => $p['id'],
                                'title'    => $p['alt_description'] ?: 'Unsplash Maritime Photo',
                                'thumb'    => $p['urls']['small'],
                                'full'     => $p['urls']['regular'],
                                'provider' => 'Unsplash',
                            ];
                        }
                    }
                }
            }
            if (empty($results)) {
                foreach ($curated_pool as $item) {
                    $results[] = [
                        'id'       => $item['id'],
                        'title'    => $item['title'],
                        'thumb'    => "https://images.unsplash.com/{$item['id']}?w=300&h=170&fit=crop&q=75",
                        'full'     => "https://images.unsplash.com/{$item['id']}?w=1200&h=630&fit=crop&q=85&auto=format",
                        'provider' => 'Unsplash Curated',
                    ];
                }
            }
        }

        wp_send_json_success(['results' => $results]);
    }

    /**
     * AJAX: Proxy remote image to data URL to avoid CORS canvas taint
     */
    public function ajax_proxy_image()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        $url = esc_url_raw($_POST['url'] ?? '');
        if (empty($url)) {
            wp_send_json_error('Invalid image URL');
        }

        $r = wp_remote_get($url, [
            'timeout'    => 15,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);

        if (is_wp_error($r)) {
            wp_send_json_error($r->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($r);
        if ($code !== 200) {
            wp_send_json_error("Failed to fetch image (HTTP {$code})");
        }

        $content_type = wp_remote_retrieve_header($r, 'content-type') ?: 'image/jpeg';
        $body         = wp_remote_retrieve_body($r);
        $base64       = 'data:' . $content_type . ';base64,' . base64_encode($body);

        wp_send_json_success(['data_url' => $base64]);
    }

    /**
     * AJAX: Save image edited in Image Studio as Featured Image
     */
    public function ajax_save_studio_image()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $item_id   = (int) ($_POST['item_id'] ?? 0);
        $post_id   = (int) ($_POST['post_id'] ?? 0);
        $title     = sanitize_text_field($_POST['title'] ?? 'Maritime Article');
        $img_data  = $_POST['image_data'] ?? '';

        if (empty($img_data)) {
            wp_send_json_error('No image data received from editor.');
        }

        if (strpos($img_data, 'data:image') === 0) {
            $parts = explode(',', $img_data);
            $raw_bytes = base64_decode($parts[1] ?? '');
        } else {
            $raw_bytes = base64_decode($img_data);
        }

        if (empty($raw_bytes)) {
            wp_send_json_error('Failed to decode image data.');
        }

        $upload_dir  = wp_upload_dir();
        $clean_title = sanitize_title($title);
        $filename    = 'maritime-studio-' . $clean_title . '-' . time() . '.jpg';
        $filepath    = $upload_dir['path'] . '/' . $filename;

        file_put_contents($filepath, $raw_bytes);

        if (! file_exists($filepath)) {
            wp_send_json_error('Failed to write image file to uploads.');
        }

        // Auto-optimize & convert Image Studio output to WebP & AVIF
        $auto_webp = get_option('mmn_bap_auto_convert_webp', '1');
        $mime_type = 'image/jpeg';
        if ($auto_webp === '1') {
            $opt = MMN_BAP_Image::optimize_and_convert_file($filepath, ['delete_orig' => true]);
            if (! empty($opt['success']) && ! empty($opt['webp_path'])) {
                $filepath  = $opt['webp_path'];
                $mime_type = 'image/webp';
            }
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment = [
            'post_mime_type' => $mime_type,
            'post_title'     => $title,
            'post_content'   => '',
            'post_status'    => 'inherit',
        ];

        $attach_id = wp_insert_attachment($attachment, $filepath, $post_id ?: 0);
        if (is_wp_error($attach_id)) {
            wp_send_json_error('Failed to register attachment in Media Library.');
        }

        $attach_data = wp_generate_attachment_metadata($attach_id, $filepath);
        wp_update_attachment_metadata($attach_id, $attach_data);
        update_post_meta($attach_id, '_wp_attachment_image_alt', $title);
        $attach_url = wp_get_attachment_url($attach_id);

        if ($post_id) {
            set_post_thumbnail($post_id, $attach_id);
            update_post_meta($post_id, '_yoast_wpseo_opengraph-image', $attach_url);
            update_post_meta($post_id, '_yoast_wpseo_opengraph-image-id', $attach_id);
            update_post_meta($post_id, '_yoast_wpseo_twitter-image', $attach_url);

            // Re-apply Master Layout so Elementor templates display this new image
            MMN_BAP_Elementor::apply_master_layout_to_post($post_id);
        }

        if ($item_id) {
            global $wpdb;
            $table = $wpdb->prefix . 'mmn_blog_queue';
            $wpdb->update($table, ['featured_image_url' => $attach_url], ['id' => $item_id]);
        }

        if (class_exists("\Elementor\Plugin")) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        wp_send_json_success([
            'message'       => 'Featured image saved, branded, and updated successfully!',
            'attachment_id' => $attach_id,
            'url'           => $attach_url,
        ]);
    }



    public function ajax_get_item()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $item = MMN_BAP_Queue::get_item($id);
        if ($item) {
            wp_send_json_success($item);
        } else {
            wp_send_json_error('Item not found');
        }
    }

    public function ajax_save_item()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if (! $id) {
            wp_send_json_error('Missing ID');
        }

        $data = [
            'post_title'   => sanitize_text_field($_POST['post_title'] ?? ''),
            'post_slug'    => sanitize_title($_POST['post_slug'] ?? ''),
            'seo_focuskw'  => sanitize_text_field($_POST['seo_focuskw'] ?? ''),
            'seo_title'    => sanitize_text_field($_POST['seo_title'] ?? ''),
            'seo_metadesc' => sanitize_text_field($_POST['seo_metadesc'] ?? ''),
            'category_id'  => (int) ($_POST['category_id'] ?? 41),
        ];

        if (isset($_POST['content_html'])) {
            $data['content_html'] = wp_kses_post($_POST['content_html']);
        }

        MMN_BAP_Queue::update_item($id, $data);
        wp_send_json_success('Updated successfully.');
    }

    public function ajax_upload_zip()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (empty($_FILES['zip_file']) || $_FILES['zip_file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error('No valid file uploaded.');
        }

        $tmp_name = $_FILES['zip_file']['tmp_name'];
        $res = MMN_BAP_Doc_Fetcher::process_zip_upload($tmp_name);

        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_save_settings()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (isset($_POST['sheet_url'])) {
            update_option('mmn_bap_sheet_url', esc_url_raw($_POST['sheet_url']));
        }
        if (isset($_POST['google_creds'])) {
            update_option('mmn_bap_google_credentials_json', trim($_POST['google_creds']));
        }
        if (isset($_POST['default_status'])) {
            update_option('mmn_bap_default_status', sanitize_text_field($_POST['default_status']));
        }
        if (isset($_POST['default_author'])) {
            update_option('mmn_bap_default_author', (int) $_POST['default_author']);
        }
        if (isset($_POST['wpforms_id'])) {
            update_option('mmn_bap_wpforms_id', (int) $_POST['wpforms_id']);
        }
        if (isset($_POST['master_layout_post_id'])) {
            update_option('mmn_bap_master_layout_post_id', (int) $_POST['master_layout_post_id']);
        }
        update_option('mmn_bap_auto_apply_master_layout', ! empty($_POST['auto_apply_master_layout']) ? '1' : '0');
        if (isset($_POST['sheet_webhook_url'])) {
            update_option('mmn_bap_sheet_webhook_url', esc_url_raw(trim($_POST['sheet_webhook_url'])));
        }
                if (isset($_POST['pexels_api_key'])) {
            update_option('mmn_bap_pexels_api_key', sanitize_text_field(trim($_POST['pexels_api_key'])));
        }
        if (isset($_POST['unsplash_access_key'])) {
            update_option('mmn_bap_unsplash_access_key', sanitize_text_field(trim($_POST['unsplash_access_key'])));
        }
        if (isset($_POST['default_watermark_text'])) {
            update_option('mmn_bap_default_watermark_text', sanitize_text_field(trim($_POST['default_watermark_text'])));
        }
        if (isset($_POST['auto_sync_links'])) {
            update_option('mmn_bap_auto_sync_links', ! empty($_POST['auto_sync_links']) ? 1 : 0);
        }

        // Image Optimization & Compression Settings
        update_option('mmn_bap_auto_convert_webp', ! empty($_POST['auto_convert_webp']) ? '1' : '0');
        update_option('mmn_bap_auto_convert_avif', ! empty($_POST['auto_convert_avif']) ? '1' : '0');
        update_option('mmn_bap_delete_orig_jpegs', ! empty($_POST['delete_orig_jpegs']) ? '1' : '0');
        if (isset($_POST['image_max_width'])) {
            update_option('mmn_bap_image_max_width', max(400, (int) $_POST['image_max_width']));
        }
        if (isset($_POST['image_quality'])) {
            update_option('mmn_bap_image_quality', min(100, max(50, (int) $_POST['image_quality'])));
        }

        wp_send_json_success('Settings saved successfully.');
    }

    /**
     * AJAX: Bulk convert existing media attachments to WebP and AVIF
     */
    public function ajax_bulk_convert_images()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $batch_size  = (int) ($_POST['batch_size'] ?? 10);
        $delete_orig = ! empty($_POST['delete_orig']);
        $exclude_ids = isset($_POST['exclude_ids']) ? array_map('intval', (array) $_POST['exclude_ids']) : [];

        // Query non-webp image attachments
        $args = [
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => ['image/jpeg', 'image/png'],
            'posts_per_page' => $batch_size,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'DESC',
        ];

        if (! empty($exclude_ids)) {
            $args['post__not_in'] = $exclude_ids;
        }

        $att_query      = new WP_Query($args);
        $attachment_ids = $att_query->posts;
        $total_found    = $att_query->found_posts;

        $converted         = [];
        $saved_bytes_batch = 0;

        foreach ($attachment_ids as $id) {
            $opt = MMN_BAP_Image::optimize_attachment($id, [
                'delete_orig' => $delete_orig,
                'force'       => true,
            ]);
            if (! empty($opt['success'])) {
                $saved_bytes_batch += ($opt['saved_kb'] ?? 0) * 1024;
                $converted[] = [
                    'id'            => $id,
                    'old_size_kb'   => $opt['old_size_kb'] ?? 0,
                    'new_size_kb'   => $opt['new_size_kb'] ?? 0,
                    'saved_percent' => $opt['saved_percent'] ?? 0,
                    'url'           => $opt['new_url'] ?? '',
                ];
            } else {
                $converted[] = [
                    'id'            => $id,
                    'old_size_kb'   => 0,
                    'new_size_kb'   => 0,
                    'saved_percent' => 0,
                    'skipped'       => true,
                    'message'       => $opt['message'] ?? 'Skipped',
                ];
            }
        }

        wp_send_json_success([
            'processed'         => count($converted),
            'total'             => $total_found,
            'has_more'          => count($attachment_ids) > 0,
            'saved_bytes_batch' => $saved_bytes_batch,
            'converted'         => $converted,
        ]);
    }

    /**
     * AJAX: Get optimization statistics of media library
     */
    public function ajax_get_image_stats()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $total_images  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'");
        $webp_images   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type = 'image/webp'");
        $avif_images   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type = 'image/avif'");
        $legacy_images = $total_images - $webp_images - $avif_images;

        wp_send_json_success([
            'total'   => $total_images,
            'webp'    => $webp_images,
            'avif'    => $avif_images,
            'legacy'  => max(0, $legacy_images),
            'gd_webp' => function_exists('imagewebp'),
            'gd_avif' => function_exists('imageavif'),
        ]);
    }

    /**
     * AJAX: Test Unsplash API Access Key connection
     */
    public function ajax_test_unsplash()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $key = sanitize_text_field(trim($_POST['key'] ?? get_option('mmn_bap_unsplash_access_key', '')));
        if (empty($key)) {
            wp_send_json_error('Please enter an Unsplash Access Key first.');
        }

        $res = wp_remote_get('https://api.unsplash.com/search/photos?query=maritime+ship&per_page=1', [
            'headers' => [
                'Authorization'  => 'Client-ID ' . $key,
                'Accept-Version' => 'v1',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($res)) {
            wp_send_json_error('Connection failed: ' . $res->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($res);
        if ($code === 200) {
            update_option('mmn_bap_unsplash_access_key', $key);
            wp_send_json_success('Unsplash Connected Successfully! Validated access to 5,000,000+ photos.');
        } else {
            $body = wp_remote_retrieve_body($res);
            $msg = 'HTTP ' . $code;
            if (! empty($body)) {
                $decoded = json_decode($body, true);
                if (! empty($decoded['errors'][0])) {
                    $msg .= ': ' . $decoded['errors'][0];
                }
            }
            wp_send_json_error("Unsplash rejected the key ({$msg}). Please check your key at unsplash.com/oauth/applications");
        }
    }

    public function ajax_sync_links_to_sheet()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $res = MMN_BAP_Sheet::sync_all_published_links();
        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_test_sheet_webhook()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $url = isset($_POST['webhook_url']) ? esc_url_raw(trim($_POST['webhook_url'])) : '';
        $res = MMN_BAP_Sheet::test_webhook_connection($url);
        if ($res['success']) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message']);
        }
    }

    public function ajax_export_links_csv()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        check_admin_referer('mmn_bap_export_nonce');
        MMN_BAP_Sheet::export_csv_with_live_links();
    }

    /**
     * Fetch SEO metadata for a list of article IDs for the Bulk SEO Editor
     */
    public function ajax_bulk_edit_seo_data()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        if (empty($ids)) {
            wp_send_json_error('No article IDs provided.');
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();
        $placeholders = implode(',', $ids);
        $rows = $wpdb->get_results("SELECT id, sheet_row, keyword, post_title, post_slug, seo_title, seo_metadesc, seo_focuskw, post_id, status FROM {$table} WHERE id IN ({$placeholders}) ORDER BY COALESCE(sheet_row, id) ASC", ARRAY_A);

        $items = [];
        foreach ($rows as $r) {
            $pid = (int) ($r['post_id'] ?? 0);
            $kw = $r['keyword'];

            // Smart suggestions if fields are empty
            $smart_title = MMN_BAP_Formatter::generate_smart_seo_title($kw, $r['post_title'] ?: '');
            $smart_desc  = MMN_BAP_Formatter::generate_smart_meta_description($kw);

            $seo_title = ! empty($r['seo_title']) ? $r['seo_title'] : $smart_title;
            $seo_desc  = ! empty($r['seo_metadesc']) ? $r['seo_metadesc'] : $smart_desc;
            $focuskw   = ! empty($r['seo_focuskw']) ? $r['seo_focuskw'] : $kw;
            $title     = ! empty($r['post_title']) ? $r['post_title'] : ucwords($kw);

            $items[] = [
                'id'           => (int) $r['id'],
                'sheet_row'    => $r['sheet_row'] ?: $r['id'],
                'keyword'      => $kw,
                'post_title'   => $title,
                'seo_title'    => $seo_title,
                'seo_metadesc' => $seo_desc,
                'seo_focuskw'  => $focuskw,
                'post_id'      => $pid,
                'is_live'      => ($r['status'] === 'published' && $pid > 0),
                'live_url'     => ($pid > 0 ? get_permalink($pid) : ''),
                'smart_title'  => $smart_title,
                'smart_desc'   => $smart_desc,
            ];
        }

        wp_send_json_success(['items' => $items]);
    }

    /**
     * Save updated SEO metadata in bulk and sync to live WordPress posts
     */
    public function ajax_bulk_save_seo()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $items = isset($_POST['items']) ? (array) $_POST['items'] : [];
        if (empty($items)) {
            wp_send_json_error('No items provided to update.');
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();
        $updated_queue = 0;
        $updated_live = 0;

        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            if (! $id) continue;

            $post_title   = sanitize_text_field($item['post_title'] ?? '');
            $seo_title    = sanitize_text_field($item['seo_title'] ?? '');
            $seo_metadesc = sanitize_textarea_field($item['seo_metadesc'] ?? '');
            $seo_focuskw  = sanitize_text_field($item['seo_focuskw'] ?? '');

            // Update queue table
            $update_data = [
                'seo_title'    => $seo_title,
                'seo_metadesc' => $seo_metadesc,
                'seo_focuskw'  => $seo_focuskw,
            ];
            if (! empty($post_title)) {
                $update_data['post_title'] = $post_title;
            }

            $wpdb->update($table, $update_data, ['id' => $id]);
            $updated_queue++;

            // If article is published on WordPress, sync SEO to live post immediately!
            $row = MMN_BAP_Queue::get_item($id);
            $pid = (int) ($row['post_id'] ?? 0);
            if ($pid > 0 && get_post($pid)) {
                if (! empty($post_title)) {
                    wp_update_post(['ID' => $pid, 'post_title' => $post_title]);
                }

                // Apply to Yoast SEO
                $seo_meta = [
                    'seo_title'    => $seo_title,
                    'seo_metadesc' => $seo_metadesc,
                    'seo_focuskw'  => $seo_focuskw,
                    'keyword'      => $row['keyword'],
                ];
                MMN_BAP_Yoast::apply_seo($pid, $seo_meta);

                // Also update Rank Math SEO fields if present
                update_post_meta($pid, 'rank_math_title', $seo_title);
                update_post_meta($pid, 'rank_math_description', $seo_metadesc);
                update_post_meta($pid, 'rank_math_focus_keyword', $seo_focuskw);

                $updated_live++;
            }
        }

        wp_send_json_success([
            'message'       => sprintf('Successfully updated SEO for %d articles (%d live posts synced)!', $updated_queue, $updated_live),
            'updated_queue' => $updated_queue,
            'updated_live'  => $updated_live,
        ]);
    }

    /**
     * 1-Click Auto-Generate Smart SEO for selected articles
     */
    public function ajax_bulk_regen_seo()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $ids = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        if (empty($ids)) {
            wp_send_json_error('No article IDs selected.');
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();
        $placeholders = implode(',', $ids);
        $rows = $wpdb->get_results("SELECT id, keyword, post_title, post_id FROM {$table} WHERE id IN ({$placeholders})", ARRAY_A);

        $count = 0;
        foreach ($rows as $r) {
            $kw = $r['keyword'];
            $smart_title = MMN_BAP_Formatter::generate_smart_seo_title($kw, $r['post_title'] ?: '');
            $smart_desc  = MMN_BAP_Formatter::generate_smart_meta_description($kw);

            $wpdb->update($table, [
                'seo_title'    => $smart_title,
                'seo_metadesc' => $smart_desc,
                'seo_focuskw'  => $kw,
            ], ['id' => (int) $r['id']]);

            $pid = (int) ($r['post_id'] ?? 0);
            if ($pid > 0 && get_post($pid)) {
                $seo_meta = [
                    'seo_title'    => $smart_title,
                    'seo_metadesc' => $smart_desc,
                    'seo_focuskw'  => $kw,
                    'keyword'      => $kw,
                ];
                MMN_BAP_Yoast::apply_seo($pid, $seo_meta);
            }
            $count++;
        }

        wp_send_json_success([
            'message' => sprintf('Successfully generated and applied smart SEO for %d articles!', $count),
            'count'   => $count,
        ]);
    }

    /**
     * Get all live links formatted for Google Sheet sync and clipboard copy
     */
    public function ajax_get_live_links_data()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();

        $rows = $wpdb->get_results("SELECT id, sheet_row, keyword, status, post_id, website_links FROM {$table} ORDER BY sheet_row ASC", ARRAY_A);

        $row_map = [];
        $max_row = 1;
        $items = [];
        $published_count = 0;

        foreach ($rows as $r) {
            $s_row = (int) $r['sheet_row'];
            if ($s_row > $max_row) {
                $max_row = $s_row;
            }

            $live_url = $r['website_links'];
            if (! empty($r['post_id']) && 'publish' === get_post_status($r['post_id'])) {
                $live_url = get_permalink($r['post_id']);
                if ($live_url !== $r['website_links']) {
                    $wpdb->update($table, ['website_links' => $live_url], ['id' => $r['id']]);
                }
            }

            if (! empty($live_url)) {
                $published_count++;
            }

            $row_map[$s_row] = [
                'id'        => (int) $r['id'],
                'sheet_row' => $s_row,
                'keyword'   => $r['keyword'],
                'url'       => $live_url,
                'status'    => $r['status'],
                'post_id'   => $r['post_id'],
            ];

            $items[] = [
                'id'        => (int) $r['id'],
                'sheet_row' => $s_row,
                'keyword'   => $r['keyword'],
                'url'       => $live_url,
                'status'    => $r['status'],
                'post_id'   => $r['post_id'],
            ];
        }

        $column_lines = [];
        $tsv_lines = [];
        $tsv_lines[] = "Row\tKeyword\tWebsite Link";

        for ($r = 2; $r <= $max_row; $r++) {
            $url = isset($row_map[$r]) ? ($row_map[$r]['url'] ?? '') : '';
            $kw  = isset($row_map[$r]) ? ($row_map[$r]['keyword'] ?? '') : '';
            $column_lines[] = $url;
            if (! empty($url)) {
                $tsv_lines[] = "{$r}\t{$kw}\t{$url}";
            }
        }

        wp_send_json_success([
            'sheet_url'       => MMN_BAP_Sheet::get_sheet_url(),
            'webhook_url'     => MMN_BAP_Sheet::get_webhook_url(),
            'total_items'     => count($rows),
            'published_count' => $published_count,
            'max_row'         => $max_row,
            'items'           => $items,
            'column_text'     => implode("\n", $column_lines),
            'tsv_text'        => implode("\n", $tsv_lines),
            'apps_script'     => MMN_BAP_Sheet::get_apps_script_template(),
        ]);
    }

    /**
     * Save Google Apps Script Webhook URL directly from sync modal
     */
    public function ajax_save_sheet_webhook()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $url = isset($_POST['webhook_url']) ? esc_url_raw(trim($_POST['webhook_url'])) : '';
        update_option('mmn_bap_sheet_webhook_url', $url);
        wp_send_json_success([
            'message'     => 'Google Apps Script Webhook URL saved successfully.',
            'webhook_url' => $url,
        ]);
    }

    /**
     * AJAX: Sync latest content from Google Doc for a single article
     */
    public function ajax_sync_single_doc()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        @set_time_limit(120);

        $id = (int) ($_POST['id'] ?? 0);
        if (! $id) {
            wp_send_json_error('Invalid article ID.');
        }

        $item = MMN_BAP_Queue::get_item($id);
        if (! $item) {
            wp_send_json_error('Article not found in queue.');
        }

        $doc_url = $item['doc_url'] ?? '';
        if (empty($doc_url)) {
            wp_send_json_error('No Google Doc URL configured for this article.');
        }

        // 1. Create safety backup snapshot before updating
        MMN_BAP_Backup::create_snapshot("Auto-backup before syncing Doc for #{$id}: " . ($item['post_title'] ?: $item['keyword']));

        // 2. Fetch fresh content from Google Docs (bypassing local file cache)
        $fetch_res = MMN_BAP_Doc_Fetcher::fetch_content($doc_url, $id, true);
        if (! $fetch_res['success']) {
            wp_send_json_error('Google Docs fetch failed: ' . ($fetch_res['message'] ?? 'Could not retrieve live document.'));
        }

        $raw_html  = $fetch_res['html'];
        $formatted = MMN_BAP_Formatter::format_article($raw_html, $item['keyword']);

        $new_title  = ! empty($formatted['title']) ? trim($formatted['title']) : ($item['post_title'] ?: ucwords($item['keyword']));
        $clean_body = $formatted['body_html'] ?? $raw_html;

        // 3. Update queue item
        MMN_BAP_Queue::update_item($id, [
            'content_html' => $raw_html,
            'post_title'   => $new_title,
        ]);

        $pid = (int) ($item['post_id'] ?? 0);
        $live_url = '';
        $word_count = str_word_count(strip_tags($clean_body));
        $faq_count = count($formatted['faqs'] ?? []);

        // 4. If post is published on WordPress, update live post content & Elementor layout
        if ($pid > 0 && get_post($pid)) {
            wp_update_post([
                'ID'           => $pid,
                'post_title'   => $new_title,
                'post_content' => $clean_body,
            ]);

            // Reapply Elementor master layout to live post (preserves featured image, updates body & FAQs)
            MMN_BAP_Elementor::apply_master_layout_to_post($pid);

            if (class_exists("\Elementor\Plugin")) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }

            $live_url = get_permalink($pid);
        }

        wp_send_json_success([
            'message'    => sprintf("Successfully synced latest content for '%s'! (%d words, %d FAQs updated)", $new_title, $word_count, $faq_count),
            'id'         => $id,
            'post_id'    => $pid,
            'post_title' => $new_title,
            'url'        => $live_url,
            'word_count' => $word_count,
            'faq_count'  => $faq_count,
        ]);
    }

    /**
     * AJAX: Bulk sync latest content from Google Docs in safe background chunks
     */
    public function ajax_bulk_sync_docs()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $batch_size    = (int) ($_POST['batch_size'] ?? 3);
        $offset        = (int) ($_POST['offset'] ?? 0);
        $scope         = sanitize_text_field($_POST['scope'] ?? 'all');
        $ids           = isset($_POST['ids']) ? array_map('intval', (array) $_POST['ids']) : [];
        $create_backup = ! empty($_POST['create_backup']) && $offset === 0;

        // Auto snapshot before bulk sync begins
        if ($create_backup) {
            MMN_BAP_Backup::create_snapshot('Automatic safety snapshot before bulk Google Doc re-sync');
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();

        if (! empty($ids)) {
            $all_ids = $ids;
        } elseif ($scope === 'published') {
            $all_ids = $wpdb->get_col("SELECT id FROM {$table} WHERE status = 'published' AND post_id > 0 ORDER BY sheet_row ASC, id ASC");
        } else {
            $all_ids = $wpdb->get_col("SELECT id FROM {$table} WHERE doc_url != '' ORDER BY sheet_row ASC, id ASC");
        }

        $total_count = count($all_ids);
        $batch_ids   = array_slice($all_ids, $offset, $batch_size);

        $results = [];
        $synced  = 0;
        $failed  = 0;

        foreach ($batch_ids as $qid) {
            $item = MMN_BAP_Queue::get_item($qid);
            if (! $item || empty($item['doc_url'])) {
                continue;
            }

            $fetch_res = MMN_BAP_Doc_Fetcher::fetch_content($item['doc_url'], $qid, true);
            if (! $fetch_res['success']) {
                $failed++;
                $results[] = [
                    'id'      => $qid,
                    'title'   => $item['post_title'] ?: $item['keyword'],
                    'success' => false,
                    'message' => $fetch_res['message'] ?? 'Fetch failed',
                ];
                continue;
            }

            $raw_html  = $fetch_res['html'];
            $formatted = MMN_BAP_Formatter::format_article($raw_html, $item['keyword']);
            $new_title = ! empty($formatted['title']) ? trim($formatted['title']) : ($item['post_title'] ?: ucwords($item['keyword']));
            $clean_body = $formatted['body_html'] ?? $raw_html;

            // Update queue item
            MMN_BAP_Queue::update_item($qid, [
                'content_html' => $raw_html,
                'post_title'   => $new_title,
            ]);

            $pid = (int) ($item['post_id'] ?? 0);
            $live_url = '';
            if ($pid && get_post($pid)) {
                wp_update_post([
                    'ID'           => $pid,
                    'post_title'   => $new_title,
                    'post_content' => $clean_body,
                ]);
                MMN_BAP_Elementor::apply_master_layout_to_post($pid);
                $live_url = get_permalink($pid);
            }

            $synced++;
            $results[] = [
                'id'         => $qid,
                'post_id'    => $pid,
                'title'      => $new_title,
                'success'    => true,
                'url'        => $live_url,
                'word_count' => str_word_count(strip_tags($clean_body)),
                'faq_count'  => count($formatted['faqs'] ?? []),
            ];
        }

        if (class_exists("\Elementor\Plugin")) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        $next_offset = $offset + count($batch_ids);
        $has_more    = $next_offset < $total_count;

        wp_send_json_success([
            'total'     => $total_count,
            'offset'    => $next_offset,
            'processed' => count($batch_ids),
            'synced'    => $synced,
            'failed'    => $failed,
            'has_more'  => $has_more,
            'results'   => $results,
        ]);
    }

    /**
     * AJAX: Create instant backup snapshot
     */
    public function ajax_create_backup()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $reason = sanitize_text_field($_POST['reason'] ?? 'Manual backup');
        $res = MMN_BAP_Backup::create_snapshot($reason);

        if (! empty($res['success'])) {
            $backups = MMN_BAP_Backup::list_backups();
            wp_send_json_success([
                'message' => "Backup snapshot '{$res['filename']}' created successfully ({$res['size_kb']} KB, {$res['total_items']} items)!",
                'snapshot' => $res,
                'backups'  => $backups,
            ]);
        } else {
            wp_send_json_error($res['message'] ?? 'Could not create backup snapshot.');
        }
    }

    /**
     * AJAX: List available backups
     */
    public function ajax_list_backups()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $backups = MMN_BAP_Backup::list_backups();
        wp_send_json_success([
            'backups' => $backups,
            'count'   => count($backups),
        ]);
    }

    /**
     * AJAX: Restore database & content from a backup snapshot
     */
    public function ajax_restore_backup()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $filename = sanitize_file_name($_POST['filename'] ?? '');
        if (empty($filename)) {
            wp_send_json_error('No backup file specified.');
        }

        $res = MMN_BAP_Backup::restore_snapshot($filename, true);
        if (! empty($res['success'])) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message'] ?? 'Restore failed.');
        }
    }

    /**
     * AJAX: Delete a backup snapshot
     */
    public function ajax_delete_backup()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $filename = sanitize_file_name($_POST['filename'] ?? '');
        if (empty($filename)) {
            wp_send_json_error('No backup file specified.');
        }

        $res = MMN_BAP_Backup::delete_backup($filename);
        if (! empty($res['success'])) {
            $backups = MMN_BAP_Backup::list_backups();
            wp_send_json_success([
                'message' => $res['message'],
                'backups' => $backups,
            ]);
        } else {
            wp_send_json_error($res['message'] ?? 'Delete failed.');
        }
    }

    /**
     * AJAX: Download a backup file directly
     */
    public function ajax_download_backup()
    {
        check_admin_referer('mmn_bap_download_nonce');
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $filename = sanitize_file_name($_GET['file'] ?? '');
        if (empty($filename)) {
            wp_die('No file specified.');
        }

        $filepath = MMN_BAP_Backup::get_backup_dir() . '/' . $filename;
        if (! file_exists($filepath)) {
            wp_die('Backup file not found.');
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        exit;
    }

    /**
     * AJAX: Upload and restore backup JSON file
     */
    public function ajax_upload_backup()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (empty($_FILES['backup_file'])) {
            wp_send_json_error('No backup file uploaded.');
        }

        $res = MMN_BAP_Backup::import_from_upload($_FILES['backup_file']);
        if (! empty($res['success'])) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res['message'] ?? 'Failed to restore backup.');
        }
    }

    /**
     * AJAX: 1-Click URL Converter
     * Converts blog post URL to clean keyword slug and sets up 301 permanent redirect
     */
    public function ajax_convert_post_url()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
        }

        $post_id = (int) ($_POST['post_id'] ?? 0);
        $queue_id = (int) ($_POST['queue_id'] ?? 0);
        $raw_keyword = sanitize_text_field($_POST['keyword'] ?? '');

        if (! $post_id && $queue_id) {
            $item = MMN_BAP_Queue::get_item($queue_id);
            $post_id = (int) ($item['post_id'] ?? 0);
        }

        $post = $post_id ? get_post($post_id) : null;
        if (! $post) {
            wp_send_json_error(['message' => 'Post not found.']);
        }

        if (empty($raw_keyword)) {
            $raw_keyword = $post->post_title;
        }

        $new_slug = sanitize_title($raw_keyword);
        if (empty($new_slug)) {
            wp_send_json_error(['message' => 'Invalid keyword or slug provided.']);
        }

        $old_slug = $post->post_name;

        // Update post slug
        wp_update_post([
            'ID'        => $post->ID,
            'post_name' => $new_slug,
        ]);

        $new_url = home_url("/blogs/{$new_slug}/");

        // Save 301 redirect mapping if old slug differs
        if ($old_slug !== $new_slug) {
            $redirects = get_option('mmn_bap_301_redirects', []);
            if (! is_array($redirects)) {
                $redirects = [];
            }
            $redirects[$old_slug] = $new_slug;
            update_option('mmn_bap_301_redirects', $redirects);
        }

        // Update queue item if exists
        global $wpdb;
        $table = MMN_BAP_DB::table();
        $wpdb->update(
            $table,
            [
                'post_slug'     => $new_slug,
                'website_links' => $new_url,
            ],
            ['post_id' => $post->ID]
        );

        wp_send_json_success([
            'message'  => "URL updated to /blogs/{$new_slug}/ with 301 redirect!",
            'post_id'  => $post->ID,
            'old_slug' => $old_slug,
            'new_slug' => $new_slug,
            'new_url'  => $new_url,
        ]);
    }

    /**
     * AJAX: Auto-Fix All Blog Post Summaries
     * Cleans and updates post_excerpt with real, substantive summaries
     */
    public function ajax_fix_all_summaries()
    {
        check_ajax_referer('mmn_bap_admin_nonce', 'nonce');
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.']);
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();
        $items = $wpdb->get_results("SELECT id, post_id, keyword, content_html FROM {$table} WHERE post_id > 0 AND status = 'published'", ARRAY_A);

        $updated_count = 0;
        $samples = [];

        foreach ($items as $item) {
            $post_id = (int) $item['post_id'];
            $post = get_post($post_id);
            if (! $post) continue;

            $source = ! empty($item['content_html']) ? $item['content_html'] : $post->post_content;
            $clean_summary = MMN_BAP_Formatter::extract_clean_summary($source, $post->post_title, $item['keyword']);

            if (! empty($clean_summary)) {
                wp_update_post([
                    'ID'           => $post_id,
                    'post_excerpt' => $clean_summary,
                ]);

                // Also update Yoast meta description if generic
                $current_yoast = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
                if (empty($current_yoast) || strpos($current_yoast, 'eligibility, courses, admission process') !== false || strpos($current_yoast, 'eligibility, courses, selection process') !== false) {
                    update_post_meta($post_id, '_yoast_wpseo_metadesc', $clean_summary);
                }

                $updated_count++;
                if (count($samples) < 5) {
                    $samples[] = [
                        'title'   => $post->post_title,
                        'summary' => $clean_summary,
                    ];
                }
            }
        }

        wp_send_json_success([
            'message' => "Successfully cleaned and updated {$updated_count} post summaries!",
            'count'   => $updated_count,
            'samples' => $samples,
        ]);
    }

    /**
     * AJAX: AI-Based Blog Search (Public & Admin)
     */
    public static function ajax_ai_blog_search()
    {
        try {
            $query = sanitize_text_field($_REQUEST['q'] ?? $_REQUEST['query'] ?? $_REQUEST['s'] ?? '');
            if (empty($query) || strlen($query) < 2) {
                wp_send_json_success([
                    'query'     => $query,
                    'ai_answer' => '',
                    'count'     => 0,
                    'results'   => [],
                ]);
            }

            $q_clean = strtolower(trim($query));

            // 1. Generate Intelligent AI Direct Answer
            $ai_answer = self::generate_ai_quick_answer($q_clean);

            // 2. Query matching published posts
            $args = [
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => 12,
                's'              => $query,
            ];
            $posts_query = new WP_Query($args);
            $results = [];

            if ($posts_query->have_posts()) {
                while ($posts_query->have_posts()) {
                    $posts_query->the_post();
                    $pid = get_the_ID();
                    $thumb_id = get_post_thumbnail_id($pid);
                    $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'medium') : '';
                    $cats = get_the_category($pid);
                    $cat_name = ! empty($cats) ? $cats[0]->name : 'Guide';

                    $summary = get_the_excerpt($pid);
                    if (empty($summary) || strlen($summary) < 20) {
                        $summary = wp_trim_words(get_the_content(), 22);
                    }

                    $results[] = [
                        'id'        => $pid,
                        'title'     => get_the_title(),
                        'url'       => get_permalink($pid),
                        'thumbnail' => $thumb_url,
                        'category'  => $cat_name,
                        'summary'   => $summary,
                    ];
                }
                wp_reset_postdata();
            }

            // If standard search returned fewer than 3 posts, broaden search with queue keywords
            if (count($results) < 3) {
                global $wpdb;
                $table = MMN_BAP_DB::table();
                $like = '%' . $wpdb->esc_like($query) . '%';
                $extra_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT post_id, keyword, post_title, website_links FROM {$table} WHERE post_id > 0 AND status = 'published' AND (keyword LIKE %s OR post_title LIKE %s) LIMIT 8",
                    $like, $like
                ), ARRAY_A);

                $seen_ids = array_column($results, 'id');
                if (is_array($extra_rows)) {
                    foreach ($extra_rows as $row) {
                        $pid = (int) $row['post_id'];
                        if (in_array($pid, $seen_ids, true)) continue;

                        $post = get_post($pid);
                        if (! $post || $post->post_status !== 'publish') continue;

                        $thumb_id = get_post_thumbnail_id($pid);
                        $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'medium') : '';
                        $cats = get_the_category($pid);
                        $cat_name = ! empty($cats) ? $cats[0]->name : 'Guide';

                        $results[] = [
                            'id'        => $pid,
                            'title'     => $post->post_title,
                            'url'       => get_permalink($pid),
                            'thumbnail' => $thumb_url,
                            'category'  => $cat_name,
                            'summary'   => ! empty($post->post_excerpt) ? $post->post_excerpt : wp_trim_words($post->post_content, 22),
                        ];
                        $seen_ids[] = $pid;
                    }
                }
            }

            wp_send_json_success([
                'query'     => $query,
                'ai_answer' => $ai_answer,
                'count'     => count($results),
                'results'   => $results,
            ]);
        } catch (\Throwable $e) {
            wp_send_json_error([
                'message' => $e->getMessage(),
                'query'   => $query ?? '',
            ]);
        }
    }

    /**
     * Synthesize instant AI answer for maritime query
     */
    public static function generate_ai_quick_answer($query)
    {
        $q = strtolower(trim($query));

        if (preg_match('/(imu[- ]?cet|entrance|cutoff|syllabus|pattern|negative marking)/i', $q)) {
            return "IMU-CET 2026 is the national common entrance test for DNS, B.Sc Nautical Science, and B.Tech Marine Engineering. It features 200 MCQs (Maths, Physics, Chemistry, English, General Aptitude) with -0.25 negative marking. Target a rank under 1,500 for top IMU campuses and premier company sponsorship selection.";
        }

        if (preg_match('/(dns|sponsorship|anglo|synergy|fleet|great eastern|company test)/i', $q)) {
            return "DNS Sponsorship secures your placement with top shipping companies (Anglo-Eastern, Synergy, Fleet, Scorpio) before beginning pre-sea training. The selection stages include online aptitude & PCM tests, psychometric profiling, captain interview, and DG Shipping approved medical fitness.";
        }

        if (preg_match('/(salary|stipend|per month|earning|captain salary|cadet salary|dollar|pay)/i', $q)) {
            return "Merchant Navy salaries are rank-structured and 100% tax-free in India for seafarers maintaining NRI status (183+ days at sea). Deck Cadets start at \$350–\$700/mo, 3rd Officers make \$2,800–\$4,200/mo, while Captains and Chief Engineers earn \$10,000–\$15,500+/mo (₹8.5L–₹13L+/month).";
        }

        if (preg_match('/(eye|eyesight|vision|medical|fit|fitness|specs|glasses|color blind)/i', $q)) {
            return "DG Shipping mandates 6/6 unaided distance vision in each eye without glasses or contact lenses for Deck Officers (DNS and B.Sc Nautical Science), with zero tolerance for color blindness. Engine Department cadets require 6/12 unaided or 6/6 aided with glasses.";
        }

        if (preg_match('/(filter|drydock|buoy|buoyage|boiler|purifier|hull|valve|pump|generator|compressor|engine|turbine|steering|anchor|radar|gyro|gps|ais|sounding|crankshaft|propeller)/i', $q)) {
            return "In maritime engineering and navigation, " . esc_html($query) . " is a vital shipboard system governed by strict IMO, SOLAS, and classification society standards to ensure vessel safety, engine efficiency, and seaworthiness at sea.";
        }

        if (preg_match('/(gp rating|eto|gme|dme|btech|bsc|course|eligibility)/i', $q)) {
            return "Maritime programs require 10th pass for GP Rating (40% PCM & English), 12th PCM for DNS & B.Sc Nautical Science (min 60% PCM, 50% English), and B.E./B.Tech Mechanical/Electrical for GME and ETO certifications.";
        }

        return "Explore official DG Shipping guidelines, preparation roadmaps, and detailed analysis for " . esc_html($query) . " in the verified articles below.";
    }

    /**
     * Render AI Search Shortcode: [mmn_ai_blog_search]
     */
    public static function render_ai_search_shortcode($atts = [])
    {
        ob_start();
        ?>
        <style>
        /* Modern AI Search Bar & Pagination Styling */
        .mmn-ai-search-wrap {
            width: 100% !important;
            max-width: 920px !important;
            margin: 28px auto 36px auto !important;
            padding: 0 16px !important;
            box-sizing: border-box !important;
            position: relative !important;
            z-index: 100 !important;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
        }
        .mmn-ai-search-inner {
            background: #ffffff !important;
            border: 1.5px solid #e2e8f0 !important;
            border-radius: 20px !important;
            padding: 14px 18px !important;
            box-shadow: 0 10px 30px -5px rgba(11, 31, 74, 0.08), 0 2px 6px rgba(0, 0, 0, 0.03) !important;
            transition: all 0.25s ease !important;
            box-sizing: border-box !important;
        }
        .mmn-ai-search-inner:focus-within {
            border-color: #0B1F4A !important;
            box-shadow: 0 14px 35px -5px rgba(11, 31, 74, 0.14), 0 0 0 3px rgba(11, 31, 74, 0.12) !important;
        }
        .mmn-ai-search-bar {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            position: relative !important;
        }
        .mmn-ai-search-icon {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 36px !important;
            height: 36px !important;
            border-radius: 12px !important;
            background: linear-gradient(135deg, #0B1F4A 0%, #1e3a8a 100%) !important;
            color: #fbbf24 !important;
            font-size: 16px !important;
            font-weight: 800 !important;
            flex-shrink: 0 !important;
            box-shadow: 0 2px 6px rgba(11, 31, 74, 0.2) !important;
        }
        .mmn-ai-search-input {
            flex: 1 1 auto !important;
            border: none !important;
            background: transparent !important;
            padding: 8px 4px !important;
            font-size: 16px !important;
            font-weight: 500 !important;
            color: #0f172a !important;
            outline: none !important;
            box-shadow: none !important;
            min-width: 0 !important;
            height: auto !important;
            line-height: 1.4 !important;
        }
        .mmn-ai-search-input::placeholder {
            color: #94a3b8 !important;
            font-size: 15px !important;
        }
        .mmn-ai-search-clear {
            border: none !important;
            background: #f1f5f9 !important;
            color: #64748b !important;
            width: 28px !important;
            height: 28px !important;
            border-radius: 50% !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 13px !important;
            cursor: pointer !important;
            transition: all 0.2s !important;
            flex-shrink: 0 !important;
            padding: 0 !important;
        }
        .mmn-ai-search-clear:hover {
            background: #e2e8f0 !important;
            color: #0f172a !important;
        }
        .mmn-ai-search-submit {
            border: none !important;
            background: #0B1F4A !important;
            color: #ffffff !important;
            padding: 10px 22px !important;
            border-radius: 12px !important;
            font-size: 14.5px !important;
            font-weight: 700 !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
            white-space: nowrap !important;
            flex-shrink: 0 !important;
            box-shadow: 0 4px 12px rgba(11, 31, 74, 0.2) !important;
        }
        .mmn-ai-search-submit:hover {
            background: #1b3874 !important;
            transform: translateY(-1px) !important;
            box-shadow: 0 6px 16px rgba(11, 31, 74, 0.28) !important;
        }
        .mmn-ai-search-pills {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 8px !important;
            margin-top: 13px !important;
            padding-top: 12px !important;
            border-top: 1px solid #f1f5f9 !important;
        }
        .mmn-ai-pills-label {
            font-size: 11px !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.05em !important;
            color: #64748b !important;
            margin-right: 2px !important;
        }
        .mmn-ai-pill {
            border: 1px solid #e2e8f0 !important;
            background: #f8fafc !important;
            color: #334155 !important;
            padding: 5px 13px !important;
            border-radius: 9999px !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            transition: all 0.18s ease !important;
            white-space: nowrap !important;
            line-height: 1.3 !important;
        }
        .mmn-ai-pill:hover {
            background: #0B1F4A !important;
            border-color: #0B1F4A !important;
            color: #ffffff !important;
            transform: translateY(-1px) !important;
            box-shadow: 0 2px 8px rgba(11, 31, 74, 0.15) !important;
        }
        .mmn-ai-results-panel {
            position: absolute !important;
            top: calc(100% + 10px) !important;
            left: 16px !important;
            right: 16px !important;
            background: #ffffff !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 20px !important;
            box-shadow: 0 20px 45px -10px rgba(11, 31, 74, 0.22), 0 0 0 1px rgba(0, 0, 0, 0.04) !important;
            padding: 22px !important;
            z-index: 9999 !important;
            max-height: 82vh !important;
            overflow-y: auto !important;
            box-sizing: border-box !important;
        }
        .mmn-ai-results-head {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            margin-bottom: 16px !important;
            padding-bottom: 12px !important;
            border-bottom: 1px solid #f1f5f9 !important;
        }
        .mmn-ai-results-title {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
        }
        .mmn-ai-results-badge {
            font-size: 13px !important;
            font-weight: 700 !important;
            color: #0B1F4A !important;
            background: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            padding: 3px 10px !important;
            border-radius: 9999px !important;
        }
        .mmn-ai-results-count {
            font-size: 13px !important;
            font-weight: 600 !important;
            color: #64748b !important;
        }
        .mmn-ai-results-close {
            background: #f1f5f9 !important;
            border: none !important;
            width: 28px !important;
            height: 28px !important;
            border-radius: 50% !important;
            color: #64748b !important;
            font-size: 14px !important;
            cursor: pointer !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            transition: all 0.2s !important;
        }
        .mmn-ai-results-close:hover {
            background: #e2e8f0 !important;
            color: #0f172a !important;
        }
        .mmn-ai-answer-card {
            background: linear-gradient(135deg, #f0f7ff 0%, #e0f2fe 100%) !important;
            border: 1px solid #bae6fd !important;
            border-radius: 14px !important;
            padding: 16px 20px !important;
            margin-bottom: 20px !important;
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.08) !important;
        }
        .mmn-ai-answer-header {
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
            font-size: 13.5px !important;
            font-weight: 700 !important;
            color: #0369a1 !important;
            margin-bottom: 8px !important;
        }
        .mmn-ai-answer-text {
            font-size: 14px !important;
            line-height: 1.6 !important;
            color: #0f172a !important;
            margin: 0 !important;
        }
        .mmn-ai-articles-grid {
            display: grid !important;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)) !important;
            gap: 16px !important;
        }
        .mmn-ai-card {
            display: flex !important;
            flex-direction: column !important;
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 14px !important;
            padding: 14px !important;
            text-decoration: none !important;
            transition: all 0.2s ease !important;
            overflow: hidden !important;
        }
        .mmn-ai-card:hover {
            border-color: #0B1F4A !important;
            transform: translateY(-3px) !important;
            box-shadow: 0 10px 24px -5px rgba(11, 31, 74, 0.12) !important;
        }
        .mmn-ai-card-img {
            width: 100% !important;
            height: 125px !important;
            object-fit: cover !important;
            border-radius: 8px !important;
            margin-bottom: 10px !important;
        }
        .mmn-ai-card-cat {
            font-size: 11px !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.05em !important;
            color: #0284c7 !important;
            margin-bottom: 4px !important;
        }
        .mmn-ai-card-title {
            font-size: 14px !important;
            font-weight: 700 !important;
            color: #0B1F4A !important;
            margin: 0 0 6px 0 !important;
            line-height: 1.35 !important;
            display: -webkit-box !important;
            -webkit-line-clamp: 2 !important;
            -webkit-box-orient: vertical !important;
            overflow: hidden !important;
        }
        .mmn-ai-card-summary {
            font-size: 12px !important;
            color: #475569 !important;
            line-height: 1.45 !important;
            margin: 0 0 10px 0 !important;
            flex-grow: 1 !important;
            display: -webkit-box !important;
            -webkit-line-clamp: 2 !important;
            -webkit-box-orient: vertical !important;
            overflow: hidden !important;
        }
        .mmn-ai-card-action {
            font-size: 12.5px !important;
            font-weight: 700 !important;
            color: #2563eb !important;
            display: flex !important;
            align-items: center !important;
            gap: 4px !important;
        }
        .mmn-ai-card:hover .mmn-ai-card-action {
            color: #0B1F4A !important;
            text-decoration: underline !important;
        }

        /* ===== Modern Numbered Pagination ===== */
        .elementor-pagination,
        nav.elementor-pagination {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            flex-wrap: wrap !important;
            gap: 8px !important;
            margin: 45px auto 30px auto !important;
            padding: 12px 16px !important;
            width: 100% !important;
            max-width: 900px !important;
            box-sizing: border-box !important;
        }
        .elementor-pagination .page-numbers,
        nav.elementor-pagination .page-numbers {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            min-width: 42px !important;
            height: 42px !important;
            padding: 0 14px !important;
            border-radius: 12px !important;
            background: #ffffff !important;
            border: 1.5px solid #e2e8f0 !important;
            color: #1e293b !important;
            font-size: 14.5px !important;
            font-weight: 600 !important;
            text-decoration: none !important;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
            box-shadow: 0 2px 4px rgba(11, 31, 74, 0.04) !important;
            box-sizing: border-box !important;
            line-height: 1 !important;
        }
        .elementor-pagination a.page-numbers:hover,
        nav.elementor-pagination a.page-numbers:hover {
            background: #f8fafc !important;
            border-color: #0B1F4A !important;
            color: #0B1F4A !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 6px 14px rgba(11, 31, 74, 0.12) !important;
        }
        .elementor-pagination .page-numbers.current,
        nav.elementor-pagination .page-numbers.current,
        .elementor-pagination span.page-numbers.current {
            background: #0B1F4A !important;
            border-color: #0B1F4A !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            box-shadow: 0 6px 16px rgba(11, 31, 74, 0.25) !important;
            cursor: default !important;
            transform: none !important;
        }
        .elementor-pagination .page-numbers.prev,
        .elementor-pagination .page-numbers.next,
        nav.elementor-pagination .page-numbers.prev,
        nav.elementor-pagination .page-numbers.next {
            font-weight: 700 !important;
            font-size: 13.5px !important;
            padding: 0 16px !important;
        }
        .elementor-pagination span.page-numbers.prev,
        .elementor-pagination span.page-numbers.next,
        nav.elementor-pagination span.page-numbers.prev,
        nav.elementor-pagination span.page-numbers.next {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
            background: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
            box-shadow: none !important;
            color: #94a3b8 !important;
        }

        @media (max-width: 640px) {
            .mmn-ai-search-wrap {
                margin: 18px auto 24px auto !important;
                padding: 0 10px !important;
            }
            .mmn-ai-search-inner {
                padding: 10px 14px !important;
                border-radius: 16px !important;
            }
            .mmn-ai-search-input {
                font-size: 14.5px !important;
            }
            .mmn-ai-search-submit {
                padding: 8px 14px !important;
                font-size: 13px !important;
            }
            .mmn-ai-results-panel {
                left: 8px !important;
                right: 8px !important;
                padding: 14px !important;
            }
            .mmn-ai-articles-grid {
                grid-template-columns: 1fr !important;
            }
            .elementor-pagination .page-numbers,
            nav.elementor-pagination .page-numbers {
                min-width: 36px !important;
                height: 36px !important;
                padding: 0 10px !important;
                font-size: 13.5px !important;
                border-radius: 8px !important;
            }
        }
        </style>

        <div class="mmn-ai-search-wrap" id="mmn-ai-search-wrap">
            <div class="mmn-ai-search-inner">
                <div class="mmn-ai-search-bar">
                    <span class="mmn-ai-search-icon">✦</span>
                    <input type="text" class="mmn-ai-search-input" id="mmn-ai-search-input" placeholder="Search 100+ maritime guides, IMU-CET, sponsorships, or ask AI..." autocomplete="off">
                    <button type="button" class="mmn-ai-search-clear" id="mmn-ai-search-clear" style="display:none;" aria-label="Clear search">✕</button>
                    <button type="button" class="mmn-ai-search-submit" id="mmn-ai-search-submit">Search</button>
                </div>
                <div class="mmn-ai-search-pills">
                    <span class="mmn-ai-pills-label">⚡ Quick Topics:</span>
                    <button type="button" class="mmn-ai-pill" data-query="IMU-CET 2026">IMU-CET 2026</button>
                    <button type="button" class="mmn-ai-pill" data-query="DNS Sponsorship">DNS Sponsorship</button>
                    <button type="button" class="mmn-ai-pill" data-query="Merchant Navy Salary">Salary Breakdown</button>
                    <button type="button" class="mmn-ai-pill" data-query="Eyesight Rules">Eyesight 6/6</button>
                    <button type="button" class="mmn-ai-pill" data-query="IALA Buoyage System">IALA Buoyage</button>
                    <button type="button" class="mmn-ai-pill" data-query="Duplex Filter">Duplex Filter</button>
                    <button type="button" class="mmn-ai-pill" data-query="GP Rating">GP Rating</button>
                </div>
            </div>

            <!-- AI Live Results Floating Panel -->
            <div class="mmn-ai-results-panel" id="mmn-ai-results-panel" style="display:none;">
                <div class="mmn-ai-results-head">
                    <div class="mmn-ai-results-title">
                        <span class="mmn-ai-results-badge">✦ MMN AI Search</span>
                        <span class="mmn-ai-results-count" id="mmn-ai-results-count"></span>
                    </div>
                    <button type="button" class="mmn-ai-results-close" id="mmn-ai-results-close">✕</button>
                </div>

                <!-- AI Quick Answer Card -->
                <div class="mmn-ai-answer-card" id="mmn-ai-answer-card" style="display:none;">
                    <div class="mmn-ai-answer-header">
                        <span class="mmn-ai-sparkle">✦</span>
                        <b>AI Direct Overview</b>
                    </div>
                    <p class="mmn-ai-answer-text" id="mmn-ai-answer-text"></p>
                </div>

                <!-- Articles Grid / List -->
                <div class="mmn-ai-articles-grid" id="mmn-ai-articles-grid"></div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

}
