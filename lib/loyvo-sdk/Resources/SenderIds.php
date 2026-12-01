<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo\Resources;

use LoyvoWooVendor\Loyvo\Http\Client;

final class SenderIds
{
    /** @var Client */
    private $http;

    public function __construct(Client $http)
    {
        $this->http = $http;
    }

    /** Your sender IDs; only "approved" ones can send. @return array<int, array<string, mixed>> */
    public function list(): array
    {
        $r = $this->http->request('GET', '/v1/sender-ids');
        return $r['data'] ?? [];
    }
}
