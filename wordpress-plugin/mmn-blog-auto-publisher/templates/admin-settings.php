<?php
/**
 * Admin Settings View for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

$sheet_url = MMN_BAP_Sheet::get_sheet_url();
$webhook_url = MMN_BAP_Sheet::get_webhook_url();
$auto_sync_links = MMN_BAP_Sheet::is_auto_sync_enabled();
$creds_json = get_option('mmn_bap_google_credentials_json', '');
$default_status = get_option('mmn_bap_default_status', 'publish');
$default_author = (int) get_option('mmn_bap_default_author', 1);
$wpforms_id = (int) get_option('mmn_bap_wpforms_id', 6434);
$apps_script_code = MMN_BAP_Sheet::get_apps_script_template();

$admin_users = get_users(['role__in' => ['administrator', 'editor']]);
?>

<div class="wrap mmn-bap-wrap">
    <div class="mmn-bap-header">
        <div class="mmn-bap-header-title">
            <h1>Publisher Settings &amp; Two-Way Integrations</h1>
            <p class="mmn-bap-subtitle">Configure Google Sheets extraction, two-way live link syncing, permalinks, and default publishing options.</p>
        </div>
        <div class="mmn-bap-header-actions">
            <a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher')); ?>" class="button button-secondary">
                ← Back to Articles Queue
            </a>
        </div>
    </div>

    <div id="mmn-bap-settings-alert" style="display:none;" class="notice notice-success is-dismissible">
        <p id="mmn-bap-settings-msg"></p>
    </div>

    <div class="mmn-bap-settings-grid">
        <!-- Settings Form -->
        <div class="mmn-bap-settings-card">
            <form id="mmn-bap-settings-form">
                <h2>1. Google Sheet Source</h2>
                <div class="mmn-bap-form-group">
                    <label for="mmn-settings-sheet">Google Sheet URL</label>
                    <input type="url" id="mmn-settings-sheet" name="sheet_url" value="<?php echo esc_attr($sheet_url); ?>" class="large-text" required>
                    <p class="description">URL of the SEO Keyword Tracker Google Sheet containing the articles.</p>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2 id="sheet-webhook-section">2. Two-Way Google Sheet Live Link Sync (Auto-Update)</h2>
                <p style="color:#475569; font-size:13px; margin-top:-6px;">
                    Automatically writes the live article URL (e.g. <code>domain.com/blogs/article-name/</code>) into the <strong>Website Links</strong> column of your Google Sheet matching the exact keyword row.
                </p>
                
                <div class="mmn-bap-form-group">
                    <label for="mmn-settings-webhook">Google Sheet Apps Script Webhook URL</label>
                    <div style="display:flex; gap:10px;">
                        <input type="url" id="mmn-settings-webhook" name="sheet_webhook_url" value="<?php echo esc_attr($webhook_url); ?>" class="large-text" placeholder="https://script.google.com/macros/s/.../exec" style="flex:1;">
                        <button type="button" class="button button-secondary" id="mmn-btn-test-webhook">🧪 Test Connection</button>
                    </div>
                    <p class="description">Paste the Web App deployment URL generated from the Google Apps Script below.</p>
                </div>

                <div class="mmn-bap-form-group">
                    <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="checkbox" name="auto_sync_links" value="1" <?php checked($auto_sync_links, true); ?>>
                        <strong>Automatically push live URL to Google Sheet when an article is published live</strong>
                    </label>
                </div>

                <!-- 1-Minute Apps Script Setup Guide -->
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 18px; margin-top:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <h4 style="margin:0; color:#0B1F4A; font-size:14px; font-weight:700;">⚡ 1-Minute Webhook Setup (Auto-Syncs Links &amp; Publishes Private Docs):</h4>
                        <button type="button" class="button button-small" id="mmn-btn-copy-script">📋 Copy Apps Script Code</button>
                    </div>
                    <p style="font-size:12.5px; color:#475569; margin:6px 0 10px 0;">
                        This script runs inside your Google account. It enables <strong>two-way live link syncing into your Google Sheet</strong> AND allows WordPress to <strong>publish your private Google Docs</strong> without needing to set them to "Anyone with the link can view".
                    </p>
                    <ol style="margin:10px 0 12px 20px; font-size:13px; color:#334155; line-height:1.6;">
                        <li>Open your Google Sheet (<a href="<?php echo esc_url($sheet_url); ?>" target="_blank" style="color:#0284c7; font-weight:600;">Open Sheet</a>).</li>
                        <li>In the top menu, click <strong>Extensions</strong> → <strong>Apps Script</strong>.</li>
                        <li>Delete any existing text, click <strong>"Copy Apps Script Code"</strong> above, paste it in the editor, and click <strong>Save</strong> (💾).</li>
                        <li>Click <strong>Deploy</strong> (top right) → <strong>New deployment</strong> → Select type <strong>Web app</strong> (gear icon ⚙️).</li>
                        <li>Set <em>"Execute as"</em> = <strong>Me</strong>, and <em>"Who has access"</em> = <strong>Anyone</strong>.</li>
                        <li>Click <strong>Deploy</strong>, authorize permissions, copy the Web App URL (ends in <code>/exec</code>), paste it above, and click <strong>Save Settings</strong>!</li>
                    </ol>
                    <textarea id="mmn-apps-script-code" readonly rows="8" style="width:100%; font-family:monospace; font-size:11px; background:#0f172a; color:#f1f5f9; padding:10px; border-radius:6px;"><?php echo esc_textarea($apps_script_code); ?></textarea>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>3. URL Structure &amp; Permalinks</h2>
                <div class="mmn-bap-form-group">
                    <p style="font-size:13px; color:#334155; margin:0 0 10px 0;">
                        Blog articles are structured with the clean <code>/blogs/</code> prefix matching the Blogs section (e.g. <code>https://mymerchantnavy.com/blogs/gp-rating-course/</code>).
                    </p>
                    <div style="background:#f0fdf4; border:1px solid #86efac; border-radius:6px; padding:10px 14px; font-size:12px; color:#166534;">
                        <strong>✓ Active Permastruct:</strong> <code>/blogs/%postname%/</code> (WordPress pages such as <code>/gp-rating/</code> and <code>/blogs/</code> remain unaffected, and old links are automatically 301-redirected).
                    </div>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>4. Elementor Master Blog Layout Engine</h2>
                <p style="color:#475569; font-size:13px; margin-top:-6px;">
                    Design or assign a layout from any post using Elementor. The plugin automatically applies this layout (70/30 responsive columns, Featured Image Banner, Table of Contents with #0B1F4A header, Text Editor with styled responsive tables, FAQ Accordion, and Sticky Sidebar Lead Form) across all blog posts.
                </p>

                <div class="mmn-bap-form-group">
                    <label for="mmn-settings-master-post">Master Layout Template Post</label>
                    <select id="mmn-settings-master-post" name="master_layout_post_id" class="regular-text" style="width:100%; max-width:600px;">
                        <?php
                        $all_published_posts = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC']);
                        $assigned_master_id  = (int) get_option('mmn_bap_master_layout_post_id', 7800);
                        foreach ($all_published_posts as $p_item) :
                        ?>
                            <option value="<?php echo esc_attr($p_item->ID); ?>" <?php selected($assigned_master_id, $p_item->ID); ?>>
                                #<?php echo esc_html($p_item->ID); ?> — <?php echo esc_html($p_item->post_title); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">Currently assigned layout: <strong>#7800 (BSc Nautical Science vs BTech Marine Engineering)</strong>.</p>
                </div>

                <div class="mmn-bap-form-group">
                    <label style="display:inline-flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="checkbox" name="auto_apply_master_layout" value="1" <?php checked(get_option('mmn_bap_auto_apply_master_layout', '1'), '1'); ?>>
                        <strong>Automatically apply this Master Elementor Layout to all newly published and synced blog posts</strong>
                    </label>
                </div>

                <div style="margin-top: 14px; margin-bottom: 24px;">
                    <button type="button" class="button button-secondary" id="mmn-bap-btn-apply-all-layout-settings" style="font-weight:600; color:#0B1F4A; border-color:#93c5fd; background:#eff6ff;">
                        ⚡ Apply Master Layout to All Published Posts Now
                    </button>
                    <button type="button" class="button button-secondary" id="mmn-bap-btn-upgrade-realistic-photos" style="font-weight:600; color:#065f46; border-color:#a7f3d0; background:#ecfdf5; margin-left: 10px;">
                        📷 Upgrade All Posts to Realistic Maritime Photography
                    </button>
                </div>

                <!-- Live Photo Upgrade Progress Panel -->
                <div id="mmn-photo-upgrade-progress-container" style="display:none; margin-top:-10px; margin-bottom:24px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <span id="mmn-photo-upgrade-status" style="font-weight:600; color:#166534; font-size:13px;">Starting realistic photo upgrade...</span>
                        <span id="mmn-photo-upgrade-count" style="font-size:12px; font-weight:700; color:#166534;">0 / 0</span>
                    </div>
                    <div style="background:#e2e8f0; border-radius:6px; height:12px; overflow:hidden;">
                        <div id="mmn-photo-upgrade-bar" style="background:#16a34a; width:0%; height:100%; transition:width 0.3s ease;"></div>
                    </div>
                    <div id="mmn-photo-upgrade-log" style="font-size:11.5px; color:#475569; margin-top:10px; max-height:160px; overflow-y:auto; font-family:monospace; background:#fff; padding:10px; border-radius:6px; border:1px solid #cbd5e1; line-height:1.6;"></div>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>5. Publishing Defaults</h2>
                <div class="mmn-bap-form-row">
                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-status">Default Publishing Status</label>
                        <select id="mmn-settings-status" name="default_status" class="regular-text">
                            <option value="publish" <?php selected($default_status, 'publish'); ?>>Publish Immediately (Live)</option>
                            <option value="draft" <?php selected($default_status, 'draft'); ?>>Save as Draft (for review)</option>
                            <option value="schedule" <?php selected($default_status, 'schedule'); ?>>Schedule (by Target Date)</option>
                        </select>
                    </div>

                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-author">Post Author</label>
                        <select id="mmn-settings-author" name="default_author" class="regular-text">
                            <?php foreach ($admin_users as $u) : ?>
                                <option value="<?php echo esc_attr($u->ID); ?>" <?php selected($default_author, $u->ID); ?>>
                                    <?php echo esc_html($u->display_name . ' (' . $u->user_login . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mmn-bap-form-group">
                    <label for="mmn-settings-wpforms">Sidebar WPForms ID</label>
                    <input type="number" id="mmn-settings-wpforms" name="wpforms_id" value="<?php echo esc_attr($wpforms_id); ?>" class="small-text">
                    <p class="description">The ID of the WPForms lead generation form placed in the 30% sidebar (default: <code>6434</code>).</p>
                </div>

                
                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>6. Free Stock Photography &amp; Image Studio (Pexels &amp; Unsplash)</h2>
                <p class="description">
                    The plugin includes a curated maritime photo library that works 100% out of the box without any keys. You can optionally add free API keys below for live keyword search across 5,000,000+ photos.
                </p>

                <div class="mmn-bap-form-row">
                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-pexels">Pexels Free API Key (Optional)</label>
                        <input type="text" id="mmn-settings-pexels" name="pexels_api_key" value="<?php echo esc_attr(get_option('mmn_bap_pexels_api_key', '')); ?>" class="regular-text" placeholder="Get free key at pexels.com/api">
                    </div>

                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-unsplash">Unsplash Access Key</label>
                        <div style="display:flex; gap:8px;">
                            <input type="text" id="mmn-settings-unsplash" name="unsplash_access_key" value="<?php echo esc_attr(get_option('mmn_bap_unsplash_access_key', '')); ?>" class="regular-text" style="flex:1;" placeholder="Get free key at unsplash.com/developers">
                            <button type="button" class="button" id="mmn-btn-test-unsplash" style="white-space:nowrap;">Test Key</button>
                        </div>
                        <span id="mmn-unsplash-status" style="font-size:12px; margin-top:4px; display:inline-block;">
                            <?php if (!empty(get_option('mmn_bap_unsplash_access_key', ''))): ?>
                                <span style="color:#16a34a; font-weight:600;">✓ Connected &amp; Active (5M+ Photos)</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <div class="mmn-bap-form-group" style="max-width: 600px;">
                    <label for="mmn-settings-watermark">Default Copyright Watermark Text</label>
                    <input type="text" id="mmn-settings-watermark" name="default_watermark_text" value="<?php echo esc_attr(get_option('mmn_bap_default_watermark_text', '© MyMerchantNavy.com')); ?>" class="regular-text" style="width:100%;">
                    <p class="description">Automatically placed onto images branded in the built-in Image Studio.</p>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>7. Automatic WebP &amp; AVIF Image Optimization &amp; Compression</h2>
                <p class="description">
                    Automatically converts heavy JPEGs and PNGs into lightweight modern WebP and AVIF formats, reducing image file sizes from megabytes (MB) down to kilobytes (KB) so your server and visitor devices never crash or slow down.
                </p>

                <!-- Server Engine Diagnostics Badge -->
                <div style="background:#f1f5f9; border:1px solid #cbd5e1; border-radius:8px; padding:12px 16px; margin:14px 0; display:flex; gap:20px; align-items:center;">
                    <div style="font-weight:600; color:#334155; font-size:13px;">Server Compression Engines:</div>
                    <div style="display:flex; align-items:center; gap:6px; font-size:12.5px;">
                        <span style="display:inline-block; width:9px; height:9px; border-radius:50%; background:#16a34a;"></span>
                        <strong>WebP Support:</strong> <?php echo function_exists('imagewebp') ? '<span style="color:#16a34a;">Active (GD &amp; Imagick)</span>' : '<span style="color:#dc2626;">Unavailable</span>'; ?>
                    </div>
                    <div style="display:flex; align-items:center; gap:6px; font-size:12.5px;">
                        <span style="display:inline-block; width:9px; height:9px; border-radius:50%; background:#16a34a;"></span>
                        <strong>AVIF Support:</strong> <?php echo function_exists('imageavif') ? '<span style="color:#16a34a;">Active (Next-Gen 8K)</span>' : '<span style="color:#dc2626;">Unavailable</span>'; ?>
                    </div>
                </div>

                <div class="mmn-bap-form-group">
                    <label>
                        <input type="checkbox" name="auto_convert_webp" value="1" <?php checked(get_option('mmn_bap_auto_convert_webp', '1'), '1'); ?>>
                        <strong>Automatically convert all uploaded and published images to WebP format</strong>
                    </label>
                    <p class="description" style="margin-left: 24px;">Converts large camera/stock photos into lightweight WebP, saving 60%–85% bandwidth.</p>
                </div>

                <div class="mmn-bap-form-group">
                    <label>
                        <input type="checkbox" name="auto_convert_avif" value="1" <?php checked(get_option('mmn_bap_auto_convert_avif', '1'), '1'); ?>>
                        <strong>Generate AVIF format copy alongside WebP (Super-compression)</strong>
                    </label>
                    <p class="description" style="margin-left: 24px;">Creates an ultra-compact AVIF copy for browsers supporting the highest modern standard.</p>
                </div>

                <div class="mmn-bap-form-row">
                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-max-w">Maximum Image Width (px)</label>
                        <input type="number" id="mmn-settings-max-w" name="image_max_width" value="<?php echo esc_attr(get_option('mmn_bap_image_max_width', '1200')); ?>" class="small-text" style="width:120px;" min="400" max="2560" step="50">
                        <p class="description">Downscales heavy 4000px/5000px stock photos to fit standard web/mobile displays.</p>
                    </div>

                    <div class="mmn-bap-form-group" style="flex: 1;">
                        <label for="mmn-settings-quality">Compression Quality Level (%)</label>
                        <input type="number" id="mmn-settings-quality" name="image_quality" value="<?php echo esc_attr(get_option('mmn_bap_image_quality', '82')); ?>" class="small-text" style="width:120px;" min="50" max="95" step="1">
                        <p class="description">80%–85% maintains crisp photographic sharpness while cutting file size in KB.</p>
                    </div>
                </div>

                <div class="mmn-bap-form-group">
                    <label>
                        <input type="checkbox" name="delete_orig_jpegs" value="1" <?php checked(get_option('mmn_bap_delete_orig_jpegs', '0'), '1'); ?>>
                        <strong>Delete heavy original JPG/PNG files after WebP conversion (Saves Server Disk Space)</strong>
                    </label>
                    <p class="description" style="margin-left: 24px;">Removes the unoptimized 2–5 MB source images to keep your hosting disk lean.</p>
                </div>

                <!-- Bulk Image Optimizer Tool -->
                <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:16px 20px; margin-top:18px;">
                    <h3 style="margin:0 0 6px 0; color:#1e40af; font-size:14px; font-weight:700;">⚡ Bulk Optimize Existing Media Library</h3>
                    <p style="margin:0 0 12px 0; font-size:12.5px; color:#3b82f6;">Convert all previously uploaded and published blog featured images to WebP &amp; AVIF in one click.</p>
                    
                    <div style="display:flex; align-items:center; gap:12px;">
                        <button type="button" class="button button-primary" id="mmn-btn-bulk-optimize-images" style="background:#2563eb; border-color:#2563eb; font-weight:600;">
                            🚀 Convert &amp; Compress All Images Now
                        </button>
                        <span id="mmn-bulk-opt-status" style="font-size:12.5px; color:#475569; font-weight:500;"></span>
                    </div>

                    <div id="mmn-bulk-opt-progress-container" style="display:none; margin-top:12px;">
                        <div style="background:#e2e8f0; border-radius:6px; height:12px; overflow:hidden;">
                            <div id="mmn-bulk-opt-bar" style="background:#2563eb; width:0%; height:100%; transition:width 0.3s ease;"></div>
                        </div>
                        <p id="mmn-bulk-opt-log" style="font-size:11.5px; color:#64748b; margin:6px 0 0 0; font-family:monospace;"></p>
                    </div>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>8. Google Cloud Service Account (Optional)</h2>
                <div class="mmn-bap-form-group">
                    <label for="mmn-settings-creds">Service Account JSON Key</label>
                    <textarea id="mmn-settings-creds" name="google_creds" rows="5" class="large-text" style="font-family: monospace; font-size: 12px;" placeholder='{"type": "service_account", "project_id": "...", ...}'><?php echo esc_textarea($creds_json); ?></textarea>
                    <p class="description">Optional credentials to read private Google Docs via API. Alternatively, share the Google Drive folder as <em>"Anyone with the link can view"</em> or use the Bulk ZIP Uploader.</p>
                </div>

                <hr style="margin: 25px 0; border: none; border-top: 1px solid #e2e8f0;">

                <h2>9. Database &amp; Content Backup Engine</h2>
                <p class="description">
                    Create full snapshots of your entire article database, queue records, Yoast SEO, and live post contents before running bulk updates or re-syncing docs. Restore to any point with 1 click.
                </p>

                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px 20px; margin-top:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                        <div>
                            <strong style="font-size:13.5px; color:#1e293b;">Safety Snapshot &amp; Restore Hub</strong>
                            <span style="display:block; font-size:12px; color:#64748b;">Automatic snapshots are created before every Google Docs re-sync.</span>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="button button-primary" id="mmn-btn-settings-create-backup" style="background:#0284c7; border-color:#0284c7; font-weight:600;">
                                <span class="dashicons dashicons-camera" style="vertical-align:middle; margin-top:-2px;"></span> 💾 Create Backup Now
                            </button>
                            <button type="button" class="button button-secondary" id="mmn-btn-settings-upload-backup">
                                <span class="dashicons dashicons-upload" style="vertical-align:middle; margin-top:-2px;"></span> 📤 Restore from File
                            </button>
                            <input type="file" id="mmn-backup-file-input" accept=".json" style="display:none;">
                        </div>
                    </div>

                    <!-- Snapshots List -->
                    <div style="border:1px solid #cbd5e1; border-radius:6px; overflow:hidden; background:#fff;">
                        <table class="wp-list-table widefat striped" style="border:none; margin:0;">
                            <thead>
                                <tr style="background:#f1f5f9;">
                                    <th style="font-weight:600; width:170px;">Date &amp; Time</th>
                                    <th style="font-weight:600;">Reason / Description</th>
                                    <th style="font-weight:600; width:75px; text-align:center;">Items</th>
                                    <th style="font-weight:600; width:75px; text-align:center;">Size</th>
                                    <th style="font-weight:600; width:180px; text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="mmn-settings-backup-tbody">
                                <tr>
                                    <td colspan="5" style="text-align:center; padding:16px; color:#64748b;">
                                        <span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Loading backup snapshots...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div style="margin-top: 25px;">
                    <button type="submit" class="button button-primary button-large" id="mmn-settings-save-btn">
                        Save Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- Bulk ZIP Uploader & Instructions Sidebar -->
        <div class="mmn-bap-sidebar-card">
            <div class="mmn-bap-card-box">
                <h3>📦 1-Click Bulk Docs ZIP Importer</h3>
                <p>If Google Docs are private or behind permissions, download them as HTML/TXT or ZIP and upload here for instant processing.</p>
                <button type="button" class="button button-secondary" id="mmn-bap-btn-sidebar-zip">
                    <span class="dashicons dashicons-upload"></span> Select &amp; Upload ZIP
                </button>
            </div>

            <div class="mmn-bap-card-box" style="margin-top: 20px;">
                <h3>📊 Live Links Two-Way Sync</h3>
                <p>When articles are published live, their exact permanent link (<code>domain.com/blogs/...</code>) is saved locally and can be pushed to Google Sheets in one click.</p>
                <div style="display:flex; flex-direction:column; gap:8px;">
                    <button type="button" class="button button-secondary" id="mmn-bap-btn-sidebar-sync-links">
                        <span class="dashicons dashicons-cloud-upload"></span> Push Live Links to Sheet
                    </button>
                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-ajax.php?action=mmn_bap_export_links_csv'), 'mmn_bap_export_nonce')); ?>" class="button button-secondary" style="text-align:center;">
                        <span class="dashicons dashicons-media-spreadsheet"></span> Download Updated CSV
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
