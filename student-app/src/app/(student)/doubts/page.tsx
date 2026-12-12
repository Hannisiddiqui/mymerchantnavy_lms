"use client";

import { useEffect, useMemo, useState } from "react";
import {
  AlertCircle,
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Clock,
  ExternalLink,
  FileText,
  HelpCircle,
  Image as ImageIcon,
  MessageSquare,
  Paperclip,
  PlusCircle,
  Send,
  Sparkles,
  X,
} from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { timeAgo } from "@/lib/utils";
import type { DoubtCourse, DoubtItem, DoubtReply } from "@/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card, CardHeader } from "@/components/ui/Card";
import { Field, Select } from "@/components/ui/Field";
import { PageHeader } from "@/components/ui/PageHeader";
import { EmptyState, ErrorState, PageSkeleton } from "@/components/ui/States";

export default function DoubtsPage() {
  const { data: metaData, loading: metaLoading, error: metaError, reload: reloadMeta } = useApi(() => api.doubts.getMeta(), []);
  const { data: doubtsList, loading: doubtsLoading, error: doubtsError, reload: reloadDoubts, setData: setDoubtsList } = useApi(
    () => api.doubts.list(),
    [],
  );

  const [activeTab, setActiveTab] = useState<"ask" | "history">("ask");

  // Form State
  const [selectedCourseId, setSelectedCourseId] = useState<string>("");
  const [selectedSubjectId, setSelectedSubjectId] = useState<string>("");
  const [selectedTopicId, setSelectedTopicId] = useState<string>("");
  const [selectedSubtopic, setSelectedSubtopic] = useState<string>("");
  const [questionText, setQuestionText] = useState("");
  const [attachmentFile, setAttachmentFile] = useState<File | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [successMessage, setSuccessMessage] = useState<string | null>(null);

  // History State
  const [expandedDoubtId, setExpandedDoubtId] = useState<number | null>(null);
  const [filterStatus, setFilterStatus] = useState<"all" | "open" | "answered">("all");
  const [replyTextMap, setReplyTextMap] = useState<Record<number, string>>({});
  const [replyFileMap, setReplyFileMap] = useState<Record<number, File | null>>({});
  const [isReplyingMap, setIsReplyingMap] = useState<Record<number, boolean>>({});
  const [isBetaActive, setIsBetaActive] = useState(false);
  const [isLive, setIsLive] = useState(false);
  const [isApproving, setIsApproving] = useState(false);
  const [liveSuccessMsg, setLiveSuccessMsg] = useState<string | null>(null);

  useEffect(() => {
    if (typeof window !== "undefined") {
      const params = new URLSearchParams(window.location.search);
      if (params.get("beta") === "1" || params.get("beta") === "true") {
        try {
          localStorage.setItem("mmn_beta_mode", "true");
        } catch {}
        setIsBetaActive(true);
      } else {
        try {
          if (localStorage.getItem("mmn_beta_mode") === "true") {
            setIsBetaActive(true);
          }
        } catch {}
      }
    }
    api.doubts.getBetaStatus().then((res) => {
      if (res?.doubts) {
        setIsLive(res.doubts.is_live);
      }
    }).catch(() => {
      const vis = api.pageVisibility.getCached();
      setIsLive(vis?.doubts === true);
    });
  }, []);

  async function handleApproveLive() {
    setIsApproving(true);
    try {
      const res = await api.doubts.approveDoubtsLive();
      setIsLive(true);
      setLiveSuccessMsg("🚀 Doubts module is now APPROVED & LIVE on your Admin Dashboard and for all students!");
      await api.pageVisibility.get();
      setTimeout(() => setLiveSuccessMsg(null), 6000);
    } catch (e: any) {
      setLiveSuccessMsg(e?.message || "Failed to approve.");
    } finally {
      setIsApproving(false);
    }
  }

  async function handleToggleLive(next: boolean) {
    setIsApproving(true);
    try {
      const res = await api.doubts.toggleDoubtsLive(next);
      setIsLive(res.is_live);
      setLiveSuccessMsg(res.message);
      await api.pageVisibility.get();
      setTimeout(() => setLiveSuccessMsg(null), 6000);
    } catch (e: any) {
      setLiveSuccessMsg(e?.message || "Failed to update.");
    } finally {
      setIsApproving(false);
    }
  }

  const courses: DoubtCourse[] = useMemo(() => metaData?.courses ?? [], [metaData]);

  // Auto-select course if only one is available
  useEffect(() => {
    if (courses.length === 1 && !selectedCourseId) {
      setSelectedCourseId(String(courses[0].id));
    }
  }, [courses, selectedCourseId]);

  // Get subjects for selected course
  const currentCourse = useMemo(
    () => courses.find((c) => String(c.id) === selectedCourseId) ?? null,
    [courses, selectedCourseId],
  );

  const subjects = useMemo(() => currentCourse?.subjects ?? [], [currentCourse]);

  // Auto-select subject if only one is available
  useEffect(() => {
    if (subjects.length === 1 && !selectedSubjectId) {
      setSelectedSubjectId(String(subjects[0].id));
    }
  }, [subjects, selectedSubjectId]);

  // Get topics for selected subject
  const currentSubject = useMemo(
    () => subjects.find((s) => String(s.id) === selectedSubjectId) ?? null,
    [subjects, selectedSubjectId],
  );

  const topics = useMemo(() => currentSubject?.topics ?? [], [currentSubject]);

  const currentTopic = useMemo(
    () => topics.find((t) => String(t.id) === selectedTopicId) ?? null,
    [topics, selectedTopicId],
  );

  const subtopics = useMemo(() => currentTopic?.subtopics ?? [], [currentTopic]);

  // Handle file select
  function handleFileChange(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    if (!file) return;

    if (file.size > 10 * 1024 * 1024) {
      setFormError("Attachment size must be under 10MB.");
      return;
    }
    setFormError(null);
    setAttachmentFile(file);
  }

  // Handle form submit
  async function handleSubmitDoubt(e: React.FormEvent) {
    e.preventDefault();
    setFormError(null);
    setSuccessMessage(null);

    if (!selectedCourseId) {
      setFormError("Please select a course.");
      return;
    }
    if (!selectedSubjectId) {
      setFormError("Please select a subject.");
      return;
    }
    if (!questionText.trim() || questionText.trim().length < 5) {
      setFormError("Please describe your doubt in detail (at least 5 characters).");
      return;
    }

    try {
      setIsSubmitting(true);
      const formData = new FormData();
      formData.append("course_id", selectedCourseId);
      formData.append("subject_id", selectedSubjectId);
      if (selectedTopicId) {
        formData.append("topic_id", selectedTopicId);
      }
      if (selectedSubtopic) {
        formData.append("subtopic_name", selectedSubtopic);
      }
      formData.append("question_text", questionText.trim());
      if (attachmentFile) {
        formData.append("attachment", attachmentFile);
      }

      const created = await api.doubts.create(formData);

      setSuccessMessage("Your doubt has been submitted successfully! Academic faculty will review and answer it shortly.");
      setQuestionText("");
      setAttachmentFile(null);
      setSelectedTopicId("");
      setSelectedSubtopic("");

      // Add to doubts list and switch to history
      setDoubtsList((prev) => [created, ...(prev ?? [])]);
      setExpandedDoubtId(created.id);
      setActiveTab("history");
    } catch (err) {
      setFormError(err instanceof Error ? err.message : "Failed to submit doubt. Please try again.");
    } finally {
      setIsSubmitting(false);
    }
  }

  // Handle sending a follow-up reply
  async function handleSendReply(doubtId: number) {
    const text = replyTextMap[doubtId]?.trim();
    if (!text) return;

    try {
      setIsReplyingMap((prev) => ({ ...prev, [doubtId]: true }));
      const formData = new FormData();
      formData.append("message", text);
      const file = replyFileMap[doubtId];
      if (file) {
        formData.append("attachment", file);
      }

      const newReply = await api.doubts.reply(doubtId, formData);

      // Append reply to doubt in local state
      setDoubtsList((prev) =>
        (prev ?? []).map((d) => {
          if (d.id === doubtId) {
            return {
              ...d,
              status: "open", // student replied, mark open for faculty
              replies_count: d.replies_count + 1,
              replies: [...(d.replies ?? []), newReply],
            };
          }
          return d;
        }),
      );

      // Clear reply input
      setReplyTextMap((prev) => ({ ...prev, [doubtId]: "" }));
      setReplyFileMap((prev) => ({ ...prev, [doubtId]: null }));
    } catch (err) {
      alert(err instanceof Error ? err.message : "Failed to post reply.");
    } finally {
      setIsReplyingMap((prev) => ({ ...prev, [doubtId]: false }));
    }
  }

  const filteredDoubts = useMemo(() => {
    return (doubtsList ?? []).filter((d) => {
      if (filterStatus === "all") return true;
      if (filterStatus === "open") return d.status === "open";
      if (filterStatus === "answered") return d.status === "answered";
      return true;
    });
  }, [doubtsList, filterStatus]);

  const doubtsCount = doubtsList?.length ?? 0;
  const openCount = (doubtsList ?? []).filter((d) => d.status === "open").length;
  const answeredCount = (doubtsList ?? []).filter((d) => d.status === "answered").length;

  if (metaLoading || doubtsLoading) {
    return <PageSkeleton />;
  }

  if (metaError) {
    return <ErrorState message={metaError} onRetry={reloadMeta} />;
  }

  if (!courses.length) {
    return (
      <>
        <PageHeader title="Doubts & Discussions" subtitle="Ask subject-matter questions directly to academic faculty" />
        <EmptyState
          icon={HelpCircle}
          title="No Active Courses Found"
          body="You need an active course enrollment to ask doubts. Explore our available courses to get started."
          action={<Button href="/my-courses">View My Courses</Button>}
        />
      </>
    );
  }

  return (
    <>
      <PageHeader
        title="Doubts & Discussions"
        subtitle="Get syllabus concepts, formulas, and mock questions clarified by expert faculty."
      />

      {(isBetaActive || isLive) && (
        <div className="mb-6 rounded-2xl border border-amber-500/30 bg-gradient-to-r from-amber-500/15 via-brand-500/10 to-amber-500/15 p-4 text-xs shadow-sm">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-start gap-3">
              <div className="grid size-9 shrink-0 place-items-center rounded-xl bg-amber-500/20 text-amber-700 dark:text-amber-300 ring-1 ring-amber-500/30">
                {isLive ? <CheckCircle2 className="size-5 text-emerald-600 dark:text-emerald-400" /> : <Sparkles className="size-5" />}
              </div>
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <span className={`rounded px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider ${
                    isLive ? "bg-emerald-500/20 text-emerald-800 dark:text-emerald-300" : "bg-amber-500/20 text-amber-900 dark:text-amber-200"
                  }`}>
                    {isLive ? "🟢 Approved & Live Platform-Wide" : "🧪 Beta Review Mode"}
                  </span>
                  <span className="font-semibold text-slate-900 dark:text-white">
                    {isLive ? "Doubts Module is Active for All Students" : "Admin Beta Review & Testing"}
                  </span>
                </div>
                <p className="mt-1 text-slate-600 dark:text-slate-300">
                  {liveSuccessMsg ? (
                    <strong className="text-emerald-700 dark:text-emerald-300">{liveSuccessMsg}</strong>
                  ) : isLive ? (
                    "This feature is live and fully integrated. Faculty and team members can view and reply to student tickets in the Admin Dashboard."
                  ) : (
                    "You are testing the Doubts module in Beta preview. Test raising doubts and replying, then approve and make it live in 1 click."
                  )}
                </p>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              {!isLive ? (
                <button
                  type="button"
                  onClick={handleApproveLive}
                  disabled={isApproving}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-500 disabled:opacity-50"
                >
                  <CheckCircle2 className="size-4" />
                  <span>{isApproving ? "Approving..." : "✅ Approve & Make Live (1-Click)"}</span>
                </button>
              ) : (
                <button
                  type="button"
                  onClick={() => handleToggleLive(false)}
                  disabled={isApproving}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-amber-600/20 px-3 py-2 text-xs font-semibold text-amber-900 transition hover:bg-amber-600/30 dark:text-amber-200 disabled:opacity-50"
                >
                  <span>Revert to Beta Testing</span>
                </button>
              )}

              <a
                href="https://api.mymerchantnavy.com/admin/doubts"
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-300/80 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
              >
                <span>Admin Dashboard</span>
                <ExternalLink className="size-3.5 text-slate-400" />
              </a>

              {isBetaActive && !isLive && (
                <button
                  type="button"
                  onClick={() => {
                    try {
                      localStorage.removeItem("mmn_beta_mode");
                    } catch {}
                    setIsBetaActive(false);
                  }}
                  className="rounded-xl px-2.5 py-2 text-xs text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white"
                >
                  Dismiss
                </button>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Tabs Switcher */}
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
        <div className="flex gap-2">
          <button
            onClick={() => {
              setActiveTab("ask");
              setSuccessMessage(null);
            }}
            className={`flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition ${
              activeTab === "ask"
                ? "bg-brand-600 text-white shadow-sm"
                : "bg-white text-slate-700 hover:bg-slate-50 border border-line"
            }`}
          >
            <PlusCircle className="size-4" />
            Raise a Doubt
          </button>
          <button
            onClick={() => setActiveTab("history")}
            className={`flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition ${
              activeTab === "history"
                ? "bg-brand-600 text-white shadow-sm"
                : "bg-white text-slate-700 hover:bg-slate-50 border border-line"
            }`}
          >
            <MessageSquare className="size-4" />
            My Doubts
            {doubtsCount > 0 && (
              <span
                className={`ml-1 rounded-full px-2 py-0.5 text-xs font-bold ${
                  activeTab === "history" ? "bg-white/20 text-white" : "bg-slate-100 text-slate-700"
                }`}
              >
                {doubtsCount}
              </span>
            )}
          </button>
        </div>

        {doubtsCount > 0 && (
          <div className="flex items-center gap-2 text-xs font-medium text-slate-500">
            <span className="inline-flex items-center gap-1.5 rounded-lg bg-amber-50 px-2.5 py-1 text-amber-700 font-semibold ring-1 ring-inset ring-amber-200/60">
              <span className="size-1.5 rounded-full bg-amber-500" />
              {openCount} Open
            </span>
            <span className="inline-flex items-center gap-1.5 rounded-lg bg-green-50 px-2.5 py-1 text-green-700 font-semibold ring-1 ring-inset ring-green-200/60">
              <span className="size-1.5 rounded-full bg-green-500" />
              {answeredCount} Answered
            </span>
          </div>
        )}
      </div>

      {successMessage && (
        <div className="mb-6 flex items-start gap-3 rounded-2xl border border-green-200 bg-green-50/90 p-4 text-green-800">
          <CheckCircle2 className="size-5 shrink-0 text-green-600 mt-0.5" />
          <div className="flex-1">
            <h4 className="font-bold text-green-900">Doubt Submitted!</h4>
            <p className="mt-0.5 text-sm">{successMessage}</p>
          </div>
          <button onClick={() => setSuccessMessage(null)} className="text-green-600 hover:text-green-800">
            <X className="size-4" />
          </button>
        </div>
      )}

      {activeTab === "ask" ? (
        /* ==================== RAISE A DOUBT FORM ==================== */
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
          <Card>
            <CardHeader
              title={
                <div className="flex items-center gap-2">
                  <Sparkles className="size-5 text-brand-600" />
                  <span>Ask a New Doubt</span>
                </div>
              }
            />
            <form onSubmit={handleSubmitDoubt} className="p-5 sm:p-6 space-y-5">
              {formError && (
                <div className="flex items-center gap-2 rounded-xl bg-red-50 p-3.5 text-sm font-medium text-red-700">
                  <AlertCircle className="size-4 shrink-0" />
                  <span>{formError}</span>
                </div>
              )}

              {/* Course Selection */}
              <Field label="Course" required hint="Select the enrolled course this doubt belongs to">
                <Select
                  value={selectedCourseId}
                  onChange={(e) => {
                    setSelectedCourseId(e.target.value);
                    setSelectedSubjectId("");
                    setSelectedTopicId("");
                    setSelectedSubtopic("");
                  }}
                  required
                >
                  <option value="">Select a course...</option>
                  {courses.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.title}
                    </option>
                  ))}
                </Select>
              </Field>

              {/* Subject Selection (Cascading) */}
              <Field label="Subject" required hint="Loaded dynamically from selected course">
                <Select
                  value={selectedSubjectId}
                  onChange={(e) => {
                    setSelectedSubjectId(e.target.value);
                    setSelectedTopicId("");
                    setSelectedSubtopic("");
                  }}
                  disabled={!selectedCourseId || !subjects.length}
                  required
                >
                  <option value="">
                    {!selectedCourseId ? "Select course first" : subjects.length ? "Select a subject..." : "No subjects available"}
                  </option>
                  {subjects.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.title}
                    </option>
                  ))}
                </Select>
              </Field>

              {/* Chapter Selection (Cascading & Formatted Chapter No + Name) */}
              <Field
                label="Chapter"
                hint="Formatted clearly as Chapter No + Name (e.g. 01 - Number System)"
              >
                <Select
                  value={selectedTopicId}
                  onChange={(e) => {
                    setSelectedTopicId(e.target.value);
                    setSelectedSubtopic("");
                  }}
                  disabled={!selectedSubjectId}
                >
                  <option value="">
                    {!selectedSubjectId
                      ? "Select subject first"
                      : topics.length
                      ? "Select a chapter (Optional, or leave for general subject doubt)..."
                      : "General Subject Doubt (No individual chapters)"}
                  </option>
                  {topics.map((t) => (
                    <option key={t.id} value={t.id}>
                      {t.formatted_name}
                    </option>
                  ))}
                </Select>
              </Field>

              {/* Auto-Extracted Topic / Sub-Topic Selector */}
              {selectedTopicId && (
                <Field
                  label="Topic / Sub-Topic (Auto-Extracted)"
                  hint="Automatically extracted from the selected chapter's materials, notes, and practice tests"
                >
                  <Select
                    value={selectedSubtopic}
                    onChange={(e) => setSelectedSubtopic(e.target.value)}
                  >
                    <option value="">General / Entire Chapter</option>
                    {subtopics.map((st) => (
                      <option key={st.id} value={st.title}>
                        {st.title}
                      </option>
                    ))}
                  </Select>
                </Field>
              )}

              {/* Doubt Description */}
              <Field
                label="Doubt Description"
                required
                hint="Clearly describe the question, formula, concept, or test question you need help with."
              >
                <textarea
                  value={questionText}
                  onChange={(e) => setQuestionText(e.target.value)}
                  rows={5}
                  placeholder="e.g. In kinematics chapter, why do we use v² = u² + 2as instead of v = u + at when time t is unknown? Could you please walk through question 14 step-by-step?"
                  className="w-full rounded-xl border border-line bg-white p-3.5 text-sm text-navy-900 placeholder:text-slate-400 outline-none transition focus:border-brand-500 focus:ring-4 focus:ring-brand-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:ring-brand-900/40"
                  required
                />
              </Field>

              {/* Attachment Upload */}
              <Field label="Attachment (Optional)" hint="Attach a screenshot, question photo, or PDF (up to 10MB)">
                <div className="flex flex-col sm:flex-row items-start sm:items-center gap-3">
                  <label className="flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                    <Paperclip className="size-4 text-slate-500" />
                    <span>Choose Image / Document</span>
                    <input
                      type="file"
                      accept="image/*,application/pdf"
                      onChange={handleFileChange}
                      className="hidden"
                    />
                  </label>

                  {attachmentFile && (
                    <div className="flex items-center gap-2 rounded-lg bg-brand-50 px-3 py-1.5 text-xs font-medium text-brand-800">
                      <FileText className="size-3.5 text-brand-600" />
                      <span className="max-w-[200px] truncate">{attachmentFile.name}</span>
                      <button
                        type="button"
                        onClick={() => setAttachmentFile(null)}
                        className="text-brand-500 hover:text-brand-800 ml-1"
                        aria-label="Remove attachment"
                      >
                        <X className="size-3.5" />
                      </button>
                    </div>
                  )}
                </div>
              </Field>

              <div className="pt-2">
                <Button type="submit" loading={isSubmitting} disabled={isSubmitting} className="w-full sm:w-auto">
                  <Send className="size-4 mr-2" />
                  Submit Doubt to Faculty
                </Button>
              </div>
            </form>
          </Card>

          {/* Guidelines Sidebar Card */}
          <div className="space-y-5">
            <Card className="bg-gradient-to-br from-brand-900 via-navy-900 to-navy-950 text-white p-5">
              <h3 className="font-bold text-base flex items-center gap-2 text-white">
                <HelpCircle className="size-5 text-brand-300" />
                How Doubts Work
              </h3>
              <ul className="mt-4 space-y-3 text-xs text-slate-300 leading-relaxed">
                <li className="flex items-start gap-2">
                  <span className="size-5 rounded-full bg-brand-500/30 text-brand-300 flex items-center justify-center font-bold text-[10px] shrink-0 mt-0.5">
                    1
                  </span>
                  <span>Select the exact Course, Subject, and Topic to route your question to the relevant faculty specialist.</span>
                </li>
                <li className="flex items-start gap-2">
                  <span className="size-5 rounded-full bg-brand-500/30 text-brand-300 flex items-center justify-center font-bold text-[10px] shrink-0 mt-0.5">
                    2
                  </span>
                  <span>Faculty typically replies within standard academic hours with step-by-step guidance.</span>
                </li>
                <li className="flex items-start gap-2">
                  <span className="size-5 rounded-full bg-brand-500/30 text-brand-300 flex items-center justify-center font-bold text-[10px] shrink-0 mt-0.5">
                    3
                  </span>
                  <span>You can ask follow-up questions inside the thread until the concept is 100% clear.</span>
                </li>
              </ul>
            </Card>
          </div>
        </div>
      ) : (
        /* ==================== MY DOUBTS HISTORY LIST ==================== */
        <div className="space-y-4">
          {doubtsCount > 0 && (
            <div className="flex items-center gap-2 mb-2">
              <span className="text-xs font-semibold text-slate-500 mr-1">Filter:</span>
              <button
                onClick={() => setFilterStatus("all")}
                className={`rounded-lg px-3 py-1 text-xs font-semibold transition ${
                  filterStatus === "all" ? "bg-navy-900 text-white" : "bg-white text-slate-600 border border-line"
                }`}
              >
                All ({doubtsCount})
              </button>
              <button
                onClick={() => setFilterStatus("open")}
                className={`rounded-lg px-3 py-1 text-xs font-semibold transition ${
                  filterStatus === "open" ? "bg-amber-600 text-white" : "bg-white text-slate-600 border border-line"
                }`}
              >
                Open ({openCount})
              </button>
              <button
                onClick={() => setFilterStatus("answered")}
                className={`rounded-lg px-3 py-1 text-xs font-semibold transition ${
                  filterStatus === "answered" ? "bg-green-600 text-white" : "bg-white text-slate-600 border border-line"
                }`}
              >
                Answered ({answeredCount})
              </button>
            </div>
          )}

          {filteredDoubts.length === 0 ? (
            <EmptyState
              icon={HelpCircle}
              title={filterStatus === "all" ? "No doubts asked yet" : `No ${filterStatus} doubts`}
              body="Have questions while solving mock tests or studying? Submit your doubt and get solutions from faculty."
              action={
                <Button onClick={() => setActiveTab("ask")} variant="primary">
                  Ask Your First Doubt
                </Button>
              }
            />
          ) : (
            <div className="space-y-3">
              {filteredDoubts.map((doubt) => {
                const isExpanded = expandedDoubtId === doubt.id;
                const replies = doubt.replies ?? [];
                const isReplying = Boolean(isReplyingMap[doubt.id]);

                return (
                  <Card key={doubt.id} className="overflow-hidden transition shadow-sm hover:border-slate-300">
                    {/* Header Summary Row */}
                    <div
                      onClick={() => setExpandedDoubtId(isExpanded ? null : doubt.id)}
                      className="flex cursor-pointer flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 sm:p-5 hover:bg-slate-50/60 transition"
                    >
                      <div className="space-y-1.5 min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <Badge tone={doubt.status === "answered" ? "green" : doubt.status === "closed" ? "slate" : "amber"}>
                            {doubt.status === "answered" ? "Answered" : doubt.status === "closed" ? "Closed" : "Open"}
                          </Badge>
                          <span className="rounded-md bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700">
                            {doubt.subject_title}
                          </span>
                          <span className="text-xs font-medium text-slate-500">
                            Topic: <strong className="text-navy-900">{doubt.formatted_topic}</strong>
                          </span>
                        </div>

                        <p className="text-sm font-medium text-slate-800 line-clamp-2">
                          {doubt.question_text}
                        </p>

                        <div className="flex items-center gap-3 text-[11px] text-slate-400">
                          <span className="flex items-center gap-1">
                            <Clock className="size-3" />
                            {timeAgo(doubt.created_at)}
                          </span>
                          <span>•</span>
                          <span>{doubt.course_title}</span>
                          {replies.length > 0 && (
                            <>
                              <span>•</span>
                              <span className="font-semibold text-brand-600">
                                {replies.length} {replies.length === 1 ? "response" : "responses"}
                              </span>
                            </>
                          )}
                        </div>
                      </div>

                      <div className="flex items-center gap-2 shrink-0 self-end sm:self-center">
                        <span className="text-xs font-semibold text-brand-600 flex items-center gap-1">
                          {isExpanded ? "Hide Discussion" : "View Discussion"}
                          {isExpanded ? <ChevronUp className="size-4" /> : <ChevronDown className="size-4" />}
                        </span>
                      </div>
                    </div>

                    {/* Expandable Conversation Thread */}
                    {isExpanded && (
                      <div className="border-t border-line bg-slate-50/50 p-4 sm:p-6 space-y-4">
                        {/* Original Question Card */}
                        <div className="rounded-xl border border-amber-200 bg-amber-50/60 p-4 space-y-2">
                          <div className="flex items-center justify-between text-xs font-bold text-amber-800">
                            <span>Your Question</span>
                            <span className="font-normal text-amber-700">{timeAgo(doubt.created_at)}</span>
                          </div>
                          <p className="text-sm text-slate-900 whitespace-pre-wrap leading-relaxed">{doubt.question_text}</p>
                          {doubt.attachment_url && (
                            <div className="pt-2">
                              <a
                                href={doubt.attachment_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-50"
                              >
                                <Paperclip className="size-3.5" />
                                View Attached File
                              </a>
                            </div>
                          )}
                        </div>

                        {/* Thread Replies */}
                        {replies.length > 0 ? (
                          <div className="space-y-3 pt-2">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                              Discussion Thread ({replies.length})
                            </h4>
                            <div className="space-y-2.5">
                              {replies.map((reply) => {
                                const isFaculty = reply.sender_role === "admin";
                                return (
                                  <div
                                    key={reply.id}
                                    className={`rounded-xl border p-4 text-xs sm:text-sm leading-relaxed ${
                                      isFaculty
                                        ? "border-brand-200 bg-white ml-2 sm:ml-4 shadow-sm"
                                        : "border-slate-200 bg-slate-100/70 mr-2 sm:mr-4"
                                    }`}
                                  >
                                    <div className="flex items-center justify-between mb-1.5">
                                      <span
                                        className={`font-bold flex items-center gap-1.5 ${
                                          isFaculty ? "text-brand-700" : "text-navy-900"
                                        }`}
                                      >
                                        {isFaculty && <CheckCircle2 className="size-4 text-brand-600" />}
                                        {isFaculty ? `${reply.sender_name} (Faculty)` : "You"}
                                      </span>
                                      <span className="text-[11px] text-slate-400">{timeAgo(reply.created_at)}</span>
                                    </div>
                                    <p className="whitespace-pre-wrap text-slate-800">{reply.message}</p>
                                    {reply.attachment_url && (
                                      <div className="pt-2">
                                        <a
                                          href={reply.attachment_url}
                                          target="_blank"
                                          rel="noopener noreferrer"
                                          className="inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:underline"
                                        >
                                          <Paperclip className="size-3" />
                                          View Attachment
                                        </a>
                                      </div>
                                    )}
                                  </div>
                                );
                              })}
                            </div>
                          </div>
                        ) : (
                          <div className="rounded-xl border border-dashed border-slate-200 bg-white p-4 text-center text-xs text-slate-500">
                            Faculty has received your doubt and is reviewing it. You will see their answer here.
                          </div>
                        )}

                        {/* Follow-up Reply Box */}
                        {doubt.status !== "closed" && (
                          <div className="pt-3 border-t border-line">
                            <h5 className="text-xs font-semibold text-slate-700 mb-2">
                              Have a follow-up question or need further clarification?
                            </h5>
                            <div className="space-y-2">
                              <textarea
                                value={replyTextMap[doubt.id] ?? ""}
                                onChange={(e) =>
                                  setReplyTextMap((prev) => ({ ...prev, [doubt.id]: e.target.value }))
                                }
                                rows={3}
                                placeholder="Write your follow-up message to the faculty..."
                                className="w-full rounded-xl border border-line bg-white p-3 text-xs sm:text-sm text-navy-900 placeholder:text-slate-400 outline-none focus:border-brand-500 focus:ring-4 focus:ring-brand-100"
                              />

                              <div className="flex flex-wrap items-center justify-between gap-2">
                                <label className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                                  <Paperclip className="size-3.5 text-slate-400" />
                                  <span>{replyFileMap[doubt.id]?.name ?? "Attach file (Optional)"}</span>
                                  <input
                                    type="file"
                                    accept="image/*,application/pdf"
                                    onChange={(e) => {
                                      const f = e.target.files?.[0] ?? null;
                                      setReplyFileMap((prev) => ({ ...prev, [doubt.id]: f }));
                                    }}
                                    className="hidden"
                                  />
                                </label>

                                <Button
                                  size="sm"
                                  onClick={() => handleSendReply(doubt.id)}
                                  loading={isReplying}
                                  disabled={isReplying || !replyTextMap[doubt.id]?.trim()}
                                >
                                  <Send className="size-3.5 mr-1" />
                                  Send Follow-up
                                </Button>
                              </div>
                            </div>
                          </div>
                        )}
                      </div>
                    )}
                  </Card>
                );
              })}
            </div>
          )}
        </div>
      )}
    </>
  );
}
