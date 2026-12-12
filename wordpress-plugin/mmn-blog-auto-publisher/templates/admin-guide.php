<?php
/**
 * User Guide for Non-Technical Users
 *
 * @package MMNBlogAutoPublisher
 */

if (! defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap mmn-bap-wrap">
    <!-- Header -->
    <div class="mmn-bap-header">
        <div class="mmn-bap-header-title">
            <h1>📖 MMN Blog Auto Publisher — Non-Technical User Guide</h1>
            <p class="mmn-bap-subtitle">A friendly, step-by-step walkthrough for anyone on the team to publish articles, generate SEO, and create featured images effortlessly.</p>
        </div>
        <div class="mmn-bap-header-actions">
            <a href="<?php echo esc_url(admin_url('admin.php?page=mmn-blog-publisher')); ?>" class="button button-primary">
                <span class="dashicons dashicons-arrow-left-alt"></span> Back to Articles Queue
            </a>
        </div>
    </div>

    <!-- Quick Overview Banner -->
    <div class="mmn-bap-guide-card mmn-bap-guide-banner">
        <div class="mmn-bap-guide-banner-icon">🚀</div>
        <div class="mmn-bap-guide-banner-text">
            <h2>What does this tool do?</h2>
            <p>This plugin takes your content spreadsheet containing Google Doc links and automatically creates fully formatted blog posts on <strong>My Merchant Navy</strong>. It designs the layout (Table of Contents, course buttons, FAQ accordions), generates 1200x630 featured banner images, and completes all Yoast SEO meta fields without requiring any code or design experience.</p>
        </div>
    </div>

    <!-- Step-by-Step Walkthrough Grid -->
    <div class="mmn-bap-guide-steps-grid">

        <!-- Step 1 -->
        <div class="mmn-bap-step-card">
            <div class="mmn-bap-step-num">Step 1</div>
            <h3>Prepare Your Google Sheet</h3>
            <p>Make sure your Google Sheet has these standard columns:</p>
            <ul class="mmn-bap-check-list">
                <li><strong>Column A (Keyword):</strong> The main target phrase (e.g., <em>"Merchant Navy Salary"</em>).</li>
                <li><strong>Column B (Article link):</strong> The Google Doc URL with your written article.</li>
                <li><strong>Column C (Date published / Target):</strong> The planned publishing date.</li>
                <li><strong>Column D (Search volume):</strong> (Optional) Monthly estimated searches.</li>
            </ul>
            <div class="mmn-bap-tip-box">
                <strong>💡 Critical Tip:</strong> Make sure your Google Sheet sharing permission is set to <em>"Anyone with the link can view"</em>.
            </div>
        </div>

        <!-- Step 2 -->
        <div class="mmn-bap-step-card">
            <div class="mmn-bap-step-num">Step 2</div>
            <h3>Paste Sheet Link &amp; Extract</h3>
            <p>Go to <strong>Blog Publisher</strong> in the left WordPress menu:</p>
            <ol class="mmn-bap-ordered-list">
                <li>Paste your Google Sheet URL into the top bar.</li>
                <li>Click <strong>"1. Extract to Queue"</strong> to load and review the articles first.</li>
                <li><em>OR</em> Click <strong>"2. Extract &amp; Publish Live Directly 🚀"</strong> to import and publish everything live immediately!</li>
            </ol>
            <div class="mmn-bap-tip-box mmn-bap-tip-success">
                <strong>✨ Automatic Matching:</strong> The tool scans your site and automatically links to existing posts so you never get broken duplicates!
            </div>
        </div>

        <!-- Step 3 -->
        <div class="mmn-bap-step-card">
            <div class="mmn-bap-step-num">Step 3</div>
            <h3>Automatic Yoast SEO (Zero Work!)</h3>
            <p>You don't need to write SEO titles or meta descriptions manually:</p>
            <ul class="mmn-bap-check-list">
                <li><strong>Meta Title (50–60 chars):</strong> Formats a clickable, high-ranking Google title (e.g. <em>"Merchant Navy Salary: Complete Pay Scale (2026-27)"</em>).</li>
                <li><strong>Meta Description (145–158 chars):</strong> Automatically embeds the focus keyword and key facts into Google's green display bracket.</li>
                <li><strong>FAQ Schema:</strong> Automatically injects Schema.org JSON-LD into Google search results.</li>
            </ul>
        </div>

        <!-- Step 4 -->
        <div class="mmn-bap-step-card">
            <div class="mmn-bap-step-num">Step 4</div>
            <h3>Automatic Keyword-Relevant Images</h3>
            <p>Every article receives an eye-catching 1200x630 featured image:</p>
            <ul class="mmn-bap-check-list">
                <li>If the Google Doc has an image, it is extracted automatically.</li>
                <li>If not, the tool generates a <strong>custom branded navy banner</strong> with topic-specific badges:
                    <br>⚙️ <em>Marine Engineering</em> (Amber &amp; Gears)
                    <br>⚓ <em>Deck Department</em> (Royal Blue &amp; Compass)
                    <br>🚢 <em>GP Rating</em> (Teal &amp; Ship Hull)
                    <br>💵 <em>Salary &amp; Jobs</em> (Emerald &amp; Growth Chart)
                    <br>🎯 <em>IMU CET</em> (Indigo &amp; Target Reticle)
                    <br>🩺 <em>Medical &amp; Fitness</em> (Rose &amp; Cross)
                </li>
            </ul>
        </div>

        <!-- Step 5 -->
        <div class="mmn-bap-step-card mmn-bap-step-highlight">
            <div class="mmn-bap-step-num" style="background:#dc2626;">Safety Step 5</div>
            <h3>🛡️ Duplicate &amp; Overwrite Protection</h3>
            <p>Never worry about accidentally erasing live articles:</p>
            <ul class="mmn-bap-check-list">
                <li>If an article is already published live on the website, the tool <strong>will NOT</strong> overwrite it silently.</li>
                <li>If you click "Publish", a <strong>Warning Modal</strong> appears showing the live post URL and asking you: <em>"Are you sure you want to overwrite this live post?"</em></li>
                <li>Batch publishing automatically runs in <strong>Safe Mode</strong>, skipping all live articles so only new pending posts are published!</li>
            </ul>
        </div>

        <!-- Step 6 -->
        <div class="mmn-bap-step-card">
            <div class="mmn-bap-step-num">Step 6</div>
            <h3>Reviewing &amp; Editing Before Going Live</h3>
            <p>Want to check or tweak something before it goes live?</p>
            <ol class="mmn-bap-ordered-list">
                <li>Click the <strong>"Edit"</strong> button on any row in the table.</li>
                <li>You can customize the Post Title, Category, SEO Title, or Description.</li>
                <li>You can choose a different keyword theme and click <strong>"🔄 Regenerate Banner"</strong>!</li>
                <li>Click <strong>"Save Article"</strong> or <strong>"Publish Live Now"</strong>.</li>
            </ol>
        </div>

        <!-- Step 7 -->
        <div class="mmn-bap-step-card" style="border-left: 4px solid #10b981;">
            <div class="mmn-bap-step-num" style="background:#059669;">Step 7</div>
            <h3>🚀 Bulk Actions: Making &amp; Deleting in Bulk</h3>
            <p>Manage multiple articles all at once in one click:</p>
            <ul class="mmn-bap-check-list">
                <li><strong>Quick Filters:</strong> Click <em>"All on Page"</em>, <em>"All Pending"</em>, or <em>"All Published"</em> to select articles instantly.</li>
                <li><strong>Make / Publish Selected:</strong> Click <em>"🚀 Publish Selected (X)"</em> to batch-publish only the articles you checked!</li>
                <li><strong>Delete Selected in Bulk:</strong> Click <em>"🗑️ Delete Selected (X)"</em> with a safety option to also trash associated live WordPress posts if you want a complete cleanup.</li>
                <li><strong>More Bulk Options:</strong> Mark as Draft, Reset to Pending, or Regenerate Themed Banners in bulk.</li>
            </ul>
        </div>

        <!-- Step 8 -->
        <div class="mmn-bap-step-card" style="border-left: 4px solid #0284c7;">
            <div class="mmn-bap-step-num" style="background:#0284c7;">Step 8</div>
            <h3>🎨 Re-syncing Layout &amp; Spacing in One Click</h3>
            <p>Whenever you update the blog design, typography, or spacing:</p>
            <ul class="mmn-bap-check-list">
                <li><strong>All Live Posts:</strong> Click <em>"🎨 Sync All Published Layouts"</em> in the top header to refresh every live article on the site in one click.</li>
                <li><strong>Selected Posts:</strong> Check specific articles in the table and click <em>"🎨 Sync Layout (X)"</em> to update only the selected posts.</li>
                <li><strong>Single Post:</strong> Click <em>"🎨 Sync"</em> on any published row for instant live layout refresh.</li>
                <li><strong>Preserves Content:</strong> Your custom wording, images, and SEO metadata remain 100% intact while the layout and spacing are refreshed.</li>
            </ul>
        </div>

        <!-- Step 9 -->
        <div class="mmn-bap-step-card" style="border-left: 4px solid #8b5cf6;">
            <div class="mmn-bap-step-num" style="background:#8b5cf6;">Step 9</div>
            <h3>📊 Two-Way Google Sheet Live Link Sync &amp; /blogs/ URLs</h3>
            <p>Automatic URL management and spreadsheet synchronization:</p>
            <ul class="mmn-bap-check-list">
                <li><strong>/blogs/ Permalinks:</strong> All blog articles live at <code>domain.com/blogs/article-name/</code> matching the Blogs section. Old URLs automatically 301-redirect to preserve all SEO rankings.</li>
                <li><strong>Automatic Google Sheet Update:</strong> Whenever an article is published live, its link is automatically written to the <em>"Website Links"</em> column in your Google Sheet matching the exact keyword row.</li>
                <li><strong>Push All Links in 1-Click:</strong> Click <em>"📤 Sync Links to Google Sheet"</em> at any time to push all published articles at once.</li>
                <li><strong>Instant CSV Export:</strong> Click <em>"📥 Export CSV with Links"</em> to download a fresh spreadsheet populated with all live URLs.</li>
            </ul>
        </div>

    </div>

    <!-- Frequently Asked Questions -->
    <div class="mmn-bap-guide-card" style="margin-top: 30px;">
        <h2 style="margin-top:0; color:#0B1F4A;">Frequently Asked Questions</h2>
        
        <div class="mmn-bap-faq-item">
            <h4>Q1: What happens if Google Docs says "Access Denied" or private?</h4>
            <p>Make sure the Google Docs inside your drive have their link sharing set to "Anyone with the link can view". Alternatively, you can download your docs into a ZIP folder and click the <strong>"Upload Docs ZIP"</strong> button at the top of the dashboard.</p>
        </div>

        <div class="mmn-bap-faq-item">
            <h4>Q2: Will publishing change my website header or footer?</h4>
            <p>No. Posts use the Elementor Header &amp; Footer template, which inherits your website's exact global navigation, styling, and footer seamlessly.</p>
        </div>

        <div class="mmn-bap-faq-item">
            <h4>Q3: How do I know if an article has good SEO?</h4>
            <p>In the Articles Queue table, look at the <strong>SEO Indicator</strong>. A green badge indicates the SEO title (50–60 chars) and meta description (145–158 chars) are optimal for Google.</p>
        </div>

        <div class="mmn-bap-faq-item">
            <h4>Q4: Can I edit published articles later in Elementor?</h4>
            <p>Yes! Every post published by this plugin is a standard Elementor page. You can open any post in WordPress and click <strong>"Edit with Elementor"</strong> to change anything visually.</p>
        </div>
    </div>
</div>
