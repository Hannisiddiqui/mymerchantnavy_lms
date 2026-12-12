"use client";

import { useEffect, useState } from "react";

export default function GlobalError({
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

      // Only attempt automated cache-busting reload ONCE per 30 seconds to prevent loops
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
      const url = new URL(window.location.href);
      url.searchParams.set("v", String(Date.now()));
      window.location.replace(url.toString());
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
    <html lang="en">
      <body className="flex min-h-screen items-center justify-center bg-slate-50 p-4 font-sans text-slate-800">
        <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-lg">
          <div className="mx-auto mb-4 flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-600">
            <svg className="size-6 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
          </div>
          <h2 className="mb-2 text-xl font-bold text-slate-900">
            {reloading ? "Updating Portal..." : "Session Refresh Needed"}
          </h2>
          <p className="mb-6 text-sm text-slate-600">
            {reloading
              ? "Please wait a moment while we load the latest portal updates..."
              : "A new version of the learning portal is available. Click below to refresh your session."}
          </p>
          <div className="flex flex-col gap-2.5">
            <button
              onClick={handleManualReload}
              className="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
            >
              Refresh Portal
            </button>
            <button
              onClick={handleGoToLogin}
              className="w-full rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
              Go to Login
            </button>
          </div>
        </div>
      </body>
    </html>
  );
}
