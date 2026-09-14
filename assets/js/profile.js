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
