=== MailerLite for FluentCart ===
Contributors: mediaron
Requires at least: 6.5
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optional MailerLite opt-in for FluentCart checkout. Subscribes a customer only after a paid order when they check the box.

== Description ==

Connect one MailerLite account under FluentCart → Integrations. Add a global or product feed, choose one or more groups, and place the MailerLite checkout opt-in block inside a FluentCart checkout column.

The checkbox is unchecked and is not required to place an order. The customer is sent to MailerLite only when all of the following are true:

* The checkbox was checked on the order that was paid.
* The order is the initial purchase, not a renewal.
* The feed is still enabled and the API token is still connected.

People MailerLite has marked unsubscribed, bounced, or junk are not changed. The plugin does not send a status, so an unconfirmed subscriber stays unconfirmed and a new subscriber follows the double opt-in setting in your MailerLite account.

== Installation ==

1. Install and activate FluentCart and FluentCart Pro 2.3.3 or newer.
2. Activate MailerLite for FluentCart.
3. In FluentCart → Integrations → MailerLite, paste an API token from MailerLite → Integrations and connect. You can instead define `MEDIARON_MAILERLITE_API_KEY` in `wp-config.php`. That constant is used instead of the saved token and is not shown in the admin.
4. Create a global or product feed. Choose groups and leave the event set to the initial paid order.
5. Edit each checkout that uses the FluentCart checkout block. In either column, insert the MailerLite checkout opt-in block.

== Double opt-in ==

Turn double opt-in on in MailerLite if new subscribers should receive a confirmation email. This plugin does not add a per-feed switch for that. It also does not promise a confirmation email for someone who is already on your list. Existing unsubscribed, bounced, and junk subscribers are left alone.

== Privacy ==

The API token is stored in FluentCart's integration meta. That storage is not encrypted. Consent stored on the order includes the checkbox label, the time it was checked, the checkout surface, and the email address submitted with the order. No IP address is stored. WordPress privacy export and erase include this local consent. Erasing it does not delete the order or remove the person from MailerLite.

Suggested privacy policy text: when a customer checks the marketing box at checkout, their name and email address are sent to MailerLite so they can receive the messages they asked for. MailerLite processes that information under its own privacy policy.

== Frequently Asked Questions ==

= Where do I put the checkbox? =

Inside the FluentCart checkout block, in either column. The checkout block itself only accepts columns, a heading, or a paragraph as direct children. The opt-in is available anywhere inside that checkout, including inside GenerateBlocks elements.

= What about the checkout shortcode? =

`[fluent_cart_checkout]` and instant checkout do not have a block canvas. The same optional checkbox is added before the payment methods on those surfaces when a MailerLite feed matches the cart.

= Will renewals be subscribed again? =

No. Renewal orders are skipped, and cancelling a product subscription does not unsubscribe anyone in MailerLite.

== Changelog ==

= 1.0.0 =
* Initial release for FluentCart 2.3.3 and FluentCart Pro 2.3.3.
