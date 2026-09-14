<?php

defined( 'ABSPATH' ) || exit;
if ( !current_user_can( 'manage_options' ) ) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die( __( 'You do not have permission to access this page.', 'supportivo-ticketing-helpdesk' ) );
}
?>

<div id="spv-settings-wrap">

    <div class="spv-admin-header">
        <div class="spv-admin-header-left">
            <div class="spv-admin-logo">S</div>
            <div>
                <h1 class="spv-admin-title"><?php 
esc_html_e( 'Settings', 'supportivo-ticketing-helpdesk' );
?></h1>
                <div class="spv-admin-subtitle"><?php 
esc_html_e( 'Configure your Supportivo portal', 'supportivo-ticketing-helpdesk' );
?></div>
            </div>
        </div>
        <a href="<?php 
echo esc_url( admin_url( 'admin.php?page=supportivo-setup&force=1' ) );
?>"
            class="spv-btn spv-btn-primary"
            onclick="return confirm('<?php 
echo esc_js( __( 'Re-run the Setup Wizard? Your existing tickets, templates and categories will not be deleted — the wizard only adds to them.', 'supportivo-ticketing-helpdesk' ) );
?>');">
            <?php 
esc_html_e( 'Re-run Setup Wizard', 'supportivo-ticketing-helpdesk' );
?>
        </a>
    </div>

    <?php 
settings_errors( 'supportivo_sla_settings' );
?>

    <!-- ── Support Hours ── -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php 
