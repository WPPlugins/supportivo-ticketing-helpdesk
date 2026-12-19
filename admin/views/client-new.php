<?php
/**
 * Clients > Invite Client. Included by clients.php ($spv_base, $error).
 */
defined('ABSPATH') || exit;

$spv_has_hours = class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled();
?>
<div id="spv-clients-wrap" class="spv-ui">
    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Invite Client', 'supportivo-ticketing-helpdesk'),
        'subtitle' => __('Give someone access to the support portal by email.', 'supportivo-ticketing-helpdesk'),
        'actions'  => Supportivo_Admin_UI::button('← ' . __('Clients', 'supportivo-ticketing-helpdesk'), $spv_base, 'secondary'),
    ]);
    if ($error !== '') {
        Supportivo_Admin_UI::notice('error', $error, '', true);
    }
    Supportivo_Admin_UI::notice('info', __("Invited clients are assigned the 'supportivo_client' role. If the email already belongs to a WordPress user (e.g. a WooCommerce customer), the role is added to that same account — no duplicate account is created and nothing else about it changes.", 'supportivo-ticketing-helpdesk'));
    ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="spv-ui-body spv-ui-grid2">
        <?php wp_nonce_field('supportivo_invite_client'); ?>
        <input type="hidden" name="action" value="supportivo_invite_client">
        <input type="hidden" name="client_notify_sent" value="1">

        <div class="spv-ui-card">
            <div class="spv-ui-card__head"><h2 class="spv-ui-card__title"><?php esc_html_e('Account', 'supportivo-ticketing-helpdesk'); ?></h2></div>
            <div class="spv-ui-card__body">
                <div class="spv-ui-field">
                    <label for="spv-client-name"><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-required" aria-hidden="true">*</span></label>
                    <input type="text" id="spv-client-name" name="client_name" required autocomplete="off" aria-describedby="spv-client-name-help">
                    <p class="spv-ui-field__help" id="spv-client-name-help"><?php esc_html_e('The first word is saved as the first name, the rest as the last name; the whole name as the display name.', 'supportivo-ticketing-helpdesk'); ?></p>
                </div>
                <div class="spv-ui-field">
                    <label for="spv-client-email"><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-required" aria-hidden="true">*</span></label>
                    <input type="email" id="spv-client-email" name="client_email" required autocomplete="off">
                </div>
                <div class="spv-ui-field">
                    <label for="spv-client-username"><?php esc_html_e('Username', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-optional">(<?php esc_html_e('optional', 'supportivo-ticketing-helpdesk'); ?>)</span></label>
                    <input type="text" id="spv-client-username" name="client_username" autocomplete="off" spellcheck="false" aria-describedby="spv-client-username-help">
                    <p class="spv-ui-field__help" id="spv-client-username-help"><?php esc_html_e('Optional. Made from the name; you can change it. The client signs in with the email or the username.', 'supportivo-ticketing-helpdesk'); ?></p>
                </div>
            </div>
        </div>

        <div class="spv-ui-card">
            <div class="spv-ui-card__head"><h2 class="spv-ui-card__title"><?php esc_html_e('More', 'supportivo-ticketing-helpdesk'); ?></h2></div>
            <div class="spv-ui-card__body">
                <div class="spv-ui-field">
                    <label for="spv-client-company"><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-optional">(<?php esc_html_e('optional', 'supportivo-ticketing-helpdesk'); ?>)</span></label>
                    <input type="text" id="spv-client-company" name="client_company" autocomplete="off">
                </div>
                <div class="spv-ui-field">
                    <label for="spv-client-vat"><?php esc_html_e('VAT Number', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-optional">(<?php esc_html_e('optional', 'supportivo-ticketing-helpdesk'); ?>)</span></label>
                    <input type="text" id="spv-client-vat" name="client_vat" autocomplete="off" maxlength="15" pattern="[A-Za-z0-9]{1,15}">
                </div>
                <?php if ($spv_has_hours) : ?>
                <div class="spv-ui-field">
                    <label for="spv-client-hours"><?php esc_html_e('Starting support hours', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-optional">(<?php esc_html_e('optional', 'supportivo-ticketing-helpdesk'); ?>)</span></label>
                    <input type="text" id="spv-client-hours" name="client_hours" autocomplete="off" placeholder="5h 30m" aria-describedby="spv-client-hours-help">
                    <p class="spv-ui-field__help" id="spv-client-hours-help"><?php esc_html_e('Credited as a manual credit, e.g. 5h 30m or 2.', 'supportivo-ticketing-helpdesk'); ?></p>
                </div>
                <?php endif; ?>
                <label class="spv-ui-check">
                    <input type="checkbox" name="client_notify" value="1" checked>
                    <?php esc_html_e('Send the invitation email now', 'supportivo-ticketing-helpdesk'); ?>
                </label>
            </div>
            <div class="spv-ui-card__foot">
                <button type="submit" class="spv-btn"><?php esc_html_e('Invite Client', 'supportivo-ticketing-helpdesk'); ?></button>
            </div>
        </div>
    </form>
</div>
