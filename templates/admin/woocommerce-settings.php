<?php
/**
 * WooCommerce Settings Tab Template
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get Veil Mail templates for dropdowns
$templates = array();
if (veil_mail()->is_configured()) {
    $result = veil_mail()->api->get_templates();
    if (!is_wp_error($result) && !empty($result['data'])) {
        $templates = $result['data'];
    }
}

// Get audiences
$audiences = array();
if (veil_mail()->is_configured()) {
    $result = veil_mail()->api->get_audiences();
    if (!is_wp_error($result) && !empty($result['data'])) {
        $audiences = $result['data'];
    }
}
?>

<div class="veil-mail-woo-settings">
    <h2><?php esc_html_e('WooCommerce Integration', 'veil-mail'); ?></h2>
    <p class="description">
        <?php esc_html_e('Configure how Veil Mail integrates with WooCommerce for order emails and customer sync.', 'veil-mail'); ?>
    </p>

    <table class="form-table">
        <!-- Email Override -->
        <tr>
            <th scope="row"><?php esc_html_e('Override WooCommerce Emails', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_override_emails]" value="1"
                        <?php checked(veil_mail()->get_option('woo_override_emails')); ?> />
                    <?php esc_html_e('Send all WooCommerce emails through Veil Mail', 'veil-mail'); ?>
                </label>
                <p class="description">
                    <?php esc_html_e('When enabled, WooCommerce emails will use the Veil Mail API instead of wp_mail().', 'veil-mail'); ?>
                </p>
            </td>
        </tr>

        <!-- Customer Sync Audience -->
        <tr>
            <th scope="row"><?php esc_html_e('Customer Sync Audience', 'veil-mail'); ?></th>
            <td>
                <?php if (!empty($audiences)): ?>
                    <select name="veil_mail_settings[woo_audience_id]">
                        <option value=""><?php esc_html_e('— Select Audience —', 'veil-mail'); ?></option>
                        <?php foreach ($audiences as $audience): ?>
                            <option value="<?php echo esc_attr($audience['id']); ?>"
                                <?php selected(veil_mail()->get_option('woo_audience_id'), $audience['id']); ?>>
                                <?php echo esc_html($audience['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e('WooCommerce customers will be synced to this audience with purchase data.', 'veil-mail'); ?>
                    </p>
                <?php else: ?>
                    <p class="description">
                        <?php esc_html_e('No audiences found.', 'veil-mail'); ?>
                        <a href="https://app.veilmail.xyz/dashboard/audiences" target="_blank">
                            <?php esc_html_e('Create an audience', 'veil-mail'); ?>
                        </a>
                    </p>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <h3><?php esc_html_e('Order Emails', 'veil-mail'); ?></h3>
    <table class="form-table">
        <!-- Order Confirmation -->
        <tr>
            <th scope="row"><?php esc_html_e('Order Confirmation', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_order_confirmation]" value="1"
                        <?php checked(veil_mail()->get_option('woo_order_confirmation', true)); ?> />
                    <?php esc_html_e('Send order confirmation emails', 'veil-mail'); ?>
                </label>
                <?php if (!empty($templates)): ?>
                    <br><br>
                    <label for="woo_template_order_confirmation"><?php esc_html_e('Template:', 'veil-mail'); ?></label>
                    <div class="veil-mail-template-select-wrapper">
                        <select name="veil_mail_settings[woo_template_order_confirmation]" id="woo_template_order_confirmation">
                            <option value=""><?php esc_html_e('— Use Default —', 'veil-mail'); ?></option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?php echo esc_attr($template['id']); ?>"
                                    <?php selected(veil_mail()->get_option('woo_template_order_confirmation'), $template['id']); ?>>
                                    <?php echo esc_html($template['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button veil-mail-preview-btn" title="<?php esc_attr_e('Preview Template', 'veil-mail'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </button>
                    </div>
                <?php endif; ?>
            </td>
        </tr>

        <!-- Order Complete -->
        <tr>
            <th scope="row"><?php esc_html_e('Order Complete', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_order_complete]" value="1"
                        <?php checked(veil_mail()->get_option('woo_order_complete', true)); ?> />
                    <?php esc_html_e('Send order complete emails', 'veil-mail'); ?>
                </label>
                <?php if (!empty($templates)): ?>
                    <br><br>
                    <label for="woo_template_order_complete"><?php esc_html_e('Template:', 'veil-mail'); ?></label>
                    <div class="veil-mail-template-select-wrapper">
                        <select name="veil_mail_settings[woo_template_order_complete]" id="woo_template_order_complete">
                            <option value=""><?php esc_html_e('— Use Default —', 'veil-mail'); ?></option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?php echo esc_attr($template['id']); ?>"
                                    <?php selected(veil_mail()->get_option('woo_template_order_complete'), $template['id']); ?>>
                                    <?php echo esc_html($template['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button veil-mail-preview-btn" title="<?php esc_attr_e('Preview Template', 'veil-mail'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </button>
                    </div>
                <?php endif; ?>
            </td>
        </tr>

        <!-- Refund Notification -->
        <tr>
            <th scope="row"><?php esc_html_e('Refund Notification', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_refund_notification]" value="1"
                        <?php checked(veil_mail()->get_option('woo_refund_notification', true)); ?> />
                    <?php esc_html_e('Send refund notification emails', 'veil-mail'); ?>
                </label>
                <?php if (!empty($templates)): ?>
                    <br><br>
                    <label for="woo_template_refund"><?php esc_html_e('Template:', 'veil-mail'); ?></label>
                    <div class="veil-mail-template-select-wrapper">
                        <select name="veil_mail_settings[woo_template_refund]" id="woo_template_refund">
                            <option value=""><?php esc_html_e('— Use Default —', 'veil-mail'); ?></option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?php echo esc_attr($template['id']); ?>"
                                    <?php selected(veil_mail()->get_option('woo_template_refund'), $template['id']); ?>>
                                    <?php echo esc_html($template['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button veil-mail-preview-btn" title="<?php esc_attr_e('Preview Template', 'veil-mail'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </button>
                    </div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <h3><?php esc_html_e('Marketing Automation', 'veil-mail'); ?></h3>
    <table class="form-table">
        <!-- Review Requests -->
        <tr>
            <th scope="row"><?php esc_html_e('Review Requests', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_review_request]" value="1"
                        <?php checked(veil_mail()->get_option('woo_review_request')); ?> />
                    <?php esc_html_e('Send review request emails after order completion', 'veil-mail'); ?>
                </label>
                <br><br>
                <label for="woo_review_delay"><?php esc_html_e('Send after:', 'veil-mail'); ?></label>
                <select name="veil_mail_settings[woo_review_delay]" id="woo_review_delay">
                    <option value="3" <?php selected(veil_mail()->get_option('woo_review_delay', 7), 3); ?>><?php esc_html_e('3 days', 'veil-mail'); ?></option>
                    <option value="7" <?php selected(veil_mail()->get_option('woo_review_delay', 7), 7); ?>><?php esc_html_e('7 days', 'veil-mail'); ?></option>
                    <option value="14" <?php selected(veil_mail()->get_option('woo_review_delay', 7), 14); ?>><?php esc_html_e('14 days', 'veil-mail'); ?></option>
                    <option value="21" <?php selected(veil_mail()->get_option('woo_review_delay', 7), 21); ?>><?php esc_html_e('21 days', 'veil-mail'); ?></option>
                    <option value="30" <?php selected(veil_mail()->get_option('woo_review_delay', 7), 30); ?>><?php esc_html_e('30 days', 'veil-mail'); ?></option>
                </select>
                <?php if (!empty($templates)): ?>
                    <br><br>
                    <label for="woo_template_review_request"><?php esc_html_e('Template:', 'veil-mail'); ?></label>
                    <div class="veil-mail-template-select-wrapper">
                        <select name="veil_mail_settings[woo_template_review_request]" id="woo_template_review_request">
                            <option value=""><?php esc_html_e('— Use Default —', 'veil-mail'); ?></option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?php echo esc_attr($template['id']); ?>"
                                    <?php selected(veil_mail()->get_option('woo_template_review_request'), $template['id']); ?>>
                                    <?php echo esc_html($template['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button veil-mail-preview-btn" title="<?php esc_attr_e('Preview Template', 'veil-mail'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </button>
                    </div>
                <?php endif; ?>
            </td>
        </tr>

        <!-- Abandoned Cart -->
        <tr>
            <th scope="row"><?php esc_html_e('Abandoned Cart', 'veil-mail'); ?></th>
            <td>
                <label>
                    <input type="checkbox" name="veil_mail_settings[woo_abandoned_cart]" value="1"
                        <?php checked(veil_mail()->get_option('woo_abandoned_cart')); ?> />
                    <?php esc_html_e('Send abandoned cart recovery emails', 'veil-mail'); ?>
                </label>
                <br><br>
                <label for="woo_abandoned_delay"><?php esc_html_e('Send after:', 'veil-mail'); ?></label>
                <select name="veil_mail_settings[woo_abandoned_delay]" id="woo_abandoned_delay">
                    <option value="1" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 1); ?>><?php esc_html_e('1 hour', 'veil-mail'); ?></option>
                    <option value="3" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 3); ?>><?php esc_html_e('3 hours', 'veil-mail'); ?></option>
                    <option value="6" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 6); ?>><?php esc_html_e('6 hours', 'veil-mail'); ?></option>
                    <option value="12" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 12); ?>><?php esc_html_e('12 hours', 'veil-mail'); ?></option>
                    <option value="24" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 24); ?>><?php esc_html_e('24 hours', 'veil-mail'); ?></option>
                    <option value="48" <?php selected(veil_mail()->get_option('woo_abandoned_delay', 24), 48); ?>><?php esc_html_e('48 hours', 'veil-mail'); ?></option>
                </select>
                <?php if (!empty($templates)): ?>
                    <br><br>
                    <label for="woo_template_abandoned_cart"><?php esc_html_e('Template:', 'veil-mail'); ?></label>
                    <div class="veil-mail-template-select-wrapper">
                        <select name="veil_mail_settings[woo_template_abandoned_cart]" id="woo_template_abandoned_cart">
                            <option value=""><?php esc_html_e('— Use Default —', 'veil-mail'); ?></option>
                            <?php foreach ($templates as $template): ?>
                                <option value="<?php echo esc_attr($template['id']); ?>"
                                    <?php selected(veil_mail()->get_option('woo_template_abandoned_cart'), $template['id']); ?>>
                                    <?php echo esc_html($template['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="button veil-mail-preview-btn" title="<?php esc_attr_e('Preview Template', 'veil-mail'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </button>
                    </div>
                <?php endif; ?>
                <p class="description">
                    <?php esc_html_e('Emails are sent when a customer adds items to cart, enters their email at checkout, but doesn\'t complete the purchase.', 'veil-mail'); ?>
                </p>
            </td>
        </tr>
    </table>

    <h3><?php esc_html_e('Cart Recovery Stats', 'veil-mail'); ?></h3>
    <p class="description">
        <?php esc_html_e('Orders recovered through abandoned cart emails will be tagged in WooCommerce with "Recovered via Veil Mail".', 'veil-mail'); ?>
    </p>
</div>
