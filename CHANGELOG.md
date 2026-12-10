# Changelog

All notable changes to `monad/clarity` are documented in this file. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); this project adheres to
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Documentation
- **`ReleaseNotes_1.18.0.md` §5.2 now records the whole 1.18.0 checklist.** The release commit
  could tick only what was done in this repository before the tag. This post-tag record ticks,
  with their evidence:
  - the `mitosis health` run against 1.18.0 resolved from Packagist, and a served page that signs
    its CSRF token;
  - the tag, Packagist and the GitHub Release;
  - website documentation: the HMAC page's new "An empty key" section (`monad-www` #63);
  - the skeleton mirrors, Status line and upgrade section, done in skeleton 1.4.2.

## [1.18.0] - 2026-12-10

`Utils\HMAC` refuses an empty key, so a blank secret can no longer make `Csrf`, `Authentication`
or `SignedURL` issue a token anyone could forge. Skeleton 1.3.0 refused a blank `APP_SECRET` only
in projects created from it on; this reaches every application through Composer. It is a minor
under `ReleasePolicy.md`'s exception for security fixes, because an application signing under a
blank secret now fails where it signs. `ReleaseNotes_1.18.0.md` records the decisions.

### Security
- **`Utils\HMAC` refuses to sign with an empty key, and nothing verifies under one.** `sign()`
  throws an `InvalidArgumentException`. `verify()` returns `false`, even for a signature made
  with the empty key. Anyone can compute an HMAC under the empty key, so a blank secret made
  Clarity issue tokens anyone could forge. Measured on 1.17.0 with `hmacSecret: ''`:
  - a session-less CSRF token forged with `hash_hmac('sha256', $nonce, '')` was accepted (200);
  - a password-reset token forged the same way resolved to the user id written into it.

  The CSRF forgery needs nothing. The reset forgery needs the target's user id, which is not
  secret, though a UUID is hard to guess. Both are now rejected: 403 and `null`.

  Skeleton 1.3.0's `AppSecret` already refuses a blank `APP_SECRET`, but only in projects created
  from 1.3.0 on. This check reaches every application through `composer update monad/clarity`
  (`Architecture.md` §1).

  Worth knowing:
  - **An application that signs under a blank secret now fails where it signs.**
    `Csrf::tokenFor()`, `Authentication::issueEmailVerificationToken()` and
    `issuePasswordResetToken()`, and `SignedURL::sign()` throw. The skeleton's `public/index.php`
    calls `tokenFor()` on every request, so such an application fails every web request until
    the secret is set. That is the intent: it was issuing forgeable tokens. The break comes at
    the first signature, not at boot, so an application that never signs is unaffected.
  - **Before skeleton 1.3.0, a set secret could still arrive empty.** Those projects read
    `APP_SECRET` with `getenv()`, which sees nothing set only in `.env`, so they may be signing
    with `''` although `.env` sets the secret. Skeleton 1.3.0's CHANGELOG describes the fix to
    copy.
  - **Verification fails closed instead of throwing.** A token checked under a blank secret gets
    the same answer as any bad token: a 403, `null`, or a `CheckoutException`. A throwing
    `verify()` would have turned into a 500 the 403 that the skeleton's `AppSecretTest` asserts,
    breaking that test in every project created from 1.3.0 on.
  - **A test that forges with `HMAC::sign($data, '')` now errors.** Forge with `hash_hmac()`.
    The Checkout contract suite's callback helpers did this. They now call `hash_hmac()`, and
    no assertion changed.
  - **The Paddle and Stripe adapters are unchanged.** Both already refused an empty webhook
    secret before reaching `HMAC`.

### Documentation
- **`ReleaseNotes_1.17.0.md` §5.2 now records the whole 1.17.0 checklist.** The release commit
  could tick only what was done in this repository before the tag. This post-tag record ticks,
  with their evidence:
  - the `mitosis health` run against 1.17.0 resolved from Packagist;
  - the tag, Packagist and the GitHub Release;
  - website documentation, which needs no change because 1.17.0 changes no behaviour;
  - the skeleton mirrors, Status line and upgrade section, done in skeleton 1.4.1.

## [1.17.0] - 2026-12-10

Announces the first deprecation in Clarity: from 2.0.0, `MailAdapters\Smtp` refuses unencrypted
SMTP to a host that is not local. Nothing changes in 1.x, and nothing in `src/` changes in this release;
it is a minor because `ReleasePolicy.md` announces a deprecation in one. It also writes down the rule that
anything an existing application must receive ships in Clarity, never only in a skeleton file.
`ReleaseNotes_1.17.0.md` records the decisions.

### Deprecated
- **From 2.0.0, `MailAdapters\Smtp` refuses `SmtpEncryption::None` for a host that is not
  local.** `None` was always meant for a relay on this machine or a private network, such as
  Mailpit (`ReleaseNotes_1.6.0.md` §2.11), but nothing in Clarity enforces that, so a
  development `.env` copied to a server sends mail, and any SMTP credentials, in the clear.
  Skeleton 1.4.0's `config/mail.php` refuses it, but only in projects created from 1.4.0 on.
  In 2.0.0 the constructor throws `InvalidArgumentException` for the hosts that check refuses,
  with "local" defined the same way: an IPv4 address outside the global range, an IPv6 address
  that is loopback, unique-local or link-local (an IPv4-mapped one judged as its IPv4 address),
  a dotless name starting with a letter, or a name
  under `.localhost`, `.internal`, `.local` or `.home.arpa`. Nothing changes in 1.x. If you
  construct `Smtp` with `None`, point it at a local or private relay, or switch to `StartTls` or
  `ImplicitTls`, before upgrading.

  No warning is raised at runtime, which `ReleasePolicy.md` asks for "where feasible". Here it
  is not: `Mediator` turns every error that `error_reporting()` allows, `E_USER_DEPRECATED`
  included, into an `ErrorException`, so under the skeleton's bootstrap a warning would fail the
  request just as the refusal will, and `Smtp` has no logger to record it quietly. This entry
  and the note in `API_Contracts.md` are the announcement.

### Documentation
- **What an existing application must receive now ships in Clarity, and that is written down.**
  The skeleton is copied once at `create-project` and never updated, so a change made only to a
  skeleton file reaches new projects alone. Skeleton 1.4.0 showed the cost: its refusal of
  unencrypted SMTP to a public host lives in `config/mail.php` and reached no application created
  before it. `Architecture.md` §1 now states the rule (anything an existing application needs,
  security above all, is built in Clarity and the skeleton file only passes values in), and
  `CLAUDE.md` carries it as a hard rule.
- **Every skeleton release now says what an existing application may want to copy.**
  `ReleasePolicy.md` gains a "Skeleton releases" section: each skeleton CHANGELOG entry ends with
  "Upgrading an existing app", listing each changed file an application owns as recommended or
  optional, with the `git diff` that shows it. Publication checklist item 10 checks that section
  exists, and that nothing it recommends is logic that belongs in Clarity.

## [1.16.3] - 2026-12-10

`MailAdapters\Smtp` now reaches a bare IPv6 host such as `::1`. Only how `SocketTransport`
builds the address it connects to changes, and no signature does.

### Fixed
- **`MailAdapters\Smtp` now connects to a bare IPv6 host such as `::1`.** `SocketTransport`
  placed the host into the address as written, so `::1` became `tcp://::1:1025`, which PHP
  cannot parse: every send failed with `Could not connect to ::1:1025: php_network_getaddresses:
  getaddrinfo for  failed`. An IPv6 literal is now bracketed, and error messages name it as
  `[::1]:1025`. A host already written with brackets, and every IPv4 address or host name,
  connects exactly as before. The TLS peer name is still the host as written. Found while making
  Mailpit the skeleton's default: its `config/mail.php` accepts `::1` as a local relay. A new
  `SocketTransportTest` connects to a real loopback socket for IPv4, bare IPv6 and bracketed
  IPv6, and is skipped where IPv6 loopback is unavailable.

