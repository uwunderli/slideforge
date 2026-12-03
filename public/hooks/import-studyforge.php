<?php
declare(strict_types=1);

/**
 * Präsentation aus StudyForge anlegen (AppCall von StudyForge über den Hub, 4.30.0).
 *
 *   POST {title, slides:[{n, text (Markdown), notes, verses:[{ref, bible, text, style}]}], settings} → {ok, id, url}
 *
 * Nur mit gültiger Signatur einer im Hub registrierten App; die Person steht im signierten Pfad (`_ap`) und wird
 * Besitzerin der neuen Präsentation (lokale Präsentation wie beim Agenda-Import; «Speichern unter …» legt sie später als .cfs
 * in FileForge ab, dort prüft FileForge das Schreibrecht). Es entsteht nur eine neue Präsentation, nichts Bestehendes wird berührt.
 *
 * Je Folie ein Textelement (Markdown, wie SlideForge es selbst speichert; beim Rendern wird zuerst HTML-escaped).
 * Bibelverse: settings.verseMode "slides" (Standard) = je Vers eine eigene Folie mit ref als Titel, "inline" = Textblock unter der Folie.
 * style der Verse: "quote"/"zitat" (kursiv), "highlight"/"hervorgehoben" (Akzentfarbe), sonst normal.
 * settings (nur diese Schlüssel, Rest wird ignoriert): format "16:9"|"4:3", background "#rrggbb", color "#rrggbb", accent "#rrggbb",
 *   fontFamily (Buchstaben/Ziffern/Leerzeichen/-), fontSize 24–120, transition none|fade|slide|convex|concave|zoom, verseMode.
 * Grenzen: 500 Folien, 50 Verse je Folie, 1 MB Gesamttext, 20 000 Zeichen je Text.
 * Fehler: 400 bad_request, 401 unauthorized, 403 no_person, 405, 413 too_large, 422 limit, 500 create_failed.
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SF_IMPORT_MAX_BODY = 1572864;     // 1,5 MB Rohdaten (JSON-Overhead), Text insgesamt 1 MB
const SF_IMPORT_MAX_TEXT = 1048576;
const SF_IMPORT_MAX_SLIDES = 500;
const SF_IMPORT_MAX_VERSES = 50;
const SF_IMPORT_MAX_ONE = 20000;

$fail = static function (int $code, string $error): never {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
};
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    $fail(405, 'method_not_allowed');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > SF_IMPORT_MAX_BODY) {
    $fail(413, 'too_large');
}
$raw = (string)file_get_contents('php://input', false, null, 0, SF_IMPORT_MAX_BODY + 1);
if (strlen($raw) > SF_IMPORT_MAX_BODY) {
    $fail(413, 'too_large');
}
$headers = array_change_key_case(function_exists('getallheaders') ? (array)getallheaders() : [], CASE_LOWER);
$path = HubApp::hookPath();
$r = $path === '' ? ['ok' => false, 'error' => 'bad_path'] : HubApp::receive($headers, 'POST', $path, $raw);
if (empty($r['ok'])) {
    $fail(401, 'unauthorized');
}
$person = trim((string)($r['person'] ?? ''));
if ($person === '') {
    $fail(403, 'no_person');
}
$in = json_decode($raw, true, 16);
if (!is_array($in) || !is_array($in['slides'] ?? null) || !array_is_list($in['slides'])) {
    $fail(400, 'bad_request');
}
if (count($in['slides']) > SF_IMPORT_MAX_SLIDES) {
    $fail(422, 'limit');
}

$total = 0;
/** Text bereinigen: nur Text, keine Steuerzeichen, keine HTML-Tags (Markdown-Zeichen bleiben, SlideForge escaped beim Rendern). */
$clean = static function ($v, int $max = SF_IMPORT_MAX_ONE) use (&$total, $fail): string {
    if (!is_string($v)) {
        return '';
    }
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    $v = (string)preg_replace('/(?![\n\t])[\p{Cc}\p{Cs}]/u', '', $v);   // nur Steuerzeichen raus, ZWJ/ZWNJ bleiben (ungültiges UTF-8 → leer)
    $v = (string)preg_replace('/<\/?[a-zA-Z!][^>]*>/u', '', $v);   // HTML-Tags raus
    $v = trim($v);
    if (mb_strlen($v) > $max) {
        $fail(422, 'limit');
    }
    $total += strlen($v);
    if ($total > SF_IMPORT_MAX_TEXT) {
        $fail(422, 'limit');
    }
    return $v;
};

