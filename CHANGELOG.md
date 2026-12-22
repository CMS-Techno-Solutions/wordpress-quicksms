# Changelog

## v0.1.0

First release.

- A settings page (Settings > QuickSMS) for the API key, signing secret and sender ID, with a balance check and a test message.
- `quicksms_send()` and `quicksms_balance()` for other plugins and themes, and the `quicksms_send_sms` action.
- Signed requests for keys that require them, and a reference on every send so a repeated try never sends or charges twice.
- The key can be kept in `wp-config.php` instead of the database.
