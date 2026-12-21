"use client";

import { useEffect, useMemo, useState } from "react";
import {
  AlertCircle,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  HelpCircle,
  MessageSquare,
  Paperclip,
  PlusCircle,
  Send,
  X,
} from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { timeAgo } from "@/lib/utils";
import type { DoubtCourse, DoubtItem, DoubtReply } from "@/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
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

  const textarea =
    "w-full rounded-xl border border-line bg-white p-3.5 text-sm text-navy-900 placeholder:text-slate-400 outline-none transition focus:border-brand-500 focus:ring-4 focus:ring-brand-100";
  const pill = (active: boolean) =>
    `inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition ${
      active ? "bg-navy-900 text-white shadow-sm dark:bg-brand-600" : "text-slate-600 hover:bg-slate-100"
    }`;

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader title="Doubts" subtitle="Ask your faculty. Answers appear here." />

      <div className="mb-5 inline-flex rounded-full border border-line bg-white p-1">
        <button
          type="button"
          onClick={() => {
            setActiveTab("ask");
            setSuccessMessage(null);
          }}
          className={pill(activeTab === "ask")}
        >
          <PlusCircle className="size-4" />
          Ask a doubt
        </button>
        <button type="button" onClick={() => setActiveTab("history")} className={pill(activeTab === "history")}>
          <MessageSquare className="size-4" />
          My doubts{doubtsCount > 0 ? ` (${doubtsCount})` : ""}
        </button>
      </div>

      {successMessage && (
        <div role="status" className="mb-5 flex items-center gap-3 rounded-2xl border border-green-200 bg-green-50 p-4 text-sm font-medium text-green-800">
          <CheckCircle2 className="size-5 shrink-0 text-green-600" />
          <p className="flex-1">{successMessage}</p>
          <button type="button" onClick={() => setSuccessMessage(null)} aria-label="Dismiss" className="text-green-600 hover:text-green-800">
            <X className="size-4" />
          </button>
        </div>
      )}

      {activeTab === "ask" ? (
        <Card className="shadow-sm">
          <form onSubmit={handleSubmitDoubt} className="space-y-5 p-5 sm:p-7">
            {formError && (
              <div role="alert" className="flex items-center gap-2 rounded-xl bg-red-50 p-3.5 text-sm font-medium text-red-700">
                <AlertCircle className="size-4 shrink-0" />
                <span>{formError}</span>
              </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Course" required>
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
                  <option value="">Select a course</option>
                  {courses.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.title}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field label="Subject" required>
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
                  <option value="">{!selectedCourseId ? "Select course first" : subjects.length ? "Select a subject" : "No subjects yet"}</option>
                  {subjects.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.title}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field label="Chapter">
                <Select
                  value={selectedTopicId}
                  onChange={(e) => {
                    setSelectedTopicId(e.target.value);
                    setSelectedSubtopic("");
                  }}
                  disabled={!selectedSubjectId}
                >
                  <option value="">{selectedSubjectId ? "Any chapter" : "Select subject first"}</option>
                  {topics.map((t) => (
                    <option key={t.id} value={t.id}>
                      {t.formatted_name}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field label="Topic">
                <Select value={selectedSubtopic} onChange={(e) => setSelectedSubtopic(e.target.value)} disabled={!selectedTopicId}>
                  <option value="">{selectedTopicId ? "Whole chapter" : "Select chapter first"}</option>
                  {subtopics.map((st) => (
                    <option key={st.id} value={st.title}>
                      {st.title}
                    </option>
                  ))}
                </Select>
              </Field>
            </div>

            <Field label="Your question" required>
              <textarea
                value={questionText}
                onChange={(e) => setQuestionText(e.target.value)}
                rows={6}
                placeholder="Type your question. Mention the test and question number if it is from a mock test."
                className={textarea}
                required
              />
            </Field>

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
              <div className="flex min-w-0 items-center gap-2">
                <label className="flex cursor-pointer items-center gap-2 rounded-full border border-line px-4 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50">
                  <Paperclip className="size-4" />
                  <span className="max-w-[180px] truncate">{attachmentFile ? attachmentFile.name : "Add photo or PDF"}</span>
                  <input type="file" accept="image/*,application/pdf" onChange={handleFileChange} className="sr-only" />
                </label>
                {attachmentFile && (
                  <button type="button" onClick={() => setAttachmentFile(null)} aria-label="Remove attachment" className="text-slate-400 hover:text-red-600">
                    <X className="size-4" />
                  </button>
                )}
              </div>
              <Button type="submit" loading={isSubmitting} disabled={isSubmitting}>
                <Send className="size-4" />
                Send doubt
              </Button>
            </div>
          </form>
        </Card>
      ) : (
        <div className="space-y-3">
          {doubtsCount > 0 && (
            <div className="flex flex-wrap gap-2 text-xs font-semibold">
              {(
                [
                  ["all", `All ${doubtsCount}`],
                  ["open", `Waiting ${openCount}`],
                  ["answered", `Answered ${answeredCount}`],
                ] as const
              ).map(([value, label]) => (
                <button
                  key={value}
                  type="button"
                  onClick={() => setFilterStatus(value)}
                  className={`rounded-full border px-3 py-1.5 transition ${
                    filterStatus === value ? "border-brand-600 bg-brand-50 text-brand-700" : "border-line bg-white text-slate-600"
                  }`}
                >
                  {label}
                </button>
              ))}
            </div>
          )}

          {filteredDoubts.length === 0 ? (
            <EmptyState
              icon={HelpCircle}
              title={filterStatus === "all" ? "No doubts yet" : "Nothing here"}
              body="Stuck on a question while studying? Ask your faculty."
              action={<Button onClick={() => setActiveTab("ask")}>Ask a doubt</Button>}
            />
          ) : (
            filteredDoubts.map((doubt) => {
              const isExpanded = expandedDoubtId === doubt.id;
              const replies = doubt.replies ?? [];
              const thread = [
                { id: 0, sender_role: "student", sender_name: "You", message: doubt.question_text, attachment_url: doubt.attachment_url, created_at: doubt.created_at },
                ...replies,
              ];

              return (
                <Card key={doubt.id} className="overflow-hidden shadow-sm">
                  <button
                    type="button"
                    onClick={() => setExpandedDoubtId(isExpanded ? null : doubt.id)}
                    aria-expanded={isExpanded}
                    className="flex w-full items-start gap-3 p-4 text-left transition hover:bg-slate-50 sm:p-5"
                  >
                    <span className="min-w-0 flex-1">
                      <span className="block text-sm font-semibold text-navy-900 line-clamp-2">{doubt.question_text}</span>
                      <span className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                        <Badge tone={doubt.status === "answered" ? "green" : doubt.status === "closed" ? "slate" : "amber"}>
                          {doubt.status === "answered" ? "Answered" : doubt.status === "closed" ? "Closed" : "Waiting"}
                        </Badge>
                        <span>{doubt.subject_title}</span>
                        <span>·</span>
                        <span>{timeAgo(doubt.created_at)}</span>
                      </span>
                    </span>
                    {isExpanded ? <ChevronUp className="size-4 shrink-0 text-slate-400" /> : <ChevronDown className="size-4 shrink-0 text-slate-400" />}
                  </button>

                  {isExpanded && (
                    <div className="space-y-3 border-t border-line p-4 sm:p-5">
                      {thread.map((m) => {
                        const faculty = m.sender_role === "admin";
                        return (
                          <div key={m.id} className={`flex ${faculty ? "justify-start" : "justify-end"}`}>
                            <div
                              className={`max-w-[85%] rounded-2xl px-4 py-2.5 text-sm ${
                                faculty ? "rounded-bl-md bg-slate-100 text-slate-700" : "rounded-br-md bg-brand-600 text-white"
                              }`}
                            >
                              <p className={`text-[11px] font-semibold ${faculty ? "text-brand-700" : "text-white/75"}`}>
                                {faculty ? `${m.sender_name} · Faculty` : "You"} · {timeAgo(m.created_at)}
                              </p>
                              <p className="mt-0.5 whitespace-pre-wrap break-words leading-relaxed">{m.message}</p>
                              {m.attachment_url && (
                                <a href={m.attachment_url} target="_blank" rel="noopener noreferrer" className="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold underline">
                                  <Paperclip className="size-3" /> Attachment
                                </a>
                              )}
                            </div>
                          </div>
                        );
                      })}

                      {doubt.status !== "closed" && (
                        <div className="flex items-end gap-2 border-t border-line pt-3">
                          <label className="grid size-10 shrink-0 cursor-pointer place-items-center rounded-full border border-line text-slate-500 hover:bg-slate-50" title={replyFileMap[doubt.id]?.name ?? "Attach a file"}>
                            <Paperclip className={`size-4 ${replyFileMap[doubt.id] ? "text-brand-600" : ""}`} />
                            <input
                              type="file"
                              accept="image/*,application/pdf"
                              aria-label="Attach a file"
                              onChange={(e) => {
                                const f = e.target.files?.[0] ?? null;
                                setReplyFileMap((prev) => ({ ...prev, [doubt.id]: f }));
                              }}
                              className="sr-only"
                            />
                          </label>
                          <textarea
                            value={replyTextMap[doubt.id] ?? ""}
                            onChange={(e) => setReplyTextMap((prev) => ({ ...prev, [doubt.id]: e.target.value }))}
                            rows={1}
                            aria-label="Follow-up message"
                            placeholder={replyFileMap[doubt.id]?.name ? `Attached: ${replyFileMap[doubt.id]?.name}` : "Write a follow-up"}
                            className={textarea}
                          />
                          <Button
                            onClick={() => handleSendReply(doubt.id)}
                            loading={Boolean(isReplyingMap[doubt.id])}
                            disabled={!replyTextMap[doubt.id]?.trim()}
                            aria-label="Send follow-up"
                          >
                            <Send className="size-4" />
                          </Button>
                        </div>
                      )}
                    </div>
                  )}
                </Card>
              );
            })
          )}
        </div>
      )}
    </div>
  );
}
