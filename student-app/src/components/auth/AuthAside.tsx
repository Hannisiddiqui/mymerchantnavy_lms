"use client";

import { useEffect, useState } from "react";
import { CircleCheck } from "lucide-react";
import { Logo } from "@/components/ui/Logo";
import { brand } from "@/lib/config";
import * as api from "@/lib/api";

const DEFAULT_FEATURES = [
  "Chapterwise Basic Material",
  "Multiple Practice Tests for Each Chapter",
  "Practice Ladder for Each Chapter",
  "IMU-CET & Sponsorship Guidance",
];

export function AuthAside() {
  const [badge, setBadge] = useState("Student Dashboard");
  const [heading, setHeading] = useState(brand.tagline);
  const [desc, setDesc] = useState("Your lectures, notes, practice tests and mock exams — all in one place.");
  const [imageUrl, setImageUrl] = useState("/brand/hero.jpg");
  const [features, setFeatures] = useState<string[]>(DEFAULT_FEATURES);

  useEffect(() => {
    api.auth
      .getAuthConfig()
      .then((cfg) => {
        if (!cfg) return;
        if (cfg.banner_badge) setBadge(cfg.banner_badge);
        if (cfg.banner_heading) setHeading(cfg.banner_heading);
        if (cfg.banner_description) setDesc(cfg.banner_description);
        if (cfg.banner_image_url) setImageUrl(cfg.banner_image_url);
        if (cfg.banner_features && cfg.banner_features.length > 0) {
          setFeatures(cfg.banner_features);
        }
      })
      .catch(() => {});
  }, []);

  return (
    <aside className="relative hidden overflow-hidden bg-gradient-to-br from-navy-950 via-navy-900 to-navy-700 p-12 text-white lg:flex lg:flex-col">
      <div aria-hidden className="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-brand-600/30 blur-3xl" />
      <div aria-hidden className="pointer-events-none absolute -bottom-32 -left-16 size-96 rounded-full bg-sky-400/10 blur-3xl" />
      <Logo tone="light" />
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={imageUrl}
        alt="A merchant navy officer looking out at a cargo ship"
        className="relative mx-auto my-8 max-h-[40vh] w-full max-w-lg self-center rounded-3xl object-cover shadow-2xl ring-1 ring-white/15"
      />
      <div className="relative mt-auto max-w-md">
        <p className="mb-3 text-xs font-bold uppercase tracking-[0.2em] text-brand-200">{badge}</p>
        <h1 className="text-3xl leading-tight sm:text-4xl">{heading}</h1>
        <p className="mt-4 text-base text-slate-300">{desc}</p>
        <ul className="mt-8 space-y-3 text-sm text-slate-200">
          {features.map((t) => (
            <li key={t} className="flex items-center gap-2.5">
              <CircleCheck className="size-5 shrink-0 text-brand-200" /> <span>{t}</span>
            </li>
          ))}
        </ul>
      </div>
      <p className="relative mt-12 text-xs text-slate-400">© {new Date().getFullYear()} {brand.name}</p>
    </aside>
  );
}

