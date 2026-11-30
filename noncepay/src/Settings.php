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
 * The module configuration, read from its settings and checked.
 *
 * Wallets are checked lightly (format per family); the API checks them strictly when a checkout is created.
 */
final class Settings
{
    public const DEFAULT_API = 'https://api.noncepay.app';

    public const FAMILIES = ['evm', 'tron', 'btc', 'ltc', 'bch', 'doge', 'sol'];

    // NoncePay's fiat list (app/rates/config.ts): a link can only be priced in one of these.
    public const FIAT = [
        'USD', 'EUR', 'GBP', 'CAD', 'JPY', 'AED', 'MYR', 'IDR', 'THB', 'CHF', 'SGD', 'RUB', 'ZAR',
        'TRY', 'LKR', 'RON', 'BGN', 'HUF', 'CZK', 'PHP', 'PLN', 'UGX', 'MXN', 'INR', 'HKD', 'CNY',
        'BRL', 'DKK', 'TWD', 'AUD', 'NGN', 'SEK', 'NOK', 'UAH', 'VND', 'COP', 'NZD',
    ];

    public const MAX_MERCHANT_NAME = 64;

    // The v1 ticker path of each asset (app/tickers/config.ts) => [asset, network] of API v2.
    public const COINS = [
        'eth' => ['eth', 'ethereum'],
        'erc20/usdt' => ['usdt', 'ethereum'],
        'erc20/usdc' => ['usdc', 'ethereum'],
        'erc20/1inch' => ['1inch', 'ethereum'],
        'erc20/arb' => ['arb', 'ethereum'],
        'erc20/bnb' => ['bnb', 'ethereum'],
        'erc20/cbbtc' => ['cbbtc', 'ethereum'],
        'erc20/dai' => ['dai', 'ethereum'],
        'erc20/link' => ['link', 'ethereum'],
        'erc20/musd' => ['musd', 'ethereum'],
        'erc20/ondo' => ['ondo', 'ethereum'],
        'erc20/pepe' => ['pepe', 'ethereum'],
        'erc20/pol' => ['pol', 'ethereum'],
        'erc20/pyusd' => ['pyusd', 'ethereum'],
        'erc20/shib' => ['shib', 'ethereum'],
        'erc20/trx' => ['trx', 'ethereum'],
        'erc20/usd1' => ['usd1', 'ethereum'],
        'erc20/wxrp' => ['wxrp', 'ethereum'],
        'erc20/xaut' => ['xaut', 'ethereum'],
        'bep20/bnb' => ['bnb', 'bsc'],
        'bep20/usdt' => ['usdt', 'bsc'],
        'bep20/usdc' => ['usdc', 'bsc'],
        'bep20/1inch' => ['1inch', 'bsc'],
        'bep20/ada' => ['ada', 'bsc'],
        'bep20/btcb' => ['btcb', 'bsc'],
        'bep20/cake' => ['cake', 'bsc'],
        'bep20/dai' => ['dai', 'bsc'],
        'bep20/doge' => ['doge', 'bsc'],
        'bep20/eth' => ['eth', 'bsc'],
        'bep20/ltc' => ['ltc', 'bsc'],
        'bep20/shib' => ['shib', 'bsc'],
        'bep20/trx' => ['trx', 'bsc'],
        'bep20/usd1' => ['usd1', 'bsc'],
        'bep20/xrp' => ['xrp', 'bsc'],
        'polygon/pol' => ['pol', 'polygon'],
        'polygon/usdt' => ['usdt', 'polygon'],
        'polygon/usdc' => ['usdc', 'polygon'],
        'polygon/avax' => ['avax', 'polygon'],
        'polygon/usdc.e' => ['usdc.e', 'polygon'],
        'polygon/weth' => ['weth', 'polygon'],
        'base/eth' => ['eth', 'base'],
        'base/usdc' => ['usdc', 'base'],
        'base/cbbtc' => ['cbbtc', 'base'],
        'base/cbltc' => ['cbltc', 'base'],
        'base/dai' => ['dai', 'base'],
        'base/usdt' => ['usdt', 'base'],
        'arbitrum/eth' => ['eth', 'arbitrum'],
        'arbitrum/usdt0' => ['usdt0', 'arbitrum'],
        'arbitrum/usdc' => ['usdc', 'arbitrum'],
        'arbitrum/arb' => ['arb', 'arbitrum'],
        'arbitrum/dai' => ['dai', 'arbitrum'],
        'arbitrum/link' => ['link', 'arbitrum'],
        'arbitrum/pepe' => ['pepe', 'arbitrum'],
        'arbitrum/pyusd' => ['pyusd', 'arbitrum'],
        'arbitrum/usdc.e' => ['usdc.e', 'arbitrum'],
        'optimism/eth' => ['eth', 'optimism'],
        'optimism/usdc' => ['usdc', 'optimism'],
        'optimism/usdc.e' => ['usdc.e', 'optimism'],
        'optimism/usdt' => ['usdt', 'optimism'],
        'optimism/usdt0' => ['usdt0', 'optimism'],
        'optimism/dai' => ['dai', 'optimism'],
        'optimism/link' => ['link', 'optimism'],
        'optimism/op' => ['op', 'optimism'],
        'avax-c/avax' => ['avax', 'avalanche'],
        'avax-c/usdc' => ['usdc', 'avalanche'],
        'avax-c/usdc.e' => ['usdc.e', 'avalanche'],
        'avax-c/usdt' => ['usdt', 'avalanche'],
        'avax-c/wavax' => ['wavax', 'avalanche'],
        'avax-c/weth.e' => ['weth.e', 'avalanche'],
        'trx' => ['trx', 'tron'],
        'trc20/btc' => ['btc', 'tron'],
        'trc20/tusd' => ['tusd', 'tron'],
        'trc20/usdd' => ['usdd', 'tron'],
        'trc20/usdt' => ['usdt', 'tron'],
        'btc' => ['btc', 'bitcoin'],
        'ltc' => ['ltc', 'litecoin'],
        'bch' => ['bch', 'bitcoincash'],
        'doge' => ['doge', 'dogecoin'],
        'sol/sol' => ['sol', 'solana'],
        'sol/usdc' => ['usdc', 'solana'],
        'sol/usdt' => ['usdt', 'solana'],
        'sol/eurc' => ['eurc', 'solana'],
        'sol/wbtc' => ['wbtc', 'solana'],
        'sol/cbbtc' => ['cbbtc', 'solana'],
        'sol/weth' => ['weth', 'solana'],
        'sol/trump' => ['trump', 'solana'],
        'sol/hnt' => ['hnt', 'solana'],
        'sol/wusdt' => ['wusdt', 'solana'],
    ];

