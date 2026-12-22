/* User-provided catalog URLs are intentionally rendered with img; Next Image cannot predeclare every owner CDN. */
/* eslint-disable @typescript-eslint/no-explicit-any, react-hooks/set-state-in-effect, @next/next/no-html-link-for-pages, @next/next/no-img-element */
"use client";
import { AdminCreativeInbox, OwnerCreativeWorkspace } from "./CreativeServicesWorkspace";
import BrandMark from "./BrandMark";
import "./appearance-drawer-v40.css";
import "./hero-drawer-v40.css";
import "./subscription-billing.css";
import {OwnerNavigation,LockedFeature,StudioDrawer,useStudioTheme,CategoriesWorkspace,StoreStoryWorkspace,SetupTour,AdminSetupTours,type OwnerArea,type StoreStory} from './OwnerStudioV40';
import {PolicyCopy} from './PolicyRichEditor';
import {StorefrontPoliciesWorkspace,AdminStorefrontPolicies} from "./StorefrontPoliciesWorkspace";
import {StorefrontLegal,StorefrontLegalPage} from "./StorefrontLegal";
import {readCookieChoices,type PolicyKey} from "../lib/storefront-policies";
import OwnerDashboardHome from "./OwnerDashboardHome";
import OwnerReviewsWorkspace from "./OwnerReviewsWorkspace";
import AdminCreativeSettings from "./AdminCreativeSettings";
import AdminCampaignsWorkspace from "./AdminCampaignsWorkspace";
import {OwnerBillingWorkspace,AdminSubscriptionBilling} from "./SubscriptionBillingWorkspaces";
import { FormEvent, useEffect, useLayoutEffect, useMemo, useRef, useState, type CSSProperties } from "react";
import {
  ShieldCheck,
  ArrowRight,
  ChevronLeft,
  ChevronRight,
  CirclePlus,
  Crown,
  BarChart3,
  Bell,
  FileSpreadsheet,
  Globe,
  ImageUp,
  Images,
  Heart,
  ZoomIn,
  LayoutDashboard,
  Mail,
  MapPin,
  Menu,
  MessageCircle,
  Bot,
  Palette,
  Send,
  RotateCcw,
  Pencil,
  Phone,
  Plus,
  Search,
  Settings,
  Star,
  MessageSquare,
  ShoppingBag,
  Store,
  Trash2,
  Users,
  X,
} from "lucide-react";
import { toast, Toaster } from "sonner";
import { catalogCraftApi, catalogCraftVisitorId } from "../lib/shinekatalog-api";

type Category = string;
const suggestedSpecs = (category:string):string[] => {
  const name=category.toLowerCase();
  if(/shirt|fashion|clothing|apparel|shoe|bag|jewel/.test(name))return ["Material","Measurements (include units)","Fit or sizing","Color","Care instructions","What is included"];
  if(/electronic|phone|computer|gadget|device/.test(name))return ["Model","Dimensions (include units)","Compatibility","Power requirements","What is included","Warranty (if offered)"];
  if(/food|drink|bake|snack|beverage/.test(name))return ["Ingredients","Net quantity (include units)","Allergens","Storage instructions","Shelf life or expiry","What is included"];
  if(/beauty|skin|cosmetic|wellness/.test(name))return ["Ingredients","Net quantity (include units)","Usage instructions","Warnings","Expiry","What is included"];
  if(/home|furniture|decor/.test(name))return ["Material","Dimensions (include units)","Color","Assembly","Care instructions","What is included"];
  return ["Material or ingredients","Size or quantity (include units)","Color or model","Compatibility or care","What is included","Warranty (if offered)"];
};
type LocationVisibility = "exact" | "approximate" | "hidden";
type LocationDraft = {
  address: string;
  label: string;
  visibility: LocationVisibility;
  latitude: string;
  longitude: string;
  mapEnabled: boolean;
};
type Variation = {
  imagePath?:string; id: string; name: string; price: number; availability?: "in_stock" | "low_stock" | "out_of_stock" | "preorder" };
type Product = {
  id: string;
  createdAt?: string;
  categoryId?: string;
  name: string;
  category: Category;
  price: number;
  description: string;
  isActive?:boolean;
  favoritesCount?: number;
  highlights?: string;
  availability?: "in_stock" | "low_stock" | "out_of_stock" | "preorder";
  reviewsEnabled?: boolean;
  ratingsVisible?: boolean;
  reviewsVisible?: boolean;
  reviewsRequireApproval?: boolean;
  salesChannel?: "catalog" | "shopee" | "both";
  externalPurchaseUrl?: string;
  externalButtonLabel?: string;
  vendor?: string;
  brand?: string;
  image: string;
  images?: string[];
  video?: {status:string;url?:string;poster_url?:string;duration_seconds?:number;error?:string}|null;
  variations?: Variation[];
  badge?: "" | "New" | "Bestseller" | "Limited" | "Featured" | "Sale";
  planLocked?: boolean;
};
function catalogProductSummary(product: Product) {
  const variations = product.variations?.length ? product.variations : [{ price: product.price, availability: product.availability || "in_stock" }];
  const statuses = product.availability === "out_of_stock" ? ["out_of_stock"] : variations.map(item => item.availability || product.availability || "in_stock");
  const availability = statuses.includes("in_stock") ? "in_stock" : statuses.includes("low_stock") ? "low_stock" : statuses.includes("preorder") ? "preorder" : "out_of_stock";
  const orderable = product.availability === "out_of_stock" ? [] : variations.filter(item => item.availability !== "out_of_stock");
  return { price: Math.min(...(orderable.length ? orderable : variations).map(item => Number(item.price))), availability };
}
type HeroSlide = {
  id: string;
  eyebrow: string;
  title: string;
  copy: string;
  button: string;
  image: string;
};
type Theme = {
  navColor: string;
  navTextColor: string;
  accentColor: string;
  backgroundColor: string;
  buttonColor: string;
  buttonTextColor: string;
  buttonHoverColor: string;
  sectionColor: string;
  backCoverBackground: string;
  backCoverText: string;
  backCoverMuted: string;
  backCoverAccent: string;
  backCoverButton: string;
  backCoverButtonText: string;
  preset: string;
  templateKey: "minimal" | "modern-grid" | "boutique" | "food" | "electronics" | "beauty";
  visibleSections?: { announcement: boolean; hero: boolean; categoryShortcuts: boolean; storeStory: boolean };
  logoImage?: string;
};
type Project = {
  id: string;
  slug: string;
  name: string;
  initials: string;
  createdAt: string;
  products: Product[];
  hero?: HeroSlide[];
  theme?: Theme;
  categories?: string[];
  categoryIds?: Record<string, string>;
  contactEmail?: string;
  privacyContactEmail?: string;
  inquiryRetentionDays?: number;
  phone?: string;
  address?: string;
  businessHours?: string;
  locationLabel?: string;
  locationVisibility?: "exact" | "approximate" | "hidden";
  latitude?: string;
  longitude?: string;
  mapEnabled?: boolean;
  facebookUrl?: string;
  instagramUrl?: string;
  tiktokUrl?: string;
  orderingInstructions?: string;
  story?:Partial<StoreStory>;
  aboutUs?: string;
  mission?: string;
  vision?: string;
  showAboutUs?: boolean;
  showMission?: boolean;
  showVision?: boolean;
  currencySymbol?: string;
  defaultProductOrder?: "newest" | "oldest" | "name_asc" | "price_asc" | "price_desc";
  status?: "draft" | "published";
  plan?: "free" | "starter";
  entitlements?: { categories: number; products: number; perCategory: number; images: number; admins: number; analytics: boolean; seo: boolean; csv: boolean; customDomains: boolean; assistant: boolean; shopeeLinks: boolean; publicLocationMap: boolean };
  renewsAt?: string;
  seoTitle?: string;
  seoDescription?: string;
  seoKeywords?: string;
  socialImageUrl?: string;
  robotsIndex?: boolean;
  accessRole?: "owner" | "admin";
  teamRole?: string;
  permissions?: string[];
};
type Owner = { id?: number; name: string; email: string; platform_role?: "user" | "superadmin"; account_status?: "active" | "suspended" };
type AnalyticsSummary = {
  days: number;
  page_views: number;
  unique_visitors: number;
  product_views: number;
  unique_product_viewers: number;
  inquiry_clicks: number;
  unique_inquiry_clickers: number;
  shopee_clicks: number;
  unique_shopee_clickers: number;
  raw_page_events?: number;
  raw_product_events?: number;
  raw_inquiry_events?: number;
  raw_shopee_events?: number;
  top_products: Array<{ id: number; name: string; views: number; unique_views: number }>;
};
type PublicReviews = { enabled: boolean; ratings_visible: boolean; reviews_visible: boolean; summary: { count: number; average: number | null }; reviews: Array<{ id: number; customer_name: string; rating: number; comment?: string; owner_reply?: string; published_at: string }> };
type LegalDocument = { slug: string; title: string; version: string; summary: string; content: string; effective_at: string };
const defaultCategories: Category[] = [
  "Women's Fashion",
  "Men's Fashion",
  "Beauty & Personal Care",
  "Health & Wellness",
  "Home & Living",
  "Mobile & Gadgets",
  "Computers & Accessories",
  "Consumer Electronics",
  "Babies, Kids & Toys",
  "Sports & Outdoors",
  "Food & Beverages",
  "Office & School Supplies",
];
const sampleCategories: Category[] = ["Women's Fashion", "Office & School Supplies"];
const OWNER_VIEW_KEY = "shinekatalog-owner-view";
function readOwnerView(): { store?: string; area?: OwnerArea } | null {
  try { return JSON.parse(sessionStorage.getItem(OWNER_VIEW_KEY) || "null"); } catch { return null; }
}
/** True only for a browser reload of the owner dashboard, never for opening the home page, a store link, an invite or a verification link. */
function shouldRestoreOwnerView(publicSlug?: string) {
  if (publicSlug || !readOwnerView()) return false;
  const params = new URLSearchParams(window.location.search);
  if (["team_invite", "verify_email", "store", "billing"].some((key) => params.has(key))) return false;
  const entry = performance.getEntriesByType("navigation")[0] as PerformanceNavigationTiming | undefined;
  return entry?.type === "reload";
}
const PLAN_LIMITS = {
  free: { categories: Number.POSITIVE_INFINITY, products: 9, perCategory: Number.POSITIVE_INFINITY, images: 3, admins: 1, analytics: false, seo: false, csv: false, customDomains: false, assistant: false, shopeeLinks: false, publicLocationMap: false },
  starter: { categories: Number.POSITIVE_INFINITY, products: 50, perCategory: Number.POSITIVE_INFINITY, images: 5, admins: 3, analytics: true, seo: true, csv: true, customDomains: true, assistant: true, shopeeLinks: true, publicLocationMap: true },
} as const;
const DEFAULT_THEME: Theme = { navColor: "#ffffff", navTextColor: "#17131f", accentColor: "#6d28d9", backgroundColor: "#ffffff", buttonColor: "#17131f", buttonTextColor: "#ffffff", buttonHoverColor: "#6d28d9", sectionColor: "#ffffff", backCoverBackground: "#211629", backCoverText: "#F9F6FC", backCoverMuted: "#CFC5D5", backCoverAccent: "#C4A1FF", backCoverButton: "#F9F6FC", backCoverButtonText: "#211629", preset: "custom", templateKey: "minimal", visibleSections: { announcement: true, hero: true, categoryShortcuts: true, storeStory: true } };
const THEME_PRESETS: Array<{ name: string; theme: Theme }> = [
  { name: "Modern", theme: { ...DEFAULT_THEME, preset: "modern" } },
  { name: "Warm", theme: { ...DEFAULT_THEME, navColor: "#fff7ed", navTextColor: "#431407", accentColor: "#c2410c", backgroundColor: "#fffbeb", buttonColor: "#9a3412", buttonHoverColor: "#c2410c", sectionColor: "#ffffff", preset: "warm" } },
  { name: "Botanical", theme: { ...DEFAULT_THEME, navColor: "#ecfdf5", navTextColor: "#064e3b", accentColor: "#047857", backgroundColor: "#f0fdf4", buttonColor: "#065f46", buttonHoverColor: "#047857", sectionColor: "#ffffff", preset: "botanical" } },
  { name: "Midnight", theme: { ...DEFAULT_THEME, navColor: "#111827", navTextColor: "#ffffff", accentColor: "#8b5cf6", backgroundColor: "#f5f3ff", buttonColor: "#111827", buttonHoverColor: "#6d28d9", sectionColor: "#ffffff", preset: "midnight" } },
];
const STORE_TEMPLATES: Array<{ key: Theme["templateKey"]; name: string; description: string }> = [
  { key: "minimal", name: "Minimal Catalog", description: "Clean, flexible, and ideal for almost any small business." },
  { key: "modern-grid", name: "Modern Grid", description: "Bold product discovery with a strong visual grid." },
  { key: "boutique", name: "Boutique", description: "Editorial styling for fashion, jewelry, and handmade goods." },
  { key: "food", name: "Food & Restaurant", description: "Warm presentation for menus, baked goods, and drinks." },
  { key: "electronics", name: "Electronics", description: "Crisp cards for specifications, models, and gadgets." },
  { key: "beauty", name: "Beauty & Skincare", description: "Soft, polished styling for wellness and cosmetics." },
];
const TEMPLATE_RECOMMENDATIONS: Record<string, Theme["templateKey"]> = { general: "minimal", fashion: "boutique", handmade: "boutique", food: "food", electronics: "electronics", beauty: "beauty", many: "modern-grid", home: "minimal" };
const TEMPLATE_SECTION_ORDER: Record<Theme["templateKey"], string[]> = {
  minimal: ["Announcement", "Store header", "Welcome hero", "Category shortcuts", "Product catalog", "Store story", "Contact & ordering"],
  "modern-grid": ["Promotion strip", "Search header", "Quick category filters", "Product grid", "Recently added", "Contact & ordering"],
  boutique: ["Collection note", "Editorial header", "Campaign hero", "Maker story", "Curated collection", "Contact & ordering"],
  food: ["Hours / order notice", "Restaurant header", "Menu feature", "Menu categories", "Menu items", "Pickup & delivery", "Contact & ordering"],
  electronics: ["Service strip", "Search header", "Product categories", "Featured device", "Specs-led catalog", "Warranty & support", "Contact & ordering"],
  beauty: ["Launch note", "Brand header", "Editorial hero", "Shop by concern", "Routine / collection", "Ingredients & guidance", "Contact & ordering"],
};
const TEMPLATE_COPY: Record<Theme["templateKey"], { promo: string; eyebrow: string; title: string; about: string }> = {
  minimal: { promo: "Fresh finds are here", eyebrow: "CURATED FOR YOU", title: "Shop the collection", about: "Thoughtfully selected" },
  "modern-grid": { promo: "Discover what’s new", eyebrow: "EXPLORE THE CATALOG", title: "Find your next favorite", about: "A collection built for discovery" },
  boutique: { promo: "The latest edit has arrived", eyebrow: "THE STORE EDIT", title: "A considered collection", about: "Selected with care" },
  food: { promo: "Fresh picks are ready", eyebrow: "ORDER SOMETHING GOOD", title: "Browse the menu", about: "Made to be enjoyed" },
  electronics: { promo: "New tech, clearly presented", eyebrow: "SHOP BY CATEGORY", title: "Compare the collection", about: "Useful technology, carefully chosen" },
  beauty: { promo: "A little self-care starts here", eyebrow: "YOUR BEAUTY EDIT", title: "Find your everyday ritual", about: "Carefully chosen for you" },
};
const stock: Record<string, string> = {
  "Women's Fashion":
    "https://fantasyfabrics.co.zw/cdn/shop/files/1_cf526c5c-7f48-4e09-8d6f-daecb36e63a3.jpg?v=1742025540&width=1024",
  Gifts:
    "https://images.unsplash.com/photo-1512418490979-92798cec1380?auto=format&fit=crop&w=1000&q=80",
  Ceramics:
    "https://www.shopsaltandsundry.com/cdn/shop/files/060123_SS_Product_Misc_Groupings_057_783b8a25-0868-4ad7-a1e8-e37d1059be6b_1000x1000.jpg?v=1686069464",
  "Office & School Supplies":
    "https://images-static.nykaa.com/media/catalog/product/9/6/96a8857DILLL-8904345104565_1.jpg?tr=w-1000",
};
// Shown for products saved without a photo. Display only: never sent to the API as a product image.
const NO_PHOTO = "/product-no-photo.svg";
const names: Record<string, string[]> = {
  "Women's Fashion": [
    "Everyday Cotton Tee",
    "Studio Essential Tee",
    "Weekend Relaxed Tee",
  ],
  "Office & School Supplies": ["Focus Notebook", "Everyday Ballpen", "School Supply Set"],
};
const slugify = (v: string) =>
  v
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/(^-|-$)/g, "") || "my-store";
const initials = (v: string) =>
  v
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase())
    .join("") || "S";
const defaultHero = (name: string): HeroSlide[] => [
  {
    id: crypto.randomUUID(),
    eyebrow: "New collection",
    title: `${name}, made to be discovered.`,
    copy: "A polished collection chosen for everyday living.",
    button: "Shop Collection",
    image: stock["Women's Fashion"],
  },
  {
    id: crypto.randomUUID(),
    eyebrow: "Desk essentials",
    title: "Write, plan, and create.",
    copy: "Discover notebooks, pens, and practical stationery for everyday ideas.",
    button: "Browse Stationery",
    image: stock["Office & School Supplies"],
  },
];
const samples = (store: string): Product[] =>
  sampleCategories.flatMap((category, c) =>
    names[category].map((name, i) => {
      const price = 18 + c * 7 + i * 4;
      return {
        id: `${Date.now()}-${c}-${i}`,
        name,
        category,
        price,
        description: `A curated ${name.toLowerCase()} from ${store}.`,
        badge: i === 0 ? (c % 2 === 0 ? "Bestseller" : "New") : "",
        image: stock[category],
        images: [stock[category]],
        variations: [
          { id: crypto.randomUUID(), name: "Standard", price },
          { id: crypto.randomUUID(), name: "Premium", price: price + 8 },
          { id: crypto.randomUUID(), name: "Gift-ready", price: price + 12 },
        ],
      };
    }),
  );

const apiProductToProduct = (product: any): Product => ({
  id: String(product.id),
  createdAt: product.created_at || "",
  categoryId: product.category_id ? String(product.category_id) : product.category?.id ? String(product.category.id) : undefined,
  name: product.name,
  category: product.category?.name || "Uncategorized",
  price: Number(product.price),
  description: product.description || "",
  favoritesCount: Number(product.favorites_count || 0),
  highlights: product.highlights || "",
  availability: product.availability || "in_stock",
  reviewsEnabled: product.reviews_enabled !== false,
  ratingsVisible: product.ratings_visible !== false,
  reviewsVisible: product.reviews_visible !== false,
  reviewsRequireApproval: product.reviews_require_approval !== false,
  salesChannel: product.sales_channel || "catalog",
  externalPurchaseUrl: product.external_purchase_url || "",
  externalButtonLabel: product.external_button_label || "Buy on Shopee",
  vendor: product.vendor || "",
  brand: product.brand || "",
  badge: product.badge || "",
  isActive:product.is_active!==false&&product.is_active!==0,
  planLocked: Boolean(product.plan_locked),
  image: product.images?.[0]?.path || NO_PHOTO,
  images: (product.images || []).map((image: any) => image.path),
  video: product.video || null,
  variations: (product.variations || []).map((variation: any) => ({
    imagePath:variation.image_path||undefined, id: String(variation.id), name: variation.name, price: Number(variation.price), availability: variation.availability || "in_stock",
  })),
});

const apiStoreToProject = (store: any): Project => ({
  id: String(store.id),
  slug: store.slug,
  name: store.name,
  initials: initials(store.name),
  createdAt: store.created_at || new Date().toISOString(),
  status: store.status || "draft",
  plan: store.plan || "free",
  entitlements: store.entitlements ? {
    categories: store.entitlements.categories == null ? Number.POSITIVE_INFINITY : Number(store.entitlements.categories),
    products: Number(store.entitlements.products),
    perCategory: store.entitlements.products_per_category == null ? Number.POSITIVE_INFINITY : Number(store.entitlements.products_per_category),
    images: Number(store.entitlements.images_per_product),
    admins: Number(store.entitlements.admins),
    analytics: Boolean(store.entitlements.analytics), seo: Boolean(store.entitlements.seo),
    csv: Boolean(store.entitlements.csv), customDomains: Boolean(store.entitlements.custom_domains),
    assistant: Boolean(store.entitlements.assistant),
    shopeeLinks: Boolean(store.entitlements.shopee_links),
    publicLocationMap: Boolean(store.entitlements.public_location_map),
  } : undefined,
  renewsAt: store.subscription?.renews_at || undefined,
  categories: (store.categories || []).map((category: any) => category.name),
  categoryIds: Object.fromEntries((store.categories || []).map((category: any) => [category.name, String(category.id)])),
  products: (store.products || []).map(apiProductToProduct),
  hero: (store.hero_slides || []).map((hero: any) => ({
    id: String(hero.id),
    eyebrow: hero.eyebrow || "Featured",
    title: hero.title,
    copy: hero.copy || "",
    button: hero.button_label || "Shop Collection",
    image: hero.image_path || stock["Women's Fashion"],
  })),
  theme: {
    navColor: store.settings?.nav_color || "#ffffff",
    navTextColor: store.settings?.nav_text_color || "#17131f",
    accentColor: store.settings?.accent_color || "#6d28d9",
    backgroundColor: store.settings?.background_color || "#ffffff",
    buttonColor: store.settings?.button_color || "#17131f",
    buttonTextColor: store.settings?.button_text_color || "#ffffff",
    buttonHoverColor: store.settings?.button_hover_color || "#6d28d9",
    sectionColor: store.settings?.section_color || "#ffffff",
    backCoverBackground: store.settings?.back_cover_background || "#211629",
    backCoverText: store.settings?.back_cover_text || "#F9F6FC",
    backCoverMuted: store.settings?.back_cover_muted || "#CFC5D5",
    backCoverAccent: store.settings?.back_cover_accent || "#C4A1FF",
    backCoverButton: store.settings?.back_cover_button || "#F9F6FC",
    backCoverButtonText: store.settings?.back_cover_button_text || "#211629",
    preset: store.settings?.theme_preset || "custom",
    templateKey: store.settings?.template_key || "minimal",
    visibleSections: { ...DEFAULT_THEME.visibleSections!, ...(store.settings?.visible_sections || {}) },
    logoImage: store.settings?.logo_path || undefined,
  },
  contactEmail: store.settings?.contact_email || "",
  privacyContactEmail: store.settings?.privacy_contact_email || store.settings?.contact_email || "",
  inquiryRetentionDays: Number(store.settings?.inquiry_retention_days || 365),
  phone: store.settings?.phone || "",
  address: store.settings?.address || "",
  businessHours: store.settings?.business_hours || "",
  locationLabel: store.settings?.location_label || "",
  locationVisibility: store.settings?.location_visibility || "hidden",
  latitude: store.settings?.latitude == null ? "" : String(store.settings.latitude),
  longitude: store.settings?.longitude == null ? "" : String(store.settings.longitude),
  mapEnabled: Boolean(store.settings?.map_enabled),
  facebookUrl: store.settings?.social_links?.facebook || "",
  instagramUrl: store.settings?.social_links?.instagram || "",
  tiktokUrl: store.settings?.social_links?.tiktok || "",
  orderingInstructions: store.settings?.ordering_instructions || "",
  story:store.settings?.store_story_json||undefined,
  aboutUs: store.settings?.about_us || "",
  mission: store.settings?.mission || "",
  vision: store.settings?.vision || "",
  showAboutUs: store.settings?.show_about_us !== false,
  showMission: Boolean(store.settings?.show_mission),
  showVision: Boolean(store.settings?.show_vision),
  currencySymbol: store.settings?.currency_symbol || "₱",
  defaultProductOrder: store.settings?.default_product_order || "newest",
  seoTitle: store.settings?.seo_title || "",
  seoDescription: store.settings?.seo_description || "",
  seoKeywords: store.settings?.seo_keywords || "",
  socialImageUrl: store.settings?.social_image_url || "",
  robotsIndex: store.settings?.robots_index !== false,
  accessRole: store.access_role || "owner",
  teamRole:store.team_role||undefined,
  permissions:Array.isArray(store.access_permissions)?store.access_permissions:(typeof store.access_permissions==="string"?(()=>{try{return JSON.parse(store.access_permissions)}catch{return []}})():[]),
});

function StorePreferencesEditor({project,token,onClose,onSaved,onDirtyChange}:{project:Project;token:string;onClose:()=>void;onSaved:(next:Project)=>void;onDirtyChange:(dirty:boolean)=>void}){
  const [name,setName]=useState(project.name);
  const [slug,setSlug]=useState(project.slug);
  const [currency,setCurrency]=useState(project.currencySymbol||"₱");
  const [order,setOrder]=useState<Project["defaultProductOrder"]>(project.defaultProductOrder||"newest");
  const [email,setEmail]=useState(project.contactEmail||"");
  const [confirmSlug,setConfirmSlug]=useState(false);
  const [busy,setBusy]=useState(false);
  const identityEditable=project.accessRole!=="admin";
  const changed= (identityEditable&&(name.trim()!==project.name || slug!==project.slug)) || currency.trim()!==(project.currencySymbol||"₱") || order!==(project.defaultProductOrder||"newest") || email.trim()!==(project.contactEmail||"");
  const slugChanged=identityEditable&&slug!==project.slug;
  useEffect(()=>{onDirtyChange(changed)},[changed,onDirtyChange]);
  const save=async(event:FormEvent<HTMLFormElement>)=>{
    event.preventDefault();
    if(slugChanged&&!confirmSlug)return;
    setBusy(true);
    try{
      const values:Record<string,unknown>={currency_symbol:currency.trim(),default_product_order:order,contact_email:email.trim()||null};
      if(identityEditable){values.store_name=name.trim();values.store_slug=slug}
      await catalogCraftApi.updateSettings(token,Number(project.id),values);
      const fresh=await catalogCraftApi.getStore(token,Number(project.id));
      onSaved(apiStoreToProject(fresh));
      toast.success("Store preferences saved.");
    }catch(error){toast.error((error as Error).message||"Store preferences could not be saved.");}
    finally{setBusy(false)}
  };
  return <form className="store-preferences-form" onSubmit={save}>
    <div className="studio-drawer-intro"><p>STORE SETUP</p><span>Manage the core details customers see across your catalog.</span></div>
    <section className="store-pref-section"><header><div><h3>Store identity</h3><p>Your public name and address on ShineKatalog.</p></div></header><div className="store-pref-grid"><label>Store name<input required minLength={2} maxLength={120} disabled={!identityEditable} value={name} onChange={event=>setName(event.target.value)} placeholder="Your store name"/></label><label>Public store address<span className="store-pref-url"><i>{typeof window!=="undefined"?window.location.origin:"https://shinekatalog.com"}/store/</i><input required minLength={2} pattern="[a-z0-9]+(-[a-z0-9]+)*" maxLength={120} disabled={!identityEditable} value={slug} onChange={event=>{setSlug(event.target.value.toLowerCase().replace(/[^a-z0-9-]/g,"-").replace(/-+/g,"-").replace(/^-|-$/g,""));setConfirmSlug(false)}} aria-label="Public store address slug"/></span><small>{identityEditable?"Use lowercase letters, numbers, and hyphens.":"Only the store owner can change the public identity."}</small></label></div>{slugChanged&&<div className="store-pref-warning"><b>Changing the public address affects shared links.</b><label><input type="checkbox" checked={confirmSlug} onChange={event=>setConfirmSlug(event.target.checked)}/>I understand that old links may stop working.</label></div>}</section>
    <section className="store-pref-section"><header><div><h3>Catalog defaults</h3><p>Set how product prices and listings appear by default.</p></div></header><div className="store-pref-grid"><label>Currency symbol<input required maxLength={8} value={currency} onChange={event=>setCurrency(event.target.value)} placeholder="₱"/><small>Shown before product prices, for example ₱ or $.</small></label><label>Default product order<select value={order} onChange={event=>setOrder(event.target.value as Project["defaultProductOrder"])}><option value="newest">Recently added</option><option value="oldest">Oldest first</option><option value="name_asc">Name: A to Z</option><option value="price_asc">Price: low to high</option><option value="price_desc">Price: high to low</option></select></label></div></section>
    <section className="store-pref-section"><header><div><h3>Customer inquiries</h3><p>Product questions and inquiry notifications go to this email.</p></div></header><label>Inquiry email<input type="email" maxLength={255} value={email} onChange={event=>setEmail(event.target.value)} placeholder="orders@example.com"/><small>Leave blank if you are not ready to receive inquiries.</small></label></section>
    <section className="store-pref-section store-pref-status"><div><h3>Store status</h3><p><b className={`store-pref-status-pill ${project.status||"draft"}`}>{project.status==="published"?"Published":"Draft"}</b>{project.status==="published"?" · Customers can open your catalog.":" · Customers cannot visit your store until you publish it."}</p></div>{project.status==="published"&&<a href={`/store/${encodeURIComponent(project.slug)}`} target="_blank" rel="noreferrer">View storefront <ArrowRight/></a>}</section>
    <div className="store-pref-actions"><small>{changed?"You have unsaved changes.":"Your store preferences are up to date."}</small><button type="button" onClick={onClose}>Cancel</button><button type="submit" disabled={busy||!changed||(slugChanged&&!confirmSlug)}>{busy?"Saving…":"Save changes"}</button></div>
  </form>;
}

const DB = "shinekatalog-db";
function openDB() {
  return new Promise<IDBDatabase>((resolve, reject) => {
    const req = indexedDB.open(DB, 1);
    req.onupgradeneeded = () => req.result.createObjectStore("app");
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}
async function loadProjects(): Promise<Project[]> {
  const db = await openDB();
  return new Promise((resolve) => {
    const req = db.transaction("app").objectStore("app").get("projects");
    req.onsuccess = () => resolve(req.result || []);
    req.onerror = () => resolve([]);
  });
}
async function persistProjects(value: Project[]) {
  const db = await openDB();
  return new Promise<void>((resolve, reject) => {
    const req = db
      .transaction("app", "readwrite")
      .objectStore("app")
      .put(value, "projects");
    req.onsuccess = () => resolve();
    req.onerror = () => reject(req.error);
  });
}
function readImage(file: File) {
  return new Promise<string>((resolve, reject) => {
    if (!["image/jpeg", "image/png", "image/webp"].includes(file.type))
      return reject(new Error("Use JPG, PNG, or WebP."));
    if (file.size <= 0 || file.size > 6 * 1024 * 1024)
      return reject(new Error("Each image must be no larger than 6 MB."));
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result));
    reader.onerror = () => reject(new Error("Image could not be read."));
    reader.readAsDataURL(file);
  });
}

function contrastRatio(a: string, b: string) {
  const luminance = (hex: string) => {
    const channels = [1, 3, 5].map((index) => parseInt(hex.slice(index, index + 2), 16) / 255)
      .map((value) => value <= .03928 ? value / 12.92 : Math.pow((value + .055) / 1.055, 2.4));
    return .2126 * channels[0] + .7152 * channels[1] + .0722 * channels[2];
  };
  const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m);
  return (x + .05) / (y + .05);
}

function ChannelIcon({ channel }: { channel: "messenger" | "facebook" | "whatsapp" | "tiktok" }) {
  if (channel === "messenger") return <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2C6.48 2 2 6.15 2 11.27c0 2.92 1.46 5.52 3.74 7.22V22l3.42-1.88c.9.25 1.86.38 2.84.38 5.52 0 10-4.15 10-9.23S17.52 2 12 2Zm1 12.47-2.55-2.72-4.98 2.72 5.48-5.82 2.61 2.72 4.92-2.72L13 14.47Z"/></svg>;
  if (channel === "facebook") return <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 22v-9h3l.5-3.5h-3.5V7.3c0-1 .3-1.8 1.8-1.8H17V2.4c-.3 0-1.4-.1-2.7-.1-2.7 0-4.6 1.7-4.6 4.8v2.4H7V13h2.7v9h3.8Z"/></svg>;
  if (channel === "whatsapp") return <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 3.5A11.8 11.8 0 0 0 12.1 0C5.6 0 .3 5.3.3 11.8c0 2.1.5 4.1 1.6 5.9L.2 24l6.5-1.7c1.7.9 3.6 1.4 5.5 1.4 6.5 0 11.8-5.3 11.8-11.8 0-3.2-1.2-6.1-3.5-8.4Zm-8.3 18.2c-1.7 0-3.4-.5-4.9-1.3l-.4-.2-3.9 1 1-3.8-.2-.4a9.8 9.8 0 1 1 8.4 4.7Zm5.4-7.3c-.3-.1-1.7-.8-2-.9-.3-.1-.5-.1-.7.2-.2.3-.8.9-.9 1.1-.2.2-.3.2-.6.1-1.7-.8-2.8-1.5-3.9-3.5-.3-.5.3-.5.8-1.6.1-.2 0-.4 0-.6l-.9-2.2c-.2-.5-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.2-1.2 2.9s1.2 3.3 1.4 3.6c.1.2 2.4 3.7 5.9 5.2.8.4 1.5.6 2 .7.8.3 1.6.2 2.2.1.7-.1 1.7-.7 1.9-1.3.2-.7.2-1.3.2-1.4-.1-.1-.3-.2-.6-.3Z"/></svg>;
  return <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17.5 2c.4 2.3 1.7 3.7 4 3.9v3.3c-1.5.1-2.8-.3-4-1.1v6.2c0 7.9-8.6 10.4-12.1 4.7-2.3-3.8-.9-10.4 5.6-11v3.5c-.5.1-1 .2-1.4.4-1.4.7-2.2 2.2-1.8 3.8.7 2.9 5.7 3.8 6.2-.7.1-.5.1-1 .1-1.5V2h3.4Z"/></svg>;
}

