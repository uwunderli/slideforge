<?php
/**
 * Termin-Marken des Dynamischen Textfelds (4.66.0): nächster Termin aus dem Kalender der Folie (Reiter SignForge › Termine,
 * `anzeige.termin`: Kalender + Muster). Rechte wie kalender.php: Anzeige-Gerät dieser Präsentation oder angemeldet mit Leserecht.
 * GET ?id=<Präsentation>&obj=<Objekt-ID> → {termin:{titel,beginn,ende,ort,ganztag}|null, fehler:bool}
 */
require __DIR__ . '/../config.php';

$id = (string)($_GET['id'] ?? '');
$objId = (string)($_GET['obj'] ?? '');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

if (!Presentation::exists($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $objId) !== 1) {
    http_response_code(404);
    echo '{"termin":null,"fehler":true}';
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
    echo '{"termin":null,"fehler":true}';
    exit;
}

$t = DynText::folienTermin(Presentation::getSlides($id), $objId);
if ($t === null) {
    echo '{"termin":null,"fehler":false}';   // Folie hat keine Termin-Bedingung: Marke bleibt leer
    exit;
}
try {
    $meta = Presentation::getMeta($id);
    $x = DynText::naechster($t, (string)($meta['owner_id'] ?? ''));
} catch (Throwable) {
    echo '{"termin":null,"fehler":true}';
    exit;
}
echo json_encode(['termin' => $x, 'fehler' => false], JSON_UNESCAPED_UNICODE);
