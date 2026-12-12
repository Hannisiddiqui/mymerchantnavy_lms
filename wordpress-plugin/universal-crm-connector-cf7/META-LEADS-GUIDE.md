# Meta Lead Ads → Odoo CRM — team guide (Beta)

The same guide is inside WordPress: **MMN Unified Hub → Meta Leads (Beta) → Setup guide for the team**.

Facebook / Instagram lead-form leads go straight into the Odoo pipeline. Several campaigns can be connected at
once; each one sets its own course, Odoo source label and salespeople.

Leads arrive two ways, so none are missed:

| Way | Speed | Needs |
|---|---|---|
| Instant webhook | seconds | Meta app with the Webhooks product, App Secret |
| Auto-pull (backup) | every 15 minutes | only the Page Access Token |

Every lead is saved in WordPress first, so if Odoo is down nothing is lost — failed leads can be sent again
with one click. The same person (same phone or email) is never created twice in Odoo; their existing lead is
updated and the new enquiry is added to its history.

---

## One-time setup (admin, about 20 minutes)

### 1. Access you need
- Admin of the Meta Business portfolio that owns the **My Merchant Navy** Page and ad account.
- WordPress administrator.
- An Odoo connection under **MMN Unified Hub → CRM Connections** (already there for the website forms).

### 2. Meta app
1. [developers.facebook.com/apps](https://developers.facebook.com/apps) → **Create app** → use case **Other** → type
   **Business** → pick the My Merchant Navy business portfolio.
2. **App settings → Basic**: copy the **App Secret**, add a Privacy Policy URL, save.
3. Switch the app to **Live**. Leads from your own Page work without App Review.

### 3. A token that never expires (System User)
1. [Business settings → Users → System users](https://business.facebook.com/settings/system-users) → **Add** →
   “Odoo leads”, role **Admin**.
2. **Assign assets** → Pages → My Merchant Navy → **Full control** (optional: the ad account with “View performance”
   so campaign names come through).
3. **Generate new token** → your app → expiry **Never** → permissions `leads_retrieval`, `pages_show_list`,
   `pages_read_engagement`, `pages_manage_metadata`, `pages_manage_ads` (+ `ads_read` for campaign names).
4. In [Graph API Explorer](https://developers.facebook.com/tools/explorer/) paste that token, run `me/accounts`, copy the
   `access_token` next to My Merchant Navy. That **Page token** never expires either.

Never send tokens over WhatsApp or email. Paste them only into the plugin (stored encrypted).

### 4. Allow lead access and save in WordPress
1. Meta Business Suite → **Settings → Integrations → Leads access** → the Page → **CRMs** → **Assign CRM** → your app.
   (If the list is empty, nothing is restricted.)
2. WordPress → **Meta Leads → Meta app & Odoo settings**: paste the Page token → **Check token** (should say
   “Never expires”) → paste the App Secret → **Save**.
3. Optional, instant delivery: Meta app → **Webhooks** → **Page** → **Subscribe to this object** → Callback URL
   `https://mymerchantnavy.com/wp-json/ucc/v1/meta-leads` + the Verify token shown in WordPress → **Verify and save** →
   subscribe to `leadgen`. Then in WordPress click **Subscribe this Page to instant webhooks**.

---

## Connecting a campaign (anyone, 1 minute — repeat per campaign)

1. **Meta Leads → Campaigns → Connect a campaign**.
2. **Load forms** → tick the instant form the ad uses (e.g. the IMUCET form). The Page ID fills itself in.
3. **Course**, e.g. `IMU-CET 2026` (goes to Odoo's Course field). Optional source label, e.g. `Meta - IMUCET`.
4. **Load Odoo salespeople** → tick who gets these leads. Several ticked = leads are shared in turn.
5. Optional **question mapping** for custom questions, one per line, e.g.
   ```
   your_12th_pcm_percentage = pcm
   are_you_eligible? = eligibility
   ```
   Targets: `course, eligibility, pcm, city, email, phone, whatsapp, full_name`. All answers also go into the
   lead notes in Odoo regardless.
6. Keep **Auto-pull** on → **Save** → **Pull now** to test.
7. **Import past leads…** brings in older leads (up to 90 days — Meta deletes leads after that).

## Testing and going live
1. **Send a test lead to Odoo** → “Meta Test Lead — delete me” appears in Odoo. Delete it.
2. Optional: [Lead Ads Testing Tool](https://developers.facebook.com/tools/lead-ads-testing) → submit a test lead →
   it appears under **Leads**.
3. **Turn sync on**. Leads go to Odoo with “(BETA)” in the source. Leads that came in while sync was off show as
   “Waiting”; click **Send waiting leads to Odoo**.
4. When happy, **Go live** removes the BETA tag.

## What lands in Odoo
- Name, phone, WhatsApp, email, city in their own fields; course in **Course**; campaign/form in **Form source**.
- Status “Assigned Leads”, assigned to the chosen salesperson(s).
- All form answers + campaign, ad set, ad, Facebook/Instagram in the notes.

## Troubleshooting
| Message | Fix |
|---|---|
| Error validating access token / Session has expired | Token expired → make a System User token (step 3). |
| does not have permission / Leads Access | Step 4.1, or the token isn't for the Page that owns the form. |
| Waiting — sync off | Turn sync on → Send waiting leads to Odoo. |
| Failed | Read the red message on the lead, fix it, click **Send to Odoo**. |
| Webhook won't verify | Verify token must match exactly; security plugins must allow `/wp-json/ucc/v1/meta-leads`. |
| Auto-pull doesn't run | WP-Cron runs on visits. Add a server cron hitting `https://mymerchantnavy.com/wp-cron.php` every 5 min (Hostinger → Advanced → Cron Jobs). |
