(function() {
    var ADMIN_URL = SupportivoCategoriesAdmin.adminUrl;

    var chevRight = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>';
    var chevDown = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';

    /* ─── EXPAND / COLLAPSE ─── */
    function hideDescendants(catId) {
        document.querySelectorAll('.spv-cat-row[data-parent="' + catId + '"]').forEach(function(row) {
            row.classList.remove('visible');
            var childId = row.dataset.id;
            var icon = row.querySelector('.cat-expand:not(.no-children)');
            if (icon) {
                icon.innerHTML = chevRight;
                icon.dataset.expanded = '';
            }
            hideDescendants(childId);
        });
    }

    document.querySelectorAll('.cat-expand:not(.no-children)').forEach(function(icon) {
        icon.addEventListener('click', function(e) {
            e.stopPropagation();
            var catId = icon.dataset.cat;
            var open = icon.dataset.expanded === '1';
            if (!open) {
                icon.innerHTML = chevDown;
                icon.dataset.expanded = '1';
                document.querySelectorAll('.spv-cat-row[data-parent="' + catId + '"]').forEach(function(r) {
                    r.classList.add('visible');
                });
            } else {
                icon.innerHTML = chevRight;
                icon.dataset.expanded = '';
                hideDescendants(catId);
            }
        });
    });

    document.getElementById('spv-expand-all').addEventListener('click', function() {
        document.querySelectorAll('.cat-expand:not(.no-children)').forEach(function(i) {
            i.innerHTML = chevDown;
            i.dataset.expanded = '1';
        });
        document.querySelectorAll('.cat-level-2,.cat-level-3').forEach(function(r) {
            r.classList.add('visible');
        });
    });

    document.getElementById('spv-collapse-all').addEventListener('click', function() {
        document.querySelectorAll('.cat-expand:not(.no-children)').forEach(function(i) {
            i.innerHTML = chevRight;
            i.dataset.expanded = '';
        });
        document.querySelectorAll('.cat-level-2,.cat-level-3').forEach(function(r) {
            r.classList.remove('visible');
        });
    });

    /* ─── SEARCH / FILTER ─── */
    var filters = {
        search: '',
        type: 'all',
        priority: 'all'
    };

    function applyFilters() {
        document.querySelectorAll('.spv-cat-row').forEach(function(row) {
            var name = row.dataset.name || '';
            var type = row.dataset.type || 'none';
            var pri = row.dataset.priority || 'none';
            var ok = (filters.search === '' || name.includes(filters.search)) &&
                (filters.type === 'all' || type === filters.type) &&
                (filters.priority === 'all' || pri === filters.priority);
            row.style.display = ok ? '' : 'none';
            if (ok) {
                var parentId = row.dataset.parent;
                while (parentId) {
                    var parent = document.querySelector('.spv-cat-row[data-id="' + parentId + '"]');
                    if (!parent) break;
                    parent.style.display = '';
                    parent.classList.add('visible');
                    parentId = parent.dataset.parent;
                }
            }
        });
    }

    document.getElementById('spv-search').addEventListener('input', function() {
        filters.search = this.value.toLowerCase().trim();
        applyFilters();
    });
    document.getElementById('spv-filter-type').addEventListener('change', function() {
        filters.type = this.value;
        applyFilters();
    });
    document.getElementById('spv-filter-pri').addEventListener('change', function() {
        filters.priority = this.value;
        applyFilters();
    });

    /* ─── ACTION MENUS ─── */
    document.querySelectorAll('.spv-row-trigger').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var menuId = btn.dataset.menu;
            var menu = document.getElementById(menuId);
            var isOpen = menu.classList.contains('open');
            document.querySelectorAll('.spv-row-menu').forEach(function(m) {
                m.classList.remove('open');
            });
            if (!isOpen) menu.classList.add('open');
        });
    });

    document.addEventListener('click', function() {
        document.querySelectorAll('.spv-row-menu').forEach(function(m) {
            m.classList.remove('open');
        });
    });

    /* ─── DELETE ─── */
    function handleDelete(id, nonce) {
        if (!confirm(SupportivoCategoriesAdmin.i18n.confirmDelete)) return;
        window.location.href = ADMIN_URL + '&action=delete&category_id=' + id + '&_wpnonce=' + nonce;
    }

    document.querySelectorAll('.spv-del-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            handleDelete(btn.dataset.id, btn.dataset.nonce);
        });
    });

    /* ─── MODAL: ADD / EDIT ─── */
    var modal = document.getElementById('spv-cat-modal');
    var form = document.getElementById('spv-cat-form');
    var titleEl = document.getElementById('spv-modal-title');
    var catId = document.getElementById('spv-cat-id');
    var catLevel = document.getElementById('spv-cat-level');

    var templateFields = SupportivoCategoriesAdmin.templateFields;

    function openAdd() {
        titleEl.textContent = SupportivoCategoriesAdmin.i18n.addNewCategory;
        form.reset();
        catId.value = '';
        catLevel.value = '1';
        document.getElementById('spv-meta-box').style.display = 'none';
        document.getElementById('spv-delete-cat-btn').style.display = 'none';
        resetFieldChecks([]);
        modal.classList.add('open');
        document.getElementById('spv-cat-name').focus();
    }

    function openEdit(id) {
        var row = document.querySelector('.spv-cat-row[data-id="' + id + '"]');
        if (!row) return;

        titleEl.textContent = SupportivoCategoriesAdmin.i18n.editCategory;
        catId.value = id;
        document.getElementById('spv-cat-name').value = row.querySelector('.cat-name').textContent.trim();
        document.getElementById('spv-cat-desc').value = '';

        var parentId = row.dataset.parent || '0';
        document.getElementById('spv-cat-parent').value = parentId;

        var level = row.classList.contains('cat-level-1') ? 1 : row.classList.contains('cat-level-2') ? 2 : 3;
        catLevel.value = level;

        var type = row.dataset.type;
        if (type === 'none') type = '';
        var pri = row.dataset.priority;
        if (pri === 'none') pri = '';
        document.getElementById('spv-cat-type').value = type;
        document.getElementById('spv-cat-pri').value = pri;

        // Required fields
        var rfRaw = row.dataset.requiredFields || '[]';
        var required = [];
        try {
            required = JSON.parse(rfRaw);
            if (!Array.isArray(required)) required = [];
        } catch (e) {}
        var normRequired = required.map(function(k) {
            return String(k).toLowerCase().replace(/[\s\-]/g, '_').trim();
        });
        resetFieldChecks(normRequired);

        document.getElementById('spv-meta-id').textContent = '#' + id;
        document.getElementById('spv-meta-created').textContent = SupportivoCategoriesAdmin.i18n.notAvailable;
        document.getElementById('spv-meta-updated').textContent = SupportivoCategoriesAdmin.i18n.notAvailable;
        document.getElementById('spv-meta-box').style.display = '';
        document.getElementById('spv-delete-cat-btn').style.display = '';
        document.getElementById('spv-delete-cat-btn').dataset.id = id;
        document.getElementById('spv-delete-cat-btn').dataset.nonce = row.querySelector('.spv-del-btn') ? row.querySelector('.spv-del-btn').dataset.nonce : '';

        modal.classList.add('open');
        document.getElementById('spv-cat-name').focus();
    }

    function resetFieldChecks(normRequired) {
        document.querySelectorAll('.spv-field-cb').forEach(function(cb) {
            var k = cb.dataset.key;
            cb.checked = normRequired.indexOf(k) !== -1;
        });
    }

    function closeModal() {
        modal.classList.remove('open');
        form.reset();
    }

    // Buttons
    document.getElementById('spv-add-cat-btn').addEventListener('click', openAdd);
    var firstBtn = document.getElementById('spv-add-first-btn');
    if (firstBtn) firstBtn.addEventListener('click', openAdd);
    document.getElementById('spv-modal-cancel').addEventListener('click', closeModal);
    modal.addEventListener('click', function(e) {
        if (e.target === modal) closeModal();
    });

    document.querySelectorAll('.spv-edit-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            document.querySelectorAll('.spv-row-menu').forEach(function(m) {
                m.classList.remove('open');
            });
            openEdit(btn.dataset.id);
        });
    });

    // Delete from modal
    document.getElementById('spv-delete-cat-btn').addEventListener('click', function() {
        var id = this.dataset.id;
        var nonce = this.dataset.nonce;
        closeModal();
        handleDelete(id, nonce);
    });

    // Update level when parent changes
    document.getElementById('spv-cat-parent').addEventListener('change', function() {
        var pid = this.value;
        if (pid === '0') {
            catLevel.value = 1;
            return;
        }
        var parent = document.querySelector('.spv-cat-row[data-id="' + pid + '"]');
        if (!parent) return;
        catLevel.value = parent.classList.contains('cat-level-1') ? 2 : 3;
    });

    /* ─── IMPORT MODAL ─── */
    var importModal = document.getElementById('spv-import-modal');
    var csvFileInput = document.getElementById('spv-csv-file');
    var submitBtn = document.getElementById('spv-import-submit');
    var fileNameEl = document.getElementById('spv-file-name');
    var dropZone = document.getElementById('spv-drop-zone');

    document.getElementById('spv-import-btn').addEventListener('click', function() {
        importModal.classList.add('open');
    });
    document.getElementById('spv-import-cancel').addEventListener('click', function() {
        importModal.classList.remove('open');
    });
    importModal.addEventListener('click', function(e) {
        if (e.target === importModal) importModal.classList.remove('open');
    });

    dropZone.addEventListener('click', function() {
        csvFileInput.click();
    });

    csvFileInput.addEventListener('change', function() {
        if (this.files[0]) {
            fileNameEl.textContent = this.files[0].name;
            submitBtn.disabled = false;
        }
    });

    dropZone.addEventListener('dragover', function(e) {
        e.preventDefault();
        dropZone.classList.add('drag');
    });
    dropZone.addEventListener('dragleave', function() {
        dropZone.classList.remove('drag');
    });
    dropZone.addEventListener('drop', function(e) {
        e.preventDefault();
        dropZone.classList.remove('drag');
        var file = e.dataTransfer.files[0];
        if (file) {
            var dt = new DataTransfer();
            dt.items.add(file);
            csvFileInput.files = dt.files;
            fileNameEl.textContent = file.name;
            submitBtn.disabled = false;
        }
    });

})();
