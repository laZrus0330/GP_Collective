<?php
declare(strict_types=1);

/**
 * includes/services/crypto.php — AES-256-GCM Sensitive Data Encryption
 * ──────────────────────────────────────────────────────────────────────
 * Provides symmetric encryption for PII fields (phone, address) stored
 * in the database.  Uses AES-256-GCM (authenticated encryption) so that
 * any tampering of ciphertext or IV is detected via the authentication tag.
 *
 * Constants required (from config/security_config.php via credentials file):
 *   AES_256_KEY   — 32-byte binary key (64-hex-char string, decoded at use)
 *   HMAC_SEARCH_KEY — 32-byte binary key for HMAC blind-index (same encoding)
 *
 * All functions are pure and stateless; they do not touch the database.
 */

require_once __DIR__ . '/../../config/security_config.php';

// ─── Internal helpers ────────────────────────────────────────────────────────

/**
 * Retrieve the 32-byte AES key from security_config.php.
 * Supports both 32 raw bytes (as bound in security_config.php)
 * or a 64-character hexadecimal representation.
 *
 * @throws RuntimeException if AES_MASTER_KEY is not defined or wrong length.
 * @return string 32 raw bytes
 */
function _crypto_aes_key(): string
{
    if (!defined('AES_MASTER_KEY')) {
        throw new RuntimeException('[crypto] AES_MASTER_KEY constant is not defined.');
    }
    $val = AES_MASTER_KEY;
    if (strlen($val) === 32) {
        return $val;
    }
    if (strlen($val) === 64 && ctype_xdigit($val)) {
        $bin = hex2bin($val);
        if ($bin !== false && strlen($bin) === 32) {
            return $bin;
        }
    }
    throw new RuntimeException('[crypto] AES_MASTER_KEY must be 32 raw bytes or a 64-character hex string.');
}

/**
 * Retrieve the 32-byte HMAC search key from security_config.php.
 * Supports both 32 raw bytes or a 64-character hexadecimal representation.
 *
 * @throws RuntimeException if HMAC_SEARCH_KEY is not defined or wrong length.
 * @return string 32 raw bytes
 */
function _crypto_hmac_key(): string
{
    if (!defined('HMAC_SEARCH_KEY')) {
        throw new RuntimeException('[crypto] HMAC_SEARCH_KEY constant is not defined.');
    }
    $val = HMAC_SEARCH_KEY;
    if (strlen($val) === 32) {
        return $val;
    }
    if (strlen($val) === 64 && ctype_xdigit($val)) {
        $bin = hex2bin($val);
        if ($bin !== false && strlen($bin) === 32) {
            return $bin;
        }
    }
    throw new RuntimeException('[crypto] HMAC_SEARCH_KEY must be 32 raw bytes or a 64-character hex string.');
}

// ─── Public API ──────────────────────────────────────────────────────────────

/**
 * Encrypt a plaintext string using AES-256-GCM.
 *
 * Returns an associative array with three base64url-encoded strings:
 *   'ciphertext' — the encrypted data
 *   'iv'         — the 12-byte GCM nonce (randomly generated per call)
 *   'tag'        — the 16-byte GCM authentication tag
 *
 * @param  string $plaintext  UTF-8 plaintext to encrypt (may be empty string).
 * @return array{ciphertext: string, iv: string, tag: string}
 * @throws RuntimeException on key or OpenSSL failure.
 */
function encrypt_sensitive_data(string $plaintext): array
{
    $key = _crypto_aes_key();
    $iv  = random_bytes(12);   // GCM recommended nonce length
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',  // additional data (AAD) — not used
        16   // tag length in bytes
    );

    if ($ciphertext === false) {
        throw new RuntimeException('[crypto] openssl_encrypt failed: ' . openssl_error_string());
    }

    return [
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
    ];
}

/**
 * Decrypt a ciphertext encrypted by encrypt_sensitive_data().
 *
 * @param  string $ciphertext Base64-encoded ciphertext.
 * @param  string $iv         Base64-encoded 12-byte nonce.
 * @param  string $tag        Base64-encoded 16-byte authentication tag.
 * @return string|false       Decrypted plaintext, or false if authentication fails.
 */
function decrypt_sensitive_data(string $ciphertext, string $iv, string $tag): string|false
{
    $key = _crypto_aes_key();

    $ct  = base64_decode($ciphertext, true);
    $iv_raw  = base64_decode($iv, true);
    $tag_raw = base64_decode($tag, true);

    if ($ct === false || $iv_raw === false || $tag_raw === false) {
        return false;
    }

    $plaintext = openssl_decrypt(
        $ct,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv_raw,
        $tag_raw
    );

    // openssl_decrypt returns false on authentication failure (tag mismatch)
    return $plaintext;
}

/**
 * Normalize a Philippine mobile phone number to the canonical 11-digit
 * 09XXXXXXXXX format used as the plaintext before encryption / indexing.
 *
 * Accepts:
 *   09171234567   → 09171234567  (already canonical)
 *   639171234567  → 09171234567  (country-code prefix)
 *   +639171234567 → 09171234567  (international with +)
 *   (0917)123-4567 → 09171234567 (formatted)
 *
 * Returns the normalized string, or false if the number cannot be recognized
 * as a valid Philippine mobile number.
 *
 * @param  string $phone Raw phone input.
 * @return string|false  Normalized 11-digit string or false on failure.
 */
function normalize_phone(string $phone): string|false
{
    // Strip everything except digits
    $digits = preg_replace('/\D/', '', $phone);

    if ($digits === null) {
        return false;
    }

    // Country code forms: 63XXXXXXXXXX (12 digits) → 09XXXXXXXXXX
    if (strlen($digits) === 12 && str_starts_with($digits, '63')) {
        $digits = '0' . substr($digits, 2);
    }

    // Must now be exactly 11 digits starting with 09
    if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
        return $digits;
    }

    return false;
}

/**
 * Compute the HMAC-SHA256 blind index for a normalized phone number.
 *
 * Use this value to populate the `phone_bindex` column so the database can
 * perform exact-match lookups without decrypting every row.
 *
 * @param  string $normalized_phone  Output of normalize_phone() — must not be false.
 * @return string                    64-character lowercase hex digest.
 */
function phone_blind_index(string $normalized_phone): string
{
    return hash_hmac('sha256', $normalized_phone, _crypto_hmac_key());
}
