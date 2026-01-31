<?php
/**
 * Veil Mail Handler
 *
 * Replaces WordPress wp_mail() function with Veil Mail API
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Mail Handler Class
 */
class VeilMail_Mail {

    /**
     * Constructor
     */
    public function __construct() {
        // Only replace wp_mail if enabled and configured
        if (veil_mail()->get_option('enable_wp_mail') && veil_mail()->is_configured()) {
            add_filter('pre_wp_mail', array($this, 'intercept_wp_mail'), 10, 2);
        }

        // Add email logging hooks
        if (veil_mail()->get_option('log_emails')) {
            add_action('veil_mail_email_sent', array($this, 'log_email'), 10, 3);
        }
    }

    /**
     * Intercept wp_mail and send via Veil Mail
     *
     * @param null $return Short-circuit return value
     * @param array $atts Email attributes
     * @return bool|null
     */
    public function intercept_wp_mail($return, $atts) {
        // Parse email attributes
        $to = $atts['to'];
        $subject = $atts['subject'];
        $message = $atts['message'];
        $headers = $atts['headers'] ?? array();
        $attachments = $atts['attachments'] ?? array();

        // Normalize recipients
        if (!is_array($to)) {
            $to = explode(',', $to);
        }
        $to = array_map('trim', $to);
        $to = array_filter($to);

        // Parse headers
        $parsed_headers = $this->parse_headers($headers);

        // Determine content type
        $content_type = isset($parsed_headers['content-type'])
            ? $parsed_headers['content-type']
            : 'text/plain';

        $is_html = stripos($content_type, 'text/html') !== false;

        // Get from email and name
        $from_email = isset($parsed_headers['from'])
            ? $this->extract_email($parsed_headers['from'])
            : veil_mail()->get_option('from_email', get_option('admin_email'));

        $from_name = isset($parsed_headers['from'])
            ? $this->extract_name($parsed_headers['from'])
            : veil_mail()->get_option('from_name', get_option('blogname'));

        // Build email data
        $email_data = array(
            'from' => $from_email,
            'fromName' => $from_name,
            'to' => $to,
            'subject' => $subject,
        );

        // Set content
        if ($is_html) {
            $email_data['html'] = $message;
            // Generate text version
            $email_data['text'] = wp_strip_all_tags($message);
        } else {
            $email_data['text'] = $message;
        }

        // Handle reply-to
        if (isset($parsed_headers['reply-to'])) {
            $email_data['replyTo'] = $this->extract_email($parsed_headers['reply-to']);
        }

        // Handle CC
        if (isset($parsed_headers['cc'])) {
            $cc = is_array($parsed_headers['cc']) ? $parsed_headers['cc'] : array($parsed_headers['cc']);
            $email_data['cc'] = array_map(array($this, 'extract_email'), $cc);
        }

        // Handle BCC
        if (isset($parsed_headers['bcc'])) {
            $bcc = is_array($parsed_headers['bcc']) ? $parsed_headers['bcc'] : array($parsed_headers['bcc']);
            $email_data['bcc'] = array_map(array($this, 'extract_email'), $bcc);
        }

        // Handle attachments
        if (!empty($attachments)) {
            $processed_attachments = $this->process_attachments($attachments);
            if (!empty($processed_attachments)) {
                $email_data['attachments'] = $processed_attachments;
            }
        }

        // Send via API
        $result = veil_mail()->api->send_email($email_data);

        if (is_wp_error($result)) {
            // Log the error
            error_log('Veil Mail Error: ' . $result->get_error_message());

            /**
             * Fires when an email fails to send
             *
             * @param WP_Error $result Error object
             * @param array $email_data Email data that failed
             */
            do_action('veil_mail_email_failed', $result, $email_data);

            // Return null to let WordPress try default mail
            if (apply_filters('veil_mail_fallback_to_wp_mail', false)) {
                return null;
            }

            return false;
        }

        // Email sent successfully
        $email_id = isset($result['id']) ? $result['id'] : null;

        /**
         * Fires when an email is sent successfully
         *
         * @param string $email_id Veil Mail email ID
         * @param array $result API response
         * @param array $email_data Email data
         */
        do_action('veil_mail_email_sent', $email_id, $result, $email_data);

        return true;
    }

