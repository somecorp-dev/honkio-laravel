# Changelog

Versions are published to Packagist from a read-only mirror by hand; a version without a date is not published yet.

## 0.10.2

Requires `honkio/honkio-php` 0.10.2, which carries the changes below.

### Fixed

- A send the API is still working on after a timeout is waited out instead of reported as failed, and a 502, 503 or 504 from a gateway is retried on a GET or a send with an idempotency key.

### Added

- When a send's outcome is unknown (no answer, a 409 or a 5xx), the exception's `$idempotencyKey` holds the key it carried.
- Webhooks: `message.received` can carry `matched_keyword`, the `id` and `word` of your own SMS keyword that the text matched, or null. HonkIO answers those texts itself, so skip them if your code replies to texts too. Keywords are set up in the dashboard, not through this SDK.

## 0.10.1 (2026-12-22)

Requires `honkio/honkio-php` 0.10.1, which carries the fixes below.

### Fixed

- HonkIO Auth: a refresh answered 401 (`invalid_client`: the client secret was rotated or mistyped) no longer signs users out. The session is kept within the same 24-hour limit as in an outage, the request goes through on the old tokens, and an error is logged at most once a minute.
- HonkIO Auth: tokens from a refresh or a sign-in callback signed with a key published moments ago make the helpers fetch the signing keys again at once, instead of being refused. Tokens a caller presents still can't cause extra fetches.

## 0.10.0 (2026-12-22)

### Added

- Picture messages (MMS). With `honkio/honkio-php` 0.10.0, `Honkio::messages()->send(['pictures' => [['content' => $base64]]])` sends 1 to 5 JPEG, PNG or GIF pictures, up to 10 MB each and 20 MB together; `body` is then an optional caption. One flat price however many pictures or long the caption (`picture_message_price_cents` and `picture_message_inbound_price_cents` in `Honkio::pricing()->get()`). `Honkio::messages()->picture($id, $position)` downloads one picture's bytes, sent or received, and a message carries `pictures` (position, type, size, dimensions and url). A recurring schedule's `sms` or `group_sms` target takes `pictures` the same way; `Honkio::schedules()->get()` returns them and `Honkio::schedules()->list()` leaves them out.
- `Honkio::pictureMessages()` on the facade: `get()`, `update(['enabled' => $on])` and `updateNumber($id, ['enabled' => $on])` read and change the switches: one for the account and one for each number, each turning sending and receiving pictures on together. Changing one needs a live key.
- New error codes: `PICTURE_MESSAGES_OFF` (403, a switch is off), `PICTURE_REFUSED` (422, `details.reason`) and `PICTURE_MESSAGES_COMING_SOON` (501, until picture messages are available). `ATTACHMENT_MALWARE_DETECTED` and `ATTACHMENT_SCAN_UNAVAILABLE` cover pictures too. The `message.received` event has `pictures` on a picture message, beside `media_count`.

### Changed

- With `honkio/honkio-php` 0.10.0, `ATTACHMENT_SCAN_UNAVAILABLE` (503) is retried like `CARRIER_UNAVAILABLE`, after its `Retry-After` (60 seconds). If retrying does not help, the mail transport throws it as the SDK exception, not a `TransportException` like other 5xx: a failover or round-robin mailer does not move on to another transport, so the attachments are never sent without HonkIO's malware check. Queued mail is retried by the queue as usual.
- The API now checks every email attachment and every secure message file for malware before anything is sent, stored or charged. New error codes: `ATTACHMENT_MALWARE_DETECTED` (422, `details.filename` and `details.signature`), `EMAIL_ATTACHMENT_NOT_SCANNABLE` (422, an email archive too deep or too large to scan completely), `SECURE_MESSAGE_FILE_TYPE_REFUSED` (422, `details.reason`: `executable`, `macros`, `encrypted`, `web_page`, `type` or `too_complex`) and `ATTACHMENT_SCAN_UNAVAILABLE` (503, `Retry-After`). `EMAIL_ATTACHMENT_TYPE_BLOCKED` now also covers a program or script recognized by its content, whatever its name. The 422s are never retried.

## 0.9.0 (2026-12-21)

Requires `honkio/honkio-php` ^0.9.

### Added

- `Honkio::secureMessages()` on the facade: Secure SMS and secure email (`/v1/secure-messages`), now available, with `send`, `list`, `get`, `content`, `resend` and `revoke`. The text and files are stored encrypted at rest in Canada and the recipient reads them on a HonkIO page after a one-time code. `content()` needs the separate `secure_message_content` permission (an API key only if it was created with it). `resend()` is never retried automatically, as in the PHP SDK. Webhook events `secure_message.*` come through the PHP SDK's `WebhookEvents`. Needs the PHP SDK's `secureMessages` resource (honkio/honkio-php 0.9.0).
- `Honkio::secureMessages()->get($id)` carries `can_read_content`, and sending or resending throws `SECURE_MESSAGES_DISABLED` (403) while HonkIO support has switched secure messages off for the account, as in the PHP SDK; recipients cannot open messages already sent while it is off.
- `Honkio::secureMessages()->list([...])` takes `channel` (`sms` or `email`) to list only Secure SMS or only secure email (from `honkio/honkio-php`).

