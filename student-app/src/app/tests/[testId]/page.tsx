"use client";

import { useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { ArrowLeft, Clock, FileQuestion, Medal, Sliders, Timer } from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { Instructions } from "@/components/test/Instructions";
import { Button } from "@/components/ui/Button";
import { ErrorState, PageSkeleton } from "@/components/ui/States";
import { cn } from "@/lib/utils";

/** Step before the test: instructions + (for practice tests) timer mode choice + Start Test. */
export default function TestInstructionsPage() {
  const { testId } = useParams<{ testId: string }>();
  const router = useRouter();
  const { data: test, loading, error, reload } = useApi(() => api.tests.getTest(Number(testId)), [testId]);

  const [timerMode, setTimerMode] = useState<"system" | "custom">("system");
  const [customMinutes, setCustomMinutes] = useState<string>("30");

  useEffect(() => {
    if (test) {
      setCustomMinutes(String(Math.max(1, test.durationMinutes)));
    }
  }, [test]);

  function handleStart() {
    if (!test) return;
    if (test.kind === "practice" && timerMode === "custom") {
      const mins = Math.max(1, Math.min(300, Number(customMinutes) || test.durationMinutes));
      router.push(`/tests/${test.id}/attempt?timerMode=custom&customMinutes=${mins}`);
    } else {
      router.push(`/tests/${test.id}/attempt?timerMode=system`);
    }
  }

  return (
    <div className="min-h-dvh bg-gradient-to-b from-brand-50 to-surface pb-28 dark:from-slate-950 dark:to-[#0a0f1d]">
      <header className="border-b border-line bg-white dark:border-slate-800 dark:bg-slate-900/95">
        <div className="mx-auto flex h-14 max-w-4xl items-center px-4 sm:px-6">
          <button onClick={() => router.back()} className="flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-brand-600 dark:text-slate-300 dark:hover:text-brand-400">
            <ArrowLeft className="size-4" /> Back
          </button>
        </div>
      </header>

      <main className="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        {loading ? (
          <PageSkeleton />
        ) : error || !test ? (
          <ErrorState message={error ?? "Test not found"} onRetry={reload} />
        ) : (
          <>
            <p className="text-xs font-bold uppercase tracking-wider text-brand-600 dark:text-brand-400">
              {test.kind === "mock" ? "Mock test" : "Practice test"}
            </p>
            <h1 className="mt-1 text-xl text-navy-900 sm:text-3xl dark:text-white">{test.title}</h1>
            <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm font-medium text-slate-500 dark:text-slate-400">
              <span className="flex items-center gap-1.5">
                <FileQuestion className="size-4" /> {test.questionsCount} Questions
              </span>
              <span className="flex items-center gap-1.5">
                <Medal className="size-4" /> {test.totalMarks} Marks
              </span>
              <span className="flex items-center gap-1.5">
                <Clock className="size-4" /> {test.durationMinutes} min
              </span>
            </p>

            {/* Practice Test Timer Mode Selector (Practice Tests Only) */}
            {test.kind === "practice" && (
              <div className="mt-6 rounded-2xl border border-brand-200 bg-white p-5 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900">
                <div className="flex items-center gap-2 text-sm font-bold text-navy-900 dark:text-white">
                  <Timer className="size-4 text-brand-600 dark:text-brand-400" />
                  Choose Your Practice Test Timing
                </div>
                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                  Your selected timing and actual time taken are saved so faculty can track your speed and progress.
                </p>

                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                  <button
                    type="button"
                    onClick={() => setTimerMode("system")}
                    className={cn(
                      "flex flex-col items-start rounded-xl border p-4 text-left transition cursor-pointer",
                      timerMode === "system"
                        ? "border-brand-600 bg-brand-50/70 ring-2 ring-brand-500/20 dark:border-brand-500 dark:bg-brand-950/30"
                        : "border-line bg-slate-50/60 hover:border-slate-300 dark:border-slate-800 dark:bg-slate-800/50 dark:hover:border-slate-700",
                    )}
                  >
                    <div className="flex w-full items-center justify-between">
                      <span className="inline-flex items-center gap-1.5 text-sm font-bold text-navy-900 dark:text-white">
                        <Clock className="size-4 text-brand-600 dark:text-brand-400" />
                        System Allowed Time
                      </span>
                      <span className="rounded-full bg-brand-100 px-2 py-0.5 text-[11px] font-bold text-brand-700 dark:bg-brand-900/50 dark:text-brand-300">
                        {test.durationMinutes} min
                      </span>
                    </div>
                    <p className="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                      Standard 1 min/question pace ({test.durationMinutes} minutes). Auto-submits when time ends.
                    </p>
                  </button>

                  <button
                    type="button"
                    onClick={() => setTimerMode("custom")}
                    className={cn(
                      "flex flex-col items-start rounded-xl border p-4 text-left transition cursor-pointer",
                      timerMode === "custom"
                        ? "border-brand-600 bg-brand-50/70 ring-2 ring-brand-500/20 dark:border-brand-500 dark:bg-brand-950/30"
                        : "border-line bg-slate-50/60 hover:border-slate-300 dark:border-slate-800 dark:bg-slate-800/50 dark:hover:border-slate-700",
                    )}
                  >
                    <div className="flex w-full items-center justify-between">
                      <span className="inline-flex items-center gap-1.5 text-sm font-bold text-navy-900 dark:text-white">
                        <Sliders className="size-4 text-amber-600 dark:text-amber-400" />
                        Custom Timer (Your Own Time)
                      </span>
                      <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-700 dark:bg-amber-900/50 dark:text-amber-300">
                        Flexible
                      </span>
                    </div>
                    <p className="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                      Set your own target minutes to practice speed or take extra time.
                    </p>
                  </button>
                </div>

                {timerMode === "custom" && (
                  <div className="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5 dark:border-amber-900/50 dark:bg-amber-950/20">
                    <label htmlFor="custom-minutes" className="text-xs font-bold text-navy-900 dark:text-amber-200">
                      Enter your time limit (minutes):
                    </label>
                    <input
                      id="custom-minutes"
                      type="number"
                      min={1}
                      max={300}
                      value={customMinutes}
                      onChange={(e) => setCustomMinutes(e.target.value)}
                      className="w-24 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-sm font-bold text-navy-900 focus:border-brand-500 focus:outline-none dark:border-amber-800 dark:bg-slate-900 dark:text-white"
                    />
                    <span className="text-xs text-slate-500 dark:text-slate-400">
                      (1 – 300 min · Test auto-submits when timer hits 0)
                    </span>
                  </div>
                )}
              </div>
            )}

            <div className="mt-6 rounded-2xl border border-line bg-white p-5 sm:p-8 dark:border-slate-800 dark:bg-slate-900">
              <Instructions test={test} />
            </div>
          </>
        )}
      </main>

      {test && (
        <footer className="fixed inset-x-0 bottom-0 border-t border-line bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
          <div className="mx-auto flex max-w-4xl items-center justify-between px-4 py-3 sm:px-6">
            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">
              {test.kind === "practice"
                ? timerMode === "custom"
                  ? `Custom Timer: ${Math.max(1, Math.min(300, Number(customMinutes) || test.durationMinutes))} min`
                  : `System Timer: ${test.durationMinutes} min`
                : `Duration: ${test.durationMinutes} min`}
            </span>
            <Button size="lg" onClick={handleStart}>
              Start Test
            </Button>
          </div>
        </footer>
      )}
    </div>
  );
}
