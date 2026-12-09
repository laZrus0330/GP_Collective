# P6 — Error Message Mapping (Appendix E)

**Source of truth:** `includes/services/validators.php`, `includes/services/answers.php`, the form handlers, and `assets/js/forms.js` (browser checks). Every validation message names the actual mistake (Handbook §4.10, P6). No “Invalid input”.

**Where messages appear (handbook §3.3):** each field error is printed directly under its own field by `field_error()` (`includes/core/flash.php`). When a form has field errors, the top of the form shows one line only: `Please fix the highlighted field.` / `Please fix the {n} highlighted fields.` (`fix_fields_message()`). Errors that belong to no single field (expired session, wrong log-in, lockout) stay at the top.

**ID format decision (GP Collective):** both `0000-0000` and `000-00000` are accepted for Student IDs; the message states the accepted formats explicitly.

## 1. Core registration fields

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| First/Middle/Family Name | Required (when applicable) | `{Field} is required.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | Contains digits | `Numbers are not allowed in {Field}.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | Contains special characters | `Special characters are not allowed in {Field}.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | Double spaces | `Double space is not allowed.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | Three consecutive identical letters | `Three consecutive identical letters are not allowed.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | All capital letters | `Do not use all capital letters.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | Length 2–50 | `{Field} must be between 2 and 50 characters.` | `validators.php:validate_name_part()`, `forms.js` |
| First/Middle/Family Name | First letter/title case rule | `First letter of your name must be capital.` | `validators.php:validate_name_part()`, `forms.js` |
| Name Extension | Optional; invalid format | `Name Extension must use Roman numerals or initials (e.g. Jr., Sr., I, II, III).` | `validators.php:validate_name_extension()`, `forms.js` |
| Student ID | Required | `Student ID is required.` | `register.inc.php`, `forms.js` |
| Student ID | Invalid format | `Student ID must follow the format 0000-0000 or 000-00000.` | `register.inc.php`, `forms.js` |
| Student ID | Already registered | `This Student ID is already registered.` | `register.inc.php` |
| Student ID | Held by an account still waiting for its code | `This Student ID has an account that is waiting for email verification. If it is yours, sign in to get a new code.` | `register.inc.php` |
| Employee ID (faculty/staff, not offered yet) | Invalid format | `Employee ID may contain letters, digits and hyphens only (3–20 characters).` | `register.inc.php` |
| Employee ID | Already registered | `This Employee ID is already registered.` | `register.inc.php` |
| Employee ID | Held by an account still waiting for its code | `This Employee ID has an account that is waiting for email verification. If it is yours, sign in to get a new code.` | `register.inc.php` |
| Birthdate | Required | `Birthdate is required.` | `validators.php:validate_birthdate()`, `forms.js` |
| Birthdate | Format | `Birthdate must be in YYYY-MM-DD format.` | `validators.php:validate_birthdate()`, `forms.js` |
| Birthdate | Future date | `Birthdate cannot be in the future.` | `validators.php:validate_birthdate()`, `forms.js` |
| Birthdate | Under 18 | `You must be at least 18 years old to register.` | `validators.php:validate_birthdate()`, `forms.js` |
| Email | Required | `Email is required.` | `register.inc.php`, admin handlers, `forms.js` |
| Email | Invalid format | `Please enter a valid email address.` | `register.inc.php`, admin handlers, `forms.js` |
| Campus | Required when the email is not a CSU address | `Please select your campus.` | `register.inc.php` |
| Email | Already registered | `This email address is already registered.` | `register.inc.php` |
| Email | Held by an account still waiting for its code | `This email address has an account that is waiting for verification. If it is yours, sign in to get a new code.` | `register.inc.php` |
| Username | Required | `Username is required.` | `validators.php:validate_username()`, `forms.js` |
| Username | Invalid chars/start | `Username must contain letters and numbers only, starting with a letter.` | `validators.php:validate_username()`, `forms.js` |
| Username | Length 6–20 | `Username must be between 6 and 20 characters.` | `validators.php:validate_username()`, `forms.js` |
| Username | Already registered | `This username is already taken.` | `register.inc.php` |
| Password | Required | `Password is required.` (change/reset forms: `Please enter a new password.`) | handlers, `forms.js` |
| Password | Min length | `Password must be at least {n} characters long.` | `validators.php:validate_password_strength()`, `forms.js` |
| Password | Max length | `Password must be at most 64 characters.` | `validators.php:validate_password_strength()`, `forms.js` |
| Password | Missing uppercase | `Password must include at least one uppercase letter (A–Z).` | `validators.php:validate_password_strength()`, `forms.js` |
| Password | Missing lowercase | `Password must include at least one lowercase letter (a–z).` | `validators.php:validate_password_strength()`, `forms.js` |
| Password | Missing number | `Password must include at least one number (0–9).` | `validators.php:validate_password_strength()`, `forms.js` |
| Password | Missing symbol | `Password must include at least one special character or symbol (e.g. !@#$%^&*).` | `validators.php:validate_password_strength()`, `forms.js` |
| Confirm password | Blank | `Please re-enter your password.` (change/reset forms: `Please re-enter your new password.`) | handlers, `forms.js` |
| Confirm password | Mismatch | `Passwords do not match.` | every password form handler, `forms.js` |
| Privacy consent | Unchecked | `You must agree to the Privacy Notice to register.` | `register.inc.php`, `forms.js` |

