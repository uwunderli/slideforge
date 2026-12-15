<?php
declare(strict_types=1);

/**
 * Design eines Folien-Sets (4.42.0): Farbpalette, Schriftstile, Folienelemente. Vertrag für die Seite design.php.
 *   GET  ?action=get&set_id=<Set>                      → {ok:true, design:{palette,styles,elements}, canEdit}   Lesen: wer das Set sehen darf
 *   POST {action:get, set_id, csrf_token}              → wie GET
 *   POST {action:save, set_id, design, csrf_token}     → {ok:true, design, ff:{saved,local,error}}   bereinigt gespeichert und in die
 *        FileForge-Datei zurückgeschrieben (ff.saved=false, local=false: Arbeitskopie gespeichert, FileForge-Datei nicht); nur wer das Set bearbeiten darf
 *   canEdit ist die einzige Quelle für die Seite design.php (Presentation::canEdit, wie beim Speichern; kein Sonderweg für Admins)
 *   Fehler: {ok:false, error:login|csrf|no_access|bad_set|bad_request, message}
 * Das Design liegt in der Datei des Sets (meta.json → design); Texte mit styleId folgen ihm beim Lesen.
 */
require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$out = static function (array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (!Auth::isLoggedIn() || ($me = Auth::currentUser()) === null) {
    $out(['ok' => false, 'error' => 'login', 'message' => t('design.err_login')], 401);
}
$person = (string)$me['id'];

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$body = [];
if ($isPost) {
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) {
        $body = $_POST;
    }
    $token = (string)($body['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        $out(['ok' => false, 'error' => 'csrf', 'message' => t('design.err_csrf')], 403);
    }
}
$src = $isPost ? $body : $_GET;
$action = (string)($src['action'] ?? 'get');
$setId = (string)($src['set_id'] ?? '');

if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $setId) !== 1 || !Presentation::exists($setId) || !LayoutSet::isLayoutSet($setId)) {
    $out(['ok' => false, 'error' => 'bad_set', 'message' => t('tpl.layout_set_invalid')], 404);
}

if ($action === 'get') {
    if (!Presentation::canView($setId, $person) && !Presentation::canUseTemplate($setId, $person)) {
        $out(['ok' => false, 'error' => 'no_access', 'message' => t('design.err_no_access')], 403);
    }
    $out(['ok' => true, 'design' => Design::forSet($setId), 'canEdit' => Presentation::canEdit($setId, $person)]);
}

if ($action === 'save') {
    if (!$isPost) {
        $out(['ok' => false, 'error' => 'bad_request', 'message' => t('design.err_request')], 405);
    }
    if (!Presentation::canEdit($setId, $person)) {
        $out(['ok' => false, 'error' => 'no_access', 'message' => t('design.err_no_access')], 403);
    }
    $design = $body['design'] ?? null;
    if (is_string($design)) {
        $design = json_decode($design, true);
    }
    if (!is_array($design)) {
        $out(['ok' => false, 'error' => 'bad_request', 'message' => t('design.err_request')], 400);
    }
    try {
        $saved = Design::save($setId, $design, $person);
    } catch (Throwable $e) {
        if (class_exists('HubFehlerLog')) {
            HubFehlerLog::melden($e);
        }
        $out(['ok' => false, 'error' => 'bad_request', 'message' => t('design.err_save')], 500);
    }
    $out(['ok' => true, 'design' => $saved['design'], 'ff' => $saved['ff']]);
}

$out(['ok' => false, 'error' => 'bad_request', 'message' => t('design.err_request')], 400);
