/**
 * ESCAPE HTML (SAFE)
 */
function escapeHtml(str) {
    return (str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\n/g, '<br>');
}

function supportivoBool(val) {
    return val === true || val === 1 || val === '1';
}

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
                ${msg.user} • ${msg.time}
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
                alert(res?.data?.message || supportivoI18n.messageFailed || 'Message failed');
                return;
            }

            appendMessage(res.data);
            $form.find('textarea').val('');
            scrollChatToBottom();
        });
    });

    /**
     * LOAD PREVIOUS MESSAGES (THEME MODE ONLY)
     */
    $(document).on('click', '#supportivo-load-previous', function () {

        const container = $('#supportivo-chat-messages');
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
        });
    });

    /**
     * LOAD PREVIOUS MESSAGES (PLUGIN MODE ONLY)
     */
    jQuery(function ($) {

        if (SUPPORTIVO.ui_mode !== 'plugin') {
            return;
        }

        $(document).on('click', '#supportivo-load-previous', function () {
            const $btn = $(this);
            const ticketId = $btn.data('ticket');

            // prepend into list, not the whole container (so it won't go under the button)
            const $list = $('#supportivo-messages-list');
            const $chat = $('#supportivo-chat-messages');

            if (!$list.length || !ticketId) return;

            const $first = $list.find('[data-message-id]').first();
            const beforeId = $first.length ? parseInt($first.data('message-id'), 10) : 0;

            // prevent spam clicks
            $btn.prop('disabled', true);

            const prevHeight = $chat[0] ? $chat[0].scrollHeight : 0;

            $.post(SUPPORTIVO.ajax_url, {
                action: 'supportivo_load_messages',
                security: SUPPORTIVO.nonce_send_message,
                ticket_id: ticketId,
                before_id: beforeId
            }, function (res) {

                if (!res || !res.success) {
                    $btn.prop('disabled', false);
                    return;
                }

                // nothing new
                if (!res.data || !res.data.html) {
                    $btn.remove();
                    return;
                }

                // prepend messages
                $list.prepend(res.data.html);

                // subtle feedback (use your CSS)
                $chat.addClass('supportivo-loaded');
                setTimeout(() => $chat.removeClass('supportivo-loaded'), 500);

                // preserve scroll position (so user understands it loaded)
                if ($chat[0]) {
                    const newHeight = $chat[0].scrollHeight;
                    $chat.scrollTop(newHeight - prevHeight);
                }

                if (!res.data.has_more) {
                    $btn.remove();
                } else {
                    $btn.prop('disabled', false);
                }
            });
        });

    });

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

        /**
         * CATEGORY SELECT HANDLER (Level 1)
         */
        $('#category-select').on('change', function () {
            const categoryId = $(this).val();

            // Reset subsequent steps
            resetStep(2);
            resetStep(3);
            hideDynamicFields();

            if (!categoryId) {
                return;
            }

            // Show loading state
            const $subcategorySelect = $('#subcategory-select');
            $subcategorySelect.html('<option value="">' + (supportivoI18n.loading || 'Loading...') + '</option>');

            // Make AJAX call to get subcategories
            $.ajax({
                url: supportivoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'supportivo_get_subcategories',
                    parent_id: categoryId,
                    nonce: supportivoAjax.nonce
                },
                success: function (response) {
                    if (response.success && response.data.categories && response.data.categories.length > 0) {
                        populateSubcategories(response.data.categories);
                        showStep(2);
                    } else {
                        // No subcategories, load fields for Level 1 category
                        resetStep(2);
                        loadCategoryFields(categoryId);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error (get_subcategories):', error);
                    $subcategorySelect.html('<option value="">' + (supportivoI18n.errorLoadingSub || 'Error loading subcategories') + '</option>');
                }
            });
        });

        /**
         * SUBCATEGORY SELECT HANDLER (Level 2)
         */
        $('#subcategory-select').on('change', function () {
            const subcategoryId = $(this).val();

            // Reset step 3
            resetStep(3);
            hideDynamicFields();

            if (!subcategoryId) {
                return;
            }

            // Show loading state
            const $subSubcategorySelect = $('#sub-subcategory-select');
            $subSubcategorySelect.html('<option value="">' + (supportivoI18n.loading || 'Loading...') + '</option>');

            // Make AJAX call to get sub-subcategories
            $.ajax({
                url: supportivoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'supportivo_get_subcategories',
                    parent_id: subcategoryId,
                    nonce: supportivoAjax.nonce
                },
                success: function (response) {
                    if (response.success && response.data.categories && response.data.categories.length > 0) {
                        populateSubSubcategories(response.data.categories);
                        showStep(3);
                    } else {
                        // No sub-subcategories, load fields for Level 2 category
                        resetStep(3);
                        loadCategoryFields(subcategoryId);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error (get_sub_subcategories):', error);
                    $subSubcategorySelect.html('<option value="">' + (supportivoI18n.errorLoadingOptions || 'Error loading options') + '</option>');
                }
            });
        });

        /**
         * SUB-SUBCATEGORY SELECT HANDLER (Level 3)
         */
        $('#sub-subcategory-select').on('change', function () {
            const subSubcategoryId = $(this).val();

            hideDynamicFields();

            if (!subSubcategoryId) {
                return;
            }

            // Load fields for Level 3 category
            loadCategoryFields(subSubcategoryId);
        });

        /**
         * HELPER FUNCTION: Load category fields
         */
        function loadCategoryFields(categoryId) {
            $.ajax({
                url: supportivoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'supportivo_get_category_fields',
                    category_id: categoryId,
                    nonce: supportivoAjax.nonce
                },
                success: function (response) {
                    if (response.success && response.data.fields && response.data.fields.length > 0) {
                        renderDynamicFields(response.data.fields);
                        $('#dynamic-fields-container').slideDown();
                    } else {
                        hideDynamicFields();
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error (get_category_fields):', error);
                }
            });
        }

        /**
         * HELPER FUNCTION: Populate subcategories
         */
        function populateSubcategories(subcategories) {
            const $select = $('#subcategory-select');
            $select.empty();
            $select.append('<option value="">-- Select Subcategory --</option>');

            $.each(subcategories, function (index, category) {
                $select.append(
                    $('<option></option>')
                        .val(category.id)
                        .text(category.name)
                );
            });

            $select.prop('disabled', false);
            $select.prop('required', true);
        }

        /**
         * HELPER FUNCTION: Populate sub-subcategories
         */
        function populateSubSubcategories(items) {
            const $select = $('#sub-subcategory-select');
            $select.empty();
            $select.append('<option value="">-- Select Specific Issue --</option>');

            $.each(items, function (index, item) {
                $select.append(
                    $('<option></option>')
                        .val(item.id)
                        .text(item.name)
                );
            });

            $select.prop('disabled', false);
            $select.prop('required', true);
        }

        /**
         * HELPER FUNCTION: Render dynamic fields
         */
        function renderDynamicFields(fields) {
            const $container = $('#dynamic-fields');
            $container.empty();

            $.each(fields, function (index, field) {
                const requiredMark = field.is_required ? '<span class="required">*</span>' : '';
                const requiredAttr = field.is_required ? 'required' : '';

                let fieldHtml = '<div class="form-field">';
                fieldHtml += '<label for="field-' + field.key + '">' + field.label + ' ' + requiredMark + '</label>';

                switch (field.field_type) {
                    case 'text':
                        fieldHtml += '<input type="text" id="field-' + field.key + '" name="fields[' + field.id + ']" ';
                        fieldHtml += 'placeholder="' + (field.placeholder || '') + '" ' + requiredAttr + '>';
                        break;

                    case 'email':
                        fieldHtml += '<input type="email" id="field-' + field.key + '" name="fields[' + field.id + ']" ';
                        fieldHtml += 'placeholder="' + (field.placeholder || '') + '" ' + requiredAttr + '>';
                        break;

                    case 'url':
                        fieldHtml += '<input type="url" id="field-' + field.key + '" name="fields[' + field.id + ']" ';
                        fieldHtml += 'placeholder="' + (field.placeholder || '') + '" ' + requiredAttr + '>';
                        break;

                    case 'number':
                        fieldHtml += '<input type="number" id="field-' + field.key + '" name="fields[' + field.id + ']" ';
                        fieldHtml += 'placeholder="' + (field.placeholder || '') + '" ' + requiredAttr + '>';
                        break;

                    case 'date':
                        fieldHtml += '<input type="date" id="field-' + field.key + '" name="fields[' + field.id + ']" ' + requiredAttr + '>';
                        break;

                    case 'textarea':
                        fieldHtml += '<textarea id="field-' + field.key + '" name="fields[' + field.id + ']" rows="4" ';
                        fieldHtml += 'placeholder="' + (field.placeholder || '') + '" ' + requiredAttr + '></textarea>';
                        break;

                    case 'select':
                        fieldHtml += '<select id="field-' + field.key + '" name="fields[' + field.id + ']" ' + requiredAttr + '>';
                        fieldHtml += '<option value="">-- Select --</option>';
                        if (field.options) {
                            const options = field.options.split(',');
                            $.each(options, function (i, option) {
                                option = option.trim();
                                fieldHtml += '<option value="' + option + '">' + option + '</option>';
                            });
                        }
                        fieldHtml += '</select>';
                        break;

                    case 'checkbox':
                        fieldHtml += '<input type="checkbox" id="field-' + field.key + '" name="fields[' + field.id + ']" value="1">';
                        break;

                    case 'image':
                        // Same "fields[id]" name as every other field type —
                        // a file input under that name lands in $_FILES['fields'][...][id],
                        // never colliding with the $_POST['fields'][id] the
                        // text-type fields use. Handled server-side by
                        // Supportivo_Ticket_Files::handle(), reusing the same
                        // upload/storage path as the general attachments[] input.
                        fieldHtml += '<input type="file" id="field-' + field.key + '" name="fields[' + field.id + ']" accept="image/*" ' + requiredAttr + '>';
                        break;

                    case 'radio':
                        if (field.options) {
                            const options = field.options.split(',');
                            $.each(options, function (i, option) {
                                option = option.trim();
                                fieldHtml += '<label style="display:block;margin:5px 0;">';
                                fieldHtml += '<input type="radio" name="fields[' + field.id + ']" value="' + option + '" ' + requiredAttr + '> ';
                                fieldHtml += option + '</label>';
                            });
                        }
                        break;
                }

                if (field.help_text) {
                    fieldHtml += '<p class="help-text">' + field.help_text + '</p>';
                }

                fieldHtml += '</div>';
                $container.append(fieldHtml);
            });
        }

        /**
         * HELPER FUNCTION: Show step
         */
        function showStep(stepNumber) {
            $('[data-step="' + stepNumber + '"]').slideDown();
        }

        /**
         * HELPER FUNCTION: Hide step
         */
        function hideStep(stepNumber) {
            $('[data-step="' + stepNumber + '"]').slideUp();
        }

        /**
         * HELPER FUNCTION: Reset step
         */
        function resetStep(stepNumber) {
            const $wrapper = $('[data-step="' + stepNumber + '"]');
            const $select = $wrapper.find('select');

            $select.empty();
            $select.append('<option value="">-- Select --</option>');
            $select.prop('disabled', true);
            $select.prop('required', false);
            $wrapper.hide();
        }

        /**
         * HELPER FUNCTION: Hide dynamic fields
         */
        function hideDynamicFields() {
            $('#dynamic-fields').empty();
            $('#dynamic-fields-container').hide();
        }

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
                        resetStep(2);
                        resetStep(3);
                        hideDynamicFields();

                        if (isModal) {
                            // Modal format: close modal and redirect
                            $modal.removeClass('active');
                            alert(response.data.message || supportivoI18n.ticketCreated || 'Ticket created successfully!');

                            if (response.data.redirect) {
                                window.location.href = response.data.redirect;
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
                            alert(response.data.message || supportivoI18n.errorOccurred || 'An error occurred. Please try again.');
                        } else {
                            const $message = $('#form-message');
                            $message.addClass('error')
                                .text(response.data.message || supportivoI18n.errorOccurred || 'An error occurred. Please try again.')
                                .show();
                        }
                    }
                },
                error: function (_xhr, _status, error) {
                    console.error('AJAX Error (create_ticket):', error);

                    if (isModal) {
                        alert(supportivoI18n.errorOccurred || 'An error occurred. Please try again.');
                    } else {
                        const $message = $('#form-message');
                        $message.addClass('error')
                            .text(supportivoI18n.errorOccurred || 'An error occurred. Please try again.')
                            .show();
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
            }
        });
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