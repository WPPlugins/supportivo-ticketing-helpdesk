/* Clients > Import clients: "select all" for the list of WordPress users; the ticked CSV rows go as one field. */
(function () {
    'use strict';
    document.querySelectorAll('.spv-import-all').forEach(function (all) {
        all.addEventListener('change', function () {
            all.closest('form').querySelectorAll('input[name="user_ids[]"]').forEach(function (c) { c.checked = all.checked; });
        });
    });
    // PHP takes a limited number of form fields (max_input_vars, often 1000).
    document.querySelectorAll('form input[name="token"]').forEach(function (token) {
        token.form.addEventListener('formdata', function (e) {
            var rows = e.formData.getAll('rows[]');
            e.formData.delete('rows[]');
            e.formData.set('rows_list', rows.join(','));
        });
    });
})();
