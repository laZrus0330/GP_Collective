/**
 * Campus Merch UX Script
 * Handles password visibility, live password strength meter, 
 * campus detection from a CSU email domain, and client-side validation.
 */

/** Show the department choices for the selected or detected campus. */
function refreshDepartments() {
    const departmentSelect = document.getElementById('reg-department');
    const campusSelect = document.getElementById('reg-campus');
    if (!departmentSelect || !campusSelect) return;
    const departments = JSON.parse(departmentSelect.dataset.departments)[campusSelect.value] || [];
    const previous = departmentSelect.value;
    departmentSelect.replaceChildren(
        new Option(departments.length ? 'Select your department' : 'Select your campus first', ''),
        ...departments.map(name => new Option(name, name))
    );
    departmentSelect.value = departments.includes(previous) ? previous : '';
}

/** Fill and lock the Campus dropdown when the email is a CSU address */
function triggerCampusDetection(emailId, hintId) {
    const emailInput   = document.getElementById(emailId);
    const campusSelect = document.getElementById('reg-campus');
    const hint         = document.getElementById(hintId);
    if (!emailInput || !campusSelect) return;
    const email = emailInput.value.trim().toLowerCase();
    let detected = null;
    if (email.endsWith('@carsu.edu.ph')) detected = 'Main';
    else if (email.endsWith('@csucc.edu.ph')) detected = 'Cabadbaran';

    // A CSU email decides the campus (the server ignores the dropdown then).
    if (detected) {
        campusSelect.value = detected;
    } else if (campusSelect.disabled) {
        campusSelect.value = '';   // email changed away from CSU: let them choose again
    }
    campusSelect.disabled = detected !== null;
    refreshDepartments();
    if (hint) {
        hint.textContent = detected
            ? 'Set automatically from your CSU email.'
            : 'A CSU email (@carsu.edu.ph or @csucc.edu.ph) fills this in automatically.';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // 1. Password Visibility Toggle
    document.querySelectorAll('.password-toggle').forEach(button => {
        button.addEventListener('click', function() {
            const targetId = this.getAttribute('data-target');
            const input = document.getElementById(targetId);

            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    this.innerHTML = '<i data-lucide="eye-off"></i>';
                } else {
                    input.type = 'password';
                    this.innerHTML = '<i data-lucide="eye"></i>';
                }

                if (window.lucide) {
                    lucide.createIcons();
                }
            }
        });
    });

    // 2. Live Campus Detection on the student email input
    const emailInputS = document.getElementById('reg-email-s');
    if (emailInputS && document.getElementById('reg-campus')) {
        emailInputS.addEventListener('input', () => triggerCampusDetection('reg-email-s', 'campus-hint'));
        triggerCampusDetection('reg-email-s', 'campus-hint');
        document.getElementById('reg-campus').addEventListener('change', refreshDepartments);
    }

    // ── Username availability (handbook §4.9 — check while typing) ─────────
    const usernameInput  = document.getElementById('reg-username');
    const usernameStatus = document.getElementById('username-status');
    let _usernameTimer = null;

    function checkUsernameAvailability(input) {
        const el = input || usernameInput;
        const status = usernameStatus;
        if (!el || !status) return;
        const value = (el.value || '').trim();
        if (value.length < 6) { status.textContent = ''; return; }
        status.textContent = 'Checking…';
        if (_usernameTimer) clearTimeout(_usernameTimer);
        _usernameTimer = setTimeout(() => {
            fetch('ajax/check_username.php?username=' + encodeURIComponent(value))
                .then(r => r.json())
                .then(data => {
                    status.textContent = data.message || '';
                    status.classList.toggle('username-available', data.available);
                    status.classList.toggle('username-taken', !data.available);
                })
                .catch(() => { status.textContent = ''; });
        }, 400);
    }
    if (usernameInput) { usernameInput.addEventListener('blur', () => checkUsernameAvailability()); }

    // ── Lockout countdown (handbook §8.3): live timer, disabled buttons ─────
    // Used by the student and admin login pages. The server sends the seconds
    // left (account lockout or network block); the timer counts down to a
    // fixed end time, so it stays right even if the tab sleeps.
    function initLockout() {
        const countdown = document.getElementById('lockout-countdown');
        if (!countdown) return;
        const seconds   = parseInt(countdown.dataset.retryAfter ?? '0', 10) || 0;
        const timerText = document.getElementById('lockout-timer-text');
        const submit    = document.getElementById('login-submit');
        const register  = document.getElementById('register-link');
        const endsAt    = Date.now() + seconds * 1000;
        const format = (s) => (s >= 60
            ? Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')
            : s + 's');
        const setLocked = (locked) => {
            if (submit) submit.disabled = locked;
            if (register) register.classList.toggle('disabled', locked);
        };
        let timer = null;
        const tick = () => {
            const left = Math.ceil((endsAt - Date.now()) / 1000);
            if (left <= 0) {
                clearInterval(timer);
                countdown.classList.add('is-done');
                if (timerText) timerText.textContent = 'You can sign in again.';
                setLocked(false);
                return;
            }
            if (timerText) timerText.textContent = 'Too many failed attempts. Try again in ' + format(left);
            setLocked(true);
        };
        if (seconds <= 0) return;
        countdown.hidden = false;
        tick();
        timer = setInterval(tick, 250);
    }
    initLockout();

    // ── Password strength meters (register + admin register) ───────────────
    const regPwd = document.getElementById('reg-password');
    if (regPwd) regPwd.addEventListener('input', () => updateStrengthMeter(regPwd, ''));
    const admPwd = document.getElementById('adm-password');
    if (admPwd) admPwd.addEventListener('input', () => updateStrengthMeter(admPwd, 'adm-'));
    // Field validation lives in assets/js/forms.js (UI/UX plan U2).
});

