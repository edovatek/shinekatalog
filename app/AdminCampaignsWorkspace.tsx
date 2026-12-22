"use client";
import {useCallback,useEffect,useMemo,useRef,useState} from "react";
import {toast} from "sonner";
import {catalogCraftApi,type EmailCampaign,type EmailCampaignLimits,type EmailCampaignRecipient,type EmailStore} from "../lib/shinekatalog-api";
import "./admin-campaigns.css";

const DAY=86400000;
const eligible=(store:EmailStore)=>Boolean(store.owner?.email_verified_at)&&store.owner?.account_status==="active";
const expiry=(store:EmailStore)=>store.subscription?.renews_at?new Date(store.subscription.renews_at):null;
const longDate=(date:Date)=>date.toLocaleDateString("en-US",{year:"numeric",month:"long",day:"numeric"});
const fill=(text:string,store?:EmailStore)=>{
  const ends=store?expiry(store):new Date(Date.now()+30*DAY);
  const values:Record<string,string>={"{owner_name}":store?.owner?.name||"Sample Owner","{store_name}":store?.name||"Sample Store","{plan_name}":store?store.plan.charAt(0).toUpperCase()+store.plan.slice(1):"Starter","{expiry_date}":ends?longDate(ends):"not currently scheduled"};
  return text.replace(/\{(owner_name|store_name|plan_name|expiry_date)\}/g,key=>values[key]);
};
const duration=(count:number,limits:EmailCampaignLimits)=>{
  if(count>limits.per_day)return `about ${Math.ceil(count/limits.per_day)} days`;
  const minutes=Math.ceil(count/limits.per_minute);
  return minutes<60?`about ${minutes} minute${minutes===1?"":"s"}`:`about ${(minutes/60).toFixed(1).replace(".0","")} hour${minutes===60?"":"s"}`;
};
const statusOf=(item:EmailCampaign)=>item.queued_count?(item.stalled?"Waiting":"Sending"):item.failed_count?"Finished with failures":"Sent";

