<?php

declare(strict_types=1);

namespace Monad\Clarity\Tests\Services\CheckoutAdapters\Contract;

use Monad\Clarity\Console\CheckoutInstall;
use Monad\Clarity\Services\Checkout;
use Monad\Clarity\Services\Checkout\CheckoutException;
use Monad\Clarity\Services\Checkout\CheckoutRequest;
use Monad\Clarity\Services\Checkout\CheckoutSession;
use Monad\Clarity\Services\Checkout\Money;
use Monad\Clarity\Services\Checkout\RefundRequest;
use Monad\Clarity\Services\Checkout\TransactionLedger;
use Monad\Clarity\Services\Checkout\TransactionStatus;
use Monad\Clarity\Services\DB;
use Monad\Clarity\Services\Schema;
use Monad\Clarity\Tests\Services\CheckoutAdapters\FakeHttpClient;
use Nyholm\Psr7\Response;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * What `Services\Checkout` promises, held against every adapter that implements it.
 *
 * `Checkout`'s docblock says application code that switches gateways changes one constructor
 * call and nothing else. Each adapter's own suite proves it speaks its gateway. This suite
 * proves the four of them keep the same promises: one sale, opened, settled by a signed
 * callback, re-queried, refunded and recorded in `TransactionLedger`, by code that only ever
 * names `Checkout`. A subclass supplies the adapter and its gateway's wire format, and nothing
 * else. Every call and every assertion lives here, so no adapter is held to a looser contract.
 *
 * It asserts only what holds on every gateway. A refund's own status, the reference a refund
 * reports, a payment reference and the contents of a redirect URL legitimately differ between
 * gateways, so none of them is asserted. The scenario issues one partial refund, because live
 * Paddle refuses a second adjustment while the first awaits review.
 *
 * Mocked responses are written to the same understanding of each gateway that its adapter
 * holds, so passing here is not evidence that a gateway behaves this way. The live gate in
 * TestingStrategy.md still applies to every adapter.
 *
 * To hold a new adapter to the contract, extend its gateway's wire-format class, or this one
 * for a new gateway, and supply adapter() and gateway().
 *
 * @package Monad\Clarity\Tests\Services\CheckoutAdapters\Contract
 */
abstract class CheckoutContractTestCase extends TestCase
{
    protected const AMOUNT = 2500;
    protected const CURRENCY = 'USD';

    /**
     * The adapter under test, holding its gateway's usual webhook secret unless told not to.
     */
    abstract protected function adapter(FakeHttpClient $http, bool $withWebhookSecret = true): Checkout;

    /** The gateway name the adapter stamps onto every value object it returns. */
    abstract protected function gateway(): string;

    /**
     * The gateway's answer to $request, describing the one sale this scenario makes: opened
     * pending, then paid in full, for AMOUNT in CURRENCY. Null for a request the scenario never
     * expects, which fails the test.
     */
    abstract protected function route(RequestInterface $request): ?Response;

    /**
     * A delivery saying the sale was paid, signed the way the gateway signs it, with the
     * adapter's own webhook secret unless another is given.
     *
     * @return array{string, array<string, string>} The raw body and the request headers.
     */
    abstract protected function paidCallback(string $eventId, ?int $timestamp = null, ?string $secret = null): array;

    #[Before]
    public function setUpLedgerSchema(): void
    {
        DB::useConnection(new PDO('sqlite::memory:'));

        Schema::createTable(TransactionLedger::TRANSACTIONS_TABLE, CheckoutInstall::transactionsBlueprint());
        Schema::createTable(TransactionLedger::STATUSES_TABLE, CheckoutInstall::statusesBlueprint());
        Schema::createTable(TransactionLedger::REFUNDS_TABLE, CheckoutInstall::refundsBlueprint());
    }

    #[After]
    public function resetDB(): void
    {
        DB::reset();
    }

    // ---------------------------------------------------------------- createCheckout

    public function testCreateCheckoutOpensAPendingSaleForTheRequestedAmount(): void
    {
        $session = $this->adapter($this->gatewayDouble())->createCheckout(self::sale());

        self::assertSame($this->gateway(), $session->gateway);
        self::assertNotSame('', $session->gatewayReference);
        self::assertSame(TransactionStatus::Pending, $session->status);
        self::assertTrue($session->amount->equals(self::total()), 'The session is for the amount requested.');

        // Null is allowed: a custom checkout page (§9.5) has no redirect. A URL must be absolute.
        if ($session->redirectUrl !== null) {
            self::assertNotFalse(filter_var($session->redirectUrl, FILTER_VALIDATE_URL));
            self::assertMatchesRegularExpression('#^https?://#i', $session->redirectUrl);
        }
    }

