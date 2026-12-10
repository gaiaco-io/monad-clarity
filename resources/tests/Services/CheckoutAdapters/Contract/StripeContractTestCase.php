<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Stripe's side of the contract scenario: a Checkout Session for the sale, form-encoded
 * requests, and `Stripe-Signature` callbacks. The shapes are those of StripeCheckoutTest and
 * StripeSubscriptionTest.
 *
 * The two Stripe adapters differ only in the settled session they read back, because a
 * payment-mode session names its PaymentIntent directly and a subscription-mode session names
 * an invoice that names it.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
abstract class StripeContractTestCase extends CheckoutContractTestCase
{
    protected const WEBHOOK_SECRET = 'whsec_contract_secret';
    protected const SESSION = 'cs_contract_1';
    protected const PAYMENT_INTENT = 'pi_contract_1';

    /**
     * The completed session as Stripe answers a GET for it.
     *
     * @return array<string, mixed>
     */
    abstract protected function settledSession(RequestInterface $request): array;

    /**
     * The completed session as a `checkout.session.completed` delivery carries it.
     *
     * @return array<string, mixed>
     */
    abstract protected function deliveredSession(): array;

    protected function route(RequestInterface $request): ?Response
    {
        $path = $request->getUri()->getPath();

        return match (true) {
            $request->getMethod() === 'POST' && $path === '/v1/checkout/sessions' => self::json([
                'id' => self::SESSION,
                'url' => 'https://checkout.stripe.com/c/pay/' . self::SESSION,
                'status' => 'open',
                'payment_status' => 'unpaid',
                'amount_total' => self::AMOUNT,
                'currency' => 'usd',
            ]),
            $request->getMethod() === 'GET' && $path === '/v1/checkout/sessions/' . self::SESSION
                => self::json($this->settledSession($request)),
            $request->getMethod() === 'POST' && $path === '/v1/refunds' => self::refunded($request),
            default => null,
        };
    }

    protected function paidCallback(string $eventId, ?int $timestamp = null, ?string $secret = null): array
    {
        $timestamp ??= time();
        $body = json_encode([
            'id' => $eventId,
            'type' => 'checkout.session.completed',
            'data' => ['object' => $this->deliveredSession()],
        ], JSON_THROW_ON_ERROR);

        // hash_hmac() rather than HMAC::sign(), which refuses the empty key a forgery test needs.
        return [$body, [
            'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . $body, $secret ?? self::WEBHOOK_SECRET)),
        ]];
    }

    /**
     * The fields every completed, paid session carries, in either mode.
     *
     * @return array<string, mixed>
     */
    protected static function paidSession(): array
    {
        return [
            'id' => self::SESSION,
            'object' => 'checkout.session',
            'status' => 'complete',
            'payment_status' => 'paid',
            'amount_total' => self::AMOUNT,
            'currency' => 'usd',
        ];
    }

    /**
     * A refund of what was asked, which must be posted against the sale's own PaymentIntent.
     */
    private static function refunded(RequestInterface $request): ?Response
    {
        parse_str((string) $request->getBody(), $form);

        if (($form['payment_intent'] ?? null) !== self::PAYMENT_INTENT) {
            return null;
        }

        return self::json([
            'id' => 're_contract_1',
            'amount' => isset($form['amount']) ? (int) $form['amount'] : self::AMOUNT,
            'currency' => 'usd',
            'status' => 'succeeded',
        ]);
    }
}
