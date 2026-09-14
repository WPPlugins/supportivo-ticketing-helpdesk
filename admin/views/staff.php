<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'));
}

$agents = class_exists('Supportivo_Staff')
    ? get_users(['role' => Supportivo_Staff::ROLE])
    : [];

$imported = isset($_GET['imported']) ? absint($_GET['imported']) : null;
$removed  = isset($_GET['removed']);
$error    = isset($_GET['error']) ? sanitize_key($_GET['error']) : '';

$error_messages = [
    'no_file'      => __('Please choose a CSV file to upload.', 'supportivo-ticketing-helpdesk'),
    'invalid_file' => __('The uploaded file is not a valid CSV.', 'supportivo-ticketing-helpdesk'),
    'read_failed'  => __('Could not read the uploaded file.', 'supportivo-ticketing-helpdesk'),
];
?>

<div id="spv-staff-wrap">

    <!-- SECTION A: Header -->
    <div class="spv-admin-header">
        <div class="spv-admin-logo">S</div>
        <div>
            <h1 class="spv-admin-title"><?php esc_html_e('Staff Management', 'supportivo-ticketing-helpdesk'); ?></h1>
            <div class="spv-admin-subtitle"><?php esc_html_e('Import, export and manage your support agents.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
    </div>

    <?php if ($imported !== null) : ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <?php
                printf(
                    /* translators: %d: number of imported agents */
                    esc_html(_n('%d agent imported successfully.', '%d agents imported successfully.', $imported, 'supportivo-ticketing-helpdesk')),
                    (int) $imported
                );
                ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($removed) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e('Agent role removed. The WordPress user account was not deleted.', 'supportivo-ticketing-helpdesk'); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($error && isset($error_messages[$error])) : ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html($error_messages[$error]); ?></p>
        </div>
    <?php endif; ?>

    <!-- SECTION B: Agent Role Registration notice -->
    <div class="notice notice-info is-dismissible">
        <p>
            <?php esc_html_e("Staff members are assigned the 'supportivo_agent' role. This role can view and reply to unassigned tickets and tickets assigned to them.", 'supportivo-ticketing-helpdesk'); ?>
        </p>
    </div>

    <!-- SECTION C: Current Agents -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php esc_html_e('Current Agents', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-settings-card-desc"><?php esc_html_e('Everyone currently holding the Support Agent role.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
        <div class="spv-settings-body" style="padding:0;">
            <div class="spv-table-wrap" style="border:none;border-radius:0;">
                <table class="spv-table wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Username', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Registered', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Actions', 'supportivo-ticketing-helpdesk'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($agents)) : ?>
                            <tr class="spv-empty-row">
                                <td colspan="5"><?php esc_html_e('No staff agents yet. Import agents using the form below.', 'supportivo-ticketing-helpdesk'); ?></td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($agents as $agent) :
                                $display_name = trim($agent->first_name . ' ' . $agent->last_name);
                                if ($display_name === '') {
                                    $display_name = $agent->display_name ?: $agent->user_login;
                                }
                            ?>
                                <tr>
                                    <td><?php echo esc_html($display_name); ?></td>
                                    <td><?php echo esc_html($agent->user_email); ?></td>
                                    <td><?php echo esc_html($agent->user_login); ?></td>
                                    <td><?php echo esc_html(mysql2date(get_option('date_format'), $agent->user_registered)); ?></td>
                                    <td>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                            onsubmit="return confirm('<?php echo esc_js(__('Remove this agent\'s Staff role? Their WordPress account will not be deleted.', 'supportivo-ticketing-helpdesk')); ?>');">
                                            <?php wp_nonce_field('supportivo_remove_agent'); ?>
                                            <input type="hidden" name="action" value="supportivo_remove_agent">
                                            <input type="hidden" name="user_id" value="<?php echo (int) $agent->ID; ?>">
                                            <button type="submit" class="spv-btn spv-btn-danger">
                                                <?php esc_html_e('Remove Agent', 'supportivo-ticketing-helpdesk'); ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- SECTION D: Import Agents -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php esc_html_e('Import Agents via CSV', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-settings-card-desc"><?php esc_html_e('Bulk-create or promote users to Support Agent.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
        <div class="spv-settings-body">
            <p class="spv-note"><?php esc_html_e('Sample CSV structure:', 'supportivo-ticketing-helpdesk'); ?></p>
            <pre class="spv-csv-sample">first_name,last_name,email,username,password
John,Doe,john@example.com,johndoe,SecurePass123</pre>

            <p class="spv-note">
                <?php esc_html_e("All imported users will be assigned the 'supportivo_agent' role. If a user with that email already exists, they will be assigned the role without creating a duplicate.", 'supportivo-ticketing-helpdesk'); ?>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                <?php wp_nonce_field('supportivo_import_agents'); ?>
                <input type="hidden" name="action" value="supportivo_import_agents">
                <div class="spv-file-input-row">
                    <input type="file" name="agents_csv" accept=".csv,text/csv" class="spv-file-input" required>
                    <button type="submit" class="spv-btn spv-btn-primary">
                        <?php esc_html_e('Import Agents', 'supportivo-ticketing-helpdesk'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- SECTION E: Export Agents -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php esc_html_e('Export Agents', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-settings-card-desc"><?php esc_html_e('Download all current agents as a CSV file.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
        <div class="spv-settings-body">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('supportivo_export_agents'); ?>
                <input type="hidden" name="action" value="supportivo_export_agents">
                <button type="submit" class="spv-btn spv-btn-primary">
                    <?php esc_html_e('Export Agents as CSV', 'supportivo-ticketing-helpdesk'); ?>
                </button>
            </form>
        </div>
    </div>

</div>
