// Load user files with pagination
// Load user files with pagination (attachments modal only)
// keep: the files ticked on the page before stay ticked (a new opening starts empty).
function loadUserFiles(page = 1, keep = false) {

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
            const modal = document.querySelector(
                '#supportivo-attachments-modal.is-open'
            );
            if (!modal) return;

            // Expired session or an error: say so instead of staying dimmed
            // on "Loading files...".
            if (!res || !res.success) {
                showUserFilesError(modal);
                return;
            }

            const grid = modal.querySelector('#supportivo-user-files');
            const pagination = modal.querySelector(
                '#supportivo-user-files-pagination'
            );

            const ticked = keep ? Array.from(grid.querySelectorAll('.file-item.selected')) : [];
            grid.innerHTML = res.data.html;
            ticked.forEach(old => {
                const here = Array.from(grid.querySelectorAll('.file-item')).find(item => item.dataset.fileId === old.dataset.fileId);
                if (here) {
                    here.classList.add('selected');
                } else {
                    // Of another page: out of sight, still attached by "Attach selected".
                    old.style.setProperty('display', 'none', 'important'); // (the mobile styles say display: grid !important)
                    grid.appendChild(old);
                }
            });
            pagination.innerHTML = res.data.pagination || '';

            grid.style.opacity = '1';
        })
        .catch(() => {
            const modal = document.querySelector('#supportivo-attachments-modal.is-open');
            if (modal) showUserFilesError(modal);
        });
}

function showUserFilesError(modal) {
    const grid = modal.querySelector('#supportivo-user-files');
    if (!grid) return;
    const msg = document.createElement('p');
    msg.className = 'supportivo-empty';
    msg.textContent = (window.supportivoUiI18n && supportivoUiI18n.filesLoadError) || 'Could not load your files. Please reload the page and try again.';
    grid.replaceChildren(msg);
    grid.style.opacity = '1';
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

    loadUserFiles(page, true);
});