// ── Password Strength Meter (shared by student + admin registration) ───────
/** Minimum length comes from the input's minlength (rendered from PHP
 *  PASSWORD_MIN_LENGTH), so the server stays the single source of truth. */
function passwordMinLength(input) {
    return (input && input.minLength > 0) ? input.minLength : 8;
}

/**
 * Update a strength meter. `prefix` selects the element set:
 *   ''     → #pwd-strength-container, #pwd-strength-text, #req-*
 *   'adm-' → #adm-pwd-strength-container, #adm-pwd-strength-text, #adm-req-*
 * Checks mirror validate_password_strength() in includes/services/validators.php.
 */
function updateStrengthMeter(input, prefix) {
    if (!input) return;
    const pwd = input.value;
    const checks = {
        length: pwd.length >= passwordMinLength(input),
        upper:  /[A-Z]/.test(pwd),
        lower:  /[a-z]/.test(pwd),
        num:    /\d/.test(pwd),
        spec:   /[^A-Za-z0-9]/.test(pwd),
    };

    Object.entries(checks).forEach(([key, met]) => {
        const req = document.getElementById(prefix + 'req-' + key);
        if (req) req.classList.toggle('met', met);
    });

    const container = document.getElementById(prefix + 'pwd-strength-container');
    const text = document.getElementById(prefix + 'pwd-strength-text');
    if (!container || !text) return;

    const score = Object.values(checks).filter(Boolean).length;
    container.className = 'password-strength';
    if (pwd.length === 0) {
        text.textContent = 'Password strength';
    } else if (score <= 2) {
        container.classList.add('strength-weak');
        text.textContent = 'Weak';
    } else if (score <= 4) {
        container.classList.add('strength-medium');
        text.textContent = 'Medium';
    } else {
        container.classList.add('strength-strong');
        text.textContent = 'Strong';
    }
}

