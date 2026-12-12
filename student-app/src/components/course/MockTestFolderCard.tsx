"use client";

import { useState } from "react";
import { ChevronDown, Folder, ClipboardList, Layers } from "lucide-react";
import { MockTestFolder } from "@/types";
import { TestCard } from "@/components/test/TestCard";
import { cn } from "@/lib/utils";

interface MockTestFolderCardProps {
  folder: MockTestFolder;
  defaultExpanded?: boolean;
}

export function MockTestFolderCard({ folder, defaultExpanded = false }: MockTestFolderCardProps) {
  const [expanded, setExpanded] = useState(defaultExpanded);
  const testCount = folder.tests.length;

  return (
    <div className="overflow-hidden rounded-2xl border border-line bg-card shadow-xs transition dark:border-slate-800">
      <button
        type="button"
        onClick={() => setExpanded((prev) => !prev)}
        className="flex w-full items-center justify-between gap-4 p-4 text-left transition hover:bg-slate-50/75 sm:p-5 dark:hover:bg-slate-800/40"
        aria-expanded={expanded}
      >
        <div className="flex items-center gap-3.5 sm:gap-4">
          <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600 ring-1 ring-amber-500/20 dark:bg-amber-500/15 dark:text-amber-400">
            <Folder className="size-5.5 fill-amber-500/20" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="text-base font-bold text-navy-900 sm:text-lg dark:text-white">
                {folder.title}
              </h3>
              <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-600/15 dark:bg-amber-950/40 dark:text-amber-300">
                Folder
              </span>
            </div>
            {folder.description && (
              <p className="mt-0.5 line-clamp-1 text-xs text-muted sm:text-sm">
                {folder.description}
              </p>
            )}
            <p className="mt-1 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
              <ClipboardList className="size-3.5" />
              <span>{testCount} {testCount === 1 ? "mock test" : "mock tests"}</span>
            </p>
          </div>
        </div>

        <div className="flex items-center gap-3">
          <span
            className={cn(
              "flex size-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition duration-200 dark:bg-slate-800 dark:text-slate-400",
              expanded && "rotate-180 bg-brand-50 text-brand-600 dark:bg-brand-950/50 dark:text-brand-400"
            )}
          >
            <ChevronDown className="size-4" />
          </span>
        </div>
      </button>

      {expanded && (
        <div className="border-t border-line/60 bg-slate-50/50 p-3 sm:p-4 dark:border-slate-800/70 dark:bg-slate-900/40">
          {testCount === 0 ? (
            <div className="py-6 text-center text-xs text-muted">
              No mock tests in this folder yet.
            </div>
          ) : (
            <ul className="space-y-2.5">
              {folder.tests.map((test) => (
                <li key={test.id}>
                  <TestCard
                    test={test}
                    className="border-navy-900/10 bg-white shadow-none transition hover:border-brand-500/30 hover:shadow-xs dark:bg-slate-800/80"
                  />
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
