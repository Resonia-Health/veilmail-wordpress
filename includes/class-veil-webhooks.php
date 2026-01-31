<?php
/**
 * Veil Mail Webhook Handler
 *
 * Receives webhook events from Veil Mail API and updates email status
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Webhook Handler Class
 */
class VeilMail_Webhooks {

    /**
     * Webhook secret for signature verification
     *
     * @var string
     */
    private $webhook_secret;

    /**
     * Constructor
     */
    public function __construct() {
        $this->webhook_secret = veil_mail()->get_option('webhook_secret');
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Register REST API endpoint
        add_action('rest_api_init', array($this, 'register_webhook_endpoint'));

        // Admin settings for webhook
        add_filter('veil_mail_settings_fields', array($this, 'add_webhook_settings'));

        // Generate webhook secret on first save if not exists
        add_action('veil_mail_settings_saved', array($this, 'maybe_generate_webhook_secret'));
    }

    /**
     * Register the webhook REST API endpoint
     */
    public function register_webhook_endpoint() {
        register_rest_route('veil-mail/v1', '/webhook', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'handle_webhook'),
            'permission_callback' => '__return_true', // We verify via signature
        ));
    }

    /**
     * Handle incoming webhook
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function handle_webhook($request) {
        // Get raw body for signature verification
        $payload = $request->get_body();
        $signature = $request->get_header('X-Veil-Signature');

        // Log webhook receipt (for debugging)
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Veil Mail Webhook received: ' . substr($payload, 0, 500));
        }

        // Verify signature if secret is configured
        if (!empty($this->webhook_secret)) {
            if (!$this->verify_signature($payload, $signature)) {
                return new WP_REST_Response(array(
                    'success' => false,
                    'error'   => 'Invalid signature',
                ), 401);
            }
        }

        // Parse payload
        $data = json_decode($payload, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_REST_Response(array(
                'success' => false,
                'error'   => 'Invalid JSON payload',
            ), 400);
        }

        // Process the event
        $result = $this->process_event($data);

        if (is_wp_error($result)) {
            return new WP_REST_Response(array(
                'success' => false,
                'error'   => $result->get_error_message(),
            ), 400);
        }

        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'Webhook processed',
        ), 200);
    }

    /**
     * Verify webhook signature
     *
     * @param string $payload   The raw request body.
     * @param string $signature The signature from header.
     * @return bool
     */
    private function verify_signature($payload, $signature) {
        if (empty($signature) || empty($this->webhook_secret)) {
            return false;
        }

        // Parse signature header (format: t=timestamp,v1=signature)
        $parts = array();
        foreach (explode(',', $signature) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }

        if (empty($parts['t']) || empty($parts['v1'])) {
            return false;
        }

        $timestamp = $parts['t'];
        $provided_sig = $parts['v1'];

        // Check timestamp is within 5 minutes
        if (abs(time() - intval($timestamp)) > 300) {
            return false;
        }

        // Compute expected signature
        $signed_payload = $timestamp . '.' . $payload;
        $expected_sig = hash_hmac('sha256', $signed_payload, $this->webhook_secret);

        return hash_equals($expected_sig, $provided_sig);
    }

    /**
     * Process webhook event
     *
     * @param array $data The webhook payload.
     * @return bool|WP_Error
     */
    private function process_event($data) {
        if (empty($data['type'])) {
            return new WP_Error('missing_type', 'Event type is required');
        }

        $type = sanitize_text_field($data['type']);
        $event_data = isset($data['data']) ? $data['data'] : array();

        // Map event types to status
        $status_map = array(
            'email.sent'      => 'sent',
            'email.delivered' => 'delivered',
            'email.opened'    => 'opened',
            'email.clicked'   => 'clicked',
            'email.bounced'   => 'bounced',
            'email.complained' => 'complained',
            'email.failed'    => 'failed',
        );

        // Handle email events
        if (isset($status_map[$type])) {
            return $this->update_email_status($event_data, $status_map[$type]);
        }

        // Handle subscriber events
        if (strpos($type, 'subscriber.') === 0) {
            return $this->process_subscriber_event($type, $event_data);
        }

        // Handle campaign events
        if (strpos($type, 'campaign.') === 0) {
            return $this->process_campaign_event($type, $event_data);
        }

        // Unknown event type - acknowledge but don't process
        do_action('veil_mail_webhook_event', $type, $event_data);

        return true;
    }

    /**
     * Update email status in log table
     *
     * @param array  $data   Event data containing email_id.
     * @param string $status New status.
     * @return bool|WP_Error
     */
    private function update_email_status($data, $status) {
        global $wpdb;

        if (empty($data['emailId'])) {
            return new WP_Error('missing_email_id', 'Email ID is required');
        }

        $email_id = sanitize_text_field($data['emailId']);
        $table = $wpdb->prefix . 'veil_mail_log';

        // Check if email exists in log
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM $table WHERE email_id = %s",
            $email_id
        ));

        if (!$existing) {
            // Email not in our log - might have been sent externally
            return true;
        }

        // Build update data
        $update_data = array('status' => $status);
        $update_format = array('%s');

        // Add timestamp fields based on status
        $now = current_time('mysql');
        switch ($status) {
            case 'delivered':
                $update_data['delivered_at'] = $now;
                $update_format[] = '%s';
                break;
            case 'opened':
                $update_data['opened_at'] = $now;
                $update_format[] = '%s';
                break;
            case 'clicked':
                $update_data['clicked_at'] = $now;
                $update_format[] = '%s';
                // Track click URL if provided
                if (!empty($data['url'])) {
                    $response = json_decode($existing->response ?? '{}', true);
                    $response['clicked_url'] = sanitize_url($data['url']);
                    $update_data['response'] = wp_json_encode($response);
                    $update_format[] = '%s';
                }
                break;
            case 'bounced':
            case 'complained':
            case 'failed':
                // Store error details in response
                if (!empty($data['reason']) || !empty($data['errorMessage'])) {
                    $response = json_decode($existing->response ?? '{}', true);
                    $response['error'] = $data['reason'] ?? $data['errorMessage'] ?? 'Unknown error';
                    $response['error_code'] = $data['errorCode'] ?? null;
                    $update_data['response'] = wp_json_encode($response);
                    $update_format[] = '%s';
                }
                break;
        }

        // Update the record
        $result = $wpdb->update(
            $table,
            $update_data,
            array('email_id' => $email_id),
            $update_format,
            array('%s')
        );

        if ($result === false) {
            return new WP_Error('update_failed', 'Failed to update email status');
        }

        // Fire action for other plugins to hook into
        do_action('veil_mail_email_status_updated', $email_id, $status, $data);

        return true;
    }

    /**
     * Process subscriber webhook event
     *
     * @param string $type Event type.
     * @param array  $data Event data.
     * @return bool
     */
    private function process_subscriber_event($type, $data) {
        switch ($type) {
            case 'subscriber.subscribed':
                do_action('veil_mail_subscriber_subscribed', $data);
                break;
            case 'subscriber.unsubscribed':
                do_action('veil_mail_subscriber_unsubscribed', $data);
                // Optionally sync unsubscribe to WordPress user
                if (!empty($data['email'])) {
                    $user = get_user_by('email', $data['email']);
                    if ($user) {
                        update_user_meta($user->ID, '_veil_mail_unsubscribed', true);
                        update_user_meta($user->ID, '_veil_mail_unsubscribed_at', current_time('mysql'));
                    }
                }
                break;
        }

        return true;
    }

    /**
     * Process campaign webhook event
     *
     * @param string $type Event type.
     * @param array  $data Event data.
     * @return bool
     */
    private function process_campaign_event($type, $data) {
        switch ($type) {
            case 'campaign.started':
                do_action('veil_mail_campaign_started', $data);
                break;
            case 'campaign.completed':
                do_action('veil_mail_campaign_completed', $data);
                break;
        }

        return true;
    }

    /**
     * Add webhook settings to admin
     *
     * @param array $fields Existing settings fields.
     * @return array
     */
    public function add_webhook_settings($fields) {
        $webhook_url = rest_url('veil-mail/v1/webhook');

        $fields['webhook_info'] = array(
            'type'        => 'info',
            'label'       => __('Webhook URL', 'veil-mail'),
            'description' => sprintf(
                /* translators: %s: Webhook URL */
                __('Configure this URL in your Veil Mail dashboard to receive email status updates: %s', 'veil-mail'),
                '<code>' . esc_url($webhook_url) . '</code>'
            ),
        );

        $fields['webhook_secret'] = array(
            'type'        => 'text',
            'label'       => __('Webhook Secret', 'veil-mail'),
            'description' => __('Enter the webhook signing secret from your Veil Mail dashboard for secure verification.', 'veil-mail'),
        );

        return $fields;
    }

    /**
     * Generate webhook secret if not exists
     */
    public function maybe_generate_webhook_secret() {
        if (empty(veil_mail()->get_option('webhook_secret'))) {
            // Generate a secure random secret
            $secret = wp_generate_password(32, false);

            $settings = get_option('veil_mail_settings', array());
            $settings['webhook_secret'] = $secret;
            update_option('veil_mail_settings', $settings);
        }
    }

    /**
     * Get the webhook URL for display
     *
     * @return string
     */
    public static function get_webhook_url() {
        return rest_url('veil-mail/v1/webhook');
    }
}
