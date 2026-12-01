<?php

namespace LoyvoWoo;

use LoyvoWooVendor\Loyvo\Exception\LoyvoException;
use LoyvoWooVendor\Loyvo\Phone;

defined('ABSPATH') || exit;

final class Plugin
{
    public static function boot(): void
    {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', static function (): void {
                if (current_user_can('activate_plugins')) {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Loyvo for WooCommerce needs WooCommerce to be installed and active.', 'loyvo-for-woocommerce') . '</p></div>';
                }
            });
            return;
        }

        OrderSms::register();

        add_filter('woocommerce_get_settings_pages', static function (array $pages): array {
            $pages[] = new SettingsPage();
            return $pages;
        });
        add_filter('plugin_action_links_' . plugin_basename(LOYVO_WC_FILE), static function (array $links): array {
            array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=loyvo')) . '">' . esc_html__('Settings', 'loyvo-for-woocommerce') . '</a>');
            return $links;
        });
        add_action('admin_enqueue_scripts', [self::class, 'adminAssets']);
        add_action('wp_ajax_loyvo_wc_test_sms', [self::class, 'ajaxTestSms']);
    }

    public static function adminAssets(string $hook): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only choosing which page gets the script
        if ($hook !== 'woocommerce_page_wc-settings' || (isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '') !== 'loyvo') {
            return;
        }
        wp_enqueue_script('loyvo-wc-admin', plugins_url('assets/admin.js', LOYVO_WC_FILE), [], LOYVO_WC_VERSION, true);
        wp_localize_script('loyvo-wc-admin', 'loyvoWc', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'i18n' => [
                'sending' => __('Sending…', 'loyvo-for-woocommerce'),
                /* translators: 1: characters, 2: SMS parts, 3: GSM-7 or Unicode */
                'counter' => __('%1$s characters · %2$s SMS · %3$s', 'loyvo-for-woocommerce'),
                'unicode' => __('Unicode (Sinhala, Tamil or emoji: 70 per SMS)', 'loyvo-for-woocommerce'),
                'gsm' => __('standard (160 per SMS)', 'loyvo-for-woocommerce'),
            ],
        ]);
    }

    /** Settings → "Send test SMS": the Processing message with sample order details. */
    public static function ajaxTestSms(): void
    {
        check_ajax_referer('loyvo_wc_test_sms', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'loyvo-for-woocommerce')], 403);
        }
        $raw = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $to = Phone::normalize($raw);
        if ($to === null) {
            wp_send_json_error(['message' => __('Enter a Sri Lankan mobile number, e.g. 0771234567.', 'loyvo-for-woocommerce')]);
        }
        $from = (string) get_option('loyvo_wc_sender_id', '');
        if (!Api::hasKey() || $from === '') {
            wp_send_json_error(['message' => __('Save your API key and sender ID first.', 'loyvo-for-woocommerce')]);
        }
        $text = Messages::render(Settings::statusMessage('processing'), [
            'first_name' => wp_get_current_user()->first_name ?: 'Kamal',
            'last_name' => wp_get_current_user()->last_name ?: 'Perera',
            'order_id' => '1055',
            'total' => OrderSms::money(2500.0, get_woocommerce_currency()),
            'status' => wc_get_order_status_name('processing'),
            'shop_name' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'),
            'items' => 2,
            'order_date' => date_i18n(get_option('date_format')),
        ]);
        try {
            $sent = Api::client()->sms->send(['from' => $from, 'to' => $to, 'message' => $text, 'reference' => 'wc-test']);
            wp_send_json_success([
                'message' => !empty($sent['test'])
                    ? __('Accepted with a test key: not delivered, no credits used.', 'loyvo-for-woocommerce')
                    /* translators: %d: number of SMS parts */
                    : sprintf(__('Sent (%d SMS part(s)).', 'loyvo-for-woocommerce'), (int) ($sent['total_segments'] ?? 1)),
            ]);
        } catch (LoyvoException $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
}