    /**
     * Parse email headers
     *
     * @param string|array $headers Headers
     * @return array Parsed headers
     */
    private function parse_headers($headers) {
        if (!is_array($headers)) {
            $headers = explode("\n", str_replace("\r\n", "\n", $headers));
        }

        $parsed = array();

        foreach ($headers as $header) {
            if (strpos($header, ':') === false) {
                continue;
            }

            list($name, $value) = explode(':', $header, 2);
            $name = strtolower(trim($name));
            $value = trim($value);

            // Handle multiple values for CC/BCC
            if (in_array($name, array('cc', 'bcc'))) {
                if (!isset($parsed[$name])) {
                    $parsed[$name] = array();
                }
                $parsed[$name][] = $value;
            } else {
                $parsed[$name] = $value;
            }
        }

        return $parsed;
    }

    /**
     * Extract email from formatted string
     *
     * @param string $string Email string like "Name <email@example.com>"
     * @return string Email address
     */
    private function extract_email($string) {
        if (preg_match('/<(.+?)>/', $string, $matches)) {
            return trim($matches[1]);
        }
        return trim($string);
    }

    /**
     * Extract name from formatted string
     *
     * @param string $string Email string like "Name <email@example.com>"
     * @return string Name
     */
    private function extract_name($string) {
        if (preg_match('/^(.+?)\s*</', $string, $matches)) {
            return trim($matches[1], ' "\'');
        }
        return '';
    }

    /**
     * Process attachments for API
     *
     * @param array $attachments Array of file paths
     * @return array Processed attachments for API
     */
    private function process_attachments($attachments) {
        if (!is_array($attachments)) {
            $attachments = array($attachments);
        }

        $processed = array();
        $max_size = 10 * 1024 * 1024; // 10MB max per attachment
        $total_size = 0;
        $max_total = 25 * 1024 * 1024; // 25MB total

        foreach ($attachments as $attachment) {
            // Skip if not a valid file path
            if (!is_string($attachment) || !file_exists($attachment)) {
                continue;
            }

            // Check file size
            $file_size = filesize($attachment);
            if ($file_size > $max_size) {
                error_log('Veil Mail: Attachment too large - ' . $attachment);
                continue;
            }

            // Check total size
            $total_size += $file_size;
            if ($total_size > $max_total) {
                error_log('Veil Mail: Total attachment size exceeded limit');
                break;
            }

            // Get file info
            $filename = basename($attachment);
            $mime_type = $this->get_mime_type($attachment);

            // Read and encode file
            $content = file_get_contents($attachment);
            if ($content === false) {
                error_log('Veil Mail: Could not read attachment - ' . $attachment);
                continue;
            }

            $processed[] = array(
                'filename' => $filename,
                'content' => base64_encode($content),
                'contentType' => $mime_type,
            );
        }

        return $processed;
    }

    /**
     * Get MIME type for file
     *
     * @param string $file_path File path
     * @return string MIME type
     */
    private function get_mime_type($file_path) {
        // Try WordPress function first
        $mime = wp_check_filetype(basename($file_path));
        if (!empty($mime['type'])) {
            return $mime['type'];
        }

        // Fallback to finfo
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file_path);
            finfo_close($finfo);
            if ($mime) {
                return $mime;
            }
        }

        // Default fallback
        return 'application/octet-stream';
    }

    /**
     * Log email to database
     *
     * @param string $email_id Email ID
     * @param array $result API result
     * @param array $email_data Email data
     */
    public function log_email($email_id, $result, $email_data) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'veil_mail_log';

        $to = is_array($email_data['to']) ? implode(', ', $email_data['to']) : $email_data['to'];

        $wpdb->insert(
            $table_name,
            array(
                'email_id' => $email_id,
                'to_email' => $to,
                'subject' => $email_data['subject'],
                'status' => 'sent',
                'response' => wp_json_encode($result),
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
    }

    /**
     * Send email directly (bypassing wp_mail)
     *
     * @param array $email_data Email data
     * @return array|WP_Error Result
     */
    public function send($email_data) {
        // Set defaults
        $defaults = array(
            'from' => veil_mail()->get_option('from_email', get_option('admin_email')),
            'fromName' => veil_mail()->get_option('from_name', get_option('blogname')),
        );

        $email_data = wp_parse_args($email_data, $defaults);

        // Normalize to array
        if (isset($email_data['to']) && !is_array($email_data['to'])) {
            $email_data['to'] = array($email_data['to']);
        }

        return veil_mail()->api->send_email($email_data);
    }
}

/**
 * Helper function to send email via Veil Mail
 *
 * @param array $args Email arguments
 * @return bool|WP_Error True on success, WP_Error on failure
 */
function veil_mail_send($args) {
    return veil_mail()->mail->send($args);
}
