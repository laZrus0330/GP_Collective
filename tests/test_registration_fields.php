<?php
/**
 * tests/test_registration_fields.php
 * ─────────────────────────────────────────────────────────────────────────────
 * CLI assertions for the IT 107 handbook registration rules
 * (handbook §4.5–4.9, 10–13, 7).
 *
 * Run:  php tests/test_registration_fields.php
 *
 * Each case: [input, label, expect_valid, expect_error_fragment]
 * and the script exits non-zero if any case fails.
 */
declare(strict_types=1);
// CLI only: these tests write to the live database (handbook test harness).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied: run this test from the command line.');
}

require_once __DIR__ . '/../config/security_config.php';
require_once __DIR__ . '/../includes/services/validators.php';

// ── Address field (handbook §4.7) ────────────────────────────────────────────
// (real address cases appended after the ZIP/age cases below)

// ── Case runner ─────────────────────────────────────────────────────────────
$failures = 0;
$cases = [];

function case_name_part(string $input, string $label, bool $expectValid): void
{
    global $cases;
    $r = validate_name_part($input, 'First Name');
    $cases[] = [
        'case'     => $input . ' (' . $label . ')',
        'expect'   => $expectValid,
        'actual'   => $r['valid'],
        'errors'   => implode('; ', $r['errors']),
    ];
}

// Name rules (handbook §4.10 examples — all must be REJECTED)
case_name_part('juan',    'must reject lowercase first letter', false);
case_name_part('JUAN',    'must reject all capitals',           false);
case_name_part('Ju4n',    'must reject digits in name',         false);
case_name_part('Juan!',   'must reject specials',               false);
case_name_part('Juan  Carlo', 'must reject double space',       false);
case_name_part('Juaaan',  'must reject 3 identical letters',    false);
case_name_part('JuAaan',  'must reject 3 identical (mixed case)',false);
case_name_part('Juan Carlo', 'valid → expect true',             true);
case_name_part('Examplar', 'valid middle name (Title Case)',    true);
case_name_part('', 'Middle Name', false); // required flag is the form's choice

// Username (§4.9)
foreach ([
    ['jd',     false, 'too short (< 6)'],
    ['a1b2c3', true,  '6 chars ok'],
    ['A123456789012345678901', false, 'too long (> 20)'],
    ['9abcde', false, 'must start with a letter'],
    ['ab12 cd', false, 'special characters'],
] as $u) {
    $r = validate_username($u[0]);
    $cases[] = ['case' => "username('{$u[0]}') {$u[2]}", 'expect' => $u[1], 'actual' => $r['valid'], 'errors' => implode('; ', $r['errors'])];
}

// Contact number (handbook system field, §4.9.5)
foreach ([
    ['09123456789', true,  '11 digits starting 09'],
    ['09171234567', true,  '07 digits'],
    ['00123456789', false, 'must start with 09'],
    ['0912345678',  false, '10 digits only'],
] as $c) {
    $r = validate_contact_number($c[0]);
    $cases[] = ['case' => "contact('{$c[0]}') {$c[2]}", 'expect' => $c[1], 'actual' => $r['valid'], 'errors' => implode('; ', $r['errors'])];
}

// ZIP (§4.7): exactly 4 digits
foreach ([['1234', true], ['12', false], ['12345', false], ['12a4', false]] as $pair) {
    $z = (string) $pair[0];
    $expect = (bool) $pair[1];
    $r = validate_zip_code($z);
    $cases[] = ['case' => "zip('{$z}')", 'expect' => $expect, 'actual' => $r['valid'], 'errors' => implode('; ', $r['errors'])];
}

// Birthdate/age (§4.6)
$age = calculate_age('1998-04-05');
$cases[] = ['case' => "calculate_age('1998-04-05') > 18", 'expect' => true, 'actual' => ($age !== false && $age >= 18), 'errors' => (string) $age];
$future = calculate_age('2030-01-01');
$cases[] = ['case' => "calculate_age('2030-01-01') future → false", 'expect' => false, 'actual' => ($future !== false)];

// Address fields (handbook §4.7) — Barangay/Municipality/Province/Country
// [label, value, allowDigits, expectValid]
foreach ([
    ['Barangay', 'Sanakit', false, true],
    ['Municipality', 'Cabadbaran', false, true],
    ['Province', 'Agusan Del Sur', false, true],
    ['Country', 'Philippines', false, true],
    ['Purok/Street', 'Phase 1 Street 7', true, true],
    ['Purok/Street digits ok', 'House 12 Second Street', true, true],
    ['Barangay lowercase → rejected', 'calabarzon', false, false],
] as $a) {
    $r = validate_address_field((string) $a[1], $a[0], (bool) $a[2], strpos((string) $a[0], 'Purok') !== 0);
    $cases[] = ['case' => "address('{$a[0]}', '{$a[1]}')", 'expect' => (bool) $a[3], 'actual' => $r['valid'], 'errors' => implode('; ', $r['errors'])];
}

// Birthdate (§4.6): format + future + under-18
foreach ([
    ['1998-04-05', true],
    ['1999-06-30', true],
    ['2010-01-01', false],      // under 18
    ['2030-01-01', false],      // future
    ['98-04-05', false],        // not Y-m-d
    ['', false],                // required
] as $b) {
    $r = validate_birthdate((string) $b[0]);
    $cases[] = ['case' => "birthdate('{$b[0]}')", 'expect' => (bool) $b[1], 'actual' => $r['valid'], 'errors' => implode('; ', $r['errors'])];
}

// ── Report ──────────────────────────────────────────────────────────────────
echo str_repeat('─', 78), "\n";
foreach ($cases as $c) {
    $ok = ($c['expect'] === $c['actual']);
    if (!$ok) { $failures++; }
    printf("%s %-58s expected=%s actual=%s\n", $ok ? '✅' : '❌', $c['case'], var_export($c['expect'], true), var_export($c['actual'], true));
    if (!empty($c['errors'])) { echo "   → ", $c['errors'], "\n"; }
}
echo str_repeat('─', 78), "\n";
if ($failures > 0) {
    echo "FAILED: {$failures} case(s)\n";
    exit(1);
}
$count = count($cases);
echo "OK: all {$count} cases pass\n";
exit(0);
