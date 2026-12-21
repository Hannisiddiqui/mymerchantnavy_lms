import type { Metadata } from "next";
import "katex/dist/katex.min.css";
import "./globals.css";
import { brand } from "@/lib/config";
import { ThemeProvider } from "@/components/theme/ThemeProvider";
import { ErrorCatcher } from "@/components/system/ErrorCatcher";
import { InspectBlocker } from "@/components/system/InspectBlocker";
import { SupportChatbot } from "@/components/support/SupportChatbot";

export const dynamic = "force-dynamic";
export const revalidate = 0;

export const metadata: Metadata = {
  title: { default: brand.name, template: `%s · ${brand.name}` },
  description: brand.tagline,
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en" suppressHydrationWarning>
      <head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
        <link
          href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap"
          rel="stylesheet"
        />
        <script
          dangerouslySetInnerHTML={{
            __html: `(function(){try{var s=localStorage.getItem('mmn-theme')||'system';var d=s==='dark'||(s==='system'&&window.matchMedia('(prefers-color-scheme: dark)').matches);if(d){document.documentElement.classList.add('dark');}else{document.documentElement.classList.remove('dark');}}catch(e){}})();`,
          }}
        />
      </head>
      <body className="antialiased">
        <ThemeProvider>
          {children}
          <SupportChatbot />
          <ErrorCatcher />
          <InspectBlocker />
        </ThemeProvider>
      </body>
    </html>
  );
}
