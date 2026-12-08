<?php
declare(strict_types=1);

/**
 * includes/services/email_template.php — one look for every email we send
 * ─────────────────────────────────────────────────────────────────────────────
 * email_layout() builds the HTML and plain-text bodies from a few parts, so
 * codes, alerts and notices all share the same header, card and footer.
 *
 * Email clients ignore <style> blocks and modern CSS, so everything is a
 * table with inline styles. The logo is attached to the message and shown
 * through cid:gp-logo (see send_email()).
 *
 * Parts ($o):
 *   preheader  string   preview line shown next to the subject in the inbox
 *   tone       string   'default' | 'warning' (gold vs red accent)
 *   eyebrow    string   small label above the title, e.g. "Sign-in code"
 *   title      string   heading
 *   name       string   recipient's full name, for "Hi Juan Dela Cruz,"
 *   intro      string[] paragraphs (plain text, escaped here)
 *   code       string   one-time code, shown large
 *   code_note  string   line under the code, e.g. "Expires in 5 minutes"
 *   details    array    label => value rows (plain text)
 *   button     array    ['label' => …, 'url' => …]
 *   outro      string[] paragraphs after the code/details
 *   note       string   boxed safety tip at the bottom
 *
 * Returns ['html' => string, 'text' => string].
 */
function email_layout(array $o): array
{
    $e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    $green  = '#0B3B2A';
    $gold   = '#C9952B';
    $accent = ($o['tone'] ?? 'default') === 'warning' ? '#B42318' : $gold;
    $font   = "font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";
    $text   = [];

    // Full name: first names can be two words ("Vhen Ian").
    $name = trim((string) ($o['name'] ?? ''));

    // ── Body pieces ─────────────────────────────────────────────────────────
    $rows = '';
    if (!empty($o['eyebrow'])) {
        $rows .= '<tr><td style="' . $font . 'font-size:12px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:' . $accent . ';padding:0 0 6px;">' . $e($o['eyebrow']) . '</td></tr>';
    }
    $rows .= '<tr><td style="' . $font . 'font-size:24px;line-height:1.3;font-weight:700;color:' . $green . ';padding:0 0 18px;">' . $e($o['title'] ?? '') . '</td></tr>';
    $text[] = strtoupper((string) ($o['title'] ?? ''));

    $para = static function (string $p) use ($e, $font): string {
        return '<tr><td style="' . $font . 'font-size:15px;line-height:1.6;color:#33413A;padding:0 0 14px;">' . $e($p) . '</td></tr>';
    };
    if ($name !== '') {
        $rows .= $para("Hi {$name},");
        $text[] = "Hi {$name},";
    }
    foreach ((array) ($o['intro'] ?? []) as $p) {
        $rows .= $para($p);
        $text[] = $p;
    }

    if (!empty($o['code'])) {
        $spaced = implode('&nbsp;', str_split($e($o['code'])));
        $rows .= '<tr><td style="padding:8px 0 20px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F7F3E8;border:1px solid #E8DDBF;border-radius:10px;">'
               . '<tr><td align="center" style="padding:22px 16px 6px;font-family:Consolas,\'Courier New\',monospace;font-size:36px;font-weight:700;letter-spacing:6px;color:' . $green . ';">' . $spaced . '</td></tr>'
               . '<tr><td align="center" style="' . $font . 'padding:0 16px 20px;font-size:13px;color:#6B5A2E;">' . $e($o['code_note'] ?? '') . '</td></tr>'
               . '</table></td></tr>';
        $text[] = 'Your code: ' . $o['code'];
        if (!empty($o['code_note'])) { $text[] = $o['code_note']; }
    }

    if (!empty($o['details'])) {
        $cells = '';
        foreach ($o['details'] as $label => $value) {
            $cells .= '<tr>'
                    . '<td valign="top" style="' . $font . 'font-size:13px;color:#6A776F;padding:10px 12px;border-bottom:1px solid #EDF1EE;width:38%;">' . $e($label) . '</td>'
                    . '<td valign="top" style="' . $font . 'font-size:13px;color:#1D2A23;font-weight:600;padding:10px 12px;border-bottom:1px solid #EDF1EE;word-break:break-word;">' . $e($value) . '</td>'
                    . '</tr>';
            $text[] = "{$label}: {$value}";
        }
        $rows .= '<tr><td style="padding:4px 0 20px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E1E8E3;border-radius:10px;border-collapse:separate;">' . $cells . '</table></td></tr>';
    }

    if (!empty($o['button']['url'])) {
        $rows .= '<tr><td style="padding:4px 0 22px;"><table role="presentation" cellpadding="0" cellspacing="0"><tr>'
               // Padding sits on the cell too, so Outlook keeps the button shape.
               . '<td style="background:' . $green . ';border-radius:8px;padding:13px 26px;">'
               . '<a href="' . $e($o['button']['url']) . '" style="' . $font . 'display:inline-block;font-size:15px;font-weight:700;color:#FFFFFF;text-decoration:none;">' . $e($o['button']['label'] ?? 'Open') . '</a>'
               . '</td></tr></table></td></tr>';
        $text[] = ($o['button']['label'] ?? 'Open') . ': ' . $o['button']['url'];
    }

    foreach ((array) ($o['outro'] ?? []) as $p) {
        $rows .= $para($p);
        $text[] = $p;
    }

    if (!empty($o['note'])) {
        $rows .= '<tr><td style="padding:6px 0 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
               . '<td style="' . $font . 'background:#F2F6F3;border-left:3px solid ' . $green . ';border-radius:6px;padding:12px 14px;font-size:13px;line-height:1.5;color:#3E4C44;">' . $e($o['note']) . '</td>'
               . '</tr></table></td></tr>';
        $text[] = $o['note'];
    }

    // ── Page ────────────────────────────────────────────────────────────────
    $preheader = $e($o['preheader'] ?? '');
    $year = date('Y');
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<title>{$e($o['title'] ?? 'GP Collective')}</title>
</head>
<body style="margin:0;padding:0;background:#EEF2EF;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#EEF2EF;">{$preheader}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF2EF;">
  <tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border-radius:14px;overflow:hidden;border:1px solid #DCE4DE;">
      <tr><td align="center" style="background:#FBF8F1;padding:26px 24px 20px;">
        <img src="cid:gp-logo" width="135" height="90" alt="GP Collective" style="display:block;border:0;width:135px;height:90px;">
      </td></tr>
      <tr><td style="height:4px;line-height:4px;font-size:0;background:{$accent};">&nbsp;</td></tr>
      <tr><td style="padding:30px 32px 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">{$rows}</table>
      </td></tr>
      <tr><td style="background:{$green};padding:20px 32px;{$font}font-size:12px;line-height:1.6;color:#C9D6CE;" align="center">
        <span style="color:#E9C46A;font-weight:700;">GP Collective</span> &middot; Merch &amp; Essentials<br>
        Caraga State University &middot; Main &amp; Cabadbaran Campuses<br>
        <span style="color:#8FA79A;">This is an automatic message. Please don't reply. &copy; {$year}</span>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;

    $text[] = "—\nGP Collective · Caraga State University\nThis is an automatic message. Please don't reply.";
    return ['html' => $html, 'text' => implode("\n\n", $text)];
}
