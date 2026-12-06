# Monad Clarity 1.15.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.15.0 release, prepared 2026-12-06. §5.3
records the release checklist.

This document is the source of truth for WHAT ships in 1.15.0. It does not restate 1.0.0 through
1.14.1; those remain frozen for what they specified.

> **Scope note.** `Checkout`'s docblock says application code that switches gateways changes one
> constructor call and nothing else. For one-time payments that held at the type level. For
> subscriptions it did not: `PaddleSubscription` and `StripeSubscription` offered the same eight
> methods, but no type joined them, so code that managed subscriptions had to name one adapter.
> And no test held the four adapters to the same promises; each was tested only against its own
> gateway.
>
> 1.15.0 adds one interface, `Checkout\Subscriptions`, which both subscription adapters implement,
> and one contract suite that runs the same sale through all four adapters. No adapter's
> signatures or behaviour change, and `Checkout` gains no abstract method.

## 1. What ships in 1.15.0

### 1.1 `Checkout\Subscriptions`

```php
use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\Subscriptions;

public function __construct(private Checkout&Subscriptions $billing) {}
```

An interface declaring the eight methods `PaddleSubscription` and `StripeSubscription` already
shared, with the signatures they already had:

- `subscriptionReferenceOf(CallbackEvent|TransactionSnapshot $transaction): ?string`
- `retrieveSubscription(string $subscriptionReference, int $timeoutSeconds = 30): SubscriptionSnapshot`
- `parseSubscriptionCallback(string $rawBody, array $headers): SubscriptionEvent`
- `cancel(string $subscriptionReference, SubscriptionEffectiveFrom $effectiveFrom, int $timeoutSeconds = 30): SubscriptionSnapshot`
- `removeScheduledChange(string $subscriptionReference, int $timeoutSeconds = 30): SubscriptionSnapshot`
- `pause(string $subscriptionReference, SubscriptionEffectiveFrom $effectiveFrom, ?DateTimeInterface $resumeAt = null, ?ResumeBilling $onResume = null, int $timeoutSeconds = 30): SubscriptionSnapshot`
- `resume(string $subscriptionReference, SubscriptionEffectiveFrom $effectiveFrom, ResumeBilling $onResume = ResumeBilling::StartNewBillingPeriod, int $timeoutSeconds = 30): SubscriptionSnapshot`
- `changePlan(string $subscriptionReference, array $items, ProrationBillingMode $prorationBillingMode, PaymentFailureBehaviour $onPaymentFailure = PaymentFailureBehaviour::PreventChange, int $timeoutSeconds = 30): SubscriptionSnapshot`

Both adapters gain `implements Subscriptions` and an import, and nothing else.

### 1.2 The Checkout contract suite

`resources/tests/Services/CheckoutAdapters/Contract/` runs one sale through each of
`StripeCheckout`, `StripeSubscription`, `PaddleCheckout` and `PaddleSubscription`, by code typed
only as `Checkout`. The sale is opened, settled by a signed callback, re-queried, partly refunded
and recorded in `TransactionLedger`. The suite also checks the callback refusals
`Checkout::parseCallback()` promises, and that a gateway's 400 becomes a `CheckoutException`
naming the gateway. All four adapters pass all 15 tests.

### 1.3 Documentation

- `ReleaseNotes_1.4.0.md` §2.2 is amended in place (§2.2 below).
- `API_Contracts.md` documents the interface. It also corrects two errors: it gave
  `PaddleSubscription::pause()`'s `$onResume` a default of `StartNewBillingPeriod`, where the code
  has always said `null`, and it said the adapter adds seven methods above a list of eight.
- `CLAUDE.md` gains a hard rule that the interface is closed (§2.6).
- `TestingStrategy.md` says how a new adapter joins the contract suite (§2.7).
- `ReleasePolicy.md` item 7 says the `monad-www` docs change merges after the tag, not before it.
  This was found while releasing 1.14.1 and ships here.

## 2. Decisions this release records

### 2.1 An interface beside `Checkout`, not methods on it

