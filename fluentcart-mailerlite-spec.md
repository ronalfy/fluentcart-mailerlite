# MailerLite for FluentCart Pro — implementation specification

## 1. Objective
Build an independent WordPress extension that registers MailerLite as a native FluentCart Pro integration. Administrators connect one MailerLite account globally, then configure global or product-specific feeds using FluentCart’s existing interface. No paid intermediary, FluentCRM, SDK, custom database table, or custom SPA is required.

Working slug: `mediaron-fluentcart-mailerlite`; namespace: `MediaRon\FluentCartMailerLite`; text domain: `mediaron-fluentcart-mailerlite`; provider key: `mailerlite` (verify no collision). Target the modern MailerLite API, not Classic.

## 2. Mandatory source discovery before implementation
Inspect the actual installed FluentCart and FluentCart Pro versions. Record versions, file paths, hook signatures, schemas and relevant source locations in `docs/integration-contract.md`. Do not invent hooks or assume documentation examples exactly match installed code. Inspect:
- `app/Modules/Integrations/GlobalIntegrationSettings.php`
- `app/Modules/IntegrationActions/GlobalIntegrationActionHandler.php`
- `app/Listeners/IntegrationEventListener.php`
- `app/Modules/Integrations/GlobalNotificationHandler.php`
- `app/Modules/Integrations/FluentPlugins/` (especially FluentCRM and its checkout consent implementation)
- Pro webhook provider, product/global feed controllers, integration policies and frontend settings schema renderer.

Documented extension points to verify against source:
- `fluent_cart/register_integration_action`
- `fluent_cart/integration/get_global_integration_actions`
- `fluent_cart/integration/authenticate_global_credentials_mailerlite`
- `fluent_cart/integration/save_global_integration_settings_mailerlite`
- `fluent_cart/integration/run/mailerlite` (documented context includes order, feed and event_data)
- `fluent_cart/integration/chained_{$route}` if needed for dynamic options.

Discover the actual module card registration, feed schema, provider availability, condition evaluation, variation filtering, checkout rendering/persistence, and asynchronous scheduling contracts. Follow existing providers rather than patching core or Pro. If the native contract cannot support a required feature, document the limitation and stop that portion; do not silently replace it with a custom admin application. Do not register a parallel order-paid hook when native feeds already dispatch the same event.

## 3. MVP user experience
### Global connection
Under FluentCart Pro > Integrations, show a MailerLite module with icon, description, connection status, masked API token, Verify/Connect, Disconnect, and Refresh Groups if supported by native schema. A blank submitted token retains the existing token; explicit disconnect removes it and invalidates cached metadata. Failed replacement must not overwrite working credentials. Only authorized integration managers may read or change settings; never return the raw token in REST responses or localized scripts. Disconnected feeds remain configured but cannot send.

### Feed editor
Use native global and product integration feed screens, native enable/disable, titles, event selector and conditional logic. MVP supports initial successful purchase only; distinguish renewals from initial purchases using verified event/model semantics. If event selectors cannot be limited, validate unsupported events server-side and explain the limitation.

Feed fields:
- MailerLite groups: required multi-select (IDs stored as strings).
- Email: required, default customer email; first and last name: optional, default customer fields. Use native smartcodes only if verified safe and supported; otherwise fixed mappings.
- Product variation restriction: optional multi-select if native conditions do not already support variations. A product feed must only match its own line items. Global feeds may match any eligible item. Do not hardcode UpdateBee IDs.
- Consent: mandatory checkout marketing opt-in for MVP; show explanatory text rather than an unsafe bypass switch.

Group options must load through authorized native mechanisms. Display missing/deleted saved groups clearly; do not silently select a different group. Preserve selections on API failure. Cache complete group lists for 15 minutes, scoped to the connection/site; refresh manually and invalidate on token change. Handle API pagination.

## 4. Checkout consent
Render an optional unchecked checkbox in the actual FluentCart checkout (including instant checkout and guest checkout), using supported checkout extension points. Suggested label: “Keep me informed about product news, updates, and special offers.” Display only where an enabled MailerLite feed could apply, or use a store-wide checkbox if reliable pre-payment matching is not possible. Never require it to complete checkout. Use accessible label and keyboard behavior. Do not treat account creation, payment or acceptance of terms as consent.

