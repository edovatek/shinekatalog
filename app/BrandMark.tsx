import type { SVGProps } from "react";

/** Katalog Grid: three catalog thumbnails beside a clear K. */
export default function BrandMark(props: SVGProps<SVGSVGElement>) {
  return <svg viewBox="0 0 64 64" role="img" aria-label="ShineKatalog" {...props} className={`shine-mark ${props.className||""}`}>
    <rect x="3" y="3" width="58" height="58" rx="16" fill="#592aa8" />
    <rect x="14" y="16" width="9" height="9" rx="2.6" fill="#fff" />
    <rect x="14" y="28" width="9" height="9" rx="2.6" fill="#fff" />
    <rect x="14" y="40" width="9" height="9" rx="2.6" fill="#fff" />
    <path d="M32 17v30M48 18 32 33l17 14" fill="none" stroke="#fff" strokeWidth="5.3" strokeLinecap="round" strokeLinejoin="round" />
  </svg>;
}
