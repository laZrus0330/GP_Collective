/**
 * forms.js — field-level form validation (UI/UX plan U2)
 * ─────────────────────────────────────────────────────────────────────────────
 * Any <form data-validate-form> is checked on submit. Each field opts in with
 * data-validate="<rule>" (see FORM_RULES) and data-label="<Label>". `required`
 * (or data-required) makes a blank value an error; its message comes from
 * data-msg-required, else "<Label> is required.". Messages go into the element
 * with id "<input id>-error", printed by field_error() in core/flash.php.
 *
 * A field is checked when the user leaves it (tabs or clicks to the next
 * one). On submit every invalid field is marked at once, focus moves to the
 * first one, and a marked field is re-checked as the user types. Errors the server printed are
 * marked the same way on page load.
 *
 * Rules and messages mirror includes/services/validators.php and answers.php,
 * so the server rarely finds something the browser did not. Loaded by the
 * sign-in, register and password pages and by the admin footer.
 */

/* ===========================================================================
 * Field-level validation (UI/UX plan U2)
 * ========================================================================= */

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

// Any email domain is accepted (a CSU address only picks the campus).
function emailErrors(v) {
    return EMAIL_RE.test(v.toLowerCase()) ? [] : ['Please enter a valid email address.'];
}

/** rule(value, label, input) → string[] of messages (empty = valid). Blank
 *  values never reach a rule; validateField() handles them. */
