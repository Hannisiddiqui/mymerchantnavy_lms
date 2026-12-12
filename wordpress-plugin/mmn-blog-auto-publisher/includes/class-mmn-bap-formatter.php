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

        // Also remove duplicate introductory heading or bold title paragraph if identical to extracted title
        if (! empty($title)) {
            $escaped_title = preg_quote($title, '/');
            $body_html = preg_replace('/<(?:h[2-4]|p\b[^>]*>\s*<(?:strong|b))\b[^>]*>\s*' . $escaped_title . '\s*<\/(?:h[2-4]|(?:strong|b)>\s*<\/p>)/si', '', $body_html, 1);
        }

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

        // Extract real substantive summary from content instead of generic random templates
        $summary = self::extract_clean_summary($cleaned, $title, $keyword);

        // Generate Meta Title & Description automatically
        $seo_title = self::generate_smart_seo_title($keyword, $title);
        $metadesc  = ! empty($summary) ? $summary : self::generate_smart_meta_description($keyword, $plain_text);

        return [
            'title'        => $title,
            'body_html'    => trim($body_html),
            'summary'      => $summary,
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

                // 0. Strip SEO BLOCK headings, divs, and notes
        $html = preg_replace('/<(?:h[1-6]|p|div|strong|b)\b[^>]*>\s*(?:SEO\s+BLOCK|SEO\s+DETAILS|SEO\s+NOTES|META\s+DETAILS)[^<]*<\/(?:h[1-6]|p|div|strong|b)>/si', '', $html);

        // 1. Strip SEO tables (any table with SEO keywords/details)
        $html = preg_replace('/<table\b[^>]*>(?:(?!<\/table>).)*?(?:SEO DETAILS|SEO BLOCK|remove before publishing|Primary Keyword|Secondary Keywords|Meta Description)(?:(?!<\/table>).)*?<\/table>/si', '', $html);

        // 2. Strip SEO lists (e.g. <ul> containing Primary keyword, Meta description, etc.)
        $html = preg_replace('/<(?:ul|ol)\b[^>]*>(?:(?!<\/(?:ul|ol)>).)*?(?:Primary\s+keyword|Secondary\s+keywords|Meta\s+description|Internal\s+links)(?:(?!<\/(?:ul|ol)>).)*?<\/(?:ul|ol)>/si', '', $html);

        // 3. Strip individual SEO / metadata paragraphs or list items
        $html = preg_replace('/<(?:p|li)\b[^>]*>\s*(?:<(?:strong|b)\b[^>]*>)?\s*(?:Primary\s+Keyword|Secondary\s+Keywords|Meta\s+Description|Meta\s+Title|Suggested\s+URL\s+slug|Internal\s+link\s+suggestions|Internal\s+links|Target\s+Keyword|Focus\s+Keyword|SEO\s+Title)\b.*?<\/(?:p|li)>/si', '', $html);
        $html = preg_replace('/<(?:p|li)\b[^>]*>.*?remove before publishing.*?<\/(?:p|li)>/si', '', $html);

        // 4. Strip Fact-Check notes heading and its associated list/paragraphs (strictly non-greedy, never matching .*$)
        $html = preg_replace('/<(?:h[1-6]|p)\b[^>]*>\s*(?:<(?:strong|b)\b[^>]*>)?\s*(?:Fact[- ]Check\s+Notes\s+and\s+Sources|Fact[- ]Check\s+Notes|Fact[- ]Checking\s+Sources|Fact[- ]check\b|Sources\s+and\s+Fact[- ]Check|Sources\s+consulted|Verification\s+Notes)\b.*?<\/(?:h[1-6]|p)>(?:\s*<(?:ul|ol|table|div)\b[^>]*>.*?<\/(?:ul|ol|table|div)>|\s*<p\b[^>]*>.*?<\/p>)*/si', '', $html);

        // If Fact-Check appears at the absolute end of the doc (with no subsequent sections), strip it cleanly
        $html = preg_replace('/<(?:h[1-6]|p)\b[^>]*>\s*(?:<(?:strong|b)\b[^>]*>)?\s*(?:Fact[- ]Check\s+Notes|Fact[- ]Checking\s+Sources)\b.*$/si', '', $html);

        // Strip standalone date checked or DG circular bullets if any remain
        $html = preg_replace('/<p\b[^>]*>\s*(?:<(?:strong|b)\b[^>]*>)?\s*Date\s+checked\s*:\s*&nbsp;?\s*\d{4}-\d{2}-\d{2}.*?<\/p>/si', '', $html);

        // 5. Strip rogue SVGs (e.g. 1000x1000 spinner icon or unstyled fontawesome icons)
        $html = preg_replace('/<svg\b[^>]*viewBox=["\']0 0 1000 1000["\'][^>]*>.*?<\/svg>/si', '', $html);
        $html = preg_replace('/<svg\b[^>]*viewBox=["\']0 0 448 512["\'][^>]*>.*?<\/svg>/si', '', $html);

        // Strip duplicate shortcodes (WPForms lives in the sticky right sidebar)
        $html = preg_replace('/\[wpforms\s+id="?\d+"?\]/i', '', $html);

        // Strip site boilerplate 'About MyMerchantNavy' and trailing social links from body
        $html = preg_replace('/<h[23]\b[^>]*>About MyMerchantNavy<\/h[23]>.*?$/si', '', $html);

        // Strip hardcoded Table of Contents heading and preceding banner/SVGs
        do {
            $orig_b = $html;
            $html = preg_replace('/^\s*<h1[^>]*>.*?<\/h1>\s*/is', '', $html);
            $html = preg_replace('/^\s*<img[^>]+src="[^"]+uploads\/[^"]+"[^>]*>\s*/is', '', $html);
            $html = preg_replace('/^\s*<h[34][^>]*>\s*Table of Contents\s*<\/h[34]>\s*/is', '', $html);
            $html = preg_replace('/^\s*<svg[^>]*>.*?<\/svg>\s*/is', '', $html);
        } while ($html !== $orig_b);
        $html = preg_replace('/<h[34][^>]*>\s*Table of Contents\s*<\/h[34]>\s*/is', '', $html);
        $html = preg_replace('/<nav[^>]*class="[^"]*toc[^"]*"[^>]*>.*?<\/nav>/is', '', $html);
        $html = preg_replace('/<div[^>]*class="[^"]*toc[^"]*"[^>]*>.*?<\/div>/is', '', $html);

        // Strip raw WPForms markup if embedded in body (WPForms lives in the sticky right sidebar)
        $html = preg_replace('/Prepare For Merchant Navy!.*$/is', '', $html);
        $html = preg_replace('/<form[^>]*id="wpforms-form-6434"[^>]*>.*?<\/form>/is', '', $html);
        $html = preg_replace('/<div[^>]*class="[^"]*wpforms-container[^"]*"[^>]*>.*?<\/div>/is', '', $html);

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
        // 1. Look for H1 tag (standard doc heading)
        if (preg_match_all('/<h1[^>]*>(.*?)<\/h1>/si', $html, $m_all)) {
            foreach ($m_all[1] as $raw_cand) {
                $t = trim(wp_strip_all_tags($raw_cand));
                if (! empty($t) && strlen($t) > 10 
                    && stripos($t, 'SEO') === false 
                    && stripos($t, 'remove before publishing') === false 
                    && stripos($t, 'Internal link') === false
                    && !preg_match('/^(?:quick highlights|at a glance|introduction|overview|quick answers)/i', $t)) {
                    return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        // 2. Look for any prominent paragraph/heading before the SEO block / table
        // In Google Docs exports, doc title often appears as a large paragraph immediately before SEO details
        $body_text = $html;
        $body_pos = stripos($html, '<body');
        if ($body_pos !== false) {
            $body_text = substr($html, $body_pos);
        }
        
        $seo_pos = stripos($body_text, 'SEO Details');
        if ($seo_pos === false) {
            $seo_pos = stripos($body_text, 'SEO BLOCK');
        }
        if ($seo_pos !== false) {
            $before_seo = substr($body_text, 0, $seo_pos);
            if (preg_match_all('/<(?:p|h[1-6]|div)[^>]*>(.*?)<\/(?:p|h[1-6]|div)>/si', $before_seo, $m_before)) {
                foreach ($m_before[1] as $cand) {
                    $t = trim(wp_strip_all_tags($cand));
                    if (!empty($t) && strlen($t) > 15 
                        && stripos($t, 'SEO') === false 
                        && stripos($t, 'remove before publishing') === false
                        && !preg_match('/^(?:quick highlights|at a glance|introduction|overview|quick answers)/i', $t)) {
                        return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }
            }
        }

        // 3. Look for title class: <p class="title">...</p>
        if (preg_match('/<p\b[^>]*class=["\'][^"\']*title[^"\']*["\'][^>]*>(.*?)<\/p>/si', $html, $m)) {
            $t = trim(wp_strip_all_tags($m[1]));
            if (! empty($t) && strlen($t) > 10) {
                return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        // 4. Look for prominent H2 tag before body text (excluding generic section names)
        if (preg_match_all('/<h2[^>]*>(.*?)<\/h2>/si', $html, $m_all_h2)) {
            foreach ($m_all_h2[1] as $h2_cand) {
                $t = trim(wp_strip_all_tags($h2_cand));
                if (! empty($t) && strlen($t) > 15 
                    && stripos($t, 'Table of Contents') === false 
                    && stripos($t, 'Frequently Asked') === false 
                    && stripos($t, 'SEO DETAILS') === false
                    && !preg_match('/^(?:quick highlights|at a glance|introduction|overview|quick answers)/i', $t)) {
                    return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        // 5. Look for first bold paragraph before any heading (often writers bold the title)
        if (preg_match('/^[\s\r\n]*(?:<div[^>]*>)?[\s\r\n]*<p\b[^>]*>\s*<(?:strong|b)\b[^>]*>(.*?)<\/(?:strong|b)>\s*<\/p>/si', $html, $m)) {
            $t = trim(wp_strip_all_tags($m[1]));
            if (! empty($t) && strlen($t) > 15 && stripos($t, 'SEO DETAILS') === false && stripos($t, 'Note') === false) {
                return html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        if (! empty($keyword)) {
            return ucwords(trim($keyword)) . ': Complete Guide (2026-27)';
        }

        return '';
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
     * Extract real substantive summary from content
     * Replaces broken random template strings with real article introduction
     */
    public static function extract_clean_summary($html, $title = '', $keyword = '')
    {
        if (empty($html)) {
            return $title ? "Essential guide to {$title} covering key maritime concepts, procedures, and practical knowledge." : '';
        }

        // 1. Strip all non-body text: styles, scripts, tables, nav, headings, SVGs, shortcodes
        $clean = preg_replace('/<style\b[^>]*>.*?<\/style>/si', '', (string) $html);
        $clean = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $clean);
        $clean = preg_replace('/<iframe\b[^>]*>.*?<\/iframe>/si', '', $clean);
        $clean = preg_replace('/<table\b[^>]*>.*?<\/table>/si', '', $clean);
        $clean = preg_replace('/<nav\b[^>]*>.*?<\/nav>/si', '', $clean);
        $clean = preg_replace('/<svg\b[^>]*>.*?<\/svg>/si', '', $clean);
        $clean = strip_shortcodes($clean);
        $clean = preg_replace('/<(?:h[1-6]|thead|th)\b[^>]*>.*?<\/(?:h[1-6]|thead|th)>/si', ' ', $clean);

        // Strip SEO Details & Fact-check blocks if present
        $clean = preg_replace('/(?:SEO DETAILS|SEO BLOCK|remove before publishing).*?(?:Primary Keyword|Meta Description)[^<\n]*/si', '', $clean);
        $clean = preg_replace('/(?:Fact[- ]Check\s+Notes|Fact[- ]Checking\s+Sources|Sources\s+consulted).*?$/si', '', $clean);

        // Decode entities & normalize
        $clean = html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = str_replace(["\xc2\xa0", '&nbsp;', '&#160;'], ' ', $clean);
        $text = strip_tags($clean);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        // Strip meta prefixes
        $text = preg_replace('/^(?:Table of Contents|Last Updated:?|Published on:?|Overview:?|Note:|Disclaimer:)[^.]*\.\s*/i', '', $text);
        $text = trim($text);

        if (mb_strlen($text) <= 220) {
            return $text;
        }

        // Try finding sentence boundary between 110 and 230 characters
        $sub = mb_substr($text, 0, 240);
        $candidates = [];
        $delims = ['. ', '? ', '! '];
        foreach ($delims as $d) {
            $pos = 0;
            while (($pos = mb_strpos($sub, $d, $pos)) !== false) {
                if ($pos >= 100 && $pos <= 230) {
                    $candidates[] = $pos + 1;
                }
                $pos += mb_strlen($d);
            }
        }

        if (!empty($candidates)) {
            rsort($candidates);
            return trim(mb_substr($sub, 0, $candidates[0]));
        }

        // If first sentence ended earlier than 100 chars, try including second sentence
        $firstPeriod = max(mb_strpos($sub, '. '), mb_strpos($sub, '? '));
        if ($firstPeriod !== false && $firstPeriod >= 40 && $firstPeriod < 100) {
            $secondSub = mb_substr($sub, $firstPeriod + 2);
            $secondPeriod = max(mb_strpos($secondSub, '. '), mb_strpos($secondSub, '? '));
            if ($secondPeriod !== false && ($firstPeriod + 2 + $secondPeriod) <= 235) {
                return trim(mb_substr($sub, 0, $firstPeriod + 2 + $secondPeriod + 1));
            }
        }

        // Cut at last whole word before 195 chars
        $sub = mb_substr($text, 0, 195);
        $lastSpace = mb_strrpos($sub, ' ');
        if ($lastSpace !== false && $lastSpace > 80) {
            $sub = mb_substr($sub, 0, $lastSpace);
        }
        return rtrim($sub, ',;:-') . '...';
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
        } elseif (preg_match('/(filter|drydock|buoy|buoyage|boiler|purifier|hull|valve|pump|generator|compressor|engine|turbine|steering|anchor|radar|gyro|gps|ais|sounding|crankshaft|propeller|separator)/i', $kw_lower)) {
            $desc = "Comprehensive maritime technical guide to {$kw_lower} — working principles, key components, operational procedures, and maintenance standards.";
        } elseif (preg_match('/(full form|meaning|stands for|definition)/i', $kw_lower)) {
            $desc = "Understand the complete meaning, full form, and operational significance of {$kw_lower} in global shipping and DG Shipping maritime protocols.";
        } elseif (preg_match('/eligibility|age limit|eyesight|medical/i', $kw_lower)) {
            $desc = "Official DG Shipping rules for {$kw_lower}. Check age limit, educational qualification, eye vision standards, physical fitness, and relaxations.";
        } elseif (preg_match('/course|gp rating|dns|gme|dme|btech|bsc|eto|stcw|pre sea/i', $kw_lower)) {
            $desc = "Complete guide to {$kw_lower} — eligibility, admission process, course fees, DG Shipping approved colleges, syllabus, and placements in 2026.";
        } elseif (preg_match('/college|academy|institute/i', $kw_lower)) {
            $desc = "Find top DG Shipping approved {$kw_lower}. Compare course fees, IMU-CET cutoffs, campus facilities, cadet placement records, and batch dates.";
        } else {
            $desc = "Explore complete details about {$kw_lower} — concepts, practical guidelines, and career insights in the Merchant Navy.";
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
        // Remove existing duplicate wrapper if already wrapped
        $html = preg_replace("/<div class=\"mmn-table-responsive\"><table class=\"mmn-table\">(.*?)<\/table><\/div>/si", "<table class=\"mmn-table\">$1</table>", $html);

        return preg_replace_callback("/<table\b[^>]*>(.*?)<\/table>/si", function ($m) {
            $inner = $m[1];
            // Discard any residual table mentioning SEO DETAILS or writer notes
            if (preg_match("/SEO DETAILS|remove before publishing|Primary Keyword|Meta Description/i", $inner)) {
                return "";
            }

            // Check if single cell callout card (e.g. Quick Answer / Info note)
            if (preg_match_all("/<tr\b[^>]*>(.*?)<\/tr>/si", $inner, $row_matches)) {
                if (count($row_matches[0]) === 1) {
                    if (preg_match_all("/<td\b[^>]*>(.*?)<\/td>/si", $row_matches[1][0], $cell_matches)) {
                        if (count($cell_matches[0]) === 1) {
                            return "<div class=\"mmn-table-responsive\"><table class=\"mmn-table mmn-table-callout\"><tr><td>" . $cell_matches[1][0] . "</td></tr></table></div>";
                        }
                    }
                }
            }

            // If no <thead>, convert first <tr> into <thead> with <th>
            if (stripos($inner, "<thead") === false && preg_match("/<tr\b[^>]*>(.*?)<\/tr>/si", $inner, $first_tr_m)) {
                $first_tr_full = $first_tr_m[0];
                $first_tr_cells = $first_tr_m[1];

                // Convert <td> to <th> inside first row
                $th_cells = preg_replace("/<td\b([^>]*)>(.*?)<\/td>/si", "<th$1>$2</th>", $first_tr_cells);
                $th_cells = preg_replace("/<\/?p\b[^>]*>/i", "", $th_cells);

                $remaining = substr($inner, strpos($inner, $first_tr_full) + strlen($first_tr_full));
                $remaining = preg_replace("/<\/?tbody\b[^>]*>/i", "", $remaining);

                $inner = "<thead><tr>" . $th_cells . "</tr></thead><tbody>" . $remaining . "</tbody>";
            }

            // Clean single <p> wrappers inside <td>
            $inner = preg_replace_callback("/<td\b([^>]*)>(.*?)<\/td>/si", function ($cell_m) {
                $attrs = $cell_m[1];
                $cell_val = trim($cell_m[2]);
                if (preg_match("/^<p\b[^>]*>(.*?)<\/p>$/si", $cell_val, $unwrapped)) {
                    $cell_val = trim($unwrapped[1]);
                }
                return "<td" . $attrs . ">" . $cell_val . "</td>";
            }, $inner);

            return "<div class=\"mmn-table-responsive\"><table class=\"mmn-table\">" . $inner . "</table></div>";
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
     * Check if heading text corresponds to an FAQ section
     */
    public static function is_faq_heading_text($text)
    {
        $clean = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($text)));
        if (strlen($clean) > 90 || strlen($clean) < 3) {
            return false;
        }
        if (preg_match('/^(?:Frequently\s+Asked\s+Questions?|FAQs?|Common\s+Questions?)\b/i', $clean)) {
            return true;
        }
        if (preg_match('/\b(?:Frequently\s+Asked\s+Questions?|FAQs?)\s*(?:\([^)]*\))?\s*$/i', $clean)) {
            return true;
        }
        return false;
    }

    /**
     * Extract FAQ questions and answers
     */
    public static function extract_faqs($html)
    {
        $faqs = [];
        $body_without_faq = $html;

        // Scan for FAQ heading: check <h2>, <h3>, <h4>, and <p><strong>
        $found_heading         = null;
        $full_faq_start        = 0;
        $section_after_heading = '';

        if (preg_match_all('/(<(?:h[2-4]|p\b[^>]*>\s*<(?:strong|b))\b[^>]*>.*?<\/(?:h[2-4]|(?:strong|b)>\s*<\/p>)>)/si', $html, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $m) {
                $tag_html   = $m[0];
                $tag_offset = $m[1];
                if (self::is_faq_heading_text($tag_html)) {
                    $found_heading         = $tag_html;
                    $full_faq_start        = $tag_offset;
                    $section_after_heading = substr($html, $tag_offset + strlen($tag_html));
                    break;
                }
            }
        }

        if ($found_heading !== null) {
            $faq_content     = $section_after_heading;
            $subsequent_body = '';

            // Check if there is another major H2 section after the FAQs (such as Conclusion, Next Steps, Fact-Check, etc.)
            if (preg_match('/(<h2\b[^>]*>.*?<\/h2>.*)$/si', $section_after_heading, $next_matches, PREG_OFFSET_CAPTURE)) {
                $faq_content = substr($section_after_heading, 0, $next_matches[1][1]);
                $after_faqs  = $next_matches[1][0];

                // Retain subsequent body excluding site boilerplate
                if (preg_match('/^(.*?)(?=<h[23]\b[^>]*>About MyMerchantNavy|\Z)/si', $after_faqs, $post_m)) {
                    $subsequent_body = $post_m[1];
                } else {
                    $subsequent_body = $after_faqs;
                }
            }

            // STRATEGY 0: Check for HTML5 <details><summary> accordion items
            if (preg_match_all('/<details[^>]*>\s*<summary[^>]*>(.*?)<\/summary>(.*?)<\/details>/si', $faq_content, $det_matches)) {
                for ($d = 0; $d < count($det_matches[1]); $d++) {
                    $q = trim(wp_strip_all_tags($det_matches[1][$d]));
                    $a = trim(wp_strip_all_tags($det_matches[2][$d]));
                    $q = preg_replace('/^(?:Q\d*[:.]\s*|\d+[\.\)]\s*)/i', '', $q);
                    $q = rtrim($q, " :-\t\n\r\0\x0B");
                    if (! empty($q) && ! empty($a) && strlen($q) >= 4 && strlen($a) >= 8) {
                        $faqs[] = [
                            'question' => $q,
                            'answer'   => $a,
                        ];
                    }
                }
            }

            // STRATEGY 1: Check for <li> list items if <ul> or <ol> is present
            if (empty($faqs) && preg_match('/<(?:ul|ol)\b[^>]*>/i', $faq_content)) {
                if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/si', $faq_content, $li_matches)) {
                    foreach ($li_matches[1] as $li_raw) {
                        $q = '';
                        $a = '';

                        // Pattern 1: <strong>Question?</strong> Answer
                        if (preg_match('/^\s*<(?:strong|b)\b[^>]*>(.*?)<\/(?:strong|b)>\s*(?:[:\-\–\—]|&nbsp;|\s)*(.*)$/si', $li_raw, $m)) {
                            $q = trim(wp_strip_all_tags($m[1]));
                            $a = trim(wp_strip_all_tags($m[2]));
                        }
                        // Pattern 2: Question?&nbsp;Answer or Question? Answer
                        elseif (preg_match('/^(.*?\?)\s*(?:&nbsp;|\s)+(.*)$/si', $li_raw, $m)) {
                            $q = trim(wp_strip_all_tags($m[1]));
                            $a = trim(wp_strip_all_tags($m[2]));
                        }
                        // Pattern 3: Question: Answer
                        elseif (preg_match('/^(.*?[:\-\–\—])\s*(?:&nbsp;|\s)+(.*)$/si', $li_raw, $m)) {
                            $q = trim(wp_strip_all_tags($m[1]));
                            $a = trim(wp_strip_all_tags($m[2]));
                        }

                        // Clean question
                        $q = preg_replace('/^(?:Q\d*[:.]\s*|\d+[\.\)]\s*)/i', '', $q);
                        $q = rtrim($q, " :-\t\n\r\0\x0B");

                        if (! empty($q) && ! empty($a) && strlen($q) >= 5 && strlen($a) >= 10) {
                            $faqs[] = [
                                'question' => $q,
                                'answer'   => $a,
                            ];
                        }
                    }
                }
            }

            // STRATEGY 2: If no FAQs found via <li>, try heading/bold-paragraph splits
            if (empty($faqs)) {
                $parts = preg_split('/(?:<h[34]\b[^>]*>|<p>\s*<(?:strong|b)\b[^>]*>)(.*?)(?:<\/h[34]>|<\/(?:strong|b)>\s*<\/p>)/si', $faq_content, -1, PREG_SPLIT_DELIM_CAPTURE);
                if (count($parts) > 1) {
                    for ($i = 1; $i < count($parts); $i += 2) {
                        $q = trim(wp_strip_all_tags($parts[$i]));
                        $q = preg_replace('/^(?:Q\d*[:.]\s*|\d+[\.\)]\s*)/i', '', $q);
                        $a = isset($parts[$i + 1]) ? trim($parts[$i + 1]) : '';
                        $clean_a = trim(wp_strip_all_tags($a));

                        if (! empty($q) && ! empty($clean_a) && strlen($q) > 5 && strlen($clean_a) > 10) {
                            $faqs[] = [
                                'question' => $q,
                                'answer'   => $clean_a,
                            ];
                        }
                    }
                }
            }

            // STRATEGY 3: Paragraphs with inline bold questions: <p><strong>Question?</strong> Answer</p>
            if (empty($faqs)) {
                if (preg_match_all('/<p\b[^>]*>\s*<(?:strong|b)\b[^>]*>(.*?)<\/(?:strong|b)>\s*(?:[:\-\–\—]|&nbsp;|\s)*(.*?)<\/p>/si', $faq_content, $p_matches, PREG_SET_ORDER)) {
                    foreach ($p_matches as $pm) {
                        $q = trim(wp_strip_all_tags($pm[1]));
                        $q = preg_replace('/^(?:Q\d*[:.]\s*|\d+[\.\)]\s*)/i', '', $q);
                        $a = trim(wp_strip_all_tags($pm[2]));
                        if (! empty($q) && ! empty($a) && strlen($q) > 5 && strlen($a) > 10) {
                            $faqs[] = [
                                'question' => $q,
                                'answer'   => $a,
                            ];
                        }
                    }
                }
            }

            // Reconstruct body without FAQ headings if FAQs were extracted
            if (! empty($faqs)) {
                $before_faq       = substr($html, 0, $full_faq_start);
                $body_without_faq = trim($before_faq . "\n" . $subsequent_body);
            }
        }

        // Global fallback: if <details><summary> items exist anywhere in the article
        if (empty($faqs) && preg_match_all('/<details[^>]*>\s*<summary[^>]*>(.*?)<\/summary>(.*?)<\/details>/si', $html, $det_matches)) {
            for ($d = 0; $d < count($det_matches[1]); $d++) {
                $q = trim(wp_strip_all_tags($det_matches[1][$d]));
                $a = trim(wp_strip_all_tags($det_matches[2][$d]));
                $q = preg_replace('/^(?:Q\d*[:.]\s*|\d+[\.\)]\s*)/i', '', $q);
                $q = rtrim($q, " :-\t\n\r\0\x0B");
                if (! empty($q) && ! empty($a) && strlen($q) >= 4 && strlen($a) >= 8) {
                    $faqs[] = [
                        'question' => $q,
                        'answer'   => $a,
                    ];
                }
            }
            if (! empty($faqs)) {
                $body_without_faq = preg_replace('/<details[^>]*>.*?<\/details>/si', '', $body_without_faq);
                $body_without_faq = preg_replace('/<h[2-4][^>]*>\s*(?:Frequently Asked Questions?|FAQs?)\s*<\/h[2-4]>.*$/si', '', $body_without_faq);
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

        $html = '<div class="mmn-faq-colorful-accordion">';
        $html .= '<h2 class="mmn-faq-main-title">Frequently Asked Question</h2>';
        $html .= '<div class="mmn-faq-acc-list">';

        foreach ($faqs as $i => $faq) {
            $open_class = ($i === 0) ? ' is-open' : '';
            $open_attr  = ($i === 0) ? ' open' : '';
            $html .= "<details class=\"mmn-faq-card{$open_class}\"{$open_attr}>";
            $html .= '  <summary class="mmn-faq-question mmn-faq-btn">';
            $html .= '    <span class="mmn-faq-question-text">' . esc_html($faq['question']) . '</span>';
            $html .= '    <span class="mmn-faq-chevron"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 9l6 6 6-6"/></svg></span>';
            $html .= '  </summary>';
            $html .= '  <div class="mmn-faq-answer mmn-faq-panel"><p>' . esc_html($faq['answer']) . '</p></div>';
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
