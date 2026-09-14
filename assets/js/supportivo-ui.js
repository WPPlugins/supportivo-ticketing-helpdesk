jQuery(function ($) {

    /* ============================
       Create Ticket Modal
       ============================ */

    $('[data-close-modal]').on('click', closeModal);

    $('#supportivo-create-modal').on('click', function (e) {
        if (e.target === this) closeModal();
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') closeModal();
    });

    function closeModal() {
        $('#supportivo-create-modal').removeClass('active');
    }

    // /* ============================
    //    Chat UX
    //    ============================ */

    // function toggleSendButton($form) {
    //     const $textarea = $form.find('textarea[name="message"]');
    //     const $button = $form.find('button[type="submit"]');

    //     $button.prop('disabled', $textarea.val().trim().length === 0);
    // }

    // $(document).on('input', '#supportivo-chat-form textarea[name="message"]', function () {
    //     toggleSendButton($(this).closest('form'));
    //     showTypingIndicator();
    // });

    // $(document).on('keydown', '#supportivo-chat-form textarea[name="message"]', function (e) {

    //     if (e.key === 'Enter' && !e.shiftKey) {
    //         e.preventDefault();

    //         const $form = $(this).closest('form');
    //         toggleSendButton($form);

    //         if ($form.find('button[type="submit"]').prop('disabled')) {
    //             return;
    //         }

    //         if (SUPPORTIVO.ui_mode === 'theme') {
    //             // ⬅ αφήνουμε το supportivo.js να κάνει AJAX
    //             $form.trigger('submit');
    //         } else {
    //             $form[0].submit();
    //         }
    //     }
    // });

    // /* ============================
    //    Typing Indicator (i18n safe)
    //    ============================ */

    // let typingTimeout = null;

    // function showTypingIndicator() {
    //     const $indicator = $('#supportivo-typing-indicator');
    //     if (!$indicator.length) return;

    //     $indicator.removeClass('hidden');

    //     clearTimeout(typingTimeout);
    //     typingTimeout = setTimeout(() => {
    //         $indicator.addClass('hidden');
    //     }, 1200);
    // }

    /* ============================
       Scroll Chat to Bottom
       ============================ */

    const container = document.getElementById('supportivo-chat-messages');

    if (container) {
        // force = true για initial load
        scrollChatToBottom(true);
    }

});

document.addEventListener('click', function (e) {
    const openBtn = e.target.closest('[data-open-attachments]');
    if (!openBtn) return;

    e.preventDefault();
    e.stopPropagation();

    const modal = document.getElementById('supportivo-attachments-modal');
    modal.classList.add('is-open');
    loadUserFiles();
});

const attachmentsModal = document.getElementById('supportivo-attachments-modal');

if (attachmentsModal) {
    attachmentsModal.addEventListener('click', function (e) {

        // Close modal
        const closeBtn = e.target.closest('.modal-close');
        if (closeBtn) {
            e.preventDefault();
            e.stopPropagation();
            attachmentsModal.classList.remove('is-open');
            return;
        }

        // Select / unselect file
        const fileItem = e.target.closest('.file-item');
        if (fileItem) {
            e.preventDefault();
            e.stopPropagation();
            fileItem.classList.toggle('selected');
            return;
        }

        // Attach selected
        const attachBtn = e.target.closest('#supportivo-attach-confirm');
        if (attachBtn) {
            e.preventDefault();
            e.stopPropagation();

            const selected = attachmentsModal.querySelectorAll('.file-item.selected');
            const form = document.getElementById('supportivo-reply-form');
            if (!form) return;

            form.querySelectorAll('input[name="existing_files[]"]').forEach(el => el.remove());

            selected.forEach(item => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'existing_files[]';
                input.value = item.dataset.fileId;
                form.appendChild(input);
            });

            attachmentsModal.classList.remove('is-open');
        }
    });
}

/**
 * Load user files via AJAX
 */
