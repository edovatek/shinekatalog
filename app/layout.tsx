import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "ShineKatalog AI — Build Your Product Catalog Free",
  description: "Create a branded online product catalog in seconds, then manage every product from one simple studio.",
  icons: {
    icon: "/favicon.svg",
    shortcut: "/favicon.svg",
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body className="antialiased">{children}</body>
    </html>
  );
}
