# Environment Variables Reference

Never commit real secrets, API keys, or passwords to GitHub or documentation.

## Laravel Backend (`backend/.env`)

| Variable | Purpose |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | Application environment and public API base URL (`https://api.mymerchantnavy.com`) |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MariaDB / MySQL connection |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | Redis cache, queue, and session backend |
| `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` | Configured for Redis in high-concurrency VPS setup |
| `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` | Razorpay server-side order & signature verification (also configurable via Admin Settings) |
| `MSG91_AUTH_KEY`, `MSG91_INTEGRATED_NUMBER`, `MSG91_TEMPLATE_NAME` | MSG91 WhatsApp OTP delivery credentials (configured in Admin OTP Settings / env) |
| `ODOO_URL`, `ODOO_DB`, `ODOO_USERNAME`, `ODOO_API_KEY` | Odoo CRM XML-RPC/JSON-RPC lead synchronization |
| `SANCTUM_STATEFUL_DOMAINS`, `FRONTEND_URL` | CORS and student portal domain (`https://lms.mymerchantnavy.com`) |

## Student Portal (`student-app/.env.local`)

| Variable | Purpose |
|---|---|
| `NEXT_PUBLIC_API_URL` | Base URL for Laravel API (`https://api.mymerchantnavy.com/api/v1`) |
| `NEXT_PUBLIC_ENABLE_DOUBTS_BETA` | Optional build-time default for Beta Doubts |
