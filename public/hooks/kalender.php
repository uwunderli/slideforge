<?php
declare(strict_types=1);

/**
 * Kalender-Haken für andere Apps (SignForge, 4.41.0): SVG eines Kalender-Objekts, damit es im Takt wirklich neu lädt.
 * Gleicher Vertrag wie hooks/datenfeld.php: nur signierter AppCall (`X-App-Sig`), kein Browser, keine SF-Anmeldung. Die Person nennt
 * die aufrufende App im signierten Pfad (`_ap`); die Quellen (iCal, OF-Kalender über den Systembenutzer von OF) hängen wie bei
 * kalender.php nicht von ihr ab, sie wird nicht für Rechte benutzt, die Rechte am Objekt prüft die aufrufende App (liest es mit
 * den Rechten von «von» der Folie aus der .cfs).
 *
 * POST {"kalender": {Objekt wie in der .cfs: type, id, w, h, Einstellungen}}   (normalisiert und begrenzt: KalenderRenderer::normalize)
 * Antwort 200 {ok:true, svg:"<svg …>", stand:int, fehler:bool, fehlerText:string}; 400 bad_request, 401 unauthorized, 405, 413 too_large.
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SF_KALENDER_MAX = 65536;

$fail = static function (int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
};

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    $fail(405, 'method_not_allowed');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > SF_KALENDER_MAX) {
    $fail(413, 'too_large');
}
$raw = (string)file_get_contents('php://input', false, null, 0, SF_KALENDER_MAX + 1);
if (strlen($raw) > SF_KALENDER_MAX) {
    $fail(413, 'too_large');
}
$headers = array_change_key_case(function_exists('getallheaders') ? (array)getallheaders() : [], CASE_LOWER);
$path = HubApp::hookPath();
$r = $path === '' || !isset($headers['x-app-sig']) ? ['ok' => false] : HubApp::receive($headers, 'POST', $path, $raw);
if (empty($r['ok']) || (string)($r['caller'] ?? '') === '') {
    $fail(401, 'unauthorized');
}

$in = json_decode($raw, true);
if (!is_array($in) || !is_array($in['kalender'] ?? null) || (string)($in['kalender']['type'] ?? '') !== 'kalender') {
    $fail(400, 'bad_request');
}
$obj = $in['kalender'];
$w = max(50.0, min(4000.0, (float)($obj['w'] ?? 800)));
$h = max(50.0, min(4000.0, (float)($obj['h'] ?? 400)));

try {
    $d = KalenderRenderer::daten($obj, true);
    $svg = KalenderRenderer::svg($d['k'], $d['eintraege'], $w, $h, $d['monat']);
} catch (Throwable $e) {
    HubApp::log('kalender.haken_fehler', ['fehler' => $e->getMessage()], 'error');
    $fail(500, 'render_failed');
}
echo json_encode([
    'ok' => true,
    'svg' => $svg,
    'stand' => (int)$d['stand'],
    'fehler' => (string)$d['fehler'] !== '',
    'fehlerText' => (string)$d['fehler'] === '' ? '' : KalenderQuelle::fehlerText((string)$d['fehler']),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
