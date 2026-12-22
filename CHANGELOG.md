# Changelog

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
