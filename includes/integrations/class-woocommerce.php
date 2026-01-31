<?php
/**
 * Veil Mail WooCommerce Integration
 *
 * Extends the WordPress plugin with WooCommerce-specific functionality
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WooCommerce Integration Class
 */
class VeilMail_WooCommerce {

    /**
     * Constructor
     */
    public function __construct() {
        // Only initialize if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            return;
        }

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Override WooCommerce emails
        add_filter('woocommerce_email_classes', array($this, 'override_email_classes'), 99);

        // Customer sync
        add_action('woocommerce_created_customer', array($this, 'sync_new_customer'), 10, 3);
        add_action('woocommerce_update_customer', array($this, 'sync_customer_update'), 10, 1);

        // Order events for email triggers
        add_action('woocommerce_order_status_processing', array($this, 'send_order_confirmation'), 10, 2);
        add_action('woocommerce_order_status_completed', array($this, 'send_order_complete'), 10, 2);
        add_action('woocommerce_order_status_refunded', array($this, 'send_refund_notification'), 10, 2);

        // Abandoned cart tracking
        add_action('woocommerce_cart_updated', array($this, 'track_cart'));
        add_action('woocommerce_thankyou', array($this, 'clear_abandoned_cart'));

        // Admin settings
        add_filter('veil_mail_settings_tabs', array($this, 'add_settings_tab'));
        add_action('veil_mail_settings_tab_woocommerce', array($this, 'render_settings_tab'));

        // Review request emails
        add_action('veil_mail_schedule_review_request', array($this, 'send_review_request'), 10, 2);

        // Abandoned cart email handler
        add_action('veil_mail_abandoned_cart_check', array($this, 'send_abandoned_cart_email'), 10, 1);

        // Track cart recovery
        add_action('woocommerce_checkout_order_processed', array($this, 'track_cart_recovery'), 10, 3);

