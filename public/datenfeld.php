<?php
declare(strict_types=1);

/**
 * Datenfeld (4.15.0): Zeilen eines gespeicherten Datenfelds für das Nachladen im Takt — SignForge-Player, Präsentation, Vorschau.
 *
 * Ohne Anmeldung, aber kein offener Abfrage-Endpunkt: GET ?k=<40 hex>. `k` entsteht nur auf dem Server (Datenfeld::schluessel, HMAC
 * mit dem Geheimnis dieser App über den Stempel des Objekts), wenn ein gültig gestempeltes Datenfeld gezeichnet wird. Quelle,
 * Einstellungen und Person stehen im Eintrag auf dem Server, die Anfrage kann nichts davon wählen. Die Daten holt der Server mit den
 * Rechten der Person, die die Daten-Einstellungen gesetzt hat (OfficeForge prüft), bzw. von Open-Meteo; Zwischenspeicher 5/60/30 min.
 * Antwort 200 {ok, zeilen: [Text …], fehler: bool}; unbekanntes k → 404.
 */
require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$e = Datenfeld::eintrag((string)($_GET['k'] ?? ''));
if ($e === null) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'not_found']);
    exit;
}

$d = Datenfeld::daten($e['df'], $e['person'], true);
echo json_encode(['ok' => true, 'zeilen' => $d['zeilen'], 'fehler' => $d['fehler'] !== ''], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
