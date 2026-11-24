<?php require_once __DIR__ . '/includes/handlers/register.inc.php'; ?>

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

                                <!-- Full Name -->
                                <div class="form-group">
                                    <label class="form-label" for="reg-full-name-s"><i data-lucide="user"></i> Full Name</label>
                                    <div class="input-wrapper">
                                        <input type="text" name="full_name" id="reg-full-name-s" class="form-control"
                                            placeholder="e.g. Juan Dela Cruz"
                                            value="<?php echo htmlspecialchars($full_name); ?>">
                                    </div>
                                    <div class="field-error-msg" id="reg-full-name-s-error">
                                        <i data-lucide="alert-circle"></i>
                                        <span>Please enter your full name.</span>
                                    </div>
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