function loadUserFiles() {

    const container = document.getElementById('supportivo-user-files');
    container.innerHTML = '<p>Loading…</p>';

    const formData = new FormData();
    formData.append('action', 'supportivo_get_user_files');
    formData.append('nonce', supportivoFiles.nonce);

    fetch(supportivoFiles.ajaxurl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData
    })
        .then(r => r.json())
        .then(res => {

            if (!res.success || !res.data.length) {
                container.innerHTML = '<p class="empty">No files found</p>';
                return;
            }

            container.innerHTML = '';

            res.data.forEach(file => {
                const div = document.createElement('div');
                div.className = 'file-item';
                div.dataset.fileId = file.id;

                div.innerHTML = `
                <strong>${file.name}</strong>
                <small>${file.size}</small>
            `;

                container.appendChild(div);
            });
        });
}

(function () {

    const uploadInput = document.getElementById('supportivo-upload-input');
    if (!uploadInput) return; // ΤΩΡΑ ΕΠΙΤΡΕΠΕΤΑΙ

    // detect context
    const isCreateTicket =
        document.querySelector('[data-supportivo-context="create"]') !== null;

    const dropzoneText = document.querySelector('.dropzone-text');
    const dropzoneHint = document.querySelector('.dropzone-hint');

    const uploadList = document.getElementById('supportivo-uploaded-files');

    // -------------------------
    // Hint text
    // -------------------------
    (function updateDropzoneHint() {

        if (typeof supportivoFiles === 'undefined') return;
        if (!dropzoneHint) return;

        const exts = (supportivoFiles.allowedExts || [])
            .map(e => e.toUpperCase())
            .join(', ');

        const size = supportivoFiles.maxSizeMB || 20;
        dropzoneHint.innerText = `${exts} up to ${size}MB`;

    })();

    // -------------------------
    // File selection
    // -------------------------
    uploadInput.addEventListener('change', function () {
        if (!this.files.length) return;

        const allowed = (supportivoFiles.allowedExts || []).map(e => e.toLowerCase());
        const maxSize = (supportivoFiles.maxSizeMB || 20) * 1024 * 1024;

        const validFiles = [];
        const rejected = [];

        Array.from(this.files).forEach(file => {
            const ext = file.name.split('.').pop().toLowerCase();

            if (!allowed.includes(ext)) {
                rejected.push(`${file.name} (type not allowed)`);
                return;
            }

            if (file.size > maxSize) {
                rejected.push(`${file.name} (too large)`);
                return;
            }

            validFiles.push(file);
        });

        // rebuild FileList
        const dt = new DataTransfer();
        validFiles.forEach(f => dt.items.add(f));
        uploadInput.files = dt.files;

        if (uploadList) {
            uploadList.innerHTML = '';
            uploadList.style.display = 'block';
        }

        if (rejected.length) {
            if (dropzoneText) {
                dropzoneText.innerHTML = `<strong>Some files were rejected</strong>`;
            }
            if (dropzoneHint) {
                dropzoneHint.innerHTML = rejected.join('<br>');
                dropzoneHint.style.display = 'block';
            }
        } else {
            if (dropzoneText) {
                dropzoneText.innerHTML = `<strong>File Dropped Successfully!</strong>`;
            }
            if (dropzoneHint) {
                dropzoneHint.style.display = 'none';
            }
        }

        validFiles.forEach((file, index) => {
            if (!uploadList) return;

            const li = document.createElement('li');
            li.innerHTML = `
                <span>${file.name}</span>
                <span class="remove-file" data-index="${index}">
                    ✕
                </span>
            `;
            uploadList.appendChild(li);
        });
    });

})();

document.addEventListener('click', function (e) {
    const removeBtn = e.target.closest('.remove-file');
    if (!removeBtn) return;

    const index = removeBtn.dataset.index;
    const input = document.getElementById('supportivo-upload-input');
    if (!input) return;

    const dt = new DataTransfer();
    Array.from(input.files).forEach((file, i) => {
        if (i != index) dt.items.add(file);
    });

    input.files = dt.files;

    removeBtn.closest('li').remove();

    if (!input.files.length) {
        document.querySelector('.dropzone-text').innerHTML =
            '<strong>Drop files here</strong> or <span>browse</span>';
        document.querySelector('.dropzone-hint').style.display = 'block';
    }
});

