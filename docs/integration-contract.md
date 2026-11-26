# FluentCart MailerLite integration contract

Recorded against the installed source on November 26, 2026. This file describes the contracts this plugin uses. It is not a substitute for the FluentCart or MailerLite documentation.

## Installed versions

| Package | Version | Entry file |
| --- | --- | --- |
| FluentCart | 2.3.3 | `fluent-cart/fluent-cart.php` (`FLUENTCART_VERSION`) |
| FluentCart Pro | 2.3.3 | `fluent-cart-pro/fluent-cart-pro.php` (`FLUENTCART_PRO_PLUGIN_VERSION`) |
| Action Scheduler | 3.9.3 | Bundled with FluentCart |

Provider key `mailerlite` is not used by either package. Minimum supported versions for this plugin are FluentCart 2.3.3 and FluentCart Pro 2.3.3.

## Provider registration

`FluentCart\App\Modules\Integrations\BaseIntegrationManager::register()` attaches:

- `fluent_cart/integration/order_integrations` — module card. Always added.
- `fluent_cart/integration/get_integration_defaults_mailerlite`
- `fluent_cart/integration/get_integration_settings_fields_mailerlite`
- `fluent_cart/integration/integration_saving_data_mailerlite`
- `fluent_cart/integration/run/mailerlite`

The last four are added only when `isConfigured()` is true. `GlobalIntegrationActionHandler` fires `fluent_cart/register_integration_action` on `init` after `fluentcart_loaded`.

`get_integration_settings_fields_{provider}` is called as `apply_filters( $hook, [], $feedSettings )`. The first callback argument is the value being replaced. The saved feed is the second argument.

`integration_saving_data_{provider}` receives the already allowlisted feed array, then a context array. Returning `WP_Error` stops the save (`IntegrationHelper::validateAndFormatIntegrationFeedSettings()`).

Credentials are stored with `fluent_cart_update_option( '_integration_api_mailerlite', $value )`, which writes a `fct_meta` row with `object_type` `option`. That is not a WordPress autoloaded option. The stored array is not encrypted. `MEDIARON_MAILERLITE_API_KEY`, when defined and non-empty, is used instead of the stored token and is never printed.

## Global settings screen

`GET integration/global-settings` (`IntegrationController::getGlobalSettings`, permission `integrations/view`) reads:

- `fluent_cart/integration/global_integration_settings_mailerlite` — values returned as `integration`. This plugin returns `status` and an empty `apiKey`. The raw token is never included.
- `fluent_cart/integration/global_integration_fields_mailerlite` — UI schema returned as `settings`.

The admin script (`assets/chunks/app.js`) treats `settings.hide_on_valid` plus `integration.status` as the connected state. That state shows `discard_settings` (masked token, Disconnect, Verify). Verify posts the current integration object to `POST integration/global-settings`. Disconnect posts `discard_settings.data`. There is no separate refresh control, so Verify refreshes the group cache.

`POST integration/global-settings` (permission `integrations/manage`) runs `fluent_cart/integration/save_global_integration_settings_mailerlite` and then sends HTTP 422 if the callback does not respond. The callback must send JSON and exit.

A blank `apiKey` keeps the stored token and re-verifies it. A new token is verified with MailerLite before it replaces a working token. `disconnect=yes` clears the stored token and the group cache. A failed verification does not clear or replace the stored token.

`fluent_cart/integration/authenticate_global_credentials_mailerlite` is implemented so a request that reaches it still receives JSON. The installed routes do not expose a separate authenticate URL; Connect uses the save route.

## Feeds

Global feeds are `fct_meta` rows with `object_type` `order_integration` and `meta_key` `mailerlite`. Product feeds are `fct_product_meta` rows with `object_type` `product_integration`, `object_id` set to the product id, and the same meta key.

The feed editor component `select` with `is_multiple` keeps object-map keys as strings (`toOptions()`). `checkbox-multiple` casts values with `Number()`, which corrupts MailerLite group ids, so this plugin uses the string-key select. Group ids are stored as strings.

`Status::eventTriggers()` lists every order, subscription, and shipping event, and the selector component cannot be filtered globally. This plugin's `actionFields()` offers only `order_paid_done`. `validateFeedData()` rejects any other event. Renewals are a separate order type (`Status::ORDER_TYPE_RENEWAL` is `renewal`). `StatusHelper::triggerPaymentStatusActions()` does not dispatch `fluent_cart/order_paid` for renewal orders. The processor still refuses `renewal` orders.

Product variation limits use the native `conditional_variation_ids` field. `IntegrationEventListener` skips a product feed when those ids do not intersect the order's variation ids. This plugin repeats that check at execution. Global feeds match any line item. No product ids are hardcoded.

## Checkout surfaces

