import { request, tokenStore } from "./client";

export interface FreeCatalogTest {
  id: number;
  title: string;
  durationMinutes: number;
  questionsCount: number;
  maxAttempts?: number | null;
  startsAt?: string | null;
  endsAt?: string | null;
}

export interface FreeCatalogItem {
  id: number;
  title: string;
  slug: string;
  description?: string | null;
  catalogType: "mock_test" | "course";
  priceInr: number;
  compareAtPriceInr?: number | null;
  isFree: boolean;
  isFeaturedPromo: boolean;
  thumbnailUrl?: string | null;
  startsAt?: string | null;
  endsAt?: string | null;
  maxAttempts?: number | null;
  testsCount: number;
  questionsCount: number;
  durationMinutes: number;
  isEnrolled: boolean;
  firstTestId?: number | null;
  tests: FreeCatalogTest[];
}

export interface PromoStripConfig {
  enabled: boolean;
  slug: string;
  title: string;
  priceInr: number;
  badge: string;
  headline: string;
  ctaLabel: string;
}

export interface FreeCatalogResponse {
  live: boolean;
  beta: boolean;
  items: FreeCatalogItem[];
  promoStrip: PromoStripConfig | null;
}

export function isBetaQueryOrStorage(): boolean {
  if (typeof window === "undefined") return false;
  const params = new URLSearchParams(window.location.search);
  if (params.get("beta") === "1") {
    try {
      window.localStorage.setItem("mmn_beta_mode", "true");
    } catch {
      // ignore
    }
    return true;
  }
  try {
    return window.localStorage.getItem("mmn_beta_mode") === "true";
  } catch {
    return false;
  }
}

export async function list(beta?: boolean): Promise<FreeCatalogResponse> {
  const isBeta = beta ?? isBetaQueryOrStorage();
  return request<FreeCatalogResponse>(`/free-catalog${isBeta ? "?beta=1" : ""}`);
}

export async function sendCheckoutOtp(phone: string) {
  return request<{ phone: string; channel: string; beta: boolean; free_code?: string }>(
    "/free-catalog/checkout/otp-send",
    {
      method: "POST",
      body: JSON.stringify({ phone }),
    }
  );
}

export async function verifyCheckoutOtp(phone: string, code: string) {
  const res = await request<{
    verified: boolean;
    existing_student: boolean;
    needs_details: boolean;
    token?: string;
    checkout_token?: string;
    phone?: string;
    student?: {
      id: number;
      name: string | null;
      email: string | null;
      phone: string | null;
      existing_enrollments: number;
    };
  }>("/free-catalog/checkout/otp-verify", {
    method: "POST",
    body: JSON.stringify({ phone, code, device_name: typeof navigator !== "undefined" ? navigator.userAgent.slice(0, 60) : "Web" }),
  });

  if (res.token) {
    tokenStore.set(res.token);
  }
  return res;
}

export async function identifyOrRegister(payload: {
  checkout_token?: string;
  course_slug?: string;
  name: string;
  email: string;
}) {
  const res = await request<{
    token?: string | null;
    student: { id: number; name: string; email: string; phone: string };
  }>("/free-catalog/checkout/identify", {
    method: "POST",
    body: JSON.stringify({
      ...payload,
      device_name: typeof navigator !== "undefined" ? navigator.userAgent.slice(0, 60) : "Web",
    }),
  });

  if (res.token) {
    tokenStore.set(res.token);
  }
  return res;
}

export async function enrollFree(slug: string) {
  return request<{
    enrolled: boolean;
    already_enrolled: boolean;
    first_test_id?: number | null;
    redirect: string;
    message: string;
  }>(`/free-catalog/${encodeURIComponent(slug)}/enroll-free`, {
    method: "POST",
  });
}

export async function createRazorpayOrder(slug: string) {
  return request<{
    already_enrolled?: boolean;
    enrolled?: boolean;
    first_test_id?: number | null;
    redirect?: string;
    order_id?: string;
    amount?: number;
    final_price?: number;
    currency?: string;
    key?: string;
    mode?: string;
    course_title?: string;
    prefill?: { name: string; email: string; contact: string };
  }>(`/free-catalog/${encodeURIComponent(slug)}/razorpay/order`, {
    method: "POST",
  });
}

export async function verifyRazorpayOrder(
  slug: string,
  payload: {
    razorpay_order_id: string;
    razorpay_payment_id: string;
    razorpay_signature: string;
  }
) {
  return request<{
    enrolled: boolean;
    first_test_id?: number | null;
    redirect: string;
    message: string;
  }>(`/free-catalog/${encodeURIComponent(slug)}/razorpay/verify`, {
    method: "POST",
    body: JSON.stringify(payload),
  });
}
