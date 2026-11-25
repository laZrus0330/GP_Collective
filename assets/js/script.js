/**
 * Campus Merch UX Script
 * Handles password visibility, live password strength meter, 
 * live campus detection based on CSU email domain, client-side
 * validation, and the registration role-toggle animation.
 */

/* ── Registration Role Toggle ─────────────────────────────────────────── */
function switchRole(role) {
    const slider      = document.getElementById('role-slider');
    const btnStudent  = document.getElementById('toggle-student');
    const btnFaculty  = document.getElementById('toggle-faculty');
    const track       = document.getElementById('role-fields-track');
    const roleInput   = document.getElementById('reg-role');

    if (!slider || !track) return;

    // Sync shared visible values (full name, email) between panels
    const nameS  = document.getElementById('reg-full-name-s');
    const nameF  = document.getElementById('reg-full-name-f');
    const emailS = document.getElementById('reg-email-s');
    const emailF = document.getElementById('reg-email-f');

    if (role === 'student') {
        // Carry over values from faculty panel -> student panel
        if (nameF && nameS)   nameS.value  = nameF.value;
        if (emailF && emailS) emailS.value = emailF.value;

        slider.classList.remove('faculty');
        btnStudent.classList.add('active');
        btnFaculty.classList.remove('active');

        // Smoothly slide track to 0% (Student panel)
        track.classList.remove('faculty-active');

        // Sync form fields that POST
        syncStudentFields();

        // Re-run campus detection on student email
        triggerCampusDetection('reg-email-s', 'campus-detection-info');

    } else {
        // Carry over values from student panel -> faculty panel
        if (nameS && nameF)   nameF.value  = nameS.value;
        if (emailS && emailF) emailF.value = emailS.value;

        slider.classList.add('faculty');
        btnFaculty.classList.add('active');
        btnStudent.classList.remove('active');

        // Smoothly slide track to -50% (Faculty panel)
        track.classList.add('faculty-active');

        // Sync form fields that POST
        syncFacultyFields();

        // Re-run campus detection on faculty email
        triggerCampusDetection('reg-email-f', 'campus-detection-info-f');
    }

    if (roleInput) roleInput.value = role;

    // Re-init lucide icons (new icons may have appeared)
    if (window.lucide) lucide.createIcons();

    // Update submit button label
    const submitBtn = document.getElementById('reg-submit-btn');
    if (submitBtn) {
        submitBtn.textContent = role === 'faculty_staff'
            ? 'Create Account'
            : 'Create Account';
    }
}

/**
 * Copy faculty-panel input values into hidden POST-able fields.
 * We use the student panel's named inputs as the source of truth for POST.
 * So when faculty is active, we mirror faculty inputs -> student named inputs.
 */
function syncFacultyFields() {
    // full_name: student panel input has name="full_name" — mirror from faculty
    const nameF  = document.getElementById('reg-full-name-f');
    const nameS  = document.getElementById('reg-full-name-s');
    const emailF = document.getElementById('reg-email-f');
    const emailS = document.getElementById('reg-email-s');
    const empId  = document.getElementById('reg-employee-id');
    const stuId  = document.getElementById('reg-student-id');
    const deptEl = document.getElementById('reg-department');
    const courseEl = document.getElementById('reg-course');

    if (nameF && nameS)     nameS.value  = nameF.value;
    if (emailF && emailS)   emailS.value = emailF.value;
    if (empId && stuId)     stuId.value  = empId.value;
    if (deptEl && courseEl) courseEl.value = ''; // clear course when faculty
}

function syncStudentFields() {
    const nameS  = document.getElementById('reg-full-name-s');
    const nameF  = document.getElementById('reg-full-name-f');
    const emailS = document.getElementById('reg-email-s');
    const emailF = document.getElementById('reg-email-f');
    if (nameS && nameF)   nameF.value  = nameS.value;
    if (emailS && emailF) emailF.value = emailS.value;
}

/**
 * Live-sync faculty fields into named POST inputs on every keystroke
 * (so form submission always picks up the latest values).
 */
function bindFacultyLiveSync() {
    const fields = [
        ['reg-full-name-f',  'reg-full-name-s'],
        ['reg-email-f',      'reg-email-s'],
        ['reg-employee-id',  'reg-student-id'],
    ];
    fields.forEach(([srcId, destId]) => {
        const src  = document.getElementById(srcId);
        const dest = document.getElementById(destId);
        if (src && dest) {
            src.addEventListener('input', () => {
                const role = document.getElementById('reg-role');
                if (role && role.value === 'faculty_staff') {
                    dest.value = src.value;
                }
            });
        }
    });
    // Also clear course when dept changes
    const deptEl   = document.getElementById('reg-department');
    const courseEl = document.getElementById('reg-course');
    if (deptEl && courseEl) {
        deptEl.addEventListener('change', () => {
            const role = document.getElementById('reg-role');
            if (role && role.value === 'faculty_staff') courseEl.value = '';
        });
    }
}

