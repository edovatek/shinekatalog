import {readCookieChoices} from './storefront-policies';
const API_URL = process.env.NEXT_PUBLIC_SHINEKATALOG_API_URL || "http://localhost:8000/api";
const ANALYTICS_VISITOR_KEY = "shinekatalog-anonymous-visitor-id";

const fallbackVisitorIds = new Map<string,string>();
const recentAnalyticsEvents = new Map<string, number>();

function createVisitorId(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) return crypto.randomUUID();

  return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (character) => {
    const random = Math.floor(Math.random() * 16);
    const value = character === "x" ? random : (random & 0x3) | 0x8;
    return value.toString(16);
  });
}

export function catalogCraftVisitorId(scope?:string,create=true): string {
  const visitorKey=scope?`shinekatalog:${scope}`:ANALYTICS_VISITOR_KEY;
  if (typeof window === "undefined") return createVisitorId();

  try {
    const saved = window.localStorage.getItem(visitorKey);
    if (saved) return saved;

    if(!create)return "";
    const created = createVisitorId();
    window.localStorage.setItem(visitorKey, created);
    return created;
  } catch {
    if(!create)return fallbackVisitorIds.get(visitorKey)||"";
    if(!fallbackVisitorIds.has(visitorKey))fallbackVisitorIds.set(visitorKey,createVisitorId());
    return fallbackVisitorIds.get(visitorKey)!;
  }
}

type RequestOptions = RequestInit & { token?: string };
type CreativeAdminRow = {id:number;store_id:number;store_name:string;service:string;brief:string;item_count:number;status:string;has_unread:boolean|number;unread_message_count:number;quote_scope:string|null;quote_amount_centavos:number|null;included_revisions:number|null;estimated_delivery:string|null};
type CreativeAdminSummary = {needs_action:number;unread_replies:number;new_requests:number;payments:number;revision_requests:number;recent:Array<{id:number;status:string;store_name:string;updated_at:string}>;legacy_backend?:boolean};
const isMissingRoute = (error:unknown) => (error as {status?:number})?.status === 404;

async function legacyCreativeRows(token:string):Promise<CreativeAdminRow[]> {
  // Older and newer API releases disagree on whether this endpoint returns a
  // plain list, a Laravel paginator, or a { rows: [...] } wrapper. Normalize
  // the response before callers filter it.
  const result=await request<unknown>('/admin/creative-requests',{token,cache:'no-store'});
  if(Array.isArray(result))return result;
  if(result&&typeof result==='object'){
    const payload=result as {data?:unknown;rows?:unknown;items?:unknown};
    if(Array.isArray(payload.data))return payload.data as CreativeAdminRow[];
    if(Array.isArray(payload.rows))return payload.rows as CreativeAdminRow[];
    if(Array.isArray(payload.items))return payload.items as CreativeAdminRow[];
  }
  return [];
}

async function creativeAdminSummary(token:string):Promise<CreativeAdminSummary> {
  try { return await request<CreativeAdminSummary>('/admin/creative-notifications/summary',{token,cache:'no-store'}); }
  catch (error) {
    if (!isMissingRoute(error)) throw error;
    const rows=await legacyCreativeRows(token);
    const action=rows.filter(row=>Boolean(Number(row.has_unread))||['requested','payment_submitted','paid_ready','revision_requested'].includes(row.status));
    return {needs_action:action.length,unread_replies:rows.filter(row=>Boolean(Number(row.has_unread))).length,new_requests:rows.filter(row=>row.status==='requested').length,payments:rows.filter(row=>row.status==='payment_submitted').length,revision_requests:rows.filter(row=>row.status==='revision_requested').length,recent:action.slice(0,3).map(row=>({id:row.id,status:row.status,store_name:row.store_name||`Store ${row.store_id}`,updated_at:''})),legacy_backend:true};
  }
}

async function creativeAdminRequests(token:string,filter:string,page:number,search:string) {
  const query=new URLSearchParams({filter,page:String(page)});if(search)query.set('search',search);
  const result=await request<CreativeAdminRow[]|{data:CreativeAdminRow[];current_page:number;last_page:number;total:number}>(`/admin/creative-requests?${query}`,{token,cache:'no-store'});
  if (!Array.isArray(result)) return result;
  // The previous API returned at most 200 rows. Keep navigation usable during a staged upgrade.
  const matches=result.filter(row=>{
    if (search && !String(row.id).includes(search) && !String(row.store_name||row.store_id).toLowerCase().includes(search.toLowerCase())) return false;
    if (filter==='payments') return row.status==='payment_submitted';
    if (filter==='new') return row.status==='requested';
    if (filter==='replies') return Boolean(Number(row.has_unread));
    if (filter==='open') return row.status!=='completed';
    if (filter==='completed') return row.status==='completed';
    if (filter==='needs_action') return Boolean(Number(row.has_unread))||['requested','payment_submitted','paid_ready','revision_requested'].includes(row.status);
    return true;
  });
  return {data:matches.slice((page-1)*20,page*20),current_page:page,last_page:Math.max(1,Math.ceil(matches.length/20)),total:matches.length};
}

