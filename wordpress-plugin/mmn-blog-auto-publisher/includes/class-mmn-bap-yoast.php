<?php
/**
 * Yoast SEO Integration Engine for MMN Blog Auto Publisher
 * Automatically sets focus keyword, meta description, title, reading time, and schema
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

class MMN_BAP_Yoast
{
    /**
     * Apply all Yoast SEO metadata to a post
     */
    public static function apply_seo($post_id, $data)
    {
        $focuskw   = sanitize_text_field($data['seo_focuskw'] ?? $data['keyword'] ?? '');
        $title     = sanitize_text_field($data['seo_title'] ?? '');
        $metadesc  = sanitize_text_field($data['seo_metadesc'] ?? '');
        $reading_m = isset($data['reading_time']) ? (int) $data['reading_time'] : 7;
        $canonical = get_permalink($post_id);

        if (! empty($focuskw)) {
            update_post_meta($post_id, '_yoast_wpseo_focuskw', $focuskw);
            update_post_meta($post_id, '_yoast_wpseo_focuskeywords', wp_json_encode([['keyword' => $focuskw, 'score' => 'good']]));
        }

        if (! empty($title)) {
            update_post_meta($post_id, '_yoast_wpseo_title', $title);
            update_post_meta($post_id, '_yoast_wpseo_opengraph-title', $title);
            update_post_meta($post_id, '_yoast_wpseo_twitter-title', $title);
        }

        if (! empty($metadesc)) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', $metadesc);
            update_post_meta($post_id, '_yoast_wpseo_opengraph-description', $metadesc);
            update_post_meta($post_id, '_yoast_wpseo_twitter-description', $metadesc);
        }

        update_post_meta($post_id, '_yoast_wpseo_estimated-reading-time-minutes', $reading_m);
        update_post_meta($post_id, 'reading_time', $reading_m);

        if ($canonical) {
            update_post_meta($post_id, '_yoast_wpseo_canonical', $canonical);
        }

        // Store FAQ schema data for frontend injection if FAQs present
        if (! empty($data['faqs']) && is_array($data['faqs'])) {
            update_post_meta($post_id, '_mmn_bap_faqs_schema', $data['faqs']);
        }

        // Trigger Yoast Indexable Builder if available
        self::rebuild_yoast_indexable($post_id);
    }

    /**
     * Trigger Yoast internal indexable refresh
     */
    public static function rebuild_yoast_indexable($post_id)
    {
        if (function_exists('YoastSEO')) {
            try {
                $meta = YoastSEO()->meta->for_post($post_id);
                if ($meta && method_exists($meta, 'get_indexable')) {
                    $indexable = $meta->get_indexable();
                    if ($indexable && method_exists($indexable, 'save')) {
                        $indexable->save();
                    }
                }
            } catch (Exception $e) {
                // Fail-safe silently if Yoast indexable builder is busy
            }
        }
    }

    /**
     * Hook to print FAQPage Schema JSON-LD in <head> for posts created by this publisher
     */
    public static function render_frontend_schema()
    {
        if (! is_singular('post')) {
            return;
        }

        $post_id = get_the_ID();
        $faqs = get_post_meta($post_id, '_mmn_bap_faqs_schema', true);
        if (empty($faqs) || ! is_array($faqs)) {
            return;
        }

        $main_entities = [];
        foreach ($faqs as $faq) {
            if (empty($faq['question']) || empty($faq['answer'])) {
                continue;
            }
            $main_entities[] = [
                '@type'          => 'Question',
                'name'           => $faq['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => $faq['answer'],
                ],
            ];
        }

        if (empty($main_entities)) {
            return;
        }

        $schema = [
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $main_entities,
        ];

        echo "\n<!-- MMN Blog Auto Publisher: FAQPage Schema -->\n";
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "</script>\n";
    }
}
