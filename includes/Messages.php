<?php

namespace LoyvoWoo;

defined('ABSPATH') || exit;

/**
 * SMS texts: the defaults, {placeholder} filling and SMS part counting.
 * Plain PHP (no WordPress calls), so it is unit-tested on its own.
 */
final class Messages
{
    /** Order statuses (without "wc-") that send by default. */
    public const ENABLED_BY_DEFAULT = ['processing', 'completed'];

    /** Placeholders shop owners can use, with what they mean. */
    public const PLACEHOLDERS = [
        '{first_name}' => 'Billing first name',
        '{last_name}' => 'Billing last name',
        '{order_id}' => 'Order number',
        '{total}' => 'Order total, e.g. Rs 2,500.00',
        '{status}' => 'New order status',
        '{shop_name}' => 'Your site name',
        '{items}' => 'Number of items',
        '{order_date}' => 'Order date',
    ];

    /** The default message for an order status ("processing", ...), or a generic one. */
    public static function defaultFor(string $status): string
    {
        $defaults = [
            'pending' => 'Hi {first_name}, we received your order #{order_id} at {shop_name}. It will be confirmed once payment is complete.',
            'processing' => 'Hi {first_name}, thanks for your order #{order_id} at {shop_name}. We are preparing it now. Total: {total}.',
            'on-hold' => 'Hi {first_name}, your order #{order_id} at {shop_name} is on hold. We will update you soon.',
            'completed' => 'Hi {first_name}, your order #{order_id} from {shop_name} is complete. Thank you for shopping with us!',
            'cancelled' => 'Hi {first_name}, your order #{order_id} at {shop_name} was cancelled. Contact us if you have any questions.',
            'refunded' => 'Hi {first_name}, your order #{order_id} at {shop_name} has been refunded.',
            'failed' => 'Hi {first_name}, the payment for order #{order_id} at {shop_name} did not go through. Please try again.',
        ];
        return $defaults[$status] ?? 'Hi {first_name}, your order #{order_id} at {shop_name} is now {status}.';
    }

    public const ADMIN_DEFAULT = 'New order #{order_id} on {shop_name}: {total} from {first_name} {last_name}.';

    /**
     * Fills {placeholders}. Unknown ones are left as they are, so a typo is
     * visible in the test SMS rather than silently dropped.
     *
     * @param array<string, string|int|float> $values keyed by placeholder name without braces
     */
    public static function render(string $template, array $values): string
    {
        $map = [];
        foreach ($values as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        $out = strtr($template, $map);
        // Tidy what empty values leave behind: "Hi , ..." and double spaces.
        $out = (string) preg_replace('/ +([,.!?])/', '$1', $out);
        $out = (string) preg_replace('/[ \t]{2,}/', ' ', $out);
        return trim($out);
    }

    /**
     * How Loyvo will count this text: encoding, characters and SMS parts.
     * GSM-7: 160 per SMS, 153 per part; extension characters count twice.
     * Anything outside GSM-7 (Sinhala, Tamil, emoji) makes it UCS-2: 70 / 67.
     *
     * @return array{encoding: string, chars: int, parts: int}
     */
    public static function parts(string $text): array
    {
        // No mbstring needed (not every host has it): split UTF-8 with PCRE.
        static $basic = null, $extended = null;
        if ($basic === null) {
            $split = static function (string $s): array {
                return array_flip(preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: []);
            };
            $basic = $split("@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ\x1bÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà");
            $extended = $split("^{}\\[~]|€\f");
        }
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $gsm = 0;
        foreach ($chars as $c) {
            if (isset($extended[$c])) {
                $gsm += 2;
            } elseif (isset($basic[$c])) {
                $gsm += 1;
            } else {
                $n = 0;
                foreach ($chars as $ch) {
                    // UTF-16 code units: 4-byte UTF-8 characters (most emoji) take two.
                    $n += strlen($ch) === 4 ? 2 : 1;
                }
                return ['encoding' => 'UCS-2', 'chars' => $n, 'parts' => $n === 0 ? 0 : ($n <= 70 ? 1 : (int) ceil($n / 67))];
            }
        }
        return ['encoding' => 'GSM-7', 'chars' => $gsm, 'parts' => $gsm === 0 ? 0 : ($gsm <= 160 ? 1 : (int) ceil($gsm / 153))];
    }
}
