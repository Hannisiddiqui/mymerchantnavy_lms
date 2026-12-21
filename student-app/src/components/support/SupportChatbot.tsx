"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { usePathname } from "next/navigation";
import { ArrowLeft, MessageCircle, Send, UserRound, X } from "lucide-react";
import { apiBaseUrl, tokenStore } from "@/lib/api/client";
import * as api from "@/lib/api";

/** Chat bubble: instant answers first, then a one-to-one chat with the team (Admin > Support Queries) or WhatsApp. */

interface Message {
  mine: boolean;
  name: string;
  text: string;
}
interface Guest {
  name: string;
  email: string;
  chats: Record<string, string>; // chat id -> key, so a visitor can read only their own chats
}
interface Query {
  id: number;
  thread?: { sender: string; name?: string; text?: string }[];
}

const GUEST_KEY = "mmn_chat_guest";
const SEEN_KEY = "mmn_chat_seen";
const SUGGESTIONS = ["Am I eligible for DNS?", "IMU-CET syllabus and pattern", "How do I take a mock test?"];

function readGuest(): Guest {
  try {
    return { name: "", email: "", chats: {}, ...JSON.parse(localStorage.getItem(GUEST_KEY) ?? "{}") };
  } catch {
    return { name: "", email: "", chats: {} };
  }
}

