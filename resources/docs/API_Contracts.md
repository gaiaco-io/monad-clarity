# API_Contracts.md — monad/clarity

The public, method-level API surface of Clarity's services, middlewares, and console. This is
the layer application code and the skeleton write against directly. Distinct from
`CrossRepoContracts.md`, which governs repo-level and versioning boundaries (entry points,
table ownership, stability promises) rather than individual method signatures.

Anything listed here as "stable" changes only under semver-major. Internal/private
implementation details of each class are not covered and may change freely in minor releases.

## Services\Request — `Monad\Clarity\Services\Request`

```php
$request->method(): string
$request->path(): string
$request->query(string $key, mixed $default = null): mixed
$request->input(string $key, mixed $default = null): mixed
$request->json(?string $key = null, mixed $default = null): mixed   // dot-notation key
$request->header(string $name): ?string
$request->wantsJson(): bool   // content negotiation off the Accept header; ambiguous/absent defaults true
$request->cookie(string $name): ?string
$request->file(string $name): ?Psr\Http\Message\UploadedFileInterface
$request->ip(): string
$request->userAgent(): ?string
$request->all(): array
$request->toPsr7(): Psr\Http\Message\ServerRequestInterface
Request::fromPsr7(Psr\Http\Message\ServerRequestInterface $psrRequest): static
```

- `json()` behaviour (with/without Jsonify middleware) is defined in `CrossRepoContracts.md` §6.
- Input is parsed, not implicitly normalised — normalisation happens only where explicitly requested (§20.2).
- All database access performed on behalf of Request-derived data uses parameterised SQL (§20.4). Output escaping is context-aware (§20.5) — never a single blanket `htmlspecialchars` call regardless of context.

## Services\Response — `Monad\Clarity\Services\Response`

```php
Response::json(mixed $data, int $status = 200): Response
Response::htm(string $html, int $status = 200): Response      // note: htm(), not html()
Response::text(string $text, int $status = 200): Response
Response::download(string $path, ?string $name = null): Response
Response::redirect(string $to, int $status = 302): Response
Response::noContent(): Response
Response::stream(callable $callback): Response
$response->withoutBody(): Response                            // since 1.13.0
$response->toPsr7(): Psr\Http\Message\ResponseInterface
```

- `withoutBody()` keeps the status and every header and drops the content; a `stream()`
  callback is dropped unrun. It is what `Route::dispatch()` returns for a `HEAD` request.

- A controller returning a plain PHP array is valid; Route converts it to a JSON response predictably (§21.3) — this conversion rule is stable.

## Services\Route — `Monad\Clarity\Services\Route`

```php
Route::get(string $uri, callable|array $action): Route
Route::post(string $uri, callable|array $action): Route
Route::put/patch/delete/options(...): Route
Route::group(array $attributes, callable $callback): void
Route::fallback(callable|array $action): void

// Instance methods, chained off the Route object get()/post()/etc. return — not static:
$route->name(string $name): Route
$route->middleware(string|callable|array $middleware): Route
$route->where(string $parameter, string $pattern): Route
```

