# Monad Clarity 1.16.0 — Stripe Billing Portal Card Update: Gap Analysis & Sequenced Build Plan

**Status:** APPROVED 2026-12-06. Marshal took every recommendation in §2. Written against
1.13.0 and revised the same day for 1.15.0: 1.14.0 (`Schema\TextSize`) changes nothing here, and
1.15.0's closed `Checkout\Subscriptions` interface confirms where the method belongs. Task 0's
spike ran the same day, and its answers (§3.1) put D8 on **branch A**, so Task 3 is skipped. The
decisions move, frozen, into
`ReleaseNotes_1.16.0.md` (Task 1), and from then on that document is the specification. This one
stays as the build sequence and the acceptance gate, which is how `GapAnalysis_BuildPlan_1.11.0.md`
is used.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development
> (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use
> checkbox (`- [ ]`) syntax for tracking.

**Goal:** A payer whose subscription runs through `StripeSubscription` can change the card it is
charged to, on a page Stripe hosts, by following a URL the application asks the adapter for.

**Architecture:** One new public method on `StripeSubscription`. It reads the subscription to find
its customer, then creates a Stripe Billing Portal session deep-linked to the
`payment_method_update` flow, and returns the session's URL. Nothing is added to
`Services\Checkout`, no value object changes, and there is no new table and no new Composer
dependency. If Task 0 shows that a portal update never reaches a Clarity-created subscription
(D8 branch B), the same method also moves the subscription's card onto the customer before the
portal opens.

**Tech Stack:** PHP ≥ 8.2, PHPUnit, Stripe REST API (form-encoded), `Services\HttpClient`.

**Spec:** `ReleaseNotes_1.16.0.md`, written in Task 1 from §2 below. It inherits
`ReleaseNotes_1.11.0.md` (the adapter, its pinned API version, `assertSubscriptionReference()`),
`ReleaseNotes_1.12.0.md` §2.4 (which Stripe calls are keyed) and `ReleaseNotes_1.15.0.md` §2.6
(the closed interface).

**Version:** 1.16.0 (semver minor), because every change is additive. 1.14.0 and 1.15.0 shipped
other work. If another release lands first, renumber.

## Global Constraints

- PHP floor `>=8.2`. `StripeSubscription` stays
  `final class StripeSubscription extends Checkout implements Subscriptions`.
- **`Checkout\Subscriptions` is closed** (`ReleaseNotes_1.15.0.md` §2.6). The new method is a
  public method on `StripeSubscription` only, because no other adapter has it. It is never added
  to the interface, and no one-adapter interface is created for it: `CLAUDE.md` declares an
  opt-in interface only once two adapters share a capability. Its first parameter is named
  `$subscriptionReference`, as every interface method's is, so a later shared interface can
  adopt it unchanged.
- **No fifth abstract method on `Services\Checkout`** (`ReleaseNotes_1.3.0.md` §2.4). A portal is
  a capability only some gateways have, so it is a public method on the adapter that has it.
- No change to any `final readonly` value object's constructor or properties, including
  `SubscriptionSnapshot` and `CheckoutSession`.
- No new table, and no change to `checkout:install`, `DDL.sql` or `CrossRepoContracts.md`.
- No new Composer dependency. `stripe/stripe-php` stays out, as in 1.2.0.
- `StripeSubscription::API_VERSION` stays `'2026-09-30.endive'`. `StripeCheckout` and its
  `'2024-06-20'` pin do not move.
- No live gateway calls in the automated suite (`TestingStrategy.md`). Every test uses
  `FakeHttpClient`.
- **The portal URL is a bearer credential.** Whoever holds it can manage the customer's billing
  until it expires. It never appears in an exception message, and the docblock tells the
  application to confirm that the signed-in user owns the subscription before calling, and never
  to store or log the URL.
- Exception messages are product surface. Each refusal names the argument, the reason, and what to
  pass instead, in the voice of the existing adapter.
- `StripeCheckoutTest.php`, every existing test in `StripeSubscriptionTest.php`,
  `SubscriptionsTest.php` and the `CheckoutAdapters/Contract/` suite all pass unmodified.

## Review Focus

These are the five inputs most likely to hurt a merchant that a happy-path test would not catch.
Each one is pinned by a named test in the task that owns the code.

1. **A card change that the next renewal ignores.** Stripe's subscription object says its own
   `default_payment_method` "takes precedence" over the customer's
   `invoice_settings.default_payment_method`. The portal's `payment_method_update` flow sets only
   the customer's. If Checkout gives a Clarity subscription its own override, the payer changes
   their card, sees success, and the renewal still charges the old card. No mock can show this.
   Pinned live by L3, and by the mocked tests of Task 3 if branch B applies.
2. **A `cs_` passed where a `sub_` belongs.** This is the most likely caller mistake, because
   `createCheckout()` returns a `cs_`. It must be refused by `assertSubscriptionReference()`'s
   existing message before any request is made. Pinned in Task 2.
3. **A return URL that is empty, relative or not http(s).** Stripe would refuse it after a
   round trip, or, for a `javascript:` URL, the application should never have built it. It must
   be refused locally, with no request made. Pinned in Task 2.
4. **A subscription whose customer cannot be read.** `customer` is absent, null, or not an id.
   It must raise `CheckoutException` naming the subscription, and the portal must not be called.
   Pinned in Task 2.
5. **A Stripe account whose portal is not set up.** No saved portal configuration, or one with
   payment-method updates disabled. Stripe refuses the session, and the merchant must see
   Stripe's reason, not an `ErrorException` or an empty message. Pinned in Task 2, with the
   response body captured live in L5/L6.

---

## 1. What this proposes

```php
// In the application's "change card" controller, after confirming the signed-in user owns $sub.
$url = $stripeSubscription->paymentMethodUpdateUrl($sub, returnUrl: 'https://shop.test/account/billing');

return Response::redirect($url);   // Stripe's page; the payer comes back to returnUrl
```

| Step | How Stripe serves it |
| --- | --- |
| Find the customer | `GET /subscriptions/{sub_}`, reading `customer` |
| Open the card flow | `POST /billing_portal/sessions` with `customer`, `return_url`, `flow_data[type]=payment_method_update`, `flow_data[after_completion][type]=redirect`, `flow_data[after_completion][redirect][return_url]` |
| Hand back | the session's `url` |

What Stripe's documentation established (read 2026-12-06):

- `POST /v1/billing_portal/sessions` marks no parameter as required. Without `configuration` it
  uses the account's default portal configuration. Stripe's setup guide says to choose the
  portal's features in the Dashboard first, separately for test and live mode. What a session
  request returns when that was never done is not documented (L5).
- `flow_data[type]=payment_method_update` takes no further fields. "The payment method will be
  set as the customer.invoice_settings.default_payment_method." No flow takes a subscription id
  for a card update.
- The session's `url` is "short-lived", and no duration is documented. Stripe's guidance is to
  create a session when the customer asks, and to "authenticate customers on your site before
  creating sessions for them".
- A subscription's `default_payment_method` "takes precedence over `default_source`. If neither
  are set, invoices will use the customer's invoice_settings.default_payment_method".
- The portal's webhook table says: "If you have subscriptions that override the customer-level
  default payment method, customers can remove this override."
- **Not documented anywhere read:** whether Checkout in `subscription` mode sets the
  subscription's `default_payment_method`; whether the portal's update rewrites it; whether an
  open `past_due` invoice is retried when the card changes; and the error returned when no
  portal configuration exists. Task 0 answers each (§3).

## 2. Decisions for Marshal

`CLAUDE.md` asks for both approaches to be laid out where two exist. Each decision carries a
recommendation, and **the tasks in §4 are written against the recommendations.** If Marshal
chooses otherwise, the affected task changes before it is built.

### D1. What the method takes: a `sub_` or a `cus_`

- **A — `sub_` (recommended).** Every other `StripeSubscription` operation takes a `sub_`, and
  the application already holds one in `SubscriptionLedger`. The adapter reads the customer off
  the subscription. It costs one extra GET, and it is the only shape that can see and handle
  the subscription's own payment-method override if branch B applies (D8).
- **B — `cus_`.** One request instead of two. `SubscriptionLedger` already persists
  `customer_reference`, so the application has it. But the method would then be about a
  customer rather than a subscription, and under branch B it could not repair the override, so
  it could only be correct under branch A.

### D2. Which portal: the card-update flow or the whole portal

- **A — The `payment_method_update` deep link (recommended).** The payer lands on the card form
  and nothing else. What the method does matches its name.
- **B — The portal homepage.** Depending on the Dashboard configuration, the payer could also
  cancel, change plan or pause there, outside the adapter's view. Those changes reach the
  application only as `customer.subscription.updated` deliveries, which `parseSubscriptionCallback()`
  already reads. It is a broader feature than the one asked for. It can be added later, as a
  second method, without changing this one.

### D3. What the method returns

- **A — The URL as a `string` (recommended).** It is the only part of the session an application
  acts on. The session has no expiry field and its `bps_` id serves no later call.
- **B — A new `final readonly` value object** carrying the URL, the session id and `raw`. This
  matches how other methods return gateway objects, but it adds a class whose only use is its
  URL.

### D4. Where the payer goes when they finish

- **A — `after_completion[type]=redirect` to the caller's `$returnUrl`, also sent as the
  top-level `return_url` (recommended).** One required argument covers both the "I'm done" and
  the "go back" paths, and the payer returns to the application without an extra click.
- **B — Stripe's hosted confirmation**, which shows a message on Stripe's page and leaves the
  payer to click back.

`$returnUrl` is required and has no default. Stripe would otherwise fall back to a Dashboard
setting the code cannot see.

### D5. Whether the caller can pick a portal configuration

- **A — Not accepted. The account's default configuration is used (recommended).** That is the
  configuration Stripe's setup instructions tell a merchant to save.
- **B — An optional `?string $configurationId` (`bpc_...`).** It is purely additive, so it can
  be added when someone needs it.

### D6. No idempotency key

The session moves no money and is meant to be created fresh on every visit. A retry makes a
second short-lived URL and nothing else. So the POST goes through the unkeyed `send()`, which
`ReleaseNotes_1.12.0.md` §2.4 reserves for calls without a key. A test asserts the absence of the
`Idempotency-Key` header, so the choice cannot drift.

### D7. No refusal by subscription status

The adapter does not refuse a `canceled`, `paused` or `past_due` subscription locally. A
`past_due` subscription is the main reason to change a card, and whether a cancelled customer may
manage their cards is the application's product decision. Stripe's own answer, from L8, is
documented in the docblock.

### D8. A subscription that carries its own payment method (decided after Task 0)

Task 0 records what a subscription created by this adapter's `createCheckout()` holds, and which
card a renewal charges after a portal update (L1–L3). Exactly one of two branches follows.

- **Branch A: the update reaches the renewal.** Either Checkout leaves
  `subscription.default_payment_method` null, or the portal clears or rewrites it. Task 2 is the
  whole feature, and Task 3 is skipped.
- **Branch B: the subscription keeps charging the old card.** The method must fix this, or it
  is broken. Two options:
  - **B1 — Move the card onto the customer before the portal opens (recommended).** Before
    creating the session, the method reads `subscription.default_payment_method` (pm_S) and the
    customer's `invoice_settings.default_payment_method` (pm_C).
    - If pm_S is null, it does nothing.
    - If pm_C is null or equals pm_S, it first sets the customer's default to pm_S
      (`POST /customers/{cus_}`), then clears the subscription's override
      (`POST /subscriptions/{sub_}` with `default_payment_method=`).
    - If pm_C is a different card, it refuses before writing anything. Clearing the override
      would silently move this subscription onto that other card. The message names both
      payment-method ids and says to settle the customer's default card in the Dashboard.

    The writes happen in that order so that, at every step, a renewal charges the same card it
    did before. If the payer abandons the portal, nothing they pay has changed. Each checkout in
    `subscription` mode without a `customer` creates a new customer, so the refusal case should
    arise only for customers edited outside Clarity. L1 confirms that.

    The cost: a method whose name reads like a getter writes to the customer and the
    subscription, though no amount charged changes. The docblock and the CHANGELOG say so
    plainly.
  - **B2 — A second public method the application calls afterwards.** It would be named
    `adoptCustomerPaymentMethod(string $subscriptionReference): SubscriptionSnapshot` and called
    when the payer lands on `$returnUrl`, to copy the customer's new default onto the
    subscription. It writes nothing until the payer has finished. But a payer who closes the tab
    before the redirect leaves the old card in charge, and every application has to remember the
    second call.

### D9. Paddle

`PaddleSubscription` gains nothing in this release. Paddle publishes its own update link on the
subscription entity (`management_urls.update_payment_method`). A matching method there would be a
separate, additive release with its own live gate. It is listed in §3 of the release notes as not
in 1.16.0.

If that release comes, it gives `PaddleSubscription` a method with the same name, parameter
names and return type. Only then, with two adapters sharing the capability, can it be declared on
a **new** opt-in interface beside `Subscriptions`, never added to it (1.15.0 §2.6). That is a
reason to settle D1 and D3 with Paddle in mind: Paddle's link is read off the subscription, so a
`sub_` argument and a URL string fit both gateways.

## 3. Live-gate questions

Task 0 answers these in Stripe test mode, against the pinned `2026-09-30.endive`, before Task 1.
Task 5 re-confirms L1–L4 against the built adapter.

- **L1.** After a subscription created by this adapter's `createCheckout()` is completed with
  card A, what are `subscription.default_payment_method`,
  `payment_settings.save_default_payment_method` and the customer's
  `invoice_settings.default_payment_method`? Is the customer new for each checkout? Record this
  **twice**: once for a paid checkout and once for a trial checkout, which collects the card
  without charging it and may store it differently. L2 and L3 are recorded for both as well.
  If the two land on different D8 branches, branch B applies, and Task 3's tests gain a case for
  each creation path.
- **L2.** After a portal session with `flow_data[type]=payment_method_update` replaces card A
  with card B, which of those three fields changed? Does the portal offer to remove a
  subscription-level override, and if so, how?
- **L3.** Advancing a test clock to the renewal: which card does the renewal invoice charge?
  This decides D8.
- **L4.** A subscription `past_due` on a declining card: after the payer adds a working card in
  the portal, is the open invoice paid, and when (at once, or at the next Smart Retry)? This is
  recorded and documented. If it is not paid at once, that is a candidate for a later release
  and not for this one.
- **L5.** On a test account with no saved portal configuration: what status and error body does
  `POST /billing_portal/sessions` return? Record the body verbatim, because it becomes a Task 2
  fixture.
- **L6.** With a default configuration whose `features.payment_method_update.enabled` is false,
  what does a `payment_method_update` flow return? Record it verbatim as well.
- **L7.** How long does an unvisited URL stay valid, and does it still open after a first
  visit? This is documented only, because Stripe publishes no figure.
- **L8.** Does Stripe create a session for the customer of a `canceled` subscription? This is
  documented only (D7).

### 3.1 What Task 0 established

Run on 2026-12-06 in a Stripe sandbox (country MY), every request pinned
to `2026-09-30.endive`. The re-authorised Stripe CLI holds an OAuth session and no API key, so the
**unmodified adapter** was driven through a scratch transport that sends each request it builds
through the CLI, with the adapter's own path, form, `Stripe-Version` and `Idempotency-Key`. Task 2
was built first, so `paymentMethodUpdateUrl()` itself made every portal session below. Sessions
were completed through `/v1/payment_pages/{cs}/confirm`, which needs `billing_details[email]` on
the PaymentMethod when the session carries no `customer_email`. Marshal added each new payment
method on Stripe's page in his own browser. Both test clocks were deleted afterwards.

- **L1.** A subscription from `createCheckout()` holds the checkout's card as its **own**
  `default_payment_method`. `save_default_payment_method` is `off`, the customer's
  `invoice_settings.default_payment_method` is `null`, and every checkout creates a new customer.
  Paid and trial checkouts are identical, and so are the on-clock replicas (session form copied
  from `createCheckout()` plus `customer`).
- **L2.** Completing the `payment_method_update` flow **cleared** the subscription's
  `default_payment_method` and set the customer's default to the payer's new method. The old card
  stayed attached. The method saved was of type `link`, because the configuration offers Link.
- **L3.** Advancing the clock past the period end: the `subscription_cycle` invoice was paid by the
  **new** method. **D8 is branch A.**
- **L4.** On a `past_due` subscription, updating the method did **not** pay the open invoice, and
  the subscription stayed `past_due`. Stripe's next scheduled retry (attempt 2) charged the new
  method, paid the invoice and returned the subscription to `active`.
- **L5.** With no portal configuration saved, the sandbox did **not** refuse. It created a default
  configuration on the first request (HTTP 200), with payment-method updates, cancellation,
  customer updates and invoice history enabled. A non-sandbox account was not tried.
- **L6.** With payment-method updates disabled, HTTP 400:
  `{"error":{"message":"The PortalConfiguration's `payment_method_update` feature is disabled.","type":"invalid_request_error",…}}`.
  The adapter surfaced it as a `CheckoutException` naming the gateway and quoting Stripe.
- **L7.** Not measured. Stripe publishes no lifetime, and the docblock says so.
- **L8.** A `canceled` subscription's customer still gets a session (HTTP 200).
- **L9**, added after the final review: a card changed while `trialing`. The portal cleared the
  override and set the customer's default, and the first charge after the trial was paid by the
  new method.

## 4. Tasks

File map:

| File | Responsibility |
| --- | --- |
| `resources/docs/ReleaseNotes_1.16.0.md` (create) | The frozen specification |
| `src/Services/CheckoutAdapters/StripeSubscription.php` (modify) | `paymentMethodUpdateUrl()` and its private helpers |
| `resources/tests/Services/CheckoutAdapters/StripeSubscriptionTest.php` (modify, append only) | Mocked tests in a new `// paymentMethodUpdateUrl` section |
| `resources/docs/API_Contracts.md`, `CLAUDE.md`, `CHANGELOG.md` (modify) | Close-out |

`SpeaksStripe` is not touched: nothing here is shared with `StripeCheckout`. `RepoMap.md` is not
touched because no file is added under `src/`.

Test conventions: follow the existing `StripeSubscriptionTest.php`. Use `FakeHttpClient` with a
path-matching responder in the shape of `changePlanFake()`, `requestLines()`, `formOf()`, the
`subscription()` fixture (customer `cus_test_1`) and `jsonResponse()`. Add one fixture helper,
`portalSessionResponse()`, returning `id` `bps_test_1`, `object` `billing_portal.session`,
`customer` `cus_test_1` and `url` `https://billing.stripe.com/p/session/test_portal_1`.

Run every command from the worktree, after running `composer install` there. A symlinked
`vendor/` silently tests the main checkout's `src/`.

### Task 0: Pre-decision spike in Stripe test mode (L1–L8)

This needs Marshal's Stripe test-mode account. Use the Stripe CLI and a scratch script
**outside the repository**, with keys taken from the environment, and assert the key is a test key
before any call. No credential is committed. Complete sessions through
`/v1/payment_pages/{cs}/confirm` with a PaymentMethod carrying `billing_details[name]`, as
1.11.0's spike did (`GapAnalysis_BuildPlan_1.11.0.md` §3.1), so no browser is needed. Delete
every test clock afterwards.

**Two kinds of subscription, because a test clock cannot be reached through `createCheckout()`.**
A clock customer must be created on the clock and passed to the session as `customer`, and
`createCheckout()` sends no `customer`. So:

- **Off-clock (L1, L2):** the subscription is created by the adapter's own `createCheckout()`,
  because the question is what *this adapter's* subscriptions hold.
- **On-clock (L3, L4):** create a customer with `test_clock`, then a session with exactly the
  form `createCheckout()` sent, plus `customer`. Before relying on it, check that its three L1
  fields match the off-clock subscription's. If they do not, the clock run does not represent
  the adapter: record that, and stop for Marshal.

- [ ] **Step 1:** Save a default portal configuration in test mode with payment-method updates
  enabled. Complete one paid and one trial checkout through `createCheckout()` with
  `4242 4242 4242 4242`. Record L1 for each.
- [ ] **Step 2:** Open a portal session on each as §1's table describes, and replace the card
  with `5555 5555 5555 4444` in a browser. Record L2.
- [ ] **Step 3:** Build the on-clock pair, paid and trial, and repeat Step 2 on each. Advance the
  clock past the period end. Record which card each renewal charged (L3).
- [ ] **Step 4:** On the clock, complete a trial checkout with `4000 0000 0000 0341`, which
  attaches but declines when charged. The trial defers the first charge, so the checkout
  succeeds. Advance past the trial end so the first charge fails and the subscription goes
  `past_due`. Then add `4242 4242 4242 4242` in the portal, and record what happens to the open
  invoice, and when (L4).
- [ ] **Step 5:** Record L5 on a second test account with no saved configuration, then L6, L7
  and L8.
- [ ] **Step 6:** Write the answers into §3.1, one line of evidence each, and mark D8 as branch
  A or B.

### Task 1: Freeze the decisions into `ReleaseNotes_1.16.0.md`

Only after Marshal has decided §2.

**Files:** Create `resources/docs/ReleaseNotes_1.16.0.md`. Modify `CHANGELOG.md` (`[Unreleased]`).

- [ ] **Step 1:** Write the notes in the shape of `ReleaseNotes_1.11.0.md`:
  - §1 What ships
  - §2 Resolved decisions (D1–D9 as Marshal chose them, each with its reasoning and Task 0's
    evidence)
  - §3 Explicitly NOT in 1.16.0:
    - the portal homepage (D2 B)
    - a configuration id (D5 B)
    - Paddle (D9)
    - paying an open invoice when the card changes (L4)
    - `StripeConnectExpress`
    - a method on `Checkout\Subscriptions`, or any new interface (D9)
    - §9.5 and §9.6.7
  - §4 Compatibility (minor; the Global Constraints list)
  - §5 Verification (filled by Task 5)

  Status: DRAFT.
- [ ] **Step 2:** Add an `[Unreleased]` CHANGELOG line pointing at the notes.
- [ ] **Step 3: Commit:** `Specify the Stripe billing portal card update for 1.16.0`

### Task 2: `paymentMethodUpdateUrl()` (D1–D7)

**Files:** Modify `src/Services/CheckoutAdapters/StripeSubscription.php` and
`resources/tests/Services/CheckoutAdapters/StripeSubscriptionTest.php`.

**Interfaces — Produces:**

```php
/**
 * @throws CheckoutException if $subscriptionReference is not a sub_ id, $returnUrl is not an
 *         absolute http(s) URL, the subscription carries no readable customer, or Stripe refuses.
 */
public function paymentMethodUpdateUrl(
    string $subscriptionReference,
    string $returnUrl,
    int $timeoutSeconds = 30,
): string
```

- Checks run in this order, all before any request: `assertSubscriptionReference()` (existing),
  then a new `private static function assertReturnUrl(string $returnUrl): void`. It applies
  `CheckoutRequest::assertHttpUrl()`'s rule, `filter_var(FILTER_VALIDATE_URL)` plus
  `^https?://`, and throws `CheckoutException` with
  `'returnUrl must be an absolute http(s) URL, got "%s".'`.
- Then it calls `send('GET', '/subscriptions/{id}')` and reads the customer with `referenceOf()`,
  which accepts a bare id or an expanded object. If there is none, it throws
  `'Stripe subscription %s carries no customer to open the billing portal for.'`.
- Then `send('POST', '/billing_portal/sessions', …)` with exactly the five form fields in §1's
  table, and no `Idempotency-Key` (D6).
- It returns `requireString($session, 'url')`. That message names only the field, so neither the
  body nor a URL is echoed.
- The docblock states the bearer-credential rule from Global Constraints, D7, and L4's and L7's
  findings in plain words.

Steps:

- [ ] **Step 1: Write the failing tests** in a new `// paymentMethodUpdateUrl` section:
  - `testPaymentMethodUpdateUrlOpensTheCardFlowForTheSubscriptionsCustomer`:
    - `requestLines()` is `['GET /v1/subscriptions/sub_test_1', 'POST /v1/billing_portal/sessions']`;
    - the POST form has `customer` `cus_test_1`, `return_url` `https://shop.test/account/billing`,
      `flow_data[type]` `payment_method_update`, `flow_data[after_completion][type]` `redirect`
      and `flow_data[after_completion][redirect][return_url]` `https://shop.test/account/billing`;
    - `Stripe-Version` is `2026-09-30.endive`;
    - the return value is `https://billing.stripe.com/p/session/test_portal_1`.
  - `testPaymentMethodUpdateUrlSendsNoIdempotencyKey`: the POST's `Idempotency-Key` header line
    is `''`.
  - `testPaymentMethodUpdateUrlReadsAnExpandedCustomer`: `customer` is
    `['id' => 'cus_test_1', 'object' => 'customer']`, and the form's `customer` is `cus_test_1`.
  - `testPaymentMethodUpdateUrlRefusesACheckoutSessionReference`: `cs_test_123` throws
    `CheckoutException` whose message contains `subscriptionReferenceOf()`, and `requestCount()`
    is 0.
  - `testPaymentMethodUpdateUrlRefusesAReturnUrlThatIsNotAbsoluteHttp`, with a `#[DataProvider]`
    of `''`, `'/account/billing'`, `'javascript:alert(1)'` and `'ftp://shop.test/billing'`: the
    message contains `returnUrl must be an absolute http(s) URL`, and `requestCount()` is 0.
  - `testPaymentMethodUpdateUrlRefusesASubscriptionWithNoReadableCustomer`, with a
    `#[DataProvider]` where `customer` is absent, `null`, `42` and `['object' => 'customer']`:
    the message contains `sub_test_1` and `carries no customer`, and `requestCount()` is 1, so
    the portal was never called.
  - `testPaymentMethodUpdateUrlSurfacesStripesRefusalOfAnUnconfiguredPortal`: the POST answers
    with L5's status and body verbatim. A `CheckoutException` is thrown whose message contains
    `HTTP 400` (or L5's status) and Stripe's `error.message` from that body.
  - `testPaymentMethodUpdateUrlSurfacesStripesRefusalWhenCardUpdatesAreDisabled`: the same, with
    L6's body.
  - `testPaymentMethodUpdateUrlRefusesAnAnswerWithoutAUrl`: the POST answers 200 with
    `portalSessionResponse()` minus `url`. The message is exactly
    `Stripe response was missing the expected "url" field.`
  - `testPaymentMethodUpdateUrlDoesNotRefuseByStatus`, with a `#[DataProvider]` of `past_due`,
    `paused` and `canceled`: the URL is returned (D7).
- [ ] **Step 2:** Run
  `vendor/bin/phpunit --filter PaymentMethodUpdateUrl resources/tests/Services/CheckoutAdapters/StripeSubscriptionTest.php`.
  Expected: every new test fails with an undefined-method error.
- [ ] **Step 3:** Implement `paymentMethodUpdateUrl()` and `assertReturnUrl()` as specified
  above. Add the method to the class docblock's list of what the adapter does.
- [ ] **Step 4:** Run the same command. Expected: all pass. Then run
  `vendor/bin/phpunit resources/tests/Services/CheckoutAdapters/ resources/tests/Services/Checkout/SubscriptionsTest.php`.
  That covers the contract suite under `CheckoutAdapters/Contract/`. Expected: green, with
  `StripeCheckoutTest.php`, the existing `StripeSubscriptionTest.php` tests, `SubscriptionsTest.php`
  and the contract suite unmodified (`git diff --stat` shows only additions to
  `StripeSubscriptionTest.php`).
- [ ] **Step 5: Commit:** `Open Stripe's billing portal on the card-update flow`

### Task 3: Move a subscription's own card onto its customer (D8 B1, branch B only)

Skip this task when §3.1 records branch A. If Marshal chose B2, this task builds
`adoptCustomerPaymentMethod()` instead, and its tests are rewritten before it starts.

**Files:** The same two files as Task 2.

**Interfaces — Consumes:** Task 2's `paymentMethodUpdateUrl()`. **Produces:** no new public
surface. Inside `paymentMethodUpdateUrl()`, between reading the subscription and creating the
session, it calls a new
`private function moveSubscriptionCardToCustomer(array $subscription, string $customer, int $timeoutSeconds): void`.
`$customer` is the `cus_` id. The method reads pm_S with
`referenceOf($subscription['default_payment_method'] ?? null)`. Only when pm_S is set does it
`GET /customers/{cus_}` into `$customerObject` and read pm_C with
`referenceOf($customerObject['invoice_settings']['default_payment_method'] ?? null)`.

- [ ] **Step 1: Write the failing tests:**
  - `testPaymentMethodUpdateUrlLeavesASubscriptionWithoutAnOverrideAlone`:
    `default_payment_method` is null, and `requestLines()` is exactly Task 2's two lines.
  - `testPaymentMethodUpdateUrlMovesTheSubscriptionsCardToItsCustomerFirst`: pm_S is `pm_A` and
    pm_C is null. `requestLines()` is, in order: `GET /v1/subscriptions/sub_test_1`,
    `GET /v1/customers/cus_test_1`, `POST /v1/customers/cus_test_1`,
    `POST /v1/subscriptions/sub_test_1`, `POST /v1/billing_portal/sessions`. The customer form
    has `invoice_settings[default_payment_method]` `pm_A`, and the subscription form has
    `default_payment_method` `''`.
  - `testPaymentMethodUpdateUrlOnlyClearsTheOverrideWhenTheCustomerAlreadyHasThatCard`: pm_S
    and pm_C are both `pm_A`. There is no `POST /v1/customers/…`, but there is a
    `POST /v1/subscriptions/sub_test_1`.
  - `testPaymentMethodUpdateUrlRefusesWhenTheCustomerDefaultsToAnotherCard`: pm_S is `pm_A` and
    pm_C is `pm_B`. The `CheckoutException` message contains `pm_A`, `pm_B` and `Dashboard`.
    `requestLines()` holds only the two GETs, so nothing was written.
  - `testPaymentMethodUpdateUrlOpensNoPortalWhenMovingTheCardFails`: the customer POST answers
    500. A `CheckoutException` is thrown, and there is no subscription POST and no portal POST.
- [ ] **Steps 2–4:** fail, implement, pass, with the commands of Task 2. The refusal message
  says what each card is and that the customer's default card must be settled in the Stripe
  Dashboard before the payer can change their card here.
- [ ] **Step 5: Commit:** `Move a subscription's own card onto its customer before the portal`

### Task 4: Close-out documentation

**Files:** Modify:

- `resources/docs/API_Contracts.md`: under "Subscriptions — Stripe (1.11.0)", add
  `paymentMethodUpdateUrl()` with its signature, its local refusals, the bearer-credential rule,
  and a controller example in the shape of §1. Say it is not on `Checkout\Subscriptions`, so
  code typed `Checkout&Subscriptions` must hold a `StripeSubscription` to call it. "Subscriptions
  — the shared interface (1.15.0)" is not edited.
- `CLAUDE.md`: a `ReleaseNotes_1.16.0.md` entry in the source-of-truth list, naming its three
  most load-bearing decisions: D2, D8 as decided, and the bearer-credential rule.
- `CHANGELOG.md`: an `[Unreleased]` `### Added` entry in the existing voice. Add a "Worth knowing"
  list covering L4, L7, the Dashboard portal configuration a merchant must save in each mode,
  and, under branch B, that the method writes to the customer and subscription before the
  portal opens.

No change to `CrossRepoContracts.md`, `RepoMap.md` or `DDL.sql`.

- [ ] **Step 1:** Make the edits.
- [ ] **Step 2:** `vendor/bin/phpunit`. Expected: the full suite is green on 8.2. CI covers 8.3.
- [ ] **Step 3:** `git status --porcelain src/`. Expected: only `StripeSubscription.php` changed.
- [ ] **Step 4: Commit:** `Document the Stripe billing portal card update`

### Task 5: Live Stripe test-mode gate (not automated)

Run as Task 0 was, outside the repository, but driving the **built** adapter.

- [ ] **Step 1:** Re-run L1–L4 through `paymentMethodUpdateUrl()`. The decisive check is L3: after
  a portal update, the test-clock renewal charges the new card. Record one line of evidence for
  each.
- [ ] **Step 2:** For any answer that contradicts the plan, write the failing mocked test first,
  fix the code, and record the defect in `ReleaseNotes_1.16.0.md` §5.
- [ ] **Step 3:** Record §5, then run the `ReleasePolicy.md` checklist: CHANGELOG cut,
  `composer.json` branch alias, the suite, health on a fresh `create-project`, dist
  export-ignore, tag plus GitHub Release, and website docs. Under item 7 as reworded in 1.15.0,
  the `monad-www` change is opened as a draft before the tag, carries a "Clarity 1.16.0+"
  marker, and merges only after Packagist lists 1.16.0.

## 5. Acceptance gate

1. D1–D9 decided by Marshal and frozen in `ReleaseNotes_1.16.0.md`, with D8's branch backed by
   Task 0's evidence.
2. Full suite green on PHP 8.2 and 8.3, with every test named in Tasks 2 and 3 (when built)
   present.
3. `StripeCheckoutTest.php`, `SubscriptionsTest.php` and `CheckoutAdapters/Contract/` are
   byte-unmodified and green. The diff to `StripeSubscriptionTest.php` is additions only.
4. `git diff v1.15.0 -- src/Services/Checkout.php src/Services/Checkout/
   src/Services/CheckoutAdapters/SpeaksStripe.php` is empty. That includes
   `Checkout/Subscriptions.php`, which gains no method.
5. L3 shows the renewal charging the card the payer chose in the portal, against the built
   adapter.
6. CHANGELOG, `API_Contracts.md` and `CLAUDE.md` updated, and nothing stray in `src/`.
