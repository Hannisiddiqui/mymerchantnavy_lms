"use client";

import { useEffect } from "react";
import { tokenStore, USE_MOCK } from "@/lib/api/client";

/**
 * Root URL router:
 * Instantly routes logged-in students to /my-courses,
 * and logged-out students directly to /login (preserving query parameters like ?_gl=... or ?utm=...).
 * Includes an instant synchronous inline script plus a clear branded fallback so no user ever sees a blank screen.
 */
export default function Home() {
  useEffect(() => {
    const search = typeof window !== "undefined" ? window.location.search : "";
    const qs = search ? search : "?ref=portal";
    if (USE_MOCK || tokenStore.get()) {
      window.location.replace(`/my-courses${search}`);
    } else {
      window.location.replace(`/login${qs}`);
    }
  }, []);

  return (
    <div className="flex min-h-screen flex-col items-center justify-center p-6 bg-slate-50 text-center font-sans">
      <script
        dangerouslySetInnerHTML={{
          __html: `
            (function() {
              try {
                var search = window.location.search || '';
                var token = localStorage.getItem('mmn.token');
                if (token) {
                  window.location.replace('/my-courses' + search);
                } else {
                  var qs = search ? search : '?ref=portal';
                  window.location.replace('/login' + qs);
                }
              } catch(e) {
                window.location.replace('/login?ref=portal');
              }
            })();
          `,
        }}
      />
      <div className="size-10 animate-spin rounded-full border-4 border-brand-600 border-t-transparent mb-4"></div>
      <h2 className="text-base font-semibold text-slate-800">Connecting to My Merchant Navy LMS...</h2>
      <p className="mt-1 text-xs text-slate-500">Redirecting to your dashboard or login.</p>
      <a
        href="/login?ref=portal"
        className="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 underline hover:text-brand-700"
      >
        Click here if not redirected automatically
      </a>
    </div>
  );
}
