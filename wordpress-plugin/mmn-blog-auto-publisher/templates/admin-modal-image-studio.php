<?php
/**
 * MMN Image Studio & Media Editor Modal Template
 * Allows searching Unsplash & Pexels, uploading from PC or URL,
 * adding copyright watermarks, text overlays, and adjusting filters.
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div id="mmn-bap-studio-modal" class="mmn-bap-modal-backdrop" style="display:none; z-index:999999;">
    <div class="mmn-bap-modal-content mmn-studio-modal-content" style="max-width:1150px; width:95%; max-height:92vh; display:flex; flex-direction:column; padding:0; border-radius:12px; overflow:hidden;">
        
        <!-- Modal Header -->
        <div class="mmn-bap-modal-header" style="background:#0B1F4A; color:#FFFFFF; padding:16px 24px; display:flex; align-items:center; justify-content:space-between;">
            <div style="display:flex; align-items:center; gap:12px;">
                <span class="dashicons dashicons-format-image" style="font-size:24px; width:24px; height:24px; color:#60a5fa;"></span>
                <div>
                    <h2 style="color:#FFFFFF; margin:0; font-size:18px; font-weight:700;">MMN Image Studio &amp; Media Editor</h2>
                    <p style="margin:2px 0 0 0; color:#94a3b8; font-size:12px;" id="mmn-studio-subtitle">Edit featured image for article</p>
                </div>
            </div>
            <button type="button" class="mmn-bap-modal-close" id="mmn-studio-modal-close" style="color:#cbd5e1; font-size:28px; background:none; border:none; cursor:pointer;">&times;</button>
        </div>

        <!-- Modal Body: Two Columns (Left Canvas / Right Controls) -->
        <div style="display:flex; flex:1; overflow:hidden; background:#f8fafc; min-height:540px;">
            
            <!-- Left Area: Source Picker & Canvas Preview -->
            <div style="flex:1.4; display:flex; flex-direction:column; border-right:1px solid #e2e8f0; overflow-y:auto; padding:20px;">
                
                <!-- Source Tabs -->
                <div class="mmn-studio-tabs" style="display:flex; gap:8px; margin-bottom:14px; border-bottom:1px solid #cbd5e1; padding-bottom:10px;">
                    <button type="button" class="button mmn-studio-tab-btn active" data-tab="search" style="font-weight:600;">
                        🔍 Search Free Images (Unsplash &amp; Pexels)
                    </button>
                    <button type="button" class="button mmn-studio-tab-btn" data-tab="upload" style="font-weight:600;">
                        💻 Upload from PC
                    </button>
                    <button type="button" class="button mmn-studio-tab-btn" data-tab="url" style="font-weight:600;">
                        🌐 Image from URL
                    </button>
                </div>

                <!-- Tab 1: Search Free Stock Photos -->
                <div id="mmn-studio-tab-search" class="mmn-studio-tab-content" style="margin-bottom:16px;">
                    <div style="display:flex; gap:8px; margin-bottom:10px;">
                        <input type="text" id="mmn-studio-search-input" class="regular-text" placeholder="Search container ships, bridge, engine room, cadets..." style="flex:1; border-radius:6px;">
                        <select id="mmn-studio-provider-select" style="border-radius:6px; font-weight:500;">
                            <option value="curated">🚢 Maritime Library (Instant)</option>
                            <option value="unsplash">Unsplash Free</option>
                            <option value="pexels">Pexels Free</option>
                            <option value="commons">Wikimedia Commons</option>
                        </select>
                        <button type="button" class="button button-primary" id="mmn-studio-btn-search" style="background:#0B1F4A; border-color:#0B1F4A; font-weight:600;">
                            Search
                        </button>
                    </div>

                    <!-- Quick Maritime Preset Chips -->
                    <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px;">
                        <span style="font-size:11px; font-weight:600; color:#64748b; align-self:center;">Presets:</span>
                        <button type="button" class="mmn-studio-chip" data-query="cargo ship">🚢 Cargo Ship</button>
                        <button type="button" class="mmn-studio-chip" data-query="navigation bridge">🧭 Navigation Bridge</button>
                        <button type="button" class="mmn-studio-chip" data-query="marine engine room">⚙️ Engine Room</button>
                        <button type="button" class="mmn-studio-chip" data-query="merchant navy cadets">⚓ Cadets &amp; Uniform</button>
                        <button type="button" class="mmn-studio-chip" data-query="container terminal">🏗️ Container Port</button>
                        <button type="button" class="mmn-studio-chip" data-query="ocean waves sunset">🌊 Ocean Voyage</button>
                    </div>

                    <!-- Search Results Grid (Scrollable) -->
                    <div id="mmn-studio-search-results" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:10px; max-height:175px; overflow-y:auto; padding:6px; background:#f1f5f9; border-radius:8px; border:1px solid #e2e8f0;">
                        <p style="grid-column:1/-1; text-align:center; color:#94a3b8; font-size:12px; margin:20px 0;">
                            Type a keyword or click a preset chip above to browse high-resolution maritime photos.
                        </p>
                    </div>
                </div>

                <!-- Tab 2: Upload from Computer -->
                <div id="mmn-studio-tab-upload" class="mmn-studio-tab-content" style="display:none; margin-bottom:16px;">
                    <div id="mmn-studio-dropzone" style="border:2px dashed #93c5fd; background:#eff6ff; border-radius:8px; padding:24px; text-align:center; cursor:pointer;">
                        <span class="dashicons dashicons-upload" style="font-size:36px; width:36px; height:36px; color:#3b82f6;"></span>
                        <p style="margin:8px 0 4px 0; font-weight:600; color:#1e3a8a;">Click to select an image from your computer or drag &amp; drop here</p>
                        <p style="margin:0; font-size:11px; color:#64748b;">Supports JPG, PNG, WEBP (Ideal ratio: 1200x630 or 16:9)</p>
                        <input type="file" id="mmn-studio-file-input" accept="image/*" style="display:none;">
                    </div>
                </div>

                <!-- Tab 3: Image from URL -->
                <div id="mmn-studio-tab-url" class="mmn-studio-tab-content" style="display:none; margin-bottom:16px;">
                    <div style="display:flex; gap:8px;">
                        <input type="url" id="mmn-studio-url-input" class="regular-text" placeholder="https://example.com/maritime-photo.jpg" style="flex:1; border-radius:6px;">
                        <button type="button" class="button" id="mmn-studio-btn-load-url" style="font-weight:600;">
                            Fetch &amp; Load
                        </button>
                    </div>
                    <p style="font-size:11px; color:#64748b; margin:6px 0 0 0;">Paste any direct link to a high-resolution photo from Unsplash, Pexels, or your storage.</p>
                </div>

                <!-- Live Canvas Display Container -->
                <div style="margin-top:auto;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <span style="font-weight:700; font-size:13px; color:#0f172a;">Live Canvas Preview (1200 &times; 630 px)</span>
                        <span style="font-size:11px; color:#64748b;">Aspect Ratio: 1.91 : 1 (Standard Facebook / Twitter / Featured Image)</span>
                    </div>

                    <div style="position:relative; width:100%; padding-bottom:52.5%; background:#0f172a; border-radius:10px; overflow:hidden; box-shadow:0 10px 25px -5px rgba(0,0,0,0.2); border:1px solid #cbd5e1;">
                        <canvas id="mmn-studio-canvas" width="1200" height="630" style="position:absolute; top:0; left:0; width:100%; height:100%; object-fit:contain;"></canvas>
                    </div>
                </div>

            </div>

            <!-- Right Area: Editor Tool Controls -->
            <div style="flex:1; overflow-y:auto; padding:20px; background:#FFFFFF;">
                
                <h3 style="margin:0 0 16px 0; font-size:15px; font-weight:700; color:#0B1F4A; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
                    🛠️ Image Overlay &amp; Branding Controls
                </h3>

                <!-- Section 1: Copyright Watermark -->
                <div class="mmn-studio-control-card" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px; margin-bottom:14px;">
                    <label style="display:flex; align-items:center; justify-content:space-between; font-weight:700; color:#1e293b; font-size:13px; cursor:pointer;">
                        <span>© Copyright &amp; Watermark</span>
                        <input type="checkbox" id="mmn-watermark-enabled" checked style="margin:0;">
                    </label>

                    <div id="mmn-watermark-options" style="margin-top:10px; display:flex; flex-direction:column; gap:8px;">
                        <div>
                            <label style="font-size:11px; color:#64748b; font-weight:600;">Watermark Text:</label>
                            <input type="text" id="mmn-watermark-text" value="© MyMerchantNavy.com" style="width:100%; font-size:12px; border-radius:4px; padding:4px 8px;">
                        </div>

                        <div style="display:flex; gap:8px;">
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Position:</label>
                                <select id="mmn-watermark-pos" style="width:100%; font-size:12px; border-radius:4px;">
                                    <option value="bottom-right" selected>Bottom-Right</option>
                                    <option value="bottom-left">Bottom-Left</option>
                                    <option value="top-right">Top-Right</option>
                                    <option value="bottom-center">Bottom-Center</option>
                                </select>
                            </div>
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Style:</label>
                                <select id="mmn-watermark-style" style="width:100%; font-size:12px; border-radius:4px;">
                                    <option value="pill" selected>Dark Glass Pill</option>
                                    <option value="shadow">White with Shadow</option>
                                    <option value="subtle">Subtle Minimal</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <div style="display:flex; justify-content:space-between; font-size:11px; color:#64748b;">
                                <span>Opacity:</span>
                                <span id="mmn-watermark-opacity-val">85%</span>
                            </div>
                            <input type="range" id="mmn-watermark-opacity" min="20" max="100" value="85" style="width:100%;">
                        </div>
                    </div>
                </div>

                <!-- Section 2: Text Overlay (Title Banner) -->
                <div class="mmn-studio-control-card" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px; margin-bottom:14px;">
                    <label style="display:flex; align-items:center; justify-content:space-between; font-weight:700; color:#1e293b; font-size:13px; cursor:pointer;">
                        <span>✍️ Custom Text / Title Overlay</span>
                        <input type="checkbox" id="mmn-text-enabled" style="margin:0;">
                    </label>

                    <div id="mmn-text-options" style="margin-top:10px; display:none; flex-direction:column; gap:8px;">
                        <div>
                            <label style="font-size:11px; color:#64748b; font-weight:600;">Overlay Text:</label>
                            <textarea id="mmn-overlay-text" rows="2" style="width:100%; font-size:12px; border-radius:4px; padding:4px 8px;" placeholder="Article title or headline..."></textarea>
                        </div>

                        <div style="display:flex; gap:8px;">
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Position:</label>
                                <select id="mmn-text-pos" style="width:100%; font-size:12px; border-radius:4px;">
                                    <option value="bottom" selected>Lower Third (Recommended)</option>
                                    <option value="center">Center Card</option>
                                    <option value="top">Top Header</option>
                                </select>
                            </div>
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Font Size:</label>
                                <select id="mmn-text-size" style="width:100%; font-size:12px; border-radius:4px;">
                                    <option value="32">Small (32px)</option>
                                    <option value="42" selected>Medium (42px)</option>
                                    <option value="52">Large (52px)</option>
                                    <option value="60">Bold Impact (60px)</option>
                                </select>
                            </div>
                        </div>

                        <div style="display:flex; gap:8px;">
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Text Color:</label>
                                <input type="color" id="mmn-text-color" value="#FFFFFF" style="width:100%; height:32px; border:none; border-radius:4px; cursor:pointer;">
                            </div>
                            <div style="flex:1;">
                                <label style="font-size:11px; color:#64748b; font-weight:600;">Background Bar:</label>
                                <select id="mmn-text-bg" style="width:100%; font-size:12px; border-radius:4px;">
                                    <option value="gradient" selected>Dark Gradient Backdrop</option>
                                    <option value="pill">Navy Solid Pill</option>
                                    <option value="none">None (Shadow Only)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Visual Filters & Dark Vignette -->
                <div class="mmn-studio-control-card" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px; margin-bottom:14px;">
                    <div style="font-weight:700; color:#1e293b; font-size:13px; margin-bottom:8px;">
                        🎨 Filters &amp; Adjustments
                    </div>

                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <div>
                            <div style="display:flex; justify-content:space-between; font-size:11px; color:#64748b;">
                                <span>Brightness:</span>
                                <span id="mmn-filter-brightness-val">100%</span>
                            </div>
                            <input type="range" id="mmn-filter-brightness" min="60" max="140" value="100" style="width:100%;">
                        </div>

                        <div>
                            <div style="display:flex; justify-content:space-between; font-size:11px; color:#64748b;">
                                <span>Contrast:</span>
                                <span id="mmn-filter-contrast-val">100%</span>
                            </div>
                            <input type="range" id="mmn-filter-contrast" min="70" max="140" value="100" style="width:100%;">
                        </div>

                        <label style="display:flex; align-items:center; gap:8px; font-size:12px; color:#334155; cursor:pointer; margin-top:4px;">
                            <input type="checkbox" id="mmn-filter-vignette" checked>
                            <strong>Add Cinematic Dark Vignette (Enhances text contrast)</strong>
                        </label>
                    </div>
                </div>

                <!-- Save Action Buttons -->
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:16px;">
                    <button type="button" class="button button-primary button-large" id="mmn-studio-btn-save-featured" style="background:#052569; border-color:#052569; font-weight:700; padding:8px 16px; font-size:14px; display:flex; align-items:center; justify-content:center; gap:8px;">
                        <span class="dashicons dashicons-saved"></span>
                        <span>Save &amp; Set as Featured Image</span>
                    </button>

                    <button type="button" class="button button-secondary" id="mmn-studio-btn-download-jpg" style="font-weight:600; display:flex; align-items:center; justify-content:center; gap:6px;">
                        <span class="dashicons dashicons-download"></span>
                        <span>Download 1200x630 JPEG to PC</span>
                    </button>
                </div>

                <div id="mmn-studio-status-msg" style="margin-top:10px; font-size:12px; text-align:center; display:none;"></div>

            </div>

        </div>

    </div>
</div>
