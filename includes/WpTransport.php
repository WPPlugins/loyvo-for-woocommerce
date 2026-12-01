<?php

namespace LoyvoWoo;

use LoyvoWooVendor\Loyvo\Http\Response;
use LoyvoWooVendor\Loyvo\Http\Transport;
use LoyvoWooVendor\Loyvo\Http\TransportException;

defined('ABSPATH') || exit;

/** Sends the SDK's requests through WordPress (wp_remote_request), so hosts' proxy and SSL settings apply. */
final class WpTransport implements Transport
{
    public function send(string $method, string $url, array $headers, ?string $body, float $timeoutSeconds): Response
    {
        $args = [
            'method' => $method,
            'headers' => $headers,
            'timeout' => $timeoutSeconds,
            'redirection' => 0,
            'user-agent' => $headers['User-Agent'] ?? 'loyvo-for-woocommerce',
        ];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $res = wp_remote_request($url, $args);
        if (is_wp_error($res)) {
            $msg = $res->get_error_message();
            $timedOut = stripos($msg, 'timed out') !== false || stripos($msg, 'cURL error 28') !== false;
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the second argument is a boolean.
            throw new TransportException(esc_html($msg), $timedOut);
        }
        $headersOut = [];
        foreach (wp_remote_retrieve_headers($res) as $k => $v) {
            $headersOut[strtolower((string) $k)] = is_array($v) ? (string) end($v) : (string) $v;
        }
        return new Response((int) wp_remote_retrieve_response_code($res), $headersOut, (string) wp_remote_retrieve_body($res));
    }
}
