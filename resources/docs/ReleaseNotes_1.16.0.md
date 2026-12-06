# Monad Clarity 1.16.0 Release Notes

**Status:** FROZEN — canonical specification for the 1.16.0 release, prepared 2026-12-06. §5.3
records the release checklist.

This document is the source of truth for WHAT ships in 1.16.0. It does not restate 1.0.0 through
1.15.0; those remain frozen for what they specified. The build sequence and the live spike's
evidence are in `GapAnalysis_BuildPlan_1.16.0.md`.

> **Scope note.** A payer whose subscription runs through `StripeSubscription` had no way to
> change the card it is charged to. Their only path was a new checkout, which starts a second
> subscription. 1.16.0 adds one public method to `StripeSubscription` that opens Stripe's Billing
> Portal on its payment-method form. Stripe hosts the page, and the payer returns to the
> application when they finish. Nothing else changes.

## 1. What ships in 1.16.0

### 1.1 `StripeSubscription::paymentMethodUpdateUrl()`

```php
// In the application's "change card" controller, after confirming the signed-in user owns $sub.
$url = $stripeSubscription->paymentMethodUpdateUrl($sub, returnUrl: 'https://shop.test/account/billing');

return Response::redirect($url);   // Stripe's page; the payer comes back to returnUrl
```

```php
public function paymentMethodUpdateUrl(
    string $subscriptionReference,
    string $returnUrl,
    int $timeoutSeconds = 30,
): string
```

It makes two requests:

1. `GET /subscriptions/{sub_}`, to read the subscription's `customer`. A bare id or an expanded
   object are both accepted.
2. `POST /billing_portal/sessions`, with these fields and no `Idempotency-Key`:
   - `customer`
   - `return_url`
   - `flow_data[type]=payment_method_update`
   - `flow_data[after_completion][type]=redirect`
   - `flow_data[after_completion][redirect][return_url]`

It returns the session's `url`.

It refuses each of these with a `CheckoutException`, before any request is made:

- a reference that is not a `sub_`. A `cs_` gets `assertSubscriptionReference()`'s existing
  message, which points at `subscriptionReferenceOf()`;
- a `$returnUrl` that is not an absolute http(s) URL, by the rule `CheckoutRequest` applies to its
  own URLs: `returnUrl must be an absolute http(s) URL, got "…".`

It also throws a `CheckoutException` when the subscription carries no readable customer, without
calling the portal. Stripe's own refusals surface as the usual `CheckoutException` naming the
gateway.

### 1.2 Documentation

- `API_Contracts.md` documents the method under "Subscriptions — Stripe".
- `CLAUDE.md` gains this document in its source-of-truth list.

## 2. Decisions this release records

Marshal took every recommendation in `GapAnalysis_BuildPlan_1.16.0.md` §2 on 2026-12-06.

### 2.1 A method on the adapter, not on `Subscriptions`

`Checkout\Subscriptions` is closed (`ReleaseNotes_1.15.0.md` §2.6), and only one adapter has this
capability. So it is a public method on `StripeSubscription` alone. No interface is created for
one adapter, because `CLAUDE.md` declares an opt-in interface only once two adapters share a
capability. Code typed `Checkout&Subscriptions` must hold a `StripeSubscription` to call it.

### 2.2 It takes a `sub_`

Every other `StripeSubscription` operation takes a `sub_`, and the application already holds one
in `SubscriptionLedger`. The adapter reads the customer off the subscription, which costs one GET.
A `cus_` would save that request, and the ledger does persist `customer_reference`. But the
method would then be about a customer rather than a subscription. The parameter is named
`$subscriptionReference`, as every interface method's is, so a later shared interface can adopt
the method unchanged.

### 2.3 The payment-method flow, not the whole portal

The session is deep-linked to `payment_method_update`, so the payer sees that form and nothing
else. That matters because the portal homepage can offer cancellation and plan changes outside
the adapter's view, depending on the Dashboard configuration. The configuration a sandbox created
by itself enabled cancellation (§2.10). A homepage method can be added later as a second method,
without changing this one.

### 2.4 It returns the URL as a string

The URL is the only part of the session an application acts on. The session carries no expiry,
and its `bps_` id serves no later call, so no value object is added.

### 2.5 The payer is redirected back to `$returnUrl`

`after_completion` redirects to `$returnUrl`, which is also sent as the top-level `return_url`.
One required argument covers both "I'm done" and "go back". It has no default, because Stripe
would otherwise fall back to a Dashboard setting the code cannot see.

