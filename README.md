# MailerLite for FluentCart

Add an optional MailerLite checkbox to FluentCart checkout. A customer is added to the groups you choose only after they check the box and pay for their first order.

The checkbox starts unchecked, and an order can be placed without it. Renewal orders are skipped. Cancelling a subscription leaves the person on your MailerLite list. People MailerLite has marked unsubscribed, bounced, or junk are left unchanged. New subscribers follow the double opt-in setting in your MailerLite account.

https://github.com/user-attachments/assets/ff9410fb-5ed6-43e6-88af-6b0aeda9462f

## Requirements

- WordPress 6.5 or newer
- PHP 7.4 or newer
- FluentCart 2.3.3 or newer
- FluentCart Pro 2.3.3 or newer
- A MailerLite API token

## Install

1. Download [MailerLite for FluentCart](https://github.com/ronalfy/fluentcart-mailerlite/releases/download/1.0.0/mediaron-fluentcart-mailerlite.zip).
2. In WordPress, open **Plugins → Add New → Upload Plugin**.
3. Choose the zip file, then click **Install Now** and **Activate**.

You can also unzip the download and place the folder in `wp-content/plugins/`.

FluentCart and FluentCart Pro must already be active. If either one is missing or older than 2.3.3, the plugin shows an admin notice and does not connect to MailerLite.

## Set up

1. In MailerLite, open **Integrations** and create an API token.
2. In WordPress, open **FluentCart → Integrations**, then open **MailerLite** settings.
3. Paste the token and click **Connect**. **Verify and refresh groups** checks the token and reloads your groups. **Disconnect** clears the saved token so you can enter a new one.
4. Return to **FluentCart → Integrations** and use **Add Integration** to create a MailerLite feed. Choose one or more groups. Keep the event set to the initial paid order. You can add a global feed or a feed on a single product.
5. Edit each checkout that uses the FluentCart checkout block. Inside either column, insert the **MailerLite checkout opt-in** block. You can change the checkbox label in the block settings.

Checkouts that use the `[fluent_cart_checkout]` shortcode or instant checkout have no block canvas. On those surfaces the same optional checkbox is added before the payment methods when a MailerLite feed matches the cart.

Turn double opt-in on in MailerLite when new subscribers should confirm by email. This plugin has no separate switch for that.

To keep the token out of the database, define it in `wp-config.php`. That value is used instead of a token saved in the admin, and the settings screen will not show or clear it.

```php
define( 'MEDIARON_MAILERLITE_API_KEY', 'your-mailerlite-token' );
```

## Privacy

The API token is stored in FluentCart's integration meta. That storage is not encrypted.

When a customer checks the box, the order stores the checkbox label, the time it was checked, the checkout surface, and the email address submitted with the order. No IP address is stored. WordPress privacy export and erase include this consent record. Erasing it does not delete the order or remove the person from MailerLite.

Suggested privacy policy text: when a customer checks the marketing box at checkout, their name and email address are sent to MailerLite so they can receive the messages they asked for. MailerLite processes that information under its own privacy policy.

## Questions

**Where does the checkbox go?**

Inside the FluentCart checkout block, in either column. The checkout block only accepts columns, a heading, or a paragraph as direct children. The opt-in can sit inside a column, including inside GenerateBlocks elements.

**Will a renewal subscribe them again?**

No. Renewal orders are skipped.

## For developers

Runtime code does not need Composer. Development tools do.

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpcs
npm run zip
```

`npm run zip` writes `mediaron-fluentcart-mailerlite.zip`. The zip root is the plugin folder WordPress expects, and it omits tests and Composer dependencies.

The notes in `docs/integration-contract.md` describe the FluentCart hooks, feed storage, checkout surfaces, and MailerLite requests this plugin uses.

## License

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html). Copyright MediaRon.
