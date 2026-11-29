<?php
declare(strict_types=1);

/**
 * Datenfeld-Haken für andere Apps (SignForge G5, 4.15.0): Zeilen eines Datenfelds aus seinen Einstellungen.
 * Nur signierter AppCall (`X-App-Sig`, wie hooks/render.php), kein Browser. Die Person nennt die aufrufende App im **signierten**
 * Pfad (`_ap`, `HubApp::call(..., $person)`); mit ihr holt SlideForge Termine/Geburtstage per AppCall bei OfficeForge (OF entscheidet
 * die Rechte). Wetter von Open-Meteo, Uhr/Datum vom Server. Ohne Person: Termine/Geburtstage → fehler, Rest geht.
 *
 * POST {"df": {quelle, termine, geburtstage, uhr, datum, wetter, leerText, takt}}   — wie das Feld `df` am Objekt in der .cfs;
 *      serverseitig normalisiert und begrenzt (Datenfeld::normalize: höchstens 30 Kalender/Bücher, 30 Termine, Koordinaten geprüft).
 * Antwort 200 {ok:true, zeilen:[Text …], fehler:bool, fehlerText:string}; 400 bad_request, 401 unauthorized, 405, 413 too_large.
 * Quelle «termin» (4.16.0): immer zeilen:[] — den Termin kennt nur der Gastgeber; er antwortet dem Gerät selbst mit {termin, fehler}
 * (Vertrag in Datenfeld::runtimeJs), das Gerät formatiert nach Vorlage und Wörtern.
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SF_DATENFELD_MAX = 65536;

$fail = static function (int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
};

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    $fail(405, 'method_not_allowed');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > SF_DATENFELD_MAX) {
    $fail(413, 'too_large');
}
$raw = (string)file_get_contents('php://input', false, null, 0, SF_DATENFELD_MAX + 1);
if (strlen($raw) > SF_DATENFELD_MAX) {
    $fail(413, 'too_large');
}
$headers = array_change_key_case(function_exists('getallheaders') ? (array)getallheaders() : [], CASE_LOWER);
$path = HubApp::hookPath();
$r = $path === '' || !isset($headers['x-app-sig']) ? ['ok' => false] : HubApp::receive($headers, 'POST', $path, $raw);
if (empty($r['ok']) || (string)($r['caller'] ?? '') === '') {
    $fail(401, 'unauthorized');
}

$in = json_decode($raw, true);
if (!is_array($in) || !is_array($in['df'] ?? null)) {
    $fail(400, 'bad_request');
}

$d = Datenfeld::daten(Datenfeld::normalize($in['df']), (string)($r['person'] ?? ''), true);
echo json_encode([
    'ok' => true,
    'zeilen' => $d['zeilen'],
    'fehler' => $d['fehler'] !== '',
    'fehlerText' => Datenfeld::fehlerText($d['fehler']),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
