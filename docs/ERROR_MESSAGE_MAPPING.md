# P6 — Error Message Mapping (Appendix E)

**Source of truth:** `includes/services/validators.php`, `includes/services/answers.php`, form handlers, and `assets/js/script.js`. Every validation message names the actual mistake (Handbook §4.10, P6). No “Invalid input”.

**ID format decision (GP Collective):** both `0000-0000` and `000-00000` are accepted; message states the accepted formats explicitly.

## 1. Core registration fields

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| First/Middle/Family Name | Required (when applicable) | `{Field} is required.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | Contains digits | `Numbers are not allowed in {Field}.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | Contains special characters | `Special characters are not allowed in {Field}.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | Double spaces | `Double space is not allowed.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | Three consecutive identical letters | `Three consecutive identical letters are not allowed.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | All capital letters | `Do not use all capital letters.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | Length 2–50 | `{Field} must be between 2 and 50 characters.` | `validators.php:validate_name_part()` |
| First/Middle/Family Name | First letter/title case rule | `First letter of your name must be capital.` | `validators.php:validate_name_part()` |
| Name Extension | Optional; invalid format | `Name Extension must use Roman numerals or initials (e.g. Jr., Sr., I, II, III).` | `validators.php:validate_name_extension()` |
| ID Number (student) | Invalid format | `ID Number must follow the format 0000-0000 or 000-00000.` | `register.inc.php`, `register.php`, `assets/js/script.js` |
| ID Number (student) | Already registered | `Student ID '{id}' is already registered.` | `register.inc.php` |
| Employee ID (faculty/staff) | Invalid format | `Invalid Employee ID format. Use letters, numbers, or hyphens (3–20 characters).` | `register.inc.php` |
| Employee ID | Already registered | `Employee ID '{id}' is already registered.` | `register.inc.php` |
| Birthdate | Required | `Birthdate is required.` | `validators.php:validate_birthdate()` |
| Birthdate | Format | `Birthdate must be in YYYY-MM-DD format.` | `validators.php:validate_birthdate()` |
| Birthdate | Future date | `Birthdate cannot be in the future.` | `validators.php:validate_birthdate()` |
| Birthdate | Under 18 | `You must be at least 18 years old to register.` | `validators.php:validate_birthdate()` |
| Email | Invalid format | `Please enter a valid email address.` | `register.inc.php`, `assets/js/script.js` |
| Email | Not official CSU domain | `Please use your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).` | `register.inc.php`, `assets/js/script.js` |
| Email | Already registered | `Email address '{email}' is already registered.` | `register.inc.php` |
| Username | Required | `Username is required.` | `validators.php:validate_username()` |
| Username | Invalid chars/start | `Username must contain letters and numbers only, starting with a letter.` | `validators.php:validate_username()` |
| Username | Length 6–20 | `Username must be between 6 and 20 characters.` | `validators.php:validate_username()` |
| Username | Already registered | `Username '{username}' is already registered.` | `register.inc.php` |
| Password | Min length | `Password must be at least {n} characters long.` | `validators.php:validate_password_strength()` |
| Password | Max length | `Password must be at most 64 characters.` | `validators.php:validate_password_strength()` |
| Password | Missing uppercase | `Password must include at least one uppercase letter (A–Z).` | `validators.php:validate_password_strength()` |
| Password | Missing lowercase | `Password must include at least one lowercase letter (a–z).` | `validators.php:validate_password_strength()` |
| Password | Missing number | `Password must include at least one number (0–9).` | `validators.php:validate_password_strength()` |
| Password | Missing symbol | `Password must include at least one special character or symbol (e.g. !@#$%^&*).` | `validators.php:validate_password_strength()` |
| Confirm password | Mismatch | `Passwords do not match.` | `register.inc.php`, `admin/includes/handlers/register.inc.php`, `assets/js/script.js`, forms |
| Privacy consent | Unchecked | `You must agree to the Privacy Notice to register.` | `register.inc.php`, `register.php`, `assets/js/script.js` |

## 2. System / address / contact fields

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Purok/Street, Barangay, Municipality/City, Province, Country | Required | `{Field} is required.` | `validators.php:validate_address_field()` |
| Address fields | Invalid chars | `{Field} may contain letters, digits and spaces.` (Purok/Barangay) / `{Field} must contain letters and spaces only.` | `validators.php:validate_address_field()` |
| Address fields | Double spaces | `{Field} must not contain double spaces.` | `validators.php:validate_address_field()` |
| Address fields | Length | `{Field} must be between {min} and {max} characters.` | `validators.php:validate_address_field()` |
| ZIP Code | Format | `ZIP code must be exactly 4 digits.` | `validators.php:validate_zip_code()` |
| Contact Number | Format | `Contact number must be 11 digits and start with 09.` | `validators.php:validate_contact_number()` |
| Year Level (student) | Not selected | `Please select your year level.` | `register.inc.php` |

