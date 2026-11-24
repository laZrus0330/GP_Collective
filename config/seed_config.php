<?php
declare(strict_types=1);

/**
 * config/seed_config.php - IT 107 Security Seed Engine Configuration
 * 
 * Centralizes all personalized student seed formulas and mathematical bounds.
 * Seed values derived from Student ID last two digits:
 * D1 = 7 (Second-to-last digit)
 * D2 = 8 (Last digit)
 * 
 * System Architecture & Compliance Source: IT 107 Final Laboratory Project
 */

// 1. Student Seed Digits
define('SEED_D1', 7);
define('SEED_D2', 8);

// 2. Username Validation Formulas
// Min: 6 + (D1 mod 3) => 6 + (7 mod 3) = 6 + 1 = 7
// Max: 16 + (D2 mod 5) => 16 + (8 mod 5) = 16 + 3 = 19
define('USERNAME_MIN_LENGTH', 6 + (SEED_D1 % 3));      // 7
define('USERNAME_MAX_LENGTH', 16 + (SEED_D2 % 5));     // 19
define('USERNAME_REGEX', '/^[A-Za-z][A-Za-z0-9]*$/');  // Starts with letter, alphanumeric only

// 3. Password Policy Formula
// Min: 8 + (D2 mod 4) => 8 + (8 mod 4) = 8 + 0 = 8
define('PASSWORD_MIN_LENGTH_RULE', 8 + (SEED_D2 % 4)); // 8

// 4. Name Fields Maximum Length Formula
// Max: 20 + D2 => 20 + 8 = 28
define('NAME_FIELD_MAX_LENGTH', 20 + SEED_D2);         // 28

// 5. Dynamic Forgot Password Reset Link Trigger
// Threshold: 2 + (D1 mod 2) => 2 + (7 mod 2) = 2 + 1 = 3 failed attempts
define('FORGOT_PASSWORD_TRIGGER_THRESHOLD', 2 + (SEED_D1 % 2)); // 3

// 6. Progressive Account Lockout Tiers (Sliding Window: 15 minutes)
// Tier 1 (3 consecutive fails): 15 + D1 => 15 + 7 = 22 seconds
// Tier 2 (6 consecutive fails): 30 + 2*D1 => 30 + 14 = 44 seconds
// Tier 3 (9 consecutive fails): 60 + 4*D1 => 60 + 28 = 88 seconds
define('LOCKOUT_TIER_1_DURATION', 15 + SEED_D1);            // 22 seconds
define('LOCKOUT_TIER_2_DURATION', 30 + (2 * SEED_D1));      // 44 seconds
define('LOCKOUT_TIER_3_DURATION', 60 + (4 * SEED_D1));      // 88 seconds
define('LOCKOUT_WINDOW_MINUTES', 15);

// 7. OTP Expiration Lifetime
// Lifetime: 3 + (D2 mod 3) => 3 + (8 mod 3) = 3 + 2 = 5 minutes
define('OTP_EXPIRATION_MINUTES', 3 + (SEED_D2 % 3));        // 5 minutes
define('OTP_MAX_RESENDS_PER_WINDOW', 3);                    // Max 3 resends / 15m
define('OTP_MAX_VERIFY_ATTEMPTS', 3);                       // 3 wrong attempts cancels OTP

// 8. Session Timeout Thresholds
// Inactivity timeout: 5 + (D1 mod 5) => 5 + (7 mod 5) = 5 + 2 = 7 minutes
define('SESSION_IDLE_TIMEOUT_MINUTES', 5 + (SEED_D1 % 5));  // 7 minutes
define('SESSION_WARNING_LEAD_MINUTES', 1);                  // Modal warning at 1 minute before expiry
define('SESSION_HARD_LIMIT_HOURS', 8);                      // 8-hour absolute hard cap

// 9. IP-Wide Brute Force Ban Threshold
// Failure count across all usernames within 10 minutes: 8 + D2 => 8 + 8 = 16
define('IP_BLOCK_THRESHOLD', 8 + SEED_D2);                  // 16 failures
define('IP_BLOCK_WINDOW_MINUTES', 10);
define('IP_BLOCK_DURATION_MINUTES', 10);

// 10. Canonical 8-Question Security Bank
const CANONICAL_SECURITY_QUESTIONS = [
    1 => 'What was the name of your first elementary school?',
    2 => 'In what city or town was your mother born?',
    3 => 'What was the name of your first pet?',
    4 => 'What was your favorite childhood nickname?',
    5 => 'What was the street name where you grew up?',
    6 => 'What was your dream job as a child?',
    7 => 'What was the model of your first bicycle or vehicle?',
    8 => 'What was the name of your favorite childhood teacher?'
];

// Assigned 3 Security Questions for Seed D2 = 8:
// Q-A: (8 mod 8) + 1 = 0 + 1 = 1
// Q-B: ((8 + 3) mod 8) + 1 = (11 mod 8) + 1 = 3 + 1 = 4
// Q-C: ((8 + 5) mod 8) + 1 = (13 mod 8) + 1 = 5 + 1 = 6
define('ASSIGNED_QUESTION_A_INDEX', (SEED_D2 % 8) + 1);          // 1
define('ASSIGNED_QUESTION_B_INDEX', ((SEED_D2 + 3) % 8) + 1);    // 4
define('ASSIGNED_QUESTION_C_INDEX', ((SEED_D2 + 5) % 8) + 1);    // 6

/**
 * Get the 3 assigned security questions for this student seed.
 * 
 * @return array<int, string> [index => Question Text]
 */
function get_assigned_security_questions(): array {
    return [
        ASSIGNED_QUESTION_A_INDEX => CANONICAL_SECURITY_QUESTIONS[ASSIGNED_QUESTION_A_INDEX],
        ASSIGNED_QUESTION_B_INDEX => CANONICAL_SECURITY_QUESTIONS[ASSIGNED_QUESTION_B_INDEX],
        ASSIGNED_QUESTION_C_INDEX => CANONICAL_SECURITY_QUESTIONS[ASSIGNED_QUESTION_C_INDEX],
    ];
}

