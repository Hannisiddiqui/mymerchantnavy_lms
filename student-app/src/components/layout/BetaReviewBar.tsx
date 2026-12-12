"use client";

import { useEffect, useState } from "react";
import { CheckCircle2, ExternalLink, Sparkles, X, Loader2, ArrowRight } from "lucide-react";
import * as api from "@/lib/api";

export function BetaReviewBar() {
  const [isActive, setIsActive] = useState(false);
  const [isLive, setIsLive] = useState(false);
  const [loading, setLoading] = useState(false);
  const [statusMessage, setStatusMessage] = useState<string | null>(null);

  useEffect(() => {
    if (typeof window === "undefined") return;

    const params = new URLSearchParams(window.location.search);
    const hasBetaParam = params.get("beta") === "1" || params.get("beta") === "true";
    const hasBetaStorage = window.localStorage.getItem("mmn_beta_mode") === "true";

    if (hasBetaParam) {
      try {
        window.localStorage.setItem("mmn_beta_mode", "true");
      } catch {}
      setIsActive(true);
    } else if (hasBetaStorage) {
      setIsActive(true);
    }

    // Check status from API
    api.doubts.getBetaStatus().then((res) => {
      if (res?.doubts) {
        setIsLive(res.doubts.is_live);
      }
    }).catch(() => {
      // fallback to cached visibility
      const vis = api.pageVisibility.getCached();
      setIsLive(vis?.doubts === true);
    });
  }, []);

  if (!isActive) return null;

  async function handleApproveLive() {
    setLoading(true);
    try {
      const res = await api.doubts.approveDoubtsLive();
      setIsLive(true);
      setStatusMessage("🚀 Success! Doubts is now LIVE on your Admin Dashboard and visible to all students.");
      // Refresh page visibility cache
      await api.pageVisibility.get();
      setTimeout(() => setStatusMessage(null), 5000);
    } catch (err: any) {
      setStatusMessage(err?.message || "Failed to approve. Please try again.");
    } finally {
      setLoading(false);
    }
  }

  async function handleToggle(nextLive: boolean) {
    setLoading(true);
    try {
      const res = await api.doubts.toggleDoubtsLive(nextLive);
      setIsLive(res.is_live);
      setStatusMessage(res.message);
      await api.pageVisibility.get();
      setTimeout(() => setStatusMessage(null), 5000);
    } catch (err: any) {
      setStatusMessage(err?.message || "Error updating status.");
    } finally {
      setLoading(false);
    }
  }

  function handleExit() {
    try {
      window.localStorage.removeItem("mmn_beta_mode");
    } catch {}
    setIsActive(false);
    // Remove query param without reload
    if (typeof window !== "undefined" && window.location.search.includes("beta=")) {
      const url = new URL(window.location.href);
      url.searchParams.delete("beta");
      window.history.replaceState({}, "", url.toString());
    }
  }

  return (
    <aside aria-label="Beta Feature Review & Approval" className="relative z-30 border-b border-amber-500/30 bg-gradient-to-r from-amber-500/15 via-brand-500/10 to-amber-500/15 px-4 py-2.5 text-xs text-amber-950 backdrop-blur dark:text-amber-200">
      <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
        {/* Left: Indicator & Description */}
        <div className="flex items-center gap-2.5">
          <div className="grid size-6 place-items-center rounded-lg bg-amber-500/20 text-amber-700 dark:text-amber-300 ring-1 ring-amber-500/30">
            {isLive ? <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-400" /> : <Sparkles className="size-4" />}
          </div>
          <div>
            <div className="flex items-center gap-2">
              <span className="font-bold tracking-wide uppercase text-[10px] px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-900 dark:text-amber-200">
                {isLive ? "🟢 Doubts is LIVE" : "🧪 Beta Review Active"}
              </span>
              <span className="font-semibold text-slate-900 dark:text-white">
                {isLive ? "Doubts Module Approved & Active" : "Doubts Feature Review"}
              </span>
            </div>
            <p className="text-[11px] text-slate-600 dark:text-slate-300">
              {statusMessage ? (
                <span className="font-semibold text-emerald-700 dark:text-emerald-300">{statusMessage}</span>
              ) : isLive ? (
                "This feature is approved and available to all students. You can manage tickets in the Admin Dashboard."
              ) : (
                "Review the Doubts module below. When satisfied, click 'Approve & Push Live' to enable it platform-wide."
              )}
            </p>
          </div>
        </div>

        {/* Right: Actions */}
        <div className="flex flex-wrap items-center gap-2">
          {!isLive ? (
            <button
              type="button"
              onClick={handleApproveLive}
              disabled={loading}
              className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white shadow-sm transition hover:bg-emerald-500 disabled:opacity-50"
            >
              {loading ? (
                <>
                  <Loader2 className="size-3.5 animate-spin" />
                  <span>Approving...</span>
                </>
              ) : (
                <>
                  <CheckCircle2 className="size-3.5" />
                  <span>Approve & Push Live</span>
                </>
              )}
            </button>
          ) : (
            <button
              type="button"
              onClick={() => handleToggle(false)}
              disabled={loading}
              className="inline-flex items-center gap-1.5 rounded-lg bg-amber-600/20 px-2.5 py-1.5 font-semibold text-amber-900 transition hover:bg-amber-600/30 dark:text-amber-200 disabled:opacity-50"
            >
              <span>Revert to Beta</span>
            </button>
          )}

          <a
            href="https://api.mymerchantnavy.com/admin/doubts"
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-1 rounded-lg border border-slate-300/80 bg-white/80 px-2.5 py-1.5 font-medium text-slate-700 shadow-sm transition hover:bg-white hover:text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
          >
            <span>Admin Dashboard</span>
            <ExternalLink className="size-3 text-slate-400" />
          </a>

          <button
            type="button"
            onClick={handleExit}
            title="Exit Beta Review Mode"
            className="grid size-7 place-items-center rounded-lg text-slate-500 hover:bg-black/5 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
          >
            <X className="size-4" />
          </button>
        </div>
      </div>
    </aside>
  );
}