The password rules above apply wherever a password is set: registration
(student and admin invite), change password (student and admin), reset
password, and the super-admin "create admin" / "reset admin password" forms in
`admin/includes/handlers/admins.inc.php`. Length limits come from
`PASSWORD_MIN_LENGTH` (8) and `PASSWORD_MAX_LENGTH` (64) in
`config/security_config.php`; the answer limit is `SECURITY_ANSWER_MAX` (50) in
`includes/services/answers.php`.

## 2. System / address / contact fields

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Purok/Street, Barangay, Municipality/City, Province, Country | Required | `{Field} is required.` | `validators.php:validate_address_field()`, `forms.js` |
| Address fields | Invalid chars | `{Field} may contain letters, digits and spaces.` (Purok/Barangay) / `{Field} must contain letters and spaces only.` | `validators.php:validate_address_field()`, `forms.js` |
| Address fields | Double spaces | `{Field} must not contain double spaces.` | `validators.php:validate_address_field()`, `forms.js` |
| Address fields | Length | `{Field} must be between {min} and {max} characters.` | `validators.php:validate_address_field()`, `forms.js` |
| ZIP Code | Required | `ZIP code is required.` | `validators.php:validate_zip_code()`, `forms.js` |
| ZIP Code | Format | `ZIP code must be exactly 4 digits.` | `validators.php:validate_zip_code()`, `forms.js` |
| Contact Number | Required | `Contact number is required.` | `validators.php:validate_contact_number()`, `forms.js` |
| Contact Number | Format | `Contact number must be 11 digits and start with 09.` | `validators.php:validate_contact_number()`, `forms.js` |
| Year Level (student) | Not selected | `Please select your year level.` | `register.inc.php`, `forms.js` |

## 3. Security questions & answers

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Security questions | Not 3 different valid questions | `Please choose three different security questions from the bank.` | `register.inc.php` |
| Security question pick | Not chosen | `Please choose a question.` | `forms.js` |
| Security question pick | Duplicate selection | `Pick a different question.` | `forms.js` |
| Security answer | Required/blank | `Answer is required.` | `answers.php:validate_security_answer()`, `forms.js` |
| Security answer | Invalid chars | `Answer may contain letters and spaces only.` | `answers.php`, `forms.js` |
| Security answer | Double spaces | `Answer must not contain double spaces.` | `answers.php`, `forms.js` |
| Security answer | Too long | `Answer must be at most 50 characters.` | `answers.php`, `forms.js` |
| Security answer | Too short | `Answer must be at least 2 characters.` | `answers.php`, `forms.js` |

