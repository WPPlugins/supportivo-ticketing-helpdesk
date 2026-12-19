/**
 * ESCAPE HTML (SAFE)
 */
function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\n/g, '<br>');
}

function supportivoBool(val) {
    return val === true || val === 1 || val === '1';
}

/**
 * A list could not be loaded: says so. A refused request (400, 403) means that
 * the page is too old or the person signed out: trying again would not help.
 * The page may be closing (status 0): told only if it is still here.
 */
function supportivoLoadFailed(xhr) {
    const i18n = window.supportivoI18n || {};
    const old = xhr && (xhr.status === 400 || xhr.status === 403);
    const text = old
        ? (i18n.pageExpired || 'This page has been open for too long. Please reload it and try again.')
        : (i18n.errorOccurred || 'An error occurred. Please try again.');
    setTimeout(function () { supportivoToast(text, 'error'); }, xhr && xhr.status === 0 ? 600 : 0);
}

/**
 * Plugin message (toast) in place of the browser's own dialog. With
 * { afterRedirect: true } the message is kept in sessionStorage and shown
 * on the next page, e.g. the new ticket after "Create Ticket".
 */
function supportivoToast(message, type, options) {
    message = String(message ?? '');
    type = type === 'error' ? 'error' : 'success';
    if (!message) return;

    if (options && options.afterRedirect) {
        try {
            window.sessionStorage.setItem('supportivo_toast', JSON.stringify({ message, type }));
            return;
        } catch (e) { /* storage off: show it now */ }
    }

    let region = document.getElementById('supportivo-toasts');
    if (!region) {
        region = document.createElement('div');
        region.id = 'supportivo-toasts';
        region.className = 'supportivo-toasts';
        region.setAttribute('aria-live', 'polite');
        document.body.appendChild(region);
    }

    const toast = document.createElement('div');
    toast.className = 'supportivo-toast supportivo-toast--' + type;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.textContent = message;
    region.appendChild(toast);

    setTimeout(() => toast.classList.add('is-leaving'), type === 'error' ? 7000 : 4000);
    setTimeout(() => toast.remove(), type === 'error' ? 7400 : 4400);
}
window.supportivoToast = supportivoToast;

// A message kept for this page by supportivoToast(..., { afterRedirect: true }).
document.addEventListener('DOMContentLoaded', function () {
    let saved = null;
    try {
        saved = JSON.parse(window.sessionStorage.getItem('supportivo_toast') || 'null');
        window.sessionStorage.removeItem('supportivo_toast');
    } catch (e) { saved = null; }
    if (saved && saved.message) {
        supportivoToast(saved.message, saved.type);
    }
});

function supportivoInt(val) {
    const n = parseInt(val, 10);
    return isNaN(n) ? 0 : n;
}

/**
 * APPEND MESSAGE (theme-safe, GLOBAL)
 */
function appendMessage(msg) {

    const container = document.querySelector(
        '#supportivo-chat-messages[data-supportivo-theme="1"]'
    );

    if (!container) return;

    const wrapper = document.createElement('div');
    wrapper.className = 'flex justify-end';

    wrapper.innerHTML = `
        <div class="max-w-xl text-right">
            <div class="text-xs text-slate-500 mb-1">
                ${escapeHtml(msg.user)} • ${escapeHtml(msg.time)}
            </div>
            <div class="bg-slate-800 text-white rounded-2xl rounded-tr-sm px-5 py-3">
                ${escapeHtml(msg.message)}
            </div>
        </div>
    `;

    container.appendChild(wrapper);
}

/**
 * SCROLL CHAT TO BOTTOM (SAFE)
 */
function scrollChatToBottom(force = false) {
    const container = document.getElementById('supportivo-chat-messages');
    if (!container) return;

    // requestAnimationFrame + timeout = guaranteed render
    requestAnimationFrame(() => {
        setTimeout(() => {
            container.scrollTop = container.scrollHeight;

            // optional double-pass for heavy layouts
            if (force) {
                setTimeout(() => {
                    container.scrollTop = container.scrollHeight;
                }, 150);
            }
        }, 50);
    });
}