const FORM_RULES = {
    // validate_name_part() — each message names the field, the mistake and the fix
    name(v, label) {
        const e = [];
        const quote = xs => [...new Set(xs)].map(x => `"${x}"`).join(', ');
        const fixWord = w => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase();

        const digits = v.match(/\d/g);
        if (digits) e.push(`Numbers are not allowed in ${label}. Remove ${quote(digits)}.`);
        const special = v.match(/[^A-Za-z \d]/g);
        if (special) e.push(`Special characters are not allowed in ${label}. Remove ${quote(special)}.`);
        if (v.includes('  ')) e.push(`Double space is not allowed in ${label}. Use one space between words.`);
        const run = v.match(/(.)\1{2,}/i);
        if (run) e.push(`Three consecutive identical letters are not allowed in ${label} ("${run[0]}").`);

        const letters = v.replace(/[^A-Za-z]/g, '');
        const allCaps = letters.length > 1 && letters === letters.toUpperCase() && letters !== letters.toLowerCase();
        const plain = !/[^A-Za-z ]/.test(v);
        const words = v.split(/\s+/).filter(Boolean);
        if (allCaps) {
            e.push(`Do not use all capital letters in ${label}.` + (plain ? ` Write it as "${words.map(fixWord).join(' ')}".` : ''));
        }

        if (v.length < 2 || v.length > 50) e.push(`${label} must be between 2 and 50 characters (it has ${v.length}).`);

        if (plain && !allCaps) {
            const lowerStart = [], innerCaps = [];
            words.forEach(w => {
                if (/^[A-Z][a-z]*$/.test(w)) return;
                const pair = `"${w}" as "${fixWord(w)}"`;
                (/^[a-z]/.test(w) ? lowerStart : innerCaps).push(pair);
            });
            if (lowerStart.length) e.push(`First letter of each word in ${label} must be capital. Write ${lowerStart.join(', ')}.`);
            if (innerCaps.length) e.push(`Only the first letter of each word in ${label} should be capital. Write ${innerCaps.join(', ')}.`);
        }
        return e;
    },
    // validate_name_extension()
    'name-ext'(v) {
        return /^(Jr\.?|Sr\.?|I{1,3}|IV|IX|X{1,3})$/i.test(v)
            ? [] : [`"${v}" is not a valid Name Extension. Use Roman numerals or initials (e.g. Jr., Sr., I, II, III).`];
    },
    // validate_birthdate()
    birthdate(v) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return ['Birthdate must be in YYYY-MM-DD format.'];
        const [y, m, d] = v.split('-').map(Number);
        const today = new Date();
        const t = [today.getFullYear(), today.getMonth() + 1, today.getDate()];
        const birthKey = y * 10000 + m * 100 + d;
        const todayKey = t[0] * 10000 + t[1] * 100 + t[2];
        if (birthKey > todayKey) return ['Birthdate cannot be in the future.'];
        let age = t[0] - y;
        if (t[1] * 100 + t[2] < m * 100 + d) age--;
        return age < 18 ? ['You must be at least 18 years old to register.'] : [];
    },
    // is_valid_id_number($id, 'student')
    'student-id'(v, label) {
        return /^(\d{4}-\d{4}|\d{3}-\d{5})$/.test(v) ? [] : [`${label} must follow the format 0000-0000 or 000-00000.`];
    },
    // validate_admin_id() / is_valid_id_number($id, 'faculty_staff')
    'staff-id'(v, label) {
        return /^[A-Za-z0-9-]{3,20}$/.test(v) ? [] : [`${label} may contain letters, digits and hyphens only (3–20 characters).`];
    },
    'email': emailErrors,
    'csu-email': emailErrors,
    // Login: email (checked like the register field) or Student ID
    'login-id'(v) { return v.includes('@') ? emailErrors(v) : []; },
    // validate_username()
    username(v) {
        const e = [];
        if (!/^[A-Za-z][A-Za-z0-9]*$/.test(v)) e.push('Username must contain letters and numbers only, starting with a letter.');
        if (v.length < 6 || v.length > 20) e.push('Username must be between 6 and 20 characters.');
        return e;
    },
    // validate_admin_username()
    'admin-username'(v) {
        return /^[A-Za-z0-9_]{6,20}$/.test(v) ? [] : ['Username must be 6–20 characters: letters, numbers and underscores only.'];
    },
    // validate_contact_number()
    contact(v) {
        const digits = v.replace(/\D/g, '');
        return (digits.length === 11 && digits.startsWith('09')) ? [] : ['Contact number must be 11 digits and start with 09.'];
    },
    // validate_address_field($v, $label, $allowDigits, titleCase: false)
    address(v, label, el) {
        const e = [];
        const digits = el.dataset.allowDigits !== undefined;
        const bad = v.match(digits ? /[^A-Za-z0-9 ]/g : /[^A-Za-z ]/g);
        if (bad) {
            const chars = [...new Set(bad)].map(x => `"${x}"`).join(', ');
            e.push((digits ? `${label} may contain letters, digits and spaces only.` : `${label} must contain letters and spaces only.`)
                + ` Remove ${chars}.`);
        }
        if (v.includes('  ')) e.push(`${label} must not contain double spaces. Use one space between words.`);
        if (v.length < 2 || v.length > 50) e.push(`${label} must be between 2 and 50 characters (it has ${v.length}).`);
        return e;
    },
    // validate_zip_code()
    zip(v) {
        const bad = v.match(/\D/g);
        if (bad) return [`ZIP code must be exactly 4 digits. Remove ${[...new Set(bad)].map(x => `"${x}"`).join(', ')}.`];
        return v.length === 4 ? [] : [`ZIP code must be exactly 4 digits (it has ${v.length}).`];
    },
    // validate_security_answer()
    answer(v, label, el) {
        const e = [];
        const max = el.maxLength > 0 ? el.maxLength : 50;
        if (!/^[A-Za-z][A-Za-z ]*$/.test(v)) e.push('Answer may contain letters and spaces only.');
        if (v.includes('  ')) e.push('Answer must not contain double spaces.');
        if (v.length > max) e.push(`Answer must be at most ${max} characters.`);
        if (v.length < 2) e.push('Answer must be at least 2 characters.');
        return e;
    },
    // Three different questions: a pick that repeats an earlier one fails.
    question(v, label, el) {
        const picks = [...el.form.querySelectorAll('[data-validate="question"]')];
        const earlier = picks.slice(0, picks.indexOf(el)).map(s => s.value);
        return earlier.includes(v) ? ['Pick a different question.'] : [];
    },
    // validate_password_strength()
    'new-password'(v, label, el) {
        const e = [];
        const min = el.minLength > 0 ? el.minLength : 8;
        const max = el.maxLength > 0 ? el.maxLength : 64;
        if (v.length < min) e.push(`Password must be at least ${min} characters long.`);
        if (v.length > max) e.push(`Password must be at most ${max} characters.`);
        if (!/[A-Z]/.test(v)) e.push('Password must include at least one uppercase letter (A–Z).');
        if (!/[a-z]/.test(v)) e.push('Password must include at least one lowercase letter (a–z).');
        if (!/[0-9]/.test(v)) e.push('Password must include at least one number (0–9).');
        if (!/[^A-Za-z0-9]/.test(v)) e.push('Password must include at least one special character or symbol (e.g. !@#$%^&*).');
        return e;
    },
    // data-match="<id of the password input>"
    match(v, label, el) {
        const other = document.getElementById(el.dataset.match);
        return (other && v !== other.value) ? ['Passwords do not match.'] : [];
    },
    // A number above 0 (prices). data-msg-invalid overrides the message.
    positive(v, label, el) {
        const n = Number(v);
        return (Number.isFinite(n) && n > 0) ? [] : [el.dataset.msgInvalid || `${label} must be above 0.`];
    },
    // Only the blank check applies (handled in validateField).
    required() { return []; },
};

function isBlankField(el) {
    if (el.type === 'checkbox') return !el.checked;
    const v = (el.value || '').trim();
    return v === '' || (el.tagName === 'SELECT' && v === '0');
}

