<?php
/**
 * Veil Mail Gutenberg Blocks
 *
 * Registers and manages Gutenberg blocks for Veil Mail
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Blocks Class
 */
class VeilMail_Blocks {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'register_blocks'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('wp_ajax_veil_mail_signup', array($this, 'handle_signup'));
        add_action('wp_ajax_nopriv_veil_mail_signup', array($this, 'handle_signup'));

        // Register REST API endpoint for fetching audiences (for block editor)
        add_action('rest_api_init', array($this, 'register_rest_routes'));
    }

    /**
     * Register Gutenberg blocks
     */
    public function register_blocks() {
        // Only register if Gutenberg is available
        if (!function_exists('register_block_type')) {
            return;
        }

        register_block_type(VEIL_MAIL_PLUGIN_DIR . 'blocks/newsletter-signup');
    }

    /**
     * Enqueue block editor assets
     */
    public function enqueue_editor_assets() {
        // Get audiences for the block editor
        $audiences = array();
        if (veil_mail()->is_configured()) {
            $result = veil_mail()->api->get_audiences();
            if (!is_wp_error($result) && !empty($result['data'])) {
                $audiences = $result['data'];
            }
        }

        // Pass data to block editor
        wp_localize_script(
            'veil-mail-newsletter-signup-editor-script',
            'veilMailBlock',
            array(
                'audiences' => $audiences,
                'defaultAudience' => veil_mail()->get_option('default_audience'),
                'isConfigured' => veil_mail()->is_configured(),
                'dashboardUrl' => 'https://app.veilmail.xyz/dashboard',
            )
        );
    }

    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets() {
        // Only load if the block is present on the page
        if (!has_block('veil-mail/newsletter-signup')) {
            return;
        }

        wp_enqueue_script(
            'veil-mail-signup-form',
            VEIL_MAIL_PLUGIN_URL . 'assets/js/signup-form.js',
            array(),
            VEIL_MAIL_VERSION,
            true
        );

        wp_localize_script('veil-mail-signup-form', 'veilMailSignup', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
        ));
    }

    /**
     * Register REST API routes for block editor
     */
    public function register_rest_routes() {
        register_rest_route('veil-mail/v1', '/audiences', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_audiences'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
        ));
    }

    /**
     * REST API: Get audiences
     *
     * @return WP_REST_Response
     */
    public function rest_get_audiences() {
        if (!veil_mail()->is_configured()) {
            return new WP_REST_Response(array(
                'success' => false,
                'data' => array(),
                'message' => __('Veil Mail is not configured.', 'veil-mail'),
            ), 200);
        }

        $result = veil_mail()->api->get_audiences();

        if (is_wp_error($result)) {
            return new WP_REST_Response(array(
                'success' => false,
                'data' => array(),
                'message' => $result->get_error_message(),
            ), 200);
        }

        return new WP_REST_Response(array(
            'success' => true,
            'data' => isset($result['data']) ? $result['data'] : array(),
        ), 200);
    }

    /**
     * Handle newsletter signup AJAX request
     */
    public function handle_signup() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'veil_mail_signup')) {
            wp_send_json_error(__('Security check failed. Please refresh and try again.', 'veil-mail'));
        }

        // Get and validate email
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        if (empty($email) || !is_email($email)) {
            wp_send_json_error(__('Please enter a valid email address.', 'veil-mail'));
        }

        // Get optional name
        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';

        // Get audience ID
        $audience_id = isset($_POST['audience_id']) ? sanitize_text_field($_POST['audience_id']) : '';
        if (empty($audience_id)) {
            $audience_id = veil_mail()->get_option('default_audience');
        }

        if (empty($audience_id)) {
            wp_send_json_error(__('No audience configured. Please contact the site administrator.', 'veil-mail'));
        }

        // Build subscriber data
        $subscriber_data = array(
            'email' => $email,
            'source' => 'wordpress_block',
            'sourceId' => get_the_ID() ?: 'newsletter-signup',
            'metadata' => array(
                'wordpress_site' => get_option('siteurl'),
                'page_url' => wp_get_referer() ?: get_site_url(),
                'signup_date' => current_time('mysql'),
            ),
        );

        // Parse name if provided
        if (!empty($name)) {
            $name_parts = explode(' ', $name, 2);
            $subscriber_data['firstName'] = $name_parts[0];
            if (isset($name_parts[1])) {
                $subscriber_data['lastName'] = $name_parts[1];
            }
        }

        // Apply filter for customization
        $subscriber_data = apply_filters('veil_mail_signup_subscriber_data', $subscriber_data, $_POST);

        // Add to audience via API
        $result = veil_mail()->api->add_to_audience($audience_id, $subscriber_data);

        if (is_wp_error($result)) {
            // Check for duplicate email (already subscribed)
            if (strpos($result->get_error_message(), 'already exists') !== false ||
                strpos($result->get_error_message(), 'duplicate') !== false) {
                // Treat as success - user is already subscribed
                wp_send_json_success(__('You\'re already subscribed!', 'veil-mail'));
            }

            error_log('Veil Mail signup error: ' . $result->get_error_message());
            wp_send_json_error(__('Unable to subscribe at this time. Please try again later.', 'veil-mail'));
        }

        /**
         * Fires after a successful newsletter signup
         *
         * @param array $subscriber_data The subscriber data
         * @param array $result The API result
         * @param string $audience_id The audience ID
         */
        do_action('veil_mail_signup_success', $subscriber_data, $result, $audience_id);

        wp_send_json_success();
    }
}
