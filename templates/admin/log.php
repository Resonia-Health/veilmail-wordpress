<?php
/**
 * Email Log Page Template
 *
 * @package VeilMail
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$table_name = $wpdb->prefix . 'veil_mail_log';

// Handle delete action
if (isset($_POST['veil_mail_clear_log']) && wp_verify_nonce($_POST['_wpnonce'], 'veil_mail_clear_log')) {
    $wpdb->query("TRUNCATE TABLE $table_name");
    echo '<div class="notice notice-success"><p>' . esc_html__('Email log cleared.', 'veil-mail') . '</p></div>';
}

// Handle CSV export
if (isset($_GET['action']) && $_GET['action'] === 'export_csv' && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'veil_mail_export_csv')) {
    $all_entries = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC");

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=veil-mail-log-' . date('Y-m-d') . '.csv');

    $output = fopen('php://output', 'w');
    fputcsv($output, array('ID', 'Email ID', 'To', 'Subject', 'Status', 'Created', 'Delivered', 'Opened', 'Clicked'));

    foreach ($all_entries as $entry) {
        fputcsv($output, array(
            $entry->id,
            $entry->email_id,
            $entry->to_email,
            $entry->subject,
            $entry->status,
            $entry->created_at,
            $entry->delivered_at ?? '',
            $entry->opened_at ?? '',
            $entry->clicked_at ?? '',
        ));
    }

    fclose($output);
    exit;
}

// Filter parameters
$filter_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
$filter_search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';

// Build WHERE clause
$where_clauses = array('1=1');
$where_values = array();

if (!empty($filter_status)) {
    $where_clauses[] = 'status = %s';
    $where_values[] = $filter_status;
}

if (!empty($filter_search)) {
    $where_clauses[] = '(to_email LIKE %s OR subject LIKE %s OR email_id LIKE %s)';
    $search_term = '%' . $wpdb->esc_like($filter_search) . '%';
    $where_values[] = $search_term;
    $where_values[] = $search_term;
    $where_values[] = $search_term;
}

$where_sql = implode(' AND ', $where_clauses);

// Pagination
$per_page = 50;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$offset = ($current_page - 1) * $per_page;

// Get total count
$count_query = "SELECT COUNT(*) FROM $table_name WHERE $where_sql";
if (!empty($where_values)) {
    $count_query = $wpdb->prepare($count_query, $where_values);
}
$total_items = $wpdb->get_var($count_query);
$total_pages = ceil($total_items / $per_page);

// Get log entries
$query = "SELECT * FROM $table_name WHERE $where_sql ORDER BY created_at DESC LIMIT %d OFFSET %d";
$query_values = array_merge($where_values, array($per_page, $offset));
$log_entries = $wpdb->get_results($wpdb->prepare($query, $query_values));

// Status counts for filter badges
$status_counts = $wpdb->get_results(
    "SELECT status, COUNT(*) as count FROM $table_name GROUP BY status",
    OBJECT_K
);

// Status configuration
$statuses = array(
    'pending'   => array('label' => __('Pending', 'veil-mail'), 'color' => '#f59e0b', 'bg' => '#fef3c7'),
    'sent'      => array('label' => __('Sent', 'veil-mail'), 'color' => '#3b82f6', 'bg' => '#dbeafe'),
    'delivered' => array('label' => __('Delivered', 'veil-mail'), 'color' => '#10b981', 'bg' => '#d1fae5'),
    'opened'    => array('label' => __('Opened', 'veil-mail'), 'color' => '#8b5cf6', 'bg' => '#ede9fe'),
    'clicked'   => array('label' => __('Clicked', 'veil-mail'), 'color' => '#6366f1', 'bg' => '#e0e7ff'),
    'bounced'   => array('label' => __('Bounced', 'veil-mail'), 'color' => '#f97316', 'bg' => '#ffedd5'),
    'complained' => array('label' => __('Complained', 'veil-mail'), 'color' => '#ef4444', 'bg' => '#fee2e2'),
    'failed'    => array('label' => __('Failed', 'veil-mail'), 'color' => '#dc2626', 'bg' => '#fee2e2'),
);

// Build filter URL
function veil_mail_filter_url($args = array()) {
    $base = admin_url('admin.php?page=veil-mail-log');
    $current_args = array(
        'status' => isset($_GET['status']) ? $_GET['status'] : '',
        's' => isset($_GET['s']) ? $_GET['s'] : '',
    );
    return add_query_arg(array_merge($current_args, $args), $base);
}
?>

<div class="wrap veil-mail-log">
    <h1>
        <span class="dashicons dashicons-email-alt" style="font-size: 30px; margin-right: 10px;"></span>
        <?php esc_html_e('Email Log', 'veil-mail'); ?>
    </h1>

    <!-- Webhook URL Notice -->
    <div class="notice notice-info" style="margin-top: 15px;">
        <p>
            <strong><?php esc_html_e('Webhook URL:', 'veil-mail'); ?></strong>
            <code><?php echo esc_url(rest_url('veil-mail/v1/webhook')); ?></code>
            <br>
            <small><?php esc_html_e('Configure this URL in your Veil Mail dashboard to receive real-time status updates.', 'veil-mail'); ?></small>
        </p>
    </div>

    <!-- Filters -->
    <div class="veil-mail-filters" style="background: #fff; padding: 15px; margin: 15px 0; border: 1px solid #ccd0d4; border-radius: 4px;">
        <form method="get" style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
            <input type="hidden" name="page" value="veil-mail-log">

            <!-- Search -->
            <div>
                <label class="screen-reader-text" for="log-search"><?php esc_html_e('Search', 'veil-mail'); ?></label>
                <input type="search" id="log-search" name="s" value="<?php echo esc_attr($filter_search); ?>"
                    placeholder="<?php esc_attr_e('Search by email, subject...', 'veil-mail'); ?>"
                    style="min-width: 250px;">
            </div>

            <!-- Status Filter -->
            <div>
                <label class="screen-reader-text" for="filter-status"><?php esc_html_e('Status', 'veil-mail'); ?></label>
                <select name="status" id="filter-status">
                    <option value=""><?php esc_html_e('All Statuses', 'veil-mail'); ?></option>
                    <?php foreach ($statuses as $status_key => $status_config): ?>
                        <?php $count = isset($status_counts[$status_key]) ? $status_counts[$status_key]->count : 0; ?>
                        <option value="<?php echo esc_attr($status_key); ?>" <?php selected($filter_status, $status_key); ?>>
                            <?php echo esc_html($status_config['label']); ?> (<?php echo esc_html($count); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="button"><?php esc_html_e('Filter', 'veil-mail'); ?></button>

            <?php if (!empty($filter_status) || !empty($filter_search)): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=veil-mail-log')); ?>" class="button">
                    <?php esc_html_e('Clear Filters', 'veil-mail'); ?>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <div class="tablenav top">
        <div class="alignleft actions">
            <form method="post" style="display: inline;">
                <?php wp_nonce_field('veil_mail_clear_log'); ?>
                <button type="submit" name="veil_mail_clear_log" class="button" onclick="return confirm('<?php esc_attr_e('Are you sure you want to clear the email log?', 'veil-mail'); ?>');">
                    <?php esc_html_e('Clear Log', 'veil-mail'); ?>
                </button>
            </form>

            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=veil-mail-log&action=export_csv'), 'veil_mail_export_csv')); ?>" class="button">
                <span class="dashicons dashicons-download" style="vertical-align: middle;"></span>
                <?php esc_html_e('Export CSV', 'veil-mail'); ?>
            </a>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="tablenav-pages">
                <span class="displaying-num">
                    <?php printf(esc_html(_n('%s item', '%s items', $total_items, 'veil-mail')), number_format_i18n($total_items)); ?>
                </span>
                <span class="pagination-links">
                    <?php if ($current_page > 1): ?>
                        <a class="first-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => 1))); ?>">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                        <a class="prev-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $current_page - 1))); ?>">
                            <span aria-hidden="true">&lsaquo;</span>
                        </a>
                    <?php else: ?>
                        <span class="first-page button disabled">&laquo;</span>
                        <span class="prev-page button disabled">&lsaquo;</span>
                    <?php endif; ?>

                    <span class="paging-input">
                        <?php echo esc_html($current_page); ?> / <?php echo esc_html($total_pages); ?>
                    </span>

                    <?php if ($current_page < $total_pages): ?>
                        <a class="next-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $current_page + 1))); ?>">
                            <span aria-hidden="true">&rsaquo;</span>
                        </a>
                        <a class="last-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $total_pages))); ?>">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    <?php else: ?>
                        <span class="next-page button disabled">&rsaquo;</span>
                        <span class="last-page button disabled">&raquo;</span>
                    <?php endif; ?>
                </span>
            </div>
        <?php endif; ?>
    </div>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th scope="col" class="column-id" style="width: 50px;"><?php esc_html_e('ID', 'veil-mail'); ?></th>
                <th scope="col" class="column-to"><?php esc_html_e('To', 'veil-mail'); ?></th>
                <th scope="col" class="column-subject"><?php esc_html_e('Subject', 'veil-mail'); ?></th>
                <th scope="col" class="column-status" style="width: 100px;"><?php esc_html_e('Status', 'veil-mail'); ?></th>
                <th scope="col" class="column-tracking" style="width: 200px;"><?php esc_html_e('Tracking', 'veil-mail'); ?></th>
                <th scope="col" class="column-date" style="width: 150px;"><?php esc_html_e('Sent', 'veil-mail'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($log_entries)): ?>
                <tr>
                    <td colspan="6">
                        <?php if (!empty($filter_status) || !empty($filter_search)): ?>
                            <?php esc_html_e('No emails found matching your filters.', 'veil-mail'); ?>
                        <?php else: ?>
                            <?php esc_html_e('No emails logged yet.', 'veil-mail'); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($log_entries as $entry): ?>
                    <?php
                    $status_config = isset($statuses[$entry->status]) ? $statuses[$entry->status] : array(
                        'label' => ucfirst($entry->status),
                        'color' => '#64748b',
                        'bg' => '#f1f5f9'
                    );
                    ?>
                    <tr>
                        <td><?php echo esc_html($entry->id); ?></td>
                        <td>
                            <strong><?php echo esc_html($entry->to_email); ?></strong>
                            <?php if ($entry->email_id): ?>
                                <br>
                                <small style="color: #64748b;">
                                    <code style="font-size: 10px;"><?php echo esc_html(substr($entry->email_id, 0, 20)); ?>...</code>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($entry->subject); ?></td>
                        <td>
                            <span style="display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: 500; color: <?php echo esc_attr($status_config['color']); ?>; background: <?php echo esc_attr($status_config['bg']); ?>;">
                                <?php echo esc_html($status_config['label']); ?>
                            </span>
                        </td>
                        <td style="font-size: 12px; color: #64748b;">
                            <?php if (!empty($entry->delivered_at)): ?>
                                <span title="<?php esc_attr_e('Delivered', 'veil-mail'); ?>" style="color: #10b981;">
                                    &#10003; <?php echo esc_html(mysql2date('M j, g:i a', $entry->delivered_at)); ?>
                                </span><br>
                            <?php endif; ?>
                            <?php if (!empty($entry->opened_at)): ?>
                                <span title="<?php esc_attr_e('Opened', 'veil-mail'); ?>" style="color: #8b5cf6;">
                                    &#128065; <?php echo esc_html(mysql2date('M j, g:i a', $entry->opened_at)); ?>
                                </span><br>
                            <?php endif; ?>
                            <?php if (!empty($entry->clicked_at)): ?>
                                <span title="<?php esc_attr_e('Clicked', 'veil-mail'); ?>" style="color: #6366f1;">
                                    &#128279; <?php echo esc_html(mysql2date('M j, g:i a', $entry->clicked_at)); ?>
                                </span>
                            <?php endif; ?>
                            <?php if (empty($entry->delivered_at) && empty($entry->opened_at) && empty($entry->clicked_at)): ?>
                                <span style="color: #94a3b8;">&mdash;</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $date = mysql2date('M j, Y', $entry->created_at);
                            $time = mysql2date('g:i a', $entry->created_at);
                            ?>
                            <span><?php echo esc_html($date); ?></span><br>
                            <small style="color: #64748b;"><?php echo esc_html($time); ?></small>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if ($total_pages > 1): ?>
        <div class="tablenav bottom">
            <div class="tablenav-pages">
                <span class="pagination-links">
                    <?php if ($current_page > 1): ?>
                        <a class="first-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => 1))); ?>">&laquo;</a>
                        <a class="prev-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $current_page - 1))); ?>">&lsaquo;</a>
                    <?php endif; ?>
                    <span class="paging-input"><?php echo esc_html($current_page); ?> / <?php echo esc_html($total_pages); ?></span>
                    <?php if ($current_page < $total_pages): ?>
                        <a class="next-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $current_page + 1))); ?>">&rsaquo;</a>
                        <a class="last-page button" href="<?php echo esc_url(veil_mail_filter_url(array('paged' => $total_pages))); ?>">&raquo;</a>
                    <?php endif; ?>
                </span>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.veil-mail-log .column-tracking {
    line-height: 1.8;
}
</style>
