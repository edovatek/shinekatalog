"use client";
import {useEffect,useRef,useState} from 'react';
import {Bold,List,ListOrdered} from 'lucide-react';
import type {PolicyBlock} from '../lib/storefront-policies';
const escape=(s:string)=>s.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
function blocksHtml(blocks:PolicyBlock[]):string{
  let html='',list='';
  for(const b of blocks){const next=b.type==='bullet'?'ul':b.type==='numbered'?'ol':'';if(list&&next!==list){html+=`</${list}>`;list='';}if(next&&!list){html+=`<${next}>`;list=next;}const tag=next?'li':b.type==='heading'?'h2':b.type==='subheading'?'h3':'p';html+=`<${tag} style="line-height:${Number(b.line_spacing)}">${b.runs.map(r=>r.bold?`<strong>${escape(r.text)}</strong>`:escape(r.text)).join('')}</${tag}>`;}
  return html+(list?`</${list}>`:'');
}
function readBlocks(root:HTMLElement):PolicyBlock[]{
  const blocks:PolicyBlock[]=[];
  function parse(el:Node,parentType:PolicyBlock['type']='paragraph'){
    if(el.nodeType===Node.TEXT_NODE){if(el.textContent?.trim())blocks.push({type:'paragraph',line_spacing:1.5,runs:[{text:el.textContent,bold:false}]});return;}
    if(!(el instanceof HTMLElement))return;
    if(el.tagName==='UL'||el.tagName==='OL'){Array.from(el.childNodes).forEach(n=>parse(n,el.tagName==='UL'?'bullet':'numbered'));return;}
    const type=el.tagName==='LI'?parentType:el.tagName==='H2'?'heading':el.tagName==='H3'?'subheading':'paragraph';
    if(el.tagName==='DIV'&&el.querySelector('p,h2,h3,ul,ol,div')){Array.from(el.childNodes).forEach(n=>parse(n,parentType));return;}
    const runs:PolicyBlock['runs']=[];
    function walk(node:Node,bold=false){if(node.nodeType===Node.TEXT_NODE&&node.textContent){const last=runs.at(-1);if(last&&last.bold===bold)last.text+=node.textContent;else runs.push({text:node.textContent,bold});return;}if(node instanceof HTMLElement){if(node.tagName==='BR'){const last=runs.at(-1);if(last)last.text+='\n';return;}Array.from(node.childNodes).forEach(n=>walk(n,bold||node.tagName==='B'||node.tagName==='STRONG'||Number(node.style.fontWeight)>=600));}}
    walk(el);if(runs.some(r=>r.text.trim()))blocks.push({type,line_spacing:Math.min(3,Math.max(1,parseFloat(el.style.lineHeight)||1.5)),runs});
  }
  Array.from(root.childNodes).forEach(n=>parse(n));return blocks.length?blocks:[{type:'paragraph',line_spacing:1.5,runs:[{text:' ',bold:false}]}];
}
export default function PolicyRichEditor({value,onChange,readOnly=false,label='Policy content'}:{value:PolicyBlock[];onChange:(value:PolicyBlock[])=>void;readOnly?:boolean;label?:string}){
  const editor=useRef<HTMLDivElement>(null);const selection=useRef<Range|null>(null);const lastHtml=useRef('');const [spacing,setSpacing]=useState('1.5');const [multiple,setMultiple]=useState('1.8');const [scope,setScope]=useState('selection');const [status,setStatus]=useState('');
  useEffect(()=>{const html=blocksHtml(value);if(editor.current&&html!==lastHtml.current){selection.current=null;editor.current.innerHTML=html;lastHtml.current=html;}},[value]);
  useEffect(()=>{const capture=()=>{const s=window.getSelection();if(s?.rangeCount&&editor.current?.contains(s.anchorNode)&&editor.current.contains(s.focusNode))selection.current=s.getRangeAt(0).cloneRange();};document.addEventListener('selectionchange',capture);return()=>document.removeEventListener('selectionchange',capture);},[]);
  const change=()=>{if(editor.current){lastHtml.current=blocksHtml(readBlocks(editor.current));onChange(readBlocks(editor.current));}};
  const command=(name:string,param?:string)=>{editor.current?.focus();if(selection.current){const s=window.getSelection();s?.removeAllRanges();s?.addRange(selection.current);}document.execCommand(name,false,param);change();};
  const apply=()=>{if(!editor.current)return;const amount=Number(spacing==='custom'?multiple:spacing);if(!Number.isFinite(amount)||amount<1||amount>3){setStatus('Choose a value between 1.0 and 3.0.');return;}let blocks=Array.from(editor.current.querySelectorAll<HTMLElement>('p,h2,h3,li,div'));if(scope==='selection'){const range=selection.current;if(!range||!editor.current.contains(range.commonAncestorContainer)){setStatus('Click inside a paragraph or select paragraphs first.');return;}if(range.collapsed){const node=range.startContainer;const block=(node instanceof HTMLElement?node:node.parentElement)?.closest<HTMLElement>('p,h2,h3,li,div');blocks=block&&block!==editor.current?[block]:[];}else blocks=blocks.filter(b=>range.intersectsNode(b));}if(!blocks.length){setStatus('Select a paragraph or use All editable content.');return;}blocks.forEach(b=>b.style.lineHeight=String(amount));change();setStatus(`${amount} line spacing applied.`);};
  return <div className="policy-rich-editor">{!readOnly&&<div className="policy-toolbar" aria-label="Text formatting"><label><span className="policy-sr-only">Text style</span><select defaultValue="p" onChange={e=>command('formatBlock',e.target.value)}><option value="p">Paragraph</option><option value="h2">Heading</option><option value="h3">Subheading</option></select></label><button type="button" onMouseDown={e=>e.preventDefault()} onClick={()=>command('bold')}><Bold/>Bold</button><button type="button" onMouseDown={e=>e.preventDefault()} onClick={()=>command('insertOrderedList')}><ListOrdered/>Numbered</button><button type="button" onMouseDown={e=>e.preventDefault()} onClick={()=>command('insertUnorderedList')}><List/>Bullets</button><div className="policy-spacing"><label>Line spacing<select value={spacing} onChange={e=>setSpacing(e.target.value)}><option value="1">Single · 1.0</option><option value="1.5">1.5 lines</option><option value="2">Double · 2.0</option><option value="custom">Multiple…</option></select></label>{spacing==='custom'&&<label>Multiple<input type="number" min={1} max={3} step={0.1} value={multiple} onChange={e=>setMultiple(e.target.value)}/></label>}<label>Apply to<select value={scope} onChange={e=>setScope(e.target.value)}><option value="selection">Current / selected paragraphs</option><option value="all">All editable content</option></select></label><button type="button" onClick={apply}>Apply spacing</button></div></div>}<div ref={editor} className="policy-editable policy-copy" contentEditable={!readOnly} suppressContentEditableWarning role="textbox" aria-label={label} aria-multiline="true" aria-readonly={readOnly} onInput={change} onPaste={e=>{e.preventDefault();command('insertText',e.clipboardData.getData('text/plain'));}} onDrop={e=>e.preventDefault()}/><small className="policy-editor-status" role="status">{status||(!readOnly?'Select text to format. Paragraph gaps stay separate from line spacing.':'Editing is managed by ShineKatalog support.')}</small></div>;
}
export function PolicyCopy({blocks}:{blocks:PolicyBlock[]}){
  const elements:React.ReactNode[]=[];let list:PolicyBlock[]=[];let listType='';
  const text=(b:PolicyBlock)=>b.runs.map((r,i)=>r.bold?<strong key={i}>{r.text}</strong>:<span key={i}>{r.text}</span>);
  function flush(){if(!list.length)return;const items=list.map((b,i)=><li key={i} style={{lineHeight:b.line_spacing}}>{text(b)}</li>);elements.push(listType==='bullet'?<ul key={elements.length}>{items}</ul>:<ol key={elements.length}>{items}</ol>);list=[];}
  for(const b of blocks){if(b.type==='bullet'||b.type==='numbered'){if(listType!==b.type)flush();listType=b.type;list.push(b);continue;}flush();const style={lineHeight:b.line_spacing};elements.push(b.type==='heading'?<h2 key={elements.length} style={style}>{text(b)}</h2>:b.type==='subheading'?<h3 key={elements.length} style={style}>{text(b)}</h3>:<p key={elements.length} style={style}>{text(b)}</p>);}flush();return <div className="policy-copy">{elements}</div>;
}
