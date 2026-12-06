<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\CheckoutAdapters\StripeCheckout;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;
use Psr\Http\Message\RequestInterface;

/**
 * StripeCheckout held to the Checkout contract.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
final class StripeCheckoutContractTest extends StripeContractTestCase
{
    protected function adapter(FakeHttpClient $http, bool $withWebhookSecret = true): Checkout
    {
        return new StripeCheckout('sk_test_key', $http, $withWebhookSecret ? self::WEBHOOK_SECRET : '');
    }

    protected function gateway(): string
    {
        return 'stripe_checkout';
    }

    /**
     * retrieveStatus() expands the PaymentIntent; the GET a refund makes does not.
     */
    protected function settledSession(RequestInterface $request): array
    {
        $expanded = str_contains(urldecode($request->getUri()->getQuery()), 'expand[0]=payment_intent');

        return self::paidSession() + [
            'payment_intent' => $expanded
                ? ['id' => self::PAYMENT_INTENT, 'object' => 'payment_intent', 'status' => 'succeeded']
                : self::PAYMENT_INTENT,
        ];
    }

    protected function deliveredSession(): array
    {
        return self::paidSession() + ['payment_intent' => self::PAYMENT_INTENT];
    }
}
