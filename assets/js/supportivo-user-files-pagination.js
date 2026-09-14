// Load user files with pagination
// Load user files with pagination (attachments modal only)
function loadUserFiles(page = 1) {

    const modal = document.querySelector(
        '#supportivo-attachments-modal.is-open'
    );
    if (!modal) return;

    const container = modal.querySelector('#supportivo-user-files');
    if (!container) return;

    container.style.opacity = '0.6';

    fetch(supportivoFiles.ajaxurl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: new URLSearchParams({
            action: 'supportivo_load_user_files',
            page: page,
            nonce: supportivoFiles.nonce
        })
    })
        .then(r => r.json())
        .then(res => {
            if (!res.success) return;

            const modal = document.querySelector(
                '#supportivo-attachments-modal.is-open'
            );
            if (!modal) return;

            const grid = modal.querySelector('#supportivo-user-files');
            const pagination = modal.querySelector(
                '#supportivo-user-files-pagination'
            );

            grid.innerHTML = res.data.html;
            pagination.innerHTML = res.data.pagination || '';

            grid.style.opacity = '1';
        });
}

// pagination click to open modal
document.addEventListener('click', function (e) {

    const btn = e.target.closest('[data-open-attachments]');
    if (!btn) return;

    // άσε το modal να ανοίξει πρώτα
    setTimeout(() => {
        loadUserFiles(1);
    }, 50);

});

// Pagination click (delegated, only inside modal)
document.addEventListener('click', function (e) {

    const link = e.target.closest(
        '#supportivo-attachments-modal.is-open .supportivo-pagination a'
    );
    if (!link) return;

    e.preventDefault();

    const url = new URL(link.href);
    const page = url.searchParams.get('paged') || 1;

    loadUserFiles(page);
});