// 5. E-Commerce Interactive Script (Cart, Modals, Category Filter, Search)
(function() {
    // Local storage cart state
    let cart = JSON.parse(localStorage.getItem('gp_campus_cart') || '[]');

    function saveCart() {
        localStorage.setItem('gp_campus_cart', JSON.stringify(cart));
        updateCartUI();
    }

    function updateCartUI() {
        const badgeEl = document.getElementById('cart-badge-count');
        const listEl = document.getElementById('cart-items-list');
        const subtotalEl = document.getElementById('cart-subtotal-val');

        const totalItems = cart.reduce((sum, item) => sum + item.qty, 0);
        const subtotal = cart.reduce((sum, item) => sum + (item.price * item.qty), 0);

        if (badgeEl) badgeEl.textContent = totalItems;
        if (subtotalEl) subtotalEl.textContent = '₱' + subtotal.toFixed(2);

        if (listEl) {
            if (cart.length === 0) {
                listEl.innerHTML = `
                    <div class="empty-state empty-state--compact">
                        <i data-lucide="shopping-bag" width="36" height="36"></i>
                        <h3>Your cart is empty</h3>
                        <p>Browse campus merch to add items.</p>
                    </div>
                `;
            } else {
                listEl.innerHTML = cart.map((item, index) => `
                    <div class="cart-item-row">
                        <div class="cart-item-info">
                            <div class="cart-item-title">${escapeHTML(item.name)}</div>
                            <div class="cart-item-price">₱${(item.price * item.qty).toFixed(2)}</div>
                            <div class="cart-qty-ctrl">
                                <button class="qty-btn" onclick="updateCartItemQty(${index}, -1)">-</button>
                                <span class="script-span-font-size-font-weight">${item.qty}</span>
                                <button class="qty-btn" onclick="updateCartItemQty(${index}, 1)">+</button>
                                <button class="script-button-background-border" onclick="removeCartItem(${index})">Remove</button>
                            </div>
                        </div>
                    </div>
                `).join('');
            }
            if (window.lucide) lucide.createIcons();
        }
    }

    function escapeHTML(str) {
        return str.replace(/[&<>'"]/g, 
            tag => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[tag] || tag)
        );
    }

    window.addToCart = function(id, name, price, variant) {
        const existing = cart.find(item => item.id === id && item.variant === variant);
        if (existing) {
            existing.qty += 1;
        } else {
            cart.push({ id, name, price: parseFloat(price), variant: variant || 'Standard', qty: 1 });
        }
        saveCart();
        showToast(`Added "${name}" to cart.`);
        openCartDrawer();
    };

    window.updateCartItemQty = function(index, delta) {
        if (cart[index]) {
            cart[index].qty += delta;
            if (cart[index].qty <= 0) {
                cart.splice(index, 1);
            }
            saveCart();
        }
    };

    window.removeCartItem = function(index) {
        if (cart[index]) {
            cart.splice(index, 1);
            saveCart();
            showToast('Removed from cart.');
        }
    };

    window.openCartDrawer = function() {
        const drawer = document.getElementById('cart-drawer');
        const backdrop = document.getElementById('drawer-backdrop');
        if (drawer) drawer.classList.add('active');
        if (backdrop) backdrop.classList.add('active');
    };

    window.closeCartDrawer = function() {
        const drawer = document.getElementById('cart-drawer');
        const backdrop = document.getElementById('drawer-backdrop');
        if (drawer) drawer.classList.remove('active');
        if (backdrop) backdrop.classList.remove('active');
    };

    // One live region for every toast on the page. It must exist before a
    // toast is added, or screen readers skip the first message.
    function toastContainer() {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'toast-container';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('aria-atomic', 'false');
            document.body.appendChild(container);
        }
        return container;
    }

    const TOAST_ICONS = { success: 'check-circle', danger: 'alert-circle', warning: 'alert-triangle', info: 'info' };

    /**
     * Show a short message in the corner. type: success | danger | warning | info
     * (same types and icons as .alert). It stays about 4 s plus 1 s per 10 words,
     * and waits while the pointer or keyboard focus is on it.
     */
    window.showToast = function(msg, type = 'success') {
        if (type === 'error') type = 'danger';
        if (!TOAST_ICONS[type]) type = 'info';

        const container = toastContainer();
        const toast = document.createElement('div');
        toast.className = `toast toast--${type}`;
        // Errors and warnings interrupt; success and info wait their turn.
        toast.setAttribute('role', (type === 'danger' || type === 'warning') ? 'alert' : 'status');
        toast.innerHTML = `<i data-lucide="${TOAST_ICONS[type]}" width="16" height="16"></i>`
            + `<span class="toast__message">${escapeHTML(msg)}</span>`
            + `<button type="button" class="toast__close" aria-label="Dismiss message">&times;</button>`;
        container.appendChild(toast);
        if (window.lucide) lucide.createIcons();

        const words = String(msg).trim().split(/\s+/).length;
        let remaining = 4000 + Math.floor(words / 10) * 1000;
        let timer = null;
        let startedAt = 0;

        const dismiss = () => {
            clearTimeout(timer);
            toast.classList.add('toast--leaving');
            setTimeout(() => toast.remove(), 300);
        };
        const start = () => { clearTimeout(timer); startedAt = Date.now(); timer = setTimeout(dismiss, remaining); };
        const pause = () => { clearTimeout(timer); remaining -= Date.now() - startedAt; };

        toast.addEventListener('mouseenter', pause);
        toast.addEventListener('mouseleave', start);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('focusout', start);
        toast.querySelector('.toast__close').addEventListener('click', dismiss);
        start();
    };

    window.filterCategory = function(catName, btn) {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        if (btn) btn.classList.add('active');

        let shown = 0;
        document.querySelectorAll('.product-card').forEach(card => {
            const cardCat = card.getAttribute('data-category');
            if (catName === 'all' || cardCat === catName) {
                card.hidden = false;
                shown++;
            } else {
                card.hidden = true;
            }
        });
        // A category with no products gets a deliberate empty state.
        const empty = document.getElementById('products-empty');
        if (empty) empty.hidden = shown > 0;
    };

    // "Show all products" inside that empty state
    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-show-all-products]')) return;
        window.filterCategory('all', document.querySelector('.product-filter-tabs .tab-btn'));
    });

    // Quick View Modal
    window.openQuickView = function(name, price, category, desc, badge) {
        const modal = document.getElementById('quick-view-modal');
        if (!modal) return;

        document.getElementById('qv-title').textContent = name;
        document.getElementById('qv-price').textContent = '₱' + parseFloat(price).toFixed(2);
        document.getElementById('qv-category').textContent = category.toUpperCase();
        document.getElementById('qv-desc').textContent = desc || 'Official Caraga State University campus merchandise made with premium materials.';
        document.getElementById('qv-add-btn').onclick = function() {
            addToCart(name.toLowerCase().replace(/\s+/g, '-'), name, price, 'Standard');
            closeQuickView();
        };

        modal.classList.add('active');
    };

    window.closeQuickView = function() {
        const modal = document.getElementById('quick-view-modal');
        if (modal) modal.classList.remove('active');
    };

    // Live Search
    window.openSearchModal = function() {
        const modal = document.getElementById('search-modal');
        if (modal) {
            modal.classList.add('active');
            const input = document.getElementById('search-input');
            if (input) input.focus();
        }
    };

    window.closeSearchModal = function() {
        const modal = document.getElementById('search-modal');
        if (modal) modal.classList.remove('active');
    };

    window.handleLiveSearch = function() {
        const query = (document.getElementById('search-input')?.value || '').toLowerCase().trim();
        const resultsEl = document.getElementById('search-results-list');
        if (!resultsEl) return;

        if (query.length === 0) {
            resultsEl.innerHTML = '<p class="script-p-color-font-size">Start typing to search campus products...</p>';
            return;
        }

        const cards = Array.from(document.querySelectorAll('.product-card'));
        const matches = cards.filter(card => {
            const title = card.querySelector('.product-title')?.textContent.toLowerCase() || '';
            const cat = card.getAttribute('data-category') || '';
            return title.includes(query) || cat.includes(query);
        });

        if (matches.length === 0) {
            resultsEl.innerHTML = `
                <div class="empty-state empty-state--compact">
                    <h3>No products match "${escapeHTML(query)}"</h3>
                    <p>Try a shorter word, or browse the categories.</p>
                </div>`;
        } else {
            resultsEl.innerHTML = matches.map(card => {
                const title = card.querySelector('.product-title')?.textContent || '';
                const price = card.querySelector('.product-price')?.textContent || '';
                return `
                    <div class="script-div-display-justify-content">
                        <div>
                            <div class="script-div-font-weight-font-size">${escapeHTML(title)}</div>
                            <div class="script-div-font-size-color">${escapeHTML(price)}</div>
                        </div>
                        <button class="btn-add-cart" onclick="closeSearchModal(); openQuickView('${escapeHTML(title)}', '${price.replace('₱','')}', 'merch')">View</button>
                    </div>
                `;
            }).join('');
        }
    };

    // Initialize cart state on load
    document.addEventListener('DOMContentLoaded', () => {
        toastContainer();
        updateCartUI();
    });
})();

