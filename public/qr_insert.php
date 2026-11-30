<?php
/**
 * 4.25.0: QR-Code einfügen (Einfügen › Medien). Erzeugt aus Text/Adresse ein PNG (phpqrcode, Fehlerkorrektur H)
 * und legt es in assets/ der Präsentation ab; der Editor fügt es als normales Bild ein (Vorschau, Export, Präsentation).
 * Rechte wie media_url.php: angemeldet, CSRF, Besitzer oder Bearbeiten.
 */
require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');

function qr_insert_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

$me = Auth::isLoggedIn() ? Auth::currentUser() : null;
if ($me === null) {
    qr_insert_fail(t('fromurl.error_auth'), 401);
}

$raw = file_get_contents('php://input');
$body = [];
if ($raw !== '' && str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $body = json_decode($raw, true) ?? [];
}

$token = $body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
    qr_insert_fail(t('fromurl.error_csrf'), 403);
}

$id = (string)($body['id'] ?? '');
if ($id === '' || Presentation::getMeta($id) === null) {
    qr_insert_fail(t('fromurl.error_not_found'), 404);
}
if (!in_array(Presentation::checkPermission($id, $me['id']), ['owner', 'edit'], true)) {
    qr_insert_fail(t('fromurl.error_edit'), 403);
}

$text = trim((string)($body['text'] ?? ''));
if ($text === '') {
    qr_insert_fail(t('qr.error_empty'));
}
if (strlen($text) > 1200) {
    qr_insert_fail(t('qr.error_too_long'));
}

$uri = RemoteQr::pngDataUri($text);
$png = $uri !== null ? base64_decode(substr($uri, strlen('data:image/png;base64,')), true) : false;
if ($png === false || $png === '') {
    qr_insert_fail(t('qr.error_generic'), 500);
}

$assetsDir = Presentation::dir($id) . '/assets';
if (!is_dir($assetsDir) && !@mkdir($assetsDir, 0770, true)) {
    qr_insert_fail(t('fromurl.error_save'), 500);
}
$filename = 'qr_' . Storage::generateId(6) . '.png';
if (@file_put_contents($assetsDir . '/' . $filename, $png) === false) {
    qr_insert_fail(t('fromurl.error_save'), 500);
}
@chmod($assetsDir . '/' . $filename, 0640);

echo json_encode([
    'ok' => true,
    'url' => 'asset.php?id=' . urlencode($id) . '&file=' . urlencode($filename),
    'filename' => $filename,
]);
