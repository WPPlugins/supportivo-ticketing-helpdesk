/* global SupportivoFiles */
jQuery(function ($) {

    function openModal() {
        const modal = document.getElementById('supportivo-upload-modal');
        if (!modal) return;
        modal.classList.add('is-open');
    }

    function closeModal() {
        const modal = document.getElementById('supportivo-upload-modal');
        if (!modal) return;
        modal.classList.remove('is-open');
    }

    // Open modal (button in toolbar)
    $(document).on('click', '.supportivo-upload-btn', function (e) {
        e.preventDefault();
        openModal();
    });

    // Close modal
    $(document).on('click', '.supportivo-modal-close, .modal-close', function (e) {
        e.preventDefault();
        closeModal();
    });

    // Click outside modal inner closes it
    $(document).on('click', '#supportivo-upload-modal', function (e) {
        if ($(e.target).is('#supportivo-upload-modal')) {
            closeModal();
        }
    });

    // Upload (AJAX)
    $(document).on('submit', '#supportivo-upload-form', function (e) {
        e.preventDefault();

        const $form = $(this);
        const formData = new FormData($form[0]);

        // ensure nonce exists
        if (!formData.get('nonce')) {
            formData.append('nonce', SupportivoFiles.nonce);
        }

        $.ajax({
            url: SupportivoFiles.ajax_url,
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            success(res) {
                if (res && res.success) {
                    location.reload();
                } else {
                    alert((res && res.data) ? res.data : (supportivoUiI18n.uploadFailed || 'Upload failed'));
                }
            },
            error() {
                alert(supportivoUiI18n.uploadError || 'Upload error');
            }
        });
    });

    // Delete (AJAX)
    $(document).on('click', '.supportivo-delete-file, .supportivo-delete', function (e) {
        e.preventDefault();

        const $btn = $(this);

        const fileId =
            $btn.data('fileId') ||
            $btn.data('file-id') ||
            $btn.closest('tr').data('file-id');

        const confirmMsg =
            $btn.data('confirm') ||
            'Delete this file permanently?';

        if (!fileId) {
            alert(supportivoUiI18n.missingFileId || 'Missing file id');
            return;
        }

        if (!confirm(confirmMsg)) return;

        $.post(SupportivoFiles.ajax_url, {
            action: 'supportivo_delete_file',
            file_id: fileId,
            nonce: SupportivoFiles.nonce
        }, function (res) {
            if (res && res.success) {
                const $row = $btn.closest('tr');
                if ($row.length) {
                    $row.fadeOut(200, function () { $row.remove(); });
                } else {
                    location.reload();
                }
            } else {
                alert((res && res.data) ? res.data : (supportivoUiI18n.deleteError || 'Error deleting file'));
            }
        });
    });

    /* ===============================
     * Open preview modal
     * =============================== */
    $(document).on('click', '.supportivo-preview', function () {

        const url = $(this).data('preview-url');
        const mime = $(this).data('mime');

        const $modal = $('#supportivo-preview-modal');
        const $content = $modal.find('.supportivo-preview-content');

        $content.empty();

        if (mime.startsWith('image/')) {
            $content.append(
                $('<img>', {
                    src: url,
                    alt: 'Preview'
                })
            );
        }
        else if (mime === 'application/pdf') {
            $content.append(
                $('<embed>', {
                    src: url,
                    type: 'application/pdf'
                })
            );
        }
        else {
            $content.text(supportivoUiI18n.previewNotSupported || 'Preview not supported.');
        }

        $modal.fadeIn(150);
    });

    /* ===============================
     * Close modal
     * =============================== */
    $(document).on('click', '.modal-close', function () {
        $(this).closest('.supportivo-modal').fadeOut(150);
    });

    $(document).on('click', '#supportivo-preview-modal', function (e) {
        if (e.target === this) {
            $(this).fadeOut(150);
        }
    });

});