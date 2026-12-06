<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\CheckoutAdapters\PaddleCheckout;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;

/**
 * PaddleCheckout held to the Checkout contract, opening its checkout on the merchant's own
 * payment page.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
final class PaddleCheckoutContractTest extends PaddleContractTestCase
{
    protected function adapter(FakeHttpClient $http, bool $withWebhookSecret = true): Checkout
    {
        return new PaddleCheckout(
            'pdl_sdbx_apikey_test',
            $http,
            $withWebhookSecret ? self::WEBHOOK_SECRET : '',
            paymentPageUrl: self::PAYMENT_PAGE_URL,
        );
    }

    protected function gateway(): string
    {
        return 'paddle_checkout';
    }
}
