/**
 * Login with email + a one-time code that is emailed (default), or mobile number + SMS OTP when LOGIN_METHOD is "phone".
 * Backend: app/Http/Controllers/Api/V1/AuthController.php
 */
import { LOGIN_METHOD } from "../config";
import { USE_MOCK, mockDelay, request, tokenStore } from "./client";
import { readState, writeState } from "../mock/store";

export interface AuthConfig {
  login_method: "email" | "phone" | "both";
  registration_mode: "phone_otp" | "email_otp" | "both";
  require_phone: boolean;
  otp_verification_enabled?: boolean;
  wp_forms_otp_enabled?: boolean;
  wp_otp_channel?: string;
  beta_otp_enabled?: boolean;
  beta_otp_channel?: "whatsapp" | "phone" | "free_instant" | string;
  otp_provider?: string;
  whatsapp_otp_ready?: boolean;
  razorpay?: {
    enabled: boolean;
    inapp_enabled: boolean;
    wp_enabled: boolean;
    mode: "test" | "live";
    key_id: string;
    currency: string;
  };
  maintenance_mode?: boolean;
  maintenance_title?: string;
  maintenance_message?: string;
  otp_length: number;
  otp_resend_seconds: number;
  page_title?: string;
  page_subtitle?: string;
  footer_notice?: string;
  whatsapp_support?: string;
  alert_banner?: string;
  banner_badge?: string;
  banner_heading?: string;
  banner_description?: string;
  banner_image_url?: string;
  banner_features?: string[];
}

const isPhone = (val: string) => /^[6-9]\d{9}$/.test(val.replace(/\D/g, ""));

/** The body field the server expects: { email } or { phone }. Auto-detects identifier type. */
export const identity = (value: string) => {
  const clean = value.trim();
  if (isPhone(clean) || (!clean.includes("@") && /^\d+$/.test(clean))) {
    return { phone: clean.replace(/\D/g, "") };
  }
  return { email: clean.toLowerCase() };
};

export async function getAuthConfig(): Promise<AuthConfig> {
  const fallback: AuthConfig = {
    login_method: LOGIN_METHOD,
    registration_mode: "phone_otp",
    require_phone: true,
    otp_length: 6,
    otp_resend_seconds: 30,
  };

  if (USE_MOCK) {
    return fallback;
  }
  try {
    const res = await request<AuthConfig | { data: AuthConfig }>("/auth/config");
    if (!res) return fallback;
    if ("login_method" in res) return res as AuthConfig;
    if ("data" in res && res.data) return res.data as AuthConfig;
    return fallback;
  } catch {
    return fallback;
  }
}

export async function sendOtp(
  identifier: string,
  options?: { channel?: "email" | "phone" | "whatsapp"; betaOtp?: boolean }
): Promise<{ freeCode?: string }> {
  if (USE_MOCK) {
    await mockDelay(500);
    return {};
  }
  const res = await request<{ free_code?: string; data?: { free_code?: string } } | null>("/auth/otp/send", {
    method: "POST",
    body: JSON.stringify({
      ...identity(identifier),
      ...(options?.channel ? { channel: options.channel } : {}),
      ...(options?.betaOtp ? { beta_otp: true } : {}),
    }),
  });

  const freeCode = res?.free_code ?? res?.data?.free_code;
  if (typeof window !== "undefined") {
    if (freeCode) {
      window.sessionStorage.setItem("mmn_free_otp", freeCode);
    } else {
      window.sessionStorage.removeItem("mmn_free_otp");
    }
  }
  if (freeCode) {
    return { freeCode };
  }
  return {};
}

/** After the emailed code, a student with two-step verification must still enter the code of their authenticator app. */
export type LoginResult = { needsProfile: boolean; requiresTwoFactor?: false } | { requiresTwoFactor: true; challenge: string };

