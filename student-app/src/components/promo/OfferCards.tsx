"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Clock, FileQuestion, Loader2, PlayCircle } from "lucide-react";
import * as api from "@/lib/api";
import { tokenStore } from "@/lib/api/client";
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

const rupees = (n: number) => `₹${n.toLocaleString("en-IN")}`;

/** Where a student lands after the offer is unlocked: straight into the test when there is one. */
const startPath = (r: { first_test_id?: number | null; redirect?: string }) =>
  r.first_test_id ? `/tests/${r.first_test_id}` : r.redirect || "/my-courses";

/**
 * The Rs 1 / free mock test offers as cards. Same flow as the mobile app: a signed-in student presses the button and the
 * Razorpay window opens straight away (no form); someone who is not signed in goes to login first and finds the offers
 * again on My Courses. Renders nothing while the LMS has the offers switched off.
 */
export function OfferCards({ title, onLoaded }: { title?: string; onLoaded?: (state: { live: boolean; count: number; beta: boolean; hasCourse: boolean }) => void }) {
  const router = useRouter();
  const [items, setItems] = useState<FreeCatalogItem[]>([]);
  const [live, setLive] = useState(false);
  const [loading, setLoading] = useState(true);
  const [hasCourse, setHasCourse] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [messages, setMessages] = useState<Record<string, string>>({});

  const load = useCallback(async () => {
    try {
      const beta = api.freeCatalog.isBetaQueryOrStorage();
      const res = await api.freeCatalog.list(beta);
      let owns = false;
      // The offers are only for students who have not bought anything yet: a student who already has any course
      // (including one of these offers) finds it under My Courses and is not shown the offers again.
      if (tokenStore.get()) {
        try {
          const mine = await api.courses.getMyCourses();
          owns = mine.length > 0;
          setHasCourse(owns);
        } catch {
          // not signed in any more, or the call failed: treat as a new visitor
        }
      }
      setItems(res.items || []);
      setLive(res.live || beta);
      onLoaded?.({ live: res.live, count: (res.items || []).length, beta: !res.live && beta, hasCourse: owns });
    } catch {
      setItems([]);
    } finally {
      setLoading(false);
    }
  }, [onLoaded]);

  useEffect(() => {
    load();
  }, [load]);

  async function unlock(item: FreeCatalogItem) {
    setMessages((m) => ({ ...m, [item.slug]: "" }));
    if (!tokenStore.get()) {
      try {
        window.localStorage.setItem("mmn.pendingOffer", item.slug);
      } catch {
        // ignore
      }
      router.push("/login");
      return;
    }
    setBusy(item.slug);
    const fail = (text: string) => {
      setMessages((m) => ({ ...m, [item.slug]: text }));
      setBusy(null);
    };
    try {
      if (item.priceInr <= 0) {
        const res = await api.freeCatalog.enrollFree(item.slug);
        router.push(startPath(res));
        return;
      }
      const order = await api.freeCatalog.createRazorpayOrder(item.slug);
      if (order.already_enrolled || order.enrolled) {
        router.push(startPath(order));
        return;
      }
      if (!order.order_id || !order.key || !order.amount) return fail("Online payment is not available right now.");
      if (!(await loadRazorpayScript()) || !window.Razorpay) return fail("Could not load the payment window. Check your connection and try again.");

      const rzp = new window.Razorpay({
        key: order.key,
        amount: order.amount,
        currency: order.currency || "INR",
        name: "My Merchant Navy",
        description: order.course_title || item.title,
        order_id: order.order_id,
        prefill: order.prefill,
        theme: { color: "#0f2c59" },
        handler: async (paid: { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string }) => {
          try {
            const done = await api.freeCatalog.verifyRazorpayOrder(item.slug, paid);
            router.push(startPath(done));
          } catch (e) {
            fail(e instanceof Error ? e.message : "We could not confirm your payment. If money was taken, it will be unlocked shortly.");
          }
        },
        modal: { ondismiss: () => fail("Payment was cancelled. You can try again whenever you are ready.") },
      });
      rzp.on("payment.failed", () => fail("Payment failed. Nothing was charged to unlock the test. Please try again."));
      rzp.open();
    } catch (e) {
      fail(e instanceof Error ? e.message : "Could not start the payment. Please try again.");
    }
  }

  if (loading) return <div className="h-48 animate-pulse rounded-2xl border border-slate-200 bg-white" />;
  if (!live || items.length === 0 || hasCourse) return null;

  return (
    <section className="space-y-3">
      {title && <h2 className="text-base font-extrabold text-navy-900">{title}</h2>}
      <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        {items.map((item) => {
          const priceLabel = item.isFree ? "FREE" : rupees(item.priceInr);
          return (
            <div key={item.id} className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-brand-300 hover:shadow-md">
              <div>
                <div className="flex items-center justify-between gap-2">
                  <span className="rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-bold text-brand-700">Mock Test</span>
                  <div className="flex items-baseline gap-1.5">
                    {item.compareAtPriceInr && item.compareAtPriceInr > item.priceInr ? (
                      <span className="text-xs font-semibold text-slate-400 line-through">{rupees(item.compareAtPriceInr)}</span>
                    ) : null}
                    <span className={`rounded-lg px-2.5 py-0.5 text-sm font-extrabold ${item.isFree ? "bg-emerald-50 text-emerald-700" : "bg-amber-50 text-amber-800"}`}>{priceLabel}</span>
                  </div>
                </div>
                <h3 className="mt-3 text-lg font-extrabold text-navy-900">{item.title}</h3>
                {item.description && <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-600">{item.description}</p>}
                <div className="mt-4 flex flex-wrap gap-3 text-xs font-semibold text-slate-600">
                  <span className="inline-flex items-center gap-1">
                    <FileQuestion className="size-3.5 text-brand-600" /> {item.questionsCount} Questions
                  </span>
                  <span className="inline-flex items-center gap-1">
                    <Clock className="size-3.5 text-brand-600" /> {item.durationMinutes} Mins
                  </span>
                </div>
              </div>
              <div className="mt-5 border-t border-slate-100 pt-4">
                {item.isEnrolled ? (
                  <Link
                    href={item.firstTestId ? `/tests/${item.firstTestId}` : "/mock-tests"}
                    className="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-xs font-extrabold text-white transition hover:bg-emerald-700"
                  >
                    <PlayCircle className="size-4" /> Start Mock Test →
                  </Link>
                ) : (
                  <button
                    type="button"
                    disabled={busy === item.slug}
                    onClick={() => unlock(item)}
                    className="flex w-full items-center justify-center gap-2 rounded-xl bg-navy-900 py-2.5 text-xs font-extrabold text-white transition hover:bg-brand-700 disabled:opacity-70"
                  >
                    {busy === item.slug ? <Loader2 className="size-4 animate-spin" /> : null}
                    {item.isFree ? "Attempt Free Now →" : `Unlock for ${priceLabel} →`}
                  </button>
                )}
                {messages[item.slug] ? <p className="mt-2 text-center text-xs font-semibold text-rose-600">{messages[item.slug]}</p> : null}
              </div>
            </div>
          );
        })}
      </div>
    </section>
  );
}
