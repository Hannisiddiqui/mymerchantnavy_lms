<?php
/**
 * Publishing Engine for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Publisher
{
    /**
     * Publish a single queue item
     *
     * @param int $queue_id
     * @param array $overrides (mode: publish|draft|schedule, force_republish: bool)
     * @return array
     */
    public static function publish_item($queue_id, $overrides = [])
    {
        $item = MMN_BAP_Queue::get_item($queue_id);
        if (! $item) {
            return ['success' => false, 'message' => 'Queue item not found.'];
        }

        $keyword     = $item['keyword'];
        $doc_url     = $item['doc_url'];
        $target_date = $item['target_date'];
        $mode        = $overrides['mode'] ?? get_option('mmn_bap_default_status', 'publish');
        $wpforms_id  = (int) get_option('mmn_bap_wpforms_id', 6434);
        $post_author = (int) get_option('mmn_bap_default_author', 1);

        // 1. Resolve article raw HTML content
        $raw_html = $item['content_html'] ?? '';
        $force_overwrite = ! empty($overrides['force_overwrite']);

        // If content is empty, or force_overwrite is requested, or cached HTML contains SEO DETAILS, re-fetch fresh content
        $needs_fetch = empty($raw_html) || strlen($raw_html) < 100 || $force_overwrite || (strpos($raw_html, 'SEO DETAILS') !== false);

        if ($needs_fetch) {
            $fetch_res = MMN_BAP_Doc_Fetcher::fetch_content($doc_url, $queue_id);
            if ($fetch_res['success']) {
                $raw_html = $fetch_res['html'];
                MMN_BAP_Queue::update_item($queue_id, ['content_html' => $raw_html]);
            } elseif (empty($raw_html) || strlen($raw_html) < 100) {
                // Check if existing WP post has content to use as fallback
                $existing_post_id = (int) ($item['post_id'] ?? 0);
                if ($existing_post_id) {
                    $p = get_post($existing_post_id);
                    if ($p && ! empty($p->post_content)) {
                        $raw_html = $p->post_content;
                    }
                }

                if (empty($raw_html) || strlen($raw_html) < 100) {
                    $err = $fetch_res['message'];
                    MMN_BAP_Queue::mark_failed($queue_id, $err);
                    return [
                        'success'  => false,
                        'message'  => "Failed to fetch '{$keyword}': {$err}",
                        'queue_id' => $queue_id,
                    ];
                }
            }
        }

        // 2. Format content & auto-generate SEO title + description
        $formatted = MMN_BAP_Formatter::format_article($raw_html, $keyword);

        // Prioritize real Google Doc heading over raw sheet keyword
        $doc_heading = ! empty($formatted['title']) ? trim($formatted['title']) : '';
        $is_generic_title = empty($doc_heading) || (stripos($doc_heading, ': Complete Guide (2026-27)') !== false);

        if (! empty($overrides['title'])) {
            $post_title = sanitize_text_field($overrides['title']);
        } elseif (! empty($doc_heading) && ! $is_generic_title) {
            $post_title = $doc_heading;
        } elseif (! empty($item['post_title']) && stripos($item['post_title'], ': Complete Guide (2026-27)') === false) {
            $post_title = $item['post_title'];
        } else {
            $post_title = ! empty($doc_heading) ? $doc_heading : ucwords($keyword);
        }
        $post_slug  = ! empty($overrides['slug']) ? sanitize_title($overrides['slug']) : (! empty($item['post_slug']) ? $item['post_slug'] : sanitize_title($keyword));
        $category_id = ! empty($overrides['category_id']) ? (int) $overrides['category_id'] : (int) $item['category_id'];
        $force_overwrite = ! empty($overrides['force_overwrite']);
        $force_theme = ! empty($overrides['image_theme']) ? sanitize_text_field($overrides['image_theme']) : '';

        // Overwrite Guard: Check if article is already published live on WordPress
        $is_already_published = false;
        $existing_post = null;

        $existing_post_id = (int) ($item['post_id'] ?? 0);
        if ($existing_post_id) {
            $p = get_post($existing_post_id);
            if ($p && 'publish' === $p->post_status && 'trash' !== $p->post_status) {
                $is_already_published = true;
                $existing_post = $p;
            }
        }

        // Also check by slug if not linked
        if (! $is_already_published) {
            $p_slug = get_page_by_path($post_slug, OBJECT, 'post');
            if ($p_slug && 'publish' === $p_slug->post_status && 'trash' !== $p_slug->post_status) {
                $is_already_published = true;
                $existing_post = $p_slug;
                $existing_post_id = $p_slug->ID;
                MMN_BAP_Queue::update_item($queue_id, ['post_id' => $existing_post_id, 'status' => 'published']);
            }
        }

        // If already published and user has NOT explicitly confirmed overwrite, STOP and warn!
        if ($is_already_published && ! $force_overwrite) {
            return [
                'success'           => false,
                'already_published' => true,
                'post_id'           => $existing_post->ID,
                'post_title'        => $existing_post->post_title,
                'post_url'          => get_permalink($existing_post->ID),
                'published_date'    => get_the_date('M j, Y', $existing_post->ID),
                'queue_id'          => $queue_id,
                'message'           => "⚠️ Article '{$existing_post->post_title}' is already published live (Post #{$existing_post->ID}). Overwrite confirmation required.",
            ];
        }

        $cat_obj = get_category($category_id);
        $cat_name = ($cat_obj && ! is_wp_error($cat_obj)) ? $cat_obj->name : 'Courses & Training';

        // Auto-generate meta title and description if not explicitly overridden
        $seo_title = ! empty($overrides['seo_title']) ? sanitize_text_field($overrides['seo_title']) : (! empty($item['seo_title']) ? $item['seo_title'] : $formatted['seo_title']);
        $seo_metadesc = ! empty($overrides['seo_metadesc']) ? sanitize_text_field($overrides['seo_metadesc']) : (! empty($item['seo_metadesc']) ? $item['seo_metadesc'] : $formatted['metadesc']);

        // 3. Build Full Elementor Data JSON (70% content + 30% sidebar)
        $elementor_json = MMN_BAP_Elementor::build_elementor_data($formatted, $wpforms_id);

        // 4. Build standard fallback semantic post_content for SEO & indexers
        $post_content_html = $formatted['body_html'] . "\n\n";
        if (! empty($formatted['faq_html'])) {
            $post_content_html .= $formatted['faq_html'] . "\n\n";
        }
        $post_content_html .= "[wpforms id=\"{$wpforms_id}\"]";

        // 5. Determine Post Status & Date
        $status = 'publish';
        $post_date = current_time('mysql');

        // Check existing post to preserve original publication date
        $existing_post_id = (int) ($item['post_id'] ?? 0);
        $existing_post = null;
        if ($existing_post_id) {
            $existing_post = get_post($existing_post_id);
            if (! $existing_post || 'trash' === $existing_post->post_status) {
                $existing_post_id = 0;
                $existing_post = null;
            } elseif (! empty($existing_post->post_date) && '0000-00-00 00:00:00' !== $existing_post->post_date && '0000-00-00' !== $existing_post->post_date) {
                $post_date = $existing_post->post_date;
            }
        }

        // Validate target_date: must be non-empty, not 0000-00-00, and parse to a valid timestamp >= 2020
        $valid_target_timestamp = false;
        if (! empty($target_date) && '0000-00-00' !== $target_date && '0000-00-00 00:00:00' !== $target_date) {
            $parsed_ts = strtotime($target_date . ' 10:00:00');
            if ($parsed_ts !== false && $parsed_ts > 0 && (int) date('Y', $parsed_ts) >= 2020) {
                $valid_target_timestamp = $parsed_ts;
            }
        }

        if ($mode === 'draft') {
            $status = 'draft';
        } elseif ($mode === 'schedule' && $valid_target_timestamp) {
            if ($valid_target_timestamp > time()) {
                $status = 'future';
                $post_date = date('Y-m-d H:i:s', $valid_target_timestamp);
            } else {
                $post_date = date('Y-m-d H:i:s', $valid_target_timestamp);
            }
        } elseif ($valid_target_timestamp && ! $existing_post_id) {
            $post_date = date('Y-m-d H:i:s', $valid_target_timestamp);
        }

        // Double safety check on $post_date to guarantee WordPress never receives an invalid date
        if (empty($post_date) || ! wp_resolve_post_date($post_date, '')) {
            $post_date = current_time('mysql');
        }

        $post_arr = [
            'post_title'    => $post_title,
            'post_name'     => $post_slug,
            'post_excerpt'  => ! empty($formatted['summary']) ? $formatted['summary'] : $seo_metadesc,
            'post_content'  => $post_content_html,
            'post_status'   => $status,
            'post_type'     => 'post',
            'post_author'   => $post_author,
            'post_date'     => $post_date,
            'post_category' => [$category_id],
        ];

        if ($existing_post_id) {
            $post_arr['ID'] = $existing_post_id;
            $post_id = wp_update_post($post_arr, true);
        } else {
            $post_id = wp_insert_post($post_arr, true);
        }

        if (is_wp_error($post_id)) {
            $err = $post_id->get_error_message();
            MMN_BAP_Queue::mark_failed($queue_id, $err);
            return [
                'success'  => false,
                'message'  => "Failed to save post for '{$keyword}': {$err}",
                'queue_id' => $queue_id,
            ];
        }

        // 7. Save Elementor Post Meta & Invalidate CSS/Elementor Caches
        update_post_meta($post_id, '_wp_page_template', 'elementor_header_footer');
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'wp-post');
        update_post_meta($post_id, '_elementor_version', '4.2.1');
        update_post_meta($post_id, '_elementor_pro_version', '4.2.0');
        update_post_meta($post_id, '_elementor_data', wp_slash($elementor_json));
        delete_post_meta($post_id, '_elementor_css');
        delete_post_meta($post_id, '_elementor_element_cache');

        // 8. Generate & Attach Featured Image (with keyword relevance & optional theme)
        $image_res = MMN_BAP_Image::process_post_image($post_id, $post_title, $keyword, $cat_name, $raw_html, $force_theme);

        // 8b. Apply Elementor Master Layout (ensures nested-accordion FAQs, TOC, realistic image, styled tables & sticky form)
        MMN_BAP_Elementor::apply_master_layout_to_post($post_id);

        // 9. Apply Yoast SEO Post Meta (Focus Keyword, SEO Title, Meta Desc, Reading Time, Schema)
        $seo_data = [
            'seo_focuskw'  => ! empty($overrides['focuskw']) ? $overrides['focuskw'] : $item['seo_focuskw'],
            'seo_title'    => $seo_title,
            'seo_metadesc' => $seo_metadesc,
            'reading_time' => $formatted['reading_time'],
            'faqs'         => $formatted['faqs'],
            'keyword'      => $keyword,
        ];
        MMN_BAP_Yoast::apply_seo($post_id, $seo_data);

        // 10. Update queue item with generated SEO fields & mark as Published/Scheduled/Draft
        $live_url = get_permalink($post_id);
        MMN_BAP_Queue::update_item($queue_id, [
            'seo_title'     => $seo_title,
            'seo_metadesc'  => $seo_metadesc,
            'website_links' => $live_url,
        ]);
        MMN_BAP_Queue::mark_published($queue_id, $post_id);

        // 11. Two-way Google Sheet Sync: push live link if auto-sync is enabled
        if ('publish' === $status && MMN_BAP_Sheet::is_auto_sync_enabled()) {
            MMN_BAP_Sheet::push_single_link($keyword, $live_url);
        }

        return [
            'success'   => true,
            'message'   => "Successfully published '{$keyword}' (Post #{$post_id})",
            'post_id'   => $post_id,
            'queue_id'  => $queue_id,
            'post_url'  => $live_url,
            'status'    => $status,
            'image_url' => $image_res['url'] ?? '',
        ];
    }

    /**
     * Process batch of queue items with safe overwrite protection and specific IDs support
     *
     * @param int $limit
     * @param string $mode
     * @param bool $skip_published
     * @param bool $force_overwrite
     * @param array $specific_ids
     * @return array
     */
    public static function process_batch($limit = 5, $mode = 'publish', $skip_published = true, $force_overwrite = false, $specific_ids = [])
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        // If specific IDs were passed, process those in chunks
        if (! empty($specific_ids)) {
            $slice = array_slice($specific_ids, 0, (int) $limit);
            $id_placeholders = implode(',', array_map('intval', $slice));
            $items = $wpdb->get_results(
                "SELECT id FROM {$table} WHERE id IN ({$id_placeholders}) ORDER BY id ASC",
                ARRAY_A
            );
            $remaining_ids = array_values(array_slice($specific_ids, (int) $limit));
        } else {
            // If force_overwrite is true, process ALL items in queue!
            if ($force_overwrite) {
                $all_ids = $wpdb->get_col("SELECT id FROM {$table} ORDER BY id ASC");
                $slice = array_slice($all_ids, 0, (int) $limit);
                if (! empty($slice)) {
                    $id_placeholders = implode(',', array_map('intval', $slice));
                    $items = $wpdb->get_results(
                        "SELECT id FROM {$table} WHERE id IN ({$id_placeholders}) ORDER BY id ASC",
                        ARRAY_A
                    );
                } else {
                    $items = [];
                }
                $remaining_ids = array_values(array_slice($all_ids, (int) $limit));
            } else {
                // Normal mode: only process pending or failed articles
                $items = $wpdb->get_results($wpdb->prepare(
                    "SELECT id FROM {$table} WHERE status IN ('pending', 'failed') ORDER BY id ASC LIMIT %d",
                    (int) $limit
                ), ARRAY_A);
                $remaining_ids = [];
            }
        }

        if (empty($items)) {
            return [
                'success'   => true,
                'message'   => 'No matching articles found to process.',
                'processed' => 0,
                'remaining' => 0,
            ];
        }

        $results = [];
        $success_cnt = 0;
        $skipped_cnt = 0;
        $fail_cnt = 0;

        foreach ($items as $row) {
            $res = self::publish_item((int) $row['id'], [
                'mode'            => $mode,
                'force_overwrite' => $force_overwrite,
            ]);

            if (! empty($res['already_published']) && $skip_published && ! $force_overwrite) {
                // Safely skipped already published article
                $skipped_cnt++;
                $results[] = [
                    'success'   => true,
                    'skipped'   => true,
                    'post_id'   => $res['post_id'],
                    'message'   => "ℹ️ Skipped '{$res['post_title']}': Already published live (Post #{$res['post_id']})",
                    'post_url'  => $res['post_url'],
                ];
                continue;
            }

            $results[] = $res;
            if ($res['success']) {
                $success_cnt++;
            } else {
                $fail_cnt++;
            }
        }

        if (! empty($specific_ids) || $force_overwrite) {
            $remaining = count($remaining_ids);
        } else {
            $remaining = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status IN ('pending', 'failed')");
        }

        return [
            'success'       => true,
            'processed'     => count($items),
            'success_cnt'   => $success_cnt,
            'skipped_cnt'   => $skipped_cnt,
            'fail_cnt'      => $fail_cnt,
            'remaining'     => $remaining,
            'remaining_ids' => $remaining_ids,
            'results'       => $results,
        ];
    }

    /**
     * Re-apply / sync updated layout, spacing, and typography to an existing post
     *
     * @param int $queue_id
     * @return array
     */
    public static function reapply_post_layout($queue_id)
    {
        $item = MMN_BAP_Queue::get_item($queue_id);
        if (! $item) {
            return ['success' => false, 'message' => "Queue item #{$queue_id} not found."];
        }

        $post_id = (int) ($item['post_id'] ?? 0);
        $keyword = $item['keyword'];
        $post    = null;

        if ($post_id) {
            $post = get_post($post_id);
        }

        if (! $post || 'trash' === $post->post_status) {
            $slug = $item['post_slug'] ?: sanitize_title($keyword);
            $post = get_page_by_path($slug, OBJECT, 'post');
            if ($post && 'trash' !== $post->post_status) {
                $post_id = $post->ID;
                MMN_BAP_Queue::update_item($queue_id, ['post_id' => $post_id, 'status' => 'published']);
            }
        }

        if (! $post) {
            return [
                'success'  => false,
                'message'  => "No published WordPress post found for '{$keyword}'. Please publish it first.",
                'queue_id' => $queue_id,
            ];
        }

        // 1. Resolve raw HTML content
        $raw_html = $item['content_html'] ?? '';
        if (empty($raw_html) || strlen($raw_html) < 80) {
            if (! empty($post->post_content)) {
                $raw_html = $post->post_content;
            } else {
                $fetch_res = MMN_BAP_Doc_Fetcher::fetch_content($item['doc_url'], $queue_id);
                if ($fetch_res['success']) {
                    $raw_html = $fetch_res['html'];
                    MMN_BAP_Queue::update_item($queue_id, ['content_html' => $raw_html]);
                }
            }
        }

        if (empty($raw_html) || strlen($raw_html) < 80) {
            return [
                'success'  => false,
                'message'  => "Could not retrieve article content for '{$keyword}' to update layout.",
                'queue_id' => $queue_id,
            ];
        }

        // 2. Format with updated layout engine
        $wpforms_id = (int) get_option('mmn_bap_wpforms_id', 6434);
        $formatted  = MMN_BAP_Formatter::format_article($raw_html, $keyword);

        // 3. Rebuild Elementor data with updated typography & spacing
        $elementor_json = MMN_BAP_Elementor::build_elementor_data($formatted, $wpforms_id);

        // 4. Rebuild fallback post content
        $post_content_html = $formatted['body_html'] . "\n\n";
        if (! empty($formatted['faq_html'])) {
            $post_content_html .= $formatted['faq_html'] . "\n\n";
        }
        $post_content_html .= "[wpforms id=\"{$wpforms_id}\"]";

        // 5. Update WordPress post content
        wp_update_post([
            'ID'           => $post_id,
            'post_content' => $post_content_html,
        ]);

        // 6. Update Elementor metadata
        update_post_meta($post_id, '_wp_page_template', 'elementor_header_footer');
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'wp-post');
        update_post_meta($post_id, '_elementor_version', '4.2.1');
        update_post_meta($post_id, '_elementor_pro_version', '4.2.0');
        update_post_meta($post_id, '_elementor_data', wp_slash($elementor_json));

        // 7. Clear Elementor CSS cache if class exists
        if (class_exists('\Elementor\Plugin')) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        $live_url = get_permalink($post_id);
        MMN_BAP_Queue::update_item($queue_id, ['website_links' => $live_url]);

        return [
            'success'   => true,
            'queue_id'  => $queue_id,
            'post_id'   => $post_id,
            'title'     => $post->post_title,
            'url'       => $live_url,
            'message'   => "Layout successfully updated for '{$post->post_title}'",
        ];
    }

    /**
     * Batch re-apply layout to an array of queue IDs
     *
     * @param array $ids
     * @return array
     */
    public static function reapply_batch_layout($ids = [])
    {
        if (empty($ids)) {
            return ['success' => false, 'message' => 'No items selected.'];
        }

        $updated = [];
        $errors  = [];

        foreach ($ids as $qid) {
            $res = self::reapply_post_layout((int) $qid);
            if ($res['success']) {
                $updated[] = $res;
            } else {
                $errors[] = $res['message'];
            }
        }

        $updated_count = count($updated);
        return [
            'success'       => $updated_count > 0,
            'updated_count' => $updated_count,
            'total'         => count($ids),
            'updated'       => $updated,
            'errors'        => $errors,
            'message'       => "Successfully updated layout for {$updated_count} article(s)." . (! empty($errors) ? ' (' . count($errors) . ' skipped/failed)' : ''),
        ];
    }

    /**
     * Re-apply layout to all published articles
     *
     * @return array
     */
    public static function reapply_all_published_layout()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();
        $rows = $wpdb->get_results("SELECT id FROM {$table} WHERE post_id > 0", ARRAY_A);

        if (empty($rows)) {
            return ['success' => false, 'message' => 'No published articles found in the queue to update.'];
        }

        $ids = array_column($rows, 'id');
        return self::reapply_batch_layout($ids);
    }
}
