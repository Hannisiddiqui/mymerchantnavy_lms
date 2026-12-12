"use client";

import { useEffect, useState } from "react";

export default function ErrorBoundary({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const [reloading, setReloading] = useState(false);

  useEffect(() => {
    const isChunkError =
      error?.name === "ChunkLoadError" ||
      error?.message?.includes("Loading chunk") ||
      error?.message?.includes("failed to fetch dynamically imported module") ||
      error?.message?.includes("CSS chunk");

    if (isChunkError && typeof window !== "undefined") {
      const reloadKey = "mmn_chunk_error_ts";
      const lastReload = parseInt(sessionStorage.getItem(reloadKey) || "0", 10);
      const now = Date.now();

      // Only attempt automated cache-busting reload ONCE per 30 seconds to prevent reload loops
      if (now - lastReload > 30000) {
        sessionStorage.setItem(reloadKey, String(now));
        setReloading(true);
        const url = new URL(window.location.href);
        url.searchParams.set("v", String(now));
        window.location.replace(url.toString());
      }
    }
  }, [error]);

  function handleManualReload() {
    if (typeof window !== "undefined") {
      try {
        sessionStorage.removeItem("mmn_chunk_error_ts");
      } catch {}
      reset();
      window.location.href = `${window.location.pathname}?v=${Date.now()}`;
    } else {
      reset();
    }
  }

  function handleGoToLogin() {
    if (typeof window !== "undefined") {
      window.location.replace(`/login?ref=portal&v=${Date.now()}`);
    }
  }

  return (
    <div className="flex min-h-[60vh] flex-col items-center justify-center p-6 text-center font-sans">
      <div className="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-600">
        <svg className="size-6 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
      </div>
      <h2 className="text-xl font-bold text-slate-900">
        {reloading ? "Updating Portal to Latest Version..." : "Session Refresh Needed"}
      </h2>
      <p className="mt-2 text-sm text-slate-600 max-w-md">
        {reloading
          ? "Please wait a moment while we load the latest updates..."
          : "A new version of the learning portal is available. Click below to continue."}
      </p>
      <div className="mt-6 flex flex-wrap items-center justify-center gap-3">
        <button
          onClick={() => reset()}
          className="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
        >
          Try Again
        </button>
        <button
          onClick={handleManualReload}
          className="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
        >
          Refresh Portal
        </button>
        <button
          onClick={handleGoToLogin}
          className="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
        >
          Go to Login
        </button>
      </div>
    </div>
  );
}
