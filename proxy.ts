import { NextRequest, NextResponse } from "next/server";

const API_URL = process.env.NEXT_PUBLIC_SHINEKATALOG_API_URL || "http://localhost:8000/api";
const PLATFORM_HOSTS = (process.env.SHINEKATALOG_PLATFORM_HOSTS || "localhost,127.0.0.1,shinekatalog.local")
  .split(",").map((host) => host.trim().toLowerCase()).filter(Boolean);

export async function proxy(request: NextRequest) {
  const hostname = (request.headers.get("host") || "").split(":")[0].toLowerCase();
  if (!hostname || PLATFORM_HOSTS.includes(hostname) || request.nextUrl.pathname !== "/") return NextResponse.next();
  try {
    const response = await fetch(`${API_URL}/public/domains/${encodeURIComponent(hostname)}`, { headers: { Accept: "application/json" } });
    if (!response.ok) return NextResponse.next();
    const store = await response.json() as { slug?: string };
    if (!store.slug) return NextResponse.next();
    const url = request.nextUrl.clone(); url.pathname = `/store/${encodeURIComponent(store.slug)}`;
    return NextResponse.rewrite(url);
  } catch { return NextResponse.next(); }
}

export const config = { matcher: "/" };