    /** @var array<string,string> family => wallet */
    public $wallets = [];
    /** @var array<int,array{asset:string,network:string}> The coins offered, empty for every coin of the wallets given. */
    public $assets = [];
    /** @var string */
    public $merchantName = '';
    /** @var string */
    public $logoUrl = '';
    /** @var string Percent, 0 to 1. */
    public $tolerance = '0';
    /** @var string Without trailing slash. */
    public $apiBase = self::DEFAULT_API;
    /** @var bool */
    public $testMode = false;
    /** @var string Pinned PEM, empty to fetch /pubkey/. */
    public $publicKey = '';
    /** @var string[] Human-readable problems, empty when usable. */
    public $errors = [];

    /**
     * @param callable|null $t Translates a message pattern before its values are filled in
     */
    public static function fromParams(array $params, ?callable $t = null): self
    {
        $t = $t ?: function ($text) {
            return $text;
        };
        $s = new self();
        $s->testMode = self::flag($params['test_mode'] ?? '');

        foreach (self::FAMILIES as $family) {
            $wallet = trim((string) ($params['address_' . $family] ?? ''));
            if ($wallet === '') {
                continue;
            }
            if (!self::walletLooksValid($family, $wallet)) {
                $s->errors[] = sprintf($t('The %s wallet "%s" does not look like a valid address.'), strtoupper($family), $wallet);
                continue;
            }
            $s->wallets[$family] = $wallet;
        }
        if (!$s->wallets && !$s->errors) {
            $s->errors[] = $t('Enter at least one receiving wallet.');
        }

        $coins = strtolower(preg_replace('/\s+/', '', (string) ($params['coins'] ?? '')));
        $assets = [];
        foreach ($coins === '' ? [] : array_unique(explode(',', $coins)) as $path) {
            if (!isset(self::COINS[$path])) {
                $assets = null;
                break;
            }
            $assets[] = ['asset' => self::COINS[$path][0], 'network' => self::COINS[$path][1]];
        }
        if ($assets === null) {
            $s->errors[] = $t('Coins must be a comma-separated list of tickers such as trc20/usdt,bep20/usdt.');
        } else {
            $s->assets = $assets;
        }

        $name = trim((string) ($params['merchant_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($params['shop_name'] ?? ''));
        }
        $s->merchantName = self::truncate($name, self::MAX_MERCHANT_NAME);

        $logo = trim((string) ($params['logo_url'] ?? ''));
        if ($logo !== '' && !self::isUrl($logo, false)) {
            $s->errors[] = $t('The logo URL must be an https URL.');
        } else {
            $s->logoUrl = $logo;
        }

        $tolerance = trim((string) ($params['tolerance'] ?? ''));
        $parsed = Decimal::parse($tolerance === '' ? '0' : rtrim($tolerance, '% '));
        if ($parsed === null || Decimal::cmp($parsed, '1') > 0) {
            $s->errors[] = $t('The tolerance must be a percentage between 0 and 1.');
        } else {
            $s->tolerance = $parsed;
        }

        $api = rtrim(trim((string) ($params['api_base'] ?? '')), '/');
        if ($api === '') {
            $api = self::DEFAULT_API;
        }
        if (!self::isUrl($api, $s->testMode)) {
            $s->errors[] = $s->testMode
                ? $t('The API base URL must be an http or https URL.')
                : $t('The API base URL must be an https URL (http is allowed only in test mode).');
        } else {
            $s->apiBase = $api;
        }

        $pem = self::pem((string) ($params['public_key'] ?? ''));
        if ($pem !== '' && !(function_exists('openssl_pkey_get_public') && openssl_pkey_get_public($pem))) {
            $s->errors[] = $t('The pinned public key is not a valid PEM public key.');
        } else {
            $s->publicKey = $pem;
        }

        return $s;
    }

    public static function currencySupported(string $code): bool
    {
        return in_array(strtoupper($code), self::FIAT, true);
    }

    /**
     * A PEM public key rebuilt from its base64 body: PrestaShop's configuration storage drops line breaks.
     */
    public static function pem(string $text): string
    {
        $body = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/', '', $text);
        if ($body === '' || $body === null) {
            return '';
        }

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public static function walletLooksValid(string $family, string $wallet): bool
    {
        // Split syntax: 0.7@addrA|0.3@addrB.
        foreach (explode('|', $wallet) as $output) {
            $parts = explode('@', $output);
            if (count($parts) > 2 || (count($parts) === 2 && Decimal::parse($parts[0]) === null)) {
                return false;
            }
            if (!self::addressLooksValid($family, (string) end($parts))) {
                return false;
            }
        }

        return true;
    }

    private static function addressLooksValid(string $family, string $address): bool
    {
        $base58 = '[1-9A-HJ-NP-Za-km-z]';
        switch ($family) {
            case 'evm':
                return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $address);
            case 'tron':
                return (bool) preg_match('/^T' . $base58 . '{33}$/', $address);
            case 'sol':
                return (bool) preg_match('/^' . $base58 . '{32,44}$/', $address);
            case 'bch':
                return (bool) preg_match('/^((bitcoincash|bchtest|bchreg):)?[0-9A-Za-z]{25,90}$/', $address);
            default:
                // btc, ltc, doge: base58 legacy/P2SH or bech32.
                return (bool) preg_match('/^(' . $base58 . '{25,40}|[a-z]{2,6}1[0-9a-zA-Z]{6,90})$/', $address);
        }
    }

    private static function isUrl(string $url, bool $allowHttp): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);

        return $scheme === 'https' || ($allowHttp && $scheme === 'http');
    }

    private static function flag($value): bool
    {
        return in_array(strtolower((string) $value), ['on', 'yes', '1', 'true'], true);
    }

    public static function truncate(string $text, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max, 'UTF-8');
        }

        return strlen($text) > $max ? substr($text, 0, $max) : $text;
    }
}
