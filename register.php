<?php require_once __DIR__ . '/includes/handlers/register.inc.php'; ?>

<?php
// Handrail helper: renders the handbook §4.10 per-field error under each field.
function regFieldError(string $field): string
{
    global $field_errors;
    if (empty($field_errors[$field])) { return ''; }
    $ids = ['first_name','middle_name','family_name','name_ext','username','birthdate','purok','barangay','municipality','province','country','zip_code','contact_number'];
    $html = '';
    foreach ($field_errors[$field] as $msg) {
        $html .= '<div class="field-error-msg"><i data-lucide="alert-circle" style="color:var(--danger-color,#DC2626)"></i><span>' . htmlspecialchars($msg) . '</span></div>';
    }
    return $html;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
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
        <p class="auth-brand-subtitle">Register with your official CSU email. Your campus is automatically detected. Available for <strong>both Campuses of Caraga State University</strong>.</p>
    </aside>

    <!-- ── Form panel ── -->
    <main class="auth-main">
        <div class="auth-wrapper" style="max-width:520px;">

            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>Create Your Account</h2>
                <p class="subtitle">Register to access campus merch &amp; essentials.</p>

                <!-- ── Role Toggle ── -->
                <div class="role-toggle-wrap">
                    <button type="button" class="role-toggle-btn <?php echo ($role === 'student') ? 'active' : ''; ?>" id="toggle-student" onclick="switchRole('student')">
                        <i data-lucide="graduation-cap" width="15" height="15"></i>
                        Student
                    </button>
                    <button type="button" class="role-toggle-btn <?php echo ($role === 'faculty_staff') ? 'active' : ''; ?>" id="toggle-faculty" onclick="switchRole('faculty_staff')">
                        <i data-lucide="briefcase" width="15" height="15"></i>
                        Faculty / Staff
                    </button>
                    <div class="role-toggle-slider <?php echo ($role === 'faculty_staff') ? 'faculty' : ''; ?>" id="role-slider"></div>
                </div>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?php echo htmlspecialchars($error_message); ?></span>
                    </div>
                <?php endif; ?>

                <form action="register.php" method="POST" id="register-form" novalidate>
                    <?= csrf_field() ?>
                    <!-- Honeypot for spam bots -->
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <!-- Hidden role field — updated by JS -->
                    <input type="hidden" name="role" id="reg-role" value="<?php echo htmlspecialchars($role); ?>">

                    <!-- ── ROLE FIELDS SLIDER TRACK ── -->
                    <div class="role-fields-viewport">
                        <div class="role-fields-track <?php echo ($role === 'faculty_staff') ? 'faculty-active' : ''; ?>" id="role-fields-track">

                            <!-- ── STUDENT FIELDS ── -->
                            <div class="role-fields-pane" id="fields-student">
                                <div class="form-section-label">Personal Information</div>

                                <!-- First Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-first-name"><i data-lucide="user"></i> First Name <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="first_name" id="reg-first-name" class="form-control"
                                            placeholder="Juan" maxlength="50" required
                                            value="<?php echo htmlspecialchars($first_name); ?>">
                                    </div>
                                    <?= regFieldError('first_name') ?>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.25rem;">Letters only, 2–50 chars, Title Case</small>
                                </div>

                                <!-- Middle Name (optional) -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-middle-name"><i data-lucide="user-2"></i> Middle Name <span style="color:var(--text-secondary);">optional</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="middle_name" id="reg-middle-name" class="form-control"
                                            placeholder="Del" maxlength="50"
                                            value="<?php echo htmlspecialchars($middle_name); ?>">
                                    </div>
                                    <?= regFieldError('middle_name') ?>
                                </div>

                                <!-- Family Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-family-name"><i data-lucide="user-round"></i> Family Name <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="family_name" id="reg-family-name" class="form-control"
                                            placeholder="Dela Cruz" maxlength="50" required
                                            value="<?php echo htmlspecialchars($family_name); ?>">
                                    </div>
                                    <?= regFieldError('family_name') ?>
                                </div>

                                <!-- Name Extension -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-name-ext"><i data-lucide="pencil-line"></i> Name Extension <span style="color:var(--text-secondary);">optional</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="name_ext" id="reg-name-ext" class="form-control"
                                            placeholder="Jr., Sr., I, II, III, IX, X — saved verbatim" maxlength="10"
                                            value="<?php echo htmlspecialchars($name_ext); ?>">
                                    </div>
                                    <?= regFieldError('name_ext') ?>
                                </div>

                                <!-- Birthdate -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-birthdate"><i data-lucide="calendar-calendar"></i> Birthdate <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="date" name="birthdate" id="reg-birthdate" class="form-control"
                                            required value="<?php echo htmlspecialchars($birthdate); ?>">
                                    </div>
                                    <div class="field-error-msg" id="reg-age-error" style="display:none;"><i data-lucide="alert-circle"></i><span id="reg-age-error-text"></span></div>
                                    <?= regFieldError('birthdate') ?>
                                </div>

                                <!-- Student ID -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-student-id"><i data-lucide="credit-card"></i> Student ID</label>
                                    <div class="input-wrapper">
                                        <input type="text" name="id_number" id="reg-student-id" class="form-control"
                                            placeholder="e.g. 1234-1234 or 123-12345"
                                            value="<?php echo htmlspecialchars($id_number); ?>">
                                    </div>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.25rem;">Format: 4-4 digits (e.g. 2020-0001) or 3-5 digits (e.g. 020-00001)</small>
                                    <div class="field-error-msg" id="reg-student-id-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Invalid Student ID format. Use 0000-0000 or 000-00000.</span>
                                    </div>
                                </div>

                                <!-- Official School Email -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-email-s"><i data-lucide="mail"></i> Official School Email</label>
                                    <div class="input-wrapper">
                                        <input type="email" name="email" id="reg-email-s" class="form-control"
                                            placeholder="username@carsu.edu.ph or username@csucc.edu.ph"
                                            value="<?php echo htmlspecialchars($email); ?>">
                                    </div>
                                    <div id="campus-detection-info" class="campus-detection neutral">
                                        <i data-lucide="info" width="13" height="13"></i> Enter your CSU email to detect your campus
                                    </div>
                                    <div class="field-error-msg" id="reg-email-s-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).</span>
                                    </div>
                                </div>

                                <!-- Course -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-course"><i data-lucide="book-open"></i> Course / Program <span style="font-weight:400;color:var(--text-secondary);">(Optional)</span></label>
                                    <div class="input-wrapper">
                                        <select name="course" id="reg-course" class="form-control">
                                            <option value="">-- Select your academic program --</option>
                                            <option value="BSIT"  <?php echo ($role==='student' && $course==='BSIT')  ? 'selected':''; ?>>BSIT — Information Technology</option>
                                            <option value="BSCS"  <?php echo ($role==='student' && $course==='BSCS')  ? 'selected':''; ?>>BSCS — Computer Science</option>
                                            <option value="BSED"  <?php echo ($role==='student' && $course==='BSED')  ? 'selected':''; ?>>BSED — Secondary Education</option>
                                            <option value="BSBA"  <?php echo ($role==='student' && $course==='BSBA')  ? 'selected':''; ?>>BSBA — Business Administration</option>
                                            <option value="BSN"   <?php echo ($role==='student' && $course==='BSN')   ? 'selected':''; ?>>BSN — Nursing</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Username -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-username"><i data-lucide="user-check"></i> Username <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="username" id="reg-username" class="form-control"
                                            placeholder="6–20 characters, starts with a letter" maxlength="20" required
                                            value="<?php echo htmlspecialchars($username); ?>"
                                            onblur="checkUsernameAvailability()">
                                    </div>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.25rem;">Letters and digits only; check availability while you type</small>
                                    <span id="username-status" class="username-status"></span>
                                    <?= regFieldError('username') ?>
                                </div>

                                <!-- Year Level -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-year-level"><i data-lucide="milestone"></i> Year Level <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <select name="year_level" id="reg-year-level" class="form-control" required>
                                            <option value="">-- Select your year level --</option>
                                            <option value="1" <?php echo ($role==='student' && $year_level==='1') ? 'selected':''; ?>>1st Year</option>
                                            <option value="2" <?php echo ($role==='student' && $year_level==='2') ? 'selected':''; ?>>2nd Year</option>
                                            <option value="3" <?php echo ($role==='student' && $year_level==='3') ? 'selected':''; ?>>3rd Year</option>
                                            <option value="4" <?php echo ($role==='student' && $year_level==='4') ? 'selected':''; ?>>4th Year</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Contact Number -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-contact-number"><i data-lucide="phone"></i> Contact Number <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="contact_number" id="reg-contact-number" class="form-control"
                                            placeholder="0912-345-6789" maxlength="15" required
                                            value="<?php echo htmlspecialchars($contact_number); ?>">
                                    </div>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.25rem;">Stored encrypted at rest (protection 13) and shown only to you.</small>
                                    <?= regFieldError('contact_number') ?>
                                </div>

                                <!-- ── Address (handbook §4.7) ── -->
                                <div class="form-section-label">Address</div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-purok"><i data-lucide="home"></i> Purok / Street <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="purok" id="reg-purok" class="form-control" placeholder="Phase 1 Street 7" required
                                            value="<?php echo htmlspecialchars($purok); ?>">
                                    </div>
                                    <?= regFieldError('purok') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-barangay"><i data-lucide="map"></i> Barangay <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="barangay" id="reg-barangay" class="form-control" placeholder="Sanakit" required
                                            value="<?php echo htmlspecialchars($barangay); ?>">
                                    </div>
                                    <?= regFieldError('barangay') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-municipality"><i data-lucide="building-2"></i> Municipality / City <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="municipality" id="reg-municipality" class="form-control" placeholder="Cabadbaran" required
                                            value="<?php echo htmlspecialchars($municipality); ?>">
                                    </div>
                                    <?= regFieldError('municipality') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-province"><i data-lucide="map-pin"></i> Province <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="province" id="reg-province" class="form-control" placeholder="Agusan Del Sur" required
                                            value="<?php echo htmlspecialchars($province); ?>">
                                    </div>
                                    <?= regFieldError('province') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-country"><i data-lucide="globe"></i> Country <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="country" id="reg-country" class="form-control" placeholder="Philippines" required
                                            value="<?php echo htmlspecialchars($country); ?>">
                                    </div>
                                    <?= regFieldError('country') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="reg-zip"><i data-lucide="zip"></i> ZIP Code <span style="color:#DC2626;">*</span></label>
                                    <div class="input-wrapper">
                                        <input type="text" name="zip_code" id="reg-zip" class="form-control" placeholder="9000" maxlength="4" required
                                            value="<?php echo htmlspecialchars($zip_code); ?>">
                                    </div>
                                    <?= regFieldError('zip_code') ?>
                                </div>

                                <!-- Handwritten Review: Three security questions (§5) -->
                                <div class="form-section-label">Security Questions</div>
                                <?php $bank = get_question_bank(); $sq = is_array($security_questions ?? null) ? $security_questions : ['a'=>0,'b'=>0,'c'=>0]; ?>
                                <div class="form-group" style="margin-top:0.75rem;">
                                    <label class="form-label" for="reg-security-questions"><i data-lucide="lock"></i> Choose three different questions from the bank <span style="color:#DC2626;">*</span></label>
                                    <div style="display:grid;gap:0.65rem;">
                                        <?php foreach (['a','b','c'] as $slot): ?>
                                        <div class="form-group" style="margin-top:0.4rem;">
                                            <label class="form-label" for="reg-security-q-<?= $slot ?>"><i data-lucide="help-circle"></i> Question <?= strtoupper($slot) ?> <span style="color:#DC2626;">*</span></label>
                                            <select name="security_question_<?= $slot ?>" id="reg-security-q-<?= $slot ?>" class="form-control" required onchange="checkDistinctQuestions()">
                                                <option value="0">-- Select question --</option>
                                                <?php foreach ($bank as $idx => $q): ?>
                                                <option value="<?= (int)$idx ?>" <?= ($sq[$slot] ?? 0) === (int)$idx ? 'selected' : '' ?>>[<?= $idx ?>] <?= htmlspecialchars($q) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="field-error-msg" id="reg-security-q-<?= $slot ?>-error" style="display:none;"></span>
                                        </div>
                                        <div class="form-group" style="margin-top:0.4rem;">
                                            <label class="form-label" for="reg-security-answer-<?= $slot ?>"><i data-lucide="message-square-lock"></i> Your Answer</label>
                                            <input type="text" name="security_answer_<?= $slot ?>" id="reg-security-answer-<?= $slot ?>" class="form-control" placeholder="Answer" maxlength="50"
                                                   value="<?= htmlspecialchars((string)($security_answers[$slot] ?? '')) ?>">
                                            <?= regFieldError("security_answer_{$slot}") ?>
                                        </div>
                                        <?php endforeach; ?>
                                        <span id="reg-security-questions-error" class="field-error-msg" style="display:none;"></span>
                                    </div>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.35rem;">Answers are stored encrypted and shown only to you.</small>
                                </div>

                            </div><!-- /fields-student -->

                            <!-- ── FACULTY / STAFF FIELDS ── -->
                            <div class="role-fields-pane" id="fields-faculty">
                                <div class="form-section-label">Personal Information</div>

                                <!-- Full Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-full-name-f"><i data-lucide="user"></i> Full Name</label>
                                    <div class="input-wrapper">
                                        <input type="text" id="reg-full-name-f" class="form-control"
                                            placeholder="e.g. Maria Santos"
                                            value="<?php echo htmlspecialchars($full_name); ?>">
                                    </div>
                                    <div class="field-error-msg" id="reg-full-name-f-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Please enter your full name.</span>
                                    </div>
                                </div>

                                <!-- Employee ID -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-employee-id"><i data-lucide="id-card"></i> Employee ID</label>
                                    <div class="input-wrapper">
                                        <input type="text" id="reg-employee-id" class="form-control"
                                            placeholder="e.g. EMP-2024 or CSU-001"
                                            value="<?php echo htmlspecialchars($id_number); ?>">
                                    </div>
                                    <small style="font-size:0.72rem;color:var(--text-secondary);display:block;margin-top:0.25rem;">Letters, numbers, and hyphens (3–20 characters)</small>
                                    <div class="field-error-msg" id="reg-employee-id-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Invalid Employee ID format. Use letters, numbers, or hyphens (3–20 chars).</span>
                                    </div>
                                </div>

                                <!-- Official School Email -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-email-f"><i data-lucide="mail"></i> Official School Email</label>
                                    <div class="input-wrapper">
                                        <input type="email" id="reg-email-f" class="form-control"
                                            placeholder="username@carsu.edu.ph or username@csucc.edu.ph"
                                            value="<?php echo htmlspecialchars($email); ?>">
                                    </div>
                                    <div id="campus-detection-info-f" class="campus-detection neutral">
                                        <i data-lucide="info" width="13" height="13"></i> Enter your CSU email to detect your campus
                                    </div>
                                    <div class="field-error-msg" id="reg-email-f-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).</span>
                                    </div>
                                </div>

                                <!-- Department -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-department"><i data-lucide="building-2"></i> Department / Office <span style="font-weight:400;color:var(--text-secondary);">(Optional)</span></label>
                                    <div class="input-wrapper">
                                        <select id="reg-department" name="department" class="form-control">
                                            <option value="">-- Select your department --</option>
                                            <option value="CIT"     <?php echo ($role==='faculty_staff' && $department==='CIT')     ? 'selected':''; ?>>College of Information Technology</option>
                                            <option value="COED"    <?php echo ($role==='faculty_staff' && $department==='COED')    ? 'selected':''; ?>>College of Education</option>
                                            <option value="CBAA"    <?php echo ($role==='faculty_staff' && $department==='CBAA')    ? 'selected':''; ?>>College of Business, Accountancy & Administration</option>
                                            <option value="CN"      <?php echo ($role==='faculty_staff' && $department==='CN')      ? 'selected':''; ?>>College of Nursing</option>
                                            <option value="Admin"   <?php echo ($role==='faculty_staff' && $department==='Admin')   ? 'selected':''; ?>>Administration / Office Staff</option>
                                            <option value="Registrar" <?php echo ($role==='faculty_staff' && $department==='Registrar') ? 'selected':''; ?>>Registrar's Office</option>
                                            <option value="Library" <?php echo ($role==='faculty_staff' && $department==='Library') ? 'selected':''; ?>>Library</option>
                                            <option value="Guidance" <?php echo ($role==='faculty_staff' && $department==='Guidance') ? 'selected':''; ?>>Guidance Office</option>
                                        </select>
                                    </div>
                                </div>

                            </div><!-- /fields-faculty -->

                        </div><!-- /role-fields-track -->
                    </div><!-- /role-fields-viewport -->

                    <!-- ── Security ── -->
                    <div class="form-section-label">Security</div>

                    <!-- ── SHARED: Password ── -->
                    <div class="form-group">
                        <label class="form-label" for="reg-password"><i data-lucide="lock"></i> Password</label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="reg-password"
                                placeholder="Min. 8 characters" required oninput="checkPasswordStrength()">
                            <button type="button" class="password-toggle" data-target="reg-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <div class="field-error-msg" id="reg-password-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Password must be at least 8 characters long.</span>
                        </div>
                        <div class="password-strength" id="pwd-strength-container">
                            <div class="strength-bar-container">
                                <div class="strength-bar bar-1"></div>
                                <div class="strength-bar bar-2"></div>
                                <div class="strength-bar bar-3"></div>
                            </div>
                            <span class="strength-text" id="pwd-strength-text">Password strength</span>
                            <div class="password-requirements">
                                <div class="requirement-item" id="req-length"><i data-lucide="check" width="12" height="12"></i> At least 8 characters</div>
                                <div class="requirement-item" id="req-upper"><i data-lucide="check" width="12" height="12"></i> One uppercase letter</div>
                                <div class="requirement-item" id="req-num"><i data-lucide="check" width="12" height="12"></i> One number</div>
                                <div class="requirement-item" id="req-spec"><i data-lucide="check" width="12" height="12"></i> One special character</div>
                            </div>
                        </div>
                    </div>

                    <!-- ── SHARED: Confirm Password ── -->
                    <div class="form-group">
                        <label class="form-label" for="reg-confirm-password"><i data-lucide="check-circle"></i> Confirm Password</label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="confirm_password" class="form-control" id="reg-confirm-password"
                                placeholder="Re-enter your password" required>
                            <button type="button" class="password-toggle" data-target="reg-confirm-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <div class="field-error-msg" id="reg-confirm-password-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Passwords do not match.</span>
                        </div>
                    </div>

                    <!-- ── CAPTCHA Security Verification ── -->
                    <div class="form-group" style="margin-top:1.25rem;">
                        <label class="form-label" for="reg-captcha"><i data-lucide="shield-alert"></i> Security Verification</label>
                        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
                            <img src="captcha.php" id="captcha-img" alt="Security CAPTCHA" style="height:44px;width:150px;border-radius:6px;border:1px solid var(--border-color, #DFE7E0);background:#FAFBFA;display:block;">
                            <button type="button" class="btn btn-secondary" onclick="reloadCaptcha()" style="padding:0.45rem 0.75rem;display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;" title="Get a new challenge">
                                <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                            </button>
                        </div>
                        <div class="input-wrapper">
                            <input type="text" name="captcha" id="reg-captcha" class="form-control" placeholder="Enter characters above" maxlength="6" autocomplete="off" required style="font-family:monospace;letter-spacing:2px;text-transform:uppercase;">
                        </div>
                        <div class="field-error-msg" id="reg-captcha-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Please enter the verification characters.</span>
                        </div>
                    </div>

                    <!-- ── DPA 2012 Privacy Notice Consent ── -->
                    <div class="form-group" style="margin-top:1.25rem;">
                        <label class="checkbox-label" for="reg-privacy-consent" style="display:flex;align-items:flex-start;gap:0.65rem;cursor:pointer;font-size:0.84rem;line-height:1.45;color:var(--text-primary);">
                            <input type="checkbox" name="privacy_consent" id="reg-privacy-consent" value="1" <?php echo !empty($_POST['privacy_consent']) ? 'checked' : ''; ?> required style="margin-top:0.2rem;cursor:pointer;width:16px;height:16px;accent-color:var(--green-primary, #176B45);">
                            <span>
                                I have read, understood, and agree to the <a href="privacy.php" target="_blank" style="color:var(--green-primary, #176B45);font-weight:600;text-decoration:underline;">Caraga State University Data Privacy Notice</a>.
                            </span>
                        </label>
                        <div class="field-error-msg" id="reg-privacy-consent-error">
                            <i data-lucide="alert-circle"></i>
                            <span>You must agree to the Data Privacy Notice to register.</span>
                        </div>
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
<script src="assets/js/script.js"></script>
<script>
    lucide.createIcons();
    function reloadCaptcha() {
        const img = document.getElementById('captcha-img');
        if (img) {
            img.src = 'captcha.php?v=' + Date.now();
        }
    }
</script>
</body>
</html>
