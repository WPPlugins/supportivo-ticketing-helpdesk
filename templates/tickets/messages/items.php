<?php
defined('ABSPATH') || exit;

/**
 * Message cards of a ticket. Used by tickets/messages/list.php and by the
 * "Load Previous Messages" request (supportivo_load_messages).
 *
 * @var array $messages
 */
?>
<?php foreach ($messages as $message): ?>
    <?php
    $author = get_userdata($message->user_id);
    // Administrators and support agents (supportivo_is_support_agent).
    $is_staff = (bool) apply_filters('supportivo_is_support_agent', user_can($message->user_id, 'manage_options'), (int) $message->user_id, (int) ($message->ticket_id ?? 0));
    ?>

    <div class="message-card <?php echo $is_staff ? 'message-staff' : 'message-user'; ?>" data-message-id="<?php echo esc_attr($message->id); ?>">
        <div class="message-header">
            <div class="message-avatar">
                <?php echo get_avatar($message->user_id, 40, '', '', ['class' => 'avatar-img']); ?>
            </div>
            <div class="message-author-info">
                <div class="author-line">
                    <span class="author-name"><?php echo esc_html($author ? $author->display_name : __('Unknown', 'supportivo-ticketing-helpdesk')); ?></span>
                    <?php if ($is_staff): ?>
                        <span class="staff-badge"><?php esc_html_e('Support Agent', 'supportivo-ticketing-helpdesk'); ?></span>
                    <?php endif; ?>
                </div>
                <span class="message-time">
                    <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($message->created_at))); ?>
                </span>
            </div>
        </div>

        <div class="message-content">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- argument already escaped via esc_html(), wpautop() only wraps it in <p> tags
            echo wpautop(esc_html(supportivo_shown_text($message->message)));
            ?>
        </div>

        <?php
        $files = Supportivo_Files::get_by_object('message', $message->id);
        if (!empty($files)) :
        ?>
            <div class="message-attachments">
                <ul class="attachments-list">
                    <?php foreach ($files as $file): ?>
                        <li class="attachment-item">
                            <a
                                href="<?php echo esc_url(Supportivo_Files::preview_url($file->id)); ?>"
                                target="_blank"
                                rel="noopener">
                                <?php echo esc_html($file->original_name); ?>
                            </a>
                            <small>
                                (<?php
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- size_format() on an (int)-cast value, output is a numeric string with unit suffix, cannot contain markup
                                echo size_format((int) $file->file_size);
                                ?>)
                            </small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
