<?php
defined('ABSPATH') || exit;

/**
 * Variables: $ticket_id, $ticket_title, $client_name, $staff_name, $message, $ticket_url, $site_name
 */

ob_start();
?>
<p style="margin:0 0 16px 0;">
    <?php printf(/* translators: %s: client name */ esc_html__('Hi %s,', 'supportivo-ticketing-helpdesk'), esc_html($client_name)); ?>
</p>

<p style="margin:0 0 24px 0;">
    <?php /* translators: %s: name of the staff member who replied */ printf(esc_html__('%s has replied to your support ticket.', 'supportivo-ticketing-helpdesk'), esc_html($staff_name)); ?>
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border-left:3px solid #94a3b8; border-radius:4px; margin:0 0 24px 0;">
<tr>
<td style="padding:16px 20px; font-size:14px; color:#334155; font-style:italic;">
    <?php echo nl2br(esc_html(supportivo_shown_text($message))); ?>
</td>
</tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" class="spv-email-btn" style="margin:0;">
<tr>
<td style="border-radius:6px; background-color:#0f172a;">
    <a href="<?php echo esc_url($ticket_url); ?>" style="display:inline-block; padding:12px 24px; color:#ffffff; text-decoration:none; font-weight:bold; font-size:14px;">
        <?php esc_html_e('View & Reply', 'supportivo-ticketing-helpdesk'); ?>
    </a>
</td>
</tr>
</table>
<?php
$content = ob_get_clean();
require SUPPORTIVO_PATH . 'emails/layout.php';