### Documentation
- **A design and plan for Mailpit as the default local inbox**, in
  `resources/docs/superpowers/`. New `monad/skeleton` projects send mail to a local Mailpit, and
  the skeleton's `config/mail.php` refuses `SMTP_ENCRYPTION=none` for a host that is not local
  (`monad-skeleton` #33, `monad-www` #55). Nothing in Clarity's `src/` changed for it: a live
  send confirmed `Smtp` with `SmtpEncryption::None` already delivers to Mailpit.

## [1.16.2] - 2026-12-09

`MetaTag` now picks up its `SEO_*` defaults from a `.env` file, as monad/skeleton loads it. One
private method changes, and no signature does.

### Fixed
- **`MetaTag` now finds its `SEO_*` defaults when they are set in a `.env` file.** It read
  `SEO_DEFAULT_DESCRIPTION`, `SEO_DEFAULT_IMAGE`, `SEO_TWITTER_SITE`, `SEO_LOCALE`,
  `SEO_ORG_NAME` and `SEO_ORG_LOGO` with `getenv()` alone. monad/skeleton loads `.env` with
  phpdotenv's `createImmutable()`, which fills `$_ENV` and `$_SERVER` but never calls
  `putenv()`. So in a skeleton app, every one of those values set in `.env` was ignored without a
  word: pages rendered with no default description, social-preview image or Twitter handle, the
  `en_US` locale, and the app name in place of the organisation's.

  `MetaTag` now reads `$_ENV`, then `$_SERVER`, then `getenv()`. A value set only in the process
  environment still works as before, and unset or empty still means no default. When the same key
  is set in both `$_ENV` and the process environment with different values, `$_ENV` now wins.
  `API_Contracts.md` says so. No signature changes.

## [1.16.1] - 2026-12-06

A mail test no longer fails at random in CI. Nothing in `src/` changes, so an application gets
the same code as 1.16.0.

### Tests
- **`AmazonSesTest::testTheRawDocumentNeverCarriesABccHeader` no longer fails at random.** It
  checked that the raw document's headers never contain the letters `bcc`. The Message-ID and the
  MIME boundary are random hex, and in about 1.5% of runs one of them contained `bcc`, so CI
  failed with no `Bcc:` header present. The test now checks that no header line starts with
  `Bcc:`, in any case, which also catches one on the first line. `MimeMessage` never emitted the
  header, and no code changes.

### Documentation
- **`ReleaseNotes_1.16.0.md` §5.3 now records the 1.16.0 checklist as complete.** The
  release commit could tick only what was done in this repository before the tag. This post-tag
  record ticks the rest, with their evidence:
  - the `mitosis health` run against 1.16.0 resolved from Packagist;
  - the tag, Packagist and the GitHub Release;
  - the skeleton's README line, in `monad-skeleton` #31.

  Item 7, the docs change in `monad-www` #53, is ticked now that it is deployed and the page
  is live.

## [1.16.0] - 2026-12-06

A payer can now change the card their Stripe subscription is charged to, on a page Stripe hosts.
Additive: one method on `StripeSubscription`, and no existing signature or behaviour changes. The
specification is `ReleaseNotes_1.16.0.md`.

### Added
- **`StripeSubscription::paymentMethodUpdateUrl()`.** It returns a link to Stripe's Billing Portal,
  opened directly on its payment-method form. The application redirects the payer there, and
  Stripe sends them back to the `$returnUrl` given. It takes the `sub_` every other subscription
  method takes, reads the customer off it, and sends no idempotency key: a link moves no money,
  and a retry makes a second link and nothing else. A `cs_`, a return URL that is not an absolute
  http(s) URL, and a subscription without a readable customer are refused before the portal is
  called. The method belongs to `StripeSubscription` alone. `Checkout\Subscriptions` is closed, so
  it gains nothing.

Worth knowing:
- **The URL is a bearer credential.** Whoever holds it can manage the customer's billing until it
  expires. Stripe calls it short-lived and publishes no lifetime, and none was measured. Confirm
  the signed-in user owns the subscription first, create a link per visit, and never store or log
  one.
- **Renewals charge the payer's new choice.** A subscription started through `createCheckout()`
  keeps the checkout's card as its own default, which outranks the customer's. A live run showed
  the portal clears that override and sets the customer's default, and the next renewal was
  charged to the new method. That was measured on `active`, `trialing` and `past_due`
  subscriptions; a card changed while `paused` was not tried.
- **Changing the card does not pay an open invoice.** A `past_due` subscription stays `past_due`
  until Stripe's next scheduled retry, which charges the new method.
- **The account's default portal configuration is used.** Save one in the Stripe Dashboard for
  each mode, with payment-method updates on. If updates are switched off, Stripe refuses with
  HTTP 400, surfaced as a `CheckoutException`. A sandbox with none saved created one by itself,
  with cancellation enabled and Link offered beside cards. This link shows only the
  payment-method form.

### Tests
- **`StripeSubscriptionTest`** pins the new method in 9 tests, 17 cases:
  - the exact form sent, and no idempotency key;
  - an expanded customer;
  - each local refusal, with no request made, or with no portal call for a missing customer;
  - Stripe's live 400 body for a disabled card flow;
  - an answer without a URL;
  - `past_due`, `paused` and `canceled` subscriptions served.

  No existing test changed. The suite is 1579 tests.

### Documentation
- **`ReleaseNotes_1.15.0.md` §5.3 now records the 1.15.0 checklist as complete.** The
  release commit could tick only what was done in this repository before the tag. This
  post-tag record ticks the rest, with their evidence:
  - the `mitosis health` run against 1.15.0 resolved from Packagist;
  - the tag, Packagist and the GitHub Release;
  - the skeleton's `RepoMap.md` mirror sync and README line, in `monad-skeleton` #30.

  Item 7, the docs change in `monad-www` #51, is ticked now that it is deployed and the page
  is live.

## [1.15.0] - 2026-12-06

Code that manages subscriptions can now accept either gateway through one type,
`Checkout&Subscriptions`, and one contract suite holds all four Checkout adapters to the same
promises. No adapter's signatures or behaviour change, and `Checkout` gains no abstract method.
See `ReleaseNotes_1.15.0.md`.

### Added
- **`Services\Checkout\Subscriptions`**, an interface that `PaddleSubscription` and
  `StripeSubscription` both implement. It declares the eight subscription methods the two
  adapters already shared: `subscriptionReferenceOf()`, `retrieveSubscription()`,
  `parseSubscriptionCallback()`, `cancel()`, `removeScheduledChange()`, `pause()`, `resume()` and
  `changePlan()`. Until now, code that managed subscriptions had to name one adapter class. It can
  now type-hint `Checkout&Subscriptions` and accept either. Neither adapter's signatures or
  behaviour change, and `Checkout` gains no abstract method. A gateway without subscriptions does
  not implement the interface, which keeps the reason `ReleaseNotes_1.4.0.md` §2.2 gave for
  leaving these methods off `Checkout`.

Worth knowing:
- **The same type does not mean the same behaviour.** Each adapter still refuses an option its
  gateway cannot honour, before any request is sent. Code that stays inside the subset both accept
  runs unchanged on either gateway; `API_Contracts.md` lists that subset.
- **`changePlan()` through the interface takes no idempotency key**, because Paddle accepts none.
  `StripeSubscription::changePlan()` still takes `$idempotencyKey` when called on the adapter
  itself.
- **The interface is closed.** Adding a method to it later is semver-major, as a fifth abstract
  method on `Checkout` would be, because an application's own implementation would stop
  compiling.
- `API_Contracts.md` documented `PaddleSubscription::pause()`'s `$onResume` as defaulting to
  `StartNewBillingPeriod`. The code has always declared `?ResumeBilling $onResume = null`, which is
  now what the document says. The same section also said the adapter adds seven methods of its
  own, above a list of eight; it now says eight.

### Tests
- **One contract suite now holds all four Checkout adapters to the same promises**, in
  `resources/tests/Services/CheckoutAdapters/Contract/`. Code typed only as `Checkout` runs one
  sale through each adapter: it opens a checkout, settles it with a signed callback, re-queries
  it, refunds part of it, and records every step in `TransactionLedger`. The suite also checks
  the callback refusals `Checkout::parseCallback()` promises, and that a gateway's 400 becomes a
  `CheckoutException` naming the gateway. It asserts only what holds on every gateway, so a
  refund's own status and the reference it reports are left alone. Each adapter's mocked
  gateway answers only the requests the scenario makes, so a refund sent against the wrong
  payment fails the test. Breaking one adapter at a time showed the suite fails the right
  tests: a status mapping, `cs_` refund resolution, case-insensitive headers, partial-refund
  amounts, the reference a callback names, and either trait's guard against a missing webhook
  secret, which the suite tests with a forgery signed with the empty key. No adapter changed.
  The suite is mocked, so it does not replace the live gate.
- **`SubscriptionsTest`** calls every `Subscriptions` method through the intersection type with
  named arguments on both gateways, and compares each adapter's parameter names with the
  interface's. No existing test was modified. The suite is 1562 tests.

### Documentation
- **`ReleaseNotes_1.4.0.md` §2.2 is amended in place.** It said an application that wants
  subscriptions types the adapter class, which held while `PaddleSubscription` was the only one.
  It now says `Checkout&Checkout\Subscriptions`, and marks the change *Overridden in 1.15.0*, as
  `ReleaseNotes_1.11.0.md` marks its own superseded step. The section's reasoning for keeping
  subscription methods off `Checkout` is unchanged.
- **`CLAUDE.md` gains a hard rule that `Checkout\Subscriptions` is closed**, beside the rule that
  `Checkout` takes no fifth abstract method.
- **`TestingStrategy.md` says how a new Checkout adapter joins the contract suite**, and that an
  adapter which cannot pass it is a decision for release notes, never an edit to the shared test.
- **`ReleasePolicy.md` item 7 now says the `monad-www` docs change merges after the tag, not
  before it.** It is still written before the tag, as a draft PR. It merges once Packagist lists
  the release and `monad-www` has updated to it. The old wording could not be met: a page marks
  new behaviour with a since-marker such as "Clarity 1.14.1+", and `monad-www`'s
  `VersionMentionsTest` refuses a marker newer than the Clarity it has installed, which before
  the tag is the previous release. 1.14.1 found this, and was released in the new order
  (`monad-www` #45). A docs change with no marker can still merge whenever it is ready.

## [1.14.1] - 2026-12-06

`php mitosis setup` can be run again without failing, and a run that stopped halfway can be
finished. No signature or table definition changes.

### Fixed
- **`php mitosis setup` is now safe to run again.** A second run used to fail with
  `index uq_sessions_digest already exists`. `Schema::createTable()` emits
  `CREATE TABLE IF NOT EXISTS` but always creates the table's indexes, so the first index
  collided. The same flaw meant a run interrupted between `sessions` and `caches` could never
  be finished: every retry died on the `sessions` index before reaching `caches`. Each table is
  now skipped when already present, through the same `hasTable()` check `checkout:install`
  adopted in 1.4.0 for the same reason. MySQL has no `CREATE INDEX IF NOT EXISTS`, so no
  portable clause on the index could do this.

  The success line now reports what the command did:
  `Setup complete: N of 2 tables created (…).` when it created a table, or
  `Setup already complete: the sessions and caches tables were already present.` when it did
  not. It used to be `Setup complete: sessions and caches tables ready.` every time. Both new
  lines still begin `Setup`, so anything matching on `Setup complete` matches a first run as
  before.

### Tests
- `SetupTest` covers a second run, which must change nothing and leave existing rows alone,
  and a run resumed after only `sessions` was created.

### Documentation
- **`ReleaseNotes_1.14.0.md` §5.3 now records the 1.14.0 checklist as complete.** The release
  commit could tick only what was done in this repository before the tag. This post-tag record
  ticks the rest, with their evidence:
  - the `mitosis health` run against 1.14.0 resolved from Packagist;
  - the tag, Packagist and the GitHub Release;
  - the skeleton's `RepoMap.md` mirror sync and README line, in `monad-skeleton` #28.
- **`ReleaseNotes_1.13.0.md` §5.3 now records the 1.13.0 checklist as complete**, a week late.
  Its post-tag record was never written. It ticks items 4, 6, 8 and 9 with their evidence:
  - a `mitosis health` run against 1.13.0 from Packagist, pinned because `^1.0` now resolves
    to 1.14.0;
  - the tag, Packagist and the GitHub Release;
  - the skeleton mirrors, which were already byte-identical. The skeleton's README went from
    `1.12.2` to `1.14.0` in `monad-skeleton` #28, skipping a `1.13.0` line.

## [1.14.0] - 2026-12-06

A migration can now ask MySQL for a text column bigger than 65,535 bytes. Existing `text()`
calls emit exactly what they did before, and no existing signature changes meaning. See
`ReleaseNotes_1.14.0.md`.

### Added
- **`Blueprint::text()` takes a size.** `text('notes', nullable: true, size: TextSize::Medium)`
  creates a `MEDIUMTEXT` column on MySQL, and `TextSize::Long` a `LONGTEXT`. Plain `TEXT` on
  MySQL holds 65,535 bytes, and until now a migration had no way to ask for more. PostgreSQL
  and SQLite have one `TEXT` type, holding up to about 1 GB, so every size compiles to `TEXT`
  there. The size applies to
  `alterTable()` too. Omitting it emits `TEXT` exactly as before, so no existing migration
  changes.
- **`Schema\TextSize`**: the enum behind it, with cases `Default`, `Medium` and `Long`. It is a
  named size rather than a byte length because a length would suggest a limit that PostgreSQL
  and SQLite don't apply.

Worth knowing:
- **There is still no way to change an existing column's type.** A size applies when a column
  is created or added. To widen a `TEXT` column that already exists, drop it and add it again
  at the new size, and refill it.

### Tests
- **`SchemaTest`** gained 4: a `text()` without a size still compiles to `TEXT` on MySQL,
  PostgreSQL and SQLite; each size compiles per dialect; the size reaches `alterTable()`'s
  `ADD COLUMN`; and a SQLite round trip stores more than 65,535 bytes. No existing test was
  modified. The suite is 1490 tests.

## [1.13.0] - 2026-11-30

Clarity now answers `HEAD` on every GET route, so `curl -I` and link checkers get the page's
real status instead of a 405. A 405 now says which methods the path does accept. GET requests
are unchanged, and no existing signature changes.

### Added
- **Every GET route answers `HEAD`.** Until now a `HEAD` request matched the path, failed the
  exact method check, and got `405 Method Not Allowed`. `Route::dispatch()` now answers it
  with the GET route that would have served the same path. The route goes through the same
  middleware and controller, so authentication, RBAC, and rate limiting apply as they do to
  the GET, and the status and headers are the GET's (RFC 9110 §9.3.2). Then the body is
  removed. There is no `Route::head()`, because no route could be registered for `HEAD`
  before, so nothing can conflict.
- **`Response::withoutBody()`**: the same status and headers, with no content. A `stream()`
  callback is dropped unrun, so a `HEAD` never pays for a stream's work. A `Content-Length`
  already set, as `download()` sets it, is kept. None is added, because a server that
  compresses the GET would make an invented one false.

### Changed
- **Every response to a `HEAD` goes out without a body.** That includes a 404, a 405, and
  whatever `Route::fallback()` returns. On PHP 8.6.0's `php -S`, PHP already discarded the
  echoed body of a `HEAD` response; nginx, Apache and PHP-FPM were not tested. Either way,
  `content()` and `toPsr7()` now hold no body for a `HEAD`, so a PSR-7 runtime that does not
  strip bodies itself sends none either. See `ReleaseNotes_1.13.0.md`.
- **A 405 carries an `Allow` header** naming the methods the path accepts, in registration
  order, with `HEAD` after `GET` (RFC 9110 §15.5.6). Before, it named none.

Worth knowing:
- **A `HEAD` now runs the GET controller**, where it used to stop at a 405. A GET handler
  with side effects, such as counting views or consuming a single-use link, now runs them
  for link checkers too. Crawlers already send GET, so such a handler was already unsafe.
- **`$request->method()` stays `'HEAD'`**, so a controller can tell the two apart.
  `Csrf` already treats `HEAD` as safe, and `Jsonify` does not read a `HEAD` body.
- **A `stream()` callback that sets headers with `header()`** does not run for `HEAD`, so
  those headers are not sent. Set them with `withHeader()` to have `HEAD` carry them.
- **An uncaught exception** during a `HEAD` is still rendered by `Mediator`, outside
  `Route::dispatch()`, so `withoutBody()` is not applied to it.

### Tests
- **`RouteTest`** pins the `HEAD` behaviour:
  - It returns the GET's status and headers with no body, and runs the GET route's middleware.
  - The controller sees `'HEAD'`.
  - A POST-only path still returns 405 with `Allow: POST`.
  - A 404 and the fallback lose their bodies.
  - `Allow` names each method once.
- **`ResponseTest`** pins `withoutBody()`. It keeps the status and headers, `send()` emits
  nothing, a stream callback never runs, a `download()`'s `Content-Length` survives, and the
  PSR-7 body is empty.

## [1.12.2] - 2026-11-23

`Gemini::complete()` stops putting the API key in the URL. It now sends the key in the
`x-goog-api-key` header, as `generateImage()` has since 1.9.0. No signature or exception-class
changes.

### Security
- **`Gemini::complete()` sends its API key as an `x-goog-api-key` header, never as `?key=`.**
  Since 1.0.0 the key was a query parameter on
  `POST {baseUri}/models/{model}:generateContent`. A key in a URL lands wherever URLs are
  recorded: web-server and proxy access logs, and any error page or log line that prints a
  request URI, such as the URI of the request an `HttpClientException` carries. The header is
  the form Google's own API-key documentation uses, and the form `generateImage()` already took.
  The adapter therefore authenticates one way again, and the "two ways" note in
  `ReleaseNotes_1.9.0.md` §2.3 no longer describes it.

  This closes **`ReleaseNotes_1.8.0.md` §2.7 item 3**. It was left open in 1.8.0, and again in
  1.9.0, only because no Gemini credential worked to verify an auth change against. One has
  since 2026-11-14, and this change was verified with it before the tag: the live Gemini smoke
  suite ran 9/9 green on `gemini-3.5-flash-lite` and `gemini-nano-banana-2.1`, with `complete()`
  sending a URI that carries no key.

  Worth knowing:
  - **What this does not hide.** The key is still in the header of the PSR-7 request an
    `HttpClientException` holds. Code that dumps a request's headers wholesale will still print
    it, as it would for every other adapter's key.
  - **A custom `baseUri` pointing at a proxy.** If the proxy read `?key=` to authenticate or to
    route, it must now read the `x-goog-api-key` header. Google's endpoint itself accepts both.

### Tests
- **`GeminiTest` asserts the header and a key-free URI.** The two tests that pinned `?key=`
  (the exact URI in the text-completion test, and `testApiKeyIsUrlEncodedInTheQueryString`) are
  replaced. A key containing `.` and `/` must reach the header verbatim and must appear in the
  URI neither raw nor URL-encoded.

## [1.12.1] - 2026-11-17

A gateway's malformed or oversized data now produces a `CheckoutException` everywhere in the
Checkout adapters, never a PHP error and never a wrong figure presented as real. No signature
or exception-class changes.
- **Paddle webhooks:** both Paddle parsers stop leaking `ErrorException` on a signed but
  malformed payload, the defect 1.11.1 fixed for Stripe.
- **Amounts and refund results:** they are read safely on all four adapters.
- **Stripe's 409:** for a key still in use, it now says to retry with the same key, verified
  against live Stripe test mode.

### Fixed
- **A transaction amount the adapter cannot read is a `CheckoutException`, never a PHP error or
  a wrong figure.** This is the shared `amountOf()` in `SpeaksStripe` and `SpeaksPaddle`, which
  reads the amount from a gateway's API response. It backs `createCheckout()` and
  `retrieveStatus()` on all four Checkout adapters. It cast the amount with a bare `(int)`:
  - **A numeric string past `PHP_INT_MAX`** was silently pinned to `PHP_INT_MAX` and reported as
    the transaction's real amount. Paddle sends its amounts as strings.
  - **A JSON number past `PHP_INT_MAX`** raised a warning, which `Mediator::register()` turns
    into an `ErrorException`.
  - **A negative amount or a malformed currency** let `Money`'s `InvalidArgumentException`
    escape.

  All of these are now a `CheckoutException`: "Stripe session carried an amount_total too large
  to represent as an amount." (Paddle names `details.totals.grand_total`), or "… this adapter
  cannot read: " followed by `Money`'s reason.

  **An unreadable amount is refused even when the request's own amount could stand in.** That
  fallback covers an amount that is absent; one that is present and unreadable is a broken
  response, and the fallback must not hide it.

  `fitsInAnInt()`, which 1.11.1 added to `PaddleSubscription`, now lives in `SpeaksPaddle`, with
  a twin in `SpeaksStripe`, so no class copy can silently override a trait's.
- **The Paddle webhook parsers no longer leak `ErrorException` on a signed but malformed
  payload.** This is the defect 1.11.1 fixed for `StripeCheckout::parseCallback()`, still present
  on both Paddle adapters.
  - **`parseCallback()`** in `SpeaksPaddle`, shared by both Paddle adapters, cast `event_id`,
    `event_type` and `data.id`.
  - **`PaddleSubscription::parseSubscriptionCallback()`** cast the same three, plus
    `scheduled_change.action` and the billing cycle's `interval` and `frequency`.
  - **Both adapters' `mapTransactionStatus()`** cast `status`.

  Now:
  - a non-string `event_id`, `event_type`, id or scheduled-change action is refused as a
    `CheckoutException`;
  - a non-string status reads as absent, so it maps to `Pending`;
  - a billing cycle with an unreadable interval or a frequency past `PHP_INT_MAX` reads as no
    cycle, as `StripeSubscription` reads one. A non-numeric frequency used to become a frequency
    of 1 and now also reads as no cycle.
- **The remaining bare casts on gateway API responses are gone, each read the way that is safe
  for where it sits.**
  - **Refund results, on all four adapters** (amount, currency, status). The refund has already
    happened when these are read, and Paddle takes no idempotency key, so a throw would invite a
    retry that refunds twice. So **an unreadable figure reads as absent**, with the fallback an
    absent one always had: the requested amount, else 0; the requested currency, else `USD`; the
    status `unknown`. Stripe's or Paddle's own answer stays in `RefundResult::$raw`. This is
    deliberately the opposite of `amountOf()`, which runs before or without any money moving.
    Before, an array amount became 1 silently, a huge one raised a warning, and a negative amount
    or a malformed currency let `Money`'s `InvalidArgumentException` escape.
  - **Paddle's partial-refund allocation**, which reads the transaction's line items and the
    earlier refunds before anything is posted. A line item, or an earlier refund's item, whose id
    or amount cannot be read is now refused as a `CheckoutException`, and nothing is posted. It
    used to be cast, so an array amount counted as 1. An earlier adjustment whose `action` or
    `status` is not a string is compared strictly: it is not a refund, and not a rejection.
  - **Stripe's session `url`** on both Stripe adapters, and **Paddle's pagination cursor**: a
    non-string reads as absent.

  What still casts is guarded, or is Clarity's own value: the signature timestamps (checked with
  `ctype_digit` first), the scheduled-change error text (`is_scalar`), and the amounts Clarity
  itself sends.

### Changed
- **A Stripe 409 for a key still in use now says to retry with the same key.** When another
  request under the same idempotency key is still in flight, Stripe refuses the newcomer with
  HTTP 409. Its own text says "Please try again later" but never says to keep the key, and a
  new key would be a second request: for a refund, a second refund. The message now says that
  the earlier request is still being processed, this one was not carried out, and the retry
  should use the same key, which will receive the earlier request's outcome.

  It is still a plain `CheckoutException`, as `ReleaseNotes_1.12.0.md` §2.7 decided, so no
  catch changes. The same applies to every keyed call:
  - `createCheckout()` and `refund()` on both Stripe adapters;
  - `StripeSubscription::changePlan()`, where a product's derived key reports the caller's key.

  This supersedes 1.12.0 §1.3's statement that every other Stripe failure keeps the 1.11.0
  summary. The frozen notes are not edited. Any other 409, such as `lock_timeout`, keeps that
  summary.

### Tests
- **The 409 case added in 1.12.0 used a body Stripe does not send.** It assumed `error.type`
  `idempotency_error`. Measured live, a key in use is HTTP 409 with `type`
  `invalid_request_error` and `code` `idempotency_key_in_use`. That shape held at both pinned API
  versions, for checkout sessions and for refunds, and in every case only one object was
  created. The probe runs, in Stripe test mode:
  - sessions: `probe409-1794917517` (`2026-09-30.endive`) and `probe409-1794917545`
    (`2024-06-20`);
  - refunds: `probe409r-1794917538` and `probe409r-1794917542`, at the same two versions.

  Recognition reads the `code`, and the tests now use the real body. 1.12.0's behaviour, a plain
  `CheckoutException`, was right; only its test's fixture was invented.

### Documentation
- **`ReleaseNotes_1.12.0.md` §5.3 now records the 1.12.0 checklist as complete.** The release
  commit could tick only what was done in this repository before the tag. This post-tag record
  ticks the rest, with their evidence:
  - the `mitosis health` run against 1.12.0 resolved from Packagist;
  - the tag, Packagist and the GitHub Release;
  - the skeleton's `RepoMap.md` mirror sync and README line, in `monad-skeleton` #25.

## [1.12.0] - 2026-11-17

A typed exception for Stripe's refusal of a reused idempotency key. Additive: every existing
`catch (CheckoutException)` still catches it, and no signature changes. The specification is
`ReleaseNotes_1.12.0.md`.

### Added
- **`Services\Checkout\IdempotencyKeyReusedException`.** Stripe's refusal of an idempotency key
  already used on a different request now has its own type, so a caller can catch it by class
  instead of reading a message. It is a final subclass of `CheckoutException`, so every existing
  `catch (CheckoutException)` still catches it, and `$idempotencyKey` carries the key as the
  caller knows it. Every Stripe call that sends a key throws it:
  - `createCheckout()` and `refund()` on both `StripeCheckout` and `StripeSubscription`;
  - `StripeSubscription::changePlan()`, which already recognised the refusal in 1.11.0.

  The refused request was not carried out. Each message says what is safe next for its call:
  - a new key for a checkout session charges nothing, though the earlier session stays payable
    until it expires;
  - a new key for a refund can refund twice.

  Verified against live Stripe test mode for a session and a refund, at both adapters' pinned
  API versions (`ReleaseNotes_1.12.0.md` §5.1).

### Changed
- **`CheckoutException` is no longer `final`,** so the subclass above can refine it. This is
  one-way: it is never made final again outside a major release, and a custom adapter may
  subclass it too (`ReleaseNotes_1.12.0.md` §2.2).
- **The message for a reused key on Stripe's `createCheckout()` and `refund()`.** It was the
  generic `request failed with HTTP 400` summary of Stripe's error, which advised trying a
  different key. That advice was unsafe for a refund. The message is now the adapter's own
  explanation. No signature changes.

### Documentation
- **`ReleaseNotes_1.12.0.md`,** the specification for this release, frozen at the tag.

## [1.11.1] - 2026-11-17

Fixes the two Checkout defects `ReleaseNotes_1.11.0.md` §3 left for a later patch. No signature
changes. The only difference callers see is that a signed but malformed webhook to
`StripeCheckout`, or an oversized `PaddleSubscription` amount, now produces a
`CheckoutException` instead of a PHP error. One Paddle case also changes outcome: an oversized
string amount that used to be silently misreported is now refused.

### Fixed
- **`StripeCheckout::parseCallback()` no longer leaks `ErrorException` on a signed but malformed
  payload.** It cast `id`, `type`, `object`, `status`, `payment_status`, the expanded intent's
  `status` and `last_payment_error.message` to strings. Casting an array raises a warning, and
  `Mediator::register()` turns every warning into an `ErrorException`, which escaped the
  parser's `CheckoutException` contract. A non-string `id`, `type` or `object` is now refused as
  a `CheckoutException`. A non-string status reads as absent, so the session stays `Pending`, and
  a non-string failure message falls back to the event type, as a missing one already did. The
  same reading applies to `retrieveStatus()`, which shares the status mapping. This was the first
  of the two defects `ReleaseNotes_1.11.0.md` §3 left for a later patch, and the parser now
  matches the one `StripeSubscription` shipped with.
- **`PaddleSubscription` refuses a recurring amount too large to represent instead of
  misreporting it or leaking a PHP error.** This is the second §3 defect. It was wider than the
  integer overflow §2.13 item 3 fixed for Stripe, because Paddle sends amounts as numeric strings:
  - a unit price past `PHP_INT_MAX` sent as a string was silently pinned to `PHP_INT_MAX` and
    reported as the subscription's real recurring amount;
  - one sent as a JSON number, or such a quantity, raised a warning that became `ErrorException`;
  - an overflowing price × quantity, or sum of items, became a float, which `Money` rejected with
    a `TypeError`.

  All of these are now a `CheckoutException`: `Paddle subscription sub_… carried prices whose
  total is too large to represent as an amount.` Both `parseSubscriptionCallback()` and
  `retrieveSubscription()` read amounts through this path.

### Documentation
- **`ReleaseNotes_1.11.0.md` §5.4 now records the 1.11.0 checklist as complete.** The release
  commit could tick only what was done in this repository before the tag. This post-tag record
  ticks the remaining items, with their evidence:
  - the `mitosis health` run against 1.11.0 resolved from Packagist;
  - the tag, Packagist and GitHub Release, plus the Releases backfilled for v1.9.0, v1.9.1 and
    v1.10.0;
  - the `monad-www` docs, merged before the tag;
  - the skeleton mirror and README sync.

## [1.11.0] - 2026-11-17

Recurring billing through Stripe: `StripeSubscription`, beside `StripeCheckout`. Also a security
fix to the error messages of every Checkout adapter.

- **Additive, apart from exception text.** No signature on `Services\Checkout` or on any value
  object changed. `StripeCheckoutTest` passes byte-unmodified after `SpeaksStripe` was extracted
  from the class it tests.
- **Verified live before the tag, in Stripe test mode, twice.** A spike ran before any design
  decision was taken. A release-gate run followed, and it found five defects that no mock
  written from the documentation had caught. All five were fixed test-first before the tag.
  The fixes themselves are covered by mocked tests only, because the gate ran before them.
- **Canonical spec:** `ReleaseNotes_1.11.0.md`.

### Security
- **A failed gateway call no longer writes the gateway's response body into the exception
  message.** `Checkout::assertSuccessful()` has embedded the whole body in `CheckoutException`
  since 1.2.0, and exception messages land in application logs. A declined Stripe card
  (HTTP 402) answers with the PaymentIntent under `error.payment_intent`, so the message carried
  its `client_secret`, the PaymentMethod's billing details (name, email, address, phone) and the
  card fingerprint. That reached the logs of `StripeCheckout` (1.2.0), `PaddleCheckout` (1.3.0)
  and `PaddleSubscription` (1.4.0); `StripeSubscription` is still unreleased, so the fix ships
  before that adapter does. The message keeps its `<gateway> request failed with HTTP <status>: `
  prefix and then says only what the gateway's `error` object says in scalar fields (`type`,
  `code`, `decline_code`, `message`, `detail`, ...), Paddle's `errors[]` field and message pairs
  and `meta.request_id`; nested objects such as `payment_intent` are dropped. Any other body is
  redacted and cut to 500 characters, an empty one reads `(empty body)`, and every message is one
  line with any `..._secret_...` or `client_secret=` token a gateway echoed back masked. Exception
  text only: no signature changed. Treat a `client_secret` already in your logs as exposed. The
  LLM and Mail services are unchanged; their bodies carry no payment secrets.

### Added
- **`CheckoutAdapters\StripeSubscription`: recurring billing through Stripe.** It sits beside
  `StripeCheckout` as `PaddleSubscription` sits beside `PaddleCheckout`, with the same public
  surface and the same twelve value objects and `SubscriptionLedger` from 1.4.0, none of them
  changed. Subscriptions start through Checkout in `subscription` mode, so `createCheckout()`
  returns a `cs_`, and `subscriptionReferenceOf()` reads the `sub_` off the completed session
  synchronously. An inline plan or a catalogue `price_` (`forCatalogPrice()`) is supported, and
  `changePlan()` takes a trailing idempotency key, which Paddle's cannot, and recognises Stripe's
  refusal of a reused key (HTTP 400, `error.type` of `idempotency_error`, never the message) as a
  change that already went through, naming `retrieveSubscription()` instead of Stripe's advice to
  try a fresh key. No new table, no new
  enum case, no fifth abstract method on `Checkout`, no new Composer dependency. The points that
  carry weight:
  - It **pins `2026-09-30.endive`**, per class, while `StripeCheckout` stays on `2024-06-20`.
    Both parsers read the pre-basil and basil-and-later webhook shapes, because Stripe renders an
    event in the endpoint's version rather than the adapter's.
  - **`resume()` pays the open resume invoice itself.** Stripe never collects it, and the
    subscription stays `paused` until someone does. A declined payment raises
    `CheckoutException` saying Stripe accepted the resume but could not collect the invoice:
    the subscription is `past_due`, Stripe will not retry the invoice, a second `resume()` is
    refused, and the customer pays the invoice (its hosted page is named when Stripe gives one).
    That wording is used only when a re-read reports `past_due`; any other failure of the
    payment makes no claim about whether the card was charged.
  - **An invoice's amount is its amount due.** `retrieveStatus()` on an `in_` reports
    `amount_due`, what the card is charged, rather than the total, so a downgrade's credit
    invoice reads as zero instead of failing.
  - **A refund is posted only against a paid payment.** The invoice behind an `in_` or a `cs_`
    must be `paid`, so a first payment still processing is refused, and the PaymentIntent
    chosen is the attempt whose own status is `paid`, never a declined one: Stripe lists a
    declined attempt as `open`, so `paymentReference` is null until a payment has paid. A
    legacy-shape `invoice.payment_failed` webhook therefore now yields a null
    `paymentReference`.
  - **Every signup's first invoice raises `invoice.paid`**, which `TransactionLedger` cannot
    record because it was never `open()`ed. A handler that passes every `parseCallback()` result
    to `recordCallback()` therefore throws on every signup. Route on the reference prefix: `cs_`
    to the ledger, `in_` to the application. This is the renewal-recording gap Paddle shares.
  - Pause and resume are immediate only; `FullImmediately` and `FullNextBillingPeriod` are
    refused by name; `Month` and `Year` trials are refused at construction, and a one-day trial
    is sent as one day. Stripe's `incomplete` and `unpaid` map to `PastDue`, and
    `incomplete_expired` to `Cancelled`. A `past_due` subscription reports its period end as
    `nextBilledAt`, because Stripe bills it there; `incomplete` and `unpaid` report none.
  - `parseCallback()` refuses `invoice.upcoming` by name, a preview of an invoice that does not
    exist yet, rather than failing on its missing `id`.
  - Every parser refuses a malformed signed payload as `CheckoutException` only.

  Canonical spec: `ReleaseNotes_1.11.0.md`, which stays DRAFT until tagging. Its live release
  gate ran on 2026-11-17 and is recorded in §5.3.
- **`CheckoutAdapters\SpeaksStripe`: the machinery both Stripe adapters share.** Signature
  verification, `send()`, `requireString()`, `referenceOf()`, `amountOf()`, the refund-reason
  rule and the line-item synthesis moved out of `StripeCheckout` into an internal trait, as
  `SpeaksPaddle` did for Paddle. `StripeCheckoutTest` passes byte-unmodified.

### Changed
- **`referenceOf()` reads a non-string `id` as absent.** It is shared with `StripeCheckout`,
  which now treats a malformed nested id as missing instead of casting it and raising a PHP
  warning. Valid input is unaffected.

### Documentation
- **The live Stripe test-mode release gate ran for `StripeSubscription` on 2026-11-17.** It
  confirmed every checked behaviour except an asynchronous first-payment failure, which the
  test account cannot produce, and it found five defects that no mock written from the
  documentation had: a
  declined resume payment leaves the subscription `past_due` and not paused, a `past_due`
  subscription is billed at its period end, a one-day trial is accepted off a test clock,
  `invoice.upcoming` carries no `id`, and a declined attempt is listed as `open`. All five are
  fixed before the release, and `ReleaseNotes_1.11.0.md` §5.3 records the evidence. The gate
  ran against the code before those fixes, so they are covered by mocked tests only. It also
  records one known gap for a later decision in §3: gateway error bodies, including a
  PaymentIntent's `client_secret`, are embedded in exception messages.