Persist a server-validated boolean, UTC timestamp, label/version and source against the original order using FluentCart's supported metadata API. Bind consent to the order/customer email; do not trust a later browser session, user meta, query string or renewal order as evidence. Missing/invalid consent means no new marketing sync. Verify metadata is available before asynchronous paid-feed execution, including offsite payment callbacks. No IP address collection by default. Integrate with applicable privacy export/erasure hooks for locally stored consent and job metadata, without deleting legally required order records. Document external MailerLite processing in suggested privacy policy text.

If no stable checkout extension exists, report this as a blocker; do not inject via brittle DOM selectors. A separately verified, consent-aware mechanism may be proposed but not silently substituted.

## 5. API client
Base URL: `https://connect.mailerlite.com/api/` (fixed HTTPS origin). Use WordPress HTTP API, Bearer token, Accept and Content-Type application/json, 10–15 second timeout, no TLS verification bypass, no arbitrary URL or cross-origin redirects. Use `wp_json_encode()`, `is_wp_error()`, response-code and JSON/schema validation. Return normalized results or `WP_Error` without credentials or PII in error messages.

Operations:
- GET `/groups` — authenticate and retrieve paginated group metadata.
- GET `/subscribers/{id_or_email}` — determine existing status where necessary; encode the path segment and distinguish 404 from other errors.
- POST `/subscribers` — create/upsert with `email`, optional `fields.name`, `fields.last_name`, and `groups` array of strings. Omit empty optional fields. Never send `status: active` or a resubscribe override. Verify field keys against actual API/account.
- Optional future endpoints: POST/DELETE `/subscribers/{subscriber_id}/groups/{group_id}` for explicit membership operations; not required for MVP.

Example payload:
```json
{
  "email": "customer@example.com",
  "fields": {"name": "Jane", "last_name": "Doe"},
  "groups": ["123456789012345678"]
}
```

Preserve unrelated group memberships. MailerLite owns subscriber status: skip previously unsubscribed, bounced, junk or other suppressed subscribers; do not force reactivation. Preserve unconfirmed status. Enable API double opt-in in MailerLite itself if desired; show setup guidance, not a fake per-feed toggle. Do not promise confirmation emails for existing contacts. Handle 401/403 as configuration failures, 422 as validation failure, 429 as throttling (honor Retry-After), 5xx/network failures as transient. Never retry permanent errors automatically. Treat successful 2xx with invalid required response data as an ambiguous result, not confirmed success.

## 6. Execution and reliability
Use native feed dispatch and native asynchronous scheduling where available; if it is synchronous, enqueue a small job using FluentCart's available Action Scheduler. Never make checkout success depend on MailerLite. Pass only identifiers to scheduled actions, not tokens or customer payloads. Reload current order, consent, feed and connection at execution. Check paid state, initial purchase, feed enabled, product/variation eligibility and consent before any contact data leaves WordPress. Cancel/skip pending jobs for disabled/deleted feeds or disconnected integrations.

Use a deterministic key based on order ID, feed ID (including scope if necessary), and initial-purchase event. Prevent concurrent duplicate work using a verified atomic claim mechanism (native facilities preferred). Persist minimal per-feed execution state via supported order metadata or existing scheduler mechanisms. Mark complete only after successful API response. Upsert is repeatable but not a guarantee of exactly-once remote automation; handle ambiguous timeouts conservatively. Never deduplicate solely by email (multiple eligible feeds may legitimately apply). Avoid overwriting unrelated subscriber groups.

Retry transient failures at 1, 5, 30 and 120 minutes (four retries maximum), using a longer valid Retry-After if required. Coordinate with native retries to avoid duplicate retry systems. Recheck eligibility on retries; release locks safely and recover stale claims. Use FluentCart order activity logs if supported, with concise success/skipped/error messages and feed identifiers; no email, API token, raw request/response, addresses or payment details. Include a final failure reason and recovery guidance. No bulk historical synchronization in MVP.

