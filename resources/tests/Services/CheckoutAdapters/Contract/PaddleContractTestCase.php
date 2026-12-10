<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Paddle's side of the contract scenario: a transaction for the sale, JSON requests in a `data`
 * envelope, adjustments for refunds, and `Paddle-Signature` callbacks. The shapes are those of
 * PaddleCheckoutTest and PaddleSubscriptionTest.
 *
 * Both Paddle adapters read the same transaction endpoints for this scenario, so they share
 * all of it. A partial refund makes three calls: the transaction, for its line items; its
 * earlier adjustments, of which there are none; and the refund itself.
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
abstract class PaddleContractTestCase extends CheckoutContractTestCase
{
    protected const WEBHOOK_SECRET = 'pdl_ntfset_contract_secret';
    protected const PAYMENT_PAGE_URL = 'https://shop.test/pay';
    private const TRANSACTION = 'txn_contract_1';
    private const LINE_ITEM = 'txnitm_contract_1';

    protected function route(RequestInterface $request): ?Response
    {
        $path = $request->getUri()->getPath();

        return match (true) {
            $request->getMethod() === 'POST' && $path === '/transactions' => self::transaction([
                'status' => 'draft',
                'collection_mode' => 'automatic',
                'subscription_id' => null,
                'checkout' => ['url' => self::PAYMENT_PAGE_URL . '?_ptxn=' . self::TRANSACTION],
            ]),
            $request->getMethod() === 'GET' && $path === '/transactions/' . self::TRANSACTION => self::transaction([
                'status' => 'completed',
            ]),
            $request->getMethod() === 'GET' && $path === '/adjustments' => self::adjustments($request),
            $request->getMethod() === 'POST' && $path === '/adjustments' => self::refunded($request),
            default => null,
        };
    }

    protected function paidCallback(string $eventId, ?int $timestamp = null, ?string $secret = null): array
    {
        $timestamp ??= time();
        $body = json_encode([
            'event_id' => $eventId,
            'event_type' => 'transaction.completed',
            'occurred_at' => '2026-12-06T09:00:00.000000Z',
            'data' => [
                'id' => self::TRANSACTION,
                'status' => 'completed',
                'currency_code' => self::CURRENCY,
                'details' => ['totals' => ['grand_total' => (string) self::AMOUNT]],
                'custom_data' => ['reference' => self::sale()->reference],
            ],
        ], JSON_THROW_ON_ERROR);

        // hash_hmac() rather than HMAC::sign(), which refuses the empty key a forgery test needs.
        return [$body, [
            'Paddle-Signature' => sprintf('ts=%d;h1=%s', $timestamp, hash_hmac('sha256', $timestamp . ':' . $body, $secret ?? self::WEBHOOK_SECRET)),
        ]];
    }

    /**
     * The sale's transaction: one line item for the whole amount.
     *
     * @param array<string, mixed> $state
     */
    private static function transaction(array $state): Response
    {
        return self::json([
            'data' => $state + [
                'id' => self::TRANSACTION,
                'currency_code' => self::CURRENCY,
                'details' => [
                    'line_items' => [['id' => self::LINE_ITEM, 'totals' => ['total' => (string) self::AMOUNT]]],
                    'totals' => ['grand_total' => (string) self::AMOUNT, 'currency_code' => self::CURRENCY],
                ],
            ],
            'meta' => ['request_id' => 'req_contract'],
        ]);
    }

    /**
     * No earlier refunds, on one page. Only the sale's own adjustments are ever asked for.
     */
    private static function adjustments(RequestInterface $request): ?Response
    {
        parse_str($request->getUri()->getQuery(), $query);

        if (($query['transaction_id'] ?? null) !== self::TRANSACTION) {
            return null;
        }

        return self::json([
            'data' => [],
            'meta' => ['request_id' => 'req_contract', 'pagination' => ['per_page' => 200, 'has_more' => false]],
        ]);
    }

    /**
     * A refund of what was asked, which must be against the sale's own transaction: the whole of
     * it, or exactly the items a partial refund names.
     */
    private static function refunded(RequestInterface $request): ?Response
    {
        $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);

        if (($body['transaction_id'] ?? null) !== self::TRANSACTION || ($body['action'] ?? null) !== 'refund') {
            return null;
        }

        $total = match ($body['type'] ?? null) {
            'full' => self::AMOUNT,
            'partial' => array_sum(array_map(
                static fn (array $item): int => $item['item_id'] === self::LINE_ITEM ? (int) $item['amount'] : PHP_INT_MAX,
                $body['items'] ?? []
            )),
            default => null,
        };

        if ($total === null || $total > self::AMOUNT) {
            return null;
        }

        return self::json([
            'data' => [
                'id' => 'adj_contract_1',
                'action' => 'refund',
                'transaction_id' => self::TRANSACTION,
                'status' => 'approved',
                'currency_code' => self::CURRENCY,
                'totals' => ['total' => (string) $total],
            ],
            'meta' => ['request_id' => 'req_contract'],
        ]);
    }
}
