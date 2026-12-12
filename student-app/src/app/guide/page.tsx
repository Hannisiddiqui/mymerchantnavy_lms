"use client";

import { useState } from "react";
import Link from "next/link";
import {
  ArrowRight,
  ChevronDown,
  ChevronUp,
  FolderClosed,
  FolderOpen,
  MessageCircle,
  ExternalLink,
  ShieldCheck,
  Smartphone,
  CheckCircle2,
  FileText,
  Clock,
  HelpCircle,
  PlayCircle
} from "lucide-react";

export default function LmsGuidePage() {
  const [demoExpanded, setDemoExpanded] = useState(false);

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-blue-600 selection:text-white">
      {/* Top Header with Official Brand Logo */}
      <header className="sticky top-0 z-50 bg-white border-b border-slate-200">
        <div className="max-w-5xl mx-auto px-4 sm:px-6 h-16 sm:h-20 flex items-center justify-between">
          <Link href="/my-courses" className="flex items-center gap-3">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src="/brand/mmn-brand-logo-cropped.png"
              alt="My Merchant Navy"
              className="h-8 sm:h-10 w-auto object-contain"
            />
            <div className="hidden sm:block border-l border-slate-200 pl-3">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-500 block">
                Student LMS Guide
              </span>
            </div>
          </Link>

          <div className="flex items-center gap-2 sm:gap-4">
            <Link
              href="/login"
              className="inline-flex items-center gap-1.5 px-3.5 py-1.5 sm:px-4 sm:py-2 text-xs sm:text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm transition-all"
            >
              Log In
              <ArrowRight className="w-3.5 h-3.5" />
            </Link>
          </div>
        </div>
      </header>

      {/* Main Container */}
      <main className="max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
        {/* Page Title & Overview */}
        <div className="bg-white border border-slate-200 rounded-2xl p-6 sm:p-10 mb-8 shadow-sm">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-md bg-blue-50 border border-blue-200 text-blue-700 text-xs font-semibold uppercase tracking-wider mb-4">
            <ShieldCheck className="w-3.5 h-3.5" />
            Official Student Orientation
          </div>

          <h1 className="text-2xl sm:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight mb-4">
            How to Access & Navigate Your LMS Dashboard
          </h1>

          <p className="text-slate-600 text-sm sm:text-base leading-relaxed max-w-3xl mb-6">
            Welcome to My Merchant Navy. This practical walkthrough guides you through logging in with email OTP, opening your course curriculum, expanding collapsed test folders, and taking mock exams.
          </p>

          {/* Quick Anchor Bar */}
          <div className="flex flex-wrap items-center gap-2 pt-4 border-t border-slate-100 text-xs font-medium text-slate-600">
            <span className="text-slate-400 font-semibold uppercase tracking-wider">Jump To:</span>
            <a href="#step-login" className="px-3 py-1 rounded-md bg-slate-100 hover:bg-slate-200 transition-colors text-slate-700">
              1. OTP Login
            </a>
            <a href="#step-courses" className="px-3 py-1 rounded-md bg-slate-100 hover:bg-slate-200 transition-colors text-slate-700">
              2. Expanding Folders
            </a>
            <a href="#step-tests" className="px-3 py-1 rounded-md bg-slate-100 hover:bg-slate-200 transition-colors text-slate-700">
              3. Practice Tests
            </a>
            <a href="#step-mobile" className="px-3 py-1 rounded-md bg-slate-100 hover:bg-slate-200 transition-colors text-slate-700">
              4. Mobile Access
            </a>
            <a href="#step-support" className="px-3 py-1 rounded-md bg-slate-100 hover:bg-slate-200 transition-colors text-slate-700">
              5. Support
            </a>
          </div>
        </div>

        {/* Content Sections */}
        <div className="space-y-8">
          {/* STEP 1: LOGIN */}
          <section id="step-login" className="bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 shadow-sm scroll-mt-24">
            <div className="flex items-center gap-3 mb-4">
              <span className="w-8 h-8 rounded-lg bg-blue-600 text-white font-bold flex items-center justify-center text-sm">
                1
              </span>
              <div>
                <h2 className="text-lg sm:text-xl font-bold text-slate-900">
                  Instant Login with One-Time Password (OTP)
                </h2>
                <span className="text-xs text-slate-500 font-medium">
                  Zero complex passwords required • High security verification
                </span>
              </div>
            </div>

            <div className="grid sm:grid-cols-3 gap-4 my-6">
              <div className="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                <span className="text-xs font-bold text-blue-600 uppercase tracking-wider block mb-1">Step 1.1</span>
                <h3 className="font-semibold text-slate-800 text-sm mb-1.5">Enter Registered Email</h3>
                <p className="text-xs text-slate-600 leading-relaxed">
                  Go to <code className="bg-slate-200/70 px-1.5 py-0.5 rounded text-slate-800 font-medium">lms.mymerchantnavy.com/login</code> and type your email address.
                </p>
              </div>

              <div className="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                <span className="text-xs font-bold text-blue-600 uppercase tracking-wider block mb-1">Step 1.2</span>
                <h3 className="font-semibold text-slate-800 text-sm mb-1.5">Receive 6-Digit OTP</h3>
                <p className="text-xs text-slate-600 leading-relaxed">
                  Click <strong>&quot;Send OTP&quot;</strong>. Check your inbox (or Spam/Promotions tab) for the 6-digit access code.
                </p>
              </div>

              <div className="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                <span className="text-xs font-bold text-blue-600 uppercase tracking-wider block mb-1">Step 1.3</span>
                <h3 className="font-semibold text-slate-800 text-sm mb-1.5">Instant Access</h3>
                <p className="text-xs text-slate-600 leading-relaxed">
                  Enter the code on the verification screen to instantly access your student portal on laptop or phone.
                </p>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
              <span className="text-xs text-slate-500">
                💡 <strong>Tip:</strong> Bookmark <code className="text-slate-700 font-semibold">lms.mymerchantnavy.com</code> for easy one-click access.
              </span>
              <Link
                href="/login"
                className="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-800"
              >
                Go to Login Page
                <ArrowRight className="w-3.5 h-3.5" />
              </Link>
            </div>
          </section>

          {/* STEP 2: COURSES & EXPANDING COLLAPSED FOLDERS */}
          <section id="step-courses" className="bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 shadow-sm scroll-mt-24">
            <div className="flex items-center gap-3 mb-4">
              <span className="w-8 h-8 rounded-lg bg-blue-600 text-white font-bold flex items-center justify-center text-sm">
                2
              </span>
              <div>
                <h2 className="text-lg sm:text-xl font-bold text-slate-900">
                  Navigating &quot;My Courses&quot; & Expanding Subject Folders
                </h2>
                <span className="text-xs text-slate-500 font-medium">
                  Understanding why mock test folders start collapsed and how to open them
                </span>
              </div>
            </div>

            <p className="text-xs sm:text-sm text-slate-600 leading-relaxed mb-6">
              After logging in, click <strong>&quot;My Courses&quot;</strong> in the navigation menu and select your enrolled course (such as <em>Adamya - IMUCET + Sponsorship Foundation</em>). Inside each subject tab (Maths, Physics, Chemistry, etc.), tests are organized in clean folders.
            </p>

            {/* Interactive Demonstration Box */}
            <div className="p-5 sm:p-6 bg-slate-50 border border-slate-200 rounded-xl mb-6">
              <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                  <h3 className="font-bold text-slate-900 text-sm flex items-center gap-2">
                    <FolderOpen className="w-4 h-4 text-blue-600" />
                    Interactive Demonstration: Try Clicking the Folder
                  </h3>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Click the banner below to see how collapsed folders expand to show quizzes.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => setDemoExpanded(!demoExpanded)}
                  className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 transition-colors"
                >
                  {demoExpanded ? "Click to Collapse" : "Click to Expand"}
                </button>
              </div>

              {/* Mock Folder Widget */}
              <div className="border border-slate-200 rounded-xl bg-white overflow-hidden shadow-xs">
                <button
                  type="button"
                  onClick={() => setDemoExpanded(!demoExpanded)}
                  className="w-full flex items-center justify-between p-4 bg-white hover:bg-slate-50 transition-colors text-left"
                >
                  <div className="flex items-center gap-3 min-w-0">
                    <span className="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center shrink-0">
                      {demoExpanded ? <FolderOpen className="w-4 h-4" /> : <FolderClosed className="w-4 h-4" />}
                    </span>
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <span className="font-bold text-slate-900 text-sm">Maths Mock Tests</span>
                        <span className="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                          3 Mock Tests
                        </span>
                      </div>
                      <span className="text-xs text-slate-500">
                        {demoExpanded ? "Folder expanded — tests are visible below" : "Folder collapsed by default — tap anywhere on this bar to open"}
                      </span>
                    </div>
                  </div>
                  <span className="text-xs font-semibold text-blue-600 flex items-center gap-1 shrink-0 ml-2">
                    {demoExpanded ? (
                      <>
                        Collapse <ChevronUp className="w-4 h-4" />
                      </>
                    ) : (
                      <>
                        Expand <ChevronDown className="w-4 h-4" />
                      </>
                    )}
                  </span>
                </button>

                {/* Expanded Item List */}
                {demoExpanded && (
                  <div className="border-t border-slate-100 divide-y divide-slate-100 bg-slate-50/50">
                    {[
                      { name: "IMU-CET Maths Mock Test 1", questions: "50 Questions", time: "60 mins" },
                      { name: "IMU-CET Maths Mock Test 2", questions: "50 Questions", time: "60 mins" },
                      { name: "IMU-CET Maths Mock Test 3", questions: "50 Questions", time: "60 mins" },
                    ].map((test, idx) => (
                      <div key={idx} className="p-3 sm:px-4 flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 min-w-0">
                          <CheckCircle2 className="w-4 h-4 text-slate-400 shrink-0" />
                          <div>
                            <span className="font-semibold text-slate-800 text-xs sm:text-sm block">
                              {test.name}
                            </span>
                            <span className="text-[11px] text-slate-500">
                              {test.questions} • {test.time}
                            </span>
                          </div>
                        </div>
                        <span className="px-3 py-1 bg-blue-600 text-white font-semibold text-xs rounded-md shadow-xs shrink-0">
                          Start Test
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="mt-4 p-3 bg-blue-50/80 border border-blue-200/80 rounded-lg text-xs text-blue-900 leading-relaxed">
                <strong>Why are folders collapsed by default?</strong> Each course contains hundreds of mock questions, chapter PDFs, and test papers. Keeping them inside tidy collapsed folders ensures your dashboard loads quickly and prevents endless page scrolling. Whenever you enter a subject, simply tap the folder header to open its contents.
              </div>
            </div>
          </section>

          {/* STEP 3: PRACTICE TESTS & SOLUTIONS */}
          <section id="step-tests" className="bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 shadow-sm scroll-mt-24">
            <div className="flex items-center gap-3 mb-4">
              <span className="w-8 h-8 rounded-lg bg-blue-600 text-white font-bold flex items-center justify-center text-sm">
                3
              </span>
              <div>
                <h2 className="text-lg sm:text-xl font-bold text-slate-900">
                  Attempting Practice Tests & Viewing Verified Solutions
                </h2>
                <span className="text-xs text-slate-500 font-medium">
                  Real exam simulation with timer, question palette, and instant answers
                </span>
              </div>
            </div>

            <div className="grid sm:grid-cols-2 gap-4 my-6">
              <div className="p-4 rounded-xl border border-slate-200 bg-slate-50">
                <div className="flex items-center gap-2 font-bold text-slate-900 text-sm mb-2">
                  <PlayCircle className="w-4 h-4 text-blue-600" />
                  During the Mock Test
                </div>
                <ul className="text-xs text-slate-600 space-y-2 leading-relaxed">
                  <li>• <strong>Real Countdown Timer:</strong> Matches the official IMU-CET timing constraints.</li>
                  <li>• <strong>Question Palette:</strong> Easily jump between questions, answered items, and flagged doubts.</li>
                  <li>• <strong>Save & Next:</strong> Your progress is continuously saved so an accidental tab close never loses answers.</li>
                </ul>
              </div>

              <div className="p-4 rounded-xl border border-slate-200 bg-slate-50">
                <div className="flex items-center gap-2 font-bold text-slate-900 text-sm mb-2">
                  <FileText className="w-4 h-4 text-emerald-600" />
                  After Test Submission
                </div>
                <ul className="text-xs text-slate-600 space-y-2 leading-relaxed">
                  <li>• <strong>Instant Results:</strong> View your exact score, percentile, and accuracy rate instantly.</li>
                  <li>• <strong>Full Solutions:</strong> Every question includes step-by-step mathematical reasoning and verified formulas.</li>
                  <li>• <strong>Performance History:</strong> All test attempts remain saved on your profile for revision anytime.</li>
                </ul>
              </div>
            </div>
          </section>

          {/* STEP 4: MOBILE & TABLET ACCESS */}
          <section id="step-mobile" className="bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 shadow-sm scroll-mt-24">
            <div className="flex items-center gap-3 mb-4">
              <span className="w-8 h-8 rounded-lg bg-blue-600 text-white font-bold flex items-center justify-center text-sm">
                4
              </span>
              <div>
                <h2 className="text-lg sm:text-xl font-bold text-slate-900">
                  Mobile & Tablet Quick Access (Instant App Icon)
                </h2>
                <span className="text-xs text-slate-500 font-medium">
                  Install the student portal directly to your smartphone home screen for full-screen study
                </span>
              </div>
            </div>

            <div className="grid sm:grid-cols-2 gap-4 my-6">
              <div className="p-4 rounded-xl border border-slate-200 bg-slate-50">
                <span className="text-xs font-bold text-slate-900 uppercase tracking-wider block mb-2">
                  📱 Android (Google Chrome)
                </span>
                <ol className="text-xs text-slate-600 space-y-1.5 leading-relaxed list-decimal list-inside">
                  <li>Open <code className="bg-slate-200/60 px-1 rounded text-slate-800">lms.mymerchantnavy.com</code> in Chrome.</li>
                  <li>Tap the three dots menu (<strong className="text-slate-800">⋮</strong>) at the top right.</li>
                  <li>Tap <strong>&quot;Add to Home screen&quot;</strong> or <strong>&quot;Install App&quot;</strong>.</li>
                  <li>The MMN app icon appears on your home screen for 1-tap full-screen access.</li>
                </ol>
              </div>

              <div className="p-4 rounded-xl border border-slate-200 bg-slate-50">
                <span className="text-xs font-bold text-slate-900 uppercase tracking-wider block mb-2">
                  🍎 iPhone & iPad (Safari)
                </span>
                <ol className="text-xs text-slate-600 space-y-1.5 leading-relaxed list-decimal list-inside">
                  <li>Open <code className="bg-slate-200/60 px-1 rounded text-slate-800">lms.mymerchantnavy.com</code> in Safari.</li>
                  <li>Tap the Share icon at the bottom (<strong className="text-slate-800">⎋ / square with arrow</strong>).</li>
                  <li>Scroll down and tap <strong>&quot;Add to Home Screen&quot;</strong>.</li>
                  <li>Tap <strong>&quot;Add&quot;</strong> in the top right to create your direct home screen app icon.</li>
                </ol>
              </div>
            </div>
          </section>

          {/* STEP 5: SUPPORT */}
          <section id="step-support" className="bg-slate-900 text-white rounded-2xl p-6 sm:p-8 shadow-sm scroll-mt-24">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-6">
              <div>
                <span className="inline-block px-2.5 py-0.5 rounded bg-blue-500/20 text-blue-300 text-xs font-semibold mb-2">
                  24/7 Student Assistance
                </span>
                <h2 className="text-xl sm:text-2xl font-bold tracking-tight mb-2">
                  Need Help or Facing Any Issue?
                </h2>
                <p className="text-slate-300 text-xs sm:text-sm max-w-xl leading-relaxed">
                  While studying on the LMS, click the <strong>&quot;Support Assistant&quot;</strong> chat bubble at the bottom right for instant guidance anytime.
                </p>
              </div>

              <div className="flex flex-col sm:flex-row gap-3 shrink-0">
                <Link
                  href="/login"
                  className="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs sm:text-sm font-semibold rounded-lg shadow-sm transition-all"
                >
                  Open Student Dashboard
                  <ArrowRight className="w-4 h-4" />
                </Link>
              </div>
            </div>
          </section>
        </div>
      </main>

      {/* Clean Corporate Footer */}
      <footer className="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500">
        <p className="font-semibold text-slate-700">My Merchant Navy (MMN) • Student Learning Management System</p>
        <p className="mt-1 text-slate-400">© 2026 My Merchant Navy. All rights reserved.</p>
      </footer>
    </div>
  );
}
