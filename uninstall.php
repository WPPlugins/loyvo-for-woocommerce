<?php
// Deleting the plugin removes its settings (API key, messages). Order notes stay.
defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$loyvo_wc_options = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('loyvo_wc_') . '%'));
foreach ($loyvo_wc_options as $loyvo_wc_option) {
    delete_option($loyvo_wc_option);
}
delete_transient('loyvo_wc_account');
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('loyvo_wc_send_order_sms');
}
