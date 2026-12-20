"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { Clock, FileQuestion, PlayCircle, Sparkles } from "lucide-react";
import * as api from "@/lib/api";
import type { FreeCatalogItem } from "@/lib/api/freeCatalog";
import { MockTestCheckoutModal } from "@/components/promo/MockTestCheckoutModal";

export default function FreeMockTestsPage() {
  const [items, setItems] = useState<FreeCatalogItem[]>([]);
  const [isBeta, setIsBeta] = useState(false);
  const [isLive, setIsLive] = useState(false);
  const [loading, setLoading] = useState(true);
  const [selectedItem, setSelectedItem] = useState<FreeCatalogItem | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const beta = api.freeCatalog.isBetaQueryOrStorage();
      const res = await api.freeCatalog.list(beta);
      setItems(res.items || []);
      setIsLive(res.live);
      setIsBeta(!res.live && beta);
    } catch {
      setItems([]);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  if (!loading && !isLive && !isBeta) {
    return (
      <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center">
        <h1 className="text-xl font-extrabold text-navy-900">Free &amp; ₹1 Mock Tests (Beta)</h1>
        <p className="mt-2 text-sm text-slate-600">
          This section is currently in Beta preview. Open with <code className="rounded bg-slate-100 px-1.5 py-0.5">?beta=1</code> or ask Admin to publish it live.
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-brand-200 bg-gradient-to-r from-navy-900 to-brand-700 p-6 text-white">
        <div>
          <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-400 px-3 py-0.5 text-[11px] font-extrabold text-slate-950">
            <Sparkles className="size-3.5" /> {isBeta ? "BETA PREVIEW" : "NEW"} • FREE &amp; ₹1 MOCK TESTS
          </span>
          <h1 className="mt-2 text-2xl font-extrabold tracking-tight">Practice Mock Tests &amp; Free Courses</h1>
          <p className="mt-1 text-sm text-slate-200">
            Attempt curated IMU-CET, DNS Sponsorship &amp; GP Rating mock tests starting at ₹0 and ₹1.
          </p>
        </div>
      </div>

      {loading ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {[1, 2, 3].map((n) => (
            <div key={n} className="h-56 animate-pulse rounded-2xl border border-slate-200 bg-white p-5" />
          ))}
        </div>
      ) : items.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
          <p className="text-base font-bold text-slate-800">No Free or ₹1 Mock Tests published yet.</p>
          <p className="mt-1 text-xs text-slate-500">
            Create &amp; publish one from Admin → Learning → Free Courses &amp; Mock Tests.
          </p>
        </div>
      ) : (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {items.map((item) => {
            const priceLabel = item.isFree ? "FREE" : `₹${item.priceInr.toLocaleString("en-IN")}`;
            return (
              <div
                key={item.id}
                className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-brand-300 hover:shadow-md"
              >
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <span className="rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-bold text-brand-700">
                      {item.catalogType === "course" ? "Free Course" : "Mock Test"}
                    </span>
                    <div className="flex items-baseline gap-1.5">
                      {item.compareAtPriceInr && item.compareAtPriceInr > item.priceInr ? (
                        <span className="text-xs font-semibold text-slate-400 line-through">
                          ₹{item.compareAtPriceInr.toLocaleString("en-IN")}
                        </span>
                      ) : null}
                      <span
                        className={`rounded-lg px-2.5 py-0.5 text-sm font-extrabold ${
                          item.isFree ? "bg-emerald-50 text-emerald-700" : "bg-amber-50 text-amber-800"
                        }`}
                      >
                        {priceLabel}
                      </span>
                    </div>
                  </div>

                  <h2 className="mt-3 text-lg font-extrabold text-navy-900">{item.title}</h2>
                  {item.description && (
                    <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-600">{item.description}</p>
                  )}

                  <div className="mt-4 flex flex-wrap gap-3 text-xs font-semibold text-slate-600">
                    <span className="inline-flex items-center gap-1">
                      <FileQuestion className="size-3.5 text-brand-600" /> {item.questionsCount} Questions
                    </span>
                    <span className="inline-flex items-center gap-1">
                      <Clock className="size-3.5 text-brand-600" /> {item.durationMinutes} Mins
                    </span>
                  </div>
                </div>

                <div className="mt-5 pt-4 border-t border-slate-100">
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
                      onClick={() => setSelectedItem(item)}
                      className="w-full rounded-xl bg-navy-900 py-2.5 text-xs font-extrabold text-white transition hover:bg-brand-700"
                    >
                      {item.isFree ? "Attempt Free Now →" : `Unlock for ${priceLabel} →`}
                    </button>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      <MockTestCheckoutModal
        item={selectedItem}
        open={Boolean(selectedItem)}
        onClose={() => setSelectedItem(null)}
        onEnrolled={load}
      />
    </div>
  );
}