jQuery(function ($) {

    /**
     * SEND CHAT MESSAGE (THEME MODE ONLY)
     */
    $(document).on('submit', '#supportivo-chat-form', function (e) {

        if (SUPPORTIVO.ui_mode !== 'theme') {
            return; // plugin mode → native POST
        }

        e.preventDefault();

        const $form = $(this);
        const message = $form.find('textarea[name="message"]').val().trim();

        if (!message) return;

        $.post(SUPPORTIVO.ajax_url, {
            action: 'supportivo_send_message',
            security: $form.find('input[name="security"]').val(),
            ticket_id: $form.find('input[name="ticket_id"]').val(),
            message
        }, function (res) {

            if (!res || !res.success) {
                supportivoToast(res?.data?.message || supportivoI18n.messageFailed || 'The message could not be sent.', 'error');
                return;
            }

            appendMessage(res.data);
            if (res.data.refused) {
                supportivoToast(res.data.refused, 'error');
            }
            $form.find('textarea').val('');
            scrollChatToBottom();
        }).fail(function () {
            supportivoToast(supportivoI18n.messageFailed || 'The message could not be sent.', 'error');
        });
    });

    /**
     * LOAD PREVIOUS MESSAGES (THEME MODE ONLY)
     */
    $(document).on('click', '#supportivo-load-previous', function () {

        // The plugin's own ticket page has #supportivo-messages-list and is
        // handled by tickets/single.js.
        if ($('#supportivo-messages-list').length) return;

        const container = $('#supportivo-chat-messages');
        if (!container.length) return;
        const first = container.find('[data-message-id]').first();
        const beforeId = first.data('message-id');

        $.post(SUPPORTIVO.ajax_url, {
            action: 'supportivo_load_messages',
            security: SUPPORTIVO.nonce_send_message,
            ticket_id: $(this).data('ticket'),
            before_id: beforeId
        }, function (res) {

            if (!res.success || !res.data.html) return;

            const prevHeight = container[0].scrollHeight;
            container.prepend(res.data.html);

            // small visual feedback
            container.addClass('supportivo-loaded');

            // preserve scroll position
            requestAnimationFrame(() => {
                const newHeight = container[0].scrollHeight;
                container.scrollTop(newHeight - prevHeight + 20);
            });

            // remove highlight
            setTimeout(() => {
                container.removeClass('supportivo-loaded');
            }, 600);

            if (!res.data.has_more) {
                $('#supportivo-load-previous').remove();
            }
        }).fail(supportivoLoadFailed);
    });

    // Plugin mode: "Load Previous Messages" is handled once, in
    // assets/js/tickets/single.js (two handlers here loaded every batch twice).

    /**
     * =================================================================
     * MODAL FUNCTIONALITY - NEW TICKET FORM
     * =================================================================
     */

    // Open modal
    $(document).on('click', '.supportivo-open-create', function () {

        const modal = document.getElementById('supportivo-create-modal');
        if (!modal) return;

        // Άνοιγμα modal
        modal.classList.add('active');

        // Περιμένουμε να "δέσει" το DOM του modal
        setTimeout(() => {

            if (typeof SUPPORTIVO === 'undefined') {
                return;
            }

            const form = document.getElementById('supportivo-new-ticket-form');
            const noHours = document.getElementById('supportivo-create-no-hours');

            if (!form || !noHours) {
                return;
            }

            const hoursEnabled = supportivoBool(SUPPORTIVO.support_hours_enabled);
            const hoursRequired = supportivoBool(SUPPORTIVO.support_hours_required);
            const balance = supportivoInt(SUPPORTIVO.support_hours_balance);

            const blockCreate = hoursEnabled && hoursRequired && balance <= 0;

            if (blockCreate) {
                form.style.display = 'none';
                noHours.style.display = 'block';
            } else {
                noHours.style.display = 'none';
                form.style.display = 'block';
            }

        }, 50); // ⬅️ κρίσιμο για template-render timing
    });

    // Close modal
    $('[data-close-modal]').on('click', function () {
        $('#supportivo-create-modal').removeClass('active');
    });

    // Close on outside click
    $('.supportivo-create-overlay').on('click', function (e) {
        if ($(e.target).hasClass('supportivo-create-overlay')) {
            $(this).removeClass('active');
        }
    });

    /**
     * =================================================================
     * CASCADING DROPDOWNS - NEW TICKET FORM
     * =================================================================
     */

    // Check if the form exists on this page (supports both old and modal format)
    if ($('#supportivo-create-ticket-form').length > 0 || $('#supportivo-new-ticket-form').length > 0) {

        // Categories, subcategories and their fields are Premium: they live in
        // pro/assets/js/ticket-categories.js, which also clears them when the
        // form is reset (event supportivo:ticket-form-reset).

        /**
         * FORM SUBMISSION HANDLER (supports both old and modal format)
         */
        $('#supportivo-create-ticket-form, #supportivo-new-ticket-form').on('submit', function (e) {
            e.preventDefault();

            const $form = $(this);
            const $submitBtn = $form.find('button[type="submit"]');
            const $modal = $('#supportivo-create-modal');
            const isModal = $modal.length > 0;

            // For modal format
            if (isModal) {
                $submitBtn.prop('disabled', true).text(supportivoI18n.creating || 'Creating...');
                $form.addClass('loading');
            } else {
                // For old format
                const $spinner = $form.find('.spinner');
                const $message = $('#form-message');
                $submitBtn.prop('disabled', true);
                $spinner.show();
                $message.hide().removeClass('success error');
            }

            // Create FormData for file uploads
            const formData = new FormData(this);

            $.ajax({
                url: supportivoAjax.ajaxurl || SUPPORTIVO.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function (response) {
                    if (response.success) {
                        // Reset form
                        $form[0].reset();
                        $form.trigger('supportivo:ticket-form-reset');

                        if (isModal) {
                            // Modal format: close modal and redirect
                            $modal.removeClass('active');
                            const created = response.data.message || supportivoI18n.ticketCreated || 'Ticket created successfully!';

                            if (response.data.redirect) {
                                supportivoToast(created, 'success', { afterRedirect: true });
                                window.location.href = response.data.redirect;
                            } else {
                                supportivoToast(created, 'success');
                            }
                        } else {
                            // Old format: show message and redirect after delay
                            const $message = $('#form-message');
                            $message.addClass('success')
                                .text(response.data.message || supportivoI18n.ticketCreated || 'Ticket created successfully!')
                                .show();

                            setTimeout(function () {
                                window.location.href = response.data.redirect || '/tickets';
                            }, 2000);
                        }
                    } else {
                        if (isModal) {
                            supportivoToast(response.data.message || supportivoI18n.errorOccurred || 'An error occurred. Please try again.', 'error');
                        } else {
                            const $message = $('#form-message');
                            $message.addClass('error')
                                .text(response.data.message || supportivoI18n.errorOccurred || 'An error occurred. Please try again.')
                                .show();
                        }
                    }
                },
                error: function (xhr, _status, error) {
                    console.error('AJAX Error (create_ticket):', error);

                    // A refusal (400/500) carries the server's reason: show it.
                    const reason = (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || '';
                    const text = reason || supportivoI18n.errorOccurred || 'An error occurred. Please try again.';

                    if (isModal) {
                        supportivoToast(text, 'error');
                    } else {
                        const $message = $('#form-message');
                        $message.addClass('error').text(text).show();
                    }
                },
                complete: function () {
                    if (isModal) {
                        $submitBtn.prop('disabled', false).text(supportivoI18n.createTicket || 'Create Ticket');
                        $form.removeClass('loading');
                    } else {
                        $submitBtn.prop('disabled', false);
                        const $spinner = $form.find('.spinner');
                        $spinner.hide();
                    }
                }
            });
        });
    }

});

// TICKET LIST FILTERING
jQuery(function ($) {

    // debounce για να μην βαράει 200 ajax calls
    let t = null;

    function loadTickets(page = 1) {
        $.post(SUPPORTIVO.ajax_url, {
            action: 'supportivo_filter_tickets',
            nonce: supportivoAjax.nonce,
            search: $('#supportivo-search').val(),
            status: $('#supportivo-status').val(),
            page: page
        }, function (res) {
            if (res && res.success) {
                $('#supportivo-tickets-wrap').html(res.data.html);
                $('#supportivo-tickets-pagination').html(res.data.pagination || '');
            } else {
                supportivoToast((res && res.data && res.data.message) || supportivoI18n.errorOccurred || 'An error occurred. Please try again.', 'error');
            }
        }).fail(supportivoLoadFailed);
    }

    $(document).on('input', '#supportivo-search', function () {
        clearTimeout(t);
        t = setTimeout(function () {
            loadTickets(1);
        }, 250);
    });

    $(document).on('change', '#supportivo-status', function () {
        loadTickets(1);
    });

    // Pagination clicks (AJAX)
    $(document).on('click', '#supportivo-tickets-pagination a', function (e) {
        e.preventDefault();

        // πιάσε page από href
        const href = $(this).attr('href') || '';
        const m = href.match(/paged=(\d+)/);
        const page = m ? parseInt(m[1], 10) : 1;

        loadTickets(page);
    });

});