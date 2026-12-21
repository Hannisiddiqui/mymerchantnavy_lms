"use client";

import { useEffect, useState } from "react";
import { BookOpen, Clock, Loader2 } from "lucide-react";
import * as api from "@/lib/api";
import type { StoreCourse } from "@/lib/api/store";
import { loadRazorpayScript } from "@/lib/razorpay";

const rupees = (n: number) => `₹${n.toLocaleString("en-IN")}`;
const validityText = (v: string) => `${v.replace("_", " ")} access`;

/**
 * Courses the student can buy, shown under My Courses. Same purchase flow as the mobile app's Buy tab: the Razorpay
 * window opens straight from the button, and the course is added to My Courses once the payment is confirmed.
 * Courses the student already has are left out; nothing shows when there is nothing to suggest.
 */
export function SuggestedCourses({ hasCourses, onBought }: { hasCourses: boolean; onBought?: () => void }) {
  const [courses, setCourses] = useState<StoreCourse[]>([]);
  const [busy, setBusy] = useState<number | null>(null);
  const [messages, setMessages] = useState<Record<number, string>>({});

  const load = () =>
    api.store
      .list()
      .then((all) => setCourses(all.filter((c) => !c.owned)))
      .catch(() => setCourses([]));

  useEffect(() => {
    load();
  }, []);

  async function buy(course: StoreCourse) {
    setMessages((m) => ({ ...m, [course.id]: "" }));
    setBusy(course.id);
    const fail = (text: string) => {
      setMessages((m) => ({ ...m, [course.id]: text }));
      setBusy(null);
    };
    const done = async () => {
      setBusy(null);
      await load();
      onBought?.();
    };
    try {
      const order = await api.store.order(course.id);
      if (order.free || !order.orderId || !order.keyId) {
        if (order.free) return void (await done());
        return fail("Online payment is not available right now.");
      }
      if (!(await loadRazorpayScript()) || !window.Razorpay) return fail("Could not load the payment window. Check your connection and try again.");

      const rzp = new window.Razorpay({
        key: order.keyId,
        amount: order.amount,
        currency: order.currency || "INR",
        name: "My Merchant Navy",
        description: order.description || course.title,
        order_id: order.orderId,
        theme: { color: "#0f2c59" },
        handler: async (paid: { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string }) => {
          try {
            await api.store.verify(paid);
            await done();
          } catch (e) {
            fail(e instanceof Error ? e.message : "We could not confirm your payment. If money was taken, the course will be added shortly.");
          }
        },
        modal: { ondismiss: () => fail("Payment was cancelled. You can try again whenever you are ready.") },
      });
      rzp.on("payment.failed", () => fail("Payment failed. Please try again."));
      rzp.open();
    } catch (e) {
      fail(e instanceof Error ? e.message : "Could not start the payment. Please try again.");
    }
  }

  if (courses.length === 0) return null;

  return (
    <section className="space-y-3">
      <div>
        <h2 className="text-xl font-extrabold tracking-tight text-navy-900">{hasCourses ? "More courses for you" : "Suggested courses to start with"}</h2>
        <p className="mt-0.5 text-sm text-slate-600">Pick a course to begin your preparation. It is added to My Courses as soon as the payment is done.</p>
      </div>
      <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        {courses.map((c) => (
          <div key={c.id} className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-brand-300 hover:shadow-md">
            <div>
              <div className="flex items-center justify-between gap-2">
                <span className="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-bold text-brand-700">
                  <BookOpen className="size-3" /> Course
                </span>
                <span className="rounded-lg bg-amber-50 px-2.5 py-0.5 text-sm font-extrabold text-amber-800">{rupees(c.price)}</span>
              </div>
              <h3 className="mt-3 text-lg font-extrabold text-navy-900">{c.title}</h3>
              {c.description && <p className="mt-1.5 line-clamp-3 text-xs leading-relaxed text-slate-600">{c.description}</p>}
              <p className="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-slate-600">
                <Clock className="size-3.5 text-brand-600" /> {validityText(c.validity)}
              </p>
            </div>
            <div className="mt-5 border-t border-slate-100 pt-4">
              {c.canBuyOnline ? (
                <button
                  type="button"
                  disabled={busy === c.id}
                  onClick={() => buy(c)}
                  className="flex w-full items-center justify-center gap-2 rounded-xl bg-navy-900 py-2.5 text-xs font-extrabold text-white transition hover:bg-brand-700 disabled:opacity-70"
                >
                  {busy === c.id ? <Loader2 className="size-4 animate-spin" /> : null}
                  Buy for {rupees(c.price)} →
                </button>
              ) : (
                <p className="text-center text-xs font-semibold text-slate-500">Online payment is not available right now. Please contact support.</p>
              )}
              {messages[c.id] ? <p className="mt-2 text-center text-xs font-semibold text-rose-600">{messages[c.id]}</p> : null}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}
