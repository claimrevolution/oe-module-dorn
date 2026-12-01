/**
 * Configure Primary (public/primary_config.php) in the browser: the same field checks as
 * PrimaryFieldRules, the state box, ticking "Also update ... on DORN" after an edit, the
 * "+ Add from OpenEMR" picker, the delete confirmation, and remembering "N differ on DORN"
 * for the list.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */
(function () {
    'use strict';

    var config = window.DornPrimaryConfig || {};
    var messages = config.messages || {};
    var STORAGE_PREFIX = 'dornPrimaryDiffers:';
    // The fields DORN's routes carry; editing one ticks "Also update ... on DORN".
    var ROUTE_FIELDS = ['form_name', 'form_phone', 'form_email', 'form_address1', 'form_address2', 'form_city', 'form_state', 'form_zip'];

    function restoreSession() {
        if (window.top && typeof window.top.restoreSession === 'function') {
            window.top.restoreSession();
        }
    }

    // Npi::isValid: the Luhn check over "80840" + the NPI.
    function npiIsValid(npi) {
        if (!/^[0-9]{10}$/.test(npi)) {
            return false;
        }
        var digits = '80840' + npi;
        var sum = 0;
        var double = false;
        for (var i = digits.length - 1; i >= 0; i--) {
            var n = digits.charCodeAt(i) - 48;
            if (double) {
                n *= 2;
                if (n > 9) {
                    n -= 9;
                }
            }
            sum += n;
            double = !double;
        }
        return sum % 10 === 0;
    }

    // PrimaryFieldRules' limits and patterns (RouteFieldRules / PrimarySaveRules in the Labs API).
    var TEXT_MAX = 100;
    var EMAIL_MAX = 255;
    var NAME_CHARS = /^[A-Za-z0-9\-.&_ ]*$/;
    var EMAIL = /^[A-Za-z0-9.\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+$/;
    var ADDRESS_CHARS = /^[\x20-\x7E]*$/;
    var ADDRESS_FORBIDDEN = /[{}<>\[\]]/;
    var STATE = /^[A-Za-z]{2}$/;
    var ZIP = /^[0-9]{5}(-?[0-9]{4})?$/;
    // PrimaryFieldRules::PHONE_FORMATTING: strip a leading + and any of these; a + that isn't leading fails.
    var PHONE_FORMATTING = /^\+|[\s\-().]/g;

    // Characters, not UTF-16 units, as PHP's mb_strlen counts them.
    function length(text) {
        return Array.from(text).length;
    }

    // PrimaryFieldRules::phoneDigits: drop a leading +, spaces, dashes, dots and parentheses, then a
    // leading 1 of an 11-digit number; 10 digits must be left.
    function phoneIsValid(phone) {
        var stripped = phone.replace(PHONE_FORMATTING, '');
        if (/^1[0-9]{10}$/.test(stripped)) {
            stripped = stripped.slice(1);
        }
        return /^[0-9]{10}$/.test(stripped);
    }

    // PrimaryFieldRules::addressLineProblem, for a line that is set.
    function addressLineProblem(line) {
        if (line === '') {
            return null;
        }
        if (length(line) > TEXT_MAX) {
            return 'textLength';
        }
        if (!ADDRESS_CHARS.test(line) || ADDRESS_FORBIDDEN.test(line)) {
            return 'addressChars';
        }
        return null;
    }

    // PrimaryFieldRules::validate, rule for rule: { formFieldName: messageKey }.
    function validate(form) {
        var value = function (name) {
            var field = form.elements.namedItem(name);
            return field ? String(field.value).trim() : '';
        };
        var errors = {};
        var problem;
        if (form.getAttribute('data-is-new') === '1') {
            var npi = value('form_npi');
            if (npi === '') {
                errors.form_npi = 'npiRequired';
            } else if (!/^[0-9]{10}$/.test(npi)) {
                errors.form_npi = 'npiFormat';
            } else if (!npiIsValid(npi)) {
                errors.form_npi = 'npiCheckDigit';
            }
        }

        var name = value('form_name');
        if (name === '') {
            errors.form_name = 'nameRequired';
        } else if (length(name) > TEXT_MAX) {
            errors.form_name = 'nameLength';
        } else if (!NAME_CHARS.test(name)) {
            errors.form_name = 'nameChars';
        }

        if (!phoneIsValid(value('form_phone'))) {
            errors.form_phone = 'phone';
        }

        var email = value('form_email');
        if (email === '') {
            errors.form_email = 'email';
        } else if (length(email) > EMAIL_MAX) {
            errors.form_email = 'emailLength';
        } else if (!EMAIL.test(email)) {
            errors.form_email = 'email';
        }

        var address1 = value('form_address1');
        problem = address1 === '' ? 'address1' : addressLineProblem(address1);
        if (problem !== null) {
            errors.form_address1 = problem;
        }
        problem = addressLineProblem(value('form_address2'));
        if (problem !== null) {
            errors.form_address2 = problem;
        }
        var city = value('form_city');
        problem = city === '' ? 'city' : addressLineProblem(city);
        if (problem !== null) {
            errors.form_city = problem;
        }

        if (!STATE.test(value('form_state'))) {
            errors.form_state = 'state';
        }
        if (!ZIP.test(value('form_zip'))) {
            errors.form_zip = 'zip';
        }
        return errors;
    }

    // Marks one field (or clears it) with the message under it.
    function mark(input, key) {
        var feedback = document.getElementById(input.name + '_error');
        input.classList.toggle('is-invalid', Boolean(key));
        input.setAttribute('aria-invalid', key ? 'true' : 'false');
        if (feedback) {
            feedback.textContent = key ? (messages[key] || '') : '';
        }
    }

    function setUpForm(form) {
        var inputs = form.querySelectorAll('input.form-control');

        var state = form.elements.namedItem('form_state');
        if (state) {
            state.addEventListener('input', function () {
                var cleaned = state.value.replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 2);
                if (cleaned !== state.value) {
                    state.value = cleaned;
                }
            });
        }

        // A marked field is re-checked as it is fixed.
        form.addEventListener('input', function (event) {
            var input = event.target;
            if (input.classList && input.classList.contains('is-invalid')) {
                mark(input, validate(form)[input.name]);
            }
        });

        var box = document.getElementById('update_routes');
        if (box) {
            var touched = false;
            box.addEventListener('change', function () {
                touched = true;
            });
            form.addEventListener('input', function (event) {
                var input = event.target;
                if (!touched && ROUTE_FIELDS.indexOf(input.name) !== -1 && input.value !== input.defaultValue) {
                    box.checked = true;
                }
            });
        }

        form.addEventListener('submit', function (event) {
            var errors = validate(form);
            var first = null;
            Array.prototype.forEach.call(inputs, function (input) {
                mark(input, errors[input.name]);
                if (errors[input.name] && first === null) {
                    first = input;
                }
            });
            if (first !== null) {
                event.preventDefault();
                first.focus();
                return;
            }
            restoreSession();
        });
    }

    function setUpDelete(form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(messages.confirmDelete || '')) {
                event.preventDefault();
                return;
            }
            restoreSession();
        });
    }

    function setUpPicker(toggle, picker, filter) {
        toggle.addEventListener('click', function () {
            picker.hidden = !picker.hidden;
            toggle.setAttribute('aria-expanded', String(!picker.hidden));
            if (!picker.hidden && filter) {
                filter.focus();
            }
        });
        if (filter) {
            filter.addEventListener('input', function () {
                var query = filter.value.trim().toLowerCase();
                Array.prototype.forEach.call(picker.querySelectorAll('[data-filter]'), function (item) {
                    item.hidden = query !== '' && item.getAttribute('data-filter').indexOf(query) === -1;
                });
            });
        }
    }

    // The page knows "N differ on DORN" only for the primary it just compared. Remember it for this
    // browser tab, and show remembered counts on the other entries while their last change matches.
    function rememberComparison() {
        var comparison = config.comparison;
        if (!comparison) {
            return;
        }
        try {
            window.sessionStorage.setItem(STORAGE_PREFIX + comparison.primaryId, JSON.stringify({
                differs: comparison.differs,
                lastModifiedUtc: comparison.lastModifiedUtc
            }));
        } catch (e) {
            // Storage blocked: the list just won't show the other primaries' counts.
        }
    }

    function showRememberedCounts() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-differs-for]'), function (badge) {
            if (!badge.hidden) {
                return;
            }
            var saved = null;
            try {
                saved = JSON.parse(window.sessionStorage.getItem(STORAGE_PREFIX + badge.getAttribute('data-differs-for')) || 'null');
            } catch (e) {
                saved = null;
            }
            if (saved && saved.differs > 0 && saved.lastModifiedUtc === badge.getAttribute('data-last-modified')) {
                badge.textContent = String(messages.differs || '%s').replace('%s', String(saved.differs));
                badge.hidden = false;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        // After a POST the page shows ?primaryId=..., so a reload doesn't send the form again.
        if (config.cleanUrl && window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState(null, '', config.cleanUrl);
        }

        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('a[href^="primary_config.php"]') : null;
            if (link) {
                restoreSession();
            }
        });

        var form = document.getElementById('dornPrimaryForm');
        if (form) {
            setUpForm(form);
        }
        var deleteForm = document.getElementById('dornDeleteForm');
        if (deleteForm) {
            setUpDelete(deleteForm);
        }
        var toggle = document.getElementById('dornPickerToggle');
        var picker = document.getElementById('dornPicker');
        if (toggle && picker) {
            setUpPicker(toggle, picker, document.getElementById('dornPickerFilter'));
        }

        rememberComparison();
        showRememberedCounts();
    });
}());
