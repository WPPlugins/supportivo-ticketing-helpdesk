(function () {
    var directionSelect = document.getElementById('spv-adjust-direction');
    var expiresField    = document.getElementById('spv-expires-field');
    if (!directionSelect || !expiresField) return;

    function toggleExpiresField() {
        expiresField.style.display = directionSelect.value === 'deduct' ? 'none' : '';
    }

    directionSelect.addEventListener('change', toggleExpiresField);
    toggleExpiresField();
})();
