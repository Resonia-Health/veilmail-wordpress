<?php
/**
 * Veil Mail User Sync
 *
 * Syncs WordPress users to Veil Mail audiences
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * User Sync Class
 */
class VeilMail_Sync {

    /**
     * Constructor
     */
    public function __construct() {
        // Sync new users
        add_action('user_register', array($this, 'sync_new_user'), 10, 1);

        // Sync user updates
        add_action('profile_update', array($this, 'sync_user_update'), 10, 2);

        // Sync user deletion
        add_action('delete_user', array($this, 'handle_user_deletion'), 10, 1);

        // Add bulk sync action
        add_filter('bulk_actions-users', array($this, 'add_bulk_action'));
        add_filter('handle_bulk_actions-users', array($this, 'handle_bulk_action'), 10, 3);
        add_action('admin_notices', array($this, 'bulk_action_notice'));
    }

    /**
     * Sync new user to Veil Mail
     */
    public function sync_new_user($user_id) {
        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        $this->sync_user($user);
    }

    /**
     * Sync user update to Veil Mail
     */
    public function sync_user_update($user_id, $old_user_data) {
        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        // Only sync if email or name changed
        if (
            $user->user_email !== $old_user_data->user_email ||
            $user->first_name !== get_user_meta($user_id, 'first_name', true) ||
            $user->last_name !== get_user_meta($user_id, 'last_name', true)
        ) {
            $this->sync_user($user);
        }
    }

    /**
     * Handle user deletion
     */
    public function handle_user_deletion($user_id) {
        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        /**
         * Fires when a user is deleted
         *
         * @param WP_User $user The user being deleted
         */
        do_action('veil_mail_user_deleted', $user);
    }

    /**
     * Sync a single user to Veil Mail
     */
    public function sync_user($user) {
        $audience_id = veil_mail()->get_option('default_audience');

        if (empty($audience_id)) {
            return new WP_Error('no_audience', __('No default audience configured.', 'veil-mail'));
        }

        // Build subscriber data
        $subscriber_data = array(
            'email' => $user->user_email,
            'firstName' => $user->first_name ?: '',
            'lastName' => $user->last_name ?: '',
            'source' => 'wordpress_user',
            'sourceId' => (string) $user->ID,
            'metadata' => array(
                'wordpress_user_id' => $user->ID,
                'wordpress_role' => implode(', ', $user->roles),
                'wordpress_site' => get_option('siteurl'),
                'registered_at' => $user->user_registered,
                'synced_at' => current_time('mysql'),
            ),
        );

        /**
         * Filter subscriber data before syncing
         *
         * @param array $subscriber_data The subscriber data
         * @param WP_User $user The WordPress user
         */
        $subscriber_data = apply_filters('veil_mail_user_subscriber_data', $subscriber_data, $user);

        $result = veil_mail()->api->add_to_audience($audience_id, $subscriber_data);

        if (is_wp_error($result)) {
            error_log('Veil Mail user sync error: ' . $result->get_error_message());
        } else {
            // Store the Veil Mail subscriber ID
            if (isset($result['id'])) {
                update_user_meta($user->ID, '_veil_mail_subscriber_id', $result['id']);
            }
        }

        /**
         * Fires after a user is synced
         *
         * @param WP_User $user The WordPress user
         * @param array $subscriber_data The subscriber data
         * @param array|WP_Error $result The API result
         */
        do_action('veil_mail_user_synced', $user, $subscriber_data, $result);

        return $result;
    }

    /**
     * Add bulk sync action to users table
     */
    public function add_bulk_action($actions) {
        $actions['veil_mail_sync'] = __('Sync to Veil Mail', 'veil-mail');
        return $actions;
    }

    /**
     * Handle bulk sync action
     */
    public function handle_bulk_action($redirect_to, $action, $user_ids) {
        if ($action !== 'veil_mail_sync') {
            return $redirect_to;
        }

        $synced = 0;
        $errors = 0;

        foreach ($user_ids as $user_id) {
            $user = get_userdata($user_id);
            if ($user) {
                $result = $this->sync_user($user);
                if (is_wp_error($result)) {
                    $errors++;
                } else {
                    $synced++;
                }
            }
        }

        return add_query_arg(array(
            'veil_mail_synced' => $synced,
            'veil_mail_errors' => $errors,
        ), $redirect_to);
    }

    /**
     * Display bulk action notice
     */
    public function bulk_action_notice() {
        if (!empty($_GET['veil_mail_synced'])) {
            $synced = intval($_GET['veil_mail_synced']);
            $errors = intval($_GET['veil_mail_errors'] ?? 0);

            if ($synced > 0) {
                printf(
                    '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                    sprintf(
                        _n(
                            '%d user synced to Veil Mail.',
                            '%d users synced to Veil Mail.',
                            $synced,
                            'veil-mail'
                        ),
                        $synced
                    )
                );
            }

            if ($errors > 0) {
                printf(
                    '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
                    sprintf(
                        _n(
                            '%d user failed to sync.',
                            '%d users failed to sync.',
                            $errors,
                            'veil-mail'
                        ),
                        $errors
                    )
                );
            }
        }
    }

    /**
     * Sync all users (batch operation)
     */
    public function sync_all_users($batch_size = 50, $offset = 0) {
        $users = get_users(array(
            'number' => $batch_size,
            'offset' => $offset,
            'orderby' => 'ID',
            'order' => 'ASC',
        ));

        $results = array(
            'synced' => 0,
            'errors' => 0,
            'total' => count_users()['total_users'],
            'processed' => $offset + count($users),
        );

        foreach ($users as $user) {
            $result = $this->sync_user($user);
            if (is_wp_error($result)) {
                $results['errors']++;
            } else {
                $results['synced']++;
            }
        }

        $results['has_more'] = ($results['processed'] < $results['total']);

        return $results;
    }
}