/** Trigger campus detection on a specific email input + badge pair */
function triggerCampusDetection(emailId, badgeId) {
    const emailInput = document.getElementById(emailId);
    const campusBox  = document.getElementById(badgeId);
    if (!emailInput || !campusBox) return;
    const email = emailInput.value.trim().toLowerCase();
    if (email.endsWith('@carsu.edu.ph')) {
        campusBox.className = 'campus-detection detected-main';
        campusBox.innerHTML = '<i data-lucide="map-pin" width="14" height="14"></i> <strong>Detected campus:</strong> CSU Main Campus (Ampayon, Butuan)';
    } else if (email.endsWith('@csucc.edu.ph')) {
        campusBox.className = 'campus-detection detected-cabadbaran';
        campusBox.innerHTML = '<i data-lucide="map-pin" width="14" height="14"></i> <strong>Detected campus:</strong> CSU Cabadbaran Campus';
    } else if (email.length > 0) {
        campusBox.className = 'campus-detection detected-invalid';
        campusBox.innerHTML = '<i data-lucide="alert-triangle" width="14" height="14"></i> <strong>Note:</strong> Email must be @carsu.edu.ph or @csucc.edu.ph';
    } else {
        campusBox.className = 'campus-detection neutral';
        campusBox.innerHTML = '<i data-lucide="info" width="14" height="14"></i> Enter your CSU email to detect your campus';
    }
    if (window.lucide) lucide.createIcons();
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

    // 2. Live Campus Detection on Email Inputs (student + faculty panels)
    // Student panel
    const emailInputS = document.getElementById('reg-email-s');
    const campusBoxS  = document.getElementById('campus-detection-info');
    if (emailInputS && campusBoxS) {
        emailInputS.addEventListener('input', () => triggerCampusDetection('reg-email-s', 'campus-detection-info'));
        triggerCampusDetection('reg-email-s', 'campus-detection-info');
    }
    // Faculty panel
    const emailInputF = document.getElementById('reg-email-f');
    const campusBoxF  = document.getElementById('campus-detection-info-f');
    if (emailInputF && campusBoxF) {
        emailInputF.addEventListener('input', () => triggerCampusDetection('reg-email-f', 'campus-detection-info-f'));
    }
    // Admin registration email
    const admEmailInput = document.getElementById('adm-email');
    const admCampusBox  = document.getElementById('adm-campus-info');
    if (admEmailInput && admCampusBox) {
        const updateAdmCampusBadge = () => {
            const email = admEmailInput.value.trim().toLowerCase();
            if (email.endsWith('@carsu.edu.ph')) {
                admCampusBox.className = 'adm-campus-chip detected-main';
                admCampusBox.innerHTML = '<i data-lucide="map-pin" width="13" height="13"></i> <strong>Detected campus:</strong> CSU Main Campus (Ampayon, Butuan)';
            } else if (email.endsWith('@csucc.edu.ph')) {
                admCampusBox.className = 'adm-campus-chip detected-cabadbaran';
                admCampusBox.innerHTML = '<i data-lucide="map-pin" width="13" height="13"></i> <strong>Detected campus:</strong> CSU Cabadbaran Campus';
            } else if (email.length > 0) {
                admCampusBox.className = 'adm-campus-chip detected-invalid';
                admCampusBox.innerHTML = '<i data-lucide="alert-triangle" width="13" height="13"></i> <strong>Note:</strong> Email must be @carsu.edu.ph or @csucc.edu.ph';
            } else {
                admCampusBox.className = 'adm-campus-chip neutral';
                admCampusBox.innerHTML = '<i data-lucide="info" width="13" height="13"></i> Enter your CSU email to detect your campus';
            }
            if (window.lucide) lucide.createIcons();
        };
        admEmailInput.addEventListener('input', updateAdmCampusBadge);
        updateAdmCampusBadge();
    }
    // Legacy: login page (single email field)
    const emailInputLegacy = document.getElementById('reg-email');
    const campusBoxLegacy  = document.getElementById('campus-detection-info');
    if (emailInputLegacy && campusBoxLegacy && !emailInputS) {
        const updateCampusBadge = () => {
            const email = emailInputLegacy.value.trim().toLowerCase();
            if (email.endsWith('@carsu.edu.ph')) {
                campusBoxLegacy.className = 'campus-detection detected-main';
                campusBoxLegacy.innerHTML = '<i data-lucide="map-pin" width="14" height="14"></i> <strong>Detected campus:</strong> CSU Main Campus (Ampayon, Butuan)';
            } else if (email.endsWith('@csucc.edu.ph')) {
                campusBoxLegacy.className = 'campus-detection detected-cabadbaran';
                campusBoxLegacy.innerHTML = '<i data-lucide="map-pin" width="14" height="14"></i> <strong>Detected campus:</strong> CSU Cabadbaran Campus';
            } else if (email.length > 0) {
                campusBoxLegacy.className = 'campus-detection detected-invalid';
                campusBoxLegacy.innerHTML = '<i data-lucide="alert-triangle" width="14" height="14"></i> <strong>Note:</strong> Email must be @carsu.edu.ph or @csucc.edu.ph';
            } else {
                campusBoxLegacy.className = 'campus-detection neutral';
                campusBoxLegacy.innerHTML = '<i data-lucide="info" width="14" height="14"></i> Enter your CSU email to detect your campus';
            }
            if (window.lucide) lucide.createIcons();
        };
        emailInputLegacy.addEventListener('input', updateCampusBadge);
        updateCampusBadge();
    }

    // 3. Bind live-sync for faculty form fields -> named POST inputs
    bindFacultyLiveSync();

    // 4. On page load, restore role toggle state (e.g. after PHP validation fails)
    const storedRole = document.getElementById('reg-role');
    if (storedRole && storedRole.value === 'faculty_staff') {
        switchRole('faculty_staff');
    }

    // Helper function to show/hide field errors cleanly
    function showFieldError(input, errorElementId, message) {
        if (!input) return;
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        const errorEl = document.getElementById(errorElementId);
        if (errorEl) {
            if (message) {
                const textSpan = errorEl.querySelector('span');
                if (textSpan) textSpan.textContent = message;
            }
            errorEl.classList.add('is-visible');
        }
        input.focus();
    }

    function clearFieldError(input, errorElementId) {
        if (!input) return;
        input.classList.remove('is-invalid');
        input.removeAttribute('aria-invalid');
        const errorEl = document.getElementById(errorElementId);
        if (errorEl) {
            errorEl.classList.remove('is-visible');
        }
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
                    status.style.color = data.available ? '#166534' : '#DC2626';
                })
                .catch(() => { status.textContent = ''; });
        }, 400);
    }
    if (usernameInput) { usernameInput.addEventListener('blur', () => checkUsernameAvailability()); }

    // ── Lockout countdown (handbook §8.3): visible timer, disabled buttons ──
    let _lockoutLeft = 0;
    let _lockoutTimer = null;
    function initLockout() {
        const locked = (window.lockoutLocked === true);
        const retry  = (window.lockoutRetry || 0);
        const countdown = document.getElementById('lockout-countdown');
        const timerText = document.getElementById('lockout-timer-text');
        const submit    = document.getElementById('login-submit');
        const register  = document.getElementById('register-link');
        const upd = () => {
            if (_lockoutLeft <= 0) {
                if (countdown) countdown.style.display = 'none';
                if (submit) submit.disabled = false;
                if (register) register.classList.remove('disabled');
                return;
            }
            if (countdown) countdown.style.display = 'block';
            if (timerText) timerText.textContent = 'Try again in ' + Math.ceil(_lockoutLeft) + 's';
            if (submit) submit.disabled = true;
            if (register) register.classList.add('disabled');
            _lockoutTimer = setTimeout(() => { _lockoutLeft--; upd(); }, 1000);
        };
        _lockoutLeft = locked ? retry : 0;
        upd();
    }
    if (document.getElementById('login-form')) initLockout();

    // ── Three different security questions (handbook §5) ────────────────────
    function checkDistinctQuestions() {
        const picks = [];
        let ok = true;
        ['a','b','c'].forEach((slot, i) => {
            const sel = document.getElementById('reg-security-q-' + slot);
            const err = document.getElementById('reg-security-q-' + slot + '-error');
            const val = (sel && sel.value) ? sel.value : '0';
            const dup = picks.includes(val) && val !== '0';
            if (dup) { ok = false; if (err) err.textContent = 'Pick a different question.'; }
            else if (err) { err.textContent = ''; }
            picks.push(val);
        });
        const span = document.getElementById('reg-security-questions-error');
        if (span) span.style.display = ok ? 'none' : 'block';
    }
    // Inline onchange/onblur handlers need these on the global object.
    window.checkUsernameAvailability = checkUsernameAvailability;
    window.checkDistinctQuestions = checkDistinctQuestions;
    if (document.getElementById('reg-security-q-a')) checkDistinctQuestions();

    // ── Clear field errors on input for Login ──────────────────────────────
    const loginEmail = document.getElementById('login-email');
    const loginPassword = document.getElementById('login-password');

    if (loginEmail) {
        loginEmail.addEventListener('input', () => clearFieldError(loginEmail, 'login-email-error'));
    }
    if (loginPassword) {
        loginPassword.addEventListener('input', () => clearFieldError(loginPassword, 'login-password-error'));
    }

    // ── 5. Client-side Login Form Validation ───────────────────────────────
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
        loginForm.addEventListener('submit', (e) => {
            let isValid = true;
            const emailVal = loginEmail ? loginEmail.value.trim().toLowerCase() : '';
            const passVal = loginPassword ? loginPassword.value : '';

            // Identifier check (Email or Student/Employee ID)
            if (!emailVal) {
                showFieldError(loginEmail, 'login-email-error', 'Please enter your email or Student/Employee ID.');
                isValid = false;
            } else if (emailVal.includes('@')) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(emailVal) || (!emailVal.endsWith('@carsu.edu.ph') && !emailVal.endsWith('@csucc.edu.ph'))) {
                    showFieldError(loginEmail, 'login-email-error', 'Please enter a valid CSU school email (@carsu.edu.ph or @csucc.edu.ph).');
                    isValid = false;
                } else {
                    clearFieldError(loginEmail, 'login-email-error');
                }
            } else {
                clearFieldError(loginEmail, 'login-email-error');
            }

            // Password check
            if (!passVal) {
                showFieldError(loginPassword, 'login-password-error', 'Please enter your password.');
                isValid = false;
            } else {
                clearFieldError(loginPassword, 'login-password-error');
            }

            if (!isValid) {
                e.preventDefault();
                return false;
            }
        });
    }

    // ── Clear field errors on input for Registration ───────────────────────
    const regNameS = document.getElementById('reg-full-name-s');
    const regIdS   = document.getElementById('reg-student-id');
    const regEmailS= document.getElementById('reg-email-s');
    const regNameF = document.getElementById('reg-full-name-f');
    const regIdF   = document.getElementById('reg-employee-id');
    const regEmailF= document.getElementById('reg-email-f');
    const regPwd   = document.getElementById('reg-password');
    const regConfPwd = document.getElementById('reg-confirm-password');
    const regPrivacyCheck = document.getElementById('reg-privacy-consent');

    if (regNameS) regNameS.addEventListener('input', () => clearFieldError(regNameS, 'reg-full-name-s-error'));
    if (regIdS)   regIdS.addEventListener('input',   () => clearFieldError(regIdS,   'reg-student-id-error'));
    if (regEmailS)regEmailS.addEventListener('input', () => clearFieldError(regEmailS, 'reg-email-s-error'));
    if (regNameF) regNameF.addEventListener('input', () => clearFieldError(regNameF, 'reg-full-name-f-error'));
    if (regIdF)   regIdF.addEventListener('input',   () => clearFieldError(regIdF,   'reg-employee-id-error'));
    if (regEmailF)regEmailF.addEventListener('input', () => clearFieldError(regEmailF, 'reg-email-f-error'));
    if (regPwd)   regPwd.addEventListener('input',   () => clearFieldError(regPwd,   'reg-password-error'));
    if (regConfPwd) regConfPwd.addEventListener('input', () => clearFieldError(regConfPwd, 'reg-confirm-password-error'));
    if (regPrivacyCheck) regPrivacyCheck.addEventListener('change', () => {
        if (regPrivacyCheck.checked) clearFieldError(regPrivacyCheck, 'reg-privacy-consent-error');
    });

    // ── 6. Client-side Registration Form Validation ────────────────────────
    const registerForm = document.getElementById('register-form');
    if (registerForm) {
        registerForm.addEventListener('submit', (e) => {
            const roleInput = document.getElementById('reg-role');
            const role = roleInput ? roleInput.value : 'student';

            // Ensure synchronization right before submit
            if (role === 'faculty_staff') {
                syncFacultyFields();
            } else {
                syncStudentFields();
            }

            let isValid = true;

            if (role === 'student') {
                // Student: Full Name
                if (regNameS && !regNameS.value.trim()) {
                    showFieldError(regNameS, 'reg-full-name-s-error', 'Please enter your full name.');
                    isValid = false;
                }
                // Student: ID Format (4-4 or 3-5)
                const studentIdRegex = /^(\d{4}-\d{4}|\d{3}-\d{5})$/;
                if (regIdS && !studentIdRegex.test(regIdS.value.trim())) {
                    showFieldError(regIdS, 'reg-student-id-error', 'Invalid Student ID format. Use 0000-0000 (e.g. 2021-0281) or 000-00000.');
                    isValid = false;
                }
                // Student: Email
                const emailValS = regEmailS ? regEmailS.value.trim().toLowerCase() : '';
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailValS || !emailRegex.test(emailValS) || (!emailValS.endsWith('@carsu.edu.ph') && !emailValS.endsWith('@csucc.edu.ph'))) {
                    showFieldError(regEmailS, 'reg-email-s-error', 'Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).');
                    isValid = false;
                }
            } else {
                // Faculty: Full Name
                if (regNameF && !regNameF.value.trim()) {
                    showFieldError(regNameF, 'reg-full-name-f-error', 'Please enter your full name.');
                    isValid = false;
                }
                // Faculty: Employee ID (alphanumeric + hyphen, 3-20)
                const empIdRegex = /^[A-Za-z0-9\-]{3,20}$/;
                if (regIdF && !empIdRegex.test(regIdF.value.trim())) {
                    showFieldError(regIdF, 'reg-employee-id-error', 'Invalid Employee ID format. Use letters, numbers, or hyphens (3–20 characters).');
                    isValid = false;
                }
                // Faculty: Email
                const emailValF = regEmailF ? regEmailF.value.trim().toLowerCase() : '';
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailValF || !emailRegex.test(emailValF) || (!emailValF.endsWith('@carsu.edu.ph') && !emailValF.endsWith('@csucc.edu.ph'))) {
                    showFieldError(regEmailF, 'reg-email-f-error', 'Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).');
                    isValid = false;
                }
            }

            // Password length check
            if (regPwd && regPwd.value.length < 8) {
                showFieldError(regPwd, 'reg-password-error', 'Password must be at least 8 characters long.');
                isValid = false;
            }

            // Password match check
            if (regPwd && regConfPwd && regPwd.value !== regConfPwd.value) {
                showFieldError(regConfPwd, 'reg-confirm-password-error', 'Password and Confirm Password do not match.');
                isValid = false;
            }

            // Data Privacy Act Consent check
            const privacyCheck = document.getElementById('reg-privacy-consent');
            if (privacyCheck && !privacyCheck.checked) {
                showFieldError(privacyCheck, 'reg-privacy-consent-error', 'You must agree to the Data Privacy Notice to register.');
                isValid = false;
            } else if (privacyCheck) {
                clearFieldError(privacyCheck, 'reg-privacy-consent-error');
            }

            if (!isValid) {
                e.preventDefault();
                return false;
            }
        });
    }

    // ── 7. Admin Registration Validation ───────────────────────────────────
    const admForm = document.getElementById('admin-register-form');
    if (admForm) {
        const admFullName = document.getElementById('adm-full-name');
        const admId       = document.getElementById('adm-admin-id');
        const admUser     = document.getElementById('adm-username');
        const admEmail    = document.getElementById('adm-email');
        const admPwd      = document.getElementById('adm-password');
        const admConfPwd  = document.getElementById('adm-confirm-password');
        const admKey      = document.getElementById('adm-secret-key');

        if (admFullName) admFullName.addEventListener('input', () => clearFieldError(admFullName, 'adm-full-name-error'));
        if (admId)       admId.addEventListener('input',       () => clearFieldError(admId,       'adm-admin-id-error'));
        if (admUser)     admUser.addEventListener('input',     () => clearFieldError(admUser,     'adm-username-error'));
        if (admEmail)    admEmail.addEventListener('input',    () => clearFieldError(admEmail,    'adm-email-error'));
        if (admPwd)      admPwd.addEventListener('input',      () => {
            clearFieldError(admPwd, 'adm-password-error');
            checkAdminPasswordStrength();
        });
        if (admConfPwd)  admConfPwd.addEventListener('input',  () => clearFieldError(admConfPwd,  'adm-confirm-password-error'));
        if (admKey)      admKey.addEventListener('input',      () => clearFieldError(admKey,      'adm-secret-key-error'));

        admForm.addEventListener('submit', (e) => {
            let isValid = true;

            if (admFullName && !admFullName.value.trim()) {
                showFieldError(admFullName, 'adm-full-name-error', 'Please enter your full name.');
                isValid = false;
            }

            const adminIdRegex = /^(\d{4}-\d{4}|\d{3}-\d{5})$/;
            if (admId && !adminIdRegex.test(admId.value.trim())) {
                showFieldError(admId, 'adm-admin-id-error', 'Invalid Admin ID format. Allowed: 0000-0000 or 000-00000.');
                isValid = false;
            }

            const usernameRegex = /^[a-zA-Z0-9_]{4,20}$/;
            if (admUser && !usernameRegex.test(admUser.value.trim())) {
                showFieldError(admUser, 'adm-username-error', 'Username must be 4–20 characters (letters, numbers, underscores).');
                isValid = false;
            }

            const emailVal = admEmail ? admEmail.value.trim().toLowerCase() : '';
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailVal || !emailRegex.test(emailVal) || (!emailVal.endsWith('@carsu.edu.ph') && !emailVal.endsWith('@csucc.edu.ph'))) {
                showFieldError(admEmail, 'adm-email-error', 'Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).');
                isValid = false;
            }

            if (admPwd && admPwd.value.length < 8) {
                showFieldError(admPwd, 'adm-password-error', 'Password must be at least 8 characters long.');
                isValid = false;
            }

            if (admPwd && admConfPwd && admPwd.value !== admConfPwd.value) {
                showFieldError(admConfPwd, 'adm-confirm-password-error', 'Passwords do not match.');
                isValid = false;
            }

            if (admKey && !admKey.value.trim()) {
                showFieldError(admKey, 'adm-secret-key-error', 'Please enter the admin registration key.');
                isValid = false;
            }

            if (!isValid) {
                e.preventDefault();
                return false;
            }
        });
    }

    // ── 8. Admin Login Validation ──────────────────────────────────────────
    const admLoginForm = document.getElementById('admin-login-form');
    if (admLoginForm) {
        const admLogUser = document.getElementById('admin-username');
        const admLogPass = document.getElementById('admin-password');

        if (admLogUser) admLogUser.addEventListener('input', () => clearFieldError(admLogUser, 'admin-username-error'));
        if (admLogPass) admLogPass.addEventListener('input', () => clearFieldError(admLogPass, 'admin-password-error'));

        admLoginForm.addEventListener('submit', (e) => {
            let isValid = true;
            if (admLogUser && !admLogUser.value.trim()) {
                showFieldError(admLogUser, 'admin-username-error', 'Please enter your admin username or email.');
                isValid = false;
            }
            if (admLogPass && !admLogPass.value) {
                showFieldError(admLogPass, 'admin-password-error', 'Please enter your password.');
                isValid = false;
            }
            if (!isValid) {
                e.preventDefault();
                return false;
            }
        });
    }

    // ── 9. Server-rendered errors: mark the field and jump to the first one ──
    const serverErrors = document.querySelectorAll('.field-error-msg.is-visible');
    if (serverErrors.length) {
        serverErrors.forEach(err => {
            const group = err.closest('.form-group');
            const control = group ? group.querySelector('input, select, textarea') : null;
            if (control) {
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
            }
        });
        const first = serverErrors[0];
        const firstControl = first.closest('.form-group')?.querySelector('input, select, textarea');
        window.requestAnimationFrame(() => {
            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (firstControl) firstControl.focus({ preventScroll: true });
        });
    }
});

