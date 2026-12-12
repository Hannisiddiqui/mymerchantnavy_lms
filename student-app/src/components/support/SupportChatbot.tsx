"use client";

import { useEffect, useState, useRef, useCallback, memo } from "react";
import { usePathname, useRouter } from "next/navigation";
import {
  X,
  Send,
  RotateCcw,
  Sparkles,
  Bell,
  BellOff,
  Headphones,
  Maximize2,
  Minimize2,
  MoreHorizontal,
  MessageCircle,
  ExternalLink,
  ArrowRight,
  Copy,
  Check,
  ThumbsUp,
  ThumbsDown,
  Mic,
  MicOff,
  Volume2,
  VolumeX,
  BookOpen,
  ClipboardCheck,
  PlusCircle,
  Compass,
} from "lucide-react";
import { apiBaseUrl, tokenStore } from "@/lib/api/client";
import * as api from "@/lib/api";

interface ChatMessage {
  id: string;
  sender: "ai" | "student" | "admin";
  senderName?: string;
  text: string;
  time: string;
  suggestedFollowups?: string[];
  isWhatsAppAction?: boolean;
  isStreaming?: boolean;
  feedback?: "up" | "down";
}

// Quick access categories for one-tap student exploration
const QUICK_CATEGORY_PILLS = [
  { label: "🎯 IMU-CET 2026", query: "What is the IMU-CET 2026 syllabus, exam pattern, and negative marking scheme?" },
  { label: "⚓ DNS Sponsorship", query: "Explain the DNS Sponsorship process and leading shipping companies like Anglo, Synergy, Fleet." },
  { label: "❓ Ask Course Doubt", query: "I have a doubt in my course lesson or syllabus. Can our faculty help me solve it?" },
  { label: "⚠️ Question Error Report", query: "I found an issue with a question or calculation in a mock test. How can I get it verified by the team?" },
  { label: "👁️ 6/6 Eyesight Rules", query: "What are the official DG Shipping eyesight and color vision rules for Deck vs Engine?" },
  { label: "💰 Maritime Salaries", query: "What are the starting salaries and rank progression in Merchant Navy (Trainee to Captain)?" },
  { label: "📝 Mock Tests", query: "How do I take chapter-wise and full-length IMU-CET mock tests in this LMS?" },
  { label: "🎓 College Fees", query: "What are the course fees for IMU Campuses, Tolani, AMET, GEIMS, and IMI Noida?" },
  { label: "💬 WhatsApp Counselor", query: "WhatsApp" },
];

/**
 * Rich Markdown Text Formatter
 * Accurately parses bold (**text**), italics (*text*), inline code (`code`),
 * hyperlinks, subheadings (###), structured bullet points (•, -, *), and numbered lists (1., 2.).
 */
const FormattedMarkdown = memo(function FormattedMarkdown({ text }: { text: string }) {
  if (!text) return null;

  // Split lines into structured blocks
  const rawLines = text.split("\n");
  const elements: React.ReactNode[] = [];
  let currentList: { type: "bullet" | "number"; items: { num?: string; content: string }[] } | null = null;

  const flushList = (keyPrefix: string) => {
    if (!currentList) return;
    if (currentList.type === "bullet") {
      elements.push(
        <ul key={`${keyPrefix}-bullet`} className="my-1.5 space-y-1 pl-1">
          {currentList.items.map((it, idx) => (
            <li key={idx} className="flex items-start gap-2 text-[12.5px] sm:text-[13px] leading-relaxed text-slate-800 dark:text-slate-200">
              <span className="size-1.5 rounded-full bg-sky-500 mt-2 shrink-0 shadow-xs" />
              <span className="flex-1">{renderInlineMarkdown(it.content)}</span>
            </li>
          ))}
        </ul>
      );
    } else {
      elements.push(
        <ol key={`${keyPrefix}-numbered`} className="my-1.5 space-y-1 pl-1">
          {currentList.items.map((it, idx) => (
            <li key={idx} className="flex items-start gap-2 text-[12.5px] sm:text-[13px] leading-relaxed text-slate-800 dark:text-slate-200">
              <span className="inline-flex size-4.5 items-center justify-center rounded-full bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300 text-[10px] font-bold shrink-0 mt-0.5">
                {it.num || idx + 1}
              </span>
              <span className="flex-1">{renderInlineMarkdown(it.content)}</span>
            </li>
          ))}
        </ol>
      );
    }
    currentList = null;
  };

  rawLines.forEach((line, lineIdx) => {
    const trimmed = line.trim();

    if (!trimmed) {
      flushList(`flush-${lineIdx}`);
      return;
    }

    // Heading 3 or 2
    if (trimmed.startsWith("### ") || trimmed.startsWith("## ")) {
      flushList(`head-${lineIdx}`);
      const headingText = trimmed.replace(/^#{2,3}\s+/, "");
      elements.push(
        <h4
          key={`h-${lineIdx}`}
          className="font-bold text-slate-900 dark:text-slate-100 mt-2.5 mb-1 text-[13px] sm:text-sm flex items-center gap-1.5 tracking-tight border-b border-slate-100 dark:border-slate-800 pb-0.5"
        >
          <span className="size-1.5 rounded-full bg-sky-500" />
          <span>{renderInlineMarkdown(headingText)}</span>
        </h4>
      );
      return;
    }

    // Bullet item (•, -, *)
    const bulletMatch = trimmed.match(/^([•\-\*])\s+(.+)$/);
    if (bulletMatch) {
      if (currentList && currentList.type !== "bullet") {
        flushList(`switch-${lineIdx}`);
      }
      if (!currentList) {
        currentList = { type: "bullet", items: [] };
      }
      currentList.items.push({ content: bulletMatch[2] });
      return;
    }

    // Numbered item (1., 2., etc.)
    const numberMatch = trimmed.match(/^(\d+)[\.\)]\s+(.+)$/);
    if (numberMatch) {
      if (currentList && currentList.type !== "number") {
        flushList(`switch-num-${lineIdx}`);
      }
      if (!currentList) {
        currentList = { type: "number", items: [] };
      }
      currentList.items.push({ num: numberMatch[1], content: numberMatch[2] });
      return;
    }

    // Regular line / paragraph
    flushList(`p-${lineIdx}`);
    elements.push(
      <p
        key={`p-${lineIdx}`}
        className="text-[12.5px] sm:text-[13px] leading-relaxed text-slate-800 dark:text-slate-200 mb-1.5 last:mb-0"
      >
        {renderInlineMarkdown(trimmed)}
      </p>
    );
  });

  flushList("end");

  return <div className="space-y-1">{elements}</div>;
});

