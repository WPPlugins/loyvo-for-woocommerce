<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo\Exception;

/** 429: too many requests. Wait $retryAfter seconds. */
class RateLimitError extends LoyvoException
{
    /** @var int|null */
    public $retryAfter;
}
