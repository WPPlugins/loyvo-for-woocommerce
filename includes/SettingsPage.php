<?php

namespace LoyvoWoo;

defined('ABSPATH') || exit;

/** WooCommerce → Settings → Loyvo. */
final class SettingsPage extends \WC_Settings_Page
{
    public function __construct()
    {
        $this->id = 'loyvo';
        $this->label = __('Loyvo', 'loyvo-for-woocommerce');
        parent::__construct();

        add_action('woocommerce_admin_field_loyvo_api_key', [$this, 'fieldApiKey']);
        add_action('woocommerce_admin_field_loyvo_test_sms', [$this, 'fieldTestSms']);
        add_filter('woocommerce_admin_settings_sanitize_option_' . Api::OPTION_KEY, [$this, 'sanitizeKey'], 10, 3);
        add_action('woocommerce_update_options_' . $this->id, [Api::class, 'reset'], 20);
    }

    /** @return array<int, array<string, mixed>> */
    public function get_settings_for_default_section()
    {
        $account = Api::account();
        $senderIds = (array) ($account['sender_ids'] ?? []);
        $current = (string) get_option('loyvo_wc_sender_id', '');
        if ($current !== '' && !in_array($current, $senderIds, true)) {
            $senderIds[] = $current; // keep a saved one visible even if it is not approved any more
        }
        $placeholders = implode(' ', array_keys(Messages::PLACEHOLDERS));

        $s = [
            ['type' => 'title', 'id' => 'loyvo_connection', 'title' => __('Connection', 'loyvo-for-woocommerce'),
                'desc' => __('Create an API key in app.loyvo.lk → Settings → API keys with the "Send SMS" and "Read messages" permissions. Test keys (lvo_test_) send nothing and use no credits.', 'loyvo-for-woocommerce')],
            ['type' => 'loyvo_api_key', 'id' => Api::OPTION_KEY, 'title' => __('API key', 'loyvo-for-woocommerce')],
            ['type' => 'sectionend', 'id' => 'loyvo_connection'],

            ['type' => 'title', 'id' => 'loyvo_sms', 'title' => __('Order SMS', 'loyvo-for-woocommerce'),
                /* translators: %s: list of placeholders */
                'desc' => sprintf(__('Messages go to the billing phone (Sri Lankan mobiles). You can use: %s', 'loyvo-for-woocommerce'), '<code>' . esc_html($placeholders) . '</code>')],
        ];
        if ($senderIds) {
            $s[] = ['type' => 'select', 'id' => 'loyvo_wc_sender_id', 'title' => __('Sender ID', 'loyvo-for-woocommerce'),
                'options' => ['' => __('Choose…', 'loyvo-for-woocommerce')] + array_combine($senderIds, $senderIds),
                'desc' => __('Your approved sender IDs in Loyvo.', 'loyvo-for-woocommerce'), 'desc_tip' => true];
        } else {
            $s[] = ['type' => 'text', 'id' => 'loyvo_wc_sender_id', 'title' => __('Sender ID', 'loyvo-for-woocommerce'),
                'desc' => __('Connect first to choose from your approved sender IDs, or type one.', 'loyvo-for-woocommerce')];
        }
        foreach (Settings::statuses() as $slug => $label) {
            $s[] = ['type' => 'checkbox', 'id' => Settings::statusOption($slug, 'enabled'),
                'title' => $label,
                /* translators: %s: order status, e.g. "Processing" */
                'desc' => sprintf(__('Send an SMS when an order becomes "%s"', 'loyvo-for-woocommerce'), $label),
                'default' => in_array($slug, Messages::ENABLED_BY_DEFAULT, true) ? 'yes' : 'no'];
            $s[] = ['type' => 'textarea', 'id' => Settings::statusOption($slug, 'message'), 'title' => '',
                'default' => Messages::defaultFor($slug), 'css' => 'width:100%;max-width:600px;height:70px;',
                'custom_attributes' => ['data-loyvo-sms' => '1']];
        }
        $s[] = ['type' => 'sectionend', 'id' => 'loyvo_sms'];

        $s[] = ['type' => 'title', 'id' => 'loyvo_admin', 'title' => __('New order alert to you', 'loyvo-for-woocommerce')];
        $s[] = ['type' => 'checkbox', 'id' => 'loyvo_wc_admin_enabled', 'title' => __('Alert', 'loyvo-for-woocommerce'),
            'desc' => __('Text these numbers when a new order comes in', 'loyvo-for-woocommerce'), 'default' => 'no'];
        $s[] = ['type' => 'text', 'id' => 'loyvo_wc_admin_phones', 'title' => __('Phone numbers', 'loyvo-for-woocommerce'),
            'desc' => __('Comma-separated, e.g. 0771234567, 0712345678', 'loyvo-for-woocommerce'), 'css' => 'max-width:600px;'];
        $s[] = ['type' => 'textarea', 'id' => 'loyvo_wc_admin_message', 'title' => __('Message', 'loyvo-for-woocommerce'),
            'default' => Messages::ADMIN_DEFAULT, 'css' => 'width:100%;max-width:600px;height:60px;', 'custom_attributes' => ['data-loyvo-sms' => '1']];
        $s[] = ['type' => 'sectionend', 'id' => 'loyvo_admin'];

        $s[] = ['type' => 'title', 'id' => 'loyvo_test', 'title' => __('Send a test SMS', 'loyvo-for-woocommerce')];
        $s[] = ['type' => 'loyvo_test_sms', 'id' => 'loyvo_test_sms', 'title' => __('Phone number', 'loyvo-for-woocommerce')];
        $s[] = ['type' => 'sectionend', 'id' => 'loyvo_test'];

        return apply_filters('loyvo_wc_settings', $s);
    }

