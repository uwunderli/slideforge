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
 * Bilder (4.31.0): slides[].images:[{name, mime, data (base64 ohne data:-Präfix), caption}]. Jedes Bild wird (wie beim PPTX-Import)
 * als Datei in assets/ der neuen Präsentation abgelegt und als Bild-Objekt (src asset.php?id=…&file=…) auf der Folie angeordnet;
 * caption steht als Textelement unter dem Bild. mime nur jpeg/png/gif/webp (kein SVG); massgebend ist der Inhalt
 * (getimagesizefromstring), mime muss dazu passen. Mit Bildern wird der Text der Folie oben schmal, die Bilder darunter im Raster.
 * Tabellen (4.32.0): slides[].tables:[{caption?, kopf:[string], zeilen:[[string]], colWidths?:[Zahl]}] → Objekt type "table"
 * (rows = kopf + zeilen, headerRow=true wenn kopf gesetzt, colWidths = Anteile; Felder wie TABLE_DEFAULTS im Editor).
 *   Grenzen (4.32.1, lesbar je Folie): 25 Zeilen je Tabelle inkl. Kopf, 12 Spalten, Zelle 2000 Zeichen; Schrift passt sich an.
 *   Der Absender teilt lange Tabellen/Zeitstrahle selbst auf mehrere Folien auf; Überschreitung → 422 limit
 *   (Hinweistext «bitte auf mehrere Folien aufteilen»).
 * Zeitstrahl (4.32.0): slides[].timeline:{events:[{jahr|label, text, title?, sub?}]} → Objekt type "timeline" (Modell sf-timeline.js:
 *   events[{label,sub,title,text,cat,side,order}], eine Kategorie, Vorgaben für bubble/axis/font/anim). Grenze: 12 Ereignisse
 *   je Folie (mehr → 422 limit), Text je Ereignis 2000 Zeichen.
 * Blöcke je Folie (Tabellen + Zeitstrahl, ohne Bilder): höchstens 3; Tabellenzeilen + Zeitstrahl-Ereignisse zusammen höchstens 40 (4.32.2); sonst 422 limit.
 * Layout: Folientext oben (20 % der Höhe, wenn Tabelle/Zeitstrahl/Bilder folgen), darunter füllend Tabellen, Zeitstrahl, Bilder.
 * Grenzen: 500 Folien, 50 Verse je Folie, 1 MB Gesamttext, 20 000 Zeichen je Text; Bilder: 8 MB roh je Bild, 20 je Folie,
 * 12 000 px Kante, 100 Megapixel je Bild, Körper insgesamt 64 MB. Dateiname: nur Basename, [a-z0-9-].
 * Fehler: 400 bad_request, 401 unauthorized, 403 no_person, 405, 413 too_large (Körper) / image_too_large (Bild),
 *   422 limit / image_invalid (kein Bild, falscher Typ, kein Base64, zu gross in Pixeln), 500 create_failed.
 */
require dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SF_IMPORT_MAX_BODY = 67108864;    // 64 MB Körper (Bilder als Base64), Text insgesamt weiterhin 1 MB
const SF_IMPORT_MAX_TEXT = 1048576;
const SF_IMPORT_MAX_SLIDES = 500;
const SF_IMPORT_MAX_VERSES = 50;
const SF_IMPORT_MAX_ONE = 20000;
const SF_IMPORT_MAX_BLOCKS = 3;           // Tabellen + Zeitstrahl je Folie (ohne Bilder): lesbar
const SF_IMPORT_MAX_TROWS = 25;           // Zeilen je Tabelle inkl. Kopfzeile
const SF_IMPORT_MAX_SUMROWS = 40;         // Tabellenzeilen + Zeitstrahl-Ereignisse zusammen je Folie
const SF_IMPORT_MIN_TUNITS = 6;           // Zeitstrahl belegt mindestens so viele Zeilen Höhe
const SF_IMPORT_MIN_TFS = 9;              // kleinste Tabellenschrift
const SF_IMPORT_MAX_TCOLS = 12;
const SF_IMPORT_MAX_CELL = 2000;
const SF_IMPORT_MAX_EVENTS = 12;          // je Folie lesbar (Editor/Renderer könnten 60)
const SF_IMPORT_MAX_IMAGES = 20;          // je Folie
const SF_IMPORT_MAX_IMAGE_BYTES = 8388608; // 8 MB roh je Bild
const SF_IMPORT_MAX_EDGE = 12000;
const SF_IMPORT_MAX_PIXELS = 100000000;
$sfMl = trim((string)ini_get('memory_limit'));
$sfMlBytes = (int)$sfMl * (['g' => 1073741824, 'm' => 1048576, 'k' => 1024][strtolower(substr($sfMl, -1))] ?? 1);
if ($sfMlBytes !== -1 && $sfMlBytes < 536870912) {
    @ini_set('memory_limit', '512M');   // Körper bis 64 MB: JSON + Base64 + Rohdaten
}

