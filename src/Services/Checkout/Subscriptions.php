<?php

declare(strict_types=1);

namespace Monad\Clarity\Services\Checkout;

use DateTimeInterface;

/**
 * Recurring billing, as every subscription adapter (`PaddleSubscription`, `StripeSubscription`)
 * offers it. Application code that should not care which gateway bills its customers type-hints
 * `Checkout&Subscriptions`: the four transaction-scoped operations come from `Checkout`, and the
 * subscription lifecycle comes from here.
 *
 * This is an interface beside `Checkout` rather than more abstract methods on it, because a
 * fifth abstract method on `Checkout` breaks every adapter downstream (ReleaseNotes_1.3.0.md
 * §2.4). A gateway without subscriptions simply does not implement this, so none has to
 * throw from a `cancel()` it cannot offer, which is the reason ReleaseNotes_1.4.0.md §2.2 gave
 * for keeping these methods off `Checkout`. That section also had applications type the
 * adapter class, when Paddle's was the only one. With two, this interface is the type.
 *
 * **The same call is not always accepted on every gateway.** Each adapter refuses an option its
 * gateway cannot honour with a `CheckoutException`, before any request is sent, rather than
 * dropping it silently. What every adapter accepts today:
 *
 *   cancel()        either SubscriptionEffectiveFrom
 *   pause()         SubscriptionEffectiveFrom::Immediately, with no $resumeAt or $onResume
 *   resume()        SubscriptionEffectiveFrom::Immediately, either ResumeBilling
 *   changePlan()    ProratedImmediately, ProratedNextBillingPeriod or DoNotBill
 *
 * Code that stays inside that subset runs unchanged on either gateway. Code that steps outside
 * it is choosing a gateway, and should catch the refusal or name the adapter it needs.
 *
 * A subscription reference is the gateway's own `sub_` id, read off a settled transaction with
 * subscriptionReferenceOf() or off a subscription callback. Every method that takes one refuses
 * anything else, a checkout or transaction id included, before any request is sent.
 *
 * **Adding a method here is semver-major**, for the same reason as on `Checkout`: an
 * application's own adapter that implements this interface would stop compiling.
 *
 * @package Monad\Clarity\Services\Checkout
 * @author Marshal Yung <marshal.yung@gaiaco.io>
 */
interface Subscriptions
{
    /**
     * The subscription a settled transaction created or belongs to, or null if it has none yet.
     *
     * Treat null as "not yet", never as "never". Some gateways create the subscription moments
     * after the payment settles, so a subscription callback may bring the id before this does.
     */
    public function subscriptionReferenceOf(CallbackEvent|TransactionSnapshot $transaction): ?string;

    /**
     * Re-query a subscription's current state: the reconciliation path for a callback that never
     * arrived.
     *
     * @throws CheckoutException if $subscriptionReference is not a subscription id, or the
     *         gateway refuses.
     */
    public function retrieveSubscription(string $subscriptionReference, int $timeoutSeconds = 30): SubscriptionSnapshot;

    /**
     * Verify a subscription callback and normalise it. Transaction callbacks go to
     * `Checkout::parseCallback()` instead; neither parser reads the other's events.
     *
     * $rawBody must be the request body byte for byte, as for `Checkout::parseCallback()`.
     *
     * @param array<string, string> $headers Request headers, matched case-insensitively.
     * @throws CheckoutException if the signature is absent, malformed, stale, or does not
     *         verify, or if the payload is not a subscription event this adapter understands.
     */
    public function parseSubscriptionCallback(string $rawBody, array $headers): SubscriptionEvent;

    /**
     * Cancel a subscription.
     *
     * Cancelling at the next billing period leaves it Active until the paid-for period ends, with
     * a ScheduledChange saying what is coming. Only Immediately ends it on the spot.
     *
     * @throws CheckoutException if $subscriptionReference is not a subscription id, or the
     *         gateway refuses.
     */
    public function cancel(
        string $subscriptionReference,
        SubscriptionEffectiveFrom $effectiveFrom,
        int $timeoutSeconds = 30
    ): SubscriptionSnapshot;

    /**
     * Withdraw a scheduled cancellation, or a scheduled pause on a gateway that can schedule
     * one, leaving the subscription running as it was. Safe when nothing is scheduled.
     *
     * @throws CheckoutException if $subscriptionReference is not a subscription id, or the
     *         gateway refuses.
     */
    public function removeScheduledChange(string $subscriptionReference, int $timeoutSeconds = 30): SubscriptionSnapshot;

    /**
     * Pause a subscription: billing stops.
     *
     * @param DateTimeInterface|null $resumeAt When to resume by itself. Not every gateway can
     *        schedule a resume; omit it and call resume() when the time comes.
     * @param ResumeBilling|null $onResume How billing restarts at $resumeAt. Requires $resumeAt.
     * @throws CheckoutException if $subscriptionReference is not a subscription id, if the
     *         gateway cannot honour $effectiveFrom, $resumeAt or $onResume, or if it refuses.
     */
    public function pause(
        string $subscriptionReference,
        SubscriptionEffectiveFrom $effectiveFrom,
        ?DateTimeInterface $resumeAt = null,
        ?ResumeBilling $onResume = null,
        int $timeoutSeconds = 30
    ): SubscriptionSnapshot;

    /**
     * Resume a subscription that is already paused. This may charge the customer immediately.
     *
     * @throws CheckoutException if $subscriptionReference is not a subscription id, if the
     *         gateway cannot honour $effectiveFrom, or if it refuses or the charge fails.
     */
    public function resume(
        string $subscriptionReference,
        SubscriptionEffectiveFrom $effectiveFrom,
        ResumeBilling $onResume = ResumeBilling::StartNewBillingPeriod,
        int $timeoutSeconds = 30
    ): SubscriptionSnapshot;

    /**
     * Move a subscription onto a different set of items: an upgrade, a downgrade, or a change of
     * term. $items replaces the whole item set, so anything left out stops billing.
     *
     * **Unsafe to retry blindly** with an immediate proration mode, because it charges. Called
     * through this interface it carries no idempotency key on any gateway. After a failure,
     * read the subscription with retrieveSubscription() before deciding whether to try again.
     *
     * A catalogue SubscriptionItem names a price in the gateway's own catalogue, so its id is
     * gateway-specific even when the call is not.
     *
     * @param list<SubscriptionItem> $items The complete item set the subscription should bill.
     * @throws CheckoutException if $subscriptionReference is not a subscription id, if $items is
     *         empty or not one the gateway can bill, if the gateway cannot honour
     *         $prorationBillingMode, or if it refuses.
     */
    public function changePlan(
        string $subscriptionReference,
        array $items,
        ProrationBillingMode $prorationBillingMode,
        PaymentFailureBehaviour $onPaymentFailure = PaymentFailureBehaviour::PreventChange,
        int $timeoutSeconds = 30
    ): SubscriptionSnapshot;
}
