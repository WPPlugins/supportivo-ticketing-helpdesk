<?php

defined( 'ABSPATH' ) || exit;
if ( !current_user_can( 'manage_options' ) ) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die( __( 'You do not have permission to access this page.', 'supportivo-ticketing-helpdesk' ) );
}
$user_id = ( isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0 );
$year = ( isset( $_GET['year'] ) ? absint( $_GET['year'] ) : (int) current_time( 'Y' ) );
$month = ( isset( $_GET['month'] ) ? absint( $_GET['month'] ) : (int) current_time( 'm' ) );
$page = ( isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1 );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
if ( !$user_id ) {
    wp_die( __( 'Invalid user.', 'supportivo-ticketing-helpdesk' ) );
}
$user = get_userdata( $user_id );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
if ( !$user ) {
    wp_die( __( 'User not found.', 'supportivo-ticketing-helpdesk' ) );
}
$per_page = 50;
$lifetime = Supportivo_Support_Hours_Report::get_user_lifetime_totals( $user_id );
$monthData = Supportivo_Support_Hours_Report::get_user_monthly_entries(
    $user_id,
    $year,
    $month,
    $page,
    $per_page
);
$entries = $monthData['entries'];
$total = (int) $monthData['total'];
$total_pages = ( $per_page > 0 ? (int) ceil( $total / $per_page ) : 1 );
$balance = Supportivo_Support_Hours::get_balance_minutes( $user_id );
$month_name = date_i18n( 'F Y', mktime(
    0,
    0,
    0,
    $month,
    1,
    $year
) );
$back_url = add_query_arg( [
    'page'  => 'supportivo-support-hours',
    'year'  => $year,
    'month' => $month,
], admin_url( 'admin.php' ) );
$base_url = add_query_arg( [
    'page'    => 'supportivo-support-hours-user',
    'user_id' => $user_id,
    'year'    => $year,
    'month'   => $month,
], admin_url( 'admin.php' ) );
// Avatar initials
$name = ( $user->display_name ?: $user->user_email );
$initials = strtoupper( mb_substr( $name, 0, 1 ) );
if ( strpos( $name, ' ' ) !== false ) {
    $parts = explode( ' ', $name );
    $initials = strtoupper( mb_substr( $parts[0], 0, 1 ) . mb_substr( end( $parts ), 0, 1 ) );
}
/* Styles/scripts are enqueued via Supportivo_Admin::render_support_hours_user() in includes/class-admin.php */
?>

<div id="supportivo-su-wrap">

    <!-- Header -->
    <div class="spv-user-header">
        <div class="spv-user-header-left">
            <div class="spv-user-avatar"><?php 
echo esc_html( $initials );
?></div>
            <div>
                <div class="spv-user-info-name"><?php 
echo esc_html( $name );
?></div>
                <div class="spv-user-info-email"><?php 
echo esc_html( $user->user_email );
?></div>
            </div>
        </div>
        <a href="<?php 
echo esc_url( $back_url );
?>" class="spv-btn spv-btn-ghost">
            ← <?php 
esc_html_e( 'Back to overview', 'supportivo-ticketing-helpdesk' );
?>
        </a>
    </div>

    <!-- Stats -->
    <div class="spv-user-stats">
        <div class="spv-stat-card balance">
            <div class="spv-stat-label"><?php 
