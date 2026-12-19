<?php
defined('ABSPATH') || exit;

/**
 * Variables: $ticket_id, $ticket_title, $client_name, $ticket_url, $site_name
 */

ob_start();
?>
<p style="margin:0 0 16px 0;">
    <?php /* translators: %s: client name */ printf(esc_html__('Hi %s,', 'supportivo-ticketing-helpdesk'), esc_html($client_name)); ?>
</p>

<p style="margin:0 0 24px 0;">
    <?php esc_html_e("We've received your support request and will get back to you as soon as possible.", 'supportivo-ticketing-helpdesk'); ?>
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; margin:0 0 24px 0;">
<tr>
<td style="padding:16px 20px;">
    <div style="font-size:13px; color:#64748b; margin-bottom:4px;">
        <?php /* translators: %d: ticket number */ printf(esc_html__('Ticket #%d', 'supportivo-ticketing-helpdesk'), (int) $ticket_id); ?>
    </div>
    <div style="font-size:15px; font-weight:bold; color:#0f172a;">
        <?php echo esc_html(supportivo_shown_text($ticket_title)); ?>
    </div>
</td>
</tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" class="spv-email-btn" style="margin:0 0 24px 0;">
<tr>
<td style="border-radius:6px; background-color:#0f172a;">
    <a href="<?php echo esc_url($ticket_url); ?>" style="display:inline-block; padding:12px 24px; color:#ffffff; text-decoration:none; font-weight:bold; font-size:14px;">
        <?php esc_html_e('View Your Ticket', 'supportivo-ticketing-helpdesk'); ?>
    </a>
</td>
</tr>
</table>

<p style="margin:0;">
    <?php esc_html_e('Our team will review your request and respond shortly.', 'supportivo-ticketing-helpdesk'); ?>
</p>
<?php
$content = ob_get_clean();
require SUPPORTIVO_PATH . 'emails/layout.php';
