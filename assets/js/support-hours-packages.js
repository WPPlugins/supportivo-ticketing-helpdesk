document.querySelectorAll('.supportivo-pkg-option').forEach(function(label) {
    label.addEventListener('click', function() {
        var form = label.closest('form');
        if (!form) return;
        // Update all options
        form.querySelectorAll('.supportivo-pkg-option').forEach(function(l) {
            l.classList.remove('selected');
        });
        label.classList.add('selected');
        // Update hidden input
        var pkgId = label.getAttribute('data-pkg-id');
        var hidden = form.querySelector('.spv-selected-pkg');
        if (hidden) hidden.value = pkgId;
    });
});
