import { useEffect, useRef } from "react";

/** Runs a quiet refresh while the page is visible, waiting for each run to finish before the next. */
export function usePoll(work:()=>Promise<unknown>,ms=20000) {
  const latest=useRef(work);
  useEffect(()=>{latest.current=work});
  useEffect(()=>{
    let active=true;let timer:ReturnType<typeof setTimeout>;
    const next=()=>{timer=setTimeout(async()=>{if(document.visibilityState==="visible"){try{await latest.current()}catch{/* the next run tries again */}}if(active)next()},ms)};
    next();
    return()=>{active=false;clearTimeout(timer)};
  },[ms]);
}
