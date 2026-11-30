<?php

namespace NoncePay\PrestaShop\Tests;

use NoncePay\PrestaShop\Api;
use NoncePay\PrestaShop\Callback;
use NoncePay\PrestaShop\PublicKey;
use NoncePay\PrestaShop\Tests\Support\FakeShop;
use NoncePay\PrestaShop\Tests\Support\MemoryStore;
use PHPUnit\Framework\TestCase;

final class CallbackTest extends TestCase
{
    const LINK = '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13';
    const CHECKOUT = 'chk_2pX7mK9qL4nR1vT8wB5sY3';
    const NOW = 1700000100;

    /** @var MemoryStore */
    private $store;
    /** @var FakeShop */
    private $shop;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->store->insertLink($this->row());
        $this->shop = new FakeShop();
        $this->shop->orders[42] = ['reference' => 'XKBKNABJK', 'total' => '49.900000', 'currency' => 'USD', 'state' => FakeShop::AWAITING];
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'id_order' => 42,
            'link_id' => self::LINK,
            'payment_url' => 'https://noncepay.app/pay/?id=' . self::LINK,
            'success_token' => 'secret',
            'amount' => '49.9',
            'currency' => 'USD',
            'tolerance' => '0.5',
            'expires_at' => 1800000000,
            'status' => 'open',
            'created_at' => 1700000000,
        ], $overrides);
    }

    private function paid(array $overrides = []): string
    {
        return json_encode(array_merge([
            'type' => 'payment',
            'link_id' => self::LINK,
            'value' => '49.90',
            'currency' => 'USD',
            'paid_amount_fiat' => '49.90',
            'paid_coin' => 'trc20_usdt',
            'paid_amount' => '49.9',
            'exchange_rate' => '1',
            'txids' => 'abc123',
            'address_in' => 'TXyz',
            'is_paid' => '1',
        ], $overrides));
    }

    private function handle(string $body, ?string $signature = null, array $query = ['id_order' => '42']): array
    {
        return $this->notifications()->handle($body, $signature ?? PublicKeyTest::sign($body), $query);
    }

    private function notifications(): Callback
    {
        $api = new Api('https://api.test', function () {
            return [200, json_encode(['status' => 'success', 'pubkey' => PublicKeyTest::pem()])];
        });
        return new Callback($this->store, $this->shop, new PublicKey($api, $this->store, ''), self::NOW);
    }

    private function event(string $type, array $data = [], string $id = 'evt_7tR2kM9pQ4xL1nV8wC5bZ3'): string
    {
        $defaults = strpos($type, 'checkout.') === 0 ? [
            'object' => 'checkout',
            'id' => self::CHECKOUT,
            'type' => 'payment',
            'status' => 'paid',
            'url' => 'https://checkout.noncepay.app/?id=' . self::LINK,
            'amount' => '49.90',
            'currency' => 'usd',
            'amount_paid' => '49.90',
            'amount_due' => '0.00',
            'assets' => [['asset' => 'usdt', 'network' => 'tron']],
            'tolerance_percent' => '0.5',
            'metadata' => ['order_id' => '42', 'cart_id' => '7'],
        ] : [
            'object' => 'payment',
            'id' => 'pay_8hQ2nV5kW1xC7mB3pL9rT4',
            'address_id' => 'addr_4vJ9kQ2mXnL8pR7sT1wY3z',
            'checkout_id' => self::CHECKOUT,
            'status' => 'forwarded',
            'asset' => 'usdt',
            'network' => 'tron',
            'amount' => '49.97',
            'amount_forwarded' => '49.04',
            'metadata' => [],
        ];
        return json_encode(['object' => 'event', 'id' => $id, 'type' => $type, 'created_at' => '2023-11-14T22:15:00Z', 'data' => array_merge($defaults, $data)]);
    }

    private function handleEvent(string $body, ?string $signature = null): array
    {
        return $this->notifications()->handleEvent($body, $signature ?? self::signature($body, self::NOW), ['id_order' => '42']);
    }

    private static function signature(string $body, int $t): string
    {
        return 't=' . $t . ',v1=' . PublicKeyTest::sign($t . '.' . $body);
    }

    private function storeCheckout(): void
    {
        $this->store->insertLink($this->row([
            'link_id' => self::CHECKOUT,
            'payment_url' => 'https://checkout.noncepay.app/?id=' . self::LINK,
            'success_token' => 'v2-secret',
        ]));
    }

    public function testMarksTheOrderOfAPaidCheckoutPaid(): void
    {
        $this->storeCheckout();
        $this->assertSame(200, $this->handleEvent($this->event('checkout.paid'))[0]);
        $this->assertSame([['id_order' => 42, 'transaction_id' => self::CHECKOUT, 'amount' => '49.9']], $this->shop->payments);
        $this->assertSame('Payment accepted', $this->shop->orders[42]['state']);
        $this->assertSame('paid', $this->store->findLink(self::CHECKOUT)['status']);
        $this->assertSame('Success', $this->shop->lastStatus());
        $this->assertSame('evt_7tR2kM9pQ4xL1nV8wC5bZ3', $this->shop->logs[0]['data']['event']);
    }

    public function testRejectsAnEventWithoutAValidFreshSignature(): void
    {
        $this->storeCheckout();
        $body = $this->event('checkout.paid');
        $tampered = str_replace('"amount_paid":"49.90"', '"amount_paid":"99.90"', $body);
        $reencoded = json_encode(json_decode($body, true), JSON_PRETTY_PRINT);
        $cases = [
            'missing' => [$body, ''],
            'malformed' => [$body, 'v1=' . PublicKeyTest::sign(self::NOW . '.' . $body)],
            'tampered' => [$tampered, self::signature($body, self::NOW)],
            'raw body re-encoded' => [$reencoded, self::signature($body, self::NOW)],
            'other timestamp' => [$body, 't=' . (self::NOW - 1) . ',v1=' . PublicKeyTest::sign(self::NOW . '.' . $body)],
            'stale' => [$body, self::signature($body, self::NOW - 301)],
            'future' => [$body, self::signature($body, self::NOW + 301)],
            'v1 signature' => [$body, 't=' . self::NOW . ',v1=' . PublicKeyTest::sign($body)],
        ];
        foreach ($cases as $name => list($sent, $signature)) {
            $this->assertSame([401, 'Bad signature'], $this->handleEvent($sent, $signature), $name);
        }
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Invalid signature', $this->shop->lastStatus());
        $this->assertSame(200, $this->handleEvent($body, self::signature($body, self::NOW - 300))[0], 'within 5 minutes');
    }

    public function testRejectsAnEventSignedWithAnotherKey(): void
    {
        $this->storeCheckout();
        $body = $this->event('checkout.paid');
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_sign(self::NOW . '.' . $body, $raw, $key, OPENSSL_ALGO_SHA256);
        $this->assertSame([401, 'Bad signature'], $this->handleEvent($body, 't=' . self::NOW . ',v1=' . base64_encode($raw)));
        $this->assertSame([], $this->shop->payments);
    }

    public function testRecordsAReplayedOrResentCheckoutPaidOnce(): void
    {
        $this->storeCheckout();
        $body = $this->event('checkout.paid');
        $this->handleEvent($body);
        $this->assertSame(200, $this->handleEvent($body)[0]);
        $this->assertSame(200, $this->handleEvent($body, self::signature($body, self::NOW - 60))[0], 'a resend: same event, new t');
        $this->assertCount(1, $this->shop->payments);
        $this->assertSame('Duplicate, already recorded', $this->shop->lastStatus());
    }

    public function testChecksTheCheckoutPaidAmountsAgainstTheOrderAsForALink(): void
    {
        $this->storeCheckout();
        $this->handleEvent($this->event('checkout.paid', ['amount_paid' => '49.65']));
        $this->handleEvent($this->event('checkout.paid', ['amount' => '4.99', 'amount_paid' => '4.99']));
        $this->handleEvent($this->event('checkout.paid', ['currency' => 'eur']));
        $this->handleEvent($this->event('checkout.paid', ['amount_paid' => null]));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Amount mismatch, review manually', $this->shop->lastStatus());

        $this->handleEvent($this->event('checkout.paid', ['status' => 'open']));
        $this->assertSame('Checkout not paid, ignored', $this->shop->lastStatus());
        $this->assertSame([], $this->shop->payments);

        $this->handleEvent($this->event('checkout.paid', ['amount_paid' => '49.66']));
        $this->assertSame('49.9', $this->shop->payments[0]['amount'], 'a shortfall within the tolerance, raised to the order amount');
    }

    public function testRecordsAnOverpaidCheckoutAsPaid(): void
    {
        $this->storeCheckout();
        $this->handleEvent($this->event('checkout.paid', ['amount_paid' => '60.00']));
        $this->assertSame('60', $this->shop->payments[0]['amount']);
    }

    public function testLogsPaymentAndExpiryEventsWithoutRecordingAPayment(): void
    {
        $this->storeCheckout();
        foreach (['payment.detected', 'payment.forwarded', 'payment.below_minimum'] as $type) {
            $this->assertSame(200, $this->handleEvent($this->event($type, ['status' => substr($type, 8)]))[0], $type);
            $this->assertSame('Payment notification', $this->shop->lastStatus());
            $this->assertSame(42, $this->shop->logs[count($this->shop->logs) - 1]['id_order']);
        }
        $this->assertSame(200, $this->handleEvent($this->event('checkout.expired', ['status' => 'expired', 'amount_paid' => '0.00']))[0]);
        $this->assertSame('Checkout expired', $this->shop->lastStatus());
        $this->assertSame([], $this->shop->payments);
        $this->assertSame(FakeShop::AWAITING, $this->shop->orders[42]['state']);
    }

    public function testAnswers400ToAnEventOfAnUnknownCheckout(): void
    {
        $this->storeCheckout();
        $this->assertSame(400, $this->handleEvent($this->event('checkout.paid', ['id' => 'chk_unknown0000000000000000']))[0]);
        $this->assertSame(400, $this->handleEvent($this->event('payment.forwarded', ['checkout_id' => null]))[0]);
        $this->assertSame(400, $this->handleEvent($this->event('checkout.paid', ['id' => self::LINK]))[0], 'a v1 link is not a checkout');
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Unknown checkout, rejected', $this->shop->lastStatus());
    }

    public function testAV1CallbackCannotSettleACheckout(): void
    {
        $this->storeCheckout();
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['link_id' => self::CHECKOUT])));
        $this->assertSame([], $this->shop->payments);
    }

    public function testTheV1CallbackOfALinkCreatedBeforeTheUpdateStillSettlesItsOrder(): void
    {
        $this->storeCheckout();
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertSame([['id_order' => 42, 'transaction_id' => self::LINK, 'amount' => '49.9']], $this->shop->payments);
        $this->assertSame('open', $this->store->findLink(self::CHECKOUT)['status']);
    }

    public function testNeverLogsTheCheckoutSuccessToken(): void
    {
        $this->storeCheckout();
        $this->handleEvent($this->event('checkout.paid'));
        $this->assertStringNotContainsString('v2-secret', json_encode($this->shop->logs));
    }

    public function testMarksTheOrderOfAPaidLinkPaid(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertSame([['id_order' => 42, 'transaction_id' => self::LINK, 'amount' => '49.9']], $this->shop->payments);
        $this->assertSame('Payment accepted', $this->shop->orders[42]['state']);
        $this->assertSame('paid', $this->store->links[0]['status']);
        $this->assertSame('Success', $this->shop->lastStatus());
    }

    public function testRejectsABadSignatureSoNoncePayRetries(): void
    {
        $this->assertSame([401, 'Bad signature'], $this->handle($this->paid(), PublicKeyTest::sign('something else')));
        $this->assertSame([401, 'Bad signature'], $this->handle($this->paid(), ''));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Invalid signature', $this->shop->lastStatus());
    }

    public function testRecordsADuplicateCallbackOnce(): void
    {
        $this->handle($this->paid());
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->payments);
        $this->assertSame('Duplicate, already recorded', $this->shop->lastStatus());
    }

    public function testARetryCompletesAPaymentRecordedBeforeTheStateChangeFailed(): void
    {
        $this->shop->failStateChange = true;
        $this->assertSame(503, $this->handle($this->paid())[0]);
        $this->assertSame(FakeShop::AWAITING, $this->shop->orders[42]['state']);
        $this->assertSame('open', $this->store->links[0]['status']);

        $this->shop->failStateChange = false;
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->payments);
        $this->assertSame('Payment accepted', $this->shop->orders[42]['state']);
    }

    public function testTheOrderComesFromTheStoredLinkNotTheUnsignedUrl(): void
    {
        $this->shop->orders[99] = ['reference' => 'OTHER', 'total' => '500', 'currency' => 'USD', 'state' => FakeShop::AWAITING];
        $this->handle($this->paid(), null, ['id_order' => '99']);
        $this->assertSame(42, $this->shop->payments[0]['id_order']);
        $this->assertSame(FakeShop::AWAITING, $this->shop->orders[99]['state']);
    }

    public function testAcknowledgesDepositCallbacksWithoutRecordingAnything(): void
    {
        $body = json_encode(['uuid' => 'd1', 'coin' => 'trc20_usdt', 'value_coin' => '10', 'pending' => '0', 'txid_in' => 'abc']);
        $this->assertSame([200, '*ok*'], $this->handle($body, null, ['id_order' => '42', 'noncepay_link' => self::LINK]));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Deposit notification', $this->shop->lastStatus());
        $this->assertSame(42, $this->shop->logs[0]['id_order']);
    }

    public function testIgnoresAnUnknownLinkOrAnUnpaidOne(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['link_id' => 'ffffffff-0000-4000-8000-000000000000'])));
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['is_paid' => '0'])));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Unknown link, ignored', $this->shop->lastStatus());
    }

    public function testRaisesAShortfallWithinToleranceToTheOrderAmount(): void
    {
        $this->handle($this->paid(['paid_amount_fiat' => '49.66']));
        $this->assertSame('49.9', $this->shop->payments[0]['amount']);
        $this->assertSame('Payment accepted', $this->shop->orders[42]['state']);
    }

    public function testLeavesAnUnderpaymentBeyondTheTolerance(): void
    {
        $this->assertSame([200, '*ok*'], $this->handle($this->paid(['paid_amount_fiat' => '49.65'])));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame(FakeShop::AWAITING, $this->shop->orders[42]['state']);
        $this->assertSame('Amount mismatch, review manually', $this->shop->lastStatus());
    }

    public function testRecordsNothingWhenTheSignedAmountIsNotTheStoredLink(): void
    {
        $this->handle($this->paid(['value' => '4.99', 'paid_amount_fiat' => '4.99']));
        $this->handle($this->paid(['currency' => 'EUR']));
        $this->handle($this->paid(['paid_amount_fiat' => '-60']));
        $this->assertSame([], $this->shop->payments);
    }

    public function testRecordsAnOverpaymentAsIs(): void
    {
        $this->handle($this->paid(['paid_amount_fiat' => '60.12']));
        $this->assertSame('60.12', $this->shop->payments[0]['amount']);
    }

    public function testLeavesAnOrderNoLongerAwaitingPaymentForReview(): void
    {
        $this->shop->orders[42]['state'] = 'Canceled';
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertSame([], $this->shop->payments);
        $this->assertSame('Paid link on an order in state "Canceled", review manually', $this->shop->lastStatus());
        $this->assertSame('paid', $this->store->links[0]['status']);
    }

    public function testAsksForARetryWhenBusyOrWhenPrestaShopRefuses(): void
    {
        $this->shop->lockFree = false;
        $this->assertSame(503, $this->handle($this->paid())[0]);
        $this->shop->lockFree = true;
        $this->shop->refusePayment = true;
        $this->assertSame(503, $this->handle($this->paid())[0]);
        $this->assertSame('open', $this->store->links[0]['status']);
        $this->shop->refusePayment = false;
        $this->assertSame([200, '*ok*'], $this->handle($this->paid()));
        $this->assertCount(1, $this->shop->payments);
    }

    public function testNeverLogsTheSuccessToken(): void
    {
        $this->handle($this->paid());
        $this->handle($this->paid(['link_id' => 'nope']));
        $this->assertStringNotContainsString('secret', json_encode($this->shop->logs));
    }
}