    /** The key field: never shows the saved key, only its last characters and the connection status. */
    public function fieldApiKey(array $field): void
    {
        $key = Api::key();
        $account = Api::account();
        $placeholder = $key !== '' ? '•••• ' . substr($key, -4) : 'lvo_live_…';
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><label for="<?php echo esc_attr($field['id']); ?>"><?php echo esc_html($field['title']); ?></label></th>
            <td class="forminp">
                <input type="password" autocomplete="new-password" spellcheck="false" style="width:100%;max-width:600px;"
                       name="<?php echo esc_attr($field['id']); ?>" id="<?php echo esc_attr($field['id']); ?>"
                       placeholder="<?php echo esc_attr($placeholder); ?>" value="" />
                <p class="description"><?php esc_html_e('Leave empty to keep the saved key.', 'loyvo-for-woocommerce'); ?></p>
                <p style="margin-top:8px;">
                    <?php if (!empty($account['error'])) : ?>
                        <span style="color:#b32d2e;">⚠ <?php echo esc_html((string) $account['error']); ?></span>
                    <?php else : ?>
                        <span style="color:#008a20;">✓ <?php
                            /* translators: 1: organisation name, 2: "live" or "test" */
                            echo esc_html(sprintf(__('Connected to %1$s (%2$s)', 'loyvo-for-woocommerce'), $account['org'], $account['env']));
                        ?></span>
                        <?php if ($account['credits'] !== null) : ?>
                            · <?php
                            /* translators: %s: number of SMS credits */
                            echo esc_html(sprintf(__('%s SMS credits', 'loyvo-for-woocommerce'), number_format_i18n((int) $account['credits'])));
                            ?> · <a href="https://app.loyvo.lk" target="_blank" rel="noopener"><?php esc_html_e('Top up', 'loyvo-for-woocommerce'); ?></a>
                        <?php endif; ?>
                        <?php if (!Api::can($account, 'sms:send')) : ?>
                            <br /><span style="color:#b32d2e;"><?php esc_html_e('This key cannot send SMS: give it the "Send SMS" permission.', 'loyvo-for-woocommerce'); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
            </td>
        </tr>
        <?php
    }

    public function fieldTestSms(array $field): void
    {
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><label for="loyvo-test-phone"><?php echo esc_html($field['title']); ?></label></th>
            <td class="forminp">
                <input type="tel" id="loyvo-test-phone" placeholder="0771234567" style="width:200px;" />
                <button type="button" class="button" id="loyvo-test-send" data-nonce="<?php echo esc_attr(wp_create_nonce('loyvo_wc_test_sms')); ?>">
                    <?php esc_html_e('Send test SMS', 'loyvo-for-woocommerce'); ?>
                </button>
                <span id="loyvo-test-result" style="margin-left:8px;"></span>
                <p class="description"><?php esc_html_e('Sends the "Processing" message with sample order details, using the saved settings.', 'loyvo-for-woocommerce'); ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * An empty field keeps the saved key; a malformed one is refused.
     * @param mixed $value
     * @param array<string, mixed> $option
     * @param mixed $raw
     * @return string
     */
    public function sanitizeKey($value, $option, $raw)
    {
        $new = trim((string) $raw);
        if ($new === '') {
            return Api::key();
        }
        if (!preg_match('/^lvo_(live|test)_[A-Za-z0-9]{40}$/', $new)) {
            \WC_Admin_Settings::add_error(__('That does not look like a Loyvo API key (lvo_live_… or lvo_test_…). The saved key was kept.', 'loyvo-for-woocommerce'));
            return Api::key();
        }
        return $new;
    }
}
