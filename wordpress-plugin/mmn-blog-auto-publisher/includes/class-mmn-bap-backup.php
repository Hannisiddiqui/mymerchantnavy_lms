<?php
/**
 * Database & Content Backup Engine for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Backup
{
    const BACKUP_DIR_NAME = 'mmn-bap-backups';

    /**
     * Get or create secure backup storage directory
     */
    public static function get_backup_dir()
    {
        $upload_dir = wp_upload_dir();
        $dir = $upload_dir['basedir'] . '/' . self::BACKUP_DIR_NAME;
        if (! file_exists($dir)) {
            wp_mkdir_p($dir);

            // Secure directory against direct HTTP access
            $htaccess = $dir . '/.htaccess';
            if (! file_exists($htaccess)) {
                @file_put_contents($htaccess, "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
            }

            $index = $dir . '/index.php';
            if (! file_exists($index)) {
                @file_put_contents($index, "<?php\n// Silence is golden.\n");
            }
        }
        return $dir;
    }

    /**
     * Create a complete JSON snapshot of queue, settings, and linked post metadata
     *
     * @param string $reason Brief note describing why snapshot was created
     * @return array
     */
    public static function create_snapshot($reason = 'Manual backup')
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        // 1. Fetch all queue rows
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY sheet_row ASC, id ASC", ARRAY_A);
        if (! is_array($rows)) {
            $rows = [];
        }

        // 2. Fetch all plugin options
        $options = [
            'mmn_bap_sheet_url'                => get_option('mmn_bap_sheet_url', ''),
            'mmn_bap_sheet_webhook_url'        => get_option('mmn_bap_sheet_webhook_url', ''),
            'mmn_bap_unsplash_access_key'      => get_option('mmn_bap_unsplash_access_key', ''),
            'mmn_bap_default_status'           => get_option('mmn_bap_default_status', 'publish'),
            'mmn_bap_wpforms_id'               => get_option('mmn_bap_wpforms_id', 6434),
            'mmn_bap_default_author'           => get_option('mmn_bap_default_author', 1),
            'mmn_bap_master_layout_post_id'    => get_option('mmn_bap_master_layout_post_id', 7800),
            'mmn_bap_auto_apply_master_layout' => get_option('mmn_bap_auto_apply_master_layout', '1'),
            'mmn_bap_auto_convert_webp'        => get_option('mmn_bap_auto_convert_webp', '1'),
            'mmn_bap_auto_convert_avif'        => get_option('mmn_bap_auto_convert_avif', '1'),
            'mmn_bap_image_max_width'          => get_option('mmn_bap_image_max_width', '1200'),
            'mmn_bap_image_quality'            => get_option('mmn_bap_image_quality', '82'),
            'mmn_bap_delete_orig_jpegs'        => get_option('mmn_bap_delete_orig_jpegs', '0'),
            'mmn_bap_default_watermark_text'   => get_option('mmn_bap_default_watermark_text', '© MyMerchantNavy.com'),
        ];

        // 3. Collect linked post details for published articles
        $posts_snapshot = [];
        foreach ($rows as $r) {
            $pid = (int) ($r['post_id'] ?? 0);
            if ($pid > 0 && ($p = get_post($pid))) {
                $posts_snapshot[$pid] = [
                    'post_title'   => $p->post_title,
                    'post_name'    => $p->post_name,
                    'post_status'  => $p->post_status,
                    'post_content' => $p->post_content,
                    'thumb_id'     => get_post_thumbnail_id($pid),
                ];
            }
        }

        $timestamp = time();
        $date_str  = gmdate('Ymd-His', $timestamp);
        $rand      = substr(md5(uniqid((string) mt_rand(), true)), 0, 6);
        $filename  = "snapshot-{$date_str}-{$rand}.json";
        $filepath  = self::get_backup_dir() . '/' . $filename;

        $payload = [
            'generator'      => 'MMN Blog Auto Publisher',
            'version'        => defined('MMN_BAP_VERSION') ? MMN_BAP_VERSION : '2.0.0',
            'timestamp'      => $timestamp,
            'date_formatted' => gmdate('Y-m-d H:i:s T', $timestamp),
            'reason'         => sanitize_text_field($reason),
            'total_items'    => count($rows),
            'options'        => $options,
            'queue_items'    => $rows,
            'posts_snapshot' => $posts_snapshot,
        ];

        $json_data = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $written   = @file_put_contents($filepath, $json_data);

        if (! $written) {
            return [
                'success' => false,
                'message' => 'Could not write backup snapshot file to disk. Check uploads directory permissions.',
            ];
        }

        return [
            'success'        => true,
            'filename'       => $filename,
            'filepath'       => $filepath,
            'size_kb'        => round(strlen($json_data) / 1024, 2),
            'total_items'    => count($rows),
            'published'      => count($posts_snapshot),
            'date_formatted' => gmdate('M j, Y g:i A', $timestamp),
            'reason'         => $reason,
        ];
    }

    /**
     * List all available backup snapshots
     *
     * @return array
     */
    public static function list_backups()
    {
        $dir = self::get_backup_dir();
        $files = glob($dir . '/snapshot-*.json');
        if (! $files) {
            return [];
        }

        $list = [];
        foreach ($files as $file) {
            $filename = basename($file);
            $size_kb  = round(filesize($file) / 1024, 1);
            $mtime    = filemtime($file);

            // Read header info without parsing huge contents
            $header = self::read_snapshot_header($file);

            $list[] = [
                'filename'       => $filename,
                'size_kb'        => $size_kb,
                'timestamp'      => $mtime,
                'date_formatted' => gmdate('M j, Y g:i A', $mtime),
                'reason'         => $header['reason'] ?? 'Manual backup',
                'total_items'    => $header['total_items'] ?? 0,
                'version'        => $header['version'] ?? '2.0.0',
            ];
        }

        // Sort newest first
        usort($list, function ($a, $b) {
            return $b['timestamp'] - $a['timestamp'];
        });

        return $list;
    }

    /**
     * Read metadata header from backup file quickly
     */
    private static function read_snapshot_header($file)
    {
        $fh = @fopen($file, 'r');
        if (! $fh) {
            return [];
        }
        $chunk = fread($fh, 2048);
        fclose($fh);

        $data = [];
        if (preg_match('/"reason"\s*:\s*"([^"]+)"/', $chunk, $m)) {
            $data['reason'] = $m[1];
        }
        if (preg_match('/"total_items"\s*:\s*(\d+)/', $chunk, $m)) {
            $data['total_items'] = (int) $m[1];
        }
        if (preg_match('/"version"\s*:\s*"([^"]+)"/', $chunk, $m)) {
            $data['version'] = $m[1];
        }
        return $data;
    }

    /**
     * Restore database queue and options from a backup snapshot
     *
     * @param string $filename
     * @param bool   $restore_live_posts
     * @return array
     */
    public static function restore_snapshot($filename, $restore_live_posts = true)
    {
        $clean_name = basename($filename);
        $filepath = self::get_backup_dir() . '/' . $clean_name;

        if (! file_exists($filepath)) {
            return ['success' => false, 'message' => "Backup file '{$clean_name}' not found."];
        }

        $raw = file_get_contents($filepath);
        $data = json_decode($raw, true);
        if (! is_array($data) || empty($data['queue_items'])) {
            return ['success' => false, 'message' => 'Invalid backup format or empty queue items.'];
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();

        // 1. Create safety snapshot of CURRENT state before restoring, so user can undo!
        self::create_snapshot("Auto-backup before restoring {$clean_name}");

        // 2. Restore options
        if (! empty($data['options']) && is_array($data['options'])) {
            foreach ($data['options'] as $key => $val) {
                update_option($key, $val);
            }
        }

        // 3. Clear and restore queue items
        $wpdb->query("TRUNCATE TABLE {$table}");
        $restored_count = 0;

        foreach ($data['queue_items'] as $item) {
            unset($item['id']); // allow auto-increment or keep structure
            $wpdb->insert($table, $item);
            $restored_count++;
        }

        // 4. Optionally restore live WordPress post content snapshots
        $posts_restored = 0;
        if ($restore_live_posts && ! empty($data['posts_snapshot']) && is_array($data['posts_snapshot'])) {
            foreach ($data['posts_snapshot'] as $pid => $pdata) {
                $pid = (int) $pid;
                if ($pid > 0 && get_post($pid)) {
                    wp_update_post([
                        'ID'           => $pid,
                        'post_title'   => $pdata['post_title'],
                        'post_content' => $pdata['post_content'],
                    ]);
                    $posts_restored++;
                }
            }
            if (class_exists("\Elementor\Plugin")) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
        }

        return [
            'success'        => true,
            'message'        => sprintf('Successfully restored %d articles (%d live posts) from backup snapshot!', $restored_count, $posts_restored),
            'restored_count' => $restored_count,
            'posts_restored' => $posts_restored,
        ];
    }

    /**
     * Delete a backup snapshot
     */
    public static function delete_backup($filename)
    {
        $clean_name = basename($filename);
        $filepath = self::get_backup_dir() . '/' . $clean_name;

        if (file_exists($filepath) && is_file($filepath)) {
            @unlink($filepath);
            return ['success' => true, 'message' => "Backup '{$clean_name}' deleted."];
        }
        return ['success' => false, 'message' => 'Backup file not found.'];
    }

    /**
     * Import a backup from an uploaded JSON file
     */
    public static function import_from_upload($uploaded_file)
    {
        if (empty($uploaded_file['tmp_name']) || ! file_exists($uploaded_file['tmp_name'])) {
            return ['success' => false, 'message' => 'No file uploaded.'];
        }

        $raw = file_get_contents($uploaded_file['tmp_name']);
        $data = json_decode($raw, true);
        if (! is_array($data) || empty($data['queue_items'])) {
            return ['success' => false, 'message' => 'Uploaded file is not a valid MMN Publisher JSON backup.'];
        }

        // Save into backups folder
        $timestamp = time();
        $date_str  = gmdate('Ymd-His', $timestamp);
        $filename  = "snapshot-imported-{$date_str}.json";
        $filepath  = self::get_backup_dir() . '/' . $filename;

        file_put_contents($filepath, $raw);

        // Restore immediately
        return self::restore_snapshot($filename, true);
    }
}
