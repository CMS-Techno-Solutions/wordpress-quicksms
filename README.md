# QuickSMS for WordPress

Send SMS from WordPress through [QuickSMS](https://quicksms.lk), the SMS gateway for Sri Lanka.

- A settings page for the API key, signing secret and sender ID, with a balance check and a test message
- `quicksms_send()` so other plugins and themes can send an SMS with one line
- WooCommerce order messages: text the customer when an order reaches a status you choose, and optionally text yourself for each new order
- Sinhala and Tamil screens, order notes and starting texts
- Form confirmations: text the visitor when they send a Contact Form 7 or WPForms form
- Delivery reports: QuickSMS tells your site when a message is delivered or fails, and with WooCommerce the result is written on the order
- Signed requests for keys that "require signed requests"
- A reference on every send: a repeated try never sends or charges twice

## Install

1. Download the latest `quicksms-x.y.z.zip` from the [releases](https://github.com/CMS-Techno-Solutions/wordpress-quicksms/releases).
2. In WordPress: **Plugins > Add New > Upload Plugin**, choose the zip, install and activate.
3. Open **Settings > QuickSMS**, enter the API key, the signing secret (only if the key requires signed requests) and the sender ID, and save.
4. Press **Check the balance**. If it shows your balance, the key works. Then send yourself a test message.

You need a QuickSMS account, an API key (Developers page in the dashboard) and an approved sender ID (Sender IDs page).

### Keeping the key out of the database

Put these in `wp-config.php`. A value set there wins over the settings page, which then shows it as fixed:

```php
define( 'QUICKSMS_API_KEY', 'sk_live_...' );
define( 'QUICKSMS_SIGNING_SECRET', '...' );   // only for a key that requires signed requests
define( 'QUICKSMS_SENDER_ID', 'MYSHOP' );
```

## WooCommerce order messages

With WooCommerce active, **Settings > QuickSMS** has a "WooCommerce order messages" section. Nothing is sent until you turn a status on.

- **Statuses:** order received (processing), on hold, completed, cancelled, refunded and payment failed. Each has its own text.
- **Placeholders:** `{first_name}`, `{last_name}`, `{order_number}`, `{order_total}`, `{status}`, `{site_name}`.
- **Who gets it:** the customer's billing phone number (Sri Lankan numbers can be written `0771234567`). An order with no phone gets nothing.
- **Owner alert:** tick "Text me when a new order comes in" and give your number. You get one text per order, when it is paid or put on hold.
- **Background:** messages are sent after the page finishes (WooCommerce's Action Scheduler, or WP-Cron if that is missing), so checkout is never slowed down. If QuickSMS is busy or down, the plugin tries again, up to 3 times in all.
- **Once only:** each message has its own reference (`wc-<order id>-<c or a>-<status>`) and the order remembers it was sent, so a repeat never sends or charges twice.
- **On the order:** every send, and every refusal (for example "Not enough credits"), is written as an order note.
- Works with WooCommerce's high-performance order storage.

Send these messages only to people who have given you their number for order updates; that is your responsibility as the shop.

## Languages

The settings screen, the notes on orders and the starting texts of messages are available in English, Sinhala (`si_LK`) and Tamil (`ta_LK`, `ta_IN`). Choose the language under **Settings > General > Site Language**; the plugin follows it.

The starting texts for order messages and form confirmations follow the site language too, and you can always write your own. Sinhala and Tamil texts are sent as Unicode SMS, which fit 70 characters a part instead of 160, so a message may cost more parts than the same text in English.

To fix a translation or add a language: edit or copy `languages/quicksms-<locale>.po`, run `bin/i18n.py mo` to build the `.mo` file, and `bin/i18n.py check` to make sure nothing is missing and every `{placeholder}` is kept. `bin/i18n.py pot` rebuilds the template after the code's texts change.

## Form confirmations (Contact Form 7 and WPForms)

With Contact Form 7 or WPForms (Lite or Pro) active, **Settings > QuickSMS** has a "Form messages" section listing the forms of each plugin. For each form you want to use:

1. Tick **Text the visitor a confirmation**.
2. Choose the **phone field** (the form's `tel` and `text` fields are listed).
3. Write the text. `{site_name}` and `{form_title}` always work, and the starting text needs no fields. To use what the visitor typed:
   - **Contact Form 7:** `[your-name]`, the tag name, like in Contact Form 7's own emails.
   - **WPForms:** `[field-1]`, where 1 is the field's number. The dropdown lists each form's fields with their numbers, for example `Phone [field-2] (phone)`.

Nothing is sent until you turn a form on. Notes:

- **After the form is accepted:** the text is sent after the form plugin accepts the submission, which is after its spam checks (Akismet, reCAPTCHA, honeypot). With Contact Form 7 that means after its mail is sent, so if the form's email fails, no text is sent either.
- **Background:** it is sent after the visitor's page finishes, and retried up to 3 times if QuickSMS is busy.
- **Abuse limits:** a public form that sends SMS can be misused, so there is one message per number and form every 10 minutes, and at most 30 form messages an hour on the whole site (change with the `quicksms_form_hourly_limit` filter). Links typed into a field are removed from the text, and each field value is cut to 40 characters.
- **Recent form messages:** the settings page lists the last 20, with the number shown only as its last 3 digits, and updates each line when a delivery report arrives.
- Only send to people who gave you their number for that purpose.

## Delivery reports

QuickSMS can call your site when a message is delivered or fails.

1. In QuickSMS open **Developers > Delivery webhook** and paste the address shown under **Settings > QuickSMS > Delivery reports** (it looks like `https://your-shop.lk/wp-json/quicksms/v1/delivery`). Our team approves a new address, usually within a working day.
2. Copy the signing secret shown there into **Delivery report secret** on the same settings page and save. (Or set `QUICKSMS_WEBHOOK_SECRET` in `wp-config.php`.)
3. Send a message. The settings page shows "Last report received" once one arrives.

Things to know:

- **https only.** QuickSMS calls only `https` addresses on port 443 that point to a public server, so a site on your own computer cannot receive reports.
- **One address per account.** A QuickSMS account has one delivery address. If another app already uses it, do not replace it.
- **Signed.** Every report carries `X-Webhook-Signature: t=<time>,v1=<HMAC-SHA256 of "<time>.<body>">`. The plugin accepts a report only with a valid signature that is under 5 minutes old, and with no secret saved it accepts nothing. The older `X-Signature` header has no time in it, so it is not used.
- **WooCommerce:** the order gets a note, "the message to 94771234567 was delivered" or "was NOT delivered (error code)", once per message. Reports for messages sent by other code are ignored by WooCommerce but still reach you (below).
- **For developers:** `add_action( 'quicksms_delivery_report', function ( $report ) { ... } );` runs for every signed report. `$report` has `id`, `to`, `status` (`delivered` or `failed`), `error_code`, `client_reference` and `delivered_at`. The `reference` you gave to `quicksms_send()` comes back as `client_reference`. For orders there is also `quicksms_woo_delivery_report( $order, $report, $kind, $status )`.

## Send a message from code

```php
$result = quicksms_send( '0771234567', 'Your booking is confirmed.', array( 'reference' => 'booking-' . $booking_id ) );

if ( is_wp_error( $result ) ) {
	error_log( $result->get_error_code() . ': ' . $result->get_error_message() );
} else {
	$result['id'];       // QuickSMS's id for the message
	$result['status'];   // "queued"
	$result['cost'];     // credits charged (one credit is Rs 0.01)
}
```

- `$to` is one number, or a list of up to 100 (then the result has `sent` and `rejected`). Sri Lankan numbers can be written `0771234567`.
- `reference` is your own id (at most 64 characters). Sending the same one twice returns the first message and charges nothing.
- `sender_id` in the same array uses another approved sender ID.
- Or fire the action: `do_action( 'quicksms_send_sms', $to, $message );`

### When it fails

The `WP_Error` code is QuickSMS's own:

| Code | Meaning |
|---|---|
| `insufficient_credits` | The account has too few credits. |
| `invalid_number` | The number is not a valid phone number. |
| `invalid_recipients` | The list of numbers is empty, or longer than allowed at once. |
| `sender_not_approved` | The sender ID is not approved for the account. |
| `opted_out` | The number is on the account's blocked list. |
| `destination_not_allowed` | The account's plan does not cover this destination. |
| `promotional_unavailable` | Promotional messages cannot be sent yet. |
| `account_suspended` | The account is suspended. |
| `unauthenticated`, `bad_signature` | The key or the signing secret is wrong, or the server clock is more than 5 minutes off. |
| `too_many_requests` | Too many requests. Try again in a minute. |
| `connection_failed`, `gateway_error` | QuickSMS could not be reached or had a problem. The plugin already tried once more. |
| `not_configured` | The key or the sender ID is missing. |

The error data has `status` (the HTTP status) and `temporary` (true when sending the same message again later could work). The action `quicksms_send_failed` fires with the error, the number(s) and the text.

## Testing

```bash
composer install
vendor/bin/phpunit
```

The tests cover the signing (with the same fixed values as the QuickSMS gateway and the Laravel package), the requests, the errors, the retry and the settings, with stand-ins for the few WordPress functions used. The settings page itself is checked by activating the plugin in WordPress.

## Build the zip

```bash
bin/build-zip.sh      # dist/quicksms-<version>.zip, from what is committed
```

## Licence

MIT. See [LICENSE](LICENSE). Security reports: please email the address on https://quicksms.lk rather than opening a public issue.
