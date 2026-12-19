/**
 * Supportivo: Support Hours overview, "Manage user" search.
 *
 * Typing 2 characters or more asks the server for matching users (name,
 * username or email; 20 at most). Choosing one fills the hidden user_id;
 * the form is not sent without a chosen user.
 */
(function () {
    'use strict';

    var cfg = window.supportivoHoursUserSearch;
    var input = document.getElementById('spv-manage-user-q');
    var hidden = document.getElementById('spv-manage-user-id');
    var list = document.getElementById('spv-manage-user-results');
    if (!cfg || !input || !hidden || !list) {
        return;
    }
    var form = input.form;
    var msg = form ? form.querySelector('.spv-user-search-msg') : null;
    var timer = null;
    var seq = 0;
    var active = -1;

    function say(text) {
        if (msg) {
            msg.textContent = text || '';
        }
    }

    function close() {
        list.hidden = true;
        list.textContent = '';
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function options() {
        return list.querySelectorAll('[role="option"]');
    }

    function highlight(i) {
        var opts = options();
        if (!opts.length) {
            return;
        }
        active = (i + opts.length) % opts.length;
        for (var k = 0; k < opts.length; k++) {
            opts[k].setAttribute('aria-selected', k === active ? 'true' : 'false');
        }
        input.setAttribute('aria-activedescendant', opts[active].id);
        opts[active].scrollIntoView({ block: 'nearest' });
    }

    function choose(li) {
        hidden.value = li.getAttribute('data-id');
        input.value = li.getAttribute('data-label');
        close();
        say('');
    }

    function show(users) {
        list.textContent = '';
        active = -1;
        if (!users.length) {
            close();
            say(cfg.i18n.none);
            return;
        }
        say('');
        users.forEach(function (u, i) {
            var li = document.createElement('li');
            li.id = 'spv-manage-user-opt-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');
            li.setAttribute('data-id', String(u.id));
            li.setAttribute('data-label', u.name || u.email);
            var name = document.createElement('span');
            name.className = 'spv-user-name';
            name.textContent = u.name || u.email;
            li.appendChild(name);
            if (u.name && u.email) {
                var email = document.createElement('span');
                email.className = 'spv-user-email';
                email.textContent = u.email;
                li.appendChild(email);
            }
            li.addEventListener('mousedown', function (e) {
                e.preventDefault(); // keep the focus in the field
                choose(li);
            });
            list.appendChild(li);
        });
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    function search() {
        var q = input.value.trim();
        var n = ++seq;
        if (q.length < 2) {
            close();
            say('');
            return;
        }
        say(cfg.i18n.searching);
        var body = new FormData();
        body.append('action', 'supportivo_hours_find_users');
        body.append('nonce', cfg.nonce);
        body.append('q', q);
        fetch(cfg.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (n !== seq) {
                    return; // a newer search is on its way
                }
                if (!res || !res.success) {
                    close();
                    say(cfg.i18n.error);
                    return;
                }
                show(res.data.users || []);
            })
            .catch(function () {
                if (n === seq) {
                    close();
                    say(cfg.i18n.error);
                }
            });
    }

    input.addEventListener('input', function () {
        hidden.value = ''; // the text changed: no user chosen any more
        clearTimeout(timer);
        timer = setTimeout(search, 250);
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!list.hidden) {
                e.preventDefault();
                highlight(active + (e.key === 'ArrowDown' ? 1 : -1));
            }
        } else if (e.key === 'Enter') {
            if (!list.hidden && active >= 0) {
                e.preventDefault();
                choose(options()[active]);
            }
        } else if (e.key === 'Escape') {
            close();
        }
    });

    input.addEventListener('blur', function () {
        setTimeout(close, 150);
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            if (!hidden.value) {
                e.preventDefault();
                say(cfg.i18n.choose);
                input.focus();
            }
        });
    }
})();
