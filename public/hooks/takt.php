<?php
declare(strict_types=1);

/**
 * Takt des Hubs (Job `slideforge.aufraeumen` in der Cronverwaltung, kein eigener Cron): entfernt Arbeitskopien, die seit
 * 14 Tagen niemand geöffnet hat (Ungespeichertes erst nach 28 Tagen), und alte Zwischendateien. POST, nur mit der Signatur
 * des Hub-Systembenutzers. 4.21.0: zugleich Glied der Haken-Kette «Hintergrund-Video vorbereiten» (Vorbereiten::schritt).
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}
$raw = (string)file_get_contents('php://input', false, null, 0, 4097);
$headers = array_change_key_case(function_exists('getallheaders') ? (array)getallheaders() : [], CASE_LOWER);
$path = HubApp::hookPath();
$r = strlen($raw) > 4096 || $path === '' || !isset($headers['x-app-sig']) ? ['ok' => false] : HubApp::receive($headers, 'POST', $path, $raw);
if (empty($r['ok']) || ($r['caller'] ?? '') !== '__system__') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}
ignore_user_abort(true);
@set_time_limit(600);
/* 4.21.0 Haken-Kette (Vorbereiten::anstossen): Aufruf aus der Kette und Aufräumen lief in den letzten 20 h → nur ein Schritt
   «Hintergrund-Video vorbereiten» (Ergebnis übernehmen, nächsten Arbeiter starten), kein Aufräumen. */
$voll = Vorbereiten::dir() . '/.takt-voll';
if (Vorbereiten::kette() && is_file($voll) && (int)@filemtime($voll) > time() - 72000) {
    echo json_encode(['ok' => true, 'kette' => true, 'vorbereiten' => Vorbereiten::schritt()]);
    exit;
}
$nav = ['action' => 'error'];
try {
    $nav = SettingsNav::syncIfChanged(true); // Einstellungs-Unterpunkte beim Hub melden, einmal am Tag (3.9.3)
} catch (Throwable) {
}
$aufgeraeumt = Workspace::cleanup(14);
try {
    BackgroundJob::aufraeumen();            // 4.47.0: fertige Export-/Import-Ablagen nach 2 Tagen
    BackgroundJob::alteAblageAufraeumen();  // 4.47.0: frühere Ablage data/jobs/ (eigene Warteschlange) wird nicht weitergeführt
} catch (Throwable) {
}
@touch($voll);
$vb = ['uebernommen' => 0, 'gestartet' => 0, 'offen' => 0];
try {
    $vb = Vorbereiten::schritt();   // 4.21.0: Rückfall, falls ein Anstoss verloren ging
} catch (Throwable) {
}
echo json_encode(['ok' => true, 'settingsNav' => $nav['action'], 'vorbereiten' => $vb] + $aufgeraeumt);
