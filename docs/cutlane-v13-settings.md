# Cutlane v13 — Settings UI patch

Baseline: Cutlane v11 + v12 authentication/DOKU cumulative patch.
Extract into the Laravel project root (the directory containing artisan).

Run `php artisan optimize:clear`, `npm run types:check`, `npm run build`.
Run `php artisan test --filter=ProfileUpdateTest` and `php artisan test --filter=SecurityTest`.
No migration or environment changes needed.

Settings pages now use the standalone Cutlane account shell. Returning to the dashboard uses the existing role-aware /dashboard route (admin goes directly to /admin). Multiple memberships can still lead to workspace selection. Profile UI hides account deletion when email verification, staff membership, admin role or active bookings prevent self-deletion. Server-side deletion checks are unchanged. Security forms keep existing Fortify/Inertia endpoints and password confirmation middleware.

The Cutlane shell stays light regardless of the stored theme. Appearance controls retain the existing preference for views which support it; this is explicitly described in the UI.

Validation: Svelte compiler and PHP syntax checks only; full build, TypeScript check, browser interactions and Laravel tests require project dependencies and must be run locally. No DOKU or booking changes in this patch.