// settings: nur bekannte Schlüssel
$set = is_array($in['settings'] ?? null) ? $in['settings'] : [];
$hex = static fn($v, string $def): string => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $def;
$fmt = ($set['format'] ?? '16:9') === '4:3' ? [1440, 1080] : [1920, 1080];
$bg = $hex($set['background'] ?? null, '#111111');
$fg = $hex($set['color'] ?? null, '#ffffff');
$accent = $hex($set['accent'] ?? null, '#f2c14e');
$font = is_string($set['fontFamily'] ?? null) && preg_match('/^[\p{L}\p{N} \-]{1,60}$/u', $set['fontFamily']) ? $set['fontFamily'] : 'Open Sans';
$size = is_int($set['fontSize'] ?? null) ? max(24, min(120, $set['fontSize'])) : 54;
$trans = in_array($set['transition'] ?? '', ['none', 'fade', 'slide', 'convex', 'concave', 'zoom'], true) ? (string)$set['transition'] : 'slide';
$verseMode = ($set['verseMode'] ?? 'slides') === 'inline' ? 'inline' : 'slides';
[$W, $H] = $fmt;

$obj = static function (string $text, int $x, int $y, int $w, int $h, int $fs, array $o = []) use ($font, $fg): array {
    return array_merge([
        'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'text', 'rotation' => 0, 'opacity' => 1, 'animType' => 'none', 'animOrder' => 1,
        'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'text' => $text, 'fontFamily' => $font, 'fontSize' => $fs, 'fontWeight' => 'normal',
        'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false,
        'color' => $fg, 'align' => 'left',
    ], $o);
};
$slide = static fn(array $objects, string $notes) => array_filter([
    'id' => Storage::generateId(4), 'background' => ['type' => 'color', 'value' => $bg], 'transition' => $trans,
    'objects' => $objects, 'notes' => $notes,
], static fn($v) => $v !== '');

$slides = [];
foreach ($in['slides'] as $s) {
    if (!is_array($s)) {
        $fail(400, 'bad_request');
    }
    $text = $clean($s['text'] ?? '');
    $notes = $clean($s['notes'] ?? '');
    $verses = is_array($s['verses'] ?? null) && array_is_list($s['verses']) ? $s['verses'] : [];
    if (count($verses) > SF_IMPORT_MAX_VERSES) {
        $fail(422, 'limit');
    }
    $vs = [];
    foreach ($verses as $v) {
        if (!is_array($v)) {
            continue;
        }
        $style = strtolower((string)($v['style'] ?? ''));
        $vs[] = ['ref' => $clean($v['ref'] ?? '', 200), 'bible' => $clean($v['bible'] ?? '', 100), 'text' => $clean($v['text'] ?? ''), 'style' => $style];
    }
    $mainObjs = [];
    if ($text !== '') {
        $mainObjs[] = $obj($text, 100, 100, $W - 200, $H - 200, $size);
    }
    if ($verseMode === 'inline' && $vs) {
        $y = $text !== '' ? (int)($H * 0.55) : 100;
        $blocks = array_map(static fn($v) => ($v['ref'] !== '' ? '**' . $v['ref'] . '**' . ($v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '') . "\n" : '') . $v['text'], $vs);
        if ($mainObjs) {
            $mainObjs[0]['h'] = $y - 120;
        }
        $mainObjs[] = $obj(implode("\n\n", $blocks), 100, $y, $W - 200, $H - $y - 60, (int)($size * 0.85), ['italic' => true, 'color' => $accent]);
    }
    if ($mainObjs || $notes !== '' || !$vs) {
        $slides[] = $slide($mainObjs, $notes);
    }
    if ($verseMode === 'slides') {
        foreach ($vs as $v) {
            $o = [];
            if (in_array($v['style'], ['quote', 'zitat'], true)) {
                $o = ['italic' => true];
            } elseif (in_array($v['style'], ['highlight', 'hervorgehoben'], true)) {
                $o = ['color' => $accent];
            }
            $title = $v['ref'] . ($v['ref'] !== '' && $v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '');
            $vo = [];
            if ($title !== '') {
                $vo[] = $obj($title, 100, 60, $W - 200, 140, (int)($size * 1.1), ['fontWeight' => 'bold', 'color' => $accent]);
            }
            if ($v['text'] !== '') {
                $vo[] = $obj($v['text'], 100, 240, $W - 200, $H - 340, $size, $o);
            }
            if ($vo) {
                $slides[] = $slide($vo, '');
            }
        }
    }
    if (count($slides) > SF_IMPORT_MAX_SLIDES) {
        $fail(422, 'limit');
    }
}
$title = $clean($in['title'] ?? '', 200);
$title = $title !== '' ? mb_substr(str_replace("\n", ' ', $title), 0, 200) : 'StudyForge';

$id = '';
try {
    $id = Presentation::create($person, $title, $W, $H);
    Storage::write(Presentation::dir($id) . '/slides.json', ['slides' => $slides ?: [Presentation::defaultSlide()]]);
} catch (Throwable $e) {
    if ($id !== '') {
        Presentation::delete($id);
    }
    error_log('SlideForge: StudyForge-Import fehlgeschlagen: ' . $e->getMessage());
    $fail(500, 'create_failed');
}
echo json_encode(['ok' => true, 'id' => $id, 'url' => sf_base() . '/editor.php?id=' . rawurlencode($id)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
