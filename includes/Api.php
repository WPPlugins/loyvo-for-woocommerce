<?php

namespace LoyvoWoo;

use LoyvoWooVendor\Loyvo\Exception\LoyvoException;
use LoyvoWooVendor\Loyvo\Loyvo;

defined('ABSPATH') || exit;

/** The Loyvo client for this shop, and cached facts about its key. */
final class Api
{
    public const OPTION_KEY = 'loyvo_wc_api_key';
    private const CACHE = 'loyvo_wc_account';
    private const CACHE_TTL = 10 * MINUTE_IN_SECONDS;

    /** @var Loyvo|null */
    private static $client;

    public static function key(): string
    {
        return trim((string) get_option(self::OPTION_KEY, ''));
    }

    public static function hasKey(): bool
    {
        return (bool) preg_match('/^lvo_(live|test)_[A-Za-z0-9]{40}$/', self::key());
    }

    public static function isTestKey(): bool
    {
        return strpos(self::key(), 'lvo_test_') === 0;
    }

    public static function client(): Loyvo
    {
        if (self::$client === null) {
            self::$client = new Loyvo([
                'apiKey' => self::key(),
                'transport' => new WpTransport(),
                'timeout' => 15,
                // No retries (and no sleeping) inside a PHP request: admin checks fail fast,
                // and order SMS are retried later by Action Scheduler (OrderSms::MAX_ATTEMPTS).
                'maxRetries' => 0,
            ]);
        }
        return self::$client;
    }

    /** Forget the client and cached account (after the key changes). */
    public static function reset(): void
    {
        self::$client = null;
        delete_transient(self::CACHE);
    }

    /**
     * Who the key belongs to, its approved sender IDs and credits, cached for
     * ten minutes. On failure: ['error' => message, 'code' => ...].
     *
     * @return array<string, mixed>
     */
    public static function account(bool $fresh = false): array
    {
        if (!self::hasKey()) {
            return ['error' => __('Add your Loyvo API key to connect.', 'loyvo-for-woocommerce'), 'code' => 'missing_api_key'];
        }
        $cached = $fresh ? false : get_transient(self::CACHE);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $me = self::client()->whoami();
            $info = [
                'org' => (string) ($me['org']['name'] ?? ''),
                'env' => (string) ($me['env'] ?? ''),
                'scopes' => array_values((array) ($me['scopes'] ?? [])),
                'products' => array_values((array) ($me['products'] ?? [])),
                'sender_ids' => [],
                'credits' => null,
            ];
            if (in_array('sms:read', $info['scopes'], true)) {
                foreach (self::client()->senderIds->list() as $s) {
                    if (($s['status'] ?? '') === 'approved' && !empty($s['mask'])) {
                        $info['sender_ids'][] = (string) $s['mask'];
                    }
                }
                $balance = self::client()->balance();
                $info['credits'] = isset($balance['credits']) ? (int) $balance['credits'] : null;
            }
            set_transient(self::CACHE, $info, self::CACHE_TTL);
            return $info;
        } catch (LoyvoException $e) {
            // Not cached: the next page load tries again.
            return ['error' => $e->getMessage(), 'code' => $e->errorCode];
        }
    }

    /** @param array<string, mixed> $account */
    public static function can(array $account, string $scope): bool
    {
        return empty($account['error']) && in_array($scope, (array) ($account['scopes'] ?? []), true);
    }
}
