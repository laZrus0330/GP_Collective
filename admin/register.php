<?php require_once __DIR__ . '/includes/handlers/register.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Onboarding — GP Collective</title>
    <meta name="description" content="Register as an authorized campus store moderator for GP Collective.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<div class="auth-layout">

    <!-- Brand panel -->
    <aside class="auth-brand admin-brand admin-brand-sticky">
        <div class="auth-brand-logo-wrap">
            <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— STAFF PORTAL —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">
            Private onboarding for campus store moderators and administrators at
            <strong>Caraga State University</strong>.
            Authorized access only.
        </p>
    </aside>

    <!-- Form panel -->
    <main class="auth-main">
        <div class="auth-wrapper max-w-540">

            <div class="auth-logo">
                <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">

                <?php if (!$invite_valid): ?>
                    <!-- ── Invalid / Missing / Expired Invite State ── -->
                    <div class="locked-card">
                        <div class="locked-icon-wrapper">
                            <?php if ($invite_error === 'expired'): ?>
                                <i data-lucide="clock" width="30" height="30"></i>
                            <?php elseif ($invite_error === 'already_used'): ?>
                                <i data-lucide="check-check" width="30" height="30"></i>
                            <?php else: ?>
                                <i data-lucide="shield-alert" width="30" height="30"></i>
                            <?php endif; ?>
                        </div>

                        <?php if ($invite_error === 'expired'): ?>
                            <h2>Invitation Expired</h2>
                            <p>This invitation link has expired. Please contact the Super Administrator to issue a new invite link.</p>
                        <?php elseif ($invite_error === 'already_used'): ?>
                            <h2>Invitation Already Used</h2>
                            <p>This invitation has already been used to register an administrator account. Each invitation link can only be used once.</p>
                        <?php elseif ($invite_error === 'invalid'): ?>
                            <h2>Invalid Invitation Link</h2>
                            <p>This invitation token is not recognized or has been revoked by the system administrator.</p>
                        <?php else: ?>
                            <h2>Invitation Required</h2>
                            <p>Registration for GP Collective campus moderators is strictly by private invitation. Please use the unique invitation link sent to you by the Super Administrator.</p>
                        <?php endif; ?>

                        <a href="login.php" class="btn btn-green btn-block">
                            <i data-lucide="log-in" width="16" height="16"></i> Go to Admin Sign In
                        </a>
                    </div>

                <?php else: ?>
                    <!-- ── Valid Invitation: Registration Form ── -->
                    <span class="role-badge admin-reg">
                        <i data-lucide="shield-check" width="11" height="11"></i> Moderator Onboarding
                    </span>
                    <h2>Create Moderator Account</h2>
                    <p class="subtitle">Complete your staff credentials to access the CSU store management portal.</p>

                    <!-- Invitation badge info -->
                    <div class="invite-info-box">
                        <div class="invite-info-row">
                            <span class="invite-info-label"><i data-lucide="shield" width="14" height="14"></i> Assigned Role:</span>
                            <span class="invite-info-value"><?= e(ucfirst($invitation['role'] ?? 'Moderator')) ?></span>
                        </div>
                        <div class="invite-info-row">
                            <span class="invite-info-label"><i data-lucide="map-pin" width="14" height="14"></i> Assigned Campus:</span>
                            <span class="invite-info-value">CSU <?= e($invitation['campus'] ?? 'Main') ?> Campus</span>
                        </div>
                        <div class="invite-info-row">
                            <span class="invite-info-label"><i data-lucide="user-check" width="14" height="14"></i> Invited By:</span>
                            <span class="invite-info-value"><?= e($invitation['inviter_name']) ?></span>
                        </div>
                    </div>

                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger" style="margin-bottom: 20px;">
                            <i data-lucide="alert-circle" width="17" height="17"></i>
                            <span><?= htmlspecialchars($error_message); ?></span>
                        </div>
                    <?php endif; ?>

                    <form action="register.php" method="POST" id="admin-register-form" novalidate>
                        <input type="hidden" name="invite_token" value="<?= htmlspecialchars($invite_token); ?>">

                        <!-- ── Personal Info ─────────────────────────────────── -->
                        <div class="form-section-label">Personal Information</div>

                        <!-- Full Name -->
                        <div class="form-group">
                            <label class="form-label" for="adm-full-name">
                                <i data-lucide="user"></i> Full Name
                            </label>
                            <div class="input-wrapper">
                                <input type="text" name="full_name" id="adm-full-name" class="form-control"
                                    placeholder="e.g. Maria Santos"
                                    value="<?= htmlspecialchars($full_name); ?>" required>
                            </div>
                            <div class="field-error-msg" id="adm-full-name-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Please enter your full name.</span>
                            </div>
                        </div>

                        <!-- Admin ID -->
                        <div class="form-group">
                            <label class="form-label" for="adm-admin-id">
                                <i data-lucide="badge-check"></i> Staff / Admin ID
                            </label>
                            <div class="input-wrapper">
                                <input type="text" name="admin_id" id="adm-admin-id" class="form-control"
                                    placeholder="e.g. 2021-0001 or 021-00001"
                                    value="<?= htmlspecialchars($admin_id_val); ?>" required>
                            </div>
                            <small class="text-secondary" style="font-size:0.72rem;display:block;margin-top:0.25rem;">
                                Format: 4-4 digits (2021-0001) or 3-5 digits (021-00001)
                            </small>
                            <div class="field-error-msg" id="adm-admin-id-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Invalid Admin ID format. Allowed: 0000-0000 or 000-00000.</span>
                            </div>
                        </div>

                        <!-- ── Account Details ───────────────────────────────── -->
                        <div class="form-section-label">Account Details</div>

                        <!-- Username -->
                        <div class="form-group">
                            <label class="form-label" for="adm-username">
                                <i data-lucide="at-sign"></i> Desired Username
                            </label>
                            <div class="input-wrapper">
                                <input type="text" name="username" id="adm-username" class="form-control"
                                    placeholder="4–20 characters, letters / numbers / underscores"
                                    value="<?= htmlspecialchars($username_val); ?>" required>
                            </div>
                            <div class="field-error-msg" id="adm-username-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Username must be 4–20 characters (letters, numbers, underscores).</span>
                            </div>
                        </div>

                        <!-- Email -->
                        <div class="form-group">
                            <label class="form-label" for="adm-email">
                                <i data-lucide="mail"></i> Official School Email
                            </label>
                            <div class="input-wrapper">
                                <input type="email" name="email" id="adm-email" class="form-control"
                                    placeholder="username@carsu.edu.ph or username@csucc.edu.ph"
                                    value="<?= htmlspecialchars($email_val); ?>"
                                    <?= !empty($invitation['invited_email']) ? 'readonly style="background-color: #f8fafc;"' : '' ?>
                                    required>
                            </div>
                            <?php if (!empty($invitation['invited_email'])): ?>
                                <small class="text-secondary" style="font-size:0.72rem;display:block;margin-top:0.25rem;color:#047857;">
                                    Locked to the designated invited email address.
                                </small>
                            <?php endif; ?>
                            <div class="field-error-msg" id="adm-email-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Please enter your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).</span>
                            </div>
                        </div>

                        <!-- ── Security ──────────────────────────────────────── -->
                        <div class="form-section-label">Security</div>

                        <!-- Password -->
                        <div class="form-group">
                            <label class="form-label" for="adm-password">
                                <i data-lucide="lock"></i> Password
                            </label>
                            <div class="input-wrapper has-toggle">
                                <input type="password" name="password" class="form-control" id="adm-password"
                                    placeholder="At least 8 characters" required>
                                <button type="button" class="password-toggle" data-target="adm-password" aria-label="Toggle visibility">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                            <div class="field-error-msg" id="adm-password-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Password must be at least 8 characters long.</span>
                            </div>
                            <div class="password-strength" id="adm-pwd-strength-container">
                                <div class="strength-bar-container">
                                    <div class="strength-bar bar-1"></div>
                                    <div class="strength-bar bar-2"></div>
                                    <div class="strength-bar bar-3"></div>
                                </div>
                                <span class="strength-text" id="adm-pwd-strength-text">Password strength</span>
                                <div class="password-requirements">
                                    <div class="requirement-item" id="adm-req-length"><i data-lucide="check" width="12" height="12"></i> At least 8 characters</div>
                                    <div class="requirement-item" id="adm-req-upper"><i data-lucide="check" width="12" height="12"></i> One uppercase letter</div>
                                    <div class="requirement-item" id="adm-req-num"><i data-lucide="check" width="12" height="12"></i> One number</div>
                                    <div class="requirement-item" id="adm-req-spec"><i data-lucide="check" width="12" height="12"></i> One special character</div>
                                </div>
                            </div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="form-group">
                            <label class="form-label" for="adm-confirm-password">
                                <i data-lucide="check-circle"></i> Confirm Password
                            </label>
                            <div class="input-wrapper has-toggle">
                                <input type="password" name="confirm_password" class="form-control" id="adm-confirm-password"
                                    placeholder="Re-enter your password" required>
                                <button type="button" class="password-toggle" data-target="adm-confirm-password" aria-label="Toggle visibility">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                            <div class="field-error-msg" id="adm-confirm-password-error">
                                <i data-lucide="alert-circle"></i>
                                <span>Passwords do not match.</span>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-green btn-block btn-reg-submit-spacing" style="margin-top: 24px;">
                            <i data-lucide="user-plus" width="16" height="16"></i> Complete Moderator Registration
                        </button>
                    </form>

                    <div class="auth-footer">
                        Already have an account? <a href="login.php">Sign in here</a>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </main>

</div>

<script src="../assets/js/script.js"></script>
<script>lucide.createIcons();</script>
</body>
</html>
