<?php
/**
 * Veil Mail Admin
 *
 * Handles the WordPress admin interface
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Class
 */
class VeilMail_Admin {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_veil_mail_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_veil_mail_send_test', array($this, 'ajax_send_test'));
        add_action('wp_ajax_veil_mail_preview_template', array($this, 'ajax_preview_template'));
        add_filter('plugin_action_links_' . VEIL_MAIL_PLUGIN_BASENAME, array($this, 'add_settings_link'));

        // Add template preview modal to footer
        add_action('admin_footer', array($this, 'render_template_preview_modal'));
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Veil Mail', 'veil-mail'),
            __('Veil Mail', 'veil-mail'),
            'manage_options',
            'veil-mail',
            array($this, 'render_settings_page'),
            'dashicons-email-alt',
            58
        );

        add_submenu_page(
            'veil-mail',
            __('Settings', 'veil-mail'),
            __('Settings', 'veil-mail'),
            'manage_options',
            'veil-mail',
            array($this, 'render_settings_page')
        );

        add_submenu_page(
            'veil-mail',
            __('Email Log', 'veil-mail'),
            __('Email Log', 'veil-mail'),
            'manage_options',
            'veil-mail-log',
            array($this, 'render_log_page')
        );
    }

    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('veil_mail_settings', 'veil_mail_settings', array(
            'sanitize_callback' => array($this, 'sanitize_settings'),
        ));

        // API Settings Section
        add_settings_section(
            'veil_mail_api_section',
            __('API Configuration', 'veil-mail'),
            array($this, 'render_api_section'),
            'veil-mail'
        );

        add_settings_field(
            'api_key',
            __('API Key', 'veil-mail'),
            array($this, 'render_api_key_field'),
            'veil-mail',
            'veil_mail_api_section'
        );

        add_settings_field(
            'api_url',
            __('API URL', 'veil-mail'),
            array($this, 'render_api_url_field'),
            'veil-mail',
            'veil_mail_api_section'
        );

        // Email Settings Section
        add_settings_section(
            'veil_mail_email_section',
            __('Email Settings', 'veil-mail'),
            array($this, 'render_email_section'),
            'veil-mail'
        );

        add_settings_field(
            'from_email',
            __('From Email', 'veil-mail'),
            array($this, 'render_from_email_field'),
            'veil-mail',
            'veil_mail_email_section'
        );

        add_settings_field(
            'from_name',
            __('From Name', 'veil-mail'),
            array($this, 'render_from_name_field'),
            'veil-mail',
            'veil_mail_email_section'
        );

        // Features Section
        add_settings_section(
            'veil_mail_features_section',
            __('Features', 'veil-mail'),
            array($this, 'render_features_section'),
            'veil-mail'
        );

        add_settings_field(
            'enable_wp_mail',
            __('Replace wp_mail()', 'veil-mail'),
            array($this, 'render_enable_wp_mail_field'),
            'veil-mail',
            'veil_mail_features_section'
        );

        add_settings_field(
            'enable_forms',
            __('Form Integrations', 'veil-mail'),
            array($this, 'render_enable_forms_field'),
            'veil-mail',
            'veil_mail_features_section'
        );

        add_settings_field(
            'enable_sync',
            __('User Sync', 'veil-mail'),
            array($this, 'render_enable_sync_field'),
            'veil-mail',
            'veil_mail_features_section'
        );

        add_settings_field(
            'log_emails',
            __('Email Logging', 'veil-mail'),
            array($this, 'render_log_emails_field'),
            'veil-mail',
            'veil_mail_features_section'
        );
    }

    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();

        $sanitized['api_key'] = sanitize_text_field($input['api_key'] ?? '');
        $sanitized['api_url'] = esc_url_raw($input['api_url'] ?? 'https://api.veilmail.xyz');
        $sanitized['from_email'] = sanitize_email($input['from_email'] ?? '');
        $sanitized['from_name'] = sanitize_text_field($input['from_name'] ?? '');
        $sanitized['enable_wp_mail'] = isset($input['enable_wp_mail']) ? true : false;
        $sanitized['enable_forms'] = isset($input['enable_forms']) ? true : false;
        $sanitized['enable_sync'] = isset($input['enable_sync']) ? true : false;
        $sanitized['default_audience'] = sanitize_text_field($input['default_audience'] ?? '');
        $sanitized['log_emails'] = isset($input['log_emails']) ? true : false;

        return $sanitized;
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'veil-mail') === false) {
            return;
        }

        wp_enqueue_style(
            'veil-mail-admin',
            VEIL_MAIL_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            VEIL_MAIL_VERSION
        );

        wp_enqueue_script(
            'veil-mail-admin',
            VEIL_MAIL_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            VEIL_MAIL_VERSION,
            true
        );

        wp_localize_script('veil-mail-admin', 'veilMailAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('veil_mail_admin'),
            'strings' => array(
                'testing' => __('Testing connection...', 'veil-mail'),
                'success' => __('Connection successful!', 'veil-mail'),
                'error' => __('Connection failed:', 'veil-mail'),
                'sending' => __('Sending test email...', 'veil-mail'),
                'sent' => __('Test email sent!', 'veil-mail'),
                'sendError' => __('Failed to send:', 'veil-mail'),
                'loadingPreview' => __('Loading template preview...', 'veil-mail'),
                'previewError' => __('Failed to load template:', 'veil-mail'),
                'noTemplateSelected' => __('Please select a template first.', 'veil-mail'),
            ),
        ));
    }

    /**
     * Add settings link to plugins page
     */
    public function add_settings_link($links) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            admin_url('admin.php?page=veil-mail'),
            __('Settings', 'veil-mail')
        );
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        include VEIL_MAIL_PLUGIN_DIR . 'templates/admin/settings.php';
    }

    /**
     * Render email log page
     */
    public function render_log_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        include VEIL_MAIL_PLUGIN_DIR . 'templates/admin/log.php';
    }

    // Section renderers
    public function render_api_section() {
        echo '<p>' . esc_html__('Connect your Veil Mail account. Get your API key from the Veil Mail dashboard.', 'veil-mail') . '</p>';
    }

    public function render_email_section() {
        echo '<p>' . esc_html__('Configure the default sender information for your emails.', 'veil-mail') . '</p>';
    }

    public function render_features_section() {
        echo '<p>' . esc_html__('Enable or disable Veil Mail features.', 'veil-mail') . '</p>';
    }

    // Field renderers
    public function render_api_key_field() {
        $value = veil_mail()->get_option('api_key');
        ?>
        <input type="password" name="veil_mail_settings[api_key]" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <button type="button" class="button" id="veil-mail-test-connection"><?php esc_html_e('Test Connection', 'veil-mail'); ?></button>
        <span id="veil-mail-connection-status"></span>
        <p class="description">
            <?php
            printf(
                esc_html__('Get your API key from the %sVeil Mail dashboard%s.', 'veil-mail'),
                '<a href="https://app.veilmail.xyz/dashboard/api-keys" target="_blank">',
                '</a>'
            );
            ?>
        </p>
        <?php
    }

    public function render_api_url_field() {
        $value = veil_mail()->get_option('api_url', 'https://api.veilmail.xyz');
        ?>
        <input type="url" name="veil_mail_settings[api_url]" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('Only change this if you have a custom Veil Mail installation.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_from_email_field() {
        $value = veil_mail()->get_option('from_email', get_option('admin_email'));
        ?>
        <input type="email" name="veil_mail_settings[from_email]" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('The email address that will appear in the "From" field. Must be from a verified domain.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_from_name_field() {
        $value = veil_mail()->get_option('from_name', get_option('blogname'));
        ?>
        <input type="text" name="veil_mail_settings[from_name]" value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('The name that will appear in the "From" field.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_enable_wp_mail_field() {
        $value = veil_mail()->get_option('enable_wp_mail', true);
        ?>
        <label>
            <input type="checkbox" name="veil_mail_settings[enable_wp_mail]" value="1" <?php checked($value); ?> />
            <?php esc_html_e('Send all WordPress emails through Veil Mail', 'veil-mail'); ?>
        </label>
        <p class="description"><?php esc_html_e('When enabled, all emails sent via wp_mail() will be routed through Veil Mail.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_enable_forms_field() {
        $value = veil_mail()->get_option('enable_forms', false);
        ?>
        <label>
            <input type="checkbox" name="veil_mail_settings[enable_forms]" value="1" <?php checked($value); ?> />
            <?php esc_html_e('Enable form integrations', 'veil-mail'); ?>
        </label>
        <p class="description"><?php esc_html_e('Integrate with Contact Form 7, WPForms, and Gravity Forms to sync subscribers.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_enable_sync_field() {
        $value = veil_mail()->get_option('enable_sync', false);
        ?>
        <label>
            <input type="checkbox" name="veil_mail_settings[enable_sync]" value="1" <?php checked($value); ?> />
            <?php esc_html_e('Sync WordPress users to Veil Mail', 'veil-mail'); ?>
        </label>
        <p class="description"><?php esc_html_e('Automatically add new WordPress users to a Veil Mail audience.', 'veil-mail'); ?></p>
        <?php
    }

    public function render_log_emails_field() {
        $value = veil_mail()->get_option('log_emails', true);
        ?>
        <label>
            <input type="checkbox" name="veil_mail_settings[log_emails]" value="1" <?php checked($value); ?> />
            <?php esc_html_e('Log sent emails', 'veil-mail'); ?>
        </label>
        <p class="description"><?php esc_html_e('Keep a log of emails sent through Veil Mail for debugging and tracking.', 'veil-mail'); ?></p>
        <?php
    }

    /**
     * AJAX: Test connection
     */
    public function ajax_test_connection() {
        check_ajax_referer('veil_mail_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'veil-mail'));
        }

        $api_key = isset($_POST['api_key']) ? sanitize_text_field($_POST['api_key']) : '';

        if (empty($api_key)) {
            wp_send_json_error(__('API key is required.', 'veil-mail'));
        }

        $api = new VeilMail_API();
        $result = $api->validate_api_key($api_key);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        wp_send_json_success(__('Connection successful!', 'veil-mail'));
    }

    /**
     * AJAX: Send test email
     */
    public function ajax_send_test() {
        check_ajax_referer('veil_mail_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'veil-mail'));
        }

        $to_email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';

        if (empty($to_email)) {
            wp_send_json_error(__('Email address is required.', 'veil-mail'));
        }

        $result = veil_mail()->api->send_test_email($to_email);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        wp_send_json_success(__('Test email sent successfully!', 'veil-mail'));
    }

    /**
     * AJAX: Preview template
     */
    public function ajax_preview_template() {
        check_ajax_referer('veil_mail_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'veil-mail'));
        }

        $template_id = isset($_POST['template_id']) ? sanitize_text_field($_POST['template_id']) : '';

        if (empty($template_id)) {
            wp_send_json_error(__('Template ID is required.', 'veil-mail'));
        }

        $result = veil_mail()->api->get_template($template_id);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        // Return template data for preview
        wp_send_json_success(array(
            'name' => isset($result['name']) ? $result['name'] : __('Untitled Template', 'veil-mail'),
            'subject' => isset($result['subject']) ? $result['subject'] : '',
            'html' => isset($result['html']) ? $result['html'] : '',
            'text' => isset($result['text']) ? $result['text'] : '',
        ));
    }

    /**
     * Render template preview modal HTML
     */
    public function render_template_preview_modal() {
        // Only render on Veil Mail admin pages
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'veil-mail') === false) {
            return;
        }
        ?>
        <div id="veil-mail-template-preview-modal" class="veil-mail-modal" style="display: none;">
            <div class="veil-mail-modal-overlay"></div>
            <div class="veil-mail-modal-content">
                <div class="veil-mail-modal-header">
                    <h2 id="veil-mail-template-preview-title"><?php esc_html_e('Template Preview', 'veil-mail'); ?></h2>
                    <button type="button" class="veil-mail-modal-close" aria-label="<?php esc_attr_e('Close', 'veil-mail'); ?>">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
                <div class="veil-mail-modal-tabs">
                    <button type="button" class="veil-mail-tab active" data-tab="html"><?php esc_html_e('HTML', 'veil-mail'); ?></button>
                    <button type="button" class="veil-mail-tab" data-tab="text"><?php esc_html_e('Plain Text', 'veil-mail'); ?></button>
                </div>
                <div class="veil-mail-modal-body">
                    <div class="veil-mail-modal-loading">
                        <span class="spinner is-active"></span>
                        <span><?php esc_html_e('Loading preview...', 'veil-mail'); ?></span>
                    </div>
                    <div class="veil-mail-preview-subject" style="display: none;">
                        <strong><?php esc_html_e('Subject:', 'veil-mail'); ?></strong>
                        <span id="veil-mail-preview-subject-text"></span>
                    </div>
                    <div id="veil-mail-preview-html" class="veil-mail-preview-panel" style="display: none;">
                        <iframe id="veil-mail-preview-iframe" frameborder="0"></iframe>
                    </div>
                    <div id="veil-mail-preview-text" class="veil-mail-preview-panel" style="display: none;">
                        <pre id="veil-mail-preview-text-content"></pre>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
