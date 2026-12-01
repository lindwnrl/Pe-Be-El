/**
 * password-toggle.js — show/hide control for every password field.
 *
 * Enhancement only: each `input[type="password"]` gets a button that flips the
 * field to `text` and back. Without JavaScript the inputs stay as they are, so
 * nothing breaks — the button simply never appears.
 *
 * The button is `type="button"` on purpose. A bare <button> inside a form
 * defaults to submit and would post the form when clicked.
 */

/* global document */

(function () {
    'use strict';

    var EYE_OPEN =
        '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"' +
        ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M2.5 12s3.6-6.5 9.5-6.5S21.5 12 21.5 12s-3.6 6.5-9.5 6.5S2.5 12 2.5 12z"/>' +
        '<circle cx="12" cy="12" r="3"/>' +
        '</svg>';

    var EYE_CLOSED =
        '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"' +
        ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M2.5 12s3.6-6.5 9.5-6.5S21.5 12 21.5 12s-3.6 6.5-9.5 6.5S2.5 12 2.5 12z"/>' +
        '<circle cx="12" cy="12" r="3"/>' +
        '<path d="M4 20 20 4"/>' +
        '</svg>';

    var counter = 0;

    function enhance(input) {
        if (input.dataset.toggleReady === 'true') return;
        input.dataset.toggleReady = 'true';

        if (!input.id) {
            counter += 1;
            input.id = 'password-field-' + counter;
        }

        var wrap = document.createElement('span');
        wrap.className = 'field__control';

        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'field__toggle';
        button.setAttribute('aria-controls', input.id);
        button.setAttribute('aria-pressed', 'false');
        button.setAttribute('aria-label', 'Tampilkan password');
        button.title = 'Tampilkan password';
        button.innerHTML = EYE_OPEN;

        wrap.appendChild(button);

        function paint(visible) {
            input.type = visible ? 'text' : 'password';
            button.innerHTML = visible ? EYE_CLOSED : EYE_OPEN;
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
            button.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
            button.title = visible ? 'Sembunyikan password' : 'Tampilkan password';
        }

        button.addEventListener('click', function () {
            paint(input.type === 'password');

            // Keep the caret where the user left it, still inside the field.
            input.focus({ preventScroll: true });
            var end = input.value.length;
            try {
                input.setSelectionRange(end, end);
            } catch (_) {
                // Some input types reject selection ranges; focus is enough.
            }
        });
    }

    function enhanceAll() {
        var fields = document.querySelectorAll('input[type="password"]');
        Array.prototype.forEach.call(fields, enhance);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enhanceAll);
    } else {
        enhanceAll();
    }
})();
