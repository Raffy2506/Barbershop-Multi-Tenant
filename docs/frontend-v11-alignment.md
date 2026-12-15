# Cutlane — frontend alignment to approved v11

This revision updates the actual Laravel/Inertia/Svelte source. It does not replace the application with a static HTML prototype. Controllers, API routes, authorization, database migrations, seeders, existing SQLite database, and tests are unchanged from the submitted archive.

## Changes
- White search-first homepage, panorama photography/parallax, service directory, editorial reservation example, how-to and closing section restored from the v11 design reference.
- Public navbar: separate half-screen Barbershop and Layanan menus, mobile navigation, close on exit/Escape, automatic hide during pinned gallery. Navigation points to real pages/filters.
- Full viewport gallery: vertical scrolling maps to horizontal movement; sticky stage starts at viewport top. Uses live tenant names, catalog services/branches and prices (minimum only when all service pages are present). With fewer than two tenants, reduced motion, or insufficient viewport height, the pin is disabled.
- Public catalog: name, location and service filters on current API page. Catalog detail requests are batched; unavailable detail data is reported when filtering. Service aliases cover common Indonesian/English names, but are not a global search index.
- Customer workspace: personalized greeting, search, live reservation ticket, scrollable tenant rail, service shortcuts and history. Booking and payment logic remains unchanged.
- Admin/partner/barber: consistent sharp sidebar icons, data tables and status/agenda summaries from existing API results. Aggregates are explicitly scoped to the page returned by the backend.
- Local Fontsource packages are already in package.json and imported in app.ts. Removed redundant Bunny font downloads in vite.config.ts and @fonts in Blade; use the actual variable font-family name. This addresses the previously observed laravel:fonts network-fetch failure path, not every possible build error.

## Install / apply

Recommended: apply `cutlane-frontend-patch.zip` over the original project root (paths start with resources/, vite.config.ts, docs/). Preserve the existing .env, APP_KEY, database and vendor directory. Or extract the complete source archive, copy the original .env and any private storage assets into it, then install dependencies. The complete archive includes the submitted SQLite DB unchanged but intentionally excludes .env, runtime logs/session caches, and the stale public/build. Do not regenerate APP_KEY or seed the existing DB merely to update the UI.

Use the Node version required by the locked Vite Plus package (Node >=22.18 in the 22.x line, or >=24.11 in the 24.x line; recommend Node 24 LTS as applicable), PHP and Composer as required by composer.json. From the project root:

```sh
composer install
npm ci
php artisan optimize:clear
npm run build
npm run types:check
php artisan serve
```

For a project already configured with Composer/vendor and node_modules, reinstall only if needed. Remove stale public/build before building if applying the patch and do not use the old manifest. Do not delete the database. Start scheduler separately as specified in README if testing reservation hold expiry.

## Verification and limitations
- Svelte compiler 5.48.0 available in the authoring environment: all 24 Cutlane page/component files compiled individually, zero errors and zero warnings. This is not the locked Svelte version, full build or TypeScript type-check.
- Compared original ZIP contents: no changes to app/, routes/, config/, database/ or tests/.
- npm registry DNS unavailable, Composer/vendor absent, Node below locked version. Chromium denied local/mocked-origin navigation (ERR_BLOCKED_BY_ADMINISTRATOR). No end-to-end runtime or screenshot verification was completed. Rebuild and test with actual dependencies before deployment.
- Hero/editorial photographs are illustrative external Unsplash URLs from the design reference, not images of actual tenants. Network failures use a simple fallback. Existing tenant API has no image URL; tenant artwork is typographic using real tenant names instead of fabricated venue photos. If actual photos are wanted, add tenant asset storage and API fields separately.
- Homepage displays up to six real active tenants, customer discovery up to eight. Catalog filters operate on the current API page. Full search would need server-side query support. Prices are displayed only if the complete service list is available.
- DOKU/QRIS, webhook and payment confirmation are not added or changed. The submitted backend has no online payment flow; do not treat this frontend as payment-ready.
