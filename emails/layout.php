<?php
defined('ABSPATH') || exit;

/**
 * Base email layout.
 * Expects: $content (string, already-built HTML), $site_name (string)
 */

$content   = $content ?? '';
// get_bloginfo('name') is stored with HTML entities (&amp;); decode once so
// esc_html() below does not print "&amp;amp;".
$site_name = wp_specialchars_decode($site_name ?? get_bloginfo('name'), ENT_QUOTES);
if ($site_name === '') {
    $site_name = wp_parse_url(home_url(), PHP_URL_HOST);
}
$year      = current_time('Y');
// Set by the staff templates: staff emails have no client opt-out.
$email_for_staff = !empty($email_for_staff);
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(str_replace('_', '-', isset($email_locale) && is_string($email_locale) && $email_locale !== '' ? $email_locale : determine_locale())); /* the recipient's language, the one the email is written in */ ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html($site_name); ?></title>
<style>
/* Phones: the email fills the screen and the button the width; a wide screen keeps the 600px layout. */
@media only screen and (max-width: 620px) {
  .spv-email-outer { padding: 0 !important; }
  .spv-email-box { width: 100% !important; border-radius: 0 !important; }
  .spv-email-head, .spv-email-foot { padding: 20px 16px !important; }
  .spv-email-body { padding: 24px 16px !important; }
  .spv-email-btn { width: 100% !important; }
  .spv-email-btn a { display: block !important; text-align: center !important; padding: 14px 16px !important; }
}
</style>
</head>
<body style="margin:0; padding:0; background-color:#f4f4f4; font-family:Arial, Helvetica, sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="spv-email-outer" style="background-color:#f4f4f4; padding:24px 0;">
<tr>
<td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" class="spv-email-box" style="width:600px; max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden;">

<tr>
<td class="spv-email-head" style="background-color:#0f172a; padding:24px 32px;">
<span style="font-size:20px; font-weight:bold; color:#ffffff;"><?php echo esc_html($site_name); ?></span>
</td>
</tr>

<tr>
<td class="spv-email-body" style="padding:32px; color:#1e293b; font-size:15px; line-height:1.6;">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is pre-built HTML assembled by the calling template via esc_html()/esc_url()/nl2br(esc_html()) before ob_get_clean(), not raw user input
echo $content;
?>
</td>
</tr>

<tr>
<td class="spv-email-foot" style="padding:20px 32px; background-color:#f8fafc; border-top:1px solid #e2e8f0; font-size:12px; color:#64748b; line-height:1.6;">
<?php if (isset($email_footer) && is_string($email_footer) && $email_footer !== '') : /* an email that is not about a ticket (login codes) */ ?>
<p style="margin:0 0 8px 0;"><?php echo esc_html($email_footer); ?></p>
<?php elseif (isset($email_footer) && $email_footer === false) : /* no line: the person has no ticket yet (Ushera bridge) */ ?>
<?php elseif ($email_for_staff) : ?>
<p style="margin:0 0 8px 0;">
<?php
/* translators: 1: year, 2: site name */
printf(esc_html__('You are receiving this email because you are on the support team. © %1$s %2$s', 'supportivo-ticketing-helpdesk'), esc_html($year), esc_html($site_name));
?>
</p>
<?php else : ?>
<p style="margin:0 0 8px 0;">
<?php /* translators: 1: year, 2: site name */ printf(esc_html__('You are receiving this email because you have an active support ticket. © %1$s %2$s', 'supportivo-ticketing-helpdesk'), esc_html($year), esc_html($site_name)); ?>
</p>
<?php if (function_exists('supportivo_profile_enabled') && supportivo_profile_enabled()) : ?>
<p style="margin:0;">
<?php esc_html_e('To stop receiving these emails, visit your profile in the support portal and disable email notifications.', 'supportivo-ticketing-helpdesk'); ?>
</p>
<?php endif; ?>
<?php endif; ?>
<p style="margin:12px 0 0 0; font-size:11px; color:#94a3b8;">
<?php
/* translators: %s: Supportivo, the plugin name */
printf(esc_html__('Powered by %s', 'supportivo-ticketing-helpdesk'), 'Supportivo');
?>
</p>
</td>
</tr>

</table>
</td>
</tr>
</table>
</body>
</html>
