/**
 * New client form: fills the Username field from the name (Latin letters,
 * Greek included, and free on this site) until the admin types their own.
 */
(function () {
    var cfg = window.supportivoClientUsername;
    var name = document.getElementById('spv-client-name');
    var email = document.getElementById('spv-client-email');
    var user = document.getElementById('spv-client-username');
    if (!cfg || !name || !user) return;

    var typed = false, timer = null, seq = 0;
    user.addEventListener('input', function () { typed = user.value.trim() !== ''; });

    function suggest() {
        if (typed) return;
        var id = ++seq;
        var body = new FormData();
        body.append('action', 'supportivo_suggest_username');
        body.append('nonce', cfg.nonce);
        body.append('name', name.value);
        body.append('email', email ? email.value : '');
        fetch(cfg.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (id === seq && !typed && res && res.success) user.value = res.data.username;
            })
            .catch(function () {});
    }
    function later() { clearTimeout(timer); timer = setTimeout(suggest, 300); }
    name.addEventListener('input', later);
    if (email) email.addEventListener('input', function () { if (name.value.trim() === '') later(); });
})();
