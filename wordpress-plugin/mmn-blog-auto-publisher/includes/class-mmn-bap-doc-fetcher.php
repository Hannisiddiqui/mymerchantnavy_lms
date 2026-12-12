<?php
/**
 * Google Docs Fetcher & Bulk ZIP Ingestion Engine
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Doc_Fetcher
{
    /**
     * Get storage directory for downloaded docs
     */
    public static function get_storage_dir()
    {
        $upload_dir = wp_upload_dir();
        $dir = $upload_dir['basedir'] . '/mmn-bap-docs';
        if (! file_exists($dir)) {
            wp_mkdir_p($dir);
        }
        return $dir;
    }

    /**
     * Fetch document content by URL or ID
     */
    public static function fetch_content($doc_url_or_id, $queue_id = 0, $force_fresh = false)
    {
        $doc_id = self::extract_doc_id($doc_url_or_id);
        if (empty($doc_id)) {
            return [
                'success' => false,
                'message' => 'Invalid Google Doc URL or ID.',
            ];
        }

        $cached_file = self::get_storage_dir() . '/' . $doc_id . '.html';

        // If force_fresh is requested, delete cached copy so we pull the latest live Google Doc
        if ($force_fresh && file_exists($cached_file)) {
            @unlink($cached_file);
        }

        // 1. Check local cached file (only when NOT forcing fresh fetch)
        if (! $force_fresh && file_exists($cached_file) && filesize($cached_file) > 100) {
            $html = file_get_contents($cached_file);
            return [
                'success' => true,
                'html'    => $html,
                'source'  => 'cache',
            ];
        }

        // 2. Check if Google Service Account credentials exist
        $service_account_json = get_option('mmn_bap_google_credentials_json', '');
        if (! empty($service_account_json)) {
            $api_res = self::fetch_via_service_account($doc_id, $service_account_json);
            if ($api_res['success']) {
                file_put_contents($cached_file, $api_res['html']);
                return $api_res;
            }
        }

        // 3. Try Direct Google Docs HTML Export (works if doc or folder is set to 'Anyone with link can view')
        $export_url = "https://docs.google.com/document/d/{$doc_id}/export?format=html";
        $response = wp_remote_get($export_url, [
            'timeout'    => 20,
            'sslverify'  => false,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);

        if (! is_wp_error($response)) {
            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            // Google returns 302 or HTML login page if doc is private
            if ($code === 200 && strpos($body, 'ServiceLogin') === false && (strpos($body, '<body') !== false || strpos($body, '<html') !== false)) {
                file_put_contents($cached_file, $body);
                return [
                    'success' => true,
                    'html'    => $body,
                    'source'  => 'google_export',
                ];
            }
        }

        // 4. Try Google Apps Script Webhook Relay (which runs in the user's account and can read ANY private doc!)
        $webhook_url = trim(get_option('mmn_bap_sheet_webhook_url', ''));
        if (! empty($webhook_url)) {
            $relay_url = add_query_arg([
                'action' => 'fetch_doc',
                'doc_id' => $doc_id,
            ], $webhook_url);

            $res = wp_remote_get($relay_url, [
                'timeout'     => 30,
                'redirection' => 5,
                'sslverify'   => false,
            ]);

            if (! is_wp_error($res)) {
                $code = wp_remote_retrieve_response_code($res);
                $body = wp_remote_retrieve_body($res);
                if ($code === 200 && (strpos($body, '<body') !== false || strpos($body, '<html') !== false) && strpos($body, 'ServiceLogin') === false) {
                    file_put_contents($cached_file, $body);
                    return [
                        'success' => true,
                        'html'    => $body,
                        'source'  => 'apps_script_relay',
                    ];
                }
            }
        }

        return [
            'success' => false,
            'message' => 'Document is private (Google login required). To publish private docs without making them public: Set up the Apps Script Webhook in Settings (it accesses your private docs automatically) or share the doc with "Anyone with the link can view".',
            'doc_id'  => $doc_id,
        ];
    }

    /**
     * Extract doc ID from URL
     */
    public static function extract_doc_id($url_or_id)
    {
        if (preg_match('#/document(?:/u/\d+)?/d/([a-zA-Z0-9_-]+)#', $url_or_id, $m)) {
            return $m[1];
        }
        if (preg_match('/^[a-zA-Z0-9_-]{20,}$/', trim($url_or_id))) {
            return trim($url_or_id);
        }
        return '';
    }

    /**
     * Fetch document using Google Service Account (JWT Token)
     */
    public static function fetch_via_service_account($doc_id, $json_creds)
    {
        $creds = json_decode($json_creds, true);
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            return ['success' => false, 'message' => 'Invalid Google Service Account JSON.'];
        }

        $token = self::get_service_account_token($creds);
        if (! $token) {
            return ['success' => false, 'message' => 'Failed to generate Google OAuth access token.'];
        }

        // Fetch HTML via Drive Export API
        $drive_export_url = "https://www.googleapis.com/drive/v3/files/{$doc_id}/export?mimeType=text/html";
        $res = wp_remote_get($drive_export_url, [
            'timeout' => 25,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'text/html',
            ],
            'sslverify' => false,
        ]);

        if (is_wp_error($res)) {
            return ['success' => false, 'message' => $res->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($res);
        if ($code === 200) {
            return [
                'success' => true,
                'html'    => wp_remote_retrieve_body($res),
                'source'  => 'service_account',
            ];
        }

        return [
            'success' => false,
            'message' => 'Drive API error: HTTP ' . $code . ' - ' . wp_remote_retrieve_body($res),
        ];
    }

    /**
     * Generate Google OAuth2 Token from Service Account Key
     */
    public static function get_service_account_token($creds)
    {
        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claim = [
            'iss'   => $creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/documents.readonly https://www.googleapis.com/auth/spreadsheets',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'exp'   => $now + 3600,
            'iat'   => $now,
        ];

        $b64header = rtrim(strtr(base64_encode(wp_json_encode($header)), '+/', '-_'), '=');
        $b64claim = rtrim(strtr(base64_encode(wp_json_encode($claim)), '+/', '-_'), '=');
        $sig_payload = $b64header . '.' . $b64claim;

        $pkey = openssl_pkey_get_private($creds['private_key']);
        if (! $pkey) {
            return false;
        }

        $signature = '';
        if (! openssl_sign($sig_payload, $signature, $pkey, 'SHA256')) {
            return false;
        }

        $b64sig = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        $jwt = $sig_payload . '.' . $b64sig;

        $res = wp_remote_post('https://oauth2.googleapis.com/token', [
            'timeout' => 15,
            'body'    => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
            'sslverify' => false,
        ]);

        if (is_wp_error($res)) {
            return false;
        }

        $data = json_decode(wp_remote_retrieve_body($res), true);
        return $data['access_token'] ?? false;
    }

    /**
     * Process an uploaded ZIP file containing exported Google Docs (.html or .docx)
     */
    public static function process_zip_upload($zip_file_path)
    {
        if (! class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'PHP ZipArchive extension is not enabled on this server.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zip_file_path) !== true) {
            return ['success' => false, 'message' => 'Could not open uploaded ZIP file.'];
        }

        global $wpdb;
        $table = MMN_BAP_DB::table();
        $queue_items = $wpdb->get_results("SELECT id, keyword, doc_id FROM {$table}", ARRAY_A);

        $storage_dir = self::get_storage_dir();
        $imported = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if (! in_array($ext, ['html', 'htm', 'txt'], true)) {
                continue;
            }

            $content = $zip->getFromIndex($i);
            if (empty($content) || strlen($content) < 50) {
                continue;
            }

            // Extract file base name without extension
            $base_name = pathinfo($filename, PATHINFO_FILENAME);
            $cleaned_name = strtolower(preg_replace('/[^a-zA-Z0-9]+/', ' ', $base_name));

            // Match against queue item by doc_id or keyword similarity
            $matched_id = 0;
            foreach ($queue_items as $q) {
                if (! empty($q['doc_id']) && strpos($filename, $q['doc_id']) !== false) {
                    $matched_id = (int) $q['id'];
                    break;
                }
                $q_kw = strtolower(preg_replace('/[^a-zA-Z0-9]+/', ' ', $q['keyword']));
                if (strpos($cleaned_name, $q_kw) !== false || strpos($q_kw, $cleaned_name) !== false) {
                    $matched_id = (int) $q['id'];
                    break;
                }
            }

            if ($matched_id) {
                // Save locally
                $dest_file = $storage_dir . '/queue_' . $matched_id . '.html';
                file_put_contents($dest_file, $content);

                $wpdb->update(
                    $table,
                    ['content_html' => $content],
                    ['id' => $matched_id]
                );
                $imported++;
            }
        }

        $zip->close();
        return [
            'success'  => true,
            'message'  => sprintf('Imported %d article files from ZIP successfully.', $imported),
            'imported' => $imported,
        ];
    }
}
