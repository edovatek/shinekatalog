export type PolicyKey = 'terms' | 'privacy' | 'cookies';
export type PolicyBlock = {type:'paragraph'|'heading'|'subheading'|'bullet'|'numbered';line_spacing:number;runs:Array<{text:string;bold:boolean}>};
export type PolicyDocuments = Record<PolicyKey,PolicyBlock[]>;
export type PolicySnapshot = {version:number;published_at:string;template_revision:number;core_documents:PolicyDocuments;documents:PolicyDocuments;privacy_contact_email?:string;store_name?:string};
export type PolicyProfile = {store_id:number;store_name:string;plan:string;owner_can_edit:boolean;lock_version:number;published:PolicySnapshot;draft:PolicySnapshot|null;privacy_contact_email:string;inquiry_retention_days?:number;history:Array<{version:number;created_at:string;actor_id:number|null}>};
export type PolicyDefaults = {revision:number;core_documents:PolicyDocuments;documents:PolicyDocuments};
export const policyTitles:Record<PolicyKey,string>={terms:'Terms & Conditions',privacy:'Privacy Notice',cookies:'Cookie Notice'};
export type CookieChoices={analytics:boolean;external_media:boolean;recorded_at:number};
const runtimeChoices=new Map<string,CookieChoices>();
const preferenceKey=(slug:string)=>`shinekatalog:${slug}:cookie-choices:v1`;
export function readCookieChoices(slug:string):CookieChoices|null{
  if(typeof window==='undefined')return null;
  const runtime=runtimeChoices.get(slug);if(runtime&&Date.now()-runtime.recorded_at<=180*86400000)return runtime;
  try{const raw=localStorage.getItem(preferenceKey(slug));if(!raw)return null;const data=JSON.parse(raw);if(typeof data.analytics!=='boolean'||typeof data.external_media!=='boolean'||typeof data.recorded_at!=='number'||Date.now()-data.recorded_at>180*86400000)return null;runtimeChoices.set(slug,data);return data;}catch{return null;}
}
export function saveCookieChoices(slug:string,analytics:boolean,external_media:boolean):CookieChoices{
  const choices={analytics,external_media,recorded_at:Date.now()};runtimeChoices.set(slug,choices);
  try{localStorage.setItem(preferenceKey(slug),JSON.stringify(choices));if(!analytics)localStorage.removeItem(`shinekatalog:${slug}:analytics-id`);}catch{/* The choices still apply to this page if storage is disabled. */}
  window.dispatchEvent(new CustomEvent('shinekatalog-cookie-choice',{detail:{slug,choices}}));return choices;
}

if(typeof window!== 'undefined')window.addEventListener('storage',event=>{
  if(!event.key){const slugs=Array.from(runtimeChoices.keys());runtimeChoices.clear();for(const slug of slugs)window.dispatchEvent(new CustomEvent('shinekatalog-cookie-choice',{detail:{slug,choices:{analytics:false,external_media:false}}}));return;}
  const match=event.key.match(/^shinekatalog:(.+):cookie-choices:v1$/);
  if(!match)return;const slug=match[1];runtimeChoices.delete(slug);
  const choices=readCookieChoices(slug);
  window.dispatchEvent(new CustomEvent('shinekatalog-cookie-choice',{detail:{slug,choices:choices||{analytics:false,external_media:false}}}));
});
