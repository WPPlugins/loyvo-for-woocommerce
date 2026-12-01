<?php

namespace LoyvoWoo;

use LoyvoWooVendor\Loyvo\Exception\LoyvoException;
use LoyvoWooVendor\Loyvo\Exception\RateLimitError;
use LoyvoWooVendor\Loyvo\Exception\ServerError;
use LoyvoWooVendor\Loyvo\Exception\ConnectionError;
use LoyvoWooVendor\Loyvo\Phone;

defined('ABSPATH') || exit;

/**
 * Order SMS: to the customer when an order changes status, and to the shop
 * for new orders. Sending happens in the background (Action Scheduler), so
 * checkout and the order screen never wait for Loyvo.
 */
final class OrderSms
{
    public const ACTION = 'loyvo_wc_send_order_sms';
    private const GROUP = 'loyvo-for-woocommerce';
    private const META_ADMIN_SENT = '_loyvo_admin_alert_sent';

    public static function register(): void
    {
        add_action('woocommerce_order_status_changed', [self::class, 'onStatusChanged'], 20, 4);
        add_action(self::ACTION, [self::class, 'send'], 10, 3);
    }

    /** @param \WC_Order|null $order */
    public static function onStatusChanged($orderId, string $from, string $to, $order = null): void
    {
        if (!Api::hasKey() || get_option('loyvo_wc_sender_id', '') === '') {
            return;
        }
        if (Settings::statusEnabled($to)) {
            self::queue((int) $orderId, 'status:' . $to);
        }
        // The shop's alert, once per order, when it first becomes a real order.
        if (in_array($to, ['processing', 'on-hold', 'completed'], true) && get_option('loyvo_wc_admin_enabled', 'no') === 'yes') {
            $order = $order instanceof \WC_Order ? $order : wc_get_order($orderId);
            if ($order && !$order->get_meta(self::META_ADMIN_SENT)) {
                $order->update_meta_data(self::META_ADMIN_SENT, gmdate('c'));
                $order->save_meta_data();
                self::queue((int) $orderId, 'admin');
            }
        }
    }

