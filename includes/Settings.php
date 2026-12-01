<?php

namespace LoyvoWoo;

defined('ABSPATH') || exit;

/** Reading the plugin's settings (stored as WooCommerce options). */
final class Settings
{
    /**
     * Order statuses shop owners can send on: slug without "wc-" => label.
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        $out = [];
        foreach (wc_get_order_statuses() as $key => $label) {
            $slug = strpos($key, 'wc-') === 0 ? substr($key, 3) : $key;
            if ($slug === 'checkout-draft') {
                continue;
            }
            $out[$slug] = $label;
        }
        return $out;
    }

    public static function statusEnabled(string $slug): bool
    {
        $default = in_array($slug, Messages::ENABLED_BY_DEFAULT, true) ? 'yes' : 'no';
        return get_option(self::statusOption($slug, 'enabled'), $default) === 'yes';
    }

    public static function statusMessage(string $slug): string
    {
        $text = trim((string) get_option(self::statusOption($slug, 'message'), ''));
        return $text !== '' ? $text : Messages::defaultFor($slug);
    }

    public static function statusOption(string $slug, string $what): string
    {
        return 'loyvo_wc_status_' . sanitize_key($slug) . '_' . $what;
    }
}
