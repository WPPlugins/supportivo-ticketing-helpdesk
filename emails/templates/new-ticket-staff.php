<?php
defined('ABSPATH') || exit;

/**
 * Variables: $ticket_id, $ticket_title, $client_name, $client_email, $ticket_url, $site_name
 */

ob_start();
?>
<p style="margin:0 0 16px 0; font-size:17px; font-weight:bold; color:#0f172a;">
    <?php esc_html_e('New support ticket opened', 'supportivo-ticketing-helpdesk'); ?>
</p>

<p style="margin:0 0 24px 0;">
    <?php esc_html_e('A new ticket has been submitted and requires your attention.', 'supportivo-ticketing-helpdesk'); ?>
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; margin:0 0 24px 0;">
<tr>
<td style="padding:16px 20px;">
    <div style="font-size:13px; color:#64748b; margin-bottom:8px;">
        <?php printf(/* translators: %d: ticket number */ esc_html__('Ticket #%d', 'supportivo-ticketing-helpdesk'), (int) $ticket_id); ?>
    </div>
    <div style="font-size:15px; font-weight:bold; color:#0f172a; margin-bottom:12px;">
        <?php echo esc_html(supportivo_shown_text($ticket_title)); ?>
    </div>
    <div style="font-size:13px; color:#334155; margin-bottom:2px;">
        <strong><?php esc_html_e('Client:', 'supportivo-ticketing-helpdesk'); ?></strong> <?php echo esc_html($client_name); ?>
    </div>
    <div style="font-size:13px; color:#334155;">
        <strong><?php esc_html_e('Email:', 'supportivo-ticketing-helpdesk'); ?></strong> <?php echo esc_html($client_email); ?>
    </div>
</td>
</tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" class="spv-email-btn" style="margin:0;">
<tr>
<td style="border-radius:6px; background-color:#0f172a;">
    <a href="<?php echo esc_url($ticket_url); ?>" style="display:inline-block; padding:12px 24px; color:#ffffff; text-decoration:none; font-weight:bold; font-size:14px;">
        <?php esc_html_e('View Ticket in Dashboard', 'supportivo-ticketing-helpdesk'); ?>
    </a>
</td>
</tr>
</table>
<?php
$content = ob_get_clean();
$email_for_staff = true; // the footer speaks to the team, not to a client
require SUPPORTIVO_PATH . 'emails/layout.php';
