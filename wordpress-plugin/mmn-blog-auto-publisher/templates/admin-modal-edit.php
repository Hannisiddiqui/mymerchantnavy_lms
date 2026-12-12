<?php
/**
 * Edit Article & SEO Modal Template
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div id="mmn-bap-edit-modal" class="mmn-bap-modal-backdrop" style="display:none;">
    <div class="mmn-bap-modal-content">
        <div class="mmn-bap-modal-header">
            <h2>Edit Article &amp; Yoast SEO</h2>
            <button type="button" class="mmn-bap-modal-close" id="mmn-bap-modal-close">&times;</button>
        </div>

        <form id="mmn-bap-edit-form">
            <input type="hidden" id="mmn-edit-id" name="id" value="">
            <input type="hidden" id="mmn-edit-post-id" name="post_id" value="">
            <input type="hidden" id="mmn-edit-is-live" name="is_live" value="0">

            <div class="mmn-bap-modal-body">
                <!-- Live Post Warning Notice (shown if already published) -->
                <div id="mmn-edit-live-notice" style="display:none; background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:10px 14px; border-radius:8px; margin-bottom:16px; font-size:13px;">
                    <strong>⚠️ Live Post Notice:</strong> This article is currently published live on your site. Saving and publishing will overwrite the live page content and SEO settings.
                </div>

                <div class="mmn-bap-form-group">
                    <label>Focus Keyword (Yoast SEO)</label>
                    <input type="text" id="mmn-edit-keyword" name="seo_focuskw" class="regular-text" required>
                    <p class="description">Used for <code>_yoast_wpseo_focuskw</code> and keyword density checks.</p>
                </div>

                <div class="mmn-bap-form-row">
                    <div class="mmn-bap-form-group" style="flex: 2;">
                        <label>Post Title</label>
                        <input type="text" id="mmn-edit-title" name="post_title" class="regular-text" required>
                    </div>
                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label>Post Slug</label>
                        <input type="text" id="mmn-edit-slug" name="post_slug" class="regular-text" required>
                    </div>
                </div>

                <div class="mmn-bap-form-row">
                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label>Category</label>
                        <select id="mmn-edit-category" name="category_id">
                            <?php foreach ($categories as $cat) : ?>
                                <option value="<?php echo esc_attr($cat->term_id); ?>"><?php echo esc_html($cat->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mmn-bap-form-group" style="flex: 2;">
                        <label>Yoast SEO Title</label>
                        <input type="text" id="mmn-edit-seo-title" name="seo_title" class="regular-text" placeholder="%%title%% - Complete Guide (2026-27)">
                    </div>
                </div>

                <div class="mmn-bap-form-group">
                    <label>Yoast Meta Description (150-160 characters)</label>
                    <textarea id="mmn-edit-seo-metadesc" name="seo_metadesc" rows="2" class="large-text" placeholder="Brief summary of the article containing the focus keyword..."></textarea>
                    <div class="mmn-bap-char-counter"><span id="mmn-metadesc-count">0</span> / 160 characters</div>
                </div>

                <!-- 🎨 Keyword-Relevant Image & Banner Controls -->
                <div class="mmn-bap-form-group" style="background:#f8fafc; padding:14px; border-radius:8px; border:1px solid #e2e8f0;">
                    <label><strong>🎨 Featured Banner &amp; Keyword Theme</strong></label>
                    <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:6px;">
                        <select id="mmn-edit-image-theme" name="image_theme" style="flex:1; min-width:260px;">
                            <option value="">Auto-Detect from Keyword (Recommended)</option>
                            <option value="deck">⚓ Deck Department &amp; Navigation</option>
                            <option value="engine">⚙️ Marine Engineering &amp; Engine Dept</option>
                            <option value="gp_rating">🚢 GP Rating &amp; Seaman Ratings</option>
                            <option value="imu_cet">🎯 IMU CET &amp; Company Sponsorships</option>
                            <option value="salary">💵 Salary, Dollar Pay &amp; Career Growth</option>
                            <option value="girls">⚓ Women Seafarers in Maritime</option>
                            <option value="medicals">🩺 DG Shipping Medical &amp; Fitness</option>
                            <option value="colleges">🏫 Approved Maritime Colleges &amp; Fees</option>
                        </select>
                        <button type="button" class="button button-secondary" id="mmn-btn-modal-regen-image">
                            <span class="dashicons dashicons-image-rotate"></span> Regenerate Banner
                        </button>
                        <span id="mmn-regen-status" style="font-size:12px; color:#10b981; font-weight:600;"></span>
                    </div>
                    <div id="mmn-edit-image-preview" style="margin-top:10px; display:none;">
                        <img id="mmn-edit-preview-img" src="" alt="Banner Preview" style="max-width:100%; height:auto; max-height:160px; border-radius:6px; border:1px solid #cbd5e1;">
                    </div>
                </div>

                <div class="mmn-bap-form-group">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 6px;">
                        <label style="margin:0;">Article Body Content (HTML / Text)</label>
                        <a id="mmn-edit-doc-link" href="#" target="_blank" rel="noopener" class="button button-small">Open Google Doc ↗</a>
                    </div>
                    <textarea id="mmn-edit-content" name="content_html" rows="10" class="large-text" style="font-family: monospace; font-size: 13px;" placeholder="Paste Google Doc exported HTML or article body text here..."></textarea>
                    <p class="description">If the Google Doc is private, you can paste the exported HTML or text here directly, then click Publish.</p>
                </div>
            </div>

            <div class="mmn-bap-modal-footer">
                <button type="button" class="button" id="mmn-bap-modal-cancel">Cancel</button>
                <button type="submit" class="button button-secondary" id="mmn-bap-modal-save">Save Changes to Queue</button>
                <button type="button" class="button button-primary" id="mmn-bap-modal-publish-now">Save &amp; Publish Now →</button>
            </div>
        </form>
    </div>
</div>