$fail = static function (int $code, string $error, string $hint = ''): never {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error] + ($hint !== '' ? ['hint' => $hint] : []), JSON_UNESCAPED_UNICODE);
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
// Verbundener Hub (Peer): der Import kommt nur von StudyForge im eigenen Hub, `__peer__` geschlossen abgewiesen.
if ((string)($r['caller'] ?? '') === '__peer__') {
    $fail(403, 'peer_denied');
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

/** Bild prüfen (Inhalt statt Behauptung); liefert [Rohdaten, Endung, Breite, Höhe, Name-Stamm]. */
$checkImage = static function ($im) use ($fail): array {
    if (!is_array($im) || !is_string($im['data'] ?? null) || $im['data'] === '') {
        $fail(422, 'image_invalid');
    }
    $b64 = $im['data'];
    if ((int)(strlen($b64) * 3 / 4) > SF_IMPORT_MAX_IMAGE_BYTES + 3) {
        $fail(413, 'image_too_large');
    }
    $bin = base64_decode($b64, true);
    if ($bin === false || $bin === '') {
        $fail(422, 'image_invalid');
    }
    if (strlen($bin) > SF_IMPORT_MAX_IMAGE_BYTES) {
        $fail(413, 'image_too_large');
    }
    $info = @getimagesizefromstring($bin);
    $types = [IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_GIF => ['image/gif', 'gif'], IMAGETYPE_WEBP => ['image/webp', 'webp']];
    if (!is_array($info) || !isset($types[$info[2]])) {
        $fail(422, 'image_invalid');
    }
    $claimed = strtolower(trim((string)($im['mime'] ?? '')));
    if ($claimed === 'image/jpg') {
        $claimed = 'image/jpeg';
    }
    if (!in_array($claimed, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) || $claimed !== $types[$info[2]][0]) {
        $fail(422, 'image_invalid');
    }
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    if ($w < 1 || $h < 1 || $w > SF_IMPORT_MAX_EDGE || $h > SF_IMPORT_MAX_EDGE || $w * $h > SF_IMPORT_MAX_PIXELS) {
        $fail(422, 'image_invalid');
    }
    $stem = strtolower(pathinfo(basename(str_replace('\\', '/', (string)($im['name'] ?? ''))), PATHINFO_FILENAME));
    $stem = substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', $stem), '-'), 0, 40);
    return [$bin, $types[$info[2]][1], $w, $h, $stem !== '' ? $stem : 'bild'];
};
$imageFiles = [];   // Dateiname => Rohdaten, erst nach Presentation::create geschrieben

$obj = static function (string $text, int $x, int $y, int $w, int $h, int $fs, array $o = []) use ($font, $fg): array {
    return array_merge([
        'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'text', 'rotation' => 0, 'opacity' => 1, 'animType' => 'none', 'animOrder' => 1,
        'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'text' => $text, 'fontFamily' => $font, 'fontSize' => $fs, 'fontWeight' => 'normal',
        'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false,
        'color' => $fg, 'align' => 'left',
    ], $o);
};
/** Bilder einer Folie in ein Raster legen (Bild + Untertitel); $top = obere Kante des Bildbereichs. */
$layoutImages = static function (array $imgs, int $top) use ($W, $H, $obj, $size): array {
    $n = count($imgs);
    $cols = (int)ceil(sqrt($n * $W / max(1, $H - $top)));
    $cols = max(1, min($n, $cols));
    $rows = (int)ceil($n / $cols);
    $mx = 100;
    $cw = intdiv($W - 2 * $mx, $cols);
    $ch = intdiv($H - $top - 40, $rows);
    $out = [];
    foreach ($imgs as $i => $im) {
        $cell = [$mx + ($i % $cols) * $cw, $top + intdiv($i, $cols) * $ch];
        $capH = $im['caption'] !== '' ? max(50, min(120, intdiv($ch, 4))) : 0;
        $gap = 16;
        $boxW = $cw - $gap;
        $boxH = $ch - $capH - $gap;
        $sc = min($boxW / $im['w'], $boxH / $im['h'], 1.0);
        $w = max(1, (int)round($im['w'] * $sc));
        $h = max(1, (int)round($im['h'] * $sc));
        $x = $cell[0] + intdiv($boxW - $w, 2);
        $out[] = ['id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'image', 'x' => $x, 'y' => $cell[1], 'w' => $w, 'h' => $h,
            'rotation' => 0, 'opacity' => 1, 'src' => $im['file']];
        if ($capH > 0) {
            $out[] = $obj($im['caption'], $cell[0], $cell[1] + $h + 8, $boxW, $capH, max(18, (int)($size * 0.5)), ['align' => 'center', 'italic' => true]);
        }
    }
    return $out;
};
/** Zelle/Beschriftung als String (Zahlen erlaubt), bereinigt. */
$cell = static fn($v, int $max = SF_IMPORT_MAX_CELL): string => $clean(is_int($v) || is_float($v) ? (string)$v : $v, $max);
/** Tabelle prüfen und bereinigen: [rows, colWidths, caption]. */
$checkTable = static function ($t) use ($cell, $fail): array {
    if (!is_array($t)) {
        $fail(400, 'bad_request');
    }
    $kopf = is_array($t['kopf'] ?? null) && array_is_list($t['kopf']) ? $t['kopf'] : [];
    $zeilen = is_array($t['zeilen'] ?? null) && array_is_list($t['zeilen']) ? $t['zeilen'] : [];
    if (count($zeilen) + ($kopf ? 1 : 0) > SF_IMPORT_MAX_TROWS) {
        $fail(422, 'limit', 'bitte auf mehrere Folien aufteilen');
    }
    $rows = [];
    $cols = count($kopf);
    foreach ($zeilen as $z) {
        $cols = max($cols, is_array($z) ? count($z) : 0);
    }
    if ($cols > SF_IMPORT_MAX_TCOLS) {
        $fail(422, 'limit');
    }
    foreach (array_merge($kopf ? [$kopf] : [], $zeilen) as $z) {
        $z = is_array($z) ? array_values($z) : [];
        $row = [];
        for ($c = 0; $c < $cols; $c++) {
            $row[] = $cell($z[$c] ?? '');
        }
        $rows[] = $row;
    }
    if ($cols === 0 || !$rows) {
        return [[], [], ''];
    }
    $cw = [];
    $rawCw = is_array($t['colWidths'] ?? null) ? array_values($t['colWidths']) : [];
    for ($c = 0; $c < $cols; $c++) {
        $v = $rawCw[$c] ?? 1;
        $cw[] = is_numeric($v) && is_finite((float)$v) && (float)$v > 0 ? min(1000.0, (float)$v) : 1;
    }
    return [$rows, $cw, $cell($t['caption'] ?? '', 500), (bool)$kopf];
};
/** Zeitstrahl prüfen und bereinigen: Ereignisse im Modell des Editors. */
$checkTimeline = static function ($tl) use ($cell, $fail): array {
    $evs = is_array($tl) && is_array($tl['events'] ?? null) && array_is_list($tl['events']) ? $tl['events'] : [];
    if (count($evs) > SF_IMPORT_MAX_EVENTS) {
        $fail(422, 'limit', 'bitte auf mehrere Folien aufteilen');
    }
    $out = [];
    foreach ($evs as $e) {
        if (!is_array($e)) {
            continue;
        }
        $label = $cell($e['label'] ?? $e['jahr'] ?? '', 200);
        $text = $cell($e['text'] ?? '');
        $title = $cell($e['title'] ?? '', 300);
        $sub = $cell($e['sub'] ?? '', 200);
        if ($label === '' && $text === '' && $title === '') {
            continue;
        }
        $out[] = ['label' => $label, 'sub' => $sub, 'title' => $title, 'text' => $text, 'cat' => 'c1', 'side' => 'auto', 'order' => count($out) + 1];
    }
    return $out;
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
    $imgs = [];
    $rawImgs = is_array($s['images'] ?? null) && array_is_list($s['images']) ? $s['images'] : [];
    if (count($rawImgs) > SF_IMPORT_MAX_IMAGES) {
        $fail(422, 'limit');
    }
    foreach ($rawImgs as $im) {
        [$bin, $ext, $iw, $ih, $stem] = $checkImage($im);
        $file = 'sfimp_' . $stem . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $imageFiles[$file] = $bin;
        $imgs[] = ['file' => $file, 'w' => $iw, 'h' => $ih, 'caption' => $clean($im['caption'] ?? '', 500)];
    }
    unset($rawImgs, $bin);
    $tabs = [];
    $rawTabs = is_array($s['tables'] ?? null) && array_is_list($s['tables']) ? $s['tables'] : [];
    if (count($rawTabs) > SF_IMPORT_MAX_BLOCKS) {
        $fail(422, 'limit', 'bitte auf mehrere Folien aufteilen');
    }
    foreach ($rawTabs as $t) {
        $ct = $checkTable($t);
        if ($ct[0]) {
            $tabs[] = $ct;
        }
    }
    unset($rawTabs);
    $tlEvents = isset($s['timeline']) ? $checkTimeline($s['timeline']) : [];
    $sumRows = count($tlEvents);
    foreach ($tabs as $tb) {
        $sumRows += count($tb[0]);
    }
    if ($sumRows > SF_IMPORT_MAX_SUMROWS) {
        $fail(422, 'limit', 'bitte auf mehrere Folien aufteilen');
    }
    if (count($tabs) + ($tlEvents ? 1 : 0) > SF_IMPORT_MAX_BLOCKS) {
        $fail(422, 'limit', 'bitte auf mehrere Folien aufteilen');
    }
    $below = $imgs || $tabs || $tlEvents;   // etwas folgt unter dem Text
    $mainObjs = [];
    if ($text !== '') {
        $mainObjs[] = $obj($text, 100, 100, $W - 200, $below ? (int)($H * 0.2) : $H - 200, $size);
    }
    $imgTop = $text !== '' ? 100 + (int)($H * 0.2) + 20 : 100;
    // Tabellen und Zeitstrahl teilen sich den Bereich unter dem Text; Bilder (falls auch da) bekommen den unteren Teil
    $blocks = count($tabs) + ($tlEvents ? 1 : 0);
    $areaBottom = $H - 40;
    if ($blocks && $imgs) {
        $imgTop = $imgTop + intdiv($areaBottom - $imgTop, 2);
        $areaBottom = $imgTop - 20;
    }
    $blockObjs = [];
    if ($blocks) {
        $startY = $text !== '' ? 100 + (int)($H * 0.2) + 20 : 100;
        // Höhe nach Zeilen verteilt: eine «Einheit» = eine Tabellenzeile; Zeitstrahl = Ereignisse, mind. 6 Einheiten (max. 3 Blöcke, Tabelle max. 25 Zeilen)
        $tlUnits = $tlEvents ? max(SF_IMPORT_MIN_TUNITS, count($tlEvents)) : 0;
        $units = $tlUnits;
        $capTotal = 0;
        foreach ($tabs as [$rows, , $cap]) {
            $units += count($rows);
            $capTotal += $cap !== '' ? 60 : 0;
        }
        $unitPx = min(70.0, max(1.0, ($areaBottom - $startY - 20 * $blocks - $capTotal) / $units));   // 70 = Zeile bei Schrift 40
        $by = $startY;
        foreach ($tabs as [$rows, $cw, $cap, $hasHead]) {
            $capH = $cap !== '' ? 60 : 0;
            if ($capH) {
                $blockObjs[] = $obj($cap, 100, $by, $W - 200, $capH, max(18, (int)($size * 0.55)), ['italic' => true]);
            }
            $availH = (int)floor(count($rows) * $unitPx);
            $fs = (int)max(SF_IMPORT_MIN_TFS, min(40, floor($unitPx / 1.75)));
            $blockObjs[] = [
                'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'table', 'x' => 100, 'y' => $by + $capH, 'w' => $W - 200, 'h' => $availH,
                'rotation' => 0, 'opacity' => 1, 'rows' => $rows, 'colWidths' => $cw,
                'fontFamily' => $font, 'fontSize' => $fs, 'color' => $fg, 'align' => 'left',
                'borderColor' => $fg, 'borderWidth' => 2, 'cellPadding' => max(4, (int)round($fs * 0.25)), 'lineHeight' => 1.25,
                'headerRow' => $hasHead, 'headerColor' => '', 'headerFill' => $accent, 'headerFillOpacity' => 0.25,
                'stripeRows' => false, 'stripeFill' => 'transparent', 'stripeOpacity' => 0.15,
            ];
            $by += $capH + $availH + 20;
        }
        if ($tlEvents) {
            $lab = (int)max(16, min(32, 36 - count($tlEvents) * 0.5));
            $blockObjs[] = [
                'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'timeline', 'x' => 100, 'y' => $by, 'w' => $W - 200, 'h' => (int)floor($tlUnits * $unitPx),
                'rotation' => 0, 'opacity' => 1,
                'events' => $tlEvents,
                'cats' => [['id' => 'c1', 'name' => '', 'color' => $accent]],
                'showLegend' => false,
                'bubble' => ['shape' => 'round', 'borderWidth' => 3, 'borderDash' => 'solid', 'fillAlpha' => 0.2, 'radius' => 14],
                'axis' => ['color' => $fg, 'width' => 6, 'arrow' => true, 'dot' => 24],
                'font' => ['label' => $lab, 'title' => (int)round($lab * 0.85), 'text' => (int)round($lab * 0.75), 'family' => $font, 'color' => $fg, 'labelColor' => $accent],
                'anim' => ['effect' => 'fade', 'duration' => 500, 'delay' => 300, 'trigger' => 'auto', 'drawAxis' => true],
            ];
        }
    }
    $imgObjs = $imgs ? $layoutImages($imgs, $imgTop) : [];
    if ($verseMode === 'inline' && $vs) {
        $y = $text !== '' ? (int)($H * 0.55) : 100;
        $blocks = array_map(static fn($v) => ($v['ref'] !== '' ? '**' . $v['ref'] . '**' . ($v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '') . "\n" : '') . $v['text'], $vs);
        if ($mainObjs) {
            $mainObjs[0]['h'] = $y - 120;
        }
        $mainObjs[] = $obj(implode("\n\n", $blocks), 100, $y, $W - 200, $H - $y - 60, (int)($size * 0.85), ['italic' => true, 'color' => $accent]);
    }
    $mainObjs = array_merge($mainObjs, $blockObjs, $imgObjs);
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
    if ($imageFiles) {
        $assetsDir = Presentation::dir($id) . '/assets';
        if (!is_dir($assetsDir) && !mkdir($assetsDir, 0770, true) && !is_dir($assetsDir)) {
            throw new RuntimeException('assets-Ordner nicht anlegbar');
        }
        foreach ($imageFiles as $file => $bin) {
            if (file_put_contents($assetsDir . '/' . $file, $bin) === false) {
                throw new RuntimeException('Bild nicht schreibbar');
            }
            @chmod($assetsDir . '/' . $file, 0640);
        }
    }
    foreach ($slides as &$sl) {   // Platzhalter (Dateiname) → Adresse in der neuen Präsentation
        foreach ($sl['objects'] as &$ob) {
            if (($ob['type'] ?? '') === 'image') {
                $ob['src'] = 'asset.php?id=' . urlencode($id) . '&file=' . urlencode($ob['src']);
            }
        }
        unset($ob);
    }
    unset($sl);
    Storage::write(Presentation::dir($id) . '/slides.json', ['slides' => $slides ?: [Presentation::defaultSlide()]]);
} catch (Throwable $e) {
    if ($id !== '') {
        Presentation::delete($id);
    }
    error_log('SlideForge: StudyForge-Import fehlgeschlagen: ' . $e->getMessage());
    $fail(500, 'create_failed');
}
echo json_encode(['ok' => true, 'id' => $id, 'url' => sf_base() . '/editor.php?id=' . rawurlencode($id)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