(function () {
    const confirmBtn = document.getElementById('supportivo-attach-confirm');
    const form = document.getElementById('supportivo-reply-form');
    const modal = document.getElementById('supportivo-attachments-modal');
    const listWrap = document.getElementById('supportivo-selected-files');
    const uploadInput = document.getElementById('supportivo-upload-input');

    if (!confirmBtn || !form || !modal || !listWrap || !uploadInput) {
        return;
    }

    const list = listWrap.querySelector('.selected-files-list');
    if (!list) {
        return;
    }

    confirmBtn.addEventListener('click', function () {

        /**
         * =====================================
         * EXISTING FILES (My files)
         * =====================================
         */
        const selectedItems = document.querySelectorAll(
            '#supportivo-user-files .file-item.selected'
        );

        selectedItems.forEach(item => {
            const id = item.dataset.fileId;
            const name =
                item.querySelector('strong')?.innerText?.trim() || 'File';

            if (!id) return;

            // μην ξαναβάζεις ίδιο αρχείο
            if (
                form.querySelector(
                    `input[name="existing_files[]"][value="${id}"]`
                )
            ) {
                return;
            }

            // hidden input για POST
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'existing_files[]';
            input.value = id;
            input.dataset.fileId = id;

            form.appendChild(input);

            // UI row
            const li = document.createElement('li');
            li.className = 'selected-file';
            li.dataset.fileId = id;
            li.dataset.source = 'existing';

            li.innerHTML = `
                <span class="file-name">${name}</span>
                <span class="remove-file" title="Remove">
                    <svg xmlns="http://www.w3.org/2000/svg"
                        width="16" height="16"
                        viewBox="0 0 24 24"
                        fill="none" stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M18 6 6 18"></path>
                        <path d="M6 6 18 18"></path>
                    </svg>
                </span>
            `;

            list.appendChild(li);
            item.classList.remove('selected');
        });

        /**
         * =====================================
         * UPLOADED FILES (NEW)
         * =====================================
         */
        if (uploadInput.files.length) {
            Array.from(uploadInput.files).forEach(file => {

                // μην ξαναβάλεις ίδιο filename
                if (
                    list.querySelector(
                        `.selected-file[data-name="${file.name}"]`
                    )
                ) {
                    return;
                }

                const li = document.createElement('li');
                li.className = 'selected-file';
                li.dataset.name = file.name;
                li.dataset.source = 'upload';

                li.innerHTML = `
                    <span class="file-name">${file.name}</span>
                    <span class="remove-file" title="Remove">
                        <svg xmlns="http://www.w3.org/2000/svg"
                            width="16" height="16"
                            viewBox="0 0 24 24"
                            fill="none" stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="M18 6 6 18"></path>
                            <path d="M6 6 18 18"></path>
                        </svg>
                    </span>
                `;

                list.appendChild(li);
            });
        }

        // εμφάνισε block κάτω από textarea
        if (list.children.length) {
            listWrap.style.display = 'block';
        }

        // κλείσε modal
        modal.classList.remove('is-open');
    });

    /**
     * =====================================
     * REMOVE FILE (delegated)
     * =====================================
     */
    list.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-file');
        if (!btn) return;

        const li = btn.closest('.selected-file');
        if (!li) return;

        const source = li.dataset.source;

        // αν είναι existing → βγάλε hidden input
        if (source === 'existing') {
            const fileId = li.dataset.fileId;
            const input = form.querySelector(
                `input[name="existing_files[]"][value="${fileId}"]`
            );
            if (input) input.remove();
        }

        // αν είναι upload → ΔΕΝ πειράζουμε το input (απλά UI)
        li.remove();

        if (!list.children.length) {
            listWrap.style.display = 'none';
        }
    });

})();

// Print Ticket
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.icon-button[title="Print ticket"]');
    if (!btn) return;

    e.preventDefault();
    window.print();
});

