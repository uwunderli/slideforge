<?php
/**
 * Kalender-Objekt (4.13): SVG eines gespeicherten Kalender-Objekts, für das Nachladen im Takt in Präsentation, Zuschauer-Ansicht,
 * Abspielen und Vorschau. Rechte wie asset.php: Anzeige-Gerät dieser Präsentation oder angemeldet mit Leserecht.
 * GET ?id=<Präsentation>&obj=<Objekt-ID> → image/svg+xml. Daten aus dem Zwischenspeicher (5 min), sonst frisch; Quelle weg → letzter Stand.
 */
require __DIR__ . '/../config.php';

$id = (string)($_GET['id'] ?? '');
$objId = (string)($_GET['obj'] ?? '');

if (!Presentation::exists($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $objId) !== 1) {
    http_response_code(404);
    exit;
}

$allowed = Geraete::darf($id);
if (!$allowed && Auth::isLoggedIn()) {
    $me = Auth::currentUser();
    if ($me && Presentation::canView($id, $me['id'])) {
        $allowed = true;
    }
}
if (!$allowed) {
    http_response_code(403);
    exit;
}

$obj = KalenderRenderer::finden(Presentation::getSlides($id), $objId);
if ($obj === null) {
    http_response_code(404);
    exit;
}

$d = KalenderRenderer::daten($obj, true);
$body = KalenderRenderer::svg($d['k'], $d['eintraege'], (float)($obj['w'] ?? 800), (float)($obj['h'] ?? 400), $d['monat']);

header('Content-Type: image/svg+xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox");
header('Cache-Control: private, no-store');
echo $body;
