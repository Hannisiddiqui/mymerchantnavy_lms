"use client";

import { useEffect } from "react";

/** Copying text is allowed. Right-click and the inspect / view-source shortcuts are blocked (discourages only). */
export function InspectBlocker() {
  useEffect(() => {
    const menu = (e: MouseEvent) => {
      // text boxes keep their menu, so people can paste
      if (!(e.target as Element).closest?.("input, textarea")) e.preventDefault();
    };
    const keys = (e: KeyboardEvent) => {
      const ctrl = e.ctrlKey || e.metaKey;
      const tools = ["KeyI", "KeyJ", "KeyC"].includes(e.code);
      if (
        e.key === "F12" ||
        (ctrl && e.shiftKey && tools) ||
        (e.metaKey && e.altKey && (tools || e.code === "KeyU")) ||
        (ctrl && !e.shiftKey && (e.code === "KeyU" || e.code === "KeyS"))
      )
        e.preventDefault();
    };
    document.addEventListener("contextmenu", menu, true);
    document.addEventListener("keydown", keys, true);
    return () => {
      document.removeEventListener("contextmenu", menu, true);
      document.removeEventListener("keydown", keys, true);
    };
  }, []);
  return null;
}
