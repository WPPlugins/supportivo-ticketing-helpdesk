/*
 * Supportivo Settings: tabs without reload (each with its own URL), a search
 * over every setting of every tab, and a warning before leaving the page
 * with changes that were not saved. Without JavaScript the tabs are links
 * and every form works as is.
 */
(function () {
    'use strict';
    var wrap = document.getElementById('spv-settings-wrap');
    if (!wrap) { return; }
    var i18n = window.supportivoSettingsTabs || {};
    var panels = wrap.querySelectorAll('[data-spv-tab]');
    var links = wrap.querySelectorAll('[data-spv-tab-link]');

    function show(tab, push) {
        var found = false;
        panels.forEach(function (p) {
            var on = p.getAttribute('data-spv-tab') === tab;
            p.hidden = !on;
            if (on) { found = true; }
        });
        if (!found) { return false; }
        links.forEach(function (a) {
            var on = a.getAttribute('data-spv-tab-link') === tab;
            a.classList.toggle('is-current', on);
            if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
        });
        if (push && window.history && history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            url.searchParams.delete('settings-updated');
            url.hash = '';
            history.replaceState(null, '', url.toString());
        }
        return true;
    }

    links.forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) { return; }
            if (show(a.getAttribute('data-spv-tab-link'), true)) { e.preventDefault(); }
        });
    });

    /* ---- Search ---- */
    var input = document.getElementById('spv-settings-search');
    var box = document.getElementById('spv-settings-results');
    var index = [];
    wrap.querySelectorAll('[data-spv-search]').forEach(function (row) {
        var panel = row.closest('[data-spv-tab]');
        if (!panel) { return; }
        var tab = panel.getAttribute('data-spv-tab');
        var link = wrap.querySelector('[data-spv-tab-link="' + tab + '"] span');
        var label = row.querySelector('.spv-ui-row__label');
        var help = row.querySelector('.spv-ui-row__help');
        index.push({
            row: row,
            tab: tab,
            tabName: link ? link.textContent.trim() : '',
            label: label ? label.textContent.replace(/\s+/g, ' ').trim() : '',
            text: ((label ? label.textContent : '') + ' ' + (help ? help.textContent : '')).toLowerCase()
        });
    });

    function fold(s) {
        return s.toLowerCase().normalize ? s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') : s.toLowerCase();
    }
    index.forEach(function (it) { it.folded = fold(it.text); });

    function go(it) {
        show(it.tab, true);
        box.hidden = true;
        input.value = '';
        it.row.scrollIntoView({ block: 'center' });
        it.row.classList.remove('is-hit');
        void it.row.offsetWidth;
        it.row.classList.add('is-hit');
        var field = it.row.querySelector('input:not([type="hidden"]), select, textarea, a');
        if (field) { field.focus({ preventScroll: true }); }
    }

    if (input && box) {
        input.addEventListener('input', function () {
            var q = fold(input.value.trim());
            box.innerHTML = '';
            if (q.length < 2) { box.hidden = true; return; }
            var hits = index.filter(function (it) { return it.folded.indexOf(q) !== -1; });
            if (!hits.length) {
                var empty = document.createElement('div');
                empty.className = 'spv-ui-search__empty';
                empty.textContent = i18n.none || 'No settings found.';
                box.appendChild(empty);
            }
            hits.forEach(function (it) {
                var a = document.createElement('a');
                a.href = '#' + it.row.id;
                a.appendChild(document.createTextNode(it.label));
                var s = document.createElement('span');
                s.textContent = it.tabName;
                a.appendChild(s);
                a.addEventListener('click', function (e) { e.preventDefault(); go(it); });
                box.appendChild(a);
            });
            box.hidden = false;
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { box.hidden = true; input.value = ''; }
            if (e.key === 'Enter') {
                e.preventDefault();
                var first = box.querySelector('a');
                if (first) { first.click(); }
            }
            if (e.key === 'ArrowDown') {
                var a = box.querySelector('a');
                if (a) { e.preventDefault(); a.focus(); }
            }
        });
        box.addEventListener('keydown', function (e) {
            var cur = document.activeElement;
            if (e.key === 'ArrowDown' && cur.nextElementSibling) { e.preventDefault(); cur.nextElementSibling.focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); (cur.previousElementSibling || input).focus(); }
            if (e.key === 'Escape') { box.hidden = true; input.focus(); }
        });
        document.addEventListener('click', function (e) {
            if (!box.contains(e.target) && e.target !== input) { box.hidden = true; }
        });
    }

    /* ---- Unsaved changes ---- */
    var forms = wrap.querySelectorAll('form[data-spv-form]');
    var submitting = null;
    function state(form) {
        var out = [];
        form.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (!el.name || el.type === 'hidden') { return; }
            out.push(el.name + '=' + ((el.type === 'checkbox' || el.type === 'radio') ? el.checked : el.value));
        });
        return out.join('&');
    }
    forms.forEach(function (form) {
        form._spvStart = state(form);
        var flag = form.querySelector('[data-spv-dirty]');
        var check = function () {
            form._spvDirty = state(form) !== form._spvStart;
            if (flag) { flag.hidden = !form._spvDirty; }
        };
        form.addEventListener('input', check);
        form.addEventListener('change', check);
        form.addEventListener('submit', function () { submitting = form; });
    });
    window.addEventListener('beforeunload', function (e) {
        var dirty = false;
        forms.forEach(function (form) { if (form._spvDirty && form !== submitting) { dirty = true; } });
        submitting = null;
        if (dirty) {
            e.preventDefault();
            e.returnValue = '';
            return '';
        }
    });
})();
