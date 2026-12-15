# Cutlane backend contract / acceptance notes

Release: v0.2.0 backend-first MVP candidate. No new frontend or gateway UI. Source starts from the previous working backend, not the original blank starter. Laravel 13 + MariaDB shared schema. This is not a production security sign-off.

## Decisions (provisional business rules)

- Platform admin creates/activates tenants, invites verified partners, may manage any active tenant; a partner manages only their own tenant. A partner invites barbers by email. Each user has a single membership role per tenant; staff may also book as customers, but cannot book themselves as barber. No client-supplied role escalation. Admins do not book. Admin promotion is privileged CLI only (dedicated verified account); enforce operational MFA before exposure.
- One tenant represents one partner business. Multiple branches and barber profiles may exist. Scheduling conflicts are checked by physical barber user ID across profiles/tenants, and by customer user ID across tenants. Branch zones for new records limited to Indonesian time zones; DB times UTC. Daily schedules do not cross midnight. Existing timezone data must be audited if upgrading an older schema.
- One booking is for one barber, one or more distinct services. Price and duration are server-side snapshots in integer IDR. Booking starts at five-minute boundaries, 30 minutes to 60 days in advance. Maximum 8 services, 480 minutes and Rp100m; max 5 pending holds per customer. A 15-minute hold is provisional; scheduler releases expired holds, except unresolved payment attempts. A preview is not a reservation. No separate branch holiday/buffer engine; use split barber shifts and time-off. No walk-in or travel buffer automation.
- Payment integration deferred. `CUTLANE_PAY_AT_VENUE=true` is an explicit temporary operational assumption. Only a manager may confirm a live pending booking as `at_venue`; no payment row becomes paid. Set false to disable confirmations. Never call this an online payment. No cash collection/receipt verification, commissions, settlement, refunds or revenue accounting are implemented. Payment schema retained. Do not activate gateway until Direct QRIS is built and verified.
- Rescheduling keeps the same barber, service snapshot, quote and reference. A pending hold keeps its original expiry. Confirmed at-venue reservations may be cancelled/rescheduled before start; unresolved payment blocks mutation. Customer may cancel their own, manager may cancel tenant bookings. Staff operate appointments as manager/assigned barber. No forced state edits, no automatic no-show; checked-in -> in-progress -> completed. Expiry is scheduler driven. Completed/no-show block their historical time ranges.
- Deactivation of branch, barber, membership, tenant or user refuses to strand open appointments (conservative: resolve all open appointments first). Service price/name changes do not alter snapshots. Deleting schedules is conservative and refuses open appointments; deleting service assignment does not invalidate historical booking. No hard delete of tenant records. User suspension cannot target platform admins from HTTP; database sessions and remember token invalidated on suspension. A concurrent in-flight session request may still finish; no guarantee of immediate global revocation on every possible session driver. Staff account deletion is assisted; customer deletion removes notifications and nulls historical customer FK.
- In-app database notifications for customer booking lifecycle changes; no email/SMS reminders or external push delivery. Reports are quoted booking amounts, not actual revenue. Report dates interpreted as UTC, inclusive, max 93 days. Payment and richer finance analytics deferred.

## HTTP contract

All paths below are relative to `/backend`. Use same-origin session authentication, CSRF on mutations and JSON Accept header. Public routes are read-only; do not expose debug mode. Responses use paginated Laravel JSON or explicit data allowlists. IDs of tenant catalog entries are integers; booking references are UUIDs. Common errors: 401 unauthenticated, 403 forbidden/unverified, 404 missing/outside scope, 409 business conflict, 422 validation, 429 rate limiting. Laravel verification middleware may redirect normal HTML requests; clients must request JSON. No payment gateway endpoint is registered.

