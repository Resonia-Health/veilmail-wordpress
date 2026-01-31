<?php
/**
 * Veil Mail API Client
 *
 * Handles all communication with the Veil Mail API
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * API Client Class
 */
class VeilMail_API {

    /**
     * API base URL
     */
    private $api_url;

    /**
     * API key
     */
    private $api_key;

    /**
     * Constructor
     */
    public function __construct() {
        $this->api_url = veil_mail()->get_option('api_url', 'https://api.veilmail.xyz');
        $this->api_key = veil_mail()->get_option('api_key');
    }

    /**
     * Make API request
     *
     * @param string $endpoint API endpoint
     * @param string $method HTTP method
     * @param array $data Request data
     * @return array|WP_Error Response data or error
     */
    public function request($endpoint, $method = 'GET', $data = array()) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', __('Veil Mail API key is not configured.', 'veil-mail'));
        }

        $url = trailingslashit($this->api_url) . ltrim($endpoint, '/');

        $args = array(
            'method' => $method,
            'timeout' => 30,
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'VeilMail-WordPress/' . VEIL_MAIL_VERSION,
            ),
        );

        if (!empty($data) && in_array($method, array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = wp_json_encode($data);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code >= 400) {
            $message = isset($data['error']['message'])
                ? $data['error']['message']
                : __('API request failed', 'veil-mail');

            return new WP_Error(
                'api_error',
                $message,
                array('status' => $status_code, 'response' => $data)
            );
        }

        return $data;
    }

    /**
     * Send an email
     *
     * @param array $email_data Email data
     * @return array|WP_Error Response or error
     */
    public function send_email($email_data) {
        return $this->request('v1/emails', 'POST', $email_data);
    }

    /**
     * Get email status
     *
     * @param string $email_id Email ID
     * @return array|WP_Error Response or error
     */
    public function get_email($email_id) {
        return $this->request('v1/emails/' . $email_id);
    }

    /**
     * Create a subscriber
     *
     * @param array $subscriber_data Subscriber data
     * @return array|WP_Error Response or error
     */
    public function create_subscriber($subscriber_data) {
        return $this->request('v1/subscribers', 'POST', $subscriber_data);
    }

    /**
     * Add subscriber to audience
     *
     * @param string $audience_id Audience ID
     * @param array $subscriber_data Subscriber data
     * @return array|WP_Error Response or error
     */
    public function add_to_audience($audience_id, $subscriber_data) {
        return $this->request('v1/audiences/' . $audience_id . '/subscribers', 'POST', $subscriber_data);
    }

    /**
     * Get audiences
     *
     * @return array|WP_Error Response or error
     */
    public function get_audiences() {
        return $this->request('v1/audiences');
    }

    /**
     * Get templates
     *
     * @return array|WP_Error Response or error
     */
    public function get_templates() {
        return $this->request('v1/templates');
    }

    /**
     * Get a single template
     *
     * @param string $template_id Template ID
     * @return array|WP_Error Response or error
     */
    public function get_template($template_id) {
        return $this->request('v1/templates/' . $template_id);
    }

    /**
     * Validate API key
     *
     * @param string $api_key API key to validate
     * @return bool|WP_Error True if valid, error otherwise
     */
    public function validate_api_key($api_key = null) {
        $original_key = $this->api_key;

        if ($api_key) {
            $this->api_key = $api_key;
        }

        $result = $this->request('v1/me');

        // Restore original key
        $this->api_key = $original_key;

        if (is_wp_error($result)) {
            return $result;
        }

        return true;
    }

    /**
     * Get account info
     *
     * @return array|WP_Error Response or error
     */
    public function get_account() {
        return $this->request('v1/me');
    }

    /**
     * Get domains
     *
     * @return array|WP_Error Response or error
     */
    public function get_domains() {
        return $this->request('v1/domains');
    }

    /**
     * Send test email
     *
     * @param string $to_email Email address
     * @return array|WP_Error Response or error
     */
    public function send_test_email($to_email) {
        $from_email = veil_mail()->get_option('from_email', get_option('admin_email'));
        $from_name = veil_mail()->get_option('from_name', get_option('blogname'));

        return $this->send_email(array(
            'from' => $from_email,
            'fromName' => $from_name,
            'to' => array($to_email),
            'subject' => sprintf(__('[%s] Test Email from Veil Mail Plugin', 'veil-mail'), get_option('blogname')),
            'html' => $this->get_test_email_html(),
            'text' => $this->get_test_email_text(),
        ));
    }

    /**
     * Get test email HTML
     */
    private function get_test_email_html() {
        $site_name = get_option('blogname');
        $site_url = get_option('siteurl');

        return sprintf(
            '<html>
            <body style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; padding: 20px; background-color: #f5f5f5;">
                <div style="max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; padding: 40px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                    <h1 style="color: #1a1a1a; margin: 0 0 24px;">%s</h1>
                    <p style="color: #666; line-height: 1.6; margin: 0 0 16px;">
                        This is a test email from your Veil Mail plugin installation on <strong>%s</strong>.
                    </p>
                    <p style="color: #666; line-height: 1.6; margin: 0 0 16px;">
                        If you received this email, your Veil Mail configuration is working correctly!
                    </p>
                    <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid #eee;">
                        <p style="color: #999; font-size: 14px; margin: 0;">
                            Sent via <a href="https://veilmail.xyz" style="color: #6366f1;">Veil Mail</a> - Secure email with automatic PII protection
                        </p>
                    </div>
                </div>
            </body>
            </html>',
            __('Test Email Successful!', 'veil-mail'),
            esc_html($site_name)
        );
    }

    /**
     * Get test email text
     */
    private function get_test_email_text() {
        $site_name = get_option('blogname');

        return sprintf(
            __("Test Email Successful!\n\nThis is a test email from your Veil Mail plugin installation on %s.\n\nIf you received this email, your Veil Mail configuration is working correctly!\n\n--\nSent via Veil Mail - Secure email with automatic PII protection\nhttps://veilmail.xyz", 'veil-mail'),
            $site_name
        );
    }
}