### 2.6 The account's default configuration

No `configuration` id is accepted. The session uses the account's default portal configuration.
A `?string $configurationId` would be purely additive, so it can come when someone needs it.

### 2.7 No idempotency key, and no refusal by status

The session moves no money and is meant to be created fresh on every visit. A retry makes a second
short-lived URL and nothing else. So the POST goes through the unkeyed `send()`
(`ReleaseNotes_1.12.0.md` §2.4), and a test pins the absence of the header.

No status is refused locally. A `past_due` subscription is the commonest reason to change a card.
Whether a cancelled customer may manage their cards is the application's decision. Stripe itself
serves a cancelled subscription's customer (§5.1, L8).

### 2.8 The new method is what renewals charge

This was the open question, and only a live run could settle it. Stripe's subscription object says
its own `default_payment_method` "takes precedence" over the customer's, and the portal flow sets
only the customer's. The run established three things:

- A subscription from `createCheckout()` holds the checkout's card as its own
  `default_payment_method`, with the customer's default `null`.
- Completing the portal flow on an `active` subscription **clears** that override and sets the
  customer's default to the payer's new method.
- That subscription's next `subscription_cycle` invoice is paid by the new method.

So the method needs no repair step. The plan's fallback, which moved the card onto the customer
before opening the portal (branch B), was not built.

**What was measured, and what was not.** The flow was completed on three subscriptions, each
built on a test clock with exactly `createCheckout()`'s form plus `customer`:

- one `active` (L2 and L3);
- one `past_due`, where the override was cleared too (L4);
- one `trialing`, where the override was cleared too, and the first charge after the trial was
  paid by the new method (L9, added after the final review asked for it).

It was **not** run on a `paused` subscription, nor on one `createCheckout()` itself created,
whose L1 fields are identical.

### 2.9 An open invoice waits for Stripe's next retry

On a `past_due` subscription, updating the method does not pay the invoice that is already open,
and the subscription stays `past_due`. Stripe's next scheduled retry charges the new method, pays
the invoice and returns the subscription to `active`. The docblock says so. Collecting sooner
means paying the invoice, which this release does not add (§3).

### 2.10 What a configuration does to the call

- **Payment-method updates switched off.** Stripe refuses with HTTP 400:
  *"The PortalConfiguration's `payment_method_update` feature is disabled."* The adapter surfaces
  that unchanged, and a test pins Stripe's own body.
- **No configuration saved.** A sandbox did not refuse. It created a default configuration on the
  first request, with payment-method updates, cancellation, customer updates and invoice history
  enabled, and Link offered beside cards. A regular account was not tried, so the docblock states
  only what was seen. Nothing here depends on it.

### 2.11 The URL is a bearer credential

Whoever holds the URL can manage the customer's billing until it expires. Stripe calls it
short-lived and publishes no lifetime. The docblock tells the application three things: confirm
the signed-in user owns the subscription before calling, create a fresh link on every visit, and
never store or log one. No exception message contains it.

### 2.12 Paddle

`PaddleSubscription` gains nothing. Paddle publishes its own update link on the subscription
entity (`management_urls.update_payment_method`). A matching method there would be a separate
release with its own live gate. It would take the same name, parameter names and return type.
Only then, with two adapters sharing the capability, could the method be declared on a **new**
opt-in interface beside `Subscriptions`, never added to it.

## 3. Explicitly NOT in 1.16.0

- **The portal homepage** (§2.3), and **a configuration id** (§2.6).
- **Paddle** (§2.12), **a method on `Checkout\Subscriptions`**, or **any new interface**.
- **Paying an open invoice when the card changes** (§2.9).
- **`StripeConnectExpress`.** Still unbuilt, its namespace reserved. So are the other seven
  reserved adapters.
- **§9.5, the custom checkout page, and §9.6.7, built-in report generation.** Both still open.

## 4. Compatibility

Semver **minor**. One public method is added to `StripeSubscription`.

- **Signatures:** none changes. `Services\Checkout`, `Checkout\Subscriptions`, `SpeaksStripe` and
  every value object are untouched.
- **Behaviour:** unchanged for every existing method. No existing request, response, mapping or
  exception message changes.
- **Untouched:** no new table, `mitosis` command or Composer dependency. `StripeSubscription`'s
  pinned `2026-09-30.endive` and `StripeCheckout`'s `2024-06-20` do not move.
  `CrossRepoContracts.md` and `RepoMap.md` are untouched, because no file is added under `src/`.

