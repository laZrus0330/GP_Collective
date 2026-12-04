# UI / UX Revision Plan: messages, empty states and feedback

**Date:** 4 Dec 2026
**Scope:** every message a user sees: errors, success, info and warnings,
empty states, confirmations and toasts, on the storefront and admin portal.
**Basis:** a read of all 120 `flash_set()` calls, the 14 pages that print
their own alerts, every empty state, `assets/js/script.js`, both stylesheets,
and a browser pass over login, register, products (filtered to nothing) and
monitoring.

---

## Ground rules

1. **Handbook rules come first.** §3.3: each error appears directly under its
   own field, not as a list at the top; required fields get a red `*`;
   optional fields say *optional*. P6: every validation message names the
   actual mistake; never "Invalid input".
2. **`docs/ERROR_MESSAGE_MAPPING.md` is a graded deliverable.** Change a
   validation message only if you update its row in the same commit. Most of
   those messages are already good; this plan rewrites mainly admin and
   flash messages.
3. **Keep the security-sensitive wording vague on purpose.** Log-in failure
   stays "Invalid email/ID or password." Forgot-password stays one identical
   reply whether or not the account exists. Never say which part was wrong.
4. **No visual redesign.** Use the existing tokens, `.alert-*`, `.flash--*`,
   `.empty-state`, `.table` and `.card`. New CSS only where a class is missing.
5. **One phase per commit.** Run the render harness and a browser check after
   each phase.

---

## Message style guide (applies to every phase)

| Rule | Instead of | Write |
|---|---|---|
| Say what happened, then what to do | `Database error updating product.` | `We couldn't save the product. Please try again.` |
| No internal terms | `dispatched`, `Gen #4`, `campus scope`, `Protection Guard:`, `transition`, `error code: 3` | plain words: `sent`, "everyone has been signed out", "your campus" |
| Name the thing | `Product not found.` | `That product no longer exists. It may have been deleted.` |
| Success is short and past tense | `Category 'Hoodies' was created successfully.` | `Category "Hoodies" created.` |
| Drop "successfully" and "!" | `Account verified successfully! Welcome to GP Collective.` | `Your account is verified. Welcome to GP Collective.` |
| One word per idea | `Admin` / `Administrator` / `Administrator record` | `admin account` everywhere |
| Sentence case, straight quotes around names | `'Hoodies'` and `{$name}` mixed | `"Hoodies"` |
| Errors never blame | `You entered an invalid value` | `Enter a price above 0.` |

Types:
- **Error (danger):** the action failed.
- **Warning:** the action worked but needs attention.
- **Success:** the action is done.
- **Info:** neutral news, such as "We sent a code".

Errors and warnings use `role="alert"`; success and info use `role="status"`.

---

## Phase U1: One message component, fix broken styling

| # | Problem | Where | Fix |
|---|---|---|---|
| U1.1 | **14 pages print alerts by hand** (`$error_message` / `$success_message`), with different icons, sizes, inline style overrides, and `role="alert"` on only some. | `login.php`, `register.php`, `forgot_password.php`, `reset_password.php`, `change_password.php`, `verify_otp.php`, `admin/login.php`, `admin/register.php`, `admin/verify_otp.php`, `admin/change_password.php` | Add `render_alert(string $type, string $message)` to `core/flash.php` (same markup as `render_storefront_alerts()`) and use it for every inline alert. Delete the per-page markup. |
| U1.2 | **Admin change-password errors use `flash--danger`**, which has no CSS (admin uses `flash--error`). | `admin/change_password.php:15` | Use `render_flash()` / the shared helper. |
| U1.3 | **Missing classes:** `admin-card*`, `admin-table` and `data-table` are not in `admin.css`, so monitoring, admin change-password and parts of Security Settings render as plain text (headers run together). | `admin/monitoring.php`, `admin/change_password.php`, `admin/security_settings.php` | Switch to the existing `.card` / `.card__header` / `.card__body` / `.table` used by every other admin page. |
| U1.4 | **Revoked admin sees two contradictory messages:** the guard sets "access revoked" and redirects to `login.php?reason=session_expired`, which adds "session expired". | `admin/includes/auth_guard.php:88`, `admin/includes/handlers/login.inc.php:37` | Redirect with `reason=revoked` (or no reason) so only one message shows. |
| U1.5 | Storefront alerts can't be dismissed; admin flashes can (via inline `onclick`). | `core/flash.php` | Give both the same close button, handled in `script.js` (`data-dismiss`), not inline `onclick`. Keep errors on screen until dismissed. |
| U1.6 | `security_settings.php` calls `render_flash()` again after the header already did (the second call prints nothing). | `admin/security_settings.php:53` | Remove the extra call. |

