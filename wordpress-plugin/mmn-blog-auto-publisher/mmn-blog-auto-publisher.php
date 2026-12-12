<?php
/**
 * Plugin Name: MMN Blog Auto Publisher
 * Plugin URI:  https://mymerchantnavy.com
 * Description: Automated blog publishing and Yoast SEO integration from external Google Sheet tracker (114+ articles). Features Bulk SEO Metadata Editor, Private Google Docs publishing, Two-Way Google Sheet Live Link Sync (Apps Script Webhook & Service Account), Batch Overwrite Engine, One-Click Layout & Spacing Sync, /blog/ URL Structure & 301 Redirect Engine, Bulk Publishing & Deleting, Safe Overwrite Protection, Keyword-Themed Featured Images, Elementor 70/30 layout, and lead capture forms.
 * Version:     2.2.0
 * Author:      My Merchant Navy Team
 * Author URI:  https://mymerchantnavy.com
 * License:     GPL-2.0+
 * Text Domain: mmn-blog-auto-publisher
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

define('MMN_BAP_VERSION', '2.4.0');
define('MMN_BAP_PLUGIN_FILE', __FILE__);
define('MMN_BAP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MMN_BAP_PLUGIN_URL', plugin_dir_url(__FILE__));

// Load Core Architecture Classes
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-db.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-queue.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-sheet.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-backup.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-doc-fetcher.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-formatter.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-elementor.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-image.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-yoast.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-publisher.php';
require_once MMN_BAP_PLUGIN_DIR . 'includes/class-mmn-bap-admin.php';

/**
 * Main Plugin Orchestrator
 */
class MMN_Blog_Auto_Publisher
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
        // Activation & Deactivation hooks
        register_activation_hook(MMN_BAP_PLUGIN_FILE, [$this, 'activate']);

        // Frontend Assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);

        // Frontend FAQ Schema in <head>
        add_action('wp_head', ['MMN_BAP_Yoast', 'render_frontend_schema'], 30);

        // AI Blog Search Shortcode & Public AJAX
        add_shortcode('mmn_ai_blog_search', ['MMN_BAP_Admin', 'render_ai_search_shortcode']);
        add_action('wp_ajax_mmn_ai_blog_search', ['MMN_BAP_Admin', 'ajax_ai_blog_search']);
        add_action('wp_ajax_nopriv_mmn_ai_blog_search', ['MMN_BAP_Admin', 'ajax_ai_blog_search']);

        // 301 Legacy Redirect for Blog URLs (redirects old domain.com/post-name/ and domain.com/blog/ -> domain.com/blogs/post-name/)
        add_action('template_redirect', [$this, 'handle_legacy_blog_redirect'], 1);

        // Ensure WordPress permalink structure stays /blogs/%postname%/
        add_action('admin_init', [$this, 'ensure_blogs_permalink_structure']);

        // Auto WebP & AVIF conversion filter for media uploads
        add_filter('wp_handle_upload', ['MMN_BAP_Image', 'handle_upload_optimization']);

        // Initialize Admin UI
        if (is_admin()) {
            MMN_BAP_Admin::instance();
        }
    }

    /**
     * Ensure permalinks are always /blogs/%postname%/
     */
    public function ensure_blogs_permalink_structure()
    {
        $current_structure = get_option('permalink_structure', '');
        if ($current_structure !== '/blogs/%postname%/') {
            global $wp_rewrite;
            if ($wp_rewrite) {
                $wp_rewrite->set_permalink_structure('/blogs/%postname%/');
                flush_rewrite_rules(false);
            }
        }
    }

    /**
     * Activation Callback
     */
    public function activate()
    {
        MMN_BAP_DB::create_table();
        MMN_BAP_Queue::seed_initial_rows_if_empty();

        // Ensure WordPress permalink structure includes /blogs/ prefix
        $current_structure = get_option('permalink_structure', '');
        if ($current_structure !== '/blogs/%postname%/') {
            global $wp_rewrite;
            if ($wp_rewrite) {
                $wp_rewrite->set_permalink_structure('/blogs/%postname%/');
                flush_rewrite_rules(true);
            }
        }
    }

    /**
     * 301 Redirect old post URLs (/blog, /blog/post-name/, /post-name/) to the canonical /blogs/post-name/
     */
    public function handle_legacy_blog_redirect()
    {
        $req_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $path = trim($req_path, '/');

        // Check for slug converted via 1-Click URL Converter (301 Permanent Redirect)
        $redirects = get_option('mmn_bap_301_redirects', []);
        if (! empty($redirects) && is_array($redirects)) {
            $check_slug = strpos($path, 'blogs/') === 0 ? substr($path, 6) : (strpos($path, 'blog/') === 0 ? substr($path, 5) : $path);
            $check_slug = trim($check_slug, '/');
            if (! empty($check_slug) && isset($redirects[$check_slug])) {
                wp_redirect(home_url('/blogs/' . $redirects[$check_slug] . '/'), 301);
                exit;
            }
        }

        // 1. Redirect /blog or /blog/ directly to /blogs/
        if ($path === 'blog') {
            wp_redirect(home_url('/blogs/'), 301);
            exit;
        }

        // 2. Redirect /blog/{post-slug}/ (singular) to /blogs/{post-slug}/
        if (strpos($path, 'blog/') === 0) {
            $slug = substr($path, 5); // strip 'blog/'
            $slug = trim($slug, '/');
            if (! empty($slug)) {
                $post = get_page_by_path($slug, OBJECT, 'post');
                if ($post && 'publish' === $post->post_status) {
                    wp_redirect(get_permalink($post->ID), 301);
                    exit;
                }
            }
        }

        // 3. 301 Redirect old post URLs without /blogs/ to the new /blogs/ permalink
        if (is_404()) {
            // Only inspect single-segment paths that are not 'blogs' or 'blog'
            if (! empty($path) && strpos($path, '/') === false && $path !== 'blogs' && $path !== 'blog') {
                $post = get_page_by_path($path, OBJECT, 'post');
                if ($post && 'publish' === $post->post_status) {
                    $target = get_permalink($post->ID);
                    if (! empty($target)) {
                        wp_redirect($target, 301);
                        exit;
                    }
                }
            }
        }
    }

    /**
     * Enqueue frontend styling & AI search on single blog posts & blog archive page
     */
    public function enqueue_frontend_assets()
    {
        $is_blog_view = is_singular('post') || is_page('blogs') || is_page('blog') || is_page(6415) || is_home() || is_archive();
        if ($is_blog_view) {
            wp_enqueue_style(
                'mmn-blog-layout-css',
                MMN_BAP_PLUGIN_URL . 'assets/css/blog-layout.css',
                [],
                MMN_BAP_VERSION
            );

            wp_enqueue_script(
                'mmn-blog-layout-js',
                MMN_BAP_PLUGIN_URL . 'assets/js/blog-layout.js',
                [],
                MMN_BAP_VERSION,
                true
            );

            wp_localize_script('mmn-blog-layout-js', 'mmnAiSearch', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'home_url' => home_url('/blogs/'),
                'nonce'    => wp_create_nonce('mmn_ai_search_nonce'),
            ]);
        }
    }
}

// Bootstrap Plugin
MMN_Blog_Auto_Publisher::instance();
