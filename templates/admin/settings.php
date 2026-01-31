<?php
/**
 * Admin Settings Page Template
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap veil-mail-settings">
    <h1>
        <span class="dashicons dashicons-email-alt" style="font-size: 30px; margin-right: 10px;"></span>
        <?php esc_html_e('Veil Mail Settings', 'veil-mail'); ?>
    </h1>

    <?php if (!veil_mail()->is_configured()): ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e('Welcome to Veil Mail!', 'veil-mail'); ?></strong>
                <?php esc_html_e('Enter your API key below to get started.', 'veil-mail'); ?>
                <a href="https://app.veilmail.xyz/dashboard/api-keys" target="_blank">
                    <?php esc_html_e('Get your API key', 'veil-mail'); ?> &rarr;
                </a>
            </p>
        </div>
    <?php endif; ?>

    <form method="post" action="options.php">
        <?php settings_fields('veil_mail_settings'); ?>

        <div class="veil-mail-card">
            <h2><?php esc_html_e('API Configuration', 'veil-mail'); ?></h2>
            <p class="description"><?php esc_html_e('Connect your Veil Mail account.', 'veil-mail'); ?></p>
            <table class="form-table">
                <?php do_settings_fields('veil-mail', 'veil_mail_api_section'); ?>
            </table>
        </div>

        <div class="veil-mail-card">
            <h2><?php esc_html_e('Email Settings', 'veil-mail'); ?></h2>
            <p class="description"><?php esc_html_e('Configure default sender information.', 'veil-mail'); ?></p>
            <table class="form-table">
                <?php do_settings_fields('veil-mail', 'veil_mail_email_section'); ?>
            </table>

            <?php if (veil_mail()->is_configured()): ?>
                <div class="veil-mail-test-section">
                    <h3><?php esc_html_e('Send Test Email', 'veil-mail'); ?></h3>
                    <p class="description"><?php esc_html_e('Send a test email to verify your configuration.', 'veil-mail'); ?></p>
                    <div class="test-email-form">
                        <input type="email" id="veil-mail-test-email" placeholder="<?php esc_attr_e('Enter email address', 'veil-mail'); ?>" value="<?php echo esc_attr(get_option('admin_email')); ?>" class="regular-text" />
                        <button type="button" class="button button-secondary" id="veil-mail-send-test">
                            <?php esc_html_e('Send Test Email', 'veil-mail'); ?>
                        </button>
                        <span id="veil-mail-test-status"></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="veil-mail-card">
            <h2><?php esc_html_e('Features', 'veil-mail'); ?></h2>
            <p class="description"><?php esc_html_e('Enable or disable plugin features.', 'veil-mail'); ?></p>
            <table class="form-table">
                <?php do_settings_fields('veil-mail', 'veil_mail_features_section'); ?>
            </table>
        </div>

        <?php if (veil_mail()->get_option('enable_sync') || veil_mail()->get_option('enable_forms')): ?>
            <div class="veil-mail-card">
                <h2><?php esc_html_e('Audience Settings', 'veil-mail'); ?></h2>
                <p class="description"><?php esc_html_e('Configure where subscribers are synced.', 'veil-mail'); ?></p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Default Audience', 'veil-mail'); ?></th>
                        <td>
                            <?php
                            $audiences = veil_mail()->api->get_audiences();
                            $current_audience = veil_mail()->get_option('default_audience');
                            ?>
                            <?php if (!is_wp_error($audiences) && !empty($audiences['data'])): ?>
                                <select name="veil_mail_settings[default_audience]">
                                    <option value=""><?php esc_html_e('Select an audience', 'veil-mail'); ?></option>
                                    <?php foreach ($audiences['data'] as $audience): ?>
                                        <option value="<?php echo esc_attr($audience['id']); ?>" <?php selected($current_audience, $audience['id']); ?>>
                                            <?php echo esc_html($audience['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e('New subscribers and users will be added to this audience.', 'veil-mail'); ?></p>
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
            </div>
        <?php endif; ?>

        <?php submit_button(); ?>
    </form>

    <div class="veil-mail-footer">
        <p>
            <a href="https://veilmail.xyz/docs/integrations/wordpress" target="_blank"><?php esc_html_e('Documentation', 'veil-mail'); ?></a> |
            <a href="https://app.veilmail.xyz/dashboard" target="_blank"><?php esc_html_e('Dashboard', 'veil-mail'); ?></a> |
            <a href="https://veilmail.xyz/support" target="_blank"><?php esc_html_e('Support', 'veil-mail'); ?></a>
        </p>
        <p class="version">
            <?php printf(esc_html__('Veil Mail for WordPress v%s', 'veil-mail'), VEIL_MAIL_VERSION); ?>
        </p>
    </div>
</div>
