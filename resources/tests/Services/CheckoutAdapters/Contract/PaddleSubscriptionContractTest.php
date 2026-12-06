<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\BillingCycle;
use Monad\Clarity\Services\Checkout\BillingInterval;
use Monad\Clarity\Services\CheckoutAdapters\PaddleSubscription;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;

/**
 * PaddleSubscription held to the Checkout contract. The sale is the signup's first transaction,
 * which is a transaction like any other: settled by `transaction.completed` and refunded by an
 * adjustment.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
final class PaddleSubscriptionContractTest extends PaddleContractTestCase
{
    protected function adapter(FakeHttpClient $http, bool $withWebhookSecret = true): Checkout
    {
        return new PaddleSubscription(
            'pdl_sdbx_apikey_test',
            $http,
            new BillingCycle(BillingInterval::Month),
            webhookSecret: $withWebhookSecret ? self::WEBHOOK_SECRET : '',
            paymentPageUrl: self::PAYMENT_PAGE_URL,
        );
    }

    protected function gateway(): string
    {
        return 'paddle_subscription';
    }
}
