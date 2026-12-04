<?php
declare(strict_types=1);

/**
 * Live-Haken für SignForge (4.27.0, «SlideForge live auf SignForge-Bildschirme», Plan _berichte/signage/plan-sf-live-bildschirme-2026-11-30.md).
 * Signierter AppCall (`X-App-Sig`) wie hooks/render.php, ohne Person: SignForge prüft selbst, ob die Leader-Person auf dem Ablauf
 * mit dem Baustein mindestens «Bearbeiten» hat (SgRights), und gibt die Präsentation erst dann auf ein Gerät.
 *
 * POST {"op":"status"}            → {ok, laufend:[{id, titel, person, bildschirme, seit, auto}]}  (nur Present-Heartbeat ≤ 30 s)
 * POST {"op":"auto","id","start"} → {ok, bildschirme}  (läuft und auto ≠ start: an, seit = jetzt, auto = start)
 * POST {"op":"ticket","id","geraet"} → {ok, url}  (nur wenn läuft und «Bildschirme» an; Einmal-Ticket 120 s, an id gebunden)
 * Fehler: 400 bad_request, 401 unauthorized, 404 not_found, 405, 409 nicht_live, 413 too_large, 500 ticket.
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SF_LIVE_HOOK_MAX = 64 * 1024;

$fail = static function (int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
};

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    $fail(405, 'method_not_allowed');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > SF_LIVE_HOOK_MAX) {
    $fail(413, 'too_large');
}
$raw = (string)file_get_contents('php://input', false, null, 0, SF_LIVE_HOOK_MAX + 1);
if (strlen($raw) > SF_LIVE_HOOK_MAX) {
    $fail(413, 'too_large');
}
$headers = array_change_key_case(function_exists('getallheaders') ? (array)getallheaders() : [], CASE_LOWER);
$path = HubApp::hookPath();
$r = $path === '' || !isset($headers['x-app-sig']) ? ['ok' => false] : HubApp::receive($headers, 'POST', $path, $raw);
if (empty($r['ok']) || (string)($r['caller'] ?? '') === '') {
    $fail(401, 'unauthorized');
}
// Verbundener Hub (Peer): der Haken kennt keine Personen-ACL (Ticket/Status gelten für Geräte), `__peer__` geschlossen abgewiesen.
if ((string)$r['caller'] === '__peer__') {
    $fail(403, 'peer_denied');
}

$in = json_decode($raw, true);
if (!is_array($in)) {
    $fail(400, 'bad_request');
}
$op = (string)($in['op'] ?? '');

if ($op === 'status') {
    echo json_encode(['ok' => true, 'laufend' => Presentation::laufendeLive()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$id = (string)($in['id'] ?? '');
if ($op !== 'auto' && $op !== 'ticket') {
    $fail(400, 'bad_request');
}
if (!Presentation::exists($id)) {
    $fail(404, 'not_found');
}

if ($op === 'auto') {
    $start = $in['start'] ?? null;
    if (!is_int($start) && !(is_string($start) && ctype_digit($start))) {
        $fail(400, 'bad_request');
    }
    echo json_encode(['ok' => true, 'bildschirme' => Presentation::autoBildschirme($id, (int)$start)]);
    exit;
}

// op = ticket
$b = Presentation::getBildschirme($id);
if (!$b['laeuft'] || !$b['an']) {
    $fail(409, 'nicht_live');
}
$ticket = Geraete::sgTicket($id, (string)($in['geraet'] ?? ''));
if ($ticket === '') {
    $fail(500, 'ticket');
}
// Pfad der App unter dem Hub (`/slideforge`), wie hooks/render.php.
$script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$appPath = preg_match('#^(/[a-z0-9_-]+)/public/#', $script, $m) === 1 ? $m[1] : rtrim(str_replace('\\', '/', dirname($script, 2)), '/');
echo json_encode(['ok' => true, 'url' => $appPath . '/player.php?p=' . rawurlencode($id) . '&sg_t=' . $ticket], JSON_UNESCAPED_SLASHES);