export function ShineKatalogApp({ publicSlug }: { publicSlug?: string }) {
  const [storeName, setStoreName] = useState("");
  const [projects, setProjects] = useState<Project[]>([]);
  const [project, setProject] = useState<Project | null>(null);
  const [screen, setScreen] = useState<"landing" | "shop" | "dashboard" | "teamInvite" | "admin" | "creative" | "adminCreative" | "adminPolicies">(
    "landing",
  );
  const [active, setActive] = useState<"All" | Category>("All");
  const [search, setSearch] = useState("");
  const [minimumPrice, setMinimumPrice] = useState("");
  const [maximumPrice, setMaximumPrice] = useState("");
  const [availabilityFilter, setAvailabilityFilter] = useState("all");
  const [slide, setSlide] = useState(0);
  const [loading, setLoading] = useState(false);
  const [productDialog, setProductDialog] = useState(false);
  const [editorSection,setEditorSection]=useState<"essentials"|"media"|"details"|"variations"|"visibility">("essentials");
  const [editorPreviewName,setEditorPreviewName]=useState("");
  const [editorPreviewPrice,setEditorPreviewPrice]=useState(0);
  const [editorPreviewAvailability,setEditorPreviewAvailability]=useState("in_stock");
  const [editing, setEditing] = useState<Product | null>(null);
  const [productImages, setProductImages] = useState<string[]>([]);
  const [specCategory,setSpecCategory]=useState("");
  const [specText,setSpecText]=useState("");
  const [pendingPhoto, setPendingPhoto] = useState<{file:File;url:string;width:number;height:number}|null>(null);
  // Bring the preview and its "Use this photo" button into view; it opens below the gallery, behind the sticky footer.
  const showPhotoPreview=()=>requestAnimationFrame(()=>document.querySelector(".photo-position-panel")?.scrollIntoView({block:"end"}));
  useEffect(()=>{if(pendingPhoto)showPhotoPreview()},[pendingPhoto]);
  const [photoFit, setPhotoFit] = useState<"cover"|"contain">("cover");
  const [photoX, setPhotoX] = useState(50);
  const [photoY, setPhotoY] = useState(50);
  const [photoZoom, setPhotoZoom] = useState(1);
  const [photoUploading, setPhotoUploading] = useState(false);
  const [videoUploading, setVideoUploading] = useState(false);
  const [pendingProductVideo,setPendingProductVideo]=useState<{file:File;url:string}|null>(null);
  const [showProductVideo, setShowProductVideo] = useState(false);
  const [variations, setVariations] = useState<Variation[]>([]);
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [productTab, setProductTab] = useState<"specs" | "reviews">("specs");
  const [publicReviews, setPublicReviews] = useState<PublicReviews | null>(null);
  const [reviewSending, setReviewSending] = useState(false);
  const [reviewSubmitted, setReviewSubmitted] = useState(false);
  const [selectedVariation, setSelectedVariation] = useState(0);
  const [galleryIndex, setGalleryIndex] = useState(0);
  const [favoriteIds, setFavoriteIds] = useState<number[]>([]);
  const [favoriteCounts, setFavoriteCounts] = useState<Record<number,number>>({});
  const [favoritePending, setFavoritePending] = useState<number | null>(null);
  const draftFavoriteNoticeShown = useRef(false);
  const [detailImageOpen, setDetailImageOpen] = useState(false);
  const [inquiryOpen, setInquiryOpen] = useState(false);
  const [inquirySending, setInquirySending] = useState(false);
  const [inquirySent, setInquirySent] = useState(false);
  const [heroDialog, setHeroDialog] = useState(false);
  const [editingSlide, setEditingSlide] = useState<HeroSlide | null>(null);
  const [heroImage, setHeroImage] = useState("");
  const [heroDraft,setHeroDraft]=useState({eyebrow:"New collection",title:"",copy:"",button:"Shop Collection"});
  const [heroSnapshot,setHeroSnapshot]=useState("");
  const [heroSaving,setHeroSaving]=useState(false);
  const [heroUploading,setHeroUploading]=useState(false);
  const [heroPreviewDevice,setHeroPreviewDevice]=useState("desktop");
  const [settingsDialog, setSettingsDialog] = useState(false);
  const [settingsDirty,setSettingsDirty]=useState(false);
  const [contactDialog, setContactDialog] = useState(false);
  const [locatingStore, setLocatingStore] = useState(false);
  const [locationDraft, setLocationDraft] = useState<LocationDraft>({address:"",label:"",visibility:"hidden",latitude:"",longitude:"",mapEnabled:false});
  const [mobileMenu, setMobileMenu] = useState(false);
  const [upgradeDialog, setUpgradeDialog] = useState(false);
  const ownerViewRestored = useRef(false);
  useEffect(()=>{if(!upgradeDialog)return;const onKey=(e:KeyboardEvent)=>{if(e.key==="Escape")setUpgradeDialog(false)};document.addEventListener("keydown",onKey);return()=>document.removeEventListener("keydown",onKey)},[upgradeDialog]);
  const [authDialog, setAuthDialog] = useState(false);
  const [verificationDialog, setVerificationDialog] = useState(false);
  const [pendingVerificationEmail, setPendingVerificationEmail] = useState("");
  const [verificationDeliveryFailed, setVerificationDeliveryFailed] = useState(false);
  const [authMode, setAuthMode] = useState<"register" | "login">("register");
  const [authToken, setAuthToken] = useState("");
  const [owner, setOwner] = useState<Owner | null>(null);
  const [publishing, setPublishing] = useState(false);
  const [legalDocuments, setLegalDocuments] = useState<LegalDocument[]>([]);
  const [legalDocument, setLegalDocument] = useState<LegalDocument | null>(null);
  const [legalStatus, setLegalStatus] = useState<any>(null);
  const [affiliateStatus, setAffiliateStatus] = useState<{version:string;accepted_at:string|null;requires_acceptance:boolean}|null>(null);
  const [publicPolicy,setPublicPolicy]=useState<PolicyKey|"contact"|null>(null);
  const [externalMediaAllowed,setExternalMediaAllowed]=useState(false);
  const [ownerArea,setOwnerArea]=useState<OwnerArea>("overview");
  // Remember the dashboard store and page for this browser session so a reload reopens it.
  useEffect(()=>{if(!ownerViewRestored.current&&!sessionStorage.getItem("shinekatalog-owner-token"))ownerViewRestored.current=true;if(!ownerViewRestored.current)return;if(screen==="dashboard"&&project&&!project.id.startsWith("guest-"))sessionStorage.setItem(OWNER_VIEW_KEY,JSON.stringify({store:project.id,area:ownerArea}));else if(screen==="landing")sessionStorage.removeItem(OWNER_VIEW_KEY)},[screen,ownerArea,project?.id]);
  const [ownerActivity,setOwnerActivity]=useState<{unread_support_count:number;pending_review_count:number;support_requests:Array<{id:number;service:string;status:string}>;reviews:Array<{id:number;product_id:number;rating:number}>}|null>(null);
  const [activityOpen,setActivityOpen]=useState(false);
  const studioTheme=useStudioTheme();
  const [studioNavOpen,setStudioNavOpen]=useState(false),[ownerHelpOpen,setOwnerHelpOpen]=useState(false),[setupReplay,setSetupReplay]=useState(0),[setupHelpStep,setSetupHelpStep]=useState<number|null>(null),[editorDirty,setEditorDirty]=useState(false),[variationPreview,setVariationPreview]=useState(0),[quickCategory,setQuickCategory]=useState(''),[quickCategoryBusy,setQuickCategoryBusy]=useState(false),[visibilityPending,setVisibilityPending]=useState<string|null>(null);
  const clearPendingProductVideo=()=>{if(pendingProductVideo)URL.revokeObjectURL(pendingProductVideo.url);setPendingProductVideo(null)};
  const closeProductEditor=()=>{if(!editorDirty||confirm('Discard unsaved product changes?')){clearPendingProductVideo();setProductDialog(false)}};
  const refreshStudioStore=async()=>{if(project&&authToken)update(apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(project.id))))};
  const [unpublishConfirm,setUnpublishConfirm]=useState(false);
  const [creativeRequests, setCreativeRequests] = useState<Array<any>>([]);
  const [adminCreativeSummary, setAdminCreativeSummary] = useState<{needs_action:number;unread_replies:number;new_requests:number;payments:number;revision_requests:number;recent:Array<{id:number;status:string;store_name:string;updated_at:string}>;legacy_backend?:boolean}|null>(null);
  const [adminBellOpen,setAdminBellOpen]=useState(false);
  const [adminWorkspace,setAdminWorkspace]=useState("overview");
  const [adminNavOpen,setAdminNavOpen]=useState(false);
  const [adminSelectedRequest,setAdminSelectedRequest]=useState<number|null>(null);
  const [creativeRates,setCreativeRates]=useState<Array<any>>([]);
  const [creativePaymentMethods,setCreativePaymentMethods]=useState<Array<any>>([]);
  const [authIntent, setAuthIntent] = useState<"dashboard" | "publish" | "invite">("dashboard");
  const [ownedStoreIds, setOwnedStoreIds] = useState<string[]>([]);
  const [availableStores,setAvailableStores]=useState<Array<{id:string;name:string;access_role:string}>>([]);
  const [publicStoreLoading, setPublicStoreLoading] = useState(Boolean(publicSlug));
  const [publicStoreError, setPublicStoreError] = useState("");
  const [adminDialog, setAdminDialog] = useState(false);
  const [admins, setAdmins] = useState<Array<{ id: number; name: string; email: string; role:string; permissions:string[]; joined_at?:string }>>([]);
  const [teamInvitations,setTeamInvitations]=useState<Array<{id:number;email:string;role:string;permissions:string[];expires_at:string;created_at:string}>>([]);
  const [teamRoles,setTeamRoles]=useState<Record<string,{label:string;description:string;permissions:string[]}>>({});
  const [permissionCatalog,setPermissionCatalog]=useState<Record<string,string[]>>({});
  const [inviteRole,setInviteRole]=useState("manager");
  const [invitePermissions,setInvitePermissions]=useState<string[]>([]);
  const [editingMember,setEditingMember]=useState<number|null>(null);
  const [memberRole,setMemberRole]=useState("manager");
  const [memberPermissions,setMemberPermissions]=useState<string[]>([]);
  const [teamInviteToken,setTeamInviteToken]=useState("");
  const [teamInvite,setTeamInvite]=useState<Awaited<ReturnType<typeof catalogCraftApi.teamInvitation>>|null>(null);
  const [teamInviteError,setTeamInviteError]=useState("");
  const [teamInviteBusy,setTeamInviteBusy]=useState(false);
  const [seoDialog, setSeoDialog] = useState(false);
  const [seoDirty,setSeoDirty]=useState(false);
  const [analyticsDialog, setAnalyticsDialog] = useState(false);
  const [analytics, setAnalytics] = useState<AnalyticsSummary | null>(null);
  const [domainDialog, setDomainDialog] = useState(false);
  const [domainFormDirty,setDomainFormDirty]=useState(false);
  const [domains, setDomains] = useState<Array<{ id: number; hostname: string; status: string }>>([]);
  const [domainDns, setDomainDns] = useState<{ name: string; value: string; target?: string } | null>(null);
  const [domainPartners, setDomainPartners] = useState<{enabled:boolean;partners:Array<{code:"hostinger"|"bluehost";name:string;url:string}>;disclosure:string;setup_fee:number;domain_limits:{free:number;starter:number}}>({enabled:false,partners:[],disclosure:"Partner links — ShineKatalog may earn a commission at no additional cost to you. You are free to use any domain registrar.",setup_fee:0,domain_limits:{free:0,starter:3}});
  const [planCatalog, setPlanCatalog] = useState<Array<any>>([]);
  const [billingDialog, setBillingDialog] = useState(false);
  const [invoices, setInvoices] = useState<Array<any>>([]);
  const [freeSelectionDialog, setFreeSelectionDialog] = useState(false);
  const [freeSelection, setFreeSelection] = useState<string[]>([]);
  const [appearanceOpen, setAppearanceOpen] = useState(false);
  const [appearanceSaving,setAppearanceSaving]=useState(false);
  const [appearanceUploading,setAppearanceUploading]=useState(false);
  const [appearanceTab,setAppearanceTab]=useState("template");
  const [appearanceSnapshot, setAppearanceSnapshot] = useState<Theme | null>(null);
  const [appearanceDevice, setAppearanceDevice] = useState<"desktop" | "mobile">("desktop");
  const [appearanceBusinessType, setAppearanceBusinessType] = useState("general");
  const [assistantDialog, setAssistantDialog] = useState(false);
  const [assistantData, setAssistantData] = useState<any>(null);
  const [chatOpen, setChatOpen] = useState(false);
  const [chatConfig, setChatConfig] = useState<{ enabled: boolean; direct_contact_enabled: boolean; greeting: string; quick_replies: Array<{ intent: string; label: string }>; handoff: Record<string, string | null> } | null>(null);
  const [chatSessionId, setChatSessionId] = useState("");
  const [chatMessages, setChatMessages] = useState<Array<{ sender: "assistant" | "customer"; text: string }>>([]);
  const [chatLoading, setChatLoading] = useState(false);
  const [chatHandoff, setChatHandoff] = useState<Record<string, string | null>>({});
  const [adminOverview, setAdminOverview] = useState<Record<string, number>>({});
  const [platformUsers, setPlatformUsers] = useState<Array<any>>([]);
  const [platformStores, setPlatformStores] = useState<Array<any>>([]);
  const [promotions, setPromotions] = useState<Array<any>>([]);
  const [adminPlans, setAdminPlans] = useState<Array<{ code: "free" | "starter"; name: string; images_per_product: number; product_limit: number; amount_centavos: number; features: Record<string, boolean> }>>([]);
  const [adminDomainPartners, setAdminDomainPartners] = useState<Record<string,string>>({});
  const [productSearch, setProductSearch] = useState("");
  const [productCategoryFilter, setProductCategoryFilter] = useState("all");
  const [productAvailabilityFilter, setProductAvailabilityFilter] = useState("all");
  const [productStatusFilter, setProductStatusFilter] = useState("all");
  const [productPage, setProductPage] = useState(1);
  const [productsPerPage, setProductsPerPage] = useState(10);
  const [userPage, setUserPage] = useState(1); const [userLastPage, setUserLastPage] = useState(1);
  const [storePage, setStorePage] = useState(1); const [storeLastPage, setStoreLastPage] = useState(1);
  useEffect(() => { catalogCraftApi.plans().then(setPlanCatalog).catch(() => {}); catalogCraftApi.domainPartners().then(setDomainPartners).catch(() => {}); catalogCraftApi.legalDocuments().then(setLegalDocuments).catch(() => {}); }, []);
  const openLegal = (slug: string) => { const document=legalDocuments.find(item=>item.slug===slug); if(document)setLegalDocument(document); else catalogCraftApi.legalDocuments().then(items=>{setLegalDocuments(items);setLegalDocument(items.find(item=>item.slug===slug)||null)}).catch(()=>toast.error("The legal document could not be loaded.")); };
  useEffect(() => {
    const token = new URLSearchParams(window.location.search).get("verify_review");
    if (!token) return;
    catalogCraftApi.verifyReview(token).then((result) => {
      toast.success(result.message);
      window.history.replaceState({}, "", `/store/${encodeURIComponent(result.store_slug)}?review_product=${result.product_id}`);
      window.location.reload();
    }).catch((error) => toast.error((error as Error).message || "The review confirmation link is invalid or expired."));
  }, []);
  useEffect(() => {
    if (!project || !selectedProduct || project.id.startsWith("guest-") || !Number.isFinite(Number(selectedProduct.id))) { setPublicReviews(null); return; }
    setProductTab("specs");
    setReviewSubmitted(false);
    catalogCraftApi.productReviews(project.slug, Number(selectedProduct.id)).then(setPublicReviews).catch(() => setPublicReviews(null));
  }, [project, selectedProduct]);
  useEffect(() => {
    if (!detailImageOpen) return;
    const imageCount = selectedProduct?.images?.length || (selectedProduct ? 1 : 0);
    const offset=selectedProduct?.video?.status==="ready"?1:0;
    if (!imageCount) return;
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") setDetailImageOpen(false);
      if (event.key === "ArrowLeft") setGalleryIndex((index) => (Math.max(0,index-offset) - 1 + imageCount) % imageCount+offset);
      if (event.key === "ArrowRight") setGalleryIndex((index) => (Math.max(0,index-offset) + 1) % imageCount+offset);
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [detailImageOpen, selectedProduct]);
  useEffect(() => {
    if (screen !== "shop" || !project || project.id.startsWith("guest-")) { setChatConfig(null); return; }
    catalogCraftApi.assistantConfig(project.slug).then((config) => {
      setChatConfig(config);
      setChatHandoff(config.handoff || {});
      setChatMessages(config.enabled ? [{ sender: "assistant", text: config.greeting }] : []);
    }).catch(() => setChatConfig(null));
  }, [screen, project]);
  // "checking": a saved sign-in is being verified. "restoring": a reload of the owner dashboard is reopening it.
  const [sessionState,setSessionState]=useState<"idle"|"checking"|"restoring">("idle");
  useLayoutEffect(()=>{
    if(!sessionStorage.getItem("shinekatalog-owner-token"))return;
    setSessionState(shouldRestoreOwnerView(publicSlug)?"restoring":"checking");
  },[publicSlug]);
  useEffect(() => {
    const token = sessionStorage.getItem("shinekatalog-owner-token") || "";
    if (!token) return;
    setAuthToken(token);
    const restoreView=shouldRestoreOwnerView(publicSlug);
    Promise.all([catalogCraftApi.me(token),catalogCraftApi.stores(token)]).then(async ([user,storeRows]) => {
      setOwner(user as Owner);
      const stores = storeRows as any[];
      setOwnedStoreIds(stores.map((store) => String(store.id)));
      setAvailableStores(stores.map(store=>({id:String(store.id),name:store.name,access_role:store.access_role||"owner"})));
      // Reopen the owner dashboard only when the owner reloaded it. Going to the home page keeps them on the home page.
      const saved=readOwnerView();
      if(restoreView&&saved&&stores.length){
        const match=stores.find(store=>String(store.id)===saved?.store)||stores[0];
        const selected=apiStoreToProject(await catalogCraftApi.getStore(token,match.id));
        setProject(selected);setOwnerArea(saved.area||"overview");setScreen("dashboard");
      }
      ownerViewRestored.current=true;
    }).finally(()=>setSessionState("idle")).catch((error) => {
      ownerViewRestored.current=true;
      const status=(error as Error & {status?:number}).status;
      if(status===401||status===419){
        sessionStorage.removeItem("shinekatalog-owner-token");
        setAuthToken("");
        setOwner(null);
      }else{
        toast.error(error instanceof TypeError
          ? "Could not reach the API. Check that Laravel is running and the frontend API URL is correct."
          : (error as Error).message||"Could not verify your owner session. Please try again.");
      }
    });
  }, []);
  useEffect(()=>{
    const inviteToken=new URLSearchParams(window.location.search).get("team_invite");
    if(!inviteToken)return;
    setTeamInviteToken(inviteToken);setScreen("teamInvite");setTeamInviteError("");
    catalogCraftApi.teamInvitation(inviteToken).then(setTeamInvite).catch(error=>setTeamInviteError((error as Error).message||"This invitation is no longer available."));
  },[]);
  useEffect(() => {
    const verificationToken = new URLSearchParams(window.location.search).get("verify_email");
    if (!verificationToken) return;
    const inviteToken = new URLSearchParams(window.location.search).get("team_invite");
    setLoading(true);
    catalogCraftApi.verifyEmail(verificationToken).then(async (result) => {
      setAuthToken(result.token);
      setOwner(result.user as Owner);
      sessionStorage.setItem("shinekatalog-owner-token", result.token);
      if(inviteToken){
        setTeamInviteToken(inviteToken);
        setTeamInvite(await catalogCraftApi.teamInvitation(inviteToken));
        setScreen("teamInvite");
        window.history.replaceState({},"",`/?team_invite=${encodeURIComponent(inviteToken)}`);
        toast.success("Email confirmed. Review the store invitation to continue.");
        return;
      }
      const stores = await catalogCraftApi.stores(result.token) as any[];
      setOwnedStoreIds(stores.map((store) => String(store.id)));
      setAvailableStores(stores.map(store=>({id:String(store.id),name:store.name,access_role:store.access_role||"owner"})));
      if (stores.length) {
        const selected = apiStoreToProject(await catalogCraftApi.getStore(result.token, stores[0].id));
        setProject(selected);
        setScreen("dashboard");
      } else {
        setScreen("landing");
        window.setTimeout(()=>document.getElementById("store-name")?.focus(),100);
      }
      window.history.replaceState({}, "", window.location.pathname);
      toast.success(stores.length ? "Email confirmed. Welcome to your owner dashboard." : "Email confirmed. Name your first store to begin.");
    }).catch((error) => {
      toast.error((error as Error).message || "The verification link could not be completed.");
    }).finally(() => setLoading(false));
  }, []);
  useEffect(() => {
    if (!authToken) return;
    const params = new URLSearchParams(window.location.search);
    if (params.get("billing") !== "success" || !params.get("store")) return;
    const storeId = Number(params.get("store")); let cancelled = false; let attempt = 0;
    const refresh = async () => {
      try {
        const payment = await catalogCraftApi.confirmPayment(authToken, storeId);
        const loaded = apiStoreToProject(await catalogCraftApi.getStore(authToken, storeId));
        if (cancelled) return;
        setProject(loaded); setScreen("dashboard");
        if (loaded.plan !== "free") { toast.success("Starter access is active."); window.history.replaceState({}, "", window.location.pathname); return; }
        if(payment.status==="expired"){toast.info(payment.message||"This payment checkout expired. Start a new payment request.");window.history.replaceState({}, "", window.location.pathname);return;}
      } catch {}
      if (!cancelled && ++attempt < 6) window.setTimeout(refresh, 2000);
      else if (!cancelled) toast.info("Payment was received. Plan activation is waiting for the PayMongo webhook.");
    };
    refresh(); return () => { cancelled = true; };
  }, [authToken]);
  useEffect(() => {
    const slug = publicSlug || new URLSearchParams(window.location.search).get("store");
    if (!slug) return;
    setPublicStoreLoading(true);
    setPublicStoreError("");
    catalogCraftApi.publicStore(slug).then((value) => {
      const loaded = apiStoreToProject(value);
      setProject(loaded);
      setScreen("shop");
      const reviewProductId = new URLSearchParams(window.location.search).get("review_product");
      if (reviewProductId) setSelectedProduct(loaded.products.find((item)=>item.id===reviewProductId) || null);
      document.title = loaded.seoTitle || `${loaded.name} — Product Catalog`;
      if(readCookieChoices(loaded.slug)?.analytics)catalogCraftApi.recordEvent(loaded.slug, { event: "page_view", path: window.location.pathname, referrer: document.referrer || undefined }).catch(() => {});
    }).catch(() => {
      setPublicStoreError("This store is not published or could not be found.");
    }).finally(() => setPublicStoreLoading(false));
  }, [publicSlug]);
  useEffect(() => {
    if(screen!=="shop"||!project||project.id.startsWith("guest-"))return;
    if(project.status!=="published"){setFavoriteIds([]);return;}
    let active=true;
    catalogCraftApi.favorites(project.slug).then(result=>{if(active)setFavoriteIds(result.product_ids)}).catch(()=>{});
    return ()=>{active=false};
  },[screen,project]);
  const toggleFavorite=async (product:Product)=>{
    if(!project||project.id.startsWith("guest-")||favoritePending!==null)return;
    const id=Number(product.id), next=!favoriteIds.includes(id);
    // A draft store has no public storefront yet: hearts toggle locally so the owner can try them in the preview.
    if(project.status!=="published"){
      setFavoriteIds(ids=>next?[...ids,id]:ids.filter(value=>value!==id));
      setFavoriteCounts(counts=>({...counts,[id]:Math.max(0,(counts[id]??product.favoritesCount??0)+(next?1:-1))}));
      if(!draftFavoriteNoticeShown.current){draftFavoriteNoticeShown.current=true;toast.info("Preview only. Customers' favorites are saved once your store is published.");}
      return;
    }
    setFavoritePending(id);
    try{
      const result=await catalogCraftApi.setFavorite(project.slug,id,next);
      setFavoriteIds(ids=>result.favorite?Array.from(new Set([...ids,id])):ids.filter(value=>value!==id));
      setFavoriteCounts(counts=>({...counts,[id]:result.count}));
    }catch(error){toast.error((error as Error).message||"Could not save this favorite.")}
    finally{setFavoritePending(null)}
  };
  useEffect(() => {
    loadProjects().then((p) => {
      setProjects(p);
      const legacy = localStorage.getItem("shinekatalog-projects");
      if (!p.length && legacy) {
        const migrated = JSON.parse(legacy);
        setProjects(migrated);
        persistProjects(migrated);
      }
    });
  }, []);
  useEffect(() => {
    if (projects.length)
      persistProjects(projects).catch(() =>
        toast.error("Your browser could not save more images."),
      );
  }, [projects]);
  const update = (next: Project) => {
    setProject(next);
    setProjects((p) => p.map((x) => (x.id === next.id ? next : x)));
  };
  const closeStorePreferences=()=>{if(settingsDirty&&!window.confirm("Discard your unsaved store preference changes?"))return;setSettingsDirty(false);setSettingsDialog(false)};
  const theme = project?.theme || DEFAULT_THEME;
  const templateCopy = TEMPLATE_COPY[theme.templateKey] || TEMPLATE_COPY.minimal;
  const currentVisibleSections = { ...DEFAULT_THEME.visibleSections!, ...(theme.visibleSections || {}) };
  const categories = project?.categories?.length
    ? project.categories
    : defaultCategories;
  const limits = project?.entitlements || PLAN_LIMITS[project?.plan || "free"];
  // Starter-only areas: shown with a lock badge and a preview page instead of a popup.
  const lockedAreas: OwnerArea[] = project ? [...(!limits.analytics?["insights"]:[]),...(!limits.assistant?["assistant"]:[]),...(!limits.seo?["seo"]:[]),...(!limits.customDomains?["domains"]:[]),...((project.plan||"free")!=="starter"?["team"]:[])] as OwnerArea[] : [];
  const planLabel = project?.plan === "starter" ? "Starter" : "Free";
  const starterPlan = planCatalog.find((item) => item.code === "starter");
  const starterPrice = Number(starterPlan?.amount_centavos || 29900) / 100;
  const starterSalePrice = starterPlan?.promotion ? Number(starterPlan.promotion.sale_amount_centavos) / 100 : null;
  const activeProductCount = project?.products.filter((item) => !item.planLocked).length || 0;
  const locationQuery = project?.locationVisibility === "exact" && project.latitude && project.longitude
    ? `${project.latitude},${project.longitude}`
    : project?.address || "";
  useEffect(()=>{
    const read=()=>{const value=new URLSearchParams(window.location.search).get('policy');setPublicPolicy(['terms','privacy','cookies','contact'].includes(value||'')?value as PolicyKey|'contact':null);};
    read();window.addEventListener('popstate',read);return()=>window.removeEventListener('popstate',read);
  },[]);
  useEffect(()=>{
    if(!project?.slug)return;const slug=project.slug;setExternalMediaAllowed(Boolean(readCookieChoices(slug)?.external_media));
    const changed=(event:Event)=>{const detail=(event as CustomEvent).detail;if(detail.slug!==slug)return;setExternalMediaAllowed(detail.choices.external_media);if(detail.choices.analytics)catalogCraftApi.recordEvent(slug,{event:'page_view',path:window.location.pathname}).catch(()=>{});};
    window.addEventListener('shinekatalog-cookie-choice',changed);return()=>window.removeEventListener('shinekatalog-cookie-choice',changed);
  },[project?.slug]);
  const openPublicPolicy=(value:PolicyKey|'contact'|null)=>{setPublicPolicy(value);setSelectedProduct(null);setMobileMenu(false);const url=new URL(window.location.href);url.hash='';if(value)url.searchParams.set('policy',value);else url.searchParams.delete('policy');window.history.pushState({},'',url);window.scrollTo({top:0});};
  const publicLocationVisible = Boolean(limits.publicLocationMap && project?.mapEnabled && project.locationVisibility !== "hidden" && locationQuery);
  const mapEmbedUrl = publicLocationVisible ? `https://www.google.com/maps?q=${encodeURIComponent(locationQuery)}&output=embed` : "";
  const directionsUrl = publicLocationVisible ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(locationQuery)}` : "";
  const locationDraftQuery = locationDraft.visibility === "exact" && locationDraft.latitude && locationDraft.longitude
    ? `${locationDraft.latitude},${locationDraft.longitude}`
    : locationDraft.address;
  const locationDraftMapUrl = locationDraftQuery ? `https://www.google.com/maps?q=${encodeURIComponent(locationDraftQuery)}&output=embed` : "";
  const locationReady = locationDraft.visibility === "hidden" || Boolean(locationDraft.address || (locationDraft.latitude && locationDraft.longitude));

  useEffect(() => {
    if (!contactDialog || !project) return;
    setLocationDraft({
      address: project.address || "",
      label: project.locationLabel || "",
      visibility: project.locationVisibility || "hidden",
      latitude: project.latitude || "",
      longitude: project.longitude || "",
      mapEnabled: Boolean(project.mapEnabled),
    });
  }, [contactDialog, project]);

  useEffect(() => {
    if (!contactDialog || limits.publicLocationMap || !locationDraft.mapEnabled) return;
    setLocationDraft(current => ({...current,mapEnabled:false}));
    toast.info("Publishing a storefront map is available in Starter. Your address and coordinates can still be saved privately.");
  }, [contactDialog, limits.publicLocationMap, locationDraft.mapEnabled]);

  const useCurrentStoreLocation = () => {
    if (!navigator.geolocation) {
      toast.error("Location access is not supported by this browser.");
      return;
    }
    setLocatingStore(true);
    navigator.geolocation.getCurrentPosition(
      ({coords}) => {
        setLocationDraft(current => ({
          ...current,
          visibility: "exact",
          latitude: coords.latitude.toFixed(7),
          longitude: coords.longitude.toFixed(7),
          mapEnabled: true,
        }));
        setLocatingStore(false);
        toast.success("Pin placed. Confirm that the preview points to your customer-facing location.");
      },
      () => {
        setLocatingStore(false);
        toast.error("We could not access your location. Allow location permission or enter the address manually.");
      },
      {enableHighAccuracy:true,timeout:12000,maximumAge:60000},
    );
  };
  const filteredOwnerProducts = useMemo(() => {
    const query = productSearch.trim().toLowerCase();
    return (project?.products || []).filter((item) => {
      const matchesSearch = !query || [item.name,item.brand,item.vendor,item.category].some(value=>String(value||"").toLowerCase().includes(query));
      const matchesCategory = productCategoryFilter === "all" || item.category === productCategoryFilter;
      const matchesAvailability = productAvailabilityFilter === "all" || (item.availability || "in_stock") === productAvailabilityFilter;
      const matchesStatus=productStatusFilter==="all"||(productStatusFilter==="locked"?item.planLocked:productStatusFilter==="hidden"?!item.planLocked&&item.isActive===false:!item.planLocked&&item.isActive!==false);
      return matchesSearch && matchesCategory && matchesAvailability && matchesStatus;
    });
  }, [project, productSearch, productCategoryFilter, productAvailabilityFilter, productStatusFilter]);
  const productPageCount = Math.max(1, Math.ceil(filteredOwnerProducts.length / productsPerPage));
  const currentProductPage = Math.min(productPage, productPageCount);
  const paginatedOwnerProducts = filteredOwnerProducts.slice((currentProductPage - 1) * productsPerPage, currentProductPage * productsPerPage);
  const updateTheme = (part: Partial<Theme>) => {
    if (project) update({ ...project, theme: { ...theme, ...part } });
  };
  const saveContactSettings = async (values: Partial<Project>) => {
    if (!project || !authToken || !ownsProject) throw new Error("Sign in as this store's owner first.");
    await catalogCraftApi.updateSettings(authToken, Number(project.id), {
      contact_email: values.contactEmail ?? project.contactEmail ?? "",
      inquiry_retention_days: values.inquiryRetentionDays ?? project.inquiryRetentionDays ?? 365,
      phone: values.phone ?? project.phone ?? "",
      address: values.address ?? project.address ?? "",
      business_hours: values.businessHours ?? project.businessHours ?? "",
      location_label: values.locationLabel ?? project.locationLabel ?? "",
      location_visibility: values.locationVisibility ?? project.locationVisibility ?? "hidden",
      latitude: values.latitude ?? project.latitude ?? "",
      longitude: values.longitude ?? project.longitude ?? "",
      ...(limits.publicLocationMap ? {map_enabled: values.mapEnabled ?? project.mapEnabled ?? false} : {}),
      ordering_instructions: values.orderingInstructions ?? project.orderingInstructions ?? "",
      currency_symbol: values.currencySymbol || project.currencySymbol || "₱",
      facebook_url: values.facebookUrl ?? project.facebookUrl ?? "",
      instagram_url: values.instagramUrl ?? project.instagramUrl ?? "",
      tiktok_url: values.tiktokUrl ?? project.tiktokUrl ?? "",
    });
    update({ ...project, ...values });
  };
  const uploadLogo = async (file?: File) => {
    if (!file || !project || !authToken || !ownsProject) return;
    setAppearanceUploading(true);
    try {
      await readImage(file);
      const uploaded = await catalogCraftApi.uploadMedia(authToken, Number(project.id), file, "logo");
      updateTheme({ logoImage: uploaded.url });
      toast.success("Logo uploaded. Save appearance to publish it.");
    } catch (e) {
      toast.error((e as Error).message);
    } finally {setAppearanceUploading(false);}
  };
  const saveAppearance = async () => {
    if (!project || !authToken || !ownsProject || appearanceSaving || appearanceUploading) return;
    const colors=[theme.navColor,theme.navTextColor,theme.accentColor,theme.backgroundColor,theme.sectionColor,theme.buttonColor,theme.buttonTextColor,theme.buttonHoverColor,theme.backCoverBackground,theme.backCoverText,theme.backCoverMuted,theme.backCoverAccent,theme.backCoverButton,theme.backCoverButtonText];
    if(colors.some(color=>!/^#[0-9a-fA-F]{6}$/.test(color)))return toast.error("Enter a complete six-digit hex color, such as #6044d4, before saving.");
    setAppearanceSaving(true);
    try {
      await catalogCraftApi.updateSettings(authToken, Number(project.id), {
        nav_color: theme.navColor, nav_text_color: theme.navTextColor, accent_color: theme.accentColor,
        background_color: theme.backgroundColor, button_color: theme.buttonColor,
        button_text_color: theme.buttonTextColor, button_hover_color: theme.buttonHoverColor,
        section_color: theme.sectionColor, theme_preset: theme.preset, template_key: theme.templateKey, logo_path: theme.logoImage || "",
        visible_sections: theme.visibleSections || DEFAULT_THEME.visibleSections,
        back_cover_background: theme.backCoverBackground, back_cover_text: theme.backCoverText,
        back_cover_muted: theme.backCoverMuted, back_cover_accent: theme.backCoverAccent,
        back_cover_button: theme.backCoverButton, back_cover_button_text: theme.backCoverButtonText,
      });
      setAppearanceSnapshot({ ...theme });
      setAppearanceOpen(false);
      toast.success("Store appearance saved and published to your storefront.");
    } catch (error) { toast.error((error as Error).message || "Appearance could not be saved."); } finally {setAppearanceSaving(false);}
  };
  const openAppearance = () => { setOwnerArea("storefront");setAppearanceTab("template");setAppearanceSnapshot({ ...theme }); setAppearanceOpen(true); };
  const closeAppearance = () => {
    if(appearanceSaving||appearanceUploading)return false;
    const changed = appearanceSnapshot && JSON.stringify(appearanceSnapshot) !== JSON.stringify(theme);
    if (changed && !window.confirm("Discard your unsaved appearance changes? Cancel to keep editing.")) return false;
    if (changed && project) update({ ...project, theme: { ...appearanceSnapshot } });
    setAppearanceOpen(false);
    return true;
  };
  const removeLogo = async () => {
    if (!project || !authToken || !ownsProject) return;
    updateTheme({ logoImage: undefined });
    toast.info("Generated initials selected. Save appearance to publish it.");
  };
  const create = (e: FormEvent) => {
    e.preventDefault();
    if (!storeName.trim()) return toast.error("Enter your store name first.");
    setLoading(true);
    setTimeout(() => {
      const next: Project = {
        id: `guest-${crypto.randomUUID()}`,
        slug: slugify(storeName),
        name: storeName.trim(),
        initials: initials(storeName),
        createdAt: new Date().toISOString(),
        status: "draft",
        plan: "free",
        products: samples(storeName.trim()),
        hero: defaultHero(storeName.trim()),
        theme: { ...DEFAULT_THEME },
        categories: [...defaultCategories],
        currencySymbol: "₱",
      };
      setProjects((p) => [next, ...p]);
      setProject(next);
      setScreen("shop");
      setLoading(false);
      toast.success(`${next.name} is generated. Preview it, then publish.`);
    }, 650);
  };
  const saveOwnerDraft = async (token: string) => {
    if (!project) throw new Error("Generate your store first.");
    const saved = apiStoreToProject(await catalogCraftApi.generateStore(token, project.name));
    setOwnedStoreIds((ids) => Array.from(new Set([...ids, saved.id])));
    setProjects((items) => [saved, ...items.filter((item) => item.id !== project.id)]);
    setProject(saved);
    setScreen("dashboard");
    toast.success("Store saved as a draft. Complete the setup checklist, then publish.");
  };
  const authenticate = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const email = String(data.get("email") || "");
    const password = String(data.get("password") || "");
    setLoading(true);
    try {
      if (authMode === "register") {
        const result = await catalogCraftApi.register({
          name: String(data.get("name") || ""), email, password,
          password_confirmation: String(data.get("password_confirmation") || ""),
          store_name: authIntent === "publish" ? String(project?.name || "") : authIntent==="invite"?undefined:String(data.get("store_name") || ""),
          invite_token: authIntent==="invite"?teamInviteToken:undefined,
          legal_consent: data.get("legal_consent") === "on",
        });
        setPendingVerificationEmail(result.email);
        setVerificationDeliveryFailed(result.email_delivery_failed);
        setAuthDialog(false);
        setVerificationDialog(true);
        if(result.email_delivery_failed) toast.error(result.message); else toast.success(authIntent==="invite"?"Verification email sent. Confirm your email, then review the invitation.":"Verification email sent. Your store name is reserved for 24 hours.");
        return;
      }
      const result = await catalogCraftApi.login({ email, password });
      setAuthToken(result.token);
      setOwner(result.user as Owner);
      sessionStorage.setItem("shinekatalog-owner-token", result.token);
      setAuthDialog(false);
      if (authIntent === "publish") {
        await saveOwnerDraft(result.token);
      } else if(authIntent==="invite") {
        setScreen("teamInvite");
        setTeamInvite(await catalogCraftApi.teamInvitation(teamInviteToken));
      } else {
        const stores = await catalogCraftApi.stores(result.token) as any[];
        setOwnedStoreIds(stores.map((store) => String(store.id)));
        setAvailableStores(stores.map(store=>({id:String(store.id),name:store.name,access_role:store.access_role||"owner"})));
        if (stores.length) {
          const selected = apiStoreToProject(await catalogCraftApi.getStore(result.token, stores[0].id));
          setProject(selected);
          setScreen("dashboard");
        } else {
          setScreen("landing");
          window.setTimeout(()=>document.getElementById("store-name")?.focus(),100);
        }
        toast.success(stores.length ? "Welcome back to your owner account." : "Welcome back. Create your first store to continue.");
      }
    } catch (error) {
      const apiError = error as Error & { details?: { code?: string; email?: string } };
      if (apiError.details?.code === "EMAIL_UNVERIFIED" || apiError.details?.code === "EMAIL_PENDING_VERIFICATION") {
        setPendingVerificationEmail(apiError.details?.email || email);
        setVerificationDeliveryFailed(apiError.details?.code === "EMAIL_PENDING_VERIFICATION");
        setAuthDialog(false);
        setVerificationDialog(true);
        toast.info(apiError.message);
        return;
      }
      toast.error((error as Error).message || "Authentication failed.");
    } finally {
      setLoading(false);
    }
  };
  const requestPublish = async () => {
    if (!project) return;
    if (!authToken) {
      setAuthIntent("publish");
      setAuthMode("register");
      setAuthDialog(true);
      return;
    }
    setPublishing(true);
    try { await saveOwnerDraft(authToken); }
    catch (error) { toast.error((error as Error).message || "The store could not be saved."); }
    finally { setPublishing(false); }
  };
  const logout = async () => {
    const token = authToken;
    sessionStorage.removeItem("shinekatalog-owner-token");
    setAuthToken(""); setOwner(null); setOwnedStoreIds([]);
    if (["dashboard","admin","creative","adminCreative","adminPolicies"].includes(screen)) { setProject(null); setScreen("landing"); }
    try { if (token) await catalogCraftApi.logout(token); } catch {}
    toast.success("You are signed out.");
  };
  const openOwnerDashboard = async () => {
    if (!authToken) { setAuthIntent("dashboard"); setAuthMode("login"); setAuthDialog(true); return; }
    try {
      const stores = await catalogCraftApi.stores(authToken) as any[];
      if(!Array.isArray(stores))throw new Error("The API returned an unexpected store list. Check that the frontend and Laravel API versions match.");
      if (!stores.length) return toast.info("Generate and publish your first store.");
      const selected = apiStoreToProject(await catalogCraftApi.getStore(authToken, stores[0].id));
      setOwnedStoreIds(stores.map((store) => String(store.id)));
      setAvailableStores(stores.map(store=>({id:String(store.id),name:store.name,access_role:store.access_role||"owner"})));
      setProject(selected); setOwnerArea("overview"); setScreen("dashboard");
    } catch (error) {
      const failure=error as Error & {status?:number};
      if(failure.status===401||failure.status===419){
        sessionStorage.removeItem("shinekatalog-owner-token");
        setAuthToken("");setOwner(null);setOwnedStoreIds([]);setAvailableStores([]);
        setAuthIntent("dashboard");setAuthMode("login");setAuthDialog(true);
        toast.error("Your sign-in expired. Sign in again to open the owner dashboard.");
      }else if(error instanceof TypeError){
        toast.error("Could not reach the API. Start Laravel and check NEXT_PUBLIC_SHINEKATALOG_API_URL in frontend/.env.local.");
      }else{
        toast.error(failure.message?`Owner dashboard could not load: ${failure.message}`:"Your owner dashboard could not be loaded.");
      }
    }
  };
  const acceptTeamInvitation=async()=>{
    if(!authToken||!teamInviteToken||!teamInvite)return;
    setTeamInviteBusy(true);
    try{
      const result=await catalogCraftApi.acceptTeamInvitation(authToken,teamInviteToken);
      const stores=await catalogCraftApi.stores(authToken) as any[];
      setOwnedStoreIds(stores.map(store=>String(store.id)));
      setAvailableStores(stores.map(store=>({id:String(store.id),name:store.name,access_role:store.access_role||"owner"})));
      const selected=apiStoreToProject(await catalogCraftApi.getStore(authToken,result.store_id));
      setProject(selected);setOwnerArea("overview");setTeamInvite(null);setTeamInviteToken("");setScreen("dashboard");
      window.history.replaceState({},"",window.location.pathname);
      toast.success(`You joined ${result.store_name}.`);
    }catch(error){toast.error((error as Error).message||"The invitation could not be accepted.");}
    finally{setTeamInviteBusy(false);}
  };
  const declineTeamInvitation=async()=>{
    if(!authToken||!teamInviteToken)return;
    setTeamInviteBusy(true);
    try{await catalogCraftApi.declineTeamInvitation(authToken,teamInviteToken);setTeamInvite(null);setTeamInviteToken("");setScreen("landing");window.history.replaceState({},"",window.location.pathname);toast.success("Invitation declined.");}
    catch(error){toast.error((error as Error).message||"The invitation could not be declined.");}
    finally{setTeamInviteBusy(false);}
  };
  const switchStore=async(storeId:string)=>{
    if(!authToken||storeId===project?.id)return;
    try{const next=apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(storeId)));setProject(next);setOwnerArea("overview");setOwnerActivity(await catalogCraftApi.ownerActivity(authToken,Number(storeId)).catch(()=>null));}
    catch(error){toast.error((error as Error).message||"That store could not be opened.");}
  };
  const openSuperadmin = async () => {
    if (!authToken || owner?.platform_role !== "superadmin") return toast.error("Superadmin access is required.");
    try {
      const [overview, users, stores, promos, plans, partnerSettings, creativeSummary, creativeRatesResult, creativePaymentsResult] = await Promise.all([catalogCraftApi.adminOverview(authToken), catalogCraftApi.adminUsers(authToken), catalogCraftApi.adminStores(authToken), catalogCraftApi.adminPromotions(authToken), catalogCraftApi.adminPlans(authToken), catalogCraftApi.adminDomainPartnerSettings(authToken),catalogCraftApi.adminCreativeSummary(authToken).catch(()=>({needs_action:0,unread_replies:0,new_requests:0,payments:0,revision_requests:0,recent:[],legacy_backend:true})),catalogCraftApi.adminCreativeRates(authToken).then(data=>({data,failed:false})).catch(()=>({data:[],failed:true})),catalogCraftApi.adminCreativePaymentMethods(authToken).then(data=>({data,failed:false})).catch(()=>({data:[],failed:true}))]);
      const creativeBackendUnavailable = creativeRatesResult.failed || creativePaymentsResult.failed;
      setAdminCreativeSummary(creativeBackendUnavailable ? {...creativeSummary,legacy_backend:true} : creativeSummary); setCreativeRates(creativeRatesResult.data); setCreativePaymentMethods(creativePaymentsResult.data); setAdminOverview(overview); setPlatformUsers(users.data); setUserPage(users.current_page); setUserLastPage(users.last_page); setPlatformStores(stores.data); setStorePage(stores.current_page); setStoreLastPage(stores.last_page); setPromotions(promos); setAdminPlans(plans); setAdminDomainPartners(partnerSettings); setAdminWorkspace("overview"); setAdminNavOpen(false); setScreen("admin");
    } catch (error) { toast.error((error as Error).message || "The platform dashboard could not be loaded."); }
  };
  const refreshAdminCreativeSummary=async()=>{if(authToken&&owner?.platform_role==="superadmin")setAdminCreativeSummary(await catalogCraftApi.adminCreativeSummary(authToken))};
  useEffect(()=>{
    if(!authToken||owner?.platform_role!=="superadmin"||!(["admin","adminCreative"] as string[]).includes(screen))return;
    const check=()=>{if(document.visibilityState==="visible")void refreshAdminCreativeSummary().catch(()=>{})};
    const interval=window.setInterval(check,120000);window.addEventListener("focus",check);
    return ()=>{window.clearInterval(interval);window.removeEventListener("focus",check)};
  },[authToken,owner?.platform_role,screen]);
  const publish = async () => {
    if (!project || !authToken) return false;
    setPublishing(true);
    try {
      const next = apiStoreToProject(await catalogCraftApi.publishStore(authToken, Number(project.id), true));
      update(next);
      toast.success("Store published. Your public link is ready.");return true;
    } catch (error) {
      toast.error((error as Error).message || "The store could not be published.");return false;
    } finally {
      setPublishing(false);
    }
  };
  const publicLink = project && typeof window !== "undefined" ? `${window.location.origin}/store/${encodeURIComponent(project.slug)}` : "";
  const ownsProject = !!project && ownedStoreIds.includes(project.id);
  const canProject=(permission:string)=>!project||project.accessRole==="owner"||(project.permissions||[]).includes(permission);
  const ownerOnlyPermissions=new Set(["team.view","team.invite","team.manage","billing.view","billing.manage","policies.view","policies.edit","policies.publish"]);
  const permissionLabel=(permission:string)=>({"overview.view":"View dashboard overview","catalog.view":"View products and categories","products.create":"Add products","products.edit":"Edit products","products.delete":"Delete products","products.visibility":"Show or hide products","products.export":"Export products","products.import":"Import products","media.upload":"Upload product media","categories.manage":"Add, edit, and delete categories","appearance.edit":"Edit storefront appearance","story.edit":"Edit store story","contact.edit":"Edit contact and ordering","reviews.view":"View customer reviews","reviews.moderate":"Reply to and moderate reviews","support.view":"View Catalog Help conversations","support.respond":"Send messages and request support work","insights.view":"View Insights","seo.view":"View SEO settings","seo.edit":"Edit SEO settings","assistant.view":"View Store Assistant","assistant.edit":"Edit Store Assistant","domains.view":"View custom domains","domains.manage":"Connect, verify, and remove custom domains","store.publish":"Publish or unpublish store","store.backup":"Create and restore store backups","store.settings":"Edit general store settings"} as Record<string,string>)[permission]||permission.replaceAll("."," ");
  const renderPermissionControls=(selected:string[],setSelected:(value:string[])=>void)=>Object.entries(permissionCatalog).map(([group,keys])=><fieldset className="team-permission-group" key={group}><legend>{group}</legend><div>{keys.map(key=>{const locked=ownerOnlyPermissions.has(key);return <label key={key} className={locked?"locked":""}><input type="checkbox" checked={selected.includes(key)} disabled={locked} onChange={event=>{const next=event.target.checked?[...selected,key]:selected.filter(value=>value!==key);setSelected(next)}}/><span>{permissionLabel(key)}{locked&&<small>Owner only</small>}</span></label>})}</div></fieldset>);
  const heroes = project?.hero?.length
    ? project.hero
    : project
      ? defaultHero(project.name)
      : [];
  useEffect(() => {
    if (screen !== "shop" || heroes.length < 2) return;
    const timer = setInterval(
      () => setSlide((s) => (s + 1) % heroes.length),
      5000,
    );
    return () => clearInterval(timer);
  }, [screen, heroes.length]);
  const visible = useMemo(
    () =>
      (project?.products.filter(
        (p) => {
          const summary = catalogProductSummary(p);
          return p.isActive!==false&&!p.planLocked&&(active === "All" || p.category === active) &&
          `${p.name} ${p.description} ${p.category} ${p.vendor || ""} ${p.brand || ""}`
            .toLowerCase()
            .includes(search.toLowerCase().trim()) &&
          (minimumPrice === "" || summary.price >= Number(minimumPrice)) &&
          (maximumPrice === "" || summary.price <= Number(maximumPrice)) &&
          (availabilityFilter === "all" || availabilityFilter === "orderable" && summary.availability !== "out_of_stock" || summary.availability === availabilityFilter);
        },
      ) ?? []).sort((a,b)=>{
        const order=project?.defaultProductOrder||"newest";
        if(order==="name_asc")return a.name.localeCompare(b.name,undefined,{sensitivity:"base"});
        if(order==="price_asc")return catalogProductSummary(a).price-catalogProductSummary(b).price;
        if(order==="price_desc")return catalogProductSummary(b).price-catalogProductSummary(a).price;
        const aTime=Date.parse(a.createdAt||"")||0,bTime=Date.parse(b.createdAt||"")||0;
        return order==="oldest"?aTime-bTime:bTime-aTime;
      }),
    [project, active, search, minimumPrice, maximumPrice, availabilityFilter],
  );
  const openCatalogProduct = (product: Product) => {
    if (!project) return;
    setSelectedProduct(product);
    setShowProductVideo(false);
    if(readCookieChoices(project.slug)?.analytics)catalogCraftApi.recordEvent(project.slug, { event: "product_view", product_id: Number(product.id), path: window.location.pathname }).catch(() => {});
    setSelectedVariation(0);
    setGalleryIndex(0);
  };
  useEffect(() => {
    if (screen !== "shop" || publicPolicy) return;
    const nodes = document.querySelectorAll<HTMLElement>(".reveal");
    const observer = new IntersectionObserver(
      (entries) => entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("revealed");
          observer.unobserve(entry.target);
        }
      }),
      { threshold: 0.12 },
    );
    nodes.forEach((node) => observer.observe(node));
    return () => observer.disconnect();
  }, [screen, publicPolicy, project?.id, visible, active, search]);
  const openProductEditor = (p?: Product) => {
    if(p&&!canProject("products.edit"))return toast.error("Your team role does not allow editing products.");
    if(!p&&!canProject("products.create"))return toast.error("Your team role does not allow adding products.");
    if (p?.planLocked) { setFreeSelection(project?.products.filter((item)=>!item.planLocked).map((item)=>item.id) || []); setFreeSelectionDialog(true); return; }
    if (!p && project && project.products.filter((item)=>!item.planLocked).length >= limits.products) {
      setUpgradeDialog(true);
      return;
    }
    clearPendingProductVideo();
    setEditorDirty(false);setVariationPreview(0);setQuickCategory('');
    setEditing(p || null);
    setEditorSection("essentials");setEditorPreviewName(p?.name||"");setEditorPreviewPrice(p?.price??20);setEditorPreviewAvailability(p?.availability||"in_stock");
    setSpecCategory(p?.category||project?.categories?.[0]||"");setSpecText(p?.highlights||"");
    setShowProductVideo(false);
    setProductImages((p?.images || []).filter(Boolean).slice(0, limits.images));
    setVariations(
      p?.variations?.length
        ? p.variations
        : [
            {
              id: crypto.randomUUID(),
              name: "Standard",
              price: p?.price || 20,
            },
          ],
    );
    if (project && authToken && ownsProject) catalogCraftApi.affiliateStatus(authToken,Number(project.id)).then(setAffiliateStatus).catch(()=>{});
    setProductDialog(true);
  };
  const addProductImages = async (files: FileList | null) => {
    const file=files?.[0]; if(!file||!project||!authToken||!ownsProject)return;
    try {
      if(productImages.length>=limits.images)throw new Error(`Your ${planLabel} plan has no more image slots for this product.`);
      await readImage(file);
      const url=URL.createObjectURL(file);
      const photo=new Image();photo.src=url;
      try{await photo.decode()}catch{URL.revokeObjectURL(url);throw new Error("This photo could not be opened.")}
      setPendingPhoto({file,url,width:photo.naturalWidth,height:photo.naturalHeight});
      setPhotoFit("cover");setPhotoX(50);setPhotoY(50);setPhotoZoom(1);
    }catch(error){toast.error((error as Error).message)}
  };
  const closePhotoPreview=()=>{if(pendingPhoto)URL.revokeObjectURL(pendingPhoto.url);setPendingPhoto(null)};
  const savePhotoPlacement=async()=>{
    if(!pendingPhoto||!project||!authToken)return;
    try {setPhotoUploading(true);
      const result=await catalogCraftApi.uploadMedia(authToken,Number(project.id),pendingPhoto.file,"product",{fit:photoFit,focal_x:photoX,focal_y:photoY,zoom:photoZoom});
      setEditorDirty(true);setProductImages(items=>[...items,result.url].slice(0,limits.images));
      closePhotoPreview();toast.success("Photo optimized. Save the product to publish it.");
    }catch(error){toast.error((error as Error).message)}finally{setPhotoUploading(false)}
  };
  const uploadVideo=async(file?:File)=>{
    if(!file||!project||!authToken)return;
    try {if(file.size>30*1024*1024)throw new Error("Choose a video no larger than 30 MB.");
      if(!editing){
        const url=URL.createObjectURL(file);
        if(pendingProductVideo)URL.revokeObjectURL(pendingProductVideo.url);
        setPendingProductVideo({file,url});setEditorDirty(true);
        toast.success("Video preview ready. Add the product to upload it.");
        return;
      }
      setVideoUploading(true);
      await catalogCraftApi.uploadProductVideo(authToken,Number(project.id),Number(editing.id),file);
      const next=apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(project.id)));
      update(next);setEditing(next.products.find(item=>item.id===editing.id)||null);
      toast.success("Video queued for compression. Refresh status shortly.");
    }catch(error){toast.error((error as Error).message)}finally{setVideoUploading(false)}
  };
  const saveProduct = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    // Hidden editor sections retain their fields and native constraints until save.
    const editorFields=Array.from(e.currentTarget.querySelectorAll('input,select,textarea')) as Array<HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement>;
    const firstInvalid=editorFields
      .find(element=>element.willValidate && !element.checkValidity());
    if(firstInvalid){
      const section=firstInvalid.closest<HTMLElement>('[data-product-section]')?.dataset.productSection as typeof editorSection|undefined;
      if(section)setEditorSection(section);
      requestAnimationFrame(()=>{firstInvalid.focus();firstInvalid.reportValidity()});
      return;
    }
    if(pendingPhoto){setEditorSection("media");showPhotoPreview();return toast.error("Click “Use this photo” to add your photo, or Cancel it, then save.");}
    if (!project || !authToken || !ownsProject) return;
    const d = new FormData(e.currentTarget),
      category = d.get("category") as Category;
    const cleaned = variations.filter((v) => v.name.trim() && v.price >= 0);
    const fallback = Number(d.get("price"));
    const categoryId = project.categoryIds?.[category];
    if (!categoryId) return toast.error("The category could not be resolved. Refresh the dashboard and try again.");
    const finalVariations = cleaned.length ? cleaned : [{ id: crypto.randomUUID(), name: "Standard", price: fallback }];
    const body = {
      category_id: Number(categoryId), name: String(d.get("name")), description: String(d.get("description")), highlights: specText.trim() || null,
      vendor: String(d.get("vendor") || "").trim() || null, brand: String(d.get("brand") || "").trim() || null,
      price: cleaned[0]?.price ?? fallback, badge: String(d.get("badge")) || null, availability: String(d.get("availability") || "in_stock"), is_active:d.get("storefrontVisible")==="on",
      sales_channel: String(d.get("salesChannel") || "catalog"), external_purchase_url: String(d.get("externalPurchaseUrl") || "").trim() || null, external_button_label: String(d.get("externalButtonLabel") || "Buy on Shopee").trim() || "Buy on Shopee",
      reviews_enabled: d.get("reviewsEnabled") === "on", ratings_visible: d.get("ratingsVisible") === "on", reviews_visible: d.get("reviewsVisible") === "on", reviews_require_approval: d.get("reviewsRequireApproval") === "on",
      images: productImages.filter(Boolean).map((path) => ({ path, alt_text: String(d.get("name")) })),
      variations: finalVariations.map((variation) => ({ name: variation.name, price: variation.price, availability:variation.availability||"in_stock",image_path:variation.imagePath&&productImages.includes(variation.imagePath)?variation.imagePath:null })),
    };
    try {
      let videoUploadError:string|null=null;
      if (["shopee","both"].includes(body.sales_channel) && affiliateStatus?.requires_acceptance) {
        if (d.get("affiliateConsent") !== "on") {setEditorSection("visibility");throw new Error("Confirm the affiliate obligations before adding a Shopee link.");}
        await catalogCraftApi.acceptAffiliate(authToken,Number(project.id),affiliateStatus.version);
        setAffiliateStatus({...affiliateStatus,requires_acceptance:false,accepted_at:new Date().toISOString()});
      }
      if (editing) await catalogCraftApi.updateProduct(authToken, Number(project.id), Number(editing.id), body);
      else {
        const created=await catalogCraftApi.createProduct(authToken, Number(project.id), body) as {id?:number|string};
        if(pendingProductVideo){
          if(created?.id){
            try{await catalogCraftApi.uploadProductVideo(authToken,Number(project.id),Number(created.id),pendingProductVideo.file)}
            catch(error){videoUploadError=(error as Error).message||"Video upload failed."}
          }else videoUploadError="The product was added, but its video could not be attached. Edit the saved product and upload it there.";
        }
      }
      const refreshed = apiStoreToProject(await catalogCraftApi.getStore(authToken, Number(project.id)));
      update(refreshed);
      setProductDialog(false);
      clearPendingProductVideo();
      if(videoUploadError)toast.error(`Product added, but video upload failed: ${videoUploadError} Edit the product to retry.`);
      else toast.success(editing ? "Product and gallery updated everywhere." : "Product added and storefront refreshed.");
    } catch (error) { toast.error((error as Error).message || "Product could not be saved."); }
  };
  const removeProduct = async (id: string) => {
    if(!canProject("products.delete"))return toast.error("Your team role does not allow deleting products.");
    if (project && authToken) {
      try {
        if(!confirm('Delete this product and its media permanently? Hiding it keeps the product for later.'))return;
        await catalogCraftApi.deleteProduct(authToken, Number(project.id), Number(id));
      update({
        ...project,
        products: project.products.filter((p) => p.id !== id),
      });
        toast.success("Product deleted from the database.");
      } catch (error) { toast.error((error as Error).message || "Product could not be deleted."); }
    }
  };
  const loadTeamData=async()=>{
    if(!project||!authToken)return null;
    const data=await catalogCraftApi.admins(authToken,Number(project.id));
    setAdmins(data.members);setTeamInvitations(data.invitations);setTeamRoles(data.roles);setPermissionCatalog(data.permission_catalog);
    return data;
  };
  const openAdmins = async () => {
    if (!project || !authToken) return;
    if(project.accessRole==='admin')return toast.error('Only the store owner can manage team access.');
    if(project.plan!=='starter'){setUpgradeDialog(true);return;}
    try { const data=await loadTeamData();if(data){setInviteRole("manager");setInvitePermissions(data.roles.manager?.permissions||[]);setOwnerArea('team');setAdminDialog(true);} }
    catch (error) { toast.error((error as Error).message); }
  };
  const showTeamWorkspace = async () => {
    if (!project || !authToken) return;
    if(project.accessRole==='admin')return toast.error('Only the store owner can manage team access.');
    if(project.plan!=='starter'){setUpgradeDialog(true);return;}
    try { const data=await loadTeamData();if(data){setInviteRole("manager");setInvitePermissions(data.roles.manager?.permissions||[]);setOwnerArea('team');} }
    catch (error) { toast.error((error as Error).message); }
  };
  const openSeo = () => {
    if(!project)return;
    if(!canProject('seo.edit'))return toast.error('Your team role does not allow editing SEO settings.');
    if(project.plan!=='starter'){setUpgradeDialog(true);return;}
    setOwnerArea('seo');setSeoDirty(false);setSeoDialog(true);
  };
  const showSeoWorkspace = () => {
    if(!project)return;
    if(!canProject('seo.view'))return toast.error('Your team role does not allow access to SEO.');
    if(project.plan!=='starter'){setUpgradeDialog(true);return;}
    setOwnerArea('seo');
  };
  const openAnalytics = async () => {
    if (!project || !authToken) return;
    if(!canProject('insights.view'))return toast.error('Your team role does not allow access to Insights.');
    try { setAnalytics(await catalogCraftApi.analytics(authToken, Number(project.id))); setOwnerArea("insights"); setAnalyticsDialog(false); }
    catch (error) { toast.error((error as Error).message); if ((project.plan || "free") === "free") setUpgradeDialog(true); }
  };
  const openAssistant = async () => {
    if (!project || !authToken) return;
    if(!canProject('assistant.view'))return toast.error('Your team role does not allow access to Store Assistant.');
    if (!limits.assistant) { setUpgradeDialog(true); return; }
    try { setAssistantData(await catalogCraftApi.ownerAssistant(authToken, Number(project.id))); setOwnerArea("assistant"); setAssistantDialog(false); }
    catch (error) { toast.error((error as Error).message); }
  };
  const refreshOwnerActivity = async () => {
    if (!project || !authToken || project.id.startsWith("guest-")) return;
    try { setOwnerActivity(await catalogCraftApi.ownerActivity(authToken,Number(project.id))); }
    catch(error) { console.warn("Owner activity summary unavailable",error); }
  };
  useEffect(()=>{if(screen!=='dashboard'||!authToken||!project||project.id.startsWith('guest-'))return;let active=true,inFlight=false,failures=0,last=0;let timer:ReturnType<typeof setTimeout>;const poll=async()=>{if(!active||inFlight||document.visibilityState!=='visible'||Date.now()-last<15000)return;inFlight=true;last=Date.now();try{const result=await catalogCraftApi.ownerActivity(authToken,Number(project.id));if(active)setOwnerActivity(result);failures=0}catch{failures=Math.min(3,failures+1)}finally{inFlight=false}};const tick=async()=>{await poll();if(active)timer=setTimeout(tick,60000*Math.pow(2,failures))};void tick();window.addEventListener('focus',poll);document.addEventListener('visibilitychange',poll);return()=>{active=false;clearTimeout(timer);window.removeEventListener('focus',poll);document.removeEventListener('visibilitychange',poll)}},[screen,authToken,project?.id]);
  const openReviews = () => {setActivityOpen(false);setOwnerArea("reviews")};
  const openCatalogHelp = async () => {
    if(!project || !authToken)return;
    if(!canProject('support.view'))return toast.error('Your team role does not allow access to Catalog Help.');
    try{setCreativeRequests(await catalogCraftApi.creativeRequests(authToken,Number(project.id)));setActivityOpen(false);setOwnerHelpOpen(false);setStudioNavOpen(false);setOwnerArea("help");setScreen("dashboard")}
    catch(error){toast.error((error as Error).message||"Catalog Help could not be loaded.")}
  };
  const unpublish = async () => {
    if(!project || !authToken)return;
    setPublishing(true);
    try {const next=apiStoreToProject(await catalogCraftApi.unpublishStore(authToken,Number(project.id)));update(next);setUnpublishConfirm(false);toast.success("Store unpublished. Your catalog remains saved.")}
    catch(error){toast.error((error as Error).message||"Could not unpublish the store.")}
    finally{setPublishing(false)}
  };
  const sendChat = async (intent?: string, message?: string) => {
    if (!project || chatLoading) return;
    const text = message?.trim();
    if (text) setChatMessages(items => [...items, { sender: "customer", text }]);
    else if (intent) {
      const label = chatConfig?.quick_replies.find(item => item.intent === intent)?.label || intent;
      setChatMessages(items => [...items, { sender: "customer", text: label }]);
    }
    setChatLoading(true);
    try {
      const result = await catalogCraftApi.assistantReply(project.slug, {
        session_id: chatSessionId || undefined,
        product_id: selectedProduct && !selectedProduct.id.startsWith("guest-") ? Number(selectedProduct.id) : undefined,
        intent,
        message: text || undefined,
      });
      setChatSessionId(result.session_id);
      setChatHandoff(result.handoff || {});
      setChatMessages(items => [...items, { sender: "assistant", text: result.reply }]);
    } catch (error) { toast.error((error as Error).message || "The store assistant is unavailable."); }
    finally { setChatLoading(false); }
  };
  const openStorefront = async () => {
    if (!project || !authToken || !ownsProject) return setScreen("shop");
    try {
      const refreshed = project.status === "published"
        ? apiStoreToProject(await catalogCraftApi.publicStore(project.slug))
        : apiStoreToProject(await catalogCraftApi.getStore(authToken, Number(project.id)));
      const preview = project.status === "published" ? refreshed : { ...refreshed, products: refreshed.products.filter((item)=>!item.planLocked).slice(0,refreshed.entitlements?.products || 9).map((item)=>({...item,images:(item.images || [item.image]).slice(0,refreshed.entitlements?.images || 3)})) };
      setProject(preview);
      setSelectedProduct(null);
      setGalleryIndex(0);
      setSelectedVariation(0);
      setScreen("shop");
    } catch (error) {
      toast.error((error as Error).message || "The latest storefront could not be loaded.");
    }
  };
  const openDomains = async () => {
    if (!project || !authToken) return;
    if(!canProject('domains.manage'))return toast.error('Your team role does not allow managing custom domains.');
    if (!limits.customDomains) { setUpgradeDialog(true); return; }
    try { const [items,partners]=await Promise.all([catalogCraftApi.domains(authToken, Number(project.id)),catalogCraftApi.domainPartners()]);setDomains(items);setDomainPartners(partners);setOwnerArea('domains');setDomainFormDirty(false);setDomainDialog(true); }
    catch (error) { toast.error((error as Error).message); }
  };
  const showDomainsWorkspace = async () => {
    if (!project || !authToken) return;
    if(!canProject('domains.view'))return toast.error('Your team role does not allow viewing custom domains.');
    if (!limits.customDomains) { setUpgradeDialog(true); return; }
    try { const [items,partners]=await Promise.all([catalogCraftApi.domains(authToken, Number(project.id)),catalogCraftApi.domainPartners()]);setDomains(items);setDomainPartners(partners);setDomainFormDirty(false);setOwnerArea('domains'); }
    catch (error) { toast.error((error as Error).message); }
  };
  const beginCheckout = async (plan: "starter") => {
    if (!project || !authToken) return toast.error("Sign in to upgrade this store.");
    try { const result = await catalogCraftApi.startCheckout(authToken, Number(project.id), plan); if(result.checkout_url)window.location.assign(result.checkout_url); }
    catch (error) { toast.error((error as Error).message || "Checkout could not be started."); }
  };
  const checkLatestPayment = async () => {
    if (!project || !authToken) return;
    try {
      const result = await catalogCraftApi.confirmPayment(authToken, Number(project.id));
      const refreshed = apiStoreToProject(await catalogCraftApi.getStore(authToken, Number(project.id)));
      update(refreshed);
      if (result.status === "active") { setUpgradeDialog(false); toast.success("Starter features are now active."); }
      else if(result.status==="expired")toast.info(result.message||"This checkout expired. Start a new payment request.");
      else toast.info(result.message || "PayMongo is still confirming the payment.");
    } catch (error) { toast.error((error as Error).message || "The payment could not be checked."); }
  };
  const exportCsv = async () => {
    if (!project || !authToken) return;
    if (project.plan !== "starter") { setUpgradeDialog(true); return; }
    try { const blob=await catalogCraftApi.exportProducts(authToken,Number(project.id));const url=URL.createObjectURL(blob);const a=document.createElement("a");a.href=url;a.download=`${project.slug}-products.csv`;a.click();URL.revokeObjectURL(url); }
    catch(error){toast.error((error as Error).message);}
  };
  const importCsv = async (file?: File) => {
    if (!file || !project || !authToken) return;
    if (project.plan !== "starter") { setUpgradeDialog(true); return; }
    try { const result=await catalogCraftApi.importProducts(authToken,Number(project.id),file);const refreshed=apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(project.id)));update(refreshed);toast.success(`${result.imported} products imported.`); }
    catch(error){toast.error((error as Error).message);}
  };
  const openHeroEditor = (item?: HeroSlide) => {
    const draft={eyebrow:item?.eyebrow||"New collection",title:item?.title||"",copy:item?.copy||"",button:item?.button||"Shop Collection"};
    setOwnerArea("storefront");setEditingSlide(item||null);setHeroDraft(draft);setHeroImage(item?.image||"");
    setHeroSnapshot(JSON.stringify({...draft,image:item?.image||""}));setHeroPreviewDevice("desktop");setHeroDialog(true);
  };
  const closeHeroEditor=()=>{
    if(heroSaving||heroUploading)return;
    if(JSON.stringify({...heroDraft,image:heroImage})!==heroSnapshot&&!window.confirm("Discard your unsaved slide changes? Cancel to keep editing."))return;
    setHeroDialog(false);
  };
  const saveHero = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!project || !authToken || !ownsProject || heroSaving || heroUploading) return;
    if(!heroImage)return toast.error("Upload a carousel image before saving.");
    const body={eyebrow:heroDraft.eyebrow.trim(),title:heroDraft.title.trim(),copy:heroDraft.copy.trim(),button_label:heroDraft.button.trim(),image_path:heroImage};
    if(!body.title||!body.button_label)return toast.error("Enter a headline and button label.");
    setHeroSaving(true);
    try {
      const row:any=editingSlide?await catalogCraftApi.updateHeroSlide(authToken,Number(project.id),Number(editingSlide.id),body):await catalogCraftApi.createHeroSlide(authToken,Number(project.id),body);
      const saved:HeroSlide={id:String(row.id),eyebrow:row.eyebrow||"",title:row.title,copy:row.copy||"",button:row.button_label,image:row.image_path};
      update({...project,hero:editingSlide?(project.hero||[]).map(h=>h.id===editingSlide.id?saved:h):[...(project.hero||[]),saved]});
      setSlide(0);setHeroDialog(false);toast.success("Carousel updated.");
    } catch (error) { toast.error((error as Error).message || "The carousel could not be saved."); }
    finally{setHeroSaving(false);}
  };
  const removeHero = async (id: string) => {
    if (!project || !authToken || !ownsProject) return;
    if ((project.hero || []).length <= 1) return toast.error("Keep at least one carousel slide.");
    try { await catalogCraftApi.deleteHeroSlide(authToken, Number(project.id), Number(id)); update(apiStoreToProject(await catalogCraftApi.getStore(authToken, Number(project.id)))); setSlide(0); toast.success("Carousel slide removed."); }
    catch (error) { toast.error((error as Error).message); }
  };
  const addCategory = async (name: string) => {
    const value = name.trim();
    if (!project || !value) return;
    if (categories.length >= limits.categories) {
      setSettingsDialog(false);
      setUpgradeDialog(true);
      return;
    }
    if (categories.some((c) => c.toLowerCase() === value.toLowerCase()))
      return toast.error("That category already exists.");
    try {
      const saved = await catalogCraftApi.createCategory(authToken, Number(project.id), value) as any;
      update({ ...project, categories: [...categories, saved.name], categoryIds: { ...(project.categoryIds || {}), [saved.name]: String(saved.id) } });
      toast.success("Category saved to the database.");
    } catch (error) { toast.error((error as Error).message || "Category could not be added."); }
  };
  const renameCategory = async (oldName: string, newName: string) => {
    const value = newName.trim();
    if (!project || !value || value === oldName) return;
    if (
      categories.some(
        (c) => c !== oldName && c.toLowerCase() === value.toLowerCase(),
      )
    )
      return toast.error("That category already exists.");
    const categoryId = project.categoryIds?.[oldName];
    if (!categoryId) return toast.error("Category ID is missing. Refresh the dashboard.");
    try {
      await catalogCraftApi.updateCategory(authToken, Number(project.id), Number(categoryId), value);
      const nextIds = { ...(project.categoryIds || {}) }; delete nextIds[oldName]; nextIds[value] = categoryId;
      update({
      ...project,
      categories: categories.map((c) => (c === oldName ? value : c)),
      categoryIds: nextIds,
      products: project.products.map((p) =>
        p.category === oldName ? { ...p, category: value } : p,
      ),
      });
      if (active === oldName) setActive(value);
      toast.success("Category saved to the database.");
    } catch (error) { toast.error((error as Error).message || "Category could not be renamed."); }
  };
  const deleteCategory = async (name: string) => {
    if (!project) return;
    const count = project.products.filter((p) => p.category === name).length;
    if (count)
      return toast.error(
        `Cannot delete ${name}. ${count} product${count === 1 ? " is" : "s are"} still related to it.`,
      );
    if (categories.length === 1)
      return toast.error("Keep at least one category.");
    const categoryId = project.categoryIds?.[name];
    if (!categoryId) return toast.error("Category ID is missing. Refresh the dashboard.");
    try {
      await catalogCraftApi.deleteCategory(authToken, Number(project.id), Number(categoryId));
      const nextIds = { ...(project.categoryIds || {}) }; delete nextIds[name];
      update({ ...project, categories: categories.filter((c) => c !== name), categoryIds: nextIds });
      toast.success("Unused category deleted from the database.");
    } catch (error) { toast.error((error as Error).message || "Category could not be deleted."); }
  };
  const currentDetailImages = selectedProduct?.images?.length
    ? selectedProduct.images
    : selectedProduct
      ? [selectedProduct.image]
      : [];
  const currentVariations = selectedProduct?.variations?.length
    ? selectedProduct.variations
    : selectedProduct
      ? [{ id: "default", name: "Standard", price: selectedProduct.price }]
      : [];
  const selectedVariationItem = currentVariations[selectedVariation];
  const productSpecifications = selectedProduct
    ? [
        selectedProduct.brand && ["Brand", selectedProduct.brand],
        selectedProduct.vendor && ["Vendor", selectedProduct.vendor],
        ["Category", selectedProduct.category],
        currentVariations.length > 1 && ["Available options", currentVariations.map((item) => item.name).join(", ")],
        ...(selectedProduct.highlights || "").split(/\r?\n/).filter(item=>item.trim() && (!item.includes(":")||Boolean(item.split(":").slice(1).join(":").trim()))).map((item) => {
          const separator = item.indexOf(":");
          return separator > 0
            ? [item.slice(0, separator).trim(), item.slice(separator + 1).trim()]
            : ["Highlight", item.trim()];
        }),
      ].filter(Boolean) as string[][]
    : [];
  const directChatUnlocked = project?.plan === "starter" && Boolean(chatConfig?.direct_contact_enabled);
  const productChatText = selectedProduct && project
    ? `Hi ${project.name}, I'm interested in ${selectedProduct.name} — ${selectedVariationItem?.name || "Standard"}. Price: ${project.currencySymbol || "₱"}${selectedVariationItem?.price.toFixed(2)}. Is this available?`
    : "";
  const openDirectChat = async (channel: "whatsapp" | "messenger") => {
    if (!project || !selectedProduct) return;
    if (!directChatUnlocked) {
      if (ownsProject) setUpgradeDialog(true);
      else toast.info("Direct chat is not available for this store yet. You can still send a product inquiry.");
      return;
    }
    if (channel === "whatsapp") {
      const number = chatHandoff.whatsapp_number?.replace(/\D/g, "");
      if (!number) return toast.info(ownsProject ? "Add a WhatsApp number in Store Assistant first." : "WhatsApp is not set up yet. Please send a product inquiry instead.");
      window.open(`https://wa.me/${number}?text=${encodeURIComponent(productChatText)}`, "_blank", "noopener,noreferrer");
      return;
    }
    if (!chatHandoff.messenger_url) return toast.info(ownsProject ? "Add a Messenger link in Store Assistant first." : "Messenger is not set up yet. Please send a product inquiry instead.");
    try { await navigator.clipboard.writeText(productChatText); } catch { /* The customer can still open Messenger. */ }
    window.open(chatHandoff.messenger_url, "_blank", "noopener,noreferrer");
    toast.success("Product details copied. Paste them into Messenger to start your chat.");
  };
  if (sessionState==="restoring"&&screen==="landing") return <main className="store-boot" aria-live="polite"><div className="store-boot-card"><span className="store-boot-logo"><BrandMark /></span><div className="store-boot-copy"><b>Opening your dashboard</b><span>Checking your sign-in and loading your store…</span></div><i className="store-boot-progress" /></div></main>;
  if (publicStoreLoading) return <main className="store-boot" aria-live="polite"><div className="store-boot-card"><span className="store-boot-logo"><BrandMark /></span><div className="store-boot-copy"><b>Opening your catalog</b><span>Loading products, images, and store details…</span></div><i className="store-boot-progress" /></div></main>;
  if (publicStoreError) return <main className="store-boot"><div className="store-boot-card store-boot-error"><span className="store-boot-logo"><Store /></span><div className="store-boot-copy"><b>Store unavailable</b><span>{publicStoreError}</span></div><a href="/">Return to ShineKatalog</a></div></main>;
  return (
    <main id="home">
      <Toaster position="top-right" richColors />
      {project && (
        <style>{`.shop{--store-accent:${theme.accentColor};--store-button:${theme.buttonColor};--store-button-text:${theme.buttonTextColor};--store-button-hover:${theme.buttonHoverColor};background:${theme.backgroundColor}}.shop-head{background:${theme.navColor};color:${theme.navTextColor}}.shop-head button,.shop-head a{color:${theme.navTextColor}}.shop .catalog{background:${theme.sectionColor}}.shop .back-cover{background:${theme.backCoverBackground};color:${theme.backCoverText};--back-muted:${theme.backCoverMuted};--back-accent:${theme.backCoverAccent};--back-button:${theme.backCoverButton};--back-button-text:${theme.backCoverButtonText}}.shop .catalog-title p,.shop .store-about p,.shop .store-contact p{color:${theme.accentColor}}.shop .pills button.selected,.shop .store-about-mark{background:${theme.accentColor}}.shop .shop-head nav a:after{background:${theme.accentColor}}.shop .store-copy button,.shop .inquiry,.shop .empty-products button{background:${theme.buttonColor};color:${theme.buttonTextColor}}.shop .store-copy button:hover,.shop .inquiry:hover,.shop .empty-products button:hover{background:${theme.buttonHoverColor}}${theme.logoImage ? `.shop .store-logo i,.dashboard .store-logo i{background-image:url('${theme.logoImage}');background-size:cover;background-position:center;color:transparent}` : ""}`}</style>
      )}
      {screen==="teamInvite"&&<section className="team-invitation-screen"><article className="team-invitation-card"><div className="team-invitation-brand"><BrandMark/><b>ShineKatalog</b></div>{teamInviteError?<><p className="invite-kicker">INVITATION UNAVAILABLE</p><h1>This invitation can’t be opened</h1><p>{teamInviteError}</p><button type="button" onClick={()=>{setTeamInviteError("");setScreen("landing");window.history.replaceState({},"",window.location.pathname)}}>Return to ShineKatalog</button></>:!teamInvite?<><p className="invite-kicker">STORE TEAM INVITATION</p><h1>Loading invitation…</h1><p>Checking the store and invitation status.</p></>:<><p className="invite-kicker">STORE TEAM INVITATION</p><h1>Join the team?</h1><p className="invite-intro">{authToken&&owner?<>You’re signed in as <b>{owner.email}</b>. Review the invitation before joining.</>:<>You’ve been invited to help manage a store on ShineKatalog.</>}</p><section className="team-invitation-details"><b className="invite-store-name">{teamInvite.store.name}</b><span>Invited by {teamInvite.inviter} · {teamInvite.role_label}</span><div className="invite-access-summary"><b>Permissions included</b>{Object.entries(teamInvite.permission_catalog).map(([group,keys])=>{const allowed=keys.filter(key=>teamInvite.permissions.includes(key));return allowed.length?<p key={group}><strong>{group}</strong><span>{allowed.map(permissionLabel).join(" · ")}</span></p>:null})}</div></section><p className="team-invitation-note">Accepting adds this store to your dashboard. Your account and other stores stay unchanged. This invitation expires {new Date(teamInvite.expires_at).toLocaleDateString()}.</p>{authToken&&owner&&owner.email.toLowerCase()===teamInvite.email.toLowerCase()?<div className="team-invitation-actions"><button className="primary" disabled={teamInviteBusy} onClick={()=>void acceptTeamInvitation()}>{teamInviteBusy?"Joining…":"Accept invitation"}</button><button disabled={teamInviteBusy} onClick={()=>void declineTeamInvitation()}>Decline</button></div>:authToken&&owner?<div className="invite-account-mismatch"><p>This invitation was sent to <b>{teamInvite.email}</b>. Sign out, then sign in with that email address.</p><button onClick={()=>void logout()}>Sign out</button></div>:<div className="team-invitation-actions"><button className="primary" onClick={()=>{setAuthIntent("invite");setAuthMode("login");setAuthDialog(true)}}>Sign in to accept</button><button onClick={()=>{setAuthIntent("invite");setAuthMode("register");setAuthDialog(true)}}>Create an account</button></div>}<p className="team-invitation-footnote">Only accept invitations from store owners you recognize.</p></>}</article></section>}
      {screen === "landing" && (
        <>
          <header className="topbar">
            <button className="brand">
              <span>
                <BrandMark />
              </span>
              ShineKatalog
            </button>
            <nav>
              <a href="#home">Home</a>
              <a href="#how">How it works</a>
              <a href="#about">About us</a>
              <a href="#pricing">Pricing</a>
              {sessionState==="checking"&&!owner
                ? <span className="link nav-auth-pending" aria-busy="true" aria-label="Checking your sign-in"/>
                : <button className="link" onClick={openOwnerDashboard}>{owner ? "Owner dashboard" : "Sign in"}</button>}
              {owner?.platform_role === "superadmin" && <button className="link" onClick={openSuperadmin}>Superadmin</button>}
              <button
                className="dark"
                onClick={() => document.getElementById("store-name")?.focus()}
              >
                Build My Store <ArrowRight />
              </button>
              <button className="mobile-menu-button landing-menu-button" aria-label="Open navigation" onClick={() => setMobileMenu(true)}><Menu /></button>
            </nav>
          </header>
          <section className="launch-strip" aria-labelledby="launch-title">
            <div className="launch-heading">
              <span><BrandMark /> FREE CATALOG LAUNCHER</span>
              <h2 id="launch-title">Name your store. We’ll build your website preview.</h2>
              <p>Start free, preview it instantly, and register only when you’re ready to publish.</p>
            </div>
            <form className="generator launch-generator" onSubmit={create}>
              <label htmlFor="store-name">Enter your store name</label>
              <div className="store-builder-row">
                <Store />
                <input id="store-name" value={storeName} onChange={(e) => setStoreName(e.target.value)} placeholder="Example: Luna & Clay" />
                <button type="submit" disabled={loading}>
                  {loading ? "Building…" : "Build My Store"}
                  <ArrowRight />
                </button>
              </div>
              <small><b>Your free store includes:</b> up to 9 products · 3 images each · unlimited categories · mobile-ready public link</small>
            </form>
          </section>
          <section className="hero">
            <div className="hero-copy">
              <p className="eyebrow">
                <BrandMark /> Built for small businesses ready to be found
              </p>
              <h1>Your products. Your story. <em>Make every katalog shine.</em></h1>
              <p className="lead">
                ShineKatalog turns one store name into a polished storefront,
                complete with starter products, categories, branding, and an owner dashboard.
              </p>
              <button className="hero-cta" onClick={() => document.getElementById("store-name")?.focus()}>Build My Store <ArrowRight /></button>
              <div className="trust">
                <span>
                  <b>6</b> sample products ready
                </span>
                <span>
                  <b>12</b> suggested categories
                </span>
                <span>
                  <b>1</b> beautiful storefront
                </span>
              </div>
            </div>
            <div className="preview">
              <aside>
                <div className="mini-brand">
                  <BrandMark /> ShineKatalog
                </div>
                <span className="active">
                  <LayoutDashboard />
                  Overview
                </span>
                <span>
                  <ShoppingBag />
                  Products
                </span>
                <div className="plan">
                  <small>FREE PLAN</small>
                  <b>6 / 9 products</b>
                  <i />
                </div>
              </aside>
              <div className="preview-main">
                <div className="preview-head">
                  <div>
                    <small>GOOD MORNING</small>
                    <h3>Your store is growing.</h3>
                  </div>
                </div>
                <div className="stats">
                  <div>
                    <small>PRODUCTS</small>
                    <b>6</b>
                    <span>Ready to sell</span>
                  </div>
                  <div>
                    <small>VARIATIONS</small>
                    <b>18</b>
                    <span>Flexible pricing</span>
                  </div>
                </div>
                <div className="mock">
                  <h4>Recently added</h4>
                  {[
                    "Everyday Ballpen",
                    "Focus Notebook",
                    "Everyday Cotton Tee",
                  ].map((n, i) => (
                    <div key={n}>
                      <span className={`thumb t${i}`} />
                      <p>
                        <b>{n}</b>
                        <small>{categories[i % categories.length]}</small>
                      </p>
                      <strong>${[32, 24, 18][i]}</strong>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </section>
          <section className="how" id="how">
            <p className="section-label">FROM IDEA TO STOREFRONT</p>
            <h2>One name. A complete catalog.</h2>
            <div>
              {[
                [
                  "01",
                  "Name your store",
                  "Tell us what your business is called.",
                ],
                [
                  "02",
                  "Generate your preview",
                  "See the storefront, categories, and starter products before registering.",
                ],
                [
                  "03",
                  "Publish and claim it",
                  "Register to save the store, open its dashboard, and receive its public link.",
                ],
              ].map(([n, t, c]) => (
                <article key={n}>
                  <span>{n}</span>
                  <h3>{t}</h3>
                  <p>{c}</p>
                </article>
              ))}
            </div>
          </section>
          <section className="about" id="about">
            <div>
              <p className="section-label">ABOUT SHINEKATALOG</p>
              <h2>Made for store owners—not web developers.</h2>
            </div>
            <div>
              <p>
                ShineKatalog gives independent businesses a polished starting
                point, then keeps every product and page easy to manage.
              </p>
              <div className="about-points">
                <span>
                  <b>Fast to launch</b>No complicated setup.
                </span>
                <span>
                  <b>Easy to manage</b>Products and storefront in one studio.
                </span>
                <span>
                  <b>Ready to grow</b>Start free and upgrade later.
                </span>
              </div>
            </div>
          </section>
          <section className="pricing pricing-redesign" id="pricing">
            <div className="pricing-copy">
              <p className="section-label">SIMPLE PRICING</p>
              <h2>Start free. Upgrade when you grow.</h2>
              <p>Clear limits and no setup fee. PayMongo securely activates Starter after a verified payment.</p>
            </div>
            <div className="price-card plan-free">
              <span>FREE TIER</span>
              <h3>₱0 <small>/ forever</small></h3>
              <ul>
                <li>Up to 9 products, unlimited categories</li>
                <li>Up to 3 images per product</li>
                <li>Vendor and brand fields</li>
                <li>Owner dashboard and public link</li>
                <li>Free ShineKatalog storefront address</li>
                <li>Mobile-responsive storefront</li>
                <li>Default themes and basic colors</li>
                <li>Facebook and social links</li>
                <li>ShineKatalog AI branding</li>
              </ul>
              <button onClick={() => document.getElementById("store-name")?.focus()}>
                Create free <ArrowRight />
              </button>
            </div>
            <div className="price-card featured plan-starter">
              <div className="popular-tag">MOST POPULAR</div>
              <span>STARTER</span>
              <h3>{starterSalePrice ? <><s>₱{starterPrice}</s> ₱{starterSalePrice}</> : <>₱{starterPrice}</>} <small>/ calendar month</small></h3>
              <ul>
                <li>50 products, unlimited categories</li>
                <li>5 images per product</li>
                <li>Custom colors and logo</li>
                <li>Shopee affiliate buttons, click analytics, maps, CSV, SEO, and custom domains</li>
                <li>Smart Store Assistant, FAQs, Messenger and WhatsApp</li>
                <li>Smaller ShineKatalog AI branding</li>
                <li>Everything in Free</li>
              </ul>
              <button onClick={()=>owner ? openOwnerDashboard() : (setAuthIntent("dashboard"),setAuthMode("login"),setAuthDialog(true))}>Upgrade to Starter <ArrowRight /></button>
            </div>
          </section>
          <section className="platform-faq" id="faq" aria-labelledby="faq-title">
            <div><p className="section-label">HELP FOR STORE OWNERS</p><h2 id="faq-title">Start confidently. We can help when you need it.</h2><p>ShineKatalog is designed for self-service, but beta users can request hands-on setup assistance for a separate, clearly quoted service fee.</p><button type="button" onClick={()=>owner ? openOwnerDashboard() : (setAuthIntent("dashboard"),setAuthMode("login"),setAuthDialog(true))}>Sign in to request a written quote <ArrowRight /></button></div>
            <div className="faq-list">
              <details><summary>How do I create my storefront?</summary><p>Enter your store name, preview the generated katalog, register, confirm your email, complete the owner checklist, and publish.</p></details>
              <details><summary>What happens to my uploaded images?</summary><p>JPG, PNG, and WebP uploads up to 6 MB are resized and converted to AVIF when the server supports it, with WebP as a safe fallback. Only the compressed result is stored; replaced managed images are deleted.</p></details>
              <details><summary>Can I add a product video?</summary><p>Starter allows one clip per product, up to 30 seconds and 30 MB. Save the product first, then upload a clip while editing it. The video appears after background processing; customers play it only when they choose.</p></details>
              <details><summary>Can someone set up my store for me?</summary><p>Yes. Contact support for an optional setup service covering categories, product preparation, images, branding, and publishing. The price is confirmed before work begins.</p></details>
              <details><summary>How do I request photo or catalog help?</summary><p>Open Request catalog help in your owner dashboard, select one or more services, and describe the product. Add your own front, side, back and detail photos in the private request. Support replies there with a written quote. You pay only after accepting it, and work begins after staff verifies your payment.</p></details><details><summary>Where can I send a receipt or ask for changes?</summary><p>Use your private service request to add the transaction reference, attach a receipt if needed, and message support. Previews and included revisions also stay in that request. Never send a password or payment card number.</p></details><details><summary>Why is professional editing a paid service?</summary><p>Basic upload and optimization are included. Hands-on editing by our team is optional and tailored to your images. Free and Starter owners can request a written quote; we begin only after you accept it and payment is verified.</p></details>
              <details><summary>Can I use my own Shopee affiliate links?</summary><p>Starter owners may use their own eligible links after accepting the Affiliate Addendum. Check that Shopee approves your storefront as affiliate media. ShineKatalog does not share in your Shopee commission.</p></details>
              <details><summary>May I copy Shopee product photos?</summary><p>Only upload photos and descriptions that you created or have permission to use. A public product listing does not give you rights to copy its contents.</p></details>
              <details><summary>Are outbound Shopee clicks confirmed sales?</summary><p>No. ShineKatalog measures button clicks only. Shopee determines purchases, eligibility, attribution and commission.</p></details>
              <details><summary>How should I photograph a product?</summary><p>Use soft daylight, a simple background, a clean lens and a straight-on view. Leave space around the edges and aim for 1600 × 1600 pixels.</p></details>
              <details><summary>Is the beta free?</summary><p>The community beta includes the Free plan. Limits may change as performance, storage, and owner feedback are evaluated.</p></details>
            </div>
          </section>
          <footer className="platform-footer">
            <div className="platform-footer-brand">
              <button className="brand">
                <span>
                  <BrandMark />
                </span>
                ShineKatalog
              </button>
              <nav className="platform-legal-links" aria-label="Platform legal information">
                <button type="button" onClick={()=>openLegal("terms")}>Terms of Service</button>
                <button type="button" onClick={()=>openLegal("privacy")}>Privacy Policy</button>
                <button type="button" onClick={()=>openLegal("affiliate-disclosure")}>Affiliate Disclosure</button>
              </nav>
            </div>
            <p>Beautiful catalogs for independent businesses.</p>
            <a href="#home">Back to top ↑</a>
          </footer>
        </>
      )}
      {screen === "landing" && mobileMenu && <div className="mobile-nav-backdrop" onClick={()=>setMobileMenu(false)}><nav className="mobile-nav landing-mobile-nav" onClick={e=>e.stopPropagation()}><header><button className="brand"><span><BrandMark /></span>ShineKatalog</button><button aria-label="Close navigation" onClick={()=>setMobileMenu(false)}><X /></button></header><a href="#home" onClick={()=>setMobileMenu(false)}>Home<ArrowRight /></a><a href="#how" onClick={()=>setMobileMenu(false)}>How it works<ArrowRight /></a><a href="#about" onClick={()=>setMobileMenu(false)}>About us<ArrowRight /></a><a href="#pricing" onClick={()=>setMobileMenu(false)}>Pricing<ArrowRight /></a><button className="mobile-owner-link" onClick={()=>{setMobileMenu(false);openOwnerDashboard()}}><LayoutDashboard />{owner ? "Owner dashboard" : "Store owner sign in"}</button>{owner?.platform_role==="superadmin"&&<button className="mobile-owner-link" onClick={()=>{setMobileMenu(false);openSuperadmin()}}><Users />Superadmin</button>}<button className="mobile-manage" onClick={()=>{setMobileMenu(false);setTimeout(()=>document.getElementById("store-name")?.focus(),50)}}><BrandMark />Build free</button></nav></div>}
      {screen === "shop" && project && publicPolicy && <StorefrontLegalPage key={project.slug} slug={project.slug} name={project.name} document={publicPolicy} token={ownsProject?authToken:undefined} storeId={Number(project.id)} guest={project.id.startsWith("guest-")} onBack={()=>openPublicPolicy(null)}/>}
      {screen === "shop" && project && !publicPolicy && (
        <div className={`shop template-${theme.templateKey}`} id="store-home">
          <div className={`storefront-flow flow-${theme.templateKey}`}>
          {theme.visibleSections?.announcement !== false && <div className="promo-strip"><BrandMark /><span>{templateCopy.promo} — discover the collection from {project.name}.</span><a href="#catalog">Shop now <ArrowRight /></a></div>}
          <header className="shop-head">
            <button className="store-logo">
              <i>{project.initials}</i>
              <b>{project.name}</b>
            </button>
            <nav>
              <a href="#store-home">Home</a>
              <a href="#catalog">Products</a>
              {theme.visibleSections?.storeStory !== false && (project.showAboutUs !== false || project.showMission && project.mission || project.showVision && project.vision) && <a href="#store-about">About us</a>}
              <a href="#store-back-cover">Contact</a>
            </nav>
            <div className="shop-head-actions">
              {project.id.startsWith("guest-") && <button className="publish-preview" disabled={publishing} onClick={requestPublish}><Globe />{publishing ? "Saving…" : "Continue to publish"}</button>}
              {ownsProject && <button className="manage" onClick={openOwnerDashboard}>
                <LayoutDashboard />
                Owner dashboard
              </button>}
              <button className="mobile-menu-button" aria-label="Open navigation" onClick={() => setMobileMenu(true)}>
                <Menu />
              </button>
            </div>
          </header>
          {project.id.startsWith("guest-") && <section className="guest-preview-bar"><span><b>Generated preview</b> Your store is not saved or public yet.</span><button onClick={requestPublish}><Globe />Publish and save</button></section>}
          {theme.visibleSections?.hero !== false && <section className="store-hero reveal">
            <img src={heroes[slide]?.image} alt="Featured collection" />
            <div className="overlay" />
            <div className="store-copy">
              <p>{heroes[slide]?.eyebrow}</p>
              <h1>{heroes[slide]?.title}</h1>
              <span>{heroes[slide]?.copy}</span>
              <button
                onClick={() =>
                  document
                    .getElementById("catalog")
                    ?.scrollIntoView({ behavior: "smooth" })
                }
              >
                {heroes[slide]?.button}
                <ArrowRight />
              </button>
            </div>
            <div className="slider">
              <button
                onClick={() =>
                  setSlide((slide - 1 + heroes.length) % heroes.length)
                }
              >
                <ChevronLeft />
              </button>
              <span>
                {slide + 1} / {heroes.length}
              </span>
              <button onClick={() => setSlide((slide + 1) % heroes.length)}>
                <ChevronRight />
              </button>
            </div>
          </section>}
          {theme.visibleSections?.categoryShortcuts !== false && <nav className="mobile-category-entry" aria-label="Browse store categories">
            <div><small>EXPLORE THE STORE</small><b>Shop by category</b></div>
            <div className="mobile-category-list">
              {["All", ...categories].map(category => <button type="button" key={category} className={active===category?"selected":""} aria-current={active===category?"true":undefined} onClick={()=>{setActive(category);document.getElementById("catalog")?.scrollIntoView({behavior:"smooth"})}}>{category}<ArrowRight/></button>)}
            </div>
          </nav>}
          <section className="catalog reveal" id="catalog">
            <div className="catalog-title">
              <div>
                <p>{templateCopy.eyebrow}</p>
                <h2>{active === "All" ? templateCopy.title : active}</h2>
              </div>
              <div className="catalog-title-side">
                <label className="product-search">
                  <Search aria-hidden="true" />
                  <span className="sr-only">Search products</span>
                  <input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Search products…"
                  />
                </label>
                <span className="catalog-count">{visible.length} {visible.length === 1 ? "product" : "products"}</span>
              </div>
            </div>
            <div className="catalog-tools">
              {theme.visibleSections?.categoryShortcuts !== false && <div className="pills">
                <button
                  className={active === "All" ? "selected" : ""}
                  onClick={() => setActive("All")}
                >
                  All
                </button>
                {categories.map((c) => (
                  <button
                    className={active === c ? "selected" : ""}
                    key={c}
                    onClick={() => setActive(c)}
                  >
                    {c}
                  </button>
                ))}
              </div>}
            </div>
            <div className="catalog-refine" aria-label="Refine products">
              <div className="catalog-refine-heading"><b>Find the right product</b><span>Filter by starting price and availability</span></div>
              <div className="catalog-refine-controls">
                <label>Min price <span>{project.currencySymbol || "₱"}<input type="number" min="0" step="any" inputMode="decimal" value={minimumPrice} onChange={e=>setMinimumPrice(e.target.value)} placeholder="Any" aria-label="Minimum starting price"/></span></label>
                <label>Max price <span>{project.currencySymbol || "₱"}<input type="number" min="0" step="any" inputMode="decimal" value={maximumPrice} onChange={e=>setMaximumPrice(e.target.value)} placeholder="Any" aria-label="Maximum starting price"/></span></label>
                <label>Availability<select value={availabilityFilter} onChange={e=>setAvailabilityFilter(e.target.value)}><option value="all">All products</option><option value="orderable">Ready to order or preorder</option><option value="in_stock">In stock</option><option value="low_stock">Low stock</option><option value="preorder">Preorder</option><option value="out_of_stock">Sold out</option></select></label>
                {(minimumPrice||maximumPrice||availabilityFilter!=="all")&&<button type="button" className="catalog-clear-filters" onClick={()=>{setMinimumPrice("");setMaximumPrice("");setAvailabilityFilter("all")}}>Clear filters</button>}
              </div>
            </div>
            {visible.length > 0 ? <div className="grid">
              {visible.map((p) => (<div className="favorite-card-wrap" key={p.id}>
                <div className="card product-button reveal">
                  <div className="catalog-card-media">
                    <button type="button" className="catalog-card-open" onClick={()=>openCatalogProduct(p)} aria-label={`View ${p.name}`}>
                      <img className="card-main-image" src={p.image} alt="" loading="lazy" />
                      {p.images?.find(src=>src&&src!==p.image)&&<img className="card-alt-image" src={p.images.find(src=>src&&src!==p.image)} alt="" loading="lazy" />}
                      <span className="card-category">{p.category}</span>
                      {p.badge && <strong className={`product-badge badge-${p.badge.toLowerCase()}`}>{p.badge}</strong>}
                    </button>
                    {!project.id.startsWith("guest-")&&<button type="button" className={`favorite-card-button ${favoriteIds.includes(Number(p.id))?"active":""}`} aria-label={`${favoriteIds.includes(Number(p.id))?"Remove from":"Add to"} favorites: ${p.name}`} aria-pressed={favoriteIds.includes(Number(p.id))} disabled={favoritePending===Number(p.id)} onClick={()=>toggleFavorite(p)}><Heart aria-hidden="true"/>{(favoriteCounts[Number(p.id)]??p.favoritesCount??0)>0&&<span>{favoriteCounts[Number(p.id)]??p.favoritesCount}</span>}</button>}
                  </div>
                  <button type="button" className="catalog-card-details" onClick={()=>openCatalogProduct(p)} aria-label={`View ${p.name} details`}>
                  <span className="card-title-row">
                    <p>{p.name}</p>
                    <b className="card-price">{new Set((p.variations||[]).map(v=>Number(v.price))).size>1&&<em>From </em>}{project.currencySymbol || "₱"}{catalogProductSummary(p).price.toFixed(2)}</b>
                  </span>
                  {(p.brand||catalogProductSummary(p).availability!=="in_stock")&&<span className="catalog-card-facts">{p.brand && <span>{p.brand}</span>}{catalogProductSummary(p).availability!=="in_stock"&&<span className={`catalog-stock ${catalogProductSummary(p).availability}`}>{({low_stock:"Low stock",preorder:"Preorder",out_of_stock:"Sold out"} as const)[catalogProductSummary(p).availability as "low_stock"|"preorder"|"out_of_stock"]}</span>}</span>}
                  {p.description&&<small className="card-description">{p.description}</small>}
                  </button>
                </div>
              </div>))}
            </div> : <div className="empty-products reveal"><Search /><h3>No products found</h3><p>Try a different category, search term, or price range.</p><button onClick={()=>{setSearch("");setActive("All");setMinimumPrice("");setMaximumPrice("");setAvailabilityFilter("all")}}>Show all products</button></div>}
          </section>
          {theme.visibleSections?.storeStory !== false && (project.showAboutUs !== false || project.showMission && project.mission || project.showVision && project.vision) && <section className="store-about reveal" id="store-about">
            <div className="store-about-mark">{project.initials}</div>
            <div className="store-story-content">
              {project.showAboutUs !== false && <div className="store-story-about"><p>OUR STORY</p><h2>About {project.name}</h2><div>{project.story?.about?<PolicyCopy blocks={project.story.about}/>:project.aboutUs || `${templateCopy.about} by ${project.name}. Explore our collection and get in touch to learn more about any product.`}</div></div>}
              {(project.showMission && project.mission || project.showVision && project.vision) && <div className="store-story-values">
                {project.showMission && project.mission && <article><p>OUR MISSION</p><h3>What guides us</h3><div>{project.story?.mission?<PolicyCopy blocks={project.story.mission}/>:project.mission}</div></article>}
                {project.showVision && project.vision && <article><p>OUR VISION</p><h3>Where we’re going</h3><div>{project.story?.vision?<PolicyCopy blocks={project.story.vision}/>:project.vision}</div></article>}
              </div>}
            </div>
          </section>}
          <section className="store-contact reveal" id="store-contact">
            <div>
              <p>HAVE A QUESTION?</p>
              <h2>We’d love to hear from you.</h2>
            </div>
            <a href={project.contactEmail ? `mailto:${project.contactEmail}` : "#store-back-cover"}>
              <Mail />
              {project.contactEmail || "Contact details below"}
            </a>
          </section>
          <section className="back-cover reveal" id="store-back-cover">
            <div className="back-cover-intro">
              <p>CONTACT, ORDERING & LOCATION</p>
              <h2>Let’s make your next order easy.</h2>
              <span>{project.orderingInstructions || "Browse the catalog, choose a product and variation, then use “Ask about this product” to send your request."}</span>
            </div>
            <div className="back-cover-details"><div className="contact-details"><h3>Contact details</h3>{project.phone&&<a href={`tel:${project.phone}`}><Phone/>{project.phone}</a>}{project.contactEmail&&<a href={`mailto:${project.contactEmail}`}><Mail/>{project.contactEmail}</a>}{project.locationVisibility==="exact"&&project.address&&<p><MapPin/>{project.address}</p>}{project.locationVisibility==="approximate"&&(project.locationLabel||project.address)&&<p><MapPin/>{project.locationLabel||project.address}</p>}{project.businessHours&&<p><b>Business hours</b><span>{project.businessHours}</span></p>}{!project.phone&&!project.contactEmail&&!project.address&&<small>The store owner is still adding contact details.</small>}</div><div className="social-details"><h3>Follow the store</h3>{[['Facebook',project.facebookUrl],['Instagram',project.instagramUrl],['TikTok',project.tiktokUrl]].filter(([,url])=>url).map(([label,url])=><a key={label} href={url} target="_blank" rel="noreferrer"><Globe/>{label}<ArrowRight/></a>)}{!project.facebookUrl&&!project.instagramUrl&&!project.tiktokUrl&&<small>Social profiles coming soon.</small>}</div></div>
            {publicLocationVisible&&!externalMediaAllowed&&<div className="store-map-consent"><b>Location map is paused</b><span>Loading the embedded map contacts Google. You can allow external maps in Cookie Settings, or open directions in Google Maps.</span><button type="button" onClick={()=>{document.querySelector<HTMLButtonElement>(".store-policy-links button")?.click();}}>Cookie Settings</button><a href={directionsUrl} target="_blank" rel="noreferrer">Open directions</a></div>}
            {publicLocationVisible&&externalMediaAllowed&&<div className="store-location-card"><iframe title={`${project.locationLabel||project.name} location map`} src={mapEmbedUrl} loading="lazy" referrerPolicy="no-referrer-when-downgrade"/><div><span><MapPin/><b>{project.locationLabel||project.name}</b></span><a href={directionsUrl} target="_blank" rel="noreferrer">Get directions <ArrowRight/></a></div></div>}
          </section>
          <footer className="store-footer">
            {project.products.some(item=>item.externalPurchaseUrl&&["shopee","both"].includes(item.salesChannel||""))&&<small className="store-affiliate-note">Some product links are affiliate links. The owner may earn a commission from qualifying purchases; purchases happen on Shopee. ShineKatalog is independent and does not determine commissions.</small>}
            <div className="store-footer-main"><div className="store-footer-brand"><div className="store-logo"><i>{project.initials}</i><b>{project.name}</b></div><p>Browse the collection and connect with the store.</p></div><StorefrontLegal key={project.slug} slug={project.slug} name={project.name} onOpen={value=>openPublicPolicy(value)}/></div>
            <div className="store-footer-bottom"><p>© {new Date().getFullYear()} {project.name}. All rights reserved.</p>{(project.plan || "free") === "free" && <a className="powered-by" href="/" aria-label="Powered by ShineKatalog"><BrandMark />Powered by ShineKatalog</a>}</div>
          </footer>
          </div>
        </div>
      )}
      {screen === "shop" && project && !publicPolicy && chatConfig?.enabled && <div className={`store-assistant ${chatOpen ? "open" : ""}`}>
        {chatOpen&&<section><header><span><i><Bot/></i><b>Ask {project.name}<small>Quick ordering help</small></b></span><button aria-label="Close assistant" onClick={()=>setChatOpen(false)}><X/></button></header>{selectedProduct&&<div className="chat-product"><img src={selectedProduct.image} alt=""/><span><small>Asking about</small><b>{selectedProduct.name}</b></span></div>}<div className="chat-messages">{chatMessages.map((item,index)=><p key={index} className={item.sender}>{item.text}</p>)}{chatLoading&&<p className="assistant typing">Checking the store details…</p>}</div><div className="chat-handoff">{chatHandoff.whatsapp_number&&<a href={`https://wa.me/${chatHandoff.whatsapp_number.replace(/\D/g,"")}`} target="_blank" rel="noreferrer">WhatsApp</a>}{chatHandoff.messenger_url&&<a href={chatHandoff.messenger_url} target="_blank" rel="noreferrer">Messenger</a>}</div><div className="quick-replies">{chatConfig.quick_replies.map(item=><button key={item.intent} onClick={()=>sendChat(item.intent)}>{item.label}</button>)}</div><form onSubmit={(e)=>{e.preventDefault();const input=e.currentTarget.elements.namedItem("chatMessage") as HTMLInputElement;if(!input.value.trim())return;sendChat(undefined,input.value);input.value=""}}><input name="chatMessage" maxLength={500} placeholder="Ask another question…"/><button aria-label="Send question" disabled={chatLoading}><Send/></button></form></section>}
        <button className="assistant-launcher" onClick={()=>setChatOpen(value=>!value)} aria-label="Open store assistant"><Bot/>{!chatOpen&&<span>Need help?</span>}</button>
      </div>}
      {screen === "shop" && project && !publicPolicy && mobileMenu && <div className="mobile-nav-backdrop" onClick={()=>setMobileMenu(false)}><nav className="mobile-nav" onClick={e=>e.stopPropagation()}><header><div className="store-logo"><i>{project.initials}</i><b>{project.name}</b></div><button aria-label="Close navigation" onClick={()=>setMobileMenu(false)}><X /></button></header>{[["Home","#store-home"],["Products","#catalog"],...(theme.visibleSections?.storeStory !== false && (project.showAboutUs !== false || project.showMission && project.mission || project.showVision && project.vision) ? [["About us","#store-about"]] : []),["Contact & ordering","#store-back-cover"]].map(([label,href])=><a key={href} href={href} onClick={()=>setMobileMenu(false)}>{label}<ArrowRight /></a>)}{project.id.startsWith("guest-") && <button className="mobile-manage" onClick={()=>{setMobileMenu(false);requestPublish()}}><Globe />Continue to publish</button>}{ownsProject && <button className="mobile-manage" onClick={()=>{setMobileMenu(false);openOwnerDashboard()}}><LayoutDashboard />Owner dashboard</button>}</nav></div>}
      {screen === "dashboard" && project && authToken && ownsProject && (
        <div className="dashboard owner-v31-dashboard owner-v40" data-studio-theme={studioTheme.theme}>
          <OwnerNavigation name={project.name} initials={project.initials} logo={project.theme?.logoImage} plan={project.plan||'free'} area={ownerArea} locked={lockedAreas} onArea={(area)=>{if(lockedAreas.includes(area)){setOwnerArea(area);return;}if(area==="insights")void openAnalytics();else if(area==="assistant")void openAssistant();else if(area==="seo")showSeoWorkspace();else if(area==="domains")void showDomainsWorkspace();else if(area==="team")void showTeamWorkspace();else if(area==="billing")setOwnerArea("billing");else setOwnerArea(area)}} onHelp={()=>{setSetupHelpStep(null);void openCatalogHelp()}} onReplay={()=>setSetupReplay(key=>key+1)} onLogout={logout} onStore={openStorefront} mobileOpen={studioNavOpen} onClose={()=>setStudioNavOpen(false)} reviewCount={ownerActivity?.pending_review_count||0} supportCount={ownerActivity?.unread_support_count||0} canManageTeam={project.accessRole!=="admin"} permissions={project.permissions||[]} isOwner={project.accessRole!=="admin"}/>
          <section className="dash-main">
            <header className="owner-v31-topbar">
              <div className="owner-v31-breadcrumb"><button className="studio-menu-button" aria-label="Open navigation" aria-expanded={studioNavOpen} onClick={()=>setStudioNavOpen(true)}><Menu/></button>{availableStores.length>1?<select className="studio-store-picker" aria-label="Switch store" value={project.id} onChange={event=>void switchStore(event.target.value)}>{availableStores.map(store=><option key={store.id} value={store.id}>{store.name}{store.access_role==="admin"?" · Team access":""}</option>)}</select>:<b>{project.name}</b>}<span>/ Owner studio</span></div>
              <div className="header-actions owner-header-actions"><div className="owner-activity-anchor"><button className="owner-activity-bell" type="button" aria-label="Notifications" aria-expanded={activityOpen} onClick={()=>setActivityOpen(!activityOpen)}><Bell/>{Boolean((ownerActivity?.unread_support_count||0)+(ownerActivity?.pending_review_count||0))&&<b>{(ownerActivity?.unread_support_count||0)+(ownerActivity?.pending_review_count||0)}</b>}</button>{activityOpen&&<div className="owner-activity-popover"><strong>Needs your attention</strong>{Boolean(ownerActivity?.unread_support_count)&&<button type="button" onClick={()=>void openCatalogHelp()}>✉ {ownerActivity?.unread_support_count} private support {ownerActivity?.unread_support_count===1?"reply":"replies"}</button>}{Boolean(ownerActivity?.pending_review_count)&&<button type="button" onClick={openReviews}>★ {ownerActivity?.pending_review_count} verified {ownerActivity?.pending_review_count===1?"review":"reviews"} to approve</button>}{!ownerActivity?.unread_support_count&&!ownerActivity?.pending_review_count&&<p>All caught up.</p>}<button type="button" onClick={()=>void refreshOwnerActivity()}>Refresh</button></div>}</div>
                <label className="studio-theme-picker"><span className="sr-only">Dashboard theme</span><select aria-label="Dashboard theme" value={studioTheme.choice} onChange={e=>studioTheme.change(e.target.value)}><option value="light">Light</option><option value="dark">Dark</option><option value="system">System</option></select></label><span className="owner-v31-avatar" aria-label="Store owner">{project.initials}</span>
              </div>
            </header>
            <div className="owner-v31-content">
            {ownerArea==="billing"&&<OwnerBillingWorkspace token={authToken} storeId={Number(project.id)} storeName={project.name} plan={project.plan||"free"} currency={project.currencySymbol||"₱"} onRefresh={refreshStudioStore}/>}{ownerArea==="overview"&&<OwnerDashboardHome name={project.name} status={project.status||"draft"} slug={publicLink} plan={project.plan||"free"} productCount={activeProductCount} limit={limits.products} currency={project.currencySymbol||"₱"} products={project.products.filter(item=>!item.planLocked).slice(0,2)} activity={ownerActivity} onReviews={openReviews} onHelp={()=>void openCatalogHelp()} onProducts={()=>setOwnerArea("products")} onAddProduct={()=>openProductEditor()} onSettings={()=>setOwnerArea("settings")} onUnpublish={()=>{setOwnerArea("settings");setUnpublishConfirm(true)}} onRefresh={()=>void refreshOwnerActivity()} onOpenStore={()=>window.open(publicLink,"_blank","noopener,noreferrer")} onPublish={publish} onCopyLink={()=>navigator.clipboard.writeText(publicLink).then(()=>toast.success("Public link copied."))} canAddProduct={canProject('products.create')} canPublish={canProject('store.publish')} canSettings={canProject('store.settings')} canReviews={canProject('reviews.view')} canSupport={canProject('support.view')}/>} 
            {ownerArea==="policies"&&<StorefrontPoliciesWorkspace key={project.id} token={authToken} storeId={Number(project.id)}/>}
            {ownerArea==="reviews"&&<OwnerReviewsWorkspace token={authToken} storeId={Number(project.id)} onUpdated={refreshOwnerActivity} canModerate={canProject("reviews.moderate")}/>}
            {ownerArea==='categories'&&<CategoriesWorkspace token={authToken} storeId={Number(project.id)} categories={project.categoryIds||{}} counts={Object.fromEntries(categories.map(c=>[c,project.products.filter(p=>p.category===c).length]))} onSaved={refreshStudioStore} editable={canProject("categories.manage")} theme={studioTheme.theme}/>}
            {ownerArea==='story'&&<StoreStoryWorkspace key={project.id} token={authToken} storeId={Number(project.id)} story={project.story} about={project.aboutUs||''} mission={project.mission||''} vision={project.vision||''} visible={{about:project.showAboutUs!==false,mission:!!project.showMission,vision:!!project.showVision}} onSaved={refreshStudioStore}/>}
            {ownerArea==='storefront'&&<section className="studio-workspace"><header><h1>Storefront appearance</h1><p>Choose a template, colors and logo, then organize your carousel.</p></header><button onClick={openAppearance}><Palette/>Edit appearance</button>            <section className="hero-manager">
              <div><div><h2>Hero carousel</h2><span>{heroes.length} slides</span></div><button className="hero-add-button" onClick={()=>openHeroEditor()}><Images/>Add slide</button></div>
              <div className="hero-manager-grid">
                {heroes.map((h) => (
                  <article key={h.id}>
                    <img src={h.image} alt="" />
                    <div>
                      <b>{h.title}</b>
                      <span>
                        <button aria-label={`Edit slide ${h.title}`} onClick={() => openHeroEditor(h)}>
                          <Pencil />
                        </button>
                        <button aria-label={`Remove slide ${h.title}`} onClick={() => removeHero(h.id)}>
                          <Trash2 />
                        </button>
                      </span>
                    </div>
                  </article>
                ))}
              </div>
            </section>
</section>}
            {ownerArea==='contact'&&<section className="studio-workspace"><header><h1>Contact & ordering</h1><p>Explain how customers can contact you, order and arrange delivery.</p></header><button onClick={()=>setContactDialog(true)}>Edit contact & ordering</button><p>{project.contactEmail||'Add an inquiry email'}</p><p>{project.orderingInstructions||'Add clear ordering instructions.'}</p></section>}
            {ownerArea==="seo"&&!lockedAreas.includes("seo")&&<section className="studio-workspace tool-workspace"><header><h1>SEO</h1><p>Manage how your store appears in search results and when shared.</p></header><div className="studio-panel"><h2>Search appearance</h2><p><b>{project.seoTitle||`${project.name} — Product Catalog`}</b></p><p>{project.seoDescription||"Add a short description to help customers understand what your catalog offers."}</p><div className="studio-row"><span>Search indexing</span><b>{project.robotsIndex===false?"Off":"On"}</b></div><div className="studio-row"><span>Search keywords</span><span>{project.seoKeywords||"Not set"}</span></div><div className="studio-row"><span>Social sharing image</span><span>{project.socialImageUrl?"Configured":"Not set"}</span></div>{canProject("seo.edit")&&<div className="studio-row"><button className="primary" onClick={openSeo}><Search/>Edit SEO settings</button></div>}</div></section>}
            {ownerArea==="domains"&&!lockedAreas.includes("domains")&&<section className="studio-workspace tool-workspace"><header><h1>Custom Domain</h1><p>Connect a domain you own and check its setup status.</p></header><div className="studio-panel"><h2>Connected domains</h2><p>{domains.length} of {domainPartners.domain_limits[project.plan||"free"]} domain slots used.</p>{domains.length?domains.map(domain=><div className="studio-row" key={domain.id}><b>{domain.hostname}</b><span>{domain.status}</span></div>):<p>No custom domain is connected yet. Your ShineKatalog public link remains available.</p>}{canProject("domains.manage")&&<button className="primary" onClick={()=>void openDomains()}><Globe/>Manage custom domain</button>}</div></section>}
            {ownerArea==="team"&&!lockedAreas.includes("team")&&<section className="studio-workspace tool-workspace"><header><h1>Team Account</h1><p>Manage people who can help operate this store.</p></header><div className="studio-panel"><h2>Team access</h2><p>{admins.length} teammate{admins.length===1?"":"s"} have access.</p>{admins.length?admins.map(admin=><div className="studio-row" key={admin.id}><b>{admin.name}</b><span>{admin.email}</span></div>):<p>No teammates have been added.</p>}<button className="primary" onClick={()=>void openAdmins()}><Users/>Manage team accounts</button></div></section>}
            {ownerArea==='assistant'&&!lockedAreas.includes('assistant')&&<section className="studio-workspace assistant-page"><header><h1>Store Assistant</h1><p>Helpful answers, even when you’re away.</p></header>{assistantData?<><div className="assistant-dashboard-note">Replies use your catalog, ordering details and approved FAQs. Unknown questions are handed to your contact channels.</div><div className="assistant-metrics"><article><b>{assistantData.analytics?.conversations||0}</b><span>Conversations</span></article><article><b>{assistantData.analytics?.customer_messages||0}</b><span>Questions</span></article><article><b>{assistantData.analytics?.handoffs||0}</b><span>Contact handoffs</span></article><button className="primary" onClick={()=>{setAssistantDialog(true);}}><Bot/>Open assistant settings</button></div></>:<div className="studio-loading">Loading assistant…</div>}</section>}
            {ownerArea==='insights'&&!lockedAreas.includes('insights')&&<section className="studio-workspace insights-page"><header><h1>Unique customer interest</h1><p>Review browsing, inquiries, favorites and outbound channel activity.</p></header>{analytics?<><div className="analytics-toolbar"><span>Last {analytics.days} days · anonymous visitor deduplication</span><button onClick={openAnalytics}><BarChart3/>Refresh analytics</button></div><div className="metric-grid"><article><b>{analytics.unique_visitors}</b><span>Unique store visitors</span></article><article><b>{analytics.product_views}</b><span>Unique product interactions</span></article><article><b>{analytics.inquiry_clicks}</b><span>Unique product inquiries</span></article><article><b>{analytics.shopee_clicks||0}</b><span>Unique Shopee clicks</span></article></div><section className="studio-panel"><h2>Products attracting attention</h2><div className="feature-list">{analytics.top_products.length?analytics.top_products.map((item)=><span key={item.id}><b>{item.name}</b><small>{item.unique_views} unique visitor{item.unique_views===1?"":"s"}</small></span>):<small>No product activity recorded yet.</small>}</div></section><p className="analytics-note">These numbers count each anonymous browser once. Refreshing the page or repeatedly clicking the same product does not inflate them.</p></>:<div className="studio-loading">Loading analytics…</div>}</section>}
            {lockedAreas.includes(ownerArea)&&<LockedFeature area={ownerArea} onUpgrade={()=>setOwnerArea("billing")} onCompare={()=>setUpgradeDialog(true)}/>}
            {ownerArea==="help"&&<OwnerCreativeWorkspace key={project.id} token={authToken} storeId={Number(project.id)} requests={creativeRequests} setupStep={setupHelpStep} refresh={async()=>{setCreativeRequests(await catalogCraftApi.creativeRequests(authToken,Number(project.id)));void refreshOwnerActivity()}} onClose={()=>{setOwnerArea("overview");void refreshOwnerActivity()}} onTerms={()=>openLegal("creative-services")}/>}
            {ownerArea==="settings"&&<section className="owner-settings-page"><header><h2>Store visibility</h2><p>Control when customers can browse your catalog.</p></header><div className="owner-settings-row"><div><b>{project.status==="published"?"Published":"Unpublished"}</b><small>{project.status==="published"?"Your public link and connected domain are available.":"Your catalog stays saved; public browsing is unavailable."}</small></div>{project.status==="published"?<button type="button" onClick={()=>setUnpublishConfirm(true)}>Unpublish store</button>:<button type="button" disabled={publishing} onClick={publish}>Publish store</button>}</div>{unpublishConfirm&&project.status==="published"&&<div className="owner-inline-confirm" role="region" aria-label="Confirm unpublish"><h3>Unpublish {project.name}?</h3><p>Visitors will no longer see your storefront or submit new inquiries and reviews. Products, existing reviews, support requests, settings and your current plan remain saved. You can publish again when ready.</p><div><button type="button" onClick={()=>setUnpublishConfirm(false)}>Keep store live</button><button type="button" disabled={publishing} onClick={()=>void unpublish()}>{publishing?"Unpublishing…":"Unpublish store"}</button></div></div>}<div className="owner-settings-actions"><button type="button" onClick={()=>setOwnerArea("policies")}><ShieldCheck/>Privacy &amp; Terms</button><button type="button" onClick={openAppearance}>Appearance</button><button type="button" onClick={()=>setContactDialog(true)}>Contact & location</button><button type="button" onClick={()=>openLegal("merchant-terms")}>Merchant responsibilities</button></div><div className="owner-v31-tools"><h3>Store setup and account</h3><div><button onClick={()=>setSettingsDialog(true)}>Store preferences</button><button onClick={openStorefront}>View storefront</button><button onClick={openAssistant}>Store assistant</button><button onClick={openSeo}>SEO controls</button><button onClick={openAnalytics}>Analytics</button>{project.accessRole!=="admin"&&<button onClick={openDomains}>Custom domains</button>}{project.accessRole!=="admin"&&<button onClick={openAdmins}>Team accounts</button>}{project.accessRole!=="admin"&&<button onClick={()=>setOwnerArea("billing")}>Plan & billing</button>}<button onClick={async()=>{try{setLegalStatus(await catalogCraftApi.legalStatus(authToken));openLegal("privacy")}catch(error){toast.error((error as Error).message)}}}>Privacy policy</button><button onClick={logout}>Log out</button></div></div></section>}
            {ownerArea==="products"&&<><div className="owner-v31-pageheading products-pageheading"><div><small>CATALOG MANAGEMENT</small><h1>Products</h1><p>Manage product photos, details, prices, variations and storefront visibility.</p></div><div className="product-primary-actions">{canProject("products.import")&&<label className="csv-action"><FileSpreadsheet/>Import CSV<input type="file" accept=".csv,text/csv" onChange={(e)=>importCsv(e.target.files?.[0])}/></label>}{canProject("products.export")&&<button className="csv-action" onClick={exportCsv}><FileSpreadsheet/>Export CSV</button>}{canProject("products.create")&&<button className={`add-product-action ${activeProductCount>=limits.products?"limit-button":""}`} onClick={()=>openProductEditor()}>{activeProductCount>=limits.products?<Crown/>:<Plus/>}{activeProductCount>=limits.products?"Product limit reached":"Add product"}</button>}</div></div>            <section className={`publish-status ${project.status === "published" ? "live" : "draft"}`}>
              <Globe />
              <div><b>{project.status === "published" ? "Your store is live" : "Draft saved to your owner account"}</b><small>{project.status === "published" ? publicLink : "Review the catalog and publish when it is ready for customers."}</small></div>
              {project.status === "published" && <button onClick={() => window.open(publicLink, "_blank", "noopener,noreferrer")}>Open store <ArrowRight /></button>}
            </section>
            <section className="plan-usage">
              <div><span><Crown /> {(project.plan || "free").toUpperCase()} PLAN</span><b>{activeProductCount} of {limits.products} products live</b><small>Unlimited categories · {limits.images} image{limits.images === 1 ? "" : "s"} per product.{project.products.length-activeProductCount>0?` ${project.products.length-activeProductCount} safely stored.`:""}{project.renewsAt?` Active until ${new Date(project.renewsAt).toLocaleDateString()}.`:""}</small></div>
              <div className="usage-track"><i style={{width:`${Math.min(100,(activeProductCount/limits.products)*100)}%`}} /></div>
              <div className="plan-actions">{project.plan === "free" && project.products.length>limits.products&&<button onClick={()=>{setFreeSelection(project.products.filter(item=>!item.planLocked).map(item=>item.id));setFreeSelectionDialog(true)}}>Choose {limits.products} live <ArrowRight /></button>}{(project.plan || "free") === "free" && <button onClick={checkLatestPayment}>Check payment <ArrowRight /></button>}<button onClick={()=>setUpgradeDialog(true)}>Compare plans <ArrowRight /></button></div>
            </section>
            <section className="product-manager" aria-labelledby="owner-products-title">
              <div className="product-manager-meta"><h2 id="owner-products-title" className="sr-only">Your products</h2><span>{filteredOwnerProducts.length===project.products.length?`${project.products.length} total products`:`${filteredOwnerProducts.length} of ${project.products.length} products`}</span>{canProject("products.import")&&<small>CSV import adds basic listings. Add photos and variations afterward.</small>}</div>
              <div className="product-toolbar">
                <label className="product-admin-search"><Search/><span className="sr-only">Search products</span><input value={productSearch} onChange={(e)=>{setProductSearch(e.target.value);setProductPage(1)}} placeholder="Search products, brands, vendors…"/></label>
                <select aria-label="Filter by category" value={productCategoryFilter} onChange={(e)=>{setProductCategoryFilter(e.target.value);setProductPage(1)}}><option value="all">All categories</option>{categories.map(category=><option key={category} value={category}>{category}</option>)}</select>
                <select aria-label="Filter by availability" value={productAvailabilityFilter} onChange={(e)=>{setProductAvailabilityFilter(e.target.value);setProductPage(1)}}><option value="all">All availability</option><option value="in_stock">In stock</option><option value="low_stock">Low stock</option><option value="out_of_stock">Out of stock</option><option value="preorder">Preorder</option></select>
                <select aria-label="Filter by status" value={productStatusFilter} onChange={(e)=>{setProductStatusFilter(e.target.value);setProductPage(1)}}><option value="all">All statuses</option><option value="active">Visible products</option><option value="hidden">Hidden products</option><option value="locked">Plan-locked</option></select>
                {(productSearch||productCategoryFilter!=="all"||productAvailabilityFilter!=="all"||productStatusFilter!=="all")&&<button className="clear-product-filters" onClick={()=>{setProductSearch("");setProductCategoryFilter("all");setProductAvailabilityFilter("all");setProductStatusFilter("all");setProductPage(1)}}>Clear filters</button>}
              </div>
              <div className="table product-table">
                <div className="table-head"><span>Product</span><span>Category</span><span>Price</span><span>Availability</span><span>Images</span><span>Status</span><span>Actions</span></div>
                {paginatedOwnerProducts.map((p)=><div className={`table-row ${p.planLocked?"plan-locked-row":""}`} key={p.id}>
                  <span className="table-product"><img src={p.image} alt=""/><b>{p.name}<small>{p.brand||p.vendor||`${p.variations?.length||1} option${(p.variations?.length||1)===1?"":"s"}`}</small></b></span>
                  <span data-label="Category">{p.category}</span>
                  <span data-label="Price">{project.currencySymbol||"₱"}{Math.min(...(p.variations?.map(v=>v.price)||[p.price])).toFixed(2)}</span>
                  <span data-label="Availability"><i className={`availability-badge ${p.availability||"in_stock"}`}>{(p.availability||"in_stock").replaceAll("_"," ")}</i></span>
                  <span data-label="Images">{p.images?.length||1} of {limits.images}</span>
                  <span data-label="Status">{p.planLocked?<i className="product-status locked">Plan-locked</i>:<label className="studio-visibility-toggle"><input type="checkbox" aria-label={`Show ${p.name} on storefront`} checked={p.isActive!==false} disabled={visibilityPending===p.id} onChange={async e=>{const active=e.target.checked;setVisibilityPending(p.id);update({...project,products:project.products.map(item=>item.id===p.id?{...item,isActive:active}:item)});try{await catalogCraftApi.productVisibility(authToken,Number(project.id),Number(p.id),active);toast.success(active?'Product visible.':'Product hidden. Media remains saved.')}catch(error){await refreshStudioStore();toast.error((error as Error).message)}finally{setVisibilityPending(null)}}}/>{p.isActive===false?'Hidden':'Visible'}</label>}</span>
                  <span className="actions">{canProject("products.edit")&&<button className="edit-product" title={`Edit ${p.name}`} onClick={()=>openProductEditor(p)}><Pencil/><span>Edit</span></button>}{canProject("products.delete")&&<button title={`Delete ${p.name}`} aria-label={`Delete ${p.name}`} onClick={()=>removeProduct(p.id)}><Trash2/></button>}</span>
                </div>)}
                {!paginatedOwnerProducts.length&&<div className="empty-product-results"><Search/><b>No products found</b><span>Try another search or clear the filters.</span></div>}
              </div>
              <div className="product-pagination"><span>{filteredOwnerProducts.length?`Showing ${(currentProductPage-1)*productsPerPage+1}–${Math.min(currentProductPage*productsPerPage,filteredOwnerProducts.length)} of ${filteredOwnerProducts.length}`:"No matching products"}</span><label>Rows<select value={productsPerPage} onChange={(e)=>{setProductsPerPage(Number(e.target.value));setProductPage(1)}}><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></label><nav aria-label="Product pages"><button disabled={currentProductPage<=1} onClick={()=>setProductPage(page=>Math.max(1,page-1))}><ChevronLeft/><span>Previous</span></button><span>Page {currentProductPage} of {productPageCount}</span><button disabled={currentProductPage>=productPageCount} onClick={()=>setProductPage(page=>Math.min(productPageCount,page+1))}><span>Next</span><ChevronRight/></button></nav></div>
            </section></>}
          </div>
          </section>
          {project.accessRole!=='admin'&&<SetupTour key={project.id} token={authToken} storeId={Number(project.id)} published={project.status==='published'} replayKey={setupReplay} blocked={productDialog||heroDialog||appearanceOpen||settingsDialog||ownerHelpOpen||!!legalDocument} onAction={target=>{if(target==='identity')setSettingsDialog(true);if(target==='appearance')openAppearance();if(target==='product'||target==='variations'){openProductEditor(project.products.find(p=>!p.planLocked));if(target==='variations')setEditorSection('variations')}if(target==='contact')setContactDialog(true);if(target==='story')setOwnerArea('story');if(target==='policies')setOwnerArea('policies');if(target==='preview')window.open(publicLink,'_blank','noopener,noreferrer')}} onHelp={step=>{setSetupHelpStep(step);void openCatalogHelp()}} onLegal={openLegal} onPublish={publish} theme={studioTheme.theme}/>} 

        </div>
      )}
      {ownerHelpOpen&&project&&authToken&&<StudioDrawer title="Private Catalog Help" theme={studioTheme.theme} suspended={!!legalDocument} onClose={()=>{setOwnerHelpOpen(false);void refreshOwnerActivity()}}><p className="studio-support-disclosure">Ask for setup guidance here. Professional editing and creative services may have a fee. We’ll provide a private quote for your approval before payment or work begins. Payment must be verified before paid work starts.</p><OwnerCreativeWorkspace token={authToken} storeId={Number(project.id)} requests={creativeRequests} refresh={async()=>{setCreativeRequests(await catalogCraftApi.creativeRequests(authToken,Number(project.id)));void refreshOwnerActivity()}} onClose={()=>setOwnerHelpOpen(false)} onTerms={()=>openLegal('creative-services')} setupStep={setupHelpStep}/></StudioDrawer>}
      {screen === "creative" && project && authToken && canProject("support.view") && (
        <div className="dashboard owner-v31-dashboard creative-dashboard"><aside className="dash-side"><div className="owner-v31-brand"><BrandMark/><b>ShineKatalog</b></div><button className="owner-v31-store" onClick={openStorefront}><i>{project.initials}</i><span><b>{project.name}</b><small>{(project.plan||"free").toUpperCase()} plan</small></span></button><nav className="dash-nav" aria-label="Store owner navigation"><section className="dash-nav-group"><button onClick={()=>{setOwnerArea("overview");setScreen("dashboard")}}><LayoutDashboard/>Overview</button><button onClick={()=>{setOwnerArea("products");setScreen("dashboard")}}><ShoppingBag/>Products</button><small>CUSTOMER ACTIVITY</small><button onClick={()=>{setOwnerArea("reviews");setScreen("dashboard")}}><MessageSquare/>Ratings & reviews</button><button className="selected"><ImageUp/>Catalog help</button><button onClick={()=>{setOwnerArea("settings");setScreen("dashboard")}}><Settings/>Store settings</button></section></nav><p className="owner-v31-sidebar-note">Support messages and reviews stay private to your store.</p></aside><section className="dash-main"><header className="owner-v31-topbar"><div className="owner-v31-breadcrumb"><BrandMark/><b>{project.name}</b><span>/ Owner studio</span></div><span className="owner-v31-avatar">{project.initials}</span></header><div className="owner-v31-content"><div className="creative-page-back"><button type="button" onClick={()=>{setOwnerArea("overview");setScreen("dashboard");void refreshOwnerActivity()}}>← Back to overview</button></div><OwnerCreativeWorkspace token={authToken} storeId={Number(project.id)} requests={creativeRequests} refresh={async()=>{setCreativeRequests(await catalogCraftApi.creativeRequests(authToken,Number(project.id)));void refreshOwnerActivity()}} onClose={()=>{setOwnerArea("overview");setScreen("dashboard");void refreshOwnerActivity()}} onTerms={()=>openLegal("creative-services")}/></div></section><nav className="owner-mobile-nav" aria-label="Owner dashboard navigation"><button onClick={()=>{setOwnerArea("overview");setScreen("dashboard")}}><LayoutDashboard/>Overview</button><button onClick={()=>{setOwnerArea("products");setScreen("dashboard")}}><ShoppingBag/>Products</button><button onClick={()=>{setOwnerArea("reviews");setScreen("dashboard")}}><MessageSquare/>Reviews</button><button className="selected"><ImageUp/>Help</button><button onClick={()=>{setOwnerArea("settings");setScreen("dashboard")}}><Menu/>More</button></nav></div>
      )}
      {screen === "adminCreative" && authToken && owner?.platform_role === "superadmin" && (
        <div className="platform-admin creative-admin-dashboard"><aside><button className="brand" onClick={()=>setScreen("admin")}><span><BrandMark /></span>ShineKatalog</button><p>PLATFORM CONTROL</p><button onClick={()=>setScreen("admin")}><LayoutDashboard />Overview</button><button className="selected"><ImageUp />Creative service inbox {adminCreativeSummary?.needs_action ? `(${Math.min(99,adminCreativeSummary.needs_action)}${adminCreativeSummary.needs_action>99?"+":""})` : ""}</button><button onClick={logout}><ArrowRight />Log out</button></aside><section><div className="creative-page-back"><button type="button" onClick={()=>setScreen("admin")}>← Platform overview</button></div>{adminCreativeSummary?.legacy_backend&&<p className="creative-upgrade-notice" role="status">The installed Laravel API is missing one or more Creative Services endpoints. The main Superadmin dashboard remains available; update the API package to use the complete support inbox and settings.</p>}<AdminCreativeInbox token={authToken} paymentMethods={creativePaymentMethods} summary={adminCreativeSummary} onNotificationUpdate={refreshAdminCreativeSummary} initialRequestId={adminSelectedRequest}/><AdminCreativeSettings token={authToken} rates={creativeRates} setRates={setCreativeRates} methods={creativePaymentMethods} setMethods={setCreativePaymentMethods}/></section></div>
      )}
      {screen === "adminPolicies" && authToken && owner?.platform_role === "superadmin" && <div className="platform-admin"><aside><button className="brand" onClick={()=>setScreen("admin")}><span><BrandMark/></span>ShineKatalog</button><p>PLATFORM CONTROL</p><button onClick={()=>setScreen("admin")}><LayoutDashboard/>Overview</button><button onClick={()=>setScreen("adminCreative")}><ImageUp/>Creative service inbox</button><button className="selected"><ShieldCheck/>Store privacy &amp; terms</button><button onClick={logout}>Log out</button></aside><section><AdminStorefrontPolicies token={authToken}/></section></div>}
      {screen === "admin" && authToken && owner?.platform_role === "superadmin" && (
        <div className="platform-admin">
          {adminNavOpen && <button className="admin-nav-backdrop" aria-label="Close navigation" onClick={()=>setAdminNavOpen(false)}/>}
          <aside className={adminNavOpen?"admin-nav-open":""}>
            <button className="brand" onClick={()=>setScreen("landing")}><span><BrandMark /></span>ShineKatalog</button>
            <p>WORKSPACE</p>
            <button className={adminWorkspace==="overview"?"selected":""} onClick={()=>{setAdminWorkspace("overview");setAdminNavOpen(false)}}><LayoutDashboard />Overview</button>
            <p>ACCOUNTS &amp; STORES</p>
            <button className={adminWorkspace==="owners"?"selected":""} onClick={()=>{setAdminWorkspace("owners");setAdminNavOpen(false)}}><Users />Store owners</button>
            <button className={adminWorkspace==="stores"?"selected":""} onClick={()=>{setAdminWorkspace("stores");setAdminNavOpen(false)}}><Store />Stores</button>
            <p>BILLING &amp; GROWTH</p>
            <button className={adminWorkspace==="payments"?"selected":""} onClick={()=>{setAdminWorkspace("payments");setAdminNavOpen(false)}}><Crown />Payments &amp; tax</button>
            <button className={adminWorkspace==="planLimits"?"selected":""} onClick={()=>{setAdminWorkspace("planLimits");setAdminNavOpen(false)}}><Crown />Plan limits</button>
            <button className={adminWorkspace==="promotions"?"selected":""} onClick={()=>{setAdminWorkspace("promotions");setAdminNavOpen(false)}}><Crown />Promotions</button>
            <button className={adminWorkspace==="domains"?"selected":""} onClick={()=>{setAdminWorkspace("domains");setAdminNavOpen(false)}}><Globe />Domain settings</button>
            <button className={adminWorkspace==="campaigns"?"selected":""} onClick={()=>{setAdminWorkspace("campaigns");setAdminNavOpen(false)}}><Mail />Email campaigns</button>
            <p>SUPPORT &amp; POLICIES</p>
            <button className={adminWorkspace==="support"?"selected":""} onClick={()=>{setAdminSelectedRequest(null);setAdminWorkspace("support");setAdminNavOpen(false)}}><ImageUp />Support inbox {adminCreativeSummary?.needs_action ? `(${Math.min(99,adminCreativeSummary.needs_action)}${adminCreativeSummary.needs_action>99?"+":""})` : ""}</button>
            <button className={adminWorkspace==="policies"?"selected":""} onClick={()=>{setAdminWorkspace("policies");setAdminNavOpen(false)}}><ShieldCheck/>Store privacy &amp; terms</button>
            <button className="admin-logout" onClick={logout}><ArrowRight />Log out</button>
          </aside>
          <section>
            <header className="admin-workspace-header"><div className="admin-workspace-title"><button className="admin-mobile-menu" type="button" aria-label="Open Superadmin navigation" onClick={()=>setAdminNavOpen(true)}><Menu/></button><div><p>SUPERADMIN WORKSPACE</p><h1>{({overview:"Platform overview",owners:"Store owners",stores:"Stores",payments:"Payments & tax",planLimits:"Plan limits",promotions:"Promotions",domains:"Domain settings",campaigns:"Email campaigns",support:"Support inbox",policies:"Store privacy & terms"} as Record<string,string>)[adminWorkspace]}</h1><span>{({overview:"Accounts, stores, subscriptions, and platform activity.",owners:"Review owner accounts and manage access.",stores:"Review storefront status and assign plans.",payments:"Configure taxes, payment methods, and QR payment verification.",planLimits:"Set catalog limits, plan pricing, and included storefront features.",promotions:"Set the Starter sale price and control when the promotion is active.",domains:"Manage domain referrals, fees, and connected domain limits.",campaigns:"Select store owners and prepare platform email campaigns.",support:"Review customer requests and verify manual QR payments.",policies:"Manage shared customer-facing privacy and terms content."} as Record<string,string>)[adminWorkspace]}</span></div></div><div className="admin-header-actions"><div className="admin-notification-wrap"><button type="button" className="admin-notification-bell" aria-label={`Support notifications: ${adminCreativeSummary?.needs_action||0} need attention`} aria-expanded={adminBellOpen} onClick={()=>setAdminBellOpen(!adminBellOpen)}><Bell/>{Boolean(adminCreativeSummary?.needs_action)&&<span>{Math.min(99,adminCreativeSummary?.needs_action||0)}{(adminCreativeSummary?.needs_action||0)>99?"+":""}</span>}</button>{adminBellOpen&&<div className="admin-notification-popover"><b>Support needs attention</b><p>{adminCreativeSummary?.payments||0} payments · {adminCreativeSummary?.new_requests||0} new requests · {adminCreativeSummary?.unread_replies||0} owner replies</p>{adminCreativeSummary?.recent.map(item=><button type="button" key={item.id} onClick={()=>{setAdminSelectedRequest(item.id);setAdminBellOpen(false);setAdminWorkspace("support")}}><strong>{item.store_name} · #{item.id}</strong><small>{item.status.replaceAll("_"," ")}</small></button>)}<button type="button" className="admin-notification-all" onClick={()=>{setAdminSelectedRequest(null);setAdminBellOpen(false);setAdminWorkspace("support")}}>Open full inbox</button></div>}</div><button onClick={async()=>{const [overview,users,stores,promos,plans,partners]=await Promise.all([catalogCraftApi.adminOverview(authToken),catalogCraftApi.adminUsers(authToken,"",userPage),catalogCraftApi.adminStores(authToken,storePage),catalogCraftApi.adminPromotions(authToken),catalogCraftApi.adminPlans(authToken),catalogCraftApi.adminDomainPartnerSettings(authToken)]);setAdminOverview(overview);setPlatformUsers(users.data);setUserLastPage(users.last_page);setPlatformStores(stores.data);setStoreLastPage(stores.last_page);setPromotions(promos);setAdminPlans(plans);setAdminDomainPartners(partners);await refreshAdminCreativeSummary();toast.success("Workspace refreshed.")}}>Refresh</button></div></header>
            {adminCreativeSummary?.legacy_backend&&<p className="creative-upgrade-notice" role="status">The Laravel API is still on an older version. Superadmin is available, but support counts cover only recent requests. Install the v32 API and run migrations for the complete notification inbox.</p>}
            {adminWorkspace === "overview" && <>
              <div className="admin-metrics" aria-label="Platform metrics">
                <article><small>STORE OWNERS</small><b>{adminOverview.owners || 0}</b><span>Registered accounts</span></article>
                <article><small>ALL STORES</small><b>{adminOverview.stores || 0}</b><span>Across all plans</span></article>
                <article><small>PUBLISHED</small><b>{adminOverview.published_stores || 0}</b><span>Customer-facing catalogs</span></article>
                <article><small>STARTER ACTIVE</small><b>{adminOverview.active_subscriptions || 0}</b><span>Paid subscriptions</span></article>
              </div>
              <div className="admin-overview-grid">
                <section className="admin-panel admin-attention-panel">
                  <header><div><h2>Needs your attention</h2><span>Items that may need a Superadmin response.</span></div><button className="admin-text-link" onClick={()=>setAdminWorkspace("support")}>Open inbox</button></header>
                  <button className="admin-attention-row" onClick={()=>setAdminWorkspace("payments")}><span className="admin-overview-icon"><Crown/></span><span><b>Plan payments to verify</b><small>Confirm funds before activating a store plan.</small></span><strong>{adminOverview.pending_plan_payments||0}</strong></button>
                  <button className="admin-attention-row" onClick={()=>{setAdminSelectedRequest(null);setAdminWorkspace("support")}}><span className="admin-overview-icon"><ImageUp/></span><span><b>Service payments to verify</b><small>Confirm funds before starting catalog help work.</small></span><strong>{adminCreativeSummary?.payments||0}</strong></button>
                  <button className="admin-attention-row" onClick={()=>{setAdminSelectedRequest(null);setAdminWorkspace("support")}}><span className="admin-overview-icon"><MessageSquare/></span><span><b>New catalog help requests</b><small>Store owners may be waiting for support.</small></span><strong>{adminCreativeSummary?.new_requests||0}</strong></button>
                  <button className="admin-attention-row" onClick={()=>{setAdminSelectedRequest(null);setAdminWorkspace("support")}}><span className="admin-overview-icon"><Mail/></span><span><b>Unread owner replies</b><small>Continue conversations in the support inbox.</small></span><strong>{adminCreativeSummary?.unread_replies||0}</strong></button>
                </section>
                <section className="admin-panel admin-quick-panel">
                  <header><div><h2>Quick access</h2><span>Go directly to common admin work.</span></div></header>
                  <button className="admin-quick-link" onClick={()=>setAdminWorkspace("payments")}><span className="admin-overview-icon"><Crown/></span><span><b>Review plan payments</b><small>Verify QR submissions</small></span><ChevronRight/></button>
                  <button className="admin-quick-link" onClick={()=>setAdminWorkspace("owners")}><span className="admin-overview-icon"><Users/></span><span><b>Manage store owners</b><small>Account status and registration</small></span><ChevronRight/></button>
                  <button className="admin-quick-link" onClick={()=>setAdminWorkspace("campaigns")}><span className="admin-overview-icon"><Send/></span><span><b>Email store owners</b><small>Prepare a targeted campaign</small></span><ChevronRight/></button>
                </section>
              </div>
              <section className="admin-panel admin-workspaces-panel">
                <header><div><h2>Platform workspaces</h2><span>Each workspace keeps its tools together and leaves this overview uncluttered.</span></div></header>
                <div className="admin-workspace-cards">
                  <button onClick={()=>setAdminWorkspace("owners")}><Users/><span><b>Accounts &amp; stores</b><small>Find owners, review stores, and manage plan assignments.</small></span><ChevronRight/></button>
                  <button onClick={()=>setAdminWorkspace("payments")}><Crown/><span><b>Billing &amp; growth</b><small>Payments, tax, plan limits, promotions, and domains.</small></span><ChevronRight/></button>
                  <button onClick={()=>setAdminWorkspace("support")}><ImageUp/><span><b>Support &amp; policies</b><small>Payment review, owner requests, and store policies.</small></span><ChevronRight/></button>
                </div>
              </section>
              <AdminSetupTours token={authToken}/>
            </>}

            {adminWorkspace === "support" && <>{adminCreativeSummary?.legacy_backend&&<p className="creative-upgrade-notice" role="status">The Laravel API is still on an older version. This inbox can show up to 200 recent requests; install the v32 API and run migrations for complete notification counts and pagination.</p>}<AdminCreativeInbox token={authToken} paymentMethods={creativePaymentMethods} summary={adminCreativeSummary} onNotificationUpdate={refreshAdminCreativeSummary} initialRequestId={adminSelectedRequest}/><AdminCreativeSettings token={authToken} rates={creativeRates} setRates={setCreativeRates} methods={creativePaymentMethods} setMethods={setCreativePaymentMethods}/></>}
            {adminWorkspace === "policies" && <AdminStorefrontPolicies token={authToken}/>}
            {adminWorkspace === "payments" && (<>
            <AdminSubscriptionBilling token={authToken}/>
            </>)}            {adminWorkspace === "planLimits" && (<>
<section className="admin-panel"><header><div><h2>Plan limits and included features</h2><span>Changes affect catalog capacity and storefront access. Limits are enforced by the API.</span></div></header><div className="plan-limit-grid">{adminPlans.map(plan=><form key={plan.code} onSubmit={async(e)=>{e.preventDefault();const d=new FormData(e.currentTarget);try{const updated=await catalogCraftApi.updateAdminPlan(authToken,plan.code,{product_limit:Number(d.get("productLimit")),images_per_product:Number(d.get("imageLimit")),features:{shopee_links:d.get("shopeeLinks")==="on",public_location_map:d.get("publicLocationMap")==="on",custom_domains:d.get("customDomains")==="on"},...(plan.code==="starter"?{amount_centavos:Math.round(Number(d.get("regularPrice"))*100)}:{})});setAdminPlans(items=>items.map(item=>item.code===plan.code?updated:item));setPlanCatalog(await catalogCraftApi.plans());toast.success(`${plan.name} plan updated.`)}catch(error){toast.error((error as Error).message)}}}><span><b>{plan.name}</b><small>Catalog capacity, channels and pricing</small></span><label>Maximum products<input name="productLimit" type="number" min="1" max="1000" defaultValue={plan.product_limit}/></label><label>Images per product<input name="imageLimit" type="number" min="1" max="20" defaultValue={plan.images_per_product}/></label>{plan.code==="starter"&&<label>Regular price (₱)<input name="regularPrice" type="number" min="1" step="0.01" defaultValue={plan.amount_centavos/100}/></label>}<fieldset className="admin-feature-toggles"><legend>Included features</legend><label><input name="shopeeLinks" type="checkbox" defaultChecked={Boolean(plan.features?.shopee_links)}/>Shopee affiliate buttons</label><label><input name="publicLocationMap" type="checkbox" defaultChecked={Boolean(plan.features?.public_location_map)}/>Public storefront map</label><label><input name="customDomains" type="checkbox" defaultChecked={Boolean(plan.features?.custom_domains)}/>Custom domain connection</label></fieldset><button>Save plan</button></form>)}</div></section>

            </>)}            {adminWorkspace === "promotions" && (<>
            <section className="admin-panel"><header><div><h2>Starter promotion</h2><span>The sale price applies to new eligible subscriptions while the promotion is active. Starter regular pricing remains separate.</span></div></header>{promotions.map((promotion)=><form className="promotion-row" key={promotion.id} onSubmit={async(e)=>{e.preventDefault();const sale=Math.round(Number(new FormData(e.currentTarget).get("salePrice"))*100);try{const updated:any=await catalogCraftApi.updatePromotion(authToken,Number(promotion.id),{is_active:Boolean(promotion.is_active),sale_amount_centavos:sale});setPromotions(items=>items.map(item=>item.id===promotion.id?updated:item));setPlanCatalog(await catalogCraftApi.plans());toast.success("Promotion price saved.")}catch(error){toast.error((error as Error).message)}}}><div><b>{promotion.name}</b><span>{promotion.is_active ? "Active sale" : "Sale is inactive"}</span></div><label>Sale price (₱)<input name="salePrice" type="number" min="1" step="0.01" defaultValue={Number(promotion.sale_amount_centavos)/100}/></label><button>Save price</button><button type="button" onClick={async()=>{try{const updated:any=await catalogCraftApi.updatePromotion(authToken,Number(promotion.id),{is_active:!promotion.is_active});setPromotions(items=>items.map(item=>item.id===promotion.id?updated:item));setPlanCatalog(await catalogCraftApi.plans());toast.success(`Promotion ${promotion.is_active?"deactivated":"activated"}.`)}catch(error){toast.error((error as Error).message)}}}>{promotion.is_active?"Deactivate":"Activate sale"}</button></form>)}</section>

            </>)}            {adminWorkspace === "domains" && (<>
            <section className="admin-panel"><header><div><h2>Domain partners and disclosure</h2><span>Configure optional registrar recommendations. Domain purchases remain between the store owner and registrar.</span></div></header><form className="partner-settings-form" onSubmit={async(e)=>{e.preventDefault();const d=new FormData(e.currentTarget);try{const updated=await catalogCraftApi.updateAdminDomainPartnerSettings(authToken,{affiliate_enabled:d.get("affiliateEnabled")==="on",hostinger_affiliate_url:String(d.get("hostingerUrl")||""),bluehost_affiliate_url:String(d.get("bluehostUrl")||""),affiliate_disclosure:String(d.get("disclosure")||""),domain_setup_fee:Math.round(Number(d.get("setupFee")||0)*100),free_domain_limit:Number(d.get("freeDomainLimit")||1),starter_domain_limit:Number(d.get("starterDomainLimit")||3)});setAdminDomainPartners(updated);setDomainPartners(await catalogCraftApi.domainPartners());toast.success("Domain partner settings saved.")}catch(error){toast.error((error as Error).message)}}}><label className="check-row"><input name="affiliateEnabled" type="checkbox" defaultChecked={adminDomainPartners.affiliate_enabled==="1"}/> Show registrar partner recommendations</label><div className="form-row"><label>Hostinger affiliate URL<input name="hostingerUrl" type="url" defaultValue={adminDomainPartners.hostinger_affiliate_url}/></label><label>Bluehost affiliate URL<input name="bluehostUrl" type="url" defaultValue={adminDomainPartners.bluehost_affiliate_url}/></label></div><label>Disclosure text<textarea name="disclosure" minLength={30} maxLength={500} defaultValue={adminDomainPartners.affiliate_disclosure}/></label><div className="form-row"><label>Optional setup fee (₱)<input name="setupFee" type="number" min="0" step="0.01" defaultValue={Number(adminDomainPartners.domain_setup_fee||0)/100}/></label><label>Free plan connected domains<input name="freeDomainLimit" type="number" min="0" max="5" defaultValue={adminDomainPartners.free_domain_limit||1}/></label><label>Starter connected domains<input name="starterDomainLimit" type="number" min="1" max="20" defaultValue={adminDomainPartners.starter_domain_limit||3}/></label></div><button>Save domain settings</button></form></section>

            </>)}            {adminWorkspace === "owners" && (<>
            <section className="admin-panel"><header><div><h2>Store owners</h2><span>Registration dates make it easier to identify new community members.</span></div></header><div className="admin-table"><div className="admin-table-head"><span>Owner</span><span>Email</span><span>Registered</span><span>Status</span><span>Action</span></div>{platformUsers.map((user)=><div key={user.id}><span><b>{user.name}</b><small>{user.stores_count} store{user.stores_count===1?"":"s"}</small></span><span>{user.email}</span><span>{new Date(user.created_at).toLocaleDateString()}</span><span className={`status-pill ${user.account_status}`}>{user.account_status}</span><button disabled={Number(user.id)===owner.id} onClick={async()=>{const status=user.account_status==="active"?"suspended":"active";try{await catalogCraftApi.setUserStatus(authToken,Number(user.id),status);setPlatformUsers(items=>items.map(item=>item.id===user.id?{...item,account_status:status}:item));toast.success(`Account ${status}.`)}catch(error){toast.error((error as Error).message)}}}>{user.account_status==="active"?"Suspend":"Reactivate"}</button></div>)}</div><div className="admin-pagination"><button disabled={userPage<=1} onClick={async()=>{const result=await catalogCraftApi.adminUsers(authToken,"",userPage-1);setPlatformUsers(result.data);setUserPage(result.current_page)}}>Previous</button><span>Page {userPage} of {userLastPage}</span><button disabled={userPage>=userLastPage} onClick={async()=>{const result=await catalogCraftApi.adminUsers(authToken,"",userPage+1);setPlatformUsers(result.data);setUserPage(result.current_page)}}>Next</button></div></section>

            </>)}            {adminWorkspace === "campaigns" && (<>
            <AdminCampaignsWorkspace token={authToken} ownEmail={owner?.email||""}/>

            </>)}            {adminWorkspace === "stores" && (<>
            <section className="admin-panel"><header><div><h2>Stores and plans</h2><span>Manual plan changes are audited and immediately apply catalog entitlements.</span></div></header><div className="admin-table store-admin-table"><div className="admin-table-head"><span>Store</span><span>Owner</span><span>Products</span><span>Subscription</span><span>Plan</span></div>{platformStores.map((store)=><div key={store.id}><span><b>{store.name}</b><small>/{store.slug} · {store.status}</small></span><span>{store.owner?.email}</span><span>{store.products_count}</span><span className={`status-pill ${store.subscription?.status}`}>{store.subscription?.status || "free"}</span><select value={store.plan} onChange={async(e)=>{const plan=e.target.value as "free"|"starter";try{const changed:any=await catalogCraftApi.setStorePlan(authToken,Number(store.id),plan);setPlatformStores(items=>items.map(item=>item.id===store.id?{...item,plan,subscription:changed.subscription}:item));toast.success(`${store.name} changed to ${plan}.`)}catch(error){toast.error((error as Error).message)}}}><option value="free">Free</option><option value="starter">Starter</option></select></div>)}</div><div className="admin-pagination"><button disabled={storePage<=1} onClick={async()=>{const result=await catalogCraftApi.adminStores(authToken,storePage-1);setPlatformStores(result.data);setStorePage(result.current_page)}}>Previous</button><span>Page {storePage} of {storeLastPage}</span><button disabled={storePage>=storeLastPage} onClick={async()=>{const result=await catalogCraftApi.adminStores(authToken,storePage+1);setPlatformStores(result.data);setStorePage(result.current_page)}}>Next</button></div></section>

            </>)}          </section>
        </div>
      )}
      {selectedProduct && project && !inquiryOpen && (
        <div className="backdrop">
          <section className="product-detail" role="dialog" aria-modal="true">
            <button className="close" onClick={() => setSelectedProduct(null)}>
              <X />
            </button>
            <div className="detail-gallery">
              <div className="detail-main-image">
                {selectedProduct.video?.status==="ready"&&galleryIndex===0 ? (showProductVideo?<video key={selectedProduct.video.url} className="gallery-video" controls playsInline autoPlay preload="metadata" poster={selectedProduct.video.poster_url} src={selectedProduct.video.url} aria-label={`${selectedProduct.name} product video`}/>:<button type="button" className="gallery-video-play" onClick={()=>setShowProductVideo(true)} aria-label={`Play ${selectedProduct.name} product video`}><img src={selectedProduct.video.poster_url||selectedProduct.image} alt=""/><span>▶ Play video</span></button>) : <button type="button" className="detail-image-zoom" onClick={() => setDetailImageOpen(true)} aria-label={`Enlarge ${selectedProduct.name} image`}><img src={currentDetailImages[galleryIndex-(selectedProduct.video?.status==="ready"?1:0)]} alt={`${selectedProduct.name}, product image`} /><span><ZoomIn /> View larger</span></button>}
                {(currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0))>1 && <><button type="button" className="gallery-arrow previous" aria-label="Previous product media" onClick={() => {setShowProductVideo(false);setGalleryIndex((galleryIndex-1+currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0))%(currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0)))}}><ChevronLeft /></button><button type="button" className="gallery-arrow next" aria-label="Next product media" onClick={() => {setShowProductVideo(false);setGalleryIndex((galleryIndex+1)%(currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0)))}}><ChevronRight /></button></>}
                <small className="image-counter" aria-live="polite">{galleryIndex+1} / {currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0)}</small>
              </div>
              <div className="detail-thumbnails" aria-label="Product media">
                {selectedProduct.video?.status==="ready"&&<button type="button" className={galleryIndex===0?"selected":""} aria-label="View video" aria-pressed={galleryIndex===0} onClick={()=>{setShowProductVideo(false);setGalleryIndex(0)}}><img src={selectedProduct.video.poster_url||selectedProduct.image} alt=""/><small>▶ Video</small></button>}
                {currentDetailImages.map((img, i) => (
                  <button
                    type="button"
                    className={i+(selectedProduct.video?.status==="ready"?1:0) === galleryIndex ? "selected" : ""}
                    aria-label={`View image ${i + 1}${currentVariations[Math.min(i, currentVariations.length - 1)]?.name ? `, ${currentVariations[Math.min(i, currentVariations.length - 1)]?.name}` : ""}`}
                    aria-pressed={i+(selectedProduct.video?.status==="ready"?1:0) === galleryIndex}
                    onClick={() => {
                      setGalleryIndex(i+(selectedProduct.video?.status==="ready"?1:0));setShowProductVideo(false);
                      setSelectedVariation(
                        Math.min(i, currentVariations.length - 1),
                      );
                    }}
                    key={i}
                  >
                    <img src={img} alt="" loading="lazy" />
                    <small>
                      {
                        currentVariations[
                          Math.min(i, currentVariations.length - 1)
                        ]?.name
                      }
                    </small>
                  </button>
                ))}
              </div>
              {(directChatUnlocked&&(chatHandoff.messenger_url||chatHandoff.whatsapp_number||project.facebookUrl||project.tiktokUrl)||!project.id.startsWith("guest-"))&&<div className="product-connect" aria-label="Connect and favorite this product">{directChatUnlocked&&(chatHandoff.messenger_url||chatHandoff.whatsapp_number||project.facebookUrl||project.tiktokUrl)&&<b>Connect:</b>}{directChatUnlocked&&chatHandoff.messenger_url&&<button type="button" className="messenger" aria-label="Contact this store on Messenger" title="Messenger" onClick={()=>openDirectChat("messenger")}><ChannelIcon channel="messenger"/></button>}{directChatUnlocked&&project.facebookUrl&&<a className="facebook" href={project.facebookUrl} target="_blank" rel="noreferrer" aria-label="Open this store on Facebook" title="Facebook"><ChannelIcon channel="facebook"/></a>}{directChatUnlocked&&project.tiktokUrl&&<a className="tiktok" href={project.tiktokUrl} target="_blank" rel="noreferrer" aria-label="Open this store on TikTok" title="TikTok"><ChannelIcon channel="tiktok"/></a>}{directChatUnlocked&&chatHandoff.whatsapp_number&&<button type="button" className="whatsapp" aria-label="Contact this store on WhatsApp" title="WhatsApp" onClick={()=>openDirectChat("whatsapp")}><ChannelIcon channel="whatsapp"/></button>}{!project.id.startsWith("guest-")&&<>{directChatUnlocked&&(chatHandoff.messenger_url||chatHandoff.whatsapp_number||project.facebookUrl||project.tiktokUrl)&&<span className="connect-favorite-divider" aria-hidden="true"/>}<button className={`detail-favorite ${favoriteIds.includes(Number(selectedProduct.id))?"active":""}`} type="button" aria-label={`${favoriteIds.includes(Number(selectedProduct.id))?"Remove from":"Add to"} favorites: ${selectedProduct.name}`} aria-pressed={favoriteIds.includes(Number(selectedProduct.id))} disabled={favoritePending===Number(selectedProduct.id)} onClick={()=>toggleFavorite(selectedProduct)}><Heart/> Favorite ({favoriteCounts[Number(selectedProduct.id)]??selectedProduct.favoritesCount??0})</button></>}</div>}
            </div>
            <div className="detail-copy">
              <p>{selectedProduct.category}</p>
              <h2>{selectedProduct.name}</h2>
              {publicReviews?.ratings_visible && publicReviews.summary.count > 0 && <div className="rating-summary" aria-label={`${publicReviews.summary.average} out of 5 stars from ${publicReviews.summary.count} reviews`}><span>{[1,2,3,4,5].map(value=><Star key={value} className={value<=Math.round(publicReviews.summary.average||0)?"filled":""}/>)}</span><b>{publicReviews.summary.average}</b><small>{publicReviews.summary.count} review{publicReviews.summary.count===1?"":"s"}</small></div>}
              <span>{selectedProduct.description}</span>
              <span className={`availability ${selectedProduct.availability==="out_of_stock"?"out_of_stock":currentVariations[selectedVariation]?.availability || selectedProduct.availability || "in_stock"}`}>{(selectedProduct.availability==="out_of_stock"||currentVariations[selectedVariation]?.availability==="out_of_stock")?"Out of stock":(currentVariations[selectedVariation]?.availability||selectedProduct.availability)==="low_stock"?"Low stock":(currentVariations[selectedVariation]?.availability||selectedProduct.availability)==="preorder"?"Available for preorder":"In stock"}</span>
              <h3>{project.currencySymbol || "₱"}{currentVariations[selectedVariation]?.price.toFixed(2)}</h3>
              <label>Choose a variation</label>
              <div className="variation-options">
                {currentVariations.map((v, i) => (
                  <button
                    className={i === selectedVariation ? "selected" : ""}
                    onClick={() => {
                      setSelectedVariation(i);setShowProductVideo(false);
                      setGalleryIndex(
                        Math.max(0,v.imagePath?currentDetailImages.indexOf(v.imagePath):0)+(selectedProduct.video?.status==="ready"?1:0),
                      );
                    }}
                    key={v.id}
                  >
                    {v.imagePath&&<img className="variation-option-thumb" src={v.imagePath} alt=""/>}<b>{v.name}</b>
                    <span>{project.currencySymbol || "₱"}{v.price.toFixed(2)}{v.availability==="out_of_stock"?" · Sold out":v.availability==="preorder"?" · Preorder":v.availability==="low_stock"?" · Low stock":""}</span>
                  </button>
                ))}
              </div>
              {selectedProduct.externalPurchaseUrl&&["shopee","both"].includes(selectedProduct.salesChannel||"")&&<div className="shopee-purchase"><a href={selectedProduct.externalPurchaseUrl} target="_blank" rel="sponsored nofollow noreferrer" onClick={()=>{if(readCookieChoices(project.slug)?.analytics)catalogCraftApi.recordEvent(project.slug,{event:"shopee_click",product_id:Number(selectedProduct.id),path:window.location.pathname}).catch(()=>{})}}><ShoppingBag/>{selectedProduct.externalButtonLabel||"Buy on Shopee"}<ArrowRight/></a><small>Affiliate link — the store owner may earn a commission from a qualifying purchase. Purchase and payment happen on Shopee. ShineKatalog is an independent catalog builder and does not determine commissions.</small></div>}
              {(selectedProduct.salesChannel||"catalog")!=="shopee"&&<button className="inquiry" onClick={() => { setInquirySent(false); setInquiryOpen(true); if (project&&readCookieChoices(project.slug)?.analytics) catalogCraftApi.recordEvent(project.slug, { event: "inquiry_click", product_id: Number(selectedProduct.id), path: window.location.pathname }).catch(() => {}); }}>
                <Mail />
                Ask about this product
              </button>}
            </div>
            <nav className="product-detail-tabs" aria-label="Product details"><button className={productTab==="specs"?"selected":""} onClick={()=>setProductTab("specs")}>Product & specifications</button><button className={productTab==="reviews"?"selected":""} onClick={()=>setProductTab("reviews")}>Ratings & reviews{publicReviews?.summary.count?` (${publicReviews.summary.count})`:""}</button></nav>
            {productTab==="specs"&&<section className="specification-panel"><div><p>PRODUCT INFORMATION</p><h3>About this product</h3><span>{selectedProduct.description}</span></div><div><p>SPECIFICATIONS</p><h3>Product details</h3>{productSpecifications.length?<dl>{productSpecifications.map(([label,value],index)=><div key={`${label}-${index}`}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>:<span>No additional specifications have been added yet.</span>}</div></section>}
            {productTab==="reviews"&&publicReviews?.enabled && <section className="product-reviews"><header><div><p>CUSTOMER FEEDBACK</p><h3>Ratings & reviews</h3></div>{publicReviews.ratings_visible&&<strong>{publicReviews.summary.count?`${publicReviews.summary.average} / 5` : "New product"}<small>{publicReviews.summary.count?`${publicReviews.summary.count} confirmed review${publicReviews.summary.count===1?"":"s"}`:"Be the first to review"}</small></strong>}</header>
              {publicReviews.ratings_visible&&publicReviews.reviews.length>0&&<div className="rating-distribution" aria-label="Rating distribution">{[5,4,3,2,1].map(value=>{const count=publicReviews.reviews.filter(review=>review.rating===value).length;const percent=Math.round(count/publicReviews.reviews.length*100);return <div key={value}><span>{value}<Star/></span><i><b style={{width:`${percent}%`}}/></i><small>{count}</small></div>})}</div>}
              {publicReviews.reviews_visible&&<div className="review-list">{publicReviews.reviews.length?publicReviews.reviews.map(review=><article key={review.id}><div><span>{[1,2,3,4,5].map(value=><Star key={value} className={value<=review.rating?"filled":""}/>)}</span><b>{review.customer_name}</b><small>{new Date(review.published_at).toLocaleDateString()}</small></div>{review.comment&&<p>{review.comment}</p>}{review.owner_reply&&<blockquote><b>Store owner</b>{review.owner_reply}</blockquote>}</article>):<p className="no-reviews">No approved reviews yet.</p>}</div>}
              {reviewSubmitted?<div className="review-confirmation"><Mail/><b>Confirm your email</b><p>We sent a verification link. After confirmation, the review will follow this store’s moderation settings.</p></div>:<form className="review-form" onSubmit={async(e)=>{e.preventDefault();const form=e.currentTarget;const d=new FormData(form);try{setReviewSending(true);const result=await catalogCraftApi.submitReview(project.slug,Number(selectedProduct.id),{customer_name:String(d.get("reviewName")),customer_email:String(d.get("reviewEmail")),rating:Number(d.get("rating")),comment:String(d.get("reviewComment")||"")||null,consent:d.get("reviewConsent")==="on",website:String(d.get("website")||""),visitor_id:catalogCraftVisitorId()});setReviewSubmitted(true);form.reset();toast.success(result.message)}catch(error){toast.error((error as Error).message)}finally{setReviewSending(false)}}}><h4>Write a review</h4><div className="form-row"><label>Your name<input required name="reviewName" minLength={2} maxLength={100}/></label><label>Email <small>Never displayed publicly</small><input required name="reviewEmail" type="email"/></label></div><label>Star rating<select required name="rating" defaultValue="5"><option value="5">5 — Excellent</option><option value="4">4 — Very good</option><option value="3">3 — Good</option><option value="2">2 — Fair</option><option value="1">1 — Poor</option></select></label><label>Review <small>Optional, minimum 10 characters when provided</small><textarea name="reviewComment" minLength={10} maxLength={1000}/></label><input className="review-honeypot" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true"/><label className="review-consent"><input required type="checkbox" name="reviewConsent"/>I agree that my name, rating and review may appear publicly after email confirmation and moderation.</label><button disabled={reviewSending}><Star/>{reviewSending?"Submitting…":"Submit review"}</button></form>}
            </section>}
            {productTab==="reviews"&&publicReviews&&!publicReviews.enabled&&<section className="product-reviews disabled-reviews"><MessageSquare/><h3>Reviews are not enabled for this product</h3><p>The store owner may enable ratings and customer feedback from the product settings.</p></section>}
              {project.products.some(item=>item.id!==selectedProduct.id&&item.category===selectedProduct.category&&!item.planLocked)&&<section className="related-products"><h3>You may also like</h3><div>{project.products.filter(item=>item.id!==selectedProduct.id&&item.category===selectedProduct.category&&!item.planLocked).slice(0,3).map(item=><button key={item.id} onClick={()=>{setSelectedProduct(item);setGalleryIndex(0);setShowProductVideo(false);setSelectedVariation(0);setProductTab("specs")}}><img src={item.image} alt=""/><span><b>{item.name}</b><small>{project.currencySymbol||"₱"}{item.price.toFixed(2)}</small></span></button>)}</div></section>}
          </section>
        </div>
      )}
      {selectedProduct && detailImageOpen && <div className="image-lightbox" role="dialog" aria-modal="true" aria-label={`${selectedProduct.name} enlarged image`} onClick={() => setDetailImageOpen(false)}><button type="button" className="lightbox-close" aria-label="Close enlarged image" onClick={() => setDetailImageOpen(false)}><X /></button>{currentDetailImages.length>1&&<button type="button" className="lightbox-arrow previous" aria-label="Previous image" onClick={(event)=>{event.stopPropagation();setGalleryIndex((Math.max(0,galleryIndex-(selectedProduct.video?.status==="ready"?1:0))-1+currentDetailImages.length)%currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0))}}><ChevronLeft/></button>}<img src={currentDetailImages[Math.max(0,galleryIndex-(selectedProduct.video?.status==="ready"?1:0))]} alt={`${selectedProduct.name}, enlarged product image`} onClick={(event)=>event.stopPropagation()}/>{currentDetailImages.length>1&&<button type="button" className="lightbox-arrow next" aria-label="Next image" onClick={(event)=>{event.stopPropagation();setGalleryIndex((Math.max(0,galleryIndex-(selectedProduct.video?.status==="ready"?1:0))+1)%currentDetailImages.length+(selectedProduct.video?.status==="ready"?1:0))}}><ChevronRight/></button>}<span>{Math.max(0,galleryIndex-(selectedProduct.video?.status==="ready"?1:0))+1} / {currentDetailImages.length}</span></div>}
      {productDialog && project && (
        <StudioDrawer title={editing?"Edit product":"Add product"} theme={studioTheme.theme} onClose={closeProductEditor} suspended={ownerHelpOpen||!!legalDocument}>
          <section className="dialog editor-dialog">
            
            <header className="product-editor-heading"><div><p>PRODUCT EDITOR</p><h2>{editing ? "Edit product" : "Add a product"}</h2><span>Keep photos, prices, and details clear and accurate for customers.</span></div><strong>{project.status==="published"?"● Published store":"○ Draft store"}</strong></header>
            <form onSubmit={saveProduct} noValidate onChange={()=>setEditorDirty(true)} onClick={e=>{if((e.target as HTMLElement).closest(".variation-editor button"))setEditorDirty(true)}}>
              <div className="product-editor-layout"><div className="product-editor-main">
                <nav className="product-editor-tabs" role="tablist" aria-label="Product editor sections">
                  {([['essentials','Essentials'],['media','Photos & video'],['details','Details'],['variations','Variations'],['visibility','Channels & reviews']] as const).map(([section,label])=><button key={section} id={`product-editor-tab-${section}`} type="button" role="tab" aria-controls={`product-editor-${section}`} aria-selected={editorSection===section} className={editorSection===section?"selected":""} onClick={()=>setEditorSection(section)} onKeyDown={e=>{const tabs=['essentials','media','details','variations','visibility'] as const;const index=tabs.indexOf(section);if(e.key==='ArrowRight'||e.key==='ArrowLeft'){e.preventDefault();const next=tabs[(index+(e.key==='ArrowRight'?1:tabs.length-1))%tabs.length];setEditorSection(next);document.getElementById(`product-editor-tab-${next}`)?.focus()}}}>{label}</button>)}
                </nav>
                <section id="product-editor-essentials" className="product-editor-section" role="tabpanel" aria-labelledby="product-editor-tab-essentials" data-product-section="essentials" hidden={editorSection!=="essentials"}>
                  <h3>Product essentials</h3><p className="product-editor-intro">Start with what customers see in the catalog card.</p>
                  <label>Product name<input required name="name" defaultValue={editing?.name} onChange={e=>setEditorPreviewName(e.target.value)} maxLength={160}/></label>
                  <div className="form-row"><label>Category<select name="category" value={specCategory} onChange={event=>setSpecCategory(event.target.value)}>{categories.map(c=><option key={c} value={c}>{c} — {project.products.filter(p=>p.category===c && p.id!==editing?.id).length} products</option>)}</select></label><label>Availability<select name="availability" defaultValue={editing?.availability || "in_stock"} onChange={e=>setEditorPreviewAvailability(e.target.value)}><option value="in_stock">In stock</option><option value="low_stock">Low stock</option><option value="preorder">Available for preorder</option><option value="out_of_stock">Out of stock</option></select></label></div>
              <div className="studio-quick-category"><input aria-label="New category name" value={quickCategory} maxLength={80} placeholder="New category name" onChange={e=>setQuickCategory(e.target.value)}/><button type="button" disabled={quickCategoryBusy||!quickCategory.trim()} onClick={async()=>{setQuickCategoryBusy(true);try{await catalogCraftApi.createCategory(authToken,Number(project.id),quickCategory.trim());await refreshStudioStore();setSpecCategory(quickCategory.trim());setQuickCategory('');setEditorDirty(true);toast.success('Category added and selected.')}catch(e){toast.error((e as Error).message)}finally{setQuickCategoryBusy(false)}}}><Plus/>Add category</button></div>
              <label>
                Description · describe the actual item
                <textarea
                  required
                  name="description"
                  defaultValue={editing?.description}
                  placeholder="What is this item, who is it for, and what will the customer receive? Only state details you can verify."
                />
              </label>
              <div className="form-row">
                <label>
                  Vendor
                  <input name="vendor" defaultValue={editing?.vendor} placeholder="Supplier or manufacturer" />
                </label>
                <label>
                  Brand
                  <input name="brand" defaultValue={editing?.brand} placeholder="Customer-facing brand" />
                </label>
              </div>
              <label>
                Product badge
                <select name="badge" defaultValue={editing?.badge || ""}>
                  <option value="">No badge</option>
                  <option>New</option>
                  <option>Bestseller</option>
                  <option>Limited</option>
                  <option>Featured</option>
                  <option>Sale</option>
                </select>
              </label>
                </section>
                <section id="product-editor-media" className="product-editor-section" role="tabpanel" aria-labelledby="product-editor-tab-media" data-product-section="media" hidden={editorSection!=="media"}><h3>Photos & video</h3><p className="product-editor-intro">Choose a cover photo. Position every upload so it fills the public card cleanly.</p>
              <div className="product-editor-photo-field">
                <strong>Product images</strong>{" "}
                <small>{planLabel} plan: {limits.images} image{limits.images === 1 ? "" : "s"}. JPG, PNG, or WebP · maximum 6 MB · recommended 1600 × 1600 px · stored as optimized AVIF or WebP.</small>
                <div className="multi-images">
                  {productImages.map((img, i) => (
                    <span key={i}>
                      <img src={img} alt={`Product image ${i+1}`} />
                      <em>{i===0?"Cover":`Photo ${i+1}`}</em>
                      {i>0&&<button className="make-cover" type="button" aria-label={`Make photo ${i+1} the cover`} onClick={()=>{setEditorDirty(true);setProductImages(items=>[items[i],...items.filter((_,index)=>index!==i)])}}>Make cover</button>}
                      <button
                        type="button"
                        aria-label={`Remove photo ${i+1}`}
                        onClick={() =>
                          (setEditorDirty(true),setProductImages((p) => p.filter((_, x) => x !== i)))
                        }
                      >
                        <X />
                      </button>
                    </span>
                  ))}
                  {productImages.length < limits.images && (
                    <label className="add-image">
                      <ImageUp />
                      <b>Add images</b>
                      <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={(e) => {addProductImages(e.target.files);e.target.value=""}}
                      />
                    </label>
                  )}
                  {(project.plan || "free") === "free" && productImages.length >= limits.images && <button type="button" className="locked-image-slot" onClick={()=>{setProductDialog(false);setUpgradeDialog(true)}}><Plus /><b>Add more photos</b><small>Starter · up to 5</small></button>}
                </div>
              </div>
              {pendingPhoto&&<div className="photo-position-panel" role="dialog" aria-label="Position product photo"><h3>Preview your product photo</h3><p className="photo-position-help">Adjust this image before adding it to your product photos.</p><div className="photo-position-layout"><div className="photo-position-image"><div className="photo-preview" onPointerDown={(event)=>{event.currentTarget.setPointerCapture(event.pointerId);const rect=event.currentTarget.getBoundingClientRect();setPhotoX(Math.round(Math.max(0,Math.min(100,(event.clientX-rect.left)/rect.width*100))));setPhotoY(Math.round(Math.max(0,Math.min(100,(event.clientY-rect.top)/rect.height*100))))}} onPointerMove={(event)=>{if(!event.currentTarget.hasPointerCapture(event.pointerId))return;const rect=event.currentTarget.getBoundingClientRect();setPhotoX(Math.round(Math.max(0,Math.min(100,(event.clientX-rect.left)/rect.width*100))));setPhotoY(Math.round(Math.max(0,Math.min(100,(event.clientY-rect.top)/rect.height*100))))}}><img src={pendingPhoto.url} alt="New product photo preview" style={{objectFit:photoFit,objectPosition:`${photoX}% ${photoY}%`,transform:`scale(${photoZoom})`}}/></div><small className="photo-position-resolution">{pendingPhoto.width} × {pendingPhoto.height} pixels{Math.min(pendingPhoto.width,pendingPhoto.height)<600?" · Small photos may look soft on large screens.":""}</small></div><div className="photo-position-controls"><label>Move left or right <small>{photoX}%</small><input type="range" min="0" max="100" value={photoX} onChange={e=>setPhotoX(Number(e.target.value))}/></label><label>Move up or down <small>{photoY}%</small><input type="range" min="0" max="100" value={photoY} onChange={e=>setPhotoY(Number(e.target.value))}/></label><label>Zoom <small>{photoZoom.toFixed(2).replace(/0$/,'')}×</small><input type="range" min="1" max="2" step="0.05" value={photoZoom} onChange={e=>setPhotoZoom(Number(e.target.value))}/></label><label>Card style<select value={photoFit} onChange={e=>setPhotoFit(e.target.value as "cover"|"contain")}><option value="cover">Fill card (may crop edges)</option><option value="contain">Show whole product</option></select></label></div></div><div className="photo-preview-actions"><button type="button" onClick={closePhotoPreview}>Cancel</button><button type="button" disabled={photoUploading} onClick={savePhotoPlacement}>{photoUploading?"Optimizing…":"Use this photo"}</button></div></div>}
              <div className="image-guide"><b>Make your product stand out</b><p>Clean your lens and use soft daylight. Place the item against a plain background, photograph it straight on, and leave space around every edge so it fits square and mobile cards. Keep colors true to the product. Upload only photos you have permission to use.</p><div className="image-guide-actions"><button type="button" onClick={()=>openLegal("image-standards")}>Read image standards</button><button type="button" onClick={()=>void openCatalogHelp()}>Need professional editing? Request a quote</button></div></div>
              {project.plan==="starter"&&<div className="product-video-editor"><div className="product-video-heading"><div><h3>Product video</h3><p>Show the product in use. Customers can play it on demand.</p></div><span>Optional · Starter</span></div>{pendingProductVideo?<><video className="product-video-preview" controls playsInline preload="metadata" src={pendingProductVideo.url} aria-label="Preview uploaded product video"/><div className="video-upload-status"><b>{pendingProductVideo.file.name}</b><small>{(pendingProductVideo.file.size/1024/1024).toFixed(1)} MB · Ready to upload</small><button type="button" onClick={clearPendingProductVideo}>Remove</button></div></>:editing?.video?.status==="ready"&&editing.video.url?<video className="product-video-preview" controls playsInline preload="metadata" poster={editing.video.poster_url} src={editing.video.url} aria-label={`${editing.name} product video preview`}/>:<div className="product-video-empty"><span aria-hidden="true">▶</span><b>{editing?.video?.status==="processing"?"Your video is being prepared":"Add a video preview"}</b><small>{editing?.video?.status==="processing"?"It will appear here when processing is complete.":"Choose a video to preview it before you save."}</small></div>}<label className="video-upload-button">{videoUploading?"Uploading…":pendingProductVideo||editing?.video?"Upload or replace video":"Upload video"}<input type="file" accept="video/mp4,video/quicktime,video/webm" disabled={videoUploading} onChange={e=>{uploadVideo(e.target.files?.[0]);e.target.value=""}}/></label>{editing?.video&&<div className="video-upload-status"><b>Status: {editing.video.status}</b>{editing.video.error&&<small>{editing.video.error}</small>}<button type="button" onClick={async()=>{const next=apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(project.id)));update(next);setEditing(next.products.find(item=>item.id===editing.id)||null)}}>Refresh status</button><button type="button" onClick={async()=>{await catalogCraftApi.deleteProductVideo(authToken,Number(project.id),Number(editing.id));const next=apiStoreToProject(await catalogCraftApi.getStore(authToken,Number(project.id)));update(next);setEditing(next.products.find(item=>item.id===editing.id)||null)}}>Remove video</button></div>}<small className="product-video-guidance">MP4, MOV or WebM · Up to 30 seconds and 30 MB</small>{!editing&&pendingProductVideo&&<small className="product-video-guidance">This video will upload when you add the product.</small>}</div>}
                </section>
                <section id="product-editor-details" className="product-editor-section" role="tabpanel" aria-labelledby="product-editor-tab-details" data-product-section="details" hidden={editorSection!=="details"}><h3>Details & prices</h3><p className="product-editor-intro">Add verifiable specifications and check the price and availability of each variation.</p>
                  <label>Fallback price <small>Used when no variation price is provided.</small><input name="price" type="number" min="0" step=".01" defaultValue={editing?.price ?? 20} onChange={e=>setEditorPreviewPrice(Number(e.target.value))}/></label>
              <div className="spec-editor"><b>Product details · suggestions for {specCategory||"this category"}</b><p>Select a relevant detail to add it. Fill in only what you know; include units for measurements. You can add any custom detail below.</p><div className="spec-suggestions">{suggestedSpecs(specCategory).map(label=><button type="button" key={label} onClick={()=>setSpecText(current=>current.split(/\r?\n/).some(row=>row.startsWith(label+":"))?current:[current.trim(),`${label}: `].filter(Boolean).join("\n"))}>{label}</button>)}</div><label>Specifications · one “Detail: Value” per line<textarea name="highlights" value={specText} onChange={event=>setSpecText(event.target.value)} placeholder={"Material: verified material\nDimensions: 20 × 10 cm\nWhat is included: one item"} maxLength={3000}/></label><small>Preview: {specText.split(/\r?\n/).filter(row=>row.includes(":")&&row.split(":").slice(1).join(":").trim()).length} completed details will appear publicly. Empty suggestions stay hidden.</small></div>
                </section><section id="product-editor-variations" className="product-editor-section" role="tabpanel" aria-labelledby="product-editor-tab-variations" data-product-section="variations" hidden={editorSection!=='variations'}><h3>Variation photos, prices & availability</h3><p>Link each option to a photo in this product’s gallery. Add matching photos in Photos & video first.</p><div className="variation-editor">
                <header>
                  <span>Variations and prices</span>
                  <button
                    type="button"
                    onClick={() =>
                      setVariations((v) => [
                        ...v,
                        { id: crypto.randomUUID(), name: "", price: 0 },
                      ])
                    }
                  >
                    <Plus />
                    Add variation
                  </button>
                </header>
                {variations.map((v, i) => (
                  <div className="studio-variation-row" key={v.id}><label className="studio-variation-photo">{v.imagePath&&productImages.includes(v.imagePath)?<img src={v.imagePath} alt={`${v.name||'Variation'} thumbnail`}/>:<span>Cover photo</span>}<select aria-label={`Photo for ${v.name||'variation'}`} value={v.imagePath&&productImages.includes(v.imagePath)?v.imagePath:''} onChange={e=>setVariations(items=>items.map((item,index)=>index===i?{...item,imagePath:e.target.value||undefined}:item))}><option value="">Use cover photo</option>{productImages.map((path,n)=><option key={path} value={path}>Photo {n+1}</option>)}</select></label>
                    <input
                      aria-label="Variation name" value={v.name}
                      onChange={(e) => {
                        setVariations((a) =>
                          a.map((x, n) =>
                            n === i ? { ...x, name: e.target.value } : x,
                          ),
                        );
                      }}
                      placeholder="e.g. Large / Black"
                    />
                    <input
                      type="number"
                      min="0"
                      step=".01"
                      aria-label={`Price for ${v.name||"variation"}`} value={v.price}
                      onChange={(e) => {
                        setVariations((a) =>
                          a.map((x, n) =>
                            n === i
                              ? { ...x, price: Number(e.target.value) }
                              : x,
                          ),
                        );
                        if(i===0)setEditorPreviewPrice(Number(e.target.value));
                      }}
                    />
                    <select aria-label={`Availability for ${v.name||"variation"}`} value={v.availability||"in_stock"} onChange={e=>setVariations(items=>items.map((item,index)=>index===i?{...item,availability:e.target.value as Variation["availability"]}:item))}><option value="in_stock">In stock</option><option value="low_stock">Low stock</option><option value="preorder">Preorder</option><option value="out_of_stock">Sold out</option></select>
                    <button
                      type="button"
                      aria-label={`Remove ${v.name||"variation"}`} onClick={() =>
                        setVariations((a) => a.filter((_, n) => n !== i))
                      }
                    >
                      <Trash2 />
                    </button>
                  </div>
                ))}
              </div>
                </section>
                <section id="product-editor-visibility" className="product-editor-section" role="tabpanel" aria-labelledby="product-editor-tab-visibility" data-product-section="visibility" hidden={editorSection!=="visibility"}><label className="studio-visibility-toggle"><input type="checkbox" name="storefrontVisible" defaultChecked={editing?.isActive!==false}/>Display on catalog storefront</label><h3>Channels & reviews</h3><p className="product-editor-intro">Choose how customers reach you and what feedback appears publicly.</p>
              {limits.shopeeLinks?<fieldset className="sales-channel-controls"><legend>Sales channel</legend><label>Customer action<select name="salesChannel" defaultValue={editing?.salesChannel||"catalog"}><option value="catalog">Ask about this product</option><option value="shopee">Buy on Shopee only</option><option value="both">Shopee purchase and inquiry</option></select></label><label>Shopee product or affiliate link<input name="externalPurchaseUrl" type="url" inputMode="url" defaultValue={editing?.externalPurchaseUrl} placeholder="https://shopee.ph/..."/></label><label>Button label<input name="externalButtonLabel" maxLength={80} defaultValue={editing?.externalButtonLabel||"Buy on Shopee"}/></label><small>Use only your own valid Shopee product or affiliate link. ShineKatalog records outbound clicks, not Shopee sales or commissions.</small>{affiliateStatus?.requires_acceptance&&project.accessRole!=="admin"&&<label className="affiliate-consent"><input type="checkbox" name="affiliateConsent"/>I confirm I have an approved affiliate account, my storefront is eligible media, these are my links, I have rights to the product content, and I will avoid artificial traffic and misleading promotion. I accept the <button type="button" onClick={()=>openLegal("marketplace-affiliate")}>Affiliate Addendum</button>.</label>}</fieldset>:<><input type="hidden" name="salesChannel" value={editing?.salesChannel||"catalog"}/><input type="hidden" name="externalPurchaseUrl" value={editing?.externalPurchaseUrl||""}/><input type="hidden" name="externalButtonLabel" value={editing?.externalButtonLabel||"Buy on Shopee"}/><button type="button" className="locked-sales-channel" onClick={()=>{setProductDialog(false);setUpgradeDialog(true)}}><Crown/><span><b>Sell through Shopee</b><small>Starter adds Shopee affiliate buttons and click analytics without removing your saved product information.</small></span><ArrowRight/></button></>}
              <fieldset className="review-controls"><legend>Ratings &amp; reviews</legend><label><input type="checkbox" name="reviewsEnabled" defaultChecked={editing?.reviewsEnabled !== false}/><span className="review-control-copy"><b>Allow customers to submit reviews</b><small>Let customers leave a star rating and an optional written comment.</small></span></label><label><input type="checkbox" name="ratingsVisible" defaultChecked={editing?.ratingsVisible !== false}/><span className="review-control-copy"><b>Show average star rating</b><small>Display the product’s average score and review count.</small></span></label><label><input type="checkbox" name="reviewsVisible" defaultChecked={editing?.reviewsVisible !== false}/><span className="review-control-copy"><b>Show approved written reviews</b><small>Display customer comments after they are approved.</small></span></label><label><input type="checkbox" name="reviewsRequireApproval" defaultChecked={editing?.reviewsRequireApproval !== false}/><span className="review-control-copy"><b>Require owner approval before publishing</b><small>Keep new reviews hidden until you approve them.</small></span></label></fieldset>
                </section>
              </div><aside className="product-editor-preview" aria-label="Customer card preview"><article><h3>Customer preview</h3><select aria-label="Preview variation" value={Math.min(variationPreview,Math.max(0,variations.length-1))} onChange={e=>setVariationPreview(Number(e.target.value))}>{variations.map((v,index)=><option key={v.id} value={index}>{v.name||`Variation ${index+1}`}</option>)}</select><div className="product-editor-preview-image">{productImages[0]?<img src={variations[variationPreview]?.imagePath&&productImages.includes(variations[variationPreview].imagePath!)?variations[variationPreview].imagePath:productImages[0]} alt="Product card preview"/>:<span>Add a cover photo</span>}</div><b>{editorPreviewName.trim()||"Product name"}</b><small>{project.currencySymbol||"₱"}{Number(variations[variationPreview]?.price??editorPreviewPrice).toFixed(2)} · {({in_stock:"In stock",low_stock:"Low stock",preorder:"Preorder",out_of_stock:"Out of stock"} as Record<string,string>)[variations[variationPreview]?.availability||editorPreviewAvailability]||"In stock"}</small></article><article><h3>Before you save</h3><p>Check your cover image, description, variation prices, and what the customer receives.</p></article></aside></div>
              <div className="product-editor-actions"><span>Changes appear publicly after you save.</span><button type="button" className="product-editor-cancel" onClick={closeProductEditor}>Cancel</button><button type="submit" className="product-editor-save"><CirclePlus />{editing?"Save changes":"Add product"}</button></div>
            </form>
          </section>
        </StudioDrawer>
      )}
      {heroDialog && project && (
        <StudioDrawer title={editingSlide?"Edit carousel slide":"Add carousel slide"} theme={studioTheme.theme} onClose={closeHeroEditor}>
          <form className="hero-drawer-editor" onSubmit={saveHero}>
            <p>Choose an image and write your message. Save to update your storefront carousel.</p>
            <fieldset disabled={heroSaving||heroUploading}>
              <section className="hero-drawer-section"><h3>Carousel image</h3>
                <label className="hero-drawer-upload">{heroImage?<img src={heroImage} alt="Selected carousel image"/>:<span><ImageUp/>Upload a banner image</span>}<input aria-label="Carousel image" type="file" accept="image/jpeg,image/png,image/webp" onChange={async e=>{const file=e.target.files?.[0];if(!file)return;setHeroUploading(true);try{await readImage(file);const uploaded=await catalogCraftApi.uploadMedia(authToken,Number(project.id),file,"hero");setHeroImage(uploaded.url)}catch(err){toast.error((err as Error).message)}finally{setHeroUploading(false);e.target.value=""}}}/><b>{heroUploading?"Uploading…":heroImage?"Replace image":"Choose image"}</b></label>
                <small>JPG, PNG or WebP · maximum 6 MB. Recommended 1600 × 800 px. Keep important details near the center for mobile cropping.</small>
              </section>
              <section className="hero-drawer-section"><h3>Slide content</h3>
                <label>Eyebrow <small>Short text above the headline · optional</small><input name="eyebrow" maxLength={100} value={heroDraft.eyebrow} onChange={e=>setHeroDraft({...heroDraft,eyebrow:e.target.value})}/></label>
                <label>Headline<input name="title" required maxLength={180} value={heroDraft.title} onChange={e=>setHeroDraft({...heroDraft,title:e.target.value})} placeholder="Bring your ideas to life"/></label>
                <label>Description <small>Supporting text · optional</small><textarea name="copy" maxLength={1000} value={heroDraft.copy} onChange={e=>setHeroDraft({...heroDraft,copy:e.target.value})} placeholder="Tell customers what makes this collection special."/></label>
              </section>
              <section className="hero-drawer-section"><h3>Call to action</h3><label>Button label<input name="button" required maxLength={60} value={heroDraft.button} onChange={e=>setHeroDraft({...heroDraft,button:e.target.value})}/></label><label>Button destination<input readOnly value="Products section (#catalog)"/></label><small>This button takes customers to your product catalog.</small></section>
              <section className="hero-drawer-section"><div className="hero-preview-tools"><h3>Slide preview</h3><div><button type="button" aria-pressed={heroPreviewDevice==="desktop"} onClick={()=>setHeroPreviewDevice("desktop")}>Desktop</button><button type="button" aria-pressed={heroPreviewDevice==="mobile"} onClick={()=>setHeroPreviewDevice("mobile")}>Mobile</button></div></div><small>Content and crop preview. The selected storefront template controls the final layout.</small><div className={`hero-drawer-preview ${heroPreviewDevice}`} style={{background:theme.sectionColor,color:contrastRatio(theme.sectionColor,"#202336")>=4.5?"#202336":"#ffffff"}}>{heroImage&&<img src={heroImage} alt="Carousel crop preview"/>}<div><small style={{color:theme.accentColor}}>{heroDraft.eyebrow}</small><strong>{heroDraft.title||"Your headline"}</strong><p>{heroDraft.copy||"Your supporting text appears here."}</p><span style={{background:theme.buttonColor,color:theme.buttonTextColor}}>{heroDraft.button||"Shop Collection"}</span></div></div></section>
            </fieldset>
            <footer className="hero-drawer-actions"><small role="status">{heroUploading?"Uploading image…":heroSaving?"Saving slide…":"Changes appear on your storefront after saving."}</small><button type="button" disabled={heroSaving||heroUploading} onClick={closeHeroEditor}>Cancel</button><button type="submit" className="hero-drawer-save" disabled={heroSaving||heroUploading}><CirclePlus/>{heroSaving?"Saving…":"Save slide"}</button></footer>
          </form>
        </StudioDrawer>
      )}
      {screen === "dashboard" && project && appearanceOpen && (
        <StudioDrawer title="Store appearance" theme={studioTheme.theme} onClose={()=>{closeAppearance()}}>
          <section className="appearance-studio appearance-drawer-editor" aria-label="Store appearance studio">
          <p className="appearance-drawer-intro">Choose your template and branding. Save to apply changes to your storefront.</p>
          <div className="appearance-drawer-tabs" role="tablist" aria-label="Appearance sections">{[["template","Template"],["branding","Colors & branding"],["backcover","Back cover"],["banners","Banners"]].map(([key,label])=><button key={key} role="tab" id={`appearance-tab-${key}`} aria-controls={`appearance-panel-${key}`} aria-selected={appearanceTab===key} onClick={()=>setAppearanceTab(key)}>{label}</button>)}</div>
          <fieldset disabled={appearanceSaving||appearanceUploading} className="appearance-drawer-fields">
            <div className="appearance-preview-tools"><b>Live storefront preview</b><div><button type="button" className={appearanceDevice === "desktop" ? "selected" : ""} aria-pressed={appearanceDevice === "desktop"} onClick={()=>setAppearanceDevice("desktop")}>Desktop</button><button type="button" className={appearanceDevice === "mobile" ? "selected" : ""} aria-pressed={appearanceDevice === "mobile"} onClick={()=>setAppearanceDevice("mobile")}>Mobile</button></div></div>
            <div className={`appearance-live-preview ${appearanceDevice} template-${theme.templateKey}`} style={{background:theme.backgroundColor,"--live-accent":theme.accentColor,"--live-nav":theme.navColor,"--live-nav-text":theme.navTextColor,"--live-section":theme.sectionColor,"--live-button":theme.buttonColor,"--live-button-text":theme.buttonTextColor} as CSSProperties} aria-label={`${STORE_TEMPLATES.find(item=>item.key===theme.templateKey)?.name} preview`}>
              {theme.visibleSections?.announcement !== false && <div className="live-announcement" style={{background:theme.accentColor}}>{templateCopy.promo} · {project.name}</div>}
              <div className="live-nav" style={{background:theme.navColor,color:theme.navTextColor}}><span className="live-brand">{theme.logoImage?<img src={theme.logoImage} alt=""/>:<i>{project.initials}</i>}{project.name}</span><span>Home　 Products　 Contact</span></div>
              {theme.visibleSections?.hero !== false && <div className="live-hero" style={{background:theme.sectionColor}}><div><small style={{color:theme.accentColor}}>{templateCopy.eyebrow}</small><b>{heroes[0]?.title || templateCopy.title}</b><p>{heroes[0]?.copy || templateCopy.about}</p><button type="button" style={{background:theme.buttonColor,color:theme.buttonTextColor}}>Browse catalog</button></div>{heroes[0]?.image&&<img src={heroes[0].image} alt=""/>}</div>}
              {theme.visibleSections?.categoryShortcuts !== false && <div className="live-categories">{(project.categories||[]).slice(0,4).map((category,index)=><span key={category} className={index===0?"active":""}>{category}</span>)}</div>}
              <div className="live-products"><div className="live-products-heading"><b>{templateCopy.title}</b><small>{project.products.length} products</small></div><div className="live-product-grid">{project.products.slice(0,3).map(product=><article key={product.id}><img src={product.image} alt=""/><b>{product.name}</b><small>{project.currencySymbol||"₱"}{catalogProductSummary(product).price.toFixed(2)}</small></article>)}{project.products.length===0&&<p>Add products to see them in this preview.</p>}</div></div>
              {theme.visibleSections?.storeStory!==false&&<div className="live-story">About {project.name}<small>{project.aboutUs||templateCopy.about}</small></div>}
              <div className="live-preview-footer">Contact · Ordering · Store policies</div>
            </div>
            <div role="tabpanel" id="appearance-panel-template" aria-labelledby="appearance-tab-template" hidden={appearanceTab!=="template"}><p className="appearance-help">Choose a template to preview it with your store’s branding and products. Your existing catalog stays in place until you save.</p>
              <div className="appearance-section"><h3>What do you sell?</h3><div className="recommend-row"><select aria-label="Choose your store type" value={appearanceBusinessType} onChange={e=>setAppearanceBusinessType(e.target.value)}><option value="general">General products</option><option value="fashion">Fashion &amp; accessories</option><option value="handmade">Jewelry &amp; handmade goods</option><option value="food">Food, baked goods &amp; drinks</option><option value="electronics">Electronics &amp; gadgets</option><option value="beauty">Beauty &amp; skincare</option><option value="many">A large product catalog</option><option value="home">Home &amp; living</option></select><button type="button" onClick={()=>updateTheme({templateKey:TEMPLATE_RECOMMENDATIONS[appearanceBusinessType]})}>Use recommendation: {STORE_TEMPLATES.find(item=>item.key===TEMPLATE_RECOMMENDATIONS[appearanceBusinessType])?.name}</button></div></div>
              <div className="appearance-section"><h3>Choose a storefront template</h3><div className="template-picker">{STORE_TEMPLATES.map(item=><button type="button" key={item.key} className={theme.templateKey===item.key?"selected":""} aria-pressed={theme.templateKey===item.key} onClick={()=>updateTheme({templateKey:item.key})}><span className={`template-mini template-mini-${item.key}`}><i/><i/><i/></span><b>{item.name}{item.key===TEMPLATE_RECOMMENDATIONS[appearanceBusinessType]&&<em>Recommended</em>}{item.key==="minimal"&&<em>Default</em>}</b><small>{item.description}</small></button>)}</div></div>
              <div className="appearance-section"><h3>Template sections</h3><p className="appearance-help">{STORE_TEMPLATES.find(item=>item.key===theme.templateKey)?.name} arranges sections for this type of store. Product catalog and contact/order details always remain available.</p><ol className="template-section-order">{TEMPLATE_SECTION_ORDER[theme.templateKey].map((label,index)=><li key={label}><span>{String(index+1).padStart(2,"0")}</span>{label}{["Announcement","Promotion strip","Collection note","Hours / order notice","Service strip","Launch note","Welcome hero","Campaign hero","Menu feature","Featured device","Shop by concern","Maker story","Recently added"].includes(label)&&<small>Optional</small>}</li>)}</ol>
                <div className="appearance-section-switches"><label><input type="checkbox" checked={theme.visibleSections?.announcement!==false} onChange={e=>updateTheme({visibleSections:{...currentVisibleSections,announcement:e.target.checked}})}/><span><b>Announcement bar</b><small>Show a promotion or store update above navigation.</small></span></label><label><input type="checkbox" checked={theme.visibleSections?.hero!==false} onChange={e=>updateTheme({visibleSections:{...currentVisibleSections,hero:e.target.checked}})}/><span><b>Hero banner</b><small>Show the main campaign image and message.</small></span></label><label><input type="checkbox" checked={theme.visibleSections?.categoryShortcuts!==false} onChange={e=>updateTheme({visibleSections:{...currentVisibleSections,categoryShortcuts:e.target.checked}})}/><span><b>Category shortcuts</b><small>Show quick links to product categories.</small></span></label><label><input type="checkbox" checked={theme.visibleSections?.storeStory!==false} onChange={e=>updateTheme({visibleSections:{...currentVisibleSections,storeStory:e.target.checked}})}/><span><b>Store story</b><small>Show your About, Mission, and Vision content if enabled.</small></span></label></div>
              </div>
            </div><div role="tabpanel" id="appearance-panel-branding" aria-labelledby="appearance-tab-branding" hidden={appearanceTab!=="branding"}><div className="appearance-section"><h3>Start with a palette</h3><div className="theme-presets">{THEME_PRESETS.map(item=><button key={item.name} className={theme.preset === item.theme.preset ? "selected" : ""} onClick={()=>updateTheme({...item.theme,templateKey:theme.templateKey,logoImage:theme.logoImage})}><span>{[item.theme.navColor,item.theme.accentColor,item.theme.buttonColor].map((color,index)=><i key={index} style={{background:color}} />)}</span>{item.name}</button>)}</div></div>
            <div className="appearance-section"><h3>Fine-tune colors</h3><div className="appearance-colors">{[
              ["Navigation","navColor"],["Navigation text","navTextColor"],["Accent","accentColor"],["Page background","backgroundColor"],["Section cards","sectionColor"],["Buttons","buttonColor"],["Button text","buttonTextColor"],["Button hover","buttonHoverColor"],
            ].map(([label,key])=><div className="appearance-color-field" key={key}><span>{label}</span><div><input type="color" aria-label={`${label} color picker`} value={/^#[0-9a-fA-F]{6}$/.test(theme[key as keyof Theme] as string)?theme[key as keyof Theme] as string:"#000000"} onChange={(e)=>updateTheme({[key]:e.target.value,preset:"custom"})}/><input className="hex-value" aria-label={`${label} hex color`} value={theme[key as keyof Theme] as string} maxLength={7} onChange={(e)=>updateTheme({[key]:e.target.value,preset:"custom"})}/></div></div>)}</div>
              {contrastRatio(theme.navColor,theme.navTextColor)<4.5&&<p className="contrast-warning">Navigation text may be hard to read. Choose colors with stronger contrast.</p>}
              {contrastRatio(theme.buttonColor,theme.buttonTextColor)<4.5&&<p className="contrast-warning">Button text may be hard to read. Choose colors with stronger contrast.</p>}
            </div>
            <div className="appearance-section"><label className="logo-picker"><span>Store logo</span><div>{theme.logoImage?<img src={theme.logoImage} alt="Current logo"/>:<i>{project.initials}</i>}<p><b>{theme.logoImage?"Replace logo":"Upload your logo"}</b><small>JPG, PNG, or WebP · maximum 6 MB · optimized to AVIF or WebP</small></p><input type="file" accept="image/jpeg,image/png,image/webp" onChange={(e)=>uploadLogo(e.target.files?.[0])}/></div></label>{theme.logoImage&&<button className="remove-logo" onClick={removeLogo}><Trash2/>Use generated initials</button>}</div>

</div><div role="tabpanel" id="appearance-panel-backcover" aria-labelledby="appearance-tab-backcover" hidden={appearanceTab!=="backcover"}>
            <div className="appearance-section"><h3>Back cover colors</h3><p className="appearance-help">Customize the Contact, Ordering & Location section independently from the product catalog.</p><div className="back-cover-swatch-preview" style={{background:theme.backCoverBackground,color:theme.backCoverText}}><small style={{color:theme.backCoverAccent}}>CONTACT & LOCATION</small><b>Your customers can find you here.</b><span style={{color:theme.backCoverMuted}}>Contact details, business hours, ordering help, and map.</span><button style={{background:theme.backCoverButton,color:theme.backCoverButtonText}}>Get directions</button></div><button className="edit-location-shortcut" onClick={()=>{if(closeAppearance())setContactDialog(true)}}><MapPin/><span><b>{publicLocationVisible ? "Edit store location" : "Add your store location"}</b><small>{publicLocationVisible ? "Update the pin, address, visibility, or business hours." : "Place a pin so customers can find your store."}</small></span><ArrowRight/></button><div className="appearance-colors">{[["Background","backCoverBackground"],["Main text","backCoverText"],["Secondary text","backCoverMuted"],["Accent","backCoverAccent"],["Button","backCoverButton"],["Button text","backCoverButtonText"]].map(([label,key])=><div className="appearance-color-field" key={key}><span>{label}</span><div><input type="color" aria-label={`${label} color picker`} value={/^#[0-9a-fA-F]{6}$/.test(theme[key as keyof Theme] as string)?theme[key as keyof Theme] as string:"#000000"} onChange={(e)=>updateTheme({[key]:e.target.value,preset:"custom"})}/><input className="hex-value" aria-label={`${label} hex color`} value={theme[key as keyof Theme] as string} maxLength={7} onChange={(e)=>updateTheme({[key]:e.target.value,preset:"custom"})}/></div></div>)}</div>{contrastRatio(theme.backCoverBackground,theme.backCoverText)<4.5&&<p className="contrast-warning">Back-cover text may be hard to read. Choose colors with stronger contrast.</p>}{contrastRatio(theme.backCoverButton,theme.backCoverButtonText)<4.5&&<p className="contrast-warning">Back-cover button text may be hard to read.</p>}</div>
          </div><div role="tabpanel" id="appearance-panel-banners" aria-labelledby="appearance-tab-banners" hidden={appearanceTab!=="banners"}><div className="appearance-section"><h3>Storefront banners</h3><p className="appearance-help">Add, edit and reorder carousel images in your Appearance workspace.</p><button type="button" onClick={()=>{if(closeAppearance()){setOwnerArea("storefront");requestAnimationFrame(()=>document.querySelector(".hero-manager")?.scrollIntoView({behavior:"smooth"}));}}}><Images/>Manage banners</button></div></div>
          </fieldset>
          <footer className="appearance-drawer-actions"><small>{appearanceUploading?"Uploading logo…":appearanceSaving?"Saving appearance…":"Your storefront updates only after you save."}</small><button disabled={appearanceSaving||appearanceUploading} className="reset-appearance" onClick={()=>updateTheme({...DEFAULT_THEME,templateKey:theme.templateKey,logoImage:theme.logoImage})}><RotateCcw/>Reset colors</button><button disabled={appearanceSaving||appearanceUploading} onClick={()=>closeAppearance()}>Cancel</button><button className="save-appearance" onClick={saveAppearance} disabled={appearanceSaving||appearanceUploading||Boolean(appearanceSnapshot&&JSON.stringify(appearanceSnapshot)===JSON.stringify(theme))}><CirclePlus/>{appearanceSaving?"Saving…":"Save appearance"}</button></footer>
          </section>
        </StudioDrawer>
      )}
      {assistantDialog && project && assistantData && (
        <StudioDrawer title="Store Assistant settings" theme={studioTheme.theme} onClose={()=>setAssistantDialog(false)}><section className="dialog assistant-manager"><p>STARTER STORE ASSISTANT</p><h2>Helpful answers, even when you’re away.</h2><span className="dialog-note">Replies use only your product catalog, ordering details, and approved FAQs. Unknown questions are handed to your contact options instead of inventing an answer.</span>
          <div className="assistant-metrics"><article><b>{assistantData.analytics?.conversations || 0}</b><span>Conversations</span></article><article><b>{assistantData.analytics?.customer_messages || 0}</b><span>Questions</span></article><article><b>{assistantData.analytics?.handoffs || 0}</b><span>Contact handoffs</span></article></div>
          <form onSubmit={async(e)=>{e.preventDefault();const d=new FormData(e.currentTarget);try{await catalogCraftApi.updateAssistant(authToken,Number(project.id),{enabled:d.get("enabled")==="on",greeting:String(d.get("greeting")||""),fallback_message:String(d.get("fallback")||""),payment_instructions:String(d.get("payment")||""),delivery_instructions:String(d.get("delivery")||""),messenger_url:String(d.get("messenger")||"")||null,whatsapp_number:String(d.get("whatsapp")||"")||null,product_details_reply:String(d.get("productDetailsReply")||""),price_reply:String(d.get("priceReply")||""),ordering_reply:String(d.get("orderingReply")||""),payment_reply:String(d.get("paymentReply")||""),delivery_reply:String(d.get("deliveryReply")||""),contact_reply:String(d.get("contactReply")||"")});setAssistantData(await catalogCraftApi.ownerAssistant(authToken,Number(project.id)));toast.success("Store assistant replies saved.")}catch(error){toast.error((error as Error).message)}}}>
            <label className="assistant-toggle"><input type="checkbox" name="enabled" defaultChecked={assistantData.settings?.enabled!==false}/><span><b>Show assistant on the public store</b><small>Turn it off anytime without losing FAQs or history.</small></span></label>
            <label>Welcome message<input name="greeting" maxLength={240} defaultValue={assistantData.settings?.greeting}/></label>
            <label>Fallback and contact handoff<textarea name="fallback" maxLength={500} defaultValue={assistantData.settings?.fallback_message}/></label>
            <div className="form-row"><label>Payment instructions<textarea name="payment" defaultValue={assistantData.settings?.payment_instructions}/></label><label>Delivery instructions<textarea name="delivery" defaultValue={assistantData.settings?.delivery_instructions}/></label></div>
            <div className="form-row"><label>Messenger URL<input name="messenger" type="url" defaultValue={assistantData.settings?.messenger_url}/></label><label>WhatsApp number<input name="whatsapp" defaultValue={assistantData.settings?.whatsapp_number}/></label></div>
            <section className="reply-template-editor"><div><h3>Quick reply templates</h3><small>These are preloaded for every Starter store. Owners may edit the wording while placeholders continue to use their live store data.</small></div><label>Product details reply<textarea name="productDetailsReply" defaultValue={assistantData.settings?.product_details_reply}/><small>Available: {`{product_name}, {product_description}, {category_name}, {variation_names}, {lowest_price}`}</small></label><label>Price & variations reply<textarea name="priceReply" defaultValue={assistantData.settings?.price_reply}/><small>Available: {`{product_name}, {variation_list}, {lowest_price}`}</small></label><label>How to order reply<textarea name="orderingReply" defaultValue={assistantData.settings?.ordering_reply}/><small>Available: {`{ordering_instructions}, {store_name}`}</small></label><label>Payment reply<textarea name="paymentReply" defaultValue={assistantData.settings?.payment_reply}/><small>Available: {`{payment_instructions}, {store_name}`}</small></label><label>Delivery reply<textarea name="deliveryReply" defaultValue={assistantData.settings?.delivery_reply}/><small>Available: {`{delivery_instructions}, {store_name}`}</small></label><label>Contact the store reply<textarea name="contactReply" defaultValue={assistantData.settings?.contact_reply}/><small>Available: {`{store_name}, {contact_list}`}</small></label></section>
            <button><CirclePlus/>Save assistant settings</button>
          </form>
          <section className="faq-manager"><header><div><h3>Custom FAQs</h3><small>Add approved answers for questions unique to this store.</small></div></header><div className="feature-list">{assistantData.faqs?.map((faq:any)=><span key={faq.id}><span><b>{faq.question}</b><small>{faq.answer}</small></span><button onClick={async()=>{try{await catalogCraftApi.deleteFaq(authToken,Number(project.id),Number(faq.id));setAssistantData(await catalogCraftApi.ownerAssistant(authToken,Number(project.id)));toast.success("FAQ removed.")}catch(error){toast.error((error as Error).message)}}}><Trash2/></button></span>)}</div>
            <form onSubmit={async(e)=>{e.preventDefault();const form=e.currentTarget;const d=new FormData(form);try{await catalogCraftApi.createFaq(authToken,Number(project.id),{question:String(d.get("question")),answer:String(d.get("answer")),keywords:String(d.get("keywords")||"")});form.reset();setAssistantData(await catalogCraftApi.ownerAssistant(authToken,Number(project.id)));toast.success("FAQ added.")}catch(error){toast.error((error as Error).message)}}}><label>Question<input required name="question" maxLength={300} placeholder="Do you accept bulk orders?"/></label><label>Approved answer<textarea required name="answer" maxLength={3000}/></label><label>Matching keywords<input name="keywords" placeholder="bulk, wholesale, quantity"/></label><button><Plus/>Add FAQ</button></form>
          </section><section className="conversation-history"><h3>Recent conversations</h3><small>Anonymous browser IDs are never shown. History is kept for the configured reporting period.</small><div>{assistantData.conversations?.length?assistantData.conversations.map((conversation:any)=><article key={conversation.id}><span><b>{conversation.product?.name||"General store question"}</b><small>{conversation.last_intent?.replaceAll("_"," ")||"question"} · {conversation.status}</small></span><em>{conversation.messages?.[0]?.message||"Conversation started"}</em></article>):<p>No customer conversations yet.</p>}</div></section>
        </section></StudioDrawer>
      )}
      {inquiryOpen && selectedProduct && project && (
        <div className="backdrop">
          <section
            className="dialog inquiry-dialog"
            role="dialog"
            aria-modal="true"
          >
            <button className="close" onClick={() => setInquiryOpen(false)}>
              <X />
            </button>
            <p>PRODUCT INQUIRY</p>
            <h2>Ask {project.name}</h2>
            <div className="inquiry-summary">
              <img src={currentDetailImages[galleryIndex]} alt="" />
              <div>
                <b>{selectedProduct.name}</b>
                <span>{currentVariations[selectedVariation]?.name}</span>
                <strong>
                  {project.currencySymbol || "₱"}{currentVariations[selectedVariation]?.price.toFixed(2)}
                </strong>
              </div>
            </div>
            {inquirySent ? (
              <div className="inquiry-success">
                <Mail />
                <h3>Inquiry sent</h3>
                <p>{project.name} received your product details and message. Watch your inbox for their reply.</p>
                <button onClick={() => setInquiryOpen(false)}>Continue shopping</button>
              </div>
            ) : project.contactEmail ? (
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  if (project.status !== "published") { toast.info("This is a preview. Customers can send inquiries once your store is published."); return; }
                  const d = new FormData(e.currentTarget);
                  setInquirySending(true);
                  try {
                    await catalogCraftApi.sendInquiry(project.slug, {
                      product_id: Number(selectedProduct.id),
                      variation_id: Number.isFinite(Number(currentVariations[selectedVariation]?.id)) ? Number(currentVariations[selectedVariation]?.id) : undefined,
                      customer_name: String(d.get("customerName") || "").trim(),
                      customer_email: String(d.get("customerEmail") || "").trim(),
                      message: String(d.get("message") || "").trim(),
                      privacy_acknowledged: d.get("privacyAcknowledged") === "on",
                    });
                    setInquirySent(true);
                    toast.success("Your inquiry was sent to the store owner.");
                  } catch (error) { toast.error((error as Error).message || "Your inquiry could not be sent."); }
                  finally { setInquirySending(false); }
                }}
              >
                <label>
                  Your name
                  <input
                    required
                    name="customerName"
                    placeholder="Enter your name"
                  />
                </label>
                <label>
                  Your email
                  <input
                    required
                    type="email"
                    name="customerEmail"
                    placeholder="you@example.com"
                  />
                </label>
                <label>
                  Message
                  <textarea
                    required
                    name="message"
                    defaultValue={`Hi, I would like to ask about ${selectedProduct.name} — ${currentVariations[selectedVariation]?.name}.`}
                  />
                </label>
                <label className="legal-consent"><input required type="checkbox" name="privacyAcknowledged"/>I understand my inquiry details will be shared with this store owner so they can respond.</label>
                <button disabled={inquirySending}>
                  <Mail />
                  {inquirySending ? "Sending inquiry…" : "Send inquiry"}
                </button>
                <small>
                  Your message is securely delivered to the store owner. Their reply will go to your email.
                </small>
              </form>
            ) : (
              <div className="inquiry-unavailable">
                <Mail />
                <h3>Contact is being set up</h3>
                <p>
                  The store owner has not added an inquiry email yet. Please
                  check again later.
                </p>
              </div>
            )}
          </section>
        </div>
      )}
      {contactDialog && project && <StudioDrawer title="Contact & location" theme={studioTheme.theme} onClose={()=>setContactDialog(false)}><section className="dialog contact-editor"><p>STOREFRONT</p><h2>Contact & location</h2><span className="dialog-note">Help customers contact you, understand how to order, and find your customer-facing location.</span><form onSubmit={async e=>{e.preventDefault();const d=new FormData(e.currentTarget);const values={phone:String(d.get("phone")||"").trim(),address:String(d.get("address")||"").trim(),businessHours:String(d.get("businessHours")||"").trim(),locationLabel:String(d.get("locationLabel")||"").trim(),locationVisibility:String(d.get("locationVisibility")||"hidden") as Project["locationVisibility"],latitude:String(d.get("latitude")||"").trim(),longitude:String(d.get("longitude")||"").trim(),mapEnabled:d.get("mapEnabled")==="on",contactEmail:String(d.get("email")||"").trim(),facebookUrl:String(d.get("facebook")||"").trim(),instagramUrl:String(d.get("instagram")||"").trim(),tiktokUrl:String(d.get("tiktok")||"").trim(),orderingInstructions:String(d.get("ordering")||"").trim()};if(values.locationVisibility!=="hidden"&&!values.address&&!values.latitude&&!values.longitude){toast.error("Add an address, service area, or map coordinates before showing the location.");return}if(values.locationVisibility==="exact"&&Boolean(values.latitude)!==Boolean(values.longitude)){toast.error("Enter both latitude and longitude for an exact map pin.");return}try{await saveContactSettings(values);setContactDialog(false);toast.success(values.locationVisibility==="hidden"?"Contact details saved. The store location remains private.":"Contact details and storefront map saved.")}catch(error){toast.error((error as Error).message||"Contact details could not be saved.")}}}><div className="form-row"><label>Phone number<input name="phone" type="tel" defaultValue={project.phone} placeholder="+63 917 123 4567"/></label><label>Inquiry email<input name="email" type="email" defaultValue={project.contactEmail} placeholder="owner@example.com"/></label></div><label>Ordering instructions<textarea name="ordering" required defaultValue={project.orderingInstructions||"Choose a product and variation, then click Ask about this product to send your order request."}/></label><label>Business hours<input name="businessHours" maxLength={500} defaultValue={project.businessHours} placeholder="Mon–Sat · 9:00 AM–6:00 PM"/></label><section className="location-editor"><div className="location-editor-heading"><span><MapPin/></span><div><h3>Store location</h3><small>Only publish a place customers are allowed to visit. Home-based stores should use an approximate area or keep the location hidden.</small></div></div><label>Who can see your location?<select name="locationVisibility" value={locationDraft.visibility} onChange={e=>setLocationDraft(current=>({...current,visibility:e.target.value as LocationVisibility,mapEnabled:e.target.value==="hidden"?false:current.mapEnabled}))}><option value="hidden">Online store only — keep location private</option><option value="approximate">Show an approximate service area</option><option value="exact">Show my exact customer-facing location</option></select></label>{locationDraft.visibility!=="hidden"&&<><label>Public location name<input name="locationLabel" maxLength={160} value={locationDraft.label} onChange={e=>setLocationDraft(current=>({...current,label:e.target.value}))} placeholder="Main store · Makati"/></label><label>{locationDraft.visibility==="exact"?"Customer-facing address":"City or service area"}<textarea name="address" value={locationDraft.address} onChange={e=>setLocationDraft(current=>({...current,address:e.target.value}))} placeholder={locationDraft.visibility==="exact"?"Building, street, barangay, city":"Example: Makati City and nearby areas"}/></label><div className="pin-tools"><button type="button" onClick={useCurrentStoreLocation} disabled={locatingStore}><MapPin/>{locatingStore?"Finding your location…":"Use my current location"}</button><small>For an exact pin, stand at the customer entrance and allow browser location access.</small></div><details className="coordinate-fields"><summary>Adjust map coordinates</summary><div className="form-row"><label>Latitude<input name="latitude" type="number" step="0.0000001" min="-90" max="90" value={locationDraft.latitude} onChange={e=>setLocationDraft(current=>({...current,latitude:e.target.value}))} placeholder="14.5547"/></label><label>Longitude<input name="longitude" type="number" step="0.0000001" min="-180" max="180" value={locationDraft.longitude} onChange={e=>setLocationDraft(current=>({...current,longitude:e.target.value}))} placeholder="121.0244"/></label></div></details><label className="check-row"><input type="checkbox" name="mapEnabled" checked={locationDraft.mapEnabled} onChange={e=>setLocationDraft(current=>({...current,mapEnabled:e.target.checked}))}/>Show the map and Get Directions button</label><div className={`location-map-preview ${locationDraftMapUrl?"ready":"empty"}`}>{locationDraftMapUrl?<><iframe title="Store location preview" src={locationDraftMapUrl} loading="lazy" referrerPolicy="no-referrer-when-downgrade"/><div><MapPin/><span><b>{locationDraft.label||"Store location preview"}</b><small>{locationDraft.visibility==="approximate"?"Customers will see an approximate area.":"Confirm the pin points to your customer entrance."}</small></span></div></>:<><MapPin/><b>Your map preview will appear here</b><span>Enter an address or use your current location.</span></>}</div>{locationDraft.visibility==="exact"&&<p className="location-privacy-warning"><b>Privacy check:</b> Do not publish a private home address unless customers are allowed to visit it.</p>}</>}</section><div className="social-fields"><label>Facebook URL<input name="facebook" type="url" defaultValue={project.facebookUrl}/></label><label>Instagram URL<input name="instagram" type="url" defaultValue={project.instagramUrl}/></label><label>TikTok URL<input name="tiktok" type="url" defaultValue={project.tiktokUrl}/></label></div><button disabled={!locationReady}><CirclePlus/>Save contact & location</button></form></section></StudioDrawer>}
      {settingsDialog && project && (
        <StudioDrawer title="Store preferences" theme={studioTheme.theme} onClose={closeStorePreferences} wide>
          <StorePreferencesEditor project={project} token={authToken} onClose={closeStorePreferences} onDirtyChange={setSettingsDirty} onSaved={next=>{update(next);setSettingsDirty(false);setSettingsDialog(false)}}/>
        </StudioDrawer>
      )}
      {seoDialog && project && <StudioDrawer title="SEO controls" theme={studioTheme.theme} onClose={()=>{if(!seoDirty||confirm("Discard unsaved SEO changes?")){setSeoDialog(false);setSeoDirty(false)}}}>
        <div className="studio-drawer-intro"><p>SEARCH APPEARANCE</p><span>Control your catalog title, search summary, sharing image and indexing.</span></div>
        <form className="studio-tool-form" onChange={()=>setSeoDirty(true)} onSubmit={async(e)=>{e.preventDefault();const d=new FormData(e.currentTarget);const values={seo_title:String(d.get("seoTitle")||""),seo_description:String(d.get("seoDescription")||""),seo_keywords:String(d.get("seoKeywords")||""),social_image_url:String(d.get("socialImageUrl")||""),robots_index:d.get("robotsIndex")==="on"};try{await catalogCraftApi.updateSettings(authToken,Number(project.id),values);update({...project,seoTitle:values.seo_title,seoDescription:values.seo_description,seoKeywords:values.seo_keywords,socialImageUrl:values.social_image_url,robotsIndex:values.robots_index});setSeoDirty(false);setSeoDialog(false);toast.success("SEO settings saved.")}catch(error){toast.error((error as Error).message)}}}>
          <label>Page title <small>Up to 70 characters</small><input name="seoTitle" maxLength={70} defaultValue={project.seoTitle} placeholder={`${project.name} — Product Catalog`} /></label>
          <label>Search description <small>Up to 180 characters</small><textarea name="seoDescription" maxLength={180} defaultValue={project.seoDescription} placeholder="Describe what customers can discover in your catalog." /></label>
          <label>Keywords<input name="seoKeywords" defaultValue={project.seoKeywords} placeholder="gifts, ceramics, stationery" /></label>
          <label>Social sharing image URL<input name="socialImageUrl" type="url" defaultValue={project.socialImageUrl} placeholder="https://..." /></label>
          <label className="check-row"><input name="robotsIndex" type="checkbox" defaultChecked={project.robotsIndex !== false} /> Allow search engines to index this store</label>
          <div className="studio-tool-form-actions"><button type="button" onClick={()=>{if(!seoDirty||confirm("Discard unsaved SEO changes?")){setSeoDirty(false);setSeoDialog(false)}}}>Cancel</button><button type="submit"><CirclePlus/>Save SEO</button></div>
        </form>
      </StudioDrawer>}
      {adminDialog && project && <StudioDrawer title="Team Account" theme={studioTheme.theme} onClose={()=>setAdminDialog(false)}>
        <div className="studio-drawer-intro"><p>TEAM ACCESS</p><span>Invite someone by email. They can sign in or create an account, then accept the invitation. The owner keeps control of billing, team access, and legal policies.</span></div>
        <div className="team-capacity-card"><b>{1+admins.length+teamInvitations.length} of {project.entitlements?.admins||1} dashboard seats used</b><small>Pending invitations reserve a seat. Invitations expire after seven days.</small></div>
        <section className="team-drawer-section"><h3>Invite a teammate</h3><form className="studio-tool-form" onSubmit={async(e)=>{e.preventDefault();const form=e.currentTarget;const data=new FormData(form);try{await catalogCraftApi.addAdmin(authToken,Number(project.id),{email:String(data.get("email")),role:inviteRole,permissions:invitePermissions});await loadTeamData();form.reset();toast.success("Invitation sent. It will appear below until accepted.")}catch(error){try{await loadTeamData()}catch{}toast.error((error as Error).message)}}}>
          <label>Email address<input required name="email" type="email" placeholder="teammate@example.com" /></label>
          <label>Role preset<select value={inviteRole} onChange={e=>{const role=e.target.value;setInviteRole(role);setInvitePermissions(teamRoles[role]?.permissions||[])}}>{Object.entries(teamRoles).map(([key,role])=><option key={key} value={key}>{role.label}</option>)}</select></label>
          <p className="team-role-description">{teamRoles[inviteRole]?.description}</p>
          <details className="team-permission-details"><summary>Review and customize permissions</summary>{renderPermissionControls(invitePermissions,value=>{setInviteRole("custom");setInvitePermissions(value)})}</details>
          <div className="studio-tool-form-actions"><button type="submit"><Users/>Send invitation</button></div>
        </form></section>
        <section className="team-drawer-section"><h3>Pending invitations <span>{teamInvitations.length}</span></h3>
          {teamInvitations.length?<div className="team-member-list">{teamInvitations.map(invite=><article key={invite.id}><div><b>{invite.email}</b><small>{teamRoles[invite.role]?.label||invite.role} · Expires {new Date(invite.expires_at).toLocaleDateString()}</small></div><div className="team-row-actions"><button type="button" onClick={async()=>{try{await catalogCraftApi.resendTeamInvitation(authToken,Number(project.id),invite.id);await loadTeamData();toast.success("Invitation resent.")}catch(error){toast.error((error as Error).message)}}}>Resend</button><button type="button" aria-label={`Cancel invitation for ${invite.email}`} onClick={async()=>{if(!confirm(`Cancel the invitation for ${invite.email}?`))return;try{await catalogCraftApi.revokeTeamInvitation(authToken,Number(project.id),invite.id);await loadTeamData();toast.success("Invitation canceled.")}catch(error){toast.error((error as Error).message)}}}><Trash2/></button></div></article>)}</div>:<p className="team-empty">No pending invitations.</p>}
        </section>
        <section className="team-drawer-section"><h3>Active teammates <span>{admins.length}</span></h3>
          {admins.length?<div className="team-member-list">{admins.map(member=><article key={member.id} className="team-member-card"><div className="team-member-heading"><div><b>{member.name}</b><small>{member.email} · {teamRoles[member.role]?.label||member.role}</small></div><button type="button" aria-label={`Remove ${member.name}`} onClick={async()=>{if(!confirm(`Remove ${member.name} from this store?`))return;try{await catalogCraftApi.removeAdmin(authToken,Number(project.id),member.id);await loadTeamData();toast.success("Teammate removed.")}catch(error){toast.error((error as Error).message)}}}><Trash2/></button></div>
            {editingMember===member.id?<div className="team-member-editor"><label>Role preset<select value={memberRole} onChange={e=>{const role=e.target.value;setMemberRole(role);setMemberPermissions(teamRoles[role]?.permissions||[])}}>{Object.entries(teamRoles).map(([key,role])=><option key={key} value={key}>{role.label}</option>)}</select></label><details className="team-permission-details" open><summary>Edit permissions</summary>{renderPermissionControls(memberPermissions,value=>{setMemberRole("custom");setMemberPermissions(value)})}</details><div className="team-row-actions"><button type="button" onClick={()=>setEditingMember(null)}>Cancel</button><button type="button" onClick={async()=>{try{await catalogCraftApi.updateMember(authToken,Number(project.id),member.id,{role:memberRole,permissions:memberPermissions});await loadTeamData();setEditingMember(null);toast.success("Team access updated.")}catch(error){toast.error((error as Error).message)}}}>Save access</button></div></div>:<button className="team-edit-access" type="button" onClick={()=>{setEditingMember(member.id);setMemberRole(member.role);setMemberPermissions(member.permissions||[])}}>Edit role and permissions</button>}
          </article>)}</div>:<p className="team-empty">No active teammates yet.</p>}
        </section>
      </StudioDrawer>}
      {domainDialog && project && <StudioDrawer title="Custom Domain" theme={studioTheme.theme} onClose={()=>{if(!domainFormDirty||confirm("Discard the unsaved domain form?")){setDomainFormDirty(false);setDomainDialog(false)}}}>
        <div className="studio-drawer-intro"><p>BRAND YOUR STORE</p><span>Connect a domain you own. You remain the legal owner and are responsible for registration and renewal.</span></div>
        <div className="domain-capacity"><b>{domains.length} of {domainPartners.domain_limits[project.plan||"free"]} connected</b><small>Your ShineKatalog public link remains available.</small></div>
        <div className="feature-list studio-domain-list">{domains.length?domains.map(domain=><span key={domain.id}><span><b>{domain.hostname}</b><small>{domain.status}</small></span><span className="inline-actions"><button type="button" onClick={async()=>{try{await catalogCraftApi.verifyDomain(authToken,Number(project.id),domain.id);setDomains(await catalogCraftApi.domains(authToken,Number(project.id)));toast.success("Ownership record verified.")}catch(error){toast.error((error as Error).message)}}}>Check DNS</button><button type="button" aria-label={`Remove ${domain.hostname}`} onClick={async()=>{if(!confirm(`Remove ${domain.hostname} from this store?`))return;try{await catalogCraftApi.deleteDomain(authToken,Number(project.id),domain.id);setDomains(x=>x.filter(d=>d.id!==domain.id));toast.success("Domain removed.")}catch(error){toast.error((error as Error).message)}}}><Trash2/></button></span></span>):<p>No custom domain is connected yet.</p>}</div>
        {domainDns&&<section className="dns-card"><b>DNS records to add</b><code>TXT {domainDns.name}</code><code>{domainDns.value}</code>{domainDns.target&&<code>CNAME www → {domainDns.target}</code>}<small>DNS updates can take time. Production SSL and routing must also become active before using the domain publicly.</small></section>}
        <form className="studio-tool-form" onChange={()=>setDomainFormDirty(true)} onSubmit={async(e)=>{e.preventDefault();const form=e.currentTarget;const d=new FormData(form);const hostname=String(d.get("hostname"));try{const result=await catalogCraftApi.addDomain(authToken,Number(project.id),hostname,d.get("ownershipConfirmed")==="on");setDomains(items=>[...items,result.domain]);setDomainDns({name:result.dns.name,value:result.dns.value,target:result.routing.value});setDomainFormDirty(false);form.reset();toast.success("Domain saved. Add the displayed DNS records.")}catch(error){toast.error((error as Error).message)}}}>
          <label>Domain you own<input required name="hostname" placeholder="www.yourstore.com" /></label>
          <label className="domain-ownership-check"><input required type="checkbox" name="ownershipConfirmed"/>I confirm that I own or am authorized to manage this domain and understand that registration and renewal are my responsibility.</label>
          <div className="studio-tool-form-actions"><button type="button" onClick={()=>{if(!domainFormDirty||confirm("Discard the unsaved domain form?")){setDomainFormDirty(false);setDomainDialog(false)}}}>Cancel</button><button type="submit" disabled={domains.length>=domainPartners.domain_limits[project.plan||"free"]}><Globe/>Add domain connection</button></div>
        </form>
        {domainPartners.enabled&&domainPartners.partners.length>0&&<section className="domain-partners"><h3>Need to purchase a domain?</h3><p>Purchase directly from a registrar, then return here to connect it. You may use any provider.</p><div>{domainPartners.partners.map(partner=><button key={partner.code} type="button" onClick={async()=>{try{const result=await catalogCraftApi.recordPartnerClick(authToken,partner.code,Number(project.id));window.open(result.url,"_blank","noopener,noreferrer")}catch(error){toast.error((error as Error).message)}}}>Check domains on {partner.name}<ArrowRight/></button>)}</div><small className="affiliate-disclosure"><b>Affiliate disclosure:</b> {domainPartners.disclosure}</small></section>}
        <details className="domain-legal"><summary>Domain responsibilities and affiliate disclosure</summary><p>Registrar pricing, availability, refunds, renewals, privacy, and service are governed by the registrar. ShineKatalog never requires your registrar password and does not own your domain. Partner links may contain referral identifiers.</p></details>
      </StudioDrawer>}

      {freeSelectionDialog && project && <div className="backdrop"><section className="dialog feature-dialog"><button className="close" onClick={()=>setFreeSelectionDialog(false)}><X /></button><p>FREE CATALOG</p><h2>Choose your {limits.products} live products</h2><span className="dialog-note">Select exactly {Math.min(limits.products,project.products.length)}. Other products and additional images remain safely stored and return when Starter is renewed.</span><div className="selection-list">{project.products.map((item)=><label key={item.id}><input type="checkbox" checked={freeSelection.includes(item.id)} disabled={!freeSelection.includes(item.id)&&freeSelection.length>=Math.min(limits.products,project.products.length)} onChange={(e)=>setFreeSelection(current=>e.target.checked?[...current,item.id]:current.filter(id=>id!==item.id))}/><img src={item.image} alt=""/><span><b>{item.name}</b><small>{item.category}</small></span></label>)}</div><button onClick={async()=>{try{const refreshed=apiStoreToProject(await catalogCraftApi.selectFreeProducts(authToken,Number(project.id),freeSelection.map(Number)));update(refreshed);setFreeSelectionDialog(false);toast.success(`Your ${limits.products}-product Free catalog is updated.`)}catch(error){toast.error((error as Error).message)}}}>Save Free catalog</button></section></div>}
      {upgradeDialog && project && <div className="backdrop" onClick={e=>{if(e.target===e.currentTarget)setUpgradeDialog(false)}}><section className="dialog upgrade-dialog package-dialog" role="dialog" aria-modal="true" aria-label="Compare plans"><button className="close" aria-label="Close plans" onClick={()=>setUpgradeDialog(false)}><X /></button><div className="upgrade-icon"><Crown /></div><p>FREE OR STARTER</p><h2>Turn product interest into more opportunities.</h2><span className="upgrade-lead">Choose PayMongo or QR payment. QR payments activate after the support team verifies the received funds.</span><div className="plan-compare package-compare"><article className="current-plan"><header><span>FREE {project.plan === "free" ? "· CURRENT" : ""}</span><b>₱0 forever</b></header><ul><li>Up to 9 products</li><li>Unlimited categories</li><li>Up to 3 images per product</li><li>Email product inquiries</li><li>Free ShineKatalog storefront address</li><li>ShineKatalog AI branding</li></ul><button disabled={project.plan === "free"}>{project.plan === "free" ? "Current plan" : "Included"}</button></article><article className="starter-plan"><header><span>STARTER {project.plan === "starter" ? "· CURRENT" : ""}</span><b>{starterSalePrice ? `₱${starterSalePrice} sale · regular ₱${starterPrice}` : `₱${starterPrice}`} / calendar month</b></header><ul><li>50 products and 5 images each</li><li>Shopee affiliate buttons with required disclosure</li><li>Shopee outbound-click analytics</li><li>Public location map and directions</li><li>Custom domain, SEO, CSV, and Store Assistant</li><li>Up to 3 store accounts and consultation</li></ul><button disabled={project.plan === "starter"} onClick={()=>{setUpgradeDialog(false);setOwnerArea("billing")}}>{project.plan === "starter" ? "Current plan" : "Continue to billing"}</button></article></div><div className="consultation-note"><MessageCircle /><span><b>Starter consultation included</b><small>We’ll help organize categories, prepare product data, and plan the store’s next stage.</small></span></div><small className="payment-note">Shopee purchases are completed on Shopee. ShineKatalog records outbound clicks, not confirmed sales. Domain purchase and renewal fees are paid directly to the registrar.</small></section></div>}
      {verificationDialog && <div className="backdrop"><section className="dialog auth-dialog verification-dialog" role="dialog" aria-modal="true"><button className="close" onClick={()=>setVerificationDialog(false)}><X /></button><div className="verification-icon"><Mail /></div><p>{verificationDeliveryFailed?"DELIVERY NOT COMPLETED":"CHECK YOUR INBOX"}</p><h2>{verificationDeliveryFailed?"Your registration is safe":"Confirm your owner email"}</h2><span className="auth-intro">{verificationDeliveryFailed?<>Your account was saved, but email delivery did not complete. Resend the link to <b>{pendingVerificationEmail}</b>.</>:<>We sent a secure verification link to <b>{pendingVerificationEmail}</b>. Open it to confirm your address and continue{authIntent==="invite"?" to the store invitation.":" to your protected store draft."}</>}</span>{authIntent!=="invite"&&<div className="reservation-note"><b>Your store name is reserved for 24 hours.</b><small>Unconfirmed accounts and reservations are removed automatically after that time.</small></div>}<button className="resend-verification" disabled={loading} onClick={async()=>{try{setLoading(true);const result=await catalogCraftApi.resendVerification(pendingVerificationEmail,authIntent==="invite"?teamInviteToken:undefined);setVerificationDeliveryFailed(false);toast.success(result.message)}catch(error){setVerificationDeliveryFailed(true);toast.error((error as Error).message)}finally{setLoading(false)}}}><Mail />{loading?"Sending…":"Resend verification email"}</button><button className="auth-switch" onClick={()=>{setVerificationDialog(false);setAuthMode("login");setAuthIntent(authIntent==="invite"?"invite":"dashboard");setScreen(authIntent==="invite"?"teamInvite":screen);setAuthDialog(true)}}>Already confirmed? Sign in</button></section></div>}
      {authDialog && <div className="backdrop"><section className="dialog auth-dialog" role="dialog" aria-modal="true"><button className="close" onClick={()=>setAuthDialog(false)}><X /></button><p>{authIntent === "publish" ? "CLAIM YOUR STORE" : "STORE OWNER ACCESS"}</p><h2>{authIntent==="invite"?(authMode==="register"?"Create an account to accept":"Sign in to accept your invitation"):authMode === "register" ? "Create your owner account" : "Sign in to your dashboard"}</h2><span className="auth-intro">{authIntent==="invite"?"Use the invited email address to join this store. If you are new, create your account here; you do not need to create a separate store.":authIntent === "publish" ? "Register and confirm your email to claim this preview. After verification, we will securely sign you in and create the store as a draft for final setup." : authMode==="register"?"Create your owner account and reserve your first store name. The store draft is created only after email confirmation.":"Sign in to manage only the stores connected to your account."}</span><form onSubmit={authenticate}>{authMode === "register" && <label>{authIntent==="invite"?"Your name":"Owner name"}<input required name="name" autoComplete="name" placeholder="Your full name" /></label>}{authMode==="register"&&authIntent!=="publish"&&authIntent!=="invite"&&<label>First store name<input required name="store_name" minLength={2} maxLength={120} placeholder="Example: Frederick's Printing"/><small>You can change its content and branding after confirmation.</small></label>}<label>Email address<input required name="email" type="email" autoComplete="email" defaultValue={authIntent==="invite"?teamInvite?.email:""} readOnly={authIntent==="invite"} placeholder="owner@example.com" /></label><label>Password<input required name="password" type="password" minLength={10} autoComplete={authMode === "register" ? "new-password" : "current-password"} placeholder="At least 10 characters" /></label>{authMode === "register" && <><label>Confirm password<input required name="password_confirmation" type="password" minLength={10} autoComplete="new-password" /></label><label className="legal-consent"><input required name="legal_consent" type="checkbox"/>I agree to the ShineKatalog Terms of Service and Privacy Policy, including the domain and affiliate disclosure provisions.</label></>}<button disabled={loading}><BrandMark />{loading ? "Please wait…" : authIntent==="invite"?(authMode==="register"?"Create account and return to invitation":"Sign in and review invitation"):authMode === "register" ? "Create account and verify email" : "Sign in and continue"}</button></form><button className="auth-switch" onClick={()=>setAuthMode(authMode === "register" ? "login" : "register")}>{authIntent==="invite"?(authMode==="register"?"Already have an account? Sign in":"New to ShineKatalog? Create an account"):authMode === "register" ? "Already have an account? Sign in" : "New owner? Create an account"}</button>{authIntent!=="invite"&&<ol className="owner-flow"><li><b>1</b>Enter store name</li><li><b>2</b>Generate and preview store</li><li><b>3</b>Choose Continue to publish</li><li><b>4</b>Register and verify email</li><li><b>5</b>Complete store setup</li><li><b>6</b>Publish from the owner dashboard</li><li><b>7</b>Share the public store link</li></ol>}</section></div>}
      {legalDocument && <div className="backdrop"><section className="dialog feature-dialog legal-dialog" role="dialog" aria-modal="true"><button className="close" onClick={()=>setLegalDocument(null)}><X/></button><p>SHINEKATALOG · VERSION {legalDocument.version}</p><h2>{legalDocument.title}</h2><span className="dialog-note">Effective {new Date(legalDocument.effective_at).toLocaleDateString()} · {legalDocument.summary}</span><div className="legal-copy">{legalDocument.content.split("\n\n").map((paragraph,index)=><p key={index}>{paragraph}</p>)}</div><div className="feature-list">{legalDocuments.filter(item=>item.slug!==legalDocument.slug).map(item=><button key={item.slug} type="button" onClick={()=>setLegalDocument(item)}>{item.title}</button>)}</div>{legalStatus&&<small>Your account accepted Terms {legalStatus.accepted?.terms_version||"not recorded"} and Privacy {legalStatus.accepted?.privacy_version||"not recorded"}{legalStatus.accepted?.accepted_at?` on ${new Date(legalStatus.accepted.accepted_at).toLocaleString()}`:""}.</small>}</section></div>}
    </main>
  );
}

export default function Home() {
  return <ShineKatalogApp />;
}