esc_html_e( 'Balance', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-stat-value"><?php 
echo esc_html( Supportivo_Support_Hours_Report::format_minutes( $balance ) );
?></div>
        </div>
        <div class="spv-stat-card">
            <div class="spv-stat-label"><?php 
esc_html_e( 'Lifetime Credited', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-stat-value"><?php 
echo esc_html( Supportivo_Support_Hours_Report::format_minutes( $lifetime['credited_minutes'] ) );
?></div>
        </div>
        <div class="spv-stat-card">
            <div class="spv-stat-label"><?php 
esc_html_e( 'Lifetime Used', 'supportivo-ticketing-helpdesk' );
?></div>
            <div class="spv-stat-value"><?php 
echo esc_html( Supportivo_Support_Hours_Report::format_minutes( $lifetime['used_minutes'] ) );
?></div>
        </div>
    </div>

    <!-- Adjust Form -->
    <div class="spv-adjust-section">
        <div class="spv-adjust-title"><?php 
esc_html_e( 'Adjust Support Hours', 'supportivo-ticketing-helpdesk' );
?></div>
        <form method="post" action="<?php 
echo esc_url( admin_url( 'admin-post.php' ) );
?>">
            <?php 
wp_nonce_field( 'supportivo_adjust_hours' );
?>
            <input type="hidden" name="action" value="supportivo_adjust_hours">
            <input type="hidden" name="user_id" value="<?php 
echo (int) $user_id;
?>">
            <input type="hidden" name="year" value="<?php 
echo (int) $year;
?>">
            <input type="hidden" name="month" value="<?php 
echo (int) $month;
?>">

            <?php 
$show_expiry_field = false;
?>
            <div class="spv-adjust-grid<?php 
echo ( $show_expiry_field ? ' spv-adjust-grid-5' : '' );
?>">
                <div class="spv-field">
                    <label><?php 
esc_html_e( 'Minutes', 'supportivo-ticketing-helpdesk' );
?></label>
                    <input type="number" name="minutes" min="1" required placeholder="60">
                </div>
                <div class="spv-field">
                    <label><?php 
esc_html_e( 'Action', 'supportivo-ticketing-helpdesk' );
?></label>
                    <select name="direction" id="spv-adjust-direction">
                        <option value="add"><?php 
esc_html_e( 'Add minutes', 'supportivo-ticketing-helpdesk' );
?></option>
                        <option value="deduct"><?php 
esc_html_e( 'Deduct minutes', 'supportivo-ticketing-helpdesk' );
?></option>
                    </select>
                </div>
                <div class="spv-field">
                    <label><?php 
esc_html_e( 'Note', 'supportivo-ticketing-helpdesk' );
?></label>
                    <input type="text" name="note" placeholder="<?php 
esc_attr_e( 'Admin adjustment', 'supportivo-ticketing-helpdesk' );
?>">
                </div>
                <?php 
if ( $show_expiry_field ) {
    ?>
                <div class="spv-field" id="spv-expires-field">
                    <label><?php 
    esc_html_e( 'Expires on', 'supportivo-ticketing-helpdesk' );
    ?></label>
                    <input type="date" name="expires_on" min="<?php 
    echo esc_attr( gmdate( 'Y-m-d' ) );
    ?>">
                </div>
                <?php 
}
?>
                <div class="spv-field">
                    <label>&nbsp;</label>
                    <button type="submit" class="spv-btn spv-btn-primary" style="height:36px; width:100%;">
                        <?php 
esc_html_e( 'Apply', 'supportivo-ticketing-helpdesk' );
?>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- History Table -->
    <div class="spv-table-wrap">
        <div class="spv-table-header">
            <div>
                <div class="spv-table-header-title"><?php 
echo esc_html( $month_name );
?></div>
                <div class="spv-table-header-sub"><?php 
printf( esc_html( _n(
    '%d entry',
    '%d entries',
    $total,
    'supportivo-ticketing-helpdesk'
) ), (int) $total );
?></div>
            </div>
        </div>

        <table class="spv-table">
            <thead>
                <tr>
                    <th><?php 
esc_html_e( 'Date', 'supportivo-ticketing-helpdesk' );
?></th>
                    <th><?php 
esc_html_e( 'Minutes', 'supportivo-ticketing-helpdesk' );
?></th>
                    <th><?php 
esc_html_e( 'Source', 'supportivo-ticketing-helpdesk' );
?></th>
                    <th><?php 
esc_html_e( 'Ticket', 'supportivo-ticketing-helpdesk' );
?></th>
                    <th><?php 
esc_html_e( 'Note', 'supportivo-ticketing-helpdesk' );
?></th>
                    <th><?php 
esc_html_e( 'Expires', 'supportivo-ticketing-helpdesk' );
?></th>
                </tr>
            </thead>
            <tbody>
                <?php 
if ( empty( $entries ) ) {
    ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:#94a3b8;">
                            <?php 
    esc_html_e( 'No entries for this period.', 'supportivo-ticketing-helpdesk' );
    ?>
                        </td>
                    </tr>
                <?php 
} else {
    ?>
                    <?php 
    foreach ( $entries as $e ) {
        $mins = (int) $e['minutes'];
        $ticket_id = ( !empty( $e['ticket_id'] ) ? (int) $e['ticket_id'] : 0 );
        $parsed = Supportivo_Support_Hours::parse_entry_display( (object) $e );
        $is_credit = $mins > 0;
        // Badge class by source
        $src_raw = strtolower( $e['source'] ?? '' );
        $badge_cls = 'spv-source-badge';
        if ( str_contains( $src_raw, 'woocommerce' ) ) {
            $badge_cls .= ' woocommerce';
        } elseif ( str_contains( $src_raw, 'admin' ) ) {
            $badge_cls .= ' admin';
        } elseif ( str_contains( $src_raw, 'ticket' ) ) {
            $badge_cls .= ' ticket';
        }
        ?>
                        <tr>
                            <td style="color:#64748b; font-size:12px;">
                                <?php 
        echo esc_html( date_i18n( 'd M Y, H:i', strtotime( $e['created_at'] ) ) );
        ?>
                            </td>
                            <td>
                                <span class="<?php 
        echo ( $is_credit ? 'spv-min-pos' : 'spv-min-neg' );
        ?>">
                                    <?php 
        echo (( $is_credit ? '+' : '−' )) . esc_html( Supportivo_Support_Hours_Report::format_minutes( abs( $mins ) ) );
        ?>
                                </span>
                            </td>
                            <td>
                                <span class="<?php 
        echo esc_attr( $badge_cls );
        ?>">
                                    <?php 
        echo esc_html( $parsed['source_label'] );
        ?>
                                </span>
                            </td>
                            <td style="color:#94a3b8;">
                                <?php 
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ticket_id already cast to (int) at line 162, cannot contain markup
        echo ( $ticket_id ? '<a href="' . esc_url( admin_url( 'admin.php?page=supportivo-tickets&ticket_id=' . $ticket_id ) ) . '">#' . $ticket_id . '</a>' : '—' );
        ?>
                            </td>
                            <td style="color:#475569;"><?php 
        echo esc_html( $parsed['description'] );
        ?></td>
                            <td style="color:#94a3b8; font-size:12px;">
                                <?php 
        echo ( $is_credit && !empty( $e['expires_at'] ) ? esc_html( date_i18n( 'd M Y', strtotime( $e['expires_at'] ) ) ) : '—' );
        ?>
                            </td>
                        </tr>
                    <?php 
    }
    ?>
                <?php 
}
?>
            </tbody>
        </table>

        <?php 
if ( $total_pages > 1 ) {
    ?>
            <?php 
    $prev = ( $page > 1 ? add_query_arg( [
        'paged' => $page - 1,
    ], $base_url ) : '' );
    $next = ( $page < $total_pages ? add_query_arg( [
        'paged' => $page + 1,
    ], $base_url ) : '' );
    ?>
            <div class="spv-pagination">
                <span><?php 
    printf( esc_html__( 'Page %1$d of %2$d', 'supportivo-ticketing-helpdesk' ), (int) $page, (int) $total_pages );
    ?></span>
                <div class="spv-pagination-links">
                    <?php 
    if ( $prev ) {
        ?><a href="<?php 
        echo esc_url( $prev );
        ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px; font-size:12px;">← <?php 
        esc_html_e( 'Prev', 'supportivo-ticketing-helpdesk' );
        ?></a><?php 
    }
    ?>
                    <?php 
    if ( $next ) {
        ?><a href="<?php 
        echo esc_url( $next );
        ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px; font-size:12px;"><?php 
        esc_html_e( 'Next', 'supportivo-ticketing-helpdesk' );
        ?> →</a><?php 
    }
    ?>
                </div>
            </div>
        <?php 
}
?>
    </div>

</div>