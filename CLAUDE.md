# CLAUDE.md — monad/clarity

Clarity is the core library of the Monad Framework: an MVC-based PHP framework for solo
developers and small teams, published on Packagist under MIT. This repo is the library only;
the application skeleton lives in the separate `monad/skeleton` repo.

## Philosophy (non-negotiable)

- Light scaffolding: if it's not necessary, don't implement it. No abstraction for aesthetics.
- Elegant coding: code reads like clear prose; every line has a meaningful purpose.
- Fundamentals are given: security, performance, and developer empathy are built in, never bolted on.
- Beautifully done: from source code to exception output, human-comprehensible at a glance.
- Freedom: Monad enables, it never dictates. No framework opinions forced on developers.
- Very fast: in development and at runtime.
- Reference Laravel/Symfony for what mature frameworks offer; do NOT adopt their philosophy.

## Hard rules

- PHP floor: `>=8.2`. Use readonly classes and typed constants where they clarify.
- PSR-4: `"Monad\\Clarity\\": "src/"`. Namespace segments match directory names exactly (case-sensitive).
- Console kernel is `Monad\Clarity\Services\Console` (stable contract); command classes live
  under `Monad\Clarity\Console\*` (internal, reorganise freely — see `Architecture.md` §5).
- IMPORTANT: No placeholders, no mock-only flows, no TODO-only code, no partial implementations.
  Every feature is built end to end in production-ready form or not started.
- Checkout was DEFERRED through 1.1.0 and was formally scheduled for 1.2.0. `Checkout.php`,
  `Checkout/`, and `CheckoutAdapters/StripeCheckout.php` are now on `main`, joined in 1.3.0 by
  `CheckoutAdapters/PaddleCheckout.php` and in 1.4.0 by `CheckoutAdapters/PaddleSubscription.php`
  (recurring billing) plus the `SpeaksPaddle` trait the two Paddle adapters share, and in 1.11.0
  by `CheckoutAdapters/StripeSubscription.php` plus the `SpeaksStripe` trait the two Stripe
  adapters share. The eight
  remaining adapters (`StripeConnectExpress`, `Fiuu`, `iPay88`, `BillPlz`, `Adyen`, `Airwallex`,
  `HitPay`, `Xendit`) are still unbuilt: their namespaces are reserved, and an unbuilt adapter
  must be an absent file, never a stub. That list is the roadmap's current state, not a closed
  set — §9's roster is illustrative, so a gateway it never named may be built
  (`ReleaseNotes_1.3.0.md` §2.1), and one gateway may have more than one adapter where its flows
  genuinely differ. §9.5 (custom checkout page) and §9.6.7 (reports) are still open — see
  `ReleaseNotes_1.2.0.md`.
- IMPORTANT: `Services\Checkout` takes **no fifth abstract method**. Adding one breaks every
  downstream adapter and is semver-major (`ReleaseNotes_1.3.0.md` §2.4). Capabilities only some
  gateways have — subscriptions, payouts, connected accounts — are public methods on the
  adapter that has them, declared on an opt-in interface once two adapters share them
  (subscriptions: `Checkout\Subscriptions`, 1.15.0).
- IMPORTANT: `Checkout\Subscriptions` is **closed**. Adding a method to it breaks every
  application's own implementation and is semver-major, for the same reason as a fifth abstract
  method on `Checkout`. A subscription capability only one gateway has stays a public method on
  that adapter. A new subscription adapter implements the interface with the same parameter names,
  and joins both data providers in `SubscriptionsTest`, which is what checks them.
- Semver strictly: patch = fixes, minor = additive, major = breaking. Update CHANGELOG.md with every change.
- The skeleton is copied once and never updated, so anything an existing application must
  receive, security above all, ships in Clarity and never only in a skeleton file
  (`Architecture.md` §1). Every skeleton CHANGELOG entry ends with an "Upgrading an existing
  app" section (`ReleasePolicy.md`, "Skeleton releases").
- Built-in tables use `DATETIME` (second precision) and UUID `char(36)` primary keys by default.
- Setup-owned tables are exactly `sessions` and `caches`. A feature that needs its own table
  ships an opt-in, re-runnable `*:install` command instead (`checkout:install`,
  `schedule:install`) — never an addition to `setup` or to `DDL.sql`.
