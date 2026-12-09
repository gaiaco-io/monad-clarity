# Architecture.md — monad/clarity

Resolved architectural decisions for the Clarity core library, with rationale. This document
records WHY; `ReleaseNotes_1.0.0.md` records WHAT; `CrossRepoContracts.md` records the
compatibility promises that follow from these decisions. Where documents disagree, stop and ask Marshal.

## 1. Two-package split

Monad ships as two Composer packages: `monad/skeleton` (the application scaffold, cloned
once via `create-project` and owned by the developer forever) and `monad/clarity` (this
repo — the core library, installed to `vendor/` and upgraded via `composer update`).

Rationale: structurally enforces "do not modify Monad core" — nobody edits `vendor/` by
accident — and lets every scaffolded app receive core fixes with one command. Mirrors the
Laravel `laravel/laravel` vs `laravel/framework` split and the Symfony `symfony/skeleton` model.

**What an existing application must receive lives in Clarity.** The skeleton is copied once,
so a change made only to a skeleton file reaches new projects and no others. Anything an
application already in production needs, a security check above all but also a correctness fix
or a safer default, is therefore built in Clarity, where `composer update monad/clarity`
delivers it, and the skeleton file only passes values in. A skeleton release is then a change
to how *new* projects start, and each one says, file by file, what an existing application may
want to copy (`ReleasePolicy.md`, "Skeleton releases").

Skeleton 1.4.0 is the case that set this rule. Its refusal of unencrypted SMTP to a public
host was written into `config/mail.php`, so it reached no application created before it.
Frameworks that copy a template once (Laravel, Phoenix, Django) keep that template small for
the same reason; Symfony Flex and Rails instead ship an updater that merges template changes
into an edited copy. Monad takes the first route, and builds an updater only if skeleton drift
becomes a recurring cost.

## 2. Namespace

