/**
 * Supportivo: a form marked data-spv-submit-once is sent once (admin and portal),
 * and so are the reply, profile and package forms when a theme's copy of
 * their template has no mark.
 *
 * A second click on its button (or Enter) while the page is still sending
 * would post it again in Safari: e.g. an hours adjustment applied twice, a
 * second template, a reply saved twice or a package added to the cart twice.
 * Nothing else changes: the button keeps its value and the form its data.
 *
 * The form can be sent again:
 * - at once when the form's own script cancelled the submit (validation);
 * - one second after a later handler cancelled it (a theme's AJAX Add to
 *   Cart), so a double click still sends once;
 * - after Esc, which stops the page from loading (the send did not finish);
 * - when the page is restored from the back/forward cache.
 * There is no time limit while a send is going: a slow upload is never sent
 * twice. A send stopped with the browser's Stop button needs Esc or a reload.
 */
(function () {
    'use strict';

    var CANCELLED_HOLD_MS = 1000;

    function release(form) {
        form.removeAttribute('data-spv-sent');
    }

    function releaseAll() {
        var forms = document.querySelectorAll('form[data-spv-sent]');
        for (var i = 0; i < forms.length; i++) {
            release(forms[i]);
        }
    }

    // The mark, or what the plugin's own forms contain: a theme that
    // overrides their templates (themes/<theme>/supportivo/...) may leave
    // the mark out, and the form must still be sent once.
    var KNOWN = '#supportivo-reply-form, form.spv-profile-form';
    var KNOWN_FIELDS = 'input[name="supportivo_package_id"], input[name="supportivo_profile_nonce"]';

    function marked(form) {
        if (!form || !form.hasAttribute) {
            return false;
        }
        return form.hasAttribute('data-spv-submit-once')
            || (form.matches && form.matches(KNOWN))
            || !!form.querySelector(KNOWN_FIELDS);
    }

    // Capture phase, before any other handler (the form's own, a theme's
    // AJAX): a second submit is stopped here, so none of them runs again.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (marked(form) && form.getAttribute('data-spv-sent') === '1') {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    // Bubbling: runs after the form's own handlers, so a submit they
    // cancelled is known (defaultPrevented).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!marked(form) || form.getAttribute('data-spv-sent') === '1') {
            return;
        }
        // Cancelled by the form's own handlers (e.g. validation): not sent.
        if (e.defaultPrevented) {
            return;
        }
        form.setAttribute('data-spv-sent', '1');
        // Cancelled by a handler that runs after this one (a theme's AJAX):
        // nothing left the page, so the form is free again a moment later.
        setTimeout(function () {
            if (e.defaultPrevented) {
                setTimeout(function () {
                    release(form);
                }, CANCELLED_HOLD_MS);
            }
        }, 0);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.key === 'Esc') {
            releaseAll();
        }
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            releaseAll();
        }
    });
})();