## 3. Security questions & answers

| Field / Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Security questions | Not 3 different valid questions | `Please choose three different security questions from the bank.` | `register.inc.php` |
| Security question pick (JS) | Duplicate selection | `Pick a different question.` | `assets/js/script.js` |
| Security answer | Required/blank | `Answer is required.` | `answers.php:validate_security_answer()` |
| Security answer | Invalid chars | `Answer may contain letters and spaces only.` | `answers.php` |
| Security answer | Double spaces | `Answer must not contain double spaces.` | `answers.php` |
| Security answer | Too long | `Answer must be at most 50 characters.` | `answers.php` |
| Security answer | Too short | `Answer must be at least 2 characters.` | `answers.php` |

## 4. CAPTCHA / CSRF / session

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Registration CSRF | Missing/expired token | `Your session or security token has expired. Please try submitting again.` | `register.inc.php` |
| Login CSRF | Missing/expired token | `Your security token has expired. Please try submitting again.` | `includes/handlers/login.inc.php` |
| Admin login CSRF | Missing/expired token | `Your security token has expired. Please try submitting again.` | `admin/includes/handlers/login.inc.php` |
| Registration CAPTCHA | Incorrect | `Security CAPTCHA verification incorrect. Please try again with the new characters shown.` | `register.inc.php` |
| Login CAPTCHA | Incorrect | `Security CAPTCHA verification incorrect. Please try again.` | `includes/handlers/login.inc.php` |
| Admin login CAPTCHA | Incorrect | `Security CAPTCHA verification incorrect. Please try again.` | `admin/includes/handlers/login.inc.php` |
| Forgot/reset/change CSRF | Expired/invalid token | `Security token expired. Please try submitting again.` / flow-specific session messages | `forgot_password.php`, `reset_password.php`, `change_password.php` |

## 5. Login / lockout / account state

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Login required fields | Missing identifier/password | `Please enter both your school email (or Student/Employee ID) and password.` | `includes/handlers/login.inc.php` |
| Login credentials | Invalid credentials | `Invalid email/ID or password.` | `includes/handlers/login.inc.php` |
| Login lockout | Account locked | `Account temporarily locked. Please try again later.` or lockout reason | `login.inc.php` / lockout service |
| Login IP block | IP blocked | `Your network has been blocked from signing in due to repeated failures. Please try again later.` | `login.inc.php` |
| Inactive session | Idle timeout | `You were logged out due to inactivity. Please sign in again.` | `login.inc.php`, `admin/includes/handlers/login.inc.php` |
| Admin login required fields | Missing | `Please enter both your admin username/email and password.` | `admin/includes/handlers/login.inc.php` |
| Admin login credentials | Invalid | `Invalid username or password.` | `admin/includes/handlers/login.inc.php` |
| Admin account inactive | Deactivated | `This administrative account has been deactivated. Please contact a super administrator.` | `admin/includes/handlers/login.inc.php` |

## 6. Forgot/reset/change password

| Context | Rule | Exact message | Enforced in |
|---|---|---|---|
| Change password | Missing fields | `All password fields are required.` | `change_password.php` |
| Change password | Current password wrong | `The current password you entered is incorrect.` | `change_password.php` |
| Change password | New == current | `Your new password cannot be identical to your current password.` | `change_password.php` |
| Change/reset password | Confirmation mismatch | `New password and confirmation password do not match.` / `New password and confirm password do not match.` (flow-specific) | `change_password.php`, `reset_password.php` |
| Change/reset password | Reused recent password | `You cannot reuse a recent password.` / `You cannot reuse a recent password. Please choose one you have not used before.` | `change_password.php`, `reset_password.php` |
| Reset password | Session invalid/expired | `Password reset session expired or invalid. Please request a new verification code.` | `reset_password.php` |
| OTP verify/resend | Resend cap | `You have reached the resend limit (3 resends per 15 minutes). Please use your latest code or try again later.` | `verify_otp.php` |

## 7. Client-side (JS) parity notes

`assets/js/script.js` mirrors key user-facing messages for fast feedback (email format/domain split, ID format, password min/match, privacy consent, login required fields). Server-side validation remains authoritative; JS messages should stay specific and consistent with this mapping.