A fifth abstract method on `Checkout` breaks every downstream adapter and is semver-major
(`ReleaseNotes_1.3.0.md` §2.4). It would also make every gateway without subscriptions throw from
a `cancel()` it cannot offer, which `ReleaseNotes_1.4.0.md` §2.2 called worse than no `cancel()`.
An interface avoids both: a gateway without subscriptions does not implement it. Application code
type-hints the intersection `Checkout&Subscriptions`, available since PHP 8.1.

### 2.2 It overrides one sentence of 1.4.0 §2.2

1.4.0 §2.2 said an application that wants subscriptions types the adapter class. That held while
`PaddleSubscription` was the only one. With `StripeSubscription` beside it since 1.11.0, one type
now stands for either. Marshal confirmed the override, and the sentence is amended in place,
marked *Overridden in 1.15.0* as `ReleaseNotes_1.11.0.md` marks its own superseded step. The
section's reasoning is unchanged.

### 2.3 The interface declares what the adapters already had

Its eight signatures are the adapters' own, so neither adapter changes a line of behaviour.
`StripeSubscription::changePlan()` keeps a trailing `?string $idempotencyKey`, which the
interface does not declare, because Paddle accepts no idempotency keys on any endpoint
(`ReleaseNotes_1.3.0.md` §2.3). PHP allows an implementation an extra optional parameter, so the
key stays available on the adapter. Through the interface, an immediate-proration `changePlan()`
carries no key on either gateway and is unsafe to retry blindly.

### 2.4 One type, not one behaviour

Each adapter still refuses, before any request, an option its gateway cannot honour. The
interface's docblock and `API_Contracts.md` name the subset every adapter accepts:

- `cancel()` with either `SubscriptionEffectiveFrom`;
- `pause()` with `Immediately` only, and no `$resumeAt` or `$onResume`;
- `resume()` with `Immediately` only, and either `ResumeBilling`;
- `changePlan()` with `ProratedImmediately`, `ProratedNextBillingPeriod` or `DoNotBill`.

Two differences survive the shared type. A catalogue `SubscriptionItem` names a gateway-specific
price id (`pri_…` or `price_…`). And a null from `subscriptionReferenceOf()` means "not yet" on
Paddle even after the transaction settles, because Paddle creates the subscription
asynchronously, but only "the session is still open" on Stripe.

### 2.5 Parameter names are part of the contract

A caller may pass any argument by name, so a renamed parameter breaks it. PHP checks an
implementation's parameter types against its interface at class load, but not its parameter
names. `SubscriptionsTest` compares each adapter's names with the interface's by reflection, and
calls every method through the intersection type with named arguments.

### 2.6 The interface is closed

Adding a method to `Subscriptions` breaks every application's own implementation of it, so it is
semver-major for the same reason a fifth abstract method on `Checkout` is. A subscription
capability only one gateway has stays a public method on that adapter. `CLAUDE.md` records this as
a hard rule beside the `Checkout` one.

### 2.7 The contract suite asserts only what every gateway promises

A refund's own status, the reference a refund reports, a payment reference and a redirect URL's
contents legitimately differ between gateways, so none is asserted. A redirect URL may be null,
since a custom checkout page (§9.5, still open) has none. The scenario issues one partial refund,
because live Paddle refuses a second adjustment while the first awaits review.

Each subclass supplies only its adapter and its gateway's wire format, with shapes taken from the
adapter's own suite, and each fake gateway answers only the requests the scenario makes. An
adapter that cannot pass is a defect in the adapter or a gap in the contract. Either is decided in
release notes, never by editing the shared test to fit one adapter.

## 3. Explicitly NOT in 1.15.0

- **No new adapter.** The eight reserved namespaces stay unbuilt.
- **No subscription method on `Checkout`** (§2.1).
- **No idempotency on Paddle.** Paddle has none to offer (§2.3).
- **The contract suite does not cover** the subscription methods, Paddle's hosted-link mode (it
  uses `paymentPageUrl`), catalogue-price mode, or retries. Each adapter's own suite still does.

## 4. Compatibility

Semver **minor**. One interface is added.

