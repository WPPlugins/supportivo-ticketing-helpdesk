/**
 * Supportivo Setup Wizard — consolidated JS for all wizard steps.
 *
 * This file is enqueued once for the whole wizard (all steps share one
 * page load per step, not one bundle per step), so every block below
 * guards on its own DOM element(s) existing before doing anything — only
 * the block matching the step actually being rendered will find its
 * elements and run.
 *
 * Dynamic data comes from the SupportivoWizard object localized via
 * wp_localize_script() in class-supportivo-setup-wizard.php.
 */
(function () {
    'use strict';

    var data = window.SupportivoWizard || {};

    /**
     * STEP: business — select-a-business-type cards.
     */
    (function () {
        var cards = document.querySelectorAll('.spv-business-card');
        var btn = document.getElementById('spv-business-next');
        if (!btn || !cards.length) return;

        var saved = data.savedBusinessType || '';
        if (saved) btn.disabled = false;

        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                cards.forEach(function (c) {
                    c.classList.remove('spv-business-card--selected');
                });
                card.classList.add('spv-business-card--selected');
                card.querySelector('input[type=radio]').checked = true;
                btn.disabled = false;
            });
        });
    })();

    /**
     * STEP: features — "Require hours" shows with its saved value as soon as
     * Support Hours is turned on, so nothing unseen is turned on with it.
     */
    (function () {
        var hours = document.getElementById('module_support_hours');
        var sub = document.querySelector('[data-spv-hours-sub]');
        if (!hours || !sub) return;

        function sync() { sub.hidden = !hours.checked; }
        hours.addEventListener('change', sync);
        sync(); // a page opened again with Back keeps its ticks
    })();

    /**
     * STEP: woocommerce (not installed) — "Install WooCommerce" AJAX button.
     */
    (function () {
        var btn = document.getElementById('spv-install-woo-btn');
        if (!btn) return;

        var label = document.getElementById('spv-install-woo-label');
        var icon = document.getElementById('spv-install-woo-icon');
        var status = document.getElementById('spv-woo-status');
        var nonce = data.installWoo && data.installWoo.nonce;
        var ajaxUrl = data.ajaxUrl;
        var i18n = data.i18n || {};

        function setStatus(msg, type) {
            status.style.display = 'block';
            status.textContent = msg;
            status.style.background = type === 'error' ? '#fef2f2' : (type === 'success' ? '#f0fdf4' : '#f1f5f9');
            status.style.color = type === 'error' ? '#991b1b' : (type === 'success' ? '#166534' : '#475569');
            status.style.border = '1px solid ' + (type === 'error' ? '#fecaca' : (type === 'success' ? '#bbf7d0' : '#e2e8f0'));
        }

        btn.addEventListener('click', function () {
            btn.disabled = true;
            icon.innerHTML = '<path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83" style="animation:spv-spin 1s linear infinite"/>';
            label.textContent = i18n.installing || 'Installing WooCommerce…';
            setStatus(i18n.installingBody || 'Downloading and installing WooCommerce. This may take a moment…', 'info');

            var formData = new FormData();
            formData.append('action', 'supportivo_install_woocommerce');
            formData.append('nonce', nonce);

            fetch(ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res.success) {
                        setStatus(i18n.installedSuccess || 'WooCommerce installed successfully! Refreshing…', 'success');
                        label.textContent = i18n.done || 'Done! Refreshing…';
                        setTimeout(function () {
                            window.location.href = data.wooStepUrl;
                        }, 1200);
                    } else {
                        var msg = (res.data && res.data.message) ? res.data.message : (i18n.installFailed || 'Installation failed. Please install WooCommerce manually.');
                        setStatus(msg, 'error');
                        btn.disabled = false;
                        icon.innerHTML = '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>';
                        label.textContent = i18n.retry || 'Retry Installation';
                    }
                })
                .catch(function () {
                    setStatus(i18n.networkError || 'Network error. Please try again.', 'error');
                    btn.disabled = false;
                    icon.innerHTML = '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>';
                    label.textContent = i18n.retry || 'Retry Installation';
                });
        });
    })();

    /**
     * STEP: woocommerce (WooCommerce active, Subscriptions NOT active) —
     * toggle the "expire after N months" field.
     */
    (function () {
        var cb = document.getElementById('woo_hours_expire');
        var wrap = document.getElementById('spv-expire-months-wrap');
        if (!cb || !wrap) return;

        cb.addEventListener('change', function () {
            wrap.style.display = cb.checked ? 'flex' : 'none';
        });
    })();

    /**
     * STEP: woocommerce (WooCommerce + Subscriptions both active) — same
     * toggle, different element IDs (this variant's form has a second copy
     * of the expiry field).
     */
    (function () {
        var cb = document.getElementById('woo_hours_expire2');
        var wrap = document.getElementById('spv-expire-months-wrap2');
        if (!cb || !wrap) return;

        cb.addEventListener('change', function () {
            wrap.style.display = cb.checked ? 'block' : 'none';
        });
    })();

    /**
     * STEP: import — select-a-ticket-mode cards.
     */
    (function () {
        var cards = document.querySelectorAll('.spv-mode-card');
        if (!cards.length) return;

        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                cards.forEach(function (c) {
                    c.classList.remove('spv-mode-card--selected');
                });
                card.classList.add('spv-mode-card--selected');
                card.querySelector('input[type=radio]').checked = true;
            });
        });
    })();

    /**
     * STEP: what do you want to sell — the plans shown follow the plan types
     * ticked; the whole part follows "Sell support hours in your store".
     */
    (function () {
        var form = document.querySelector('[data-spv-sell]');
        if (!form) return;
        var on = form.querySelector('[data-spv-sell-on]');
        var body = form.querySelector('[data-spv-sell-body]');
        var types = form.querySelectorAll('[data-spv-sell-type]');
        function sync() {
            if (on && body) { body.hidden = !on.checked; }
            var chosen = {};
            Array.prototype.forEach.call(types, function (t) { chosen[t.value] = t.checked && !t.disabled; });
            Array.prototype.forEach.call(form.querySelectorAll('[data-spv-sell-row]'), function (row) {
                row.hidden = !chosen[row.getAttribute('data-spv-sell-row')];
            });
        }
        if (on) { on.addEventListener('change', sync); }
        Array.prototype.forEach.call(types, function (t) { t.addEventListener('change', sync); });
        sync();
    })();
})();