- `sessions.user_id` is NULLABLE (guest/pre-login sessions are valid).
- Cache DB driver: always compare `cache_key` on read; never trust `key_hash` alone.
- Make minimal changes — do not refactor unrelated code.
- When unsure between two approaches, explain both and let Marshal choose.
- `resources/` and `CLAUDE.md` are committed to GitHub but export-ignored from the Packagist
  dist via `.gitattributes`. Never move them into `src/`.

## Source-of-truth documents (read before implementing)

All in `resources/docs/` (git-tracked, export-ignored from the Packagist dist). This repo is
canonical for every document below — where the skeleton repo carries a mirror, this copy wins.

- `PRD.md` — WHY this release exists: purpose, audience, scope, non-negotiable constraints,
  1.0.0 acceptance gate. Start here for orientation.
- `ReleaseNotes_1.0.0.md` — WHAT ships: every component's requirements (§1–§31). Canonical spec.
- `GapAnalysis_BuildPlan_1.0.0.md` — WHEN/in what order: 8 dependency-sequenced phases,
  resolved decisions, acceptance gate detail.
- `Architecture.md` — WHY each structural decision was made (namespace, PHP floor, middleware
  and Console boundaries, PSR strategy, facade/adapter pattern, Checkout scheduling, data
  conventions). Read before questioning why something is structured the way it is.
- `API_Contracts.md` — the method-level public API surface: every service/middleware's
  signatures. What application code and the skeleton write against.
- `CrossRepoContracts.md` — the boundary contract with `monad/skeleton`: entry-point
  signatures, Console kernel contract, stable command names, setup-owned table ownership,
  Jsonify↔Request contract, PSR bridge decision. Narrowing anything here is semver-major.
- `DDL.sql` — the two setup-owned table definitions (`sessions`, `caches`), consolidated.
- `DeploymentTopology.md` — runtime requirements, statelessness properties, storage/cache
  backend topology, outbound network dependencies, health-check scope.
- `ReleasePolicy.md` — semver rules, tagging order, CHANGELOG discipline, deprecation policy,
  Packagist publication checklist.
- `TestingStrategy.md` — test tiers by risk (security-critical first), coverage philosophy,
  CI requirements, skeleton-integration smoke testing.
- `RepoMap.md` — final directory trees for both repos.
- `ReleaseNotes_1.2.0.md` — WHAT ships in 1.2.0 (Checkout + StripeCheckout), what explicitly
  does not, and the three §9 specification gaps resolved there. Canonical for Checkout;
  `ReleaseNotes_1.0.0.md` §9 is the frozen original spec and is not edited.
- `ReleaseNotes_1.3.0.md` — WHAT ships in 1.3.0 (PaddleCheckout), and four further §9
  decisions: that the gateway roster is illustrative rather than closed, and the three places
  Paddle's behaviour differs from a conventional PSP (no gateway-hosted page, no idempotency
  keys, asynchronous refunds). Read before adding any adapter beyond the reserved eight.
- `ReleaseNotes_1.4.0.md` — WHAT ships in 1.4.0 (PaddleSubscription, SubscriptionLedger, the
  `checkout_subscriptions` table, the `SpeaksPaddle` extraction), and eight further §9 decisions.
  Read before touching subscriptions. The three most load-bearing: a subscription is born from a
  transaction so `createCheckout()` returns a `txn_` and never a `sub_` (§2.3); `past_due` maps
  to `Pending` for a subscription and `Failed` for a one-time payment, which is why
  `mapTransactionStatus()` is abstract on the shared trait (§2.6); and `checkout_subscriptions`
  is mutable, so its idempotency is an honestly weaker monotonic guard rather than the
  unique-index guarantee `TransactionLedger` gives (§2.5).
