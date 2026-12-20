"use client";

import { useEffect, useState } from "react";
import { usePathname, useRouter } from "next/navigation";
import { Sidebar } from "@/components/layout/Sidebar";
import { Topbar } from "@/components/layout/Topbar";
import { BetaReviewBar } from "@/components/layout/BetaReviewBar";
import { PageVisibilityGuard } from "@/components/layout/PageVisibilityGuard";
import { PromoStrip } from "@/components/promo/PromoStrip";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { useRequireAuth } from "@/lib/use-require-auth";
import { cn } from "@/lib/utils";

/** Shell for every logged-in page: sidebar + top bar + page content. */
export default function StudentLayout({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const signedIn = useRequireAuth();
  const { data: me } = useApi(() => api.profile.getMe(), [signedIn]);
  const { data: authCfg } = useApi(() => api.auth.getAuthConfig(), []);
  const [menuOpen, setMenuOpen] = useState(false);
  const [collapsed, setCollapsed] = useState(false);
  const [mName, setMName] = useState("");
  const [mPhone, setMPhone] = useState("");
  const [mEmail, setMEmail] = useState("");
  const [mCourse, setMCourse] = useState("IMU-CET 2027");
  const [mSaving, setMSaving] = useState(false);
  const [mSaved, setMSaved] = useState(false);
  const [mErr, setMErr] = useState("");

  useEffect(() => {
    if (me) {
      if (!mName && me.name) setMName(me.name);
      if (!mPhone && me.phone) setMPhone(me.phone);
      if (!mEmail && me.email) setMEmail(me.email);
    }
  }, [me, mName, mPhone, mEmail]);

  // Strictly enforce profile completion: if name is missing or profile incomplete, redirect to /onboarding
  useEffect(() => {
    if (signedIn && me) {
      if (!me.name || me.name.trim() === "" || me.profileCompleted === false) {
        router.replace("/onboarding");
      }
    }
  }, [signedIn, me, router]);

  // Lesson pages (/learn/...) give the content the full width: the sidebar collapses automatically.
  // The student can still expand it with the button.
  const inLesson = pathname.startsWith("/learn");
  useEffect(() => {
    setCollapsed(inLesson);
  }, [inLesson]);

  if (!signedIn) {
    if (me && authCfg?.maintenance_mode && !me.hasCourses && !me.isPreview) {
    async function submitMaintenance(e: React.FormEvent) {
      e.preventDefault();
      setMErr("");
      if (mName.trim().length < 2 || !/^[6-9]\d{9}$/.test(mPhone.trim()) || !mEmail.includes("@")) {
        setMErr("Please enter your valid Name, 10-digit Mobile Number, and Email.");
        return;
      }
      setMSaving(true);
      try {
        await api.auth.submitMaintenanceLead({ name: mName.trim(), phone: mPhone.trim(), email: mEmail.trim(), course: mCourse });
        setMSaved(true);
      } catch (err) {
        setMErr(err instanceof Error ? err.message : "Could not submit your details.");
      } finally {
        setMSaving(false);
      }
    }

    return (
      <div className="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50/40 to-emerald-50/40 flex items-center justify-center p-4 font-sans">
        <div className="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-7 shadow-xl">
          <div className="mb-4 inline-flex items-center gap-2 rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800">
            <span className="size-2 rounded-full bg-amber-500 animate-pulse" />
            Scheduled Upgrade in Progress
          </div>
          <h1 className="text-2xl font-extrabold text-navy-900">
            {authCfg.maintenance_title || "Portal Under Scheduled Maintenance"}
          </h1>
          <p className="mt-2 text-sm leading-relaxed text-slate-600">
            {authCfg.maintenance_message || "We are upgrading your learning portal. Already registered & purchased students can access their courses normally. Leave your details below and our team will unlock or guide you shortly."}
          </p>

          {mSaved ? (
            <div className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
              ✓ Thank you! Your details have been captured in our system &amp; CRM. Our academic counselor will contact you shortly.
            </div>
          ) : (
            <form onSubmit={submitMaintenance} className="mt-6 space-y-3.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                <input value={mName} onChange={(e) => setMName(e.target.value)} required placeholder="Your full name" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">WhatsApp / Mobile *</label>
                  <input value={mPhone} onChange={(e) => setMPhone(e.target.value.replace(/\D/g, ""))} maxLength={10} required placeholder="10-digit number" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                  <input type="email" value={mEmail} onChange={(e) => setMEmail(e.target.value)} required placeholder="you@example.com" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Interested Course</label>
                <select value={mCourse} onChange={(e) => setMCourse(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm bg-white outline-none focus:border-brand-500">
                  <option value="IMU-CET 2027">IMU-CET 2027 &amp; Mock Test Bundle</option>
                  <option value="DNS Sponsorship">DNS &amp; B.Sc Nautical Science</option>
                  <option value="GP Rating">GP Rating Foundation</option>
                </select>
              </div>
              {mErr && <p className="text-xs font-semibold text-red-600">{mErr}</p>}
              <button type="submit" disabled={mSaving} className="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold py-3 text-sm transition disabled:opacity-60">
                {mSaving ? "Submitting..." : "Notify Me & Request Access →"}
              </button>
            </form>
          )}

          <div className="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Already purchased? Use the account you bought with.</span>
            <button type="button" onClick={() => { api.auth.logout().finally(() => window.location.replace("/login")); }} className="font-semibold text-brand-600 hover:underline">
              Switch Account
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
      <div className="flex min-h-screen flex-col items-center justify-center p-6 bg-slate-50 text-center font-sans">
        <div className="size-10 animate-spin rounded-full border-4 border-brand-600 border-t-transparent mb-4"></div>
        <h2 className="text-base font-semibold text-slate-800">Checking authorization...</h2>
        <p className="mt-1 text-xs text-slate-500">Redirecting to login portal...</p>
        <a
          href="/login?ref=portal"
          className="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 underline hover:text-brand-700"
        >
          Click here to go to Login
        </a>
      </div>
    );
  }
  if (me && (!me.name || me.name.trim() === "" || me.profileCompleted === false)) {
    if (me && authCfg?.maintenance_mode && !me.hasCourses && !me.isPreview) {
    async function submitMaintenance(e: React.FormEvent) {
      e.preventDefault();
      setMErr("");
      if (mName.trim().length < 2 || !/^[6-9]\d{9}$/.test(mPhone.trim()) || !mEmail.includes("@")) {
        setMErr("Please enter your valid Name, 10-digit Mobile Number, and Email.");
        return;
      }
      setMSaving(true);
      try {
        await api.auth.submitMaintenanceLead({ name: mName.trim(), phone: mPhone.trim(), email: mEmail.trim(), course: mCourse });
        setMSaved(true);
      } catch (err) {
        setMErr(err instanceof Error ? err.message : "Could not submit your details.");
      } finally {
        setMSaving(false);
      }
    }

    return (
      <div className="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50/40 to-emerald-50/40 flex items-center justify-center p-4 font-sans">
        <div className="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-7 shadow-xl">
          <div className="mb-4 inline-flex items-center gap-2 rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800">
            <span className="size-2 rounded-full bg-amber-500 animate-pulse" />
            Scheduled Upgrade in Progress
          </div>
          <h1 className="text-2xl font-extrabold text-navy-900">
            {authCfg.maintenance_title || "Portal Under Scheduled Maintenance"}
          </h1>
          <p className="mt-2 text-sm leading-relaxed text-slate-600">
            {authCfg.maintenance_message || "We are upgrading your learning portal. Already registered & purchased students can access their courses normally. Leave your details below and our team will unlock or guide you shortly."}
          </p>

          {mSaved ? (
            <div className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
              ✓ Thank you! Your details have been captured in our system &amp; CRM. Our academic counselor will contact you shortly.
            </div>
          ) : (
            <form onSubmit={submitMaintenance} className="mt-6 space-y-3.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                <input value={mName} onChange={(e) => setMName(e.target.value)} required placeholder="Your full name" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">WhatsApp / Mobile *</label>
                  <input value={mPhone} onChange={(e) => setMPhone(e.target.value.replace(/\D/g, ""))} maxLength={10} required placeholder="10-digit number" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                  <input type="email" value={mEmail} onChange={(e) => setMEmail(e.target.value)} required placeholder="you@example.com" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Interested Course</label>
                <select value={mCourse} onChange={(e) => setMCourse(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm bg-white outline-none focus:border-brand-500">
                  <option value="IMU-CET 2027">IMU-CET 2027 &amp; Mock Test Bundle</option>
                  <option value="DNS Sponsorship">DNS &amp; B.Sc Nautical Science</option>
                  <option value="GP Rating">GP Rating Foundation</option>
                </select>
              </div>
              {mErr && <p className="text-xs font-semibold text-red-600">{mErr}</p>}
              <button type="submit" disabled={mSaving} className="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold py-3 text-sm transition disabled:opacity-60">
                {mSaving ? "Submitting..." : "Notify Me & Request Access →"}
              </button>
            </form>
          )}

          <div className="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Already purchased? Use the account you bought with.</span>
            <button type="button" onClick={() => { api.auth.logout().finally(() => window.location.replace("/login")); }} className="font-semibold text-brand-600 hover:underline">
              Switch Account
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
      <div className="flex min-h-screen flex-col items-center justify-center p-6 bg-slate-50 text-center font-sans">
        <div className="size-10 animate-spin rounded-full border-4 border-brand-600 border-t-transparent mb-4"></div>
        <h2 className="text-base font-semibold text-slate-800">Redirecting to profile setup...</h2>
      </div>
    );
  }

  if (me && authCfg?.maintenance_mode && !me.hasCourses && !me.isPreview) {
    async function submitMaintenance(e: React.FormEvent) {
      e.preventDefault();
      setMErr("");
      if (mName.trim().length < 2 || !/^[6-9]\d{9}$/.test(mPhone.trim()) || !mEmail.includes("@")) {
        setMErr("Please enter your valid Name, 10-digit Mobile Number, and Email.");
        return;
      }
      setMSaving(true);
      try {
        await api.auth.submitMaintenanceLead({ name: mName.trim(), phone: mPhone.trim(), email: mEmail.trim(), course: mCourse });
        setMSaved(true);
      } catch (err) {
        setMErr(err instanceof Error ? err.message : "Could not submit your details.");
      } finally {
        setMSaving(false);
      }
    }

    return (
      <div className="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50/40 to-emerald-50/40 flex items-center justify-center p-4 font-sans">
        <div className="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-7 shadow-xl">
          <div className="mb-4 inline-flex items-center gap-2 rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800">
            <span className="size-2 rounded-full bg-amber-500 animate-pulse" />
            Scheduled Upgrade in Progress
          </div>
          <h1 className="text-2xl font-extrabold text-navy-900">
            {authCfg.maintenance_title || "Portal Under Scheduled Maintenance"}
          </h1>
          <p className="mt-2 text-sm leading-relaxed text-slate-600">
            {authCfg.maintenance_message || "We are upgrading your learning portal. Already registered & purchased students can access their courses normally. Leave your details below and our team will unlock or guide you shortly."}
          </p>

          {mSaved ? (
            <div className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
              ✓ Thank you! Your details have been captured in our system &amp; CRM. Our academic counselor will contact you shortly.
            </div>
          ) : (
            <form onSubmit={submitMaintenance} className="mt-6 space-y-3.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Full Name *</label>
                <input value={mName} onChange={(e) => setMName(e.target.value)} required placeholder="Your full name" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">WhatsApp / Mobile *</label>
                  <input value={mPhone} onChange={(e) => setMPhone(e.target.value.replace(/\D/g, ""))} maxLength={10} required placeholder="10-digit number" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                  <input type="email" value={mEmail} onChange={(e) => setMEmail(e.target.value)} required placeholder="you@example.com" className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-brand-500" />
                </div>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Interested Course</label>
                <select value={mCourse} onChange={(e) => setMCourse(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm bg-white outline-none focus:border-brand-500">
                  <option value="IMU-CET 2027">IMU-CET 2027 &amp; Mock Test Bundle</option>
                  <option value="DNS Sponsorship">DNS &amp; B.Sc Nautical Science</option>
                  <option value="GP Rating">GP Rating Foundation</option>
                </select>
              </div>
              {mErr && <p className="text-xs font-semibold text-red-600">{mErr}</p>}
              <button type="submit" disabled={mSaving} className="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold py-3 text-sm transition disabled:opacity-60">
                {mSaving ? "Submitting..." : "Notify Me & Request Access →"}
              </button>
            </form>
          )}

          <div className="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Already purchased? Use the account you bought with.</span>
            <button type="button" onClick={() => { api.auth.logout().finally(() => window.location.replace("/login")); }} className="font-semibold text-brand-600 hover:underline">
              Switch Account
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-dvh">
      <BetaReviewBar />
      <Sidebar open={menuOpen} onClose={() => setMenuOpen(false)} collapsed={collapsed} onToggleCollapsed={() => setCollapsed((c) => !c)} />
      <div className={cn("transition-all duration-200", collapsed ? "lg:pl-[4.5rem]" : "lg:pl-64")}>
        <Topbar onMenu={() => setMenuOpen(true)} />
        <main className={cn("mx-auto px-4 py-6 sm:px-6 lg:py-8", inLesson ? "max-w-none" : "max-w-6xl")}>
          <PromoStrip />
          <PageVisibilityGuard>{children}</PageVisibilityGuard>
        </main>
      </div>
    </div>
  );
}