// Custom Confirm Modal
// okText/hideCancel let this same dialog double as a plain notice (a single
// "OK" dismiss button, no Cancel) — see supportivoNotice() below, which is
// what replaced the native alert() calls on AJAX success/failure messages
// elsewhere in this file. Native alert()/confirm() block the whole tab's
// JS thread until dismissed, which is a rough, easy-to-forget-about UX trap
// on a page that already has its own modal system for everything else.
function supportivoConfirm({ title, message, onConfirm, okText, hideCancel }) {
    const modal = document.getElementById('supportivo-confirm-modal');
    if (!modal) {
        if (hideCancel) {
            // Pure notice, no modal DOM available — alert() actually IS the
            // right native fallback here (there's nothing to confirm/cancel).
            alert(message || title || '');
            onConfirm && onConfirm();
            return;
        }
        if (confirm(message || title || supportivoUiI18n.confirm || 'Confirm?')) {
            onConfirm && onConfirm();
        }
        return;
    }

    const titleEl = document.getElementById('supportivo-confirm-title');
    const msgEl = document.getElementById('supportivo-confirm-message');
    const okBtn = modal.querySelector('[data-confirm-ok]');
    const cancelBtn = modal.querySelector('[data-confirm-cancel]');
    const backdrop = modal.querySelector('.supportivo-confirm-modal-backdrop');

    const minutesWrap = document.getElementById('supportivo-confirm-minutes');
    const minutesInput = document.getElementById('supportivo-confirm-minutes-input');

    if (titleEl) titleEl.textContent = title || 'Confirm';
    if (msgEl) msgEl.textContent = message || '';
    if (okBtn) okBtn.textContent = okText || supportivoUiI18n.confirmBtn || 'Confirm';
    // Reset every call — this DOM is shared/reused, so a previous notice()
    // hiding Cancel must not leak into the next real confirm().
    if (cancelBtn) cancelBtn.classList.toggle('hidden', !!hideCancel);

    // Only staff are ever asked to estimate minutes — a client closing their
    // own ticket is never asked to judge their own time spent (see
    // Supportivo_Tickets::close_pending_hours_review()). This dialog is also
    // reused for the staff-only "Log support hours" follow-up action, where
    // SUPPORTIVO_UI.is_staff is always true. Never applies to a plain notice.
    const requireMinutes = !hideCancel && !!(window.SUPPORTIVO_UI && SUPPORTIVO_UI.support_hours_enabled && SUPPORTIVO_UI.is_staff);

    // reset state
    if (minutesInput) minutesInput.value = '';
    if (minutesWrap) {
        minutesWrap.classList.toggle('hidden', !requireMinutes);
    }

    modal.classList.remove('hidden');
    modal.style.display = 'block';

    const cleanup = () => {
        modal.classList.add('hidden');
        modal.style.display = 'none';

        if (okBtn) okBtn.onclick = null;
        if (cancelBtn) cancelBtn.onclick = null;
        if (backdrop) backdrop.onclick = null;
    };

    if (cancelBtn) cancelBtn.onclick = cleanup;
    if (backdrop) backdrop.onclick = cleanup;

    if (okBtn) {
        okBtn.onclick = function () {

            let minutes = 0;

            if (requireMinutes) {
                minutes = parseInt(minutesInput.value, 10);

                if (!minutes || minutes <= 0) {
                    minutesInput.focus();
                    alert(supportivoUiI18n.validMinutes || 'Please enter valid minutes.');
                    return;
                }
            }

            cleanup();
            onConfirm && onConfirm(minutes);
        };
    }
}

// Plain dismiss-only notice, reusing the confirm modal's DOM/CSS instead of
// a blocking native alert(). Falls back to a real alert() only when the
// modal markup itself isn't on the page (see supportivoConfirm() above).
function supportivoNotice(message, title) {
    supportivoConfirm({
        title: title || supportivoUiI18n.noticeTitle || 'Notice',
        message: message || '',
        hideCancel: true,
        okText: supportivoUiI18n.ok || 'OK',
        onConfirm: null,
    });
}

function isTicketClosed() {
    return !!document.querySelector('.status-badge-full.status-closed');
}