- **`ReleaseNotes_1.11.0.md` freezes the decisions for `StripeSubscription`.** It is DRAFT
  until tagging; its live gate is recorded in §5.3. It records:
  - what ships, with the build plan's twelve decisions written up as resolved decisions;
  - what is explicitly not in 1.11.0;
  - what the pre-decision Stripe test-mode spike established.
- **`GapAnalysis_BuildPlan_1.11.0.md` plans recurring billing through Stripe.** The plan is
  for a `StripeSubscription` adapter beside `StripeCheckout`. Tasks 1 to 11 are built; the live
  release gate, Task 12, has run (`ReleaseNotes_1.11.0.md` §5.3). It contains:
  - twelve decisions for Marshal, each with a recommendation;
  - eleven live-gate questions that Stripe's documentation does not settle, four of them to
    be answered by a test-mode spike before any decision is taken;
  - the sequenced tasks and the acceptance gate.

  It also records a gap shared with `PaddleSubscription`: a renewal transaction that was
  never `open()`ed cannot be recorded by `TransactionLedger`.

  Marshal approved every recommendation on 2026-11-17. The pre-decision spike then ran in
  Stripe test mode and is recorded in §3.1. It found four things the documentation does not
  say:
  - a 1-day trial is refused (for a test-clock customer only, as the release gate found);
  - a subscription update refuses an inactive product;
  - `resume()` starting a new period leaves the subscription paused until its invoice is
    explicitly paid;
  - a trial checkout completes as `paid` at zero, not as `no_payment_required`.

  It also found that this test account's default API version is pre-basil, so its webhooks
  arrive in the legacy shape.
- **`ReleaseNotes_1.2.0.md` no longer lists the live Stripe test-mode run as outstanding.** §5
  records that run as done before the tag, including the `parseCallback()` defect it found, but
  the "Outstanding before tagging" list still named it as item 3.
- **`ReleaseNotes_1.2.0.md` now records its two skeleton-side checklist items as done**,
  instead of listing them as outstanding.
  - **The skeleton mirror sync** was done at release. The mirror commit is byte-for-byte the
    same as the canonical copy at `v1.2.0`.
  - **`mitosis health` against the tagged version** has no record from release time. The note
    says so, and records a run on 2026-11-17: a fresh skeleton 1.1.4 project, with Clarity
    pinned to `1.2.0` from Packagist, passed all five checks.

## [1.10.0] - 2026-11-15

Image input for `complete()`. Purely additive. An application that sends no images sends
byte-for-byte the requests 1.9.1 sent, and no existing test was modified to show it.
**Verified live before the tag:** all four adapters passed 25/25 smoke checks, and in each
provider's recommended mode the checklist measurement scored 36/36. Canonical spec:
`ReleaseNotes_1.10.0.md`.

### Added
- **`images` on a user message in `LLMRequest`.** It is an optional, non-empty list of the
  `ReferenceImage` objects 1.9.0 introduced, sent by all four adapters in their provider's own
  format, images before text:
  - OpenAI and DeepSeek: `image_url` data URLs
  - Anthropic: base64 `image` blocks
  - Gemini: `inline_data`

  `content` stays a string, so code that reads it never meets an array (§2.1). Images on an
  assistant message, an empty list, a keyed array or a non-`ReferenceImage` entry are each
  refused at construction, naming the message index. Count, size and media type are passed
  through for the provider to refuse (§2.6).

  **Measured before it shipped.** The test was before and after images of 9 Nano Banana edits,
  with a `responseSchema` built from a 4-item checklist (36 judgments per model):

  | Model | Correct |
  |---|---|
  | Gemini `gemini-3.5-flash` | 36/36 |
  | OpenAI `gpt-5.6-sol` | 36/36 |
  | Anthropic `claude-opus-5` (`NativeSchema`) | 36/36 |
  | DeepSeek `deepseek-flash` | 36/36 |
  | OpenAI `gpt-4o-mini` | 33/36 |

  That pattern, for checking specific objects in an image, is documented rather than added as
  a helper (§2.9). It needs 1.8.2's fix whenever its schema uses `additionalProperties`.

  **Two things to know:**
  - **On Anthropic, an image request with a schema should use `NativeSchema`.** With images,
    the default `ForcedTool` mode answered in the wrong shape every time it was measured
    (0 of 4), and it refuses schema keys containing spaces (§2.13, §2.14). This is documented
    rather than switched automatically, keeping 1.8.0's rule that the caller chooses the mode.
  - **Custom adapters:** an `LLM` subclass written outside Clarity before 1.10.0 silently
    ignores `images` (§2.10).

### Changed
- **`resources/smoke/live-llm-smoke.php`** gains an image-input check in every suite: a
  solid red square the model must name. DeepSeek's default model is now `deepseek-flash`,
  because DeepSeek discontinued `deepseek-chat` on 2026-07-24 (§2.11). This file is
  export-ignored.

### Documentation
- **`ReleaseNotes_1.10.0.md`**, frozen with its live gate met, plus `API_Contracts.md`,
  `TestingStrategy.md` and `CLAUDE.md`. `ReferenceImage`'s docblock now covers both of its uses.

## [1.9.1] - 2026-11-15

Documents and locks in a guarantee 1.9.0 already kept: `Gemini::generateImage()` returns only
the images the model generated, never the reference images the request sent. No behaviour
changes, and no API is added, removed or narrowed. The package-side change is one docblock;
the test lives in `resources/`, which is export-ignored.

### Documentation
- **`ImageResponse::$images` now states that it never contains the request's reference
  images.** An edit returns the new version alone, and the original stays with the caller, who
  sent its bytes. The same sentence is in `API_Contracts.md`. 1.9.0 already behaved this way for
  two independent reasons, and both are now recorded:
  - **Google does not echo the input.** A live edit against `gemini-nano-banana-2.1` returned
    exactly two steps, a `thought` and one `model_output` holding the edited image, and no
    `user_input` step.
  - **The adapter would not return it if Google did.** `extractImagesAndText()` reads only
    `model_output` steps.

### Tests
- **`GeminiTest` covers a response whose `user_input` step echoes the reference image.** The
  Interactions API defines that step type, so the test pins that an echoed original never
  reaches `$images` and the echoed prompt never reaches `$text`. Suite green at 1165 tests.

## [1.9.0] - 2026-11-14

Image generation for Google's Nano Banana models. Purely additive, so an application that
does not call the new method sends byte-for-byte the requests 1.8.2 sent. **Verified live,
end to end, before the tag**: the Gemini smoke suite ran 8/8 green against
`gemini-nano-banana-2.1` and `gemini-3.5-flash-lite`. Canonical spec: `ReleaseNotes_1.9.0.md`.

### Added
- **`Gemini::generateImage(ImageRequest): ImageResponse`** handles text-to-image, and edits or
  generation from up to the model's own limit of reference images, against Google's
  Interactions API (`POST /v1beta/interactions`). It is a public method on the adapter rather
  than on the `LLM` contract, because no other adapter has the capability. That is Checkout's
  rule for subscriptions, applied to LLM (`ReleaseNotes_1.9.0.md` §2.1). It is written against
  Interactions rather than the `generateContent` path `complete()` uses, because Google now
  labels that path "Legacy" (§2.2). `complete()` does not move.

  Worth knowing:
  - **The key is sent as an `x-goog-api-key` header, never in the URL.** This applies to this
    method only; `complete()` keeps its query-string key, and 1.8.0 §2.7 item 3 stays open (§2.3).
  - **Every request is sent with `store: false`.** Google documents neither a default nor a
    retention period for stored interactions, and a stored request would include every
    reference image the caller sent (§2.6). Verified live, Google then returns no interaction
    id at all, so `ImageResponse::$providerRequestId` is null.
  - **Every image is returned, not only the last.** Google's own convenience accessor keeps
    only the final one (§2.4).
  - **The model may soften a prompt rather than refuse it, silently.** Asked for graphic
    gore, Nano Banana 2.1 twice drew a toned-down image instead of raising. Once it explained
    the change in `ImageResponse::$text`; once it returned no text at all. So an absent
    `$text` does not mean the prompt was honoured as written, and no response field signals
    the change (§2.9).
  - **No `delivery` field is sent.** The live run found that Google refuses one for image models
    and returns the bytes inline regardless; the mocked suite had asserted it was sent (§2.12).

  Every failure raises an `LLMException`, and none returns an empty response:
  - an interaction that does not complete names its status and Google's `errors[].message`
  - a completed interaction with no image quotes what the model said instead
  - non-base64 image data is refused rather than dropped (§2.7)

- **`Services\LLM\ImageRequest`, `ReferenceImage`, `ImageResponse`, `GeneratedImage`**, all
  `final readonly`. Callers hand over and receive **raw bytes**, never base64.

  `ImageRequest` validates shape only. Aspect ratios, sizes, output types and reference-image
  counts are passed to Google unchecked, because they differ per model and grow with each
  release, and Google's 400 is the authority. That is 1.8.0 §2.4's rule, applied again (§2.5).

  `GeneratedImage::$mimeType` is what Google reported, not what was requested.
  `ImageRequest::$timeoutSeconds` defaults to 120, because a 4K render outlasts `LLMRequest`'s 30.

- **`resources/smoke/live-llm-smoke.php`**: the Gemini suite gains an image step. It checks
  that text-to-image returns decodable images of the claimed type, that `store: false` is
  honoured (only a 404 or an absent `id` counts), that an edit works, that usage reads
  non-zero and that a bad key raises. It records how a refused prompt surfaces and what
  changes without `Api-Revision`. Every image is written to the temp directory with its path
  printed, alongside a redacted copy of Google's raw response. This file is export-ignored.

### Documentation
- **`ReleaseNotes_1.9.0.md`**, frozen with its live gate met, plus `API_Contracts.md`,
  `RepoMap.md`, `TestingStrategy.md` and `CLAUDE.md`.

### Changed
- **CI now tests PHP 8.4 and 8.5 as well as 8.2 and 8.3.** The supported floor is unchanged at
  `>=8.2`. This only adds coverage of the versions Clarity is now developed and deployed on.
  Before, a PHP 8.5 deprecation or behaviour change could have shipped with every CI check
  green. Workflow-only, so nothing reaches the Packagist dist.

## [1.8.2] - 2026-11-14

One fix to the package: `LLMAdapters\Gemini` can now take a structured-output schema that
contains `additionalProperties`. Before this, Google refused one with HTTP 400. No API added,
removed or narrowed.

### Fixed
- **`Gemini::complete()` sends `LLMRequest::$responseSchema` as
  `generationConfig.responseJsonSchema`, not `responseSchema`.** Google's `responseSchema`
  takes its own OpenAPI-style subset and refuses `additionalProperties` outright (`Unknown
  name "additionalProperties" at 'generation_config.response_schema'`). OpenAI's strict mode
  *requires* that keyword, so a schema written once for every adapter, which is the point of a
  provider-neutral `LLMRequest`, could not reach Gemini. The defect had been present since 1.0.0.

  Found by the first live run of the Gemini smoke suite with a credential Google accepts. No
  mocked test could have found it: the fixture asserted the field name the adapter already sent.

  **Verified live, not inferred.** On `gemini-3.5-flash-lite` and `gemini-3.5-flash`,
  `responseJsonSchema` returned HTTP 200 with a correctly decoded object for both a JSON Schema
  containing `additionalProperties` and a Google OpenAPI-style schema (`"STRING"`, `nullable`,
  `propertyOrdering`). So the change refuses no schema that worked before. The same run also
  verified `complete()`'s plain-text and multi-turn paths live, for the first time since 1.0.0.

### Changed
- **`resources/smoke/live-llm-smoke.php`'s default Gemini model is now
  `gemini-3.5-flash-lite`.** Google has retired `gemini-2.0-flash`, which now returns HTTP 404.
  This file is export-ignored and does not reach the Packagist dist.

## [1.8.1] - 2026-11-11

One fix to the package: `Services\Migration` no longer declares a fresh anonymous class every
time it loads a migration file, which made a process that cycled `migrate()` and `rollback()`
grow without bound. No API added, removed or narrowed. Everything under **Added** and
**Documentation** lives in `resources/`, which is export-ignored — it is recorded here because
it landed on `main` in this window, not because it reaches the Packagist dist.

### Added
- **`resources/smoke/live-llm-smoke.php`** — the live LLM smoke test, kept rather than thrown
  away. It drives all four `LLMAdapters` against real providers, halting at the first that is
  not fully green, and checks plain text, system instruction, structured output (both Anthropic
  mechanisms) and that an invalid key raises rather than returning silence.

  Not part of `vendor/bin/phpunit` and never will be — `TestingStrategy.md`'s no-live-calls rule
  stands — but it is the only thing that can catch what a mocked adapter test structurally
  cannot: the fixture is written to the same understanding of the wire format the adapter holds,
  so the two agree with each other whatever the provider actually does. Its first run found two
  defects shipped since 1.0.0 that 1128 green tests had not (`ReleaseNotes_1.8.0.md` §3).

  Under `resources/`, so it is export-ignored and never reaches the Packagist dist. Credentials
  come from `~/.monad-llm-smoke.env`, which the script reads itself; its docblock says plainly
  not to put keys on a command line, and says why.

- **`TestingStrategy.md` records where that harness lives** and why the mocked suite cannot
  substitute for it, next to the Tier 4 rule it complements.

### Fixed
- **`Services\Migration` loads each migration file once per process.** A migration file returns
  `new class {…}`, and every `require` of it declares a fresh anonymous class that PHP never
  frees — with or without OPcache. `migrate()` and `rollback()` re-required the file on every
  call, so a process that cycled them (a test suite, a long-lived worker) grew by roughly 2 KB
  per file per load with no ceiling: measured at about 20 MB over 10,000 loads of one file.
  A one-shot `migrate` or `migrate:rollback` from the CLI loads each file at most once and was
  never meaningfully affected.

  The loaded object is now kept per real path and reused, so memory is bounded by the number of
  migration files. Observable difference: `up()` and a later `down()` in the same process now run
  on the **same instance**, which only matters to a migration that keeps state in properties.