- `ReleaseNotes_1.5.0.md` — WHAT ships in 1.5.0 (`Services\Scheduler`, its cron parser and run
  ledger, `schedule:install` and `schedule:run`), and nine further decisions. Read before
  touching scheduled work. The three most load-bearing: this is the first service the frozen
  1.0.0 spec never contemplated, and §2.1 records that scope expansion rather than assuming it
  (§9's "illustrative roster" hatch does not reach a new service); the guarantee is **at most
  one run per job per minute cluster-wide, not at-least-once** (§2.4); and `schedule:run`
  prints nothing when nothing happened, which is why its crontab line is documented without
  `> /dev/null 2>&1` (§2.8).
- `ReleaseNotes_1.6.0.md` — WHAT ships in 1.6.0 (`Services\Mail`, its value objects and MIME
  builder, seven `MailAdapters\*`, and the `MailerPool` that gives optional failover), and
  sixteen decisions. Read before touching mail. The three most load-bearing: `Mail` declares
  **no constructor** — the first Clarity abstraction whose implementations do not share one,
  since SMTP has neither an API key nor an HttpClient (§2.2); failover keys on **whose fault
  it is** (`FailureScope::Mailer` vs `::Message`), never on the status code, which is why a
  `401` fails over and a malformed recipient does not (§2.4); and the guarantee is **at least
  once, not exactly once** — the honest inverse of the Scheduler's, because no cross-provider
  idempotency key exists (§2.5). `MimeMessage` never emits a `Bcc:` header and header
  injection is refused at construction (§2.12, §2.13) — both security-critical.
- `ReleaseNotes_1.7.0.md` — WHAT ships in 1.7.0 (the catalogue-price route into
  `createCheckout()`, `catalogPriceId` on both Paddle adapters, `forCatalogPrice()`), and seven
  decisions. Read before touching how a sale is priced. The three most load-bearing: the plan
  stays **adapter configuration** rather than reopening the frozen `CheckoutRequest`, which is
  1.4.0 §2.4 applied unchanged (§2.2); **catalogue mode omits `currency_code`**, because Paddle
  silently *converts* a disagreeing currency instead of refusing it (§2.4); and
  `CheckoutRequest::$amount` is **inert** in catalogue mode, so the idiom is `Money(0, $currency)`
  and the real figure is read back off `CheckoutSession::$amount` (§2.3).
- `ReleaseNotes_1.8.0.md` — WHAT ships in 1.8.0 (`LLMAdapters\AnthropicStructuredOutput`, the
  `structuredOutput` and `workspaceId` constructor arguments on `Anthropic`, and the
  `max_completion_tokens` fix on `OpenAI`), and seven decisions. **Read §3 before trusting any
  mocked adapter test to say anything about a provider.** This is the release in which Clarity's
  LLM adapters were driven against live providers for the first time, and that run found two
  defects shipped since 1.0.0 that no mocked test could have caught — `Anthropic` could not serve
  an unscoped API key (§1.3), and `OpenAI` could reach **no current model at all** (§1.4) — while
  disproving a third the repo had asserted without measuring (1.7.2's `temperature` claim, now
  corrected in the CHANGELOG). The three most load-bearing decisions: **both
  mechanisms ship because neither reaches every Anthropic model**, and a model id does not say
  which it supports, so the choice is the caller's and is made at construction (§2.1); the
  default stays `ForcedTool` as a **compatibility decision rather than a preference** — a minor
  may add but may not change what existing code does, so the mechanism Anthropic now recommends
  is opt-in (§2.3); and the adapter **neither validates nor strips** a schema against native
  mode's documented restrictions, because checking would mean walking arbitrary JSON Schema
  against a list this repo cannot keep current and stripping would silently weaken what the
  caller wrote — Anthropic's own response is the evidence (§2.4).
- `ReleaseNotes_1.9.0.md` — WHAT ships in 1.9.0 (`Gemini::generateImage()` for the Nano Banana
  image models, and the four `Services\LLM\` image value objects), and twelve decisions.
  Its live gate was met before the tag, and one of its decisions (§2.12) exists only because a
  live run caught what the mocked suite asserted. Read before touching image generation. The
  three most load-bearing:
  image generation is a **public method on the adapter, not on the `LLM` contract** (§2.1); it
  speaks the **Interactions API** while `complete()` stays on legacy `generateContent` (§2.2). Both
  send the key as an `x-goog-api-key` header: `complete()` moved off `?key=` in 1.12.2, which
  closed 1.8.0 §2.7 item 3, so §2.3's "two ways" is history; and
  every request is sent with **`store: false`**, because Google documents no default or
  retention period and a stored request holds the caller's reference images (§2.6).
- `ReleaseNotes_1.10.0.md` — WHAT ships in 1.10.0 (image input for `complete()`: an optional
  `images` key on user messages, sent by all four adapters), and fourteen decisions. Read before
  touching how an `LLMRequest` message is shaped. The three most load-bearing:
  - Images get a **key beside `content`, never a wider `content`**, because code that reads
    `content` as a string must never be handed an array (§2.1).
  - A request without images stays **byte-for-byte unchanged**, and no existing test was
    modified to prove it (§3).
  - A custom `LLM` subclass written before 1.10.0 **silently ignores `images`**. That is
    documented rather than guarded, because the only guard is an abstract method, which is
    semver-major (§2.10).
- `ReleaseNotes_1.11.0.md` — WHAT ships in 1.11.0 (`CheckoutAdapters\StripeSubscription`, the
  `SpeaksStripe` trait extracted from `StripeCheckout`), and the decisions that shaped them.
  FROZEN since the tag; its live gate is recorded in §5.3. Read before touching Stripe recurring
  billing.
  The three most load-bearing:
  - The adapter **pins its own API version `2026-09-30.endive`** while `StripeCheckout` stays on
    `2024-06-20`, and both parsers read the **pre-basil and basil+ webhook shapes**, because
    Stripe renders an event in the endpoint's version, not the one the adapter sends (§2.1).
  - **`resume()` must pay the open resume invoice itself**, because Stripe never collects it and
    the subscription stays `paused` until someone does (§2.2).
  - **Every signup's first invoice raises `invoice.paid`**, which `TransactionLedger` cannot
    record because it was never `open()`ed. This is the renewal-recording gap Stripe shares with
    Paddle, so a webhook handler routes on the reference prefix (§2.7).
- `ReleaseNotes_1.12.0.md` — WHAT ships in 1.12.0 (`Checkout\IdempotencyKeyReusedException`), and
  the decisions behind it. FROZEN since the tag. Read before adding an exception
  type or touching how a Stripe call sends its idempotency key. The three most load-bearing:
  - **`CheckoutException` is no longer `final`, and that is one-way.** Restoring `final` breaks
    every subclass written since, so it is semver-major (§2.2).
  - **Every keyed Stripe call goes through `SpeaksStripe::sendKeyed()`** (or `changePlan()`'s
    `sendUnderKey()`), and `send()` takes no key. Beware that PHP silently drops an extra argument,
    so a key handed to `send()` is never sent: a test asserting the `Idempotency-Key` header is
    what catches that (§2.4).
  - **Each message gives the advice that is safe for its call.** A fresh key for a checkout
    session charges nothing, though the earlier session stays payable until it expires, and a
    fresh key for a refund can refund twice. So Stripe's own "try another key" is never passed
    through (§2.5).
- `ReleaseNotes_1.13.0.md` — WHAT ships in 1.13.0 (`HEAD` on every GET route,
  `Response::withoutBody()`, and `Allow` on every 405), and the decisions behind it. FROZEN since
  the tag. Read before touching how `Route::dispatch()` matches a method or emits a response. The
  three most load-bearing:
  - **A `HEAD` runs the GET route's middleware and controller**, so its status and headers are
    the GET's, and `$request->method()` stays `'HEAD'` (§2.2).
  - **Clarity removes the body itself** rather than trusting the server, so a `stream()` callback
    never runs and `toPsr7()` carries no body for a `HEAD` (§2.3).
  - **Headers a stream callback sets with `header()` are not sent for `HEAD`.** RFC 9110 allows
    that, and running the callback would hang an endless stream; `withHeader()` is the way (§2.4).
- `ReleaseNotes_1.14.0.md` — WHAT ships in 1.14.0 (`Blueprint::text()`'s `size` argument and
  `Schema\TextSize`), and the decisions behind it. FROZEN. Read before touching Schema's column
  types. The three most load-bearing:
  - **A named size, not a byte length**, because PostgreSQL and SQLite have one `TEXT` type
    with no 64 KB tier, and a length would suggest a limit they don't apply (§2.1).
  - **A `text()` without a size emits exactly `TEXT`**, on every dialect, as before (§2.3).
  - **There is still no change-column.** SQLite can't change a type in place, so a column is
    widened by dropping it, adding it again at the new size, and refilling it (§2.4).
- `ReleaseNotes_1.15.0.md` — WHAT ships in 1.15.0 (`Checkout\Subscriptions` and the Checkout
  contract suite), and the decisions behind them. FROZEN. Read before touching a subscription
  adapter's public methods or adding a Checkout adapter. The three most load-bearing:
  - **One type, not one behaviour.** Each adapter still refuses an option its gateway cannot
    honour, so only a named subset of options is portable (§2.4).
  - **The interface is closed, and its parameter names are contract.** Adding a method is
    semver-major, and `SubscriptionsTest` compares the names by reflection (§2.5, §2.6).
  - **An adapter that cannot pass the contract suite is a decision for release notes**, never
    an edit to the shared test to fit one adapter (§2.7).
- `ReleaseNotes_1.16.0.md` — WHAT ships in 1.16.0 (`StripeSubscription::paymentMethodUpdateUrl()`,
  a Billing Portal link on which the payer changes their card), and the decisions behind it.
  FROZEN. Read before touching how a Stripe payer's payment method changes. It is a method on the
  adapter alone, never on the closed `Checkout\Subscriptions` (§2.1). The three most
  load-bearing:
  - **It opens only the payment-method flow**, never the portal homepage, which can cancel or
    change plans outside the adapter's view (§2.3).
  - **No repair step, because the portal does the repair.** A `createCheckout()` subscription
    holds its card as its own default, which outranks the customer's. The portal clears that
    override, and the next renewal charged the new method. That was established live on
    `active`, `trialing` and `past_due` subscriptions, not on a `paused` one (§2.8).
  - **The URL is a bearer credential.** It is created per visit for an owner the application has
    verified, and is never stored, logged or put in an exception message (§2.11).
- `ReleaseNotes_1.17.0.md` — WHAT ships in 1.17.0 (nothing in `src/`: a deprecation and a rule),
  and the decisions behind it. FROZEN. Read before touching `MailAdapters\Smtp`'s encryption
  check, or before putting logic in a skeleton file. The three most load-bearing:
  - **From 2.0.0, `Smtp` refuses `SmtpEncryption::None` for a host that is not local**, with
    "local" defined exactly as skeleton 1.4.0's `config/mail.php` defines it (§1.1, §2.4).
  - **No runtime deprecation warning, because Mediator would make it a refusal.** It turns
    `E_USER_DEPRECATED` into an `ErrorException`, so a deprecation here is announced in writing
    (§2.3).
  - **What an existing application must receive ships in Clarity**, not through a skeleton
    updater, because no application records which skeleton it came from (§2.1).
- `ReleaseNotes_1.18.0.md` — WHAT ships in 1.18.0 (`Utils\HMAC` refusing an empty key), and the
  decisions behind it. FROZEN. Read before touching `HMAC` or how a middleware gets its secret.
  The three most load-bearing:
  - **The check lives in `HMAC`, not in the middlewares' constructors**, so it fires where a
    signature is made or checked, never at boot, and covers `SignedURL` too (§2.1).
  - **`sign()` throws and `verify()` fails closed.** A throwing `verify()` turned the 403 that the
    skeleton's `AppSecretTest` asserts into a 500 in every project that copied it (§2.2).
  - **A forging test uses `hash_hmac()`, never `HMAC::sign($data, '')`**, which now refuses.
    That is why the Checkout contract suite's helpers changed and its assertions did not (§2.5).
- `GapAnalysis_BuildPlan_1.6.0.md` — the five-phase build sequence for 1.6.0 and its
  acceptance gate. Superseded as specification by the release notes above; still live for
  sequence and for which phases remain.

**Conflict order:** ReleaseNotes defines requirements → CrossRepoContracts defines boundaries →
BuildPlan defines sequence → Architecture explains rationale. If two documents disagree, stop
and ask Marshal — do not guess or silently pick one.

## Commands

- Test: `vendor/bin/phpunit` (tests live in `resources/tests`; test priority tiers in `TestingStrategy.md`)
- This package has no runnable app; end-to-end verification happens against a local
  `create-project` of monad/skeleton pointing at this working copy via a path repository.

## Workflow

- Work one build-plan phase (or sub-phase) per session. State the current phase at session start.
- Before marking any phase done: tests green, CHANGELOG.md updated, no stray files in `src/`.
- Write PHPUnit tests alongside every class, in the same phase — never "tests later".
- Exception messages and CLI output are user-facing product surface: write them beautifully.
