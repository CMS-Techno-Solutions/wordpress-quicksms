# Changelog

## v0.6.1

- Ready for WordPress.org: an "External services" section in `readme.txt` (with links to the QuickSMS terms and privacy policy), errors from QuickSMS are cleaned before they are shown, and the settings actions check their nonce in the form the WordPress.org checker expects.

## v0.6.0

- Sinhala (`si_LK`) and Tamil (`ta_LK`, `ta_IN`) for the settings screen, order notes and messages. The plugin follows the site language.
- The starting texts of order messages and form confirmations are translated too (still yours to change). Sinhala and Tamil SMS use Unicode, so fewer characters fit in a part.
- `bin/i18n.py` builds the template, compiles the `.mo` files and checks that no text is missing and no `{placeholder}` was changed; the tests check the same.
- Starting texts are now read through `Quicksms_Woo_Settings::admin_template()` and `Quicksms_Forms_Settings::default_template()` (they were constants).

## v0.5.0

- WPForms (Lite and Pro) confirmations, next to Contact Form 7. Fields are written `[field-3]` for field number 3.
- Form settings are now kept per form plugin, so a Contact Form 7 form and a WPForms form with the same number never mix. Settings saved by v0.4.0 are still read.
- Delivery reports update the recent form messages list for every form plugin.

## v0.4.0

- Contact Form 7 confirmations: text the visitor at the number they typed, with your own wording and `[field]` values. Turn it on per form, choose the phone field, write the text.
- Limits against misuse: one message per number and form every 10 minutes, 30 form messages an hour on the site (filterable), links removed from typed values, sent only after Contact Form 7's own spam checks.
- A list of the last 20 form messages on the settings page, with the number hidden except its last 3 digits, updated by delivery reports.

## v0.3.0

- Delivery reports: a signed receiver at `/wp-json/quicksms/v1/delivery`. Only a report with a valid signature under 5 minutes old is accepted; with no secret saved, none is.
- With WooCommerce, the result ("delivered" or "NOT delivered" with the error code) is written on the order, once per message, for customer messages and your new-order alerts.
- New setting "Delivery report secret" (or `QUICKSMS_WEBHOOK_SECRET`), the address to give QuickSMS, and "Last report received" on the settings page.
- Actions `quicksms_delivery_report` and `quicksms_woo_delivery_report` for other code.

## v0.2.0

- WooCommerce order messages: a text to the customer when an order reaches a status you turn on (processing, on hold, completed, cancelled, refunded, payment failed), with your own wording and placeholders, and an optional alert to you for each new order.
- Sent in the background, never twice for the same order and status, retried when QuickSMS is busy, and noted on the order.
- Declares compatibility with WooCommerce's high-performance order storage.

## v0.1.0

First release.

- A settings page (Settings > QuickSMS) for the API key, signing secret and sender ID, with a balance check and a test message.
- `quicksms_send()` and `quicksms_balance()` for other plugins and themes, and the `quicksms_send_sms` action.
- Signed requests for keys that require them, and a reference on every send so a repeated try never sends or charges twice.
- The key can be kept in `wp-config.php` instead of the database.