### Changed

- An API key created without `permissions` no longer inherits opt-in permissions (`codes`, `secure_message_content`) from the key that created it; ask for them by name.

## 0.8.0 (2026-12-19)

Requires `honkio/honkio-php` ^0.8.

### Added

- `Honkio::schedules()` on the facade: recurring sends (`/v1/schedules`), with `create`, `preview`, `list`, `get`, `update`, `pause`, `resume`, `skip`, `delete` and `runs`. A schedule's `rule` is a 5-field `cron` or an `nth_weekday` (`weekday`, `nth` 1-4 or -1, `time`), run in an IANA `timezone`; its `target` is one of `sms`, `email`, `push`, `notify` or `group_sms` with that endpoint's body. Each run is charged and checked when it goes out, as a send you make yourself.
- Webhook events `schedule.run.succeeded`, `schedule.run.refused`, `schedule.paused` and `schedule.ended`, through the PHP SDK's `WebhookEvents`.
- `Honkio::schedules()->create($params, $idempotencyKey)` (from honkio/honkio-php) sends an Idempotency-Key, generated per call when you give none and kept across retries: a retried create returns the first schedule instead of making a second one.
- `sched:` is a reserved Idempotency-Key prefix, like `notify:`: HonkIO uses it for the sends a schedule makes, so do not start your own keys with it.
- A schedule's `paused_reason` can be `admin_disabled`: HonkIO support switched recurring schedules off for the account, and creating, resuming or editing a schedule to send throws `SCHEDULES_DISABLED` (403) until support switches them back on.

## 0.7.0 (2026-12-08)

Requires `honkio/honkio-php` ^0.7.

### Added

- `Honkio::codes()->send(['to' => ..., 'body' => ...])` on the facade: a sign-in code you were given, such as an identity provider's multi-factor text (`POST /v1/codes`), from one of your local numbers. No consent record is needed and the body is never stored. Needs a key with the Sign-in codes product, and the `honkio/honkio-php` release that adds `codes`.

## 0.6.0 (2026-11-24)

Requires `honkio/honkio-php` ^0.6.

### Added

- `Honkio::monthlyBilling()->get()` on the facade: monthly billing (`GET /v1/monthly-billing`), read-only. Needs the `honkio/honkio-php` release that adds `monthlyBilling`.
- Webhook events `account.monthly_charge_succeeded`, `account.monthly_charge_failed` and `account.monthly_billing_held`, through the PHP SDK's `WebhookEvents`.

## 0.5.0 (2026-11-17)

Requires `honkio/honkio-php` ^0.5.

### Added

- `Honkio::pricing()` on the facade: the current prices (`GET /v1/pricing`). Needs the `honkio/honkio-php` release that adds `pricing`.

## 0.4.0 (2026-11-06)

Requires `honkio/honkio-php` ^0.4.

### Added

- `HonkioMessage::template($idOrAlias, $variables, $language)` and `HonkioPushMessage::template(...)` send a stored template's SMS or push part in place of the text, in English or French (`'en'` or `'fr'`, null for the template's default language).
- **Breaking:** `Honkio::templates()` on the facade now manages all templates (`/v1/templates`), the PHP SDK's resource for templates with email, SMS and push parts in English and French (an SMS-only or French template can now be made from code). The email-only resource (`/v1/email-templates`) is now `Honkio::emailTemplates()` (deprecated).
- Notify through the `Honkio` facade, held back until it launches like push: `Honkio::notify()->send([...])`, `Honkio::notifications()->get($id)` and `->list()`, and `Honkio::recipients()->upsert($userId, [...])`, `update`, `get`, `list` and `delete` (the API answers `501 NOTIFY_COMING_SOON` until then). Needs the `honkio/honkio-php` release that adds them.
- `HonkioPushMessage` gains `badge()`, `sound()`, `threadId()`, `ttl()` and `priority()` (`'high'` or `'normal'`), sent to the API as `badge`, `sound`, `thread_id`, `ttl` and `priority`. Unset options are left out; a zero badge or ttl is sent.
- Scheduled SMS and push, through `honkio/honkio-php` 0.4: `scheduled_at`, `expires_at`, and `update` and `cancel` on `messages` and `push`.

### Changed

