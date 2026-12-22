# QuickSMS for WordPress

Send SMS from WordPress through [QuickSMS](https://quicksms.lk), the SMS gateway for Sri Lanka.

- A settings page for the API key, signing secret and sender ID, with a balance check and a test message
- `quicksms_send()` so other plugins and themes can send an SMS with one line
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