## 4. CAPTCHA / CSRF / session

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Registration CSRF | Missing/expired token | `Your session or security token has expired. Please try submitting again.` | `register.inc.php` |
| Login CSRF | Missing/expired token | `Your security token has expired. Please try submitting again.` | `includes/handlers/login.inc.php` |
| Admin login CSRF | Missing/expired token | `Your security token has expired. Please try submitting again.` | `admin/includes/handlers/login.inc.php` |
| Any CAPTCHA | Blank | `Please enter the characters shown.` | `forms.js` |
| Registration / forgot-password CAPTCHA | Incorrect | `The characters did not match. Please type the new ones shown.` (under the field) | `register.inc.php`, `forgot_password.inc.php` |
| Login CAPTCHA | Incorrect | `Security CAPTCHA verification incorrect. Please try again.` | `includes/handlers/login.inc.php` |
| Admin login CAPTCHA | Incorrect | `Security CAPTCHA verification incorrect. Please try again.` | `admin/includes/handlers/login.inc.php` |
| Forgot/reset/change CSRF | Expired/invalid token | `Security token expired. Please try submitting again.` / flow-specific session messages | `includes/handlers/forgot_password.inc.php`, `reset_password.inc.php`, `change_password.inc.php` |

## 5. Login / lockout / account state

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Login identifier | Blank | `Please enter your school email or Student ID.` | `forms.js` |
| Login password | Blank | `Please enter your password.` | `forms.js` |
| Login required fields | Missing identifier/password (server) | `Please enter your school email or Student ID, and your password.` | `includes/handlers/login.inc.php` |
| Login credentials | Invalid credentials | `Invalid email/ID or password.` | `includes/handlers/login.inc.php` |
| Login lockout | Account locked | `Account temporarily locked. Please try again later.` or lockout reason | `login.inc.php` / lockout service |
| Login IP block | IP blocked | `Your network has been blocked from signing in due to repeated failures. Please try again later.` | `login.inc.php` |
| Inactive session | Idle timeout | `Your session has expired due to inactivity ({n} min). Please sign in again.` / admin: `Your admin session expired after {n} minutes of inactivity. Please sign in again.` | `includes/auth_guard.php`, `admin/includes/auth_guard.php` (flash shown on the login page) |
| Admin login identifier | Blank | `Please enter your admin username or email.` | `forms.js` |
| Admin login required fields | Missing (server) | `Please enter both your admin username/email and password.` | `admin/includes/handlers/login.inc.php` |
| Admin login credentials | Invalid | `Invalid username or password.` | `admin/includes/handlers/login.inc.php` |
| Admin account inactive | Deactivated | `This administrative account has been deactivated. Please contact an administrator.` | `admin/includes/handlers/login.inc.php` |
| Admin pages | Signed-in student, or an admin without the Admin role on Admin-only pages | `Access denied` page (HTTP 403): `This page is for GP Collective admins only. Your attempt was recorded.` — logged as ADMIN_ACCESS_DENIED | `admin/includes/auth_guard.php`, `deny_admin_access()` |

