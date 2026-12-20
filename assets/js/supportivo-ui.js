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

/**
 * New ticket form: the "Choose from My Files" button and the rows of chosen
 * files, added under the drop area when the form (a theme's own copy of
 * tickets/list/new.php) has none. The window itself is in the footer.
 */
(function () {
    const form = document.getElementById('supportivo-new-ticket-form');
    const picker = document.querySelector('#supportivo-attachments-modal.supportivo-modal-picker');
    if (!form || !picker || form.querySelector('.supportivo-pick-files')) return;
    const zone = form.querySelector('.supportivo-dropzone');
    if (!zone) return;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'supportivo-btn supportivo-btn-secondary supportivo-pick-files';
    btn.setAttribute('data-open-attachments', '');
    btn.innerHTML = '<svg class="attach-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>';
    const label = document.createElement('span');
    label.textContent = supportivoT('chooseFromMyFiles', 'Choose from My Files');
    btn.appendChild(label);
    zone.insertAdjacentElement('afterend', btn);

    let wrap = form.querySelector('#supportivo-selected-files');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'supportivo-selected-files';
        btn.insertAdjacentElement('afterend', wrap);
    }
    wrap.classList.add('selected-files');
    if (!wrap.querySelector('.selected-files-list')) {
        const ul = document.createElement('ul');
        ul.className = 'selected-files-list';
        wrap.appendChild(ul);
        wrap.style.display = 'none';
    }
})();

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
            // Only the reply's window has an upload tab (the new ticket form
            // has its own drop area, whose files stay chosen).
            if (attachmentsModal.querySelector('[data-tab-content="upload"]')) {
                supportivoDropUnconfirmedUploads();
            }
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

        // "Attach selected" has a single handler, on #supportivo-attach-confirm
        // itself (below): it adds the existing_files[] inputs and the rows.
    });
}

/** Translated string from supportivoUiI18n, or the fallback. */
function supportivoT(key, fallback) {
    return (typeof supportivoUiI18n !== 'undefined' && supportivoUiI18n[key]) ? supportivoUiI18n[key] : fallback;
}

/** The dropzone text as the template printed it (translated), for reset. */
const supportivoDropzoneText = (function () {
    const el = document.querySelector('.dropzone-text');
    return el ? el.innerHTML : null;
})();

/**
 * Escapes text for use inside an HTML template string.
 */
function supportivoEscapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = String(value ?? '');
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/**
 * Load user files via AJAX
 */
function loadUserFiles() {

    const container = document.getElementById('supportivo-user-files');
    container.textContent = '';
    const loading = document.createElement('p');
    loading.textContent = supportivoT('loadingFiles', 'Loading files…');
    container.appendChild(loading);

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
                container.textContent = '';
                const empty = document.createElement('p');
                empty.className = 'empty';
                empty.textContent = supportivoT('noFiles', 'No files found');
                container.appendChild(empty);
                return;
            }

            container.innerHTML = '';

            res.data.forEach(file => {
                const div = document.createElement('div');
                div.className = 'file-item';
                div.dataset.fileId = file.id;

                // Name and size are text, never markup.
                const strong = document.createElement('strong');
                strong.textContent = String(file.name ?? '');
                const small = document.createElement('small');
                small.textContent = String(file.size ?? '');
                div.appendChild(strong);
                div.appendChild(small);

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

        // Translated on the server from the real settings.
        if (!dropzoneHint) return;
        dropzoneHint.textContent = supportivoT('uploadHint', dropzoneHint.textContent);

    })();

    // A form reset empties the input: forget the files kept for it too.
    if (uploadInput.form) {
        uploadInput.form.addEventListener('reset', function () {
            uploadInput.spvKept = [];
            if (uploadList) uploadList.innerHTML = '';
        });
    }

    // -------------------------
    // File selection
    // -------------------------
    uploadInput.addEventListener('change', function () {
        if (!this.files.length) {
            // Some browsers empty the input when "browse" is cancelled: the
            // files already chosen (and listed) stay chosen.
            const kept = uploadInput.spvKept || [];
            if (kept.length) {
                const dt = new DataTransfer();
                kept.forEach(file => dt.items.add(file));
                this.files = dt.files;
            }
            return;
        }

        const allowed = (supportivoFiles.allowedExts || []).map(e => e.toLowerCase());
        const maxSize = (supportivoFiles.maxSizeMB || 20) * 1024 * 1024;

        const validFiles = [];
        const rejected = [];

        Array.from(this.files).forEach(file => {
            const ext = file.name.split('.').pop().toLowerCase();

            if (!allowed.includes(ext)) {
                rejected.push(supportivoT('typeNotAllowed', '%s (type not allowed)').replace('%s', () => file.name));
                return;
            }

            if (file.size > maxSize) {
                rejected.push(supportivoT('tooLarge', '%s (too large)').replace('%s', () => file.name));
                return;
            }

            validFiles.push(file);
        });

        // A new browse or drop adds to the files already chosen (the browser
        // replaces the input's files with the new selection only). A file
        // with the name of one already chosen replaces it: names stay unique,
        // so removing a row by name removes exactly that file.
        // The same holds within one selection (a drop can bring same-named
        // files from two folders): the last one wins.
        const incoming = validFiles.filter((f, i) => !validFiles.slice(i + 1).some(g => g.name === f.name));
        const kept = uploadInput.spvKept || [];
        const merged = kept.filter(k => !incoming.some(f => f.name === k.name));
        // The server drops what is over its own limits without a word: more
        // files, or more megabytes, than one request may carry.
        // (WordPress hands numbers over as texts: "0", no limit, is not empty.)
        const maxFiles = supportivoFiles.maxFiles === undefined ? Infinity : Number(supportivoFiles.maxFiles);
        const maxTotal = Number(supportivoFiles.maxTotal) || Infinity;
        let total = merged.reduce((sum, f) => sum + f.size, 0);
        incoming.forEach(f => {
            if (merged.length >= maxFiles || total + f.size > maxTotal) {
                rejected.push(supportivoT('tooMuch', '%s (too many or too large files together)').replace('%s', () => f.name));
                return;
            }
            total += f.size;
            merged.push(f);
        });
        const dt = new DataTransfer();
        merged.forEach(f => dt.items.add(f));
        uploadInput.files = dt.files;
        uploadInput.spvKept = merged;

        if (uploadList) {
            uploadList.innerHTML = '';
            uploadList.style.display = 'block';
        }

        if (rejected.length) {
            if (dropzoneText) {
                dropzoneText.innerHTML = `<strong>${supportivoEscapeHtml(supportivoT('filesRejected', 'Some files were rejected'))}</strong>`;
            }
            if (dropzoneHint) {
                dropzoneHint.innerHTML = rejected.map(supportivoEscapeHtml).join('<br>');
                dropzoneHint.style.display = 'block';
            }
        } else {
            if (dropzoneText) {
                dropzoneText.innerHTML = `<strong>${supportivoEscapeHtml(supportivoT('filesDropped', 'File added.'))}</strong>`;
            }
            if (dropzoneHint) {
                dropzoneHint.style.display = 'none';
            }
        }

        merged.forEach(file => {
            if (!uploadList) return;

            const li = document.createElement('li');
            li.innerHTML = `
                <span>${supportivoEscapeHtml(file.name)}</span>
                <span class="remove-file" data-name="${supportivoEscapeHtml(file.name)}">
                    ✕
                </span>
            `;
            uploadList.appendChild(li);
        });
    });

})();