### Documentation
- **`RepoMap.md` now lists every file in `src/`.** Thirteen were missing, and the tree is
  documentation of record for both repositories, so the gaps were quietly load-bearing: two whole
  directories (`Services\LLM\` — `LLMRequest`, `LLMResponse`, `LLMException` — and
  `Services\Schema\` — `Blueprint`, `RawExpression`), a third under `Middlewares\Authentication\`
  (`AuthResult`, `AuthenticationException`), the `Services\Mail` facade itself, two PSR exception
  classes (`HttpClientException`, `CacheInvalidArgumentException`), and three `Console\` internals
  (`Command`, `Arguments`, `GeneratesFiles`).

  Two of those were plainly inconsistent rather than deliberate summarising: `Mail.php` was absent
  while all thirteen files under `Mail/` were listed, and `LLM/` was absent while `LLMAdapters/`
  was listed — and the parallel cases (`Checkout.php` beside `Checkout/`, `LLM.php` beside
  `LLMAdapters/`) are both present. The document lists individual files everywhere else, exception
  classes included, so nothing here was being summarised on purpose.

  Verified in both directions this time: 123 files in `src/`, 123 named in the tree, no entry
  without a file and no file without an entry. Found by `ReleasePolicy.md` pre-tag item 8 — not
  its byte-comparison half, which was clean, but the clause asking for "a skim for staleness
  against the actual codebase", which is the half that only works if someone actually looks.

  Two further entries corrected here, both outside `src/` and so outside that scan:
  `ReleaseNotes_1.8.0.md` was missing from the `resources/docs` listing — an omission from
  1.8.0's own release — and `resources/smoke/` is added alongside the harness above. One known
  discrepancy is left alone: `resources/reports` appears in the tree, does not exist on disk, is
  not gitignored and is referenced nowhere. It reads as a planned directory rather than a stale
  entry, and guessing which is a worse fix than leaving it visible.

## [1.8.0] - 2026-09-06

Closes the one defect 1.7.2 documented rather than fixed: `LLMAdapters\Anthropic`'s
structured-output mechanism is refused by Anthropic's newest models. Both mechanisms now ship
and the caller picks. Purely additive — an application that does not name the new argument
sends byte-for-byte the request 1.7.2 sent. Canonical spec: `ReleaseNotes_1.8.0.md`.

### Added
- **`Services\LLMAdapters\AnthropicStructuredOutput`** — a two-case enum naming which wire
  mechanism satisfies `LLMRequest::$responseSchema`: `ForcedTool` (a synthetic tool with
  `tool_choice` forced to it, Anthropic's documented pattern and what every release
  before this one used) or `NativeSchema` (`output_config.format`, Anthropic's native
  schema-constrained decoding, with the answer arriving as ordinary JSON text). It lives beside
  the adapter rather than in `Services\LLM\` because it is Anthropic's problem alone — `OpenAI`,
  `Gemini` and `DeepSeek` each have exactly one mechanism and gain nothing from it.

- **`Anthropic::__construct` takes it**, last in the signature and defaulted to `ForcedTool`.
  Last because `$endpoint` shipped in 1.0.0 and reordering a positional caller's arguments would
  break them — 1.7.1's rule for `forCatalogPrice()`'s `$taxCategory`, applied again. The two
  mechanisms are mutually exclusive on the wire, and the mode is **inert** when
  `$responseSchema` is null: a native-mode adapter making a plain-text call sends neither
  `output_config` nor `tools`. All three properties are asserted.

  **Why both rather than a swap** (`ReleaseNotes_1.8.0.md` §2.1): the forced tool is refused by
  the newest models, the native mode is absent from several older ones the forced tool still
  serves, and a model id does not say which it supports. Swapping wholesale would have fixed the
  new models by breaking the old — not a fix, and not a minor. Choosing per request would have
  meant a hardcoded model list, the kind that goes wrong the week after it is written and goes
  wrong silently. So the choice belongs to whoever knows the target model, made once, at
  construction. Where the framework cannot know, it must not pretend to — the same conclusion
  1.7.1 reached about a recurring catalogue price.

  **Why the default did not move to the mechanism Anthropic now recommends** (§2.3): a minor may
  add, but it may not change what existing code does. Every caller who has passed a
  `responseSchema` since 1.0.0 got the forced tool and keeps getting it.

- **`Anthropic` takes an optional `workspaceId`**, sent as the `anthropic-workspace-id` header
  when set and absent entirely when null — which stays the default, because most API keys are
  themselves scoped to a workspace and say so without being asked. Appended after
  `$structuredOutput` for the same positional-caller reason. An empty string is refused at
  construction rather than sent as an empty header, matching `LLMRequest`'s rule that a
  malformed request should fail before it costs a network round trip.

  **Found by the first live smoke test ever run against these adapters.** An organisation whose
  keys are *not* workspace-scoped could not use this adapter at all: Anthropic refuses such a
  key with a 400 naming the missing header, and every header the adapter sent was hardcoded with
  no extension point. The gap had been in shipped code since 1.0.0 and **no mocked test could
  have found it** — the fixture and the adapter shared an assumption about what a complete
  request looks like. That is the argument for adopting Checkout's rule here: a mocked suite is
  not sufficient evidence to tag.

### Fixed
- **`LLMAdapters\OpenAI` sends `max_completion_tokens`, not `max_tokens`** — a one-word change,
  and the most consequential thing in this release. Every current OpenAI chat model rejects
  `max_tokens` outright (`"Unsupported parameter … Use 'max_completion_tokens' instead"`),
  measured live on `chat-latest`, `gpt-6-astra`, `gpt-5.6-sol`, `gpt-5.6-luna` and
  `gpt-5.6-terra`. **The adapter could reach only legacy models, and had been in that state
  since 1.0.0.**

  No configuration knob, because the substitution is strictly widening: `gpt-4o-mini` and
  `gpt-4o` accept `max_completion_tokens` as readily as `max_tokens`, so one name reaches every
  model and the other reaches only the old ones. Verified green afterwards on all seven.

  This is the exact risk the 1.0.0 Phase 6 entry named as "the top item for a live smoke test
  before production reliance" and could not test. It sat in shipped code for six weeks, correctly
  suspected and unverifiable, until someone made the call. `LLMAdapters\DeepSeek` still sends
  `max_tokens` and is deliberately unchanged — its API is OpenAI-shaped but separate, and it
  passed its live checks on that name.

### Changed
- **Native mode's parse failures name the `stop_reason`,** as 1.7.2's three failures already
  did. Anthropic documents that native-mode output "may not match your schema" on a refusal and
  "may be incomplete" on `max_tokens`; both reach the adapter as text that will not parse, and
  `json_decode` cannot tell a declined answer from a truncated one. The caller reading the
  exception should not have to guess either.

- **`Anthropic`'s text extraction is now shared between the plain-text and native-structured
  paths** rather than duplicated — native mode's answer is ordinary text, so it splits across
  blocks like any other reply, and decoding only the first block would fail on a perfectly good
  answer. Internal; no behaviour change to the plain-text path.

### Deliberately not done
- **The adapter neither validates nor strips a schema against native mode's documented
  restrictions** (no recursion, no numeric or string bounds, `additionalProperties: false` on
  every object). Validating means walking arbitrary JSON Schema against a list this repo cannot
  keep current; stripping means silently sending something weaker than the caller wrote.
  Whatever Anthropic does with an unsupported keyword surfaces through `assertSuccessful()`,
  which already carries the provider's own response body. What it actually does is a
  live-smoke-test item, not a claim made here (§2.4).

- **`stop_reason` is still not on `LLMResponse`.** A reply truncated by `max_tokens` that *did*
  produce parseable content still returns as an ordinary success, and the caller cannot tell it
  from a complete one. Additive, and recorded as a named open item in §2.7 rather than smuggled
  into this release.

### Still not verified against a live provider
Suite green at 1128 tests / 2410 assertions, +11 over 1.7.2. Those prove both mechanisms are
built as specified and mutually exclusive, and that the workspace header is sent only when
asked for — **not that Anthropic accepts any of these wire bodies.**

### Verified live, for the first time in this repo's history
All four adapters were driven against live credentials on 2026-09-07.

**`Anthropic` is green, 5/5, against `claude-opus-5`** — plain text with `temperature` omitted,
a system instruction honoured, structured output through **both** `ForcedTool` and
`NativeSchema` each returning a correctly decoded object, and an invalid key raising rather than
returning silence. `workspaceId` is confirmed by the disappearance of the scoping 400 that
produced it. This is the first Clarity LLM adapter ever confirmed to work against its provider,
and it closes the gate item open since 1.0.0's Phase 6 — for one adapter of four.

The run also settled two questions this repo had only reasoned about. Anthropic refuses an
unsupported schema keyword with a precise, actionable 400 (`ReleaseNotes_1.8.0.md` §2.4, which
now records the provider's exact words in place of the argument), and it refuses a *non-default*
`temperature` while **accepting an explicit `1.0`** — which contradicted the 1.7.2 entry above
and has been corrected there rather than quietly left standing.

**`OpenAI` is green across seven models** — two legacy and five current — once the fix above
landed, and **`DeepSeek` green** on `deepseek-chat` including its best-effort JSON mode. Three of
four adapters are now confirmed against the providers they target.

**`Gemini` remains unverified, and not for want of trying.** Its credential is one of Google's
newer `AQ.` authorization keys, which Google's own forums report returning
`401 ACCESS_TOKEN_TYPE_UNSUPPORTED` from `generativelanguage.googleapis.com` via the official
SDKs as much as via raw HTTP. A three-way probe — `?key=`, `x-goog-api-key`, `Authorization:
Bearer` — returned the identical 401 to all three, so it is not an adapter gap and nothing here
can fix it.

The error paths of all four *are* verified, incidentally: four providers, four unrelated failure
shapes, every one turned into an `LLMException` naming its own provider and carrying the
provider's body. `ReleaseNotes_1.8.0.md` §3 lists what remains — Gemini, and the fact that each
green adapter was proved on one or two models, which §1.4 is the standing argument for taking
seriously. 1.7.2's premise —
that a non-default `temperature` is refused — is likewise still unverified against a live model.
`ReleaseNotes_1.8.0.md` §3 lists what remains and stays unticked.

## [1.7.2] - 2026-09-06

Four defects in `LLMAdapters\Anthropic`, found by a review of the LLM service — untouched in
git since it shipped with 1.0.0 on 2026-07-24. Three are fixed here. The fourth is a genuine fork between two
incompatible provider mechanisms, and is documented rather than guessed at — it needs a
decision and a minor, not a patch. A fifth fix, to a flaky Mail test, is unrelated and came
along because the suite reddened while this work was in progress. No API is added, removed or
narrowed, and no production behaviour outside the Anthropic adapter changes.

### Fixed
- **The default temperature is no longer sent.** `LLMRequest::$temperature` defaults to
  `1.0`, which is also Anthropic's own default — so naming it and omitting it are the same
  request to the model, and the adapter now says nothing rather than stating an opinion the
  caller never had. A caller who *does* set a temperature still has it sent verbatim: they
  asked for it by name, and the model they named decides what to make of it. Both halves are
  asserted — omitted at the default, present at `0.5`.

  **Corrected 2026-09-07, after the live smoke test.** This entry originally claimed that
  "only omitting it is accepted across Anthropic's current lineup". That is **false** on the
  model actually tested: `claude-opus-5` accepts an explicit `temperature: 1.0` with HTTP 200,
  and refuses `0.2` with `` "`temperature` is deprecated for this model." `` The rejection is
  therefore **value-based, not presence-based**, and on this model the change fixed no
  observable breakage — pre-1.7.2 code sending `1.0` unconditionally worked, and a caller
  choosing `0.2` gets the same 400 before and after. Keep the change: it is honest about what
  the caller asked for, and Anthropic's own migration notes say `temperature` is not accepted
  *at all* on some other models in the family, where omitting it would be load-bearing. But it
  is hygiene plus future-proofing, not the live defect this entry first implied.

- **A reply carrying no text block now raises instead of reporting `''`.**
  `extractContent()` returned an empty string when it found no `text` block. Two real
  responses have exactly that shape and neither one is an empty answer: a reply truncated by
  `max_tokens` before any text existed — the ordinary shape when a thinking-enabled model
  meets a `maxOutputTokens` too small to reach the answer — and a reply declined outright,
  which arrives as HTTP 200 with `stop_reason: refusal` and so passes `assertSuccessful()`
  untouched. Both were handed back as successful, empty completions. They now raise, and the
  message names the `stop_reason`, because that is the one field separating a truncated reply
  from a declined one and the caller cannot recover it from an exception that stays silent
  about it. The missing-structured-tool failure names it too, for the same reason. A non-text
  block sitting *alongside* real text is still skipped rather than treated as an error; both
  that and the absent-`stop_reason` wording are asserted.

- **Every text block is concatenated, not only the first.** `extractContent()` returned on
  the first `text` block it saw, so a multi-block reply lost everything after it — silently,
  with nothing to indicate anything had been dropped. `LLMAdapters\Gemini` already joined its
  parts; this brings Anthropic into line with it.

- **`MimeMessageTest::testNeverEmitsABccHeader` no longer fails at random** (unrelated to the
  above; found when the full suite reddened mid-patch). The test scanned the whole header
  block for the substring `bcc`, and `Message-ID` carries 32 random hex characters — roughly
  one run in 140 draws a `bcc` inside them, as `6a2245c1d35fa2c5eee74bcc91528406` did.
  Measured at 2 failures in 200 runs before, 0 in 300 after. The assertion now scans header
  *field names*, which is the property `ReleaseNotes_1.6.0.md` §2.12 actually promises, and it
  still catches `Bcc:`, `bcc:` and `BCC :`; the two recipient-address assertions are untouched.
  Test-only — `MimeMessage` itself was always correct. A security-critical assertion that
  cries wolf once a fortnight is one people learn to re-run instead of read.

### Changed
- **`Anthropic` documents that its structured-output mechanism no longer reaches every
  model.** Structured responses are obtained by forcing `tool_choice` onto a synthetic tool
  whose `input_schema` is the caller's schema — Anthropic's own documented pattern, and the
  only one that existed when the adapter was written. A small number of Anthropic's newest
  models now reject forced `tool_choice` outright and offer a native JSON-schema response
  mode instead. Swapping to that mode is not a patch and not a like-for-like replacement: it
  does not reach several models the present pattern still serves, and it constrains the JSON
  Schema a caller may write — no recursion, no numeric or string bounds,
  `additionalProperties: false` required on every object — so schemas accepted today would
  start being refused. Whether the adapter should change mechanism, or offer both as adapter
  configuration in the shape `ReleaseNotes_1.7.0.md` §2.2 established, is a release decision.
  Recorded here; unchanged in code. **Resolved in 1.8.0, above** — both mechanisms ship, the
  caller chooses at construction, and the default stays the forced tool.

### Documentation
- **`RepoMap.md` records the skeleton's two new files** — `config/checkout.php` and
  `scripts/setup-env.php`. Both landed in `monad/skeleton` when Checkout was wired into it
  (skeleton PR #12), and this document is maintained canonically here, so the entries are
  added on this side and mirrored across rather than the other way round. Caught by
  `ReleasePolicy.md`'s pre-tag item 8, which exists for exactly this drift.

### Not verified against a live provider
Suite green at 1117 tests / 2388 assertions, +6 tests over 1.7.1 — one per fix and one per
opposite half — across three consecutive full runs, the flaky Bcc assertion having been the
reason to check. **No LLM adapter has ever been driven against a live provider key**, by policy
(`TestingStrategy.md` Tier 4) and by the gap the Phase 6 entry below already recorded. That
limit is the whole story here: a mocked suite proves an adapter agrees with itself, because
the fixture is written to the same understanding of the wire format the adapter holds. All
four defects lived in that blind spot from 1.0.0 on 2026-07-24 until today — six weeks, and
only that short because the service had not been touched since. The live smoke test Phase 6 named as
its top open item is still the gating step before production reliance — it now has four
things to check rather than one, and Checkout's rule (a mocked suite is not sufficient
evidence to tag) is the precedent worth copying here.

## [1.7.1] - 2026-09-05

Three follow-ups to 1.7.0's catalogue-price route, found by a code review of the release
after it was tagged. Two were defects in shipped behaviour; the third is documentation of a
hazard that cannot be checked in code. No API is removed or narrowed.

### Fixed
- **Catalogue mode no longer falls back onto the request amount it never believed.** Both
  `createCheckout()` implementations passed `CheckoutRequest::$amount` as the fallback for
  `CheckoutSession::$amount` when Paddle's response carried no `details.totals.grand_total`.
  In catalogue mode that amount is inert, and `ReleaseNotes_1.7.0.md` §2.3 documents the idiom
  for it as `Money(0, $currency)` — so a malformed response reported a fabricated zero, in a
  currency the catalogue price need not even be denominated in, as though it were the sum
  charged. It now raises, which is what a broken response deserves and what
  `retrieveStatus()` already did on the same data. Inline mode keeps its fallback, where the
  request's amount is the truth the caller sent; both halves are asserted.

- **`PaddleSubscription::forCatalogPrice()` accepts a `$taxCategory`.** It did not, which
  pinned the adapter to `standard`. That is harmless for the catalogue checkout, which takes
  its category from the catalogue product — but `changePlan()` onto a
  `SubscriptionItem::inline()` plan describes its price locally and reads `$taxCategory` for
  the tax. A merchant who built a SaaS adapter with `forCatalogPrice()` and later moved a
  customer to a bespoke plan therefore had that recurring charge taxed as ordinary goods, by
  Paddle, as merchant of record. The argument is last in the signature because the method
  shipped in 1.7.0 and reordering its parameters in a patch would break a positional caller.

### Changed
- **`PaddleCheckout` documents that a recurring catalogue price will create a real
  subscription on it** — one it has no `cancel()`, `pause()` or `changePlan()` to manage, and
  whose `past_due` it maps to `Failed` rather than the `Pending` that 1.4.0 §2.6 established
  dunning means. This is documented rather than refused because it cannot be checked: a price
  id does not say whether it recurs, and only Paddle knows. Give a recurring price to
  `PaddleSubscription`.

### Verified at tagging
`v1.7.1` was tagged at `0e22188`. A patch gets no frozen specification document — 1.7.0's
remains the spec, per `ReleasePolicy.md` — so what the checklist actually proved is recorded
here instead of in a note of its own.

Suite green at 1111 tests / 2371 assertions, +6 over 1.7.0 and one per fix per adapter. Both
halves of the amount rule are asserted rather than only the new one: catalogue mode raises on a
totals-less response, inline mode still falls back to the request's amount. Against the
Packagist-resolved `v1.7.1` in a fresh `create-project`, `php mitosis health` is green on
**SQLite and MySQL**, nine tables present on each after `setup`, `migrate`, `checkout:install`
and `schedule:install`; both used a throwaway database dropped afterwards. The docs went first,
as item 7 requires — `monad-www` PR #10 merged before the tag existed. A GitHub Release was
published, not only a tag, and Packagist picked it up through the webhook.

The live sandbox re-check covered the path the fix touches: the catalogue happy path still
reports the catalogue's own currency against a request stating another, and does not throw.

**These fixes exist because 1.7.0 was reviewed after it was tagged rather than before.** Both
defects were in shipped code for a day. The review that found them is the one 1.7.0's §3
recorded as never having happened.

## [1.7.0] - 2026-09-04

### Added
- **A catalogue-price route into `Checkout::createCheckout()`** (`ReleaseNotes_1.7.0.md`).
  Both Paddle adapters take a `catalogPriceId`, and `PaddleSubscription::forCatalogPrice()`
  is the named constructor for it. Given one, `createCheckout()` sends
  `items: [{price_id, quantity: 1}]` and says nothing else about the sale — the price in
  Paddle states the amount, currency, billing cycle, trial and tax category.

  Closes a gap reported downstream as Q-015 and verified here: `price_id` appeared in exactly
  one place framework-wide, on the `changePlan()` path. So `SubscriptionItem::catalogPrice()`
  had let an application **move** a subscription onto a published plan since 1.4.0 while
  giving it no way to **start** one there — leaving an application billing published plans to
  restate every price in its own code.

  `CheckoutRequest` was deliberately **not** reopened. The plan is adapter configuration, which
  is `ReleaseNotes_1.4.0.md` §2.4 applied unchanged: one instance means one plan's terms, so a
  merchant with three tiers on two cycles constructs six adapters.

  **Catalogue mode omits `currency_code`** (§2.4), which is the release's load-bearing finding.
  Paddle does not refuse a currency that disagrees with a catalogue price — it silently
  converts, turning a `4900` USD price into `4218` EUR and `7668` JPY. Passing the request's
  currency through would let a caller re-denominate a published price, surfacing as a wrong
  charge rather than an error. Inline mode still sends it.

  Quantity is fixed at 1 (§2.5) — a stated boundary, not a gateway limit. Seat counts are set
  through `changePlan()` with `SubscriptionItem::catalogPrice($priceId, $quantity)`.

  Contradictions are refused at construction rather than resolved: a billing cycle **and** a
  catalogue price, neither of them, or a trial period alongside a catalogue price (§2.6). A
  `pro_` product id gets its own message.

  Verified against a live Paddle sandbox on all six prices of a three-plan catalogue (§2.7).

### Changed
- `PaddleSubscription::$billingCycle` widened to `?BillingCycle` so catalogue mode can pass
  none. Additive: it stays positionally required, and every existing call site is unaffected.

## [1.6.0] - 2026-08-31

### Added
- **`Services\Mail`** — the abstraction seven mailers implement, and the second service the
  frozen 1.0.0 spec never contemplated (`ReleaseNotes_1.6.0.md` §2.1, approved rather than
  assumed, as 1.5.0's Scheduler was). Clarity could already mint a signed URL for a password
  reset and had no way to send it anywhere. **Phase 1 of five: the contract and its value
  objects.** No adapter ships yet — an unbuilt adapter is an absent file, never a stub.

  **`Mail` declares no constructor**, departing from `LLM` and `Checkout`, which both fix
  `(string $apiKey, HttpClient $httpClient)` on the base (§2.2). Mail is the first Clarity
  abstraction where that shape is false for its own implementations: SMTP has no API key and
  no HttpClient at all, SES takes an injected client, Mailgun needs a domain and a region.
  Forcing them through a two-argument base would mean an SMTP adapter keeping its password in
  a property named `$apiKey` — a lie in the type signature told to preserve a symmetry that
  is only skin deep. One abstract `send()`, plus a **public** `mailerName()`; adding a second
  abstract method later is semver-major, per the rule §2.4 of 1.3.0 set for Checkout.

  **Failover keys on whose fault it is, not on the status code** (§2.4). `Mail\FailureScope`
  is `Mailer` or `Message`, and `MailException` takes it as a required argument with no
  default. A `401` is `Mailer`, because bad credentials on one provider are precisely when a
  second holding a different credential should take the message; a malformed recipient is
  `Message`, because failing it over buys seven round trips to reach the same answer.
  Anything unrecognised is `Mailer`.

  **`MimeMessage` never emits a `Bcc:` header** (§2.12) — blind recipients travel in the SMTP
  envelope and nowhere else, this being the one failure of the service that is both silent
  and unrecoverable. `Message` also refuses `Bcc`, and every other structural header, as an
  application-supplied extra, closing the same hole at the front door. Built now, before
  either caller exists, because both `Smtp` and `AmazonSes` need the same bytes.

  **Header injection is refused at construction, never sanitised** (§2.13). `Mail\Header`
  rejects CR, LF and NUL in every header-bound value — the display name, the subject, custom
  header names and values, attachment filenames — because one unescaped newline turns one
  header into two and hands the second to the attacker. NUL is included because it truncates
  below PHP, where an injected header may be invisible here and present on the wire. The same
  class's other half applies RFC 2047 encoded-words to non-ASCII subjects and display names
  for MIME output only; the JSON APIs take UTF-8 natively.

  `SentMessage->attempts` **includes the successful final attempt** (§2.7), so the count is
  the number of mailers tried and a single-adapter send returns exactly one. With no delivery
  table anywhere in Clarity (§2.8), that trail is the only record failover ever happened.

  **No new Composer dependency, no table, no command, no `DDL.sql` change**, and
  `CrossRepoContracts.md` §3's command list is untouched.

- **Five HTTP mailers** — `MailAdapters\{Postmark, Resend, SendGrid, Mailtrap, Mailgun}`, and
  the `MailAdapters\SpeaksHttpApi` trait they share. **Phase 2 of five.** `AmazonSes` and
  `Smtp` remain absent files.

  A trait rather than a base class, because `Services\Mail` declares no constructor and
  `Smtp` must inherit none of this — it speaks to a socket and has no `HttpClient` at all.
  `CheckoutAdapters\SpeaksPaddle` is the precedent; this is the same move one level up, since
  what is shared is a transport rather than one provider's dialect.

  **A transport failure is translated, not allowed to escape.** `HttpClientException` — DNS,
  refused connection, TLS, timeout — becomes a `MailException` scoped `Mailer`. Without that,
  the pool in phase 5 would never see a `MailException` on precisely the failures it exists to
  survive. Only the send is wrapped: widening the `try` over payload building would report a
  bug in this library's own JSON encoding as a provider timeout, and a pool would dutifully
  fail that bug over to six more mailers.

  Error classification stays in one place. The trait owns the §2.4 status default — `400` and
  `422` are the message's fault, everything else including `401` is the mailer's — and an
  adapter refines it through `scopeFromErrorBody()` rather than by overriding the policy, so
  seven files cannot drift apart. Postmark uses that seam to read its own `ErrorCode`.

  Each provider's divergence is handled where it lives, and tested: **Postmark** answers
  `200` with a non-zero `ErrorCode`, so a 2xx is not sufficient evidence of success, and it
  takes recipients as comma-separated strings; **SendGrid** answers `202` with an empty body,
  so its id comes from the `X-Message-Id` header and `decodeJsonBody()` is never called, and
  its `content[]` must put `text/plain` before `text/html`; **Mailtrap** exposes its sandbox
  as a named constructor rather than a boolean, because a `sandbox: true` left false in a
  staging config sends real mail to real people; **Mailgun** is not a JSON API at all — HTTP
  Basic, a hand-built multipart body when there are attachments, and recipient fields repeated
  once per address rather than sent as an array.

  Postmark and Mailtrap both **refuse** a message carrying more than one tag rather than
  silently sending the first, since a tag that vanished is a reporting result nobody can
  explain six months later. The guard is shared rather than written twice: two adapters with
  the same limit giving two different answers would make the behaviour depend on which member
  of a pool happened to take the message.

  `mailerName()` names the provider and the mode, not the instance — two Postmarks with
  different tokens are both `postmark`, while `Mailtrap::sandbox()` is `mailtrap_sandbox`,
  since that difference is whether mail reaches a human at all. `MailerPool` will therefore
  not refuse duplicate names: a primary and a standby account at one provider is a legitimate
  pool (§2.2).

- **`MailAdapters\Smtp`**, with `Mail\SmtpTransport`, `Mail\SocketTransport` and
  `Mail\SmtpEncryption`. **Phase 3 of five.** `AmazonSes` remains an absent file.

  The one adapter with no `HttpClient` and no API key — the reason `Services\Mail` declares no
  constructor at all. It sends `MimeMessage`'s bytes after `DATA`, which is why that class was
  built in phase 1 rather than here.

  **The transport is an interface**, so the protocol is tested against a scripted server
  rather than a socket: the whole conversation — `EHLO`, `STARTTLS`, `AUTH`, `MAIL FROM`, a
  `RCPT TO` per recipient, `DATA`, the dot-terminated body, `QUIT` — is asserted command by
  command. Without that seam the SMTP adapter would be the one part of Mail with no way to
  assert its own protocol handling, which is the entire adapter.

  **`STARTTLS` is required, never silently skipped.** A relay that does not advertise it is
  refused, because a stripped advertisement is indistinguishable from an interception. The
  opt-out is named at the call site — `SmtpEncryption::None` — rather than a boolean that
  reads as nothing when left false in a staging config.

  **A refused recipient abandons the whole message** (§2.12a). Delivering to the addresses
  that were accepted would mean a pool sending it to them twice on failover, and that
  duplicate is one this library chose to create rather than the transport uncertainty §2.5
  admits to. `DATA` is never issued.

  **Blind recipients reach the envelope and never a header** — `recipients()` names them in
  `RCPT TO` while `MimeMessage` writes no `Bcc:`. This is the adapter where both halves of
  §2.12 are visible at once, and a test asserts the transmitted bytes carry neither.

  No credential reaches an exception: `AUTH PLAIN` transmits base64 of the password, so an
  adapter reporting "the command X failed" would write it into every log that caught the
  failure. A test asserts the password appears in neither the message nor the trace. Dot
  stuffing (RFC 5321 §4.5.2), `HELO` fallback, a capped multi-line reply reader, and a socket
  released on every path including the failures.

- **`MailAdapters\AmazonSes`** — Amazon SES v2 through an injected client. **Phase 4 of five.**
  All seven adapters now exist; only `Mail\MailerPool` remains.

  The client is any object exposing `sendEmail(array $args)`, the real `Aws\SesV2Client`
  method shape, so the genuine SDK needs no translation and a test needs a plain fake —
  `Services\Files` accepts an `S3Client`-shaped object on exactly these terms (§2.14).
  **No `aws/aws-sdk-php` entry is added to `composer.json`.** Signing requests in-house was
  the alternative and was rejected: SigV4 canonicalisation is a security protocol with several
  ways to be subtly wrong that surface as an opaque `403` rather than a clear error.

  Two signature consequences follow, both deliberate: the client is required and non-nullable
  where `Files`' is optional, because Files has a filesystem adapter to fall back to and this
  has nothing; and this is the only adapter with **no `$timeoutSeconds`**, because the injected
  client owns the transport and accepting a timeout this class cannot enforce would be a lie
  in the signature.

  **Custom headers force the `Raw` MIME path, as attachments already did.** SES's
  `Simple.Headers` is narrower than RFC 5322, so routing through `MimeMessage` whenever either
  is present buys one fidelity guarantee instead of two partial ones — and §2.12's Bcc
  guarantee holds on that path too, asserted against the transmitted document.

  Since `AwsException` cannot be type-hinted without the SDK, the adapter catches `Throwable`
  around **the `sendEmail()` call alone** and reads `getAwsErrorCode()` when it is there. That
  narrowness matters twice: a `TypeError` in this library's own payload construction must not
  reach a pool as a provider failure, and a `Message`-scoped `MailException` must not be
  re-wrapped as `Mailer` and sent around six more providers. `MessageRejected` stays `Mailer`
  because SES uses it for both a refused body and an unverified identity — §2.4's default for
  the genuinely ambiguous.

  SES tags accept only letters, digits, underscores and dashes where the other five mailers
  take any string, so a tag like `welcome email` is refused by name rather than surfacing as
  an opaque `InvalidParameterValue`. Unlike Phase 2's one-tag limit, which two adapters shared
  and which therefore lives in the trait, this constraint belongs to one provider.

- **`Mail\MailerPool`** — several mailers in priority order, the first healthy one taking the
  message. **Phase 5 of five; `Services\Mail` is complete.**

  A pool **extends `Mail`, so it is a mailer**: application code holds one type whether it was
  handed one adapter or seven, and "is multi-mailer enabled?" is answered by which object
  `config/mail.php` constructs rather than by any flag inside Clarity (§2.6). A pool may hold
  another pool. **Priority is array order** — not an integer to be sorted, since the list
  already reads top to bottom in the order it will be tried.

  It advances on `FailureScope::Mailer` and **stops on `FailureScope::Message` without calling
  the next member**, which is the whole point of §2.4's axis: a `401` gets the standby its
  turn, while a malformed recipient is not carried to six more providers to reach the same
  answer one round trip at a time. An empty pool is refused at construction rather than at a
  first send weeks later, and duplicate mailer names are allowed (§2.2) because a primary and a
  standby account at one provider is a legitimate pool.

  **Anything that is not a `MailException` propagates.** A `TypeError` or any other bug inside
  an adapter is not a delivery failure, and failing it over would turn one broken adapter into
  a defect that surfaces only once every member is broken — the pool's version of the
  `try`-narrowing the adapters already do.

  A nested pool does not flatten: the winner's own attempt trail is spliced into the outer
  one and `mailer` stays the **leaf that really sent**, not the pool that delegated. A pool
  names itself after its members (`pool(postmark+resend)`), which is the only place that name
  appears — an attempt recorded by an outer pool, where a bare "pool" would not say which of
  two had failed.

  When every member fails, the exception names all of them with each reason in order, and
  carries the **first** failure as its cause: the primary is the mailer whose health the
  operator is actually being told about.

- **Verified live against a Mailtrap sandbox inbox** (2026-08-31), closing the last item of
  `ReleaseNotes_1.6.0.md` §7's acceptance gate. A message carrying both bodies, an inline
  `cid:` image, a file attachment, a Cc, a Bcc, a Reply-To and a custom header arrived intact,
  with the attachment's bytes decoding back byte-for-byte and the parts nested
  `alternative`-in-`related`-in-`mixed`. **§2.12 held on the wire**: no `Bcc` header and no
  trace of the blind recipient anywhere in the delivered document, and a display name
  containing a comma came through quoted rather than splitting one recipient into two.
  Failover was proven against two genuinely different failures — a real Postmark `401` and a
  real `Connection refused` from `SocketTransport` — each passed over with the primary's
  reason recorded in `attempts`. A `Message`-scoped fault stopped the pool dead, and that
  message never reached the inbox, which is the end-to-end proof of §2.4's axis. Not an
  automated test, and no credential is committed: `TestingStrategy.md` keeps live provider
  calls out of the suite.

- Documentation completed for the release: `API_Contracts.md` gains the `Services\Mail`
  surface; `Architecture.md` §7 now records that a facade defines a shared constructor only
  when every implementation genuinely shares one; `DeploymentTopology.md` §4 gains the mailer
  hosts and the fact that **`Smtp` is the first Clarity component needing egress on a port
  other than 443**, plus the note that a pool's outbound requirement is the union of its
  members'; `RepoMap.md` gains both Mail trees; `TestingStrategy.md` places the header-injection
  guards, the Bcc guarantee and SMTP's credential handling in Tier 1, and the adapters and pool
  in Tier 4. `CrossRepoContracts.md`, `DDL.sql` and `composer.json` are untouched, as §2.8 and
  §2.16 said they would be.

## [1.5.0] - 2026-08-31

### Added
- **`Services\Scheduler`** — the application's schedule, held in code rather than in a crontab.
  The system cron gets one line, for the life of the application:
  `* * * * * cd /path/to/app && php mitosis schedule:run`. Everything else lives in
  `app/routes/cli.php`, which the console kernel already loads before every dispatch, so jobs
  are registered beside an application's custom commands, travel with a deploy, and are visible
  to code review. Adding or retiming a job is a code change, never a server change.

  The demand was already here. `Session::purgeExpired()` has carried the docblock *"A
  maintenance operation for a scheduled task, not the request path"* since 1.0.0, and its only
  caller in the whole repository was its own test. `ReleaseNotes_1.0.0.md` §14.2.7 specifies log
  rotation with no runner named anywhere. `caches.expires_at` rows were never swept. This is the
  first service the frozen 1.0.0 spec never contemplated at all, and `ReleaseNotes_1.5.0.md` §2.1
  records that scope decision rather than assuming it.

  **No new Composer dependency.** `Scheduler\CronExpression` is a five-field parser written
  here, as 1.4.0 added recurring billing without one. It supports stars, numbers, ranges, steps,
  lists, `JAN`–`DEC`, `SUN`–`SAT`, both `0` and `7` for Sunday, and the `@daily`-style macros —
  and it implements the Vixie rule that **day-of-month and day-of-week are OR'd when both are
  restricted**, so `0 0 13 * FRI` means the 13th *and* every Friday. Getting that wrong is
  silent: the expression parses either way and simply fires on the wrong days. For the same
  reason a step on a single value (`5/15`) is refused rather than guessed at — it reads as
  `5-59/15` in Vixie cron and as minute 5 alone read literally, and the message names the range
  to write instead.

  **The lock is a database row, because the framework promises horizontal scaling.**
  `Scheduler\JobLedger` claims a job's slot with an atomic `INSERT` against a unique index on
  `(job, due_at)` — the shape `Checkout\SubscriptionLedger` already uses to settle two
  simultaneous deliveries, portable across MySQL, PostgreSQL and SQLite, needing neither a
  transaction nor `SELECT ... FOR UPDATE`. A lock file under `storage/` would have been per-node,
  and on three nodes every due job would fire three times.

  **The guarantee is at most one run per job per minute, cluster-wide — not at-least-once.** A
  minute in which every node is down is a minute the job does not run, and no later tick makes it
  up. Said plainly because the weaker half is the half an operator eventually depends on.
  Overlap is prevented separately (a job with a run still in flight stands down), and a run whose
  process died is reaped after that job's own `staleAfterMinutes` window — per job, because a
  four-hour report and a ten-second sweep cannot share one threshold.

- **`php mitosis schedule:install`** — creates the `scheduled_runs` table. Opt-in and re-runnable,
  guarded on `hasTable` rather than the DDL's `IF NOT EXISTS`, which covers the table but not the
  indexes. Not folded into `setup`: the setup-owned set stays exactly `sessions` and `caches`, as
  it did for the checkout tables.

- **`php mitosis schedule:run`** — the heartbeat. Runs each due job inside its own try/catch, so
  one failure does not take the rest of the tick with it, and exits non-zero if any job failed or
  any abandoned run was reaped. **It prints nothing when nothing happened**: every line becomes a
  cron email, and a heartbeat that greets the operator sixty times an hour teaches them to filter
  it, after which the one line that mattered is filtered too. Which is also why the crontab entry
  is documented *without* `> /dev/null 2>&1` — silence is the signal, and the kernel writes errors
  to stdout like everything else.

  Expressions are read on the server's local clock, matching what cron itself reads. Only the
  current minute is evaluated: there is no catch-up for ticks a node missed, deliberately, because
  a catch-up window is queue behaviour. Daylight saving then falls out of the unique key
  correctly — on the day the clocks go back, local 02:30 happens twice, both occurrences share one
  `due_at`, and the second stands down.

  Adding commands is semver-minor (`CrossRepoContracts.md` §3), but `schedule:run`'s name is
  written into a server's crontab and outlives every deploy, so renaming it would break
  applications silently — §3 now says so.

- **`php mitosis schedule:list`** — the schedule, made inspectable without reading
  `app/routes/cli.php`. One aligned line per registered job: its name, its expression, and how
  its last run went — completed with its duration, failed with its reason, still running since
  when, or never run at all. Reasons are exception messages, so whitespace is collapsed and the
  text is cut at 100 characters with an ellipsis; one embedded newline would otherwise turn a
  row into two, and the width is chosen so the framework's own reaped-run message survives
  whole.

  **It always prints, which is exactly the opposite of `schedule:run`.** That command's silence
  is a property of sitting on a crontab, where every line becomes an email. This one is only ever
  typed by a person who has just asked a question, and an answer of nothing at all is no answer.

  **A missing `scheduled_runs` table costs the operator one column, not the answer.**
  Expressions come from the registry and need no database, so the schedule is still listed; one
  line says the history is unavailable and names `schedule:install`, and the exit code stays 0.
  `schedule:run` fails loudly in the same situation because a heartbeat that cannot claim a slot
  has nothing left it can do. `schedule:list` exits 0 in every case for the same reason — a job
  that failed at 03:15 is a fact this report exists to state, not a failure of the reporting.

  It was deferred at first, on the sound argument that adding a stable command name later is
  semver-minor while removing one is semver-major. The conclusion was still wrong: the schedule
  was the one thing in the release an operator could not see without opening a code file.
  `ReleaseNotes_1.5.0.md` §1.5 records the reversal rather than absorbing it quietly.

  These three are the seventeenth, eighteenth and nineteenth built-in commands.

  **Job names are lowercase identifiers** — `[a-z0-9]` grouped with `:`, `-`, `.` or `_` — and
  anything else is refused at registration. Not house style for its own sake: the registry's
  duplicate-name guard is a PHP array key and those are case-sensitive, while
  `scheduled_runs.job` inherits its server's collation and MySQL's default is case- *and*
  accent-insensitive. So `reports:build` and `Reports:Build` would register as two jobs and
  then collide on one row, where one of them silently stops running — on MySQL and not on
  SQLite. Found by running the release against a live MySQL server, not by reading the code.

### Changed
- `README.md`'s **Status** line, which still said `1.1.0` — three releases behind, unbumped
  through 1.2.0, 1.3.0 and 1.4.0. Now `1.4.0`, with a pointer to `CHANGELOG.md` as the
  authoritative record so a reader has a correct answer even when the line next lags.
  `ReleasePolicy.md`'s publication checklist gains a ninth item covering it in both repos:
  the line went stale three times running because nothing on the checklist asked for it.
- `CrossRepoContracts.md` §3, `API_Contracts.md`, `Architecture.md` §5 and `TestingStrategy.md`
  corrected to the real built-in command count. Two of the four still said 15 against an
  authoritative 16; all four now say 19.


## [1.4.0] - 2026-08-31

### Added
- **`Services\CheckoutAdapters\PaddleSubscription`** — recurring billing, the first thing
  Checkout has been asked to do that a single transaction cannot express. It sits beside
  `PaddleCheckout` exactly as §9.4 reserves `StripeConnectExpress` beside `StripeCheckout`: one
  gateway, two genuinely different flows, one class each. Subscriptions are started through the
  Transactions API with a `billing_cycle` on the inline price, then read and changed through
  `/subscriptions` — `retrieveSubscription()`, `parseSubscriptionCallback()`, `cancel()`,
  `pause()`, `resume()` and `changePlan()`. **No new Composer dependency**, and no fifth
  abstract method on `Services\Checkout`: adding one is semver-major (`ReleaseNotes_1.3.0.md`
  §2.4), so subscription operations are adapter methods, which is also where they honestly
  belong — most gateways do not sell subscriptions at all.

  **A subscription is born from a transaction, not created by an API call.** There is no
  `POST /subscriptions`, so `createCheckout()` returns a `txn_` and the `sub_` does not exist
  until the customer pays. Paddle publishes the link on both sides — `subscription_id` on the
  transaction, `transaction_id` on the `subscription.created` delivery — and both are read, so
  a dropped delivery on either side still lands the link. `CheckoutSession::$paymentReference`
  is deliberately not overloaded to carry it: that field is the handle refunds act on.

  **A cancellation is a scheduled change, not a status.** A customer who cancels stays `Active`
  with a pending `ScheduledChange` until the period they paid for runs out, and revoking access
  on the click takes away paid-for service. `SubscriptionSnapshot` carries the two together
  with `isCancelling()`, `isPausing()` and `accessEndsAt()` — but deliberately **no**
  `grantsAccess()`, because whether a `past_due` customer keeps the product during dunning is a
  merchant's decision, not a framework's.

  **`past_due` maps differently in the two Paddle adapters, on purpose.** `PaddleCheckout` reads
  it as `Failed`, which is terminal and right for a one-time payment. On a renewal it is
  dunning — Paddle Retain keeps retrying and the charge often completes days later — and because
  the ledger refuses to move a transaction away from a settled status, inheriting that mapping
  would have locked every recovered renewal at `failed` for good while its status history
  quietly recorded the truth. `PaddleSubscription` maps it to `Pending`, and
  `mapTransactionStatus()` is abstract on the shared trait so neither adapter can acquire the
  other's mapping by accident. Proved end to end against a real ledger, and confirmed
  non-vacuous by temporarily restoring the old mapping, under which the test fails.

  An unrecognised subscription status **throws** rather than defaulting, unlike the transaction
  mapping: every value is an assertion about whether a paying customer keeps access, so there is
  no safe direction to err in.

- **`Services\Checkout\SubscriptionLedger`** and a fourth `checkout:install` table,
  `checkout_subscriptions`. A separate class rather than more methods on `TransactionLedger`,
  whose two stated invariants — insert-only status rows, and every repeatable write keyed on a
  unique index — are both false for a mutable subscription record. Its idempotency is a
  monotonic guard on the gateway's own timestamp plus the set of event ids already applied at
  that second — an **honestly weaker** guarantee than 1.2.0 §2.3's, documented as such: within
  one second the events cannot be *ordered*, so the last writer wins. Idempotency itself is
  exact. The unique index stays load-bearing for concurrency rather than redelivery.

- **`PaddleSubscription::removeScheduledChange()`** — withdraws a scheduled cancellation or
  pause. Not a convenience: while any change is pending, Paddle refuses every further change to
  that subscription with `subscription_locked_pending_changes`, so without this a customer who
  cancelled for the end of the period could not pause, re-plan, or cancel immediately, and
  nothing could withdraw the cancellation — they would have had to wait out their own change of
  mind. Found by driving the lifecycle against a live sandbox.

- **Twelve subscription value objects** in `Services\Checkout\*`, all gateway-agnostic so a
  future `StripeSubscription` reuses them: `SubscriptionStatus`, `SubscriptionSnapshot`,
  `SubscriptionEvent`, `ScheduledChange`, `ScheduledChangeAction`, `BillingCycle`,
  `BillingInterval`, `SubscriptionItem`, `ProrationBillingMode`, `PaymentFailureBehaviour`,
  `SubscriptionEffectiveFrom`, `ResumeBilling`. `ProrationBillingMode` is a required argument
  with no default because Paddle has none and its five values differ by real money charged to a
  real customer; `SubscriptionEffectiveFrom` is required for the same reason even where Paddle
  does have a default, since Paddle's own defaults disagree between endpoints.

### Changed
- **`Services\CheckoutAdapters\SpeaksPaddle`** — the machinery both Paddle adapters share,
  extracted from `PaddleCheckout` rather than duplicated into the new one: the signed callback
  scheme, the `data` envelope, cursor pagination, inline item building, the two checkout modes,
  and the three transaction-scoped operations that read the same endpoints either way. The
  over-refund guard is the piece that most needed this — a second divergent copy of the code a
  live sandbox run already found a pagination defect in is exactly the wrong thing to own.
  `PaddleCheckout` fell from 763 lines to 147, stays `final`, and its public surface is
  byte-identical; **its 51 tests pass unmodified**, which is the evidence the extraction changed
  no behaviour. Precedent for a trait shared between siblings is `Console\GeneratesFiles`.

### Fixed
- **Same-second webhook siblings were not recognised on redelivery**, found by replaying real
  Paddle deliveries through the ledger. Paddle sent a `subscription.resumed` and a
  `subscription.updated` **126 microseconds apart**; stored at `DATETIME`'s second precision they
  are simultaneous. The guard remembered a single `last_event_id`, so redelivering the sibling
  re-applied it *and returned `true`* — telling the application a real change had happened when
  none had, and double-firing whatever it does on that. `checkout_subscriptions.last_event_id`
  is now `last_event_ids`, the set of ids applied at the stored second, reset whenever a newer
  second arrives so it cannot grow without bound. Verified against the captured deliveries:
  2 of 4 wrongly moved the record before, 0 of 4 after.
- **`pause()` was broken for every indefinite pause**, found against a live Paddle sandbox. It
  sent `on_resume` unconditionally, and Paddle refuses that — `cannot use on_resume if resume_at
  is not present` — so a pause with no return date, the commonest kind, failed outright. It now
  sends `on_resume` only alongside `resume_at`, and refuses the invalid pairing locally with a
  message that explains it. A fixture that accepts any well-formed body could not see this.
- **`resume()` refuses `SubscriptionEffectiveFrom::NextBillingPeriod` locally.** Paddle accepts
  only `immediately` and rejects anything else as a bare `bad_request` / "Invalid request."
  naming no field, which is close to undiagnosable from the reply. Its docblock also claimed a
  resume could move the date of a not-yet-started pause, as Paddle's own documentation says; the
  API refuses that with `subscription_must_be_paused`, and the claim is gone.
- **`php mitosis checkout:install` is now re-runnable**, which is what makes it the upgrade
  path for a release that adds a table. A second run previously **failed**:
  `Schema::createTable()` emits `CREATE TABLE IF NOT EXISTS` but then creates the table's
  indexes unconditionally, so the command died on a duplicate index. Each table is now skipped
  when already present, via a `hasTable()` check rather than an `IF NOT EXISTS` on the index —
  MySQL has no `CREATE INDEX IF NOT EXISTS`, so there is no portable clause to reach for. Found
  by writing the test that claimed the upgrade path worked. Upgrading from 1.3.0 is now
  `php mitosis checkout:install` and nothing else; no migration ships and none is needed.

  Note the command's success line changed with it, since it now reports how much it did:
  `Checkout install complete: N of 4 tables created (transaction, status, refund, subscription).`,
  or `Checkout is already installed: all four tables were already present.` Anything matching on
  the old `transaction, status, and refund tables ready` wording needs updating.

## [1.3.0] - 2026-08-31

### Added
- **`Services\CheckoutAdapters\PaddleCheckout`** — a second checkout gateway, alongside
  `StripeCheckout`. One-time payments through Paddle's Transactions API, refunds through
  Adjustments, callbacks through Paddle's signed notification scheme. Speaks Paddle's JSON REST
  API through the existing `Services\HttpClient`; **no new Composer dependency**, signature
  verification reusing `Utils\HMAC` and `Utils\ConstantTime`. Items go on the wire as
  non-catalog inline prices and products, so an application never has to seed a Paddle
  catalogue, and no `billing_cycle` is ever sent — its absence is what keeps a price one-time
  rather than a subscription. Paddle states amounts as strings in the currency's lowest
  denomination, which is what `Money` already holds, so nothing converts and the zero-decimal
  currencies need no special case.

  Three places Paddle does not behave like Stripe, each recorded rather than papered over.
  **It has no gateway-hosted page by default**, so the adapter takes exactly one of
  `$hostedCheckoutUrl` (Paddle's own hosted checkout link) or `$paymentPageUrl` (your approved
  page running Paddle.js) and refuses to create a checkout with neither or both; in the hosted
  mode `successUrl`/`cancelUrl` come from the link's own configuration and travel in
  `custom_data` rather than being honoured per checkout. **It supports no idempotency keys on
  any endpoint**, so `CheckoutRequest::idempotencyKey()` is carried for audit only and a
  replayed `createCheckout()` creates a second transaction — a draft, so no money moves;
  `refund()` compensates as far as it can by reading the transaction's line items and prior
  adjustments and refusing to exceed what is left to refund. **Its refunds are asynchronous**,
  created `pending_approval` in live and approved by Paddle later, which `RefundResult::$status`
  carries verbatim with no contract change. `parseCallback()` accepts only `transaction.*`
  events carrying a `txn_` id and names what it got otherwise — a notification destination
  delivers every event type subscribed on it, exactly as a Stripe endpoint does.

  List reads are paginated — `per_page=200` and following the cursor while
  `meta.pagination.has_more`. Found against a live sandbox: Paddle pages `/adjustments` ten at
  a time, and reading only the first page would have let the over-refund guard under-count
  earlier refunds on a transaction with more than ten of them, permitting the exact
  over-refund it exists to stop. A page size the fixtures never returned was invisible to a
  green suite. Note also that Paddle requires a **default payment link** on the account before
  it will create any transaction, in either checkout mode — a deployment prerequisite, now in
  `DeploymentTopology.md`.

  Verified against a live Paddle sandbox, not only against mocks: transaction creation with
  nested non-catalog items read back field by field, `custom_data` round-tripped, a JPY amount
  confirmed unscaled, a card payment completed through Paddle.js, and refunds driven against
  the resulting transaction. That run settled the one question the mocks could not — an
  adjustment's `items[].amount` is measured against a line item's **tax-inclusive**
  `totals.total`, not its `subtotal`, which is what the allocator assumes. It is observable
  only on a taxed transaction, since the two figures are equal until tax applies. It also
  found that Paddle refuses any further adjustment while one is pending approval, so partial
  refunds are serialised behind Paddle's review. Callbacks were verified end to end against
  real Paddle-generated signatures through a tunnel — a genuine `transaction.created` parsed
  and a genuine `customer.created` was refused by the event guard, with a wrong-secret replay
  of the same deliveries refused as unverified, so a pass means the signature was actually
  checked.

  Additive: no facade method, value object, or table definition changed. See
  `ReleaseNotes_1.3.0.md`, whose §2.1 also records the decision that `ReleaseNotes_1.0.0.md`
  §9's gateway roster is illustrative rather than closed — Paddle is not one of the nine it
  names.

### Changed
- **The Checkout adapter roster is stated as a rule rather than a closed list.**
  `ReleasePolicy.md`'s reservation section now says the reservation applies to *every* unbuilt
  adapter namespace and names the currently-reserved eight as a present fact; `Architecture.md`
  §8, `API_Contracts.md`, `RepoMap.md`, `PRD.md`, and `CLAUDE.md` follow. Nothing about the
  rule changes — an unbuilt adapter is still an absent file, and each still ships in its own
  minor when built end to end. Documentation-only.
- `TestingStrategy.md` Tier 4 now names Checkout adapters, which until now were placed there
  only by assertion in `ReleaseNotes_1.2.0.md`, and states the live-gateway bar that a payment
  adapter must clear before its release is tagged. Tier 5's stale "15 command classes" becomes
  16, `checkout:install` having made it so in 1.2.0. Documentation-only.
- `DeploymentTopology.md` adds `api.paddle.com` / `sandbox-api.paddle.com` to the outbound
  hosts a Checkout deployment may need to reach.
- `ReleasePolicy.md`'s Packagist publication checklist gains a website-documentation step.
  The docs at `monad.gaiaco.io` live in a separate repo as hand-authored pages plus a
  hardcoded nav, with nothing deriving them from this one — so 1.2.0 shipped Checkout, a
  gateway adapter, and a sixteenth `mitosis` command with no documentation, and no checklist
  item would have caught it. Documentation-only; no code change.

## [1.2.0] - 2026-08-28

### Added
- **`Services\Checkout`** — payment gateway abstraction, lifting the deferral that held
  `Monad\Clarity\Services\Checkout` and `Services\CheckoutAdapters\*` off `main` through
  1.1.0. An abstract adapter contract in the same shape as `Services\LLM`, with four
  operations: `createCheckout()`, `retrieveStatus()`, `parseCallback()`, and `refund()`.
  Provider-agnostic value objects live in `Services\Checkout\*`, so switching gateway changes
  one constructor call and nothing else. See `resources/docs/ReleaseNotes_1.2.0.md` for the
  full scope and for the three specification questions §9 left open.
- **`Services\Checkout\TransactionLedger`** — transaction records, insert-only status history
  with a failure-reason column, and refund records. Kept outside the facade so every future
  gateway shares one persistence layer rather than each carrying a copy of identical database
  logic. Callbacks and refunds are idempotent on the gateway's own identifiers under unique
  indexes: gateways redeliver callbacks by design, and a gateway call that times out after
  being accepted gets retried. Amounts are integer minor units beside an ISO 4217 code — no
  decimal or float type appears anywhere in Checkout, because zero-decimal currencies (JPY,
  KRW) and three-decimal ones (BHD, KWD) both make a ×100 conversion layer a rounding bug.
  Append-only rows use UUIDv7 primary keys: built-in tables store `DATETIME` at second
  precision, so `created_at` alone cannot order a history and a UUIDv4 tie-break would order
  same-second rows at random.
- **`Services\CheckoutAdapters\StripeCheckout`** — Stripe's hosted payment page via the
  Checkout Sessions API, with refunds and signed webhook callbacks. Adds **no new Composer
  dependency**: it speaks Stripe's form-encoded REST API through the existing
  `Services\HttpClient`, and signature verification uses `Utils\HMAC` and
  `Utils\ConstantTime`, which already provide the primitives. Webhook verification enforces
  Stripe's replay tolerance and accepts any one of several signatures during secret rotation.
  `retrieveStatus()` expands the PaymentIntent, because a Checkout Session's `payment_status`
  only distinguishes paid from unpaid — without it, a payment that failed asynchronously
  would re-query as `pending` indefinitely, defeating re-query as the reconciliation path for
  a callback that never arrived. `parseCallback()` accepts only events carrying a
  `checkout.session` object and throws a `CheckoutException` naming the actual object type
  for anything else — a Stripe endpoint receives every event type enabled on it, and the
  default is all of them, so `product.created` and `charge.succeeded` arrive at the same URL.
  Route only `checkout.session.*` events to the adapter, or catch and ignore the rest.
- **`php mitosis checkout:install`** — a sixteenth built-in command, creating
  `checkout_transactions`, `checkout_transaction_statuses`, and `checkout_refunds`.
  Deliberately separate from `setup`: the checkout tables are not a setup-owned compatibility
  surface (`CrossRepoContracts.md` §8 still names exactly `sessions` and `caches`), and
  payments are opt-in — an application that takes none creates no payment tables. Its
  blueprint methods are the single canonical definition of the checkout schema, exercised
  directly by the ledger's own tests so the shipped DDL and the code writing to it cannot
  drift.

### Notes
- Semver **minor**: every change is additive. No setup-owned table DDL changed, no
  entry-point or `Console::run()` signature changed, no public method removed or narrowed.
- Not in this release, and still specified in `ReleaseNotes_1.0.0.md` §9: the custom checkout
  page (§9.5), built-in report generation (§9.6.7), and eight of the nine gateways
  (`StripeConnectExpress`, `Fiuu`, `iPay88`, `BillPlz`, `Adyen`, `Airwallex`, `HitPay`,
  `Xendit`). Their namespaces stay reserved and their files genuinely do not exist — an
  unbuilt adapter is an absent file, never a stub.

## [1.1.0] - 2026-08-10

### Added
- `Request::wantsJson(): bool` — content negotiation off the `Accept` header, for callers
  that need to choose between a JSON and an HTML response for the same code path.
  Ambiguous or absent signals (no `Accept` header, a wildcard `Accept`, most non-browser
  clients) default to `true`, matching the JSON behaviour every existing API consumer
  already depends on; only an `Accept` that explicitly prefers `text/html` or
  `application/xhtml+xml` returns `false`, which is exactly what a real browser page
  navigation always sends. Reads only the `Accept` header, never the request body, so it's
  always safe to call — including from a global exception handler where a body-parsing
  failure would itself be fatal.

### Fixed
- `Mediator`'s production exception handler (`renderProd()`) rendered a JSON error body
  for every exception regardless of what kind of request triggered it. An unhandled
  exception on an ordinary server-rendered HTML page (no `Accept: application/json`, not
  an API route) displayed the raw string `{"error":"An unexpected error occurred.",...}`
  as the page itself, instead of a safe HTML error page — the same symptom class the
  downstream Flow app had already patched around in its own `Authentication::page()`
  middleware for expired-session redirects, with no equivalent fix at Clarity's outermost
  error boundary. `renderProd()` now branches on `Request::wantsJson()`: HTML-preferring
  requests get a new minimal, static, prod-safe error page (incident ID only, no exception
  internals — same safety posture as the JSON body); everything else keeps the existing
  JSON response unchanged. `Mediator::register()`'s `set_exception_handler` closure and
  `handleShutdown()` now both pass a `Request` (built from `$_SERVER` only, never
  `php://input` — the body may already be consumed and isn't reliably re-readable, and a
  shutdown function is exactly the place to avoid a second, avoidable point of failure) so
  the real global error boundary — not just direct `handleException($exception, $request)`
  callers — gets this fix. Callers that hand `Mediator` an exception with no `$request` at
  all (existing behaviour) keep the JSON response, since there's no signal to negotiate on.
  `Middlewares\RBAC::forbiddenResponse()` has the identical unconditional-JSON pattern but
  is a documented `protected` extension point apps are expected to override for HTML
  routes — left as is; not the same failure mode as an unstoppable global exception
  handler, and downstream apps already have the hook to fix it themselves with
  `Request::wantsJson()` now available.