**Done when:** every alert on every page comes from one of the two helpers,
and the monitoring and admin change-password pages look like the other admin
pages.

**Status (2026-12-04): done.**

- `includes/core/flash.php` now has `render_alert()` (storefront `.alert`) and
  `render_flash_message()` (admin `.flash`). Both print nothing for an empty
  message, use `role="alert"` for errors and warnings and `role="status"` for
  success and info, and include a dismiss button. `render_storefront_alerts()`
  and `render_flash()` loop over the queue with them. `'error'` and `'danger'`
  are the same type.
- U1.1 / U1.2: the 10 pages listed call the helpers; the hand-written alert
  blocks are gone. The forgot-password "too many answers" notice uses
  `render_alert('warning', ...)`. Left for U2: the register field-error list.
  Left as is: the permanent "Order Cancelled" banner in `admin/orders.php`.
- U1.3: monitoring, admin change-password and Security Settings use
  `.card*` / `.table`; no `admin-card`, `admin-table` or `data-table` remain.
- U1.4: the guard redirects to plain `login.php`, so only the "access revoked"
  flash shows. The `?reason=timeout` / `?reason=session_expired` branches in
  both login handlers were removed (nothing sent them; idle timeouts already
  arrive as guard flashes). `ERROR_MESSAGE_MAPPING.md` now cites the guard
  messages.
- U1.5: `script.js` removes an `.alert` when its `[data-dismiss="alert"]`
  button is clicked; `change_password.php` now loads `script.js`. Admin
  flashes keep their footer-script close and 6 s success auto-hide.
- U1.6: the extra `render_flash()` in `security_settings.php` is removed.
- Verified: lint clean, `node --check script.js`, the 3 tests pass; render
  snapshot differs from the previous one only in alert markup and the class
  swap; in the browser a failed sign-in shows the alert and the x removes it;
  the three admin pages render as cards and tables.

---

## Phase U2: Error messages and form errors