// Ticket Actions Menu + Close + Log Hours
setTimeout(function () {

    const actionsBtn = document.getElementById('supportivo-ticket-actions');
    const actionsMenu = document.getElementById('supportivo-ticket-actions-menu');
    const closeBtn = document.querySelector('button[data-action="close"]');
    const logHoursBtn = document.querySelector('button[data-action="log-hours"]');
    const ticketClosed = isTicketClosed();

    // A closed ticket can no longer be closed again, but the menu itself
    // (and, on tickets pending hours review, the "Log support hours"
    // button below) must stay wired up — this used to `return` here and
    // skip everything past this point, silently breaking that button.
    if (closeBtn) {
        if (ticketClosed) {
            closeBtn.disabled = true;
            closeBtn.setAttribute('aria-disabled', 'true');
        } else {
            closeBtn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();

                if (actionsMenu) {
                    actionsMenu.classList.remove('open');
                }

                supportivoConfirm({
                    title: supportivoUiI18n.closeTicketTitle || 'Close ticket',
                    message: SUPPORTIVO_UI.support_hours_enabled
                        ? (SUPPORTIVO_UI.is_staff
                            ? (supportivoUiI18n.closeTicketMsgHoursStaff || 'This action requires support hours.')
                            : (supportivoUiI18n.closeTicketMsgHoursOwner || 'This ticket will be marked as closed. Our team will log the time spent separately.'))
                        : (supportivoUiI18n.closeTicketMsgNoHours || 'This ticket will be marked as closed.'),
                    onConfirm: function (minutes) {

                        const data = new FormData();
                        data.append('action', 'supportivo_ticket_action');
                        data.append('ticket_id', SUPPORTIVO_UI.ticket_id);
                        data.append('ticket_action', 'close');
                        data.append('nonce', SUPPORTIVO_UI.nonce);

                        if (SUPPORTIVO_UI.support_hours_enabled && SUPPORTIVO_UI.is_staff) {
                            data.append('minutes', String(minutes));
                        }

                        fetch(SUPPORTIVO_UI.ajaxurl, {
                            method: 'POST',
                            body: data
                        })
                            .then(r => r.json())
                            .then(json => {
                                if (!json || !json.success) {
                                    supportivoNotice(json?.data?.message || supportivoUiI18n.closeFailed || 'Close failed');
                                    return;
                                }
                                window.location.reload();
                            })
                            .catch(() => supportivoNotice(supportivoUiI18n.networkError || 'Network error'));
                    }
                });
            };
        }
    }

    // Log support hours — staff-only follow-up on a ticket the client
    // already closed themselves (button only renders in that exact case,
    // see templates/tickets/partials/header.php).
    if (logHoursBtn) {
        logHoursBtn.onclick = function (e) {
            e.preventDefault();
            e.stopPropagation();

            if (actionsMenu) {
                actionsMenu.classList.remove('open');
            }

            supportivoConfirm({
                title: supportivoUiI18n.logHoursTitle || 'Log support hours',
                message: supportivoUiI18n.logHoursMessage || 'Enter the time actually spent on this ticket.',
                onConfirm: function (minutes) {

                    const data = new FormData();
                    data.append('action', 'supportivo_ticket_action');
                    data.append('ticket_id', SUPPORTIVO_UI.ticket_id);
                    data.append('ticket_action', 'log-hours');
                    data.append('nonce', SUPPORTIVO_UI.nonce);
                    data.append('minutes', String(minutes));

                    fetch(SUPPORTIVO_UI.ajaxurl, {
                        method: 'POST',
                        body: data
                    })
                        .then(r => r.json())
                        .then(json => {
                            if (!json || !json.success) {
                                supportivoNotice(json?.data?.message || supportivoUiI18n.logHoursFailed || 'Failed to log hours');
                                return;
                            }
                            window.location.reload();
                        })
                        .catch(() => supportivoNotice(supportivoUiI18n.networkError || 'Network error'));
                }
            });
        };
    }

    // Toggle actions menu (3 dots)
    if (actionsBtn) {
        actionsBtn.onclick = function (e) {
            e.preventDefault();
            e.stopPropagation();

            if (actionsMenu) {
                actionsMenu.classList.toggle('open');
            }
        };
    }

    // Close actions menu on outside click
    document.addEventListener('click', function (e) {
        if (
            actionsMenu &&
            !e.target.closest('#supportivo-ticket-actions') &&
            !e.target.closest('#supportivo-ticket-actions-menu')
        ) {
            actionsMenu.classList.remove('open');
        }
    });

}, 500);