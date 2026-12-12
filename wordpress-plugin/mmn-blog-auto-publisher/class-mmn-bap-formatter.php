<?php
/**
 * Content Formatter & SEO Generation Engine for MMN Blog Auto Publisher
 * Matches the exact design of mymerchantnavy.com
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Formatter
{
    /**
     * Format raw Google Doc HTML into full blog article
     */
    public static function format_article($raw_html, $keyword, $options = [])
    {
        $cleaned = self::clean_google_doc_html($raw_html);

        // Extract Title
        $title = self::extract_title($cleaned, $keyword);

        // Remove H1 from body content to avoid duplicate title on page
        $body_html = preg_replace('/<h1[^>]*>.*?<\/h1>/si', '', $cleaned, 1);

        // Extract and process FAQ items
        $faq_data = self::extract_faqs($body_html);
        if (! empty($faq_data['faqs'])) {
            $body_html = $faq_data['body_without_faq'];
        }

        // Process Headings & Clean Anchors (without injecting custom TOC box)
        $toc_data = self::generate_toc_and_anchors($body_html);
        $body_html = $toc_data['html'];
        $toc_html  = ''; // Kept empty so only the native Elementor TOC widget is displayed
        $toc_items = $toc_data['items'];

        // Format Tables
        $body_html = self::format_tables($body_html);

        // Build FAQ HTML
        $rendered_faq_html = '';
        if (! empty($faq_data['faqs'])) {
            $rendered_faq_html = self::build_faq_accordion($faq_data['faqs']);
        }

        // Word count & Reading time
        $plain_text = wp_strip_all_tags($body_html);
        $word_count = str_word_count($plain_text);
        $reading_time = max(1, (int) ceil($word_count / 200));

        // Generate Meta Title & Description automatically
        $seo_title = self::generate_smart_seo_title($keyword, $title);
        $metadesc  = self::generate_smart_meta_description($keyword, $plain_text);

        return [
            'title'        => $title,
            'body_html'    => trim($body_html),
            'toc_html'     => $toc_html,
            'toc_items'    => $toc_items,
            'faqs'         => $faq_data['faqs'] ?? [],
            'faq_html'     => $rendered_faq_html,
            'word_count'   => $word_count,
            'reading_time' => $reading_time,
            'metadesc'     => $metadesc,
            'seo_title'    => $seo_title,
        ];
    }

    /**
     * Clean raw Google Docs exported HTML
     */
    public static function clean_google_doc_html($html)
    {
        if (preg_match('/<body[^>]*>(.*?)<\/body>/si', $html, $matches)) {
            $html = $matches[1];
        }

        $html = preg_replace('/<style\b[^>]*>.*?<\/style>/si', '', $html);
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $html);

        // Fix Google redirect links: https://www.google.com/url?q=TARGET_URL&...
        $html = preg_replace_callback('/href="https?:\/\/www\.google\.com\/url\?q=([^&"]+)[^"]*"/i', function ($m) {
            return 'href="' . esc_url(urldecode($m[1])) . '"';
        }, $html);

        // Strip inline Google classes and styles
        $html = preg_replace('/\sclass="c\d+[^"]*"/i', '', $html);
        $html = preg_replace('/\sstyle="[^"]*"/i', '', $html);
        $html = preg_replace('/\sid="docs-internal-guid-[^"]*"/i', '', $html);
        $html = preg_replace('/\saria-level="\d+"/i', '', $html);
        $html = preg_replace('/\sdir="ltr"/i', '', $html);

        // Strip spans cleanly
        $html = preg_replace('/<\/?span[^>]*>/i', '', $html);

        // Strip writer's SEO DETAILS table / section if present in Google Doc
        $html = preg_replace('/<table\b[^>]*>.*?SEO DETAILS.*?<\/table>/si', '', $html);
        $html = preg_replace('/<div\b[^>]*mmn-table-responsive[^>]*>.*?SEO DETAILS.*?<\/div>/si', '', $html);

        // Remove empty paragraphs and empty list items
        $html = preg_replace('/<p\b[^>]*>\s*(<br\s*\/?>|&nbsp;|\s)*<\/p>/si', '', $html);
        $html = preg_replace('/<li\b[^>]*>\s*(<br\s*\/?>|&nbsp;|\s)*<\/li>/si', '', $html);

        return trim($html);
    }

    /**
     * Extract title from content or keyword
     */
    public static function extract_title($html, $keyword)
    {
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/si', $html, $m)) {
            $t = trim(wp_strip_all_tags($m[1]));
            if (! empty($t) && strlen($t) > 10) {
                return $t;
            }
        }

        if (preg_match('/<h2[^>]*>(.*?)<\/h2>/si', $html, $m)) {
            $t = trim(wp_strip_all_tags($m[1]));
            if (! empty($t) && strlen($t) > 15) {
                return $t;
            }
        }

        return ucwords($keyword) . ': Complete Guide (2026-27)';
    }

    /**
     * Generate Smart Meta Title (50-60 characters strictly for high CTR)
     */
    public static function generate_smart_seo_title($keyword, $extracted_title = '')
    {
        $kw = ucwords(trim($keyword));
        $kw_lower = strtolower($keyword);

        // Intent detection
        if (preg_match('/salary|per month|pay|package/i', $kw_lower)) {
            $candidate = "{$kw}: Starting Pay, Ranks & Allowance (2026)";
        } elseif (preg_match('/\bvs\b|difference between/i', $kw_lower)) {
            $candidate = "{$kw}: Which Is Better? Salary & Scope (2026)";
        } elseif (preg_match('/eligibility|age limit|eyesight|medical/i', $kw_lower)) {
            $candidate = "{$kw}: Age Limit, Height & Medical Rules (2026)";
        } elseif (preg_match('/college|academy|institute/i', $kw_lower)) {
            $candidate = "{$kw}: Fees, Admission & Placements (2026)";
        } elseif (preg_match('/how to|join|become|career/i', $kw_lower)) {
            $candidate = "{$kw}: Step-by-Step Career Roadmap (2026)";
        } elseif (preg_match('/course|gp rating|dns|gme|dme|btech|bsc|eto|stcw|pre sea/i', $kw_lower)) {
            $candidate = "{$kw}: Fees, Eligibility & Jobs (2026)";
        } else {
            $candidate = "{$kw}: Complete Guide (2026-27)";
        }

        // Ensure length fits under 60 chars
        if (strlen($candidate) > 60) {
            $candidate = substr($candidate, 0, 57) . '...';
        }

        return $candidate;
    }

    /**
     * Generate Smart Meta Description (145-158 characters with focus keyword)
     */
    public static function generate_smart_meta_description($keyword, $plain_text = '')
    {
        $kw = ucwords(trim($keyword));
        $kw_lower = strtolower($keyword);

        if (preg_match('/salary|per month|pay/i', $kw_lower)) {
            $desc = "Complete breakdown of {$kw_lower} in India and abroad. Check rank-wise pay scale, tax-free allowances, contracts, and career growth in 2026.";
        } elseif (preg_match('/\bvs\b|difference between/i', $kw_lower)) {
            $desc = "Confused between {$kw_lower}? Compare eligibility, course fees, training duration, career scope, and starting salary breakdown in 2026.";
        } elseif (preg_match('/eligibility|age limit|eyesight|medical/i', $kw_lower)) {
            $desc = "Official DG Shipping rules for {$kw_lower}. Check age limit, educational qualification, eye vision standards, physical fitness, and relaxations.";
        } elseif (preg_match('/course|gp rating|dns|gme|dme|btech|bsc|eto|stcw|pre sea/i', $kw_lower)) {
            $desc = "Complete guide to {$kw_lower} — eligibility, admission process, course fees, DG Shipping approved colleges, syllabus, and placements in 2026.";
        } elseif (preg_match('/college|academy|institute/i', $kw_lower)) {
            $desc = "Find top DG Shipping approved {$kw_lower}. Compare course fees, IMU-CET cutoffs, campus facilities, cadet placement records, and batch dates.";
        } else {
            $desc = "Explore complete details about {$kw_lower} — eligibility, courses, admission process, exam patterns, salary, and career growth in Merchant Navy.";
        }

        // Adjust length to strictly 145-158 characters
        if (strlen($desc) > 158) {
            $desc = substr($desc, 0, 155);
            $last_space = strrpos($desc, ' ');
            if ($last_space !== false) {
                $desc = substr($desc, 0, $last_space);
            }
            $desc .= '.';
        }

        return $desc;
    }

    /**
     * Generate Table of Contents and inject anchor IDs into H2 / H3
     */
    public static function generate_toc_and_anchors($html)
    {
        $items = [];
        $index = 0;

        $processed_html = preg_replace_callback('/<(h[23])([^>]*)>(.*?)<\/\1>/si', function ($m) use (&$items, &$index) {
            $tag = strtolower($m[1]);
            $attrs = preg_replace('/\s*id="[^"]*"/i', '', $m[2]);
            $text = trim(wp_strip_all_tags($m[3]));

            if (empty($text)) {
                return $m[0];
            }

            if (stripos($text, 'frequently asked') !== false || stripos($text, 'faq') !== false) {
                return $m[0];
            }

            $index++;
            $slug = sanitize_title($text);
            if (empty($slug)) {
                $slug = 'section-' . $index;
            }
            $anchor_id = 'mmn-' . $slug;

            $items[] = [
                'tag'   => $tag,
                'title' => $text,
                'id'    => $anchor_id,
            ];

            return "<{$tag}{$attrs} id=\"{$anchor_id}\">{$m[3]}</{$tag}>";
        }, $html);

        return [
            'html'     => $processed_html,
            'toc_html' => '',
            'items'    => $items,
        ];
    }

    /**
     * Format responsive comparison / fee tables
     */
    public static function format_tables($html)
    {
        return preg_replace_callback('/<table\b[^>]*>(.*?)<\/table>/si', function ($m) {
            $inner = $m[1];
            return '<div class="mmn-table-responsive"><table class="mmn-table">' . $inner . '</table></div>';
        }, $html);
    }

    /**
     * Format Pro-tip / Note callouts
     */
    public static function format_callouts($html)
    {
        return preg_replace_callback('/<p>\s*<strong>\s*(Pro Tip|Note|Important|Warning|Did You Know\?|Eligibility Alert)[:\s]*<\/strong>(.*?)<\/p>/si', function ($m) {
            $type = strtolower(trim($m[1]));
            $class = 'mmn-callout-info';
            if (strpos($type, 'warn') !== false || strpos($type, 'alert') !== false) {
                $class = 'mmn-callout-warning';
            } elseif (strpos($type, 'tip') !== false) {
                $class = 'mmn-callout-tip';
            }

            return "<div class=\"mmn-callout {$class}\"><div class=\"mmn-callout-badge\">" . esc_html($m[1]) . "</div><p>" . trim($m[2]) . "</p></div>";
        }, $html);
    }

    /**
     * Extract FAQ questions and answers
     */
    public static function extract_faqs($html)
    {
        $faqs = [];
        $body_without_faq = $html;

        if (preg_match('/<h[23][^>]*>(?:Frequently Asked Questions|FAQ|Common Questions).*?<\/h[23]>(.*)$/si', $html, $matches)) {
            $faq_section = $matches[1];
            $body_without_faq = substr($html, 0, strpos($html, $matches[0]));

            preg_match_all('/<(?:h[34]|p><strong>)(.*?)<\/(?:h[34]|strong><\/p>)\s*<p>(.*?)<\/p>/si', $faq_section, $qa_matches, PREG_SET_ORDER);

            foreach ($qa_matches as $qa) {
                $q = trim(wp_strip_all_tags($qa[1]));
                $a = trim(wp_strip_all_tags($qa[2]));
                if (! empty($q) && ! empty($a) && strlen($q) > 8 && strlen($a) > 15) {
                    $faqs[] = [
                        'question' => $q,
                        'answer'   => $a,
                    ];
                }
            }
        }

        return [
            'faqs'             => $faqs,
            'body_without_faq' => $body_without_faq,
        ];
    }

    /**
     * Build Accordion HTML for FAQs
     */
    public static function build_faq_accordion($faqs)
    {
        if (empty($faqs)) {
            return '';
        }

        $html = '<div class="mmn-faq-section">';
        $html .= '<h2 class="mmn-faq-main-title">Frequently Asked Questions</h2>';
        $html .= '<div class="mmn-accordion">';

        foreach ($faqs as $i => $faq) {
            $open = ($i === 0) ? ' open' : '';
            $html .= "<details class=\"mmn-faq-card\"{$open}>";
            $html .= '  <summary class="mmn-faq-question">' . esc_html($faq['question']) . '<span class="mmn-faq-chevron"></span></summary>';
            $html .= '  <div class="mmn-faq-answer"><p>' . esc_html($faq['answer']) . '</p></div>';
            $html .= '</details>';
        }

        $html .= '</div></div>';
        return $html;
    }

    /**
     * Build high-converting course pass CTA banner
     */
    public static function build_course_cta($keyword)
    {
        $kw = strtolower($keyword);
        if (strpos($kw, 'dns') !== false || strpos($kw, 'imu') !== false || strpos($kw, 'nautical') !== false) {
            $title = 'Prepare For IMU-CET & DNS Sponsorship';
            $desc = 'Get guaranteed mentorship, mock tests, interview prep & company sponsorship papers.';
            $link = 'https://mymerchantnavy.com/dns-imucet/';
            $badge = 'DNS IMU-CET Pass';
        } else {
            $title = 'Start Your Merchant Navy GP Rating Journey';
            $desc = 'Join 500+ aspirants preparing with DG Shipping approved study material, mock tests & medical guidance.';
            $link = 'https://mymerchantnavy.com/gp-rating/';
            $badge = 'GP Rating Pass';
        }

        return "
        <div class=\"mmn-course-cta-card\">
            <div class=\"mmn-cta-content\">
                <span class=\"mmn-cta-badge\">{$badge}</span>
                <h3 class=\"mmn-cta-title\">{$title}</h3>
                <p class=\"mmn-cta-desc\">{$desc}</p>
                <div class=\"mmn-cta-points\">
                    <span>✓ Complete Question Bank</span>
                    <span>✓ Company Sponsorship Papers</span>
                    <span>✓ 1-on-1 Interview Guidance</span>
                </div>
            </div>
            <div class=\"mmn-cta-action\">
                <a href=\"{$link}\" class=\"mmn-cta-btn\" target=\"_blank\" rel=\"noopener\">Start Your Preparation →</a>
            </div>
        </div>";
    }

    /**
     * Insert Course CTA banner into article body at optimal position
     */
    public static function insert_course_cta($body_html, $cta_html)
    {
        $paragraphs = explode('</p>', $body_html);
        $total = count($paragraphs);

        if ($total < 4) {
            return $body_html . $cta_html;
        }

        $insert_idx = (int) floor($total * 0.6);
        $paragraphs[$insert_idx] .= "\n" . $cta_html . "\n";

        return implode('</p>', $paragraphs);
    }
}
