import type { NextConfig } from "next";
import path from "path";

/**
 * The admin panel is part of the backend, not of this student website. Anyone who types <student site>/admin is sent to
 * the real admin: https://api.<domain>/admin. On lms.<domain> this works from the address alone (nothing to configure);
 * the build-time NEXT_PUBLIC_API_URL covers any other address.
 */
const backendOrigin = (process.env.NEXT_PUBLIC_API_URL ?? "").replace(/\/api\/v1\/?$/, "");

/**
 * Browser protections for the student site. The page policy (CSP) is applied on the live build only (the dev server needs eval).
 * It lets the page load things only from this site, video players from YouTube/Vimeo, and talk only to this site and the API.
 */
const apiOrigin = /^https?:\/\//.test(backendOrigin) ? backendOrigin : "";
const csp = [
  "default-src 'self'",
  "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://checkout.razorpay.com",
  "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
  "style-src-elem 'self' 'unsafe-inline' https://fonts.googleapis.com",
  "img-src 'self' data: blob: https:",
  "font-src 'self' data: https://fonts.gstatic.com",
  `connect-src 'self' https://*.mymerchantnavy.com https://api.razorpay.com https://lumberjack.razorpay.com https://fonts.googleapis.com https://fonts.gstatic.com ${apiOrigin}`.trim(),
  "frame-src https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://api.razorpay.com https://checkout.razorpay.com",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self' https://api.razorpay.com",
  "frame-ancestors 'none'",
].join("; ");

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), usb=()" },
  { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
  { key: "X-Robots-Tag", value: "noindex, nofollow, noai, noimageai" },
  { key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" },
  ...(process.env.NODE_ENV === "production" ? [{ key: "Content-Security-Policy", value: csp }] : []),
];

const pageCacheHeaders = [
  ...securityHeaders,
  { key: "Cache-Control", value: "no-store, no-cache, must-revalidate, proxy-revalidate, max-age=0" },
  { key: "Pragma", value: "no-cache" },
  { key: "Expires", value: "0" },
];

const staticAssetHeaders = [
  { key: "Cache-Control", value: "public, max-age=31536000, immutable" },
];

const nextConfig: NextConfig = {
  output: "standalone",
  outputFileTracingRoot: path.join(__dirname),
  poweredByHeader: false,
  experimental: {
    cpus: 1,
  },
  typescript: {
    ignoreBuildErrors: true,
  },
  async headers() {
    return [
      { source: "/_next/static/:path*", headers: staticAssetHeaders },
      { source: "/:path*", headers: pageCacheHeaders },
    ];
  },
  eslint: {
    ignoreDuringBuilds: true,
  },
  async redirects() {
    return [
      { source: "/admin", has: [{ type: "host", value: "lms\\.(?<domain>.+)" }], destination: "https://api.:domain/admin", permanent: false },
      { source: "/admin/:path*", has: [{ type: "host", value: "lms\\.(?<domain>.+)" }], destination: "https://api.:domain/admin/:path*", permanent: false },
      ...(/^https?:\/\//.test(backendOrigin)
        ? [
            { source: "/admin", destination: `${backendOrigin}/admin`, permanent: false },
            { source: "/admin/:path*", destination: `${backendOrigin}/admin/:path*`, permanent: false },
          ]
        : []),
    ];
  },
};

export default nextConfig;
