<?php
defined('ABSPATH') || exit;

/**
 * Base email layout.
 * Expects: $content (string, already-built HTML), $site_name (string)
 */

$content   = $content ?? '';
$site_name = $site_name ?? get_bloginfo('name');
$year      = gmdate('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html($site_name); ?></title>
</head>
<body style="margin:0; padding:0; background-color:#f4f4f4; font-family:Arial, Helvetica, sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f4f4; padding:24px 0;">
<tr>
<td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px; max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden;">

<tr>
<td style="background-color:#0f172a; padding:24px 32px;">
<span style="font-size:20px; font-weight:bold; color:#ffffff;">Supportivo</span>
<div style="font-size:13px; color:#94a3b8; margin-top:4px;"><?php echo esc_html($site_name); ?></div>
</td>
</tr>

<tr>
<td style="padding:32px; color:#1e293b; font-size:15px; line-height:1.6;">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is pre-built HTML assembled by the calling template via esc_html()/esc_url()/nl2br(esc_html()) before ob_get_clean(), not raw user input
echo $content;
?>
</td>
</tr>

<tr>
<td style="padding:20px 32px; background-color:#f8fafc; border-top:1px solid #e2e8f0; font-size:12px; color:#64748b; line-height:1.6;">
<p style="margin:0 0 8px 0;">
<?php printf(esc_html__('You are receiving this email because you have an active support ticket. © %1$s %2$s', 'supportivo-ticketing-helpdesk'), esc_html($year), esc_html($site_name)); ?>
</p>
<p style="margin:0;">
<?php esc_html_e('To stop receiving these emails, visit your profile in the support portal and disable email notifications.', 'supportivo-ticketing-helpdesk'); ?>
</p>
</td>
</tr>

</table>
</td>
</tr>
</table>
</body>
</html>
