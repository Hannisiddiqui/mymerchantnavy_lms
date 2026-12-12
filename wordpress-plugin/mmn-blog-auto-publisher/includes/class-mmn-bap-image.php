<?php
/**
 * Image Generation & Featured Media Engine for MMN Blog Auto Publisher
 * Automatically creates branded 1200x630 banners or sideloads doc images
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Image
{
    /**
     * Curated pool of verified, high-resolution realistic maritime photography from Unsplash
     */
    public static function get_realistic_maritime_photos()
    {
        return [
            // 1. Navigation Bridge, Deck Officers, Helm, Nautical Science, Captain
            'deck' => [
                'photo-1559136555-9303baea8ebd', // Modern ship bridge with steering helm & radar
                'photo-1544620347-c4fd4a3d5957', // Cargo ship cutting through ocean waves
                'photo-1505705694340-019e1e335916', // Large container ship navigating deep blue ocean
                'photo-1578575437130-527eed3abbec', // Ship wake and ocean horizon
            ],

            // 2. Engine Department, Marine Engineering, ETO, Machinery
            'engine' => [
                'photo-1581091226825-a6a2a5aee158', // High-tech engineering console & monitoring screens
                'photo-1581092160607-ee22621dd758', // Industrial marine machinery & piping
                'photo-1504917599217-d4dc5ebe6122', // Engine technician inspecting machinery
                'photo-1616423640778-28d1b53229bd', // Heavy maritime equipment & terminal
            ],

            // 3. Salary, Career, Commercial Shipping, Ranks & Hierarchy
            'salary' => [
                'photo-1548574505-5e239809ee19', // Commercial cargo freighter in deep blue ocean
                'photo-1563861826100-9cb868fdbe1c', // Open sea ocean container vessel voyage
                'photo-1605745341112-85968b19335b', // Giant container ship fully loaded
                'photo-1518241353330-0f7941c2d9b5', // Massive ocean vessel at full speed
            ],

            // 4. GP Rating, Deckhands, Bosun, Seafarers, Ratings Entry
            'gp_rating' => [
                'photo-1494412574643-ff11b0a5c1c3', // Port containers and cargo deck operations
                'photo-1569263979104-865ab7cd8d13', // Container stack on cargo ship deck
                'photo-1578575437130-527eed3abbec', // Powerful ocean wake from vessel stern
                'photo-1505705694340-019e1e335916', // Ocean merchant vessel at sea
            ],

            // 5. Girls & Women in Merchant Navy
            'girls' => [
                'photo-1573496359142-b8d87734a5a2', // Professional maritime officer portrait
                'photo-1559136555-9303baea8ebd', // Navigation bridge watch and control
                'photo-1548574505-5e239809ee19', // Commercial vessel on ocean voyage
                'photo-1500382017468-9049fed747ef', // Sunrise over open ocean from deck
            ],

            // 6. IMU CET, Maritime Academies, Sponsorship, Cadets & Entrance
            'imu_cet' => [
                'photo-1523240795612-9a054b0db644', // Academy students in collaborative preparation
                'photo-1544620347-c4fd4a3d5957', // Training vessel cutting through sea
                'photo-1563861826100-9cb868fdbe1c', // Commercial ship at sea
                'photo-1518241353330-0f7941c2d9b5', // Large vessel representing career goal
            ],

            // 7. General & Fallback Maritime Photography
            'general' => [
                'photo-1548574505-5e239809ee19',
                'photo-1544620347-c4fd4a3d5957',
                'photo-1563861826100-9cb868fdbe1c',
                'photo-1605745341112-85968b19335b',
                'photo-1518241353330-0f7941c2d9b5',
                'photo-1559136555-9303baea8ebd',
                'photo-1505705694340-019e1e335916',
            ],
        ];
    }

    /**
     * Sideload a realistic, high-resolution maritime photograph
     * Uses live Unsplash search API when an Access Key is configured,
     * otherwise falls back to the verified curated maritime photography pool.
     */
    public static function fetch_realistic_maritime_image($post_id, $title, $keyword, $category_name = '')
    {
        $img_url = '';
        $unsplash_key = get_option('mmn_bap_unsplash_access_key', '');
        $theme_data = self::detect_keyword_theme($keyword, $title);
        $theme_key  = $theme_data['theme'] ?? 'general';

        // 1. Try dynamic Unsplash Search API if API key is configured
        if (! empty($unsplash_key)) {
            $search_term = ! empty($keyword) ? $keyword : $title;
            // Ensure search includes maritime / ocean context
            if (stripos($search_term, 'ship') === false && stripos($search_term, 'maritime') === false && stripos($search_term, 'navy') === false && stripos($search_term, 'ocean') === false) {
                $search_term .= ' maritime ship';
            }
            $api_url = "https://api.unsplash.com/search/photos?query=" . urlencode($search_term) . "&orientation=landscape&per_page=12";
            $res = wp_remote_get($api_url, [
                'headers' => [
                    'Authorization'  => 'Client-ID ' . $unsplash_key,
                    'Accept-Version' => 'v1',
                ],
                'timeout' => 10,
            ]);

            if (! is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
                $data = json_decode(wp_remote_retrieve_body($res), true);
                if (! empty($data['results'])) {
                    $idx = (! empty($post_id) ? (int)$post_id : abs(crc32($title))) % count($data['results']);
                    $chosen = $data['results'][$idx];
                    if (! empty($chosen['urls']['raw'])) {
                        $img_url = $chosen['urls']['raw'] . '&w=1200&h=630&fit=crop&q=85&auto=format';
                    } elseif (! empty($chosen['urls']['regular'])) {
                        $img_url = $chosen['urls']['regular'];
                    }
                }
            }
        }

        // 2. Fallback to curated realistic pool if live API didn't return an image
        if (empty($img_url)) {
            $theme_data = self::detect_keyword_theme($keyword, $title);
            $theme_key  = $theme_data['theme'] ?? 'general';

            $photos_pool = self::get_realistic_maritime_photos();
            $candidates  = $photos_pool[$theme_key] ?? $photos_pool['general'];

            // Pick photo deterministically based on post_id or CRC32 hash so each post receives a unique consistent image
            $seed_num = ! empty($post_id) ? (int)$post_id : abs(crc32($title . $keyword));
            $photo_id = $candidates[$seed_num % count($candidates)];

            // Unsplash direct URL with high-res 1200x630 crop (1.91:1 ratio)
            $img_url = "https://images.unsplash.com/{$photo_id}?w=1200&h=630&fit=crop&q=85&auto=format";
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp_file = download_url($img_url, 15);
        if (is_wp_error($tmp_file)) {
            // Fallback to GD banner if download fails
            return self::generate_branded_banner($post_id, $title, $keyword, $category_name);
        }

        $clean_title = sanitize_title($title);

        // Auto-optimize and convert downloaded photo to WebP (reduces size to 30-60 KB)
        $auto_webp = get_option('mmn_bap_auto_convert_webp', '1');
        $final_tmp = $tmp_file;
        $final_ext = 'jpg';
        if ($auto_webp === '1') {
            $opt = self::optimize_and_convert_file($tmp_file, ['delete_orig' => true]);
            if (! empty($opt['success']) && ! empty($opt['webp_path'])) {
                $final_tmp = $opt['webp_path'];
                $final_ext = 'webp';
            }
        }

        $file_array = [
            'name'     => "maritime-{$clean_title}.{$final_ext}",
            'tmp_name' => $final_tmp,
        ];

        // Sideload into WordPress Media Library
        $attachment_id = media_handle_sideload($file_array, $post_id, $title);

        if (is_wp_error($attachment_id)) {
            @unlink($final_tmp);
            return self::generate_branded_banner($post_id, $title, $keyword, $category_name);
        }

        // Set alt text & title
        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($title));
        wp_update_post([
            'ID'         => $attachment_id,
            'post_title' => sanitize_text_field($title),
        ]);

        // Attach as featured image
        set_post_thumbnail($post_id, $attachment_id);
        $attachment_url = wp_get_attachment_url($attachment_id);

        // Sync with Yoast SEO OpenGraph and Twitter
        self::sync_yoast_social_images($post_id, $attachment_id, $attachment_url);

        return [
            'success'       => true,
            'attachment_id' => $attachment_id,
            'url'           => $attachment_url,
            'source'        => 'unsplash_realistic',
            'theme'         => $theme_key,
        ];
    }

    /**
     * Resolve, generate and attach featured image for a post
     */
    public static function process_post_image($post_id, $title, $keyword, $category_name = 'Courses & Training', $raw_html = '', $force_theme = '')
    {
        // 1. Fetch realistic high-res maritime photography
        $realistic = self::fetch_realistic_maritime_image($post_id, $title, $keyword, $category_name);
        if (! empty($realistic['success'])) {
            return $realistic;
        }

        // 2. Fallback to branded GD banner if realistic fetch fails
        $generated = self::generate_branded_banner($post_id, $title, $keyword, $category_name, $force_theme);
        if ($generated['success']) {
            self::sync_yoast_social_images($post_id, $generated['attachment_id'], $generated['url']);
            return $generated;
        }

        return ['success' => false, 'message' => 'Could not generate or fetch realistic image.'];
    }

    /**
     * Regenerate image for an existing post with realistic maritime photography
     */
    public static function regenerate_image($post_id, $title, $keyword, $category_name = 'Courses & Training', $force_theme = '')
    {
        // Delete old attachment if generated previously
        $old_thumb_id = get_post_thumbnail_id($post_id);
        if ($old_thumb_id) {
            wp_delete_attachment($old_thumb_id, true);
            delete_post_thumbnail($post_id);
        }

        return self::fetch_realistic_maritime_image($post_id, $title, $keyword, $category_name);
    }

    /**
     * Upgrade all published posts to realistic maritime images
     */
    public static function upgrade_all_posts_to_realistic_images($post_ids = [])
    {
        @set_time_limit(300);
        $args = [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
        ];
        if (! empty($post_ids)) {
            $args['post__in'] = array_map('intval', (array) $post_ids);
        }

        $posts = get_posts($args);

        $updated = 0;
        foreach ($posts as $p) {
            $thumb_id  = get_post_thumbnail_id($p->ID);
            $thumb_url = $thumb_id ? wp_get_attachment_url($thumb_id) : '';

            // If no thumb or has mmn-featured GD banner or specific IDs requested
            if (empty($thumb_url) || strpos($thumb_url, 'mmn-featured-') !== false || ! empty($post_ids)) {
                if ($thumb_id && strpos($thumb_url, 'mmn-featured-') !== false) {
                    wp_delete_attachment($thumb_id, true);
                    delete_post_thumbnail($p->ID);
                }
                $res = self::fetch_realistic_maritime_image($p->ID, $p->post_title, $p->post_title);
                if (! empty($res['success'])) {
                    $updated++;
                    // Reapply master layout only to this specific post
                    MMN_BAP_Elementor::apply_master_layout_to_post($p->ID);
                }
            }
        }

        return [
            'success' => true,
            'updated' => $updated,
            'total'   => count($posts),
        ];
    }

    public static function detect_keyword_theme($keyword, $title = '')
    {
        $text = strtolower($keyword . ' ' . $title);

        // 1. Marine Engineering / Engine Department
        if (preg_match('/marine engineer|engine cadet|gme|dme|eto|electro technical|tme|chief engineer|engine room|marine machinery|propulsion/i', $text)) {
            return [
                'theme'       => 'engine',
                'badge'       => '⚙️ MARINE ENGINEERING & ENGINE DEPT',
                'badge_color' => [234, 88, 12],   // Amber/Orange #ea580c
                'accent_hues' => [180, 83, 9],    // Deep amber
                'highlights'  => '✓ MEO Class IV / Class II COC  •  ✓ Workshop Training  •  ✓ Marine Tech Cadre',
                'icon'        => 'gear',
            ];
        }

        // 2. Girls & Women Seafarers
        if (preg_match('/girl|girls|female|women|woman|lady cadet/i', $text)) {
            return [
                'theme'       => 'girls',
                'badge'       => '⚓ WOMEN SEAFARERS IN MERCHANT NAVY',
                'badge_color' => [124, 58, 237],  // Violet #7c3aed
                'accent_hues' => [91, 33, 182],   // Deep violet
                'highlights'  => '✓ Special DG Fee Concessions  •  ✓ 100% Placement Sponsorship  •  ✓ Safe Global Career',
                'icon'        => 'star',
            ];
        }

        // 3. GP Rating & Ratings Entry
        if (preg_match('/gp rating|general purpose rating|saloon rating|seaman|ratings|ordinary seaman|bosun|oilman|fitter|motorman|cdc/i', $text)) {
            return [
                'theme'       => 'gp_rating',
                'badge'       => '🚢 GP RATING & DECK/ENGINE RATINGS',
                'badge_color' => [13, 148, 136],  // Teal #0d9488
                'accent_hues' => [17, 94, 89],    // Deep teal
                'highlights'  => '✓ 6-Month DG Pre-Sea  •  ✓ Indian CDC Issued  •  ✓ Deck & Engine Dual Entry',
                'icon'        => 'ship',
            ];
        }

        // 4. IMU CET & Entrance Sponsorship
        if (preg_match('/imu cet|sponsorship|entrance exam|anglo eastern|great eastern|synergy|fleet|mock test|sample paper|cutoff|rank/i', $text)) {
            return [
                'theme'       => 'imu_cet',
                'badge'       => '🎯 IMU CET & COMPANY SPONSORSHIP',
                'badge_color' => [79, 70, 229],   // Indigo #4f46e5
                'accent_hues' => [55, 48, 163],   // Deep indigo
                'highlights'  => '✓ Top Shipping Co Sponsorship  •  ✓ Online Mock Tests  •  ✓ Rank Booster 2026-27',
                'icon'        => 'target',
            ];
        }

        // 5. Salary, Perks & Career Earnings
        if (preg_match('/salary|pay scale|earnings|in hand|per month|dollar|income|jobs|fresher salary|allowance/i', $text)) {
            return [
                'theme'       => 'salary',
                'badge'       => '💵 SALARY, DOLLAR PAY & CAREER GROWTH',
                'badge_color' => [5, 150, 105],   // Emerald #059669
                'accent_hues' => [4, 120, 87],    // Deep emerald
                'highlights'  => '✓ 100% Tax-Free Dollar Salary  •  ✓ Rank-Wise Pay Scale  •  ✓ Captaincy Fast Track',
                'icon'        => 'growth',
            ];
        }

        // 6. Medicals, Eyesight & Physical Standards
        if (preg_match('/medical|eyesight|vision|color blind|6\/6|fitness|height|weight|physical standard|doctor/i', $text)) {
            return [
                'theme'       => 'medicals',
                'badge'       => '🩺 DG SHIPPING MEDICAL & FITNESS STANDARDS',
                'badge_color' => [225, 29, 72],   // Rose #e11d48
                'accent_hues' => [190, 18, 60],   // Deep rose
                'highlights'  => '✓ Strict DG Eyesight Norms  •  ✓ Approved Medical Doctors  •  ✓ Age & Fitness Rules',
                'icon'        => 'medical',
            ];
        }

        // 7. Colleges, Academies & Fees
        if (preg_match('/college|colleges|institute|academy|ranking|fees|hostel|admission/i', $text)) {
            return [
                'theme'       => 'colleges',
                'badge'       => '🏫 APPROVED MARITIME COLLEGES & ACADEMIES',
                'badge_color' => [217, 119, 6],   // Amber #d97706
                'accent_hues' => [180, 83, 9],    // Deep amber
                'highlights'  => '✓ DG Shipping Grade A1  •  ✓ Campus Placement Audits  •  ✓ Fee Comparison 2026-27',
                'icon'        => 'crest',
            ];
        }

        // 8. Deck Cadet & Navigation (Default Maritime)
        return [
            'theme'       => 'deck',
            'badge'       => '⚓ DECK DEPARTMENT & NAUTICAL SCIENCE',
            'badge_color' => [37, 99, 235],   // Royal Blue #2563eb
            'accent_hues' => [30, 64, 175],   // Deep blue
            'highlights'  => '✓ DG Approved Sea-Time  •  ✓ IMU DNS & B.Sc Nautical  •  ✓ 2nd Mate Route',
            'icon'        => 'compass',
        ];
    }

    /**
     * Extract image from HTML and sideload to WordPress Media Library
     */
    private static function extract_and_sideload_image($html, $post_id, $keyword)
    {
        if (! preg_match('/<img[^>]+src=["\'](https?:\/\/[^"\']+)["\']/i', $html, $matches)) {
            return ['success' => false];
        }

        $img_url = $matches[1];

        // Skip small tracking icons or SVGs
        if (strpos($img_url, '.svg') !== false || strpos($img_url, 'submit-spin') !== false) {
            return ['success' => false];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $desc = ucwords($keyword) . ' - My Merchant Navy';
        $attach_id = media_sideload_image($img_url, $post_id, $desc, 'id');

        if (is_wp_error($attach_id)) {
            return ['success' => false, 'message' => $attach_id->get_error_message()];
        }

        set_post_thumbnail($post_id, $attach_id);
        update_post_meta($attach_id, '_wp_attachment_image_alt', $keyword);

        return [
            'success'       => true,
            'attachment_id' => $attach_id,
            'url'           => wp_get_attachment_url($attach_id),
            'source'        => 'doc_extracted',
        ];
    }

    /**
     * Generate branded 1200x630 JPEG banner using PHP GD & FreeType
     */
    public static function generate_branded_banner($post_id, $title, $keyword, $category_name, $force_theme = '')
    {
        if (! extension_loaded('gd')) {
            return ['success' => false, 'message' => 'PHP GD extension is not available.'];
        }

        $width  = 1200;
        $height = 630;

        $im = imagecreatetruecolor($width, $height);
        if (! $im) {
            return ['success' => false, 'message' => 'Failed to initialize GD canvas.'];
        }

        // Enable anti-aliasing
        if (function_exists('imageantialias')) {
            imageantialias($im, true);
        }

        // Resolve keyword-relevant theme
        $theme_data = self::detect_keyword_theme($keyword, $title);
        if (! empty($force_theme)) {
            $all_themes = [
                'deck'      => ['badge' => '⚓ DECK DEPARTMENT & NAUTICAL SCIENCE', 'badge_color' => [37, 99, 235], 'accent_hues' => [30, 64, 175], 'highlights' => '✓ DG Approved Sea-Time  •  ✓ IMU DNS & B.Sc Nautical  •  ✓ 2nd Mate Route', 'icon' => 'compass'],
                'engine'    => ['badge' => '⚙️ MARINE ENGINEERING & ENGINE DEPT', 'badge_color' => [234, 88, 12], 'accent_hues' => [180, 83, 9], 'highlights' => '✓ MEO Class IV / Class II COC  •  ✓ Workshop Training  •  ✓ Marine Tech Cadre', 'icon' => 'gear'],
                'gp_rating' => ['badge' => '🚢 GP RATING & DECK/ENGINE RATINGS', 'badge_color' => [13, 148, 136], 'accent_hues' => [17, 94, 89], 'highlights' => '✓ 6-Month DG Pre-Sea  •  ✓ Indian CDC Issued  •  ✓ Deck & Engine Dual Entry', 'icon' => 'ship'],
                'imu_cet'   => ['badge' => '🎯 IMU CET & COMPANY SPONSORSHIP', 'badge_color' => [79, 70, 229], 'accent_hues' => [55, 48, 163], 'highlights' => '✓ Top Shipping Co Sponsorship  •  ✓ Online Mock Tests  •  ✓ Rank Booster 2026-27', 'icon' => 'target'],
                'salary'    => ['badge' => '💵 SALARY, DOLLAR PAY & CAREER GROWTH', 'badge_color' => [5, 150, 105], 'accent_hues' => [4, 120, 87], 'highlights' => '✓ 100% Tax-Free Dollar Salary  •  ✓ Rank-Wise Pay Scale  •  ✓ Captaincy Fast Track', 'icon' => 'growth'],
                'girls'     => ['badge' => '⚓ WOMEN SEAFARERS IN MERCHANT NAVY', 'badge_color' => [124, 58, 237], 'accent_hues' => [91, 33, 182], 'highlights' => '✓ Special DG Fee Concessions  •  ✓ 100% Placement Sponsorship  •  ✓ Safe Global Career', 'icon' => 'star'],
                'medicals'  => ['badge' => '🩺 DG SHIPPING MEDICAL & FITNESS STANDARDS', 'badge_color' => [225, 29, 72], 'accent_hues' => [190, 18, 60], 'highlights' => '✓ Strict DG Eyesight Norms  •  ✓ Approved Medical Doctors  •  ✓ Age & Fitness Rules', 'icon' => 'medical'],
                'colleges'  => ['badge' => '🏫 APPROVED MARITIME COLLEGES & ACADEMIES', 'badge_color' => [217, 119, 6], 'accent_hues' => [180, 83, 9], 'highlights' => '✓ DG Shipping Grade A1  •  ✓ Campus Placement Audits  •  ✓ Fee Comparison 2026-27', 'icon' => 'crest'],
            ];
            if (isset($all_themes[$force_theme])) {
                $theme_data = array_merge(['theme' => $force_theme], $all_themes[$force_theme]);
            }
        }

        // 1. Draw Thematic Deep Navy Gradient Background (#0B1F4A to themed deep tone)
        $accent_rgb = $theme_data['accent_hues'];
        for ($y = 0; $y < $height; $y++) {
            $factor = $y / $height;
            $r = (int) (11 + ($accent_rgb[0] * 0.4 - 11) * $factor);
            $g = (int) (31 + ($accent_rgb[1] * 0.4 - 31) * $factor);
            $b = (int) (74 + ($accent_rgb[2] * 0.4 - 74) * $factor);
            $line_color = imagecolorallocate($im, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
            imageline($im, 0, $y, $width, $y, $line_color);
        }

        // 2. Draw Decorative Thematic Watermark Icon in top right
        $watermark_color = imagecolorallocatealpha($im, 255, 255, 255, 118);
        $cx = 1040;
        $cy = 160;

        self::draw_theme_watermark($im, $theme_data['icon'], $cx, $cy, $watermark_color);

        // 3. Resolve Font Files
        $font_bold = MMN_BAP_PLUGIN_DIR . 'assets/fonts/heading-bold.ttf';
        $font_reg  = MMN_BAP_PLUGIN_DIR . 'assets/fonts/body-regular.ttf';

        if (! file_exists($font_bold)) {
            $sys_fonts = glob('/usr/share/fonts/**/*.ttf');
            $font_bold = $sys_fonts[0] ?? '';
            $font_reg  = $font_bold;
        }

        // Colors
        $white       = imagecolorallocate($im, 255, 255, 255);
        $light_blue  = imagecolorallocate($im, 147, 197, 253); // #93c5fd
        $slate_blue  = imagecolorallocate($im, 148, 163, 184); // #94a3b8
        $card_border = imagecolorallocatealpha($im, 255, 255, 255, 105);

        $badge_rgb   = $theme_data['badge_color'];
        $badge_bg    = imagecolorallocate($im, $badge_rgb[0], $badge_rgb[1], $badge_rgb[2]);

        // 4. Draw Inner Frame Border
        imagerectangle($im, 40, 40, $width - 40, $height - 40, $card_border);

        // 5. Draw Keyword-Relevant Category Badge Pill
        $badge_text = $theme_data['badge'];
        $badge_x = 75;
        $badge_y = 80;
        $badge_w = 460;
        $badge_h = 38;
        imagefilledrectangle($im, $badge_x, $badge_y, $badge_x + $badge_w, $badge_y + $badge_h, $badge_bg);

        if (! empty($font_bold) && file_exists($font_bold)) {
            imagettftext($im, 12, 0, $badge_x + 18, $badge_y + 25, $white, $font_bold, $badge_text);
        } else {
            imagestring($im, 4, $badge_x + 15, $badge_y + 10, $badge_text, $white);
        }

        // 6. Draw Word-Wrapped Title
        $title_text = self::clean_title_for_image($title, $keyword);
        $title_y_start = 200;

        if (! empty($font_bold) && file_exists($font_bold)) {
            $lines = self::wrap_text($title_text, $font_bold, 36, 960);
            $curr_y = $title_y_start;
            foreach ($lines as $line) {
                imagettftext($im, 36, 0, 75, $curr_y, $white, $font_bold, $line);
                $curr_y += 56;
            }
        } else {
            imagestring($im, 5, 75, $title_y_start, substr($title_text, 0, 50), $white);
            if (strlen($title_text) > 50) {
                imagestring($im, 5, 75, $title_y_start + 30, substr($title_text, 50, 50), $white);
            }
        }

        // 7. Keyword-Relevant Highlights Bar
        $features_y = 480;
        $features_text = $theme_data['highlights'];
        if (! empty($font_reg) && file_exists($font_reg)) {
            imagettftext($im, 16, 0, 75, $features_y, $light_blue, $font_reg, $features_text);
        } else {
            imagestring($im, 4, 75, $features_y, $features_text, $light_blue);
        }

        // 8. Brand Watermark Footer
        imageline($im, 75, 525, $width - 75, 525, $card_border);
        $footer_y = 565;

        if (! empty($font_bold) && file_exists($font_bold)) {
            imagettftext($im, 18, 0, 75, $footer_y, $white, $font_bold, 'MyMerchantNavy.com');
            imagettftext($im, 14, 0, 310, $footer_y, $slate_blue, $font_reg, '|  Official Merchant Navy Examination & Career Platform');
        } else {
            imagestring($im, 5, 75, $footer_y - 10, 'MyMerchantNavy.com | Official Portal', $white);
        }

        // 9. Save Image to WordPress Uploads
        $upload_dir = wp_upload_dir();
        $slug = sanitize_title($keyword);
        $filename = 'mmn-featured-' . $slug . '-' . time() . '.jpg';
        $filepath = $upload_dir['path'] . '/' . $filename;

        imagejpeg($im, $filepath, 92);
        imagedestroy($im);

        if (! file_exists($filepath)) {
            return ['success' => false, 'message' => 'Failed to save JPEG file to uploads directory.'];
        }

        // 10. Register Attachment in Media Library
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment = [
            'post_mime_type' => 'image/jpeg',
            'post_title'     => $title,
            'post_content'   => '',
            'post_status'    => 'inherit',
        ];

        $attach_id = wp_insert_attachment($attachment, $filepath, $post_id);
        if (! is_wp_error($attach_id)) {
            $attach_data = wp_generate_attachment_metadata($attach_id, $filepath);
            wp_update_attachment_metadata($attach_id, $attach_data);
            set_post_thumbnail($post_id, $attach_id);
            update_post_meta($attach_id, '_wp_attachment_image_alt', $keyword);

            return [
                'success'       => true,
                'attachment_id' => $attach_id,
                'url'           => wp_get_attachment_url($attach_id),
                'source'        => 'generated_banner',
                'theme'         => $theme_data['theme'],
            ];
        }

        return ['success' => false, 'message' => 'Attachment registration failed.'];
    }

    /**
     * Draw theme-specific watermark icons
     */
    private static function draw_theme_watermark($im, $icon_type, $cx, $cy, $color)
    {
        switch ($icon_type) {
            case 'gear':
                // Concentric gears
                imagearc($im, $cx, $cy, 220, 220, 0, 360, $color);
                imagearc($im, $cx, $cy, 140, 140, 0, 360, $color);
                imagearc($im, $cx, $cy, 60, 60, 0, 360, $color);
                for ($a = 0; $a < 360; $a += 30) {
                    $rad = deg2rad($a);
                    $x1 = $cx + cos($rad) * 90;
                    $y1 = $cy + sin($rad) * 90;
                    $x2 = $cx + cos($rad) * 125;
                    $y2 = $cy + sin($rad) * 125;
                    imageline($im, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
                }
                break;

            case 'growth':
                // Bar chart & ascending trend arrow
                imagearc($im, $cx, $cy, 240, 240, 0, 360, $color);
                imagerectangle($im, $cx - 80, $cy + 20, $cx - 50, $cy + 80, $color);
                imagerectangle($im, $cx - 35, $cy - 10, $cx - 5, $cy + 80, $color);
                imagerectangle($im, $cx + 10, $cy - 40, $cx + 40, $cy + 80, $color);
                imagerectangle($im, $cx + 55, $cy - 70, $cx + 85, $cy + 80, $color);
                imageline($im, $cx - 85, $cy + 25, $cx + 90, $cy - 75, $color);
                break;

            case 'medical':
                // Medical cross inside double ring
                imagearc($im, $cx, $cy, 240, 240, 0, 360, $color);
                imagearc($im, $cx, $cy, 210, 210, 0, 360, $color);
                imagerectangle($im, $cx - 20, $cy - 70, $cx + 20, $cy + 70, $color);
                imagerectangle($im, $cx - 70, $cy - 20, $cx + 70, $cy + 20, $color);
                break;

            case 'target':
                // Concentric reticle crosshair
                imagearc($im, $cx, $cy, 250, 250, 0, 360, $color);
                imagearc($im, $cx, $cy, 180, 180, 0, 360, $color);
                imagearc($im, $cx, $cy, 110, 110, 0, 360, $color);
                imagearc($im, $cx, $cy, 40, 40, 0, 360, $color);
                imageline($im, $cx - 140, $cy, $cx + 140, $cy, $color);
                imageline($im, $cx, $cy - 140, $cx, $cy + 140, $color);
                break;

            case 'star':
                // 8-pointed star & compass ring
                imagearc($im, $cx, $cy, 230, 230, 0, 360, $color);
                imagearc($im, $cx, $cy, 170, 170, 0, 360, $color);
                imageline($im, $cx, $cy - 110, $cx, $cy + 110, $color);
                imageline($im, $cx - 110, $cy, $cx + 110, $cy, $color);
                imageline($im, $cx - 75, $cy - 75, $cx + 75, $cy + 75, $color);
                imageline($im, $cx - 75, $cy + 75, $cx + 75, $cy - 75, $color);
                break;

            case 'ship':
            case 'crest':
            case 'compass':
            default:
                // Classic maritime compass rose
                imagearc($im, $cx, $cy, 260, 260, 0, 360, $color);
                imagearc($im, $cx, $cy, 220, 220, 0, 360, $color);
                imagearc($im, $cx, $cy, 180, 180, 0, 360, $color);
                imageline($im, $cx - 140, $cy, $cx + 140, $cy, $color);
                imageline($im, $cx, $cy - 140, $cx, $cy + 140, $color);
                imageline($im, $cx - 95, $cy - 95, $cx + 95, $cy + 95, $color);
                imageline($im, $cx - 95, $cy + 95, $cx + 95, $cy - 95, $color);
                break;
        }
    }

    /**
     * Clean and format title for display on banner
     */
    private static function clean_title_for_image($title, $keyword)
    {
        $clean = str_replace([' (2026-27)', ' (2026)', ' | My Merchant Navy'], '', $title);
        $clean = trim($clean);
        if (strlen($clean) > 85) {
            $clean = substr($clean, 0, 82) . '...';
        }
        return $clean;
    }

    /**
     * Wrap text nicely for GD canvas
     */
    private static function wrap_text($text, $font, $font_size, $max_width)
    {
        $words = explode(' ', $text);
        $lines = [];
        $current_line = '';

        foreach ($words as $word) {
            $test_line = $current_line . ($current_line === '' ? '' : ' ') . $word;
            $bbox = imagettfbbox($font_size, 0, $font, $test_line);
            $line_width = $bbox[2] - $bbox[0];

            if ($line_width > $max_width && $current_line !== '') {
                $lines[] = $current_line;
                $current_line = $word;
            } else {
                $current_line = $test_line;
            }
        }

        if ($current_line !== '') {
            $lines[] = $current_line;
        }

        return array_slice($lines, 0, 3);
    }

    /**
     * Sync image to Yoast SEO social meta
     */
    public static function sync_yoast_social_images($post_id, $attach_id, $image_url)
    {
        update_post_meta($post_id, '_yoast_wpseo_opengraph-image', $image_url);
        update_post_meta($post_id, '_yoast_wpseo_opengraph-image-id', $attach_id);
        update_post_meta($post_id, '_yoast_wpseo_twitter-image', $image_url);
    }

    /**
     * Convert and compress an image file to WebP (and optionally AVIF),
     * resizing down to max dimensions to drastically reduce KB size.
     *
     * @param string $file_path Absolute path to the source image file
     * @param array  $options   Override options (quality, max_width, format, delete_orig)
     * @return array Result metadata with paths and byte savings
     */
    public static function optimize_and_convert_file($file_path, $options = [])
    {
        if (! file_exists($file_path) || ! is_readable($file_path)) {
            return ['success' => false, 'error' => 'File does not exist or is not readable.'];
        }

        $orig_size = filesize($file_path);
        if ($orig_size === 0) {
            return ['success' => false, 'error' => 'File is empty.'];
        }

        $max_w       = ! empty($options['max_width']) ? (int) $options['max_width'] : (int) get_option('mmn_bap_image_max_width', 1200);
        $quality     = ! empty($options['quality']) ? (int) $options['quality'] : (int) get_option('mmn_bap_image_quality', 82);
        $gen_avif    = isset($options['generate_avif']) ? (bool) $options['generate_avif'] : (get_option('mmn_bap_auto_convert_avif', '1') === '1');
        $delete_orig = isset($options['delete_orig']) ? (bool) $options['delete_orig'] : (get_option('mmn_bap_delete_orig_jpegs', '0') === '1');

        $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        $img = null;

        if ($ext === 'jpg' || $ext === 'jpeg') {
            $img = @imagecreatefromjpeg($file_path);
        } elseif ($ext === 'png') {
            $img = @imagecreatefrompng($file_path);
        } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($file_path);
        } elseif ($ext === 'avif' && function_exists('imagecreatefromavif')) {
            $img = @imagecreatefromavif($file_path);
        } elseif ($ext === 'gif') {
            $img = @imagecreatefromgif($file_path);
        }

        if (! $img && function_exists('imagecreatefromstring')) {
            $raw = @file_get_contents($file_path);
            if ($raw) {
                $img = @imagecreatefromstring($raw);
            }
        }

        if (! $img) {
            return ['success' => false, 'error' => 'Could not decode image format with GD.'];
        }

        $w = imagesx($img);
        $h = imagesy($img);

        // Resize down to max width if needed, preserving aspect ratio
        if ($w > $max_w && $max_w > 100) {
            $new_h   = intval($h * ($max_w / $w));
            $resized = imagecreatetruecolor($max_w, $new_h);

            // Handle transparency for PNGs
            imagealphablending($resized, false);
            imagesavealpha($resized, true);

            imagecopyresampled($resized, $img, 0, 0, 0, 0, $max_w, $new_h, $w, $h);
            imagedestroy($img);
            $img = $resized;
            $w   = $max_w;
            $h   = $new_h;
        }

        // Generate WebP
        $path_no_ext = preg_replace('/\.[^.]+$/', '', $file_path);
        $webp_path   = $path_no_ext . '.webp';

        // Prepare alpha handling for WebP output
        if (function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);

        $saved_webp = imagewebp($img, $webp_path, $quality);

        // Optional AVIF generation alongside WebP
        $avif_path = '';
        if ($gen_avif && function_exists('imageavif')) {
            $avif_path = $path_no_ext . '.avif';
            @imageavif($img, $avif_path, max(50, $quality - 7));
        }

        imagedestroy($img);

        if (! $saved_webp || ! file_exists($webp_path)) {
            return ['success' => false, 'error' => 'Failed to save WebP output file.'];
        }

        $new_size = filesize($webp_path);

        // Delete original heavy JPEG/PNG if configured and path differs
        if ($delete_orig && $webp_path !== $file_path && file_exists($file_path)) {
            @unlink($file_path);
        }

        $saved_bytes = max(0, $orig_size - $new_size);
        $saved_pct   = $orig_size > 0 ? round(($saved_bytes / $orig_size) * 100, 1) : 0;

        return [
            'success'       => true,
            'webp_path'     => $webp_path,
            'avif_path'     => $avif_path,
            'orig_size'     => $orig_size,
            'new_size'      => $new_size,
            'saved_bytes'   => $saved_bytes,
            'saved_percent' => $saved_pct,
            'dimensions'    => "{$w}x{$h}",
        ];
    }

    /**
     * Optimize an existing WordPress media attachment to WebP format
     *
     * @param int   $attachment_id
     * @param array $options
     * @return array
     */
    public static function optimize_attachment($attachment_id, $options = [])
    {
        $attachment_id = (int) $attachment_id;
        $file_path     = get_attached_file($attachment_id);

        if (empty($file_path) || ! file_exists($file_path)) {
            return ['success' => false, 'message' => "Attachment #{$attachment_id} file not found."];
        }

        $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
        // If already WebP and not forced, check if resizing or AVIF is needed
        if ($ext === 'webp' && empty($options['force'])) {
            return ['success' => true, 'already_optimized' => true, 'message' => "Attachment #{$attachment_id} is already in WebP format."];
        }

        $res = self::optimize_and_convert_file($file_path, $options);
        if (! $res['success']) {
            return $res;
        }

        // Update WordPress attachment record to point to the new WebP
        $new_webp_path = $res['webp_path'];
        update_attached_file($attachment_id, $new_webp_path);
        wp_update_post([
            'ID'             => $attachment_id,
            'post_mime_type' => 'image/webp',
        ]);

        // Regenerate intermediate sub-sizes
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $new_meta = wp_generate_attachment_metadata($attachment_id, $new_webp_path);
        if (! empty($new_meta)) {
            wp_update_attachment_metadata($attachment_id, $new_meta);
        }

        // If old file was a JPG/PNG and delete_orig is true, delete old file
        $delete_orig = isset($options['delete_orig']) ? (bool) $options['delete_orig'] : (get_option('mmn_bap_delete_orig_jpegs', '0') === '1');
        if ($delete_orig && $file_path !== $new_webp_path && file_exists($file_path)) {
            @unlink($file_path);
        }

        return [
            'success'       => true,
            'attachment_id' => $attachment_id,
            'old_size_kb'   => round($res['orig_size'] / 1024, 2),
            'new_size_kb'   => round($res['new_size'] / 1024, 2),
            'saved_kb'      => round($res['saved_bytes'] / 1024, 2),
            'saved_percent' => $res['saved_percent'],
            'new_url'       => wp_get_attachment_url($attachment_id),
        ];
    }

    /**
     * Automatic hook on WordPress media upload
     */
    public static function handle_upload_optimization($upload)
    {
        $enabled = get_option('mmn_bap_auto_convert_webp', '1');
        if ($enabled !== '1' || empty($upload['file']) || ! empty($upload['error'])) {
            return $upload;
        }

        $type = $upload['type'] ?? '';
        if (strpos($type, 'image/') !== 0 || strpos($type, 'webp') !== false || strpos($type, 'svg') !== false) {
            return $upload;
        }

        $res = self::optimize_and_convert_file($upload['file'], ['delete_orig' => true]);
        if (! empty($res['success']) && ! empty($res['webp_path'])) {
            $upload['file'] = $res['webp_path'];
            $upload['url']  = preg_replace('/\.[^.]+$/', '.webp', $upload['url']);
            $upload['type'] = 'image/webp';
        }

        return $upload;
    }
}
