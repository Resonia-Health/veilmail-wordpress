<?php
/**
 * Veil Mail Form Integrations
 *
 * Integrates with popular WordPress form plugins
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Forms Integration Class
 */
class VeilMail_Forms {

    /**
     * Constructor
     */
    public function __construct() {
        // Contact Form 7
        add_action('wpcf7_submit', array($this, 'handle_cf7_submission'), 10, 2);

        // WPForms
        add_action('wpforms_process_complete', array($this, 'handle_wpforms_submission'), 10, 4);

        // Gravity Forms
        add_action('gform_after_submission', array($this, 'handle_gravityforms_submission'), 10, 2);

        // Forminator
        add_action('forminator_form_after_save_entry', array($this, 'handle_forminator_submission'), 10, 2);

        // Elementor Forms
        add_action('elementor_pro/forms/new_record', array($this, 'handle_elementor_submission'), 10, 2);
    }

    /**
     * Handle Contact Form 7 submission
     */
    public function handle_cf7_submission($contact_form, $result) {
        if ($result['status'] !== 'mail_sent') {
            return;
        }

        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }

        $posted_data = $submission->get_posted_data();

        // Look for email field
        $email = $this->find_email_in_data($posted_data);
        if (!$email) {
            return;
        }

        // Get subscriber data
        $subscriber_data = $this->extract_subscriber_data($posted_data);
        $subscriber_data['email'] = $email;
        $subscriber_data['source'] = 'contact_form_7';
        $subscriber_data['sourceId'] = $contact_form->id();

        $this->sync_subscriber($subscriber_data);
    }

    /**
     * Handle WPForms submission
     */
    public function handle_wpforms_submission($fields, $entry, $form_data, $entry_id) {
        // Look for email field
        $email = null;
        foreach ($fields as $field) {
            if ($field['type'] === 'email' && !empty($field['value'])) {
                $email = $field['value'];
                break;
            }
        }

        if (!$email) {
            return;
        }

        // Build subscriber data
        $subscriber_data = array(
            'email' => $email,
            'source' => 'wpforms',
            'sourceId' => $form_data['id'],
        );

        // Look for name field
        foreach ($fields as $field) {
            if ($field['type'] === 'name' && !empty($field['value'])) {
                $subscriber_data['firstName'] = $field['first'] ?? '';
                $subscriber_data['lastName'] = $field['last'] ?? '';
                break;
            }
        }

        $this->sync_subscriber($subscriber_data);
    }

    /**
     * Handle Gravity Forms submission
     */
    public function handle_gravityforms_submission($entry, $form) {
        // Find email field
        $email = null;
        foreach ($form['fields'] as $field) {
            if ($field->type === 'email') {
                $email = rgar($entry, $field->id);
                if (!empty($email)) {
                    break;
                }
            }
        }

        if (!$email) {
            return;
        }

        // Build subscriber data
        $subscriber_data = array(
            'email' => $email,
            'source' => 'gravity_forms',
            'sourceId' => $form['id'],
        );

        // Look for name field
        foreach ($form['fields'] as $field) {
            if ($field->type === 'name') {
                $subscriber_data['firstName'] = rgar($entry, $field->id . '.3') ?: '';
                $subscriber_data['lastName'] = rgar($entry, $field->id . '.6') ?: '';
                break;
            }
        }

        $this->sync_subscriber($subscriber_data);
    }

    /**
     * Handle Forminator submission
     */
    public function handle_forminator_submission($form_id, $entry) {
        $entry_data = $entry->get_entry_data();

        // Look for email field
        $email = $this->find_email_in_data($entry_data);
        if (!$email) {
            return;
        }

        $subscriber_data = $this->extract_subscriber_data($entry_data);
        $subscriber_data['email'] = $email;
        $subscriber_data['source'] = 'forminator';
        $subscriber_data['sourceId'] = $form_id;

        $this->sync_subscriber($subscriber_data);
    }

    /**
     * Handle Elementor Forms submission
     */
    public function handle_elementor_submission($record, $ajax_handler) {
        $raw_fields = $record->get('fields');
        $fields = array();

        foreach ($raw_fields as $id => $field) {
            $fields[$id] = $field['value'];
        }

        // Look for email field
        $email = $this->find_email_in_data($fields);
        if (!$email) {
            return;
        }

        $subscriber_data = $this->extract_subscriber_data($fields);
        $subscriber_data['email'] = $email;
        $subscriber_data['source'] = 'elementor';
        $subscriber_data['sourceId'] = $record->get('form_settings')['id'] ?? '';

        $this->sync_subscriber($subscriber_data);
    }

    /**
     * Find email in form data
     */
    private function find_email_in_data($data) {
        // Common email field names
        $email_keys = array(
            'email', 'your-email', 'Email', 'EMAIL', 'e-mail',
            'email-address', 'email_address', 'emailaddress',
            'user_email', 'user-email', 'contact_email', 'contact-email',
        );

        foreach ($email_keys as $key) {
            if (isset($data[$key]) && is_email($data[$key])) {
                return sanitize_email($data[$key]);
            }
        }

        // Search all fields for email pattern
        foreach ($data as $value) {
            if (is_string($value) && is_email($value)) {
                return sanitize_email($value);
            }
        }

        return null;
    }

    /**
     * Extract subscriber data from form
     */
    private function extract_subscriber_data($data) {
        $subscriber = array();

        // Name fields
        $name_keys = array('name', 'your-name', 'Name', 'NAME', 'full_name', 'fullname');
        $first_keys = array('first_name', 'first-name', 'firstName', 'fname');
        $last_keys = array('last_name', 'last-name', 'lastName', 'lname');

        foreach ($first_keys as $key) {
            if (isset($data[$key]) && !empty($data[$key])) {
                $subscriber['firstName'] = sanitize_text_field($data[$key]);
                break;
            }
        }

        foreach ($last_keys as $key) {
            if (isset($data[$key]) && !empty($data[$key])) {
                $subscriber['lastName'] = sanitize_text_field($data[$key]);
                break;
            }
        }

        // If we have a full name but no first/last
        if (empty($subscriber['firstName'])) {
            foreach ($name_keys as $key) {
                if (isset($data[$key]) && !empty($data[$key])) {
                    $parts = explode(' ', $data[$key], 2);
                    $subscriber['firstName'] = sanitize_text_field($parts[0]);
                    if (isset($parts[1])) {
                        $subscriber['lastName'] = sanitize_text_field($parts[1]);
                    }
                    break;
                }
            }
        }

        return $subscriber;
    }

    /**
     * Sync subscriber to Veil Mail
     */
    private function sync_subscriber($data) {
        if (empty($data['email'])) {
            return;
        }

        $audience_id = veil_mail()->get_option('default_audience');

        // Add metadata
        $data['metadata'] = array(
            'wordpress_site' => get_option('siteurl'),
            'synced_at' => current_time('mysql'),
        );

        if (!empty($audience_id)) {
            $result = veil_mail()->api->add_to_audience($audience_id, $data);
        } else {
            $result = veil_mail()->api->create_subscriber($data);
        }

        if (is_wp_error($result)) {
            error_log('Veil Mail form sync error: ' . $result->get_error_message());
        }

        /**
         * Fires after a subscriber is synced from a form
         *
         * @param array $data Subscriber data
         * @param array|WP_Error $result API result
         */
        do_action('veil_mail_form_subscriber_synced', $data, $result);

        return $result;
    }
}