// ── Password Strength Checkers ─────────────────────────────────────────────
function checkPasswordStrength() {
    const pwdInput = document.getElementById('reg-password');
    if (!pwdInput) return;

    const pwd = pwdInput.value;
    const container = document.getElementById('pwd-strength-container');
    const text = document.getElementById('pwd-strength-text');

    const reqLength = document.getElementById('req-length');
    const reqUpper = document.getElementById('req-upper');
    const reqNum = document.getElementById('req-num');
    const reqSpec = document.getElementById('req-spec');

    let strength = 0;

    if (pwd.length >= 8) {
        strength += 1;
        if (reqLength) reqLength.classList.add('met');
    } else {
        if (reqLength) reqLength.classList.remove('met');
    }

    if (/[A-Z]/.test(pwd)) {
        strength += 1;
        if (reqUpper) reqUpper.classList.add('met');
    } else {
        if (reqUpper) reqUpper.classList.remove('met');
    }

    if (/\d/.test(pwd)) {
        strength += 1;
        if (reqNum) reqNum.classList.add('met');
    } else {
        if (reqNum) reqNum.classList.remove('met');
    }

    if (/[^A-Za-z0-9]/.test(pwd)) {
        strength += 1;
        if (reqSpec) reqSpec.classList.add('met');
    } else {
        if (reqSpec) reqSpec.classList.remove('met');
    }

    if (container && text) {
        container.className = 'password-strength';

        if (pwd.length === 0) {
            text.textContent = 'Password strength';
        } else if (strength <= 2) {
            container.classList.add('strength-weak');
            text.textContent = 'Weak';
        } else if (strength === 3) {
            container.classList.add('strength-medium');
            text.textContent = 'Medium';
        } else if (strength >= 4) {
            container.classList.add('strength-strong');
            text.textContent = 'Strong';
        }
    }
}

