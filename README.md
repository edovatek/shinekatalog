# ShineKatalog AI frontend

This is the Vinext/Vite storefront generator and owner dashboard. A guest enters a store name and receives a temporary preview with twelve suggested categories and six sample products. Choosing **Continue to publish** starts verified owner registration; Laravel creates the permanent draft only after the email link is confirmed.

## Run locally

1. Use Node.js 22 and pnpm.
2. Copy `.env.example` to `.env.local` and confirm the Laravel API URL.
3. Run `pnpm install`.
4. Run `node scripts/run-framework.mjs dev --host 0.0.0.0`.
5. Open `http://localhost:5173`.

Guest previews use IndexedDB only as temporary interface state. After verification, Laravel is the source of truth for stores, products, categories, settings, plan limits, analytics, and publishing. Free includes up to nine products, three images per product, and one connection for a domain the owner purchases or already owns; Starter includes 50 products, five images per product, and up to three connected domains. ShineKatalog does not include domain registration or renewal. Categories are unlimited in both plans.

Published product dialogs include detailed descriptions, highlights, availability, variations, related items, and email-verified customer ratings. Owners moderate reviews and can control ratings and comment visibility for each product from the dashboard.

The public analytics client stores one anonymous UUID in browser `localStorage`, debounces rapid clicks, and sends it to Laravel for keyed hashing and server-side deduplication. No raw visitor identity or IP address is stored as the analytics identifier.