## 6. Forgot/reset/change password

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Forgot password | Identifier blank | `Please enter your school email, Student ID, or username.` | `forgot_password.inc.php`, `forms.js` |
| Forgot password | Wrong answer(s) | `One or more answers were incorrect. Please try again.` (never says which) | `forgot_password.inc.php` |
| Change password | Current password blank | `Please enter your current password.` | `includes/handlers/change_password.inc.php`, `admin/includes/handlers/change_password.inc.php`, `forms.js` |
| Change password | Current password wrong | `The current password you entered is incorrect.` | `includes/handlers/change_password.inc.php`, `admin/includes/handlers/change_password.inc.php` |
| Change/reset password | New == current | `Your new password must be different from your current password.` | `change_password.inc.php` (student and admin), `reset_password.inc.php` |
| Change/reset password | Reused recent password | `You used this password recently. Please choose a different one.` | `includes/handlers/change_password.inc.php`, `includes/handlers/reset_password.inc.php` (via `services/password_history.php`) |
| Reset password | Session invalid/expired | `Password reset session expired or invalid. Please request a new verification code.` | `includes/handlers/reset_password.inc.php` |
| OTP verify/resend | Resend cap | `You have reached the resend limit (3 resends per 15 minutes). Please use your latest code or try again later.` | `includes/handlers/verify_otp.inc.php` |

## 7. Admin forms

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Admin ID | Required | `Admin ID is required.` | `validators.php:validate_admin_id()`, `forms.js` |
| Admin ID | Format | `Admin ID may contain letters, digits and hyphens only (3–20 characters).` | `validators.php:validate_admin_id()`, `forms.js` |
| Admin ID | Already registered | `This Admin ID is already registered.` | `admin/includes/handlers/register.inc.php`, `admins.inc.php` |
| Admin username | Required | `Username is required.` | `validators.php:validate_admin_username()`, `forms.js` |
| Admin username | Format / length | `Username must be 6–20 characters: letters, numbers and underscores only.` | `validators.php:validate_admin_username()`, `forms.js` |
| Admin username | Taken | `This username is already taken.` | `admin/includes/handlers/register.inc.php`, `admins.inc.php` |
| Admin email | Already used | `This email address already has an admin account.` | `admin/includes/handlers/register.inc.php`, `admins.inc.php` |
| Admin invite email | Wrong address | `This invitation is for {email}. Please use that email.` | `admin/includes/handlers/register.inc.php` |
| Admin invite email | Wrong campus domain | `This invitation is for the {campus} Campus. Please use your @{domain} email address.` | `admin/includes/handlers/register.inc.php` |
| Full name (admin) | Blank | `Full name is required.` | `admin/includes/handlers/register.inc.php`, `admins.inc.php`, `forms.js` |
| Product name | Blank | `Product name is required.` | `admin/includes/handlers/products.inc.php`, `forms.js` |
| Product price | Not above 0 | `Enter a price above 0.` | `admin/includes/handlers/products.inc.php`, `forms.js` |
| Product image | Too large | `The image is larger than 2 MB. Please choose a smaller file.` | `admin/includes/handlers/products.inc.php` |
| Product image | Wrong type | `Please choose a JPEG, PNG or WebP image.` | `admin/includes/handlers/products.inc.php` |
| Product image | Upload cut off / not saved | `The image didn't finish uploading. Please try again.` / `We couldn't save the image. Please try again.` | `admin/includes/handlers/products.inc.php` |
| Category name | Blank | `Category name is required.` | `admin/includes/handlers/categories.inc.php`, `forms.js` |
| Category name | Taken | `A category named "{name}" already exists.` | `admin/includes/handlers/categories.inc.php` |

Admin outcome messages (flashes) follow the same style: a record that is gone
reads `That {thing} no longer exists. It may have been deleted.`; a failed save
reads `We couldn't {action}. Please try again.`; a failed page load reads
`We couldn't load the {things}. Refresh the page to try again.` The technical
detail goes to `error_log`, never to the screen.

## 8. Client-side (JS) parity notes

`assets/js/forms.js` checks every field that has a `data-validate` rule when a form is submitted, using the same rules and messages as the server validators above. It marks every bad field at once, moves focus to the first one, and re-checks a marked field as the user types. Server validation remains authoritative. The password minimum comes from the input's `minlength` attribute, which pages render from `PASSWORD_MIN_LENGTH`, so the JS and server limits cannot drift apart.

_Last checked against the code: 4 Dec 2026 (UI/UX plan U2: field-level errors on every form)._