async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { token, headers, ...init } = options;
  const response = await fetch(`${API_URL}${path}`, {
    ...init,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...headers,
    },
  });
  if (!response.ok) {
    const error = await response.json().catch(() => ({ message: "Request failed." })) as { message?: string };
    throw Object.assign(new Error(error.message || "Request failed."), { status: response.status, details: error });
  }
  return response.status === 204 ? (undefined as T) : response.json();
}

async function upload<T>(path: string, token: string, body: FormData): Promise<T> {
  const response = await fetch(`${API_URL}${path}`, {
    method: "POST",
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    body,
  });
  if (!response.ok) {
    const error = await response.json().catch(() => ({ message: "Upload failed." })) as { message?: string };
    throw Object.assign(new Error(error.message || "Upload failed."), { status: response.status, details: error });
  }
  return response.json();
}

export type EmailStore = { id: number; name: string; plan: string; created_at: string; last_campaign_at: string | null; owner?: { id: number; name: string; email: string; email_verified_at: string | null; account_status: string }; subscription?: { status: string; renews_at: string | null } | null };
export type EmailCampaign = { id: number; subject: string; body: string; created_at: string; recipient_count: number; sent_count: number; failed_count: number; queued_count: number; stalled: boolean };
export type EmailCampaignLimits = { per_campaign: number; per_minute: number; per_day: number };
export type EmailCampaignRecipient = { id: number; email: string; status: "queued" | "sent" | "failed"; sent_at: string | null; error: string | null; user?: { name: string }; store?: { name: string } };