### Documentation
- `RepoMap.md`'s skeleton tree gained `public/assets/fonts/` — real since the skeleton's
  `1.1.0` landing-page redesign added self-hosted Fraunces/IBM Plex Sans/IBM Plex Mono,
  copied there by `scripts/copy-assets.js`, and wasn't previously part of the documented
  `public/assets/` tree (`css`/`img`/`js` only).
- `CrossRepoContracts.md` §4 corrected `app/middlewares/` to `app/Middlewares/` in both
  places it appeared — the actual skeleton, and this document's own §5 two lines later,
  already agreed on the capitalised, PSR-4-correct form; only §4's first mention had the
  stale lowercase spelling. No contract changed, only the spelling of an existing one.
- `RepoMap.md`'s skeleton tree also had `app/api` in lowercase, uncommented, sitting
  directly beside the capitalised, PSR-4-commented `Controllers`/`Models`/`Middlewares`/
  `Services`. Corrected to `Api` with the same `namespace App\Api;` — PSR-4 comment as its
  siblings. The directory itself is currently empty and untracked in the skeleton repo (no
  `App\Api` classes exist yet); renamed the stray local `app/api` to `app/Api` there to
  match.
- Mirrored all three corrections to the skeleton repo per each document's own change
  procedure (`CrossRepoContracts.md` §10; the same pattern `RepoMap.md` states for itself)
  — both files are byte-identical between repos again. Docs-only; `resources/` is
  `export-ignore`d from the Packagist dist, so this has no effect on any tagged release.