        // Capture email early in checkout for guest users
        add_action('woocommerce_checkout_update_order_review', array($this, 'capture_checkout_email'));
    }

    /**
     * Override WooCommerce email classes to use Veil Mail
     */
    public function override_email_classes($email_classes) {
        if (!veil_mail()->get_option('woo_override_emails', false)) {
            return $email_classes;
        }

        // We'll intercept at the send level rather than replacing classes
        // This maintains compatibility with customizations
        add_filter('woocommerce_mail_callback', array($this, 'intercept_mail_callback'), 10, 1);

        return $email_classes;
    }

    /**
     * Intercept WooCommerce mail callback
     */
    public function intercept_mail_callback($callback) {
        // Return our custom mail function
        return array($this, 'woo_mail');
    }

    /**
     * Custom mail function for WooCommerce emails
     */
    public function woo_mail($to, $subject, $message, $headers = '', $attachments = array()) {
        // Use Veil Mail API directly for better tracking
        $email_data = array(
            'to' => is_array($to) ? $to : array($to),
            'subject' => $subject,
            'html' => $message,
            'text' => wp_strip_all_tags($message),
        );

        // Parse headers for from address
        if (!empty($headers)) {
            $parsed = $this->parse_headers($headers);
            if (isset($parsed['from'])) {
                $email_data['from'] = $parsed['from'];
            }
            if (isset($parsed['reply-to'])) {
                $email_data['replyTo'] = $parsed['reply-to'];
            }
        }

        $result = veil_mail()->api->send_email($email_data);

        if (is_wp_error($result)) {
            error_log('Veil Mail WooCommerce Error: ' . $result->get_error_message());
            return false;
        }

        return true;
    }

    /**
     * Parse email headers
     */
    private function parse_headers($headers) {
        if (!is_array($headers)) {
            $headers = explode("\n", str_replace("\r\n", "\n", $headers));
        }

        $parsed = array();
        foreach ($headers as $header) {
            if (strpos($header, ':') === false) continue;
            list($name, $value) = explode(':', $header, 2);
            $parsed[strtolower(trim($name))] = trim($value);
        }

        return $parsed;
    }

    /**
     * Sync new WooCommerce customer
     */
    public function sync_new_customer($customer_id, $new_customer_data, $password_generated) {
        $customer = new WC_Customer($customer_id);
        $this->sync_customer($customer);
    }

    /**
     * Sync customer update
     */
    public function sync_customer_update($customer_id) {
        $customer = new WC_Customer($customer_id);
        $this->sync_customer($customer);
    }

    /**
     * Sync customer to Veil Mail
     */
    private function sync_customer($customer) {
        $audience_id = veil_mail()->get_option('woo_audience_id');

        if (empty($audience_id)) {
            return;
        }

        // Calculate customer lifetime value
        $ltv = $customer->get_total_spent();
        $order_count = $customer->get_order_count();

        // Determine customer segment
        $segment = 'new';
        if ($order_count > 5 || $ltv > 500) {
            $segment = 'vip';
        } elseif ($order_count > 1) {
            $segment = 'returning';
        }

        $subscriber_data = array(
            'email' => $customer->get_email(),
            'firstName' => $customer->get_first_name(),
            'lastName' => $customer->get_last_name(),
            'source' => 'woocommerce',
            'sourceId' => (string) $customer->get_id(),
            'metadata' => array(
                'woo_customer_id' => $customer->get_id(),
                'total_spent' => $ltv,
                'order_count' => $order_count,
                'segment' => $segment,
                'date_created' => $customer->get_date_created() ? $customer->get_date_created()->format('Y-m-d H:i:s') : null,
                'billing_country' => $customer->get_billing_country(),
                'billing_city' => $customer->get_billing_city(),
            ),
        );

        $result = veil_mail()->api->add_to_audience($audience_id, $subscriber_data);

        if (is_wp_error($result)) {
            error_log('Veil Mail WooCommerce sync error: ' . $result->get_error_message());
        }

        return $result;
    }

    /**
     * Send order confirmation email
     */
    public function send_order_confirmation($order_id, $order = null) {
        if (!veil_mail()->get_option('woo_order_confirmation', true)) {
            return;
        }

        if (!$order) {
            $order = wc_get_order($order_id);
        }

        if (!$order) {
            return;
        }

        $template_id = veil_mail()->get_option('woo_template_order_confirmation');

        $email_data = $this->build_order_email($order, 'order_confirmation', $template_id);

        if ($email_data) {
            $result = veil_mail()->api->send_email($email_data);

            if (is_wp_error($result)) {
                $order->add_order_note(
                    sprintf(__('Veil Mail: Failed to send order confirmation - %s', 'veil-mail'), $result->get_error_message())
                );
            } else {
                $order->add_order_note(__('Veil Mail: Order confirmation email sent', 'veil-mail'));
            }
        }
    }

    /**
     * Send order complete email
     */
    public function send_order_complete($order_id, $order = null) {
        if (!veil_mail()->get_option('woo_order_complete', true)) {
            return;
        }

        if (!$order) {
            $order = wc_get_order($order_id);
        }

        if (!$order) {
            return;
        }

        $template_id = veil_mail()->get_option('woo_template_order_complete');

        $email_data = $this->build_order_email($order, 'order_complete', $template_id);

        if ($email_data) {
            $result = veil_mail()->api->send_email($email_data);

            // Schedule review request
            if (!is_wp_error($result) && veil_mail()->get_option('woo_review_request', false)) {
                $delay = veil_mail()->get_option('woo_review_delay', 7) * DAY_IN_SECONDS;
                wp_schedule_single_event(time() + $delay, 'veil_mail_schedule_review_request', array($order_id, $order->get_billing_email()));
            }
        }
    }

    /**
     * Send refund notification
     */
    public function send_refund_notification($order_id, $order = null) {
        if (!veil_mail()->get_option('woo_refund_notification', true)) {
            return;
        }

        if (!$order) {
            $order = wc_get_order($order_id);
        }

        if (!$order) {
            return;
        }

        $template_id = veil_mail()->get_option('woo_template_refund');

        $email_data = $this->build_order_email($order, 'refund', $template_id);

        if ($email_data) {
            veil_mail()->api->send_email($email_data);
        }
    }

    /**
     * Send review request email
     */
    public function send_review_request($order_id, $email) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $template_id = veil_mail()->get_option('woo_template_review_request');

        $products = array();
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $products[] = array(
                    'name' => $product->get_name(),
                    'url' => $product->get_permalink(),
                    'image' => wp_get_attachment_url($product->get_image_id()),
                );
            }
        }

        $email_data = array(
            'to' => array($email),
            'from' => veil_mail()->get_option('from_email', get_option('admin_email')),
            'fromName' => veil_mail()->get_option('from_name', get_option('blogname')),
            'subject' => sprintf(__('How was your order from %s?', 'veil-mail'), get_option('blogname')),
        );

        if ($template_id) {
            $email_data['templateId'] = $template_id;
            $email_data['templateData'] = array(
                'customer_name' => $order->get_billing_first_name(),
                'order_number' => $order->get_order_number(),
                'products' => $products,
                'shop_name' => get_option('blogname'),
                'shop_url' => get_option('siteurl'),
            );
        } else {
            $email_data['html'] = $this->get_review_request_html($order, $products);
            $email_data['text'] = $this->get_review_request_text($order, $products);
        }

        veil_mail()->api->send_email($email_data);
    }

    /**
     * Build order email data
     */
    private function build_order_email($order, $type, $template_id = null) {
        $email_data = array(
            'to' => array($order->get_billing_email()),
            'from' => veil_mail()->get_option('from_email', get_option('admin_email')),
            'fromName' => veil_mail()->get_option('from_name', get_option('blogname')),
        );

        // Build order items
        $items = array();
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $items[] = array(
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'price' => wc_price($item->get_total()),
                'image' => $product ? wp_get_attachment_url($product->get_image_id()) : null,
            );
        }

        $template_data = array(
            'order_number' => $order->get_order_number(),
            'order_date' => $order->get_date_created()->format(get_option('date_format')),
            'customer_name' => $order->get_billing_first_name(),
            'customer_full_name' => $order->get_formatted_billing_full_name(),
            'items' => $items,
            'subtotal' => $order->get_subtotal_to_display(),
            'shipping_total' => $order->get_shipping_total(),
            'total' => $order->get_formatted_order_total(),
            'payment_method' => $order->get_payment_method_title(),
            'shipping_address' => $order->get_formatted_shipping_address(),
            'billing_address' => $order->get_formatted_billing_address(),
            'shop_name' => get_option('blogname'),
            'shop_url' => get_option('siteurl'),
        );

        // Set subject based on type
        switch ($type) {
            case 'order_confirmation':
                $email_data['subject'] = sprintf(__('Order #%s confirmed', 'veil-mail'), $order->get_order_number());
                break;
            case 'order_complete':
                $email_data['subject'] = sprintf(__('Your order #%s is complete', 'veil-mail'), $order->get_order_number());
                break;
            case 'refund':
                $email_data['subject'] = sprintf(__('Refund for order #%s', 'veil-mail'), $order->get_order_number());
                $template_data['refund_amount'] = $order->get_total_refunded();
                break;
        }

        if ($template_id) {
            $email_data['templateId'] = $template_id;
            $email_data['templateData'] = $template_data;
        } else {
            // Use default HTML template
            $email_data['html'] = $this->get_default_order_html($order, $type, $template_data);
            $email_data['text'] = $this->get_default_order_text($order, $type, $template_data);
        }

        return $email_data;
    }

    /**
     * Get default order HTML template
     */
    private function get_default_order_html($order, $type, $data) {
        $title = '';
        $message = '';

        switch ($type) {
            case 'order_confirmation':
                $title = __('Thank you for your order!', 'veil-mail');
                $message = sprintf(__('Hi %s, we\'ve received your order and are processing it now.', 'veil-mail'), $data['customer_name']);
                break;
            case 'order_complete':
                $title = __('Your order is complete!', 'veil-mail');
                $message = sprintf(__('Hi %s, your order has been completed and is on its way!', 'veil-mail'), $data['customer_name']);
                break;
            case 'refund':
                $title = __('Your refund has been processed', 'veil-mail');
                $message = sprintf(__('Hi %s, we\'ve processed a refund for your order.', 'veil-mail'), $data['customer_name']);
                break;
        }

        $items_html = '';
        foreach ($data['items'] as $item) {
            $items_html .= sprintf(
                '<tr>
                    <td style="padding: 12px; border-bottom: 1px solid #eee;">%s</td>
                    <td style="padding: 12px; border-bottom: 1px solid #eee; text-align: center;">%d</td>
                    <td style="padding: 12px; border-bottom: 1px solid #eee; text-align: right;">%s</td>
                </tr>',
                esc_html($item['name']),
                $item['quantity'],
                $item['price']
            );
        }

        return sprintf(
            '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
            </head>
            <body style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; padding: 20px; background: #f5f5f5;">
                <div style="max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                    <div style="background: #6366f1; padding: 32px; text-align: center;">
                        <h1 style="color: white; margin: 0; font-size: 24px;">%s</h1>
                    </div>
                    <div style="padding: 32px;">
                        <p style="color: #666; font-size: 16px; line-height: 1.6;">%s</p>
                        <div style="background: #f9fafb; border-radius: 8px; padding: 20px; margin: 24px 0;">
                            <p style="margin: 0 0 8px; color: #666; font-size: 14px;">Order Number</p>
                            <p style="margin: 0; color: #1a1a1a; font-size: 20px; font-weight: 600;">#%s</p>
                        </div>
                        <table style="width: 100%%; border-collapse: collapse;">
                            <thead>
                                <tr style="background: #f9fafb;">
                                    <th style="padding: 12px; text-align: left;">Item</th>
                                    <th style="padding: 12px; text-align: center;">Qty</th>
                                    <th style="padding: 12px; text-align: right;">Price</th>
                                </tr>
                            </thead>
                            <tbody>%s</tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2" style="padding: 12px; text-align: right; font-weight: 600;">Total:</td>
                                    <td style="padding: 12px; text-align: right; font-weight: 600; font-size: 18px;">%s</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div style="background: #f9fafb; padding: 24px; text-align: center; border-top: 1px solid #eee;">
                        <p style="color: #999; font-size: 14px; margin: 0;">Powered by <a href="https://veilmail.xyz" style="color: #6366f1;">Veil Mail</a></p>
                    </div>
                </div>
            </body>
            </html>',
            esc_html($title),
            esc_html($message),
            esc_html($data['order_number']),
            $items_html,
            $data['total']
        );
    }

    /**
     * Get default order text template
     */
    private function get_default_order_text($order, $type, $data) {
        $title = '';

        switch ($type) {
            case 'order_confirmation':
                $title = __('Thank you for your order!', 'veil-mail');
                break;
            case 'order_complete':
                $title = __('Your order is complete!', 'veil-mail');
                break;
            case 'refund':
                $title = __('Your refund has been processed', 'veil-mail');
                break;
        }

        $items_text = '';
        foreach ($data['items'] as $item) {
            $items_text .= sprintf("- %s x%d - %s\n", $item['name'], $item['quantity'], $item['price']);
        }

        return sprintf(
            "%s\n\nHi %s,\n\nOrder Number: #%s\n\nItems:\n%s\nTotal: %s\n\nThank you for shopping with %s!",
            $title,
            $data['customer_name'],
            $data['order_number'],
            $items_text,
            $data['total'],
            $data['shop_name']
        );
    }

    /**
     * Get review request HTML
     */
    private function get_review_request_html($order, $products) {
        $products_html = '';
        foreach ($products as $product) {
            $products_html .= sprintf(
                '<div style="text-align: center; margin: 20px 0;">
                    <a href="%s" style="color: #6366f1; text-decoration: none;">
                        %s
                        <p style="margin: 10px 0 0;">%s</p>
                    </a>
                </div>',
                esc_url($product['url']),
                $product['image'] ? '<img src="' . esc_url($product['image']) . '" alt="" style="max-width: 150px; border-radius: 8px;">' : '',
                esc_html($product['name'])
            );
        }

        return sprintf(
            '<!DOCTYPE html>
            <html>
            <body style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; padding: 20px; background: #f5f5f5;">
                <div style="max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; padding: 40px;">
                    <h1 style="text-align: center; color: #1a1a1a;">%s</h1>
                    <p style="color: #666; text-align: center; line-height: 1.6;">
                        Hi %s, we hope you\'re enjoying your recent purchase! We\'d love to hear what you think.
                    </p>
                    %s
                    <div style="text-align: center; margin-top: 30px;">
                        <a href="%s" style="display: inline-block; background: #6366f1; color: white; padding: 14px 28px; border-radius: 6px; text-decoration: none; font-weight: 500;">
                            Leave a Review
                        </a>
                    </div>
                </div>
            </body>
            </html>',
            sprintf(__('How was your order from %s?', 'veil-mail'), get_option('blogname')),
            esc_html($order->get_billing_first_name()),
            $products_html,
            esc_url(get_option('siteurl'))
        );
    }

    /**
     * Get review request text
     */
    private function get_review_request_text($order, $products) {
        $products_text = '';
        foreach ($products as $product) {
            $products_text .= sprintf("- %s: %s\n", $product['name'], $product['url']);
        }

        return sprintf(
            "How was your order from %s?\n\nHi %s,\n\nWe hope you're enjoying your recent purchase! We'd love to hear what you think.\n\nYour products:\n%s\nLeave a review at: %s\n\nThank you!",
            get_option('blogname'),
            $order->get_billing_first_name(),
            $products_text,
            get_option('siteurl')
        );
    }

    /**
     * Track cart for abandoned cart emails
     */
    public function track_cart() {
        if (!veil_mail()->get_option('woo_abandoned_cart', false)) {
            return;
        }

        if (!is_user_logged_in() && !isset($_COOKIE['veil_mail_cart_email'])) {
            return;
        }

        $cart = WC()->cart;

        if ($cart->is_empty()) {
            $this->clear_cart_tracking();
            return;
        }

        $email = '';
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            $email = $user->user_email;
        } elseif (isset($_COOKIE['veil_mail_cart_email'])) {
            $email = sanitize_email($_COOKIE['veil_mail_cart_email']);
        }

        if (empty($email)) {
            return;
        }

        // Store cart data in transient
        $cart_data = array(
            'email' => $email,
            'items' => array(),
            'total' => $cart->get_cart_contents_total(),
            'updated_at' => time(),
        );

        foreach ($cart->get_cart() as $item) {
            $product = $item['data'];
            $cart_data['items'][] = array(
                'name' => $product->get_name(),
                'quantity' => $item['quantity'],
                'price' => $product->get_price(),
                'url' => $product->get_permalink(),
                'image' => wp_get_attachment_url($product->get_image_id()),
            );
        }

        $cart_key = 'veil_mail_cart_' . md5($email);
        set_transient($cart_key, $cart_data, 72 * HOUR_IN_SECONDS);

        // Schedule abandoned cart email
        $delay = veil_mail()->get_option('woo_abandoned_delay', 24) * HOUR_IN_SECONDS;
        wp_schedule_single_event(time() + $delay, 'veil_mail_abandoned_cart_check', array($email));
    }

    /**
     * Clear abandoned cart when order is placed
     */
    public function clear_abandoned_cart($order_id) {
        $order = wc_get_order($order_id);
        if ($order) {
            $cart_key = 'veil_mail_cart_' . md5($order->get_billing_email());
            delete_transient($cart_key);
        }
    }

    /**
     * Clear cart tracking
     */
    private function clear_cart_tracking() {
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            $cart_key = 'veil_mail_cart_' . md5($user->user_email);
            delete_transient($cart_key);
        }
    }

    /**
     * Capture email from checkout for guest users
     * This allows abandoned cart emails for guests who enter their email
     */
    public function capture_checkout_email($posted_data) {
        if (is_user_logged_in()) {
            return;
        }

        parse_str($posted_data, $data);

        if (!empty($data['billing_email']) && is_email($data['billing_email'])) {
            $email = sanitize_email($data['billing_email']);
            // Set cookie for 72 hours to track this guest's cart
            setcookie('veil_mail_cart_email', $email, time() + (72 * HOUR_IN_SECONDS), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
            $_COOKIE['veil_mail_cart_email'] = $email;

            // Trigger cart tracking with the captured email
            $this->track_cart();
        }
    }

    /**
     * Send abandoned cart email
     * This is triggered by the scheduled event
     */
    public function send_abandoned_cart_email($email) {
        if (!veil_mail()->get_option('woo_abandoned_cart', false)) {
            return;
        }

        // Get the cart data from transient
        $cart_key = 'veil_mail_cart_' . md5($email);
        $cart_data = get_transient($cart_key);

        if (empty($cart_data) || empty($cart_data['items'])) {
            // Cart was cleared or checkout completed
            return;
        }

        // Check if cart is still abandoned (not updated recently - user might be active)
        $abandonment_threshold = veil_mail()->get_option('woo_abandoned_delay', 24) * HOUR_IN_SECONDS;
        $time_since_update = time() - $cart_data['updated_at'];

        if ($time_since_update < ($abandonment_threshold - HOUR_IN_SECONDS)) {
            // Cart was updated after scheduling, reschedule
            wp_schedule_single_event(
                $cart_data['updated_at'] + $abandonment_threshold,
                'veil_mail_abandoned_cart_check',
                array($email)
            );
            return;
        }

        // Check if we already sent an abandoned cart email for this cart
        $sent_key = 'veil_mail_abandoned_sent_' . md5($email);
        $last_sent = get_transient($sent_key);

        if ($last_sent && $last_sent >= $cart_data['updated_at']) {
            // Already sent for this cart state
            return;
        }

        // Build recovery URL with tracking
        $recovery_token = wp_generate_password(32, false);
        $recovery_key = 'veil_mail_recovery_' . $recovery_token;
        set_transient($recovery_key, array(
            'email' => $email,
            'cart_data' => $cart_data,
            'created_at' => time(),
        ), 7 * DAY_IN_SECONDS);

        $recovery_url = add_query_arg(array(
            'veil_recover_cart' => $recovery_token,
        ), wc_get_cart_url());

        // Get template if configured
        $template_id = veil_mail()->get_option('woo_template_abandoned_cart');

        $email_data = array(
            'to' => array($email),
            'from' => veil_mail()->get_option('from_email', get_option('admin_email')),
            'fromName' => veil_mail()->get_option('from_name', get_option('blogname')),
            'subject' => sprintf(__('You left something behind at %s', 'veil-mail'), get_option('blogname')),
            'tags' => array('abandoned-cart', 'woocommerce'),
            'metadata' => array(
                'type' => 'abandoned_cart',
                'cart_total' => $cart_data['total'],
                'item_count' => count($cart_data['items']),
            ),
        );

        if ($template_id) {
            $email_data['templateId'] = $template_id;
            $email_data['templateData'] = array(
                'items' => $cart_data['items'],
                'total' => wc_price($cart_data['total']),
                'recovery_url' => $recovery_url,
                'shop_name' => get_option('blogname'),
                'shop_url' => get_option('siteurl'),
            );
        } else {
            $email_data['html'] = $this->get_abandoned_cart_html($cart_data, $recovery_url);
            $email_data['text'] = $this->get_abandoned_cart_text($cart_data, $recovery_url);
        }

        $result = veil_mail()->api->send_email($email_data);

        if (!is_wp_error($result)) {
            // Mark as sent to prevent duplicates
            set_transient($sent_key, time(), 7 * DAY_IN_SECONDS);

            // Log the abandoned cart email
            do_action('veil_mail_abandoned_cart_sent', $email, $cart_data);
        } else {
            error_log('Veil Mail: Failed to send abandoned cart email - ' . $result->get_error_message());
        }

        // Clean up the cart transient after sending
        delete_transient($cart_key);
    }

    /**
     * Track cart recovery when an order is placed
     */
    public function track_cart_recovery($order_id, $posted_data, $order) {
        // Check if this was a recovered cart
        if (isset($_GET['veil_recover_cart'])) {
            $recovery_token = sanitize_text_field($_GET['veil_recover_cart']);
            $recovery_key = 'veil_mail_recovery_' . $recovery_token;
            $recovery_data = get_transient($recovery_key);

            if ($recovery_data) {
                // Log the recovery
                $order->add_order_note(__('Order placed from abandoned cart recovery email (Veil Mail)', 'veil-mail'));
                $order->update_meta_data('_veil_mail_recovered_cart', 'yes');
                $order->update_meta_data('_veil_mail_recovery_token', $recovery_token);
                $order->save();

                // Track recovery in Veil Mail
                do_action('veil_mail_cart_recovered', $order_id, $recovery_data);

                // Clean up
                delete_transient($recovery_key);
            }
        }
    }

    /**
     * Get abandoned cart HTML template
     */
    private function get_abandoned_cart_html($cart_data, $recovery_url) {
        $items_html = '';
        foreach ($cart_data['items'] as $item) {
            $image_html = '';
            if (!empty($item['image'])) {
                $image_html = sprintf(
                    '<img src="%s" alt="%s" style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px;">',
                    esc_url($item['image']),
                    esc_attr($item['name'])
                );
            } else {
                $image_html = '<div style="width: 80px; height: 80px; background: #f3f4f6; border-radius: 8px;"></div>';
            }

            $items_html .= sprintf(
                '<tr>
                    <td style="padding: 16px; border-bottom: 1px solid #e5e7eb;">
                        <div style="display: flex; align-items: center; gap: 16px;">
                            %s
                            <div>
                                <p style="margin: 0; font-weight: 500; color: #1f2937;">%s</p>
                                <p style="margin: 4px 0 0; color: #6b7280; font-size: 14px;">Qty: %d</p>
                            </div>
                        </div>
                    </td>
                    <td style="padding: 16px; border-bottom: 1px solid #e5e7eb; text-align: right; font-weight: 500;">%s</td>
                </tr>',
                $image_html,
                esc_html($item['name']),
                intval($item['quantity']),
                wc_price($item['price'] * $item['quantity'])
            );
        }

        return sprintf(
            '<!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>%s</title>
            </head>
            <body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, \'Helvetica Neue\', Arial, sans-serif; background-color: #f9fafb;">
                <div style="max-width: 600px; margin: 0 auto; padding: 40px 20px;">
                    <div style="background: white; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);">
                        <!-- Header -->
                        <div style="background: linear-gradient(135deg, #6366f1 0%%, #8b5cf6 100%%); padding: 40px; text-align: center;">
                            <h1 style="color: white; margin: 0; font-size: 28px; font-weight: 600;">Did you forget something?</h1>
                            <p style="color: rgba(255,255,255,0.9); margin: 12px 0 0; font-size: 16px;">Your cart is waiting for you</p>
                        </div>

                        <!-- Content -->
                        <div style="padding: 32px;">
                            <p style="color: #4b5563; font-size: 16px; line-height: 1.6; margin: 0 0 24px;">
                                We noticed you left some items in your cart. Don\'t worry, we\'ve saved them for you!
                            </p>

                            <!-- Cart Items -->
                            <table style="width: 100%%; border-collapse: collapse; margin-bottom: 24px;">
                                <tbody>
                                    %s
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td style="padding: 16px; font-weight: 600; font-size: 18px;">Total</td>
                                        <td style="padding: 16px; text-align: right; font-weight: 600; font-size: 18px; color: #6366f1;">%s</td>
                                    </tr>
                                </tfoot>
                            </table>

                            <!-- CTA Button -->
                            <div style="text-align: center; margin: 32px 0;">
                                <a href="%s" style="display: inline-block; background: linear-gradient(135deg, #6366f1 0%%, #8b5cf6 100%%); color: white; padding: 16px 48px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 16px; box-shadow: 0 4px 14px 0 rgba(99, 102, 241, 0.4);">
                                    Complete Your Order
                                </a>
                            </div>

                            <p style="color: #9ca3af; font-size: 14px; text-align: center; margin: 24px 0 0;">
                                Items in your cart are not reserved and may sell out.
                            </p>
                        </div>

                        <!-- Footer -->
                        <div style="background: #f9fafb; padding: 24px; text-align: center; border-top: 1px solid #e5e7eb;">
                            <p style="color: #6b7280; font-size: 14px; margin: 0;">
                                %s
                            </p>
                            <p style="color: #9ca3af; font-size: 12px; margin: 12px 0 0;">
                                Powered by <a href="https://veilmail.xyz" style="color: #6366f1; text-decoration: none;">Veil Mail</a>
                            </p>
                        </div>
                    </div>
                </div>
            </body>
            </html>',
            sprintf(__('You left something behind at %s', 'veil-mail'), esc_html(get_option('blogname'))),
            $items_html,
            wc_price($cart_data['total']),
            esc_url($recovery_url),
            esc_html(get_option('blogname'))
        );
    }

    /**
     * Get abandoned cart text template
     */
    private function get_abandoned_cart_text($cart_data, $recovery_url) {
        $items_text = '';
        foreach ($cart_data['items'] as $item) {
            $items_text .= sprintf(
                "- %s (Qty: %d) - %s\n",
                $item['name'],
                $item['quantity'],
                wc_price($item['price'] * $item['quantity'])
            );
        }

        return sprintf(
            "Did you forget something?\n\n" .
            "We noticed you left some items in your cart at %s. Don't worry, we've saved them for you!\n\n" .
            "Your Cart:\n%s\n" .
            "Total: %s\n\n" .
            "Complete your order here:\n%s\n\n" .
            "Items in your cart are not reserved and may sell out.\n\n" .
            "Thanks,\n%s",
            get_option('blogname'),
            $items_text,
            wc_price($cart_data['total']),
            $recovery_url,
            get_option('blogname')
        );
    }

    /**
     * Add WooCommerce settings tab
     */
    public function add_settings_tab($tabs) {
        $tabs['woocommerce'] = __('WooCommerce', 'veil-mail');
        return $tabs;
    }

    /**
     * Render WooCommerce settings tab
     */
    public function render_settings_tab() {
        include VEIL_MAIL_PLUGIN_DIR . 'templates/admin/woocommerce-settings.php';
    }
}

// Initialize WooCommerce integration
add_action('plugins_loaded', function() {
    if (class_exists('WooCommerce')) {
        new VeilMail_WooCommerce();
    }
}, 20);
