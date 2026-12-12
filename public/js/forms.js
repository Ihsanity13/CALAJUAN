/* FORMS: two things every page's forms share, loaded by the layout.

   1. Checking fields before sending.
      The browser's own pop-up bubbles are turned off (novalidate), and any field
      that breaks its rules (required, type="email", maxlength, min...) gets the
      same red message under it that Laravel's errors use. The first wrong field
      gets the focus. data-required="..." words the "empty" message, and
      data-match="password" makes a field repeat another one. Without JavaScript the browser's checks still work, and
      Laravel checks everything again anyway.

      data-max-mb="4" on a file field: files over that size are refused right away,
      instead of after a long upload.

   2. Asking before something that can't be undone.
      <form data-confirm="Your review and its stars are deleted."
            data-confirm-title="Delete your review?"
            data-confirm-button="Delete review">
      opens the site's dialog (the <dialog data-confirm-dialog> in the layout)
      instead of the browser's confirm() box. Cancel, Esc or a click outside closes it. */
(function () {
    'use strict';

    var ALERT_ICON = '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
        + ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        + '<circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.5h.01" /></svg>';

    // ---------------------------------------------------------------
    // 1. Checking fields
    // ---------------------------------------------------------------

    function checkable(form) {
        return form.method.toLowerCase() === 'post' || form.hasAttribute('data-check');
    }

    document.querySelectorAll('form').forEach(function (form) {
        if (checkable(form)) form.noValidate = true;
    });

    // The field's name as its label shows it, without "(optional)" or hidden text
    function labelOf(field) {
        var source = field.type === 'radio' || field.type === 'checkbox'
            ? (field.closest('fieldset') && field.closest('fieldset').querySelector('legend')) || field.labels[0]
            : field.labels && field.labels[0];
        if (!source) return '';
        var copy = source.cloneNode(true);
        copy.querySelectorAll('.optional, .sr-only, svg').forEach(function (n) { n.remove(); });
        return copy.textContent.replace(/\s+/g, ' ').trim().replace(/[:*]$/, '');
    }

    function lower(text) {
        // "Email" -> "email", but leave names like "TIN" or "Facebook page" readable
        return /^[A-Z][a-z]/.test(text) && !/^Facebook/.test(text) ? text.charAt(0).toLowerCase() + text.slice(1) : text;
    }

    function messageFor(field) {
        var v = field.validity;
        var label = labelOf(field) || 'This field';

        if (v.valueMissing) {
            if (field.dataset.required) return field.dataset.required;
            if (field.type === 'radio') return 'Choose ' + lower(label) + '.';
            if (field.type === 'checkbox') return 'Tick this box to go on.';
            if (field.type === 'file') return 'Choose a file for ' + lower(label) + '.';
            if (field.tagName === 'SELECT') return 'Choose a ' + lower(label) + '.';
            return label + ' is required.';
        }
        if (v.typeMismatch && field.type === 'email') return 'Enter an email address, like name@example.com.';
        if (v.typeMismatch && field.type === 'url') return 'Enter a full web address, like https://example.com.';
        if (v.tooShort) return 'Use at least ' + field.minLength + ' characters (you have ' + field.value.length + ').';
        if (v.tooLong) return 'Use at most ' + field.maxLength + ' characters (you have ' + field.value.length + ').';
        if (v.badInput && field.type === 'number') return 'Enter a number.';
        if (v.rangeUnderflow) return 'Enter ' + field.min + ' or more.';
        if (v.rangeOverflow) return 'Enter ' + field.max + ' or less.';
        if (v.stepMismatch) return 'Enter a whole number.';
        if (v.patternMismatch) return field.dataset.patternMessage || field.title || 'Check the format of ' + lower(label) + '.';
        if (v.customError) return field.validationMessage;
        return field.validationMessage;
    }

    // Where the message goes: under the field, or under a group of radio buttons
    function boxOf(field) {
        if (field.type === 'radio') return field.closest('fieldset') || field.parentNode;
        return field.closest('.field') || field.parentNode;
    }

    function errorIdOf(field) {
        if (field.type === 'radio') {
            var group = field.closest('fieldset');
            return (group && group.id ? group.id : field.name.replace(/\W+/g, '-')) + '-error';
        }
        return (field.id || field.name.replace(/\W+/g, '-')) + '-error';
    }

    // The fields that share the message (all radios of a group, or just the one)
    function membersOf(field) {
        if (field.type === 'radio' && field.form) {
            return Array.prototype.filter.call(field.form.elements, function (el) {
                return el.type === 'radio' && el.name === field.name;
            });
        }
        return [field];
    }

    function describe(el, id, on) {
        var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean)
            .filter(function (x) { return x !== id; });
        if (on) ids.push(id);
        if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
        else el.removeAttribute('aria-describedby');
    }

    function showError(field, text) {
        var id = errorIdOf(field);
        var box = boxOf(field);
        var p = document.getElementById(id);
        if (!p) {
            p = document.createElement('p');
            p.className = 'field-error';
            p.id = id;
            box.appendChild(p);
        }
        p.innerHTML = ALERT_ICON;
        p.appendChild(document.createTextNode(' ' + text));
        p.hidden = false;

        var group = field.type === 'radio' ? field.closest('fieldset') : null;
        membersOf(field).forEach(function (el) {
            el.setAttribute('aria-invalid', 'true');
            if (!group) describe(el, id, true);
        });
        if (group) describe(group, id, true);
    }

    function clearError(field) {
        var id = errorIdOf(field);
        var p = document.getElementById(id);
        if (p) p.remove();
        var group = field.type === 'radio' ? field.closest('fieldset') : null;
        membersOf(field).forEach(function (el) {
            el.removeAttribute('aria-invalid');
            if (!group) describe(el, id, false);
        });
        if (group) describe(group, id, false);
    }

    function fieldsOf(form) {
        return Array.prototype.filter.call(form.elements, function (el) {
            // getClientRects: skip fields that aren't on screen (the business ones, for a visitor)
            return el.willValidate && !el.disabled && el.getClientRects().length > 0 && el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button';
        });
    }

    // data-match="password": this field must repeat the one named password
    function matchCheck(field) {
        if (!field.dataset.match || !field.form) return;
        var other = field.form.elements[field.dataset.match];
        var differs = other && field.value !== '' && field.value !== other.value;
        field.setCustomValidity(differs ? "The two passwords don't match." : '');
    }

    // data-max-mb="4": each chosen file must be at most this big
    function sizeCheck(field) {
        if (field.type !== 'file' || !field.dataset.maxMb) return;
        var max = parseFloat(field.dataset.maxMb);
        var big = Array.prototype.filter.call(field.files || [], function (file) {
            return file.size > max * 1024 * 1024;
        })[0];
        field.setCustomValidity(big
            ? '“' + big.name + '” is ' + (big.size / 1024 / 1024).toFixed(1) + ' MB. The limit is ' + max + ' MB; choose a smaller one.'
            : '');
    }

    // Returns the first wrong field, or null when everything is fine
    function check(form) {
        var first = null;
        var seen = {};
        fieldsOf(form).forEach(function (field) {
            if (field.type === 'radio') {
                if (seen[field.name]) return;
                seen[field.name] = true;
            }
            matchCheck(field);
            sizeCheck(field);
            if (field.checkValidity()) {
                if (field.getAttribute('aria-invalid') === 'true' && field.dataset.checked) clearError(field);
                return;
            }
            field.dataset.checked = '1';
            showError(field, messageFor(field));
            if (!first) first = field;
        });
        return first;
    }

    // Once a field has been flagged, its message goes as soon as it's put right
    function recheck(event) {
        var field = event.target;
        if (!field.form || !checkable(field.form) || !field.willValidate) return;

        // Changing a password updates the "don't match" message on its repeat too
        if (field.name) {
            field.form.querySelectorAll('[data-match="' + field.name + '"]').forEach(function (repeat) {
                if (repeat.getAttribute('aria-invalid') !== 'true') return;
                matchCheck(repeat);
                if (repeat.checkValidity()) clearError(repeat);
                else showError(repeat, messageFor(repeat));
            });
        }

        // A file that's too big is flagged as soon as it's chosen
        sizeCheck(field);
        if (field.type === 'file' && field.validity.customError) {
            field.dataset.checked = '1';
            showError(field, messageFor(field));
            return;
        }

        if (field.getAttribute('aria-invalid') !== 'true') return;
        matchCheck(field);
        if (field.checkValidity()) {
            clearError(field);
        } else if (field.dataset.checked) {
            showError(field, messageFor(field));
        }
    }
    document.addEventListener('input', recheck);
    document.addEventListener('change', recheck);

    // ---------------------------------------------------------------
    // 2. The confirm dialog
    // ---------------------------------------------------------------

    var dialog = document.querySelector('[data-confirm-dialog]');
    var canDialog = dialog && typeof dialog.showModal === 'function';
    var pending = null;   // { form, submitter } waiting for an answer

    function ask(form, submitter) {
        var message = form.dataset.confirm;
        if (!canDialog) {
            // Very old browsers: the plain box is better than nothing
            return window.confirm((form.dataset.confirmTitle ? form.dataset.confirmTitle + '\n\n' : '') + message);
        }
        dialog.querySelector('[data-confirm-title]').textContent = form.dataset.confirmTitle || 'Are you sure?';
        dialog.querySelector('[data-confirm-message]').textContent = message;
        dialog.querySelector('[data-confirm-ok]').textContent = form.dataset.confirmButton || 'Delete';
        pending = { form: form, submitter: submitter };
        dialog.returnValue = '';
        dialog.showModal();
        return false;
    }

    if (canDialog) {
        // The red button: close, then send the form for real. Cancel and Esc just close
        // (the <form method="dialog"> inside does that), and the next question replaces `pending`.
        dialog.querySelector('[data-confirm-ok]').addEventListener('click', function () {
            var job = pending;
            pending = null;
            dialog.close('ok');
            if (!job) return;
            job.form.dataset.confirmed = '1';
            if (job.form.requestSubmit) job.form.requestSubmit(job.submitter || undefined);
            else job.form.submit();
        });

        // A click on the dimmed backdrop (outside the card) is the same as Cancel
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) dialog.close('cancel');
        });
    }

    // ---------------------------------------------------------------
    // Show / hide password: the eye button in each password field
    // ---------------------------------------------------------------

    function showPassword(button, show) {
        var field = document.getElementById(button.getAttribute('aria-controls'));
        if (!field) return;
        field.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    }

    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.hidden = false;
        button.addEventListener('click', function () {
            showPassword(button, button.getAttribute('aria-pressed') !== 'true');
        });
    });

    // Passwords go back to dots before the form is sent, so browsers offer to save them
    document.addEventListener('submit', function (event) {
        event.target.querySelectorAll('[data-password-toggle][aria-pressed="true"]').forEach(function (button) {
            showPassword(button, false);
        });
    });

    // ---------------------------------------------------------------
    // On submit: check first, then ask. Runs before the pages' own scripts.
    // ---------------------------------------------------------------

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (checkable(form)) {
            var wrong = check(form);
            if (wrong) {
                event.preventDefault();
                event.stopImmediatePropagation();
                var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                wrong.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
                wrong.focus({ preventScroll: true });
                return;
            }
        }

        if (form.dataset.confirm && !form.dataset.confirmed) {
            if (!ask(form, event.submitter)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
            return;
        }
        delete form.dataset.confirmed;
    }, true);

    // ---------------------------------------------------------------
    // One tap, one send: a second tap while the first is on its way does nothing
    // (no double reviews or plans). On window, so it runs after every other check.
    // ---------------------------------------------------------------

    function settle(form) {
        delete form.dataset.sending;
        form.removeAttribute('aria-busy');
    }

    window.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || form.method.toLowerCase() !== 'post') return;
        if (form.dataset.sending) {
            event.preventDefault();
            return;
        }
        form.dataset.sending = '1';
        form.setAttribute('aria-busy', 'true');
        setTimeout(function () { settle(form); }, 20000);   // stopped or stuck: let them try again
    });

    // Back button: the page returns as it was left, so make its forms usable again
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-sending]').forEach(settle);
    });
})();
