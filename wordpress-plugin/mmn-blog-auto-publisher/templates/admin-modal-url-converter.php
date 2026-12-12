<?php
/**
 * Admin Modal: 1-Click URL Converter Studio
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div id="mmn-bap-modal-url-converter" class="mmn-bap-modal" style="display:none;">
    <div class="mmn-bap-modal-backdrop"></div>
    <div class="mmn-bap-modal-dialog" style="max-width: 680px;">
        <div class="mmn-bap-modal-header" style="background:#0b1e3d; color:#fff; border-radius:12px 12px 0 0; padding:16px 20px;">
            <div style="display:flex; align-items:center; gap:10px;">
                <span class="dashicons dashicons-admin-links" style="font-size:24px; width:24px; height:24px; color:#38bdf8;"></span>
                <h3 style="margin:0; font-size:18px; font-weight:700; color:#fff;">1-Click Blog URL Converter</h3>
            </div>
            <button type="button" class="mmn-bap-modal-close" style="color:#fff; opacity:0.8;">&times;</button>
        </div>

        <div class="mmn-bap-modal-body" style="padding:24px; background:#ffffff;">
            <p style="margin-top:0; color:#64748b; font-size:13.5px; line-height:1.5;">
                Update the URL slug of any published blog post directly from a target keyword. When updated, an automatic <strong>301 Permanent Redirect</strong> is saved so old links and search rankings remain intact!
            </p>

            <div style="margin-bottom:18px;">
                <label style="display:block; font-weight:700; font-size:13px; color:#1e293b; margin-bottom:6px;">Select Blog Post:</label>
                <select id="mmn-url-conv-select-post" class="widefat" style="border-radius:8px; padding:8px 12px; font-size:13.5px;">
                    <option value="">-- Choose an article to change its URL --</option>
                    <?php if (! empty($items)) : ?>
                        <?php foreach ($items as $it) : ?>
                            <?php if (! empty($it['post_id'])) : ?>
                                <option value="<?php echo esc_attr($it['post_id']); ?>" 
                                    data-queue-id="<?php echo esc_attr($it['id']); ?>"
                                    data-keyword="<?php echo esc_attr($it['keyword']); ?>"
                                    data-slug="<?php echo esc_attr($it['post_slug']); ?>"
                                    data-title="<?php echo esc_attr($it['post_title'] ?: $it['keyword']); ?>"
                                    data-url="<?php echo esc_attr($it['website_links'] ?: home_url('/blogs/' . $it['post_slug'] . '/')); ?>">
                                    #<?php echo esc_html($it['post_id']); ?> - <?php echo esc_html($it['post_title'] ?: $it['keyword']); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Current URL Info Card -->
            <div id="mmn-url-conv-current-card" style="display:none; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; margin-bottom:18px;">
                <div style="font-size:12px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:4px;">Current Live URL:</div>
                <div id="mmn-url-conv-current-url" style="font-size:13px; font-family:monospace; color:#0b1e3d; word-break:break-all;"></div>
            </div>

            <!-- New Keyword Input -->
            <div style="margin-bottom:18px;">
                <label style="display:block; font-weight:700; font-size:13px; color:#1e293b; margin-bottom:6px;">Target Keyword / Clean Slug:</label>
                <div style="display:flex; gap:8px;">
                    <input type="text" id="mmn-url-conv-keyword-input" class="widefat" placeholder="e.g. duplex filter, drydock meaning, iala buoyage system" style="border-radius:8px; padding:8px 12px; font-size:14px;">
                    <button type="button" class="button button-secondary" id="mmn-url-conv-btn-clean" style="white-space:nowrap;">Clean Slug</button>
                </div>
                <small style="display:block; color:#64748b; margin-top:4px;">Enter the exact target keyword. It will automatically convert to clean hyphenated lowercase slug.</small>
            </div>

            <!-- New Live URL Preview -->
            <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:14px 16px; margin-bottom:18px;">
                <div style="font-size:12px; font-weight:700; text-transform:uppercase; color:#1e40af; margin-bottom:4px;">New Canonical URL Preview:</div>
                <div id="mmn-url-conv-preview" style="font-size:13.5px; font-family:monospace; font-weight:700; color:#1d4ed8; word-break:break-all;">
                    <?php echo esc_html(home_url('/blogs/')); ?><span id="mmn-url-conv-preview-slug" style="background:#dbeafe; padding:2px 4px; border-radius:4px;">your-keyword-slug</span>/
                </div>
            </div>

            <div id="mmn-url-conv-result" style="display:none; padding:12px 16px; border-radius:8px; margin-bottom:16px; font-size:13px; font-weight:600;"></div>
        </div>

        <div class="mmn-bap-modal-footer" style="padding:16px 20px; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
            <button type="button" class="button button-secondary mmn-bap-modal-close">Cancel</button>
            <button type="button" class="button button-primary" id="mmn-url-conv-submit-btn" style="background:#0b1e3d; border-color:#0b1e3d; padding:6px 20px; font-weight:700; font-size:13.5px;">
                🚀 Update URL in 1 Click
            </button>
        </div>
    </div>
</div>
