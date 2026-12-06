<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\Checkout;

use Closure;
use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\BillingCycle;
use Monad\Clarity\Services\Checkout\BillingInterval;
use Monad\Clarity\Services\Checkout\CheckoutException;
use Monad\Clarity\Services\Checkout\Money;
use Monad\Clarity\Services\Checkout\PaymentFailureBehaviour;
use Monad\Clarity\Services\Checkout\ProrationBillingMode;
use Monad\Clarity\Services\Checkout\ResumeBilling;
use Monad\Clarity\Services\Checkout\SubscriptionEffectiveFrom;
use Monad\Clarity\Services\Checkout\SubscriptionItem;
use Monad\Clarity\Services\Checkout\Subscriptions;
use Monad\Clarity\Services\Checkout\SubscriptionSnapshot;
use Monad\Clarity\Services\Checkout\TransactionSnapshot;
use Monad\Clarity\Services\Checkout\TransactionStatus;
use Monad\Clarity\Services\CheckoutAdapters\PaddleSubscription;
use Monad\Clarity\Services\CheckoutAdapters\StripeSubscription;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The shared subscription interface, exercised the way application code uses it: through a
 * `Checkout&Subscriptions` type, with named arguments, against every adapter that implements it.
 *
 * PHP already checks at class load that each adapter's parameter types fit the interface. It
 * does not check parameter names, and an application that calls with named arguments breaks
 * the moment an adapter renames one. So every call below names its arguments.
 *
 * Each adapter's own suite covers what its gateway does with a call. This suite covers only
 * that the same caller reaches both, so it sends only the portable subset the interface's
 * docblock names: no option that one gateway refuses.
 *
 * @package Monad\Clarity\Tests\Services\Checkout
 */
final class SubscriptionsTest extends TestCase
{
    /**
     * @return array<string, array{Closure(FakeHttpClient): (Checkout&Subscriptions), string, string, array<string, mixed>, array<string, mixed>, string}>
     */
    public static function gateways(): array
    {
        return [
            'Paddle' => [
                static fn (FakeHttpClient $http): PaddleSubscription => new PaddleSubscription(
                    'pdl_sdbx_apikey_test',
                    $http,
                    new BillingCycle(BillingInterval::Month),
                    paymentPageUrl: 'https://shop.test/subscribe',
                ),
                'paddle_subscription',
                'sub_test_123',
                ['data' => [
                    'id' => 'sub_test_123',
                    'status' => 'active',
                    'customer_id' => 'ctm_test_1',
                    'transaction_id' => 'txn_test_123',
                    'currency_code' => 'USD',
                    'custom_data' => ['reference' => 'order-9'],
                    'billing_cycle' => ['interval' => 'month', 'frequency' => 1],
                    'next_billed_at' => '2026-09-30T00:00:00Z',
                    'current_billing_period' => ['starts_at' => '2026-08-30T00:00:00Z', 'ends_at' => '2026-09-30T00:00:00Z'],
                    'scheduled_change' => null,
                    'items' => [['quantity' => 1, 'price' => ['unit_price' => ['amount' => '2500', 'currency_code' => 'USD']]]],
                ]],
                ['id' => 'txn_test_123', 'status' => 'completed', 'subscription_id' => 'sub_test_123'],
                'pri_test_pro_monthly',
            ],
            'Stripe' => [
                static fn (FakeHttpClient $http): StripeSubscription => new StripeSubscription(
                    'sk_test_key',
                    $http,
                    new BillingCycle(BillingInterval::Month),
                ),
                'stripe_subscription',
                'sub_test_1',
                [
                    'id' => 'sub_test_1',
                    'object' => 'subscription',
                    'status' => 'active',
                    'customer' => 'cus_test_1',
                    'metadata' => ['reference' => 'order-1'],
                    'billing_mode' => ['type' => 'flexible'],
                    'cancel_at_period_end' => false,
                    'cancel_at' => null,
                    'current_period_start' => null,
                    'current_period_end' => null,
                    'items' => ['object' => 'list', 'data' => [[
                        'id' => 'si_1',
                        'object' => 'subscription_item',
                        'quantity' => 1,
                        'current_period_start' => 1700000000,
                        'current_period_end' => 1702592000,
                        'price' => [
                            'id' => 'price_1',
                            'unit_amount' => 2900,
                            'currency' => 'usd',
                            'recurring' => ['interval' => 'month', 'interval_count' => 1],
                        ],
                    ]]],
                ],
                ['id' => 'cs_test_1', 'object' => 'checkout.session', 'status' => 'complete', 'subscription' => 'sub_test_1'],
                'price_test_pro_monthly',
            ],
        ];
    }

    /**
     * @param Closure(FakeHttpClient): (Checkout&Subscriptions) $make
     * @param array<string, mixed> $subscription
     * @param array<string, mixed> $settled
     */
    #[DataProvider('gateways')]
    public function testEveryAdapterIsBothACheckoutAndSubscriptions(
        Closure $make,
        string $gateway,
        string $reference,
        array $subscription,
        array $settled,
        string $priceId,
    ): void {
        $adapter = $make(self::answering($subscription));

        self::assertInstanceOf(Checkout::class, $adapter);
        self::assertInstanceOf(Subscriptions::class, $adapter);
    }