| Method | Path | Allowed / input |
|---|---|---|
| GET | `/tenants` | Public active tenants |
| GET | `/tenants/{slug}/catalog` | Public active branches, services, barbers |
| GET | `/tenants/{slug}/barbers/{id}/catalog` | Public assigned services and hours |
| GET | `/tenants/{slug}/barbers/{id}/availability` | Public; `date=YYYY-MM-DD&service_ids[]=ID`; UTC ISO slots, quote, guaranteed=false |
| GET | `/me` | Verified user, active memberships |
| GET | `/me/bookings` | Own customer history across tenants |
| GET | `/notifications` | Own notifications |
| PATCH | `/notifications/{uuid}/read` | Own notification |
| POST | `/tenants` | Admin; name, slug, partner_email |
| GET | `/invitations` | Own pending invitations |
| POST | `/invitations/{uuid}/accept` | Verified matching email |
| GET | `/tenants/{slug}/staff` | Manager |
| POST | `/tenants/{slug}/invitations` | Manager; email (barber role only) |
| POST | `/tenants/{slug}/branches` | Manager; name, slug, timezone, optional address/phone |
| POST | `/tenants/{slug}/services` | Manager; name, slug, duration_minutes, price_minor, optional description |
| POST | `/tenants/{slug}/barbers` | Manager; membership_id, branch_id, display_name, optional bio |
| GET | `/tenants/{slug}/manage/{branches\|services\|barbers}` | Manager; includes inactive |
| PATCH | `/tenants/{slug}/{branches\|services\|barbers}/{id}` | Manager; allowlisted descriptive fields, service price/duration, is_active. No tenant/member/branch/timezone reassignment. |
| PATCH | `/tenants/{slug}/memberships/{id}` | Manager for barber, admin for partner; status active/suspended, no role change |
| GET | `/tenants/{slug}/barbers/{id}/hours` | Manager or assigned barber; paginated hours, time off, assigned service IDs |
| POST | `/tenants/{slug}/barbers/{id}/services` | Manager; service_id |
| DELETE | `/tenants/{slug}/barbers/{id}/services/{serviceId}` | Manager |
| POST | `/tenants/{slug}/barbers/{id}/schedules` | Manager; weekday 1–7, starts_at/ends_at HH:mm local |
| DELETE | `/tenants/{slug}/barbers/{id}/schedules/{scheduleId}` | Manager; refuses open bookings |
| POST | `/tenants/{slug}/barbers/{id}/time-off` | Manager; starts_at/ends_at ISO with numeric timezone offset |
| DELETE | `/tenants/{slug}/barbers/{id}/time-off/{timeOffId}` | Manager |
| GET | `/tenants/{slug}/bookings` | Manager all, barber assigned plus own, customer own |
| POST | `/tenants/{slug}/bookings` | Verified non-admin; request_key UUID, barber_id, service_ids, starts_at (ISO offset), optional notes |
| GET | `/tenants/{slug}/bookings/{uuid}` | Manager/assigned/owner; items and notes |
| PATCH | `/tenants/{slug}/bookings/{uuid}/status` | Authorized transition; status cancelled, checked_in, in_progress, completed, no_show |
| POST | `/tenants/{slug}/bookings/{uuid}/confirm-at-venue` | Manager only, flag enabled; no payload needed; unpaid |
| PATCH | `/tenants/{slug}/bookings/{uuid}/reschedule` | Owner/manager; starts_at ISO offset |
| GET | `/tenants/{slug}/reports/bookings` | Manager; from/to YYYY-MM-DD UTC |
| GET | `/tenants/{slug}/audit` | Manager; tenant scoped |
| GET | `/admin/tenants`, `/admin/users` | Platform admin |
| PATCH | `/admin/tenants/{slug}/status` | Admin; status active/suspended |
| PATCH | `/admin/users/{id}/status` | Admin; is_suspended boolean |

Booking request example (replace future date and IDs from catalog):

```json
{"request_key":"1c543e1e-7d49-4f51-9b60-7af221435855","barber_id":1,"service_ids":[1],"starts_at":"2026-12-21T15:00:00+07:00"}
```

Reuse request_key only for identical creation payload. A retry after a subsequent reschedule returns the current resource (does not create another booking). Do not send price, status, tenant_id, customer_id or ends_at. User-facing messages should not expose SQL or internal stack traces.

## Security review and references

- OWASP API Top 10 (BOLA, property/function authorization, sensitive business flows and resource use): https://owasp.org/projects/api-security-project/ and https://api-security.owasp.org/editions/2023/en/0x11-t10/ . Controls: explicit ownership/manager/assignment checks, scoped relations, field allowlists, bounded list endpoints, hold cap and throttling. UUIDs are not access control.
- Laravel authorization: https://laravel.com/php/docs/13.x/authorization ; database transactions and locking: https://laravel.com/php/docs/13.x/database and https://laravel.com/php/docs/13.x/queries . TenantTransaction locks tenant and actor; booking mutations lock barber identity and perform collision locking reads. Deadlocks can occur; retries are bounded. Cross-tenant raw reads used only for explicitly constrained collision/identity checks. All mutations should continue to use this lock protocol. MariaDB does not provide row-level security here; model scope cannot protect raw SQL or quiet writes.
- OWASP API rate-limit testing: https://wstg.owasp.org/latest/16-API_Testing/06-API_Rate_Limiting_and_Resource_Consumption/ . Current numeric throttles are a baseline, not load-tested or tuned per role. Add proxy/WAF limits, monitor abuse and perform real concurrency tests.
- No secrets committed. The previously disclosed DOKU secret/API key should be rotated before use. Public-key possession is not proof of ownership of the corresponding private key. Gateway code intentionally removed instead of allowing an unintended hosted checkout path.

## Acceptance gates before production (not yet passed)

- [ ] Install locked Composer dependencies and PHP extensions. Run migrations and rollback on isolated MariaDB; seed twice; run full test suite. Test database guard is not a substitute for isolated credentials and host.
- [ ] Run Pint, Larastan, Composer audit; fix all findings. CI file supplied but not executed here. Verify CI action refs against their upstream repositories before relying on the workflow.
- [ ] Independently run simultaneous requests from separate processes/connections against the same slot, different tenants sharing barber, overlapping service windows, reschedule vs create, time-off vs create, suspension vs create. Check at most one success where relevant; inspect deadlocks and persistence. Existing Pest tests are not evidence of parallel execution.
- [ ] Verify BOLA and privilege escalation for every route, login/CSRF, email change, invitation expiry/revocation, session revocation, throttling, error redaction, unauthorized response cache headers, and denial of inactive resources. No penetration test performed.
- [ ] Configure HTTPS, APP_DEBUG=false, APP_ENV=production, secure cookies, trusted proxy policy, separate runtime/migration DB credentials, external mail, staff MFA enforcement, secret management, scheduler, backups and restore drills, logging/monitoring. No production infrastructure configured here. CLI admin provision requires trusted shell access; do not expose demo accounts.
- [ ] Agree on provisional business rules, staff role/MFA, time-off/travel buffer, approval flow, account deletion, cancellation policy, notification channels. No cash revenue verification, settlement, refund or QRIS. Contract freeze is conditional on acceptance. Frontend may be developed against contract on local development; do not call backend secure or production-ready until gates pass.
