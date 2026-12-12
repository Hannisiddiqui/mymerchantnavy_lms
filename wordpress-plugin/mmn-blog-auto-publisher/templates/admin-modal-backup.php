<?php
/**
 * Modal: Database & Content Backup Manager
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div id="mmn-bap-modal-backup" class="mmn-bap-modal" style="display:none;">
    <div class="mmn-bap-modal-backdrop"></div>
    <div class="mmn-bap-modal-dialog" style="max-width: 780px;">
        <div class="mmn-bap-modal-content" style="border-radius:12px; overflow:hidden; box-shadow:0 20px 40px rgba(0,0,0,0.25);">
            <div class="mmn-bap-modal-header" style="background:#1e293b; color:#fff; padding:16px 20px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <span class="dashicons dashicons-database-export" style="font-size:24px; width:24px; height:24px; color:#38bdf8;"></span>
                    <div>
                        <h2 style="margin:0; font-size:17px; font-weight:700; color:#fff;">💾 Database &amp; Content Backup Hub</h2>
                        <span style="font-size:12px; color:#94a3b8;">1-click snapshot creation, download, and instant restore protection</span>
                    </div>
                </div>
                <button type="button" class="mmn-bap-modal-close" id="mmn-btn-close-backup-modal" style="color:#fff; opacity:0.8;">&times;</button>
            </div>

            <div class="mmn-bap-modal-body" style="padding:22px;">
                <!-- Action Bar -->
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px 16px; margin-bottom:18px;">
                    <div>
                        <strong style="color:#1e293b; font-size:13.5px; display:block;">Full Data Protection Engine</strong>
                        <span style="color:#64748b; font-size:12px;">Snapshots store all article records, Google Doc links, custom SEO, and settings.</span>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <button type="button" class="button button-primary" id="mmn-btn-create-snapshot-now" style="background:#0284c7; border-color:#0284c7; font-weight:600;">
                            <span class="dashicons dashicons-camera" style="vertical-align:middle; margin-top:-2px;"></span> 💾 Create Backup Now
                        </button>
                        <button type="button" class="button button-secondary" id="mmn-btn-trigger-upload-backup">
                            <span class="dashicons dashicons-upload" style="vertical-align:middle; margin-top:-2px;"></span> 📤 Restore from File
                        </button>
                    </div>
                </div>

                <!-- Hidden file input for backup upload -->
                <input type="file" id="mmn-backup-file-input" accept=".json" style="display:none;">

                <!-- Backup Snapshots Table -->
                <h3 style="margin:0 0 10px 0; font-size:14px; color:#334155;">Available Backup Snapshots</h3>
                <div style="border:1px solid #e2e8f0; border-radius:8px; overflow:hidden; max-height:280px; overflow-y:auto;">
                    <table class="wp-list-table widefat striped" style="border:none; margin:0;">
                        <thead>
                            <tr style="background:#f1f5f9;">
                                <th style="font-weight:600; width:160px;">Date &amp; Time</th>
                                <th style="font-weight:600;">Reason / Description</th>
                                <th style="font-weight:600; width:75px; text-align:center;">Items</th>
                                <th style="font-weight:600; width:75px; text-align:center;">Size</th>
                                <th style="font-weight:600; width:180px; text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="mmn-backup-list-tbody">
                            <tr>
                                <td colspan="5" style="text-align:center; padding:20px; color:#64748b;">
                                    <span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Loading backup snapshots...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p style="margin:12px 0 0 0; font-size:12px; color:#64748b;">
                    🛡️ <strong>Safety Guarantee:</strong> Whenever you click <em>Restore</em>, the plugin automatically creates a new snapshot of your current state first, so you can never lose data.
                </p>
            </div>

            <div class="mmn-bap-modal-footer" style="background:#f8fafc; padding:12px 20px; display:flex; justify-content:flex-end;">
                <button type="button" class="button button-large" id="mmn-btn-dismiss-backup-modal">Close</button>
            </div>
        </div>
    </div>
</div>
