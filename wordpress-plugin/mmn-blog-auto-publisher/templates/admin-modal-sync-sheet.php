<?php
/**
 * Modal: Sync Live Links to Google Sheet
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}

$sheet_url   = MMN_BAP_Sheet::get_sheet_url();
$webhook_url = MMN_BAP_Sheet::get_webhook_url();
?>

<!-- 📤 Modal: Sync Live Links to Google Sheet -->
<div id="mmn-bap-modal-sync-sheet" class="mmn-bap-modal-backdrop" style="display:none; z-index:999999;">
    <div class="mmn-bap-modal-content" style="max-width:850px; width:95%; max-height:90vh; display:flex; flex-direction:column; padding:0; border-radius:12px; overflow:hidden;">
        
        <!-- Modal Header -->
        <div class="mmn-bap-modal-header" style="background:#0B1F4A; color:#ffffff; padding:16px 20px; border-radius:10px 10px 0 0; display:flex; align-items:center; justify-content:space-between;">
            <div style="display:flex; align-items:center; gap:10px;">
                <span class="dashicons dashicons-cloud-upload" style="font-size:24px; color:#38bdf8;"></span>
                <div>
                    <h3 style="margin:0; font-size:17px; font-weight:700; color:#ffffff;">📤 Put Live Links to Google Sheet</h3>
                    <p style="margin:2px 0 0 0; font-size:12px; color:#94a3b8;">Sync all published blog URLs directly back into your Google Sheet tracker</p>
                </div>
            </div>
            <button type="button" class="mmn-bap-modal-close" style="background:transparent; border:none; color:#cbd5e1; font-size:24px; cursor:pointer; line-height:1;">&times;</button>
        </div>

        <!-- Modal Body (Scrollable) -->
        <div class="mmn-bap-modal-body" style="padding:20px; overflow-y:auto; flex:1; background:#f8fafc;">
            
            <!-- Summary Stats Banner -->
            <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; padding:14px 18px; margin-bottom:18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                <div>
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; font-weight:700;">Live Published URLs</div>
                    <div style="font-size:22px; font-weight:800; color:#0B1F4A; margin-top:2px;">
                        <span id="mmn-sync-modal-live-count">...</span> <span style="font-size:13px; font-weight:400; color:#64748b;">articles ready to put on Sheet</span>
                    </div>
                </div>
                <div>
                    <a href="<?php echo esc_url($sheet_url); ?>" target="_blank" class="button button-secondary" style="display:inline-flex; align-items:center; gap:5px; font-weight:600; color:#0B1F4A;">
                        <span class="dashicons dashicons-external"></span> Open Target Google Sheet ↗
                    </a>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="mmn-sync-tabs" style="display:flex; border-bottom:2px solid #e2e8f0; margin-bottom:16px; gap:8px;">
                <button type="button" class="mmn-sync-tab-btn active" data-tab="tab-instant-copy" style="padding:10px 16px; border:none; background:transparent; font-size:13px; font-weight:700; color:#0B1F4A; border-bottom:3px solid #0284c7; cursor:pointer; margin-bottom:-2px; display:inline-flex; align-items:center; gap:6px;">
                    <span class="dashicons dashicons-clipboard"></span> 1. 1-Click Instant Paste (Zero Setup)
                </button>
                <button type="button" class="mmn-sync-tab-btn" data-tab="tab-direct-push" style="padding:10px 16px; border:none; background:transparent; font-size:13px; font-weight:700; color:#64748b; cursor:pointer; margin-bottom:-2px; display:inline-flex; align-items:center; gap:6px;">
                    <span class="dashicons dashicons-cloud-upload"></span> 2. Automatic Webhook Push
                </button>
                <button type="button" class="mmn-sync-tab-btn" data-tab="tab-setup-guide" style="padding:10px 16px; border:none; background:transparent; font-size:13px; font-weight:700; color:#64748b; cursor:pointer; margin-bottom:-2px; display:inline-flex; align-items:center; gap:6px;">
                    <span class="dashicons dashicons-book-alt"></span> 3. Webhook Setup (30 Sec)
                </button>
            </div>

            <!-- TAB 1: 1-Click Instant Paste -->
            <div id="mmn-sync-tab-instant-copy" class="mmn-sync-tab-content">
                <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:16px; margin-bottom:16px;">
                    <h4 style="margin:0 0 6px 0; color:#1e40af; font-size:14px; font-weight:700;">⚡ Instant 2-Second Paste into Google Sheet</h4>
                    <p style="margin:0 0 12px 0; font-size:13px; color:#334155; line-height:1.5;">
                        Click <strong>"Copy 'Website Links' Column"</strong> below. Then open your Google Sheet, click cell <strong>E2</strong> (the first cell under <em>Website Links</em>), and press <kbd style="background:#e2e8f0; padding:2px 6px; border-radius:4px; font-weight:700;">Ctrl+V</kbd> (or <kbd style="background:#e2e8f0; padding:2px 6px; border-radius:4px; font-weight:700;">Cmd+V</kbd>). All live URLs are populated row-by-row in the exact correct order!
                    </p>
                    <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
                        <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-copy-links-column" style="font-weight:700; padding:4px 14px; font-size:13px; display:inline-flex; align-items:center; gap:6px;">
                            <span class="dashicons dashicons-clipboard"></span> 📋 Copy "Website Links" Column (for Google Sheet)
                        </button>
                        <button type="button" class="button button-secondary" id="mmn-btn-copy-tsv-table" style="font-weight:600; display:inline-flex; align-items:center; gap:5px;">
                            <span class="dashicons dashicons-editor-table"></span> Copy Keyword + URL Table
                        </button>
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=mmn_bap_export_links_csv'), 'mmn_bap_export_nonce')); ?>" class="button button-secondary" style="font-weight:600; display:inline-flex; align-items:center; gap:5px;">
                            <span class="dashicons dashicons-media-spreadsheet"></span> 📥 Download Updated CSV
                        </a>
                        <span id="mmn-copy-status-msg" style="display:none; font-size:12px; font-weight:700; color:#16a34a; margin-left:8px;">✓ Copied to clipboard!</span>
                    </div>
                </div>

                <!-- Preview Table -->
                <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; overflow:hidden;">
                    <div style="padding:10px 14px; background:#f1f5f9; border-bottom:1px solid #cbd5e1; display:flex; justify-content:space-between; align-items:center;">
                        <strong style="font-size:12px; color:#475569; text-transform:uppercase;">Live Links Preview (<span id="mmn-preview-count">...</span> rows)</strong>
                        <input type="search" id="mmn-filter-live-links" placeholder="Quick search..." style="font-size:12px; padding:3px 8px; border-radius:4px; border:1px solid #cbd5e1; width:200px;">
                    </div>
                    <div style="max-height:260px; overflow-y:auto;">
                        <table class="widefat striped" id="mmn-live-links-preview-table" style="border:none; margin:0; font-size:12px;">
                            <thead>
                                <tr style="background:#f8fafc;">
                                    <th style="width:70px; font-weight:700;">Sheet Row</th>
                                    <th style="font-weight:700;">Keyword</th>
                                    <th style="font-weight:700;">Live Website Link</th>
                                    <th style="width:90px; text-align:center; font-weight:700;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="mmn-live-links-preview-tbody">
                                <tr>
                                    <td colspan="4" style="text-align:center; padding:20px; color:#64748b;">Loading live links data...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Direct Webhook Push -->
            <div id="mmn-sync-tab-direct-push" class="mmn-sync-tab-content" style="display:none;">
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-bottom:16px;">
                    <h4 style="margin:0 0 8px 0; color:#0B1F4A; font-size:14px; font-weight:700;">Google Apps Script Webhook Push</h4>
                    <p style="margin:0 0 12px 0; font-size:12px; color:#64748b;">Pushes all published links row-by-row into your Google Sheet tracker automatically using Google Apps Script.</p>
                    
                    <div style="display:flex; gap:8px; margin-bottom:12px;">
                        <input type="url" id="mmn-modal-webhook-input" class="regular-text" style="flex:1;" placeholder="https://script.google.com/macros/s/.../exec" value="<?php echo esc_attr($webhook_url); ?>">
                        <button type="button" class="button button-secondary" id="mmn-btn-save-modal-webhook">Save Webhook</button>
                        <button type="button" class="button button-secondary" id="mmn-btn-test-modal-webhook">Test Connection</button>
                    </div>
                    <div id="mmn-modal-webhook-status" style="font-size:12px; margin-bottom:12px; display:none;"></div>

                    <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-trigger-webhook-push" style="font-weight:700; padding:4px 16px; font-size:13px; display:inline-flex; align-items:center; gap:6px;">
                        <span class="dashicons dashicons-upload"></span> 🚀 Push All Live Links Directly to Google Sheet Now
                    </button>
                </div>

                <!-- Webhook Push Progress Box -->
                <div id="mmn-webhook-push-log-box" style="display:none; background:#0f172a; color:#e2e8f0; border-radius:8px; padding:14px; font-family:monospace; font-size:12px; max-height:200px; overflow-y:auto;">
                    <div id="mmn-webhook-push-log-content"></div>
                </div>
            </div>

            <!-- TAB 3: Webhook Setup Guide -->
            <div id="mmn-sync-tab-setup-guide" class="mmn-sync-tab-content" style="display:none;">
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; padding:16px;">
                    <h4 style="margin:0 0 6px 0; color:#0B1F4A; font-size:14px; font-weight:700;">30-Second Google Apps Script Setup</h4>
                    <p style="margin:0 0 14px 0; font-size:12px; color:#64748b;">This enables automatic 2-way sync so that whenever you publish a post, its live link is written to the Google Sheet automatically!</p>

                    <ol style="font-size:13px; color:#334155; line-height:1.6; margin:0 0 16px 20px; padding:0;">
                        <li>Open your Google Sheet: <a href="<?php echo esc_url($sheet_url); ?>" target="_blank" style="color:#0284c7; font-weight:600;">Open Sheet ↗</a></li>
                        <li>In the top menu, click <strong>Extensions</strong> &rarr; <strong>Apps Script</strong>.</li>
                        <li>Delete any existing code in the editor, click the <strong>Copy Apps Script Code</strong> button below, and paste it into the editor.</li>
                        <li>Click <strong>Deploy</strong> (top right) &rarr; <strong>New deployment</strong> &rarr; Select type: <strong>Web app</strong>.</li>
                        <li>Set <em>Execute as</em> to <strong>Me</strong> and <em>Who has access</em> to <strong>Anyone</strong>.</li>
                        <li>Click <strong>Deploy</strong>, authorize permissions, and copy the Web App URL (ends in <code>/exec</code>).</li>
                        <li>Paste that URL into <strong>Tab 2 (Automatic Webhook Push)</strong> and click Save!</li>
                    </ol>

                    <button type="button" class="button button-primary" id="mmn-btn-copy-apps-script" style="font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <span class="dashicons dashicons-clipboard"></span> 📋 Copy Apps Script Code
                    </button>
                    <span id="mmn-apps-script-copy-msg" style="display:none; font-size:12px; font-weight:700; color:#16a34a; margin-left:8px;">✓ Apps Script code copied to clipboard!</span>
                </div>
            </div>

        </div>

        <!-- Modal Footer -->
        <div class="mmn-bap-modal-footer" style="background:#ffffff; border-top:1px solid #e2e8f0; padding:12px 20px; border-radius:0 0 10px 10px; display:flex; justify-content:space-between; align-items:center;">
            <span style="font-size:12px; color:#64748b;">All live links are automatically saved in WordPress database.</span>
            <button type="button" class="button button-secondary mmn-bap-modal-close">Close</button>
        </div>

    </div>
</div>
