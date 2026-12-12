"use client";

import { useParams, useSearchParams } from "next/navigation";
import { LoaderCircle } from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { TestRunner } from "@/components/test/TestRunner";
import { ErrorState } from "@/components/ui/States";

/** Starts (or resumes) an attempt, then hands over to the test interface. */
export default function AttemptPage() {
  const { testId } = useParams<{ testId: string }>();
  const searchParams = useSearchParams();
  const timerModeParam = searchParams.get("timerMode") === "custom" ? "custom" : "system";
  const customMinutesParam = searchParams.get("customMinutes") ? Number(searchParams.get("customMinutes")) : undefined;

  const { data: session, error, reload } = useApi(
    () =>
      api.tests.startAttempt(Number(testId), {
        timerMode: timerModeParam,
        customMinutes: customMinutesParam,
      }),
    [testId, timerModeParam, customMinutesParam],
  );

  if (error) {
    return (
      <div className="mx-auto max-w-lg p-6">
        <ErrorState message={error} onRetry={reload} />
      </div>
    );
  }
  if (!session) {
    return (
      <div className="grid h-dvh place-items-center bg-white dark:bg-[#0a0f1d]">
        <div className="flex flex-col items-center text-slate-500 dark:text-slate-400">
          <LoaderCircle className="size-8 animate-spin text-brand-600 dark:text-brand-400" />
          <p className="mt-3 text-sm font-medium">Preparing your test…</p>
        </div>
      </div>
    );
  }
  return <TestRunner session={session} />;
}
