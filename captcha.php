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
$width  = 200;
$height = 60;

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

    // Characters, with vertical jitter. GD's largest built-in font is only
    // 9×15 px, so each character is drawn at that size on a small tile and
    // copied in at twice the size (crisp, no blur). Drawn before the noise,
    // so the noise also crosses the characters.
    $font  = 5;
    $scale = 2;
    $tileW = imagefontwidth($font) + 1;   // +1 for the shadow offset
    $tileH = imagefontheight($font) + 1;
    $step  = 30;                          // distance between characters
    $startX = intdiv($width - (($length - 1) * $step + $tileW * $scale), 2);

    for ($i = 0; $i < $length; $i++) {
        $tile = imagecreatetruecolor($tileW, $tileH);
        $tileBg = imagecolorallocate($tile, 246, 248, 245);
        imagefill($tile, 0, 0, $tileBg);
        $charColor = ($i % 2 === 0)
            ? imagecolorallocate($tile, 23, 107, 69)
            : imagecolorallocate($tile, 11, 61, 46);

        // Shadow for thickness, then the character
        imagestring($tile, $font, 1, 1, $code[$i], imagecolorallocate($tile, 100, 115, 106));
        imagestring($tile, $font, 0, 0, $code[$i], $charColor);

        $x = $startX + ($i * $step);
        $y = random_int(8, $height - $tileH * $scale - 8);
        imagecopyresized($img, $tile, $x, $y, 0, 0, $tileW * $scale, $tileH * $scale, $tileW, $tileH);
        imagedestroy($tile);
    }

    imagerectangle($img, 0, 0, $width - 1, $height - 1, $border);

    // Random line noise
    for ($i = 0; $i < 7; $i++) {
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
    for ($i = 0; $i < 350; $i++) {
        $dotColor = ($i % 3 === 0) ? $emerald : (($i % 2 === 0) ? $gold : $slate);
        imagesetpixel($img, random_int(0, $width), random_int(0, $height), $dotColor);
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
$svg .= '<text x="50%" y="60%" font-family="Courier New, monospace" font-size="32" font-weight="bold" fill="#09271D" letter-spacing="10" text-anchor="middle" dominant-baseline="middle">' . htmlspecialchars($code) . '</text>';
$svg .= '</svg>';

echo $svg;
exit();