| # | Problem | Where | Fix |
|---|---|---|---|
| U2.1 | **Register lists every error twice:** under each field and in a list at the top. This breaks §3.3. | `register.php:80-90` | Replace the list with one line ("Please fix the 5 highlighted fields."), focus the first invalid field and scroll to it. |
| U2.2 | **The client check on register covers 4 of 15 required fields.** Submitting an empty form flags ID, email, password and consent only; first/family name, birthdate, username, year level, contact, the address fields and ZIP show nothing until the server round-trip. | `assets/js/script.js` | Validate every required field on submit with the same rules and messages as `validators.php`, so the server pass rarely finds new errors. |
| U2.3 | **Focus stays on the last field** after a failed submit; the first error is off-screen. | register, admin register | On a failed submit, move focus to the first `aria-invalid` field and scroll it into view. |
| U2.4 | **Errors are not linked to inputs:** 0 inputs have `aria-describedby`; only 4 get `aria-invalid`. | all forms | Every `.field-error-msg` gets an `id`; its input gets `aria-describedby` and `aria-invalid="true"` while the error shows. |
| U2.5 | **Change, reset and forgot password, and admin change-password, show server errors only at the top**, not under the field (§3.3). | `includes/handlers/{change,reset,forgot}_password.inc.php`, `admin/includes/handlers/change_password.inc.php` | Return `$field_errors[field][]` like `register.inc.php` and render them with the same `field_error()` helper; keep a top alert only for errors that aren't tied to one field (session expired, CSRF). |
| U2.6 | **Admin forms (create admin, product, category, order status) report field problems as a flash after redirect**, for example "Product name and a valid positive price are required." | `admin/includes/handlers/*.inc.php` | Show field-level messages on the form (re-render instead of redirecting on a validation failure), and keep flashes for outcomes. |
| U2.7 | **No required markers on login.** "Official School Email or Student ID" and "Password" lack the red `*` (§3.3); admin login likewise. | `login.php`, `admin/login.php` | Add `<span class="u-text-required">*</span>`. |
| U2.8 | **Login says "Student/Employee ID"**, but the label and the app only know Student ID. | `assets/js/script.js` login check | "Please enter your school email or Student ID." |
| U2.9 | **26 "Database error …" messages** tell the user nothing they can act on. | `admin/includes/handlers/*.inc.php`, list pages | "We couldn't save the product. Please try again." Load failures: "We couldn't load the orders. Refresh the page to try again." The technical detail stays in `error_log`. |
| U2.10 | **Jargon and raw codes:** "File upload error code: 3", "Protection Guard: …", "Self-lockout guard: …", "Invalid transition: Cannot move order from …", "Permission denied: This order belongs to another campus scope." | admin handlers | Map upload codes to sentences ("The image didn't finish uploading. Please try again."), and rewrite the others per the style guide, for example "You can't deactivate your own account." and "This order belongs to another campus." |
| U2.11 | **Three ways to say "not found":** "Admin not found." / "Administrator not found." / "Administrator record not found."; "Order not found." / "Order not found or has been removed." | admin handlers | One pattern: "That {thing} no longer exists. It may have been deleted." |

**Done when:** an empty submit of any form marks every bad field at once,
focus lands on the first one, and no message contains "Database", "error
code", "Guard" or "transition".

**Status (2026-12-04): done.**

- New helpers in `includes/core/flash.php`: `field_error($inputId, $messages)`
  prints the error slot under an input; `fix_fields_message($n)` is the one
  top line ("Please fix the N highlighted fields."); `form_state_set()` /
  `form_state()` carry field errors and typed values across an admin
  redirect (U2.6 keeps the redirect-after-POST pattern instead of
  re-rendering; the result on screen is the same).
- New `assets/js/forms.js` (U2.2-U2.4): any `form[data-validate-form]`
  checks every `data-validate` field on submit with the same rules and
  messages as the PHP validators, marks them all, focuses and scrolls to the
  first, and re-checks a marked field as the user types. Inputs get
  `aria-invalid` and `aria-describedby` while an error shows. Server-printed
  errors are marked the same way on load. The old per-form checks in
  `script.js` are gone.
- U2.1: the register error list is replaced by the one-line summary. The
  register handler now reports ID, email, password, confirm, consent,
  CAPTCHA and "already registered" under their fields, all in one pass.
- U2.5: change password (student and admin), reset password and forgot
  password report under each field. Wrong security answers stay one vague
  top message on purpose.
- U2.6: products (create/edit, including the image), categories, and the
  admin create / invite / edit / reset-password forms show errors under the
  field and keep what was typed. A failed image upload no longer saves the
  product without its image (or blanks an existing image on edit).
- U2.7 / U2.8: required `*` on both sign-in pages and on every required
  register/password field; "Student/Employee ID" removed.
- U2.9-U2.11: every "Database error ..." and jargon message rewritten
  ("We couldn't ... Please try again.", "That {thing} no longer exists. It may
  have been deleted.", readable order-status changes, upload errors as
  sentences). None of "Database", "error code", "Guard" or "transition"
  remains in a user-facing message.
