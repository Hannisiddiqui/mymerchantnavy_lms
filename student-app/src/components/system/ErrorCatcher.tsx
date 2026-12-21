"use client";

import { useEffect } from "react";
import { apiBaseUrl, USE_MOCK } from "@/lib/api/client";

/** Sends script errors on this site to the admin's Bug Catcher. */
export function ErrorCatcher() {
  useEffect(() => {
    if (USE_MOCK) return;
    const sent = new Set<string>();
    const report = (message: string, detail?: string) => {
      if (!message || message === "Script error." || sent.has(message) || sent.size >= 5) return;
      sent.add(message);
      try {
        navigator.sendBeacon(`${apiBaseUrl()}/errors`, JSON.stringify({ source: "student-site", message, detail, url: location.href }));
      } catch {
        // reporting must never cause an error of its own
      }
    };
    const onError = (e: ErrorEvent) => report(e.message, e.error?.stack);
    const onRejection = (e: PromiseRejectionEvent) => report(String(e.reason?.message ?? e.reason), e.reason?.stack);
    window.addEventListener("error", onError);
    window.addEventListener("unhandledrejection", onRejection);
    return () => {
      window.removeEventListener("error", onError);
      window.removeEventListener("unhandledrejection", onRejection);
    };
  }, []);
  return null;
}