- Supports: named routes, groups, prefixes, middleware stacks (a string class name, a
  callable, or an array of either — `middleware()`'s union type), typed parameters, optional
  parameters, route constraints (`where()`), fallback route, and a distinct 404 (no matching
  route) vs 405 (matching route, wrong method) response (§22.2). Route model binding is an
  optional extension, not a required core behaviour.
- Since 1.13.0, every GET route also answers `HEAD`, through the same middleware and
  controller, so the status and headers are the GET's. The body is removed, as it is from every
  response to a `HEAD`, including a 404, a 405, and the fallback. `$request->method()` still
  returns `'HEAD'`. There is no `Route::head()`.
- Since 1.13.0, a 405 carries an `Allow` header naming the methods the path accepts, with
  `HEAD` listed wherever `GET` is (RFC 9110 §15.5.6).

## Services\View — `Monad\Clarity\Services\View`

```php
View::render(string $view, array $data = [], int $status = 200): Response
View::share(string $key, mixed $value): void
View::composer(string $view, callable $callback): void
View::exists(string $view): bool
```

- Rendering pipeline is fixed and sequential (§24.3): resolve view → merge local + shared data
  → run explicitly registered composers/hooks → render content → apply layout → return
  response. No runtime magic, no implicit variable injection (§24.4) — every variable
  reaching a view arrived via an explicit `share()`, `render()` argument, or composer.

## Services\Session — `Monad\Clarity\Services\Session`

Backed by the `sessions` table (DDL in `DDL.sql`). `user_id` is nullable — Session must support
creating and reading sessions with no associated user (guest, pre-login, pre-auth CSRF).

## Services\Mediator — `Monad\Clarity\Services\Mediator`

Registers PHP error, exception, and shutdown handlers. Two renderers, selected by environment:
- **Development renderer** includes exception class, message, file/line, source excerpt,
  ordered stack frames, request ID, request summary, and the previous-exception chain.
- **Production renderer** hides internals, returns an appropriate HTTP status, records the
  full exception via the Logger middleware, and returns a request/incident ID to the caller.
  Response *format* is negotiated independently of the dev/prod choice: a JSON body
  (`{"error": ..., "incident_id": ...}`) unless the request's `Request::wantsJson()` is
  false, in which case a minimal static HTML error page carries the same incident ID with
  no exception internals. Ambiguous or absent requests (no `Request` available, or no
  explicit HTML preference) default to JSON, preserving the existing API error contract.

## Services\Files — `Monad\Clarity\Services\Files`

Single and multiple upload, content-based MIME detection (not extension-trusting), extension
allowlist, max size, generated safe filenames, atomic move, pluggable storage adapters
(filesystem default at `/storage/userfiles`, S3 optional), deletion, public/private visibility.

## Services\Schema — `Monad\Clarity\Services\Schema`

PDO-based dialect abstraction. MySQL is the default; PostgreSQL and SQLite are built-in
supported dialects. Defaults to UUID primary keys with a configurable integer-PK option.
Create/drop database; create table (fluent `Blueprint` callback) and alter table (add
columns, drop column); create/drop index; `hasTable()`/`hasColumn()` existence checks;
`raw()` for dialect-specific expressions Schema doesn't itself abstract. Called directly
from a migration file's `up()`/`down()` — Schema does the DDL, Migration orchestrates when
it runs.

`Blueprint::text(string $name, bool $nullable = false, TextSize $size = TextSize::Default)`
(1.14.0). `Schema\TextSize` is `Default`, `Medium` or `Long`: on MySQL, `TEXT` (65,535 bytes),
`MEDIUMTEXT` (16 MB) or `LONGTEXT` (4 GB); on PostgreSQL and SQLite, `TEXT` for every case,
since each has one `TEXT` type, holding up to about 1 GB. Omitting `$size` emits `TEXT`, as before 1.14.0.

## Services\Migration — `Monad\Clarity\Services\Migration`

Orchestrates migration files: run pending migrations, roll back N steps, per-file applied/
pending status, run a raw `.sql` script, run a seed script, export the live schema as
idempotent DDL (`CREATE TABLE IF NOT EXISTS` reproduced from native DDL text on SQLite/
MySQL; PostgreSQL reconstructed from `information_schema` — primary keys, unique
constraints, and indexes are NOT captured there, a documented limitation, not silently
incomplete). Does not itself create, alter, or drop anything — a migration file's `up()`/
`down()` calls `Services\Schema` directly for that.

## Services\Cache — `Monad\Clarity\Services\Cache` (PSR-16)

Drivers: file (`/storage/cache`), database (`caches` table, DDL in `DDL.sql`), Redis. DB
driver must compare stored `cache_key` on read, never trust `key_hash` alone (see
`Architecture.md` §9).

## Services\Event — `Monad\Clarity\Services\Event`

Tiny synchronous dispatcher. Built-in event names (stable identifiers, extend freely):
`login.success`, `login.failed`, `payment.completed` *(dispatched by `Checkout\TransactionLedger`
when a transaction settles as successful — once per transaction, never on a redelivered callback)*,
`user.registered`, `file.uploaded`, `migration.completed`.

## Services\Scheduler — `Monad\Clarity\Services\Scheduler` (1.5.0)

The application's schedule, held in code. Jobs are registered in `app/routes/cli.php`, which
the console kernel loads before every dispatch; the system cron gets one line —
`* * * * * cd /path/to/app && php mitosis schedule:run` — and never changes again.

- `job(string $name, string $expression, callable $work, int $staleAfterMinutes = 60): void`
- `jobs(): array<string, Scheduler\ScheduledJob>`
- `due(DateTimeInterface $moment): list<Scheduler\ScheduledJob>`
- `reset(): void`

`$expression` is five cron fields (`*`, a number, `a-b`, a step on a star or a range, a
comma-separated list; `JAN`–`DEC` and `SUN`–`SAT` names) or one of `@yearly`/`@annually`,
`@monthly`, `@weekly`, `@daily`/`@midnight`, `@hourly`. A step on a single value (`5/15`) is
refused rather than guessed at — it means `5-59/15` in Vixie cron and minute 5 alone read
literally, and either guess is a silently wrong schedule. Day-of-month and day-of-week are **OR'd when both are
restricted** — the Vixie rule, so `0 0 13 * FRI` means the 13th *and* every Friday. A
malformed expression, a duplicate name, or a staleness window below one minute throws
`Scheduler\SchedulerException` at registration, not at the tick that would have run the job.

Expressions are evaluated on PHP's configured timezone (`date_default_timezone_get()`), which
is not automatically the OS zone the system cron fires in — align the two per node.
Only the current minute is evaluated: there is no catch-up for ticks a node missed.

State lives in `Scheduler\JobLedger` (`scheduled_runs` table, created by
`php mitosis schedule:install`, opt-in and re-runnable). Its guarantee is **at most one run
per job per minute, cluster-wide** — a unique index on `(job, due_at)`, so the second node to
try for a slot loses it — and deliberately not at-least-once.

- `claim(string $job, DateTimeInterface $dueAt): ?string` — null means another node holds the
  slot. Anything that is not a unique-index collision propagates: a missing table must never
  read as a lost claim.
- `hasRunInFlight(string $job, DateTimeInterface $staleBefore): bool`
- `reapStale(string $job, DateTimeInterface $staleBefore): int`
- `complete(string $runId, int $durationMs): void` / `fail(string $runId, int $durationMs, string $reason): void`
- `lastRun(string $job): ?array` / `prune(DateTimeInterface $before): int`

Three commands: `php mitosis schedule:install` creates the table, `schedule:run` is the
heartbeat the crontab calls every minute, and `schedule:list` prints one aligned line per
registered job — name, expression, and what became of its last run. All three take `--context`;
`schedule:run` also takes `--verbose`. `schedule:list` always prints and always exits 0, and
where the table is missing it still lists the schedule, saying once that history is unavailable
— the expressions come from the registry and need no database.

## Services\HttpClient — `Monad\Clarity\Services\HttpClient` (PSR-18)

cURL-backed abstract HTTP client. Used internally by LLM adapters and Authentication's Google
SSO; also available to application code.

## Services\LLM — `Monad\Clarity\Services\LLM`

Facade contract fields: provider, model, system instruction, messages, temperature, maximum
output tokens, timeout, structured JSON response flag, usage information, provider request ID.
Adapters: `Monad\Clarity\Services\LLMAdapters\{OpenAI,Anthropic,DeepSeek,Gemini}`, each
translating the facade contract to its provider's wire format over HttpClient. No agents, tool
orchestration, vector databases, memory, prompt pipelines, or cross-provider automatic retries.

`Anthropic` takes one further constructor argument, last in the signature and defaulted
(1.8.0): `structuredOutput: LLMAdapters\AnthropicStructuredOutput` — `ForcedTool` (the default,
and the behaviour of every release before 1.8.0) or `NativeSchema`. It selects which of
Anthropic's two wire mechanisms expresses `LLMRequest::$responseSchema`; neither reaches every
Anthropic model, so the choice belongs to the caller who knows the target model
(`ReleaseNotes_1.8.0.md` §2.1). The mode is inert when `$responseSchema` is null, and no other
adapter has an equivalent — OpenAI, Gemini and DeepSeek each have exactly one mechanism.

`Anthropic` also takes `workspaceId: ?string = null` (1.8.0), last in the signature. Sent as the
`anthropic-workspace-id` header when set, omitted when null. Needed only by an organisation
whose API keys are not themselves scoped to a workspace — Anthropic refuses such a key unless
the request names one. An empty string is refused at construction.

**Image input (1.10.0).** A user message may carry an optional `images` key, a non-empty
`list<ReferenceImage>`:
`['role' => 'user', 'content' => string, 'images' => [new ReferenceImage($mimeType, $bytes), ...]]`.

- `content` stays a string. A message with images may have empty `content`.
- Images on an assistant message, an empty list, a keyed array or a non-`ReferenceImage` entry
  are each refused at construction, naming the message index.
- All four adapters send the images in their provider's format, images before text.
- A message without the key is sent exactly as in earlier releases.
- Count, size and media type are the provider's to refuse (`ReleaseNotes_1.10.0.md` §2.6).
- **On Anthropic, an image request with a `responseSchema` should use `NativeSchema`.** With
  images, the default `ForcedTool` mode was measured not to keep the schema's shape. Separately,
  `ForcedTool` refuses schema property names outside `^[a-zA-Z0-9_.-]{1,64}$` (§2.13, §2.14).
- A custom `LLM` subclass written before 1.10.0 ignores `images` (§2.10).

`Gemini` alone has image generation (1.9.0), as a public method rather than on the `LLM`
contract, since no other adapter has it (`ReleaseNotes_1.9.0.md` §2.1):

```php
public function generateImage(ImageRequest $request): ImageResponse  // throws LLMException
```

It speaks Google's Interactions API (`POST {baseUri}/interactions`) with the key in an
`x-goog-api-key` header and `store: false`. `complete()` takes its key in the same header since
1.12.2; before that it was a `?key=` query parameter. The value objects, all in
`Services\LLM\` and all `final readonly`:

- `ImageRequest(string $model, string $prompt, list<ReferenceImage> $referenceImages = [],
  ?string $aspectRatio = null, ?string $imageSize = null, ?string $outputMimeType = null,
  int $timeoutSeconds = 120)`. Shape is validated at construction, and no provider list is
  checked (§2.5).
- `ReferenceImage(string $mimeType, string $bytes)`. The bytes are raw, and the adapter
  base64-encodes them.
- `ImageResponse(string $provider, string $model, list<GeneratedImage> $images, ?string $text,
  array{inputTokens: int, outputTokens: int} $usage, ?string $providerRequestId, array $raw)`.
  `$images` is never empty, because a reply with no image raises instead, and holds only what
  the model generated, never the request's reference images (1.9.1). `$providerRequestId`
  is null from `Gemini`: with `store: false`, Google returns no interaction id.
- `GeneratedImage(string $mimeType, string $bytes)`. The bytes are decoded, and `$mimeType`
  is what the provider reported.

## Services\Mail — `Monad\Clarity\Services\Mail` (1.6.0)

Abstract contract, **declaring no constructor** — the first Clarity abstraction whose
implementations do not share one (`ReleaseNotes_1.6.0.md` §2.2). Two abstract methods, both
public:

- `send(Mail\Message $message): Mail\SentMessage` — throws `Mail\MailException`.
- `mailerName(): string` — public, because a pool records it for every member it tries.

Adding a third abstract method is semver-major. A capability only some providers have is a
public method on the adapter that has it.

Value objects, all in `Monad\Clarity\Services\Mail\*`: `Address` (email, name), `Attachment`
(filename, contentType, raw bytes, contentId for inline), `Message` (from, to, subject, text,
html, cc, bcc, replyTo, headers, attachments, tags), `SentMessage` (mailer,
providerMessageId, attempts, raw), `Attempt`, `FailureScope` (`Mailer`|`Message`),
`MailException` (carries a required scope), `Header`, `MimeMessage`, `SmtpEncryption`,
`SmtpTransport`, `SocketTransport`, `MailerPool`.

Adapters, each declaring the constructor its provider actually needs:

- `MailAdapters\Postmark(string $serverToken, HttpClient $httpClient, string $messageStream = 'outbound', int $timeoutSeconds = 30)`
- `MailAdapters\Resend(string $apiKey, HttpClient $httpClient, int $timeoutSeconds = 30)`
- `MailAdapters\SendGrid(string $apiKey, HttpClient $httpClient, int $timeoutSeconds = 30)`
- `MailAdapters\Mailtrap::sending(string $apiToken, HttpClient $httpClient, int $timeoutSeconds = 30)` and
  `MailAdapters\Mailtrap::sandbox(string $apiToken, string $inboxId, HttpClient $httpClient, int $timeoutSeconds = 30)`
- `MailAdapters\Mailgun(string $apiKey, string $domain, HttpClient $httpClient, string $baseUri = Mailgun::REGION_US, int $timeoutSeconds = 30)`
- `MailAdapters\AmazonSes(object $client, ?string $configurationSetName = null)` — the client is
  any object exposing `sendEmail(array $args)`; no timeout, since the injected client owns it.
- `MailAdapters\Smtp(string $host, int $port = 587, ?string $username = null, ?string $password = null, SmtpEncryption $encryption = SmtpEncryption::StartTls, ?SmtpTransport $transport = null, int $timeoutSeconds = 30, ?string $ehloDomain = null)`
  — **deprecated use:** from 2.0.0 the constructor refuses `SmtpEncryption::None` unless
  `$host` is local (an IPv4 address outside the global range; an IPv6 loopback, unique-local or
  link-local address; a dotless name starting with a letter; or a name under `.localhost`,
  `.internal`, `.local` or `.home.arpa`), as skeleton 1.4.0's `config/mail.php` already does.
  See CHANGELOG, Deprecated.

`Mail\MailerPool(array $mailers)` extends `Mail`, so a pool is a mailer. Priority is array
order; an empty pool is refused at construction; duplicate mailer names are allowed. It
advances on `FailureScope::Mailer`, stops on `FailureScope::Message`, and lets anything that
is not a `MailException` propagate. No delivery table exists anywhere — `SentMessage::attempts`
is the whole audit surface.

## Services\Checkout — `Monad\Clarity\Services\Checkout` (1.2.0)

Abstract adapter contract, same shape as `Services\LLM`. Four methods, each taking and
returning provider-agnostic value objects so switching gateway changes one constructor call:

- `createCheckout(Checkout\CheckoutRequest): Checkout\CheckoutSession` — §9.6.1
- `retrieveStatus(string $reference, int $timeoutSeconds = 30): Checkout\TransactionSnapshot` — §9.6.3
- `parseCallback(string $rawBody, array $headers): Checkout\CallbackEvent` — §9.6.4; verifies
  the gateway's signature and throws rather than returning an unverified event. `$rawBody`
  must be `Request::rawBody()` byte for byte — signatures are computed over exact bytes.
- `refund(Checkout\RefundRequest): Checkout\RefundResult` — §9.6.6

Value objects in `Monad\Clarity\Services\Checkout\*`: `Money` (integer minor units + ISO 4217
code; no decimal type anywhere), `LineItem`, `TransactionStatus` (enum: `pending`, `success`,
`failed`, `cancelled` — a refund is a record, not a status), `CheckoutRequest`,
`CheckoutSession`, `TransactionSnapshot`, `CallbackEvent`, `RefundRequest`, `RefundResult`,
`CheckoutException`.

`CheckoutException` is every adapter failure. It is not `final` (since 1.12.0), and it has one
subclass in Clarity:
- **`IdempotencyKeyReusedException`,** final, with `public readonly string $idempotencyKey`.
  The gateway refused a request because its key had already been used on a different request,
  and the refused request was not carried out.
- **Who throws it:** only the Stripe adapters, from every call that sends a key. That is
  `createCheckout()` and `refund()` on both, and `StripeSubscription::changePlan()`.
- **The key reported:** the one the caller passed, or the one the request derived. A checkout's
  key is its order reference; a refund's is `refund:{reference}:{amount or "full"}`.
- **The message** says what is safe next for that call (`ReleaseNotes_1.12.0.md` §1.2, §2.5).

`Checkout\TransactionLedger` — persistence (§9.6.2, §9.6.5, §9.6.8), deliberately outside the
facade so every adapter shares one ledger: `open()`, `recordCallback()`, `recordSnapshot()`,
`recordRefund()`, `refundableAmount()`, `totalRefunded()`, `find()`, `findRefund()`,
`findByGatewayReference()`, `statusHistory()`, `refunds()`. Status rows are insert-only;
callbacks and refunds are idempotent on the gateway's own identifiers.

Adapters: `Monad\Clarity\Services\CheckoutAdapters\StripeCheckout` (hosted Checkout Sessions,
1.2.0) and `Monad\Clarity\Services\CheckoutAdapters\PaddleCheckout` (Paddle Billing one-time
transactions, 1.3.0). `PaddleCheckout` takes exactly one of `$hostedCheckoutUrl` or
`$paymentPageUrl` — Paddle has no gateway-hosted page by default, so that argument decides how
`CheckoutSession::$redirectUrl` is composed; see `ReleaseNotes_1.3.0.md` §2.2, and §2.3 there
for the two behaviours Paddle cannot match (no idempotency keys, asynchronous refunds). Its
`$taxCategory` argument defaults to `standard`, which suits ordinary goods and services only —
Paddle is the merchant of record, so a merchant selling ebooks, SaaS, or software must pass
its own category or the sale is taxed wrongly. Its `$baseUri` argument reaches the sandbox
(`https://sandbox-api.paddle.com`), which shares nothing with live. The
eight remaining gateway namespaces are reserved and unbuilt. Tables come from
`php mitosis checkout:install`, never from `setup`; the command is re-runnable and skips tables
already present, which is the upgrade path when a release adds one.

### Subscriptions (1.4.0)

`Monad\Clarity\Services\CheckoutAdapters\PaddleSubscription` — recurring billing, beside
`PaddleCheckout` as §9.4 reserves `StripeConnectExpress` beside `StripeCheckout`. It implements
the same four `Checkout` methods, strictly transaction-scoped (a subscription's money movements
are transactions), and adds eight of its own — **no fifth abstract method on the facade**, which
would be semver-major per `ReleaseNotes_1.3.0.md` §2.4:

- `retrieveSubscription(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `parseSubscriptionCallback(string $rawBody, array $headers): Checkout\SubscriptionEvent`
- `subscriptionReferenceOf(Checkout\CallbackEvent|Checkout\TransactionSnapshot): ?string`
- `cancel(string, Checkout\SubscriptionEffectiveFrom, int = 30): Checkout\SubscriptionSnapshot`
- `pause(string, Checkout\SubscriptionEffectiveFrom, ?DateTimeInterface = null, ?Checkout\ResumeBilling = null, int = 30): Checkout\SubscriptionSnapshot`
- `resume(string, Checkout\SubscriptionEffectiveFrom, Checkout\ResumeBilling = StartNewBillingPeriod, int = 30): Checkout\SubscriptionSnapshot`
- `changePlan(string, list<Checkout\SubscriptionItem>, Checkout\ProrationBillingMode, Checkout\PaymentFailureBehaviour = PreventChange, int = 30): Checkout\SubscriptionSnapshot`
- `removeScheduledChange(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`

Note two gateway constraints the adapter enforces locally rather than letting a caller discover them: `resume()` accepts only `SubscriptionEffectiveFrom::Immediately`, and `pause()`'s `$onResume` requires a `$resumeAt`. While any change is scheduled Paddle refuses every further change to that subscription, which is what `removeScheduledChange()` exists for.

Constructed with its plan's terms, because `createCheckout()`'s signature is fixed and
`CheckoutRequest` is frozen. One instance means one plan, and there are two ways to say which
plan — pass exactly one, or the constructor throws:

- **Inline** — `new PaddleSubscription($apiKey, $http, new BillingCycle(BillingInterval::Month), trialPeriod: null, webhookSecret: …, paymentPageUrl: …, taxCategory: 'saas')`.
  The application describes the plan and needs no Paddle catalogue.
- **Catalogue** (1.7.0) — `PaddleSubscription::forCatalogPrice($apiKey, $http, 'pri_…', webhookSecret: …, paymentPageUrl: …, taxCategory: 'saas')`.
  The price in Paddle states the amount, currency, billing cycle and trial, so none of those is
  passed here. `PaddleCheckout` takes the same `catalogPriceId:` argument for one-time sales.
  `taxCategory` (1.7.1) is the one apparent exception, and only apparent: the catalogue checkout
  ignores it and reads the catalogue product's, but a later `changePlan()` onto an inline plan
  states its price locally and so must state its tax locally too.
  In catalogue mode `CheckoutRequest::$amount` is neither sent nor believed —
  pass `new Money(0, $currency)` and read the real figure off the returned
  `CheckoutSession::$amount`; a request carrying `lineItems` is refused rather than silently
  overridden. See `ReleaseNotes_1.7.0.md` §2.

**`createCheckout()` returns a `txn_`, never a `sub_`** — there is no `POST /subscriptions`, and
Paddle creates the subscription when the transaction is paid. Bridge with
`subscriptionReferenceOf()` or off the `subscription.created` callback.

Value objects in `Monad\Clarity\Services\Checkout\*`: `SubscriptionStatus` (enum: `active`,
`trialing`, `past_due`, `paused`, `cancelled` — only `cancelled` is terminal, and a customer who
has clicked cancel is still `active` with a pending change), `SubscriptionSnapshot`
(`isCancelling()`, `isPausing()`, `accessEndsAt()` — deliberately **no** `grantsAccess()`),
`SubscriptionEvent`, `ScheduledChange`, `ScheduledChangeAction`, `BillingCycle`,
`BillingInterval`, `SubscriptionItem` (`::catalogPrice()` / `::inline()`),
`ProrationBillingMode`, `PaymentFailureBehaviour`, `SubscriptionEffectiveFrom`, `ResumeBilling`.

`Checkout\SubscriptionLedger` — persistence for `checkout_subscriptions`, separate from
`TransactionLedger` because that class's two invariants do not hold for a mutable record:
`record()`, `recordSnapshot()`, `linkTransaction()`, `statusOf()`, `find()`,
`findByGatewayReference()`, `findByReference()`, `findByTransactionReference()`. Idempotency is
a monotonic guard on the gateway's own timestamp — weaker than the unique-index guarantee
`TransactionLedger` gives, and documented as such in `ReleaseNotes_1.4.0.md` §2.5.

`CheckoutAdapters\SpeaksPaddle` is an **internal** trait holding what both Paddle adapters
share. It is not part of the public API surface; adapters are the contract.

### Subscriptions — Stripe (1.11.0)

`Monad\Clarity\Services\CheckoutAdapters\StripeSubscription` — recurring billing through Stripe,
beside `StripeCheckout` as `PaddleSubscription` sits beside `PaddleCheckout`. Gateway name
`stripe_subscription`. It implements the same four `Checkout` methods and adds the same
subscription methods as `PaddleSubscription`, with **no fifth abstract method on the facade**. It
pins `Stripe-Version: 2026-09-30.endive` while `StripeCheckout` stays on `2024-06-20`, and both of
its parsers read the pre-basil and basil-and-later webhook shapes. `CheckoutAdapters\SpeaksStripe`
is an **internal** trait holding what both Stripe adapters share, and is not part of the public API
surface.

Construction, with one plan per instance as on Paddle:

- `new StripeSubscription(string $apiKey, HttpClient $httpClient, ?BillingCycle $billingCycle, ?BillingCycle $trialPeriod = null, string $webhookSecret = '', string $baseUri = self::DEFAULT_BASE_URI, ?string $catalogPriceId = null)`
- `StripeSubscription::forCatalogPrice(string $apiKey, HttpClient $httpClient, string $catalogPriceId, ?BillingCycle $trialPeriod = null, string $webhookSecret = '', string $baseUri = self::DEFAULT_BASE_URI): self`

Pass exactly one of `$billingCycle` and `$catalogPriceId`. A trial **is** allowed in catalogue
mode, unlike Paddle. In catalogue mode `CheckoutRequest::$amount` is inert (1.7.0 §2.3): pass
`new Money(0, $currency)` and read the real figure off `CheckoutSession::$amount`. With a trial,
`CheckoutSession::$amount` is what the checkout charges today, which is zero.

Subscription methods:

- `subscriptionReferenceOf(Checkout\CallbackEvent|Checkout\TransactionSnapshot $transaction): ?string`
- `retrieveSubscription(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `parseSubscriptionCallback(string $rawBody, array $headers): Checkout\SubscriptionEvent`
- `cancel(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `removeScheduledChange(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `pause(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, ?DateTimeInterface $resumeAt = null, ?Checkout\ResumeBilling $onResume = null, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `resume(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, Checkout\ResumeBilling $onResume = StartNewBillingPeriod, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `changePlan(string $subscriptionReference, list<Checkout\SubscriptionItem> $items, Checkout\ProrationBillingMode $prorationBillingMode, Checkout\PaymentFailureBehaviour $onPaymentFailure = PreventChange, int $timeoutSeconds = 30, ?string $idempotencyKey = null): Checkout\SubscriptionSnapshot`

The leading parameters match `PaddleSubscription`'s; `changePlan()` adds one trailing optional
`$idempotencyKey`, passed on the call that charges (`ProratedImmediately`). Retry with the same
key, and send every outcome of that retry other than success to `retrieveSubscription()` before
deciding anything: a refusal of the reused key means the change already happened, so never retry
with a fresh key. The adapter recognises that refusal (HTTP 400 and `error.type` of
`idempotency_error`) and throws an `IdempotencyKeyReusedException` saying so, in place of
Stripe's own advice to try another key (`ReleaseNotes_1.11.0.md` §2.13 item 7; a typed exception
since `ReleaseNotes_1.12.0.md`). `resume()` may charge the customer
immediately: when Stripe leaves the resume invoice open, `resume()` pays it itself, and a declined
payment throws, and only when a re-read reports `past_due` does it say Stripe accepted the resume
but could not collect the invoice: Stripe will not retry that invoice and a second `resume()` is
refused, so the customer pays the invoice (its hosted page is named when Stripe supplies one). Any
other failure of the payment makes no claim about whether the card was charged and points at
`retrieveSubscription()`, and a payment that never got an answer says the subscription is still
paused as far as the call knows (`ReleaseNotes_1.11.0.md` §2.2).

`SubscriptionSnapshot::$nextBilledAt` is the period end for a Stripe status of `active`, `trialing`
or `past_due` with nothing scheduled, and null for `incomplete` and `unpaid`.
`TransactionSnapshot::$paymentReference` and `CallbackEvent::$paymentReference` name a PaymentIntent
only once it has paid, so a declined attempt is never one (`ReleaseNotes_1.11.0.md` §2.13 item 12).
`parseCallback()` refuses `invoice.upcoming` by name: it previews an invoice that does not exist
yet, so there is no transaction to record, and the application handles or ignores it.

Local refusals, each a `CheckoutException` raised before anything reaches Stripe:

- `pause()` and `resume()` accept only `SubscriptionEffectiveFrom::Immediately`, and `pause()`
  refuses any `$resumeAt` or `$onResume`: Stripe's `/pause` has no resume date.
- `changePlan()` refuses `ProrationBillingMode::FullImmediately` and `FullNextBillingPeriod`;
  the other three map to `always_invoice`, `create_prorations` and `none`.
- A `Month` or `Year` trial is refused at construction. A one-day trial is sent as it is; Stripe
  requires two days only for a customer on a test clock.
- A catalogue id that does not start `price_` is refused, in the constructor and on a catalogue
  `SubscriptionItem` in `changePlan()`.

One refusal follows a read instead: `changePlan()` first `GET`s the subscription, and refuses one
whose item list Stripe reports as partial (`has_more`) before creating or changing anything,
because an item left out of the replacement set would keep billing.

**`createCheckout()` returns a `cs_`, never a `sub_`.** The `sub_` is born when the customer
completes the session. Unlike Paddle, the bridge is synchronous: `subscriptionReferenceOf()` reads
`subscription` off a completed session at once, and returns null only for one that is still open.
`parseSubscriptionCallback()` is the second route. `SubscriptionSnapshot::$transactionReference` is
always null on Stripe, so link through `SubscriptionLedger::linkTransaction()`.

**The webhook handler shape.** Every signup's first invoice raises `invoice.paid`, and a renewal is
an `in_` nobody `open()`ed, so passing every `parseCallback()` result to
`TransactionLedger::recordCallback()` throws on every signup (`ReleaseNotes_1.11.0.md` §2.7).
Route on the reference's prefix:

```php
$event = $adapter->parseCallback($rawBody, $headers);          // checkout.session.* and invoice.*

if (str_starts_with($event->gatewayReference, 'cs_')) {
    $transactions->recordCallback($event);                      // the checkout you open()ed
}
// 'in_': the first invoice and every renewal. The application's to handle.
```

```php
$event = $adapter->parseSubscriptionCallback($rawBody, $headers); // customer.subscription.*
$subscriptions->record($event);                                   // false when already applied
```

**Changing the card (1.16.0).** The payer changes the card a subscription is charged to on Stripe's
Billing Portal, opened directly on its payment-method form:

- `paymentMethodUpdateUrl(string $subscriptionReference, string $returnUrl, int $timeoutSeconds = 30): string`

It `GET`s the subscription for its customer, then `POST`s `/billing_portal/sessions` with the
`payment_method_update` flow and an `after_completion` redirect to `$returnUrl`, and returns the
session's URL. It sends no idempotency key and refuses no status. Before any request, it refuses a
reference that is not a `sub_`, and a `$returnUrl` that is not an absolute http(s) URL. A
subscription without a readable customer is refused before the portal is called.

```php
// After confirming the signed-in user owns $sub. Never store or log the URL.
return Response::redirect($adapter->paymentMethodUpdateUrl($sub, returnUrl: 'https://shop.test/account/billing'));
```

- **The URL is a bearer credential.** Whoever holds it can manage the customer's billing until it
  expires, and Stripe publishes no lifetime. Create one per visit.
- **Renewals charge the new method.** A subscription from `createCheckout()` holds its card as its
  own default, and completing the flow clears that and sets the customer's default. This was
  established live on `active`, `trialing` and `past_due` subscriptions, not on a `paused` one
  (`ReleaseNotes_1.16.0.md` §2.8).
- **An open invoice is not paid by the change.** A `past_due` subscription waits for Stripe's next
  scheduled retry, which charges the new method (§2.9).
- **It is not on `Checkout\Subscriptions`**, which is closed. Code typed `Checkout&Subscriptions`
  must hold a `StripeSubscription` to call it.
- **The account's default portal configuration is used.** With payment-method updates switched
  off in it, Stripe refuses with HTTP 400, surfaced as a `CheckoutException`.

### Subscriptions — the shared interface (1.15.0)

`Monad\Clarity\Services\Checkout\Subscriptions` is an interface declaring the eight subscription
methods above, with the signatures both adapters already had. `PaddleSubscription` and
`StripeSubscription` implement it. Application code that should not depend on one gateway
type-hints the intersection:

```php
use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\Subscriptions;

public function __construct(private Checkout&Subscriptions $billing) {}
```

This overrides one sentence of `ReleaseNotes_1.4.0.md` §2.2, amended in place to say so, which had
an application type the adapter class when `PaddleSubscription` was the only one. Its reason for
keeping these methods off
`Checkout` still holds: a gateway without subscriptions does not implement the interface, so none
has to throw from a `cancel()` it cannot offer.

- `subscriptionReferenceOf(Checkout\CallbackEvent|Checkout\TransactionSnapshot $transaction): ?string`
- `retrieveSubscription(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `parseSubscriptionCallback(string $rawBody, array $headers): Checkout\SubscriptionEvent`
- `cancel(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `removeScheduledChange(string $subscriptionReference, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `pause(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, ?DateTimeInterface $resumeAt = null, ?Checkout\ResumeBilling $onResume = null, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `resume(string $subscriptionReference, Checkout\SubscriptionEffectiveFrom $effectiveFrom, Checkout\ResumeBilling $onResume = StartNewBillingPeriod, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`
- `changePlan(string $subscriptionReference, list<Checkout\SubscriptionItem> $items, Checkout\ProrationBillingMode $prorationBillingMode, Checkout\PaymentFailureBehaviour $onPaymentFailure = PreventChange, int $timeoutSeconds = 30): Checkout\SubscriptionSnapshot`

The parameter names are part of the contract, because a caller may pass any argument by name.
`StripeSubscription::changePlan()` keeps its trailing `?string $idempotencyKey`, which the
interface does not declare: Paddle accepts no idempotency keys, so a call through the interface
carries none, and an immediate-proration `changePlan()` is unsafe to retry blindly on either
gateway.

**One type does not mean one behaviour.** Each adapter refuses, before any request, an option
its gateway cannot honour. The subset every adapter accepts today is:

- `cancel()` with either `SubscriptionEffectiveFrom`;
- `pause()` with `Immediately` only, and no `$resumeAt` or `$onResume`;
- `resume()` with `Immediately` only, and either `ResumeBilling`;
- `changePlan()` with `ProratedImmediately`, `ProratedNextBillingPeriod` or `DoNotBill`.

Two more differences survive the shared type. A catalogue `SubscriptionItem` names a
gateway-specific price id (`pri_…` or `price_…`). A null from `subscriptionReferenceOf()` means
"not yet" on Paddle even after the transaction settles, but only "the session is still open" on
Stripe.

**The interface is closed.** Adding a method to it is semver-major, for the same reason as a fifth
abstract method on `Checkout` (`ReleaseNotes_1.3.0.md` §2.4): an application's own adapter that
implements it would stop compiling. A capability only some gateways have stays a public method on
the adapter that has it.

## Middlewares\Csrf — `Monad\Clarity\Middlewares\Csrf`

Session-token storage (DB-backed via `sessions`), rotation, form token, request-header token,
origin/same-site checks, constant-time comparison (via `Utils\ConstantTime`), configurable
exclusions for webhooks/stateless routes, HMAC-hashed token for session-less forms (via
`Utils\HMAC`).

## Middlewares\Logger — `Monad\Clarity\Middlewares\Logger` (PSR-3)

Log levels, context arrays, request/correlation ID, user ID where applicable, channel,
timezone-aware timestamps, rotation, redaction (via `Utils\Redactor`), optional JSON-line
output. Writes to `/storage/logs/error/app.log`, `/storage/logs/error/db.log`, and
`/storage/logs/event/timeline.log` per source.

## Middlewares\Authentication — `Monad\Clarity\Middlewares\Authentication`

Credential and Google authenticators, remember-token service, password service (hashing via
PHP's password APIs, verification + rehash detection), login throttling, session
regeneration, remember-me token rotation, email verification hooks, password reset tokens,
account lock/disable state, authentication events (via Event), pluggable user resolver,
Google SSO.

## Middlewares\RBAC — `Monad\Clarity\Middlewares\RBAC`

user→role→permission, user→direct-permission, role→permission checks; route guards;
service-level checks.

## Middlewares\RateLimiter — `Monad\Clarity\Middlewares\RateLimiter`

Required call sites: login, password reset, public API, LLM operations, webhook abuse
protection. (Checkout creation became a real call site in 1.2.0; rate-limiting it is
application-owned wiring, as with every other call site.)

## Middlewares\CORS — `Monad\Clarity\Middlewares\CORS`

Configurable allowed origins/methods/request headers/exposed headers, credentials support,
preflight handling with configurable cache duration, route-level override, environment-specific
config, rejection of unauthorised origins, correct `Vary` response headers.

## Middlewares\Jsonify — `Monad\Clarity\Middlewares\Jsonify`

Parses any valid JSON body on any body-carrying method (POST/PUT/PATCH/DELETE), media-type
detection, raw body caching, body-size limit, `json_decode` with exceptions
(`JSON_THROW_ON_ERROR`), associative-array decoding, large integers as strings
(`JSON_BIGINT_AS_STRING`), configurable max depth, structured 400 on parse failure, 415 on
JSON-required routes without a JSON body, separate JSON data bag. Full contract with
`Services\Request::json()` is in `CrossRepoContracts.md` §6.

## Middlewares\MetaTag — `Monad\Clarity\Middlewares\MetaTag`

Generates meta title/description, canonical link, robots directives, Open Graph tags,
Twitter/X card tags, JSON-LD structured data, alternate-language links.

Unlike every other Clarity service, MetaTag has no `configure()` call — it reads two
ambient sources directly, owned by the consuming app, not Clarity:
- A global `APP` constant with `name`/`base_url` keys (`define('APP', ['name' => ...,
  'base_url' => ...])`, defined once at boot — e.g. in the skeleton's
  `config/bootstrap.php`). Used as the title/Open-Graph-URL/JSON-LD fallback when a
  controller doesn't set `title`/`og_url` explicitly via `MetaTag::set()`.
- `SEO_DEFAULT_DESCRIPTION`, `SEO_DEFAULT_IMAGE`, `SEO_TWITTER_SITE`, `SEO_LOCALE`,
  `SEO_ORG_NAME`, `SEO_ORG_LOGO` environment variables, read from `$_ENV`, then `$_SERVER`,
  then `getenv()` — fallback defaults for the corresponding `MetaTag::set()` fields. Unset or
  empty means no default. The superglobals come first because a `.env` loader need not call
  `putenv()`: phpdotenv's `createImmutable()`, which the skeleton uses, fills only those two.

Both must be present before `MetaTag::render()` is called from a layout, or fields that
should have a sensible default (page title, canonical URL, JSON-LD organisation name)
silently fall back to `'Application'`/empty string instead.

## Utils — `Monad\Clarity\Utils\*`

`CryptographicToken` (secure random tokens), `Encryption` (at-rest encryption),
`SignedURL`, `HMAC`, `Hash` (password hashing wrapper), `Redactor` (secret redaction for
logs), `ConstantTime` (constant-time comparison). Pure, dependency-free helpers — no service
in this list depends on application state.

`HMAC::sign()` throws an `InvalidArgumentException` for an empty key, and `HMAC::verify()`
returns `false` under one. `Csrf`, `Authentication` and `SignedURL` inherit this: issuing a
token or URL under an empty secret throws, and checking one rejects it. The Paddle and Stripe
adapters refuse an empty webhook secret with a `CheckoutException` before reaching `HMAC`.

## Services\Console — `Monad\Clarity\Services\Console`

`Console::run(array $argv): int` — see `CrossRepoContracts.md` §2–3 for the full stability
contract and the list of 19 stable command names.
