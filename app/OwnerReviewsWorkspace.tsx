"use client";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { catalogCraftApi } from "../lib/shinekatalog-api";

type Review = {id:number;status:string;email_verified_at:string|null;customer_name:string;rating:number;comment:string|null;owner_reply:string|null;product?:{name:string}};
type ReviewPage = {data:Review[];current_page:number;last_page:number;total:number};
type Filter = "pending"|"approved"|"hidden"|"spam"|"all";
export default function OwnerReviewsWorkspace({token,storeId,onUpdated,canModerate=true}:{token:string;storeId:number;onUpdated:()=>Promise<void>;canModerate?:boolean}) {
  const [filter,setFilter]=useState<Filter>("pending");
  const [page,setPage]=useState(1);
  const [list,setList]=useState<ReviewPage>({data:[],current_page:1,last_page:1,total:0});
  const [busy,setBusy]=useState<number|null>(null);
  const [error,setError]=useState("");
  const load=async()=>{try{setList(await catalogCraftApi.ownerReviews(token,storeId,undefined,filter,page) as ReviewPage);setError("")}catch(e){setError((e as Error).message)}};
  useEffect(()=>{void load()},[token,storeId,filter,page]);
  const moderate=async(id:number,body:{status?:"approved"|"hidden"|"spam";owner_reply?:string|null})=>{setBusy(id);try{await catalogCraftApi.moderateReview(token,storeId,id,body);await Promise.all([load(),onUpdated()]);toast.success(body.status?`Review ${body.status}.`:"Public reply saved.")}catch(e){toast.error((e as Error).message)}finally{setBusy(null)}};
  return <section className="owner-review-page"><header><div><p>TRUST & MODERATION</p><h2>Ratings & reviews</h2><span>Only customer-verified reviews can be approved. Customer email addresses remain private.</span></div><button type="button" onClick={()=>void load()}>Refresh reviews</button></header>
    <div className="owner-review-filters" role="group" aria-label="Filter reviews">{(["pending","approved","hidden","spam","all"] as const).map(value=><button type="button" key={value} className={filter===value?"selected":""} onClick={()=>{setFilter(value);setPage(1)}}>{value==="pending"?"Needs approval":value.charAt(0).toUpperCase()+value.slice(1)}</button>)}</div>
    {error&&<p role="alert">{error}</p>}{!canModerate&&<p className="review-readonly-note">You have view-only access to customer reviews.</p>}<div className="owner-review-list">{list.data.length?list.data.map(review=><article key={review.id} className={`owner-review ${review.status}`}><header><span><b>{review.product?.name||"Product"}</b><small>{review.customer_name} · {review.rating}/5 stars · {review.email_verified_at?"Email verified":"Waiting for customer email confirmation"}</small></span><i>{review.status}</i></header>{review.comment&&<p>{review.comment}</p>}{canModerate&&<><form onSubmit={e=>{e.preventDefault();void moderate(review.id,{owner_reply:String(new FormData(e.currentTarget).get("ownerReply")||"")||null})}}><label>Public response<textarea name="ownerReply" maxLength={1000} defaultValue={review.owner_reply||""} placeholder="Thank the customer or clarify product details."/></label><button disabled={busy===review.id}>Save reply</button></form><div className="owner-review-actions">{(["approved","hidden","spam"] as const).map(status=><button type="button" key={status} disabled={busy===review.id||review.status===status||(status==="approved"&&!review.email_verified_at)} onClick={()=>void moderate(review.id,{status})}>{status==="approved"?"Approve":status==="hidden"?"Hide":"Mark spam"}</button>)}</div></>}</article>):<div className="owner-review-empty"><b>{filter==="pending"?"No verified reviews awaiting approval":"No reviews in this view"}</b><p>New verified reviews will appear here.</p></div>}</div><nav className="owner-review-pages" aria-label="Review pages"><button type="button" disabled={page<=1} onClick={()=>setPage(page-1)}>← Previous</button><span>Page {list.current_page} of {Math.max(1,list.last_page)} · {list.total} reviews</span><button type="button" disabled={page>=list.last_page} onClick={()=>setPage(page+1)}>Next →</button></nav>
  </section>;
}