## 7. Proposed structure
```text
mediaron-fluentcart-mailerlite/
  mediaron-fluentcart-mailerlite.php
  includes/
    class-plugin.php
    class-integration.php
    class-api-client.php
    class-settings.php
    class-consent.php
    class-feed-processor.php
    class-job-manager.php
  assets/mailerlite.svg
  languages/
  docs/integration-contract.md
  tests/
  readme.txt
  phpcs.xml.dist
```
Adjust structure to verified native contracts; avoid abstractions without a concrete need. Dependency checks must fail gracefully when FluentCart or Pro is missing/incompatible. Use WordPress Coding Standards, WordPress documentation standards, translation-ready strings, escaping at output, strict allowlists, appropriate capabilities and nonce/REST permission checks. Store credentials in non-autoloaded options or verified secure native storage; optional `MEDIARON_MAILERLITE_API_KEY` constant takes precedence and must never appear in UI. Document storage limitations; do not claim plaintext options are encrypted. No core edits, vendor modifications, remote asset loading, or telemetry. No new JS build unless a documented checkout extension requires it. Deactivation stops plugin-owned jobs without deleting settings; uninstall behavior must be explicit and must not delete remote subscribers.

## 8. Acceptance tests
Use mocked WordPress HTTP responses for automated tests and a staging FluentCart Pro store with test payments and a dedicated MailerLite group for integration testing. Never use production credentials in fixtures.
- Plugin activation/deactivation with missing dependencies; no fatal errors.
- Native module appears, valid/invalid token tests, masked token, unauthorized requests denied, disconnect/reconnect.
- Global and product feeds save, edit, toggle and delete; multi-group selection and pagination; deleted group and failed fetch handling.
- Annual and lifetime variants of the same product route to distinct groups; mixed cart and overlapping global/product feeds behave predictably.
- Paid guest and logged-in checkout with opt-in creates/updates subscriber; unchecked or absent consent causes zero subscriber requests.
- Instant checkout, offsite payment callback, failed/pending payment, renewal, duplicate callback and simultaneous job execution.
- Existing active subscriber retains unrelated groups; suppressed subscriber is not reactivated; unconfirmed subscriber remains unconfirmed; API double opt-in tested with a new address.
- HTTP 401/403/422/429/500, timeouts, malformed JSON and retry exhaustion; checkout unaffected; no secrets or PII in logs.
- Disabled/deleted feed, changed credentials and disconnect before pending job runs; no inappropriate sends.
- PHPCS with WordPress standards, PHP lint, automated tests and manual keyboard/accessibility review of checkout checkbox.

## 9. Delivery phases
1. Source audit and integration contract report. Identify blockers before implementation.
2. Native provider registration, global authentication, group discovery and feed UI.
3. Consent capture/persistence and initial-paid feed processor.
4. Scheduling, deduplication, retries, logging, privacy and security review.
5. Tests, staging verification, installable ZIP and README with setup instructions, API double opt-in setting, known limitations and supported versions.

Out of scope: MailPoet, MailerLite Classic, campaign creation, abandoned carts, historical imports, renewals/cancellation/refund automation, subscription status fields, group removal automation, inbound webhooks, multi-account connections and commercial licensing. Never unsubscribe someone from marketing because they cancel a product subscription.

## 10. Official references
- https://dev.fluentcart.com/hooks/actions/payments-and-integrations
- https://dev.fluentcart.com/guides/integrations
- https://dev.fluentcart.com/restapi/integrations
- https://docs.fluentcart.com/guide/product-types-creation/managing-product-integrations
- https://docs.fluentcart.com/guide/integrations/integration-overview
- https://developers.mailerlite.com/getting-started
- https://developers.mailerlite.com/api/subscribers
- https://developers.mailerlite.com/api/groups
- https://www.mailerlite.com/help/how-to-use-double-opt-in-when-collecting-subscribers

Documentation reviewed November 26, 2026. Installed FluentCart Pro source and live checkout have not been inspected; the discovery phase is mandatory. This is a specification, not tested implementation code.