`CheckoutBlockEditor::renderCart()` prints saved inner blocks inside `<form data-fluent-cart-checkout-page-checkout-form>`, inside `CheckoutRenderContext`. Pro `CheckoutSurface` supplies the cart for `checkout_mode=custom` and then calls that renderer, so custom product checkouts still render the saved blocks.

The checkout block inserter allows only `core/heading`, `core/columns`, and `core/paragraph` as direct children (`assets/CheckoutBlockEditor.js`). The opt-in block `mediaron/mailerlite-checkout-opt-in` sets `ancestor` to `fluent-cart/checkout`, so it can be placed inside either `core/column` or inside nested GenerateBlocks elements. It is not inserted into existing content automatically.

`CheckoutRenderContext::meta()['surface']` is `checkout-block` or `checkout-shortcode` during that render. `fluent_cart/before_payment_methods` also runs inside the shortcode form and the modal checkout. The automatic checkbox uses that hook only when the surface is not `checkout-block`, so a placed block is not duplicated.

`FluentCartCheckout.js` `prepareFormData()` builds `FormData` from the checkout form, and `submitCheckoutForm()` posts those fields to place order. A checked checkbox named `mediaron_mailerlite_consent` with value `yes` is therefore present on `fluent_cart/checkout/validate_before_process`. An unchecked box is omitted. `AddressHelper::quoteFormFields()` does not include this field, and `WebCheckoutHandler::patchCheckoutData()` drops it on intermediate saves. Consent is stored from the place-order request onto the order, not from those intermediate saves.

## Order meta and scheduling

Consent is stored with `Order::updateMeta( 'mediaron_mailerlite_consent', $record )` on `fluent_cart/order_created`. The record contains `consent`, `consented_at` (UTC ISO-8601), `label`, `label_version`, `source`, and `email`. No IP address is stored.

`IntegrationEventListener` runs `order_paid_done` feeds in the current request (the async split is skipped for that hook). `processAction()` only enqueues Action Scheduler and returns. The scheduled hook is `mediaron_fluentcart_mailerlite_process_feed` in group `mediaron-fluentcart-mailerlite`. Arguments are one array: `order_id`, `feed_id`, `scope`, `attempt`. The job reloads the order, consent, feed, and token. A non-autoloaded option lock `mediaron_ml_lock_{order}_{scope}_{feed}` is claimed with `add_option()`. Locks older than 20 minutes can be reclaimed. Completion is recorded on the order under `mediaron_mailerlite_feed_{scope}_{feed}_order_paid_done`.

Deactivation calls `as_unschedule_all_actions( 'mediaron_fluentcart_mailerlite_process_feed' )`, which cancels every action for that hook. Settings are kept.

## MailerLite API

Base URL `https://connect.mailerlite.com/api/` only. Requests use the WordPress HTTP API, Bearer auth, JSON headers, a 15 second timeout, and `redirection` 0.

- `GET /groups` authenticates and lists groups. Pages are requested with `page` and `limit` on that same origin. Results are cached for 15 minutes in a site transient keyed by a hash of the token. A failed fetch returns the last successful list, stored in a non-autoloaded option with the same hash. Changing or disconnecting the token deletes both.
- `GET /subscribers/{email}` distinguishes HTTP 404 (no subscriber) from other errors.
- `POST /subscribers` is the create/upsert endpoint. The [subscribers API](https://developers.mailerlite.com/docs/subscribers.html) states that this operation adds groups and does not remove omitted groups, and that omitted `status` does not change an existing subscriber. This plugin sends `email`, optional `fields.name` and `fields.last_name`, and `groups`. It never sends `status`, `resubscribe`, or an IP address.

`unsubscribed`, `bounced`, and `junk` subscribers are not posted, because a create/upsert without `resubscribe` fails with HTTP 422 and must not reactivate them. `unconfirmed` subscribers are updated without a `status` field so MailerLite keeps that status. New subscribers follow the account double opt-in setting. There is no per-feed double opt-in toggle.

HTTP 401 and 403 are configuration failures. HTTP 422 is a validation failure. HTTP 429, 5xx, network failures, and timeouts are retried at 1, 5, 30, and 120 minutes (four retries). A longer `Retry-After` replaces the planned delay, capped at 24 hours. Permanent errors and an HTTP 2xx body without a subscriber id are not retried and are not treated as success.

## Privacy

The plugin registers a personal-data exporter and eraser for the consent record and per-feed execution meta. Erasure deletes that meta only. It does not delete the order or the remote subscriber.

## Limitations

- The opt-in does not appear on a checkout block until an editor places `mediaron/mailerlite-checkout-opt-in` inside it.
- The shortcode and modal checkouts have no block canvas, so they receive the same checkbox from `fluent_cart/before_payment_methods`.
- Stored API tokens are plaintext in `fct_meta`.
- Only `order_paid_done` is supported. Renewals, refunds, cancellations, and historical imports are out of scope.
