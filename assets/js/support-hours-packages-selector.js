document.querySelectorAll('.supportivo-package-option').forEach(function(label) {
    label.addEventListener('click', function() {
        document.querySelectorAll('.supportivo-package-option').forEach(function(l) {
            l.classList.remove('selected');
        });
        label.classList.add('selected');
        label.querySelector('input[type="radio"]').checked = true;
    });
});
