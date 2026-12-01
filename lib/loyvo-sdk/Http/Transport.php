<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo\Http;

/**
 * Sends one HTTP request. The default is CurlTransport; WordPress plugins
 * can pass one built on wp_remote_request().
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @throws TransportException when no response was received
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeoutSeconds): Response;
}
