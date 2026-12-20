"use client";

import { useState } from "react";
import { Sparkles } from "lucide-react";
import { OfferCards } from "@/components/promo/OfferCards";

export default function FreeMockTestsPage() {
  const [state, setState] = useState<{ live: boolean; count: number; beta: boolean; hasCourse: boolean } | null>(null);

  if (state && !state.live && !state.beta) {
    return (
      <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center">
        <h1 className="text-xl font-extrabold text-navy-900">Free &amp; ₹1 Mock Tests</h1>
        <p className="mt-2 text-sm text-slate-600">These mock tests are not open yet. Please check back soon.</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-brand-200 bg-gradient-to-r from-navy-900 to-brand-700 p-6 text-white">
        <div>
          <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-400 px-3 py-0.5 text-[11px] font-extrabold text-slate-950">
            <Sparkles className="size-3.5" /> {state?.beta ? "BETA PREVIEW" : "NEW"} • FREE &amp; ₹1 MOCK TESTS
          </span>
          <h1 className="mt-2 text-2xl font-extrabold tracking-tight">Practice Mock Tests &amp; Free Courses</h1>
          <p className="mt-1 text-sm text-slate-200">Attempt curated IMU-CET, DNS Sponsorship &amp; GP Rating mock tests starting at ₹0 and ₹1.</p>
        </div>
      </div>
      <OfferCards onLoaded={setState} />
      {state?.hasCourse && (
        <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center">
          <p className="text-base font-bold text-slate-800">These ₹1 mock tests are for new students.</p>
          <p className="mt-1 text-sm text-slate-600">You already have a course, so you will find it under My Courses.</p>
        </div>
      )}
      {state && state.live && state.count === 0 && !state.hasCourse && (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
          <p className="text-base font-bold text-slate-800">No Free or ₹1 Mock Tests published yet.</p>
        </div>
      )}
    </div>
  );
}
