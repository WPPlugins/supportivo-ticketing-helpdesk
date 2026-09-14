function copyTicketLink() {
    const url = window.location.href;
    navigator.clipboard.writeText(url).then(() => {
        alert(supportivoUiI18n.copiedClipboard || 'Ticket link copied to clipboard!');
    });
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
                return;
            }

            // Nothing new
            if (!res.data || !res.data.html) {
                $btn.remove();
                return;
            }

            // Prepend messages
            $list.prepend(res.data.html);

            if (!res.data.has_more) {
                $btn.remove();
            } else {
                $btn.prop('disabled', false).text(supportivoUiI18n.loadPrevious || 'Load Previous Messages');
            }
        });
    });
});