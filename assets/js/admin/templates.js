(function() {
    // Modal
    var modal = document.getElementById('spv-create-modal');
    var addBtn = document.getElementById('spv-add-template-btn');
    var cancelBtn = document.getElementById('spv-modal-cancel');
    var form = document.getElementById('spv-create-form');

    if (addBtn) addBtn.addEventListener('click', function() {
        modal.classList.add('open');
        document.getElementById('template_name').focus();
    });

    if (cancelBtn) cancelBtn.addEventListener('click', function() {
        modal.classList.remove('open');
        form.reset();
    });

    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.classList.remove('open');
            form.reset();
        }
    });

    // Action menus
    document.querySelectorAll('.spv-action-trigger').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var id = btn.dataset.id;
            var menu = document.getElementById('menu-' + id);
            var isOpen = menu.classList.contains('open');
            document.querySelectorAll('.spv-action-menu').forEach(function(m) {
                m.classList.remove('open');
            });
            if (!isOpen) menu.classList.add('open');
        });
    });

    document.addEventListener('click', function() {
        document.querySelectorAll('.spv-action-menu').forEach(function(m) {
            m.classList.remove('open');
        });
    });

    // Delete
    document.querySelectorAll('.spv-delete-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (!confirm(SupportivoTemplatesAdmin.confirmDelete)) return;
            var id = btn.dataset.id;
            var nonce = btn.dataset.nonce;
            window.location.href = SupportivoTemplatesAdmin.deleteUrl + '&action=delete&template_id=' + id + '&_wpnonce=' + nonce;
        });
    });
})();
