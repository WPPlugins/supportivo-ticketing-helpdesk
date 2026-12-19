<?php
defined('ABSPATH') || exit;
/**
 * @var WP_User $user
 * @var string  $company
 * @var string  $vat_number
 * @var bool    $updated
 * @var array   $errors
 * @var array   $avatar_errors
 * @var bool    $avatar_updated
 */
?>
<div class="spv-profile-wrap">

    <?php if ($updated): ?>
        <div class="spv-alert spv-alert--success">
            <?php esc_html_e('Your profile has been updated successfully.', 'supportivo-ticketing-helpdesk'); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="spv-alert spv-alert--error">
            <?php foreach ($errors as $err): ?>
                <p><?php echo esc_html($err); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($avatar_updated): ?>
        <div class="spv-alert spv-alert--success">
            <?php esc_html_e('Your avatar has been updated successfully.', 'supportivo-ticketing-helpdesk'); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($avatar_errors)): ?>
        <div class="spv-alert spv-alert--error">
            <?php foreach ($avatar_errors as $err): ?>
                <p><?php echo esc_html($err); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="spv-profile-header">
        <form method="post" enctype="multipart/form-data" id="spv-avatar-form">
            <?php wp_nonce_field('supportivo_update_avatar', 'supportivo_avatar_nonce'); ?>
            <label for="spv-avatar-upload" class="spv-avatar-clickable" title="<?php esc_attr_e('Change avatar', 'supportivo-ticketing-helpdesk'); ?>">
                <?php echo get_avatar($user->ID, 80, '', '', ['class' => 'spv-profile-avatar']); ?>
                <span class="spv-avatar-overlay">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" />
                        <circle cx="12" cy="13" r="4" />
                    </svg>
                </span>
                <input type="file" id="spv-avatar-upload" name="avatar"
                    accept="image/jpeg,image/png,image/gif,image/webp" hidden>
            </label>
        </form>
        <div class="spv-profile-meta">
            <h2 class="spv-profile-name"><?php echo esc_html($user->display_name); ?></h2>
            <p class="spv-profile-email"><?php echo esc_html($user->user_email); ?></p>
        </div>
    </div>

    <form method="post" class="spv-profile-form" data-spv-submit-once>
        <?php wp_nonce_field('supportivo_update_profile', 'supportivo_profile_nonce'); ?>
        <?php // This form shows the email choice only while emails are on (see below). ?>
        <input type="hidden" name="supportivo_profile_v2" value="1">

        <div class="spv-form-row spv-form-row--half">
            <div class="spv-form-group">
                <label for="spv-first-name"><?php esc_html_e('First Name', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" id="spv-first-name" name="first_name"
                    value="<?php echo esc_attr($user->first_name); ?>" class="spv-input">
            </div>
            <div class="spv-form-group">
                <label for="spv-last-name"><?php esc_html_e('Last Name', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" id="spv-last-name" name="last_name"
                    value="<?php echo esc_attr($user->last_name); ?>" class="spv-input">
            </div>
        </div>

        <div class="spv-form-row spv-form-row--half">
            <div class="spv-form-group">
                <label for="spv-company"><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" id="spv-company" name="company"
                    value="<?php echo esc_attr($company); ?>" class="spv-input">
            </div>
            <div class="spv-form-group">
                <label for="spv-vat-number"><?php esc_html_e('VAT Number', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" id="spv-vat-number" name="vat_number"
                    value="<?php echo esc_attr($vat_number); ?>" class="spv-input"
                    maxlength="15" pattern="[A-Za-z0-9]{1,15}"
                    placeholder="<?php esc_attr_e('Optional', 'supportivo-ticketing-helpdesk'); ?>">
            </div>
        </div>

        <div class="spv-form-group">
            <label for="spv-email"><?php esc_html_e('Email Address', 'supportivo-ticketing-helpdesk'); ?></label>
            <input type="email" id="spv-email" name="email"
                value="<?php echo esc_attr($user->user_email); ?>" class="spv-input" required>
        </div>

        <div class="spv-form-group">
            <label for="spv-current-password"><?php esc_html_e('Current Password', 'supportivo-ticketing-helpdesk'); ?></label>
            <input type="password" id="spv-current-password" name="current_password"
                class="spv-input" autocomplete="current-password">
        </div>

        <div class="spv-form-row spv-form-row--half">
            <div class="spv-form-group">
                <label for="spv-new-password"><?php esc_html_e('New Password', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="password" id="spv-new-password" name="new_password"
                    class="spv-input" minlength="8" autocomplete="new-password">
            </div>
            <div class="spv-form-group">
                <label for="spv-confirm-password"><?php esc_html_e('Confirm New Password', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="password" id="spv-confirm-password" name="confirm_password"
                    class="spv-input" minlength="8" autocomplete="new-password">
            </div>
        </div>

        <?php // Only while the site sends ticket emails (Settings): otherwise the choice would do nothing. ?>
        <?php if (get_option('supportivo_email_notifications_enabled') === 'yes') : ?>
        <div class="spv-form-group">
            <label><?php esc_html_e('Email Notifications', 'supportivo-ticketing-helpdesk'); ?></label>
            <input type="hidden" name="email_opt_out_shown" value="1">
            <label class="spv-toggle-label">
                <input type="checkbox" name="email_opt_out" value="1"
                    <?php checked(get_user_meta($user->ID, 'supportivo_email_opt_out', true), 'yes'); ?>>
                <?php esc_html_e('Disable email notifications for my tickets', 'supportivo-ticketing-helpdesk'); ?>
            </label>
        </div>
        <?php endif; ?>

        <div class="spv-form-actions">
            <button type="submit" class="spv-btn spv-btn--primary">
                <?php esc_html_e('Save Changes', 'supportivo-ticketing-helpdesk'); ?>
            </button>
        </div>
    </form>

</div>