    private static function queue(int $orderId, string $kind): void
    {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::ACTION, [$orderId, $kind], self::GROUP);
        } else {
            self::send($orderId, $kind);
        }
    }

    private const MAX_ATTEMPTS = 3;

    /** Action Scheduler job: send one order SMS. */
    public static function send($orderId, $kind, $attempt = 0): void
    {
        $order = wc_get_order((int) $orderId);
        if (!$order) {
            return;
        }
        $kind = (string) $kind;
        $values = self::values($order);

        if ($kind === 'admin') {
            $template = (string) get_option('loyvo_wc_admin_message', Messages::ADMIN_DEFAULT);
            $numbers = [];
            foreach (preg_split('/[\s,;]+/', (string) get_option('loyvo_wc_admin_phones', '')) ?: [] as $raw) {
                $n = $raw === '' ? null : Phone::normalize($raw);
                if ($n) {
                    $numbers[] = $n;
                }
            }
            if (!$numbers) {
                return;
            }
            self::deliver($order, array_values(array_unique($numbers)), Messages::render($template, $values), 'admin', __('Shop alert', 'loyvo-for-woocommerce'), (int) $attempt);
            return;
        }

        $status = substr($kind, strlen('status:'));
        $to = Phone::normalize((string) $order->get_billing_phone());
        if ($to === null) {
            $order->add_order_note(sprintf(
                /* translators: %s: phone number as entered */
                __('Loyvo: SMS not sent. "%s" is not a Sri Lankan mobile number.', 'loyvo-for-woocommerce'),
                $order->get_billing_phone() ?: __('(no phone)', 'loyvo-for-woocommerce')
            ));
            return;
        }
        $template = Settings::statusMessage($status);
        self::deliver($order, [$to], Messages::render($template, $values), $kind, wc_get_order_status_name($status), (int) $attempt);
    }

    /** @param string[] $to */
    private static function deliver(\WC_Order $order, array $to, string $text, string $kind, string $label, int $attempt): void
    {
        if ($text === '') {
            return;
        }
        try {
            $sent = Api::client()->sms->send([
                'from' => (string) get_option('loyvo_wc_sender_id', ''),
                'to' => count($to) === 1 ? $to[0] : $to,
                'message' => $text,
                'reference' => 'wc-order-' . $order->get_order_number(),
                // The same order + message kind is sent once, even if WooCommerce fires the hook twice.
                'idempotencyKey' => 'wc-' . substr(md5(home_url()), 0, 10) . '-' . $order->get_id() . '-' . $kind,
            ]);
            $parts = (int) ($sent['total_segments'] ?? $sent['segments'] ?? 1);
            $order->add_order_note(sprintf(
                /* translators: 1: "Processing" or "Shop alert", 2: phone number(s), 3: e.g. "1 SMS" or "2 SMS parts", 4: " (test key, not delivered)" or "" */
                __('Loyvo: %1$s SMS sent to %2$s · %3$s%4$s.', 'loyvo-for-woocommerce'),
                $label,
                implode(', ', $to),
                /* translators: %d: number of SMS parts */
                sprintf(_n('%d SMS', '%d SMS parts', $parts, 'loyvo-for-woocommerce'), $parts),
                !empty($sent['test']) ? __(' (test key, not delivered)', 'loyvo-for-woocommerce') : ''
            ));
        } catch (LoyvoException $e) {
            wc_get_logger()->warning(sprintf('Order %d %s attempt %d: %s (%s, request %s)', $order->get_id(), $kind, $attempt + 1, $e->getMessage(), $e->errorCode, $e->requestId ?: '-'), ['source' => 'loyvo']);
            // Loyvo was busy or unreachable: try again later. The idempotency key stops a double send.
            $retryable = $e instanceof RateLimitError || $e instanceof ServerError || $e instanceof ConnectionError;
            if ($retryable && $attempt + 1 < self::MAX_ATTEMPTS && function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + 300 * ($attempt + 1), self::ACTION, [$order->get_id(), $kind, $attempt + 1], self::GROUP);
                $order->add_order_note(sprintf(
                    /* translators: 1: "Processing" or "Shop alert", 2: error message, 3: minutes */
                    __('Loyvo: %1$s SMS not sent yet (%2$s). Trying again in %3$d minutes.', 'loyvo-for-woocommerce'),
                    $label,
                    $e->getMessage(),
                    5 * ($attempt + 1)
                ));
                return;
            }
            $order->add_order_note(sprintf(
                /* translators: 1: "Processing" or "Shop alert", 2: error message */
                __('Loyvo: %1$s SMS failed: %2$s', 'loyvo-for-woocommerce'),
                $label,
                $e->getMessage()
            ));
        }
    }

    /**
     * "Rs 2,500.00": plain characters only. WooCommerce's own symbol for LKR
     * is Sinhala, and any non-GSM character makes the whole SMS Unicode
     * (70 characters per SMS instead of 160).
     */
    public static function money(float $amount, string $currency): string
    {
        $symbol = html_entity_decode((string) get_woocommerce_currency_symbol($currency), ENT_QUOTES, 'UTF-8');
        if ($currency === 'LKR') {
            $symbol = 'Rs';
        } elseif ($symbol === '' || Messages::parts($symbol)['encoding'] !== 'GSM-7') {
            $symbol = $currency;
        }
        return $symbol . ' ' . number_format($amount, wc_get_price_decimals(), '.', ',');
    }

    /** @return array<string, string|int> */
    public static function values(\WC_Order $order): array
    {
        $created = $order->get_date_created();
        return [
            'first_name' => $order->get_billing_first_name(),
            'last_name' => $order->get_billing_last_name(),
            'order_id' => $order->get_order_number(),
            'total' => self::money((float) $order->get_total(), (string) $order->get_currency()),
            'status' => wc_get_order_status_name($order->get_status()),
            'shop_name' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'),
            'items' => $order->get_item_count(),
            'order_date' => $created ? $created->date_i18n(get_option('date_format')) : '',
        ];
    }
}