/* ==========================================================================
   Global Icon Initialization & Admin Portal Scripts
   ========================================================================== */
/* ==========================================================================
   Page widgets driven by data-* attributes (replaced per-page inline scripts)
   ========================================================================== */

// Dismiss an alert: <button data-dismiss="alert"> inside .alert (see render_alert()).
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-dismiss="alert"]');
    if (!btn) return;
    const box = btn.closest('.alert');
    if (box) box.remove();
});

// CAPTCHA refresh: <button data-captcha-reload="<img id>"> reloads that image.
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-captcha-reload]');
    if (!btn) return;
    const img = document.getElementById(btn.dataset.captchaReload);
    if (img) img.src = img.getAttribute('src').split('?')[0] + '?v=' + Date.now();
});

document.addEventListener('DOMContentLoaded', () => {
    // OTP resend cooldown: <button data-cooldown="secs" data-cooldown-text="<label span id>">
    document.querySelectorAll('[data-cooldown]').forEach((btn) => {
        let left = parseInt(btn.dataset.cooldown, 10) || 0;
        const text = document.getElementById(btn.dataset.cooldownText);
        if (left <= 0 || !text) return;
        const timer = setInterval(() => {
            left--;
            if (left <= 0) {
                clearInterval(timer);
                btn.removeAttribute('disabled');
                text.textContent = 'Resend code';
            } else {
                text.textContent = `Resend in ${left}s`;
            }
        }, 1000);
    });

    // OTP input: digits only, submit the form once 6 digits are typed or pasted.
    // A code form is sent once: the auto-submit plus an Enter or a click
    // would post the code twice, and the second post arrives with a session
    // ID the first one already replaced, which signs the person out again.
    document.querySelectorAll('[data-otp-autosubmit]').forEach((input) => {
        const form = input.form;
        if (!form) return;
        form.addEventListener('submit', (e) => {
            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            form.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
        });
        const finishEntry = () => {
            input.value = input.value.replace(/\D/g, '');
            if (input.value.length === 6 && form.dataset.submitting !== '1') {
                // requestSubmit() runs the submit handler above; submit() would skip it
                if (form.requestSubmit) { form.requestSubmit(); } else { form.dataset.submitting = '1'; form.submit(); }
            }
        };
        input.addEventListener('input', finishEntry);
        input.addEventListener('paste', (event) => {
            if (!event.clipboardData) return;

            // Normalize copied codes before the browser applies maxlength.
            const digits = event.clipboardData.getData('text/plain').replace(/[\s-]/g, '');
            event.preventDefault();
            if (!/^\d{1,6}$/.test(digits)) return;

            if (digits.length === 6) {
                input.value = digits;
            } else {
                const start = input.selectionStart ?? input.value.length;
                const end = input.selectionEnd ?? start;
                const available = 6 - (input.value.length - (end - start));
                input.setRangeText(digits.slice(0, Math.max(0, available)), start, end, 'end');
            }
            finishEntry();
        });
    });

    // OTP expiry countdown (display only; the server enforces real expiry).
    // The server sends the seconds left on the current code, so a refresh
    // continues the countdown; counting to a fixed end time keeps it right
    // even when the tab was in the background.
    const expiryEl = document.querySelector('[data-expires-in]');
    if (expiryEl) {
        const end = Date.now() + (parseInt(expiryEl.dataset.expiresIn, 10) || 0) * 1000;
        let timer = null;
        const render = () => {
            const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            const m = Math.floor(left / 60);
            const s = left % 60;
            expiryEl.textContent = left > 0
                ? `Expires in ${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
                : 'This code has expired. Request a new code.';
            if (left <= 0 && timer) clearInterval(timer);
        };
        render();
        timer = setInterval(render, 250);
    }
});

// Right after a sign-out or an expired session, the sign-in page holds the
// Back button (<body data-lock-history>): each Back press lands on this page
// again instead of the pages of the account that just ended. The account is
// already signed out on the server; this only keeps the history from
// leading back. A second entry is added at the first click or key press,
// because Chrome skips history entries a page adds before anyone touches it.
(() => {
    if (!document.body || !document.body.hasAttribute('data-lock-history')) return;
    const hold = () => history.pushState({ lockHistory: true }, '', location.href);
    hold();
    const holdOnTouch = () => {
        hold();
        window.removeEventListener('pointerdown', holdOnTouch, true);
        window.removeEventListener('keydown', holdOnTouch, true);
    };
    window.addEventListener('pointerdown', holdOnTouch, true);
    window.addEventListener('keydown', holdOnTouch, true);
    window.addEventListener('popstate', hold);
})();

// A form marked data-submit-once is posted once. These forms create an
// account or sign someone in and email a code, which takes a few seconds; a
// second click or Enter in that time posted the form again, and the browser
// showed the answer to the copy ("already registered") instead of the code
// page. forms.js is loaded first, so its field checks have already run: a
// submit they stopped does not lock the form.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-submit-once]').forEach((form) => {
        const buttons = () => form.querySelectorAll('button[type="submit"]');
        const release = () => {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            buttons().forEach((b) => {
                if (b.dataset.lockedBySubmit !== '1') return; // leave other locks alone
                delete b.dataset.lockedBySubmit;
                b.disabled = false;
                if (b.dataset.idleHtml !== undefined) b.innerHTML = b.dataset.idleHtml;
            });
        };
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            form.setAttribute('aria-busy', 'true');
            buttons().forEach((b) => {
                if (b.disabled) return;
                b.dataset.lockedBySubmit = '1';
                b.disabled = true;
                if (b.dataset.busyText) {
                    b.dataset.idleHtml = b.innerHTML;
                    b.textContent = b.dataset.busyText;
                }
            });
        });
        // Back from the next page can restore this one from the browser's
        // cache with the button still locked: unlock it.
        window.addEventListener('pageshow', (e) => {
            if (e.persisted) release();
        });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    // 1. Initialize Lucide Icons globally
    if (window.lucide) {
        lucide.createIcons();
    }
});