- Also fixed: admin invite registration read `password_confirm` while the
  form posts `confirm_password`, so every invited moderator got "Passwords
  do not match." Admin registration now checks the username (6-20 letters,
  digits, underscores) and Admin ID (letters, digits, hyphens, 3-20) on the
  server, matching the create-admin form's own examples.
- `docs/ERROR_MESSAGE_MAPPING.md` (new admin-forms section, all changed
  rows) and `docs/STRUCTURE.md` (helpers, forms.js, routing row) updated.
- Verified: lint clean; `node --check` on both scripts; the 3 tests pass;
  failed POSTs on register, change password, forgot password and the admin
  product / category / admin forms render each message under its field;
  in the browser an empty register submit marks all 24 required fields and
  focuses First Name, live re-checks match the server wording, and the
  sign-in page marks both fields. Not covered: an NVDA screen-reader pass.

---

## Phase U3: Success, info and toasts

| # | Problem | Where | Fix |
|---|---|---|---|
| U3.1 | **19 success messages say "successfully"**, several add "!" and some are long ("Security controls and session parameters have been successfully updated."). | handlers | Short past tense, naming the thing: "Security settings saved." / "Category "Hoodies" created." / "Order #1042 marked as shipped." |
| U3.2 | **Internal words in info messages:** "dispatched", "administrative authorization code", "Global session reset triggered (Gen #5)". | OTP and settings handlers | "We sent a 6-digit code to j…@carsu.edu.ph." / "Everyone has been signed out, including students and admins." |
| U3.3 | **Toasts are always green with a check icon.** There's no error or info variant, so a failed cart action would look like success. | `script.js` `showToast()` | `showToast(msg, type = 'success')` with the same four types and icons as alerts. |
| U3.4 | **Nothing is announced to screen readers:** no `aria-live` anywhere; toasts and JS-inserted errors are silent. | `script.js`, both layouts | One `aria-live="polite"` region for toasts and status; errors use `role="alert"`. |
| U3.5 | **Toasts vanish after 2.8 s** regardless of length. | `script.js` | About 4 s, plus 1 s per 10 words, and pause while hovered. |
| U3.6 | **Admin success flashes stay until closed.** | `admin.css` / `script.js` | Auto-hide success and info after about 5 s; keep errors and warnings until dismissed. |

**Status (2026-12-04): done.**

- U3.1: every success flash is short and past tense, with names in straight
  double quotes: "Category "Hoodies" created.", "Product "X" saved.",
  "Order GP-1042 marked as ready for pickup." (an order edit that only adds a
  note or payment change says "Order … saved."). No "successfully", no "!".