async function call<T>(path: string, body?: unknown): Promise<T> {
  const token = tokenStore.get();
  const res = await fetch(`${apiBaseUrl()}${path}`, {
    method: body ? "POST" : "GET",
    headers: {
      Accept: "application/json",
      ...(body ? { "Content-Type": "application/json" } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  if (!res.ok) throw new Error(String(res.status));
  return res.json();
}

/** **bold** and web/mail links only; everything else stays plain text. */
function rich(text: string) {
  const plain = text.replace(/`/g, "").replace(/^[ \t]*[*-][ \t]+/gm, "• ").replace(/^#{1,4}[ \t]+/gm, "");
  return plain.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\((?:https?:|mailto:)[^)\s]+\)|https?:\/\/[^\s)]+)/g).map((part, i) => {
    if (part.startsWith("**")) return <strong key={i}>{part.slice(2, -2)}</strong>;
    const link = part.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
    const href = link?.[2] ?? (part.startsWith("http") ? part : null);
    return href ? (
      <a key={i} href={href} target="_blank" rel="noopener noreferrer" className="break-all font-medium underline">
        {link?.[1] ?? part}
      </a>
    ) : (
      part
    );
  });
}

export function SupportChatbot() {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const [human, setHuman] = useState(false);
  const [enabled, setEnabled] = useState(true);
  const [title, setTitle] = useState("My Merchant Navy");
  const [welcome, setWelcome] = useState("Hi! Ask me anything about courses, mock tests or your Merchant Navy preparation.");
  const [whatsapp, setWhatsapp] = useState("");
  const [me, setMe] = useState<{ name: string; email: string; phone: string } | null>(null);
  const [guest, setGuest] = useState<Guest>({ name: "", email: "", chats: {} });
  const [bot, setBot] = useState<Message[]>([]);
  const [team, setTeam] = useState<Message[]>([]);
  const [chatId, setChatId] = useState<number | null>(null);
  const [seen, setSeen] = useState(0);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const scroll = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setGuest(readGuest());
    setSeen(Number(localStorage.getItem(SEEN_KEY) ?? 0));
    call<{ data?: { support_whatsapp_number?: string; chatbot?: Record<string, unknown> } }>("/support/config")
      .then(({ data }) => {
        const c = data?.chatbot ?? {};
        setWhatsapp(String(data?.support_whatsapp_number ?? "").replace(/\D/g, ""));
        if (c.enabled === false) setEnabled(false);
        if (typeof c.name === "string" && c.name) setTitle(c.name);
        if (typeof c.welcome_message === "string" && c.welcome_message) setWelcome(c.welcome_message);
        // An outside chat tool (tawk.to and the like) pasted in Admin > Chatbot replaces this widget.
        if (c.provider === "custom_script" && typeof c.custom_embed_code === "string" && c.custom_embed_code) {
          setEnabled(false);
          if (document.getElementById("mmn-custom-chat")) return;
          const holder = document.createElement("div");
          holder.id = "mmn-custom-chat";
          holder.innerHTML = c.custom_embed_code;
          document.body.appendChild(holder);
          holder.querySelectorAll("script").forEach((old) => {
            const script = document.createElement("script");
            Array.from(old.attributes).forEach((a) => script.setAttribute(a.name, a.value));
            script.text = old.text;
            old.replaceWith(script);
          });
        }
      })
      .catch(() => {});
    if (tokenStore.get()) {
      api.profile
        .getMe()
        .then((u) => u && setMe({ name: u.name ?? "", email: u.email ?? "", phone: u.phone ?? "" }))
        .catch(() => {});
    }
  }, []);

  const sync = useCallback(async () => {
    const chats = Object.entries(readGuest().chats)
      .slice(-10)
      .map(([id, key]) => `${id}.${key}`)
      .join(",");
    if (!tokenStore.get() && !chats) return;
    try {
      const { data } = await call<{ data: Query[] }>(`/support/my-queries?chats=${chats}`);
      const list = [...data].sort((a, b) => a.id - b.id);
      setChatId(list.at(-1)?.id ?? null);
      setTeam(
        list.flatMap((q) =>
          (q.thread ?? []).map((t) => ({ mine: t.sender !== "admin", name: t.sender === "admin" ? (t.name ?? "Team") : "You", text: t.text ?? "" })),
        ),
      );
    } catch {
      // the next poll tries again
    }
  }, []);

  useEffect(() => {
    sync();
    const timer = setInterval(sync, open && human ? 4000 : 30000);
    return () => clearInterval(timer);
  }, [sync, open, human]);

  const replies = team.filter((m) => !m.mine).length;
  const unread = Math.max(0, replies - seen);

  useEffect(() => {
    if (open && human && replies !== seen) {
      setSeen(replies);
      localStorage.setItem(SEEN_KEY, String(replies));
    }
  }, [open, human, replies, seen]);

  useEffect(() => {
    scroll.current?.scrollTo({ top: scroll.current.scrollHeight });
  }, [bot, team, open, human, busy]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, []);

  // never during a test
  if (!enabled || pathname.includes("/attempt") || (pathname.includes("/mock-tests/") && pathname.endsWith("/test"))) return null;

  const who = me ?? { name: guest.name, email: guest.email, phone: "" };
  const needsDetails = human && !me?.email && (!guest.name || !guest.email);

  async function send(message: string) {
    const value = message.trim();
    if (!value || busy) return;
    setText("");
    setError("");
    setBusy(true);
    const mine = { mine: true, name: "You", text: value };
    try {
      if (human) {
        setTeam((m) => [...m, mine]);
        const res = await call<{ query_id: number; chat_key: string }>("/support/query", {
          query_id: chatId ?? undefined,
          chat_key: chatId ? readGuest().chats[chatId] : undefined,
          name: who.name || "Student",
          email: who.email,
          phone: who.phone || undefined,
          category: "Live Chat",
          channel: "live_chat",
          message: value,
        });
        const next = { ...readGuest(), name: guest.name, email: guest.email };
        next.chats[res.query_id] = res.chat_key;
        localStorage.setItem(GUEST_KEY, JSON.stringify(next));
        setGuest(next);
        setChatId(res.query_id);
        await sync();
      } else {
        setBot((m) => [...m, mine]);
        const res = await call<{ reply: string }>("/support/chat", {
          message: value,
          history: bot.slice(-4).map((m) => ({ sender: m.mine ? "student" : "ai", text: m.text })),
        });
        setBot((m) => [...m, { mine: false, name: title, text: res.reply }]);
      }
    } catch {
      setError("That did not go through. Please try again.");
      setText(value);
    } finally {
      setBusy(false);
    }
  }

  function saveDetails(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const next = { ...readGuest(), name: String(form.get("name")).trim(), email: String(form.get("email")).trim() };
    localStorage.setItem(GUEST_KEY, JSON.stringify(next));
    setGuest(next);
  }

  const field = "w-full rounded-xl border border-line bg-white px-3.5 py-2.5 text-sm text-navy-900 outline-none focus:border-brand-500";
  const chip = "rounded-full border border-line bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:border-brand-500";
  const messages = human ? team : [{ mine: false, name: title, text: welcome }, ...bot];

  return (
    <div className="fixed bottom-4 right-4 z-50 print:hidden">
      {open && (
        <section
          role="dialog"
          aria-label="Chat support"
          className="mb-3 flex h-[min(560px,calc(100dvh-6rem))] w-[calc(100vw-2rem)] max-w-[370px] flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-2xl"
        >
          <header className="flex items-center gap-3 bg-navy-900 px-4 py-3.5 text-white">
            {human && (
              <button type="button" onClick={() => setHuman(false)} aria-label="Back to instant answers">
                <ArrowLeft className="size-5" />
              </button>
            )}
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold">{human ? "Chat with our team" : title}</p>
              <p className="text-xs text-white/70">{human ? "We reply here as soon as we can" : "Instant answers"}</p>
            </div>
            <button type="button" onClick={() => setOpen(false)} aria-label="Close chat">
              <X className="size-5" />
            </button>
          </header>

          <div ref={scroll} className="flex-1 space-y-3 overflow-y-auto bg-slate-50 p-4" aria-live="polite">
            {human && !team.length && !needsDetails && <p className="text-center text-xs text-slate-500">Write your message and the team will answer here.</p>}
            {messages.map((m, i) => (
              <div key={i} className={`flex ${m.mine ? "justify-end" : "justify-start"}`}>
                <div
                  className={`max-w-[85%] whitespace-pre-wrap break-words rounded-2xl px-3.5 py-2.5 text-[13px] leading-relaxed ${
                    m.mine ? "rounded-br-md bg-brand-600 text-white" : "rounded-bl-md border border-line bg-white text-slate-700"
                  }`}
                >
                  {human && !m.mine && <p className="text-[11px] font-semibold text-brand-700">{m.name}</p>}
                  {rich(m.text)}
                </div>
              </div>
            ))}
            {!human && !bot.length && (
              <div className="flex flex-wrap gap-2">
                {SUGGESTIONS.map((s) => (
                  <button key={s} type="button" onClick={() => send(s)} className={chip}>
                    {s}
                  </button>
                ))}
              </div>
            )}
            {busy && !human && <p className="text-xs text-slate-500">Typing…</p>}
            {needsDetails && (
              <form onSubmit={saveDetails} className="space-y-2 rounded-2xl border border-line bg-white p-3.5">
                <p className="text-sm font-semibold text-navy-900">Before we start</p>
                <input name="name" required minLength={2} placeholder="Your name" aria-label="Your name" className={field} />
                <input name="email" type="email" required placeholder="Email" aria-label="Email" className={field} />
                <button type="submit" className="w-full rounded-xl bg-brand-600 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">
                  Start chat
                </button>
              </form>
            )}
          </div>

          <footer className="space-y-2 border-t border-line p-3">
            {error && <p className="text-xs font-medium text-red-600">{error}</p>}
            <div className="flex gap-2">
              {!human && (
                <button type="button" onClick={() => setHuman(true)} className={`${chip} inline-flex items-center gap-1.5`}>
                  <UserRound className="size-3.5" /> Talk to our team
                </button>
              )}
              {whatsapp && (
                <a
                  href={`https://wa.me/${whatsapp}?text=${encodeURIComponent(`Hello My Merchant Navy${who.name ? `, I am ${who.name}` : ""}. I need some help.`)}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className={`${chip} inline-flex items-center gap-1.5`}
                >
                  <MessageCircle className="size-3.5 text-green-600" /> WhatsApp
                </a>
              )}
            </div>
            {!needsDetails && (
              <form
                className="flex gap-2"
                onSubmit={(e) => {
                  e.preventDefault();
                  send(text);
                }}
              >
                <input value={text} onChange={(e) => setText(e.target.value)} maxLength={2000} placeholder="Write a message" aria-label="Message" className={field} />
                <button type="submit" disabled={busy || !text.trim()} aria-label="Send" className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-600 text-white disabled:opacity-40">
                  <Send className="size-4" />
                </button>
              </form>
            )}
          </footer>
        </section>
      )}

      <button
        type="button"
        onClick={() => {
          setOpen((o) => !o);
          if (unread) setHuman(true);
        }}
        aria-label={open ? "Close chat" : unread ? `Open chat, ${unread} new replies` : "Open chat"}
        className="relative ml-auto grid size-14 place-items-center rounded-full bg-brand-600 text-white shadow-xl transition hover:bg-brand-700"
      >
        {open ? <X className="size-6" /> : <MessageCircle className="size-6" />}
        {!open && unread > 0 && (
          <span className="absolute -right-1 -top-1 grid size-5 place-items-center rounded-full bg-red-600 text-[11px] font-bold">{unread}</span>
        )}
      </button>
    </div>
  );
}