    // ---------------------------------------------------------------- parseCallback

    public function testASignedPaymentCallbackSettlesTheSaleItNames(): void
    {
        $http = $this->gatewayDouble();
        $adapter = $this->adapter($http);
        $session = $adapter->createCheckout(self::sale());
        $sent = $http->requestCount();

        [$body, $headers] = $this->paidCallback('evt_contract_1');
        $event = $adapter->parseCallback($body, $headers);

        self::assertSame($this->gateway(), $event->gateway);
        self::assertSame($session->gatewayReference, $event->gatewayReference);
        self::assertSame(TransactionStatus::Success, $event->status);
        self::assertNotSame('', $event->eventId);
        self::assertNull($event->failureReason);
        self::assertSame($sent, $http->requestCount(), 'Verifying a callback calls nobody.');
    }

    public function testCallbackHeadersAreMatchedWhateverTheirCase(): void
    {
        $adapter = $this->adapter($this->gatewayDouble());
        [$body, $headers] = $this->paidCallback('evt_contract_1');

        foreach ([array_change_key_case($headers, CASE_LOWER), array_change_key_case($headers, CASE_UPPER)] as $cased) {
            self::assertSame(TransactionStatus::Success, $adapter->parseCallback($body, $cased)->status);
        }
    }

    public function testACallbackWhoseBodyChangedAfterSigningIsRefused(): void
    {
        [$body, $headers] = $this->paidCallback('evt_contract_1');

        $this->assertRefused($body . ' ', $headers);
    }

    public function testAnUnsignedCallbackIsRefused(): void
    {
        [$body] = $this->paidCallback('evt_contract_1');

        $this->assertRefused($body, []);
    }

    public function testACallbackWithAMalformedSignatureIsRefused(): void
    {
        [$body, $headers] = $this->paidCallback('evt_contract_1');

        $this->assertRefused($body, array_map(static fn (): string => 'not-a-signature', $headers));
    }

    public function testAStaleCallbackIsRefused(): void
    {
        [$body, $headers] = $this->paidCallback('evt_contract_1', time() - 3600);

        $this->assertRefused($body, $headers);
    }

    /**
     * Signed with the empty key, which is the one an unconfigured adapter would otherwise verify
     * against, and which anyone can sign with.
     */
    public function testAnAdapterWithoutAWebhookSecretRefusesEvenACallbackSignedWithAnEmptyKey(): void
    {
        $http = $this->gatewayDouble();
        [$body, $headers] = $this->paidCallback('evt_contract_1', secret: '');

        $this->expectException(CheckoutException::class);

        $this->adapter($http, withWebhookSecret: false)->parseCallback($body, $headers);
    }

    // ---------------------------------------------------------------- retrieveStatus

    public function testRetrieveStatusReportsTheSettledSale(): void
    {
        $adapter = $this->adapter($this->gatewayDouble());
        $session = $adapter->createCheckout(self::sale());

        $snapshot = $adapter->retrieveStatus($session->gatewayReference);

        self::assertSame($this->gateway(), $snapshot->gateway);
        self::assertSame($session->gatewayReference, $snapshot->gatewayReference);
        self::assertSame(TransactionStatus::Success, $snapshot->status);
        self::assertTrue($snapshot->amount->equals(self::total()));
        self::assertNull($snapshot->failureReason);
    }

    // ---------------------------------------------------------------- refund

    public function testAFullRefundOfTheSaleRefundsItsWholeAmount(): void
    {
        $adapter = $this->adapter($this->gatewayDouble());
        $session = $adapter->createCheckout(self::sale());

        $refund = $adapter->refund(new RefundRequest($session->gatewayReference));

        self::assertSame($this->gateway(), $refund->gateway);
        self::assertNotSame('', $refund->gatewayRefundId);
        self::assertTrue($refund->amount->equals(self::total()));
    }

    public function testAPartialRefundOfTheSaleRefundsExactlyItsAmount(): void
    {
        $adapter = $this->adapter($this->gatewayDouble());
        $session = $adapter->createCheckout(self::sale());

        $refund = $adapter->refund(new RefundRequest(
            reference: $session->gatewayReference,
            amount: new Money(1000, self::CURRENCY),
            reason: 'The customer kept one of two items.',
        ));

        self::assertSame($this->gateway(), $refund->gateway);
        self::assertTrue($refund->amount->equals(new Money(1000, self::CURRENCY)));
        self::assertSame('The customer kept one of two items.', $refund->reason);
    }