export default function AdminCampaignsWorkspace({token,ownEmail}:{token:string;ownEmail:string}) {
  const [stores,setStores]=useState<EmailStore[]|null>(null),[campaigns,setCampaigns]=useState<EmailCampaign[]>([]),[page,setPage]=useState(1),[lastPage,setLastPage]=useState(1);
  const [limits,setLimits]=useState<EmailCampaignLimits>({per_campaign:500,per_minute:3,per_day:500});
  const [search,setSearch]=useState(""),[group,setGroup]=useState("all"),[selected,setSelected]=useState<Set<number>>(new Set());
  const [subject,setSubject]=useState("A friendly reminder about your {store_name} plan");
  const [body,setBody]=useState("Hi {owner_name},\n\nThank you for being part of the ShineKatalog community. Your {plan_name} plan for {store_name} is scheduled to expire on {expiry_date}. We would love for you to stay and keep your katalog shining.\n\nPlease sign in to review your plan or contact our support team if you need help.\n\nWarm regards,\nThe ShineKatalog Team");
  const [testEmail,setTestEmail]=useState(ownEmail),[busy,setBusy]=useState<""|"test"|"send"|"retry">(""),[confirming,setConfirming]=useState(false);
  const [open,setOpen]=useState<number|null>(null),[details,setDetails]=useState<{data:EmailCampaignRecipient[];current_page:number;last_page:number}|null>(null);
  const confirmButton=useRef<HTMLButtonElement>(null),[now]=useState(()=>Date.now());

  const loadStores=useCallback(async()=>{try{setStores(await catalogCraftApi.adminEmailRecipients(token))}catch(error){setStores([]);toast.error((error as Error).message)}},[token]);
  const loadCampaigns=useCallback(async(target:number)=>{const result=await catalogCraftApi.adminCampaigns(token,target);setCampaigns(result.data);setPage(result.current_page);setLastPage(result.last_page);setLimits(result.limits)},[token]);
  useEffect(()=>{void loadStores();loadCampaigns(1).catch(error=>toast.error((error as Error).message))},[loadStores,loadCampaigns]);
  const sending=campaigns.some(item=>item.queued_count>0);
  useEffect(()=>{if(!sending)return;const timer=window.setInterval(()=>{if(document.visibilityState==="visible")void loadCampaigns(page).catch(()=>{})},15000);return()=>window.clearInterval(timer)},[sending,page,loadCampaigns]);
  useEffect(()=>{if(!confirming)return;confirmButton.current?.focus();const onKey=(event:KeyboardEvent)=>{if(event.key==="Escape")setConfirming(false)};document.addEventListener("keydown",onKey);return()=>document.removeEventListener("keydown",onKey)},[confirming]);

  const shown=useMemo(()=>{
    const term=search.trim().toLowerCase();
    return (stores||[]).filter(store=>{
      const ends=expiry(store)?.getTime();
      if(group==="expiring"&&!(ends&&ends>=now&&ends<=now+30*DAY))return false;
      if((group==="free"||group==="starter")&&store.plan!==group)return false;
      if(group==="new"&&store.last_campaign_at)return false;
      return !term||`${store.name} ${store.owner?.name||""} ${store.owner?.email||""}`.toLowerCase().includes(term);
    }).sort((a,b)=>Number(eligible(b))-Number(eligible(a))||String(a.last_campaign_at||"").localeCompare(String(b.last_campaign_at||"")));
  },[stores,search,group,now]);
  const selectable=shown.filter(eligible);
  const chosen=useMemo(()=>(stores||[]).filter(store=>selected.has(store.id)),[stores,selected]);
  const owners=new Set(chosen.map(store=>store.owner?.id)).size;
  const allShown=selectable.length>0&&selectable.every(store=>selected.has(store.id));
  const tooMany=owners>limits.per_campaign;
  const ready=owners>0&&!tooMany&&Boolean(subject.trim()&&body.trim());
  const toggleShown=()=>setSelected(current=>{const next=new Set(current);selectable.forEach(store=>allShown?next.delete(store.id):next.add(store.id));return next});
  const pickFirst=()=>{const ids=new Set<number>(),people=new Set<number>();for(const store of selectable){const id=store.owner!.id;if(!people.has(id)&&people.size>=limits.per_campaign)continue;people.add(id);ids.add(store.id)}setSelected(ids)};

  const sendTest=async()=>{setBusy("test");try{toast.success((await catalogCraftApi.testOwnerCampaign(token,{email:testEmail.trim(),store_id:chosen[0]?.id??null,subject,body})).message)}catch(error){toast.error((error as Error).message)}finally{setBusy("")}};
  const send=async()=>{setBusy("send");try{toast.success((await catalogCraftApi.sendOwnerCampaign(token,{store_ids:[...selected],subject,body})).message);setSelected(new Set());setConfirming(false);await Promise.all([loadCampaigns(1),loadStores()])}catch(error){toast.error((error as Error).message)}finally{setBusy("")}};
  const loadDetails=async(id:number,target=1)=>{try{setDetails(await catalogCraftApi.adminCampaign(token,id,target))}catch(error){toast.error((error as Error).message)}};
  const toggleDetails=(id:number)=>{setDetails(null);if(open===id)return setOpen(null);setOpen(id);void loadDetails(id)};
  const retry=async(id:number)=>{setBusy("retry");try{toast.success((await catalogCraftApi.retryOwnerCampaign(token,id)).message);await Promise.all([loadCampaigns(page),open===id?loadDetails(id):null])}catch(error){toast.error((error as Error).message)}finally{setBusy("")}};

  return <div className="campaigns">
    <section className="admin-panel"><header><div><h2>1. Choose store owners</h2><span>Each owner gets one email, even with several stores. Owners must have a verified email and an active account.</span></div></header>
      <div className="campaign-filters"><label><span className="sr-only">Search store owners</span><input type="search" value={search} onChange={event=>setSearch(event.target.value)} placeholder="Search name, email or store"/></label><label><span className="sr-only">Filter store owners</span><select value={group} onChange={event=>setGroup(event.target.value)}><option value="all">All store owners</option><option value="expiring">Plan ends in 30 days</option><option value="new">Never emailed</option><option value="starter">Starter plan</option><option value="free">Free plan</option></select></label></div>
      <div className="campaign-selection"><label><input type="checkbox" checked={allShown} disabled={!selectable.length} onChange={toggleShown}/>Select all shown ({selectable.length})</label><span aria-live="polite"><b>{owners}</b> owner{owners===1?"":"s"} selected</span>{selected.size>0&&<button type="button" onClick={()=>setSelected(new Set())}>Clear</button>}</div>
      {tooMany&&<div className="campaign-warning" role="alert"><p>A campaign can have up to {limits.per_campaign} owners, and you selected {owners}. Send the first {limits.per_campaign} now, then use the “Never emailed” filter for the rest.</p><button type="button" onClick={pickFirst}>Select first {limits.per_campaign}</button></div>}
      <div className="campaign-list">{stores===null?<p>Loading store owners…</p>:!shown.length?<p>No store owners match.</p>:shown.slice(0,200).map(store=>{const ok=eligible(store),ends=expiry(store);return <label key={store.id} className={ok?"":"unavailable"}><input type="checkbox" disabled={!ok} checked={selected.has(store.id)} onChange={event=>setSelected(current=>{const next=new Set(current);if(event.target.checked)next.add(store.id);else next.delete(store.id);return next})}/><span><b>{store.owner?.name||"No owner"}</b><small>{store.owner?.email} · {store.name}</small></span><em>{!ok?(store.owner?.account_status!=="active"?"Account suspended":"Email not verified"):<>{ends?`Plan ends ${ends.toLocaleDateString()}`:`${store.plan==="starter"?"Starter":"Free"} plan`}<small>{store.last_campaign_at?`Last emailed ${new Date(store.last_campaign_at).toLocaleDateString()}`:"Never emailed"}</small></>}</em></label>})}{shown.length>200&&<p>Showing the first 200 of {shown.length}. “Select all shown” includes all {selectable.length} who can be emailed. Search to find someone.</p>}</div>
    </section>

    <section className="admin-panel"><header><div><h2>2. Write your message</h2><span>Use {"{owner_name}, {store_name}, {plan_name} and {expiry_date}"} to fill in each owner’s details.</span></div></header>
      <div className="campaign-message"><div className="campaign-fields"><label>Subject<input value={subject} maxLength={180} onChange={event=>setSubject(event.target.value)}/></label><label>Message<textarea value={body} maxLength={10000} onChange={event=>setBody(event.target.value)}/></label></div>
        <div className="campaign-preview"><small>Preview for {chosen[0]?.owner?.name||"a sample owner"}</small><article><b>{fill(subject,chosen[0])||"No subject"}</b><p>{fill(body,chosen[0])}</p></article></div></div>
      <form className="campaign-test" onSubmit={event=>{event.preventDefault();void sendTest()}}><label>Send a test to<input type="email" required value={testEmail} onChange={event=>setTestEmail(event.target.value)}/></label><button disabled={busy!==""||!subject.trim()||!body.trim()}>{busy==="test"?"Sending…":"Send test email"}</button></form>
    </section>

    <section className="admin-panel campaign-send"><div><h2>3. Review and send</h2><span>{!owners?"Select at least one store owner to continue.":tooMany?`Reduce your selection to ${limits.per_campaign} owners or fewer.`:`${owners} email${owners===1?"":"s"}, ${duration(owners,limits)} to send. Limit: ${limits.per_minute} a minute and ${limits.per_day} a day.`}</span></div><button type="button" className="campaign-primary" disabled={!ready||busy!==""} onClick={()=>setConfirming(true)}>Review and send</button></section>

    <section className="admin-panel"><header><div><h2>Sent campaigns</h2><span>See what was delivered to the mail server, and retry anything that failed.</span></div><button type="button" onClick={()=>void loadCampaigns(page).catch(error=>toast.error((error as Error).message))}>Refresh</button></header>
      {!campaigns.length?<p className="campaign-empty">No campaigns yet. They will appear here after you send one.</p>:<div className="campaign-history">{campaigns.map(item=><article key={item.id}><div className="campaign-row"><div><b>{item.subject}</b><small>{new Date(item.created_at).toLocaleString()} · {item.recipient_count} recipient{item.recipient_count===1?"":"s"}</small></div><span className={`campaign-status ${item.stalled?"waiting":item.queued_count?"sending":item.failed_count?"failed":"sent"}`}>{statusOf(item)}</span></div>
        <div className="campaign-progress" role="img" aria-label={`${item.sent_count} sent, ${item.failed_count} failed, ${item.queued_count} waiting`}><i className="sent" style={{flexGrow:item.sent_count}}/><i className="failed" style={{flexGrow:item.failed_count}}/><i style={{flexGrow:item.queued_count}}/></div>
        <div className="campaign-row"><small>{item.sent_count} sent · {item.failed_count} failed · {item.queued_count} waiting</small><div className="campaign-actions">{item.failed_count>0&&<button type="button" disabled={busy!==""} onClick={()=>void retry(item.id)}>Retry {item.failed_count} failed</button>}<button type="button" aria-expanded={open===item.id} onClick={()=>toggleDetails(item.id)}>{open===item.id?"Hide details":"Details"}</button></div></div>
        {item.stalled&&<p className="campaign-note">Nothing has been sent for over 5 minutes. Check that the queue worker is running. If today’s limit of {limits.per_day} was reached, sending continues by itself later.</p>}
        {open===item.id&&(details?<div className="campaign-details"><ul>{details.data.map(row=><li key={row.id}><span><b>{row.user?.name||"Owner"}</b><small>{row.email} · {row.store?.name}</small>{row.error&&<small className="campaign-error">{row.error}</small>}</span><em>{row.status==="sent"&&row.sent_at?`Sent ${new Date(row.sent_at).toLocaleString()}`:row.status==="failed"?"Failed":"Waiting"}</em></li>)}</ul>{details.last_page>1&&<nav aria-label="Recipient pages"><button type="button" disabled={details.current_page<=1} onClick={()=>void loadDetails(item.id,details.current_page-1)}>Previous</button><span>Page {details.current_page} of {details.last_page}</span><button type="button" disabled={details.current_page>=details.last_page} onClick={()=>void loadDetails(item.id,details.current_page+1)}>Next</button></nav>}</div>:<p className="campaign-empty">Loading details…</p>)}</article>)}</div>}
      {lastPage>1&&<nav className="campaign-pages" aria-label="Campaign pages"><button type="button" disabled={page<=1} onClick={()=>void loadCampaigns(page-1)}>Previous</button><span>Page {page} of {lastPage}</span><button type="button" disabled={page>=lastPage} onClick={()=>void loadCampaigns(page+1)}>Next</button></nav>}
    </section>

    {confirming&&<div className="campaign-backdrop" onClick={event=>{if(event.target===event.currentTarget&&busy==="")setConfirming(false)}}><section role="dialog" aria-modal="true" aria-labelledby="campaign-confirm-title"><h2 id="campaign-confirm-title">Send to {owners} store owner{owners===1?"":"s"}?</h2><dl><dt>Subject</dt><dd>{fill(subject,chosen[0])}</dd><dt>First recipients</dt><dd>{[...new Set(chosen.map(store=>store.owner?.email))].slice(0,3).join(", ")}{owners>3?` and ${owners-3} more`:""}</dd><dt>Time to send</dt><dd>{duration(owners,limits)}, while the queue worker is running</dd></dl><p>Emails can’t be taken back once they are sent.</p><div><button type="button" disabled={busy!==""} onClick={()=>setConfirming(false)}>Cancel</button><button type="button" ref={confirmButton} className="campaign-primary" disabled={busy!==""} onClick={()=>void send()}>{busy==="send"?"Queueing…":`Send ${owners} email${owners===1?"":"s"}`}</button></div></section></div>}
  </div>;
}
