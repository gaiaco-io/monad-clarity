<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\BillingCycle;
use Monad\Clarity\Services\Checkout\BillingInterval;
use Monad\Clarity\Services\CheckoutAdapters\StripeSubscription;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;
use Psr\Http\Message\RequestInterface;

/**
 * StripeSubscription held to the Checkout contract. The sale is the signup's first charge, and
 * it is settled by `checkout.session.completed` on the `cs_`, which is what TransactionLedger
 * records; renewals arrive as `in_` invoices the ledger never opened
 * (ReleaseNotes_1.11.0.md §2.7), so they are not part of this scenario.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
final class StripeSubscriptionContractTest extends StripeContractTestCase
{
    private const INVOICE = 'in_contract_1';
    private const SUBSCRIPTION = 'sub_contract_1';

    protected function adapter(FakeHttpClient $http, bool $withWebhookSecret = true): Checkout
    {
        return new StripeSubscription(
            'sk_test_key',
            $http,
            new BillingCycle(BillingInterval::Month),
            webhookSecret: $withWebhookSecret ? self::WEBHOOK_SECRET : '',
        );
    }

    protected function gateway(): string
    {
        return 'stripe_subscription';
    }

    /**
     * The adapter always reads a session with its first invoice's payments expanded, since that
     * is the only place the PaymentIntent appears; a GET without the expansion is not expected.
     */
    protected function settledSession(RequestInterface $request): array
    {
        self::assertStringContainsString('invoice.payments', urldecode($request->getUri()->getQuery()));

        return self::paidSession() + [
            'subscription' => self::SUBSCRIPTION,
            'invoice' => [
                'id' => self::INVOICE,
                'object' => 'invoice',
                'status' => 'paid',
                'total' => self::AMOUNT,
                'amount_due' => self::AMOUNT,
                'currency' => 'usd',
                'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => self::SUBSCRIPTION]],
                'payments' => ['data' => [[
                    'object' => 'invoice_payment',
                    'status' => 'paid',
                    'payment' => ['type' => 'payment_intent', 'payment_intent' => self::PAYMENT_INTENT],
                ]]],
            ],
        ];
    }

    /**
     * A webhook carries the invoice as a bare id.
     */
    protected function deliveredSession(): array
    {
        return self::paidSession() + ['subscription' => self::SUBSCRIPTION, 'invoice' => self::INVOICE];
    }
}
