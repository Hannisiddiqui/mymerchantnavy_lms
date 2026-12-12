<?php
/**
 * Elementor Layout Builder for MMN Blog Auto Publisher
 * Generates identical _elementor_data JSON to match mymerchantnavy.com master layout (Post 7800)
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Elementor
{
    /**
     * Generate Elementor Data JSON string matching Master Post 7800 layout
     */
    public static function build_elementor_data($formatted_data, $wpforms_id = 6434, $thumb_id = null, $thumb_url = null)
    {
        $title     = $formatted_data['title'];
        $body_html = $formatted_data['body_html'];
        $faqs      = $formatted_data['faqs'] ?? [];

        // If thumbnail wasn't passed directly, check formatted_data
        if (empty($thumb_url) && ! empty($formatted_data['featured_image_url'])) {
            $thumb_url = $formatted_data['featured_image_url'];
        }
        if (empty($thumb_id) && ! empty($formatted_data['attachment_id'])) {
            $thumb_id = $formatted_data['attachment_id'];
        }

        // Generate unique IDs for Elementor elements (7 hex chars)
        $id_top_con    = self::rand_id();
        $id_left_col   = self::rand_id();
        $id_title      = self::rand_id();
        $id_img        = self::rand_id();
        $id_toc        = self::rand_id();
        $id_content    = self::rand_id();
        $id_faq_head   = self::rand_id();
        $id_faq_acc    = self::rand_id();
        $id_right_col  = self::rand_id();
        $id_spacer_top = self::rand_id();
        $id_form_con   = self::rand_id();
        $id_wpforms    = self::rand_id();
        $id_spacer_bot = self::rand_id();
        $id_sec_spacer = self::rand_id();

        // 1. Left elements list
        $left_elements = [];

        // Title Heading Widget (H1, 30px, Plus Jakarta Sans, Bold #0B1F4A)
        $left_elements[] = [
            'id'         => $id_title,
            'elType'     => 'widget',
            'widgetType' => 'heading',
            'settings'   => [
                'title'                        => $title,
                'header_size'                  => 'h1',
                'typography_typography'        => 'custom',
                'typography_font_family'       => 'Plus Jakarta Sans',
                'typography_font_size'         => ['unit' => 'px', 'size' => 30, 'sizes' => []],
                'typography_font_size_mobile'  => ['unit' => 'px', 'size' => 24, 'sizes' => []],
                'typography_font_weight'       => '700',
                'typography_line_height'       => ['unit' => 'px', 'size' => 40, 'sizes' => []],
                'title_color'                  => '#0B1F4A',
            ],
            'elements'   => [],
        ];

        // Featured Image Banner Widget (under title, border-radius 10px, matching Post 7800)
        if (! empty($thumb_url)) {
            $left_elements[] = [
                'id'         => $id_img,
                'elType'     => 'widget',
                'widgetType' => 'image',
                'settings'   => [
                    'image'               => [
                        'url'    => $thumb_url,
                        'id'     => $thumb_id ?: '',
                        'size'   => '',
                        'alt'    => $title,
                        'source' => 'library',
                    ],
                    'image_border_radius' => [
                        'unit'     => 'px',
                        'top'      => '10',
                        'right'    => '10',
                        'bottom'   => '10',
                        'left'     => '10',
                        'isLinked' => true,
                    ],
                    '_margin'             => [
                        'unit'     => 'px',
                        'top'      => '0',
                        'right'    => '0',
                        'bottom'   => '25',
                        'left'     => '0',
                        'isLinked' => false,
                    ],
                ],
                'elements'   => [],
            ];
        }

        // Table of Contents Widget (Dark navy #0B1F4A header, bullets, matching Post 7800)
        $left_elements[] = [
            'id'         => $id_toc,
            'elType'     => 'widget',
            'widgetType' => 'table-of-contents',
            'settings'   => [
                'title'                            => 'Table of Contents',
                'exclude_headings_by_selector'     => [],
                'marker_view'                      => 'bullets',
                'no_headings_message'              => 'No headings were found on this page.',
                'hierarchical_view'                => '',
                'header_text_color'                => '#FFFFFF',
                'header_typography_typography'     => 'custom',
                'header_typography_font_family'    => 'Plus Jakarta Sans',
                'header_typography_font_size'      => ['unit' => 'px', 'size' => 20, 'sizes' => []],
                'header_typography_font_size_mobile'=> ['unit' => 'px', 'size' => 15, 'sizes' => []],
                'header_typography_font_weight'    => '600',
                'header_background_color'          => '#0B1F4A',
                'item_text_color_normal'           => '#7A7A7A',
                'item_text_color_hover'            => '#0B1F4A',
                'item_text_underline_normal'       => 'yes',
                'border_color'                     => '#C0C0C0',
                'toggle_button_color'              => '#FFFFFF',
                'marker_color'                     => '#0B1F4A',
            ],
            'elements'   => [],
        ];

        // Body Content Text Editor Widget (Typography & spacing styled via blog-layout.css)
        $left_elements[] = [
            'id'         => $id_content,
            'elType'     => 'widget',
            'widgetType' => 'text-editor',
            'settings'   => [
                '_css_classes'             => 'mmn-article-body',
                'editor'                   => $body_html,
                'typography_typography'    => 'custom',
                'typography_font_family'   => 'Plus Jakarta Sans',
                'typography_font_size'     => ['unit' => 'px', 'size' => 16.5, 'sizes' => []],
                'typography_line_height'   => ['unit' => 'em', 'size' => 1.82, 'sizes' => []],
                'text_color'               => '#334155',
            ],
            'elements'   => [],
        ];

        // If FAQs exist, add FAQ Heading and Accordion (matching Post 7800 #0B1F4A navy bars)
        if (! empty($faqs) && is_array($faqs)) {
            $left_elements[] = [
                'id'         => $id_faq_head,
                'elType'     => 'widget',
                'widgetType' => 'heading',
                'settings'   => [
                    'title'                  => 'Frequently Asked Question',
                    'header_size'            => 'h2',
                    'typography_typography'  => 'custom',
                    'typography_font_family' => 'Plus Jakarta Sans',
                    'typography_font_size'   => ['unit' => 'px', 'size' => 28, 'sizes' => []],
                    'typography_font_weight' => '700',
                    'title_color'            => '#0B1F4A',
                    '_margin'                => ['unit' => 'px', 'top' => '40', 'right' => '0', 'bottom' => '16', 'left' => '0', 'isLinked' => false],
                ],
                'elements'   => [],
            ];

            // Build Nested Accordion Elements
            $accordion_items    = [];
            $accordion_children = [];

            foreach ($faqs as $faq) {
                $faq_item_id = self::rand_id();
                $faq_con_id  = self::rand_id();
                $faq_txt_id  = self::rand_id();

                $accordion_items[] = [
                    '_id'        => $faq_item_id,
                    'item_title' => $faq['question'],
                ];

                $accordion_children[] = [
                    'id'       => $faq_con_id,
                    'elType'   => 'container',
                    'settings' => [
                        'content_width' => 'full',
                    ],
                    'elements' => [
                        [
                            'id'         => $faq_txt_id,
                            'elType'     => 'widget',
                            'widgetType' => 'text-editor',
                            'settings'   => [
                                'editor' => '<p>' . esc_html($faq['answer']) . '</p>',
                            ],
                            'elements'   => [],
                        ],
                    ],
                ];
            }

            $left_elements[] = [
                'id'         => $id_faq_acc,
                'elType'     => 'widget',
                'widgetType' => 'nested-accordion',
                'settings'   => [
                    'items'                                  => $accordion_items,
                    'title_typography_typography'            => 'custom',
                    'title_typography_font_family'           => 'Plus Jakarta Sans',
                    'title_typography_font_weight'           => '700',
                    'accordion_background_normal_background' => 'classic',
                    'accordion_background_normal_color'      => '#0B1F4A',
                    'normal_title_color'                     => '#FFFFFF',
                    'hover_title_color'                      => '#E2E8F0',
                    'active_title_color'                     => '#FFFFFF',
                ],
                'elements'   => $accordion_children,
            ];
        }

        // 2. Right elements list (Sidebar: Sticky Container with WPForms)
        $right_elements = [
            [
                'id'         => $id_spacer_top,
                'elType'     => 'widget',
                'widgetType' => 'spacer',
                'settings'   => [
                    'space' => ['unit' => 'px', 'size' => 20, 'sizes' => []],
                ],
                'elements'   => [],
            ],
            // Sticky Container (#sticky)
            [
                'id'       => $id_form_con,
                'elType'   => 'container',
                'settings' => [
                    'content_width' => 'full',
                    '_element_id'   => 'sticky',
                    'border_border' => 'solid',
                    'border_width'  => ['unit' => 'px', 'top' => '1', 'right' => '1', 'bottom' => '1', 'left' => '1', 'isLinked' => true],
                    'border_color'  => '#0B1F4AC2',
                    'border_radius' => ['unit' => 'px', 'top' => '8', 'right' => '8', 'bottom' => '8', 'left' => '8', 'isLinked' => true],
                    'padding'       => ['unit' => 'px', 'top' => '10', 'right' => '25', 'bottom' => '10', 'left' => '25', 'isLinked' => false],
                    'custom_css'    => self::get_sticky_css(),
                ],
                'elements' => [
                    [
                        'id'         => $id_wpforms,
                        'elType'     => 'widget',
                        'widgetType' => 'wpforms',
                        'settings'   => [
                            'form_id'                  => (string) $wpforms_id,
                            '_css_classes'             => 'form',
                            'display_form_name'        => 'yes',
                            'display_form_description' => 'yes',
                            'custom_css'               => self::get_form_custom_css(),
                        ],
                        'elements'   => [],
                    ],
                ],
            ],
            [
                'id'         => $id_spacer_bot,
                'elType'     => 'widget',
                'widgetType' => 'spacer',
                'settings'   => [
                    'space' => ['unit' => 'px', 'size' => 40, 'sizes' => []],
                ],
                'elements'   => [],
            ],
        ];

        // 3. Top-level Container (Row flex: 70% left, 30% right)
        $elementor_structure = [
            [
                'id'       => $id_top_con,
                'elType'   => 'container',
                'settings' => [
                    'content_width'  => 'full',
                    'flex_direction' => 'row',
                    'padding'        => ['unit' => 'px', 'top' => '0', 'right' => '80', 'bottom' => '40', 'left' => '120', 'isLinked' => false],
                    'padding_mobile' => ['unit' => 'px', 'top' => '0', 'right' => '16', 'bottom' => '30', 'left' => '16', 'isLinked' => false],
                    'flex_gap'       => ['column' => '30', 'row' => '0', 'isLinked' => false, 'unit' => 'px', 'size' => 30],
                ],
                'elements' => [
                    // Column 1 (Left 70%)
                    [
                        'id'       => $id_left_col,
                        'elType'   => 'container',
                        'settings' => [
                            'content_width'  => 'full',
                            'width'          => ['unit' => '%', 'size' => 70, 'sizes' => []],
                            'width_mobile'   => ['unit' => '%', 'size' => 100, 'sizes' => []],
                            'padding'        => ['unit' => 'px', 'top' => '0', 'right' => '60', 'bottom' => '0', 'left' => '60', 'isLinked' => false],
                            'padding_mobile' => ['unit' => 'px', 'top' => '0', 'right' => '16', 'bottom' => '0', 'left' => '16', 'isLinked' => false],
                            'background_background' => 'classic',
                            'background_color'      => '#FFFFFF',
                        ],
                        'elements' => $left_elements,
                    ],
                    // Column 2 (Right 30%)
                    [
                        'id'       => $id_right_col,
                        'elType'   => 'container',
                        'settings' => [
                            'content_width' => 'full',
                            'width'         => ['unit' => '%', 'size' => 30, 'sizes' => []],
                            'width_mobile'  => ['unit' => '%', 'size' => 100, 'sizes' => []],
                            'padding'       => ['unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '20', 'isLinked' => false],
                        ],
                        'elements' => $right_elements,
                    ],
                ],
            ],
            // Bottom spacer section
            [
                'id'       => $id_sec_spacer,
                'elType'   => 'container',
                'settings' => [
                    'content_width' => 'full',
                ],
                'elements' => [
                    [
                        'id'         => self::rand_id(),
                        'elType'     => 'widget',
                        'widgetType' => 'spacer',
                        'settings'   => [
                            'space' => ['unit' => 'px', 'size' => 60, 'sizes' => []],
                        ],
                        'elements'   => [],
                    ],
                ],
            ],
        ];

        return wp_json_encode($elementor_structure);
    }

    /**
     * Apply Master Layout (Post 7800) to an individual WordPress post
     *
     * @param int $post_id
     * @return array ['success' => bool, 'message' => string]
     */
    public static function apply_master_layout_to_post($post_id)
    {
        $post = get_post($post_id);
        if (! $post || $post->post_type !== 'post') {
            return ['success' => false, 'message' => "Post #{$post_id} not found."];
        }

        $title   = $post->post_title;
        $content = $post->post_content;

        // If post_content is very short (under 200 chars) or missing, check queue content_html
        if (strlen(trim(strip_tags($content))) < 200) {
            global $wpdb;
            $queue_table = $wpdb->prefix . 'mmn_blog_queue';
            $queue_row   = $wpdb->get_row($wpdb->prepare("SELECT content_html FROM {$queue_table} WHERE post_id = %d", $post_id));
            if ($queue_row && ! empty($queue_row->content_html) && strlen($queue_row->content_html) > 200) {
                $content = $queue_row->content_html;
            }
        }

        // 1. Featured Image: check or upgrade to realistic maritime photo
        $thumb_id  = get_post_thumbnail_id($post_id);
        $thumb_url = '';
        if ($thumb_id) {
            $img_src = wp_get_attachment_image_src($thumb_id, 'full');
            if ($img_src && ! empty($img_src[0])) {
                $thumb_url = $img_src[0];
            }
        }

        // If thumbnail is empty or is an old synthetic GD banner (mmn-featured-), replace with realistic maritime photography!
        if (empty($thumb_url) || strpos($thumb_url, 'mmn-featured-') !== false) {
            if ($thumb_id && strpos($thumb_url, 'mmn-featured-') !== false) {
                wp_delete_attachment($thumb_id, true);
                delete_post_thumbnail($post_id);
            }
            $real_img = MMN_BAP_Image::fetch_realistic_maritime_image($post_id, $title, $title);
            if (! empty($real_img['success'])) {
                $thumb_id  = $real_img['attachment_id'];
                $thumb_url = $real_img['url'];
            }
        }

        global $wpdb;
        $queue_table = $wpdb->prefix . 'mmn_blog_queue';
        $queue_row   = $wpdb->get_row($wpdb->prepare("SELECT id, content_html, keyword FROM {$queue_table} WHERE post_id = %d LIMIT 1", $post_id));

        $source_doc = ($queue_row && ! empty($queue_row->content_html)) ? $queue_row->content_html : $content;

        // Resolve real Google Doc heading from original document HTML
        $doc_heading = MMN_BAP_Formatter::extract_title($source_doc, $queue_row ? $queue_row->keyword : '');
        if (! empty($doc_heading) && stripos($doc_heading, ': Complete Guide (2026-27)') === false) {
            $title = $doc_heading;
            wp_update_post([
                'ID'         => $post_id,
                'post_title' => $title,
            ]);
            if ($queue_row) {
                $wpdb->update($queue_table, ['post_title' => $title], ['id' => $queue_row->id]);
            }
        }

        // Clean content FIRST (strips raw Google styles, spans, duplicate WPForms, SEO tables, fact-check notes)
        $cleaned_content = MMN_BAP_Formatter::clean_google_doc_html($source_doc);

        // Ensure post excerpt is populated with real substantive summary (replaces broken generic template strings)
        $clean_summary = MMN_BAP_Formatter::extract_clean_summary($cleaned_content, $title, $queue_row ? $queue_row->keyword : '');
        if (empty(trim($post->post_excerpt)) 
            || strpos($post->post_excerpt, 'eligibility, courses, admission process, exam patterns, salary') !== false 
            || strpos($post->post_excerpt, 'eligibility, courses, selection process, salary') !== false) {
            wp_update_post([
                'ID'           => $post_id,
                'post_excerpt' => $clean_summary,
            ]);
        }

        // 2. Extract or preserve FAQs from cleaned content
        $faqs = [];
        $faq_parsed = MMN_BAP_Formatter::extract_faqs($cleaned_content);
        if (! empty($faq_parsed['faqs'])) {
            $faqs            = $faq_parsed['faqs'];
            $cleaned_content = $faq_parsed['body_without_faq'];
        } else {
            // Fallback: check if existing Elementor tree has nested-accordion FAQs
            $el_raw = get_post_meta($post_id, '_elementor_data', true);
            if (! empty($el_raw)) {
                $existing_el = json_decode($el_raw, true);
                if (is_array($existing_el)) {
                    $faqs = self::extract_faqs_from_elementor_tree($existing_el);
                }
            }
        }

        // 3. Generate anchors and format tables
        $toc_data  = MMN_BAP_Formatter::generate_toc_and_anchors($cleaned_content);
        $body_html = MMN_BAP_Formatter::format_tables($toc_data['html']);

        // Remove H1 and duplicate title from body content so it only appears in top heading
        $body_html = preg_replace('/<h1[^>]*>.*?<\/h1>/si', '', $body_html, 1);
        if (! empty($title)) {
            $escaped_title = preg_quote($title, '/');
            $body_html = preg_replace('/<(?:h[2-4]|p\b[^>]*>\s*<(?:strong|b))\b[^>]*>\s*' . $escaped_title . '\s*<\/(?:h[2-4]|(?:strong|b)>\s*<\/p>)/si', '', $body_html, 1);
        }

        // 4. Build Elementor Data JSON
        $wpforms_id = (int) get_option('mmn_bap_wpforms_id', 6434);
        $formatted  = [
            'title'     => $title,
            'body_html' => $body_html,
            'faqs'      => $faqs,
        ];

        $elementor_json = self::build_elementor_data($formatted, $wpforms_id, $thumb_id, $thumb_url);

        // 5. Update Post Content & Elementor Post Meta
        wp_update_post([
            'ID'           => $post_id,
            'post_content' => $body_html,
        ]);
        update_post_meta($post_id, '_elementor_data', wp_slash($elementor_json));
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'wp-post');
        update_post_meta($post_id, '_wp_page_template', 'elementor_header_footer');

        // Flush post-level caches
        delete_post_meta($post_id, '_elementor_css');
        delete_post_meta($post_id, '_elementor_element_cache');

        return [
            'success' => true,
            'message' => "Successfully applied Master Layout to post #{$post_id} ({$title})",
        ];
    }

    /**
     * Apply Master Layout to ALL published blog posts
     *
     * @return array
     */
    public static function apply_master_layout_to_all_posts()
    {
        $posts = get_posts([
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $updated = 0;
        $failed  = 0;
        foreach ($posts as $pid) {
            $res = self::apply_master_layout_to_post($pid);
            if ($res['success']) {
                $updated++;
            } else {
                $failed++;
            }
        }

        return [
            'success' => true,
            'total'   => count($posts),
            'updated' => $updated,
            'failed'  => $failed,
            'message' => "Master Layout applied to {$updated} of " . count($posts) . " published posts.",
        ];
    }

    /**
     * Helper to extract FAQs from existing Elementor nested-accordion
     */
    public static function extract_faqs_from_elementor_tree($elements)
    {
        $faqs = [];
        foreach ($elements as $el) {
            if (($el['widgetType'] ?? '') === 'nested-accordion' && ! empty($el['settings']['items'])) {
                $items = $el['settings']['items'];
                $children = $el['elements'] ?? [];
                foreach ($items as $idx => $item) {
                    $q = $item['item_title'] ?? '';
                    $a = '';
                    if (isset($children[$idx]['elements'][0]['settings']['editor'])) {
                        $a = wp_strip_all_tags($children[$idx]['elements'][0]['settings']['editor']);
                    }
                    if (! empty($q)) {
                        $faqs[] = [
                            'question' => trim($q),
                            'answer'   => trim($a),
                        ];
                    }
                }
                return $faqs;
            }
            if (! empty($el['elements']) && is_array($el['elements'])) {
                $found = self::extract_faqs_from_elementor_tree($el['elements']);
                if (! empty($found)) {
                    return $found;
                }
            }
        }
        return $faqs;
    }

    /**
     * Generate 7-character random Elementor element ID
     */
    private static function rand_id()
    {
        return substr(md5(uniqid(wp_rand(), true)), 0, 7);
    }

    /**
     * Sticky Sidebar CSS
     */
    public static function get_sticky_css()
    {
        return '#sticky {
  position: -webkit-sticky;
  position: sticky;
  top: 100px;
  max-height: calc(100vh - 120px);
  overflow-y: auto;
  overflow-x: hidden;
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 transparent;
  align-self: start;
  z-index: 10;
}
#sticky::-webkit-scrollbar {
  width: 5px;
}
#sticky::-webkit-scrollbar-thumb {
  background-color: #cbd5e1;
  border-radius: 20px;
}
@media (max-width: 1024px) {
  #sticky {
    position: relative !important;
    top: auto !important;
    max-height: none !important;
    overflow-y: visible !important;
    align-self: auto !important;
  }
}';
    }

    /**
     * Get custom CSS for WPForms sidebar container
     */
    public static function get_form_custom_css()
    {
        return '.form .wpforms-container {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  padding: 24px;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
}
.form .wpforms-title {
  font-size: 20px !important;
  font-weight: 700 !important;
  color: #0B1F4A !important;
  margin-bottom: 8px !important;
}
.form .wpforms-form button.wpforms-submit {
  width: 100% !important;
  padding: 14px 20px !important;
  border: none !important;
  border-radius: 10px !important;
  background: #0B1F4A !important;
  color: #ffffff !important;
  font-size: 15px !important;
  font-weight: 700 !important;
  cursor: pointer !important;
  box-shadow: 0 4px 14px rgba(11, 31, 74, 0.25) !important;
  transition: all 0.25s ease !important;
}
.form .wpforms-form button.wpforms-submit:hover {
  background: #081636 !important;
  transform: translateY(-2px) !important;
  box-shadow: 0 8px 22px rgba(11, 31, 74, 0.35) !important;
}';
    }
}
