<?php

namespace NoncePay\PrestaShop\Tests\Support;

use NoncePay\PrestaShop\Api;

/**
 * A transport answering NoncePay routes from canned responses, recording every URL called.
 */
final class FakeApi
{
    /** @var string[] */
    public $calls = [];
    /** @var array<int,string|null> The JSON body of each call, null for a GET */
    public $bodies = [];
    /** @var array<string,array{0:int,1:string}> path prefix => response */
    public $responses = [];
    /** @var int */
    private $created = 0;

    public function api(): Api
    {
        return new Api('https://api.test', function (string $url, ?string $json = null) {
            $this->calls[] = $url;
            $this->bodies[] = $json;
            $path = (string) parse_url($url, PHP_URL_PATH);
            foreach ($this->responses as $prefix => $response) {
                if (strpos($path, $prefix) === 0) {
                    return $response;
                }
            }
            if ($path === '/v2/checkouts' && $json !== null) {
                $this->created++;
                $id = sprintf('chk_%022d', $this->created);
                return [201, json_encode([
                    'object' => 'checkout',
                    'id' => $id,
                    'url' => 'https://checkout.noncepay.app/?id=00000000-0000-4000-8000-' . sprintf('%012d', $this->created),
                    'success_token' => 'token-' . $this->created,
                    'status' => 'open',
                ])];
            }
            if (strpos($path, '/v2/checkouts/') === 0) {
                return [200, json_encode(['object' => 'checkout', 'id' => substr($path, 14), 'status' => 'open'])];
            }
            if (strpos($path, '/link/') === 0) {
                return [200, json_encode(['status' => 'success', 'link_status' => 'open'])];
            }
            return [404, json_encode(['status' => 'error', 'error' => 'not found'])];
        });
    }

    public function query(int $index): array
    {
        parse_str((string) parse_url($this->calls[$index], PHP_URL_QUERY), $query);
        return $query;
    }

    public function body(int $index): array
    {
        return json_decode((string) $this->bodies[$index], true);
    }

    public function count(string $path): int
    {
        return count(array_filter($this->calls, function ($url) use ($path) {
            return parse_url($url, PHP_URL_PATH) === $path;
        }));
    }
}
