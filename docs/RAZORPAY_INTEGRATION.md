# Razorpay Integration Guide

## Architecture
- **Dynamic DB Pricing**: Selling price is read from `courses.price_inr` (for Free & ₹1 Mock Tests) or `batches.price` (for Batches). Never hardcoded on the frontend.
- **Server-Side Order Creation**: `FreeCatalogController::createRazorpayOrder` and `BatchController::createRazorpayOrder` compute `amount_paise = round(price_inr * 100)` and create a Razorpay order via `RazorpayClient::createOrder()`.
- **Server-Side Signature Verification**: `FreeCatalogController::verifyRazorpayOrder` verifies `razorpay_order_id`, `razorpay_payment_id`, and `razorpay_signature` via `RazorpayClient::verifyPaymentSignature()` (HMAC-SHA256) before calling `EnrollmentService::assign()`.
- **Idempotency & Existing Student Safety**:
  - Phone OTP verification resolves existing `User` records by normalized 10-digit phone or email without creating duplicate student accounts or overwriting existing course enrollments.
  - `EnrollmentService::assign()` is idempotent per `order_id`.

## Endpoints
- `POST /api/v1/free-catalog/{slug}/enroll-free` (for `price_inr <= 0`)
- `POST /api/v1/free-catalog/{slug}/razorpay/order`
- `POST /api/v1/free-catalog/{slug}/razorpay/verify`
- `POST /api/v1/batches/{slug}/razorpay/order`
- `POST /api/v1/batches/{slug}/razorpay/verify`
