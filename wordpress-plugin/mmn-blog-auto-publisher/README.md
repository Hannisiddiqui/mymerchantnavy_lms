# MMN Blog Auto Publisher

A high-performance WordPress plugin designed specifically for **My Merchant Navy** (`mymerchantnavy.com`) to automate blog post publishing from the **MMN SEO Keyword Tracker** Google Sheet (89 articles).

## Key Features

1. **Exact Website Layout & Styling Guarantee:**
   - Automatically builds Elementor 70/30 flex container structures matching the site's top articles (such as post #7859).
   - Generates interactive **Table of Contents** with jump links and `#0B1F4A` headers.
   - Converts standard text into styled callout boxes (`Pro Tip`, `Important`, `Eligibility Alert`).
   - Renders responsive data tables with horizontal scroll wrappers for course fees, salaries, and eligibility.
   - Integrates FAQ sections with expandable details and Schema.org `FAQPage` JSON-LD rich snippets.
   - Injects the lead capture sidebar container with WPForms form `#6434` and branded styling.

2. **Automated Yoast SEO Integration:**
   - **Focus Keyword:** Automatically populated from the Google Sheet keyword (`_yoast_wpseo_focuskw`).
   - **SEO Title:** Formatted for maximum search CTR (`_yoast_wpseo_title`).
   - **Meta Description:** 150-160 character snippet naturally containing the focus keyword (`_yoast_wpseo_metadesc`).
   - **Estimated Reading Time:** Calculated dynamically from word count (`_yoast_wpseo_estimated-reading-time-minutes`).
   - **Social Meta:** Full OpenGraph and Twitter card titles & descriptions.
   - **Automatic Categorization:** Intelligently maps keywords into `Courses & Training`, `Salary`, `Exams & Admissions`, `Comparisons`, `Ranks & Life`, or `Documents & Process`.

3. **Multi-Source Content Ingestion:**
   - **Pre-Seeded 89 Articles:** Immediately available upon activation with zero configuration needed.
   - **Live Google Sheet Sync:** 1-click sync from Google Sheet CSV anytime.
   - **Bulk Docs ZIP Importer:** Drop a ZIP of downloaded Google Docs to import all articles in one click.
   - **Google Service Account:** Optional automated API fetching using Service Account JSON.
   - **Public Web Link:** Supports Google Docs shared as *"Anyone with the link can view"*.
   - **Direct Editor:** Inline modal to preview, paste, or tweak content and SEO tags before publishing.

4. **Batch Publishing Controls:**
   - Live AJAX progress bar with real-time logs.
   - Choose between **Publish Live**, **Save as Draft**, or **Schedule by Target Date**.
   - Built-in deduplication to prevent accidental duplicate posts.

---

## Directory Structure

```
mmn-blog-auto-publisher/
├── mmn-blog-auto-publisher.php       # Core plugin bootstrap
├── README.md                          # Documentation & guide
├── assets/
│   ├── css/
│   │   ├── admin.css                  # Admin dashboard & modal styling
│   │   └── blog-layout.css            # Frontend layout matching site design
│   └── js/
│       ├── admin.js                   # Batch runner & AJAX modal logic
│       └── blog-layout.js             # Table of Contents smooth scroll & toggles
├── includes/
│   ├── class-mmn-bap-db.php           # Database schema & migrations
│   ├── class-mmn-bap-queue.php        # Queue CRUD & post matching
│   ├── class-mmn-bap-sheet.php        # Google Sheets parser & synchronizer
│   ├── class-mmn-bap-doc-fetcher.php  # Google Docs API & ZIP file parser
│   ├── class-mmn-bap-formatter.php    # Clean HTML & typography layout engine
│   ├── class-mmn-bap-elementor.php    # Valid Elementor JSON generator (70/30 layout)
│   ├── class-mmn-bap-yoast.php        # Yoast SEO postmeta & FAQ schema generator
│   ├── class-mmn-bap-publisher.php    # Publishing & batch orchestrator
│   ├── class-mmn-bap-admin.php        # Admin menu & AJAX controller
│   └── seed-data.json                 # Pre-bundled 89 articles from tracker
└── templates/
    ├── admin-dashboard.php            # Main management dashboard
    ├── admin-settings.php             # Settings & ZIP uploader
    └── admin-modal-edit.php           # Article & SEO edit modal
```
