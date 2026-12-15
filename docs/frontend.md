# Cutlane frontend v0.3.0 candidate

Frontend implementation built on the supplied backend v0.2.0, not a separate fake-data SPA. Laravel is responsible for page routes, Inertia for navigation, Svelte 5/TypeScript for UI. Existing Fortify auth, verification, security and settings flows remain. Existing database schema and JSON controllers remain unchanged.

## Run locally

Use Node 24.11+ (the locked Vite Plus package requires Node ^22.18 or ^24.11 or >=26) and PHP 8.4.1+ / Composer / MariaDB. Follow README.md for database and `.env`. For a new disposable local database: `composer install`, `php artisan key:generate`, `php artisan migrate --seed`, `npm ci`, `npm run build`. If an existing DB is used, keep its APP_KEY and do not re-seed production. Start `php artisan serve`, `php artisan schedule:work`, and, for hot reload, `npm run dev` in separate terminals. Open `http://localhost:8000`. Login with the local demo accounts listed in README.md.

## Page routing

| Path | Audience / behavior |
| --- | --- |
| `/` | White editorial homepage, hover mega-menu, full-viewport pinned horizontal catalog, parallax artwork |
| `/barbershops` | Public paginated tenant catalog, filter current page |
| `/barbershops/{tenantSlug}` | Public branch/service/barber details |
| `/dashboard` | Resolves active membership(s), redirects to matching workspace or selector |
| `/workspace` | Explicit active workspace selector |
| `/customer` | Account home, upcoming ticket (latest history page), catalog rail |
| `/customer/book/{tenantSlug}` | Multistep booking: services, branch/barber eligibility check, server availability, confirmation |
| `/customer/reservations` | Customer history across tenants |
| `/customer/reservations/{tenantSlug}/{reference}` | Own booking detail, cancel/reschedule subject to policy |
| `/admin`, `/admin/tenants`, `/admin/users` | Admin overview, tenant creation/partner invitation, tenant/user status |
| `/partner/{tenantSlug}` | Partner overview (page-scoped counts) |
| `/partner/{tenantSlug}/bookings[/{reference}]` | Tenant bookings and allowed mutations |
| `/partner/{tenantSlug}/branches`, `/services`, `/barbers` | Manage tenant resources (under same prefix) |
| `/partner/{tenantSlug}/staff`, `/schedules`, `/reports`, `/audit` | Memberships, invitations, assignments, work schedules and time off, quoted booking report, audit |
| `/barber/{tenantSlug}`, `/barber/{tenantSlug}/bookings[/{reference}]`, `/barber/{tenantSlug}/schedules` | Assigned bookings, status transitions, own profile hours |
| `/notifications`, `/invitations` | Authenticated inbox and membership acceptance |
| `/settings/profile`, `/settings/security`, `/settings/appearance` | Existing Fortify/Inertia account settings |

The route table is in `routes/cutlane.php`; `CutlanePageController` authorizes entry to workspace pages and booking details. `/backend` remains the sole mutation interface. `/dashboard` retains its original named route for Fortify compatibility. Platform admin is a global role; partner/barber are active tenant memberships. A non-admin staff identity may also book as a customer. Admin may enter active partner workspaces. No client-side role escalation. Existing backend policies are authoritative.

## Source layout

- `resources/js/pages/cutlane/`: Inertia page entry points.
- `resources/js/cutlane/components/`: reusable public nav, brand, status, feedback, pagination, gallery, tenant artwork and cards.
- `resources/js/cutlane/features/`: distinct workspace features.
- `resources/js/cutlane/api.ts`: same-origin JSON client, CSRF from Laravel XSRF cookie or meta fallback, standardized safe errors; no browser-stored secrets or fake persistence.
- `resources/js/cutlane/types.ts`, `urls.ts`: shared API contract types and URL builders. Existing starter auth/settings use generated Wayfinder routes. New page routes are named and URL builders mirror the new route table; regenerate Wayfinder during normal build.
- `resources/css/cutlane.css`: shared Cutlane tokens and responsive component classes; starter settings/auth tokens updated.

## Important limitations

- Payment gateway intentionally deferred as in backend v0.2.0. There is no QRIS endpoint or webhook. The UI never asserts paid. `CUTLANE_PAY_AT_VENUE=true` permits manager confirmation as unpaid at-venue, not online settlement. Pending holds require the scheduler. If the flag is disabled there is currently no confirmation/payment path for a new pending booking.
- Tenant catalog API contains no photo/logo URL. Uses self-contained typographic artwork instead of pretending unrelated stock photos are actual venues. Photography and real tenant branding can be added when backend provides assets. Plus Jakarta Sans uses existing Vite font integration; IBM Plex Mono has system mono fallback (not bundled). Auth/settings retain starter functionality; not every security/settings screen was redesigned.
- Pagination supported for main lists; catalog search and dashboard summary are page-scoped. Creation pickers for membership/branch and service assignment currently show first page only. Barber eligibility is verified on selection against assigned service endpoint rather than issuing a request for every barber. Customer cannot book an incompatible barber. Booking detail displays available IDs where the API does not return names. Reschedule uses explicit local date/time and timezone offset, server validates conflicts. No global platform audit/payment list endpoint; tenant audit is accessible from tenant workspace. No image upload, ratings or finance modules fabricated.
- Build verification incomplete: npm offline install failed due to uncached packages and registry DNS unavailable; Composer executable/vendor dependencies are absent, and MariaDB was not run. Node in authoring environment is 22.16, below locked Vite Plus requirement. Full `npm run build`, `npm run types:check`, Laravel tests and real browser integration are mandatory before treating this as release-ready.

## Verification performed

- All 26 authored/changed Svelte components/pages compiled individually with available Svelte 5.48.0 (project lock is 5.61.1); no compiler warnings/errors in final pass. Not equivalent to locked build or Svelte type checking.
- Strict TypeScript checking of `api.ts`, `types.ts`, `urls.ts` passed.
- PHP syntax check for new page controller, route file, web route, and new tests passed.
- Isolated browser render of homepage using compiled Svelte and mocked Inertia/API was observed. Extended browser tests did not complete; no end-to-end claims.
- Added `tests/Feature/CutlanePagesTest.php` for public routes, guest access, admin and tenant authorization, booking ownership; tests are authored but not executed. Run alongside existing tests with disposable `cutlane_testing` DB.

Recommended next: run locked build and `npm run types:check`, run `php artisan route:list`, execute full MariaDB tests, then verify each seeded role and booking through at-venue confirmation in real browser. Only then integrate DOKU direct QRIS.