/**
 * Drag and drop on the "Drop files here" areas: the dropped files go into
 * the area's file input, and its change handlers run as for "browse"
 * (same type and size checks, same list).
 */
(function () {
    const zones = document.querySelectorAll('label.supportivo-dropzone[for]');
    if (!zones.length || typeof DataTransfer === 'undefined') return;

    const hasFiles = function (e) {
        return !!(e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1);
    };

    zones.forEach(function (zone) {
        const input = document.getElementById(zone.getAttribute('for'));
        if (!input) return;

        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function (e) {
                if (!hasFiles(e)) return;
                e.preventDefault();
                zone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'dragend'].forEach(function (type) {
            zone.addEventListener(type, function () {
                zone.classList.remove('is-dragover');
            });
        });
        zone.addEventListener('drop', function (e) {
            zone.classList.remove('is-dragover');
            if (!hasFiles(e)) return;
            e.preventDefault();
            const dropped = Array.prototype.slice.call(e.dataTransfer.files || []);
            if (!dropped.length) return;
            const dt = new DataTransfer();
            (input.multiple ? dropped : dropped.slice(0, 1)).forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    // A file dropped next to the area must not open in the tab and lose
    // what was typed in the form.
    ['dragover', 'drop'].forEach(function (type) {
        window.addEventListener(type, function (e) {
            if (hasFiles(e) && !(e.target && e.target.closest && e.target.closest('.supportivo-dropzone'))) {
                e.preventDefault();
            }
        });
    });
})();

/**
 * Puts the dropzone text and hint back to their first state.
 */
function supportivoResetDropzone() {
    const text = document.querySelector('.dropzone-text');
    const hint = document.querySelector('.dropzone-hint');
    // The first text comes translated from the template (see below).
    if (text && supportivoDropzoneText !== null) {
        text.innerHTML = supportivoDropzoneText;
    }
    if (hint) {
        hint.textContent = supportivoT('uploadHint', hint.textContent);
        hint.style.display = 'block';
    }
}

/**
 * Removes one new upload (by file name) from the file input and from both
 * lists that show it: the dropzone list and the "selected files" rows.
 */
function supportivoRemoveUpload(name) {
    const input = document.getElementById('supportivo-upload-input');
    if (!input) return;

    const dt = new DataTransfer();
    let removed = false;
    Array.from(input.files).forEach(file => {
        if (!removed && file.name === name) {
            removed = true;
            return;
        }
        dt.items.add(file);
    });
    input.files = dt.files;
    input.spvKept = Array.from(dt.files);

    const sel = `[data-name="${CSS.escape(name)}"]`;
    document.querySelectorAll(`#supportivo-uploaded-files .remove-file${sel}`).forEach(btn => btn.closest('li')?.remove());
    document.querySelectorAll(`.selected-files-list .selected-file${sel}`).forEach(li => li.remove());

    if (!input.files.length) {
        supportivoResetDropzone();
    }
}

/**
 * The attachments window was closed without "Attach selected": files chosen
 * in it since are dropped, so the reply sends exactly the files listed under
 * the message (the rows "Attach selected" adds).
 */
function supportivoDropUnconfirmedUploads() {
    const input = document.getElementById('supportivo-upload-input');
    const list  = document.querySelector('.selected-files-list');
    if (!input || !list) return;

    // The files confirmed with "Attach selected" whose row is still shown;
    // a file chosen since under the same name does not take their place.
    const shown = new Set(Array.from(list.querySelectorAll('.selected-file[data-source="upload"]')).map(li => li.dataset.name));
    const keep  = (input.spvConfirmed || []).filter(file => shown.has(file.name));
    const now   = Array.from(input.files);
    if (now.length === keep.length && now.every((file, i) => file === keep[i])) return;

    const dt = new DataTransfer();
    keep.forEach(file => dt.items.add(file));
    input.files = dt.files;
    input.spvKept = Array.from(dt.files);
    document.querySelectorAll('#supportivo-uploaded-files .remove-file').forEach(btn => {
        if (!shown.has(btn.dataset.name)) btn.closest('li')?.remove();
    });
    if (!input.files.length) {
        supportivoResetDropzone();
    }
}

// Remove button in the dropzone list of new uploads.
document.addEventListener('click', function (e) {
    const removeBtn = e.target.closest('#supportivo-uploaded-files .remove-file');
    if (!removeBtn) return;

    e.preventDefault();
    supportivoRemoveUpload(removeBtn.dataset.name || '');
});

(function () {
    const confirmBtn = document.getElementById('supportivo-attach-confirm');
    // The reply form, or the new ticket form (My Files only).
    const form = document.getElementById('supportivo-reply-form') || document.getElementById('supportivo-new-ticket-form');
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
                item.querySelector('strong')?.innerText?.trim() || supportivoT('file', 'File');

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
                <span class="file-name">${supportivoEscapeHtml(name)}</span>
                <span class="remove-file" title="${supportivoEscapeHtml(supportivoT('removeFile', 'Remove'))}">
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
        // New uploads are rows here only in the reply's window, which has
        // an upload tab; the new ticket form lists them under its drop area.
        const hasUploadTab = !!modal.querySelector('[data-tab-content="upload"]');
        if (hasUploadTab && uploadInput.files.length) {
            Array.from(uploadInput.files).forEach(file => {

                // μην ξαναβάλεις ίδιο filename
                if (
                    list.querySelector(
                        `.selected-file[data-name="${CSS.escape(file.name)}"]`
                    )
                ) {
                    return;
                }

                const li = document.createElement('li');
                li.className = 'selected-file';
                li.dataset.name = file.name;
                li.dataset.source = 'upload';

                li.innerHTML = `
                    <span class="file-name">${supportivoEscapeHtml(file.name)}</span>
                    <span class="remove-file" title="${supportivoEscapeHtml(supportivoT('removeFile', 'Remove'))}">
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

        // The files the rows below the message stand for (see
        // supportivoDropUnconfirmedUploads()).
        if (hasUploadTab) {
            uploadInput.spvConfirmed = Array.from(uploadInput.files);
        }

        // κλείσε modal
        modal.classList.remove('is-open');
    });

    // The new ticket form is reset when it is sent or cancelled: the files
    // chosen from My Files go with it.
    form.addEventListener('reset', function () {
        form.querySelectorAll('input[name="existing_files[]"]').forEach(input => input.remove());
        list.querySelectorAll('.selected-file[data-source="existing"]').forEach(li => li.remove());
        if (!list.children.length) {
            listWrap.style.display = 'none';
        }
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

        // αν είναι upload → βγαίνει και από το input, όχι μόνο από τη λίστα
        if (source === 'upload') {
            supportivoRemoveUpload(li.dataset.name || '');
        }
        li.remove();

        if (!list.children.length) {
            listWrap.style.display = 'none';
        }
    });

})();

// Print Ticket
document.addEventListener('click', function (e) {
    // A fixed hook (the title is translated); the old English title still
    // works for a theme's own copy of tickets/partials/header.php.
    const btn = e.target.closest('[data-supportivo-print], .icon-button[title="Print ticket"]');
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
function supportivoConfirm({ title, message, onConfirm, okText, hideCancel, minutesHint }) {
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
        // The hint under the minutes box: the template's (closing a ticket)
        // unless the caller gives its own; '' hides it.
        const hintEl = minutesWrap.querySelector('.supportivo-confirm-hint');
        if (hintEl) {
            if (hintEl.spvDefault === undefined) hintEl.spvDefault = hintEl.textContent;
            const hint = minutesHint === undefined ? hintEl.spvDefault : minutesHint;
            hintEl.textContent = hint;
            hintEl.style.display = hint.trim() === '' ? 'none' : '';
        }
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
                // The ticket is already closed: the message says what to enter.
                minutesHint: '',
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