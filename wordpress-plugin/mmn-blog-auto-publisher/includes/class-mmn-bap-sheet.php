<?php
/**
 * Google Sheet Parser & Two-Way Synchronizer for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Sheet
{
    const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/1PmpO1rq4T6ABJ1vSuRHChmKTTcf1jwLQXzyUEF_jJQM/export?format=csv&gid=335954842';

    /**
     * Normalize any Google Sheets URL (edit, view, with or without gid/fragment) to direct CSV export URL
     *
     * @param string $url
     * @return string
     */
    public static function normalize_sheet_url($url)
    {
        $url = trim((string) $url);
        if (empty($url)) {
            return self::DEFAULT_SHEET_URL;
        }

        if (strpos($url, 'export?format=csv') !== false) {
            return $url;
        }

        if (preg_match('~/d/([a-zA-Z0-9_-]+)~', $url, $m)) {
            $sheet_id = $m[1];
            $gid = '';
            if (preg_match('~[?&#]gid=([0-9]+)~i', $url, $gm)) {
                $gid = $gm[1];
            }
            if (! empty($gid)) {
                return "https://docs.google.com/spreadsheets/d/{$sheet_id}/export?format=csv&gid={$gid}";
            }
            return "https://docs.google.com/spreadsheets/d/{$sheet_id}/export?format=csv";
        }

        return $url;
    }

    /**
     * Extract Google Sheet alphanumeric ID from URL
     */
    public static function extract_sheet_id($url)
    {
        if (preg_match('~/d/([a-zA-Z0-9_-]+)~', (string) $url, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * Extract GID (tab ID) from Google Sheet URL
     */
    public static function extract_gid($url)
    {
        if (preg_match('~[?&#]gid=([0-9]+)~i', (string) $url, $gm)) {
            return $gm[1];
        }
        return '';
    }

    /**
     * Get configured Google Sheet CSV URL
     */
    public static function get_sheet_url()
    {
        $url = get_option('mmn_bap_sheet_url', '');
        if (empty($url)) {
            $url = self::DEFAULT_SHEET_URL;
        }

        return self::normalize_sheet_url($url);
    }

    /**
     * Get Google Sheet Apps Script Webhook URL
     */
    public static function get_webhook_url()
    {
        return trim(get_option('mmn_bap_sheet_webhook_url', ''));
    }

    /**
     * Check if automatic sync of live links on publish is enabled
     */
    public static function is_auto_sync_enabled()
    {
        return (bool) get_option('mmn_bap_auto_sync_links', 1);
    }

    /**
     * Fetch & parse CSV from URL
     */
    public static function sync_from_url($custom_url = '')
    {
        $url = ! empty($custom_url) ? self::normalize_sheet_url($custom_url) : self::get_sheet_url();

        $response = wp_remote_get($url, [
            'timeout'     => 25,
            'redirection' => 5,
            'sslverify'   => false,
            'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => 'Failed to reach Google Sheet: ' . $response->get_error_message(),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return [
                'success' => false,
                'message' => 'Google Sheet returned HTTP code ' . $code . '. Please ensure sheet sharing is set to Anyone with link can view.',
            ];
        }

        $csv_data = wp_remote_retrieve_body($response);
        return self::import_csv_string($csv_data);
    }

    /**
     * Parse raw CSV string and update queue
     */
    public static function import_csv_string($csv_string)
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $csv_string));
        if (empty($lines)) {
            return ['success' => false, 'message' => 'Empty CSV content.'];
        }

        $header = str_getcsv(array_shift($lines));
        if (! is_array($header)) {
            return ['success' => false, 'message' => 'Invalid CSV header format.'];
        }

        $header_map = [];
        foreach ($header as $idx => $col) {
            $col_norm = strtolower(trim($col));
            if (strpos($col_norm, 'keyword') !== false) {
                $header_map['keyword'] = $idx;
            } elseif (strpos($col_norm, 'article') !== false || strpos($col_norm, 'doc') !== false) {
                $header_map['doc_url'] = $idx;
            } elseif (strpos($col_norm, 'date') !== false) {
                $header_map['target_date'] = $idx;
            } elseif (strpos($col_norm, 'search') !== false) {
                $header_map['est_searches'] = $idx;
            } elseif (strpos($col_norm, 'website') !== false || strpos($col_norm, 'live') !== false || strpos($col_norm, 'link') !== false) {
                $header_map['website_links'] = $idx;
            }
        }

        if (! isset($header_map['keyword']) || ! isset($header_map['doc_url'])) {
            return ['success' => false, 'message' => 'CSV must contain "Keyword" and "Article link" columns.'];
        }

        MMN_BAP_DB::maybe_upgrade();

        $imported = 0;
        $updated = 0;
        $sheet_row_num = 1; // Header was row 1

        foreach ($lines as $line) {
            $sheet_row_num++;
            if (trim($line) === '') {
                continue;
            }
            $row = str_getcsv($line);
            if (! is_array($row) || count($row) <= max($header_map)) {
                continue;
            }

            $keyword = sanitize_text_field($row[$header_map['keyword']] ?? '');
            $doc_url = esc_url_raw($row[$header_map['doc_url']] ?? '');

            // Only process rows that have a Google Docs link
            if (empty($keyword) || strpos($doc_url, 'docs.google.com/document') === false) {
                continue;
            }

            $target_date = isset($header_map['target_date']) ? sanitize_text_field($row[$header_map['target_date']] ?? '') : null;
            if (empty($target_date) || '0000-00-00' === $target_date || strtotime($target_date) === false) {
                $target_date = null;
            }

            $est_searches = isset($header_map['est_searches']) ? sanitize_text_field($row[$header_map['est_searches']] ?? '') : '';
            $website_links = isset($header_map['website_links']) ? esc_url_raw($row[$header_map['website_links']] ?? '') : '';

            $doc_id = '';
            if (preg_match('#/document(?:/u/\d+)?/d/([a-zA-Z0-9_-]+)#', $doc_url, $m)) {
                $doc_id = $m[1];
            }

            $cat_id = MMN_BAP_Queue::detect_category_id($keyword);

            // 1. Try finding existing queue item by sheet_row
            $existing_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE sheet_row = %d",
                $sheet_row_num
            ));

            // 2. If not found by sheet_row, match unassigned legacy row by keyword and doc_url
            if (! $existing_id) {
                $existing_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$table} WHERE keyword = %s AND doc_url = %s AND (sheet_row IS NULL OR sheet_row = 0) LIMIT 1",
                    $keyword,
                    $doc_url
                ));
            }

            // 3. Fallback: match by keyword where sheet_row is NULL
            if (! $existing_id) {
                $existing_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$table} WHERE keyword = %s AND (sheet_row IS NULL OR sheet_row = 0) LIMIT 1",
                    $keyword
                ));
            }

            if ($existing_id) {
                $existing_row = MMN_BAP_Queue::get_item($existing_id);
                $update_data = [
                    'sheet_row'    => $sheet_row_num,
                    'keyword'      => $keyword,
                    'doc_url'      => $doc_url,
                    'doc_id'       => $doc_id,
                    'target_date'  => $target_date,
                    'est_searches' => $est_searches,
                ];

                // Check if WordPress already has a matching published post
                if (empty($existing_row['post_id'])) {
                    $matching_post_id = MMN_BAP_Queue::find_matching_post($keyword);
                    if ($matching_post_id) {
                        $update_data['post_id']       = $matching_post_id;
                        $update_data['post_title']    = get_the_title($matching_post_id);
                        $update_data['post_slug']     = get_post_field('post_name', $matching_post_id);
                        $update_data['status']        = 'published';
                        $update_data['published_at']  = get_post_field('post_date', $matching_post_id);
                        $update_data['website_links'] = get_permalink($matching_post_id);
                    }
                }

                // Only overwrite website_links if not already populated locally
                if (! empty($website_links) && empty($existing_row['website_links'])) {
                    $update_data['website_links'] = $website_links;
                }
                $wpdb->update($table, $update_data, ['id' => $existing_id]);
                $updated++;
            } else {
                $matching_post_id = MMN_BAP_Queue::find_matching_post($keyword);
                $title = ucwords($keyword) . ': Complete Guide (2026-27)';
                $metadesc = "Complete guide to {$keyword} — eligibility, courses, selection process, salary, and career growth in Merchant Navy.";

                $live_url = $matching_post_id ? get_permalink($matching_post_id) : $website_links;

                $wpdb->insert(
                    $table,
                    [
                        'sheet_row'     => $sheet_row_num,
                        'keyword'       => $keyword,
                        'doc_url'       => $doc_url,
                        'doc_id'        => $doc_id,
                        'target_date'   => $target_date,
                        'est_searches'  => $est_searches,
                        'website_links' => $live_url,
                        'post_id'       => $matching_post_id ?: null,
                        'post_title'    => $matching_post_id ? get_the_title($matching_post_id) : $title,
                        'post_slug'     => $matching_post_id ? get_post_field('post_name', $matching_post_id) : sanitize_title($keyword),
                        'status'        => $matching_post_id ? 'published' : 'pending',
                        'seo_focuskw'   => $keyword,
                        'seo_title'     => $title,
                        'seo_metadesc'  => $metadesc,
                        'category_id'   => $cat_id,
                        'published_at'  => $matching_post_id ? get_post_field('post_date', $matching_post_id) : null,
                    ]
                );
                $imported++;
            }
        }

        $total_in_queue = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");

        return [
            'success'  => true,
            'message'  => sprintf('Synced successfully: %d newly imported, %d updated. Total articles in queue: %d.', $imported, $updated, $total_in_queue),
            'imported' => $imported,
            'updated'  => $updated,
            'total'    => $total_in_queue,
        ];
    }

    /**
     * Push a single live link to Google Sheet Webhook
     *
     * @param string $keyword
     * @param string $live_url
     * @return array
     */
    public static function push_single_link($keyword, $live_url)
    {
        return self::push_batch_links([
            ['keyword' => $keyword, 'live_url' => $live_url],
        ]);
    }

    /**
     * Send HTTP POST to Google Apps Script Webhook and handle 302 redirects properly
     * Google Web Apps redirect POST requests with 302 to script.googleusercontent.com/macros/echo
     * which MUST be followed with GET. CURLOPT_POSTREDIR = 0 ensures 302 is followed with GET.
     *
     * @param string $webhook_url
     * @param array $payload
     * @return array
     */
    public static function call_webhook($webhook_url, $payload)
    {
        $json_payload = wp_json_encode($payload);

        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $webhook_url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Accept: application/json',
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_POSTREDIR, 0); // Follow 302 using GET method for Google echo server
            curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 35);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);

            if ($err) {
                return ['success' => false, 'code' => 0, 'error' => 'cURL connection error: ' . $err];
            }

            $data = json_decode($body, true);
            return [
                'success' => ($code >= 200 && $code < 300 && is_array($data) && ! empty($data['success'])),
                'code'    => $code,
                'data'    => $data,
                'raw'     => $body,
            ];
        }

        // Fallback for environments where curl is unavailable
        $resp = wp_remote_post($webhook_url, [
            'method'      => 'POST',
            'timeout'     => 30,
            'redirection' => 0,
            'blocking'    => true,
            'headers'     => ['Content-Type' => 'application/json'],
            'body'        => $json_payload,
            'sslverify'   => false,
        ]);

        if (is_wp_error($resp)) {
            return ['success' => false, 'code' => 0, 'error' => $resp->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($resp);
        if ($code === 302 || $code === 301) {
            $redir = wp_remote_retrieve_header($resp, 'location');
            if ($redir) {
                $get_resp = wp_remote_get($redir, ['timeout' => 30, 'sslverify' => false]);
                if (! is_wp_error($get_resp)) {
                    $body = wp_remote_retrieve_body($get_resp);
                    $data = json_decode($body, true);
                    return [
                        'success' => (is_array($data) && ! empty($data['success'])),
                        'code'    => wp_remote_retrieve_response_code($get_resp),
                        'data'    => $data,
                        'raw'     => $body,
                    ];
                }
            }
        }

        $body = wp_remote_retrieve_body($resp);
        $data = json_decode($body, true);
        return [
            'success' => ($code >= 200 && $code < 300 && is_array($data) && ! empty($data['success'])),
            'code'    => $code,
            'data'    => $data,
            'raw'     => $body,
        ];
    }

    /**
     * Push batch of updates to Google Apps Script Webhook
     *
     * @param array $updates Array of ['keyword' => '...', 'live_url' => '...']
     * @return array
     */
    public static function push_batch_links($updates)
    {
        if (empty($updates)) {
            return [
                'success' => true,
                'message' => 'No links to update.',
                'updated' => 0,
            ];
        }

        // 1. Try Google Apps Script Webhook
        $webhook_url = self::get_webhook_url();
        if (! empty($webhook_url)) {
            $sheet_url = self::get_sheet_url();
            $sheet_id  = self::extract_sheet_id($sheet_url);
            $gid       = self::extract_gid($sheet_url);

            $payload = [
                'action'         => 'batch_update_links',
                'timestamp'      => current_time('mysql'),
                'spreadsheet_id' => $sheet_id,
                'gid'            => $gid,
                'sheet_url'      => $sheet_url,
                'updates'        => $updates,
            ];

            $res = self::call_webhook($webhook_url, $payload);
            if ($res['success']) {
                $count = (int) ($res['data']['updated_count'] ?? count($updates));
                return [
                    'success' => true,
                    'message' => sprintf('Successfully updated %d links in Google Sheet.', $count),
                    'updated' => $count,
                    'data'    => $res['data'],
                ];
            } else {
                $err_msg = ! empty($res['data']['error']) ? $res['data']['error'] : (! empty($res['error']) ? $res['error'] : 'Webhook returned HTTP ' . ($res['code'] ?? '0'));
                return [
                    'success' => false,
                    'message' => 'Google Sheet Webhook: ' . $err_msg,
                    'raw'     => $res['raw'] ?? '',
                ];
            }
        }

        // 2. Try Google Service Account API if configured
        $creds_json = get_option('mmn_bap_google_credentials_json', '');
        if (! empty($creds_json)) {
            $sa_res = self::push_via_service_account($updates, $creds_json);
            if ($sa_res['success']) {
                return $sa_res;
            }
        }

        return [
            'success'        => false,
            'webhook_needed' => true,
            'message'        => 'Google Sheet Webhook URL is not configured. To automatically write live links to your Google Sheet: Deploy the Apps Script from Settings (2 mins) or download the updated CSV using "Export CSV".',
        ];
    }

    /**
     * Push live links via Google Service Account API v4
     */
    public static function push_via_service_account($updates, $creds_json)
    {
        $creds = json_decode($creds_json, true);
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            return ['success' => false, 'message' => 'Invalid Service Account JSON.'];
        }

        $token = MMN_BAP_Doc_Fetcher::get_service_account_token($creds);
        if (! $token) {
            return ['success' => false, 'message' => 'Failed to obtain Google OAuth access token.'];
        }

        $sheet_url = self::get_sheet_url();
        if (! preg_match('~/d/([a-zA-Z0-9_-]+)~', $sheet_url, $m)) {
            return ['success' => false, 'message' => 'Could not determine Spreadsheet ID.'];
        }
        $spreadsheet_id = $m[1];

        // Format batch data for Google Sheets API v4
        $data = [];
        foreach ($updates as $u) {
            $row = (int) ($u['row'] ?? 0);
            if ($row >= 2 && ! empty($u['live_url'])) {
                $data[] = [
                    'range'  => 'Sheet1!E' . $row,
                    'values' => [[$u['live_url']]],
                ];
            }
        }

        if (empty($data)) {
            return ['success' => false, 'message' => 'No row-indexed links to update via API.'];
        }

        $api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values:batchUpdate";
        $response = wp_remote_post($api_url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'valueInputOption' => 'USER_ENTERED',
                'data'             => $data,
            ]),
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code >= 200 && $code < 300) {
            return [
                'success' => true,
                'message' => sprintf('Updated %d links in Google Sheet via Google Service Account API.', count($data)),
                'updated' => count($data),
            ];
        }

        return [
            'success' => false,
            'message' => 'Google Sheets API returned HTTP ' . $code . ': ' . wp_remote_retrieve_body($response),
        ];
    }

    /**
     * Synchronize all published posts to the Google Sheet
     *
     * @return array
     */
    public static function sync_all_published_links()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        // 1. Fetch all items that have a post_id
        $items = $wpdb->get_results(
            "SELECT id, sheet_row, keyword, post_id, website_links FROM {$table} WHERE post_id IS NOT NULL AND post_id > 0",
            ARRAY_A
        );

        if (empty($items)) {
            return [
                'success' => false,
                'message' => 'No published articles found in the queue.',
            ];
        }

        $updates = [];
        $local_updated = 0;

        foreach ($items as $item) {
            $post_id = (int) $item['post_id'];
            $status = get_post_status($post_id);

            // Only sync live published posts
            if ('publish' !== $status) {
                continue;
            }

            $live_url = get_permalink($post_id);
            if (! empty($live_url)) {
                // Update local database column if changed
                if ($item['website_links'] !== $live_url) {
                    $wpdb->update($table, ['website_links' => $live_url], ['id' => $item['id']]);
                    $local_updated++;
                }

                $updates[] = [
                    'row'      => (int) ($item['sheet_row'] ?? 0),
                    'keyword'  => $item['keyword'],
                    'live_url' => $live_url,
                ];
            }
        }

        $webhook_url = self::get_webhook_url();

        if (empty($webhook_url)) {
            return [
                'success'       => true,
                'webhook_set'   => false,
                'count'         => count($updates),
                'local_updated' => $local_updated,
                'message'       => sprintf(
                    'Updated %d live blog links locally! To push these directly to your live Google Sheet row by row, add your Google Apps Script Webhook URL in Settings.',
                    count($updates)
                ),
            ];
        }

        // Push directly to Google Sheet
        $push_res = self::push_batch_links($updates);
        $push_res['count'] = count($updates);
        $push_res['local_updated'] = $local_updated;
        return $push_res;
    }

    /**
     * Test Webhook Connection
     *
     * @param string $custom_url
     * @return array
     */
    public static function test_webhook_connection($custom_url = '')
    {
        $url = ! empty($custom_url) ? trim($custom_url) : self::get_webhook_url();
        if (empty($url)) {
            return ['success' => false, 'message' => 'Please provide a Webhook URL to test.'];
        }

        $response = wp_remote_get($url, [
            'timeout'     => 15,
            'redirection' => 5,
            'sslverify'   => false,
        ]);

        if (is_wp_error($response)) {
            return ['success' => false, 'message' => 'Connection failed: ' . $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code >= 200 && $code < 300) {
            return [
                'success' => true,
                'message' => 'Connection verified successfully! Google Sheet Webhook is active and responding (HTTP ' . $code . ').',
                'body'    => $body,
            ];
        }

        return [
            'success' => false,
            'message' => 'Webhook responded with HTTP code ' . $code . '. Please ensure Apps Script deployment access is set to "Anyone".',
        ];
    }

    /**
     * Generate & stream updated CSV containing live links
     */
    public static function export_csv_with_live_links()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $rows = $wpdb->get_results(
            "SELECT sheet_row, keyword, doc_url, target_date, est_searches, post_id, website_links FROM {$table} ORDER BY COALESCE(sheet_row, id) ASC",
            ARRAY_A
        );

        $filename = 'mmn-articles-with-live-links-' . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel / Google Sheets
        fputs($out, "\xEF\xBB\xBF");

        // Write Header matching Google Sheet format
        fputcsv($out, ['Keyword', 'Article link', 'Date published', 'Est. monthly searches', 'Website Links']);

        foreach ($rows as $r) {
            $post_id = (int) ($r['post_id'] ?? 0);
            $live_url = '';
            if ($post_id > 0 && 'publish' === get_post_status($post_id)) {
                $live_url = get_permalink($post_id);
            } elseif (! empty($r['website_links'])) {
                $live_url = $r['website_links'];
            }

            fputcsv($out, [
                $r['keyword'],
                $r['doc_url'],
                $r['target_date'] ?? '',
                $r['est_searches'] ?? '',
                $live_url,
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Copy-paste ready Google Apps Script Template
     * Handles BOTH: Two-way Google Sheet live link writing + Private Google Docs HTML fetching
     */
    public static function get_apps_script_template()
    {
        return <<<'JS'
/**
 * MMN Blog Auto Publisher — Google Apps Script Webhook
 * 
 * CAPABILITIES:
 * 1. Two-way Google Sheet Sync: Automatically writes published blog URLs into the 'Website Links' column.
 * 2. Private Google Docs Publishing: Allows your WordPress plugin to publish private Google Docs without making them public to the world!
 * 
 * 30-SECOND SETUP:
 * 1. Open your Google Sheet: https://docs.google.com/spreadsheets/d/1PmpO1rq4T6ABJ1vSuRHChmKTTcf1jwLQXzyUEF_jJQM/edit
 * 2. In top menu click: Extensions -> Apps Script
 * 3. Delete any default code, paste this entire file, and click Save (💾)
 * 4. Click "Deploy" (top right) -> "New deployment"
 * 5. Click the gear icon (⚙️) next to "Select type" -> select "Web app"
 * 6. Set "Execute as" to "Me"
 * 7. Set "Who has access" to "Anyone"
 * 8. Click "Deploy", click "Authorize access", and copy the Web App URL (ends in /exec)
 * 9. Paste the URL into WordPress: Blog Publisher -> Settings -> Google Sheet Webhook URL -> Save!
 */

function doGet(e) {
  var action = (e && e.parameter && e.parameter.action) ? e.parameter.action : "ping";

  // Feature: Fetch Private Google Doc HTML securely
  if (action === "fetch_doc") {
    var docId = e.parameter.doc_id;
    if (!docId) {
      return ContentService.createTextOutput(JSON.stringify({
        success: false,
        error: "Missing doc_id parameter"
      })).setMimeType(ContentService.MimeType.JSON);
    }

    try {
      var exportUrl = "https://docs.google.com/feeds/download/documents/export/Export?id=" + encodeURIComponent(docId) + "&exportFormat=html";
      var response = UrlFetchApp.fetch(exportUrl, {
        headers: { "Authorization": "Bearer " + ScriptApp.getOAuthToken() },
        muteHttpExceptions: true
      });

      var code = response.getResponseCode();
      if (code === 200) {
        return ContentService.createTextOutput(response.getContentText()).setMimeType(ContentService.MimeType.TEXT);
      } else {
        return ContentService.createTextOutput(JSON.stringify({
          success: false,
          error: "Drive API returned HTTP " + code + ": " + response.getContentText().substring(0, 180)
        })).setMimeType(ContentService.MimeType.JSON);
      }
    } catch (err) {
      return ContentService.createTextOutput(JSON.stringify({
        success: false,
        error: err.toString()
      })).setMimeType(ContentService.MimeType.JSON);
    }
  }

  // Default Health Check Ping
  return ContentService.createTextOutput(JSON.stringify({
    status: "ok",
    message: "MMN Google Sheet & Docs Webhook is active and connected!"
  })).setMimeType(ContentService.MimeType.JSON);
}

function doPost(e) {
  try {
    var payload = {};
    if (e && e.postData && e.postData.contents) {
      try {
        payload = JSON.parse(e.postData.contents);
      } catch (parseErr) {
        payload = {};
      }
    }

    // Dynamic Multi-Sheet Resolution:
    // Allows ONE webhook deployment to update ANY Google Sheet you ever connect in WordPress!
    var ss = null;
    if (payload.spreadsheet_id) {
      try {
        ss = SpreadsheetApp.openById(payload.spreadsheet_id);
      } catch (e1) {}
    }
    if (!ss && payload.sheet_url) {
      try {
        ss = SpreadsheetApp.openByUrl(payload.sheet_url);
      } catch (e2) {}
    }
    if (!ss) {
      try {
        ss = SpreadsheetApp.getActiveSpreadsheet();
      } catch (e3) {}
    }

    if (!ss) {
      return ContentService.createTextOutput(JSON.stringify({
        success: false,
        error: "Could not open target Google Spreadsheet. Please verify spreadsheet_id or sheet permissions."
      })).setMimeType(ContentService.MimeType.JSON);
    }

    // Locate target sheet by GID if provided, else active sheet or first sheet
    var sheet = null;
    var targetGid = payload.gid ? payload.gid.toString() : "";
    var sheets = ss.getSheets();
    if (targetGid) {
      for (var i = 0; i < sheets.length; i++) {
        if (sheets[i].getSheetId().toString() === targetGid) {
          sheet = sheets[i];
          break;
        }
      }
    }
    if (!sheet) {
      sheet = ss.getActiveSheet() || sheets[0];
    }
    
    // Support single item or batch updates
    var updates = [];
    if (payload.updates && Array.isArray(payload.updates)) {
      updates = payload.updates;
    } else if (payload.keyword && payload.live_url) {
      updates = [{ keyword: payload.keyword, live_url: payload.live_url }];
    }
    
    if (updates.length === 0) {
      return ContentService.createTextOutput(JSON.stringify({
        success: false,
        error: "No updates provided in payload"
      })).setMimeType(ContentService.MimeType.JSON);
    }
    
    // Scan Header Row dynamically
    var lastCol = sheet.getLastColumn();
    var headers = sheet.getRange(1, 1, 1, Math.max(lastCol, 5)).getValues()[0];
    var kwCol = -1;
    var linkCol = -1;
    
    for (var c = 0; c < headers.length; c++) {
      var h = headers[c].toString().trim().toLowerCase();
      if (h.indexOf("keyword") !== -1) {
        kwCol = c + 1;
      }
      if (h.indexOf("website") !== -1 || h.indexOf("live") !== -1 || h.indexOf("url") !== -1 || h.indexOf("link") !== -1) {
        linkCol = c + 1;
      }
    }
    
    // Default column fallbacks: Keyword in Col A (1), Website Links in Col E (5)
    if (kwCol === -1) kwCol = 1;
    if (linkCol === -1) linkCol = 5;
    
    var lastRow = sheet.getLastRow();
    if (lastRow < 2) {
      return ContentService.createTextOutput(JSON.stringify({
        success: false,
        error: "Sheet has no data rows"
      })).setMimeType(ContentService.MimeType.JSON);
    }
    
    // Fetch all existing keywords in Column
    var kwValues = sheet.getRange(2, kwCol, lastRow - 1, 1).getValues();
    var updatedCount = 0;
    var matched = [];
    
    // Process each update
    updates.forEach(function(item) {
      // 1. Direct row match if row number provided
      var rowNum = parseInt(item.row, 10);
      if (!isNaN(rowNum) && rowNum >= 2 && rowNum <= lastRow) {
        sheet.getRange(rowNum, linkCol).setValue(item.live_url);
        updatedCount++;
        matched.push({ row: rowNum, keyword: item.keyword, url: item.live_url });
        return;
      }

      // 2. Keyword fallback match
      var searchKw = (item.keyword || "").toString().trim().toLowerCase();
      if (!searchKw) return;
      
      for (var r = 0; r < kwValues.length; r++) {
        var rowKw = (kwValues[r][0] || "").toString().trim().toLowerCase();
        if (rowKw === searchKw) {
          var matchedRow = r + 2; // account for header row
          sheet.getRange(matchedRow, linkCol).setValue(item.live_url);
          updatedCount++;
          matched.push({ row: matchedRow, keyword: item.keyword, url: item.live_url });
          break;
        }
      }
    });
    
    return ContentService.createTextOutput(JSON.stringify({
      success: true,
      updated_count: updatedCount,
      total_received: updates.length,
      matched: matched
    })).setMimeType(ContentService.MimeType.JSON);
    
  } catch (err) {
    return ContentService.createTextOutput(JSON.stringify({
      success: false,
      error: err.toString()
    })).setMimeType(ContentService.MimeType.JSON);
  }
}
JS;
    }
}