esc_html_e( 'Support Hours', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-settings-card-desc"><?php 
esc_html_e( 'Time-based retainer and package settings', 'supportivo-ticketing-helpdesk' );
?></div>
        </div>
        <form method="post" action="options.php">
            <?php 
settings_fields( 'supportivo_support_hours' );
?>
            <div class="spv-settings-body">

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Enable Support Hours', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Activates the time-based support system.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="checkbox" name="supportivo_hours_enabled" value="1" <?php 
checked( 1, get_option( 'supportivo_hours_enabled' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Require hours to open ticket', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Users cannot submit tickets without available hours.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="checkbox" name="supportivo_hours_required" value="1" <?php 
checked( 1, get_option( 'supportivo_hours_required' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong>
                            <?php 
esc_html_e( 'Enable Hours Expiry', 'supportivo-ticketing-helpdesk' );
?>
                            <?php 
?>
                            <span class="spv-pro-badge">PRO</span>
                            <?php 
?>
                        </strong>
                        <p><?php 
esc_html_e( 'Purchased hours expire after a set number of months.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <?php 
?>
                        <a href="<?php 
echo esc_url( supportivo_fs()->get_upgrade_url() );
?>" class="spv-upgrade-btn" target="_blank">
                            <?php 
esc_html_e( 'Upgrade to PRO', 'supportivo-ticketing-helpdesk' );
?>
                        </a>
                        <?php 
?>
                    </div>
                </div>

            </div>
            <div class="spv-save-row">
                <button type="submit" class="spv-btn-save"><?php 
esc_html_e( 'Save Support Hours', 'supportivo-ticketing-helpdesk' );
?></button>
            </div>
        </form>
    </div>

    <!-- ── WooCommerce Integration ── -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php 
esc_html_e( 'WooCommerce Integration', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-settings-card-desc"><?php 
esc_html_e( 'Sell support hour packages directly from your WooCommerce store.', 'supportivo-ticketing-helpdesk' );
?></div>
        </div>
        <form method="post" action="options.php">
            <?php 
settings_fields( 'supportivo_settings_woocommerce' );
?>
            <div class="spv-settings-body">

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong>
                            <?php 
esc_html_e( 'WooCommerce Support Packages', 'supportivo-ticketing-helpdesk' );
?>
                            <?php 
?>
                            <span class="spv-pro-badge">PRO</span>
                            <?php 
?>
                        </strong>
                        <p><?php 
esc_html_e( 'Sell support hours as WooCommerce products. Requires WooCommerce.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <?php 
?>
                        <a href="<?php 
echo esc_url( supportivo_fs()->get_upgrade_url() );
?>" class="spv-upgrade-btn" target="_blank">
                            <?php 
esc_html_e( 'Upgrade to PRO', 'supportivo-ticketing-helpdesk' );
?>
                        </a>
                        <?php 
?>
                    </div>
                </div>

            </div>
            <div class="spv-save-row">
                <button type="submit" class="spv-btn-save"><?php 
esc_html_e( 'Save WooCommerce Settings', 'supportivo-ticketing-helpdesk' );
?></button>
            </div>
        </form>
    </div>

    <!-- ── SLA Priority ── -->
    <?php 
$sla_hours = Supportivo_Settings::get_sla_hours();
?>
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php 
esc_html_e( 'SLA Priority Settings', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-settings-card-desc"><?php 
esc_html_e( 'Response time targets per ticket priority', 'supportivo-ticketing-helpdesk' );
?></div>
        </div>
        <form method="post">
            <?php 
wp_nonce_field( 'supportivo_sla_settings', 'supportivo_sla_nonce' );
?>
            <div class="spv-settings-body">
                <?php 
$priorities = [
    'critical' => [
        'label' => __( 'Critical', 'supportivo-ticketing-helpdesk' ),
        'color' => '#dc2626',
    ],
    'high'     => [
        'label' => __( 'High', 'supportivo-ticketing-helpdesk' ),
        'color' => '#ea580c',
    ],
    'medium'   => [
        'label' => __( 'Medium', 'supportivo-ticketing-helpdesk' ),
        'color' => '#d97706',
    ],
    'low'      => [
        'label' => __( 'Low', 'supportivo-ticketing-helpdesk' ),
        'color' => '#16a34a',
    ],
];
foreach ( $priorities as $key => $p ) {
    ?>
                    <div class="spv-field-row">
                        <div class="spv-field-label">
                            <strong style="color:<?php 
    echo esc_attr( $p['color'] );
    ?>">
                                <?php 
    echo esc_html( $p['label'] );
    ?> <?php 
    esc_html_e( 'Priority', 'supportivo-ticketing-helpdesk' );
    ?>
                            </strong>
                        </div>
                        <div class="spv-field-control" style="display:flex;align-items:center;gap:8px;padding-top:4px;">
                            <input type="number" name="sla_<?php 
    echo esc_attr( $key );
    ?>"
                                value="<?php 
    echo absint( $sla_hours[$key] ?? 0 );
    ?>"
                                min="1" max="168">
                            <span class="spv-unit"><?php 
    esc_html_e( 'hours', 'supportivo-ticketing-helpdesk' );
    ?></span>
                        </div>
                    </div>
                <?php 
}
?>
            </div>
            <div class="spv-save-row">
                <button type="submit" name="submit" class="spv-btn-save"><?php 
esc_html_e( 'Save SLA Settings', 'supportivo-ticketing-helpdesk' );
?></button>
            </div>
        </form>
    </div>

    <!-- ── General + Debug: own form, own 'supportivo_settings_general' group — do NOT add fields from the WooCommerce Integration or SLA Priority forms here, or vice versa (see the note in Supportivo_Settings::register()) ── -->
    <div class="spv-settings-card">
        <div class="spv-settings-card-header">
            <div class="spv-settings-card-title"><?php 
esc_html_e( 'General Settings', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-settings-card-desc"><?php 
esc_html_e( 'UI, pagination, file uploads, debug and portal behaviour', 'supportivo-ticketing-helpdesk' );
?></div>
        </div>
        <form method="post" action="options.php">
            <?php 
settings_fields( 'supportivo_settings_general' );
?>
            <div class="spv-settings-body">

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Enable Default UI', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Show the default ticket submission and management interface.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="hidden" name="supportivo_ui_enabled" value="0">
                                <input type="checkbox" name="supportivo_ui_enabled" value="1" <?php 
checked( 1, get_option( 'supportivo_ui_enabled', 1 ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Enable File Uploads', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Allow users to attach files to tickets and in the dashboard.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="hidden" name="supportivo_files_enabled" value="0">
                                <input type="checkbox" name="supportivo_files_enabled" value="1" <?php 
checked( 1, get_option( 'supportivo_files_enabled' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="notice notice-info inline" style="margin:0 0 16px 0;">
                    <p>
                        <?php 
printf( 
    /* translators: 1: WP Mail SMTP link, 2: FluentSMTP link */
    wp_kses( __( 'For reliable email delivery, we recommend using a dedicated SMTP plugin such as %1$s or %2$s.', 'supportivo-ticketing-helpdesk' ), [
        'a' => [
            'href'   => [],
            'target' => [],
            'rel'    => [],
        ],
    ] ),
    '<a href="https://wordpress.org/plugins/wp-mail-smtp/" target="_blank">WP Mail SMTP</a>',
    '<a href="https://wordpress.org/plugins/fluent-smtp/" target="_blank">FluentSMTP</a>'
 );
?>
                    </p>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Email Notifications', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Send automatic email alerts to clients and staff when tickets are updated.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="hidden" name="supportivo_email_notifications_enabled" value="0">
                                <input type="checkbox" name="supportivo_email_notifications_enabled" value="1" <?php 
checked( 'yes', get_option( 'supportivo_email_notifications_enabled', 'no' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'From Name', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'The name that appears in the From field of notification emails.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <input type="text" name="supportivo_email_from_name"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_email_from_name', get_bloginfo( 'name' ) ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'From Email', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'The email address used as the sender. Make sure this matches your SMTP configuration.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <input type="email" name="supportivo_email_from_address"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_email_from_address', get_option( 'admin_email' ) ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong>
                            <?php 
esc_html_e( 'Staff Management', 'supportivo-ticketing-helpdesk' );
?>
                            <?php 
?>
                            <span class="spv-pro-badge">PRO</span>
                            <?php 
?>
                        </strong>
                        <p><?php 
esc_html_e( 'Enable the Staff page to manage support agents, import and export staff.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <?php 
?>
                        <a href="<?php 
echo esc_url( supportivo_fs()->get_upgrade_url() );
?>" class="spv-upgrade-btn" target="_blank">
                            <?php 
esc_html_e( 'Upgrade to PRO', 'supportivo-ticketing-helpdesk' );
?>
                        </a>
                        <?php 
?>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Profile Page', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Allow clients to view and edit their profile from the portal.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="hidden" name="supportivo_profile_enabled" value="0">
                                <input type="checkbox" name="supportivo_profile_enabled" value="1" <?php 
checked( 'yes', get_option( 'supportivo_profile_enabled', 'yes' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Max File Size', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Maximum upload size per file.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="display:flex;align-items:center;gap:8px;padding-top:4px;">
                        <input type="number" name="supportivo_files_max_size_mb" min="1" max="200"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_files_max_size_mb', 20 ) );
?>">
                        <span class="spv-unit">MB</span>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Allowed File Types', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Comma-separated extensions, e.g. png,jpg,pdf,zip', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="padding-top:4px;">
                        <input type="text" name="supportivo_files_allowed_exts"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_files_allowed_exts', 'png,jpg,jpeg,pdf,zip' ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Auto-close Inactive Tickets', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Automatically close tickets after N days of no activity.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="display:flex;align-items:center;gap:8px;padding-top:4px;">
                        <input type="number" name="supportivo_autoclose_days" min="1"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_autoclose_days', 14 ) );
?>">
                        <span class="spv-unit"><?php 
esc_html_e( 'days', 'supportivo-ticketing-helpdesk' );
?></span>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Tickets per Page', 'supportivo-ticketing-helpdesk' );
?></strong>
                    </div>
                    <div class="spv-field-control" style="padding-top:4px;">
                        <input type="number" min="1" max="200" name="supportivo_settings[tickets_per_page]"
                            value="<?php 
echo esc_attr( Supportivo_Settings::get( 'tickets_per_page' ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Messages per Page', 'supportivo-ticketing-helpdesk' );
?></strong>
                    </div>
                    <div class="spv-field-control" style="padding-top:4px;">
                        <input type="number" min="1" max="200" name="supportivo_settings[messages_per_page]"
                            value="<?php 
echo esc_attr( Supportivo_Settings::get( 'messages_per_page' ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Files per Page', 'supportivo-ticketing-helpdesk' );
?></strong>
                    </div>
                    <div class="spv-field-control" style="padding-top:4px;">
                        <input type="number" min="1" max="200" name="supportivo_settings[files_per_page]"
                            value="<?php 
echo esc_attr( Supportivo_Settings::get( 'files_per_page' ) );
?>">
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Frontend Max Width', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Portal page container width. Default: 1280px.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="display:flex;align-items:center;gap:8px;padding-top:4px;">
                        <input type="number" min="900" max="1920" step="10" name="supportivo_settings[max_width]"
                            value="<?php 
echo esc_attr( Supportivo_Settings::get( 'max_width' ) );
?>">
                        <span class="spv-unit">px</span>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Enable Debug Logging', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Write detailed events to the Logs page.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control">
                        <label class="spv-toggle">
                            <span class="spv-toggle-switch">
                                <input type="checkbox" name="supportivo_debug_enabled" value="1" <?php 
checked( 1, get_option( 'supportivo_debug_enabled' ) );
?>>
                                <span class="spv-toggle-slider"></span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Debug Level', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Minimum severity to log.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="padding-top:4px;">
                        <select name="supportivo_debug_level">
                            <option value="error" <?php 
selected( 'error', get_option( 'supportivo_debug_level' ) );
?>><?php 
esc_html_e( 'Errors only', 'supportivo-ticketing-helpdesk' );
?></option>
                            <option value="warning" <?php 
selected( 'warning', get_option( 'supportivo_debug_level' ) );
?>><?php 
esc_html_e( 'Warnings + Errors', 'supportivo-ticketing-helpdesk' );
?></option>
                            <option value="info" <?php 
selected( 'info', get_option( 'supportivo_debug_level' ) );
?>><?php 
esc_html_e( 'Info + above', 'supportivo-ticketing-helpdesk' );
?></option>
                        </select>
                    </div>
                </div>

                <div class="spv-field-row">
                    <div class="spv-field-label">
                        <strong><?php 
esc_html_e( 'Log Retention', 'supportivo-ticketing-helpdesk' );
?></strong>
                        <p><?php 
esc_html_e( 'Delete logs older than N days automatically.', 'supportivo-ticketing-helpdesk' );
?></p>
                    </div>
                    <div class="spv-field-control" style="display:flex;align-items:center;gap:8px;padding-top:4px;">
                        <input type="number" name="supportivo_log_retention_days" min="1"
                            value="<?php 
echo esc_attr( get_option( 'supportivo_log_retention_days', 30 ) );
?>">
                        <span class="spv-unit"><?php 
esc_html_e( 'days', 'supportivo-ticketing-helpdesk' );
?></span>
                    </div>
                </div>

            </div>
            <div class="spv-save-row">
                <button type="submit" class="spv-btn-save"><?php 
esc_html_e( 'Save Settings', 'supportivo-ticketing-helpdesk' );
?></button>
            </div>
        </form>
    </div>

</div>