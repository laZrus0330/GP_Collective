<?php
declare(strict_types=1);

/**
 * captcha.php — Self-Hosted Challenge CAPTCHA Generator
 * ─────────────────────────────────────────────────────────────────────────────
 * Emits a dynamic, noisy, anti-caching security image built using native
 * PHP GD (no third-party dependencies or external API calls).
 * Saves the challenge code into $_SESSION['captcha_code'].
 */

require_once __DIR__ . '/includes/core/security.php';

secure_session_start();
send_no_cache_headers();

// ── 1. Generate Random Alphanumeric Challenge Code ───────────────────────────
// Excludes ambiguous characters (0, O, 1, I, L)
$charset = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
$length  = 5;
$code    = '';
$maxIdx  = strlen($charset) - 1;

for ($i = 0; $i < $length; $i++) {
    $code .= $charset[random_int(0, $maxIdx)];
}

// Persist uppercase code in session for single-use verification
$_SESSION['captcha_code'] = $code;

// ── 2. Render Image Using PHP GD (Native XAMPP) ──────────────────────────────
$width  = 150;
$height = 46;

if (extension_loaded('gd')) {
    $img = imagecreatetruecolor($width, $height);

    // Color definitions (Caraga State University collegiate palette)
    $bg      = imagecolorallocate($img, 246, 248, 245); // #F6F8F5
    $emerald = imagecolorallocate($img, 23, 107, 69);   // #176B45
    $gold    = imagecolorallocate($img, 217, 165, 46);  // #D9A52E
    $slate   = imagecolorallocate($img, 100, 115, 106); // #64736A
    $border  = imagecolorallocate($img, 223, 231, 224); // #DFE7E0

    // Fill background
    imagefill($img, 0, 0, $bg);
    imagerectangle($img, 0, 0, $width - 1, $height - 1, $border);

    // Random line noise
    for ($i = 0; $i < 6; $i++) {
        $lineColor = ($i % 2 === 0) ? $emerald : $gold;
        imageline(
            $img,
            random_int(0, $width),
            random_int(0, $height),
            random_int(0, $width),
            random_int(0, $height),
            $lineColor
        );
    }

    // Random pixel / dot noise
    for ($i = 0; $i < 200; $i++) {
        $dotColor = ($i % 3 === 0) ? $emerald : (($i % 2 === 0) ? $gold : $slate);
        imagesetpixel($img, random_int(0, $width), random_int(0, $height), $dotColor);
    }

    // Render each character with vertical jitter
    $font = 5; // Built-in Latin font size 5 (largest built-in bitmap font)
    $charWidth = imagefontwidth($font);
    $charHeight = imagefontheight($font);
    $startX = 22;

    for ($i = 0; $i < $length; $i++) {
        $char = $code[$i];
        $x = $startX + ($i * 24);
        $y = random_int(12, 18);
        $charColor = ($i % 2 === 0) ? $emerald : imagecolorallocate($img, 11, 61, 46);

        // Draw shadow/thickness
        imagestring($img, $font, $x + 1, $y + 1, $char, $slate);
        imagestring($img, $font, $x, $y, $char, $charColor);
    }

    header('Content-Type: image/png');
    imagepng($img);
    imagedestroy($img);
    exit();
}

// ── 3. High-Fidelity SVG Fallback (If GD is disabled) ─────────────────────────
header('Content-Type: image/svg+xml');
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
$svg .= '<rect width="100%" height="100%" fill="#F6F8F5" stroke="#DFE7E0" stroke-width="1"/>';

// SVG lines
for ($i = 0; $i < 5; $i++) {
    $stroke = ($i % 2 === 0) ? '#176B45' : '#D9A52E';
    $svg .= '<line x1="' . random_int(0, $width) . '" y1="' . random_int(0, $height) . '" x2="' . random_int(0, $width) . '" y2="' . random_int(0, $height) . '" stroke="' . $stroke . '" stroke-width="1.5" opacity="0.4"/>';
}

// SVG text
$svg .= '<text x="50%" y="60%" font-family="Courier New, monospace" font-size="24" font-weight="bold" fill="#09271D" letter-spacing="8" text-anchor="middle" dominant-baseline="middle">' . htmlspecialchars($code) . '</text>';
$svg .= '</svg>';

echo $svg;
exit();

