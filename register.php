<?php require_once __DIR__ . '/includes/handlers/register.inc.php'; ?>


<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Create Account — GP Collective';
$page_fonts      = ['Plus+Jakarta+Sans:wght@500;600;700;800', 'Inter:wght@400;500;600;700'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
<body>
<div class="auth-layout">

    <!-- ── Brand panel ── -->
    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">Register with your email. A CSU email detects your campus automatically. Available for <strong>both Campuses of Caraga State University</strong>.</p>
    </aside>

    <!-- ── Form panel ── -->
    <main class="auth-main">
        <div class="auth-wrapper register-auth-wrapper-max-width">

            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>Create Your Account</h2>
                <p class="subtitle">Register to access campus merch &amp; essentials.</p>

                <!-- ── Role Toggle removed: student registration only (faculty flow pending) ── -->

                <?php render_alert('danger', $error_message ?? ''); ?>


                <form action="register.php" method="POST" id="register-form" novalidate data-validate-form>
                    <?= csrf_field() ?>
                    <!-- Honeypot for spam bots -->
                    <div class="u-hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <!-- Role is fixed to student in this build -->
                    <input type="hidden" name="role" id="reg-role" value="student">

                    <div id="fields-student">
                                <div class="form-section-label">Personal Information</div>

                                <!-- First Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-first-name"><i data-lucide="user"></i> First Name <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="first_name" id="reg-first-name" data-validate="name" data-label="First Name" class="form-control"
                                            placeholder="Juan" maxlength="50" required
                                            value="<?php echo htmlspecialchars($first_name); ?>">
                                    </div>
                                    <?php field_error('reg-first-name', $field_errors['first_name'] ?? []); ?>
                                    <small class="u-field-hint">Letters only, 2–50 chars, Title Case</small>
                                </div>

                                <!-- Middle Name (optional) -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-middle-name"><i data-lucide="user-2"></i> Middle Name <span class="register-span-color">optional</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="middle_name" id="reg-middle-name" data-validate="name" data-label="Middle Name" class="form-control"
                                            placeholder="Del" maxlength="50"
                                            value="<?php echo htmlspecialchars($middle_name); ?>">
                                    </div>
                                    <?php field_error('reg-middle-name', $field_errors['middle_name'] ?? []); ?>
                                </div>

                                <!-- Family Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-family-name"><i data-lucide="user-round"></i> Family Name <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="family_name" id="reg-family-name" data-validate="name" data-label="Family Name" class="form-control"
                                            placeholder="Dela Cruz" maxlength="50" required
                                            value="<?php echo htmlspecialchars($family_name); ?>">
                                    </div>
                                    <?php field_error('reg-family-name', $field_errors['family_name'] ?? []); ?>
                                </div>

                                <!-- Name Extension -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-name-ext"><i data-lucide="pencil-line"></i> Name Extension <span class="register-span-color">optional</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="name_ext" id="reg-name-ext" data-validate="name-ext" data-label="Name Extension" class="form-control"
                                            placeholder="Jr., Sr., I, II, III, IX, X" maxlength="10"
                                            value="<?php echo htmlspecialchars($name_ext); ?>">
                                    </div>
                                    <?php field_error('reg-name-ext', $field_errors['name_ext'] ?? []); ?>
                                </div>

                                <!-- Birthdate -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-birthdate"><i data-lucide="calendar"></i> Birthdate <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="date" name="birthdate" id="reg-birthdate" data-validate="birthdate" data-label="Birthdate" class="form-control"
                                            required value="<?php echo htmlspecialchars($birthdate); ?>">
                                    </div>
                                    <?php field_error('reg-birthdate', $field_errors['birthdate'] ?? []); ?>
                                </div>

                                <!-- Student ID -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-student-id"><i data-lucide="credit-card"></i> Student ID <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="id_number" id="reg-student-id" required data-validate="student-id" data-label="Student ID" class="form-control"
                                            placeholder="e.g. 1234-1234 or 123-12345"
                                            value="<?php echo htmlspecialchars($id_number); ?>">
                                    </div>
                                    <small class="u-field-hint">Format: 4-4 digits (e.g. 2020-0001) or 3-5 digits (e.g. 020-00001)</small>
                                    <?php field_error('reg-student-id', $field_errors['id_number'] ?? []); ?>
                                </div>

                                <!-- Official School Email -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-email-s"><i data-lucide="mail"></i> Email <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="email" name="email" id="reg-email-s" required data-validate="email" data-label="Email" class="form-control"
                                            placeholder="you@example.com"
                                            value="<?php echo htmlspecialchars($email); ?>">
                                    </div>
                                    <?php field_error('reg-email-s', $field_errors['email'] ?? []); ?>
                                </div>

                                <!-- Campus (set automatically for a CSU email) -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-campus"><i data-lucide="map-pin"></i> Campus <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <select name="campus" id="reg-campus" class="form-control registration-select" data-validate="campus" data-label="Campus" data-msg-required="Please select your campus." required>
                                            <option value="">Select your campus</option>
                                            <option value="Main" <?= $campus_choice === 'Main' ? 'selected' : '' ?>>Main Campus (Ampayon, Butuan City)</option>
                                            <option value="Cabadbaran" <?= $campus_choice === 'Cabadbaran' ? 'selected' : '' ?>>Cabadbaran Campus</option>
                                        </select>
                                    </div>
                                    <small class="u-field-hint" id="campus-hint">A CSU email (@carsu.edu.ph or @csucc.edu.ph) fills this in automatically.</small>
                                    <?php field_error('reg-campus', $field_errors['campus'] ?? []); ?>
                                </div>

                                <!-- Department -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-department"><i data-lucide="book-open"></i> Department <span class="register-span-color">optional</span></label>
                                    <div class="input-wrapper">
                                        <?php
                                        $departments = get_campus_departments();
                                        $departmentCampus = csu_campus_from_email($email) ?? $campus_choice;
                                        $campusDepartments = $departments[$departmentCampus] ?? [];
                                        ?>
                                        <select name="department" id="reg-department" class="form-control registration-select" data-validate="department" data-label="Department"
                                                data-departments="<?= e(json_encode($departments)) ?>">
                                            <option value=""><?= $campusDepartments ? 'Select your department' : 'Select your campus first' ?></option>
                                            <?php foreach ($campusDepartments as $name): ?>
                                                <option value="<?= e($name) ?>" <?= $department === $name ? 'selected' : '' ?>><?= e($name) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php field_error('reg-department', $field_errors['department'] ?? []); ?>
                                </div>

                                <!-- Username -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-username"><i data-lucide="user-check"></i> Username <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="username" id="reg-username" data-validate="username" data-label="Username" class="form-control"
                                            placeholder="6–20 characters, starts with a letter" maxlength="20" required
                                            value="<?php echo htmlspecialchars($username); ?>">
                                    </div>
                                    <small class="u-field-hint">Letters and digits only; check availability while you type</small>
                                    <span id="username-status" class="username-status"></span>
                                    <?php field_error('reg-username', $field_errors['username'] ?? []); ?>
                                </div>

                                <!-- Year Level -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-year-level"><i data-lucide="milestone"></i> Year Level <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <select name="year_level" id="reg-year-level" data-validate="required" data-msg-required="Please select your year level." class="form-control registration-select" required>
                                            <option value="">Select your year level</option>
                                            <option value="1" <?php echo ($role==='student' && $year_level==='1') ? 'selected':''; ?>>1st Year</option>
                                            <option value="2" <?php echo ($role==='student' && $year_level==='2') ? 'selected':''; ?>>2nd Year</option>
                                            <option value="3" <?php echo ($role==='student' && $year_level==='3') ? 'selected':''; ?>>3rd Year</option>
                                            <option value="4" <?php echo ($role==='student' && $year_level==='4') ? 'selected':''; ?>>4th Year</option>
                                        </select>
                                    </div>
                                    <?php field_error('reg-year-level', $field_errors['year_level'] ?? []); ?>
                                </div>

                                <!-- Contact Number -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-contact-number"><i data-lucide="phone"></i> Contact Number <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="contact_number" id="reg-contact-number" data-validate="contact" data-label="Contact number" class="form-control"
                                            placeholder="0912-345-6789" maxlength="15" required
                                            value="<?php echo htmlspecialchars($contact_number); ?>">
                                    </div>
                                    <small class="u-field-hint">Stored encrypted at rest (protection 13) and shown only to you.</small>
                                    <?php field_error('reg-contact-number', $field_errors['contact_number'] ?? []); ?>
                                </div>

                                <!-- ── Address (handbook §4.7) ── -->
                                <div class="form-section-label">Address</div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-country"><i data-lucide="globe"></i> Country <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="country" id="reg-country" list="dl-country" autocomplete="off" data-validate="address" data-label="Country" class="form-control" placeholder="Philippines" required
                                            value="<?php echo htmlspecialchars($country); ?>">
                                    </div>
                                    <?php field_error('reg-country', $field_errors['country'] ?? []); ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-province"><i data-lucide="map-pin"></i> Province <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="province" id="reg-province" list="dl-province" autocomplete="off" data-validate="address" data-label="Province" class="form-control" placeholder="Agusan Del Norte" required
                                            value="<?php echo htmlspecialchars($province); ?>">
                                    </div>
                                    <?php field_error('reg-province', $field_errors['province'] ?? []); ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-municipality"><i data-lucide="building-2"></i> Municipality / City <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="municipality" id="reg-municipality" list="dl-city" autocomplete="off" data-validate="address" data-label="Municipality / City" class="form-control" placeholder="Butuan City" required
                                            value="<?php echo htmlspecialchars($municipality); ?>">
                                    </div>
                                    <?php field_error('reg-municipality', $field_errors['municipality'] ?? []); ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-barangay"><i data-lucide="map"></i> Barangay <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="barangay" id="reg-barangay" list="dl-barangay" autocomplete="off" data-validate="address" data-allow-digits data-label="Barangay" class="form-control" placeholder="Ampayon" required
                                            value="<?php echo htmlspecialchars($barangay); ?>">
                                    </div>
                                    <?php field_error('reg-barangay', $field_errors['barangay'] ?? []); ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-purok"><i data-lucide="home"></i> Purok / Street <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="purok" id="reg-purok" data-validate="address" data-allow-digits data-label="Purok / Street" class="form-control" placeholder="Purok 1" required
                                            value="<?php echo htmlspecialchars($purok); ?>">
                                    </div>
                                    <?php field_error('reg-purok', $field_errors['purok'] ?? []); ?>
                                </div>
                                <datalist id="dl-province"></datalist>
                                <datalist id="dl-city"></datalist>
                                <datalist id="dl-barangay"></datalist>
                                <datalist id="dl-country"><option value="Philippines"></option></datalist>
                                <div class="form-group">
                                    <label class="form-label" for="reg-zip"><i data-lucide="hash"></i> ZIP Code <span class="u-text-required">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="zip_code" id="reg-zip" data-validate="zip" data-label="ZIP code" class="form-control" placeholder="8600" maxlength="4" required
                                            value="<?php echo htmlspecialchars($zip_code); ?>">
                                    </div>
                                    <?php field_error('reg-zip', $field_errors['zip_code'] ?? []); ?>
                                </div>

                                <!-- Handwritten Review: Three security questions (§5) -->
                                <div class="form-section-label">Security Questions</div>
                                <?php $bank = get_question_bank(); $sq = is_array($security_questions ?? null) ? $security_questions : ['a'=>0,'b'=>0,'c'=>0]; ?>
                                <div class="form-group register-form-group-margin-top">
                                    <label class="form-label" for="reg-security-questions"><i data-lucide="lock"></i> Choose three different questions from the bank <span class="u-text-required">*</span></label>
                                    <small class="register-small-font-size-color">Answers are stored encrypted and shown only to you.</small>
                                    <div class="register-div-display-gap">
                                        <?php foreach (['a','b','c'] as $slot): ?>
                                        <div class="form-group register-form-group-margin-top-2">
                                            <label class="form-label" for="reg-security-q-<?= $slot ?>"><i data-lucide="help-circle"></i> Question <?= strtoupper($slot) ?> <span class="u-text-required">*</span></label>
                                            <select name="security_question_<?= $slot ?>" id="reg-security-q-<?= $slot ?>" class="form-control registration-select" required data-validate="question" data-label="Question" data-msg-required="Please choose a question.">
                                                <option value="0">Select a security question</option>
                                                <?php foreach ($bank as $idx => $q): ?>
                                                <option value="<?= (int)$idx ?>" <?= ($sq[$slot] ?? 0) === (int)$idx ? 'selected' : '' ?>><?= htmlspecialchars($q) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php field_error("reg-security-q-{$slot}", $slot === 'a' ? ($field_errors['security_questions'] ?? []) : []); ?>
                                        </div>
                                        <div class="form-group register-form-group-margin-top-2">
                                            <label class="form-label" for="reg-security-answer-<?= $slot ?>"><i data-lucide="message-square-lock"></i> Your Answer <span class="u-text-required">*</span></label>
                                            <input type="text" name="security_answer_<?= $slot ?>" id="reg-security-answer-<?= $slot ?>" class="form-control" placeholder="Answer" maxlength="50" required data-validate="answer" data-label="Answer"
                                                   value="<?= htmlspecialchars((string)($security_answers[$slot] ?? '')) ?>">
                                            <?php field_error("reg-security-answer-{$slot}", $field_errors["security_answer_{$slot}"] ?? []); ?>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                    </div><!-- /fields-student -->

                    <!-- ── Security ── -->
                    <div class="form-section-label">Security</div>

                    <!-- ── SHARED: Password ── -->
                    <div class="form-group">
                        <label class="form-label" for="reg-password"><i data-lucide="lock"></i> Password <span class="u-text-required">*</span></label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="reg-password" data-validate="new-password" data-label="Password"
                                placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters" required minlength="<?= PASSWORD_MIN_LENGTH ?>" maxlength="<?= PASSWORD_MAX_LENGTH ?>">
                            <button type="button" class="password-toggle" data-target="reg-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('reg-password', $field_errors['password'] ?? []); ?>
                        <div class="password-strength" id="pwd-strength-container">
                            <div class="strength-bar-container">
                                <div class="strength-bar bar-1"></div>
                                <div class="strength-bar bar-2"></div>
                                <div class="strength-bar bar-3"></div>
                            </div>
                            <span class="strength-text" id="pwd-strength-text">Password strength</span>
                            <div class="password-requirements">
                                <div class="requirement-item" id="req-length"><i data-lucide="check" width="12" height="12"></i> At least <?= PASSWORD_MIN_LENGTH ?> characters</div>
                                <div class="requirement-item" id="req-upper"><i data-lucide="check" width="12" height="12"></i> One uppercase letter</div>
                                <div class="requirement-item" id="req-lower"><i data-lucide="check" width="12" height="12"></i> One lowercase letter</div>
                                <div class="requirement-item" id="req-num"><i data-lucide="check" width="12" height="12"></i> One number</div>
                                <div class="requirement-item" id="req-spec"><i data-lucide="check" width="12" height="12"></i> One special character</div>
                            </div>
                        </div>
                    </div>

                    <!-- ── SHARED: Confirm Password ── -->
                    <div class="form-group">
                        <label class="form-label" for="reg-confirm-password"><i data-lucide="check-circle"></i> Confirm Password <span class="u-text-required">*</span></label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="confirm_password" class="form-control" id="reg-confirm-password" data-validate="match" data-match="reg-password" data-msg-required="Please re-enter your password."
                                placeholder="Re-enter your password" required>
                            <button type="button" class="password-toggle" data-target="reg-confirm-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('reg-confirm-password', $field_errors['confirm_password'] ?? []); ?>
                    </div>

                    <!-- ── CAPTCHA Security Verification ── -->
                    <div class="form-group u-mt-125">
                        <label class="form-label" for="reg-captcha"><i data-lucide="shield-alert"></i> Security Verification <span class="u-text-required">*</span></label>
                        <div class="u-row-center">
                            <img class="captcha-img" src="captcha.php" id="captcha-img" alt="Security CAPTCHA">
                            <button type="button" class="btn btn-secondary u-btn-compact" data-captcha-reload="captcha-img" title="Get a new challenge">
                                <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                            </button>
                        </div>
                        <div class="input-wrapper">
                            <input type="text" name="captcha" id="reg-captcha" data-validate="required" data-msg-required="Please enter the characters shown." class="form-control captcha-input" placeholder="Enter characters above" maxlength="6" autocomplete="off" required>
                        </div>
                        <?php field_error('reg-captcha', $field_errors['captcha'] ?? []); ?>
                    </div>

                    <!-- ── DPA 2012 Privacy Notice Consent ── -->
                    <div class="form-group u-mt-125">
                        <label class="checkbox-label register-checkbox-label-display-align-items" for="reg-privacy-consent">
                            <input class="register-reg-privacy-consent-margin-top-cursor" type="checkbox" name="privacy_consent" id="reg-privacy-consent" data-validate="required" data-msg-required="You must agree to the Privacy Notice to register." value="1" <?php echo !empty($_POST['privacy_consent']) ? 'checked' : ''; ?> required>
                            <span>
                                I have read, understood, and agree to the <a class="register-a-color-font-weight" href="privacy.php" target="_blank">Caraga State University Data Privacy Notice</a>.
                            </span>
                        </label>
                        <?php field_error('reg-privacy-consent', $field_errors['privacy_consent'] ?? []); ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" id="reg-submit-btn">
                        Create Account
                    </button>
                </form>

                <div class="auth-footer">
                    Already have an account? <a href="login.php">Sign in</a>
                </div>
            </div>
        </div>
    </main>

</div>
<template id="registration-picker-template">
    <div class="registration-picker">
        <button type="button" class="form-control registration-picker__trigger" aria-expanded="false" aria-haspopup="listbox">
            <span class="registration-picker__value"></span>
        </button>
        <div class="registration-picker__panel" hidden>
            <input type="search" class="form-control registration-picker__search" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off">
            <div class="registration-picker__options" role="listbox"></div>
            <p class="registration-picker__empty" role="status" hidden>No matching options.</p>
        </div>
    </div>
</template>
<script src="assets/js/forms.js"></script>
<script src="assets/js/script.js"></script>
<script src="assets/js/registration-picker.js"></script>
<script src="assets/js/address-suggest.js"></script>
</body>
</html>
