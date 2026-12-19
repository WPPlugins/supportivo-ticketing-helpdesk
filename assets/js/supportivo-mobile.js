/*
 * Supportivo portal on small screens (up to 600px): the few changes that need
 * markup. They also work on a theme's own copies of the templates. On wider
 * screens nothing here runs, so the desktop portal stays as it is.
 */
(function () {
    'use strict';

    // Every screen: Esc closes an open Supportivo window.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var open = document.querySelector('.supportivo-modal.is-open');
        if (open) {
            var close = open.querySelector('[data-close], .supportivo-modal-close, .modal-close, [data-dismiss]');
            if (close) { close.click(); } else { open.classList.remove('is-open'); }
            return;
        }
        var visible = function (el) { return el && getComputedStyle(el).display !== 'none' && el.getClientRects().length > 0; };
        var confirmBox = document.getElementById('supportivo-confirm-modal');
        if (confirmBox && !confirmBox.classList.contains('hidden') && visible(confirmBox)) {
            var cancel = confirmBox.querySelector('[data-confirm-cancel]');
            if (cancel) { cancel.click(); }
            return;
        }
        var create = document.querySelector('.supportivo-create-overlay');
        if (visible(create)) {
            var c = create.querySelector('[data-close-modal]');
            if (c) { c.click(); }
        }
    });

    // Number keypad for minutes (also in windows added later).
    function numeric(root) {
        (root || document).querySelectorAll('#supportivo-confirm-minutes-input, input[name*="minutes"]').forEach(function (i) {
            i.setAttribute('inputmode', 'numeric');
            if (!i.getAttribute('pattern')) { i.setAttribute('pattern', '[0-9]*'); }
        });
    }
    numeric();

    if (!window.matchMedia || !window.matchMedia('(max-width: 600px)').matches) {
        return;
    }

    // Ticket header: copy link and print go into the ⋮ menu.
    var right = document.querySelector('.supportivo-header-right');
    var menu = document.getElementById('supportivo-ticket-actions-menu');
    if (right && menu && !right.classList.contains('spv-m-in-menu')) {
        var icons = right.querySelectorAll(':scope > .icon-button');
        for (var i = icons.length - 1; i >= 0; i--) {
            (function (b) {
                var item = document.createElement('button');
                item.type = 'button';
                item.textContent = b.getAttribute('title') || b.getAttribute('aria-label') || '';
                item.addEventListener('click', function () { b.click(); });
                menu.insertBefore(item, menu.firstChild);
            })(icons[i]);
        }
        right.classList.add('spv-m-in-menu');
    }

    // The priority, in full, at the top of the ticket card.
    var pr = document.querySelector('.supportivo-header-left .priority-badge');
    var card = document.querySelector('.ticket-header-card');
    if (pr && card && !card.querySelector('.spv-m-priority-line')) {
        var line = pr.cloneNode(true);
        line.classList.add('spv-m-priority-line');
        card.insertBefore(line, card.firstChild);
    } else if (pr && !card) {
        pr.style.display = 'inline-flex';
        pr.style.order = '5';
    }

    // "Support hours required": one title.
    var nh = document.getElementById('supportivo-create-no-hours');
    if (nh) {
        var mark = function () {
            var m = nh.closest('.supportivo-create-modal');
            if (m) { m.classList.toggle('spv-m-no-hours', getComputedStyle(nh).display !== 'none'); }
        };
        mark();
        new MutationObserver(mark).observe(nh, { attributes: true, attributeFilter: ['style', 'class'] });
    }

    // An empty tickets list gets the create button.
    var empty = document.querySelector('.supportivo-tickets-list .supportivo-empty');
    var create = document.querySelector('button.supportivo-open-create');
    if (empty && create && !document.querySelector('.supportivo-ticket-card') && !empty.querySelector('.spv-m-empty-cta')) {
        var cta = create.cloneNode(true);
        cta.classList.add('spv-m-empty-cta');
        cta.classList.remove('supportivo-open-create');
        cta.addEventListener('click', function () { create.click(); });
        empty.appendChild(cta);
    }

    // My Files: "PDF · 658 KB · 6 Dec 2026" and the ticket under the name.
    function fileRows(root) {
        (root || document).querySelectorAll('.supportivo-file-row').forEach(function (row) {
            if (row.querySelector('.spv-m-file-info')) { return; }
            var cols = row.querySelectorAll('.file-col');
            var ext = ((row.querySelector('.file-icon') || {}).textContent || '').trim().toUpperCase();
            var size = cols[3] ? cols[3].textContent.trim() : '';
            var date = cols[4] ? cols[4].textContent.trim() : '';
            var info = document.createElement('div');
            info.className = 'spv-m-file-info';
            info.textContent = [ext, size, date].filter(Boolean).join(' · ');
            row.appendChild(info);
            var ticket = cols[1] ? cols[1].textContent.trim() : '';
            if (ticket && ticket !== '—' && ticket !== '-') {
                var tk = document.createElement('div');
                tk.className = 'spv-m-file-ticket';
                tk.textContent = ticket;
                row.appendChild(tk);
            }
            // Who uploaded it: "Name · Role".
            var who = row.querySelector('.file-user');
            if (who) {
                var parts = [];
                who.querySelectorAll('strong, span').forEach(function (el) { var t = el.textContent.trim(); if (t) { parts.push(t); } });
                if (parts.length) {
                    var u = document.createElement('div');
                    u.className = 'spv-m-file-user';
                    u.textContent = parts.join(' · ');
                    row.appendChild(u);
                }
            }
            row.querySelectorAll('.file-actions a, .file-actions button').forEach(function (a) {
                if (!a.getAttribute('title') && a.getAttribute('aria-label')) { a.setAttribute('title', a.getAttribute('aria-label')); }
            });
        });
    }
    fileRows();

    // My Files window: the file type next to each file ("PDF"), as in My Files.
    function pickerItems(root) {
        (root || document).querySelectorAll('#supportivo-user-files .file-item').forEach(function (item) {
            if (item.querySelector('.spv-m-ext')) { return; }
            var name = ((item.querySelector('strong') || {}).textContent || '').trim();
            var m = name.match(/\.([A-Za-z0-9]{1,5})$/);
            var ext = document.createElement('span');
            ext.className = 'spv-m-ext';
            ext.setAttribute('aria-hidden', 'true');
            ext.textContent = m ? m[1].toUpperCase() : '';
            item.insertBefore(ext, item.firstChild);
        });
    }
    pickerItems();

    // Hours history: a row's empty cells take no room.
    document.querySelectorAll('.supportivo-hours-table td').forEach(function (td) {
        if (!td.textContent.trim() && !td.querySelector('img, svg')) { td.classList.add('spv-m-empty'); }
    });

    // Rows and windows filled in later (pagination, My Files window).
    new MutationObserver(function (list) {
        list.forEach(function (m) {
            m.addedNodes.forEach(function (n) {
                if (n.nodeType === 1) { fileRows(n.parentNode || n); pickerItems(n.parentNode || n); numeric(n.parentNode || n); }
            });
        });
    }).observe(document.body, { childList: true, subtree: true });

})();
