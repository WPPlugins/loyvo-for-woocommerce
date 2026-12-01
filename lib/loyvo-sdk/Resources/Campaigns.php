<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo\Resources;

use LoyvoWooVendor\Loyvo\Http\Client;

final class Campaigns
{
    /** @var Client */
    private $http;

    public function __construct(Client $http)
    {
        $this->http = $http;
    }

    /**
     * A campaign with a page of its messages.
     * @return array{campaign: array<string, mixed>, messages: array<int, array<string, mixed>>, pagination: array<string, mixed>}
     */
    public function get(string $id, int $page = 1, int $pageSize = 0): array
    {
        return $this->http->request('GET', '/v1/campaigns/' . rawurlencode($id), [
            'query' => ['page' => $page > 1 ? $page : null, 'page_size' => $pageSize > 0 ? $pageSize : null],
        ]);
    }

    /** Cancel a scheduled campaign; its credits are returned. @return array<string, mixed> */
    public function cancel(string $id): array
    {
        return $this->http->request('POST', '/v1/campaigns/' . rawurlencode($id) . '/cancel', ['retrySafe' => true]);
    }
}
