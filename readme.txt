=== QuickSMS ===
Contributors: cmstechnosolutions
Tags: sms, sri lanka, notifications, quicksms
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.6.1
License: MIT
License URI: https://opensource.org/licenses/MIT

Send SMS from WordPress through QuickSMS (quicksms.lk).

== Description ==

QuickSMS is an SMS gateway for Sri Lanka. This plugin connects WordPress to your QuickSMS account.

* A settings page for your API key, signing secret and sender ID
* A balance check and a test message
* WooCommerce order messages: text the customer when an order reaches a status you choose, and optionally text yourself for each new order
* Sinhala and Tamil
* Form confirmations for Contact Form 7 and WPForms: text the visitor when they send a form
* Delivery reports: the result of each message is written on the WooCommerce order
* `quicksms_send()` so other plugins and themes can send an SMS with one line
* Signed requests, and a reference on every send so a repeated try never sends or charges twice

You need a QuickSMS account, an API key and an approved sender ID: https://quicksms.lk

== External services ==

This plugin sends your messages through QuickSMS (https://quicksms.lk), an SMS gateway for Sri Lanka run by CMS Techno Solutions. Without a QuickSMS account it does nothing.

What is sent, and when:

* When a message is sent (an order status changes, a visitor submits a form you enabled, a test message, or your own code calls `quicksms_send()`): the phone number, the message text, the sender ID, a reference that stops a repeated try from sending twice, and your API key (and a signature made from your signing secret, if you set one).
* When you press "Check the balance" or "Check the connection": your API key only.
* QuickSMS sends delivery reports back to your site at `/wp-json/quicksms/v1/delivery` if you set up a delivery report address in your QuickSMS dashboard. That is QuickSMS calling your site; the plugin sends nothing for it.

Nothing is sent from visitors' browsers, and nothing is sent until one of the actions above happens.

QuickSMS terms of use: https://quicksms.lk/terms

QuickSMS privacy policy: https://quicksms.lk/privacy

== Installation ==

1. Upload the plugin and activate it.
2. Open Settings > QuickSMS and enter your API key, signing secret (if your key requires signed requests) and sender ID.
3. Press "Check the balance". If it shows your balance, the key works.

To keep the key out of the database, add this to wp-config.php instead: `define( 'QUICKSMS_API_KEY', '...' );` (and `QUICKSMS_SIGNING_SECRET`, `QUICKSMS_SENDER_ID`).

== Changelog ==

= 0.6.1 =
Ready for WordPress.org: an External services section with links to the QuickSMS terms and privacy policy, cleaner error text, and nonce checks the WordPress.org checker recognises.

= 0.6.0 =
Sinhala and Tamil.

= 0.5.0 =
WPForms confirmations by text, next to Contact Form 7.

= 0.4.0 =
Contact Form 7 confirmations by text.

= 0.3.0 =
Delivery reports from QuickSMS, written on WooCommerce orders.

= 0.2.0 =
WooCommerce order messages for the customer and an optional new-order alert for you.

= 0.1.0 =
First release.