    /**
     * @param Closure(FakeHttpClient): (Checkout&Subscriptions) $make
     * @param array<string, mixed> $subscription
     * @param array<string, mixed> $settled
     */
    #[DataProvider('gateways')]
    public function testOneCallerDrivesEveryOperationOnEitherGateway(
        Closure $make,
        string $gateway,
        string $reference,
        array $subscription,
        array $settled,
        string $priceId,
    ): void {
        $snapshots = self::manage($make(self::answering($subscription)), $reference, $priceId);

        self::assertCount(6, $snapshots);

        foreach ($snapshots as $operation => $snapshot) {
            self::assertSame($gateway, $snapshot->gateway, $operation);
            self::assertSame($reference, $snapshot->gatewayReference, $operation);
        }
    }

    /**
     * @param Closure(FakeHttpClient): (Checkout&Subscriptions) $make
     * @param array<string, mixed> $subscription
     * @param array<string, mixed> $settled
     */
    #[DataProvider('gateways')]
    public function testOneCallerFindsTheSubscriptionASettledTransactionCreated(
        Closure $make,
        string $gateway,
        string $reference,
        array $subscription,
        array $settled,
        string $priceId,
    ): void {
        $settledTransaction = new TransactionSnapshot(
            gateway: $gateway,
            gatewayReference: (string) $settled['id'],
            status: TransactionStatus::Success,
            amount: new Money(2500, 'USD'),
            raw: $settled,
        );

        self::assertSame($reference, self::subscriptionOf($make(self::answering($subscription)), $settledTransaction));
    }

    /**
     * @param Closure(FakeHttpClient): (Checkout&Subscriptions) $make
     * @param array<string, mixed> $subscription
     * @param array<string, mixed> $settled
     */
    #[DataProvider('gateways')]
    public function testOneCallerHasAnUnsignedSubscriptionCallbackRefusedOnEitherGateway(
        Closure $make,
        string $gateway,
        string $reference,
        array $subscription,
        array $settled,
        string $priceId,
    ): void {
        $http = self::answering($subscription);

        try {
            self::receive($make($http), '{}');
            self::fail('An unsigned callback must be refused.');
        } catch (CheckoutException) {
            self::assertSame(0, $http->requestCount());
        }
    }

    /**
     * The named-argument calls above are resolved against the adapter's own parameter names,
     * so they cannot see a name the interface declares differently. This compares them directly.
     *
     * @return array<string, array{class-string}>
     */
    public static function adapters(): array
    {
        return ['Paddle' => [PaddleSubscription::class], 'Stripe' => [StripeSubscription::class]];
    }

    /**
     * @param class-string $adapter
     */
    #[DataProvider('adapters')]
    public function testEveryAdapterNamesItsParametersAsTheInterfaceDoes(string $adapter): void
    {
        foreach ((new ReflectionClass(Subscriptions::class))->getMethods() as $declared) {
            $implemented = new ReflectionMethod($adapter, $declared->getName());
            $names = static fn (ReflectionMethod $method): array => array_map(
                static fn (ReflectionParameter $parameter): string => $parameter->getName(),
                $method->getParameters()
            );

            self::assertSame(
                $names($declared),
                array_slice($names($implemented), 0, $declared->getNumberOfParameters()),
                sprintf('%s::%s()', $adapter, $declared->getName())
            );
        }
    }

    /**
     * What an application that never names its gateway looks like. Every argument is named, and
     * every option is one both gateways accept.
     *
     * @return array<string, SubscriptionSnapshot>
     */
    private static function manage(Checkout&Subscriptions $billing, string $reference, string $priceId): array
    {
        return [
            'retrieveSubscription' => $billing->retrieveSubscription(subscriptionReference: $reference, timeoutSeconds: 10),
            'cancel' => $billing->cancel(
                subscriptionReference: $reference,
                effectiveFrom: SubscriptionEffectiveFrom::NextBillingPeriod,
                timeoutSeconds: 10,
            ),
            'removeScheduledChange' => $billing->removeScheduledChange(subscriptionReference: $reference, timeoutSeconds: 10),
            'pause' => $billing->pause(
                subscriptionReference: $reference,
                effectiveFrom: SubscriptionEffectiveFrom::Immediately,
                timeoutSeconds: 10,
            ),
            'resume' => $billing->resume(
                subscriptionReference: $reference,
                effectiveFrom: SubscriptionEffectiveFrom::Immediately,
                onResume: ResumeBilling::ContinueExistingBillingPeriod,
                timeoutSeconds: 10,
            ),
            'changePlan' => $billing->changePlan(
                subscriptionReference: $reference,
                items: [SubscriptionItem::catalogPrice($priceId)],
                prorationBillingMode: ProrationBillingMode::ProratedNextBillingPeriod,
                onPaymentFailure: PaymentFailureBehaviour::PreventChange,
                timeoutSeconds: 10,
            ),
        ];
    }

    private static function subscriptionOf(Checkout&Subscriptions $billing, TransactionSnapshot $transaction): ?string
    {
        return $billing->subscriptionReferenceOf(transaction: $transaction);
    }

    private static function receive(Checkout&Subscriptions $billing, string $rawBody): void
    {
        $billing->parseSubscriptionCallback(rawBody: $rawBody, headers: []);
    }

    /**
     * @param array<string, mixed> $subscription
     */
    private static function answering(array $subscription): FakeHttpClient
    {
        return new FakeHttpClient(static fn (): Response => new Response(
            200,
            ['Content-Type' => 'application/json'],
            json_encode($subscription, JSON_THROW_ON_ERROR)
        ));
    }
}
