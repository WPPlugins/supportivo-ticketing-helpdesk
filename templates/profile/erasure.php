<?php
defined('ABSPATH') || exit;
/**
 * "Delete my data" under the profile. Its own template, rendered after
 * profile/layout.php, so it shows also where a theme overrides the layout.
 *
 * @var WP_User $user
 * @var bool    $erasure_open
 * @var string  $erasure_state
 */
?>
<div class="spv-profile-wrap spv-profile-wrap--erasure">
    <?php if ($erasure_state === 'sent'): ?>
        <div class="spv-alert spv-alert--success">
            <?php esc_html_e('Your request was sent. Check your email and click the link in it to confirm the request.', 'supportivo-ticketing-helpdesk'); ?>
        </div>
    <?php elseif ($erasure_state === 'failed'): ?>
        <div class="spv-alert spv-alert--error">
            <p><?php esc_html_e('The request could not be sent. Please try again later.', 'supportivo-ticketing-helpdesk'); ?></p>
        </div>
    <?php endif; ?>

    <section class="spv-profile-erasure" aria-labelledby="spv-erasure-title">
        <h3 id="spv-erasure-title" class="spv-profile-erasure__title"><?php esc_html_e('Delete my data', 'supportivo-ticketing-helpdesk'); ?></h3>
        <p class="spv-profile-erasure__text">
            <?php esc_html_e('You can ask the site owner to delete your personal data. You confirm the request from the email we send you, and the site owner then handles it. Your account and your support hours are kept.', 'supportivo-ticketing-helpdesk'); ?>
        </p>
        <?php if ($erasure_open): ?>
            <p class="spv-profile-erasure__pending" role="status">
                <strong><?php esc_html_e('Your request is pending.', 'supportivo-ticketing-helpdesk'); ?></strong>
                <?php esc_html_e('If you have not confirmed it yet, use the link in the email we sent you.', 'supportivo-ticketing-helpdesk'); ?>
            </p>
        <?php else: ?>
            <details class="spv-profile-erasure__ask">
                <summary class="spv-btn spv-btn--secondary"><?php esc_html_e('Request deletion of my data', 'supportivo-ticketing-helpdesk'); ?></summary>
                <form method="post" class="spv-profile-erasure__confirm" data-spv-submit-once>
                    <?php wp_nonce_field('supportivo_request_erasure_' . $user->ID, 'supportivo_erasure_nonce'); ?>
                    <p><?php esc_html_e('Are you sure? We will email you a link to confirm the request.', 'supportivo-ticketing-helpdesk'); ?></p>
                    <div class="spv-profile-erasure__actions">
                        <button type="submit" class="spv-btn spv-btn--primary"><?php esc_html_e('Yes, send the request', 'supportivo-ticketing-helpdesk'); ?></button>
                        <button type="button" class="spv-btn spv-btn--secondary" data-spv-erasure-cancel><?php esc_html_e('Cancel', 'supportivo-ticketing-helpdesk'); ?></button>
                    </div>
                </form>
            </details>
        <?php endif; ?>
    </section>
</div>