function checkAdminPasswordStrength() {
    const pwdInput = document.getElementById('adm-password');
    if (!pwdInput) return;

    const pwd = pwdInput.value;
    const container = document.getElementById('adm-pwd-strength-container');
    const text = document.getElementById('adm-pwd-strength-text');

    const reqLength = document.getElementById('adm-req-length');
    const reqUpper = document.getElementById('adm-req-upper');
    const reqNum = document.getElementById('adm-req-num');
    const reqSpec = document.getElementById('adm-req-spec');

    let strength = 0;

    if (pwd.length >= 8) {
        strength += 1;
        if (reqLength) reqLength.classList.add('met');
    } else {
        if (reqLength) reqLength.classList.remove('met');
    }

    if (/[A-Z]/.test(pwd)) {
        strength += 1;
        if (reqUpper) reqUpper.classList.add('met');
    } else {
        if (reqUpper) reqUpper.classList.remove('met');
    }

    if (/\d/.test(pwd)) {
        strength += 1;
        if (reqNum) reqNum.classList.add('met');
    } else {
        if (reqNum) reqNum.classList.remove('met');
    }

    if (/[^A-Za-z0-9]/.test(pwd)) {
        strength += 1;
        if (reqSpec) reqSpec.classList.add('met');
    } else {
        if (reqSpec) reqSpec.classList.remove('met');
    }

    if (container && text) {
        container.className = 'password-strength';

        if (pwd.length === 0) {
            text.textContent = 'Password strength';
        } else if (strength <= 2) {
            container.classList.add('strength-weak');
            text.textContent = 'Weak';
        } else if (strength === 3) {
            container.classList.add('strength-medium');
            text.textContent = 'Medium';
        } else if (strength >= 4) {
            container.classList.add('strength-strong');
            text.textContent = 'Strong';
        }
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
                    <div style="text-align:center;padding:2.5rem 1rem;color:var(--text-secondary);">
                        <i data-lucide="shopping-bag" width="40" height="40" style="margin-bottom:0.5rem;opacity:0.5;"></i>
                        <p style="font-weight:600;margin-bottom:0.25rem;">Your cart is empty</p>
                        <p style="font-size:0.8rem;">Explore products and add campus essentials!</p>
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
                                <span style="font-size:0.85rem;font-weight:700;">${item.qty}</span>
                                <button class="qty-btn" onclick="updateCartItemQty(${index}, 1)">+</button>
                                <button onclick="removeCartItem(${index})" style="background:none;border:none;color:var(--error);font-size:0.75rem;cursor:pointer;margin-left:0.5rem;">Remove</button>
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
        showToast(`Added "${name}" to cart!`);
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
            showToast('Item removed from cart');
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

    window.showToast = function(msg) {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = `<i data-lucide="check-circle" width="16" height="16"></i> <span>${escapeHTML(msg)}</span>`;
        container.appendChild(toast);
        if (window.lucide) lucide.createIcons();

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 2800);
    };

    window.filterCategory = function(catName, btn) {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        if (btn) btn.classList.add('active');

        document.querySelectorAll('.product-card').forEach(card => {
            const cardCat = card.getAttribute('data-category');
            if (catName === 'all' || cardCat === catName) {
                card.style.display = 'flex';
            } else {
                card.style.display = 'none';
            }
        });
    };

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
            resultsEl.innerHTML = '<p style="color:var(--text-secondary);font-size:0.85rem;">Start typing to search campus products...</p>';
            return;
        }

        const cards = Array.from(document.querySelectorAll('.product-card'));
        const matches = cards.filter(card => {
            const title = card.querySelector('.product-title')?.textContent.toLowerCase() || '';
            const cat = card.getAttribute('data-category') || '';
            return title.includes(query) || cat.includes(query);
        });

        if (matches.length === 0) {
            resultsEl.innerHTML = `<p style="color:var(--text-secondary);font-size:0.85rem;">No merchandise found matching "${escapeHTML(query)}".</p>`;
        } else {
            resultsEl.innerHTML = matches.map(card => {
                const title = card.querySelector('.product-title')?.textContent || '';
                const price = card.querySelector('.product-price')?.textContent || '';
                return `
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:0.75rem;border-bottom:1px solid var(--bg-subtle);">
                        <div>
                            <div style="font-weight:700;font-size:0.9rem;">${escapeHTML(title)}</div>
                            <div style="font-size:0.8rem;color:var(--green-dark);font-weight:700;">${escapeHTML(price)}</div>
                        </div>
                        <button class="btn-add-cart" onclick="closeSearchModal(); openQuickView('${escapeHTML(title)}', '${price.replace('₱','')}', 'merch')">View</button>
                    </div>
                `;
            }).join('');
        }
    };

    // Initialize cart state on load
    document.addEventListener('DOMContentLoaded', () => {
        updateCartUI();
    });
})();

