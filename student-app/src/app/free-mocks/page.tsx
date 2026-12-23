"use client";

import FreeMockTestsPage from "@/app/(student)/free-mock-tests/page";
import { Logo } from "@/components/ui/Logo";
import Link from "next/link";

export default function PublicFreeMocksPage() {
  return (
    <div className="min-h-dvh bg-slate-50">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
          <Link href="/">
            <Logo className="h-8" />
          </Link>
          <div className="flex items-center gap-3">
            <Link href="/login" className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
              Student Login
            </Link>
          </div>
        </div>
      </header>
      <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <FreeMockTestsPage />
      </main>
    </div>
  );
}