export const catalogCraftApi = {
  legalDocuments: () => request<Array<{ slug: string; title: string; version: string; summary: string; content: string; effective_at: string }>>("/public/legal", { cache: "no-store" }),
  legalStatus: (token: string) => request<{ current: { terms_version: string; privacy_version: string }; accepted: { terms_version?: string; privacy_version?: string; accepted_at?: string }; requires_acceptance: boolean }>("/legal/status", { token, cache: "no-store" }),
  acceptLegal: (token: string, body: { terms_version: string; privacy_version: string; legal_consent: boolean }) => request("/legal/accept", { method: "POST", token, body: JSON.stringify(body) }),
  affiliateStatus: (token: string, storeId: number) => request<{version:string;accepted_at:string|null;requires_acceptance:boolean}>(`/my/stores/${storeId}/affiliate/status`, {token,cache:"no-store"}),
  acceptAffiliate: (token: string, storeId: number, version: string) => request(`/my/stores/${storeId}/affiliate/accept`, {method:"POST",token,body:JSON.stringify({version,approved_account:true,eligible_media:true,own_links:true,content_rights:true,compliance_acknowledged:true})}),
  creativeRequests: (token: string, storeId: number) => request<Array<{id:number;store_id:number;service:string;brief:string;item_count:number;status:string;quote_scope:string|null;quote_amount_centavos:number|null;included_revisions:number|null;estimated_delivery:string|null}>>(`/my/stores/${storeId}/creative-requests`, {token,cache:"no-store"}),
  creativeCatalog: (token:string,storeId:number)=>request<Array<{code:string;label:string;description:string|null;unit:string;automation_key:string|null;auto_quote_enabled:boolean}>>(`/my/stores/${storeId}/creative-services`,{token,cache:"no-store"}),
  creativeEstimate: (token:string,storeId:number,body:{services:string[];item_count:number})=>request<{total_centavos:number;requires_support_review:boolean;lines:Array<{code:string;label:string;quantity:number;amount_centavos:number}>}>(`/my/stores/${storeId}/creative-estimate`,{method:"POST",token,body:JSON.stringify(body)}),
  setupTour:(token:string,id:number)=>request<import('../app/OwnerStudioV40').TourState>(`/my/stores/${id}/setup-tour`,{token,cache:'no-store'}),
  updateSetupTour:(token:string,id:number,body:Record<string,unknown>)=>request<import('../app/OwnerStudioV40').TourState>(`/my/stores/${id}/setup-tour`,{token,method:'PUT',body:JSON.stringify(body)}),
  adminSetupTours:(token:string,search:string,page:number)=>request<{data:Array<{id:number;name:string;store_status:string;status:string|null;step:number|null;enabled:boolean|null;version:number|null}>;last_page:number}>(`/admin/setup-tours?search=${encodeURIComponent(search)}&page=${page}`,{token,cache:'no-store'}),
  adminControlTour:(token:string,id:number,body:Record<string,unknown>)=>request(`/admin/stores/${id}/setup-tour`,{token,method:'PUT',body:JSON.stringify(body)}),
  productVisibility:(token:string,id:number,product:number,is_active:boolean)=>request(`/my/stores/${id}/products/${product}/visibility`,{token,method:'PATCH',body:JSON.stringify({is_active})}),
  requestSetupHelp:(token:string,id:number,step:number,brief:string)=>request<{id:number}>(`/my/stores/${id}/setup-help`,{token,method:'POST',body:JSON.stringify({step,brief})}),
  completeSetupHelp:(token:string,id:number)=>request(`/admin/setup-help/${id}/complete`,{token,method:'POST'}),
  ownerActivity: (token: string, storeId: number) => request<{unread_support_count:number;pending_review_count:number;support_requests:Array<{id:number;service:string;status:string;updated_at:string}>;reviews:Array<{id:number;product_id:number;rating:number;created_at:string}>}>(`/my/stores/${storeId}/activity-summary`,{token,cache:"no-store"}),
  requestCreativeService: (token: string, storeId: number, body: {services:string[];brief:string;item_count:number;external_processing_consent:boolean}) => request(`/my/stores/${storeId}/creative-requests`, {method:"POST",token,body:JSON.stringify(body)}),
  acceptCreativeQuote: (token: string, storeId: number, requestId: number, seen: {quote_amount_centavos?:number;quoted_at?:string|null} = {}) => request(`/my/stores/${storeId}/creative-requests/${requestId}/accept`, {method:"POST",token,body:JSON.stringify({quote_acceptance:true,...seen})}),
  automaticCreativeQuote: (token: string, storeId: number, requestId: number) => request(`/my/stores/${storeId}/creative-requests/${requestId}/auto-quote`, {method:"POST",token}),
  adminCreativeSummary: creativeAdminSummary,
  adminCreativeRequests: (token:string,filter="needs_action",page=1,search="") => creativeAdminRequests(token,filter,page,search),
  adminQuoteCreative: (token: string, requestId: number, body: unknown) => request(`/admin/creative-requests/${requestId}/quote`,{method:"POST",token,body:JSON.stringify(body)}),
  adminConfirmCreativePayment: (token: string, requestId: number) => request(`/admin/creative-requests/${requestId}/confirm-payment`,{method:"POST",token}),
  creativeThread: (token:string,id:number,storeId?:number,view:"conversation"|"files"="conversation") => request<{messages:Array<{id:number;role:string;body:string;created_at:string}>;files:Array<{id:number;kind:string;original_name:string;mime:string;size:number}>}>(storeId?`/my/stores/${storeId}/creative-requests/${id}/thread?view=${view}`:`/admin/creative-requests/${id}/thread?view=${view}`,{token,cache:"no-store"}),
  creativeMessage: (token:string,id:number,body:string,storeId?:number) => request(storeId?`/my/stores/${storeId}/creative-requests/${id}/messages`:`/admin/creative-requests/${id}/messages`,{method:"POST",token,body:JSON.stringify({body})}),
  creativeUpload: (token:string,id:number,file:File,kind:string,storeId?:number) => {const form=new FormData();form.append("file",file);form.append("kind",kind);return upload(storeId?`/my/stores/${storeId}/creative-requests/${id}/files`:`/admin/creative-requests/${id}/files`,token,form)},
  creativeRemoveFile: (token:string,id:number,file:number,storeId?:number) => request<void>(storeId?`/my/stores/${storeId}/creative-requests/${id}/files/${file}`:`/admin/creative-requests/${id}/files/${file}`,{method:"DELETE",token}),
  creativeDownload: async (token:string,id:number,file:number,storeId?:number) => {const response=await fetch(`${API_URL}${storeId?`/my/stores/${storeId}/creative-requests/${id}/files/${file}`:`/admin/creative-requests/${id}/files/${file}`}`,{headers:{Authorization:`Bearer ${token}`}});if(!response.ok)throw new Error("Private file could not be downloaded.");return response.blob()},
  creativeQr: async (token:string,storeId:number,id:number) => {const response=await fetch(`${API_URL}/my/stores/${storeId}/creative-requests/${id}/qr`,{headers:{Authorization:`Bearer ${token}`}});if(!response.ok)throw new Error("Payment QR unavailable. Contact support in the private thread.");return response.blob()},
  submitCreativePayment: (token:string,storeId:number,id:number,payment_reference:string) => request(`/my/stores/${storeId}/creative-requests/${id}/payment`,{method:"POST",token,body:JSON.stringify({payment_reference})}),
  adminCreativeRates: (token:string) => request<Array<{code:string;label:string;description:string|null;unit:string;automation_key:string|null;auto_quote_enabled:boolean;auto_quote_scope:string|null;auto_quote_days:number;auto_quote_revisions:number;sort_order:number;price_centavos:number;active:boolean}>>('/admin/creative-rates',{token,cache:"no-store"}),
  adminCreativeAutomation: (token:string) => request<{photoroom_configured:boolean;payment_qr_ready:boolean;queue:string}>('/admin/creative-automation',{token,cache:"no-store"}),
  adminSaveCreativeRate: (token:string,body:unknown) => request('/admin/creative-rates',{method:"POST",token,body:JSON.stringify(body)}),
  adminArchiveCreativeRate: (token:string,code:string)=>request<void>(`/admin/creative-rates/${encodeURIComponent(code)}`,{method:"DELETE",token}),
  adminCreativePaymentMethods: (token:string) => request<Array<{code:string;recipient_name:string;active:boolean;qr_available:boolean}>>('/admin/creative-payment-methods',{token,cache:"no-store"}),
  adminSaveCreativePaymentMethod: (token:string,code:string,body:FormData) => upload(`/admin/creative-payment-methods/${code}`,token,body),
  adminCreativeStatus: (token:string,id:number,status:string) => request(`/admin/creative-requests/${id}/status`,{method:"POST",token,body:JSON.stringify({status})}),
  ownerCreativeStatus: (token:string,storeId:number,id:number,status:string,revision?:{revision_note:string;revision_action:string}) => request(`/my/stores/${storeId}/creative-requests/${id}/status`,{method:"POST",token,body:JSON.stringify({status,...revision})}),
  plans: () => request<Array<{ code: "free" | "starter"; name: string; amount_centavos: number; term_days: number; limits: Record<string, number | boolean | null>; promotion?: { id: number; name: string; sale_amount_centavos: number; ends_at?: string } | null }>>("/plans"),
  register: (body: { name: string; email: string; password: string; password_confirmation: string; store_name?: string; invite_token?: string; legal_consent: boolean }) => request<{ verification_required: true; email: string; expires_at: string; email_delivery_failed: boolean; message: string }>("/auth/register", { method: "POST", body: JSON.stringify(body) }),
  verifyEmail: (token: string) => request<{ user: unknown; token: string }>("/auth/verify-email", { method: "POST", body: JSON.stringify({ token }) }),
  resendVerification: (email: string, invite_token?: string) => request<{ message: string }>("/auth/resend-verification", { method: "POST", body: JSON.stringify({ email, invite_token }) }),
  login: (body: { email: string; password: string }) => request<{ user: unknown; token: string }>("/auth/login", { method: "POST", body: JSON.stringify(body) }),
  me: (token: string) => request("/auth/me", { token }),
  logout: (token: string) => request<void>("/auth/logout", { method: "POST", token }),
  stores: (token: string) => request("/my/stores", { token }),
  generateStore: (token: string, name: string) => request("/my/stores/generate", { method: "POST", token, body: JSON.stringify({ name }) }),
  getStore: (token: string, storeId: number) => request(`/my/stores/${storeId}`, { token, cache: "no-store" }),
  publishStore: (token: string, storeId: number, merchantCertification: boolean) => request(`/my/stores/${storeId}/publish`, { method: "POST", token, body: JSON.stringify({ merchant_certification: merchantCertification }) }),
  unpublishStore: (token: string, storeId: number) => request(`/my/stores/${storeId}/unpublish`, { method: "POST", token }),
  updateSettings: (token: string, storeId: number, body: Record<string, unknown>) => request(`/my/stores/${storeId}/settings`, { method: "PUT", token, body: JSON.stringify(body) }),
  uploadMedia: (token: string, storeId: number, file: File, kind: "product" | "logo" | "hero", placement?: {fit:"cover"|"contain";focal_x:number;focal_y:number;zoom:number}) => {
    const body = new FormData(); body.append("file", file); body.append("kind", kind);
    if(placement)for(const [key,value] of Object.entries(placement))body.append(key,String(value));
    return upload<{ disk: string; path: string; url: string }>(`/my/stores/${storeId}/media`, token, body);
  },
  uploadProductVideo: (token:string,storeId:number,productId:number,file:File) => {const body=new FormData();body.append("file",file);return upload<{status:string}>(`/my/stores/${storeId}/products/${productId}/video`,token,body)},
  deleteProductVideo: (token:string,storeId:number,productId:number) => request<void>(`/my/stores/${storeId}/products/${productId}/video`,{method:"DELETE",token}),
  createHeroSlide: (token: string, storeId: number, body: unknown) => request(`/my/stores/${storeId}/hero-slides`, { method: "POST", token, body: JSON.stringify(body) }),
  updateHeroSlide: (token: string, storeId: number, slideId: number, body: unknown) => request(`/my/stores/${storeId}/hero-slides/${slideId}`, { method: "PUT", token, body: JSON.stringify(body) }),
  deleteHeroSlide: (token: string, storeId: number, slideId: number) => request<void>(`/my/stores/${storeId}/hero-slides/${slideId}`, { method: "DELETE", token }),
  createCategory: (token: string, storeId: number, name: string) => request(`/my/stores/${storeId}/categories`, { method: "POST", token, body: JSON.stringify({ name }) }),
  updateCategory: (token: string, storeId: number, categoryId: number, name: string) => request(`/my/stores/${storeId}/categories/${categoryId}`, { method: "PUT", token, body: JSON.stringify({ name }) }),
  deleteCategory: (token: string, storeId: number, categoryId: number) => request<void>(`/my/stores/${storeId}/categories/${categoryId}`, { method: "DELETE", token }),
  createProduct: (token: string, storeId: number, body: unknown) => request(`/my/stores/${storeId}/products`, { method: "POST", token, body: JSON.stringify(body) }),
  updateProduct: (token: string, storeId: number, productId: number, body: unknown) => request(`/my/stores/${storeId}/products/${productId}`, { method: "PUT", token, body: JSON.stringify(body) }),
  deleteProduct: (token: string, storeId: number, productId: number) => request<void>(`/my/stores/${storeId}/products/${productId}`, { method: "DELETE", token }),
  selectFreeProducts: (token: string, storeId: number, productIds: number[]) => request(`/my/stores/${storeId}/free-selection`, { method: "PUT", token, body: JSON.stringify({ product_ids: productIds }) }),
  admins: (token: string, storeId: number) => request<{ owner: { id: number; name: string; email: string }; members: Array<{ id: number; name: string; email: string; role: string; permissions: string[]; joined_at: string }>; invitations: Array<{id:number;email:string;role:string;permissions:string[];expires_at:string;created_at:string}>; roles: Record<string,{label:string;description:string;permissions:string[]}>; permission_catalog: Record<string,string[]> }>(`/my/stores/${storeId}/admins`, { token }),
  addAdmin: (token: string, storeId: number, body: {email:string;role:string;permissions:string[]}) => request(`/my/stores/${storeId}/admins`, { method: "POST", token, body: JSON.stringify(body) }),
  updateMember: (token:string,storeId:number,userId:number,body:{role:string;permissions:string[]})=>request(`/my/stores/${storeId}/members/${userId}`,{method:"PUT",token,body:JSON.stringify(body)}),
  resendTeamInvitation: (token:string,storeId:number,invitationId:number)=>request(`/my/stores/${storeId}/invitations/${invitationId}/resend`,{method:"POST",token}),
  revokeTeamInvitation: (token:string,storeId:number,invitationId:number)=>request<void>(`/my/stores/${storeId}/invitations/${invitationId}`,{method:"DELETE",token}),
  removeAdmin: (token: string, storeId: number, userId: number) => request<void>(`/my/stores/${storeId}/admins/${userId}`, { method: "DELETE", token }),
  teamInvitation: (token:string)=>request<{id:number;email:string;store:{id:number;name:string};inviter:string;role:string;role_label:string;permissions:string[];permission_catalog:Record<string,string[]>;expires_at:string}>(`/public/team-invitations/${encodeURIComponent(token)}`,{cache:"no-store"}),
  acceptTeamInvitation: (authToken:string,inviteToken:string)=>request<{accepted:boolean;store_id:number;store_name:string}>(`/team-invitations/${encodeURIComponent(inviteToken)}/accept`,{method:"POST",token:authToken}),
  declineTeamInvitation: (authToken:string,inviteToken:string)=>request<void>(`/team-invitations/${encodeURIComponent(inviteToken)}/decline`,{method:"POST",token:authToken}),
  startCheckout: (token: string, storeId: number, plan: "starter", payment_method: "paymongo" | "qr" = "paymongo") => request<{ method: "paymongo" | "qr"; checkout_url?: string; reference: string; order_id: number; charged_amount_centavos: number; subtotal_amount_centavos: number; tax_amount_centavos: number; tax_label?: string|null; qr_url?: string; recipient?: string; instructions?: string; status?: string; expires_at?: string|null }>(`/my/stores/${storeId}/billing/checkout`, { method: "POST", token, body: JSON.stringify({ plan, payment_method }) }),
  billingSummary: (token:string,storeId:number) => request<Record<string,any>>(`/my/stores/${storeId}/billing`,{token,cache:'no-store'}),
  billingOrders: (token:string,storeId:number) => request<Array<Record<string,any>>>(`/my/stores/${storeId}/billing/orders`,{token,cache:'no-store'}),
  resumeBillingOrder: (token:string,storeId:number,orderId:number) => request<{method:'paymongo'|'qr';checkout_url?:string;status?:string;order_id:number;reference:string;charged_amount_centavos:number;subtotal_amount_centavos:number;tax_amount_centavos:number;tax_label?:string|null;qr_url?:string;recipient?:string;instructions?:string;expires_at?:string|null}>(`/my/stores/${storeId}/billing/orders/${orderId}/resume`,{method:'POST',token}),
  submitManualPayment: (token:string,storeId:number,orderId:number,body:FormData) => upload(`/my/stores/${storeId}/billing/orders/${orderId}/submit`,token,body),
  adminBillingSettings: (token:string) => request<Record<string,any>>('/admin/billing/settings',{token,cache:'no-store'}),
  updateAdminBillingSettings: (token:string,body:Record<string,unknown>) => request<Record<string,any>>('/admin/billing/settings',{method:'PUT',token,body:JSON.stringify(body)}),
  uploadAdminSubscriptionQr: (token:string,file:File) => {const form=new FormData();form.append('qr',file);return upload<Record<string,any>>('/admin/billing/settings/qr',token,form)},
  adminManualPayments: (token:string,page=1) => request<{data:Array<Record<string,any>>;current_page:number;last_page:number;total:number}>(`/admin/billing/manual-payments?page=${page}`,{token,cache:'no-store'}),
  manualPaymentProof: async(token:string,orderId:number) => {const response=await fetch(`${API_URL}/admin/billing/manual-payments/${orderId}/proof`,{headers:{Authorization:`Bearer ${token}`}});if(!response.ok)throw new Error('Payment attachment is unavailable.');return response.blob()},
  verifyManualPayment: (token:string,orderId:number,body:{received_at?:string;verification_note?:string}) => request(`/admin/billing/manual-payments/${orderId}/verify`,{method:'POST',token,body:JSON.stringify(body)}),
  rejectManualPayment: (token:string,orderId:number,reason:string) => request(`/admin/billing/manual-payments/${orderId}/reject`,{method:'POST',token,body:JSON.stringify({reason})}),
  confirmPayment: (token: string, storeId: number) => request<{ status: "pending" | "active" | "expired"; plan?: "starter"; renews_at?: string; message?: string }>(`/my/stores/${storeId}/billing/confirm`, { method: "POST", token }),
  invoices: (token: string, storeId: number) => request<{ data: Array<Record<string, unknown>> }>(`/my/stores/${storeId}/billing/invoices`, { token }),
  analytics: (token: string, storeId: number, days = 30) => request<{ days: number; page_views: number; unique_visitors: number; product_views: number; unique_product_viewers: number; inquiry_clicks: number; unique_inquiry_clickers: number; shopee_clicks: number; unique_shopee_clickers: number; raw_page_events?: number; raw_product_events?: number; raw_inquiry_events?: number; raw_shopee_events?: number; top_products: Array<{ id: number; name: string; views: number; unique_views: number }> }>(`/my/stores/${storeId}/analytics?days=${days}`, { token }),
  recordEvent: (slug: string, body: { event: "page_view" | "product_view" | "inquiry_click" | "shopee_click"; product_id?: number; path?: string; referrer?: string }) => {
    if(!readCookieChoices(slug)?.analytics)return Promise.resolve({recorded:false,consent_required:true});
    const key = `${slug}:${body.event}:${body.product_id || 0}`;
    const now = Date.now();
    if (now - (recentAnalyticsEvents.get(key) || 0) < 800) return Promise.resolve({ recorded: false, deduplicated: true });
    recentAnalyticsEvents.set(key, now);
    return request(`/public/stores/${encodeURIComponent(slug)}/events`, { method: "POST", body: JSON.stringify({ ...body, analytics_consent:true, visitor_id: catalogCraftVisitorId(`${slug}:analytics-id`) }) });
  },
  assistantConfig: (slug: string) => request<{ enabled: boolean; direct_contact_enabled: boolean; greeting: string; quick_replies: Array<{ intent: string; label: string }>; handoff: Record<string, string | null> }>(`/public/stores/${encodeURIComponent(slug)}/assistant`, { cache: "no-store" }),
  assistantReply: (slug: string, body: { session_id?: string; product_id?: number; intent?: string; message?: string }) => request<{ session_id: string; reply: string; resolved: boolean; intent: string; quick_replies: Array<{ intent: string; label: string }>; handoff: Record<string, string | null> }>(`/public/stores/${encodeURIComponent(slug)}/assistant/respond`, { method: "POST", body: JSON.stringify({ ...body, visitor_id: catalogCraftVisitorId(`${slug}:assistant-id`) }) }),
  sendInquiry: (slug: string, body: { product_id: number; variation_id?: number; customer_name: string; customer_email: string; message: string; privacy_acknowledged: boolean }) => request<{ message: string }>(`/public/stores/${encodeURIComponent(slug)}/inquiries`, { method: "POST", body: JSON.stringify(body) }),
  productReviews: (slug: string, productId: number) => request<{ enabled: boolean; ratings_visible: boolean; reviews_visible: boolean; summary: { count: number; average: number | null }; reviews: Array<{ id: number; customer_name: string; rating: number; comment?: string; owner_reply?: string; published_at: string }> }>(`/public/stores/${encodeURIComponent(slug)}/products/${productId}/reviews`, { cache: "no-store" }),
  submitReview: (slug: string, productId: number, body: Record<string, unknown>) => request<{ message: string }>(`/public/stores/${encodeURIComponent(slug)}/products/${productId}/reviews`, { method: "POST", body: JSON.stringify(body) }),
  verifyReview: (token: string) => request<{ message: string; store_slug: string; product_id: number }>("/public/reviews/verify", { method: "POST", body: JSON.stringify({ token }) }),
  ownerReviews: (token: string, storeId: number, productId?: number, status?: string, page=1) => {const query=new URLSearchParams({page:String(page)});if(productId)query.set("product",String(productId));if(status)query.set("status",status);return request<{ data: Array<Record<string, unknown>>;current_page:number;last_page:number;total:number }>(`/my/stores/${storeId}/reviews?${query}`, { token, cache: "no-store" })},
  moderateReview: (token: string, storeId: number, reviewId: number, body: { status?: "pending" | "approved" | "hidden" | "spam"; owner_reply?: string | null }) => request<Record<string, unknown>>(`/my/stores/${storeId}/reviews/${reviewId}`, { method: "PATCH", token, body: JSON.stringify(body) }),
  ownerAssistant: (token: string, storeId: number) => request<{ settings: Record<string, unknown>; faqs: Array<Record<string, unknown>>; analytics: Record<string, unknown>; conversations: Array<Record<string, unknown>> }>(`/my/stores/${storeId}/assistant`, { token }),
  updateAssistant: (token: string, storeId: number, body: Record<string, unknown>) => request(`/my/stores/${storeId}/assistant/settings`, { method: "PUT", token, body: JSON.stringify(body) }),
  createFaq: (token: string, storeId: number, body: Record<string, unknown>) => request(`/my/stores/${storeId}/assistant/faqs`, { method: "POST", token, body: JSON.stringify(body) }),
  updateFaq: (token: string, storeId: number, faqId: number, body: Record<string, unknown>) => request(`/my/stores/${storeId}/assistant/faqs/${faqId}`, { method: "PUT", token, body: JSON.stringify(body) }),
  deleteFaq: (token: string, storeId: number, faqId: number) => request<void>(`/my/stores/${storeId}/assistant/faqs/${faqId}`, { method: "DELETE", token }),
  importProducts: (token: string, storeId: number, file: File) => { const body = new FormData(); body.append("file", file); return upload<{ imported: number }>(`/my/stores/${storeId}/products/import`, token, body); },
  exportProducts: async (token: string, storeId: number) => {
    const response = await fetch(`${API_URL}/my/stores/${storeId}/products.csv`, { headers: { Accept: "text/csv", Authorization: `Bearer ${token}` } });
    if (!response.ok) { const error = await response.json().catch(() => ({ message: "Export failed." })) as { message?: string }; throw new Error(error.message || "Export failed."); }
    return response.blob();
  },
  domains: (token: string, storeId: number) => request<Array<{ id: number; hostname: string; status: string }>>(`/my/stores/${storeId}/domains`, { token }),
  addDomain: (token: string, storeId: number, hostname: string, ownership_confirmed: boolean) => request<{ domain: { id: number; hostname: string; status: string }; dns: { type: string; name: string; value: string }; routing: { type: string; name: string; value: string } }>(`/my/stores/${storeId}/domains`, { method: "POST", token, body: JSON.stringify({ hostname, ownership_confirmed }) }),
  verifyDomain: (token: string, storeId: number, domainId: number) => request(`/my/stores/${storeId}/domains/${domainId}/verify`, { method: "POST", token }),
  deleteDomain: (token: string, storeId: number, domainId: number) => request<void>(`/my/stores/${storeId}/domains/${domainId}`, { method: "DELETE", token }),
  domainPartners: () => request<{ enabled: boolean; partners: Array<{ code: "hostinger"|"bluehost"; name: string; url: string }>; disclosure: string; setup_fee: number; domain_limits: { free: number; starter: number } }>("/public/domain-partners", { cache: "no-store" }),
  recordPartnerClick: (token: string, partner: "hostinger"|"bluehost", storeId?: number) => request<{url:string}>("/public/domain-partners/click", { method: "POST", token, body: JSON.stringify({ partner, store_id: storeId, visitor_id: catalogCraftVisitorId() }) }),
  publicStore: (slug: string) => request(`/public/stores/${encodeURIComponent(slug)}`, { cache: "no-store" }),
  favorites: (slug: string) => !catalogCraftVisitorId(`${slug}:favorites-id`,false)?Promise.resolve({product_ids:[] as number[]}):request<{ product_ids: number[] }>(`/public/stores/${encodeURIComponent(slug)}/favorites/status`, {method:"POST", body:JSON.stringify({visitor_id:catalogCraftVisitorId(`${slug}:favorites-id`)}),cache:"no-store"}),
  setFavorite: (slug: string, productId: number, favorite: boolean) => request<{favorite:boolean;count:number}>(`/public/stores/${encodeURIComponent(slug)}/products/${productId}/favorite`, {method:"PUT",body:JSON.stringify({visitor_id:catalogCraftVisitorId(`${slug}:favorites-id`),favorite})}),
  createBackup: (token: string, storeId: number) => request(`/my/stores/${storeId}/backups`, { method: "POST", token }),
  listBackups: (token: string, storeId: number) => request(`/my/stores/${storeId}/backups`, { token }),
  adminOverview: (token: string) => request<Record<string, number>>("/admin/overview", { token }),
  adminUsers: (token: string, search = "", page = 1) => request<{ data: Array<Record<string, unknown>>; current_page: number; last_page: number }>(`/admin/users?search=${encodeURIComponent(search)}&page=${page}`, { token }),
  adminStores: (token: string, page = 1) => request<{ data: Array<Record<string, unknown>>; current_page: number; last_page: number }>(`/admin/stores?page=${page}`, { token }),
  setUserStatus: (token: string, userId: number, account_status: "active" | "suspended") => request(`/admin/users/${userId}/status`, { method: "PATCH", token, body: JSON.stringify({ account_status }) }),
  setStorePlan: (token: string, storeId: number, plan: "free" | "starter") => request(`/admin/stores/${storeId}/plan`, { method: "PATCH", token, body: JSON.stringify({ plan }) }),
  adminPromotions: (token: string) => request<Array<Record<string, unknown>>>("/admin/promotions", { token }),
  adminPlans: (token: string) => request<Array<{ code: "free" | "starter"; name: string; images_per_product: number; product_limit: number; amount_centavos: number; features: Record<string, boolean> }>>("/admin/plans", { token }),
  updateAdminPlan: (token: string, plan: "free" | "starter", body: { images_per_product?: number; product_limit?: number; amount_centavos?: number; features?: Record<string, boolean> }) => request<{ code: "free" | "starter"; name: string; images_per_product: number; product_limit: number; amount_centavos: number; features: Record<string, boolean> }>(`/admin/plans/${plan}`, { method: "PATCH", token, body: JSON.stringify(body) }),
  updatePromotion: (token: string, promotionId: number, body: { is_active: boolean; sale_amount_centavos?: number }) => request(`/admin/promotions/${promotionId}`, { method: "PATCH", token, body: JSON.stringify(body) }),
  adminInvoices: (token: string) => request<{ data: Array<Record<string, unknown>> }>("/admin/invoices", { token }),
  adminEmailRecipients: (token: string, expiring = false) => request<EmailStore[]>(`/admin/email-recipients${expiring ? "?expiring=1" : ""}`, { token, cache: "no-store" }),
  adminCampaigns: (token: string, page = 1) => request<{ data: EmailCampaign[]; current_page: number; last_page: number; limits: EmailCampaignLimits }>(`/admin/email-campaigns?page=${page}`, { token, cache: "no-store" }),
  adminCampaign: (token: string, id: number, page = 1) => request<{ data: EmailCampaignRecipient[]; current_page: number; last_page: number }>(`/admin/email-campaigns/${id}?page=${page}`, { token, cache: "no-store" }),
  retryOwnerCampaign: (token: string, id: number) => request<{ message: string }>(`/admin/email-campaigns/${id}/retry`, { method: "POST", token }),
  testOwnerCampaign: (token: string, body: { email: string; store_id: number | null; subject: string; body: string }) => request<{ message: string }>("/admin/email-campaigns/test", { method: "POST", token, body: JSON.stringify(body) }),
  sendOwnerCampaign: (token: string, body: { store_ids: number[]; subject: string; body: string }) => request<{ message: string; campaign_id: number; recipient_count: number }>("/admin/email-campaigns", { method: "POST", token, body: JSON.stringify(body) }),
  adminDomainPartnerSettings: (token:string) => request<Record<string,string>>("/admin/domain-partner-settings",{token}),
  updateAdminDomainPartnerSettings: (token:string,body:Record<string,unknown>) => request<Record<string,string>>("/admin/domain-partner-settings",{method:"PUT",token,body:JSON.stringify(body)}),
};

