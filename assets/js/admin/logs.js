document.getElementById('spv-export-confirm').addEventListener('click', function() {
    const checked = document.querySelectorAll('#spv-export-modal input[type="checkbox"]:checked');
    if (!checked.length) {
        alert(SupportivoLogs.i18n.selectLevel);
        return;
    }
    const params = new URLSearchParams();
    params.append('action', 'supportivo_export_logs');
    params.append('_wpnonce', SupportivoLogs.nonce);
    checked.forEach(cb => params.append('export_levels[]', cb.value));
    window.location.href = SupportivoLogs.adminPostUrl + '?' + params.toString();
    document.getElementById('spv-export-modal').classList.remove('open');
});

// Close modal on backdrop click
document.getElementById('spv-export-modal').addEventListener('click', function(e) {
    if (e.target === this) this.classList.remove('open');
});
