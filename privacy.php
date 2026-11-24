<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/core/security.php';
require_once __DIR__ . '/config/security_config.php';

send_security_headers();
secure_session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Privacy Matters — GP Collective Data Privacy Notice</title>
    <meta name="description" content="How GP Collective collects, uses, protects, and shares personal information for Caraga State University students and employees — under the Data Privacy Act of 2012 (RA 10173).">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Source+Serif+4:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="privacy-page">

    <!-- Top Brand Header -->
    <header class="privacy-nav">
        <div class="privacy-nav-container">
            <a href="index.php" class="privacy-nav-brand">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
                <span class="privacy-nav-title">GP Collective</span>
            </a>
            <div class="privacy-nav-actions">
                <a href="register.php">
                    <i data-lucide="arrow-left" width="16" height="16"></i> Back to Registration
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="privacy-container">
        <article class="privacy-card">

            <div class="privacy-meta-row">
                <span class="privacy-meta-note">
                    <i data-lucide="shield-check" width="12" height="12"></i>
                    Data Privacy Act of 2012 (Republic Act No. 10173)
                </span>
                <span class="privacy-meta-group">
                    <span class="privacy-meta-chip">Policy Version <?= e(PRIVACY_POLICY_VERSION) ?> &bull; Effective October 2026</span>
                    <button type="button" class="privacy-print-btn" onclick="window.print()" aria-label="Print this privacy notice">
                        <i data-lucide="printer" width="13" height="13"></i> Print
                    </button>
                </span>
            </div>

            <h1 class="privacy-title">Your Privacy Matters</h1>
            <p class="privacy-doc-name">GP Collective Data Privacy Notice</p>
            <p class="privacy-subtitle">
                Plain-language explanations of what the GP Collective campus store collects, why, and how it is protected —
                for students, faculty, and staff of Caraga State University's Main and Cabadbaran campuses.
            </p>

            <p>
                GP Collective is the campus merchandise and essentials store serving Caraga State University.
                To run your account and your orders, we collect and process a small amount of personal information:
                to create and manage your account, to confirm that you are a genuine CSU student or employee,
                to process and route your store orders for campus pickup, and to keep the store secure.
            </p>
            <p>
                This notice is published in accordance with Republic Act No. 10173, otherwise known as the
                Data Privacy Act of 2012, and its applicable implementing rules and regulations.
            </p>

            <div class="privacy-highlight-box">
                <h3><i data-lucide="zap" width="14" height="14"></i> The Short Version</h3>
                <ul>
                    <li><i data-lucide="check" width="14" height="14"></i> We collect only what the store needs to work: your name, CSU ID, campus email, campus, and program or office.</li>
                    <li><i data-lucide="check" width="14" height="14"></i> We use it for accounts, order fulfilment and pickup, security codes, and protecting the system from abuse.</li>
                    <li><i data-lucide="check" width="14" height="14"></i> We never sell or rent your information.</li>
                    <li><i data-lucide="check" width="14" height="14"></i> You keep your RA 10173 rights — including access, correction, and erasure requests — anytime.</li>
                </ul>
            </div>

            <section class="privacy-section" id="what-we-collect">
                <h3><i data-lucide="database" width="18" height="18"></i> 1. Information We Collect</h3>

                <h4>Account and identification information <span class="privacy-qualifier">(required to register)</span></h4>
                <ul>
                    <li><strong>Your full name</strong> — so staff can identify you when you claim your order.</li>
                    <li><strong>Your Student ID or Employee ID number</strong> — to confirm you are an enrolled or employed member of CSU.</li>
                    <li><strong>Your official CSU email address</strong> — Main Campus (@carsu.edu.ph) or Cabadbaran Campus (@csucc.edu.ph). This is your login identifier and where we send verification codes.</li>
                    <li><strong>Your campus</strong> — detected automatically from your email domain, so inventory and pickup points match your campus.</li>
                    <li><strong>Your course or department</strong> — students give their academic program; faculty and staff give their office — used to deliver college-specific merchandise.</li>
                </ul>

                <h4>Account credential</h4>
                <ul>
                    <li><strong>A password of your choosing</strong> — stored only as an irreversible, salted hash; we can never see or retrieve it.</li>
                </ul>

                <h4>Contact information <span class="privacy-qualifier">(optional)</span></h4>
                <p>
                    A contact number for pickup notifications is designed as an optional field and is never requested
                    during registration — GP Collective does not collect your phone number when you sign up.
                    Where a contact number was provided through store processes, it is stored in encrypted form.
                </p>

                <h4>Technical and security information <span class="privacy-qualifier">(collected automatically)</span></h4>
                <ul>
                    <li><strong>IP address and browser type</strong> — recorded for sign-in attempts and consent acceptance, to recognize and stop unauthorized or automated access.</li>
                    <li><strong>Authentication timestamps</strong> — when you sign in or attempt to, so suspicious activity can be investigated.</li>
                    <li><strong>Verification-code records</strong> — proof a code was issued or used; codes themselves are stored only as one-way hashes and expire quickly.</li>
                    <li><strong>Consent records</strong> — the fact that you agreed to this notice, and when.</li>
                </ul>
            </section>

            <section class="privacy-section" id="how-we-use-it">
                <h3><i data-lucide="list-checks" width="18" height="18"></i> 2. How We Use Your Information</h3>
                <p>Every processing activity maps to a concrete store operation:</p>
                <ul>
                    <li><strong>Verifying university affiliation</strong> — checking that IDs and email domains belong to authentic CSU students or employees.</li>
                    <li><strong>Managing your account</strong> — creating it, verifying it, signing you in, and helping you reset a forgotten password.</li>
                    <li><strong>Processing and tracking orders</strong> — handling what you reserved or purchased and its status through fulfilment.</li>
                    <li><strong>Coordinating campus pickup</strong> — routing orders to the correct campus and keeping ordered items ready for you.</li>
                    <li><strong>Sending verification codes and transactional notifications</strong> — one-time passcodes and order-status notices to your official CSU email.</li>
                    <li><strong>Protecting the system</strong> — preventing unauthorized access, repeated guessing of passwords, automated ticket-hoarding, and other abuse.</li>
                </ul>
                <p>
                    When you tick the consent box at registration, you agree to this notice and to these uses of your
                    information as the basis for setting up your account. The store only processes what it needs to
                    deliver these services to you and to keep the system safe.
                </p>
                <div class="privacy-note">
                    <strong>To be finalized:</strong> the formal legal-basis classification for each activity
                    (e.g., consent, contract, legitimate interest under RA 10173 and its IRR) is being completed with the
                    University Data Protection Office. No characterization on this page should be treated as final until
                    that review is done.
                </div>
            </section>

            <section class="privacy-section" id="how-we-protect-it">
                <h3><i data-lucide="lock" width="18" height="18"></i> 3. How We Protect Your Information</h3>
                <p>We design our safeguards around the integrity and confidentiality of your data — as far as reasonable systems can provide:</p>
                <ul>
                    <li><strong>Passwords are never stored in readable form.</strong> We keep only irreversible, individually salted one-way hashes.</li>
                    <li><strong>Verification codes expire fast and self-destruct.</strong> Codes are single-use, kept only as hashes, and stop working after a short window or a limited number of guesses.</li>
                    <li><strong>Break-in attempts are slowed and locked out.</strong> Repeated failed sign-ins lock the account for a cooling-off period and require extra verification.</li>
                    <li><strong>Contact numbers are stored encrypted.</strong> They are unreadable without protected cryptographic keys held outside the website, and cannot be altered or swapped without detection.</li>
                    <li><strong>Store administration is restricted.</strong> Only authorized staff accounts can view customer data or orders, and their actions are recorded in internal audit records.</li>
                    <li><strong>Sign-in activity is monitored.</strong> Failed attempts, lockouts, and other suspicious patterns are logged and reviewed, with automatic alerts when abnormal spikes occur.</li>
                    <li><strong>Your session is yours alone.</strong> Sessions expire when idle, are protected against hijacking, and end fully at sign-out.</li>
                </ul>
                <p class="privacy-fineprint">
                    No security measure can guarantee absolute protection — systems are continually reviewed and improved,
                    and safeguards are applied appropriate to the sensitivity of the data.
                </p>
            </section>

            <section class="privacy-section" id="sharing">
                <h3><i data-lucide="share-2" width="18" height="18"></i> 4. When We Share Your Information</h3>
                <p>
                    GP Collective <strong>does not sell or rent</strong> personal information — not to advertisers,
                    not to data brokers, not to anyone. We share it only in these limited situations:
                </p>
                <ul>
                    <li><strong>Authorized store administrators</strong> — staff who need your name, ID, order details, and campus to fulfil and hand out your order.</li>
                    <li><strong>University personnel where necessary</strong> — CSU officers acting in an official capacity for store oversight or compliance with university policy and law.</li>
                    <li><strong>Service providers, if and when configured</strong> — when email delivery is enabled, verification codes and notices are relayed through the University's configured email service provider, which processes your email address and message content solely for delivery. As currently deployed, transactional email is handled through the University's own infrastructure pending confirmation of this arrangement.</li>
                </ul>
                <p>
                    Any third-party arrangement must be governed by the data-sharing safeguards required by RA 10173.
                    Where such agreements are still pending, sharing beyond the groups above does not occur.
                </p>
            </section>

            <section class="privacy-section" id="retention">
                <h3><i data-lucide="clock" width="18" height="18"></i> 5. How Long We Keep Your Information</h3>
                <p>We keep personal information only while it is needed for the purposes in this notice, then remove it on a schedule:</p>
                <ul>
                    <li><strong>Verification codes</strong> — deleted within 24 hours after they expire.</li>
                    <li><strong>Sign-in attempt records</strong> — automatically deleted after 7 days.</li>
                    <li><strong>Security and audit events</strong> — automatically pruned after 90 days.</li>
                    <li><strong>Unverified accounts</strong> — registrations never confirmed by email are deactivated and removed after 7 days.</li>
                    <li><strong>Account and order records</strong> — kept while your account is active and orders remain within their service or audit-relevant window.</li>
                </ul>
                <div class="privacy-note">
                    <strong>To be confirmed:</strong> definitive retention periods for account and order records
                    (e.g., after graduation or account closure) have not yet been set by the University Data Protection
                    Office. They will be published here once approved.
                </div>
            </section>

            <section class="privacy-section" id="your-rights">
                <h3><i data-lucide="user-check" width="18" height="18"></i> 6. Your Privacy Rights</h3>
                <p>Under RA 10173 you have the following rights over your personal information:</p>
                <ul>
                    <li><strong>Right to be Informed</strong> — to know what is collected, why, how it is used, and with whom it is shared. This notice exists to give you that.</li>
                    <li><strong>Right to Access</strong> — to ask what personal information we hold about you and how it has been processed.</li>
                    <li><strong>Right to Rectification</strong> — to ask for correction of details that are inaccurate or outdated.</li>
                    <li><strong>Right to Erasure or Blocking</strong> — to ask for deletion, blocking, or destruction of your information, subject to conditions under the law — including legitimate record-keeping duties. When a request is granted, some records may be retained where law requires, and account closure does not automatically erase every record.</li>
                    <li><strong>Right to Object</strong> — to refuse certain processing where the law allows you to.</li>
                    <li><strong>Right to Data Portability</strong> — where applicable, to receive your information in a format you can take elsewhere.</li>
                    <li><strong>Right to Damages</strong> — to be compensated for harm caused by unauthorized or wrongful handling of your personal information.</li>
                    <li><strong>Right to File a Complaint</strong> — to escalate to the CSU Data Protection Office, or to the National Privacy Commission if unresolved.</li>
                </ul>
                <p>
                    You can exercise any of these rights by contacting the office below — requests are handled through
                    the University's privacy channels, not through the store's ordinary pages.
                </p>
            </section>

            <section class="privacy-section" id="contact">
                <h3><i data-lucide="mail" width="18" height="18"></i> 7. Contact Us</h3>

                <div class="privacy-contact-card">
                    <h4><i data-lucide="shield-check" width="14" height="14"></i> Data Privacy Inquiries</h4>
                    Caraga State University — Data Protection Office<br>
                    Main Campus: Ampayon, Butuan City, Agusan del Norte 8600<br>
                    Cabadbaran Campus: T. Curato St., Cabadbaran City, Agusan del Norte 8605<br>
                    Email: <a href="mailto:privacy@carsu.edu.ph">privacy@carsu.edu.ph</a>
                </div>
                <div class="privacy-contact-card">
                    <h4><i data-lucide="life-buoy" width="14" height="14"></i> Store and Technical Support</h4>
                    GP Collective Support<br>
                    Email: <a href="mailto:gpcollective@carsu.edu.ph">gpcollective@carsu.edu.ph</a>
                </div>
            </section>

            <div class="privacy-footer">
                <span class="privacy-footer-copy">
                    &copy; <?= date('Y') ?> Caraga State University &bull; GP Collective Merch &amp; Essentials
                </span>
                <div class="privacy-footer-actions">
                    <a href="register.php" class="btn btn-primary btn-privacy-cta">
                        Proceed to Registration
                    </a>
                </div>
            </div>

        </article>
    </main>

    <script>lucide.createIcons();</script>
</body>
</html>
