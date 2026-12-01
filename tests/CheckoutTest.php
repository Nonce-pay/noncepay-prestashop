<?php

namespace NoncePay\PrestaShop\Tests;

use NoncePay\PrestaShop\ApiException;
use NoncePay\PrestaShop\Checkout;
use NoncePay\PrestaShop\Settings;
use NoncePay\PrestaShop\Tests\Support\FakeApi;
use NoncePay\PrestaShop\Tests\Support\FakeShop;
use NoncePay\PrestaShop\Tests\Support\MemoryStore;
use PHPUnit\Framework\TestCase;

final class CheckoutTest extends TestCase
{
    const NOW = 1700000000;

    const PAGE = [
        'redirect_url' => 'https://shop.acme.test/order-confirmation?id_cart=7&id_module=80&id_order=42&key=abc',
        'callback_url' => 'https://shop.acme.test/module/noncepay/callback?id_order=42',
        'description' => 'Order XKBKNABJK',
        'metadata' => ['order_id' => '42', 'cart_id' => '7', 'reference' => 'XKBKNABJK'],
    ];

    /** @var MemoryStore */
    private $store;
    /** @var FakeApi */
    private $fake;
    /** @var FakeShop */
    private $shop;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->fake = new FakeApi();
        $this->shop = new FakeShop();
        $this->shop->orders[42] = ['reference' => 'XKBKNABJK', 'total' => '49.900000', 'currency' => 'USD', 'state' => FakeShop::AWAITING];
    }

    private function checkout(array $settings = [], int $now = self::NOW): Checkout
    {
        $params = array_merge([
            'shop_name' => 'Acme <Store>',
            'address_evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
            'address_tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
            'coins' => 'trc20/usdt,bep20/usdt',
            'logo_url' => 'https://acme.test/logo.png',
            'tolerance' => '0.5',
        ], $settings);
        return new Checkout(Settings::fromParams($params), $this->store, $this->fake->api(), $this->shop, $now);
    }

    public function testCreatesAnApiV2CheckoutForTheOrder(): void
    {
        $url = $this->checkout(['address_btc' => '0.7@bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq|0.3@bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx'])->paymentUrl(42, self::PAGE);

        $this->assertSame('https://checkout.noncepay.app/?id=00000000-0000-4000-8000-000000000001', $url);
        $this->assertSame('https://api.test/v2/checkouts', $this->fake->calls[0]);
        $this->assertSame([
            'amount' => '49.9',
            'currency' => 'usd',
            'wallets' => [
                'evm' => '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266',
                'tron' => 'TJzXZQhbhJB3dA2TmxmvyPxk2nKsmZ6yWf',
                'btc' => [
                    ['address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq', 'share' => '0.7'],
                    ['address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx', 'share' => '0.3'],
                ],
            ],
            'assets' => [['asset' => 'usdt', 'network' => 'tron'], ['asset' => 'usdt', 'network' => 'bsc']],
            'webhook_url' => self::PAGE['callback_url'],
            'notify_detected' => false,
            'redirect_url' => self::PAGE['redirect_url'],
            'description' => 'Order XKBKNABJK',
            'merchant_name' => 'Acme <Store>',
            'logo_url' => 'https://acme.test/logo.png',
            'expires_at' => '2023-11-21T22:13:20Z',
            'tolerance_percent' => '0.5',
            'metadata' => ['order_id' => '42', 'cart_id' => '7', 'reference' => 'XKBKNABJK'],
        ], $this->fake->body(0));
        $this->assertStringNotContainsString('\\/', (string) $this->fake->bodies[0]);

        $row = $this->store->links[0];
        $this->assertSame(42, $row['id_order']);
        $this->assertSame('chk_0000000000000000000001', $row['link_id']);
        $this->assertSame('token-1', $row['success_token']);
        $this->assertSame(['49.9', 'USD', '0.5', self::NOW + 7 * 86400], [$row['amount'], $row['currency'], $row['tolerance'], $row['expires_at']]);
    }

    public function testOmitsAZeroToleranceAndTheAssetsWhenEveryCoinIsOffered(): void
    {
        $this->checkout(['tolerance' => '0', 'merchant_name' => 'Acme', 'coins' => ''])->paymentUrl(42, self::PAGE);
        $body = $this->fake->body(0);
        $this->assertArrayNotHasKey('tolerance_percent', $body);
        $this->assertArrayNotHasKey('assets', $body);
        $this->assertSame('Acme', $body['merchant_name']);
    }

    public function testReusesTheOpenCheckoutOnASecondVisit(): void
    {
        $first = $this->checkout()->paymentUrl(42, self::PAGE);
        $second = $this->checkout([], self::NOW + 3600)->paymentUrl(42, self::PAGE);
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->fake->count('/v2/checkouts'));
        $this->assertSame('https://api.test/v2/checkouts/chk_0000000000000000000001', $this->fake->calls[1]);
    }

    public function testReusesAnOpenV1LinkStoredBeforeTheUpdate(): void
    {
        $this->store->insertLink([
            'id_order' => 42, 'link_id' => '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13', 'payment_url' => 'https://noncepay.app/pay/?id=3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13',
            'success_token' => 'old', 'amount' => '49.9', 'currency' => 'USD', 'tolerance' => '0.5',
            'expires_at' => self::NOW + 86400 * 5, 'status' => 'open', 'created_at' => self::NOW - 86400 * 2,
        ]);
        $this->assertSame('https://noncepay.app/pay/?id=3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13', $this->checkout()->paymentUrl(42, self::PAGE));
        $this->assertSame(['https://api.test/link/3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13/'], $this->fake->calls);

        $this->fake->responses['/link/3f6c'] = [200, json_encode(['status' => 'success', 'link_status' => 'expired'])];
        $this->assertStringStartsWith('https://checkout.noncepay.app/', $this->checkout()->paymentUrl(42, self::PAGE));
        $this->assertSame(1, $this->fake->count('/v2/checkouts'));
    }

    public function testCreatesANewCheckoutWhenTheTotalChanges(): void
    {
        $this->checkout()->paymentUrl(42, self::PAGE);
        $this->shop->orders[42]['total'] = '59.900000';
        $second = $this->checkout()->paymentUrl(42, self::PAGE);
        $this->assertStringEndsWith('000000000002', $second);
        $this->assertSame('59.9', $this->fake->body(1)['amount']);
    }

    public function testCreatesANewCheckoutWhenTheOldOneIsAboutToExpireOrWasDisabled(): void
    {
        $this->checkout()->paymentUrl(42, self::PAGE);
        $this->checkout([], self::NOW + 7 * 86400 - 1800)->paymentUrl(42, self::PAGE);
        $this->assertSame(2, $this->fake->count('/v2/checkouts'));

        $this->fake->responses['/v2/checkouts/chk_'] = [200, json_encode(['object' => 'checkout', 'status' => 'disabled'])];
        $this->checkout([], self::NOW + 7 * 86400 - 1800)->paymentUrl(42, self::PAGE);
        $this->assertSame(3, $this->fake->count('/v2/checkouts'));
    }

    /** @dataProvider refusals */
    public function testRefusesWithoutCallingTheApi(callable $arrange, string $message): void
    {
        $settings = $arrange($this->shop);
        try {
            $this->checkout($settings)->paymentUrl(42, self::PAGE);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame([], $this->fake->calls);
        $this->assertSame([], $this->store->links);
    }

    public function refusals(): array
    {
        return [
            'unsupported currency' => [function (FakeShop $shop) {
                $shop->orders[42]['currency'] = 'XAF';
                return [];
            }, 'cannot price an order in XAF'],
            'order no longer awaiting' => [function (FakeShop $shop) {
                $shop->orders[42]['state'] = 'Payment accepted';
                return [];
            }, 'not awaiting'],
            'zero total' => [function (FakeShop $shop) {
                $shop->orders[42]['total'] = '0.000000';
                return [];
            }, 'no amount'],
            'no wallet' => [function () {
                return ['address_evm' => '', 'address_tron' => ''];
            }, 'Enter at least one receiving wallet'],
        ];
    }

    public function testStoresNothingWhenTheApiRefuses(): void
    {
        $this->fake->responses['/v2/checkouts'] = [400, json_encode(['error' => ['code' => 'invalid_destination', 'message' => 'The tron wallet is not a valid address', 'param' => 'wallets.tron']])];
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('NoncePay API /v2/checkouts error (HTTP 400): The tron wallet is not a valid address (code: invalid_destination) (param: wallets.tron)');
        try {
            $this->checkout()->paymentUrl(42, self::PAGE);
        } finally {
            $this->assertSame([], $this->store->links);
        }
    }

    public function testRecognisesTheReturnFromAPaidCheckoutOnlyWithItsToken(): void
    {
        $checkout = $this->checkout();
        $checkout->paymentUrl(42, self::PAGE);
        $this->store->insertLink(['id_order' => 42, 'link_id' => '3f6c2a1e-8b4d-4c7a-9e21-5d0f7b9a6c13', 'success_token' => 'v1-token']);

        $this->assertTrue($checkout->returnedFromPaidLink(42, 'token-1'));
        $this->assertTrue($checkout->returnedFromPaidLink(42, 'v1-token'), 'a v1 link created before the update');
        $this->assertFalse($checkout->returnedFromPaidLink(42, 'forged'));
        $this->assertFalse($checkout->returnedFromPaidLink(43, 'token-1'));
        $this->assertFalse($checkout->returnedFromPaidLink(42, ''));
        $this->assertSame([], $this->shop->payments, 'the redirect never records a payment');
    }
}
