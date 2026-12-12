"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { ArrowRight, Mail, MessageCircle, Smartphone } from "lucide-react";
import * as api from "@/lib/api";
import { LOGIN_METHOD } from "@/lib/config";
import { loginIdentity } from "@/lib/login-session";
import { checkDisposableEmail } from "@/lib/disposable-email";
import { Button } from "@/components/ui/Button";

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE = /^[6-9]\d{9}$/;

/**
 * Student Login Page.
 * Dynamically adapts to Admin Settings: Email OTP, Mobile Number OTP, or Hybrid,
 * plus custom titles, subtitles, alert banners, and WhatsApp support button.
 */
export default function LoginPage() {
  const router = useRouter();
  const [config, setConfig] = useState<api.auth.AuthConfig | null>(null);
  const [mode, setMode] = useState<"email" | "phone">(LOGIN_METHOD === "phone" ? "phone" : "email");
  const [hasBothOption, setHasBothOption] = useState(false);
  const [value, setValue] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    api.auth
      .getAuthConfig()
      .then((cfg) => {
        if (!cfg) return;
        setConfig(cfg);
        if (cfg.login_method === "phone") {
          setMode("phone");
          setHasBothOption(false);
        } else if (cfg.login_method === "email") {
          setMode("email");
          setHasBothOption(Boolean(cfg.beta_otp_enabled));
        } else if (cfg.login_method === "both") {
          setMode(cfg.wp_otp_channel === "email" ? "email" : "phone");
          setHasBothOption(true);
        }
      })
      .catch(() => {});
  }, []);

  const byEmail = mode === "email";
  const valid = byEmail ? EMAIL.test(value.trim()) : PHONE.test(value);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!valid) {
      return setError(byEmail ? "Enter a valid email address" : "Enter a valid 10-digit mobile number");
    }

    if (byEmail) {
      const emailCheck = checkDisposableEmail(value.trim());
      if (emailCheck.blocked) {
        return setError(emailCheck.reason || "Temporary or disposable emails are not permitted.");
      }
    }

    const isBetaPhoneMode = !byEmail && config?.login_method === "email" && Boolean(config?.beta_otp_enabled);
    setLoading(true);
    try {
      const identifier = byEmail ? value.trim().toLowerCase() : value;
      await api.auth.sendOtp(
        identifier,
        isBetaPhoneMode
          ? {
              channel: config?.beta_otp_channel === "phone" ? "phone" : "whatsapp",
              betaOtp: true,
            }
          : undefined
      );
      loginIdentity.set(identifier);
      router.push("/login/verify");
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not send the code");
      setLoading(false);
    }
  }

  const title = config?.page_title || "Welcome aboard";
  const subtitle =
    config?.page_subtitle ||
    (byEmail
      ? "Log in with your email address. We'll send you a one-time password."
      : "Log in with your mobile number. We'll send you a one-time password.");
  const footerNotice =
    config?.footer_notice ||
    (byEmail
      ? "Use the email address you registered with. Your courses appear here once assigned to your account."
      : "Use the same mobile number you registered with or used while purchasing. Your courses appear here once assigned.");

  return (
    <div>
      {config?.alert_banner && (
        <div className="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs font-medium text-amber-800 shadow-sm">
          📢 {config.alert_banner}
        </div>
      )}

      <div className="mb-6 flex items-center justify-between">
        <div className="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-600">
          {byEmail ? <Mail className="size-6" /> : <Smartphone className="size-6" />}
        </div>

        {hasBothOption && (
          <div className="flex rounded-xl bg-slate-100 p-1 text-xs font-semibold text-slate-600">
            <button
              type="button"
              onClick={() => {
                setMode("phone");
                setValue("");
                setError("");
              }}
              className={`flex items-center gap-1 rounded-lg px-3 py-1.5 transition ${
                !byEmail ? "bg-white text-navy-900 shadow-sm" : "hover:text-navy-900"
              }`}
            >
              <Smartphone className="size-3.5" />
              {config?.login_method === "email" ? "WhatsApp / Mobile" : "Mobile"}
              {config?.login_method === "email" && config?.beta_otp_enabled && (
                <span className="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-700">
                  Beta
                </span>
              )}
            </button>
            <button
              type="button"
              onClick={() => {
                setMode("email");
                setValue("");
                setError("");
              }}
              className={`flex items-center gap-1 rounded-lg px-3 py-1.5 transition ${
                byEmail ? "bg-white text-navy-900 shadow-sm" : "hover:text-navy-900"
              }`}
            >
              <Mail className="size-3.5" /> Email
            </button>
          </div>
        )}
      </div>

      <h2 className="text-2xl text-navy-900 sm:text-3xl">{title}</h2>
      <p className="mt-2 text-slate-500">{subtitle}</p>

      <form onSubmit={submit} className="mt-8 space-y-5">
        <label className="block">
          <span className="mb-1.5 block text-sm font-semibold text-navy-900">
            {byEmail ? "Email address" : "Mobile number"}
          </span>
          <div className="flex h-12 overflow-hidden rounded-lg border border-line focus-within:border-brand-500 focus-within:ring-4 focus-within:ring-brand-100">
            {!byEmail && (
              <span className="grid place-items-center border-r border-line bg-slate-50 px-3.5 text-sm font-semibold text-slate-600">
                +91
              </span>
            )}
            <input
              autoFocus
              type={byEmail ? "email" : "text"}
              inputMode={byEmail ? "email" : "numeric"}
              autoComplete={byEmail ? "email" : "tel-national"}
              autoCapitalize="none"
              spellCheck={false}
              placeholder={byEmail ? "you@example.com" : "98765 43210"}
              maxLength={byEmail ? 190 : 10}
              value={value}
              onChange={(e) => {
                setValue(byEmail ? e.target.value : e.target.value.replace(/\D/g, ""));
                setError("");
              }}
              className="min-w-0 flex-1 px-3.5 text-base text-navy-900 outline-none placeholder:text-slate-400"
            />
          </div>
          {error && <span className="mt-1.5 block text-xs font-medium text-red-600">{error}</span>}
          {!byEmail && config?.login_method === "email" && config?.beta_otp_enabled && (
            <span className="mt-1.5 block text-xs font-medium text-emerald-700">
              ⚡ Beta Mobile / WhatsApp OTP login &amp; registration is active for testing.
            </span>
          )}
        </label>

        <Button type="submit" size="lg" className="w-full" loading={loading} disabled={!valid}>
          Send OTP <ArrowRight className="size-4" />
        </Button>
      </form>

      {config?.whatsapp_support && (
        <div className="mt-6 text-center">
          <a
            href={`https://wa.me/${config.whatsapp_support.replace(/\D/g, "")}?text=${encodeURIComponent("Hello My Merchant Navy, I need help logging into my student account.")}`}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600 hover:text-emerald-700 hover:underline"
          >
            <MessageCircle className="size-3.5" />
            Need help logging in? Chat with Support on WhatsApp
          </a>
        </div>
      )}

      <p className="mt-6 text-xs leading-relaxed text-slate-500">{footerNotice}</p>
    </div>
  );
}