export const storefrontPolicyApi = {
  publicDefaults: ()=>request<import('./storefront-policies').PolicySnapshot>('/public/storefront-policy-defaults',{cache:'no-store'}),
  public: (slug:string)=>request<import('./storefront-policies').PolicySnapshot>(`/public/stores/${encodeURIComponent(slug)}/policies`,{cache:'no-store'}),
  show: (token:string,id:number,admin=false)=>request<import('./storefront-policies').PolicyProfile>(`${admin?'/admin/stores':'/my/stores'}/${id}/policies`,{token,cache:'no-store'}),
  draft: (token:string,id:number,body:unknown,admin=false)=>request<import('./storefront-policies').PolicyProfile>(`${admin?'/admin/stores':'/my/stores'}/${id}/policies/draft`,{token,method:'PUT',body:JSON.stringify(body)}),
  publish: (token:string,id:number,lock_version:number,admin=false)=>request<import('./storefront-policies').PolicyProfile>(`${admin?'/admin/stores':'/my/stores'}/${id}/policies/publish`,{token,method:'POST',body:JSON.stringify({lock_version})}),
  permission: (token:string,id:number,lock_version:number,owner_can_edit:boolean)=>request<import('./storefront-policies').PolicyProfile>(`/admin/stores/${id}/policies/permission`,{token,method:'PATCH',body:JSON.stringify({lock_version,owner_can_edit})}),
  history: (token:string,id:number,version:number,admin=false)=>request<import('./storefront-policies').PolicySnapshot>(`${admin?'/admin/stores':'/my/stores'}/${id}/policies/history/${version}`,{token,cache:'no-store'}),
  stores: (token:string,page:number,search:string)=>request<{data:Array<{id:number;name:string;plan:string;slug:string;owner_can_edit:boolean|number|null}>;current_page:number;last_page:number;total:number}>(`/admin/storefront-policies?page=${page}&search=${encodeURIComponent(search)}`,{token,cache:'no-store'}),
  defaults: (token:string)=>request<import('./storefront-policies').PolicyDefaults>('/admin/storefront-policies/defaults',{token,cache:'no-store'}),
  saveDefaults: (token:string,body:import('./storefront-policies').PolicyDefaults)=>request<import('./storefront-policies').PolicyDefaults>('/admin/storefront-policies/defaults',{token,method:'PUT',body:JSON.stringify(body)}),
};
