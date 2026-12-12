<?php
/**
 * Queue Manager for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Queue
{
    /**
     * Seed 89 articles from tracker if table is empty
     */
    public static function seed_initial_rows_if_empty()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        if ($count > 0) {
            return;
        }

        self::seed_all_rows();
    }

    /**
     * Seed or re-seed rows from bundled data
     */
    public static function seed_all_rows()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $seed_file = MMN_BAP_PLUGIN_DIR . 'includes/seed-data.json';
        if (! file_exists($seed_file)) {
            return;
        }

        $items = json_decode(file_get_contents($seed_file), true);
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            $keyword = sanitize_text_field($item['keyword'] ?? '');
            if (empty($keyword)) {
                continue;
            }

            // Check if already in queue
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE keyword = %s",
                $keyword
            ));

            $doc_url      = esc_url_raw($item['doc_url'] ?? '');
            $doc_id       = sanitize_text_field($item['doc_id'] ?? '');
            $target_date  = ! empty($item['target_date']) ? sanitize_text_field($item['target_date']) : null;
            $est_searches = sanitize_text_field($item['est_searches'] ?? '');
            $website_links = esc_url_raw($item['website_links'] ?? '');

            // Auto determine category
            $cat_id = self::detect_category_id($keyword);

            // Auto generate SEO title & metadesc defaults
            $title = ucwords($keyword) . ': Complete Guide (2026-27)';
            $metadesc = "Explore complete details about {$keyword} — eligibility, courses, selection process, salary, and career growth in Merchant Navy.";

            // Check if a matching WP post already exists
            $existing_post_id = self::find_matching_post($keyword);
            $status = $existing_post_id ? 'published' : 'pending';
            $published_at = $existing_post_id ? get_post_field('post_date', $existing_post_id) : null;

            if ($exists) {
                // Update
                $wpdb->update(
                    $table,
                    [
                        'doc_url'       => $doc_url,
                        'doc_id'        => $doc_id,
                        'target_date'   => $target_date,
                        'est_searches'  => $est_searches,
                        'website_links' => $website_links,
                    ],
                    ['id' => $exists]
                );
            } else {
                // Insert
                $wpdb->insert(
                    $table,
                    [
                        'keyword'       => $keyword,
                        'doc_url'       => $doc_url,
                        'doc_id'        => $doc_id,
                        'target_date'   => $target_date,
                        'est_searches'  => $est_searches,
                        'website_links' => $website_links,
                        'post_id'       => $existing_post_id ?: null,
                        'post_title'    => $existing_post_id ? get_the_title($existing_post_id) : $title,
                        'post_slug'     => $existing_post_id ? get_post_field('post_name', $existing_post_id) : sanitize_title($keyword),
                        'status'        => $status,
                        'seo_focuskw'   => $keyword,
                        'seo_title'     => $title,
                        'seo_metadesc'  => $metadesc,
                        'category_id'   => $cat_id,
                        'published_at'  => $published_at,
                    ]
                );
            }
        }
    }

    /**
     * Find matching WP post by slug or focus keyword
     */
    public static function find_matching_post($keyword)
    {
        global $wpdb;
        $slug = sanitize_title($keyword);

        // 1. Match by exact post_name
        $post = get_page_by_path($slug, OBJECT, 'post');
        if ($post && 'trash' !== $post->post_status) {
            return $post->ID;
        }

        // 2. Match by slug like
        $like_slug = '%' . $wpdb->esc_like($slug) . '%';
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ('publish','future','draft') AND post_name LIKE %s LIMIT 1",
            $like_slug
        ));
        if ($post_id) {
            return (int) $post_id;
        }

        // 3. Match by Yoast SEO focuskw meta
        $meta_post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_yoast_wpseo_focuskw' AND meta_value = %s LIMIT 1",
            $keyword
        ));
        if ($meta_post_id) {
            return (int) $meta_post_id;
        }

        return 0;
    }

    /**
     * Auto detect WordPress category ID based on keyword semantics
     */
    public static function detect_category_id($keyword)
    {
        $kw = strtolower($keyword);

        if (preg_match('/salary|per month|pay|package|earning/i', $kw)) {
            return 42; // Salary
        }
        if (preg_match('/\bvs\b|difference between|compared/i', $kw)) {
            return 45; // Comparisons
        }
        if (preg_match('/imu\s*cet|entrance|cut\s*off|admission|syllabus|pattern/i', $kw)) {
            return 40; // Exams & Admissions
        }
        if (preg_match('/cdc|indos|medical|eye\s*sight|documents|eligibility/i', $kw)) {
            return 44; // Documents & Process
        }
        if (preg_match('/rank|captain|chief\s*officer|3rd\s*officer|cadet|life/i', $kw)) {
            return 43; // Ranks & Life
        }
        if (preg_match('/course|gp\s*rating|dns|gme|dme|btech|bsc|eto|stcw|pre\s*sea/i', $kw)) {
            return 41; // Courses & Training
        }

        return 39; // Career/General default
    }

    /**
     * Get queue items with filtering & search
     */
    public static function get_items($args = [])
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $defaults = [
            'status'   => '',
            'search'   => '',
            'orderby'  => 'sheet_row',
            'order'    => 'ASC',
            'limit'    => 500,
            'offset'   => 0,
        ];
        $r = wp_parse_args($args, $defaults);

        $where = ['1=1'];
        $params = [];

        if (! empty($r['status'])) {
            $where[] = 'status = %s';
            $params[] = sanitize_text_field($r['status']);
        }

        if (! empty($r['search'])) {
            $where[] = '(keyword LIKE %s OR post_title LIKE %s)';
            $like = '%' . $wpdb->esc_like(sanitize_text_field($r['search'])) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $orderby_allowed = ['id', 'sheet_row', 'keyword', 'target_date', 'status', 'est_searches'];
        $orderby = in_array($r['orderby'], $orderby_allowed, true) ? $r['orderby'] : 'sheet_row';
        $order = strtoupper($r['order']) === 'DESC' ? 'DESC' : 'ASC';

        $order_clause = ($orderby === 'sheet_row' || $orderby === 'id') 
            ? "COALESCE(sheet_row, id) {$order}" 
            : "{$orderby} {$order}";

        $where_sql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$order_clause} LIMIT %d OFFSET %d";
        $params[] = (int) $r['limit'];
        $params[] = (int) $r['offset'];

        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }

    /**
     * Get counts by status
     */
    public static function get_counts()
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();

        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) as cnt FROM {$table} GROUP BY status",
            ARRAY_A
        );

        $counts = [
            'all'       => 0,
            'published' => 0,
            'pending'   => 0,
            'draft'     => 0,
            'scheduled' => 0,
            'failed'    => 0,
        ];

        foreach ($rows as $r) {
            $st = $r['status'];
            $cnt = (int) $r['cnt'];
            $counts[$st] = $cnt;
            $counts['all'] += $cnt;
        }

        return $counts;
    }

    /**
     * Get single queue item
     */
    public static function get_item($id)
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $id), ARRAY_A);
    }

    /**
     * Update queue item
     */
    public static function update_item($id, $data)
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();
        return $wpdb->update($table, $data, ['id' => (int) $id]);
    }

    /**
     * Mark item published
     */
    public static function mark_published($id, $post_id)
    {
        $post = get_post($post_id);
        $data = [
            'status'        => 'publish' === $post->post_status ? 'published' : ('future' === $post->post_status ? 'scheduled' : 'draft'),
            'post_id'       => $post_id,
            'post_title'    => $post->post_title,
            'post_slug'     => $post->post_name,
            'website_links' => get_permalink($post_id),
            'published_at'  => current_time('mysql'),
            'error_message' => null,
        ];
        return self::update_item($id, $data);
    }

    /**
     * Mark item failed
     */
    public static function mark_failed($id, $error)
    {
        return self::update_item($id, [
            'status'        => 'failed',
            'error_message' => sanitize_text_field($error),
        ]);
    }

    /**
     * Add single queue item
     */
    public static function add_item($data)
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();
        $wpdb->insert($table, $data);
        return $wpdb->insert_id;
    }

    /**
     * Delete queue item
     */
    public static function delete_item($id)
    {
        global $wpdb;
        $table = MMN_BAP_DB::table();
        return $wpdb->delete($table, ['id' => (int) $id]);
    }
}
