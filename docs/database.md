# Database architecture — initial proposal

## Decisions

- Shared database / shared schema, MariaDB with InnoDB and `utf8mb4`. Tenant = partner barbershop business, not individual customer or branch. A tenant can have multiple branches.
- Global users keep the existing Fortify authentication. `users.platform_role` is `admin` or `customer`; a partner/barber is represented by an active tenant membership. Public registration does not grant staff/admin privileges. One user may belong to more than one tenant, but the current membership model permits one staff role per tenant. The default platform role remains `customer` for staff identities.
- All domain rows carry a non-null `tenant_id`; composite foreign keys prevent relationships across tenants. Tenant and branch slugs are public identifiers; integer IDs are internal; bookings and payments have unique UUID references. UUIDs do not replace authorization.
- Tenant services are shared across branches; barber profiles represent branch assignments. A barber membership may have multiple branch profiles. Weekly schedules use branch-local ISO weekdays (1 Monday, 7 Sunday). Booking datetimes are UTC. Currency is IDR for the initial scope; `*_minor` fields hold integer rupiah (IDR has zero minor-unit decimals in this application), never floats.
- Booking items snapshot the service name, duration and price so later edits to catalog pricing do not alter booking history. Multiple payment attempts can belong to one booking. No gateway selected. Webhook event keys are placeholders for normalized provider event IDs/digests; unique provider references must be globally namespaced by the future adapter if provider IDs are merchant-scoped.
- Historical data is restricted from destructive deletion; customer account deletion sets booking customer_id NULL. Staff with memberships cannot self-delete until offboarding is implemented.

## ERD

```mermaid
erDiagram
    USERS ||--o{ TENANT_MEMBERSHIPS : joins
    TENANTS ||--o{ TENANT_MEMBERSHIPS : contains
    TENANTS ||--o{ BRANCHES : operates
    TENANTS ||--o{ SERVICES : offers
    TENANT_MEMBERSHIPS ||--o{ BARBER_PROFILES : assigned
    BRANCHES ||--o{ BARBER_PROFILES : hosts
    BARBER_PROFILES ||--o{ BARBER_SERVICES : performs
    SERVICES ||--o{ BARBER_SERVICES : offered_by
    BARBER_PROFILES ||--o{ BARBER_SCHEDULES : works
    BRANCHES ||--o{ BOOKINGS : receives
    BARBER_PROFILES ||--o{ BOOKINGS : handles
    USERS o|--o{ BOOKINGS : reserves
    BOOKINGS ||--o{ BOOKING_ITEMS : contains
    SERVICES ||--o{ BOOKING_ITEMS : snapshots
    BOOKINGS ||--o{ PAYMENTS : attempts
    PAYMENTS ||--o{ PAYMENT_WEBHOOK_EVENTS : receives
```

All domain entities other than TENANTS and USERS also reference TENANTS directly; the diagram omits redundant tenant edges for readability.

## Tenant isolation and usage

`TenantContext` is scoped to an application lifecycle and restores the previous context in `finally`. `TenantModel` installs `TenantScope`: normal Eloquent reads without a context return no rows, normal model writes without a context fail. Saves/deletes of a model from another tenant fail. `tenant_id` is excluded from domain model fillable fields. The tenant directory and users are global by design. `User::memberships()` explicitly bypasses the tenant scope **only for that user's global identity lookup**. Do not use it to expose membership lists to arbitrary users.

```php
Route::middleware(['auth', 'verified', 'tenant'])
    ->prefix('staff/{tenantSlug}')
    ->group(function () {
        // Add authorized staff routes here; not installed yet.
    });
```

`ResolveTenant` resolves an active tenant by route slug, accepts only an active membership or platform admin, and runs before implicit model binding. This is tenant access control, not resource/action authorization. Each staff endpoint still requires policies (partner vs barber, assigned branch/profile, etc.). Platform admin does not silently bypass tenant scoping. For a trusted CLI or queue operation, resolve the tenant and then execute within `app(TenantContext::class)->run($tenant, fn () => ...);`. Authenticate/authorize first for HTTP requests. Do not accept an arbitrary tenant id from the request body or header.

Important: raw `DB::table`, raw SQL, `withoutGlobalScope(s)`, unscoped global models, query-builder bulk mutations, `insert`, `upsert`, quiet model events and previously materialized model instances are not a row-level security boundary. Restrict their use to reviewed trusted services with explicit tenant constraints; never reuse tenant-bound builders/models/relations across contexts. A database composite foreign key protects relationships, not who may read a row. MariaDB does not enforce row-level authorization here. Customer-facing catalog browsing and cross-tenant customer booking history need separately authorized read/write services. Do not attach the staff middleware to public customer routes.

## Not yet implemented

- Tenant onboarding, invitations, role/action policies, public catalog and customer ownership checks, administration UI, or dashboard routing.
- Booking creation service: service eligibility, active membership/branch, time-off and holidays, duration/price calculation, cancellation and rescheduling, status transition rules, reservation expiry and transactions. Composite FKs do not prevent overlapping appointments. Future booking service must lock a stable barber identity (membership) in a transaction before checking overlap across all branch profiles for that identity, not merely lock a branch profile or rely on a unique start time. Validate end > start, weekday range and opening-hour windows. Existing schema does not enforce these business rules.
- Payment adapter, server-side amount verification, signature verification, webhook routing/transactional idempotency, refunds, proof uploads, commission, payouts and settlement. Webhook table stores normalized event metadata, not raw payload or secrets.
- Detailed hairstyle/media taxonomy and reporting. No extra dependencies added. The proposed schema is deliberately limited to the core foundation and is subject to business-rule review.
