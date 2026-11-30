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
 * Client for the NoncePay HTTP API. Calls only the configured base URL.
 */
final class Api
{
    public const VERSION = '0.2.0';

    /** @var string */
    private $base;
    /** @var callable(string, string|null): array{0:int,1:string} GET, or POST of a JSON body */
    private $transport;
    /** @var callable|null fn(string, string,) for the PrestaShop log */
    private $logger;

    public function __construct(string $base, ?callable $transport = null, ?callable $logger = null)
    {
        $this->base = rtrim($base, '/');
        $this->transport = $transport ?: [self::class, 'curl'];
        $this->logger = $logger;
    }

    /**
     * @return array{id:string,url:string,success_token:string}
     *
     * @throws ApiException
     */
    public function createCheckout(array $body): array
    {
        $checkout = $this->v2('/v2/checkouts', $body);
        foreach (['id', 'url', 'success_token'] as $field) {
            if (!isset($checkout[$field]) || !is_string($checkout[$field]) || $checkout[$field] === '') {
                throw new ApiException('NoncePay answered /v2/checkouts without ' . $field);
            }
        }
        if (!self::isCheckoutId($checkout['id']) || strpos($checkout['url'], 'https://') !== 0) {
            throw new ApiException('NoncePay answered /v2/checkouts with an unexpected checkout');
        }

        return $checkout;
    }

    /** @throws ApiException */
    public function checkoutStatus(string $checkoutId): string
    {
        $checkout = $this->v2('/v2/checkouts/' . rawurlencode($checkoutId));

        return isset($checkout['status']) && is_string($checkout['status']) ? $checkout['status'] : '';
    }

    public static function isCheckoutId(string $id): bool
    {
        return (bool) preg_match('/^chk_[A-Za-z0-9]{1,60}$/', $id);
    }

    /** @throws ApiException */
    public function linkStatus(string $linkId): string
    {
        $body = $this->get('/link/' . rawurlencode($linkId) . '/');

        return isset($body['link_status']) && is_string($body['link_status']) ? $body['link_status'] : '';
    }

    /** @throws ApiException */
    public function publicKey(): string
    {
        $body = $this->get('/pubkey/');
        if (empty($body['pubkey']) || !is_string($body['pubkey'])) {
            throw new ApiException('NoncePay answered /pubkey/ without a key');
        }

        return $body['pubkey'];
    }

    /**
     * A v2 call: GET, or POST of $body as JSON. Any 2xx is a success; errors are {"error":{"code","message","param"}}.
     *
     * @throws ApiException
     */
    private function v2(string $path, ?array $body = null): array
    {
        $url = $this->base . $path;
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        list($code, $raw) = call_user_func($this->transport, $url, $json);
        $answer = json_decode((string) $raw, true);
        if ($this->logger) {
            call_user_func($this->logger, $path, $url, is_array($answer) ? $answer : (string) $raw);
        }
        if ($code === 0) {
            throw new ApiException('NoncePay API unreachable: ' . $raw);
        }
        if (!is_array($answer)) {
            throw new ApiException(sprintf('NoncePay API %s answered HTTP %d with a non-JSON body', $path, $code));
        }
        if ($code < 200 || $code > 299) {
            $error = isset($answer['error']) && is_array($answer['error']) ? $answer['error'] : [];
            $message = isset($error['message']) && is_string($error['message']) ? $error['message'] : 'HTTP ' . $code;
            foreach (['code', 'param'] as $field) {
                if (isset($error[$field]) && is_string($error[$field])) {
                    $message .= ' (' . $field . ': ' . $error[$field] . ')';
                }
            }
            throw new ApiException(sprintf('NoncePay API %s error (HTTP %d): %s', $path, $code, $message));
        }

        return $answer;
    }

    /** @throws ApiException */
    private function get(string $path, array $query = []): array
    {
        $url = $this->base . $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        list($code, $raw) = call_user_func($this->transport, $url);
        $body = json_decode((string) $raw, true);
        if ($this->logger) {
            call_user_func($this->logger, $path, $url, is_array($body) ? $body : (string) $raw);
        }
        if ($code === 0) {
            throw new ApiException('NoncePay API unreachable: ' . $raw);
        }
        if (!is_array($body)) {
            throw new ApiException(sprintf('NoncePay API %s answered HTTP %d with a non-JSON body', $path, $code));
        }
        if ($code !== 200 || (isset($body['status']) && $body['status'] === 'error')) {
            $message = isset($body['error']) && is_string($body['error']) ? $body['error'] : 'HTTP ' . $code;
            throw new ApiException(sprintf('NoncePay API %s error (HTTP %d): %s', $path, $code, $message));
        }

        return $body;
    }

    /**
     * @param string|null $json A JSON body to POST, null for a GET
     *
     * @return array{0:int,1:string} HTTP status (0 when unreachable) and body (or the error)
     */
    public static function curl(string $url, ?string $json = null): array
    {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json]);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_USERAGENT => 'NoncePay-for-PrestaShop/' . self::VERSION,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return [0, $error];
        }

        return [$code, (string) $body];
    }
}
