<?php
/**
 * 4.29.0: Bibelvers einfügen (Einfügen › Bibelvers). Liest den Volltext der eigenen EPUB-Bibel, die ein Admin unter
 * Einstellungen › Bibeln hochgeladen hat (BibleVerseIndex, data/bibles/<tr>.text.json).
 *   GET ?op=list                     → {ok, translations:[{code,name,verses}]}
 *   GET ?op=passage&tr=lu17&ref=Joh 3,16 → {ok, ref, translation, name, verses:[{v,text}]}
 * Nur angemeldete Personen, CSRF-Kopfzeile wie media_url.php/qr_insert.php, höchstens 60 Verse je Abfrage.
 */
require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bible_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

$me = Auth::isLoggedIn() ? Auth::currentUser() : null;
if ($me === null) {
    bible_fail(t('fromurl.error_auth'), 401);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
    bible_fail(t('fromurl.error_csrf'), 403);
}

$op = (string)($_GET['op'] ?? '');

if ($op === 'list') {
    echo json_encode(['ok' => true, 'translations' => BibleVerseIndex::translations()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($op === 'passage') {
    $ref = trim((string)($_GET['ref'] ?? ''));
    if ($ref === '' || mb_strlen($ref) > 120) {
        bible_fail('Stelle nicht erkannt.');
    }
    try {
        $passage = BibleVerseIndex::passage($ref, (string)($_GET['tr'] ?? ''), 60);
    } catch (RuntimeException $e) {
        bible_fail($e->getMessage(), 404);
    }
    echo json_encode(['ok' => true] + $passage, JSON_UNESCAPED_UNICODE);
    exit;
}

bible_fail('Unbekannte Abfrage.');
