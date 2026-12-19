<?php
defined('ABSPATH') || exit;

/**
 * Dashboard layout
 * Works standalone (plugin CSS) AND with theme (Tailwind classes)
 *
 * @var int   $balance_minutes
 * @var int   $open_count
 * @var array $tickets
 * @var bool  $hours_enabled
 * @var string $buy_url
 */

$hours_enabled = !empty($hours_enabled);
$buy_url       = isset($buy_url) ? (string) $buy_url : '';

$balance_hours = floor($balance_minutes / 60);
$balance_mins  = $balance_minutes % 60;
$hour_abbr     = _x('h', 'hour abbreviation', 'supportivo-ticketing-helpdesk');
$minute_abbr   = _x('m', 'minute abbreviation', 'supportivo-ticketing-helpdesk');
$balance_label = $balance_hours > 0
    ? $balance_hours . $hour_abbr . ' ' . ($balance_mins > 0 ? $balance_mins . $minute_abbr : '')
    : ($balance_minutes > 0 ? $balance_mins . $minute_abbr : '0' . $hour_abbr);

$status_labels = [
    'open'        => __('Open', 'supportivo-ticketing-helpdesk'),
    'in_progress' => __('In Progress', 'supportivo-ticketing-helpdesk'),
    'waiting'     => __('Waiting', 'supportivo-ticketing-helpdesk'),
    'closed'      => __('Closed', 'supportivo-ticketing-helpdesk'),
];

$tickets_url       = apply_filters('supportivo_dashboard_tickets_url', supportivo_page_url('tickets'));
$support_hours_url = apply_filters('supportivo_dashboard_support_hours_url', supportivo_page_url('support-hours'));
// Same fix as includes/class-ajax.php create_ticket() etc. — resolve the
// actual configured "Ticket" page instead of a hardcoded '/ticket/' path,
// which 404'd on a plain-permalink site. $tickets_url/$support_hours_url
// above have the same latent issue but aren't part of this fix — no
// confirmed live breakage for those two, unlike this one (see line ~104
// below, where every ticket row on this Dashboard links through it).
$ticket_page_id  = (int) get_option('supportivo_page_ticket', 0);
$ticket_base_url = $ticket_page_id
    ? get_permalink($ticket_page_id)
    : apply_filters('supportivo_dashboard_ticket_url', site_url('/ticket/'));
?>

<div class="supportivo-dashboard-wrap">

    <div class="supportivo-cards">

        <?php if ($hours_enabled) : ?>
        <!-- Support Hours -->
        <div class="supportivo-card">
            <span class="supportivo-card-label"><?php esc_html_e('Support Hours', 'supportivo-ticketing-helpdesk'); ?></span>
            <span class="supportivo-card-value <?php echo $balance_minutes <= 0 ? 'no-hours' : ''; ?>">
                <?php echo esc_html(trim($balance_label)); ?>
            </span>
            <span class="supportivo-card-sub"><?php esc_html_e('Remaining balance', 'supportivo-ticketing-helpdesk'); ?></span>
            <a href="<?php echo esc_url($support_hours_url); ?>">
                <?php
                if ($buy_url !== '') {
                    esc_html_e('View history & buy hours →', 'supportivo-ticketing-helpdesk');
                } else {
                    esc_html_e('View history →', 'supportivo-ticketing-helpdesk');
                }
                ?>
            </a>
        </div>
        <?php endif; ?>

        <!-- Open Tickets -->
        <div class="supportivo-card">
            <span class="supportivo-card-label"><?php esc_html_e('Open Tickets', 'supportivo-ticketing-helpdesk'); ?></span>
            <span class="supportivo-card-value"><?php echo (int) $open_count; ?></span>
            <span class="supportivo-card-sub">
                <?php echo (isset($view_all) ? $view_all : Supportivo_Tickets::can_view_all())
                    ? esc_html__('From the last 5 (all users)', 'supportivo-ticketing-helpdesk')
                    : esc_html__('From your last 5 tickets', 'supportivo-ticketing-helpdesk');
                ?>
            </span>
            <a href="<?php echo esc_url($tickets_url); ?>">
                <?php esc_html_e('View all tickets →', 'supportivo-ticketing-helpdesk'); ?>
            </a>
        </div>

        <!-- Quick action -->
        <div class="supportivo-card dark">
            <span class="supportivo-card-label"><?php esc_html_e('Need help?', 'supportivo-ticketing-helpdesk'); ?></span>
            <span class="supportivo-card-value"><?php esc_html_e('Open a new ticket', 'supportivo-ticketing-helpdesk'); ?></span>
            <span class="supportivo-card-sub"><?php esc_html_e('Our team will get back to you shortly.', 'supportivo-ticketing-helpdesk'); ?></span>
            <a href="<?php echo esc_url($tickets_url); ?>" class="supportivo-card-btn">
                <?php esc_html_e('Create Ticket', 'supportivo-ticketing-helpdesk'); ?>
            </a>
        </div>

    </div>

    <!-- Recent Tickets -->
    <div class="supportivo-recent">

        <div class="supportivo-recent-header">
            <h2><?php esc_html_e('Recent Tickets', 'supportivo-ticketing-helpdesk'); ?></h2>
            <a href="<?php echo esc_url($tickets_url); ?>"><?php esc_html_e('View all →', 'supportivo-ticketing-helpdesk'); ?></a>
        </div>

        <?php if (empty($tickets)) : ?>
            <div class="supportivo-empty">
                <?php esc_html_e('No tickets yet.', 'supportivo-ticketing-helpdesk'); ?>
                <a href="<?php echo esc_url($tickets_url); ?>">
                    <?php esc_html_e('Create your first ticket →', 'supportivo-ticketing-helpdesk'); ?>
                </a>
            </div>
        <?php else : ?>
            <table>
                <thead>
                    <tr>
                        <th><?php esc_html_e('Title', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th><?php esc_html_e('Status', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th><?php esc_html_e('Created', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tickets as $ticket) :
                        $status      = $ticket->status ?? 'open';
                        $label       = Supportivo_Labels::status($status);
                        // add_query_arg(), not string concatenation — with
                        // Plain permalinks $ticket_base_url is already
                        // "...?page_id=14", and a second raw "?ticket_id="
                        // would produce an invalid "?page_id=14?ticket_id=..."
                        // query string.
                        $ticket_url  = add_query_arg('ticket_id', (int) $ticket->id, $ticket_base_url);
                    ?>
                        <tr onclick="window.location='<?php echo esc_url($ticket_url); ?>'">
                            <td>
                                <span class="ticket-id">#<?php echo (int) $ticket->id; ?></span>
                                <?php echo esc_html(supportivo_shown_text($ticket->title)); ?>
                            </td>
                            <td>
                                <span class="supportivo-badge <?php echo esc_attr($status); ?>">
                                    <?php echo esc_html($label); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html(date_i18n('d M Y', strtotime($ticket->created_at))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    </div>

</div>