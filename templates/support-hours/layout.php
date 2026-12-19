<?php
defined('ABSPATH') || exit;

/**
 * Support Hours layout
 *
 * @var int    $balance_minutes
 * @var array  $entries
 * @var array|null $pagination
 * @var string $buy_url
 * @var bool   $hours_enabled
 */

$balance_hours = floor($balance_minutes / 60);
$balance_mins  = $balance_minutes % 60;
$hour_abbr = _x('h', 'hour abbreviation', 'supportivo-ticketing-helpdesk');
$minute_abbr = _x('m', 'minute abbreviation', 'supportivo-ticketing-helpdesk');

$balance_label = $balance_hours > 0
    ? $balance_hours . $hour_abbr . ' ' . ($balance_mins > 0 ? $balance_mins . $minute_abbr : '')
    : ($balance_minutes > 0 ? $balance_mins . $minute_abbr : '0' . $hour_abbr);

$source_labels = [
    'woocommerce'      => __('WooCommerce', 'supportivo-ticketing-helpdesk'),
    'admin_adjustment' => __('Admin', 'supportivo-ticketing-helpdesk'),
    'ticket_deduction' => __('Ticket', 'supportivo-ticketing-helpdesk'),
    'manual'           => __('Manual', 'supportivo-ticketing-helpdesk'),
    'subscription'     => __('Subscription', 'supportivo-ticketing-helpdesk'),
];
?>

<div class="supportivo-hours-wrap">

    <?php if (isset($hours_enabled) && !$hours_enabled) : ?>
    <?php // With Support Hours off no balance applies: say so, as the packages page does. ?>
    <div class="supportivo-empty"><?php esc_html_e('Support hours are not enabled.', 'supportivo-ticketing-helpdesk'); ?></div>
    <?php else : ?>
    <!-- Balance card -->
    <div class="supportivo-hours-balance">
        <div class="supportivo-hours-balance-info">
            <span class="supportivo-hours-label"><?php esc_html_e('Available Balance', 'supportivo-ticketing-helpdesk'); ?></span>
            <span class="supportivo-hours-value <?php echo $balance_minutes <= 0 ? 'no-hours' : ''; ?>">
                <?php echo esc_html(trim($balance_label)); ?>
            </span>
            <span class="supportivo-hours-sub">
                <?php
                if ($balance_minutes > 0) {
                    esc_html_e('Ready to use on support tickets', 'supportivo-ticketing-helpdesk');
                } else {
                    echo esc_html(apply_filters('supportivo_no_hours_notice', __('No support hours available.', 'supportivo-ticketing-helpdesk')));
                }
                ?>
            </span>
        </div>
        <?php // A buy button only where there is somewhere to buy: otherwise the contact line. ?>
        <?php if (has_action('supportivo_hours_buy_cta') && !empty($buy_url)) : ?>
            <?php do_action('supportivo_hours_buy_cta', $buy_url); ?>
        <?php else : ?>
            <p class="supportivo-hours-contact"><?php esc_html_e('Please contact your administrator to add support hours to your account.', 'supportivo-ticketing-helpdesk'); ?></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- History -->
    <div class="supportivo-hours-history">

        <div class="supportivo-hours-history-header">
            <h2><?php esc_html_e('History', 'supportivo-ticketing-helpdesk'); ?></h2>
        </div>

        <?php if (empty($entries)) : ?>
            <div class="supportivo-empty">
                <?php esc_html_e('No activity yet.', 'supportivo-ticketing-helpdesk'); ?>
            </div>
        <?php else : ?>
            <table class="supportivo-hours-table">
                <thead>
                    <tr>
                        <?php if (current_user_can('manage_options')) : ?>
                            <th><?php esc_html_e('User', 'supportivo-ticketing-helpdesk'); ?></th>
                        <?php endif; ?>
                        <th><?php esc_html_e('Date', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th><?php esc_html_e('Description', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th class="text-right"><?php esc_html_e('Minutes', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($entries as $entry) :
                        $is_credit  = (int) $entry->minutes > 0;
                        $abs_min    = abs((int) $entry->minutes);
                        $hours_disp = floor($abs_min / 60);
                        $mins_disp  = $abs_min % 60;
                        $time_label = $hours_disp > 0
                            ? $hours_disp . $hour_abbr . ' ' . ($mins_disp > 0 ? $mins_disp . $minute_abbr : '')
                            : $mins_disp . $minute_abbr;
                        $parsed      = Supportivo_Support_Hours::parse_entry_display($entry);
                        $source      = $parsed['source_label'];
                        $description = $parsed['description'];
                    ?>
                        <tr>
                            <?php if (current_user_can('manage_options')) :
                                $entry_user = get_userdata($entry->user_id);
                            ?>
                                <td class="supportivo-hours-date">
                                    <?php echo esc_html($entry_user ? $entry_user->display_name : '#' . $entry->user_id); ?>
                                </td>
                            <?php endif; ?>
                            <td class="supportivo-hours-date">
                                <?php echo esc_html(date_i18n('d M Y', strtotime($entry->created_at))); ?>
                            </td>
                            <td>
                                <?php echo esc_html($description); ?>
                            </td>
                            <td>
                                <span class="supportivo-source-badge">
                                    <?php echo esc_html($source); ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <span class="supportivo-hours-amount <?php echo $is_credit ? 'credit' : 'debit'; ?>">
                                    <?php echo $is_credit ? '+' : '−'; ?>
                                    <?php echo esc_html(trim($time_label)); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (!empty($pagination) && $pagination['total_pages'] > 1) : ?>
                <div class="supportivo-pagination">
                    <?php if ($pagination['has_prev']) : ?>
                        <a href="<?php echo esc_url($pagination['prev_url']); ?>"><?php esc_html_e('← Previous', 'supportivo-ticketing-helpdesk'); ?></a>
                    <?php endif; ?>
                    <span><?php
                        /* translators: 1: current page, 2: number of pages */
                        printf(esc_html__('Page %1$d of %2$d', 'supportivo-ticketing-helpdesk'), (int) $pagination['current_page'], (int) $pagination['total_pages']);
                    ?></span>
                    <?php if ($pagination['has_next']) : ?>
                        <a href="<?php echo esc_url($pagination['next_url']); ?>"><?php esc_html_e('Next →', 'supportivo-ticketing-helpdesk'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

    </div>

</div>