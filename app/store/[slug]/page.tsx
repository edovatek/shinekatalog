import type { Metadata } from "next";
import { ShineKatalogApp } from "../../page";

const API_URL = process.env.NEXT_PUBLIC_SHINEKATALOG_API_URL || "http://localhost:8000/api";

type PublicStoreMetadata = { name: string; settings?: { seo_title?: string; seo_description?: string; seo_keywords?: string; social_image_url?: string; robots_index?: boolean } };

async function loadStore(slug: string): Promise<PublicStoreMetadata | null> {
  const response = await fetch(`${API_URL}/public/stores/${encodeURIComponent(slug)}`, { next: { revalidate: 60 } });
  if (!response.ok) return null;
  return response.json() as Promise<PublicStoreMetadata>;
}

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }): Promise<Metadata> {
  const { slug } = await params;
  const store = await loadStore(slug);
  if (!store) return { title: "Store not found — ShineKatalog AI", robots: { index: false, follow: false } };
  const settings = store.settings || {};
  const title = settings.seo_title || `${store.name} — Product Catalog`;
  const description = settings.seo_description || `Explore products from ${store.name}.`;
  return {
    title, description,
    keywords: settings.seo_keywords?.split(",").map((item: string) => item.trim()).filter(Boolean),
    robots: { index: settings.robots_index !== false, follow: settings.robots_index !== false },
    openGraph: { title, description, images: settings.social_image_url ? [settings.social_image_url] : [] },
  };
}

export default async function PublishedStoreRoute({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  return <ShineKatalogApp publicSlug={slug} />;
}
