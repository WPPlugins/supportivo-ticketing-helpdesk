<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'));
}

$clients = class_exists('Supportivo_Clients')
    ? get_users(['role' => Supportivo_Clients::ROLE])
    : [];

$invited = isset($_GET['invited']) ? absint($_GET['invited']) : null;
$error   = isset($_GET['error']) ? sanitize_text_field(wp_unslash($_GET['error'])) : '';
?>

<div id="spv-clients-wrap">

    <!-- SECTION A: Header -->
    <div class="spv-admin-header">
        <div class="spv-admin-logo">S</div>
        <div>
            <h1 class="spv-admin-title"><?php esc_html_e('Client Portal', 'supportivo-ticketing-helpdesk'); ?></h1>
            <div class="spv-admin-subtitle"><?php esc_html_e('Invite clients to your support portal.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
    </div>

    <?php if ($invited !== null) :
        $invited_user = get_user_by('id', $invited);
    ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <?php
                if ($invited_user) {
                    printf(
                        /* translators: %s: client email address */
                        esc_html__('%s now has access to the support portal.', 'supportivo-ticketing-helpdesk'),
                        esc_html($invited_user->user_email)
                    );
                } else {
                    esc_html_e('Client invited successfully.', 'supportivo-ticketing-helpdesk');
                }
                ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($error) : ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html($error); ?></p>
        </div>
    <?php endif; ?>

    <!-- SECTION B: Role notice -->
    <div class="notice notice-info is-dismissible">
        <p>
            <?php esc_html_e("Invited clients are assigned the 'supportivo_client' role. If the email already belongs to a WordPress user (e.g. a WooCommerce customer), the role is added to that same account — no duplicate account is created and nothing else about it changes.", 'supportivo-ticketing-helpdesk'); ?>
        </p>
    </div>

    <!-- SECTION C: Current Clients -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php esc_html_e('Current Clients', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-settings-card-desc"><?php esc_html_e('Everyone currently holding the Support Client role.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
        <div class="spv-settings-body" style="padding:0;">
            <div class="spv-table-wrap" style="border:none;border-radius:0;">
                <table class="spv-table wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Other Roles', 'supportivo-ticketing-helpdesk'); ?></th>
                            <th><?php esc_html_e('Registered', 'supportivo-ticketing-helpdesk'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($clients)) : ?>
                            <tr class="spv-empty-row">
                                <td colspan="4"><?php esc_html_e('No clients yet. Invite one using the form below.', 'supportivo-ticketing-helpdesk'); ?></td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($clients as $client) :
                                $display_name = $client->display_name ?: $client->user_login;
                                $other_roles = array_diff($client->roles, [Supportivo_Clients::ROLE]);
                            ?>
                                <tr>
                                    <td><?php echo esc_html($display_name); ?></td>
                                    <td><?php echo esc_html($client->user_email); ?></td>
                                    <td><?php echo esc_html(!empty($other_roles) ? implode(', ', $other_roles) : '—'); ?></td>
                                    <td><?php echo esc_html(mysql2date(get_option('date_format'), $client->user_registered)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- SECTION D: Invite Client -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php esc_html_e('Invite Client', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-settings-card-desc"><?php esc_html_e('Give someone access to the support portal by email.', 'supportivo-ticketing-helpdesk'); ?></div>
        </div>
        <div class="spv-settings-body">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('supportivo_invite_client'); ?>
                <input type="hidden" name="action" value="supportivo_invite_client">
                <div class="spv-form-row">
                    <div class="spv-form-field">
                        <label for="spv-client-name"><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></label>
                        <input type="text" id="spv-client-name" name="client_name">
                    </div>
                    <div class="spv-form-field">
                        <label for="spv-client-email"><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></label>
                        <input type="email" id="spv-client-email" name="client_email" required>
                    </div>
                    <button type="submit" class="spv-btn spv-btn-primary">
                        <?php esc_html_e('Invite Client', 'supportivo-ticketing-helpdesk'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
