# P6 — Error Message Mapping (Appendix E) — Exact strings for every rule

**Source of truth:** `includes/services/validators.php` + `includes/handlers/register.inc.php` + form pages. Every message names the actual mistake (handbook §4.10, P6).

---

## 1. Core fields (§4.5)

| Field | Rule (exact) | Error message (exact) |
|---|---|---|
| ID Number | Format `xxxx-xxxx` only (4-4, Student IDs) | `Invalid Student ID format. Use 0000-0000 (e.g. 2021-0281).` |
| First Name | Required (2–50) | `First Name is required.` |
| First Name | Letters only | `First Name must contain letters only.` |
| First Name | Length 2–50 | `First Name must be between 2 and 50 characters.` |
| First Name | No three identical letters in a row | `First Name must not have three identical letters in a row.` |
| First Name | Not all capitals | `First Name must not be all capital letters.` |
| First Name | Title Case | `First Name must be in Title Case (first letter capital, the rest small).` |
| First Name | No double spaces | `First Name must not contain double spaces.` |
| First Name | Digit/special rules are subsumed by letters-only | `First Name must contain letters only.` |
| Middle Name | Optional; same rules apply if typed | Same messages as First Name |
| Family Name | Required (2–50) | `Family Name is required.` |
| Family Name | Title Case etc. | Same as First Name |
| Name Extension | Optional; Roman numerals/initials | `Name Extension must use Roman numerals or initials (e.g. Jr., Sr., I, II, III).` |
| Birthdate | Required | `Birthdate is required.` |
| Birthdate | Format `YYYY-MM-DD` | `Birthdate must be in YYYY-MM-DD format.` |
| Birthdate | Not future | `Birthdate cannot be in the future.` |
| Birthdate | Minimum 18 | `You must be at least 18 years old to register.` |
| Address Purok/Street | Required (3–50, letters+digits+spaces) | `Purok / Street is required.` / `Purok / Street may contain letters, digits and spaces.` / `Purok / Street must be between 3 and 50 characters.` / `Purok / Street must not contain double spaces.` |
| Address Barangay | Required (2–50, Title Case) | `Barangay is required.` + generic address rules |
| Address Municipality / City | Required | `Municipality / City is required.` |
| Address Province | Required | `Province is required.` |
| Address Country | Required | `Country is required.` |
| ZIP Code | Exactly 4 digits | `ZIP code must be exactly 4 digits.` |
| Email | Valid format, no spaces, ≤100, lowercased | `Please enter a valid email address.` (existing registration text) / `Email address '…' is already registered.` |
| Username | 6–20, starts with letter | `Username must be between 6 and 20 characters.` / `Username must contain letters and numbers only, starting with a letter.` / `Username '…' is already registered.` |

## 2. System fields (course, year level, contact number, username, address)

| Field | Rule | Message |
|---|---|---|
| Course | Must be in approved dropdown | `Please select a valid course.` |
| Year Level | 1–4 dropdown | `Please select a valid year level.` |
| Contact Number | 11 digits, starts with 09 | `Contact number must be 11 digits and start with 09.` |
| Purok / Street | 3–50 chars, letters/digits/spaces | `Purok / Street must be between 3 and 50 characters.` |
| Barangay / Municipality / Province / Country | Letters+spaces, Title Case, 2–50 | `{Field} is required.` + "must be between 2 and 50 characters" + Title Case message |
| ZIP | Exactly 4 digits | `ZIP code must be exactly 4 digits.` |

## 3. Security questions (§5)

| Rule | Message |
|---|---|
| Three different questions required | `Please choose three different security questions from the bank.` |
| Answer length 2–50 | `Answer must be between 2 and 50 characters.` / `Answer may contain letters and spaces only.` |
| No double spaces in answer | `Answer must not contain double spaces.` |
| Duplicates (client-side JS) | `Pick a different question.` |

## 4. Password (§4.9)

| Rule | Message |
|---|---|
| Min length 8 | `Password must be at least 8 characters long.` |
| Max length 64 | `Password must be at most 64 characters.` |
| ≥1 upper, ≥1 lower, ≥1 digit, ≥1 symbol | `Password must include at least one uppercase letter (A–Z).` etc. |
| Re-enter matches | `Passwords do not match.` |
| Reuse of last 3 | `You cannot reuse a recent password.` |
| Identical to current | `Your new password cannot be identical to your current password.` |

## 5. CSRF / captcha

| Field | Message |
|---|---|
| Token missing/expired | `Your session or security token has expired. Please try submitting again.` |
| CAPTCHA wrong | `Security CAPTCHA verification incorrect. Please try again with the new characters shown.` |

## 6. Method note

Every message is displayed under its own field via `regFieldError()` (register.php) / inline `.field-error-msg` divs (login/forgot/etc.). A generic banner at top ("All required fields must be filled in.") is **not** the graded text for each rule — the per-field mapping above is.