/* ==========================================================================
   Global Icon Initialization & Admin Portal Scripts
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Initialize Lucide Icons globally
    if (window.lucide) {
        lucide.createIcons();
    }

    // 2. Admin Registration Campus Detection
    const admEmail = document.getElementById('adm-email');
    const admChip  = document.getElementById('adm-campus-info');
    if (admEmail && admChip) {
        const updateAdmCampusBadge = () => {
            const v = admEmail.value.trim().toLowerCase();
            if (v.endsWith('@carsu.edu.ph')) {
                admChip.className = 'adm-campus-chip main';
                admChip.innerHTML = '<i data-lucide="map-pin" width="13" height="13"></i> Campus detected: <strong>CSU Main Campus</strong>';
            } else if (v.endsWith('@csucc.edu.ph')) {
                admChip.className = 'adm-campus-chip cab';
                admChip.innerHTML = '<i data-lucide="map-pin" width="13" height="13"></i> Campus detected: <strong>CSU Cabadbaran Campus</strong>';
            } else {
                admChip.className = 'adm-campus-chip neutral';
                admChip.innerHTML = '<i data-lucide="info" width="13" height="13"></i> Enter your CSU email to detect your campus';
            }
            if (window.lucide) lucide.createIcons();
        };

        admEmail.addEventListener('input', updateAdmCampusBadge);
        updateAdmCampusBadge();
    }

    // 3. Admin Password Listener
    const admPwd = document.getElementById('adm-password');
    if (admPwd) {
        admPwd.addEventListener('input', window.admCheckPwdStrength);
    }

    // 4. Admin Search Listener
    const admSearch = document.getElementById('adm-search');
    if (admSearch) {
        admSearch.addEventListener('input', window.admFilter);
    }
});

// Admin Password Strength Checker (Global)
window.admCheckPwdStrength = function() {
    const pwdInput = document.getElementById('adm-password');
    if (!pwdInput) return;

    const pwd = pwdInput.value;
    const bars = document.querySelectorAll('#adm-pwd-strength-container .strength-bar');
    const txt = document.getElementById('adm-pwd-strength-text');

    const reqLength = document.getElementById('adm-req-length');
    const reqUpper = document.getElementById('adm-req-upper');
    const reqNum = document.getElementById('adm-req-num');
    const reqSpec = document.getElementById('adm-req-spec');

    const checks = {
        length: pwd.length >= 8,
        upper: /[A-Z]/.test(pwd),
        num: /[0-9]/.test(pwd),
        spec: /[^A-Za-z0-9]/.test(pwd),
    };

    if (reqLength) reqLength.classList.toggle('met', checks.length);
    if (reqUpper) reqUpper.classList.toggle('met', checks.upper);
    if (reqNum) reqNum.classList.toggle('met', checks.num);
    if (reqSpec) reqSpec.classList.toggle('met', checks.spec);

    const score = Object.values(checks).filter(Boolean).length;
    bars.forEach((b, i) => {
        b.className = 'strength-bar bar-' + (i + 1);
        if (i < score) {
            b.classList.add(score === 1 ? 'weak' : score <= 3 ? 'medium' : 'strong');
        }
    });

    const labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    if (txt) txt.textContent = pwd.length ? (labels[score] || 'Very weak') : 'Password strength';
};

// Admin Panel Switcher (Global)
window.admSwitch = function(panelId) {
    document.querySelectorAll('.adm-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.adm-nav-btn').forEach(b => b.classList.remove('active'));
    const panel = document.getElementById('panel-' + panelId);
    if (panel) panel.classList.add('active');
    document.querySelectorAll('[data-panel="' + panelId + '"]').forEach(b => b.classList.add('active'));
    window.scrollTo({ top: 0, behavior: 'smooth' });
    if (window.lucide) lucide.createIcons();
};

// Admin Live Table Search (Global)
window.admFilter = function() {
    const input = document.getElementById('adm-search');
    if (!input) return;
    const q = input.value.toLowerCase().trim();
    const rows = document.querySelectorAll('#adm-products-table tbody tr');
    let shown = 0;
    rows.forEach(r => {
        const name = r.getAttribute('data-name') || '';
        const show = name.includes(q);
        r.style.display = show ? '' : 'none';
        if (show) shown++;
    });
    const noMsg = document.getElementById('adm-no-results');
    if (noMsg) noMsg.style.display = shown === 0 ? '' : 'none';
};

