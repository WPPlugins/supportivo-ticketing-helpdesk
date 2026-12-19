(function () {
    var input = document.getElementById('spv-avatar-upload');
    if (input) {
        input.addEventListener('change', function () {
            if (this.files && this.files.length > 0) {
                this.form.submit();
            }
        });
    }
})();

// "Request deletion of my data": Cancel closes the confirmation again.
(function () {
    document.addEventListener('click', function (e) {
        var cancel = e.target.closest && e.target.closest('[data-spv-erasure-cancel]');
        if (!cancel) return;
        var box = cancel.closest('details');
        if (box) box.open = false;
    });
})();