- U3.2: no internal words left. The OTP pages already say "We sent a 6-digit
  code to j***h@…", so the banner above them now says why instead of
  repeating it ("Enter the code to finish signing in." / "…to activate your
  account." / "…to reset your password."). Resend says "We sent a new code
  to j***h@…" as info, not success. The global reset says "Everyone has been
  signed out, including students and admins." The admin OTP subtitle matches
  the storefront one.
- Also fixed: the storefront "Welcome back" message escaped the name twice
  (a name with "&" showed "&amp;"); render_alert() already escapes.
  Password-change emails no longer say "successfully".
- U3.3–U3.5: `showToast(msg, type)` takes success | danger | warning | info
  with the alert icons and a coloured edge. The toast container is an
  `aria-live="polite"` region created on page load; errors and warnings use
  `role="alert"`. Toasts last 4 s plus 1 s per 10 words, pause on hover or
  focus, and have a close button.
- U3.6: admin success and info flashes hide after 5 s (paused on hover or
  focus); errors and warnings stay until closed.
- Not done: admin pages have no toasts (they don't load `script.js`), so
  there is no admin live region beyond the flashes' own roles.

---

## Phase U4: Empty states

There is a good `.empty-state` component (title + description, sometimes an
action) on 7 admin pages. The rest of the site improvises.

| # | Problem | Where | Fix |
|---|---|---|---|
| U4.1 | **"No results" and "nothing yet" look the same.** Searching products for a nonsense term shows "No products found … add a new merchandise item" with an **Add New Product** button, not a way back. | `products.php`, `orders.php`, `customers.php`, `reviews.php`, `activity_log.php` | Two variants. **Filtered:** "No products match "zzz"." with a **Clear filters** link. **Truly empty:** "No products yet" with **Add product**. |
| U4.2 | **Monitoring uses inline-styled divs** instead of the component, with wrong or technical copy: the Top IPs card says "past 7 days" under a "24 Hours" header; Flags says "run `php scripts/monitor.php`"; events say only "No events yet." | `admin/monitoring.php` | Use `.empty-state`. Top IPs: "No failed sign-ins in the last 24 hours." Flags: "No suspicious activity flagged. The monitor checks every hour." Events: "No events match these filters." with a Clear link. |
| U4.3 | **Ad-hoc empty text elsewhere:** the admin invite list (plain sentence), the overview recent-activity feed (`stat-card__meta`), and a customer with no orders. | `admins.php:244`, `overview.php:517`, `customers.php:228` | Same component, with an action where one exists (for example, "Create invite link"). |
| U4.4 | **Cart drawer empty state is built with inline styles in JS.** | `script.js:463-468` | Use `.empty-state` markup and CSS (also helps the later CSP work). Copy: "Your cart is empty. Browse campus merch to add items." |
| U4.5 | **Top IPs lists IPs with 0 failures** ("127.0.0.1 · 0 fails"), and the "Last Seen" column shows a Blocked badge. | `admin/monitoring.php` | Only list IPs with at least 1 failure; rename the column "Status". |

**Done when:** every list or table on the site has a deliberate empty state
from one component, and every filtered-empty state offers Clear filters.

**Status (2026-12-04): done.**

- One component, two helpers in `includes/core/flash.php`:
  `render_empty_state($title, $desc, $actionLabel, $actionHref)` for
  "nothing yet", and `render_no_matches($things, $clearHref, $search)` for
  "filters emptied it" (always offers **Clear filters**).
- U4.1: products, orders, customers, reviews and the activity log now tell
  the two cases apart. Products also has per-tab states (low stock, out of
  stock, hidden, archived).
- U4.2 / U4.5: monitoring uses the component everywhere. Flags copy says the
  monitor checks every 30 minutes (the scheduled interval in
  `DESIGN_DECISIONS.md`, not "every hour"). Top IPs counts only failed
  sign-ins, hides IPs with 0 failures, and the column is "Status". The
  events filter now really applies the username and date fields (they were
  shown but ignored), so "No events match these filters" is accurate.
- U4.3: admin invites ("Create invite link" jumps to the invite card),
  overview recent orders / low stock / activity feed, customer with no
  orders, categories, security-settings lockouts.
- U4.4 and storefront: cart drawer and search use `.empty-state--compact`
  (no inline styles); the home page shows "No products in this category
  yet" with **Show all products** when a category tab is empty.
- Export fix: `admin/export_monitoring.php` selected columns that do not
  exist (`identifier`, `metadata`), so every export was an empty CSV with
  only a header row. The page and the export now share
  `security_event_filters()` (in `admin/includes/functions.php`), so the CSV
  holds exactly the events the page shows. A database error now returns to
  the page with a message instead of downloading an empty file, and every
  cell goes through `csv_safe()` so text typed at sign-in (email, user agent)
  cannot run as a spreadsheet formula.

---

## Phase U5: Confirmations and readable admin data

| # | Problem | Where | Fix |
|---|---|---|---|
| U5.1 | **9 native `confirm()` prompts** with uneven wording ("Are you sure…", "Permanently purge…"). | `admins.php`, `categories.php`, `customers.php`, `products.php`, `reviews.php`, `security_settings.php`, admin footer | Keep the native dialog (simple, works without JS frameworks) but one pattern: "Delete review #12? This can't be undone." / "Suspend Miguel Santos? They won't be able to sign in." Move them from inline `onsubmit` to `data-confirm="…"` handled in `script.js`. |
| U5.2 | **Raw event codes and JSON in the monitoring tables:** `ADMIN_VIEWED_DASHBOARD`, `maintenance_completed`, `{"scanned":20,"flags_written":0…}`. | `admin/monitoring.php`, `activity_log.php` | Map event codes to labels ("Admin viewed dashboard", "Monitor run") and show details as `key: value` text, with the raw JSON in a `title` tooltip. |

**Status (2026-12-04): done.**

- U5.1: all 10 prompts use one pattern, "<Verb> <thing>? <what happens>."
  (for example "Delete review #12? This can't be undone." / "Suspend Miguel
  Santos? They won't be able to sign in."). The text is in `data-confirm`
  (escaped with `e()`), and the admin footer asks on submit for forms and on
  click for links and buttons. No inline `confirm()` is left in the admin.
  This also fixes a silent bug: names were pasted into inline JavaScript, so
  a name with an apostrophe broke the script and the form submitted without
  asking.
- U5.2: `event_label()` and `event_details()` in
  `admin/includes/functions.php` show events as "Admin viewed monitoring",
  "Security monitor run", "Account locked out (level 2)" and details as
  "Scanned: 20 · Flags written: 0". The raw code and JSON stay in a `title`
  tooltip, and the CSV export keeps raw values. The event filter lists
  labels too. The activity log already showed readable action names.
- **Found and fixed: admins could not stay signed in.** After the OTP step,
  `admin/includes/handlers/verify_otp.inc.php` stored the storefront key
  `auth_session_generation`, but the admin guard checks
  `admin_auth_session_generation`, so the first admin page ended the session
  with "Your administrative session was ended by a global security reset."
  (the database had no `admin_login_success` event at all). The global
  sign-out button had the same wrong key, so it also signed out the admin
  who pressed it. Both now set `admin_auth_session_generation`.

---

## Explicitly out of scope

- **Visual redesign:** colours, layout and typography stay as they are.
- **Removing `'unsafe-inline'` from the CSP:** U1.5, U4.4 and U5.1 move
  some inline code out and help, but finishing it is its own project.
- **Translations / i18n.**
- **The hardcoded storefront catalogue** (see `CLEANUP_PLAN.md`).

---

## Verification per phase

1. `php -l` on changed PHP; `node --check assets/js/script.js`.
2. The three CLI tests (`tests/test_registration_fields.php` covers
   validation messages).
3. Render harness: diff before and after; every difference should be a
   message, class or attribute change.
4. **Browser pass:**
   - Empty-submit every form: all bad fields are marked, focus is on the first.
   - Trigger one success and one error per admin page.
   - Filter each list to nothing.
   - Run a screen reader spot check (NVDA) on login and register.
5. Update `docs/ERROR_MESSAGE_MAPPING.md` for any validation message
   that changed.

---

## Order and effort

| Phase | Effort | Risk | Why this order |
|---|---|---|---|
| U1 | small | low | Fixes visibly broken pages and gives later phases one place to change |
| U2 | large | medium | The handbook-graded part (§3.3, P6); touches every form |
| U4 | medium | low | Most visible polish for the demo |
| U3 | small | low | Copy rewrite plus the toast and aria-live change |
| U5 | small | low | Nice to have |

Suggested commits: `fix(ui): one alert component and restore admin card
styles` (U1), `feat(forms): field-level errors and full client validation`
(U2), `feat(ui): consistent empty states` (U4), `copy: success and info
messages` (U3), `feat(admin): readable confirmations and event labels` (U5).