/**
 * Parses inline formatting: **bold**, *italic*, `code`, and links
 */
function renderInlineMarkdown(raw: string, depth = 0): React.ReactNode {
  // Pattern matches markdown links [text](url), **bold**, *italic*, `code`, raw http urls, or email addresses
  const regex = /(\[[^\]]+\]\([^\)]+\)|\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`|https?:\/\/[^\s\)]+|[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/g;
  const parts = raw.split(regex);

  return parts.map((part, index) => {
    if (!part) return null;

    if (part.startsWith("[") && part.includes("](") && part.endsWith(")")) {
      const match = part.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
      if (match) {
        return (
          <a
            key={index}
            href={match[2]}
            target="_blank"
            rel="noopener noreferrer"
            className="text-sky-600 hover:text-sky-800 dark:text-sky-400 dark:hover:text-sky-300 underline font-medium inline-flex items-center gap-0.5"
          >
            {match[1]}
            <ExternalLink className="size-3 inline shrink-0" />
          </a>
        );
      }
    }
    if (part.startsWith("**") && part.endsWith("**") && part.length >= 4) {
      const inner = part.slice(2, -2);
      return (
        <strong key={index} className="font-semibold text-slate-950 dark:text-white">
          {depth < 2 ? renderInlineMarkdown(inner, depth + 1) : inner}
        </strong>
      );
    }
    if (part.startsWith("*") && part.endsWith("*") && part.length >= 2) {
      const inner = part.slice(1, -1);
      return (
        <em key={index} className="italic text-slate-700 dark:text-slate-300">
          {depth < 2 ? renderInlineMarkdown(inner, depth + 1) : inner}
        </em>
      );
    }
    if (part.startsWith("`") && part.endsWith("`") && part.length >= 2) {
      return (
        <code
          key={index}
          className="rounded bg-sky-50 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 px-1 py-0.5 text-[11px] font-mono border border-sky-100 dark:border-sky-900/40"
        >
          {part.slice(1, -1)}
        </code>
      );
    }
    if (part.startsWith("http://") || part.startsWith("https://")) {
      return (
        <a
          key={index}
          href={part}
          target="_blank"
          rel="noopener noreferrer"
          className="text-sky-600 hover:text-sky-800 dark:text-sky-400 dark:hover:text-sky-300 underline font-medium inline-flex items-center gap-0.5 break-all"
        >
          {part}
          <ExternalLink className="size-3 inline shrink-0" />
        </a>
      );
    }
    if (/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(part)) {
      return (
        <a
          key={index}
          href={`mailto:${part}`}
          className="text-sky-600 hover:text-sky-800 dark:text-sky-400 dark:hover:text-sky-300 underline font-medium"
        >
          {part}
        </a>
      );
    }

    return <span key={index}>{part}</span>;
  });
}

/**
 * Typewriter Streaming Component:
 * Characters appear with realistic streaming pace for the newest AI response.
 * Students can click anywhere on the bubble to skip instantly to completion.
 */
function TypewriterMessage({
  text,
  isStreaming = false,
  onComplete,
}: {
  text: string;
  isStreaming?: boolean;
  onComplete?: () => void;
}) {
  const [displayedChars, setDisplayedChars] = useState(isStreaming ? 0 : text.length);

  useEffect(() => {
    if (!isStreaming) {
      setDisplayedChars(text.length);
      return;
    }

    // Dynamic pace: 3-6 characters per tick so messages take max 1.5 seconds to complete
    const step = Math.max(2, Math.ceil(text.length / 45));
    const interval = setInterval(() => {
      setDisplayedChars((prev) => {
        const next = prev + step;
        if (next >= text.length) {
          clearInterval(interval);
          onComplete?.();
          return text.length;
        }
        return next;
      });
    }, 16);

    return () => clearInterval(interval);
  }, [text, isStreaming, onComplete]);

  const isStillTyping = isStreaming && displayedChars < text.length;
  const currentSlice = isStillTyping ? text.slice(0, displayedChars) : text;

  return (
    <div
      onClick={() => {
        if (isStillTyping) {
          setDisplayedChars(text.length);
          onComplete?.();
        }
      }}
      className="cursor-pointer"
      title={isStillTyping ? "Click to reveal full answer instantly" : undefined}
    >
      <FormattedMarkdown text={currentSlice} />
      {isStillTyping && (
        <span className="inline-block w-1.5 h-3.5 bg-sky-500 ml-1 rounded-xs animate-pulse align-middle" />
      )}
    </div>
  );
}

export function SupportChatbot() {
  const pathname = usePathname();
  const router = useRouter();

  const [isOpen, setIsOpen] = useState(false);
  const [isExpanded, setIsExpanded] = useState(false);
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  const [chatMode, setChatMode] = useState<"ai" | "admin">("ai");
  const [botEnabled, setBotEnabled] = useState(true);

  // Dynamic branding & AI settings
  const [headerTitle, setHeaderTitle] = useState("Support Assistant");
  const [showBranding, setShowBranding] = useState(true);
  const [brandingText, setBrandingText] = useState("Official My Merchant Navy Support");
  const [counselorWhatsApp, setCounselorWhatsApp] = useState("919717410573");

  // Sound chime toggle (persisted in localStorage)
  const [soundEnabled, setSoundEnabled] = useState<boolean>(() => {
    if (typeof window !== "undefined") {
      const saved = localStorage.getItem("mmn_chat_sound_enabled");
      return saved !== null ? saved === "true" : true;
    }
    return true;
  });

  // User Profile
  const [studentName, setStudentName] = useState("Student");
  const [studentEmail, setStudentEmail] = useState("");
  const [studentPhone, setStudentPhone] = useState("");

  // Input & message states
  const [inputText, setInputText] = useState("");
  const [isSending, setIsSending] = useState(false);
  const [aiMessages, setAiMessages] = useState<ChatMessage[]>([]);
  const [adminMessages, setAdminMessages] = useState<ChatMessage[]>([]);
  const [activeQueryId, setActiveQueryId] = useState<number | null>(null);
  const [unreadCount, setUnreadCount] = useState(0);
  const [facultyAnswers, setFacultyAnswers] = useState<any[]>([]);
  const [showFacultyAnswers, setShowFacultyAnswers] = useState(false);

  // UI Interactive States
  const [copiedId, setCopiedId] = useState<string | null>(null);
  const [speakingId, setSpeakingId] = useState<string | null>(null);
  const [isListening, setIsListening] = useState(false);

  const scrollRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const knownMsgIds = useRef<Set<string>>(new Set());
  const recognitionRef = useRef<any>(null);

  // Web Audio chime
  const playChime = useCallback(() => {
    if (!soundEnabled) return;
    try {
      const AudioCtx = window.AudioContext || (window as any).webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = "sine";
      osc.frequency.setValueAtTime(587.33, ctx.currentTime);
      osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.12);
      gain.gain.setValueAtTime(0.12, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.3);
    } catch { }
  }, [soundEnabled]);

  const toggleSound = () => {
    const next = !soundEnabled;
    setSoundEnabled(next);
    if (typeof window !== "undefined") {
      localStorage.setItem("mmn_chat_sound_enabled", String(next));
    }
    if (next) playChime();
  };

  // Close on Escape key
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape" && isOpen) {
        setIsOpen(false);
        setIsMenuOpen(false);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [isOpen]);

  // Load public config & white-label branding
  useEffect(() => {
    fetch(`${apiBaseUrl()}/support/config`)
      .then((res) => (res.ok ? res.json() : null))
      .then((data) => {
        const bot = data?.data?.chatbot;
        if (bot) {
          if (typeof bot.enabled === "boolean") setBotEnabled(bot.enabled);
          if (bot.name || bot.header_title) setHeaderTitle(bot.name || bot.header_title);
          if (typeof bot.show_branding === "boolean") setShowBranding(bot.show_branding);
          if (bot.branding_text) setBrandingText(bot.branding_text);
          if (bot.support_whatsapp_number) {
            setCounselorWhatsApp(bot.support_whatsapp_number.replace(/\D/g, ""));
          }
          if (bot.provider === "custom_script" && bot.custom_embed_code && typeof window !== "undefined") {
            const scriptId = "mmn-custom-chatbot-script";
            if (!document.getElementById(scriptId)) {
              const div = document.createElement("div");
              div.id = scriptId;
              div.innerHTML = bot.custom_embed_code;
              document.body.appendChild(div);
              div.querySelectorAll("script").forEach((oldScript) => {
                const newScript = document.createElement("script");
                Array.from(oldScript.attributes).forEach((attr) => newScript.setAttribute(attr.name, attr.value));
                newScript.appendChild(document.createTextNode(oldScript.innerHTML));
                oldScript.parentNode?.replaceChild(newScript, oldScript);
              });
            }
          }
        }
      })
      .catch(() => { });
  }, []);

  // Load user profile (only when a token exists)
  useEffect(() => {
    if (!tokenStore.get()) return;
    api.profile.getMe()
      .then((me) => {
        if (me) {
          if (me.name) setStudentName(me.name);
          if (me.email) setStudentEmail(me.email);
          if (me.phone) setStudentPhone(me.phone);
        }
      })
      .catch(() => {
        try {
          const stored = localStorage.getItem("mmn_user");
          if (stored) {
            const u = JSON.parse(stored);
            if (u.name) setStudentName(u.name);
            if (u.email) setStudentEmail(u.email);
            if (u.phone) setStudentPhone(u.phone);
          }
        } catch { }
      });
  }, []);

  // Reset conversation to fresh state
  const handleStartNewChat = useCallback(() => {
    if (chatMode === "ai") {
      setAiMessages([
        {
          id: `init-${Date.now()}`,
          sender: "ai",
          senderName: headerTitle,
          text: `Hello ${studentName !== "Student" ? studentName : ""}! 👋 I am your **My Merchant Navy Support Assistant**.\n\nAsk me anything about **IMU-CET 2026, DNS Sponsorships, DG Shipping Eyesight Rules, Pass Packages, or Maritime Salaries**. You can also connect directly with our academic counselors on WhatsApp!`,
          time: new Date().toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }),
          suggestedFollowups: [
            "🎯 IMU-CET 2026 Syllabus & Pattern",
            "⚓ DNS Sponsorship Process",
            "👁️ DG Shipping 6/6 Eyesight Rules",
            "💰 Merchant Navy Rank-Wise Salaries",
            "💬 Chat with Counselor on WhatsApp",
          ],
        },
      ]);
    } else {
      setAdminMessages([]);
    }
  }, [chatMode, headerTitle, studentName]);

  // Launch direct WhatsApp conversation with pre-filled context
  const handleOpenWhatsApp = useCallback((customMsg?: string) => {
    const cleanPhone = counselorWhatsApp || "919717410573";
    const greeting = customMsg
      ? customMsg
      : `Hello My Merchant Navy Counselor, I am ${studentName} (${studentEmail || studentPhone || "Student"}). I need guidance regarding my maritime courses and sponsorship preparation.`;
    const waUrl = `https://wa.me/${cleanPhone}?text=${encodeURIComponent(greeting)}`;
    window.open(waUrl, "_blank");

    // Silently notify the portal support desk so the team has record in admin
    try {
      const headers: Record<string, string> = { "Content-Type": "application/json" };
      const token = tokenStore.get();
      if (token) headers["Authorization"] = `Bearer ${token}`;
      fetch(`${apiBaseUrl()}/support/query`, {
        method: "POST",
        headers,
        body: JSON.stringify({
          name: studentName,
          email: studentEmail || "student@mymerchantnavy.com",
          phone: studentPhone || cleanPhone,
          category: "WhatsApp Counselor Request",
          channel: "whatsapp_click",
          message: greeting,
        }),
      }).catch(() => { });
    } catch { }
  }, [counselorWhatsApp, studentName, studentEmail, studentPhone]);

  // Copy message to clipboard
  const handleCopyMessage = useCallback((id: string, text: string) => {
    if (typeof navigator !== "undefined" && navigator.clipboard) {
      navigator.clipboard.writeText(text);
      setCopiedId(id);
      setTimeout(() => setCopiedId(null), 2000);
    }
  }, []);

  // Text to Speech
  const handleSpeakText = useCallback((id: string, text: string) => {
    if (typeof window === "undefined" || !("speechSynthesis" in window)) return;

    if (speakingId === id) {
      window.speechSynthesis.cancel();
      setSpeakingId(null);
      return;
    }

    window.speechSynthesis.cancel();
    // Clean markdown before speaking
    const clean = text.replace(/[*_#`\[\]]/g, "").replace(/https?:\/\/\S+/g, "");
    const utterance = new SpeechSynthesisUtterance(clean);
    utterance.rate = 1.0;
    utterance.pitch = 1.0;
    utterance.onend = () => setSpeakingId(null);
    utterance.onerror = () => setSpeakingId(null);

    setSpeakingId(id);
    window.speechSynthesis.speak(utterance);
  }, [speakingId]);

  // Thumbs feedback
  const handleFeedback = useCallback((id: string, rating: "up" | "down") => {
    setAiMessages((prev) =>
      prev.map((m) => (m.id === id ? { ...m, feedback: m.feedback === rating ? undefined : rating } : m))
    );
  }, []);

  // Voice Speech Recognition
  const toggleSpeechRecognition = useCallback(() => {
    if (typeof window === "undefined") return;
    const SpeechRecognition = (window as any).SpeechRecognition || (window as any).webkitSpeechRecognition;

    if (!SpeechRecognition) {
      alert("Voice input is not supported in this browser. Please use Google Chrome or Edge.");
      return;
    }

    if (isListening && recognitionRef.current) {
      recognitionRef.current.stop();
      setIsListening(false);
      return;
    }

    try {
      const recognition = new SpeechRecognition();
      recognition.continuous = false;
      recognition.interimResults = true;
      recognition.lang = "en-IN";

      recognition.onstart = () => setIsListening(true);
      recognition.onresult = (event: any) => {
        const transcript = Array.from(event.results)
          .map((r: any) => r[0].transcript)
          .join("");
        setInputText(transcript);
      };
      recognition.onerror = () => setIsListening(false);
      recognition.onend = () => setIsListening(false);

      recognitionRef.current = recognition;
      recognition.start();
    } catch {
      setIsListening(false);
    }
  }, [isListening]);

  // Initialize AI greeting
  useEffect(() => {
    if (aiMessages.length === 0) {
      handleStartNewChat();
    }
  }, [aiMessages.length, handleStartNewChat]);

  // Auto-scroll on new messages
  useEffect(() => {
    if (scrollRef.current) {
      scrollRef.current.scrollTop = scrollRef.current.scrollHeight;
    }
  }, [aiMessages, adminMessages, isSending, chatMode]);

  // Focus input on open or mode switch
  useEffect(() => {
    if (isOpen) {
      setTimeout(() => inputRef.current?.focus(), 150);
    }
  }, [isOpen, chatMode]);

  // Real-time synchronization with Super Admin Support Desk
  const syncAdminThread = useCallback(async () => {
    try {
      const headers: Record<string, string> = { Accept: "application/json" };
      const token = tokenStore.get();
      if (token) headers["Authorization"] = `Bearer ${token}`;

      const params = studentEmail ? `?email=${encodeURIComponent(studentEmail)}` : "";
      const res = await fetch(`${apiBaseUrl()}/support/my-queries${params}`, { headers });
      if (!res.ok) return;
      const resData = await res.json();
      const queries = resData?.data;
      if (!Array.isArray(queries) || queries.length === 0) return;

      const answered = queries.filter((q: any) => Boolean(q.admin_reply));
      setFacultyAnswers(answered);

      const latest = queries[0];
      if (latest && !activeQueryId) {
        setActiveQueryId(latest.id);
      }

      let hasNewAdminReply = false;
      const newTurns: ChatMessage[] = [];

      queries.slice(0, 3).reverse().forEach((q: any) => {
        const threadList = Array.isArray(q.thread) && q.thread.length > 0
          ? q.thread
          : [
            ...(q.message ? [{ sender: "student", name: q.name || studentName, text: q.message, time: "" }] : []),
            ...(q.admin_reply ? [{ sender: "admin", name: "Academic Counselor", text: q.admin_reply, time: "" }] : []),
          ];

        threadList.forEach((t: any, idx: number) => {
          const key = `sync-${q.id}-${idx}-${(t.text || "").slice(0, 20)}`;
          if (!knownMsgIds.current.has(key)) {
            knownMsgIds.current.add(key);
            if (t.sender === "admin") hasNewAdminReply = true;
            newTurns.push({
              id: key,
              sender: t.sender === "admin" ? "admin" : "student",
              senderName: t.sender === "admin" ? (t.name || "Academic Counselor") : (t.name || studentName),
              text: t.text || "",
              time: t.time || new Date().toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }),
            });
          }
        });
      });

      if (newTurns.length > 0) {
        setAdminMessages((prev) => {
          const seen = new Set(prev.map((m) => m.id));
          const toAdd = newTurns.filter((m) => !seen.has(m.id));
          return [...prev, ...toAdd];
        });
      }

      if (hasNewAdminReply) {
        playChime();
        if (chatMode !== "admin" || !isOpen) {
          setUnreadCount((c) => c + 1);
        }
      }
    } catch { }
  }, [studentEmail, studentName, activeQueryId, chatMode, isOpen, playChime]);

  // Poll for admin messages every 3.5 seconds while open, or every 15s while closed
  useEffect(() => {
    syncAdminThread();
    const interval = setInterval(syncAdminThread, isOpen ? 3500 : 15000);
    return () => clearInterval(interval);
  }, [isOpen, syncAdminThread]);

  // Clear unread on opening Admin tab
  useEffect(() => {
    if (isOpen && chatMode === "admin") {
      setUnreadCount(0);
    }
  }, [isOpen, chatMode]);

  // Don't show in active mock test attempt or if disabled in Admin
  const isInsideTest = pathname.includes("/attempt") || (pathname.includes("/mock-tests/") && pathname.endsWith("/test"));
  if (isInsideTest || !botEnabled) return null;

  // Send message handler (either to AI or to Super Admin)
  async function handleSend(customText?: string) {
    const text = (customText || inputText).trim();
    if (!text || isSending) return;

    // Check if user is asking for WhatsApp explicitly
    if (text.toLowerCase() === "whatsapp" || text.toLowerCase().includes("chat with counselor")) {
      handleOpenWhatsApp();
      setInputText("");
      return;
    }

    setInputText("");
    const nowTime = new Date().toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });

    if (chatMode === "ai") {
      // AI ASSISTANT CHAT
      const userMsg: ChatMessage = {
        id: `usr-${Date.now()}`,
        sender: "student",
        senderName: studentName,
        text,
        time: nowTime,
      };
      const updatedHistory = [...aiMessages, userMsg];
      setAiMessages(updatedHistory);
      setIsSending(true);

      try {
        const headers: Record<string, string> = {
          "Content-Type": "application/json",
          Accept: "application/json",
        };
        const token = tokenStore.get();
        if (token) headers["Authorization"] = `Bearer ${token}`;

        const res = await fetch(`${apiBaseUrl()}/support/chat`, {
          method: "POST",
          headers,
          body: JSON.stringify({
            message: text,
            history: updatedHistory.slice(-4).map((m) => ({ sender: m.sender, text: m.text })),
          }),
        });
        const data = await res.json();
        if (res.ok && data.ok) {
          const isWaRecommended = (data.reply || "").toLowerCase().includes("whatsapp") || (data.reply || "").toLowerCase().includes("counselor");
          setAiMessages((prev) => [
            ...prev,
            {
              id: `ai-${Date.now()}`,
              sender: "ai",
              senderName: headerTitle,
              text: data.reply,
              time: data.timestamp || nowTime,
              suggestedFollowups: data.suggested_followups,
              isWhatsAppAction: isWaRecommended,
              isStreaming: true, // Trigger typewriter animation
            },
          ]);
          playChime();
        } else {
          throw new Error();
        }
      } catch {
        setAiMessages((prev) => [
          ...prev,
          {
            id: `err-${Date.now()}`,
            sender: "ai",
            senderName: headerTitle,
            text: "I couldn't load that answer right now. You can chat directly with our senior counselor on WhatsApp anytime for instant assistance!",
            time: nowTime,
            suggestedFollowups: ["Chat with Counselor on WhatsApp"],
            isWhatsAppAction: true,
            isStreaming: false,
          },
        ]);
      } finally {
        setIsSending(false);
      }
    } else {
      // LIVE COUNSELOR DESK CHAT
      const localId = `wa-usr-${Date.now()}`;
      knownMsgIds.current.add(localId);

      setAdminMessages((prev) => [
        ...prev,
        { id: localId, sender: "student", senderName: studentName, text, time: nowTime },
      ]);
      setIsSending(true);

      try {
        const headers: Record<string, string> = { "Content-Type": "application/json" };
        const token = tokenStore.get();
        if (token) headers["Authorization"] = `Bearer ${token}`;

        const res = await fetch(`${apiBaseUrl()}/support/query`, {
          method: "POST",
          headers,
          body: JSON.stringify({
            query_id: activeQueryId || undefined,
            name: studentName,
            email: studentEmail || "student@mymerchantnavy.com",
            phone: studentPhone || counselorWhatsApp,
            category: "Live Portal Support",
            channel: "live_chat",
            message: text,
          }),
        });
        const data = await res.json();
        if (res.ok && data.query_id) {
          setActiveQueryId(data.query_id);
        }
      } catch {
      } finally {
        setIsSending(false);
      }
    }
  }

  // Smart Context Action buttons based on AI response keywords
  const renderSmartDeepLinks = (text: string) => {
    const lower = text.toLowerCase();
    const actions: { label: string; icon: any; onClick: () => void }[] = [];

    if (lower.includes("mock test") || lower.includes("practice test") || lower.includes("exam pattern")) {
      actions.push({
        label: "Start Mock Tests",
        icon: ClipboardCheck,
        onClick: () => {
          setIsOpen(false);
          router.push("/mock-tests");
        },
      });
    }

    if (lower.includes("course") || lower.includes("curriculum") || lower.includes("lesson") || lower.includes("foundation")) {
      actions.push({
        label: "My Courses",
        icon: BookOpen,
        onClick: () => {
          setIsOpen(false);
          router.push("/my-courses");
        },
      });
    }

    if (lower.includes("eligibility") || lower.includes("eyesight") || lower.includes("pcm marks")) {
      actions.push({
        label: "Check Eligibility",
        icon: Compass,
        onClick: () => {
          window.open("https://mymerchantnavy.com/tools/eligibility-checker", "_blank");
        },
      });
    }

    if (actions.length === 0) return null;

    return (
      <div className="flex flex-wrap gap-2 pt-2">
        {actions.map((act, i) => {
          const Icon = act.icon;
          return (
            <button
              key={i}
              type="button"
              onClick={act.onClick}
              className="inline-flex items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50/80 px-2.5 py-1 text-[11px] font-bold text-sky-900 shadow-2xs hover:bg-sky-100 hover:border-sky-300 active:scale-95 transition dark:bg-sky-950/40 dark:border-sky-800/60 dark:text-sky-200 dark:hover:bg-sky-900/50"
            >
              <Icon className="size-3.5 text-sky-600 dark:text-sky-400" />
              <span>{act.label} &rarr;</span>
            </button>
          );
        })}
      </div>
    );
  };

  return (
    <>
      {/* Floating Minimalist Launcher Button */}
      <div className="fixed bottom-5 right-5 z-40">
        {!isOpen && (
          <button
            type="button"
            onClick={() => setIsOpen(true)}
            className="group relative flex items-center gap-2.5 rounded-full bg-[#0A192F] px-4 py-2.5 text-white shadow-2xl hover:bg-[#112240] hover:scale-105 active:scale-95 transition-all border border-slate-700/60 dark:bg-white dark:text-black dark:border-slate-300"
            aria-label="Open Support Assistant"
          >
            <div className="relative flex size-7 items-center justify-center rounded-full bg-white/10 dark:bg-black/10 p-1 ring-1 ring-white/20 overflow-hidden shrink-0">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src="/brand/logo-mark.png" alt="My Merchant Navy" className="size-5 object-contain" />
              <span className="absolute -top-0.5 -right-0.5 size-2 rounded-full bg-emerald-400 ring-2 ring-[#0A192F] dark:ring-white animate-pulse" />
            </div>
            <div className="flex flex-col text-left">
              <span className="text-xs sm:text-sm font-bold tracking-tight leading-tight">{headerTitle}</span>
              <span className="text-[10px] text-sky-300/90 dark:text-sky-700 font-semibold leading-tight">My Merchant Navy</span>
            </div>

            {/* Unread reply badge */}
            {unreadCount > 0 && (
              <span className="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-rose-600 text-[10px] font-bold text-white shadow-md ring-2 ring-white animate-bounce">
                {unreadCount}
              </span>
            )}
          </button>
        )}
      </div>

      {/* Clean High-Contrast Tawk / PW Style Chatbot Card */}
      {isOpen && (
        <div
          className={`fixed inset-x-3 bottom-3 z-50 flex flex-col bg-white sm:inset-auto sm:bottom-5 sm:right-5 ${isExpanded ? "sm:w-[560px] sm:h-[720px]" : "sm:w-[410px] sm:h-[610px]"
            } max-w-[calc(100vw-1.5rem)] max-h-[calc(100vh-2rem)] rounded-2xl border border-slate-200 shadow-[0_24px_60px_rgba(11,30,61,0.28)] overflow-hidden dark:bg-slate-900 dark:border-slate-700 transition-all duration-200`}
        >
          {/* Clean High-Contrast tawk.to Style Header */}
          <div className="relative flex items-center justify-between bg-gradient-to-r from-[#03a84e] to-[#059669] px-4 py-3 text-white shrink-0">
            <div className="flex items-center gap-2.5 min-w-0">
              <div className="relative flex size-8 items-center justify-center rounded-full bg-white p-1 shadow-xs shrink-0">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src="/brand/logo-mark.png" alt="My Merchant Navy" className="size-5 object-contain" />
                <span className="absolute -bottom-0.5 -right-0.5 size-2.5 rounded-full bg-emerald-300 ring-2 ring-[#03a84e]" />
              </div>
              <div className="min-w-0">
                <div className="flex items-center gap-1.5">
                  <span className="text-[13.5px] font-bold tracking-tight text-white truncate">
                    {chatMode === "ai" ? headerTitle : "Live Counselor"}
                  </span>
                </div>
                <p className="text-[11px] font-medium text-emerald-50 truncate">
                  {chatMode === "ai" ? "● Online • Instant Maritime AI & Support" : "● Online • Replies in < 2 mins"}
                </p>
              </div>
            </div>

            <div className="relative flex items-center gap-1 shrink-0">
              <button
                type="button"
                onClick={() => setIsExpanded(!isExpanded)}
                className="flex size-7.5 items-center justify-center rounded-full text-blue-100 hover:bg-white/15 hover:text-white active:scale-95 transition"
                title={isExpanded ? "Standard size" : "Expand window"}
                aria-label="Toggle Size"
              >
                {isExpanded ? <Minimize2 className="size-3.5" /> : <Maximize2 className="size-3.5" />}
              </button>

              <button
                type="button"
                onClick={() => setIsMenuOpen(!isMenuOpen)}
                className="flex size-7.5 items-center justify-center rounded-full text-blue-100 hover:bg-white/15 hover:text-white active:scale-95 transition"
                title="Options"
                aria-label="Options"
              >
                <MoreHorizontal className="size-4" />
              </button>

              {isMenuOpen && (
                <div className="absolute right-0 top-9 z-50 w-52 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl text-xs font-medium text-slate-800 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-100">
                  <button
                    type="button"
                    onClick={() => {
                      handleOpenWhatsApp();
                      setIsMenuOpen(false);
                    }}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 hover:bg-emerald-50 text-emerald-700 font-semibold text-left transition dark:hover:bg-emerald-950/30 dark:text-emerald-300"
                  >
                    <MessageCircle className="size-3.5 text-emerald-600" />
                    <span>Open WhatsApp</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      toggleSound();
                      setIsMenuOpen(false);
                    }}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-left transition"
                  >
                    {soundEnabled ? <Bell className="size-3.5 text-amber-500" /> : <BellOff className="size-3.5 text-slate-400" />}
                    <span>{soundEnabled ? "Mute notification sound" : "Enable notification sound"}</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      handleStartNewChat();
                      setIsMenuOpen(false);
                    }}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 hover:bg-rose-50 text-rose-600 text-left transition dark:hover:bg-rose-950/30"
                  >
                    <RotateCcw className="size-3.5" />
                    <span>Clear chat &amp; restart</span>
                  </button>
                </div>
              )}

              <button
                type="button"
                onClick={() => {
                  setIsOpen(false);
                  setIsMenuOpen(false);
                }}
                className="flex size-7.5 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25 active:scale-95 transition"
                aria-label="Close Chat"
                title="Close"
              >
                <X className="size-4 stroke-[2.25]" />
              </button>
            </div>
          </div>

          {/* Minimalistic Tawk.to-style Mode Switcher + Quick WhatsApp */}
          <div className="flex items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/80 px-3 py-2 dark:border-slate-800 dark:bg-slate-900/90 shrink-0">
            <div className="flex items-center rounded-lg bg-slate-200/70 p-0.5 dark:bg-slate-800">
              <button
                type="button"
                onClick={() => setChatMode("ai")}
                className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-[11px] font-semibold transition ${
                  chatMode === "ai"
                    ? "bg-white text-slate-900 shadow-2xs dark:bg-slate-700 dark:text-white"
                    : "text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200"
                }`}
              >
                <Sparkles className="size-3 text-sky-600 dark:text-sky-400" />
                <span>AI Assistant</span>
              </button>
              <button
                type="button"
                onClick={() => {
                  setChatMode("admin");
                  setUnreadCount(0);
                }}
                className={`relative inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-[11px] font-semibold transition ${
                  chatMode === "admin"
                    ? "bg-white text-slate-900 shadow-2xs dark:bg-slate-700 dark:text-white"
                    : "text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200"
                }`}
              >
                <Headphones className="size-3 text-emerald-600 dark:text-emerald-400" />
                <span>1-on-1 Counselor</span>
                {unreadCount > 0 && chatMode !== "admin" && (
                  <span className="size-1.5 rounded-full bg-rose-500 animate-pulse" />
                )}
              </button>
            </div>

            <button
              type="button"
              onClick={() => handleOpenWhatsApp()}
              className="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50/90 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 active:scale-95 transition whitespace-nowrap dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300"
              title="Chat on WhatsApp"
            >
              <MessageCircle className="size-3 shrink-0" />
              <span>WhatsApp</span>
            </button>
          </div>

          {/* Message Stream (Clean Tawk.to-style white canvas) */}
          <div ref={scrollRef} className="flex-1 overflow-y-auto p-4 space-y-4 text-xs sm:text-sm bg-white dark:bg-slate-950">
            {/* Faculty Answers Notification Banner if any */}
            {facultyAnswers.length > 0 && (
              <div className="rounded-2xl border border-emerald-200/90 bg-emerald-50/80 p-3 shadow-2xs dark:border-emerald-900/40 dark:bg-emerald-950/30">
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-1.5 text-xs font-bold text-emerald-900 dark:text-emerald-300">
                    <span className="size-2 rounded-full bg-emerald-500 animate-pulse" />
                    <span>Faculty Doubts Answered ({facultyAnswers.length})</span>
                  </span>
                  <button
                    type="button"
                    onClick={() => setShowFacultyAnswers(!showFacultyAnswers)}
                    className="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 underline dark:text-emerald-400"
                  >
                    {showFacultyAnswers ? "Collapse" : "View Answers"}
                  </button>
                </div>
                {showFacultyAnswers && (
                  <div className="mt-2.5 space-y-2 pt-2 border-t border-emerald-200/60 dark:border-emerald-900/40">
                    {facultyAnswers.slice(0, 3).map((fa: any) => (
                      <div key={fa.id} className="rounded-xl bg-white dark:bg-slate-800 p-2.5 text-xs border border-emerald-100 dark:border-slate-700 shadow-2xs">
                        <div className="text-[10px] font-bold text-slate-500 uppercase">{fa.category} • You asked:</div>
                        <p className="text-slate-700 dark:text-slate-300 italic text-[11px] line-clamp-2">"{fa.message}"</p>
                        <div className="pt-1.5 mt-1 border-t border-slate-100 dark:border-slate-700 text-emerald-950 dark:text-emerald-300 font-medium">
                          <span className="font-bold text-emerald-700 dark:text-emerald-400">Faculty Reply: </span>
                          {fa.admin_reply}
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            )}

            {chatMode === "admin" && adminMessages.length === 0 && (
              <div className="rounded-xl border border-slate-200/80 bg-slate-50/80 p-3.5 text-center space-y-2 dark:border-slate-800 dark:bg-slate-900/60">
                <div className="mx-auto flex size-9 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                  <Headphones className="size-4.5" />
                </div>
                <p className="text-xs font-semibold text-slate-900 dark:text-slate-100">
                  1-on-1 Counselor Live Chat
                </p>
                <p className="text-[11.5px] leading-relaxed text-slate-600 dark:text-slate-400">
                  Send your message below to connect directly with our academic counselor right here—no need to leave for WhatsApp.
                </p>
              </div>
            )}

            {(chatMode === "ai" ? aiMessages : adminMessages).map((msg, msgIndex) => {
              const isStudent = msg.sender === "student";
              const isLastAi = !isStudent && msgIndex === (chatMode === "ai" ? aiMessages.length - 1 : adminMessages.length - 1);

              return (
                <div key={msg.id} className="space-y-1.5">
                  {isStudent ? (
                    /* User Bubble with Student Name Display */
                    <div className="flex flex-col items-end animate-in fade-in">
                      <div className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 pr-2 mb-1">
                        {msg.senderName || studentName}
                      </div>
                      <div className="bg-[#0A192F] text-white rounded-[22px] rounded-br-[4px] px-4 py-3 text-[13px] sm:text-sm leading-relaxed max-w-[84%] shadow-xs font-normal whitespace-pre-wrap dark:bg-slate-800 dark:text-slate-100">
                        {msg.text}
                      </div>
                      <div className="text-[10px] text-slate-400 pr-2 mt-1">
                        {msg.time}
                      </div>
                    </div>
                  ) : (
                    /* AI Agent / Counselor Message */
                    <div className="flex items-start gap-2.5 animate-in fade-in max-w-[94%]">
                      <div className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#0A192F] p-1 overflow-hidden ring-1 ring-slate-200 dark:ring-slate-700 mt-0.5 shadow-xs">
                        {/* eslint-disable-next-line @next/next/no-img-element */}
                        <img src="/brand/logo-mark.png" alt="My Merchant Navy" className="size-5 object-contain" />
                      </div>
                      <div className="space-y-1.5 flex-1 min-w-0">
                        <div className="flex items-center gap-2">
                          <span className="text-[11.5px] font-semibold text-slate-900 dark:text-slate-100">
                            {msg.senderName || (chatMode === "ai" ? headerTitle : "Academic Counselor")}
                          </span>
                          <span className="text-[10px] text-slate-400">{msg.time}</span>
                        </div>

                        {/* Rich Formatted / Typewriter Animated Body */}
                        <div className="rounded-2xl rounded-tl-xs bg-slate-50/80 dark:bg-slate-800/70 border border-slate-100 dark:border-slate-800 p-3 text-[13px] sm:text-sm leading-relaxed text-slate-800 dark:text-slate-100 shadow-2xs">
                          {isLastAi && msg.isStreaming ? (
                            <TypewriterMessage
                              text={msg.text}
                              isStreaming={true}
                              onComplete={() => {
                                setAiMessages((prev) =>
                                  prev.map((m) => (m.id === msg.id ? { ...m, isStreaming: false } : m))
                                );
                              }}
                            />
                          ) : (
                            <FormattedMarkdown text={msg.text} />
                          )}

                          {/* Smart Deep-Link Action Cards */}
                          {renderSmartDeepLinks(msg.text)}

                          {/* Direct 1-on-1 Counselor & WhatsApp Action Row */}
                          {msg.isWhatsAppAction && (
                            <div className="flex flex-wrap items-center gap-2 pt-2">
                              <button
                                type="button"
                                onClick={() => {
                                  setChatMode("admin");
                                  setUnreadCount(0);
                                }}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-[#0B1E3D] hover:bg-[#143466] text-white px-3 py-1.5 text-[11.5px] font-semibold shadow-xs active:scale-95 transition whitespace-nowrap"
                              >
                                <Headphones className="size-3.5 shrink-0" />
                                <span>Chat 1-on-1 with Counselor &rarr;</span>
                              </button>
                              <button
                                type="button"
                                onClick={() => handleOpenWhatsApp()}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 px-2.5 py-1.5 text-[11.5px] font-semibold active:scale-95 transition whitespace-nowrap dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300"
                              >
                                <MessageCircle className="size-3.5 shrink-0" />
                                <span>WhatsApp</span>
                                <ExternalLink className="size-3 shrink-0" />
                              </button>
                            </div>
                          )}

                          {/* Interaction Toolbar: Copy, Text-To-Speech, Feedback */}
                          <div className="flex items-center justify-between pt-2.5 mt-2 border-t border-slate-200/60 dark:border-slate-700/60 text-slate-400">
                            <div className="flex items-center gap-1">
                              {/* Copy message button */}
                              <button
                                type="button"
                                onClick={() => handleCopyMessage(msg.id, msg.text)}
                                className="flex items-center gap-1 rounded-md px-1.5 py-1 text-[11px] font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 active:scale-95 transition dark:text-slate-400 dark:hover:text-white dark:hover:bg-slate-700"
                                title="Copy answer"
                              >
                                {copiedId === msg.id ? (
                                  <>
                                    <Check className="size-3 text-emerald-600" />
                                    <span className="text-[10px] text-emerald-600 font-bold">Copied</span>
                                  </>
                                ) : (
                                  <>
                                    <Copy className="size-3" />
                                    <span className="text-[10px]">Copy</span>
                                  </>
                                )}
                              </button>

                              {/* Text to Speech Read Aloud button */}
                              <button
                                type="button"
                                onClick={() => handleSpeakText(msg.id, msg.text)}
                                className={`flex items-center gap-1 rounded-md px-1.5 py-1 text-[11px] font-medium transition active:scale-95 ${speakingId === msg.id
                                  ? "text-sky-600 bg-sky-50 dark:bg-sky-950/50"
                                  : "text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 dark:text-slate-400 dark:hover:text-white dark:hover:bg-slate-700"
                                  }`}
                                title={speakingId === msg.id ? "Stop reading" : "Read aloud"}
                              >
                                {speakingId === msg.id ? <VolumeX className="size-3 text-sky-600" /> : <Volume2 className="size-3" />}
                                <span className="text-[10px]">{speakingId === msg.id ? "Stop" : "Listen"}</span>
                              </button>
                            </div>

                            {/* Helpful / Not Helpful thumbs */}
                            <div className="flex items-center gap-1">
                              <span className="text-[10px] text-slate-400 mr-1 hidden sm:inline">Helpful?</span>
                              <button
                                type="button"
                                onClick={() => handleFeedback(msg.id, "up")}
                                className={`p-1 rounded hover:bg-slate-200/60 active:scale-95 transition ${msg.feedback === "up" ? "text-emerald-600 bg-emerald-50 dark:bg-emerald-950/40" : "text-slate-400 hover:text-slate-600"
                                  }`}
                                title="Helpful"
                              >
                                <ThumbsUp className="size-3" />
                              </button>
                              <button
                                type="button"
                                onClick={() => handleFeedback(msg.id, "down")}
                                className={`p-1 rounded hover:bg-slate-200/60 active:scale-95 transition ${msg.feedback === "down" ? "text-rose-600 bg-rose-50 dark:bg-rose-950/40" : "text-slate-400 hover:text-slate-600"
                                  }`}
                                title="Not helpful"
                              >
                                <ThumbsDown className="size-3" />
                              </button>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  )}

                  {/* Follow-up question chips */}
                  {!isStudent && msg.suggestedFollowups && msg.suggestedFollowups.length > 0 && (
                    <div className="flex flex-wrap gap-1.5 pl-9.5 pt-1">
                      {msg.suggestedFollowups.map((topic, i) => (
                        <button
                          key={i}
                          type="button"
                          onClick={() => {
                            if (topic.toLowerCase().includes("whatsapp") || topic.toLowerCase().includes("counselor")) {
                              handleOpenWhatsApp();
                            } else {
                              handleSend(topic);
                            }
                          }}
                          className="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-700 shadow-2xs hover:border-slate-400 hover:bg-slate-50 active:scale-95 transition dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-700"
                        >
                          {topic}
                        </button>
                      ))}
                    </div>
                  )}
                </div>
              );
            })}

            {/* Modern 3-Dot Bouncing Typing Animation Wave */}
            {isSending && (
              <div className="flex items-start gap-2.5 max-w-[85%] animate-in fade-in">
                <div className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#0A192F] p-1 overflow-hidden ring-1 ring-slate-200 dark:ring-slate-700 mt-0.5 shadow-xs">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src="/brand/logo-mark.png" alt="MMN" className="size-5 object-contain" />
                </div>
                <div className="bg-slate-100 dark:bg-slate-800 rounded-2xl rounded-tl-xs px-3.5 py-2.5 flex items-center gap-1.5 shadow-xs">
                  <span className="size-2 rounded-full bg-sky-500 animate-bounce" style={{ animationDelay: "0ms" }} />
                  <span className="size-2 rounded-full bg-sky-500 animate-bounce" style={{ animationDelay: "150ms" }} />
                  <span className="size-2 rounded-full bg-sky-500 animate-bounce" style={{ animationDelay: "300ms" }} />
                  <span className="ml-2 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                    {chatMode === "ai" ? "Support Assistant is searching maritime database..." : "Delivering to counselor..."}
                  </span>
                </div>
              </div>
            )}
          </div>

          {/* Bottom Sleek Floating Pill Input with Speech Recognition */}
          <div className="border-t border-slate-100 bg-white p-3 dark:border-slate-800 dark:bg-slate-900 shrink-0">
            <form
              onSubmit={(e) => {
                e.preventDefault();
                handleSend();
              }}
              className="flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50/70 px-3.5 py-1.5 focus-within:bg-white focus-within:border-slate-400 transition dark:border-slate-700 dark:bg-slate-800/80 dark:focus-within:bg-slate-800"
            >
              <input
                ref={inputRef}
                type="text"
                value={inputText}
                onChange={(e) => setInputText(e.target.value)}
                placeholder={
                  isListening
                    ? "Listening... Speak your question now..."
                    : chatMode === "ai"
                      ? "Ask Support Assistant (e.g. IMU-CET, DNS, fees)..."
                      : "Message counselor directly..."
                }
                disabled={isSending}
                className="flex-1 bg-transparent py-1.5 text-xs sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none dark:text-white"
              />

              {/* Microphone Speech to Text Button */}
              <button
                type="button"
                onClick={toggleSpeechRecognition}
                className={`flex size-7.5 shrink-0 items-center justify-center rounded-full transition active:scale-95 ${isListening
                  ? "bg-rose-500 text-white animate-pulse shadow-md"
                  : "text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 dark:hover:text-slate-200 dark:hover:bg-slate-700"
                  }`}
                title={isListening ? "Listening... (Click to stop)" : "Speak your question (Voice Input)"}
                aria-label="Toggle voice input"
              >
                {isListening ? <MicOff className="size-3.5" /> : <Mic className="size-3.5" />}
              </button>

              {/* Send Button */}
              <button
                type="submit"
                disabled={!inputText.trim() || isSending}
                className="flex size-7.5 shrink-0 items-center justify-center rounded-full bg-[#0A192F] text-white shadow-xs hover:bg-[#112240] active:scale-95 disabled:opacity-30 transition dark:bg-white dark:text-black"
                aria-label="Send"
              >
                <Send className="size-3.5" />
              </button>
            </form>

            {/* Custom White-Label Branding Badge */}
            {showBranding && (
              <div className="mt-2 text-[10.5px] text-slate-500 dark:text-slate-400 text-center font-medium select-none tracking-wide flex items-center justify-center gap-1.5">
                <span className="text-sky-600 dark:text-sky-400">⚓</span>
                <span>{brandingText}</span>
              </div>
            )}
          </div>
        </div>
      )}
    </>
  );
}