- **Breaking:** push payload encryption now uses a key per device instead of one per app, through the PHP SDK. `Honkio::push()->encryption` (`set()`, `listKeys()`, `createKey()`, `activateKey()`, the per-app key resource) is removed: push is not launched yet. `Honkio::push()->devices->register()` takes `encryption_public_key` (the public key the HonkIO Swift or Android push package generated on the device; `null` removes the stored key) and the device it returns has `encryption_key_id`. `Honkio::push()->apps->create()` and `->update()` take `require_encryption`, in place of the app's `encryption_enabled`: `true` refuses a device without a key with `ENCRYPTION_KEY_MISSING`, never sent in plaintext and never charged. `HonkioPushMessage` and the `honkio-push` channel are unchanged.
- A template notification retried by the queue (the same notification, so the same Idempotency-Key) replays the SMS it sent even after the template was changed, republished or deleted. The API binds the key to the template, its variables and its language exactly as sent, so a retry that changes any of them (the template's id for its alias, `1` for `"1"`, or a language left out for the default one named) is refused with `IDEMPOTENCY_KEY_REUSED` instead of sending a second text.

## 0.3.1 (2026-11-02)

Requires `honkio/honkio-php` ^0.3.1.

### Security

- `var_dump` and `print_r` no longer show a secret from what the package builds. The `Honkio` client and the mail transport show `[redacted]` for the API key (through `honkio/honkio-php` 0.3.1). The `honkio` Socialite driver shows `[redacted]` for the client secret, which Socialite keeps in a plain property, and leaves out the request. `HonkioSession` leaves out the session store, which holds the user's tokens. `LaravelCache` leaves out the encrypter, which holds the app key.

## 0.3.0 (2026-10-31)

Requires `honkio/honkio-php` ^0.3.

### Added

- HonkIO Auth sign-in. A `honkio` Socialite driver (install `laravel/socialite` ^5.25): OpenID Connect against your app's own issuer (`HONKIO_AUTH_ISSUER`, read from its discovery document), authorization code with PKCE, a session nonce, `ui_locales` from the app locale, and the ID and access tokens checked before `user()` returns a `Honkio\Laravel\Socialite\HonkioUser` (claims, ID token, token set). `logoutUrl()` builds the sign-out URL.
- `Honkio\Laravel\Auth\HonkioSession` keeps the tokens in the session and applies the outage rule once per request, under a cache lock: users stay signed in while Honkio can't be reached, for at most 24 hours past the access token's expiry, and are signed out as soon as Honkio refuses a refresh. A 429 or 408 lets that request through on the old tokens without marking it offline. A request that waited on the lock takes the new tokens from its own session's last refresh (30 seconds, deleted at sign-out), never from the refresh token alone.
- The `honkio.auth` middleware and a `honkio` auth guard (registered as `auth.guards.honkio` unless you define it) that apply that rule. While Honkio is unreachable, `$request->attributes->get('honkio_auth_offline')` is true.
- `config/honkio.php` gains `auth` (`HONKIO_AUTH_ISSUER`, `HONKIO_AUTH_CLIENT_ID`, `HONKIO_AUTH_CLIENT_SECRET`, `HONKIO_AUTH_REDIRECT_URI`, `HONKIO_AUTH_CACHE_STORE`, `HONKIO_AUTH_LOGOUT_GUARD`); `services.honkio` overrides it. Signing keys are cached, encrypted, in your cache store.
- `Honkio::authApps()` on the facade (through `honkio/honkio-php` 0.3.0). Its `users` resource lists and removes a user's passkeys (`passkeys`, `removePasskey`); `update` with a `hostname` moves an app to a new hostname and `cancelHostnameChange` drops the move; `exports->latest` reads the newest export.
- `HonkioSession::forget()` (and the `honkio` guard's `logout()`) revokes the refresh token at Honkio with `HonkioAuth::revoke()`, which also deletes its refresh memo. The tokens are forgotten even when Honkio can't be reached. A refresh Honkio refused is forgotten without calling it again.
- `LaravelCache` implements `Honkio\Auth\DeletableCache`, so `HonkioAuth::revoke()` deletes the refresh memo, and it holds the outage pause per app for every worker.

## 0.2.0 (2026-10-17)

Requires `honkio/honkio-php` ^0.2.

### Added

- The client's automatic retries (from `honkio/honkio-php` 0.2.0) are set by `max_retries` (default 2; 0 turns them off) and `max_retry_delay` (seconds, default 60) in `config/honkio.php`, from `HONKIO_MAX_RETRIES` and `HONKIO_MAX_RETRY_DELAY`.
- Through `honkio/honkio-php` 0.2.0: `Honkio::sendLimit()->get()` (the daily cap and usage, and each number's carrier queue in `number_queues`), `estimated_send_at` on a sent message, and a `Retry-After` given as an HTTP date.

## 0.1.0 (2026-10-14)

First release. Supports Laravel 12 and 13 on PHP 8.2 or newer (Laravel 11 is end of life and is not supported).

### Added

- `honkio` mail transport (Symfony Mailer) that sends through `POST /v1/emails`. Mail is transactional by default; the header `X-HonkIO-Commercial: true` marks a message commercial, and the API's refusals are thrown as the SDK's exceptions.
- `honkio` SMS notification channel with `HonkioMessage`, sending an idempotency key derived from the notification id and the recipient so a retried queued job never sends twice.
- `Honkio` facade and a shared `Honkio\Honkio` client built from `config/honkio.php` (`HONKIO_API_KEY`, `HONKIO_BASE_URL`, `HONKIO_SMS_FROM`), publishable under the tag `honkio-config`.
