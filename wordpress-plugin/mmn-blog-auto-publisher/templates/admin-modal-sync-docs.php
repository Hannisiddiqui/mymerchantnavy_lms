<?php
/**
 * Modal: Re-Sync Latest Content from Google Docs
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div id="mmn-bap-modal-sync-docs" class="mmn-bap-modal" style="display:none;">
    <div class="mmn-bap-modal-backdrop"></div>
    <div class="mmn-bap-modal-dialog" style="max-width: 720px;">
        <div class="mmn-bap-modal-content" style="border-radius:12px; overflow:hidden; box-shadow:0 20px 40px rgba(0,0,0,0.25);">
            <div class="mmn-bap-modal-header" style="background:#0f766e; color:#fff; padding:16px 20px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <span class="dashicons dashicons-update" style="font-size:24px; width:24px; height:24px;"></span>
                    <div>
                        <h2 style="margin:0; font-size:17px; font-weight:700; color:#fff;">🔄 Sync Latest Content from Google Docs</h2>
                        <span style="font-size:12px; color:#99f6e4;">Pulls fresh edits from your team's Google Docs directly into WordPress</span>
                    </div>
                </div>
                <button type="button" class="mmn-bap-modal-close" id="mmn-btn-close-sync-docs-modal" style="color:#fff; opacity:0.8;">&times;</button>
            </div>

            <!-- Configuration Form -->
            <div id="mmn-sync-docs-config-form" class="mmn-bap-modal-body" style="padding:22px;">
                <p style="font-size:13px; color:#334155; margin-top:0; line-height:1.6;">
                    When your content team makes updates, fixes, or adds FAQs inside Google Docs, this tool pulls those live changes directly into WordPress. It extracts true doc headings, generates colorful <strong>#0B1F4A</strong> FAQ accordions, and cleans out duplicate content.
                </p>

                <div style="background:#f0fdfa; border:1px solid #99f6e4; border-radius:8px; padding:14px; margin-bottom:18px;">
                    <label style="font-weight:700; color:#0f766e; font-size:13px; display:block; margin-bottom:8px;">1. Select Which Articles to Sync:</label>
                    
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="radio" name="mmn_sync_scope" value="published" checked>
                            <strong>All Published Articles Only</strong>
                            <span style="color:#64748b; font-size:12px;">(Safely updates your live blog posts without publishing unready drafts)</span>
                        </label>

                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="radio" name="mmn_sync_scope" value="selected">
                            <strong>Selected Articles Only</strong>
                            <span style="color:#0f766e; font-weight:600; font-size:12px;">(<span class="mmn-sync-selected-count">0</span> checked in table)</span>
                        </label>

                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="radio" name="mmn_sync_scope" value="all">
                            <strong>Entire Queue (All Articles with Docs)</strong>
                            <span style="color:#64748b; font-size:12px;">(Refreshes both pending drafts and live articles)</span>
                        </label>
                    </div>
                </div>

                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px; margin-bottom:20px;">
                    <label style="font-weight:700; color:#334155; font-size:13px; display:block; margin-bottom:8px;">2. Sync &amp; Safety Options:</label>
                    
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" id="mmn-sync-create-backup" value="1" checked>
                            <strong>🛡️ Create automatic safety backup snapshot before syncing (Recommended)</strong>
                        </label>
                        <p style="margin:0 0 0 24px; font-size:11.5px; color:#64748b;">Creates an instant database snapshot so you can undo or restore previous content with 1 click.</p>

                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer; margin-top:4px;">
                            <input type="checkbox" id="mmn-sync-update-live-posts" value="1" checked disabled>
                            <strong>⚡ Update Live WordPress Posts immediately</strong>
                        </label>
                        <p style="margin:0 0 0 24px; font-size:11.5px; color:#64748b;">Applies fresh content, styled tables, and colorful FAQ accordions directly to live blog URLs.</p>

                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer; margin-top:4px;">
                            <input type="checkbox" id="mmn-sync-preserve-images" value="1" checked disabled>
                            <strong>🖼️ Preserve existing featured images &amp; SEO metadata</strong>
                        </label>
                        <p style="margin:0 0 0 24px; font-size:11.5px; color:#64748b;">Keeps your WebP/AVIF featured images and Yoast SEO intact while updating article body text and FAQs.</p>
                    </div>
                </div>
            </div>

            <!-- Running Progress Panel -->
            <div id="mmn-sync-docs-running-panel" class="mmn-bap-modal-body" style="padding:22px; display:none;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <span id="mmn-sync-docs-status-title" style="font-weight:700; color:#0f766e; font-size:14px;">Syncing latest content from Google Docs...</span>
                    <span id="mmn-sync-docs-count-badge" style="font-size:12px; font-weight:700; background:#ccfbf1; color:#0f766e; padding:3px 10px; border-radius:12px;">0 / 0</span>
                </div>

                <div style="background:#e2e8f0; border-radius:6px; height:12px; overflow:hidden; margin-bottom:14px;">
                    <div id="mmn-sync-docs-progressbar" style="background:#0f766e; width:0%; height:100%; transition:width 0.3s ease;"></div>
                </div>

                <div id="mmn-sync-docs-log" style="background:#0f172a; color:#f1f5f9; font-family:monospace; font-size:11.5px; line-height:1.6; padding:12px; border-radius:6px; height:200px; overflow-y:auto;">
                    <div>[Init] Preparing Google Docs synchronization batch...</div>
                </div>

                <!-- Complete Banner -->
                <div id="mmn-sync-docs-complete-banner" style="display:none; margin-top:14px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px;">
                    <div style="display:flex; align-items:center; gap:8px; color:#166534; font-weight:700; font-size:14px;">
                        <span class="dashicons dashicons-yes-alt" style="font-size:22px; width:22px; height:22px;"></span>
                        <span>Google Docs Sync Finished Successfully!</span>
                    </div>
                    <p style="margin:4px 0 0 30px; font-size:12px; color:#166534;">
                        All articles have been updated with the latest Google Doc content, responsive tables, and colorful FAQ accordions. Elementor cache has been flushed.
                    </p>
                </div>
            </div>

            <!-- Footer -->
            <div class="mmn-bap-modal-footer" style="background:#f8fafc; padding:14px 20px; display:flex; justify-content:space-between; align-items:center;">
                <button type="button" class="button" id="mmn-btn-cancel-sync-docs">Close</button>
                <div style="display:flex; gap:8px;">
                    <button type="button" class="button button-secondary" id="mmn-btn-sync-docs-stop" style="display:none; color:#dc2626; border-color:#fca5a5;">
                        ⏹️ Stop Sync
                    </button>
                    <button type="button" class="button button-primary button-large" id="mmn-btn-start-sync-docs" style="background:#0f766e; border-color:#0f766e; font-weight:700;">
                        🚀 Start Syncing Latest Docs
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