    // ---------------------------------------------------------------- refusals

    public function testAGatewayRefusalOfACheckoutIsACheckoutExceptionNamingTheGateway(): void
    {
        $this->assertGatewayRefusal(static fn (Checkout $adapter) => $adapter->createCheckout(self::sale()));
    }

    public function testAGatewayRefusalOfAReQueryIsACheckoutExceptionNamingTheGateway(): void
    {
        $reference = $this->adapter($this->gatewayDouble())->createCheckout(self::sale())->gatewayReference;

        $this->assertGatewayRefusal(static fn (Checkout $adapter) => $adapter->retrieveStatus($reference));
    }

    public function testAGatewayRefusalOfARefundIsACheckoutExceptionNamingTheGateway(): void
    {
        $reference = $this->adapter($this->gatewayDouble())->createCheckout(self::sale())->gatewayReference;

        $this->assertGatewayRefusal(static fn (Checkout $adapter) => $adapter->refund(new RefundRequest($reference)));
    }

    // ---------------------------------------------------------------- with the ledger

    /**
     * The whole sale through `TransactionLedger`, which is gateway-agnostic. If any adapter's
     * value objects disagreed with the others', this is where a switched gateway would break.
     */
    public function testTheLedgerRecordsTheWholeSaleTheSameWayOnEveryGateway(): void
    {
        $ledger = new TransactionLedger();
        $adapter = $this->adapter($this->gatewayDouble());

        $session = $adapter->createCheckout(self::sale());
        $transactionId = $ledger->open(self::sale(), $session);

        [$body, $headers] = $this->paidCallback('evt_contract_1');
        $event = $adapter->parseCallback($body, $headers);

        self::assertTrue($ledger->recordCallback($event), 'The payment callback settles the sale.');
        self::assertFalse($ledger->recordCallback($event), 'A redelivery changes nothing.');
        self::assertFalse(
            $ledger->recordSnapshot($adapter->retrieveStatus($session->gatewayReference)),
            'A re-query agrees with the callback, so it changes nothing either.'
        );

        $refund = $adapter->refund(new RefundRequest($session->gatewayReference, new Money(1000, self::CURRENCY)));

        self::assertNotNull($ledger->recordRefund($transactionId, $refund));
        self::assertNull($ledger->recordRefund($transactionId, $refund), 'A refund is recorded once.');

        $transaction = $ledger->find($transactionId);
        self::assertNotNull($transaction);
        self::assertSame($this->gateway(), $transaction['gateway']);
        self::assertSame(TransactionStatus::Success->value, $transaction['status']);
        self::assertTrue($ledger->refundableAmount($transactionId)->equals(new Money(1500, self::CURRENCY)));
        self::assertCount(2, $ledger->statusHistory($transactionId));
    }

    // ---------------------------------------------------------------- helpers

    protected static function sale(): CheckoutRequest
    {
        return new CheckoutRequest(
            reference: 'ORDER-CONTRACT-1',
            amount: self::total(),
            successUrl: 'https://shop.test/success',
            cancelUrl: 'https://shop.test/cancel',
        );
    }

    protected static function total(): Money
    {
        return new Money(self::AMOUNT, self::CURRENCY);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected static function json(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * The gateway, answering only the requests this scenario makes.
     */
    private function gatewayDouble(): FakeHttpClient
    {
        return new FakeHttpClient(fn (RequestInterface $request): Response => $this->route($request) ?? self::fail(sprintf(
            '%s sent %s %s, which no step of the contract scenario expects.',
            $this->gateway(),
            $request->getMethod(),
            (string) $request->getUri()
        )));
    }

    /**
     * @param array<string, string> $headers
     */
    private function assertRefused(string $body, array $headers): void
    {
        $http = $this->gatewayDouble();

        try {
            $this->adapter($http)->parseCallback($body, $headers);
            self::fail('A callback that does not verify must be refused.');
        } catch (CheckoutException) {
            self::assertSame(0, $http->requestCount(), 'A refused callback calls nobody.');
        }
    }

    /**
     * @param callable(Checkout): mixed $call
     */
    private function assertGatewayRefusal(callable $call): void
    {
        $refusing = new FakeHttpClient(static fn (): Response => self::json(['error' => [
            'type' => 'request_error',
            'code' => 'contract_refusal',
            'detail' => 'Refused by the contract test.',
        ]], 400));

        try {
            $call($this->adapter($refusing));
            self::fail('A 400 from the gateway must be refused.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString($this->gateway(), $e->getMessage());
            self::assertStringContainsString('400', $e->getMessage());
        }
    }
}