const CHALLENGE_KEY = "mmn.2fa";
export const twoFactorChallenge = {
  set: (challenge: string, redirect: string | null = null) => window.sessionStorage.setItem(CHALLENGE_KEY, JSON.stringify({ challenge, redirect })),
  get: (): { challenge: string; redirect: string | null } | null => {
    try {
      return JSON.parse(window.sessionStorage.getItem(CHALLENGE_KEY) ?? "null");
    } catch {
      return null;
    }
  },
  clear: () => window.sessionStorage.removeItem(CHALLENGE_KEY),
};

/** Returns whether the student still has to complete their profile (or that a two-step code is needed). */
export async function verifyOtp(identifier: string, code: string): Promise<LoginResult> {
  if (USE_MOCK) {
    await mockDelay(500);
    if (!/^\d{6}$/.test(code)) throw new Error("Enter the 6-digit code we sent you");
    const { student } = readState();
    const who = identity(identifier);
    const same = student && (who.phone ? student.phone === who.phone : student.email === who.email);
    if (!same) {
      writeState((s) => ({
        ...s,
        student: { id: 1, phone: "", email: "", emailVerified: true, name: "", nickname: "", targetExam: "", attemptYear: 0, ...who },
      }));
      return { needsProfile: true };
    }
    return { needsProfile: !student.name };
  }
  const data = await request<{ token?: string; needsProfile?: boolean; requiresTwoFactor?: boolean; challenge?: string }>("/auth/otp/verify", {
    method: "POST",
    body: JSON.stringify({ ...identity(identifier), code, device_name: typeof navigator !== "undefined" ? navigator.userAgent.slice(0, 80) : undefined }),
  });

  if (data?.requiresTwoFactor) {
    twoFactorChallenge.set(data.challenge ?? "");
    return { requiresTwoFactor: true, challenge: data.challenge ?? "" };
  }

  if (data?.token) {
    tokenStore.set(data.token);
  }
  return { needsProfile: Boolean(data?.needsProfile) };
}

export async function ssoLogin(token: string): Promise<{ needsProfile: boolean; redirect?: string; requiresTwoFactor?: boolean; challenge?: string }> {
  const data = await request<{ token?: string; needsProfile?: boolean; redirect?: string; requiresTwoFactor?: boolean; challenge?: string }>("/auth/sso", {
    method: "POST",
    body: JSON.stringify({ token, device_name: typeof navigator !== "undefined" ? navigator.userAgent.slice(0, 80) : undefined }),
  });
  if (data.requiresTwoFactor) {
    twoFactorChallenge.set(data.challenge ?? "", data.redirect ?? null);
    return { requiresTwoFactor: true, challenge: data.challenge ?? "", needsProfile: false };
  }
  if (data.token) {
    tokenStore.set(data.token);
  }
  return { needsProfile: Boolean(data.needsProfile), redirect: data.redirect };
}

export async function completeTwoFactor(challenge: string, code: string): Promise<{ needsProfile: boolean }> {
  const data = await request<{ token?: string; needsProfile?: boolean }>("/auth/two-factor/challenge", {
    method: "POST",
    body: JSON.stringify({ challenge, code, device_name: typeof navigator !== "undefined" ? navigator.userAgent.slice(0, 80) : undefined }),
  });
  if (data.token) {
    tokenStore.set(data.token);
  }
  twoFactorChallenge.clear();
  return { needsProfile: Boolean(data.needsProfile) };
}

export async function submitMaintenanceLead(payload: {
  name: string;
  phone: string;
  email: string;
  course?: string;
  notes?: string;
}): Promise<{ captured: boolean; odoo_synced: boolean }> {
  if (USE_MOCK) {
    await mockDelay(300);
    return { captured: true, odoo_synced: true };
  }
  const res = await request<{ captured: boolean; odoo_synced: boolean }>("/leads/maintenance-capture", {
    method: "POST",
    body: JSON.stringify(payload),
  });
  return res ?? { captured: true, odoo_synced: false };
}

export async function logout(): Promise<void> {
  if (USE_MOCK) {
    tokenStore.clear();
    return;
  }
  try {
    await request("/auth/logout", { method: "POST" });
  } finally {
    tokenStore.clear();
  }
}