## 5. Verification

### 5.1 The live run

The run happened on 2026-12-06 in a Stripe sandbox, with every request
pinned to `2026-09-30.endive`. The CLI's re-authorised session holds no API key. So the
**unmodified adapter** was driven through a scratch transport that sends each request it builds
through the Stripe CLI, carrying its own path, form, `Stripe-Version` and `Idempotency-Key`. Every
portal session below was made by `paymentMethodUpdateUrl()`. Marshal added each new payment method
on Stripe's page in his own browser. Both test clocks were deleted afterwards. The plan's §3.1 has
one line of evidence per question:

- L1: the override is set by Checkout.
- L2: the portal clears it.
- L3: the renewal charges the new method.
- L4: an open invoice waits for the next retry.
- L5: a sandbox creates a configuration.
- L6: the 400 body.
- L8: a cancelled subscription is served.
- L9: a card changed during a trial is the one charged when it ends.
- L7, the URL's lifetime, was not measured.

**L9, a card changed during a trial**, was run after the final review asked for it. On a
`trialing` subscription the portal cleared the override and set the customer's default. Advancing
the clock past the trial end, the first `subscription_cycle` invoice was paid by the new method,
and the subscription became `active`. A `paused` subscription was not tried (§2.8).

### 5.2 Tests

`StripeSubscriptionTest` gains a `paymentMethodUpdateUrl` section of 9 tests, 17 cases with their
data sets:

- the exact form sent, the pinned API version and the returned URL;
- no `Idempotency-Key`;
- an expanded customer;
- a `cs_` refused with no request made;
- four unusable return URLs refused with no request made;
- four subscriptions without a readable customer, refused before the portal is called;
- Stripe's live 400 for a disabled card flow;
- an answer without `url`, refused with a message that echoes no body;
- `past_due`, `paused` and `canceled` not refused.

No existing test changed: the diff to `StripeSubscriptionTest.php` is additions only, and
`StripeCheckoutTest.php`, `SubscriptionsTest.php` and the contract suite are untouched.

### 5.3 The release checklist

`ReleasePolicy.md`'s Packagist publication checklist, complete. The release commit ticked what
was done in this repository before the tag. Items 4 and 6 were ticked by a post-tag record, and
items 7 and 9 once the page was live and the skeleton's line had merged.

- [x] 1. `CHANGELOG.md` has its `[1.16.0]` section.
- [x] 2. `composer.json` reviewed. The PHP floor and dependencies are unchanged, and the branch
  alias is now `1.16.x-dev`.
- [x] 3. Full PHPUnit suite green: 1579 tests.
- [x] 4. `mitosis health` against a fresh `create-project` resolving 1.16.0 from Packagist.
  `composer show` reported `v1.16.0` at `62f3722`, and `paymentMethodUpdateUrl()` was present in
  the installed dist, with `resources/` and `CLAUDE.md` absent. On MySQL 8.4.13, `setup` created
  both tables, and after `migrate` every check passed and the exit code was 0.
- [x] 5. `.gitattributes` `export-ignore` list current. No file is added under `src/`, and the new
  tests and documents sit under `resources/`, which is excluded.
- [x] 6. Tag pushed, and Packagist confirmed. Annotated tag `v1.16.0` is on `62f3722`, the
  squash merge of #57. Packagist lists `v1.16.0` at that commit, and the GitHub Release is Latest.
  Its `release` webhook reached `monad.gaiaco.io`, whose changelog shows 1.16.0 as a minor
  release.
- [x] 7. Website documentation. The method is user-facing, so `monad-www` #53 adds a "Let a payer
  change their card" section to `/docs/services/checkout`, marked "Clarity 1.16.0+". It was opened
  as a draft before the tag, moved to 1.16.0 once Packagist listed it, merged and deployed. The
  live page serves the section with its Clarity 1.16.0 marker, under a header that reads
  "Documents monad/clarity 1.16.0".
- [x] 8. Skeleton mirrors. `RepoMap.md` and `CrossRepoContracts.md` are byte-unchanged since
  `v1.15.0`, whose copies the skeleton already matches (`ReleaseNotes_1.15.0.md` §5.3, item 8),
  so neither drifts.
- [x] 9. README Status line: this repository's is `1.16.0`, and the skeleton's "resolves to"
  line says `1.16.0` (`monad-skeleton` #31).
