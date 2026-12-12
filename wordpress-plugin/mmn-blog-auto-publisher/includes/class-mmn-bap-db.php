<?php
/**
 * Database Manager for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_DB
{
    const TABLE_NAME = 'mmn_blog_queue';

    /**
     * Get full table name with WP prefix
     */
    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_NAME;
    }

    /**
     * Create or update queue table
     */
    public static function create_table()
    {
        global $wpdb;
        $table = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            sheet_row INT(11) UNSIGNED NULL DEFAULT NULL,
            keyword VARCHAR(255) NOT NULL,
            doc_url TEXT NOT NULL,
            doc_id VARCHAR(100) DEFAULT '',
            target_date DATE NULL DEFAULT NULL,
            est_searches VARCHAR(50) DEFAULT '',
            website_links TEXT DEFAULT NULL,
            post_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
            post_title VARCHAR(255) DEFAULT '',
            post_slug VARCHAR(200) DEFAULT '',
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            seo_focuskw VARCHAR(255) DEFAULT '',
            seo_title VARCHAR(255) DEFAULT '',
            seo_metadesc TEXT DEFAULT NULL,
            category_id BIGINT(20) UNSIGNED DEFAULT 41,
            content_html LONGTEXT DEFAULT NULL,
            raw_doc_text LONGTEXT DEFAULT NULL,
            error_message TEXT DEFAULT NULL,
            published_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY sheet_row (sheet_row),
            KEY keyword (keyword),
            KEY status (status),
            KEY post_id (post_id),
            KEY target_date (target_date)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        self::maybe_upgrade();
    }

    /**
     * Ensure columns exist even if dbDelta skips
     */
    public static function maybe_upgrade()
    {
        global $wpdb;
        $table = self::table();
        $cols = $wpdb->get_col("DESCRIBE {$table}", 0);
        if (! in_array('sheet_row', $cols, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN sheet_row INT(11) UNSIGNED NULL DEFAULT NULL AFTER id, ADD INDEX sheet_row (sheet_row)");
        }
    }
}