- Auditing `RepoMap.md` for further casing mismatches (none found beyond the two above)
  turned up a different, older error in the Clarity tree: `MetaTag.php` was listed under
  `src/Services/`, but has lived at `src/Middlewares/MetaTag.php` since it was relocated
  and renamed from `Services\SeoService` — `API_Contracts.md`, `ReleaseNotes_1.0.0.md`,
  `GapAnalysis_BuildPlan_1.0.0.md`, and this file's own prior entry for that relocation all
  already agreed; `RepoMap.md`'s tree was simply never updated after the move. Moved to the
  `Middlewares` block, mirrored to the skeleton repo.
- Full audit of the remaining `resources/docs/*.md` beyond `RepoMap.md`/`CrossRepoContracts.md`
  (`API_Contracts.md`, `Architecture.md`, `DDL.sql`, `DeploymentTopology.md`, `PRD.md`,
  `ReleasePolicy.md`, `TestingStrategy.md`, and the two frozen historical documents),
  checking every documented method signature, file path, and cross-reference against the
  real source rather than just reading for plausibility. `DDL.sql` matches the actual
  `Setup::sessionsBlueprint()`/`cachesBlueprint()` output column-for-column; `PRD.md`,
  `DeploymentTopology.md`, and the frozen `ReleaseNotes_1.0.0.md`/
  `GapAnalysis_BuildPlan_1.0.0.md` (checked for broken cross-references only, per their own
  preserved-as-written status) all held up. Living docs did not:
  - `Architecture.md` §4 had the same stale `app/middlewares/` (lowercase) as the
    `CrossRepoContracts.md` instances fixed above — a third, separately-introduced copy of
    the identical error, not caught by the earlier fix since it's a different file.
  - `API_Contracts.md` had four real signature-level errors. `Request::file()` documented a
    return type of `?UploadedFile` — no such concrete class exists anywhere in Clarity; the
    actual, real return type is the PSR-7 interface `?Psr\Http\Message\UploadedFileInterface`.
    `Route::name()` and `Route::middleware()` were documented with the `Route::` static-call
    prefix (`Route::middleware(string|array $middleware): Route`) but are real instance
    methods chained off the object `Route::get()`/`post()`/etc. return (`$route->middleware(...)`)
    — the static notation actively misleads about how to call them — and `middleware()`'s
    real parameter type is `string|callable|array`, missing `callable` in the old text;
    `Route::where()` is a real, working instance method that wasn't documented at all.
    `View::render()` was documented as `render(string $view, array $data = []): Response`,
    missing the `int $status = 200` parameter added in an earlier, already-shipped,
    already-CHANGELOG-documented feature — the doc was never updated after that method
    signature changed. Most substantively: the `Migration` entry claimed
    "create/drop database; create/alter/drop table; create/drop index" as its own
    capability — all three are entirely `Schema`'s job (`Services\Migration::class` has no
    such methods at all; confirmed against `Migration.php`'s real six public methods), a
    split this file's own historical entry already stated explicitly
    ("create/drop database/table/index are Schema's job, used directly from a migration's
    `up()`/`down()`") — while the `Schema` entry, sitting directly above it, described none
    of Schema's real, extensive DDL API at all. Rewrote both entries to attribute each
    capability to the class that actually has it.
  - `TestingStrategy.md`'s "CI requirements" section claimed `CHANGELOG.md` entry presence
    "is checked" in the same breath as two genuinely CI-enforced facts (the PHPUnit matrix,
    the red-suite merge block) — but `.github/workflows/ci.yml` has no such step; only
    `composer validate --strict`, lint, and test. Reworded to say plainly that this is a
    review-time discipline per `ReleasePolicy.md`, not something CI currently gates.
  - `ReleasePolicy.md`'s "Repository authority" list and Packagist publication checklist
    named `CrossRepoContracts.md` as needing drift checks against the skeleton mirror on
    every release, but never named `RepoMap.md` — despite `RepoMap.md`'s own header
    claiming identical Clarity-canonical status "per the pattern established for
    `CrossRepoContracts.md`." Had this checklist item existed already, the `app/api`/
    `app/middlewares`/`MetaTag` staleness fixed above would likely have been caught at the
    next release rather than accumulating across several. Added `RepoMap.md` to both, plus
    a note that a mirror can be byte-identical between repos and still be stale against the
    actual codebase — byte-diffing the two copies against each other, which is what "check
    for drift" had been read as, doesn't catch that; the previous entries above are the
    proof.

## [1.0.1] - 2026-08-09

### Fixed
- `Services\DB::connect()` applied none of its own `BASE_OPTIONS`, and silently applied
  three unrelated ones in their place. The options were merged with array unpacking
  (`[...self::BASE_OPTIONS, ...$config['options']]`), but PDO option keys are the `ATTR_*`
  integer constants and array unpacking renumbers integer keys from zero. Keys `3`
  (`ATTR_ERRMODE`), `19` (`ATTR_DEFAULT_FETCH_MODE`) and `20` (`ATTR_EMULATE_PREPARES`)
  became `0`, `1` and `2` — so PDO was handed `ATTR_AUTOCOMMIT => 2`,
  `ATTR_PREFETCH => 2` and `ATTR_TIMEOUT => false` instead. Consequences, in order of
  severity: `ATTR_EMULATE_PREPARES => false` never reached the driver, so on MySQL every
  query ran as an emulated prepare rather than a real server-side prepared statement;
  `ATTR_TIMEOUT => false` set a zero-second connect timeout; and the default fetch mode
  stayed at PDO's own `FETCH_BOTH`, so a `PDOStatement` returned by `DB::run()` yielded
  each row with every value duplicated — once under its column name and once under a
  numeric index. (`ATTR_ERRMODE` was the one casualty without visible effect: PHP 8
  already defaults to `ERRMODE_EXCEPTION`.) Fixed by merging with `array_replace()`, which
  preserves integer keys while keeping the original precedence — options passed to
  `DB::configure()` still override the base defaults.
- `Services\DB::useConnection()` registered the caller's `PDO` instance without applying
  any options at all, so a connection injected rather than constructed by `connect()` had
  the same `FETCH_BOTH` default. It now sets `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC` on
  the instance, so a statement from `DB::run()` reads identically whichever path opened
  the connection. Only the fetch mode is forced: `ERRMODE` is already `EXCEPTION` by
  default on PHP 8, and `ATTR_EMULATE_PREPARES` is a construction-time option that several
  drivers — SQLite among them — reject through `setAttribute()`.

  Both bugs were invisible to the existing tests because `DB::fetch()` and
  `DB::fetchAll()` pass `FETCH_ASSOC` explicitly on every call, which masked the
  connection's default entirely; only code reading the `PDOStatement` that `DB::run()`
  returns was affected. The new regression tests therefore assert on that statement and on
  the connection's attributes directly. **Behaviour change:** application code that read
  `DB::run()`'s statement by numeric index (`$row[0]`) rather than by column name now
  reads `null` — such code was relying on the bug. Reading by column name is unaffected.

### Documentation
- Retired the CalVer milestone naming convention in favour of semver. Releases were
  previously identified two ways at once: a semver package version (`1.0.0`, tagged and
  published) and a parallel CalVer milestone name (`26.07` — year 26, month 07) used for
  release identity and document filenames. The package version was always strict semver
  and is unchanged; only the milestone convention is retired, anchored on the equivalence
  **`26.07` shipped as `1.0.0`**. `ReleasePolicy.md` gains a *Release naming* section
  recording that equivalence, establishing that a release has exactly one name — its semver
  version — and specifying that versioned documents are named at full `MAJOR.MINOR.PATCH`
  precision while living documents carry no version in their filename.
- Renamed `resources/docs/ReleaseNotes_26.07.md` → `ReleaseNotes_1.0.0.md` and
  `GapAnalysis_BuildPlan_26.07.md` → `GapAnalysis_BuildPlan_1.0.0.md` (via `git mv`, so
  history follows), and updated all 26 references to those two filenames across 17 tracked
  files — `CLAUDE.md`'s source-of-truth list (2), eight `resources/docs/` documents (10,
  including Clarity's own `RepoMap.md` tree and `DDL.sql`'s two table citations), seven
  historical `CHANGELOG.md` entries (7), one integration-test docblock (1), and six
  `src/Middlewares/` class docblocks (6) that cite the
  specification by section (`Authentication`, `CORS`, `Csrf`, `Jsonify`, `RBAC`,
  `RateLimiter`). No code changed — the `src/` edits are comments only, so there is no
  API or behavioural impact and no semver consequence.
- Existing historical prose is deliberately preserved rather than rewritten: only
  references that would otherwise dangle were updated. `CHANGELOG.md`'s 1.0.0 entry still
  opens "Initial 26.07 release", and `PRD.md`, `Architecture.md` and the two renamed
  documents still discuss "26.07" scope in their body text, as written at the time. The two
  renamed documents each carry a provenance note under their heading recording the rename
  and the `26.07` = `1.0.0` equivalence, so a frozen specification headed `1.0.0` that
  discusses `26.07` throughout reads as history rather than contradiction.
- Known drift: `monad/skeleton` still carries `26.07` references in its `CHANGELOG.md`, its
  `RepoMap.md` tree, and its mirrored `CrossRepoContracts.md`. Per this document's
  *Repository authority* section the Clarity copy wins; the skeleton is synced separately,
  after this lands.

## [1.0.0] - 2026-07-24

Initial 26.07 release. `create-project monad/skeleton` produces a working
application: `php mitosis setup && php mitosis serve` renders the Home view, all 15
`mitosis` commands function, `php mitosis health` passes all five checks, and the full
test suite is green. Everything below shipped as part of this release — see the phase
history in this same file (and `resources/docs/GapAnalysis_BuildPlan_1.0.0.md`) for the
detailed build order and the real bugs caught and fixed along the way.

**Package renamed from `gaia/monad-clarity` to `monad/clarity`** (PHP namespace
`Gaia\Clarity\*` → `Monad\Clarity\*`) before this tag was pushed — the `gaia` vendor name
was already claimed on Packagist. No functional change; every class, method, and public
API signature is identical, only the vendor/namespace prefix moved.

### Fixed
- `make:controller`/`make:model`/`make:service` wrote to lowercase `app/controllers/`,
  `app/models/`, `app/services/`, while their own generated templates declare
  `namespace App\Controllers;`/`App\Models;`/`App\Services;` (capitalised). PSR-4
  resolves paths case-sensitively, so the mismatch worked by coincidence in local
  development on a case-insensitive filesystem (macOS, Windows) and silently failed to
  autoload on any case-sensitive one (Linux — most CI and production hosts). Found while
  running Phase 8's acceptance-gate smoke test of every `mitosis` command against a real
  skeleton checkout on a case-sensitive-adjacent setup. Fixed by capitalising all three
  target directories to match their templates' namespaces exactly; updated the three
  corresponding tests, which had been asserting the buggy (but internally self-consistent)
  lowercase path rather than validating actual PSR-4 compatibility. `RepoMap.md`'s tree
  diagram corrected to match, with a note on which skeleton directories are
  PSR-4-sensitive (`Controllers`/`Models`/`Services`/`Middlewares`) versus not
  (`routes`/`views`, neither autoloaded by namespace).

