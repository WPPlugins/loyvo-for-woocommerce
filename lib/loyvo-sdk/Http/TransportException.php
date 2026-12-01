<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo\Http;

/** No response was received (network error or timeout). */
class TransportException extends \RuntimeException
{
    /** @var bool */
    public $timedOut;

    public function __construct(string $message, bool $timedOut = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->timedOut = $timedOut;
    }
}
