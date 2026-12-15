# Cutlane v12 — auth, booking, Direct QRIS sandbox

Patch cumulative against original cutlane.zip; includes frontend v11 changes. Overwrite project files, not database or .env. Back up first. No new Composer/npm dependency. Source is sandbox-only, not a live payment solution.

## Install

1. Extract into project root (where `artisan` is). Preserve `.env` and database. Run `php artisan optimize:clear`, `php artisan migrate`, `npm run build`. Existing dependencies are assumed; if missing, run `composer install` and `npm ci` first. Do NOT run migrate:fresh or generate a new APP_KEY.
2. Append the DOKU section of `.env.example` to your existing `.env`, filling actual sandbox values. `DOKU_ENABLED=false` by default; set true once ready. `CUTLANE_PAY_AT_VENUE=true` is optional fallback, not a paid transaction.
3. DOKU SNAP B2B requires an RSA merchant private key corresponding to the merchant public key registered with DOKU. The DOKU public key supplied by DOKU is NOT your private key. If you need a new pair, use `openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out storage/app/private/doku/merchant-private.pem` (create directory first), then `openssl pkey -in storage/app/private/doku/merchant-private.pem -pubout -out merchant-public.pem`. Register the public key via DOKU integration settings/support as required. Set DOKU_PRIVATE_KEY_PATH to the absolute private key path; restrict permissions, never upload private key. DOKU_MERCHANT_ID is the QRIS mall/merchant ID issued by DOKU, not the BRN client ID; use actual terminal and postal code. Do not use sample credentials. Rotate any secret previously exposed.
4. `php artisan optimize:clear`, `php artisan serve`, and in a separate terminal `php artisan schedule:work`. Schedule runs reconciliation and safe hold expiration. Production deployment requires separate review; this adapter hardcodes sandbox.
5. Expose Laravel via HTTPS public tunnel (DOKU docs recommend localhost.run, not ngrok). Example `ssh -R 80:localhost:8000 nokey@localhost.run`. Register public URL + `/api/payments/doku/notify` in DOKU notification settings for QRIS. Environment alone cannot configure provider's callback or activate QRIS channel. Do not expose local dev app containing sensitive data; prefer a dedicated sandbox instance.
6. Log in as demo customer, create a reservation, open detail, choose **Buat kode QRIS**, open https://sandbox.doku.com/qris-simulator/ and simulate a payment. Use QR content as applicable in simulator. Confirm actual callback delivery in DOKU. UI polls stored status, button checks provider (at most once per minute); scheduler reconciles even when browser is closed.

## Safety and limitations

* Generate + query use SNAP, webhook implements documented Direct QRIS non-SNAP HMACSHA256 header with raw body digest. DOKU official sample identifies origin SNAP/DIRECT. Actual account callback format must be verified; alternative SNAP callback/token issuing not implemented.
* Amount derived from booking, IDR whole rupiah. QR rendered locally with vendored MIT encoder. No external QR image API. Payment created once under tenant lock, no automatic retry of ambiguous generate. If remote response is lost, status review and hold remains blocked until provider returns definitive result. Query attempts with partner reference as original reference when unavailable may fail; manual DOKU support/reconciliation is then required. No automatic release of unresolved funds. Confirmed booking not resurrected after cancellation or expiration; if payment succeeds too late, recorded paid, operator must reconcile separately. No refund API, payout, split settlement, production or other payment channels in this patch.
* Notification is authenticated then provider queried before paid; if query lag, returns 503 so provider can retry. Duplicate paid event idempotent. Callback secret never used in frontend. Customer cannot access other customer's QR; operators see payment status in booking detail.
* Tests supplied in `tests/Feature/DokuQrisTest.php` (fake provider only). Run `php artisan test --filter=DokuQrisTest`, full tests and `npm run types:check` locally. PHP syntax and Svelte compiler checks executed here; no Laravel vendor directory or npm project dependencies installed here. No live credential or webhook test executed. Browser visual regression not verified.

## References

- https://developers.doku.com/accept-payments/direct-api/snap/integration-guide/qris
- https://developers.doku.com/accept-payments/direct-api/snap/integration-guide/get-token-api/b2b
- https://developers.doku.com/get-started-with-doku-api/signature-component/snap/symmetric-signature
- https://developers.doku.com/get-started-with-doku-api/notification/http-notification-sample-non-snap (QRIS Direct sample)
- https://developers.doku.com/get-started-with-doku-api/signature-component/non-snap/signature-component-from-request-header
- https://developers.doku.com/get-started-with-doku-api/notification/setup-notification-url