### Documentation
- `API_Contracts.md`'s `Middlewares\MetaTag` entry now documents its two ambient,
  app-owned dependencies: a global `APP` constant (`name`/`base_url` keys) and six
  `SEO_*` environment variables read directly via `getenv()`. Both were already real,
  pre-existing behaviour (`MetaTagTest.php` itself has defined `APP` manually since
  MetaTag's introduction) but undocumented anywhere outside that one test file. Surfaced
  while wiring `monad/skeleton`'s Phase 7 config/bootstrap.php: the skeleton's
  Home page 500'd with `Undefined constant APP` until this was traced down and the
  skeleton's own boot sequence restored the `define('APP', [...])` call. No Clarity code
  changed — `MetaTag`'s ambient-read design is intentional and app-owned per its own
  test's comment, not a bug to redesign into a `configure()` call.

### Added
- `Services\View::render()` gained an optional `int $status = 200` parameter, forwarded to
  the underlying `Response::htm($content, $status)`. Surfaced while wiring the skeleton
  repo's Phase 7 work: `Route::dispatch()`'s built-in 404 fallback needs to render a
  styled `Errors/404` view at actual HTTP status 404, and `View::render()` had no way to
  express a non-200 status — every rendered view, error pages included, came back 200.
  Additive, semver-minor. `View::render('Errors/404', status: 404)` is the intended call
  shape from an `app/routes/*.php` `Route::fallback(...)` registration.
- Phase 6: `Services\LLM` (ReleaseNotes §11) and its four provider adapters —
  `Services\LLMAdapters\{Anthropic,OpenAI,DeepSeek,Gemini}` — built in the Build Plan's
  shipping-priority order, not the ReleaseNotes' listing order. The ten-field contract
  (§11.3) splits cleanly across two immutable value objects in `Services\LLM\`:
  `LLMRequest` (model, messages, system instruction, temperature, max output tokens,
  timeout, an optional JSON-Schema `responseSchema` — "structured JSON response" is this
  field's presence, not a separate redundant boolean) and `LLMResponse` (provider, model
  echoed back, content, usage, provider request id, plus the full raw decoded body as an
  escape hatch). `LLMRequest` validates at construction (non-empty model, at least one
  well-formed message, temperature 0.0–2.0, positive token/timeout counts) so a malformed
  request never reaches the network.
  **Dispatch mechanism was a genuine architectural fork, confirmed with Marshal via
  AskUserQuestion before writing any adapter** — this is a semver-frozen surface once
  shipped, same significance as Authentication's user-resolver decision last phase.
  Chose construct-the-adapter (`new LLMAdapters\Anthropic(apiKey: ..., httpClient: ...)`,
  each adapter constructed directly with its own credentials) over a static facade with
  runtime provider dispatch and a global credential registry — the latter would have been
  the only static-global-state pattern among every provider-pluggable component built
  this release (Files' S3 client and Cache's Redis handle are both instance-based), and
  LLM has no natural one-per-application-lifecycle instance the way DB/Session/Route do.
  `provider` is consequently response provenance (which adapter actually served this),
  not a dispatch key. `Services\LLM` itself is a thin abstract base holding only what's
  genuinely shared across all four adapters — response-status and JSON-body-decoding
  helpers — not a rigid template method, since each provider's translation differs enough
  (Anthropic's `system` is a top-level field; OpenAI/DeepSeek/Gemini fold it into the
  message list or a `systemInstruction` object; Gemini's assistant role is "model", not
  "assistant") that forcing a shared shape would fight the translation rather than help
  it, per Architecture.md §7's own rationale for the one-file-per-adapter split.
  Structured JSON output (§11.3.8) is where that split earns its keep — each provider's
  mechanism is genuinely different: OpenAI's `response_format: json_schema` and Gemini's
  `responseSchema`/`responseMimeType` are both server-enforced schema-constrained
  decoding; Anthropic has no such mode, so structured output is obtained via Anthropic's
  own documented pattern of forcing a synthetic tool whose `input_schema` is the caller's
  schema and reading the resulting `tool_use` block back out; DeepSeek only offers
  `response_format: json_object` ("valid JSON, no schema enforcement"), so its adapter
  additionally appends the schema as an explicit instruction to the system message,
  best-effort rather than guaranteed.
  Tier 4 per TestingStrategy.md: every adapter test mocks `HttpClient` via a shared
  `FakeHttpClient` test fixture (`resources/tests/Services/LLMAdapters/FakeHttpClient.php`)
  — no live provider API calls. **These 44 adapter/value-object tests prove internal
  consistency only** (that each adapter's request-building and response-parsing agree
  with each other), not that the wire formats match the real, live provider APIs — an
  inherent limit of the no-live-calls policy, not a gap in the tests. Flagged in code as
  the top item for a live smoke test before production reliance, specifically OpenAI's
  `max_tokens` parameter (some newer OpenAI model families reject it in favour of
  `max_completion_tokens`, and this couldn't be verified without a live key).
  **Also fixed a real bug in `HttpClient` (Phase 2, previously shipped) surfaced while
  wiring the adapters' per-request timeout:** the new `withTimeoutSeconds(int): static`
  method (LLM's `timeoutSeconds` field is per-request; `HttpClient`'s timeout was
  previously construction-time only) initially reconstructed via `new static(...)`,
  passing only `HttpClient`'s own four constructor parameters — which silently drops any
  state a subclass adds, exactly the shape the `FakeHttpClient` test fixture needed to
  carry (its canned responder). Confirmed empirically before fixing. Changed to clone the
  instance and mutate the one now-non-readonly `$timeoutSeconds` property instead — clone
  preserves subclass-added properties automatically, since assigning a value to a
  readonly property is only barred, not copying one via clone. Regression tests added
  directly to `HttpClientTest` (a live-timeout-actually-changes test against the local
  fixture server, and a subclass-state-preservation test), not just exercised indirectly
  through the adapters. Additive, semver-minor.
  Deliberately excludes (§11.4): agents, tool orchestration, vector databases, memory,
  prompt pipelines, automatic cross-provider retries.
- Phase 5, part 6: `Middlewares\Jsonify` (ReleaseNotes §31). Parses a JSON request body
  into `Request`'s separate JSON data bag before the controller sees it, for any
  body-carrying method (POST/PUT/PATCH/DELETE, §31.2.4), not just POST. Uses the exact
  same `json_decode()` flags/defaults `Request`'s own lazy-parsing path does
  (`JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING`, associative arrays, a 512-deep default)
  so `Request::json()` behaves identically whether or not Jsonify ran
  (`CrossRepoContracts.md` §6). Configurable: `requireJsonContentType` (415 when off-spec,
  §31.2.13), `requireObjectTopLevel` (400 unless the body is a `{...}`, §31.2.3),
  `maxBodyBytes` (400 over limit), `maxDepth`. Media-type matching accepts
  `application/json`, the `charset` parameter, and any `+json` vendor suffix
  (`application/vnd.api+json`), case-insensitively (media types are case-insensitive per
  RFC 9110 §8.3.1 — an initial version compared the raw header verbatim, which would have
  415'd a conforming client that sent `Application/JSON`). Not `final`, extended by
  `app/middlewares/` per the same §5 contract as the rest of this phase;
  `badRequestResponse()`/`unsupportedMediaTypeResponse()` are `protected` extension
  points. 18 tests.
  **Caught a real bug this exposed in `Request` (Phase 2, previously shipped):**
  `$decodedJson` was typed `?array`, so any request whose body was a *valid* top-level
  JSON scalar (`"hello"`, `42`, `false` — all legal per §31.2.1-2, and per `Request::json()`'s
  own docblock) threw a `TypeError` on assignment inside `decodeJson()`, rather than
  returning the scalar. Confirmed empirically before fixing. Widened `$decodedJson` and
  the `$jsonBag` constructor param to `mixed`, and added a separate `hasJsonBag` flag so a
  literal JSON `null` body (a valid bag Jsonify might set) is distinguishable from
  "Jsonify never ran" — a bare `$jsonBag !== null` check would have collapsed those two
  cases. Also added `Request::rawBody()` (previously private state with no accessor) so
  Jsonify can inspect the exact captured body for its own media-type/size checks without
  re-reading `php://input`, which isn't reliably re-readable across every SAPI. 6
  regression tests added to `RequestTest`.
  **Also retrofitted the two Phase 5 event-wiring items the Build Plan calls out as
  outstanding once their owning services exist:** `Services\Files::store()` now dispatches
  `Event::FILE_UPLOADED` with the same `{path, mimeType, size, public}` shape it returns,
  and `Services\Migration::migrate()` dispatches `Event::MIGRATION_COMPLETED` (payload:
  `{migration: <name>}`) once per newly-applied migration file, immediately after each is
  recorded in `clarity_migrations`. Both event constants already existed on `Event`
  (§27.2.5-6) but nothing dispatched them until now.
- Phase 5, part 5: `Middlewares\CORS` (ReleaseNotes §30). CORS is browser-enforced, not a
  server-side authorization boundary: a non-preflight request from a disallowed origin
  still reaches the controller (curl/mobile/server-to-server callers send no meaningful
  Origin at all, and CORS was never meant to gate them) but gets no `Access-Control-*`
  headers, so a browser blocks client-side JS from reading the response. Rejection
  happens where it actually matters — an `OPTIONS` preflight, whose entire purpose is to
  ask permission, gets an explicit 403 for a disallowed origin rather than ever reaching
  the controller (§30.2.10). Wildcard origin (`*`) is spec-correctly refused to ever pair
  with `supportsCredentials: true` (the CORS spec forbids the combination) — with
  credentials on, `*` in `$allowedOrigins` simply never matches, so every origin needs
  explicit listing. `Access-Control-Expose-Headers` only appears when configured.
  Route-level override and per-environment config (§30.2.8-9) need no dedicated API:
  every option is plain constructor config with no global state, so a differently-configured
  instance per route/group, or per-environment at app boot, is just a second `new CORS(...)`.
  Not `final`, extended by `app/middlewares/`; `isAllowedOrigin()`/`rejectionResponse()`
  are `protected` extension points. 17 tests.
  **`Vary: Origin` (§30.2.11) was initially only added on the allowed-origin path.** A
  request from a disallowed origin (or a rejected preflight) got a response with no ACAO
  *and* no `Vary`, which a shared cache could store and then wrongly replay to a different,
  actually-allowed origin — the standard CORS cache-poisoning gap. Fixed so `Vary: Origin`
  is added on every path where the response could plausibly differ by origin — allowed,
  disallowed, and rejected-preflight alike — merging into any existing `Vary` value rather
  than overwriting it. The one case that still skips it deliberately: a static
  allow-all config (`allowedOrigins: ['*']` with credentials off) always emits the
  identical `Access-Control-Allow-Origin: *` no matter the request's Origin, so there is
  nothing for a cache to vary on.
- Phase 5, part 4: `Middlewares\RBAC` (ReleaseNotes §16). Same split as Authentication:
  Clarity owns the permission *check*, the app owns the role/permission *data* — no new
  schema. `$permissionsForUser` (duck-typed callable) is expected to already union
  user→role→permission and user→direct-permission (§16.2.1–2) into one flat set; RBAC
  doesn't need to know which a given permission came from. `can()`/`canAny()`/`canAll()`
  satisfy "service-level checks" (§16.2.5) directly as plain public methods.
  `roleHasPermission()` (§16.2.3, optional `$permissionsForRole`) checks a role
  independent of any specific user. `guard()` (§16.2.4 — route guards) returns a closure
  matching Route's middleware signature rather than a class-string, so it can close over
  its own config directly.
  **Caught a real integration bug this exposed in Route** (Phase 2, previously shipped):
  Route's middleware pipeline was typed `string` end-to-end (`middleware(string|array)`,
  the internal reduce callback's `string $middlewareName` param), so registering a
  closure — exactly what `guard()` returns — threw a `TypeError` at dispatch, not at
  registration, meaning the failure would only surface when the guarded route was
  actually hit. Confirmed the crash empirically before fixing it. Widened Route's
  middleware type to `string|callable` throughout (route table shape, `middleware()`,
  `group()`'s attributes, the pipeline reducer) — additive/semver-minor, and it makes
  *any* closure or invokable-object middleware work, not just RBAC's. While widening,
  replaced the `(array) $middleware` normalisation with an explicit `is_array(...) ?
  ... : [...]` check: casting a Closure to array happens to wrap it as a single-element
  list, but casting a plain invokable object (anything with `__invoke()` that isn't a
  Closure) instead extracts its properties — silently producing an empty array for an
  object with none, which would have dropped that middleware entirely rather than
  registering it. Added a test that runs `RBAC::guard()` through `Route::dispatch()`
  itself (not just a direct closure call) so this class of gap can't reappear unnoticed.
  Not `final`, extended by `app/middlewares/` per the same §5 contract as the other four
  middlewares this phase. 14 tests (12 for RBAC itself, 2 exercising the real Route
  pipeline).
- Phase 5, part 3: `Middlewares\Authentication` (ReleaseNotes §15 — 16 requirements, the
  single largest and highest-exposure item in the release). Clarity owns the
  authentication *mechanism*; the app owns the user *store*. Every requirement composes
  primitives already built rather than introducing new ones: password hashing/
  verification/rehash-detection is `Utils\Hash` directly (no separate "password service"
  class — Hash already covers this in full); login session regeneration and remember-me
  are both `Services\Session` (a remember-me token is a long-lived Session row, not a new
  table); login throttling is `Middlewares\RateLimiter`, required rather than optional
  per §28.2; authentication events go through `Services\Event`; email verification and
  password reset are stateless, purpose-tagged HMAC tokens (`Utils\HMAC`), the same
  pattern as Csrf's session-less path — no new schema for either. Google SSO uses the
  authorization-code flow over `Services\HttpClient`, verified via Google's own
  `tokeninfo` endpoint (Google performs the signature verification; this class still
  checks audience/issuer/expiry itself) rather than hand-rolling JWT/JWKS or adding a new
  dependency.
  **The pluggable user resolver (§15.2.15) is the one genuinely new, frozen surface** —
  duck-typed callables (`findByCredential`/`findById`, each returning
  `array{id, passwordHash, locked, emailVerifiedAt}|null`), not a formal interface,
  matching how Migration/Files/Cache already handle app-provided shapes in this codebase.
  Confirmed with Marshal via AskUserQuestion before implementation, since CrossRepoContracts
  §5 makes this extension surface semver-frozen once shipped. Both callables are
  read-only: Authentication never writes to the app's user table. `Event::USER_REGISTERED`
  is consequently app-fired, not Authentication-fired — user creation is app policy, same
  as the resolver design implies; noting this explicitly since the Build Plan's phrasing
  ("wire user registered here") could otherwise read as a dropped requirement rather than
  the deliberate consequence of the approved resolver design.
  Not `final`, extended by `app/middlewares/` per the same §5 contract as Csrf/RateLimiter.
  Three real security defects found and fixed before this was considered done, each
  driven by a specific adversarial test rather than inspection alone:
  - **User-enumeration timing oracle.** `attempt()`'s original `$user === null ||
    !Hash::verify(...)` short-circuited before ever calling `Hash::verify()` for an
    unknown identifier, while a known identifier with a wrong password paid the full
    Argon2id cost — a measurable, textbook timing side-channel for enumerating which
    accounts exist. Fixed by always calling `Hash::verify()` exactly once, against the
    real hash if found or a fixed lazily-computed dummy hash otherwise, so both paths pay
    identical KDF cost.
  - **Account lock bypassable via remember-me.** `attempt()` correctly rejected a locked
    account; `resumeFromRememberToken()` re-established a session from a valid
    remember-me token without ever re-checking lock state — an account locked after the
    token was issued could still resume a full session. Fixed by re-resolving the user
    via `findById()` and rejecting a locked user before rotating/consuming the token.
    Then generalized: `login()`, the shared primitive every session-granting path
    (credential login, remember-me, and Google SSO / anything else built on top) routes
    through, now enforces the same lock check itself rather than trusting each caller to
    have checked first — the same invariant-enforced-at-one-entry-point-violated-at-
    another shape the remember-me bug was a specific instance of.
  - **A test named for TTL expiry that didn't test it.** `EMAIL_VERIFICATION_TTL_SECONDS`/
    `PASSWORD_RESET_TTL_SECONDS` were hardcoded, so the original test substituted
    cross-purpose-token rejection instead — leaving the actual expiry branch on a
    security-sensitive control completely untested behind a passing, misleadingly-named
    test. Made both TTLs constructor-injectable (matching Csrf's own TTL, injectable for
    exactly this reason) and added real `-1`-TTL expiry tests for both token types.
  Also added to `Services\Session` in support of this: `assignUser()` (promotes a guest
  session to authenticated, or the reverse, without losing its id/payload — the write
  Authentication needed that Session didn't yet expose) and `renew()` (pushes a
  session's expiry back to a fresh full lifetime — a promoted guest session that started
  seconds from expiring no longer leaves the newly-authenticated session seconds from
  expiring too). `start()` also gained an optional per-call lifetime override, needed for
  remember-me sessions (30 days) to coexist with the regular globally-configured session
  lifetime without reconfiguring Session around each call.
  35 tests, including a fixture Google OAuth server (`resources/tests/fixtures/
  google-oauth-server.php`, PHP built-in server, same pattern as HttpClientTest's own
  fixture) driving every verification-failure scenario — wrong audience, wrong issuer,
  expired token, failed exchange, missing id_token — by the authorization `code` sent, so
  Google's real infrastructure is never touched.
- Phase 5, part 2: `Middlewares\RateLimiter` (ReleaseNotes §28). Fixed-window counter
  backed by `Services\Cache` — works with any of its three drivers, so the limit holds
  across a multi-node deployment whenever Cache is DB- or Redis-backed. Required call
  sites aren't all full-request middleware: login/password-reset rate-limit a specific
  identifier (an email), not a whole route, so `attempt(string $key): bool` is public and
  directly callable from Authentication's login flow, independent of `__invoke()`'s
  per-request pipeline use for public API/LLM/webhook routes. `resolveKey()` (defaults to
  the caller's IP) and `rejectionResponse()` (429 + `Retry-After`) are `protected`
  extension points per the same non-`final` contract as Csrf.
  Cache keys are SHA-256-hashed before use rather than concatenated raw — a raw IPv6
  address contains `:`, one of PSR-16's reserved key characters, which would otherwise
  throw on the exact input type this middleware exists to rate-limit.
  Documented rather than silently accepted: `hit()` is read-then-write (PSR-16 has no
  atomic increment), so concurrent requests against the same key can each read the same
  count and all pass — a deterrent, not a hard guarantee, worth calling out explicitly
  since its highest-stakes consumer is login throttling. Fixed-window boundary bursts
  (up to 2x the limit straddling a window edge) are the same kind of accepted, documented
  gap; closing either needs a different algorithm §28 doesn't ask for. 12 tests, including
  one that would fail loudly (a thrown `CacheInvalidArgumentException`) if the hashing
  fix above were reverted.
- Phase 5, part 1: `Services\Session` and `Middlewares\Csrf`.
  `Services\Session` is a full rewrite of the DB-backed session store (`sessions` table,
  DDL.sql) as a static facade matching `DB`/`Route`/`View`'s convention. Fixed a real bug
  in the code it replaces: the legacy `start()` never populated `expire_at`, which is
  `NOT NULL` in the frozen DDL — every insert would have violated that constraint against
  a real MySQL server (SQLite is more permissive, which is exactly why the bug went
  unnoticed). `resolve()` treats an expired session, a revoked one, and a token that
  never existed identically (null) — the caller cannot distinguish why, by design.
  `regenerate()` rotates a session's token in place (anti-fixation, e.g. on login) while
  preserving its id/user_id/payload. `revoke()` marks a row invalid without deleting it
  (audit trail survives); `destroy()` hard-deletes; `purgeExpired()` is a maintenance
  operation for a scheduled task, not the request path. Deliberately does not touch
  superglobals, cookies, or the HTTP layer — `start()`/`regenerate()` return a plaintext
  token; delivering it as the `mid` cookie (`Session::COOKIE_NAME`) on the outgoing
  Response is the caller's job (Authentication, Csrf) — this keeps Session a pure,
  independently testable data layer. 12 tests, adversarial rather than happy-path:
  expired rejection, revoked rejection, guest (null `user_id`) sessions, digest lookup,
  regeneration invalidating the prior token, purge counting exactly the rows it should.
  `Middlewares\Csrf` (ReleaseNotes §13) is the first of six new pipeline middlewares this
  phase — `__invoke(Request, callable $next): Response`, matching Route's existing
  pipeline contract. Session-backed requests store the token in the session payload
  (rotated via `Session::write()`); session-less requests (a public/anonymous form) get
  an HMAC-signed `{random}.{timestamp}.{hmac}` token (`Utils\HMAC`, `Utils\ConstantTime`).
  Not `final` — per `CrossRepoContracts.md` §5, Clarity middlewares are designed for
  `app/middlewares/` subclasses with a zero-argument constructor (Route resolves a string
  middleware via `new $class()`); `requiresValidation()`/`isExcluded()`/
  `originIsTrusted()`/`reject()` are `protected` extension points, deliberately chosen to
  expose configuration behavior without touching the token-comparison internals.
  **Honest scoping, not a shortcut**: the session-less HMAC token proves the token was
  minted by this app and hasn't exceeded its TTL, but is NOT bound to any browser/cookie
  — a token harvested from the attacker's own visit is validly signed and would replay
  successfully if Origin/Referer were silently permissive. A true signed-double-submit-
  cookie scheme would close this independent of Origin/Referer, but requires
  request-scoped coordination between this middleware and whatever calls `tokenFor()`
  from a view (a `Response::withCookie()` API doesn't exist yet, deliberately deferred
  rather than half-built alongside this). So for the session-less path specifically, the
  Origin/Referer check is the actual line of defense, and — unlike the session-backed
  path, which has a server-stored secret to fall back on — at least one of Origin/Referer
  is now *required* to be present for a session-less request; absent both, the request
  is rejected rather than allowed through on silence. Also fixed a concrete bug caught by
  testing against `mitosis serve`'s own default port: comparing `Origin` via
  `parse_url(..., PHP_URL_HOST)` against the raw `Host` header silently drops the port,
  so `http://127.0.0.1:8000` was being compared against `127.0.0.1` and rejected as
  cross-origin on the single most common local-dev scenario. Fixed by comparing
  host:port authority on both sides. 18 tests, including both of the above.
  Legacy `Services\CsrfService` (wrong namespace, called APIs that no longer exist on the
  rewritten `Session`/`Mediator`/`Request`) removed — fully superseded.
- Phase 4 complete: the `mitosis` CLI. `Services\Console::run(array $argv): int` is the
  frozen kernel contract (`CrossRepoContracts.md` §2–3) — argv parsing (via the new
  `Console\Arguments` value object), built-in command registry, `Console::register(string
  $name, callable|string $handler)` for application-defined commands wired through
  `app/routes/cli.php` (loaded, if configured via `Console::configure()`, on every
  `run()` before dispatch — `config/bootstrap.php`'s job, since the frozen `mitosis` stub
  calls `run($argv)` with no room for extra arguments), `help`/unknown-command output,
  and styled `success()`/`error()`/`info()` output helpers. `Console\Arguments`'s public
  methods (`argument()`/`allArguments()`/`option()`/`hasOption()`/`rawTokens()`) are
  themselves part of that frozen contract — every command, built-in or app-registered,
  receives one — even though the 15 command classes under `Console\*` are free to
  reorganise (`RepoMap.md`'s "Key structural notes").
  All 15 stable command names (`CrossRepoContracts.md` §3) are implemented: four
  `make:*` generators (`make:controller`/`make:model`/`make:service` write
  `app/{controllers,models,services}/{Name}.php` from a template; `make:migration` writes
  a timestamped `database/migrations/{YmdHis}_{slug}.php` returning an anonymous
  up()/down() object matching what `Services\Migration::migrate()` expects); five
  data-layer wrappers (`migrate`/`migrate:status`/`migrate:rollback`/`db:seed`/
  `db:execute`, thin pass-throughs to Phase 3's `Services\Migration`); `setup` (creates
  the two setup-owned tables from `DDL.sql` — see below); `health` (the deployment
  acceptance gate, `DeploymentTopology.md` §5: configuration, DB connectivity, writable
  storage, migration status, PHP extensions — exits non-zero if any check fails); `serve`
  (PHP's built-in server on `127.0.0.1:8000` by default, rooted at `public/` with
  `public/router.php` as front controller if present — a development convenience only,
  never production); `test` (delegates to the project's own `vendor/bin/phpunit`, every
  argument passed through raw via `rawTokens()` rather than `Console`'s own
  positional/option parsing — `--filter=Foo` must reach phpunit unchanged, not be
  swallowed as a Console option); `cache:clear` (empties the file cache driver's
  directory only — a database/Redis-backed `Cache` is intentionally left untouched,
  since the command has no way to know which driver an application is configured for,
  and says so in its own output rather than silently no-op'ing while claiming success);
  `logs:clear` (truncates every `*.log*` file under `storage/logs` to empty, without
  deleting the files). `migrate:status` always exits 0, even with pending migrations —
  it's a purely informational report; `health` is the one documented deployment gate
  (`DeploymentTopology.md` §5), and having `migrate:status` double as a second gate would
  make `migrate:status && …` fail unpredictably in scripts for a command whose job is to
  report, not judge.
  `setup`'s `sessionsBlueprint()`/`cachesBlueprint()` are the single canonical definition
  of the two frozen tables — `SchemaTest`'s cross-dialect DDL-shape assertions now
  exercise these same closures instead of a second, hand-maintained copy that could
  silently drift from what `setup` actually creates. The `sessions.id` column's
  `DEFAULT (uuid())` is MySQL-only syntax with no SQLite equivalent and no
  version-independent PostgreSQL one; since application code always goes through
  `DB::insert()` (which generates the UUID PHP-side regardless, per `Architecture.md`
  §9), `setup` applies that default only on the MySQL dialect and omits it elsewhere
  rather than papering over the gap.
  `serve` and `test` both split command assembly (`commandLine(): string`, pure and
  fully tested) from execution (`__invoke()`, a thin `passthru()` wrapper) — `passthru()`
  blocks until the spawned process exits, so a test that invoked either command for real
  would either hang forever (`serve`, until its dev server is killed) or recursively
  re-run this very suite from inside itself (`test`, which wraps the exact `phpunit`
  binary this suite runs under). Tests exercise `commandLine()` only; `__invoke()` is
  covered only for its early-exit failure path (missing `vendor/bin/phpunit`).
  A broken `app/routes/cli.php` (a syntax/runtime error in an app-registered command
  file) is caught by `run()` and reported through the same `error()` output every other
  command failure uses, rather than an uncaught exception with a raw stack trace — CLI
  output is user-facing product surface (CLAUDE.md).
  56 new tests (kernel dispatch, `Arguments`, all 15 commands) using temp
  filesystem/in-memory-SQLite fixtures rather than a real project, per
  `TestingStrategy.md` Tier 5.
- `Services\Files` catch-up (Phase 2's own text never listed it, though Phase 5's text
  references "retrofit Phase 2's Files" — a gap in the Build Plan document itself; done
  now before Phase 4). Rewritten as a pure storage service: `store()`/`storeMultiple()`
  take a `Psr\Http\Message\UploadedFileInterface` (matching `Request::file()`'s return
  type from Phase 2) and return `['path','mimeType','size','public']`. MIME type is
  always detected from file content (`ext-fileinfo`), never the client-supplied
  `Content-Type` — an uploaded file must pass both the extension allowlist and a
  content-sniffed MIME type consistent with that extension. Filesystem adapter (default,
  `moveTo()` — upload-aware, atomic) and S3 adapter (duck-typed against
  `Aws\S3\S3Client`'s real `putObject`/`deleteObject`/`doesObjectExist` shapes, no SDK
  dependency). 17 tests.
  **Dropped the database coupling entirely**: the legacy class had its own
  `files`/`unlinkFileByParentId()`/`getFileListByParentId()` tied to a specific
  `parent_id`/`is_primary`/`sequence` schema — that table isn't in `DDL.sql` or owned by
  any Clarity document; it was leftover business modelling from a specific prior
  application, same shape of issue as `DB`'s hardcoded connection-context names. Per
  `API_Contracts.md`'s own one-line description ("storage adapters... deletion,
  public/private visibility" — no database mention at all), Files is storage-only; an
  application's own metadata table, with whatever columns its domain needs, is its own
  concern. Also fixed a real correctness bug in the dropped code: safe filenames were
  generated via `sha1($originalFilename)`, meaning two uploads of a same-named file
  collided and silently overwrote each other; replaced with `random_bytes`-based names.
- `ext-fileinfo` added to `composer.json` `require` and CI's extension list;
  `DeploymentTopology.md` §1 updated to document it (was missing even though
  content-based MIME detection has always been a §19 requirement).
- Phase 3 (data layer, part 3 — Phase 3 complete): `Services\Cache` — PSR-16
  (`Psr\SimpleCache\CacheInterface`), three drivers in one class bound at construction
  (`Cache::DRIVER_FILE`/`DRIVER_DATABASE`/`DRIVER_REDIS`), per `ReleaseNotes_1.0.0.md`
  §26. Full get/set/delete/clear/has/getMultiple/setMultiple/deleteMultiple surface.
  TTL accepts `null` (never expires, per `DDL.sql`'s own comment: "expires_at NULL =
  never expires"), `int` seconds, or `DateInterval`. Cache keys containing a PSR-16
  reserved character (`{}()/\@:`) or empty throw `CacheInvalidArgumentException`
  (implements `Psr\SimpleCache\InvalidArgumentException`, per spec). The database
  driver enforces Architecture.md §9's rule directly: `key_hash` is only an index
  shortcut, and every read compares the row's stored `cache_key` against the requested
  key, treating any mismatch as a miss. The Redis driver accepts any object exposing
  get/set/setex/del/keys rather than being hard-typed to ext-redis's `Redis` class —
  DeploymentTopology.md §1 keeps that extension optional, and this keeps Cache
  loadable and the Redis driver *testable* (via a plain fake) without it. 40 tests
  across all three drivers via a shared data provider, including a constructed
  cache_key/key_hash-mismatch row (a real SHA-256 collision can't be produced for a
  test) proving the "never trust the hash alone" rule actually governs reads rather
  than passing vacuously.
- `psr/simple-cache` added to `composer.json` `require` (PSR-16 compliance).
- Phase 3 (data layer, part 2): `Services\Migration` — orchestrates migration files
  (`GapAnalysis_BuildPlan_1.0.0.md` §12; create/drop database/table/index are Schema's
  job, used directly from a migration's `up()`/`down()`). A migration file returns an
  object with `up()`/`down()`; applied migrations are tracked in `clarity_migrations`
  (not one of the two setup-owned tables in `CrossRepoContracts.md` §8 — internal
  bookkeeping, free to change). `migrate()`/`rollback(steps)`/`status()`/`runSqlScript()`/
  `runSeed()`/`exportDdl()`. Export reproduces the live schema as idempotent
  `CREATE TABLE IF NOT EXISTS` statements on SQLite and MySQL (both expose the original
  DDL text natively); PostgreSQL has no such facility, so its export reconstructs columns
  from `information_schema` only — primary keys/unique constraints/indexes are NOT
  captured, documented as a known limitation rather than silently incomplete. 11 tests,
  including exporting then re-running the export against the same already-migrated
  database to prove idempotency (§12.8's actual requirement).
  Two real bugs caught before landing: `runSqlScript()` called a `splitStatements()`
  helper that was never written (straightforward miss, caught immediately by the test);
  more substantively, SQLite's `sqlite_master.sql` does **not** preserve the `IF NOT
  EXISTS` clause from the original `CREATE TABLE` statement (it stores canonical
  structure, not literal submitted DDL) — re-running the "idempotent" SQLite export
  against its own source database threw "table already exists" until `IF NOT EXISTS`
  was explicitly re-injected, the same fix already needed for MySQL's `SHOW CREATE TABLE`.
- Phase 3 (data layer, part 1): `Services\Schema` — PDO dialect abstraction over MySQL
  (default), PostgreSQL, and SQLite (`GapAnalysis_BuildPlan_1.0.0.md` §10). `Blueprint`
  (`Services\Schema\Blueprint`) builds a dialect-agnostic column/key description;
  `id()`/`autoIncrementId()` give UUID-default primary keys with the configurable integer
  option per `Architecture.md` §9. `createTable`/`alterTable`/`dropTable`/`dropColumn`/
  `createIndex`/`dropIndex`/`createDatabase`/`dropDatabase`/`hasTable`/`hasColumn`.
  Documented, deliberate dialect gaps rather than silent degradation: `datetime(...,
  autoUpdate: true)` (MySQL `ON UPDATE CURRENT_TIMESTAMP`) has no PostgreSQL/SQLite
  equivalent without a trigger, which Schema does not generate; SQLite has no
  CREATE/DROP DATABASE; PostgreSQL's `CREATE DATABASE` has no `IF NOT EXISTS`. 14 tests,
  including reproducing the frozen `sessions`/`caches` DDL (`DDL.sql`, `CrossRepoContracts.md`
  §8) from the same `Blueprint` definition on both MySQL (compiled-SQL assertions, via
  reflection on the pure compiler — no MySQL server in CI) and SQLite (executed for real).
  A real bug this caught: `hasTable()`/`hasColumn()` left their probe `PDOStatement`'s
  cursor open, which then made SQLite report "table is locked" on a subsequent DDL
  statement against the same table — fixed with explicit `closeCursor()`.
- `ext-pdo`, `ext-pdo_mysql` added to `composer.json` `require` (DeploymentTopology.md §1:
  pdo_mysql is the required default driver); `ext-pdo_sqlite` added to `require-dev` (used
  only by Clarity's own test suite, never required to consume the library); `ext-pdo_pgsql`,
  `ext-redis` documented under `suggest`. CI's PHP extension list updated to match.
- Phase 1 (foundations): the seven `Monad\Clarity\Utils` security helpers per
  `GapAnalysis_BuildPlan_1.0.0.md` §29 —
  `ConstantTime` (timing-safe string comparison via `hash_equals`),
  `HMAC` (sign/verify, `hash_hmac_algos()`-validated algorithm),
  `CryptographicToken` (`random_bytes`-backed hex/base64url token generation),
  `Hash` (password hashing — Argon2id where the runtime supports it, bcrypt fallback),
  `Encryption` (AES-256-GCM at-rest encryption; IV+tag+ciphertext bundled, authenticated,
  tamper-evident),
  `SignedURL` (HMAC-signed, expiring URLs — expiry is part of the signed payload, params
  canonicalized before signing so query-string order can't be forged or matter),
  `Redactor` (recursive, case/separator-insensitive secret masking for log lines).
- 49 PHPUnit tests across all seven classes (`resources/tests/Utils/`), including
  adversarial cases per `TestingStrategy.md` Tier 1: tampered ciphertext/tag/IV, expired
  and forged signed URLs, wrong-key/tampered HMAC verification, rehash-on-cost-change for
  `Hash`, and a regression guard for `ConstantTime` against a naive early-exit comparator.
- `ext-openssl` added to `composer.json` `require` (used by `Utils\Encryption`).
- Phase 1 (foundations, continued): `Services\Event` — tiny synchronous dispatcher with six
  stable built-in event names (`login.success`, `login.failed`, `payment.completed` (reserved
  until Checkout ships), `user.registered`, `file.uploaded`, `migration.completed`) and
  `listen()`/`dispatch()`/`hasListeners()`/`forget()`; not restricted to the built-ins,
  per `API_Contracts.md`. 7 tests.
- `Middlewares\Logger` — PSR-3 compliant (`Psr\Log\AbstractLogger`), one instance per
  destination file. Covers all 11 §14 requirements: log levels, context arrays with `{placeholder}`
  interpolation, `request_id`/`user_id` promoted to top-level fields, channel label,
  timezone-aware ISO-8601 timestamps, size-based rotation, `Utils\Redactor` redaction of
  context values, optional JSON-line output, and structured exception description when
  `context['exception']` is a `Throwable`. 10 tests.
- `Services\HttpClient` — cURL-backed, PSR-18 compliant (`Psr\Http\Client\ClientInterface`)
  directly (not bridged — see `Architecture.md` §6 Decision #2), using `nyholm/psr7` for
  concrete PSR-7 Request/Response objects. Ergonomic `get`/`post`/`put`/`patch`/`delete`/
  `postJson` helpers on top of `sendRequest()`. Throws `HttpClientException` (implements
  `Psr\Http\Client\NetworkExceptionInterface`) on transport-level failure. 9 tests against a
  local PHP built-in server fixture (`resources/tests/fixtures/http-echo-server.php`) — no
  dependency on the real internet or a third-party service.
- `psr/log`, `psr/http-client`, `psr/http-message`, `psr/http-factory`, `nyholm/psr7` added
  to `composer.json` `require` (PSR-3/PSR-18 compliance, per `Architecture.md` §6).
  `ext-curl` added (used by `Services\HttpClient`). `CrossRepoContracts.md` §1 updated to
  match.
- Phase 2 (HTTP core): `Services\Request` — instance-based, full accessor API
  (`method`/`path`/`query`/`input`/`json` with dot-notation/`header`/`cookie`/`file`/`ip`/
  `userAgent`/`all`), PSR-7 interop via `toPsr7()`/`fromPsr7()` (bridged, not adopted, per
  `Architecture.md` §6). `json()` lazy-parses the raw body per `CrossRepoContracts.md` §6's
  "Jsonify did not run" branch; `withJsonBag()` lets a future Jsonify middleware supply the
  pre-parsed bag instead. Input is stored raw — no blanket escaping at parse time. 18 tests.
- `Services\Response` — static constructors (`json`/`htm`/`text`/`download`/`redirect`/
  `noContent`/`stream`) each returning a value object; nothing is echoed or exits until
  `send()`. `json()` encodes data as-is (no HTML-escaping — the legacy code's escape-then-
  encode was double/wrong-context escaping). PSR-7 interop via `toPsr7()`. 16 tests.
- `Services\Route` — registration (`get`/`post`/`put`/`patch`/`delete`/`options`/`group`/
  `fallback`) now builds a table that `dispatch(Request): Response` matches against once,
  which is what makes a real 404-vs-405 distinction possible (§22.2) — the previous
  match-and-call-immediately design structurally couldn't tell "no route matched this path"
  from "a route matched, wrong method." Named/typed (`{id:int}`, `{slug:alpha}`, `{id:uuid}`)/
  optional (`{name?}`) parameters, `where()` constraints, nested group prefix+middleware
  merging, and a middleware pipeline (`__invoke(Request, callable $next): Response`).
  Controller actions receive route parameters positionally, then `Request` last; return
  value must be a `Response` or array (auto-converted to JSON, §21.3). Route model binding
  intentionally not built — explicitly optional per `API_Contracts.md`. 16 tests.
- `Services\View` — fixed 6-step pipeline (§24.3): resolve, merge shared+local data, run
  composers, render, apply layout, return `Response`. A view opts into a layout explicitly
  (`$layout = '...'` in the template, or `render()`'s `$data['layout']`) — no implicit
  variable injection (§24.4); `View::configure(string $basePath)` replaces the legacy
  pattern of reading an ambient `PATH[]` global. 10 tests.
- `Services\Mediator` — registers PHP's error/exception/shutdown handlers. Development
  renderer covers all 8 §18 elements (class, message, file/line, source excerpt, ordered
  stack frames, request ID, request summary, previous-exception chain); production renderer
  hides internals, returns HTTP 500, logs the full exception via a PSR-3 logger, and returns
  an incident ID. Stays a static facade (`abstract class`, matching `Route`/`View`/`DB`) so
  `Mediator::handleException($e)` keeps working from `DB.php`/`Session.php`'s existing,
  not-yet-migrated call sites. 7 tests. Known interim gap: those call sites relied on the
  old handler's `exit`/`die`; the new one returns a `Response` and does not exit, so in
  debug mode a DB-layer exception no longer halts the page with a dev dump — `return false`
  still happens correctly either way. DB.php is Phase 3 scope; left as-is as it already
  double-logs (its own `logError` plus Mediator) and needs its own rework there regardless.
- `Middlewares\MetaTag` (was `Services\SeoService`) — relocated and renamed per
  `GapAnalysis_BuildPlan_1.0.0.md` item 10; behavior otherwise unchanged. Dropped one dead
  line (`(new View())->set('seo', ...)`) that called an instance API the new `View` no
  longer has and was itself the kind of implicit view-data injection `View` now explicitly
  forbids (§24.4) — `toViewData()` remains public for a caller to pass in explicitly. 6 tests.
- `resources/tests/Integration/Phase2HttpCoreTest.php` — the Build Plan's actual Phase 2
  exit criteria ("a request can be routed through middleware to a controller, rendered via
  View or returned as JSON, with dev and prod exception rendering working end to end"),
  which no single class's unit suite proves on its own: routes a synthetic `Request` through
  `Route::dispatch()` → middleware → controller → `View::render()`/array-to-JSON, and
  separately through the same dispatch-then-catch glue a real `public/index.php` would use,
  into `Mediator::handleException()` for both debug and production rendering. 5 tests.
- `LICENSE` (MIT).
- `README.md` with status, PHP floor, and testing instructions.
- `.gitattributes` `export-ignore` rules for `/resources`, `/CLAUDE.md`, and the dotfiles
  themselves, per `Architecture.md` §10.
- `.gitignore` (`/vendor/`, `composer.lock`, OS/PHPUnit cache artifacts).
- `phpunit.xml.dist` pointing the test suite at `resources/tests`.
- `composer.json` `scripts.test` (phpunit) and `scripts.lint` (PHP syntax check over `src/`).
- `.github/workflows/ci.yml`: validates `composer.json`, installs dependencies, lints, and runs
  PHPUnit on PHP 8.2 and 8.3, per `TestingStrategy.md` CI requirements.
- Initialised git repository; GitHub repo `gaiaco-io/monad-clarity` (public).

### Changed
- `Services\DB` (Phase 3): remains the query/connection layer, dialect concerns now
  delegated to `Schema` per the Build Plan. `configure(string $context, array $config)`
  replaces reading the ambient `DB[...]` global constant and a `getDBConfig()` global
  function — DB has no config service of its own, so the application supplies connection
  config explicitly, same pattern as `View`/`Mediator`/`Logger`. Contexts are now generic
  strings the application defines; dropped the hardcoded `'kerberos'`/`'session'`/`'shared'`/
  `'subscription'` names, which were leftover from a specific prior application, not a
  documented Clarity concept. Fixed `begin()`/`commit()`/`rollBack()`/`getLastInsertId()`/
  `getRowCount()` being declared as instance methods on an `abstract class` — uncallable,
  since an abstract class can't be instantiated; now static (`beginTransaction()` etc.).
  **Breaking for internal callers:** PDO is configured with `ERRMODE_EXCEPTION`, and DB no
  longer fights that — `PDOException` now propagates instead of being caught internally
  and turned into a `false`/`null` return (which also silently dropped every error since
  DB no longer knows about Mediator/`ENV_MODE`). `insert()` returns the row's ID (was
  `string|false`); `update()`/`delete()` return the affected row count (were `bool`).
  Reaches `Session.php`/`CsrfService.php`/`Files.php`'s existing `DB::insert()`/`update()`
  call sites — none inspect the old return value today, so nothing breaks now, but their
  own upgrades (Phase 5 for Session/Csrf; Files still pending, see below) inherit the new
  throw-on-failure/row-count contract. Same shape of interim gap as `Services\Mediator`'s
  entry above.
- Restructured source tree under `src/` (`src/Services/`, `src/Utils/`) per `RepoMap.md` and
  `Architecture.md` §2. Previously classes lived at repo root (`Services/`, `Middlewares/`,
  `Utils/`), which does not match the documented PSR-4 root.
- `composer.json` PSR-4 autoload corrected from `"Monad\\Clarity\\Services\\": "Services/"` to
  `"Monad\\Clarity\\": "src/"` per `Architecture.md` §2 and `CrossRepoContracts.md` §1. The
  previous mapping did not autoload `Middlewares\*` or `Utils\*` at all, and pointed `Services\*`
  at a nonexistent root-level directory.
- Added `require`: `php: >=8.2`, `nesbot/carbon`, `ramsey/uuid` (the latter was already an
  undeclared implicit dependency of `Services\DB` and `Services\Files`).
- Added `require-dev`: `phpunit/phpunit ^11.0`, `fakerphp/faker` per `TestingStrategy.md`.
  PHPUnit pinned to `^11.0` rather than latest (`^13`) — 13.x requires PHP `>=8.4`, which
  would break CI against the documented `>=8.2` floor and the 8.2/8.3 matrix.
- Added `autoload-dev` PSR-4 mapping `Monad\\Clarity\\Tests\\` to `resources/tests/`.

### Removed
- `Middlewares/Keylock.php` — declared `namespace Gaia\Kerberos`, did not match the package
  namespace, and was not part of any documented middleware in `RepoMap.md`.
- `Services/$MYVIMRC` — stray editor artifact, not source code.
- `Utils/Number.php` — per `GapAnalysis_BuildPlan_1.0.0.md` §2.4, resolved as dropped;
  not part of the 26.07 scope, no predecessor in the seven `Utils\*` security helpers.