Root namespace is `Monad\Clarity\`, PSR-4 mapped to `src/` (`"Monad\\Clarity\\": "src/"`).

Rationale: a bare `Clarity\` root would claim a generic namespace with collision risk on
Packagist; `Monad\Clarity\` is collision-proof and matches the vendor/package naming already
in use. Namespace segments must match directory names exactly — PSR-4 is case-sensitive.

## 3. PHP version floor

`>=8.2`.

Rationale: PHP 8.1 exited security support before 26.07's release; shipping a new framework
against an EOL floor invites avoidable criticism. 8.2/8.3 also provide readonly classes and
typed constants that suit Clarity's "elegant coding" principle.

## 4. Middleware boundary

Middleware *engines* live in Clarity (`Monad\Clarity\Middlewares\*`); thin extension classes
live in the skeleton's `app/Middlewares/`, extending the Clarity engines for developer
customisation.

Rationale: authentication, CSRF, and rate limiting are exactly the code that must receive
security patches via `composer update`. Shipping the logic as copy-once skeleton code would
make every scaffolded app permanently unpatched against the engine that matters most.
Developers retain freedom to customise via the extension classes, satisfying the "freedom"
principle without sacrificing patchability.

## 5. Console / mitosis boundary

The `mitosis` executable is a thin stub in the skeleton, frozen at `create-project`:

```php
#!/usr/bin/env php
<?php
require __DIR__ . '/config/bootstrap.php';
exit(Monad\Clarity\Services\Console::run($argv));
```

The console **kernel** — argument parsing, command dispatch, `app/routes/cli.php` loading,
output formatting, exit codes — lives at `Monad\Clarity\Services\Console`
(`src/Services/Console.php`). The 19 built-in **command classes** live under
`Monad\Clarity\Console\*` (`src/Console/`).

Rationale for the split within Clarity itself: `Services\Console::run()` is the one symbol
the frozen skeleton stub calls, so it is the stable, semver-locked contract surface. The
command classes are internals invoked *by* the kernel — free to be added to, reorganised, or
refactored in any minor release without breaking a single scaffolded app, because nothing
outside Clarity references them directly. This mirrors Laravel's `artisan` (skeleton) /
`Illuminate\Foundation\Console\Kernel` (framework) split.

## 6. PSR compatibility strategy

- **PSR-3** (Logger), **PSR-16** (Cache), **PSR-18** (HttpClient): implemented directly.
  Each is a small, stable interface with no ergonomic conflict with Monad's native API style.
- **PSR-7** (Request/Response): NOT implemented directly. Full PSR-7 immutability semantics
  conflict with the ergonomic accessor API specified in §20 (`$request->input('email')`,
  `$request->json('customer.name')`, etc.). Instead, Request/Response stay Monad-native and
  expose `toPsr7()` / `fromPsr7()` bridge methods, satisfying "compatible with PSR-7" (§20.7)
  without contorting the core API.

Rationale: adopt PSRs where they cost nothing and buy interoperability; bridge rather than
adopt where the PSR's design assumptions would fight the framework's own elegance principle.

## 7. Service/adapter facade pattern (LLM, Checkout, Mail)

Multi-provider services follow one shape: a thin facade defining the shared contract
(`Services\LLM.php`, `Services\Checkout.php`, `Services\Mail.php`) plus a subdirectory of
one-class-per-provider adapters (`Services\LLMAdapters\*`, `Services\CheckoutAdapters\*`,
`Services\MailAdapters\*`).

Rationale: provider APIs differ enough in request/response shape that a single file per
service would either grow into an unmaintainable mega-class or hide adapter logic inside
conditionals — the opposite of "every line has a meaningful purpose." One file per adapter
keeps each translation layer small, testable, and independently versionable.

**A facade defines the contract. It defines a shared constructor only when every
implementation genuinely shares one** (amended in 1.6.0 — `ReleaseNotes_1.6.0.md` §2.2).
`LLM` and `Checkout` both fix `(string $apiKey, HttpClient $httpClient)` on the base, which
holds because every LLM provider and every payment gateway is an HTTP API reached with one
bearer credential. `Mail` is where that stopped being true: `Smtp` has no API key and no
`HttpClient` — it has a host, credentials and an encryption mode, and speaks to a socket —
while `AmazonSes` has an injected client object and no credential of its own at all. Forcing
those through a two-argument base would mean an adapter storing its password in a property
named `$apiKey` and an `$httpClient` it never uses, which is a lie in the type signature told
to preserve a symmetry that is only skin deep. So `Mail` declares abstract methods and
nothing else, and what its HTTP adapters share lives in a trait
(`MailAdapters\SpeaksHttpApi`) that the socket adapter does not use.

The general rule this leaves: put on the base what every implementation has, put in a trait
what most of them share, and let each adapter declare the rest.

## 8. Checkout deferral — lifted in 1.2.0

`Services\Checkout` and `Services\CheckoutAdapters\*` were specified (§9) but **deferred**
through 1.0.0 and 1.1.0 — not built, not released, not present on `main`, namespace reserved.

Original rationale: seven-plus payment gateway integrations are a permanent maintenance
obligation (gateway APIs change independently of Clarity's release cycle) and were the single
largest scope risk in 1.0.0. Deferring decoupled that release's timeline from gateway API
stability.

**This deferral was lifted for 1.2.0**, which ships the Checkout facade, the transaction
ledger, and the first adapter (`StripeCheckout`); 1.3.0 adds a second, `PaddleCheckout`. See
`ReleaseNotes_1.2.0.md` and `ReleaseNotes_1.3.0.md` for the exact scope of each. The reasoning
that produced the deferral is unchanged and still governs how further gateways arrive: each is
built end to end and ships in its own minor release, never as a stub. Eight of the nine
gateways in §9.3/§9.4 remain unbuilt, and their absence is an absent file rather than a
placeholder class — the "no placeholders" rule applies to an in-progress service exactly as it
applied to a deferred one. §9's roster is illustrative rather than closed, which is what lets
a gateway it never named be built at all (`ReleaseNotes_1.3.0.md` §2.1); the rate at which
gateways are added is still governed by the maintenance obligation above.

Two structural consequences of Checkout being stateful, where LLM is not:

- The facade stays a pure adapter contract (§7). Persistence lives beside it rather than inside
  it, so every gateway shares one implementation instead of each carrying a copy of identical
  database logic, and neither half needs the other to be tested.

  The unit of sharing is **one ledger per entity kind, not one ledger for everything**.
  `Services\Checkout\TransactionLedger` holds transactions, their insert-only status history,
  and refunds; 1.4.0 added `Services\Checkout\SubscriptionLedger` beside it rather than growing
  the first. The reason is that `TransactionLedger`'s value is two invariants a reader can rely
  on — status rows are only ever inserted, and every write a gateway can deliver twice is keyed
  on that gateway's own id under a unique index — and **neither holds for a subscription**, which
  is a single mutable row guarded by a monotonic timestamp instead. Folding it in would have
  turned a class whose worth is two crisp invariants into one whose invariants have exceptions.
  Both remain gateway-agnostic, which is the property this bullet is actually about. See
  `ReleaseNotes_1.4.0.md` §2.5 for the full argument and for the weaker guarantee it accepts.
- The checkout tables are **not** setup-owned. `mitosis setup` still creates exactly
  `sessions` and `caches`; the checkout tables come from `mitosis checkout:install`, keeping
  payment tables opt-in for applications that take no payments. See §9 and
  `CrossRepoContracts.md` §8. That command is re-runnable and skips tables already present,
  which is how a release that adds a checkout table upgrades an existing application without
  shipping a migration.

## 9. Data conventions

- Built-in tables (`sessions`, `caches`) use `DATETIME` (second precision) uniformly — PSR-16
  TTLs are integer seconds, so no higher precision is needed, and uniform precision across
  built-in tables is simpler to reason about than mixed precision.
- Primary keys default to UUID `char(36)`, with Schema service offering a configurable
  integer option (§10.5).
- `sessions.user_id` is **nullable** — supports guest/pre-login sessions and, specifically,
  DB-backed CSRF token storage before authentication (§13.2 requires DB-backed CSRF tokens
  via the `sessions` table; CSRF tokens are needed on login forms, before a user exists).
- `caches.key_hash` is `BINARY(32)` (SHA-256 of the cache key) as primary key, sidestepping
  long-key index limits. The DB cache driver must compare the stored `cache_key` on read
  rather than trusting the hash alone — cheap, and makes the driver provably correct against
  the (theoretical) risk of hash collision.

## 10. Distribution hygiene

`resources/` and `CLAUDE.md` are committed to GitHub (version-controlled, full history) but
excluded from the Packagist distribution via `.gitattributes` `export-ignore`. End users
installing via Composer never receive internal planning documents or AI-assistant guardrails;
contributors working from the git repository see everything.

## 11. What Clarity is not

No agents, tool orchestration, vector databases, memory, or prompt pipelines in the LLM
service (§11.4) — it is a thin, provider-agnostic request/response contract, not an
agentic framework. No SPA framework assumptions anywhere in the core. No implicit "magic" in
View rendering (§24.4) — resolution, data merging, and layout application are explicit steps.

## 12. Scheduler — where the schedule lives, and why it is one crontab line (1.5.0)

`Services\Scheduler` follows §8's stateful shape, not §7's facade/adapter one: §7 is for
*multi-provider* services, and a scheduler has no providers, so there is no
`SchedulerAdapters\*` and never will be. The facade holds the registry; `Scheduler\JobLedger`
holds the persistence beside it; `Console\ScheduleRun` is the only thing that joins them.

Three decisions worth recording:

- **Monad owns the schedule, cron owns only the heartbeat.** One crontab line
  (`* * * * * php mitosis schedule:run`) forever; job definitions live in
  `app/routes/cli.php`, which the kernel already loads before every dispatch. The alternative
  — one crontab entry per job — needs no cron-expression parser, but puts the schedule on the
  server instead of in the codebase, where it is invisible to code review, absent from a
  deploy, and has to be edited by hand on every node. The parser is written in-house, as
  1.4.0 wrote recurring billing without a new Composer dependency.
- **The lock is a database row, because the framework promises horizontal scaling.**
  `DeploymentTopology.md` §2 obliges any new stateful feature to have a shared-backend story;
  a lock file under `storage/` would mean every due job fires once per node. The claim is an
  atomic INSERT against a unique `(job, due_at)` index — the shape `Checkout\SubscriptionLedger`
  already uses to settle two simultaneous deliveries, portable to MySQL, PostgreSQL and
  SQLite alike, and needing neither a transaction nor `SELECT ... FOR UPDATE`.
- **`scheduled_runs` is not setup-owned.** It is created by `schedule:install`, re-runnable and
  opt-in, exactly as the checkout tables are and for the same reason (§8, and
  `CrossRepoContracts.md` §8): an application that schedules nothing carries no table it never
  reads. The setup-owned set stays exactly `sessions` and `caches`.

Clarity supplies the command; it does not supervise anything. Installing the crontab entry is
the deploying team's job, and `DeploymentTopology.md` §6 keeps process supervision out of this
repo's scope — there is no daemon here, and there will not be one.
