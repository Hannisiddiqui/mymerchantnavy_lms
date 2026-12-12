<?php
/**
 * Modal: Bulk Push Blogs to Blog Page
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<!-- 🚀 Modal: Bulk Push to Blog Page -->
<div id="mmn-bap-modal-bulk-push" class="mmn-bap-modal-backdrop" style="display:none; z-index:999999;">
    <div class="mmn-bap-modal-content" style="max-width:760px; width:95%; max-height:90vh; display:flex; flex-direction:column; padding:0; border-radius:12px; overflow:hidden;">
        
        <!-- Modal Header -->
        <div class="mmn-bap-modal-header" style="background:#0B1F4A; color:#ffffff; padding:16px 20px; border-radius:10px 10px 0 0; display:flex; align-items:center; justify-content:space-between;">
            <div style="display:flex; align-items:center; gap:10px;">
                <span class="dashicons dashicons-upload" style="font-size:24px; color:#38bdf8;"></span>
                <div>
                    <h3 style="margin:0; font-size:17px; font-weight:700; color:#ffffff;">🚀 Bulk Push Blogs to Blog Page</h3>
                    <p style="margin:2px 0 0 0; font-size:12px; color:#94a3b8;">Publish articles directly to https://mymerchantnavy.com/blogs/ with Elementor master layout, realistic images &amp; nested FAQs</p>
                </div>
            </div>
            <button type="button" class="mmn-bap-modal-close" style="background:transparent; border:none; color:#cbd5e1; font-size:24px; cursor:pointer; line-height:1;">&times;</button>
        </div>

        <!-- Modal Body -->
        <div class="mmn-bap-modal-body" style="padding:20px; overflow-y:auto; flex:1; background:#f8fafc;">

            <!-- Configuration Form -->
            <div id="mmn-bulk-push-config-form">
                
                <!-- Scope Selection -->
                <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:16px; margin-bottom:16px;">
                    <label style="display:block; font-size:13px; font-weight:700; color:#0B1F4A; margin-bottom:10px; text-transform:uppercase; letter-spacing:0.5px;">
                        1. Choose Articles to Push:
                    </label>

                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; padding:10px 12px; border:1px solid #e2e8f0; border-radius:6px; background:#f8fafc;" class="mmn-scope-label">
                            <input type="radio" name="mmn_push_scope" value="pending_failed" checked style="margin-top:3px;">
                            <div>
                                <strong style="color:#0B1F4A; font-size:13px;">Push All Un-Published Articles (Pending &amp; Retry Failed)</strong>
                                <p style="margin:2px 0 0 0; font-size:12px; color:#64748b;">Publishes all articles currently waiting in queue or failed due to temporary connection.</p>
                            </div>
                        </label>

                        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; padding:10px 12px; border:1px solid #e2e8f0; border-radius:6px; background:#f8fafc;" class="mmn-scope-label">
                            <input type="radio" name="mmn_push_scope" value="selected" style="margin-top:3px;">
                            <div>
                                <strong style="color:#0B1F4A; font-size:13px;">Push Selected Articles Only (<span class="mmn-push-selected-count">0</span> chosen)</strong>
                                <p style="margin:2px 0 0 0; font-size:12px; color:#64748b;">Publishes only the specific articles checked in the table.</p>
                            </div>
                        </label>

                        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; padding:10px 12px; border:1px solid #e2e8f0; border-radius:6px; background:#f8fafc;" class="mmn-scope-label">
                            <input type="radio" name="mmn_push_scope" value="all" style="margin-top:3px;">
                            <div>
                                <strong style="color:#0B1F4A; font-size:13px;">Push / Re-Sync ALL Articles in Queue (All 114+ Articles)</strong>
                                <p style="margin:2px 0 0 0; font-size:12px; color:#64748b;">Processes every article in the queue, ensuring all are live on the blogs page.</p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Mode & Safety Options -->
                <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:16px; margin-bottom:16px;">
                    <label style="display:block; font-size:13px; font-weight:700; color:#0B1F4A; margin-bottom:10px; text-transform:uppercase; letter-spacing:0.5px;">
                        2. Publishing Options:
                    </label>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                        <!-- Publish Status -->
                        <div>
                            <label style="display:block; font-size:12px; font-weight:700; color:#475569; margin-bottom:6px;">Post Status:</label>
                            <select id="mmn-bulk-push-mode" style="width:100%; font-size:13px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1;">
                                <option value="publish" selected>🚀 Publish Live (Visible on Blogs page)</option>
                                <option value="draft">📝 Save as Draft (Admin only)</option>
                            </select>
                        </div>

                        <!-- Safe Mode vs Overwrite -->
                        <div>
                            <label style="display:block; font-size:12px; font-weight:700; color:#475569; margin-bottom:6px;">Safety &amp; Layout Overwrite:</label>
                            <select id="mmn-bulk-push-overwrite" style="width:100%; font-size:13px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1;">
                                <option value="safe" selected>🛡️ Safe: Skip Already Published</option>
                                <option value="overwrite">⚡ Force Overwrite &amp; Re-Apply Master Layout</option>
                            </select>
                        </div>
                    </div>

                    <div style="margin-top:12px; font-size:12px; color:#64748b; background:#f1f5f9; padding:10px 12px; border-radius:6px;">
                        💡 <strong>Automatic Features Included:</strong> Every pushed article automatically receives a realistic maritime featured image banner, the Table of Contents box, styled responsive data tables, and auto-detected FAQ accordion cards (#0B1F4A navy).
                    </div>
                </div>

                <!-- Action Button -->
                <div style="text-align:right;">
                    <button type="button" class="button button-primary mmn-btn-glow" id="mmn-btn-start-bulk-push" style="font-weight:700; font-size:14px; padding:6px 20px; display:inline-flex; align-items:center; gap:6px;">
                        <span class="dashicons dashicons-upload"></span> 🚀 Start Pushing to Blog Page
                    </button>
                </div>
            </div>

            <!-- Execution Progress Panel (Shown during running) -->
            <div id="mmn-bulk-push-running-panel" style="display:none;">
                <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:16px; margin-bottom:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <strong id="mmn-bulk-push-status-heading" style="color:#0B1F4A; font-size:14px;">Pushing articles to blog page...</strong>
                        <span id="mmn-bulk-push-count-badge" class="mmn-bap-badge" style="background:#0284c7; color:#fff; font-size:11px; padding:3px 8px;">0 / 0</span>
                    </div>

                    <!-- Progress Bar -->
                    <div style="width:100%; height:12px; background:#e2e8f0; border-radius:6px; overflow:hidden; margin-bottom:8px;">
                        <div id="mmn-bulk-push-progressbar" style="width:0%; height:100%; background:linear-gradient(90deg, #0284c7, #38bdf8); transition:width 0.3s ease;"></div>
                    </div>
                </div>

                <!-- Terminal-like Live Log -->
                <div style="background:#0f172a; color:#f8fafc; border-radius:8px; padding:14px; font-family:monospace; font-size:12px; line-height:1.6; max-height:260px; overflow-y:auto;" id="mmn-bulk-push-log">
                    <div>[Ready] Starting batch publishing process...</div>
                </div>

                <!-- Success Completion Banner -->
                <div id="mmn-bulk-push-complete-banner" style="display:none; margin-top:14px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:14px 18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <span class="dashicons dashicons-yes-alt" style="font-size:28px; color:#16a34a;"></span>
                        <div>
                            <strong style="color:#15803d; font-size:14px;">Push to Blog Page Complete!</strong>
                            <p style="margin:2px 0 0 0; font-size:12px; color:#166534;">Elementor cache flushed. All published posts are live on your website.</p>
                        </div>
                    </div>
                    <a href="https://mymerchantnavy.com/blogs/" target="_blank" class="button button-primary" style="background:#16a34a; border-color:#15803d; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <span class="dashicons dashicons-external"></span> View Live Blogs Page ↗
                    </a>
                </div>
            </div>

        </div>

        <!-- Modal Footer -->
        <div class="mmn-bap-modal-footer" style="background:#ffffff; border-top:1px solid #e2e8f0; padding:12px 20px; border-radius:0 0 10px 10px; display:flex; justify-content:space-between; align-items:center;">
            <button type="button" class="button button-secondary" id="mmn-btn-bulk-push-stop" style="display:none; color:#dc2626;">Stop Process</button>
            <span style="flex:1;"></span>
            <button type="button" class="button button-secondary mmn-bap-modal-close">Close</button>
        </div>

    </div>
</div>
