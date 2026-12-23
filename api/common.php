<?php
/**
 * Gemeinsame Hilfsfunktionen für die Helferplanungs-API.
 * Wird von index.php eingebunden, nicht direkt aufgerufen.
 */

declare(strict_types=1);

function helfer_config(): array {
  static $config = null;
  if ($config === null) {
    // HELFER_CONFIG_PATH erlaubt automatisierte Tests mit einer eigenen
    // Konfiguration, ohne die normale config.php anzufassen. Im normalen
    // Betrieb ist diese Umgebungsvariable nicht gesetzt.
    $path = getenv('HELFER_CONFIG_PATH') ?: (__DIR__ . '/config.php');
    if (!file_exists($path)) {
      helfer_fail('Server ist noch nicht eingerichtet (api/config.php fehlt). Siehe README.', 500);
    }
    $config = require $path;
  }
  return $config;
}

function helfer_db(): PDO {
  static $pdo = null;
  if ($pdo === null) {
    $cfg = helfer_config();
    $dsn = 'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4';
    try {
      $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
      ]);
    } catch (PDOException $e) {
      helfer_fail('Datenbankverbindung fehlgeschlagen. Zugangsdaten in api/config.php prüfen.', 500);
    }
  }
  return $pdo;
}

function helfer_start_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}

function helfer_is_admin(): bool {
  helfer_start_session();
  return !empty($_SESSION['helfer_admin']);
}

function helfer_require_admin(): void {
  if (!helfer_is_admin()) {
    helfer_fail('Kein Admin-Zugriff. Bitte zuerst anmelden.', 401);
  }
}

function helfer_json_ok($data = null): void {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
  exit;
}

function helfer_fail(string $message, int $httpCode = 400): void {
  http_response_code($httpCode);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
  exit;
}

function helfer_read_json_body(): array {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw ?: '', true);
  return is_array($data) ? $data : [];
}

function helfer_gen_id(): string {
  return bin2hex(random_bytes(16));
}

function helfer_gen_token(): string {
  return bin2hex(random_bytes(24));
}

function helfer_now(): string {
  return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
}

/** Normalisiert/validiert die vom Client gesendeten Schichten. */
function helfer_normalize_shifts($rawShifts): array {
  if (!is_array($rawShifts)) return [];
  $out = [];
  foreach ($rawShifts as $s) {
    if (!is_array($s)) continue;
    $title = trim((string)($s['title'] ?? ''));
    if ($title === '') continue;
    $out[] = [
      'id' => (isset($s['id']) && is_string($s['id']) && $s['id'] !== '') ? $s['id'] : helfer_gen_id(),
      'title' => $title,
      'date' => (string)($s['date'] ?? ''),
      'timeFrom' => (string)($s['timeFrom'] ?? ''),
      'timeTo' => (string)($s['timeTo'] ?? ''),
      'location' => (string)($s['location'] ?? ''),
      'neededHelpers' => max(1, (int)($s['neededHelpers'] ?? 1)),
      'notes' => (string)($s['notes'] ?? ''),
    ];
  }
  return $out;
}

function helfer_event_row_to_array(array $row): array {
  return [
    'eventId' => $row['id'],
    'title' => $row['title'],
    'description' => $row['description'] ?? '',
    'location' => $row['location'] ?? '',
    'shifts' => json_decode($row['shifts_json'], true) ?: [],
    'active' => ((int)$row['active']) === 1,
    'createdAt' => $row['created_at'],
    'updatedAt' => $row['updated_at'],
  ];
}

/**
 * Sendet eine Bestätigungs-E-Mail an den Helfer nach erfolgreicher Zusage.
 * Schlägt sie fehl, wird das still ignoriert – die Zusage ist bereits gespeichert.
 */
