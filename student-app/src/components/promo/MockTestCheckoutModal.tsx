"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { CheckCircle2, Loader2, Lock, Phone, ShieldCheck, Sparkles, X } from "lucide-react";
import * as api from "@/lib/api";
import type { FreeCatalogItem } from "@/lib/api/freeCatalog";

declare global {
  interface Window {
    Razorpay?: new (options: Record<string, unknown>) => {
      open: () => void;
      on: (event: string, handler: (res: unknown) => void) => void;
    };
  }
}

function loadRazorpayScript(): Promise<boolean> {
  if (typeof window === "undefined") return Promise.resolve(false);
  if (window.Razorpay) return Promise.resolve(true);

  return new Promise((resolve) => {
    const script = document.createElement("script");
    script.src = "https://checkout.razorpay.com/v1/checkout.js";
    script.async = true;
    script.onload = () => resolve(true);
    script.onerror = () => resolve(false);
    document.body.appendChild(script);
  });
}

type Step = "phone" | "otp" | "details" | "pay" | "success";

export function MockTestCheckoutModal({
  item,
  open,
  onClose,
  onEnrolled,
}: {
  item: FreeCatalogItem | null;
  open: boolean;
  onClose: () => void;
  onEnrolled?: () => void;
}) {
  const router = useRouter();
  const [step, setStep] = useState<Step>("phone");
  const [phone, setPhone] = useState("");
  const [otpCode, setOtpCode] = useState("");
  const [betaOtpHint, setBetaOtpHint] = useState<string | null>(null);
  const [checkoutToken, setCheckoutToken] = useState<string | undefined>(undefined);
  const [existingStudent, setExistingStudent] = useState(false);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [successRedirect, setSuccessRedirect] = useState<string>("/free-mock-tests");

  useEffect(() => {
    if (open) {
      setStep("phone");
      setOtpCode("");
      setBetaOtpHint(null);
      setCheckoutToken(undefined);
      setExistingStudent(false);
      setError("");
    }
  }, [open, item?.slug]);

  if (!open || !item) return null;

  const isFree = item.priceInr <= 0;
  const priceText = isFree ? "FREE" : `₹${item.priceInr.toLocaleString("en-IN")}`;

  async function handleSendOtp(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    const cleaned = phone.replace(/\D/g, "").slice(-10);
    if (!/^[6-9]\d{9}$/.test(cleaned)) {
      setError("Please enter a valid 10-digit Indian mobile number.");
      return;
    }
    setPhone(cleaned);
    setLoading(true);
    try {
      const res = await api.freeCatalog.sendCheckoutOtp(cleaned);
      setBetaOtpHint(res.free_code || null);
      setStep("otp");
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not send OTP. Please try again.");
    } finally {
      setLoading(false);
    }
  }

  async function handleVerifyOtp(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    if (otpCode.trim().length < 4) {
      setError("Enter the OTP code sent to your mobile.");
      return;
    }
    setLoading(true);
    try {
      const res = await api.freeCatalog.verifyCheckoutOtp(phone, otpCode.trim());
      setExistingStudent(res.existing_student);
      if (res.student) {
        setName(res.student.name || "");
        setEmail(res.student.email || "");
      }
      if (res.checkout_token) {
        setCheckoutToken(res.checkout_token);
      }

      if (res.existing_student && !res.needs_details) {
        setStep("pay");
        await proceedToUnlockOrPay();
      } else {
        setStep("details");
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : "Invalid OTP. Please check and retry.");
    } finally {
      setLoading(false);
    }
  }

  async function handleSaveDetails(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    if (name.trim().length < 2 || !email.includes("@")) {
      setError("Please enter your full name and a valid email address.");
      return;
    }
    setLoading(true);
    try {
      await api.freeCatalog.identifyOrRegister({
        checkout_token: checkoutToken,
        course_slug: item!.slug,
        name: name.trim(),
        email: email.trim().toLowerCase(),
      });
      setStep("pay");
      await proceedToUnlockOrPay();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not save your details.");
      setLoading(false);
    }
  }

  async function proceedToUnlockOrPay() {
    if (!item) return;
    setError("");
    setLoading(true);
    try {
      if (isFree) {
        const res = await api.freeCatalog.enrollFree(item.slug);
        setSuccessRedirect(res.redirect || "/free-mock-tests");
        setStep("success");
        onEnrolled?.();
        return;
      }

      const order = await api.freeCatalog.createRazorpayOrder(item.slug);
      if (order.already_enrolled || order.enrolled) {
        setSuccessRedirect(order.redirect || "/free-mock-tests");
        setStep("success");
        onEnrolled?.();
        return;
      }

      const loaded = await loadRazorpayScript();
      if (!loaded || !window.Razorpay) {
        throw new Error("Could not load Razorpay checkout. Please check your internet connection and retry.");
      }

      const rzp = new window.Razorpay({
        key: order.key,
        amount: order.amount,
        currency: order.currency || "INR",
        name: "My Merchant Navy",
        description: order.course_title || item.title,
        order_id: order.order_id,
        prefill: order.prefill || { name, email, contact: phone },
        theme: { color: "#0f2c59" },
        handler: async (paymentRes: {
          razorpay_order_id: string;
          razorpay_payment_id: string;
          razorpay_signature: string;
        }) => {
          try {
            setLoading(true);
            const verifyRes = await api.freeCatalog.verifyRazorpayOrder(item.slug, paymentRes);
            setSuccessRedirect(verifyRes.redirect || "/free-mock-tests");
            setStep("success");
            onEnrolled?.();
          } catch (vErr) {
            setError(vErr instanceof Error ? vErr.message : "Payment verification failed.");
          } finally {
            setLoading(false);
          }
        },
        modal: {
          ondismiss: () => {
            setLoading(false);
            setError("Payment was cancelled. You can retry safely whenever ready.");
          },
        },
      });

      rzp.on("payment.failed", () => {
        setLoading(false);
        setError("Payment failed. No access was lost — please click Retry Payment.");
      });

      setLoading(false);
      rzp.open();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Checkout could not be started.");
      setLoading(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
      <div className="relative w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div className="bg-gradient-to-r from-navy-900 to-brand-700 px-5 py-4 text-white">
          <div className="flex items-start justify-between gap-3">
            <div>
              <span className="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold tracking-wide">
                <Sparkles className="size-3" /> {priceText} MOCK PASS
              </span>
              <h3 className="mt-1.5 text-lg font-extrabold leading-snug">{item.title}</h3>
            </div>
            <button
              type="button"
              onClick={onClose}
              className="rounded-lg p-1 text-white/80 hover:bg-white/10 hover:text-white"
              aria-label="Close checkout"
            >
              <X className="size-5" />
            </button>
          </div>
        </div>

        <div className="p-5">
          {step === "phone" && (
            <form onSubmit={handleSendOtp} className="space-y-4">
              <div>
                <p className="text-sm font-bold text-slate-900">Step 1: Verify Your Mobile Number</p>
                <p className="mt-0.5 text-xs text-slate-500">
                  Existing students keep all purchased courses automatically.
                </p>
              </div>
              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-700">WhatsApp / Mobile Number</label>
                <div className="flex items-center rounded-xl border border-slate-300 bg-white px-3 focus-within:border-brand-600 focus-within:ring-2 focus-within:ring-brand-500/20">
                  <Phone className="mr-2 size-4 text-slate-400" />
                  <span className="mr-1.5 text-sm font-semibold text-slate-500">+91</span>
                  <input
                    type="tel"
                    inputMode="numeric"
                    maxLength={10}
                    value={phone}
                    onChange={(e) => setPhone(e.target.value.replace(/\D/g, ""))}
                    placeholder="Enter 10-digit number"
                    className="w-full py-2.5 text-sm font-medium outline-none"
                    required
                    autoFocus
                  />
                </div>
              </div>
              {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{error}</p>}
              <button
                type="submit"
                disabled={loading}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 py-3 text-sm font-bold text-white transition hover:bg-brand-700 disabled:opacity-60"
              >
                {loading ? <Loader2 className="size-4 animate-spin" /> : null}
                Send OTP &amp; Continue →
              </button>
            </form>
          )}

          {step === "otp" && (
            <form onSubmit={handleVerifyOtp} className="space-y-4">
              <div>
                <p className="text-sm font-bold text-slate-900">Step 2: Enter Verification OTP</p>
                <p className="mt-0.5 text-xs text-slate-500">Sent to +91 {phone}</p>
              </div>
              {betaOtpHint && (
                <div className="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                  Beta Mode OTP (MSG91 WhatsApp pending keys): <span className="font-mono text-sm font-extrabold">{betaOtpHint}</span>
                </div>
              )}
              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-700">6-Digit OTP</label>
                <input
                  type="text"
                  inputMode="numeric"
                  maxLength={6}
                  value={otpCode}
                  onChange={(e) => setOtpCode(e.target.value.replace(/\D/g, ""))}
                  placeholder="Enter OTP"
                  className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-center font-mono text-lg font-bold tracking-[0.35em] outline-none focus:border-brand-600"
                  required
                  autoFocus
                />
              </div>
              {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{error}</p>}
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => setStep("phone")}
                  className="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50"
                >
                  Change Number
                </button>
                <button
                  type="submit"
                  disabled={loading}
                  className="flex flex-1 items-center justify-center gap-2 rounded-xl bg-brand-600 py-2.5 text-sm font-bold text-white hover:bg-brand-700 disabled:opacity-60"
                >
                  {loading ? <Loader2 className="size-4 animate-spin" /> : null}
                  Verify OTP
                </button>
              </div>
            </form>
          )}

          {step === "details" && (
            <form onSubmit={handleSaveDetails} className="space-y-3.5">
              <div>
                <p className="text-sm font-bold text-slate-900">
                  {existingStudent ? "Confirm Your Profile Details" : "Step 3: Quick Student Details"}
                </p>
                <p className="mt-0.5 text-xs text-slate-500">
                  Required to unlock your mock test &amp; save performance results.
                </p>
              </div>
              <div>
                <label className="mb-1 block text-xs font-bold text-slate-700">Full Name *</label>
                <input
                  type="text"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="e.g. Aarav Sharma"
                  className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-600"
                  required
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-bold text-slate-700">Email Address *</label>
                <input
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="you@example.com"
                  className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-600"
                  required
                />
              </div>
              {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{error}</p>}
              <button
                type="submit"
                disabled={loading}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 py-3 text-sm font-bold text-white hover:bg-brand-700 disabled:opacity-60"
              >
                {loading ? <Loader2 className="size-4 animate-spin" /> : null}
                {isFree ? "Unlock Free Mock Test →" : `Continue to Pay ${priceText} →`}
              </button>
            </form>
          )}

          {step === "pay" && (
            <div className="space-y-4 text-center">
              <div className="mx-auto flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-700">
                <ShieldCheck className="size-6" />
              </div>
              <div>
                <p className="text-sm font-bold text-slate-900">
                  {existingStudent ? `Welcome back${name ? `, ${name}` : ""}!` : "Ready to Unlock"}
                </p>
                <p className="mt-1 text-xs text-slate-500">
                  {isFree
                    ? "Your mobile is verified. Unlocking instant access..."
                    : `Complete your ${priceText} Razorpay payment to unlock instant access.`}
                </p>
              </div>
              {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{error}</p>}
              <button
                type="button"
                disabled={loading}
                onClick={proceedToUnlockOrPay}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60"
              >
                {loading ? <Loader2 className="size-4 animate-spin" /> : null}
                {isFree ? "Unlock Now" : `Pay ${priceText} via Razorpay`}
              </button>
            </div>
          )}

          {step === "success" && (
            <div className="space-y-4 py-2 text-center">
              <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                <CheckCircle2 className="size-8" />
              </div>
              <div>
                <h4 className="text-lg font-extrabold text-slate-900">Mock Test Unlocked!</h4>
                <p className="mt-1 text-xs text-slate-600">
                  Your access to <strong>{item.title}</strong> is active immediately.
                </p>
              </div>
              <button
                type="button"
                onClick={() => {
                  onClose();
                  router.push(successRedirect);
                }}
                className="w-full rounded-xl bg-navy-900 py-3 text-sm font-bold text-white hover:bg-navy-800"
              >
                Start Mock Test →
              </button>
            </div>
          )}

          <div className="mt-4 flex items-center justify-center gap-1.5 text-[11px] text-slate-400">
            <Lock className="size-3" /> 100% Secure OTP &amp; Razorpay Checkout
          </div>
        </div>
      </div>
    </div>
  );
}
