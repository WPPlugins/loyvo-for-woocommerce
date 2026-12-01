<?php
/**
 * Plugin Name:       Loyvo for WooCommerce
 * Description:       Order SMS for Sri Lankan customers through Loyvo: a text when an order is processing, completed and more, plus new-order alerts to you.
 * Version:           0.1.4
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Loyvo
 * Author URI:        https://loyvo.lk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       loyvo-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 */

defined('ABSPATH') || exit;

define('LOYVO_WC_VERSION', '0.1.4');
define('LOYVO_WC_FILE', __FILE__);

// Plugin classes (LoyvoWoo\) and the bundled Loyvo PHP SDK (LoyvoWooVendor\Loyvo\, see bin/bundle-sdk.sh).
spl_autoload_register(static function (string $class): void {
    $roots = [
        'LoyvoWoo\\' => __DIR__ . '/includes/',
        'LoyvoWooVendor\\Loyvo\\' => __DIR__ . '/lib/loyvo-sdk/',
    ];
    foreach ($roots as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

// Works with WooCommerce's order tables (HPOS) and the block checkout.
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', [\LoyvoWoo\Plugin::class, 'boot'], 20);