function helfer_send_confirmation_email(
  string $toEmail,
  string $toName,
  array  $event,
  array  $answers,
  string $personalLink
): void {
  if ($toEmail === '' || filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) return;

  $cfg      = helfer_config();
  $from     = $cfg['mail_from']      ?? 'helferplanung@feuerwehr-lorsbach.de';
  $fromName = $cfg['mail_from_name'] ?? 'Feuerwehr Lorsbach – Helferplanung';
  $subject  = '=?UTF-8?B?' . base64_encode('Bestätigung: Deine Zusage für „' . $event['title'] . '"') . '?=';

  // Schichten filtern: nur Ja/Vielleicht, sortiert nach Datum+Uhrzeit
  $myShifts = array_filter($event['shifts'], fn($s) => ($answers[$s['id']] ?? 'no') !== 'no');
  usort($myShifts, fn($a, $b) => strcmp(($a['date'] . $a['timeFrom']), ($b['date'] . $b['timeFrom'])));

  // ---- Plain-Text ----
  $txt  = "Hallo {$toName},\n\n";
  $txt .= "vielen Dank für deine Zusage zur Helferplanung!\n\n";
  $txt .= "Veranstaltung: {$event['title']}\n";
  if (!empty($event['location'])) $txt .= "Ort: {$event['location']}\n";
  $txt .= "\nDeine Schichten:\n";
  if ($myShifts) {
    foreach ($myShifts as $s) {
      $status = ($answers[$s['id']] ?? 'no') === 'maybe' ? ' (vielleicht)' : '';
      $time   = !empty($s['timeFrom']) ? " · {$s['timeFrom']}" . (!empty($s['timeTo']) ? "–{$s['timeTo']}" : '') : '';
      $date   = !empty($s['date']) ? date('d.m.Y', strtotime($s['date'])) : '';
      $txt   .= "  • {$s['title']} – {$date}{$time}{$status}\n";
    }
  } else {
    $txt .= "  (Keine Schicht ausgewählt – alle als „Nein" gewertet)\n";
  }
  $txt .= "\nDein persönlicher Link zum späteren Ändern deiner Zusage:\n{$personalLink}\n";
  $txt .= "\nBitte bewahre diesen Link auf.\n\n";
  $txt .= "Viele Grüße\n{$fromName}\n";

  // ---- HTML ----
  $shiftRows = '';
  if ($myShifts) {
    foreach ($myShifts as $s) {
      $status = ($answers[$s['id']] ?? 'no') === 'maybe'
        ? '<span style="color:#b45309;">? Vielleicht</span>'
        : '<span style="color:#15803d;">✓ Ja</span>';
      $date   = !empty($s['date']) ? date('d.m.Y', strtotime($s['date'])) : '';
      $time   = !empty($s['timeFrom']) ? " · {$s['timeFrom']}" . (!empty($s['timeTo']) ? "–{$s['timeTo']}" : '') : '';
      $shiftRows .= "<tr><td style='padding:8px 12px;border-bottom:1px solid #e5e7eb;'>"
        . htmlspecialchars($s['title']) . "</td>"
        . "<td style='padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4a4a7a;'>{$date}{$time}</td>"
        . "<td style='padding:8px 12px;border-bottom:1px solid #e5e7eb;'>{$status}</td></tr>";
    }
  } else {
    $shiftRows = "<tr><td colspan='3' style='padding:8px 12px;color:#9ca3af;'>Keine Schicht ausgewählt</td></tr>";
  }

  $titleHtml    = htmlspecialchars($event['title']);
  $locationHtml = !empty($event['location']) ? '<p style="margin:4px 0 0;color:#4a4a7a;font-size:14px;">📍 ' . htmlspecialchars($event['location']) . '</p>' : '';
  $linkHtml     = htmlspecialchars($personalLink);
  $toNameHtml   = htmlspecialchars($toName);
  $fromNameHtml = htmlspecialchars($fromName);

  $html = <<<HTML
<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f3f2ee;font-family:'Segoe UI',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f2ee;padding:32px 16px;">
<tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">
  <tr><td style="background:#090947;padding:24px 32px;">
    <p style="margin:0;color:#ffd700;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">Feuerwehr Lorsbach</p>
    <h1 style="margin:4px 0 0;color:#fff;font-size:22px;font-weight:700;">Deine Zusage ist gespeichert ✓</h1>
  </td></tr>
  <tr><td style="padding:28px 32px;">
    <p style="margin:0 0 20px;font-size:16px;color:#111;">Hallo {$toNameHtml},</p>
    <p style="margin:0 0 20px;color:#374151;">vielen Dank für deine Zusage! Hier ist eine Übersicht deiner eingetragenen Schichten.</p>
    <div style="background:#f3f2ee;border-radius:8px;padding:16px 20px;margin-bottom:20px;">
      <p style="margin:0;font-size:17px;font-weight:700;color:#090947;">{$titleHtml}</p>
      {$locationHtml}
    </div>
    <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;font-size:14px;">
      <thead><tr style="background:#090947;color:#fff;">
        <th style="padding:10px 12px;text-align:left;">Schicht</th>
        <th style="padding:10px 12px;text-align:left;">Datum &amp; Zeit</th>
        <th style="padding:10px 12px;text-align:left;">Status</th>
      </tr></thead>
      <tbody>{$shiftRows}</tbody>
    </table>
    <div style="margin:24px 0;padding:16px 20px;background:#e9e9f6;border-radius:8px;">
      <p style="margin:0 0 8px;font-size:13px;color:#4a4a7a;font-weight:700;">🔗 Dein persönlicher Link zum Ändern</p>
      <a href="{$linkHtml}" style="color:#111184;word-break:break-all;font-size:13px;">{$linkHtml}</a>
      <p style="margin:8px 0 0;font-size:12px;color:#6b7280;">Bitte bewahre diesen Link auf, um deine Zusage später von einem anderen Gerät ändern zu können.</p>
    </div>
    <p style="margin:0;color:#9ca3af;font-size:12px;">Diese E-Mail wurde automatisch durch die Helferplanungs-App der {$fromNameHtml} versandt.</p>
  </td></tr>
</table>
</td></tr></table>
</body></html>
HTML;

  $boundary = '==_' . md5(uniqid('', true));
  $headers  = implode("\r\n", [
    'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <{$from}>",
    'Reply-To: ' . $from,
    'MIME-Version: 1.0',
    'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    'X-Mailer: HelferplanungPHP/1.0',
  ]);

  $body = "--{$boundary}\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($txt))
    . "--{$boundary}\r\n"
    . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($html))
    . "--{$boundary}--";

  @mail($toEmail, $subject, $body, $headers);
}

function helfer_response_row_to_array(array $row): array {
  return [
    'responseId' => $row['id'],
    'eventId'    => $row['event_id'],
    'realName'   => $row['real_name'] ?? $row['name'] ?? '', // Klarname (nur für Admins)
    'name'       => $row['name'] ?? '',                      // Anzeigename (Nickname)
    'phone'      => $row['phone'] ?? '',                     // nur für Admins
    'email'      => $row['email'] ?? '',                     // nur für Admins
    'comment'    => $row['comment'] ?? '',
    'answers'    => json_decode($row['answers_json'], true) ?: [],
    'createdAt'  => $row['created_at'],
    'updatedAt'  => $row['updated_at'],
    // editToken wird absichtlich NICHT zurückgegeben, wenn Rückmeldungen
    // gemeinsam mit anderen Helfern gelesen werden (siehe index.php) - nur
    // beim eigenen Absenden kennt der Client sein Token.
  ];
}
