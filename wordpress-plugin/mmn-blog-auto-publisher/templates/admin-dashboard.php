<?php
/**
 * Admin Dashboard View for MMN Blog Auto Publisher
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

$counts = MMN_BAP_Queue::get_counts();
$status_filter = sanitize_text_field($_GET['status'] ?? '');
$search_query = sanitize_text_field($_GET['s'] ?? '');
$sheet_url = MMN_BAP_Sheet::get_sheet_url();

$items = MMN_BAP_Queue::get_items([
    'status' => $status_filter,
    'search' => $search_query,
    'limit'  => 500,
]);

$categories = get_categories(['hide_empty' => 0]);
$cat_map = [];
foreach ($categories as $c) {
    $cat_map[$c->term_id] = $c->name;
}
?>

<div class="wrap mmn-bap-wrap">
    <!-- Header -->
    <div class="mmn-bap-header">
        <div class="mmn-bap-header-title">
            <h1>MMN Blog Auto Publisher <span class="mmn-bap-badge">v1.8.3</span></h1>
            <p class="mmn-bap-subtitle">Automate blog publishing directly from Google Sheets with Elementor 70/30 layout, Yoast SEO, /blogs/ URL structure, and two-way Google Sheet live link sync.</p>
        </div>
        <div class="mmn-bap-header-actions">
            <button type="button" class="button button-secondary" id="mmn-btn-open-url-converter" title="1-Click URL & Slug Converter with 301 Redirects" style="font-weight:600; color:#1e40af; border-color:#93c5fd; background:#eff6ff;">
                <span class="dashicons dashicons-admin-links"></span> 🔗 1-Click URL Converter
            </button>
            <button type="button" class="button button-secondary" id="mmn-btn-fix-all-summaries" title="Re-clean and sync post excerpts/summaries from actual article text" style="font-weight:600; color:#7c3aed; border-color:#ddd6fe; background:#f5f3ff;">
                <span class="dashicons dashicons-text-page"></span> ✨ Auto-Fix All Summaries
            </button>
            <button type="button" class="button button-secondary" id="mmn-btn-open-bulk-sync-docs" title="Pull latest edits from Google Docs directly into WordPress" style="font-weight:600; color:#0f766e; border-color:#99f6e4; background:#f0fdfa;">
                <span class="dashicons dashicons-update"></span> 🔄 Sync Latest Docs
            </button>
            <button type="button" class="button button-secondary" id="mmn-btn-open-backup-modal" title="Manage database backups, snapshots, and instant restores" style="font-weight:600; color:#1e293b; border-color:#cbd5e1; background:#f8fafc;">
                <span class="dashicons dashicons-database-export"></span> 💾 Backups
            </button>
            <button type="button" class="button button-secondary" id="mmn-btn-open-sync-sheet" title="Put all live blog links to Google Sheet (1-Click Paste or Webhook)">
                <span class="dashicons dashicons-cloud-upload"></span> 📤 Put Links to Google Sheet
            </button>
            <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-open-bulk-push" title="Choose or bulk push all blogs to the blog page" style="font-weight:700;">
                <span class="dashicons dashicons-upload"></span> 🚀 Bulk Push to Blog Page
            </button>
            <button type="button" class="button button-secondary" id="mmn-bap-btn-export-csv" title="Download updated CSV containing all live blog URLs">
                <span class="dashicons dashicons-media-spreadsheet"></span> 📥 Export CSV with Links
            </button>
            <button type="button" class="button button-secondary" id="mmn-btn-toggle-guide">
                <span class="dashicons dashicons-book-alt"></span> 📖 User Guide
            </button>
            <button type="button" class="button button-secondary" id="mmn-bap-btn-open-zip">
                <span class="dashicons dashicons-upload"></span> Upload Docs ZIP
            </button>
            <button type="button" class="button button-secondary" id="mmn-bap-btn-sync-all-layout" title="Re-apply latest layout and typography to all published articles">
                <span class="dashicons dashicons-layout"></span> 🎨 Sync All Published Layouts
            </button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher-settings')); ?>" class="button button-secondary">
                <span class="dashicons dashicons-admin-generic"></span> Settings
            </a>
            <button type="button" class="button button-primary mmn-bap-btn-publish-all" id="mmn-bap-btn-publish-all">
                <span class="dashicons dashicons-controls-play"></span> Publish All Pending (<?php echo esc_html($counts['pending']); ?>)
            </button>
        </div>
    </div>

    <!-- 📖 Non-Technical User Guide (Collapsible Card) -->
    <div id="mmn-bap-guide-card" class="mmn-bap-guide-card" style="display:none; margin-bottom: 24px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start;">
            <div>
                <h3 style="margin:0 0 6px 0; color:#0B1F4A; font-size:18px;">📖 Simple Step-by-Step Guide for Non-Technical Users</h3>
                <p style="margin:0 0 14px 0; color:#475569; font-size:13px;">Follow these 4 simple steps to extract and publish articles without any coding or design skills:</p>
            </div>
            <button type="button" class="button button-small" id="mmn-btn-close-guide">&times; Close Guide</button>
        </div>
        <div class="mmn-bap-guide-steps-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
            <div class="mmn-bap-step-card" style="padding:14px;">
                <div class="mmn-bap-step-num">Step 1</div>
                <strong style="font-size:13px;">Paste Google Sheet Link</strong>
                <p style="font-size:12px; margin:4px 0 0 0; color:#64748b;">Ensure sheet sharing is "Anyone with link can view". Paste it in the blue hub bar below.</p>
            </div>
            <div class="mmn-bap-step-card" style="padding:14px;">
                <div class="mmn-bap-step-num">Step 2</div>
                <strong style="font-size:13px;">Choose Extract or Go Live</strong>
                <p style="font-size:12px; margin:4px 0 0 0; color:#64748b;">Click <em>"1. Extract to Queue"</em> to preview first, or <em>"2. Extract &amp; Publish Live Directly"</em> for full automation.</p>
            </div>
            <div class="mmn-bap-step-card" style="padding:14px;">
                <div class="mmn-bap-step-num">Step 3</div>
                <strong style="font-size:13px;">Automatic SEO &amp; Images</strong>
                <p style="font-size:12px; margin:4px 0 0 0; color:#64748b;">The plugin automatically writes 50–60 char titles, 150 char descriptions, and creates keyword-themed banners.</p>
            </div>
            <div class="mmn-bap-step-card mmn-bap-step-highlight" style="padding:14px;">
                <div class="mmn-bap-step-num" style="background:#dc2626;">Safety Step 4</div>
                <strong style="font-size:13px;">🛡️ Overwrite Protection</strong>
                <p style="font-size:12px; margin:4px 0 0 0; color:#64748b;">Live articles are never silently overwritten. A warning prompt protects all published posts.</p>
            </div>
        </div>
        <div style="margin-top:12px; text-align:right;">
            <a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher-guide')); ?>" style="font-size:12px; font-weight:600; color:#0284c7; text-decoration:none;">View Full User Guide &amp; FAQs →</a>
        </div>
    </div>

    <!-- ⚡ Quick Google Sheet Input & Go-Live Bar -->
    <div class="mmn-bap-sheet-bar-card">
        <div class="mmn-bap-sheet-bar-head">
            <span class="dashicons dashicons-media-spreadsheet" style="font-size:24px; color:#10b981; margin-right:6px;"></span>
            <div>
                <strong>Google Sheet Auto-Extraction &amp; Go-Live Hub</strong>
                <span style="display:block; font-size:12px; color:#cbd5e1;">Paste ANY Google Sheet link below. The plugin extracts articles, auto-generates SEO titles, meta descriptions, builds 1200x630 featured images, and makes posts live instantly.</span>
            </div>
        </div>
        <div class="mmn-bap-sheet-bar-inputs">
            <input type="url" id="mmn-custom-sheet-url" class="regular-text" style="flex:1; min-width:320px;" placeholder="https://docs.google.com/spreadsheets/d/..." value="<?php echo esc_attr($sheet_url); ?>">
            <button type="button" class="button button-secondary" id="mmn-bap-btn-quick-connect" style="font-weight:700; color:#0f766e; border-color:#99f6e4; background:#f0fdfa;">
                <span class="dashicons dashicons-admin-links"></span> 🔗 Connect Sheet
            </button>
            <button type="button" class="button button-secondary" id="mmn-bap-btn-sync">
                <span class="dashicons dashicons-download"></span> 1. Extract to Queue
            </button>
            <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-sync-and-live">
                <span class="dashicons dashicons-upload"></span> 2. Extract &amp; Publish Live Directly 🚀
            </button>
        </div>
        <div id="mmn-quick-connect-status-bar" style="margin-top:6px; font-size:12px; display:none;"></div>
        <div style="margin-top:8px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
            <label style="display:inline-flex; align-items:center; gap:6px; font-size:12px; color:#e2e8f0; cursor:pointer;">
                <input type="checkbox" id="mmn-safe-skip-published" checked>
                <strong>🛡️ Safe Mode:</strong> Skip already published articles (prevents accidental overwriting of live posts)
            </label>
            <div>
                <?php if (! empty(MMN_BAP_Sheet::get_webhook_url())) : ?>
                    <span class="mmn-bap-badge" style="background:#10b981; color:#fff; font-size:11px; padding:3px 8px; border-radius:4px; font-weight:600;">
                        <span class="dashicons dashicons-yes-alt" style="font-size:14px; vertical-align:middle;"></span> Two-Way Sheet Sync: ACTIVE
                    </span>
                <?php else : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher-settings#sheet-webhook-section')); ?>" style="background:#f59e0b; color:#fff; font-size:11px; padding:3px 8px; border-radius:4px; font-weight:600; text-decoration:none;">
                        <span class="dashicons dashicons-warning" style="font-size:14px; vertical-align:middle;"></span> Two-Way Sheet Sync: Connect Webhook in Settings
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Alert Banner Container -->
    <div id="mmn-bap-alert" style="display:none;" class="notice notice-info is-dismissible">
        <p id="mmn-bap-alert-msg"></p>
    </div>

    <!-- Metrics Cards -->
    <div class="mmn-bap-stats-grid">
        <div class="mmn-bap-stat-card">
            <div class="mmn-bap-stat-num"><?php echo esc_html($counts['all']); ?></div>
            <div class="mmn-bap-stat-label">Total Articles</div>
        </div>
        <div class="mmn-bap-stat-card mmn-bap-stat-published">
            <div class="mmn-bap-stat-num"><?php echo esc_html($counts['published']); ?></div>
            <div class="mmn-bap-stat-label">Published Live</div>
        </div>
        <div class="mmn-bap-stat-card mmn-bap-stat-pending">
            <div class="mmn-bap-stat-num"><?php echo esc_html($counts['pending']); ?></div>
            <div class="mmn-bap-stat-label">Pending Publishing</div>
        </div>
        <div class="mmn-bap-stat-card mmn-bap-stat-scheduled">
            <div class="mmn-bap-stat-num"><?php echo esc_html($counts['scheduled']); ?></div>
            <div class="mmn-bap-stat-label">Scheduled</div>
        </div>
        <div class="mmn-bap-stat-card mmn-bap-stat-failed">
            <div class="mmn-bap-stat-num"><?php echo esc_html($counts['failed']); ?></div>
            <div class="mmn-bap-stat-label">Attention Needed</div>
        </div>
    </div>

    <!-- Batch Runner Live Progress Bar (Initially Hidden) -->
    <div id="mmn-bap-progress-panel" class="mmn-bap-progress-panel" style="display:none;">
        <div class="mmn-bap-progress-header">
            <div>
                <strong id="mmn-bap-progress-title">Publishing Articles in Batch...</strong>
                <span id="mmn-bap-progress-counts">0 / 0</span>
            </div>
            <button type="button" class="button button-small" id="mmn-bap-progress-stop">Stop</button>
        </div>
        <div class="mmn-bap-progress-bar-bg">
            <div id="mmn-bap-progress-bar-fill" class="mmn-bap-progress-bar-fill" style="width: 0%;"></div>
        </div>
        <div id="mmn-bap-progress-log" class="mmn-bap-progress-log"></div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="mmn-bap-toolbar">
        <ul class="subsubsub mmn-bap-filter-tabs">
            <li><a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher')); ?>" class="<?php echo empty($status_filter) ? 'current' : ''; ?>">All (<?php echo esc_html($counts['all']); ?>)</a> |</li>
            <li><a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher&status=pending')); ?>" class="<?php echo ($status_filter === 'pending') ? 'current' : ''; ?>">Pending (<?php echo esc_html($counts['pending']); ?>)</a> |</li>
            <li><a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher&status=published')); ?>" class="<?php echo ($status_filter === 'published') ? 'current' : ''; ?>">Published (<?php echo esc_html($counts['published']); ?>)</a> |</li>
            <li><a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher&status=scheduled')); ?>" class="<?php echo ($status_filter === 'scheduled') ? 'current' : ''; ?>">Scheduled (<?php echo esc_html($counts['scheduled']); ?>)</a> |</li>
            <li><a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher&status=failed')); ?>" class="<?php echo ($status_filter === 'failed') ? 'current' : ''; ?>">Failed (<?php echo esc_html($counts['failed']); ?>)</a></li>
        </ul>

        <div class="mmn-bap-search-box">
            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="mmn-blog-publisher">
                <?php if (! empty($status_filter)) : ?>
                    <input type="hidden" name="status" value="<?php echo esc_attr($status_filter); ?>">
                <?php endif; ?>
                <input type="search" name="s" value="<?php echo esc_attr($search_query); ?>" placeholder="Search by keyword or title...">
                <button type="submit" class="button">Search</button>
            </form>
        </div>
    </div>

    <!-- Bulk Actions & Selection Hub -->
    <div class="mmn-bap-bulk-bar" style="margin-bottom:12px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:#ffffff; border:1px solid #cbd5e1; border-radius:10px; padding:12px 18px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
        <!-- Quick Selection Filter Buttons -->
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px;">Select:</span>
            <button type="button" class="button button-small" id="mmn-btn-select-all-page">All on Page</button>
            <button type="button" class="button button-small" id="mmn-btn-select-pending">All Pending</button>
            <button type="button" class="button button-small" id="mmn-btn-select-failed">All Failed/Retry (<?php echo esc_html($counts['failed']); ?>)</button>
            <button type="button" class="button button-small" id="mmn-btn-select-published">All Published</button>
            <button type="button" class="button button-small" id="mmn-btn-deselect-all">Clear</button>
            <span id="mmn-bap-bulk-selected-count" class="mmn-bap-selected-pill" style="display:none;">0 selected</span>
        </div>

        <!-- Bulk Command Buttons (Making / Publishing & Deleting) -->
        <div id="mmn-bap-bulk-actions-group" style="display:none; align-items:center; gap:8px; flex-wrap:wrap;">
            <!-- Primary Action: Push Selected to Blog Page -->
            <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-bulk-publish" style="font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                <span class="dashicons dashicons-controls-play"></span> 🚀 Push Selected to Blog Page (<span class="mmn-count-val">0</span>)
            </button>

            <!-- Sync Layout Selected -->
            <button type="button" class="button button-secondary" id="mmn-btn-bulk-sync-layout" style="font-weight:600; display:inline-flex; align-items:center; gap:4px; color:#0B1F4A; border-color:#93c5fd;">
                <span class="dashicons dashicons-layout"></span> 🎨 Sync Layout (<span class="mmn-count-val">0</span>)
            </button>

            <!-- Bulk Edit SEO Meta Button -->
            <button type="button" class="button button-secondary" id="mmn-btn-bulk-edit-seo" style="font-weight:600; display:inline-flex; align-items:center; gap:4px; color:#1e40af; border-color:#93c5fd; background:#eff6ff;">
                <span class="dashicons dashicons-edit-page"></span> ✏️ Bulk Edit SEO (<span class="mmn-count-val">0</span>)
            </button>

            <!-- Danger Action: Delete Selected -->
            <button type="button" class="button button-secondary mmn-btn-danger" id="mmn-btn-bulk-delete" style="color:#b91c1c; border-color:#fca5a5; display:inline-flex; align-items:center; gap:4px;">
                <span class="dashicons dashicons-trash"></span> 🗑️ Delete Selected (<span class="mmn-count-val">0</span>)
            </button>

            <!-- More Actions Dropdown -->
            <select id="mmn-bap-bulk-action-select" style="height:32px; font-size:12px;">
                <option value="">More Bulk Actions...</option>
                <option value="bulk_sync_docs">🔄 Re-sync Latest Content from Google Docs</option>
                <option value="bulk_edit_seo">✏️ Bulk Edit SEO Meta</option>
                <option value="regen_seo">✨ Auto-Generate Smart SEO Meta</option>
                <option value="sync_layout">🎨 Re-sync Layout &amp; Spacing</option>
                <option value="mark_draft">📝 Mark Selected as Draft</option>
                <option value="reset_pending">🔄 Reset Selected to Pending</option>
                <option value="regen_images">🎨 Regenerate Themed Banners</option>
            </select>
            <button type="button" class="button" id="mmn-bap-btn-bulk-apply">Apply</button>
        </div>
    </div>

    <!-- Main Table -->
    <div class="mmn-bap-table-card">
        <table class="wp-list-table widefat fixed striped mmn-bap-table">
            <thead>
                <tr>
                    <th style="width: 38px; text-align: center;"><input type="checkbox" id="mmn-bap-select-all" title="Select all"></th>
                    <th style="width: 55px; text-align: center;" title="Row in Google Sheet">Row #</th>
                    <th style="width: 76px; text-align: center;">Image</th>
                    <th style="width: 170px;">Focus Keyword</th>
                    <th>Post Title &amp; Yoast SEO</th>
                    <th style="width: 95px; text-align: center;">Target Date</th>
                    <th style="width: 130px;">Category</th>
                    <th style="width: 105px; text-align: center;">Status</th>
                    <th style="width: 260px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)) : ?>
                    <tr>
                        <td colspan="9" style="text-align:center; padding: 30px;">
                            No articles found matching the current filter.
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($items as $idx => $item) : 
                        $pid = (int) ($item['post_id'] ?? 0);
                        $post_url = $pid ? get_permalink($pid) : '';
                        $st = $item['status'];
                        $thumb_url = $pid ? get_the_post_thumbnail_url($pid, 'thumbnail') : '';
                        $is_live = ($st === 'published' && $pid);
                    ?>
                        <tr id="mmn-row-<?php echo esc_attr($item['id']); ?>" data-id="<?php echo esc_attr($item['id']); ?>" data-post-id="<?php echo esc_attr($pid); ?>" data-is-live="<?php echo $is_live ? '1' : '0'; ?>" data-post-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" data-post-url="<?php echo esc_url($post_url); ?>" data-status="<?php echo esc_attr($st); ?>">
                            <td style="text-align: center;"><input type="checkbox" class="mmn-bap-row-cb" value="<?php echo esc_attr($item['id']); ?>" data-status="<?php echo esc_attr($st); ?>" data-is-live="<?php echo $is_live ? '1' : '0'; ?>"></td>
                            <td style="text-align: center; font-weight: 700; color: #0284c7;" title="Google Sheet Row <?php echo esc_attr($item['sheet_row'] ?? ''); ?>"><?php echo esc_html($item['sheet_row'] ?: $item['id']); ?></td>
                            <td style="text-align: center;">
                                <?php if (! empty($thumb_url)) : ?>
                                    <a href="javascript:void(0)" class="mmn-btn-open-studio" data-id="<?php echo esc_attr($item['id']); ?>" data-post-id="<?php echo esc_attr($pid); ?>" data-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" data-keyword="<?php echo esc_attr($item['keyword']); ?>" data-thumb="<?php echo esc_url($thumb_url); ?>" title="Click to edit image in Studio">
                                        <img src="<?php echo esc_url($thumb_url); ?>" alt="Banner" style="width:60px; height:34px; object-fit:cover; border-radius:4px; border:1px solid #cbd5e1; display:inline-block; vertical-align:middle; cursor:pointer;">
                                    </a>
                                <?php else : ?>
                                    <a href="javascript:void(0)" class="mmn-btn-open-studio" data-id="<?php echo esc_attr($item['id']); ?>" data-post-id="<?php echo esc_attr($pid); ?>" data-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" data-keyword="<?php echo esc_attr($item['keyword']); ?>" data-thumb="" title="Click to choose or create image in Studio" style="text-decoration:none;">
                                        <div style="width:60px; height:34px; background:#f1f5f9; border:1px dashed #cbd5e1; border-radius:4px; display:inline-flex; align-items:center; justify-content:center; color:#0284c7; font-size:10px; font-weight:600; vertical-align:middle; cursor:pointer;">
                                            + Image
                                        </div>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong class="mmn-bap-keyword"><?php echo esc_html($item['keyword']); ?></strong>
                                <?php if (! empty($item['est_searches'])) : ?>
                                    <span class="mmn-bap-volume-badge"><?php echo esc_html($item['est_searches']); ?></span>
                                <?php endif; ?>
                                <div class="row-actions">
                                    <a href="<?php echo esc_url($item['doc_url']); ?>" target="_blank" rel="noopener" class="mmn-bap-doc-link">
                                        <span class="dashicons dashicons-external"></span> View Doc
                                    </a>
                                </div>
                            </td>
                            <td>
                                <div class="mmn-bap-title-text">
                                    <?php echo esc_html($item['post_title'] ?: $item['keyword']); ?>
                                    <?php if ($is_live) : ?>
                                        <a href="<?php echo esc_url($post_url); ?>" target="_blank" title="View live page on website" style="color:#10b981; text-decoration:none; margin-left:4px;">
                                            <span class="dashicons dashicons-external" style="font-size:14px; vertical-align:middle;"></span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <code class="mmn-bap-slug-text">/blogs/<?php echo esc_html($item['post_slug'] ?: sanitize_title($item['keyword'])); ?>/</code>
                                
                                <?php if (! empty($item['seo_title'])) : ?>
                                    <div style="font-size:11px; color:#1e40af; margin-top:3px;">
                                        <span style="display:inline-block; width:7px; height:7px; border-radius:50%; background:#10b981; margin-right:3px; vertical-align:middle;"></span>
                                        <strong>Yoast Title:</strong> <?php echo esc_html($item['seo_title']); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (! empty($item['seo_metadesc'])) : ?>
                                    <div style="font-size:11px; color:#475569; margin-top:2px;">
                                        <strong>Meta Desc:</strong> <?php echo esc_html(substr($item['seo_metadesc'], 0, 95)); ?>...
                                    </div>
                                <?php endif; ?>
                                <?php if (! empty($item['error_message'])) : ?>
                                    <div class="mmn-bap-row-error">⚠️ <?php echo esc_html($item['error_message']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; white-space: nowrap;">
                                <?php echo ! empty($item['target_date']) ? esc_html($item['target_date']) : '<span style="color:#a0aec0;">—</span>'; ?>
                            </td>
                            <td>
                                <span class="mmn-bap-category-pill">
                                    <?php echo esc_html($cat_map[$item['category_id']] ?? 'Courses & Training'); ?>
                                </span>
                            </td>
                            <td style="text-align: center;">
                                <span class="mmn-bap-status-pill mmn-bap-status-<?php echo esc_attr($st); ?>">
                                    <?php echo esc_html(ucfirst($st)); ?>
                                </span>
                                <?php if ($is_live) : ?>
                                    <div style="font-size:10px; color:#15803d; font-weight:600; margin-top:3px;">✓ Live #<?php echo esc_html($pid); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="mmn-bap-actions-col">
                                <div class="mmn-bap-actions-group">
                                    <button type="button" class="button button-small mmn-btn-sync-doc" data-id="<?php echo esc_attr($item['id']); ?>" data-post-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" title="Fetch latest edits from Google Doc and update post" style="color:#0f766e; border-color:#99f6e4; background:#f0fdfa; font-weight:600;">
                                        🔄 Sync Doc
                                    </button>
                                    <?php if ($is_live) : ?>
                                        <a href="<?php echo esc_url($post_url); ?>" target="_blank" class="button button-small" title="View live post">
                                            <span class="dashicons dashicons-visibility"></span> View
                                        </a>
                                        <button type="button" class="button button-small mmn-btn-sync-layout" data-id="<?php echo esc_attr($item['id']); ?>" data-post-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" title="Update post layout &amp; typography">
                                            🎨 Sync
                                        </button>
                                        <button type="button" class="button button-small mmn-btn-row-url-conv" data-id="<?php echo esc_attr($item['id']); ?>" data-post-id="<?php echo esc_attr($pid); ?>" data-keyword="<?php echo esc_attr($item['keyword']); ?>" data-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" data-slug="<?php echo esc_attr($item['post_slug'] ?: sanitize_title($item['keyword'])); ?>" data-url="<?php echo esc_attr($post_url); ?>" title="1-Click Change URL Slug">
                                            🔗 URL
                                        </button>
                                        <button type="button" class="button button-small mmn-btn-open-studio" data-id="<?php echo esc_attr($item['id']); ?>" data-post-id="<?php echo esc_attr($pid); ?>" data-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" data-keyword="<?php echo esc_attr($item['keyword']); ?>" data-thumb="<?php echo esc_url($thumb_url); ?>" title="Open Image Studio &amp; Editor" style="color:#0369a1; border-color:#bae6fd; background:#f0f9ff;">
                                            🖼️ Studio
                                        </button>
                                        <button type="button" class="button button-small mmn-bap-btn-edit" data-id="<?php echo esc_attr($item['id']); ?>">
                                            <span class="dashicons dashicons-edit"></span> Edit
                                        </button>
                                        <button type="button" class="button button-small mmn-bap-btn-publish" data-id="<?php echo esc_attr($item['id']); ?>" data-is-live="1" data-post-title="<?php echo esc_attr($item['post_title'] ?: $item['keyword']); ?>" title="Re-publish / sync layout">
                                            Re-publish
                                        </button>
                                    <?php else : ?>
                                        <button type="button" class="button button-primary button-small mmn-bap-btn-publish" data-id="<?php echo esc_attr($item['id']); ?>" data-is-live="0">
                                            <span class="dashicons dashicons-upload"></span> Publish
                                        </button>
                                        <button type="button" class="button button-small mmn-bap-btn-edit" data-id="<?php echo esc_attr($item['id']); ?>">
                                            <span class="dashicons dashicons-edit"></span> Edit
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Hidden File Input for ZIP Upload -->
    <input type="file" id="mmn-bap-zip-input" accept=".zip" style="display:none;">

    <!-- ⚠️ Overwrite Warning Modal (Safety Guard) -->
    <div id="mmn-bap-overwrite-modal" class="mmn-bap-modal-backdrop" style="display:none;">
        <div class="mmn-bap-modal-content" style="max-width:540px;">
            <div class="mmn-bap-modal-header" style="background:#fef2f2; border-bottom:1px solid #fecaca;">
                <h2 style="color:#b91c1c; display:flex; align-items:center; gap:8px;">
                    <span class="dashicons dashicons-warning" style="font-size:24px;"></span> Article Already Published Live
                </h2>
                <button type="button" class="mmn-bap-modal-close" id="mmn-btn-close-overwrite">&times;</button>
            </div>
            <div class="mmn-bap-modal-body" style="padding:20px 24px;">
                <p style="font-size:14px; color:#1e293b; margin-top:0;">
                    This article is <strong>already live on your website</strong>:
                </p>
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:12px 14px; margin-bottom:14px;">
                    <div style="font-weight:700; color:#0B1F4A; font-size:14px;" id="mmn-overwrite-post-title">Post Title</div>
                    <div style="font-size:12px; margin-top:4px;">
                        <strong>Live URL:</strong> <a id="mmn-overwrite-post-url" href="#" target="_blank" style="color:#0284c7;">https://...</a>
                    </div>
                </div>
                <div class="mmn-bap-tip-box" style="background:#fffbeb; border-color:#fcd34d; color:#92400e; margin:0 0 14px 0;">
                    <strong>⚠️ Important Notice:</strong> Overwriting will update the live article content, Elementor layout, and Yoast SEO settings with fresh data from the Google Doc.
                </div>
                <p style="font-size:13px; color:#64748b; margin-bottom:0;">
                    Are you sure you want to overwrite this live post?
                </p>
            </div>
            <div class="mmn-bap-modal-footer" style="background:#f8fafc;">
                <button type="button" class="button button-large" id="mmn-btn-cancel-overwrite">Cancel (Keep Existing)</button>
                <button type="button" class="button button-primary button-large" id="mmn-btn-confirm-overwrite" style="background:#dc2626 !important; border-color:#dc2626 !important;">
                    ⚠️ Yes, Overwrite Live Post
                </button>
            </div>
        </div>
    </div>

    <!-- 🗑️ Bulk Delete Confirmation Modal -->
    <div id="mmn-bap-bulk-delete-modal" class="mmn-bap-modal-backdrop" style="display:none;">
        <div class="mmn-bap-modal-content" style="max-width:520px;">
            <div class="mmn-bap-modal-header" style="background:#fef2f2; border-bottom:1px solid #fecaca;">
                <h2 style="color:#b91c1c; display:flex; align-items:center; gap:8px;">
                    <span class="dashicons dashicons-trash" style="font-size:24px;"></span> Delete Selected Articles
                </h2>
                <button type="button" class="mmn-bap-modal-close" id="mmn-btn-close-bulk-delete">&times;</button>
            </div>
            <div class="mmn-bap-modal-body" style="padding:20px 24px;">
                <p style="font-size:14px; color:#1e293b; margin-top:0;">
                    You have selected <strong id="mmn-bulk-delete-num" style="color:#b91c1c;">0</strong> article(s) to delete.
                </p>
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:14px; margin-bottom:16px;">
                    <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; font-size:13px; color:#334155;">
                        <input type="checkbox" id="mmn-bulk-delete-trash-wp" style="margin-top:2px;" checked>
                        <span>
                            <strong>Also move associated live WordPress posts to Trash</strong>
                            <span style="display:block; font-size:12px; color:#64748b; margin-top:2px;">If any selected articles were already published live on the site, this will remove them from the website as well.</span>
                        </span>
                    </label>
                </div>
                <p style="font-size:13px; color:#64748b; margin-bottom:0;">
                    Are you sure you want to proceed with deleting the selected articles?
                </p>
            </div>
            <div class="mmn-bap-modal-footer" style="background:#f8fafc;">
                <button type="button" class="button button-large" id="mmn-btn-cancel-bulk-delete">Cancel</button>
                <button type="button" class="button button-primary button-large" id="mmn-btn-confirm-bulk-delete" style="background:#dc2626 !important; border-color:#dc2626 !important;">
                    🗑️ Yes, Delete Selected
                </button>
            </div>
        </div>
    </div>

    <!-- ✏️ Bulk Edit SEO Metadata Modal -->
    <div id="mmn-bap-bulk-seo-modal" class="mmn-bap-modal-backdrop" style="display:none;">
        <div class="mmn-bap-modal-content" style="max-width: 980px; width: 95%;">
            <div class="mmn-bap-modal-header" style="background:#eff6ff; border-bottom:1px solid #bfdbfe;">
                <div style="display:flex; align-items:center; justify-content:space-between; width:100%;">
                    <div>
                        <h2 style="color:#1e40af; display:flex; align-items:center; gap:8px; margin:0 0 4px 0;">
                            <span class="dashicons dashicons-edit-page" style="font-size:24px;"></span> Bulk Edit SEO Metadata (<span id="mmn-bulk-seo-num">0</span> Articles)
                        </h2>
                        <p style="margin:0; font-size:12.5px; color:#64748b;">
                            Fix and customize Focus Keywords, Yoast SEO Titles, and Meta Descriptions across selected articles.
                        </p>
                    </div>
                    <button type="button" class="mmn-bap-modal-close" id="mmn-btn-close-bulk-seo">&times;</button>
                </div>
            </div>
            <div class="mmn-bap-modal-body" style="padding:16px 20px; max-height:70vh; overflow-y:auto;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
                    <div style="font-size:12px; color:#475569;">
                        💡 <strong>Best Practice:</strong> SEO Titles: 50–60 chars | Meta Descriptions: 140–155 chars with focus keyword.
                    </div>
                    <button type="button" class="button button-secondary" id="mmn-btn-bulk-seo-autogen-all" style="color:#0B1F4A; font-weight:600;">
                        ✨ Auto-Generate All Selected SEO
                    </button>
                </div>

                <div class="mmn-bap-table-card" style="margin-bottom:0; max-height:55vh; overflow-y:auto;">
                    <table class="wp-list-table widefat striped" id="mmn-bulk-seo-table" style="table-layout:fixed; width:100%;">
                        <thead>
                            <tr>
                                <th style="width:48px; text-align:center;">Row</th>
                                <th style="width:160px;">Keyword &amp; Status</th>
                                <th style="width:220px;">Post Title</th>
                                <th style="width:230px;">Yoast SEO Title</th>
                                <th>Yoast Meta Description</th>
                                <th style="width:42px; text-align:center;" title="Auto-fill Smart SEO">✨</th>
                            </tr>
                        </thead>
                        <tbody id="mmn-bulk-seo-tbody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mmn-bap-modal-footer" style="background:#f8fafc; display:flex; justify-content:space-between; align-items:center;">
                <span style="font-size:12px; color:#64748b;">Changes will immediately update database and sync to live WordPress posts.</span>
                <div style="display:flex; gap:8px;">
                    <button type="button" class="button button-large" id="mmn-btn-cancel-bulk-seo">Cancel</button>
                    <button type="button" class="button button-primary button-large" id="mmn-btn-save-bulk-seo">
                        💾 Save &amp; Sync All SEO
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Article Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-edit.php'; ?>
    <!-- Image Studio & Media Editor Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-image-studio.php'; ?>
    <!-- 📤 Put Live Links to Google Sheet Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-sync-sheet.php'; ?>
    <!-- 🚀 Bulk Push Blogs to Blog Page Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-bulk-push.php'; ?>
    <!-- 🔄 Bulk Sync Latest Docs Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-sync-docs.php'; ?>
    <!-- 💾 Backup & Restore Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-backup.php'; ?>
    <!-- 🔗 1-Click URL Converter Modal -->
    <?php include MMN_BAP_PLUGIN_DIR . 'templates/admin-modal-url-converter.php'; ?>
</div>
