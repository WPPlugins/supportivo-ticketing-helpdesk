function copyTicketLink() {
    const url = window.location.href;
    const done = () => {
        (window.supportivoToast || window.alert)(supportivoUiI18n.copiedClipboard || 'Ticket link copied to clipboard!', 'success');
    };
    // navigator.clipboard exists only on HTTPS (and localhost): elsewhere
    // copy through a hidden text field.
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(done).catch(() => fallbackCopy(url, done));
        return;
    }
    fallbackCopy(url, done);
}

function fallbackCopy(text, done) {
    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    document.body.removeChild(field);
    if (ok) {
        done();
    } else {
        window.prompt(supportivoUiI18n.copyThisLink || 'Copy this link:', text);
    }
}

// Handle reply form submission
jQuery(document).ready(function ($) {

    // Handle load previous messages
    $(document).on('click', '#supportivo-load-previous', function () {
        const $btn = $(this);
        const ticketId = $btn.data('ticket');
        const $list = $('#supportivo-messages-list');

        if (!$list.length || !ticketId) return;

        const $first = $list.find('[data-message-id]').first();
        const beforeId = $first.length ? parseInt($first.data('message-id'), 10) : 0;

        // Prevent spam clicks
        $btn.prop('disabled', true).text(supportivoUiI18n.loadingOld || 'Loading...');

        $.post(SUPPORTIVO.ajax_url, {
            action: 'supportivo_load_messages',
            security: SUPPORTIVO.nonce_send_message,
            ticket_id: ticketId,
            before_id: beforeId
        }, function (res) {
            if (!res || !res.success) {
                $btn.prop('disabled', false).text(supportivoUiI18n.loadPrevious || 'Load Previous Messages');
                if (window.supportivoLoadFailed) { supportivoLoadFailed(); }
                return;
            }

            // Nothing new
            if (!res.data || !res.data.html) {
                $btn.remove();
                return;
            }

            // Prepend messages, keeping the reader where they were
            const $chat = $('#supportivo-chat-messages');
            const prevHeight = $chat[0] ? $chat[0].scrollHeight : 0;
            $list.prepend(res.data.html);
            if ($chat[0]) {
                $chat.scrollTop($chat[0].scrollHeight - prevHeight);
            }

            if (!res.data.has_more) {
                $btn.remove();
            } else {
                $btn.prop('disabled', false).text(supportivoUiI18n.loadPrevious || 'Load Previous Messages');
            }
        }).fail(function (xhr) {
            // Network error or an error status: told, and the button works again.
            $btn.prop('disabled', false).text(supportivoUiI18n.loadPrevious || 'Load Previous Messages');
            if (window.supportivoLoadFailed) { supportivoLoadFailed(xhr); }
        });
    });
});