function validateField(el) {
    if (el.disabled) return [];
    const label = el.dataset.label || 'This field';
    if (isBlankField(el)) {
        const required = el.required || el.dataset.required !== undefined;
        return required ? [el.dataset.msgRequired || `${label} is required.`] : [];
    }
    const rule = FORM_RULES[el.dataset.validate];
    if (!rule) return [];
    const value = el.type === 'password' ? el.value : el.value.trim();
    return [...new Set(rule(value, label, el))];
}

/** Show messages under a field (or clear them when the list is empty), and
 *  keep is-invalid / aria-invalid / aria-describedby in step. */
function setFieldErrors(el, messages) {
    const box = document.getElementById(el.id + '-error');
    const describedBy = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean)
        .filter(id => id !== el.id + '-error');
    if (messages.length) {
        el.classList.add('is-invalid');
        el.setAttribute('aria-invalid', 'true');
        if (box) {
            const span = box.querySelector('span') || box.appendChild(document.createElement('span'));
            span.textContent = '';
            messages.forEach((m, i) => {
                if (i) span.appendChild(document.createElement('br'));
                span.appendChild(document.createTextNode(m));
            });
            box.classList.add('is-visible');
            describedBy.push(box.id);
        }
    } else {
        el.classList.remove('is-invalid');
        el.removeAttribute('aria-invalid');
        if (box) {
            box.classList.remove('is-visible');
            const span = box.querySelector('span');
            if (span) span.textContent = '';
        }
    }
    if (describedBy.length) el.setAttribute('aria-describedby', describedBy.join(' '));
    else el.removeAttribute('aria-describedby');
}

function focusFirstInvalid(el) {
    window.requestAnimationFrame(() => {
        const control = document.getElementById(el.id + '-picker-trigger') || el;
        control.scrollIntoView({ behavior: 'smooth', block: 'center' });
        control.focus({ preventScroll: true });
    });
}

function initFormValidation(form) {
    const fields = () => [...form.querySelectorAll('[data-validate]')];

    form.addEventListener('submit', (e) => {
        let first = null;
        fields().forEach(el => {
            const messages = validateField(el);
            setFieldErrors(el, messages);
            if (messages.length && !first) first = el;
        });
        if (first) {
            e.preventDefault();
            focusFirstInvalid(first);
        }
    });

    // Once a field is marked, re-check it as the user fixes it. A change to
    // one security question or password can fix (or break) its partner.
    const recheck = (e) => {
        const el = e.target.closest('[data-validate]');
        if (!el || !form.contains(el)) return;
        const partners = el.dataset.validate === 'question'
            ? fields().filter(f => f.dataset.validate === 'question')
            : [el, ...fields().filter(f => f.dataset.match === el.id)];
        partners.forEach(f => {
            // Questions are checked live once picked (duplicates show at once);
            // everything else only after it has been marked invalid.
            const live = f.dataset.validate === 'question' && !isBlankField(f);
            if (live || f.classList.contains('is-invalid')) setFieldErrors(f, validateField(f));
        });
    };
    form.addEventListener('input', recheck);
    form.addEventListener('change', recheck);

    // Check a field as soon as the user moves on from it. Focus going to a
    // button in the same input box (show-password eye) or to another window
    // or tab does not count as moving on.
    form.addEventListener('focusout', (e) => {
        const box = e.target.closest('.input-wrapper');
        const picker = e.target.closest('.registration-picker');
        const el  = picker ? picker.querySelector('select[data-validate]')
                  : e.target.matches('[data-validate]') ? e.target
                  : box ? box.querySelector('[data-validate]') : null;
        if (!el || !form.contains(el)) return;
        const next = e.relatedTarget;
        if (!next && !document.hasFocus()) return;
        const area = picker || el.closest('.input-wrapper') || el;
        if (next && area.contains(next)) return;
        setFieldErrors(el, validateField(el));
    });
}

/** Errors printed by the server (field_error() with messages): mark their
 *  inputs and move focus to the first one. */
function markServerFieldErrors() {
    const boxes = [...document.querySelectorAll('.field-error-msg.is-visible[id$="-error"]')];
    let first = null;
    boxes.forEach(box => {
        const el = document.getElementById(box.id.slice(0, -'-error'.length));
        if (!el) return;
        el.classList.add('is-invalid');
        el.setAttribute('aria-invalid', 'true');
        const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (!ids.includes(box.id)) ids.push(box.id);
        el.setAttribute('aria-describedby', ids.join(' '));
        if (!first) first = el;
    });
    if (first) focusFirstInvalid(first);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-validate-form]').forEach(initFormValidation);
    markServerFieldErrors();
});

