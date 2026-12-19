/*
 * Supportivo admin pages on small screens (up to 782px): tables become cards
 * (each cell is labelled with its column), the tickets list opens a ticket
 * from the whole card, a settings row with only a switch keeps it on the
 * title line. Minutes get the number keypad everywhere. On wider screens
 * nothing else runs.
 */
(function () {
    'use strict';

    document.querySelectorAll('input[name="minutes"], input[name*="minutes"]').forEach(function (i) {
        i.setAttribute('inputmode', 'numeric');
    });

    if (!window.matchMedia || !window.matchMedia('(max-width: 782px)').matches) {
        return;
    }

    var tickets = /[?&]page=supportivo(-tickets)?(&|$)/.test(location.search);

    document.querySelectorAll('table.spv-table, table.spv-cat-table, .spv-table-wrap > table, .spv-cat-table-wrap > table').forEach(function (table) {
        if (table.classList.contains('spv-m-cards')) { return; }
        var heads = [];
        var headRow = table.querySelector('thead tr');
        if (headRow) {
            headRow.querySelectorAll('th, td').forEach(function (th) {
                var span = parseInt(th.getAttribute('colspan') || '1', 10);
                for (var k = 0; k < span; k++) { heads.push(th.textContent.replace(/\s+/g, ' ').trim()); }
            });
        }
        table.classList.add('spv-m-cards');
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            var cells = tr.children;
            if (cells.length === 1) { cells[0].classList.add('spv-m-full'); }
            for (var c = 0; c < cells.length; c++) {
                var cell = cells[c];
                if (!cell.hasAttribute('data-label')) { cell.setAttribute('data-label', heads[c] || ''); }
                if (!cell.textContent.trim() && !cell.querySelector('img, svg, input, button, a, select')) { cell.classList.add('spv-m-empty'); }
            }
        });
    });

    // Tickets list (D4): number, title and status on top, the rest under them; the card opens the ticket.
    if (tickets) {
        document.querySelectorAll('table.spv-m-cards').forEach(function (table) {
            if (!table.querySelector('a[href*="ticket_id="]')) { return; }
            table.classList.add('spv-m-tickets');
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                var link = tr.querySelector('a[href*="ticket_id="]');
                Array.prototype.forEach.call(tr.children, function (td, i) {
                    if (i < 2) { return; }
                    if (td.querySelector('.spv-status-badge') && !tr.querySelector('.spv-m-status')) { td.classList.add('spv-m-status'); }
                    else { td.classList.add('spv-m-rest'); }
                });
                if (!link) { return; }
                tr.addEventListener('click', function (e) {
                    if (e.target.closest('a, button, input, select, label')) { return; }
                    window.location.href = link.href;
                });
            });
        });
    }

    // Settings: a row whose only field is a switch keeps it on the title line.
    document.querySelectorAll('.spv-field-row').forEach(function (row) {
        var control = row.querySelector('.spv-field-control');
        if (!control) { return; }
        var hasSwitch = control.querySelector('input[type="checkbox"]');
        var other = control.querySelector('input:not([type="checkbox"]):not([type="hidden"]), select, textarea, a.spv-btn, a.spv-btn-secondary, a.spv-upgrade-btn');
        if (hasSwitch && !other) { row.classList.add('spv-m-toggle-row'); }
    });
})();
