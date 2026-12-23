# honkio/laravel

[HonkIO](https://honkio.ca) for Laravel: a mail transport, an SMS notification channel and HonkIO Auth sign-in on top of [`honkio/honkio-php`](https://honkio.ca/docs/sdk). Canadian SMS and email, with CASL built in. Data is stored in Canada (ca-central-1).

- PHP 8.2 or newer, Laravel 12 or 13 (auto-discovered, no manual provider registration)
- The client retries what waiting fixes (a number's per-minute sending rate, the carrier asking to slow down), at most 2 times by default, with an idempotency key so its retries never send twice; see [Retries](#retries). Notifications carry an idempotency key derived from the notification, so a retried queued job cannot send or charge twice either. Queued mail is not deduplicated across job retries: each send gets a new generated key, so a job retried after a timeout can send twice.

## Install

```sh
composer require honkio/laravel
```

Create a key in the dashboard under API Keys, Create key (<https://honkio.ca/dashboard/keys>). Start with a test key (`mk_test_...`): nothing is delivered or charged.

```dotenv
HONKIO_API_KEY=mk_test_...
HONKIO_SMS_FROM=+14165550100
# MAIL_MAILER=honkio
```

`HONKIO_SMS_FROM` is the default sending number for SMS. `HONKIO_BASE_URL` is only for pointing at another API host. `HONKIO_MAX_RETRIES` (default 2; 0 turns retrying off) and `HONKIO_MAX_RETRY_DELAY` (seconds, default 60) set the client's [retries](#retries). To edit the config, publish it:

```sh
php artisan vendor:publish --tag=honkio-config
```

A missing key fails the first time HonkIO is used, not when the application boots.

## Email

Add a mailer to `config/mail.php`:

```php
'mailers' => [
    'honkio' => ['transport' => 'honkio'],
],
```

Then `MAIL_MAILER=honkio`, or `Mail::mailer('honkio')->to(...)->send(...)`. The `from` address must belong to a verified sending domain on your account. From, to, cc, bcc, reply-to, subject, text, HTML, custom headers and attachments are all sent (if a custom header name is repeated, the last value is sent). The header `X-HonkIO-Commercial` accepts only `true` or `false`; any other value throws before anything is sent.

Email is **transactional by default**. A marketing message must say so, and then the API holds it to CASL: consent on file, and one recipient per message. Mark a Mailable commercial with a header, which the transport removes and sends as `is_commercial: true`:

```php
use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

class SpringSale extends Mailable
{
    public function build(): static
    {
        return $this
            ->subject('Spring sale')
            ->view('mail.spring-sale')
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader('X-HonkIO-Commercial', 'true'));
    }
}
```

If the API refuses a message (for example `EMAIL_COMMERCIAL_MULTI_RECIPIENT`, or no consent), the SDK exception is thrown from `Mail::send()`, so Laravel's normal failure handling applies. Server errors (5xx) and connection failures arrive as a Symfony `TransportException` with the SDK exception as `getPrevious()`, which is what lets Laravel and the queue treat them as retryable; 4xx refusals arrive as the SDK exception itself. Queued mail is retried by the queue as usual. Attachments are checked for malware before anything is sent or charged: a match (`ATTACHMENT_MALWARE_DETECTED`) or a program or script (`EMAIL_ATTACHMENT_TYPE_BLOCKED`) is a 422 and is not retried. `ATTACHMENT_SCAN_UNAVAILABLE`, when the check cannot run, is a 503 but arrives as the SDK exception, not a `TransportException`: a failover or round-robin mailer does not move on to its next transport, so the attachments are never sent without the check. Queued mail is retried by the queue as usual.

The API reserves some headers and refuses a message that sets one with `EMAIL_HEADER_INVALID`: `List-Unsubscribe`, `List-Unsubscribe-Post`, `Content-Disposition`, `ARC-*` and `X-SES-*`.

## SMS notifications

```php
use Honkio\Laravel\Notifications\HonkioMessage;
use Illuminate\Notifications\Notification;

class ShipmentSent extends Notification
{
    public function via($notifiable): array
    {
        return ['honkio'];
    }

    public function toHonkio($notifiable): HonkioMessage
    {
        return HonkioMessage::create('Your order has shipped.')
            ->from('+14165550100'); // optional, defaults to HONKIO_SMS_FROM
    }
}
```

The recipient number (E.164) comes from the notifiable:

```php
class User extends Authenticatable
{
    use Notifiable;

    public function routeNotificationForHonkio($notification): ?string
    {
        return $this->phone_number;
    }
}
```

A notifiable with no number is skipped without calling the API. Every recipient needs consent on file under CASL.

## The client and the facade

```php
use Honkio\Laravel\Facades\Honkio;

Honkio::messages()->send(['from' => '+14165550100', 'to' => '+16135550123', 'body' => 'Hi']);
Honkio::consents()->check(['phone_number' => '+16135550123']);
Honkio::sendLimit()->get(); // the daily cap and usage, and each number's carrier queue (number_queues)
Honkio::pricing()->get(); // current prices in CAD cents (message_cost_cents, verification_cost_cents, ...)
Honkio::monthlyBilling()->get(); // monthly billing: status, credit limit, amount owed, next charge (read-only)
```

`Honkio\Honkio` is bound as a singleton, so you can also type-hint it. See the [PHP SDK](https://honkio.ca/docs/sdk) for every resource.

## Schedules

A schedule stores one send and a rule for when it repeats, in a time zone, such as an appointment reminder every Monday. Each run is an ordinary send, checked and charged when it goes out. `rule` is a 5-field `cron` or an `nth_weekday`; `target` holds one of `sms`, `email`, `push`, `notify` or `group_sms` with that endpoint's body.

```php
use Honkio\Laravel\Facades\Honkio;

$schedule = Honkio::schedules()->create([
    'name' => 'Monday appointment reminders',
    'rule' => ['cron' => '0 9 * * 1'], // Mondays at 09:00
    'timezone' => 'America/Toronto',
    'target' => ['sms' => ['from' => '+14165550100', 'to' => '+16135550123', 'body' => 'Reminder: your appointment is this week.']],
], idempotencyKey: 'reminders-patient-42'); // a retried create returns this schedule, never a second one

$page = Honkio::schedules()->list(['status' => 'active', 'limit' => 20]); // $page['data'], $page['has_more'], $page['next_cursor']
Honkio::schedules()->pause($schedule['id']);
Honkio::schedules()->resume($schedule['id']); // from the next occurrence after now; missed runs are not sent
```

`create` always sends an `Idempotency-Key`: yours, or a generated one kept across retries. A key limited to some numbers or domains must name a `from` it may use, and sees only its own schedules, so a `list` page can come back short while `has_more` is true.

## Secure SMS

The resource is `secureMessages()`, and each item it sends is a secure message. A secure message sends text and files to one recipient without putting them in a text or an email. HonkIO stores the content encrypted at rest in Canada. The recipient gets a short notice with a link, by text or by email, opens the link and enters a one-time code to read the message on a HonkIO page; an optional `secret` adds a question after the code.

```php
use Honkio\Laravel\Facades\Honkio;

$message = Honkio::secureMessages()->send([
    'to' => $customer->phone, // or an email address, for a notice by email
    'from' => '+14165551234',
    'body' => 'Your statement is ready.',
    'reference' => 'Statement ' . $statement->id, // shown in the notice, never content
], idempotencyKey: 'statement-' . $statement->id); // a retried send returns this message, never a second one

$current = Honkio::secureMessages()->get($message['id']); // status, counters, times; never the content
Honkio::secureMessages()->resend($message['id']); // a new link and a fresh notice; the old link stops working
Honkio::secureMessages()->revoke($message['id']); // the link stops and the content is deleted at once
```

`send` always sends an `Idempotency-Key`: yours, or a generated one kept across retries. `content($id)` reads back what you sent and needs the separate `secure_message_content` permission, which a key has only if it was created with it. Each `resend` is a paid resend (at most 5 for each message) and is never retried automatically. A notice by text needs CASL consent on file, like any text.

## Picture messages

A picture message (MMS) carries 1 to 5 JPEG, PNG or GIF pictures, up to 10 MB each and 20 MB together, with `body` as an optional caption. HonkIO shrinks them to fit the 600 KB carriers accept, except a GIF, which must fit as it is. `content` is the file in base64.

Picture messages are off until you turn them on, for the account and then for each number. Each switch turns sending and receiving pictures on together.

```php
use Honkio\Laravel\Facades\Honkio;

Honkio::pictureMessages()->update(['enabled' => true]); // the account; needs a live key
Honkio::pictureMessages()->updateNumber('pn_123', ['enabled' => true]); // one number, by its id

$message = Honkio::messages()->send([
    'from' => '+14165551234',
    'to' => '+16045559876',
    'body' => 'Your order is ready.', // optional
    'pictures' => [['content' => base64_encode(file_get_contents('order.jpg'))]],
], idempotencyKey: 'order-1042');

file_put_contents('copy.jpg', Honkio::messages()->picture($message['id'], 0));
```

A picture message costs one flat price to send and one to receive, however many pictures or long the caption (`picture_message_price_cents` and `picture_message_inbound_price_cents` in `Honkio::pricing()->get()`). It needs CASL consent, and works with a scheduled time, a template and an idempotency key like any text. A [recurring schedule](#schedules)'s `sms` or `group_sms` target takes `pictures` too: they are checked and shrunk when you save it, `Honkio::schedules()->get()` returns them in base64 and `Honkio::schedules()->list()` leaves them out. A group run costs the flat price for each member. A refusal throws with its code: `PICTURE_MESSAGES_OFF` (403) when a switch is off, `PICTURE_REFUSED` (422, `details['reason']`) when the pictures cannot be sent, and `ATTACHMENT_MALWARE_DETECTED` (422). Nothing is sent or charged for any of them.

A `message.received` event for a picture message has `media_count`, how many files the sender included, and `pictures`, the ones that were kept, in the same shape as on the message. Download each with `picture($id, $position)`; a picture is deleted when its message text is, and is then `NOT_FOUND`.

## Signing users in with HonkIO Auth

HonkIO Auth is hosted, passwordless sign-in (email code or link, text code, passkeys) on a hostname you own, with users stored in Canada. Create an app in the dashboard, publish its DNS records, and add your callback URL to its redirect URIs. Then:

```sh
composer require laravel/socialite
```

```dotenv
HONKIO_AUTH_ISSUER=https://login.example.ca
HONKIO_AUTH_CLIENT_ID=...
HONKIO_AUTH_CLIENT_SECRET=...   # leave empty for a public client
HONKIO_AUTH_REDIRECT_URI=/auth/honkio/callback
```

```php
use Honkio\Laravel\Auth\HonkioSession;
use Laravel\Socialite\Facades\Socialite;

Route::get('/login', fn () => Socialite::driver('honkio')->redirect())->name('login');

Route::get('/auth/honkio/callback', function (HonkioSession $session) {
    $user = Socialite::driver('honkio')->user(); // tokens checked: issuer, audience, signature, nonce
    $session->login($user);                       // keeps the tokens in the session, server-side
    // With your own users table, also: Auth::login(User::firstOrCreate(['honkio_id' => $user->getId()], [...]));
    return redirect()->intended('/');
});

Route::middleware('honkio.auth')->group(function () {
    Route::get('/account', fn () => view('account'));
});

Route::post('/logout', function (HonkioSession $session) {
    $url = $session->logoutUrl(url('/')); // signs out of the hosted page too
    $session->forget();                   // forgets the tokens and revokes the refresh token at HonkIO
    return $url ? redirect()->away($url) : redirect('/');
});
```

`forget()` (and `Auth::guard('honkio')->logout()`) revokes the refresh token at HonkIO, so it can't be used again, and forgets the tokens even when HonkIO can't be reached.

Without a users table of your own, use the `honkio` guard instead of `honkio.auth`: `Route::middleware('auth:honkio')`, and `Auth::guard('honkio')->user()` is a `Honkio\Laravel\Auth\HonkioUser` with the ID token's claims (`sub`, `email`, `org_id`, `org_role`, ...).

**Outages.** Users already signed in stay signed in while HonkIO is down: once their access token (10 minutes) expires, the middleware and guard try to refresh it, and if HonkIO can't be reached (a connection error, a timeout or a 5xx) they let the request through on the old tokens, with `$request->attributes->get('honkio_auth_offline')` set, for at most 24 hours past the expiry. A 429 or 408 from HonkIO lets that request through on the old tokens too (without `honkio_auth_offline`, since HonkIO is up), and the next request asks again. So does a 401, which means HonkIO refused `HONKIO_AUTH_CLIENT_SECRET` (rotated or mistyped), not the session: an error is logged at most once a minute, and a deploy with the right secret picks every session up. A refresh HonkIO refuses (the session was revoked, the user blocked or deleted, or removed from the organization) signs the user out at once: the tokens are forgotten, the guard named in `HONKIO_AUTH_LOGOUT_GUARD` (your own, such as `web`) is logged out, and the browser is sent to the `login` route (JSON requests get 401). Once 3 different sessions in a row can't reach HonkIO within 10 seconds, refreshes for that app skip HonkIO for 15 seconds and let requests through the same way, so they don't each wait on a timeout; the pause is kept in the cache store, per app, so every worker sees it and your other apps don't. New sign-ins need HonkIO to be up.

Refresh tokens rotate and reusing an old one can end the session, so refreshes take a cache lock per session, and a request that waited on another's refresh reads the new tokens from that session's entry in the cache (kept 30 seconds, readable only with the same session id, deleted at sign-out). Use a cache store every worker shares (`HONKIO_AUTH_CACHE_STORE`, Redis or the database) so the lock, that entry and the cached signing keys are shared. Cached values are encrypted with your app key.

A sign-in code you were given, such as an identity provider's multi-factor text, goes out with `Honkio::codes()->send(['to' => '+16135550123', 'body' => 'Your code is 482913'])`. The body must be only the code (4 to 10 digits, no link, at most 2 segments), no consent record is needed, and the key needs the Sign-in codes product.

To check bearer tokens in an API, or to manage apps, users and organizations, see the PHP SDK's [HonkIO Auth section](https://honkio.ca/docs/sdk): `app(Honkio\Auth\HonkioAuth::class)->verifyAccessToken($token)` uses the same settings, and `Honkio::authApps()` the API key. For example, `Honkio::authApps()->users->passkeys($appId, $userId)` lists a user's passkeys and `Honkio::authApps()->users->removePasskey($appId, $userId, $passkeyId)` removes one (the user is told, and their sessions end). `Honkio::authApps()->update($appId, ['hostname' => 'auth.example.ca'])` moves an app to a new hostname once its records are proven (`cancelHostnameChange($appId)` drops the move), and `Honkio::authApps()->exports->latest($appId, $stepUpToken)` reads the newest export, with a fresh download link for the key that requested it.

For a second app, build another provider: `Socialite::buildProvider(Honkio\Laravel\Socialite\HonkioProvider::class, $config)->forIssuer('https://login.other.ca')`.

## Retries

The client sends a call again, after the wait the API asks for, when the API refused it only because it should wait: `NUMBER_RATE_LIMITED` (the sending number already has a minute of message segments waiting at the carrier), `CARRIER_THROTTLED` and `CARRIER_UNAVAILABLE` (nothing was sent or charged), `ATTACHMENT_SCAN_UNAVAILABLE` (the malware check on an email's or a secure message's files, or a text's pictures, could not run; nothing was sent or charged), and `RATE_LIMITED` or a connection failure on a GET or a send with an idempotency key. `CARRIER_TIMEOUT` (the message may have gone out) and the daily, per-recipient and pause limits are never retried. By default it retries at most 2 times and does not wait out a wait longer than 60 seconds; then the exception is thrown as usual, and the queue's own retries apply.

Each wait blocks the worker. On a queue that retries jobs itself, you can turn the client's retries off with `HONKIO_MAX_RETRIES=0`, or lower `HONKIO_MAX_RETRY_DELAY`. Messages and email always carry an idempotency key, so the client's retries never send twice.

## Developing

This package lives in the HonkIO monorepo and is tested against the PHP SDK on the same commit:

```sh
cd sdk/laravel
bin/use-local-php-sdk.sh   # adds a path repository for ../php to composer.json; do not commit that change
composer update
vendor/bin/phpunit
```

The script is idempotent, and CI runs it before installing. `composer.lock` is not committed, so use `composer update` locally: `composer install` against a lock from an older checkout skips dependencies added since (for example `laravel/socialite`, which the Socialite tests need).

## Testing your own code

Use Laravel's fakes: `Mail::fake()` for mail and `Notification::fake()` for the SMS channel. To test the real transport or channel against canned API answers, bind a `Honkio\Honkio` built with a Guzzle `MockHandler` client (`new Honkio\Honkio('key', ['http_client' => $client])`). `Honkio\Honkio` is `final`, so Mockery's `shouldReceive` does not work on it.

## License

MIT
