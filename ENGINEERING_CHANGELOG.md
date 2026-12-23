# Engineering changelog

**Do not commit this file: the GitHub repository is public and this lists security findings.**

## 2026-12-13

### 1. Returning lead kept its old status (CRM) — PASS in tests, not yet seen with a real enquiry
- Cause: the dispatcher kept a worked lead's status on re-enquiry. Meta leads were also stamped with the pull time.
- Fix (live `universal-crm-connector-cf7/includes/class-ucc-dispatcher.php`): a newer enquiry returns the lead to Assigned Leads for the same owner (not if Enrolled, not for an older re-import); original creation date and name kept; Meta's own time used; history times in IST; chatter notes no longer show raw HTML.
- Test: 15 checks against a fake Odoo; 8 failed before, 15 pass after.
- Rollback: server `~/backups/dis.v3`.

### 2. Critical: anyone could be signed in to another account (website) — PASS
- Causes (live `mmn-lms-sync`):
  - payment and free sign-up accepted a `user_id` from the browser and signed that user in, administrators included;
  - entering the email/phone of a course owner signed you in with no code;
  - a code for an existing account was sent to the phone number typed by the visitor (only exploitable with WhatsApp OTP configured; it is not);
  - login code had unlimited guesses; email lookup returned name and phone; full email was returned.
- Fix: `includes/razorpay.php`, `includes/forms.php`.
- Test: 14 checks running the real handlers against WordPress stubs; 9 failed before, 14 pass after. Live: posting `user_id=1` sets no login cookie; home page 200.
- Not tested: a real sign-up with emailed code and a real payment.
- Rollback: server `~/backups/rzp.v1`, `~/backups/forms.v1` (restores the holes).
- Exposure: `user_id` sign-in in the repo since 2026-10-30.
- Abuse check: 2 administrator accounts, both created July 2026; one live admin session (Mac Chrome, 11 Dec). This does not rule out earlier access. No malware scan run.

## Open
| Priority | Item | State |
|---|---|---|
| Critical | Repo copy of `mmn-lms-sync` is older than live and still has the holes. Never upload it over live. | needs commit/push approval |
| Critical | Hardcoded Odoo API key in public repo and in the live dispatcher | rotate (owner) |
| High | Change administrator passwords and rotate WordPress salts (signs everyone out) | owner decision |
| High | Existing student hits "Try Again" after purchase/login | BLOCKED: not reproduced, needs a test student login. Logged-out `/my-courses` redirects to login correctly |
| High | LMS matches "already purchased" by email OR phone, but signs in by email: possible "owns it but cannot see it" | unverified hypothesis |
| Low | 28 leads had a "not reset to Assigned Leads" note. Only 1302 was a real second enquiry: moved to Assigned Leads on 2026-12-13 (old values: `~/Documents/GitHub/odoo-lead-status-before-move-2026-12-13.csv`). The other 27 are all stamped 13 Dec 12:57 PM IST (re-import; 1209 carries Meta created 8 Dec) | left unchanged, owner to confirm |
| Medium | LMS login/profile update resets worked Odoo leads to Assigned (`OdooCrmService::syncLead`) | open |
| Medium | No duplicate lock for simultaneous enquiries | open |
| Medium | `User::supportQueries()` undefined: error in LMS log 2026-12-13 | open |
| Later | Account deletion lifecycle, error monitoring, UI/UX audit, payment state handling | not started |

## 2026-12-14 — Free & ₹1 Mock Tests Catalog (Beta Mode)
- Added `is_free_catalog`, `catalog_type`, `price_inr`, `compare_at_price_inr`, `is_featured_promo`, `is_published`, `starts_at`, `ends_at`, `max_attempts` to `courses` and `max_attempts`, `show_result_immediately`, `show_answer_explanations`, `starts_at`, `ends_at` to `tests` (`2026_12_14_000200_add_free_catalog_and_test_limits.php`).
- Added `FreeMockTestCourseResource` in Filament Admin (`Learning` -> `Free Courses & Mock Tests`) with dynamic INR pricing, `Beta / Go Live` toggle, and curriculum builder reuse; scoped `CourseResource` to regular paid courses.
- Added `AttemptService` `starts_at`/`ends_at` window & `max_attempts` enforcement.
- Added `FreeCatalogController` (`/api/v1/free-catalog*`) with phone OTP verification, duplicate-safe student lookup, dynamic DB Razorpay order & HMAC verification, and dual-storage `Lead::capture()` (`LMS Free Mock Test`).
- Added Student App Beta UI (`/free-mock-tests`, `/free-mocks`, `PromoStrip`, and `MockTestCheckoutModal`), gated behind `page_visibility_free_mock_tests` (`0` = Beta `?beta=1` only).
