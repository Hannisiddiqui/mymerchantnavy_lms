# VPS migration and build plan

Status on 14 December 2026. This repository is public: no credentials, server secrets or security findings here.

## What runs today (audited)

| Part | Where | Stack |
|---|---|---|
| Student site `lms.` | Hostinger shared hosting | Next.js 15 |
| API and admin `api.` | Same, code in `~/lms` | Laravel 12, Filament 4, MySQL (about 150 MB) |
| Jobs | Two cron lines | `schedule:run`, `queue:work` |
| Main website | Same account | WordPress with custom plugins (stays where it is) |

The LMS is this Laravel + Next.js application. It is not Tutor LMS or Moodle.

## Already in the code (reuse, do not rebuild)

| Need | Existing piece |
|---|---|
| Server-side Razorpay order, signature check, webhook, safe retries | `Services/Billing/CheckoutService.php` |
| Course price and "on sale" flag, coupons, payment history in admin | `courses.price`, `courses.is_on_sale`, `PaymentResource` |
| Server-side test timer, resume, auto-submit | `Services/Tests/AttemptService.php` |
| OTP expiry, cooldown, attempt limit | `Services/Otp/OtpService.php` |

## Gaps

| Item | State |
|---|---|
| Leads saved before Odoo, with retries and an admin list | Built, tested, not deployed |
| MSG91 WhatsApp OTP sender | Built, tested with a simulated MSG91, not deployed |
| Start-of-test deadlock | Fixed and on the VPS |
| Public list of free and low-cost mock tests (no login) | Not built |
| Admin section for free and low-cost items | Not built |
| Promotional strip and one-popup checkout | Not built |
| Phone OTP on website forms | Not built. Live WordPress plugins are newer than this repo: take them from the server first |
| Failed-enrolment recovery view, operations dashboard | Not built |

Free and ₹1 mock tests will be ordinary courses (`price`, `is_on_sale`) holding a mock test, so purchase and access use the existing checkout.

## Migration order

1. Server installed (`deploy/setup-dedicated-vps.sh`). **Done.**
2. Read access to the live server. **Done.**
3. Copy database, `storage/app` and `.env` (same `APP_KEY`, or encrypted data cannot be read) into the VPS. **First copy done;** the app is not switched to it yet.
4. Compare row counts for every table and file counts; write `MIGRATION_REPORT.md`. **Done for the first copy.**
5. Deploy new features, test payments in Razorpay test mode and a real WhatsApp code.
6. Cutover: live into maintenance mode, final copy, turn sending on, move DNS, smoke test.
7. Keep the old hosting untouched as rollback. After students write to the VPS, rolling back means copying the database back first.

## Load tests

Up to 1,000 students for 3 hours finished with no errors. Submit time under a simultaneous finish needs work. See `LOAD_TEST_REPORT.md`.
