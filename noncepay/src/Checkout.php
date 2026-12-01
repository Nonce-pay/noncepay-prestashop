<?php
/**
 * NoncePay for PrestaShop
 *
 * @author    NoncePay <contact@noncepay.app>
 * @copyright 2026 NoncePay
 * @license   https://opensource.org/licenses/MIT MIT License
 */

namespace NoncePay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The NoncePay checkout of an order awaiting payment: reused while it is open, created otherwise.
 */
final class Checkout
{
    public const LINK_DAYS = 7;
    // A stored link is reused only while it has at least this long left to be paid.
    public const REUSE_MARGIN = 3600;
    public const MAX_DESCRIPTION = 128;

    /** @var Settings */
    private $settings;
    /** @var Store */
    private $store;
    /** @var Api */
    private $api;
    /** @var Shop */
    private $shop;
    /** @var int */
    private $now;

    public function __construct(Settings $settings, Store $store, Api $api, Shop $shop, int $now)
    {
        $this->settings = $settings;
        $this->store = $store;
        $this->api = $api;
        $this->shop = $shop;
        $this->now = $now;
    }

    /**
     * The payment page of the order's open checkout for its current total, created when there is none.
     *
     * @param array{redirect_url:string,callback_url:string,description:string,metadata:array<string,string>} $page
     *
     * @throws ApiException
     */
    public function paymentUrl(int $orderId, array $page): string
    {
        if ($this->settings->errors) {
            throw new ApiException('NoncePay is not configured: ' . implode(' ', $this->settings->errors));
        }
        $order = $this->shop->order($orderId);
        if ($order === null || !$order['payable']) {
            throw new ApiException('Order ' . $orderId . ' is not awaiting a NoncePay payment');
        }
        $amount = Decimal::parse($order['total']);
        if ($amount === null || Decimal::isZero($amount)) {
            throw new ApiException('Order ' . $orderId . ' has no amount to pay');
        }
        $currency = strtoupper($order['currency']);
        if (!Settings::currencySupported($currency)) {
            throw new ApiException('NoncePay cannot price an order in ' . $currency);
        }

        $row = $this->store->reusableLink($orderId, $amount, $currency, $this->now + self::REUSE_MARGIN);
        if ($row) {
            $id = (string) $row['link_id'];
            try {
                // A v1 link stored before the switch to API v2 stays usable: its callbacks are still handled.
                $status = Api::isCheckoutId($id) ? $this->api->checkoutStatus($id) : $this->api->linkStatus($id);
            } catch (ApiException $e) {
                $status = 'open';
            }
            if ($status === 'open' || $status === 'paid') {
                return (string) $row['payment_url'];
            }
        }

        $expiresAt = $this->now + self::LINK_DAYS * 86400;
        $checkout = $this->api->createCheckout($this->checkoutBody($amount, $currency, $expiresAt, $page));
        $this->store->insertLink([
            'id_order' => $orderId,
            'link_id' => $checkout['id'],
            'payment_url' => $checkout['url'],
            'success_token' => $checkout['success_token'],
            'amount' => $amount,
            'currency' => $currency,
            'tolerance' => $this->settings->tolerance,
            'expires_at' => $expiresAt,
            'status' => 'open',
            'created_at' => $this->now,
        ]);

        return $checkout['url'];
    }

    /**
     * @param array{redirect_url:string,callback_url:string,description:string,metadata:array<string,string>} $page
     */
    public function checkoutBody(string $amount, string $currency, int $expiresAt, array $page): array
    {
        $wallets = [];
        foreach ($this->settings->wallets as $family => $wallet) {
            $wallets[$family] = self::destination($wallet);
        }
        $body = [
            'amount' => $amount,
            'currency' => strtolower($currency),
            'wallets' => $wallets,
        ];
        if ($this->settings->assets) {
            $body['assets'] = $this->settings->assets;
        }
        $body['webhook_url'] = (string) $page['callback_url'];
        $body['notify_detected'] = false;
        $body['redirect_url'] = (string) $page['redirect_url'];
        $body['description'] = Settings::truncate((string) $page['description'], self::MAX_DESCRIPTION);
        if ($this->settings->merchantName !== '') {
            $body['merchant_name'] = $this->settings->merchantName;
        }
        if ($this->settings->logoUrl !== '') {
            $body['logo_url'] = $this->settings->logoUrl;
        }
        $body['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', $expiresAt);
        if (!Decimal::isZero($this->settings->tolerance)) {
            $body['tolerance_percent'] = $this->settings->tolerance;
        }
        $body['metadata'] = $page['metadata'];

        return $body;
    }

    /**
     * A wallet setting as a v2 destination: the address, or the split 0.7@addressA|0.3@addressB as a list.
     *
     * @return string|array<int,array{address:string,share:string}>
     */
    private static function destination(string $wallet)
    {
        $outputs = [];
        foreach (explode('|', $wallet) as $output) {
            $parts = explode('@', $output, 2);
            if (count($parts) !== 2) {
                // A plain address, or a split the API rejects with its own message.
                return $wallet;
            }
            $outputs[] = ['address' => $parts[1], 'share' => $parts[0]];
        }

        return $outputs;
    }

    /**
     * Whether the customer comes back with the success token of one of the order's links or checkouts: proof they
     * reached the paid page. The token is matched within the order, so the link_id or checkout_id sent along is not needed.
     */
    public function returnedFromPaidLink(int $orderId, string $token): bool
    {
        if ($token === '') {
            return false;
        }
        foreach ($this->store->orderLinks($orderId) as $row) {
            if (hash_equals((string) $row['success_token'], $token)) {
                return true;
            }
        }

        return false;
    }
}