- **Signatures:** none changes. `PaddleSubscription` and `StripeSubscription` gain an
  `implements` clause, which no caller can observe except through `instanceof`.
- **Behaviour:** unchanged. No request, response, mapping or exception message changes.
- **Implementers:** an application's own subscription adapter may implement the interface. Once
  it does, a method added to the interface would break it, which is why §2.6 makes the interface
  closed.
- **Untouched:** no new table, `mitosis` command or Composer dependency; no entry-point or
  `Console::run()` change. `CrossRepoContracts.md` is untouched. `RepoMap.md` gains
  `Subscriptions.php`, so the skeleton's mirror needs the same line (§5.3, item 8).

## 5. Verification

### 5.1 No live run

`TestingStrategy.md` drives every Checkout adapter live against its gateway's sandbox before a
tag, because a mocked suite signs with the same helper it verifies with. 1.15.0 made no live run.
The release changes nothing an adapter sends, receives or parses. Its only change to `src/` is an
interface and the `implements` clause on two adapters, and every per-adapter suite passes
unmodified. That is the standard `TestingStrategy.md` sets for extracting shared code, a change
that likewise should alter no behaviour. The contract suite is mocked too, so it adds no live
evidence. Each adapter's live evidence is the run recorded in the release that last changed what
it sends. Marshal confirmed before the tag that the four adapters are fit to release on that
basis.

### 5.2 Tests

- **`SubscriptionsTest`, 10 tests:** every interface method called through `Checkout&Subscriptions`
  on both gateways with named arguments, and each adapter's parameter names compared with the
  interface's.
- **The contract suite, 15 tests on each of four adapters, 60 in all.** Seven deliberate breaks,
  each made and reverted one at a time, failed exactly the tests they should have:
  - a status mapping;
  - `StripeCheckout` refunding a `cs_` without resolving its PaymentIntent;
  - case-insensitive header matching in `Checkout`;
  - a partial refund's amount;
  - the reference a callback names;
  - deleting the empty-secret guard from `SpeaksStripe`, then from `SpeaksPaddle`. The suite tests
    that guard with a callback forged with the empty key.
- **No existing test was modified.** The suite is 1562 tests, green on PHP 8.2 to 8.5 in CI.

### 5.3 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what
was done in this repository before the tag. Items 4, 6, 8 and 9 were ticked by a post-tag record,
and item 7 once its page was live.

- [x] 1. `CHANGELOG.md` has its `[1.15.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, and the branch
  alias is now `1.15.x-dev`.
- [x] 3. Full PHPUnit suite green: 1562 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.15.0 from Packagist.
  `composer show` reported `v1.15.0` at `09f299e`, and `Checkout/Subscriptions.php` was present
  in the installed dist, with `resources/` and `CLAUDE.md` absent. On MySQL 8.4.13, `setup`
  created both tables, and after `migrate` every check passed and the exit code was 0.
- [x] 5. `.gitattributes` `export-ignore` list current. The one new source file,
  `src/Services/Checkout/Subscriptions.php`, belongs in the dist. The new tests sit under
  `resources/`, which is excluded.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.15.0` is on `09f299e`, the merge
  of #54. Packagist lists `v1.15.0` at that commit, and the GitHub Release is Latest. Its
  `release` webhook reached `monad.gaiaco.io`, whose changelog shows 1.15.0 as a minor release.
- [x] 7. Website documentation. The interface is user-facing, so `monad-www` #51 adds an "Accept
  either subscription gateway" section to `/docs/services/checkout`. It was opened as a draft
  before the tag, moved to 1.15.0 once Packagist listed it, merged and deployed. The live page
  serves the section with its Clarity 1.15.0 marker.
- [x] 8. Skeleton mirrors. `RepoMap.md` drifted, because it gained `Subscriptions.php`. It was
  synced in `monad-skeleton` #30 and is now byte-identical to the `v1.15.0` copy.
  `CrossRepoContracts.md` was byte-identical throughout.
- [x] 9. README Status line: this repository's is `1.15.0`, and the skeleton's "resolves to"
  line says `1.15.0` (`monad-skeleton` #30).
