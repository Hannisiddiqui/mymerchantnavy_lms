"use client";

import { useEffect, useState } from "react";
import { Sparkles, X } from "lucide-react";
import * as api from "@/lib/api";
import type { FreeCatalogItem, PromoStripConfig } from "@/lib/api/freeCatalog";
import { MockTestCheckoutModal } from "./MockTestCheckoutModal";

export function PromoStrip() {
  const [strip, setStrip] = useState<PromoStripConfig | null>(null);
  const [featuredItem, setFeaturedItem] = useState<FreeCatalogItem | null>(null);
  const [dismissed, setDismissed] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);

  useEffect(() => {
    let active = true;
    const isBeta = api.freeCatalog.isBetaQueryOrStorage();

    api.freeCatalog
      .list(isBeta)
      .then((res) => {
        if (!active) return;
        if (!res.live && !isBeta) return;
        if (res.promoStrip && res.items.length > 0) {
          setStrip(res.promoStrip);
          const match = res.items.find((i) => i.slug === res.promoStrip?.slug) || res.items[0];
          setFeaturedItem(match || null);
        }
      })
      .catch(() => {
        // Silent fail: never disrupt main LMS if promo catalog is unavailable
      });

    return () => {
      active = false;
    };
  }, []);

  if (dismissed || !strip || !featuredItem) return null;

  return (
    <>
      <div className="relative mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-navy-900 via-brand-700 to-indigo-700 px-4 py-3 text-white shadow-md">
        <div className="flex flex-wrap items-center gap-2.5 pr-6">
          <span className="inline-flex items-center gap-1 rounded-full bg-amber-400 px-2.5 py-0.5 text-[11px] font-extrabold text-slate-950">
            <Sparkles className="size-3" /> {strip.badge}
          </span>
          <p className="text-sm font-bold tracking-tight">{strip.headline}</p>
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setModalOpen(true)}
            className="rounded-xl bg-white px-4 py-1.5 text-xs font-extrabold text-navy-900 shadow-xs transition hover:bg-amber-50"
          >
            {strip.ctaLabel} →
          </button>
          <button
            type="button"
            onClick={() => setDismissed(true)}
            className="rounded-lg p-1 text-white/75 hover:bg-white/10 hover:text-white"
            aria-label="Dismiss offer"
          >
            <X className="size-4" />
          </button>
        </div>
      </div>

      <MockTestCheckoutModal
        item={featuredItem}
        open={modalOpen}
        onClose={() => setModalOpen(false)}
      />
    </>
  );
}
