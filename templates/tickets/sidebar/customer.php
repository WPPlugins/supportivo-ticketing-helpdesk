<?php
defined('ABSPATH') || exit;

?>

<?php if ($user): ?>
    <div class="sidebar-card">
        <h3 class="sidebar-title"><?php esc_html_e('Customer', 'supportivo-ticketing-helpdesk'); ?></h3>

        <div class="customer-info">
            <?php echo get_avatar($user->ID, 40, '', '', ['class' => 'customer-avatar']); ?>
            <div class="customer-details">
                <span class="customer-name"><?php echo esc_html($user->display_name); ?></span>
                <span class="customer-email"><?php echo esc_html($user->user_email); ?></span>
            </div>
        </div>

        <a href="<?php echo esc_url(get_permalink(get_option('supportivo_page_profile', 0)) ?: get_author_posts_url($user->ID)); ?>" class="view-profile-button">
            <svg class="button-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                <path d="m15 3 6 6m0-6v6m0-6h-6" />
            </svg>
            <?php esc_html_e('View Profile', 'supportivo-ticketing-helpdesk'); ?>
        </a>
    </div>
<?php endif; ?>