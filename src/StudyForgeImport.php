<?php
declare(strict_types=1);

/**
 * Import aus StudyForge: die ganze Arbeit des Hakens `hooks/import-studyforge.php` als Funktion (4.38.0), damit der Haken und das Öffnen einer .cft-Datei
 * (`CftFile::convert`) denselben Code benutzen. Fehler gehen über `$fail($code, $error, $hint)`: im Haken beendet es die Antwort, beim Öffnen einer
 * .cft wirft es eine Ausnahme. Die Beschreibung der Nutzlast steht im Kopf des Hakens.
 */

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
const SF_IMPORT_MAX_CFS = 104857600;       // 100 MB je Vorlagen-.cfs aus FileForge
const SF_IMPORT_MAX_VORLAGE = 31457280;    // 30 MB roh je Vorlage (PPTX/POTX), zusätzlich zur Zip-Prüfung (PptxImporter::pruefeZip)
const SF_IMPORT_MAX_EDGE = 12000;
const SF_IMPORT_MAX_PIXELS = 100000000;
const SF_IMPORT_ASSET_RE = '/^(asset\.php\?id=[a-f0-9]{1,64}&file=[^&"\s\x00-\x1f\x7f\\\\]{1,200}|asset:[^"&\s\x00-\x1f\x7f\\\\]{1,200})\z/';
const SF_IMPORT_COLOR_RE = '/^(#[0-9a-fA-F]{3,8}|transparent|rgba?\(\s*[0-9.]+%?\s*(,\s*[0-9.]+%?\s*){2,3}\))\z/';

/** Speicher nur für diesen Aufruf anheben (Körper bis 64 MB: JSON + Base64 + Rohdaten; Vorlage 30 MB: Spitze ca. 100–150 MB). */
function sf_import_memory(): void
{
$sfMl = trim((string)ini_get('memory_limit'));
$sfMlBytes = (int)$sfMl * (['g' => 1073741824, 'm' => 1048576, 'k' => 1024][strtolower(substr($sfMl, -1))] ?? 1);
if ($sfMlBytes !== -1 && $sfMlBytes < 536870912) {
    @ini_set('memory_limit', '512M');   // Körper bis 64 MB: JSON + Base64 + Rohdaten; gilt nur in diesem Haken (Vorlage 30 MB: Base64 40 + Rohdaten 30 + ZIP-Lesen, Spitze ca. 100–150 MB)
}
}

/**
 * @param array<string,mixed> $in  Nutzlast (wie der Haken sie bekommt; `action` leer/import/layouts/vorlagen/cfs-vorlagen)
 * @param callable(int,string,string=):never $fail
 * @return array<string,mixed> Antwort (JSON-Inhalt)
 */
function sf_import_studyforge(array $in, string $person, callable $fail): array
{
sf_import_memory();
$tmpFiles = [];
register_shutdown_function(static function () use (&$tmpFiles): void {
    foreach ($tmpFiles as $f) {
        @unlink($f);
    }
});
/** Vorlage prüfen und lesen (ohne Inhalt, ohne Schreiben in assets/): Base64, Grösse, ZIP-Verzeichnis, Layouts. */
$loadVorlage = static function (&$v) use ($fail, &$tmpFiles): array {
    if (!is_array($v) || !is_string($v['data'] ?? null) || $v['data'] === '') {
        $fail(422, 'template_invalid', 'vorlage.data fehlt');
    }
    $name = basename(str_replace('\\', '/', (string)($v['name'] ?? 'vorlage.potx')));
    if (preg_match('/\.(pptx|potx)\z/i', $name) !== 1) {
        $fail(422, 'template_invalid', 'nur .pptx oder .potx');
    }
    if ((int)(strlen($v['data']) * 3 / 4) > SF_IMPORT_MAX_VORLAGE + 3) {
        $fail(413, 'template_too_large');
    }
    $bin = base64_decode($v['data'], true);
    $v['data'] = '';   // Base64-Kopie (bis 40 MB) sofort freigeben
    if ($bin === false || $bin === '') {
        $fail(422, 'template_invalid', 'kein Base64');
    }
    if (strlen($bin) > SF_IMPORT_MAX_VORLAGE) {
        $fail(413, 'template_too_large');
    }
    if (!str_starts_with($bin, "PK\x03\x04")) {
        $fail(422, 'template_invalid', 'kein ZIP');
    }
    $f = tempnam(sys_get_temp_dir(), 'sfvl');
    if ($f === false || file_put_contents($f, $bin) === false) {
        $fail(500, 'create_failed');
    }
    $tmpFiles[] = $f;
    unset($bin);
    $z = PptxImporter::pruefeZip($f);
    if ($z !== '') {
        $fail(422, 'template_invalid', ['zip_too_large' => 'entpackt über 300 MB', 'zip_part_too_large' => 'ein Teil über 50 MB (XML 5 MB)', 'zip_too_many' => 'zu viele Dateien', 'zip_ratio' => 'verdächtig hohe Kompression'][$z] ?? $z);
    }
    try {
        $info = PptxImporter::vorlage($f, '', false);
    } catch (Throwable $e) {
        error_log('SlideForge: Vorlage nicht lesbar: ' . $e->getMessage());
        $fail(422, 'template_invalid', 'keine lesbare Vorlage');
    }
    foreach ($info['layouts'] as &$pl) {   // Textplatzhalter der PPTX-Layouts als Inhaltsfelder (Lesereihenfolge)
        $st = is_array($pl['bodyStil'] ?? null) ? $pl['bodyStil'] : [];
        $objs = [];
        foreach ((array)($pl['bodies'] ?? []) as $bx) {
            $o = ['type' => 'text', 'text' => '', 'animType' => 'none', 'animOrder' => 1, 'setRole' => 'normal', 'x' => $bx['x'], 'y' => $bx['y'], 'w' => max(10, $bx['w']), 'h' => max(10, $bx['h']),
                'fontSize' => max(10, min(400, (float)($st['sz'] ?? 54)))];
            if (is_string($st['f'] ?? null) && preg_match('/^[\p{L}\p{N} \-]{1,60}\z/u', $st['f']) === 1) {
                $o['fontFamily'] = $st['f'];
            }
            if (is_string($st['c'] ?? null) && preg_match('/^[0-9A-Fa-f]{6}\z/', $st['c']) === 1) {
                $o['color'] = '#' . $st['c'];
            }
            $objs[] = $o;
        }
        $pl['slotObjs'] = ['ref' => [], 'verse' => [], 'content' => $objs];
        $pl['slots'] = ['verse' => 0, 'content' => count($objs)];
    }
    unset($pl);
    return ['kind' => 'pptx', 'file' => $f, 'name' => mb_substr($name, 0, 200)] + $info;
};
/** Speicherziel prüfen: {ref:"ff:<hub>:<ablage>:/Ordner/"} oder {ablage, pfad}, optional name. Kein Pfad-Trick (.., Steuerzeichen, \). */
$parseZiel = static function ($z) use ($fail): array {
    if (!is_array($z)) {
        $fail(422, 'target_invalid');
    }
    $repo = '';
    $pfad = '';
    if (is_string($z['ref'] ?? null) && $z['ref'] !== '') {
        $loc = FfFile::parseRef($z['ref']);
        if ($loc === null || !$loc['dir']) {
            $fail(422, 'target_invalid', 'ref muss ein Ordner-Verweis sein');
        }
        [$repo, $pfad] = [$loc['repo'], $loc['path']];
    } else {
        $repo = is_string($z['ablage'] ?? null) ? $z['ablage'] : '';
        $pfad = is_string($z['pfad'] ?? null) ? $z['pfad'] : '/';
    }
    if (preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._()\-]{0,99}\z/u', $repo) !== 1) {
        $fail(422, 'target_invalid', 'ablage');
    }
    if ($pfad === '' || $pfad[0] !== '/' || strlen($pfad) > 500 || preg_match('/[\x00-\x1f\x7f\\\\]/', $pfad) === 1 || preg_match('//u', $pfad) !== 1) {
        $fail(422, 'target_invalid', 'pfad');
    }
    $teile = array_values(array_filter(explode('/', $pfad), static fn($t) => $t !== ''));
    if (count($teile) > 20) {
        $fail(422, 'target_invalid', 'pfad');
    }
    foreach ($teile as $t) {
        if ($t === '.' || $t === '..' || mb_strlen($t) > 200) {
            $fail(422, 'target_invalid', 'pfad');
        }
    }
    $name = is_string($z['name'] ?? null) ? trim((string)preg_replace('/[\x00-\x1f\x7f]/', '', $z['name'])) : '';
    $dirNorm = '/' . ($teile ? implode('/', $teile) . '/' : '');
    // ursprünglicher Ordner-Verweis (mit Hub-Kennung) für verbundene Hubs; nur bei der Form {ref}, mit normalisiertem Pfad
    $folder = '';
    if (is_string($z['ref'] ?? null) && $z['ref'] !== '') {
        $pp = explode(':', $z['ref'], 4);
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,251}\z/', $pp[1] ?? '') !== 1) {
            $fail(422, 'target_invalid', 'hub');
        }
        $folder = 'ff:' . $pp[1] . ':' . $repo . ':' . $dirNorm;
    }
    return ['repo' => $repo, 'dir' => $dirNorm, 'folder' => $folder, 'name' => mb_substr($name, 0, 200)];
};
$soft = false;   // beim Auflisten (cfs-vorlagen) werfen Fehler statt die Anfrage zu beenden, damit pro Datei gefangen wird
$failX = static function (int $code, string $error, string $hint = '') use ($fail, &$soft): never {
    if ($soft) {
        throw new RuntimeException($error . ($hint !== '' ? ': ' . $hint : ''));
    }
    $fail($code, $error, $hint);
};
/**
 * Zierobjekt aus fremder Vorlage (PPTX/.cfs/Layout-Satz) bereinigen: nur Typen rect/ellipse/shape/image/line und nur erlaubte Felder je Typ
 * mit streng geprüften Werten (Zahl, Farbe, Aufzählung, asset-Verweis); alles andere wird verworfen. null = Objekt weglassen.
 */
$decorOk = static function ($o): ?array {
    if (!is_array($o) || !in_array($o['type'] ?? '', ['rect', 'ellipse', 'shape', 'image', 'line'], true)) {
        return null;
    }
    $num = static fn($v): bool => (is_int($v) || is_float($v)) && is_finite((float)$v);
    $out = ['type' => $o['type']];
    foreach (['x', 'y', 'w', 'h'] as $k) {
        if (!$num($o[$k] ?? null)) {
            return null;
        }
        $out[$k] = $o[$k];
    }
    foreach (['rotation', 'opacity', 'strokeWidth', 'gradAlpha1', 'gradAlpha2', 'gradAngle', 'starPoints', 'cornerRadius', 'radius'] as $k) {
        if ($num($o[$k] ?? null)) {
            $out[$k] = $o[$k];
        }
    }
    foreach (['stroke', 'fill', 'gradColor1', 'gradColor2'] as $k) {
        if (is_string($o[$k] ?? null) && preg_match(SF_IMPORT_COLOR_RE, $o[$k]) === 1) {
            $out[$k] = $o[$k];
        }
    }
    foreach (['fillType', 'shapeType', 'arrowStyle', 'bracketStyle', 'bubbleStyle'] as $k) {
        if (is_string($o[$k] ?? null) && preg_match('/^[a-z0-9-]{1,30}\z/', $o[$k]) === 1) {
            $out[$k] = $o[$k];
        }
    }
    foreach (['spiegelH', 'spiegelV'] as $k) {
        if (($o[$k] ?? null) === true) {
            $out[$k] = true;
        }
    }
    if (is_array($o['gradStops'] ?? null) && array_is_list($o['gradStops']) && count($o['gradStops']) <= 20) {
        $stops = [];
        foreach ($o['gradStops'] as $st) {
            $row = [];
            foreach ((is_array($st) ? $st : []) as $sk => $sv) {
                if (is_string($sk) && preg_match('/^[a-zA-Z]{1,10}\z/', $sk) === 1 && ($num($sv) || (is_string($sv) && preg_match(SF_IMPORT_COLOR_RE, $sv) === 1))) {
                    $row[$sk] = $sv;
                }
            }
            $stops[] = $row;
        }
        $out['gradStops'] = $stops;
    }
    if ($o['type'] === 'image') {
        if (!is_string($o['src'] ?? null) || preg_match(SF_IMPORT_ASSET_RE, $o['src']) !== 1) {
            return null;
        }
        $out['src'] = $o['src'];
    }
    return $out;
};
$bgOk = static function ($bg): array {
    $v = is_array($bg) ? (string)($bg['value'] ?? '') : '';
    $t = is_array($bg) ? (string)($bg['type'] ?? '') : '';
    if (($t === 'color' && preg_match('/^#[0-9a-fA-F]{3,8}\z/', $v) === 1) || ($t === 'image' && preg_match(SF_IMPORT_ASSET_RE, $v) === 1)
        || ($t === 'gradient' && preg_match('/^[a-z-]{1,30}\([0-9a-z%., #()-]{1,300}\)\z/', $v) === 1)) {
        return ['type' => $t, 'value' => $v];
    }
    return ['type' => 'color', 'value' => '#111111'];
};
/** Textobjekt (Platzhalter) aus fremder Vorlage bereinigen: Positivliste, `text` wird geleert (kommt vom Aufrufer). null = verwerfen. */
$textOk = static function ($o): ?array {
    if (!is_array($o) || ($o['type'] ?? '') !== 'text') {
        return null;
    }
    $num = static fn($v): bool => (is_int($v) || is_float($v)) && is_finite((float)$v);
    $out = ['type' => 'text', 'text' => '', 'animType' => 'none', 'animOrder' => 1];
    foreach (['x', 'y', 'w', 'h'] as $k) {
        if (!$num($o[$k] ?? null)) {
            return null;
        }
        $out[$k] = $o[$k];
    }
    foreach (['rotation', 'opacity', 'fontSize', 'lineHeight', 'letterSpacing'] as $k) {
        if ($num($o[$k] ?? null)) {
            $out[$k] = $o[$k];
        }
    }
    if (is_string($o['fontFamily'] ?? null) && preg_match('/^[\p{L}\p{N} \-]{1,60}\z/u', $o['fontFamily']) === 1) {
        $out['fontFamily'] = $o['fontFamily'];
    }
    if (is_string($o['color'] ?? null) && preg_match(SF_IMPORT_COLOR_RE, $o['color']) === 1) {
        $out['color'] = $o['color'];
    }
    if (is_string($o['fontWeight'] ?? null) && preg_match('/^(normal|bold|[1-9]00)\z/', $o['fontWeight']) === 1) {
        $out['fontWeight'] = $o['fontWeight'];
    }
    foreach (['align' => ['left', 'center', 'right', 'justify'], 'verticalAlign' => ['top', 'middle', 'bottom']] as $k => $allowed) {
        if (in_array($o[$k] ?? null, $allowed, true)) {
            $out[$k] = $o[$k];
        }
    }
    foreach (['italic', 'underline', 'strikethrough', 'uppercase', 'smallCaps', 'autoGrow'] as $k) {
        if (is_bool($o[$k] ?? null)) {
            $out[$k] = $o[$k];
        }
    }
    if (is_string($o['setRole'] ?? null) && preg_match('/^[a-z0-9_]{1,40}\z/', $o['setRole']) === 1) {
        $out['setRole'] = $o['setRole'];
    }
    return $out;
};
/** Rollen-Textobjekte einer vorbereiteten Layout-Folie: Liste von [Rolle, Objekt] (nur Rollen für Bibelverse und Inhalte). */
$rollenPaare = static function (array $prep): array {
    $pairs = [];
    foreach ((array)($prep['objects'] ?? []) as $o) {
        if (is_array($o) && ($o['type'] ?? '') === 'text' && is_string($o['setRole'] ?? null) && $o['setRole'] !== '') {
            $pairs[] = [LayoutSet::canonicalLogosRole($o['setRole']), $o];
        }
    }
    return $pairs;
};
/**
 * Mehrfach vorkommende Rollen (4.35.0): je Familie (ref = scripture_ref, verse = scripture_verse/-inline/-block, content = normal/list_item/lighttext)
 * die Platzhalter in Lesereihenfolge (oben → unten, bei gleicher Höhe links → rechts, Toleranz eine halbe Zeilenhöhe). Nummerierte Rollen
 * (scripture_ref_2, scripture_verse_1 …) haben Vorrang vor der Reihenfolge. @return array{ref:list<array>,verse:list<array>,content:list<array>}
 */
$slotsAus = static function (array $pairs) use ($textOk): array {
    $fam = ['scripture_ref' => 'ref', 'scripture_verse' => 'verse', 'scripture_inline' => 'verse', 'scripture_block' => 'verse',
        'normal' => 'content', 'list_item' => 'content', 'lighttext' => 'content'];
    $groups = ['ref' => [], 'verse' => [], 'content' => []];
    foreach ($pairs as [$role, $o]) {
        $base = LayoutSet::splitNumberedRole($role)[0];
        $c = isset($fam[$base]) ? $textOk(['setRole' => $role] + $o) : null;
        if ($c !== null) {
            $groups[$fam[$base]][] = $c;
        }
    }
    $out = [];
    foreach ($groups as $g => $items) {   // Reihenfolge und nummerierte Rollen: gemeinsame Regel in LayoutSet (auch Editor und Import-Befüllen)
        $out[$g] = array_map(static fn($o) => ['setRole' => LayoutSet::splitNumberedRole((string)$o['setRole'])[0]] + $o, LayoutSet::placeholderOrder($items));
    }
    return $out;
};
/** Platzhalterzahl je Layout für StudyForge: verse = Bibelverse je Folie, content = Inhaltsfelder. */
$slotsZahlen = static fn(array $sl): array => ['verse' => max(count($sl['ref']), count($sl['verse'])), 'content' => count($sl['content'])];
/**
 * Folien eines Layout-Satzes bzw. einer Vorlagen-.cfs als Layouts im Format einer PPTX-Vorlage (Titel-/Textfeld aus den Rollen oder,
 * ohne Rollen, nach Grösse/Lage der Textobjekte; Rest = Zierobjekte). Je Folie ein Layout; `n` = Nummer (1…), `label` = Beschriftung.
 */
$layoutsAusFolien = static function (array $slides, string $dateiName = '') use ($failX, $decorOk, $bgOk, $rollenPaare, $slotsAus, $slotsZahlen): array {
    $col = static fn($c) => is_string($c) && preg_match('/^#[0-9a-fA-F]{6}\z/', $c) === 1 ? strtoupper(substr($c, 1)) : '';
    $stil = static fn(array $o) => ['sz' => (float)($o['fontSize'] ?? 54), 'b' => ($o['fontWeight'] ?? '') === 'bold', 'i' => !empty($o['italic']),
        'c' => $col($o['color'] ?? ''), 'f' => (string)($o['fontFamily'] ?? '')];
    $box = static fn(array $o) => ['x' => (int)($o['x'] ?? 0), 'y' => (int)($o['y'] ?? 0), 'w' => max(10, (int)($o['w'] ?? 100)), 'h' => max(10, (int)($o['h'] ?? 100))];
    $layouts = [];
    $seen = [];
    $slides = array_slice(array_values($slides), 0, 100);
    foreach ($slides as $n0 => $slide) {
        $key = LayoutSet::resolveSlideLayoutKey($slide);
        if ($key === '') {
            $key = 'slide_' . ($n0 + 1);
        }
        $prep = LayoutSet::prepareLayoutSlide($slide);
        $title = null;
        $body = null;
        $subObj = null;
        $decor = [];
        $texts = [];
        foreach ((array)($prep['objects'] ?? []) as $o) {
            if (!is_array($o)) {
                continue;
            }
            $role = LayoutSet::canonicalLogosRole((string)($o['setRole'] ?? ''));
            if ($role !== '' && ($o['type'] ?? '') === 'text') {
                if (str_starts_with($role, 'heading') || $role === 'document_title') {
                    $rank = $role === 'heading1' ? 0 : ($role === 'document_title' ? 1 : 2);
                    if ($title === null || $rank < $title[0]) {
                        $title = [$rank, $o];
                    }
                } elseif (in_array($role, ['normal', 'list_item', 'lighttext'], true) && $body === null) {
                    $body = $o;
                } elseif ($role === 'subtitle' && $subObj === null) {
                    $subObj = $o;   // Layout «Titel»: der Untertitel ist das Textfeld
                }
                continue;
            }
            if (($o['type'] ?? '') === 'text') {
                $texts[] = $o;   // Platzhaltertexte ohne Rolle: nicht übernehmen, ohne Rollen nur für die Lage-Schätzung
                continue;
            }
            $o = $decorOk($o);   // nur erlaubte Typen und Felder mit geprüften Werten
            if ($o === null) {
                continue;
            }
            $o['id'] = 'o' . bin2hex(random_bytes(4));
            $decor[] = $o;
        }
        if ($body === null && $subObj !== null) {
            $body = $subObj;
        }
        if ($body === null && $title !== null && $texts) {   // Layout «Überschrift und Inhalt»: Inhaltsfeld ohne Rolle (grösste Textfläche) gibt Lage und Schrift
            usort($texts, static fn($a, $b) => ((float)($b['w'] ?? 0) * (float)($b['h'] ?? 0)) <=> ((float)($a['w'] ?? 0) * (float)($a['h'] ?? 0)));
            $body = $texts[0];
        }
        if ($title === null && $body === null && $texts) {   // ohne Rollen: grösste Schrift = Titel, grösste Fläche der übrigen = Text
            usort($texts, static fn($a, $b) => (float)($b['fontSize'] ?? 0) <=> (float)($a['fontSize'] ?? 0));
            if (count($texts) >= 2) {
                $title = [0, array_shift($texts)];
                usort($texts, static fn($a, $b) => ((float)($b['w'] ?? 0) * (float)($b['h'] ?? 0)) <=> ((float)($a['w'] ?? 0) * (float)($a['h'] ?? 0)));
                $body = $texts[0];
            } else {
                $body = $texts[0];
            }
        }
        $bg = $bgOk($prep['background'] ?? null);
        $bgHex = ($bg['type'] ?? '') === 'color' ? $col($bg['value'] ?? '') : '';
        $titleObj = $title[1] ?? null;
        // Anzeigename wie im Editor (LayoutSet::slideLabel: Beschriftung → layoutKey → Rolle); nur wenn alles leer ist: Dateiname + Nummer
        $label = LayoutSet::slideLabel($slide);
        if ($dateiName !== '' && $label === t('editor.unnamed_slide')) {
            $label = count($slides) === 1 ? $dateiName : $dateiName . ' ' . ($n0 + 1);
        }
        $label = mb_substr($label, 0, 100);
        $seen[mb_strtolower($label)] = ($seen[mb_strtolower($label)] ?? 0) + 1;
        if ($seen[mb_strtolower($label)] > 1) {
            $label .= ' (' . $seen[mb_strtolower($label)] . ')';   // doppelte Namen: « (2)», « (3)»
        }
        $slotObjs = $slotsAus($rollenPaare($prep));
        $layouts[] = ['name' => $key, 'slideId' => (string)($slide['id'] ?? ''), 'label' => $label, 'n' => $n0 + 1, 'slotObjs' => $slotObjs, 'slots' => array_merge($slotsZahlen($slotObjs), ['content' => max(count($slotObjs['content']), $body ? 1 : 0)]), 'background' => $bg, 'objects' => array_slice($decor, 0, 200),
            'titleRole' => $titleObj ? LayoutSet::splitNumberedRole(LayoutSet::canonicalLogosRole((string)($titleObj['setRole'] ?? '')))[0] : '',
            'bodyRole' => $body ? LayoutSet::splitNumberedRole(LayoutSet::canonicalLogosRole((string)($body['setRole'] ?? '')))[0] : '',
            'title' => $titleObj ? $box($titleObj) : null, 'body' => $body ? $box($body) : null,
            'titleStil' => $titleObj ? $stil($titleObj) : [], 'bodyStil' => $body ? $stil($body) : [],
            'bg' => $bgHex !== '' ? $bgHex : '111111', 'fg' => ($body ? $col($body['color'] ?? '') : '') ?: 'FFFFFF', 'accent' => 'F2C14E'];
    }
    if (!$layouts) {
        $failX(422, 'layoutset_empty');
    }
    return $layouts;
};
/** Layout-Satz von SlideForge als «Vorlage» (nur eigene/geteilte). */
$vorlageAusSatz = static function (string $setId, string $person) use ($fail, $layoutsAusFolien): array {
    if (preg_match('/^[a-f0-9]{1,64}\z/', $setId) !== 1 || !Presentation::exists($setId) || !LayoutSet::isLayoutSet($setId)
        || !Presentation::canUseTemplate($setId, $person)) {
        $fail(404, 'layoutset_not_found');   // fehlt oder nicht sichtbar: gleiche Antwort
    }
    $meta = Presentation::getMeta($setId) ?? [];
    return ['kind' => 'set', 'file' => null, 'set' => $setId, 'name' => (string)($meta['title'] ?? ''), 'width' => max(100, (int)($meta['width'] ?? 1920)),
        'height' => max(100, (int)($meta['height'] ?? 1080)), 'layouts' => $layoutsAusFolien((array)(Presentation::getSlides($setId)['slides'] ?? []))];
};
/** FileForge-Verweis auf eine Datei prüfen (kein Ordner, keine Pfad-Tricks). @return array{repo:string,path:string,dir:bool} */
$checkFileRef = static function (string $ref, string $ext) use ($failX): array {
    $loc = FfFile::parseRef($ref);
    if ($loc === null || $loc['dir'] || preg_match('/\.' . $ext . '\z/i', $loc['path']) !== 1 || preg_match('//u', $ref) !== 1 || str_contains($ref, '\\')) {
        $failX(422, 'template_invalid', 'ref muss eine .' . $ext . '-Datei sein');
    }
    foreach (explode('/', $loc['path']) as $seg) {
        if ($seg === '.' || $seg === '..') {
            $failX(422, 'template_invalid', 'pfad');
        }
    }
    return $loc;
};
/** Vorlagen-.cfs aus FileForge holen (als die Person, FileForge prüft das Leserecht), ZIP prüfen, Layouts = Folien. */
$zipHint = ['zip_too_large' => 'entpackt über 300 MB', 'zip_part_too_large' => 'ein Teil über 50 MB (XML 5 MB)', 'zip_too_many' => 'zu viele Dateien', 'zip_ratio' => 'verdächtig hohe Kompression', 'zip_path' => 'ungültiger Pfad im ZIP', 'zip_invalid' => 'kein gültiges ZIP'];
$loadVorlageCfs = static function (string $ref, string $person) use ($failX, $checkFileRef, $layoutsAusFolien, $zipHint): array {
    $loc = $checkFileRef($ref, 'cfs');
    // Lesen als die Person über FileForge (auch verbundene Hubs); die Codes von FileForge bleiben erhalten (Hinweis), damit der Nutzer den Grund sieht
    $tmpCfs = (string)tempnam(sys_get_temp_dir(), 'sf-ff-');
    register_shutdown_function(static function () use ($tmpCfs): void {
        if ($tmpCfs !== '' && is_file($tmpCfs)) {
            @unlink($tmpCfs);
        }
    });
    $rd = FfFile::read($person, $ref, '', $tmpCfs, SF_IMPORT_MAX_CFS);
    if (empty($rd['ok'])) {
        $e = (string)$rd['error'];
        if ($e === 'too_large') {
            $failX(413, 'template_too_large');
        }
        if (in_array($e, ['no_access', 'no_person', 'gone'], true)) {
            $failX(403, 'template_denied');
        }
        $failX(502, 'template_fetch_failed', in_array($e, ['read_only', 'ref_unavailable', 'peer_timeout', 'unreachable', 'changed'], true) ? $e : '');
    }
    $t = ['path' => $tmpCfs, 'name' => $rd['name'] !== '' ? $rd['name'] : basename((string)(FfFile::parseRef($ref)['path'] ?? '')), 'size' => (int)@filesize($tmpCfs)];
    $ok = false;
    try {
        $z = PptxImporter::pruefeZip($t['path']);
        if ($z !== '') {
            $failX(422, 'template_invalid', $zipHint[$z] ?? $z);
        }
        $r = CfsFile::vorlageLesen($t['path']);
        if (empty($r['ok'])) {
            $failX(422, 'template_invalid', (string)$r['error']);
        }
        $name = (string)preg_replace('/\.cfs\z/i', '', basename($loc['path']));
        $ok = true;
        return ['kind' => 'cfs', 'file' => $t['path'], 'ref' => $ref, 'name' => mb_substr($name, 0, 200),
            'width' => (int)($r['meta']['width'] ?? 1920), 'height' => (int)($r['meta']['height'] ?? 1080),
            'layouts' => $layoutsAusFolien($r['slides'], mb_substr($name, 0, 80))];
    } finally {
        if (!$ok) {
            @unlink($t['path']);   // Fehlerfall: keine Zwischendatei zurücklassen
        }
    }
};
if (!is_array($in)) {
    $fail(400, 'bad_request');
}
@set_time_limit(120);   // Vorlage lesen/bauen darf länger dauern als die 30 s der Vorgabe (Proxy: fastcgi_read_timeout 300)
$action = $in['action'] ?? '';
if ($action === 'vorlagen') {   // 4.33.0, nur lesen: Layout-Sätze der Person (eigene + geteilte) und Import-Vorlagen
    [$mine, $shared] = LayoutSet::listForUser($person);
    $sets = [];
    foreach ([['mine', $mine], ['shared', $shared]] as [$kind, $list]) {
        foreach (array_slice($list, 0, 200) as $m) {
            $sid = (string)($m['id'] ?? '');
            if (preg_match('/^[a-f0-9]{1,64}\z/', $sid) !== 1) {
                continue;
            }
            $lay = [];
            foreach (array_slice(LayoutSet::layoutsInOrder($sid), 0, 100) as $sl) {
                $key = LayoutSet::resolveSlideLayoutKey($sl);
                if ($key !== '') {
                    $lay[] = ['key' => $key, 'title' => LayoutSet::slideLabel($sl), 'slots' => $slotsZahlen($slotsAus($rollenPaare(LayoutSet::prepareLayoutSlide($sl))))];
                }
            }
            $sets[] = ['id' => $sid, 'title' => (string)($m['title'] ?? ''), 'access' => $kind, 'width' => (int)($m['width'] ?? 1920),
                'height' => (int)($m['height'] ?? 1080), 'layouts' => $lay];
        }
    }
    $imp = [];
    foreach (array_slice(SermonImportTemplate::listAll(), 0, 100) as $t) {
        if (!is_array($t) || !is_string($t['id'] ?? null)) {
            continue;
        }
        $el = [];
        foreach (SermonImportTemplate::elementMap($t) as $type => $pl) {
            $el[] = ['type' => $type, 'target' => (string)($pl['target'] ?? 'skip')];
        }
        $imp[] = ['id' => $t['id'], 'name' => (string)($t['name'] ?? ''), 'elements' => $el];
    }
    return ['ok' => true, 'layoutSets' => $sets, 'importTemplates' => $imp];
}
if ($action === 'cfs-vorlagen') {   // nur lesen: .cfs-Vorlagen eines FileForge-Ordners (als die Person); mit layouts:true auch deren Layouts
    $dirRef = is_string($in['ref'] ?? null) ? $in['ref'] : '';
    $loc = FfFile::parseRef($dirRef);
    if ($loc === null || !$loc['dir'] || str_contains($dirRef, '\\') || preg_match('#(^|/)\.\.?(/|$)#', $loc['path']) === 1) {
        $fail(422, 'target_invalid', 'ref muss ein Ordner-Verweis sein');
    }
    $ls = FfFile::listing($person, $dirRef, ['cfs']);
    if (!$ls['ok']) {
        $fail(502, 'target_failed', preg_match('/^[a-z0-9_]{1,40}\z/i', $ls['error']) === 1 ? $ls['error'] : 'unknown');
    }
    $items = [];
    $t0 = microtime(true);
    $fetched = 0;   // Summe der geholten Dateien (Byte-Budget 300 MB; jede Datei wird sofort wieder gelöscht)
    foreach (array_slice(array_values(array_filter($ls['items'], static fn($i) => !$i['isDir'] && preg_match('/\.cfs\z/i', $i['name']) === 1)), 0, 100) as $i => $it) {
        $row = ['name' => $it['name'], 'ref' => $it['ref'], 'mtime' => $it['mtime']];
        if (!empty($in['layouts']) && $i < 20 && microtime(true) - $t0 < 40 && $fetched < 314572800) {
            try {
                $soft = true;
                $v = $loadVorlageCfs($it['ref'], $person);
                $fetched += (int)@filesize($v['file']);
                $row['layouts'] = array_map(static fn($l) => ['n' => $l['n'], 'key' => $l['name'], 'title' => $l['label'], 'slots' => $l['slots']], $v['layouts']);
                @unlink($v['file']);
            } catch (Throwable $e) {
                $row['layouts'] = null;
            }
            $soft = false;
        }
        $items[] = $row;
    }
    return ['ok' => true, 'ref' => $dirRef, 'items' => $items];
}
$setId = $in['layoutSet'] ?? null;
if ($setId !== null && (!is_string($setId) || trim($setId) === '')) {
    $fail(422, 'layoutset_invalid');
}
if ($setId !== null && ($in['vorlage'] ?? null) !== null) {
    $fail(422, 'template_conflict', 'layoutSet und vorlage schliessen sich aus');
}
$vorlage = null;   // 4.33.0: optionale Vorlage {name, data} (PPTX/POTX) oder Layout-Satz von SlideForge (layoutSet)
if (($in['vorlage'] ?? null) !== null) {
    if (is_array($in['vorlage']) && is_string($in['vorlage']['ref'] ?? null) && !isset($in['vorlage']['data'])) {
        $vorlage = $loadVorlageCfs($in['vorlage']['ref'], $person);   // .cfs aus FileForge (Rechte der Person)
    } else {
        $vorlage = $loadVorlage($in['vorlage']);   // Referenz: gibt die Base64-Daten nach dem Decodieren frei
    }
    $in['vorlage'] = null;
} elseif ($setId !== null) {
    $vorlage = $vorlageAusSatz(trim($setId), $person);
}
if ($vorlage !== null) {   // Grösse der Vorlage: 100…20 000 px, Seitenverhältnis höchstens 10:1
    $vw = (int)$vorlage['width'];
    $vh = (int)$vorlage['height'];
    if ($vw < 100 || $vh < 100 || $vw > 20000 || $vh > 20000 || $vw / $vh > 10 || $vh / $vw > 10) {
        $fail(422, 'template_invalid', 'Foliengrösse ausserhalb 100–20 000 px oder Seitenverhältnis über 10:1');
    }
}
if ($action === 'layouts') {   // nur lesen: Layout-Namen der Vorlage, nichts wird angelegt
    if ($vorlage === null || $vorlage['kind'] === 'set') {
        $fail(400, 'bad_request', 'vorlage fehlt');
    }
    return ['ok' => true, 'template' => ['name' => $vorlage['name'], 'width' => $vorlage['width'], 'height' => $vorlage['height'],
        'layouts' => array_map(static fn($i, $l) => ['n' => $l['n'] ?? $i + 1, 'key' => $l['name'], 'title' => $l['label'] ?? $l['name'], 'slots' => $l['slots'] ?? ['verse' => 0, 'content' => $l['body'] ? 1 : 0]], array_keys($vorlage['layouts']), $vorlage['layouts'])]];
}
if ($action !== '' && $action !== 'import') {
    $fail(400, 'bad_request');
}
if (!is_array($in['slides'] ?? null) || !array_is_list($in['slides'])) {
    $fail(400, 'bad_request');
}
if (count($in['slides']) > SF_IMPORT_MAX_SLIDES) {
    $fail(422, 'limit');
}
$ziel = ($in['ziel'] ?? null) !== null ? $parseZiel($in['ziel']) : null;   // 4.33.0: optionales Speicherziel in FileForge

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
// Vorlage (4.33.0): Rechengrösse bleibt 1920 breit, die Folien werden am Ende auf die Grösse der Vorlage umgerechnet ($k)
$k = 1.0;
$byName = [];
$byAlnum = [];
$defaultL = null;
$inhaltL = null;   // Layout «Überschrift und Inhalt» (Standard für Listen und ohne Layoutangabe)
$warn = [];
/** Layoutname vergleichbar machen: Unicode-NFC, Leerraum (auch NBSP) zusammenfassen, klein, Umlaute als ae/oe/ue/ss. */
$normName = static function (string $t): string {
    if (class_exists('Normalizer')) {
        $t = (string)Normalizer::normalize($t, Normalizer::FORM_C);
    }
    $t = trim((string)preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $t));
    return strtr(mb_strtolower($t), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
};
$alnumName = static fn(string $t): string => (string)preg_replace('/[^a-z0-9]+/', '', $normName($t));
if ($vorlage !== null) {
    $k = $vorlage['width'] / 1920;
    $W = 1920;
    $H = max(200, min(6000, (int)round(1920 * $vorlage['height'] / $vorlage['width'])));
    foreach ($vorlage['layouts'] as $l) {
        foreach (array_filter([$l['name'], $l['label'] ?? null], static fn($x) => is_string($x) && $x !== '') as $nm) {   // Schlüssel und Beschriftung
            $byName[$normName($nm)] ??= $l;
            $byAlnum[$alnumName($nm)] ??= $l;   // «ueberschrift_und_inhalt» = «Überschrift und Inhalt»
        }
    }
    // Aliase (StudyForge-/PowerPoint-Namen)
    foreach (['titel und inhalt' => 'ueberschrift und inhalt', 'title and content' => 'ueberschrift und inhalt', 'title slide' => 'titel', 'section header' => 'abschnitt'] as $alias => $target) {
        if (!isset($byName[$alias]) && isset($byName[$target])) {
            $byName[$alias] = $byName[$target];
        }
    }
    $inhaltL = $byName['ueberschrift und inhalt'] ?? null;
    if ($inhaltL === null) {
        foreach ($vorlage['layouts'] as $lc) {
            if (preg_match('/inhalt/i', (string)$lc['name']) === 1 && stripos((string)$lc['name'], 'zwei') === false) {
                $inhaltL = $lc;
                break;
            }
        }
    }
    foreach ($vorlage['layouts'] as $l) {
        if (isset($l['n'])) {
            $byName[(string)$l['n']] ??= $l;   // … und die Nummer der Folie (1 = erste)
        }
    }
    // Standardlayout: «Überschrift und Inhalt», sonst erstes mit Titel und Inhaltsrolle (nie «Titel»/«Abschnitt» nur wegen des Untertitelfelds)
    $inhaltRolle = static fn($l) => in_array($l['bodyRole'] ?? '', ['normal', 'list_item', 'lighttext'], true);
    $defaultL = $inhaltL;
    foreach ($defaultL === null ? [static fn($l) => $l['title'] && $inhaltRolle($l), static fn($l) => (bool)$inhaltRolle($l), static fn($l) => $l['title'] && $l['body'], static fn($l) => (bool)$l['body'], static fn($l) => true] : [] as $pred) {
        foreach ($vorlage['layouts'] as $l) {
            if ($pred($l)) {
                $defaultL = $l;
                break 2;
            }
        }
    }
}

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

$obj = static function (string $text, int $x, int $y, int $w, int $h, int $fs, array $o = []) use (&$font, &$fg): array {
    return array_merge([
        'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'text', 'rotation' => 0, 'opacity' => 1, 'animType' => 'none', 'animOrder' => 1,
        'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'text' => $text, 'fontFamily' => $font, 'fontSize' => $fs, 'fontWeight' => 'normal',
        'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false,
        'color' => $fg, 'align' => 'left',
    ], $o);
};
/** Bilder einer Folie in ein Raster legen (Bild + Untertitel); $top = obere Kante des Bildbereichs. */
$layoutImages = static function (array $imgs, int $top, int $mx = 100, ?int $mw = null, ?int $bottom = null) use ($W, $H, $obj, &$size): array {
    $n = count($imgs);
    $cols = (int)ceil(sqrt($n * $W / max(1, $H - $top)));
    $cols = max(1, min($n, $cols));
    $rows = (int)ceil($n / $cols);
    $mw ??= $W - 2 * $mx;
    $bottom ??= $H - 40;
    $cw = intdiv($mw, $cols);
    $ch = intdiv($bottom - $top, $rows);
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
    if (count(array_unique(array_map('strval', $cw))) === 1) {   // keine eigenen Breiten: Anteile nach Textlänge (kurze Spalten schmal), 12–65 %
        $w = [];
        for ($c = 0; $c < $cols; $c++) {
            $sum = 0;
            $cnt = 0;
            foreach ($rows as $row) {
                if (($row[$c] ?? '') !== '') {
                    $sum += mb_strlen((string)$row[$c]);
                    $cnt++;
                }
            }
            $w[$c] = max(6.0, $cnt ? $sum / $cnt : 6.0);
        }
        for ($pass = 0; $pass < 3; $pass++) {
            $tot = array_sum($w);
            $w = array_map(static fn($x) => max(0.12, min(0.65, $x / $tot)), $w);
        }
        $tot = array_sum($w);
        $cw = array_map(static fn($x) => round($x / $tot, 4), $w);
    }
    return [$rows, $cw, $cell($t['caption'] ?? '', 500), (bool)$kopf];
};
/** Zeitstrahl prüfen und bereinigen: Ereignisse im Modell des Editors. */
/** Inline-Markdown in Ereignistexten: fett/kursiv-Zeichen entfernen (der Zeichner kennt nur ganze Zeilen fett). Ein fetter Anfang («**Alter 8:** Text») wird zum fetten Titel. */
$mdInline = static function (string $t): string {
    $t = (string)preg_replace('/\*\*(.+?)\*\*/su', '$1', $t);
    $t = (string)preg_replace('/(?<![*\w])\*(?![\s*])(.+?)(?<![\s*])\*(?![*\w])/su', '$1', $t);
    return trim((string)preg_replace('/(?<!\w)__(.+?)__(?!\w)/su', '$1', $t));
};
$checkTimeline = static function ($tl) use ($cell, $fail, $mdInline): array {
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
        if ($title === '' && preg_match('/\A\*\*(.+?)\*\*[ \t]*(.*)\z/su', $text, $mb) === 1) {
            $title = trim($mb[1]);   // fetter Anfang → fetter Titel
            $text = trim($mb[2]);
        }
        [$label, $sub, $title, $text] = [$mdInline($label), $mdInline($sub), $mdInline($title), $mdInline($text)];
        if ($label === '' && $text === '' && $title === '') {
            continue;
        }
        $out[] = ['label' => $label, 'sub' => $sub, 'title' => $title, 'text' => $text, 'cat' => 'c1', 'side' => 'auto', 'order' => count($out) + 1];
    }
    return $out;
};
/** Zeilen eines Textes bei Breite `$w` (Zeichenbreite 0.55, fett 0.6 der Schriftgrösse), wie SfTimeline.wrap/TimelineRenderer::wrap geschätzt. */
$estLines = static function (string $t, float $w, float $size, bool $bold = false): int {
    $cw = max(1.0, $size * ($bold ? 0.6 : 0.55));
    $w = max($cw, $w);
    $lines = 0;
    foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $t)) as $para) {
        $words = preg_split('/\s+/u', trim($para), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$words) {
            $lines++;
            continue;
        }
        $cur = 0.0;
        $lines++;
        foreach ($words as $wd) {
            $wl = mb_strlen($wd) * $cw;
            if ($cur === 0.0) {
                $cur = $wl;
            } elseif ($cur + $cw + $wl <= $w) {
                $cur += $cw + $wl;
            } else {
                $lines++;
                $cur = $wl;
            }
            while ($cur > $w) {   // zu langes Wort bricht um
                $lines++;
                $cur -= $w;
            }
        }
    }
    return $lines;
};
/**
 * Tabelle in die Fläche einpassen (4.39.4): grösste Schrift (40 … 12 px bei 1920 Breite), bei der alle Zeilen in `$availH` passen; danach
 * Zellenrand so, dass die Zeilen die Fläche füllen (Text in der Zelle vertikal mittig).
 * @param list<list<string>> $rows @param list<float> $cw Anteile (Summe 1)
 * @return array{fs:int,pad:int,totH:int,small:bool}
 */
$fitTable = static function (array $rows, bool $head, array $cw, float $availH, float $areaW, ?int $forceFs = null) use ($estLines): array {
    $R = count($rows);
    $best = null;
    for ($fs = $forceFs ?? 40; $fs >= ($forceFs ?? 12); $fs -= 2) {
        $pad = (int)round($fs * 0.35);
        $tot = 0.0;
        foreach ($rows as $ri => $row) {
            $mx = 1;
            foreach ($row as $ci => $c) {
                $mx = max($mx, $estLines((string)$c, $areaW * ($cw[$ci] ?? 1.0) - 2 * $pad - 4, $fs, $head && $ri === 0));
            }
            $tot += $mx * $fs * 1.25 + 2 * $pad;
        }
        if ($tot <= $availH || $fs === 12 || $forceFs !== null) {   // mit `$forceFs`: gemeinsame Schrift aller Tabellen (4.39.9), nur Rand und Höhe rechnen
            $best = ['fs' => $fs, 'pad' => $pad, 'tot' => $tot];
            break;
        }
    }
    $fs = $best['fs'];
    $lineSum = $best['tot'] - 2 * $best['pad'] * $R;
    $pad = (int)max($best['pad'], min((int)round($fs * 1.0), (int)floor(($availH - $lineSum) / (2 * max(1, $R)))));   // Fläche füllen, Rand begrenzt
    $totH = (int)round($lineSum + 2 * $pad * $R);
    return ['fs' => $fs, 'pad' => $pad, 'totH' => min($totH, (int)$availH), 'small' => $fs < 22];
};
/**
 * Zeitstrahl einpassen (4.39.4): grösste Beschriftungsgrösse (Vorgabe nach Anzahl, dann kleiner bis mindestens 22 px), bei der kein Kasten über die
 * Strahlhälfte hinausragt. Gerechnet wie der Zeichner (Kastenbreite = 2 Plätze − Abstand, Platz = Breite / Anzahl, Abstand zum Strahl wächst mit den Bezeichnungen).
 * @param list<array<string,mixed>> $evs @return array{lab:int,gap:int,dense:bool}
 */
$fitTimeline = static function (array $evs, float $W, float $H) use ($estLines): array {
    $n = max(1, count($evs));
    $gap = 28;
    $arrow = 21.0;
    $slot = ($W - $arrow) / $n;
    $dotR = 12.0;
    $axEnd = $W - $arrow;
    $lab0 = (int)max(22, min(32, 36 - $n * 0.5));
    for ($lab = $lab0; $lab >= 22; $lab -= 2) {
        $title = (int)round($lab * 0.85);
        $text = (int)round($lab * 0.75);
        $pad = (int)round($text * 0.55);
        $ss = (int)round($lab * 0.65);
        // Kastenbreite/Ebenen wie der Zeichner (gap > 0, ab drei Ereignissen): gleiche Breite, mittig, gleichmässig verteilt
        $lv = 1;
        if ($n >= 3) {
            $bwFor = static fn(int $k): float => ($k * $axEnd - $gap * ($n - 1)) / ($n - 1 + $k);
            $lv = (min($W * 0.4, $bwFor(2)) >= 300 || $n < 5) ? 1 : 2;
            $bw = max(120.0, min($W * 0.4, $bwFor($lv * 2)));
        } else {
            $bw = min($W * 0.4, $slot * 2 - $gap);
        }
        $tw = $bw - 2 * $pad;
        $lblMax = 0.0;
        $lvH = [];
        $cnt = ['t' => 0, 'b' => 0];
        foreach ($evs as $i => $e) {
            $lblMax = max($lblMax, $estLines((string)$e['label'], $slot * 0.96, $lab, true) * $lab * 1.15 + ((string)$e['sub'] !== '' ? $estLines((string)$e['sub'], $slot * 0.96, $ss) * $ss * 1.2 : 0));
            $tl = (string)$e['title'] !== '' ? $estLines((string)$e['title'], $tw, $title, true) : 0;
            $xl = (string)$e['text'] !== '' ? $estLines((string)$e['text'], $tw, $text) : 0;
            $bh = max($tl * $title * 1.2 + ($tl && $xl ? $text * 0.35 : 0) + $xl * $text * 1.25 + 2 * $pad, $text * 1.6);
            $side = ($i % 2 === 0) ? 't' : 'b';
            $level = $cnt[$side]++ % $lv;
            $lvH[$side . $level] = max($lvH[$side . $level] ?? 0, $bh);
        }
        $stem = max($dotR + 24, $H * 0.12, $dotR + max(8, $lab * 0.3) + $lblMax + 12);
        $need = 0.0;
        foreach (['t', 'b'] as $sd) {
            $need = max($need, ($lvH[$sd . '0'] ?? 0) + ($lv === 2 ? $gap + ($lvH[$sd . '1'] ?? 0) : 0));
        }
        if ($need <= $H / 2 - $stem - 4) {
            return ['lab' => $lab, 'gap' => $gap, 'dense' => false];
        }
    }
    return ['lab' => 22, 'gap' => $gap, 'dense' => true];
};
/** Rechengrösse (1920 breit) auf die Grösse der Vorlage umrechnen (nur Mass-Schlüssel, nur Zahlen). */
$scale = static function (array $o) use (&$scale, $k): array {
    foreach ($o as $key => $v) {
        if (is_array($v)) {
            $o[$key] = $scale($v);
        } elseif ((is_int($v) || is_float($v)) && in_array($key, ['x', 'y'], true)) {
            $o[$key] = (int)round($v * $k);
        } elseif ((is_int($v) || is_float($v)) && in_array($key, ['w', 'h', 'fontSize', 'borderWidth', 'cellPadding', 'radius', 'width', 'dot', 'label', 'title', 'text', 'gap'], true)) {
            $o[$key] = max(1, (int)round($v * $k));
        }
    }
    return $o;
};
$slide = static function (array $objects, string $notes, array $bgSpec, ?array $L, bool $lbg, array $native = [], bool $mark = false) use ($trans, $scale, $k): array {
    if (abs($k - 1.0) > 1e-9) {
        $objects = array_map($scale, $objects);
    }
    $objects = array_merge($objects, $native);   // Platzhalter der Vorlage: schon in Folienpixeln der Vorlage, nicht umrechnen
    $sl = array_filter([
        'id' => Storage::generateId(4), 'background' => $bgSpec, 'transition' => $trans,
        'objects' => $objects, 'notes' => $notes,
    ], static fn($v) => $v !== '');
    if ($L !== null) {   // Name merken, Hintergrund/Zierobjekte der Vorlage kommen nach Presentation::create dazu
        $sl['_layout'] = $L['name'];
        $sl['_lbg'] = $lbg;
        $sl['_lmark'] = $mark;   // Layout ausdrücklich gewählt (nicht Standardlayout): im Vorlagen-Panel markieren
    }
    return $sl;
};
/**
 * Aufbauende Liste (4.37.0): slides[].liste = {punkte:[…], aktiv:int|null} → Aufzählung; der aktive Punkt in der Akzentfarbe und fett, die anderen auf
 * 40 % abgeblendet (Farbe der Schrift zu 40 % über den Hintergrund gemischt); aktiv null = alle normal. Titel = erste Markdown-Überschrift
 * (sonst erste Textzeile ohne Aufzählungszeichen) des Folientexts; die Aufzählung des Textes (Rückfall) wird ersetzt.
 * @param list<string> $punkte
 */
$listeText = static function (string $text, array $punkte, ?int $aktiv, string $fgc, string $accentc, string $bgc): string {
    $hex = static fn(string $c, string $def): string => preg_match('/^#[0-9a-fA-F]{6}\z/', $c) === 1 ? strtolower($c) : $def;
    $fgc = $hex($fgc, '#ffffff');
    $accentc = $hex($accentc, '#f2c14e');
    $bgc = $hex($bgc, '#111111');
    $mix = static function (string $a, string $b, float $t): string {   // t Anteil von $a über $b
        $o = '#';
        for ($i = 1; $i <= 5; $i += 2) {
            $o .= sprintf('%02x', (int)round(hexdec(substr($b, $i, 2)) + ($t * (hexdec(substr($a, $i, 2)) - hexdec(substr($b, $i, 2))))));
        }
        return $o;
    };
    $dim = $mix($fgc, $bgc, 0.4);
    $title = '';
    if (preg_match('/\A#{1,3}[ \t]+([^\n]+)/u', $text, $m) === 1) {
        $title = trim($m[1]);
    } elseif ($text !== '') {
        $first = trim((string)strtok($text, "\n"));
        $title = $first !== '' && preg_match('/^[-*+][ \t]/', $first) !== 1 ? $first : '';
    }
    $lines = [];
    foreach (array_values($punkte) as $i => $p) {
        $lines[] = '- ' . ($aktiv === null ? $p : ($i === $aktiv ? '[color=' . $accentc . ']**' . $p . '**[/color]' : '[color=' . $dim . ']' . $p . '[/color]'));
    }
    return ($title !== '' ? '# ' . $title . "\n" : '') . implode("\n", $lines);
};
$font0 = $font;
$tableFix = [];   // je Tabelle Messdaten, damit nach dem Aufbau eine gemeinsame Schrift gesetzt werden kann
$fg0 = $fg;
$size0 = $size;
$accent0 = $accent;

/*
 * Bibelvers-Block (4.39.10): `slides[k]` mit `text` (Überschrift + Stichworte) und `verses`, Layout mit Verse-Platzhaltern aber ohne Inhaltsfeld
 * (z. B. «Bibelvers-Block»): die Stichworte hätten dort keinen Platz und die Folie blieb leer. Einfachste Lösung: zwei Folien statt einer verbogenen:
 * zuerst «Überschrift und Inhalt» mit text (+ Bilder/Tabellen/Zeitstrahl/Liste/Notizen), danach die Bibelstellen-Folie mit allen `verses`
 * (gleiche Folie, wenn das Layout genug Platzhalter hat, sonst das kleinste Layout mit genug Verse-Platzhaltern; mehr Verse als Platzhalter → Folgefolien).
 */
if ($vorlage !== null && $verseMode === 'slides' && $inhaltL !== null) {
    $neu = [];
    foreach ($in['slides'] as $sIn) {
        $vv = is_array($sIn) && is_array($sIn['verses'] ?? null) && array_is_list($sIn['verses']) ? $sIn['verses'] : [];
        $ln = is_array($sIn) && is_string($sIn['layout'] ?? null) ? $sIn['layout'] : '';
        $Lc = $ln !== '' ? ($byName[$normName($ln)] ?? $byAlnum[$alnumName($ln)] ?? null) : null;
        $cap = $Lc !== null ? (int)($Lc['slots']['verse'] ?? 0) : 0;
        if ($vv && $Lc !== null && $cap > 0 && (int)($Lc['slots']['content'] ?? 0) === 0 && is_string($sIn['text'] ?? null) && trim($sIn['text']) !== '') {
            $best = $Lc;
            if (count($vv) > $cap) {   // das kleinste Layout, das alle Verse aufnimmt
                foreach ($vorlage['layouts'] as $lc) {
                    $c2 = (int)($lc['slots']['verse'] ?? 0);
                    if ($c2 >= count($vv) && ($best === $Lc || $c2 < (int)($best['slots']['verse'] ?? 0))) {
                        $best = $lc;
                    }
                }
            }
            $a = $sIn;
            unset($a['verses']);
            $a['layout'] = (string)($inhaltL['label'] ?? $inhaltL['name']);
            $b = ['n' => $sIn['n'] ?? null, 'layout' => (string)($best['label'] ?? $best['name']), 'verses' => $vv];
            if ($b['n'] === null) {
                unset($b['n']);
            }
            $neu[] = $a;
            $neu[] = $b;
        } else {
            $neu[] = $sIn;
        }
    }
    if (count($neu) > SF_IMPORT_MAX_SLIDES) {
        $fail(422, 'limit', 'zu viele erzeugte Folien (höchstens ' . SF_IMPORT_MAX_SLIDES . ')');
    }
    $in['slides'] = $neu;
}
$slides = [];
foreach ($in['slides'] as $si => $s) {
    if (!is_array($s)) {
        $fail(400, 'bad_request');
    }
    $text = $clean($s['text'] ?? '');
    $notes = $clean($s['notes'] ?? '');
    // Inhaltsfelder (4.35.0): slides[].contents = Texte für mehrfach vorkommende Inhaltsplatzhalter (Lesereihenfolge), nur mit Layout aus Satz/.cfs
    $contents = [];
    if (is_array($s['contents'] ?? null) && array_is_list($s['contents'])) {
        foreach (array_slice($s['contents'], 0, 10) as $c) {
            $contents[] = $clean($c, SF_IMPORT_MAX_ONE);
        }
    }
    // Aufbauende Liste (4.37.0): slides[].liste {punkte, aktiv}
    $listeP = null;
    $listeAktiv = null;
    $listeFarbe = null;   // Hervorhebungsfarbe des aktiven Punkts (4.37.1), null = Akzentfarbe
    if (($s['liste'] ?? null) !== null) {
        $ls = $s['liste'];
        if (!is_array($ls) || !is_array($ls['punkte'] ?? null) || !array_is_list($ls['punkte'])) {
            $fail(400, 'bad_request', 'liste.punkte muss eine Liste sein');
        }
        if (count($ls['punkte']) > 30) {
            $fail(422, 'limit', 'höchstens 30 Punkte je Liste');
        }
        $listeP = [];
        foreach ($ls['punkte'] as $pt) {
            $pt = trim(str_replace("\n", ' ', $clean($pt, SF_IMPORT_MAX_ONE)));
            if ($pt !== '') {
                $listeP[] = $pt;
            }
        }
        $ak = $ls['aktiv'] ?? null;
        if ($ak !== null && (!is_int($ak) || $ak < 0 || $ak >= count($listeP))) {
            $warn[] = ['code' => 'liste_aktiv_invalid', 'n' => $s['n'] ?? $si + 1];
            $ak = null;
        }
        $listeAktiv = $ak;
        $fa = $ls['farbe'] ?? ($s['farbe'] ?? null);   // slides[].farbe als Alias, liste.farbe hat Vorrang
        if ($fa !== null) {
            if (is_string($fa) && preg_match('/^#[0-9a-fA-F]{6}\z/', $fa) === 1) {
                $listeFarbe = strtolower($fa);
            } else {
                $warn[] = ['code' => 'liste_farbe_invalid', 'n' => $s['n'] ?? $si + 1];
            }
        }
    }
    // Layout je Folie (4.33.0): Name aus der Vorlage (ohne Beachtung der Gross-/Kleinschreibung); unbekannt → Standardlayout + Warnung
    $nr = is_int($s['n'] ?? null) ? $s['n'] : $si + 1;
    $layoutName = is_string($s['layout'] ?? null) ? $clean($s['layout'], 100) : '';
    $L = null;
    $lMark = false;
    if ($vorlage !== null) {
        $L = $defaultL;
        if ($layoutName !== '') {
            $L = $byName[$normName($layoutName)] ?? $byAlnum[$alnumName($layoutName)] ?? null;   // Treffer hat Vorrang vor jeder Heuristik
            if ($L === null) {
                $L = $listeP !== null && $inhaltL !== null ? $inhaltL : $defaultL;   // Liste: nie «Abschnitt»
                $warn[] = ['code' => 'layout_unknown', 'n' => $nr, 'layout' => $layoutName, 'fallback' => (string)($L['label'] ?? $L['name'] ?? '')];
            } else {
                $lMark = true;
            }
        } elseif ($listeP !== null) {   // aufbauende Liste ohne Layoutangabe: «Überschrift und Inhalt» (Soll für Listen), sonst Standardlayout
            $cand = $inhaltL;
            if ($cand !== null) {
                $L = $cand;
                $lMark = true;
            }
        }
        if ($listeP !== null && $inhaltL !== null && $L !== null && ($L['bodyRole'] ?? '') === 'subtitle' && $L['name'] !== $inhaltL['name']) {
            // Listen sind Inhalt: ein Titel-/Abschnittslayout (Untertitel als Textfeld) wird durch «Überschrift und Inhalt» ersetzt, mit Hinweis
            $warn[] = ['code' => 'liste_layout_ersetzt', 'n' => $nr, 'layout' => (string)($L['label'] ?? $L['name']), 'fallback' => (string)($inhaltL['label'] ?? $inhaltL['name'])];
            $L = $inhaltL;
            $lMark = true;
        }
    } elseif ($layoutName !== '') {
        $warn[] = ['code' => 'layout_ignored', 'n' => $nr, 'layout' => $layoutName, 'hint' => 'keine Vorlage angegeben'];
    }
    [$font, $fg, $size, $accent] = [$font0, $fg0, $size0, $accent0];
    [$mx, $my, $mw, $mh] = [100, 100, $W - 200, $H - 200];
    $bgSpec = ['type' => 'color', 'value' => $bg];
    $lbg = false;
    $titleBox = null;
    $titleText = '';
    $tOpts = [];
    $tSize = (int)($size * 1.1);
    if ($L !== null) {
        $toH = static fn($v) => (int)round($v / $k);
        if ($L['body']) {
            [$mx, $my, $mw, $mh] = [$toH($L['body']['x']), $toH($L['body']['y']), max(10, $toH($L['body']['w'])), max(10, $toH($L['body']['h']))];
        }
        $bs = is_array($L['bodyStil']) ? $L['bodyStil'] : [];
        $okFont = static fn($f) => is_string($f) && preg_match('/^[\p{L}\p{N} \-]{1,60}$/u', $f) === 1;
        if (!isset($set['fontFamily']) && $okFont($bs['f'] ?? null)) {
            $font = $bs['f'];
        }
        if (!isset($set['color']) && preg_match('/^[0-9A-Fa-f]{6}$/', (string)($bs['c'] ?? '')) === 1) {
            $fg = '#' . strtolower($bs['c']);
        }
        if (!isset($set['fontSize']) && isset($bs['sz'])) {
            $size = max(24, min(120, (int)round($bs['sz'] / $k)));
        }
        if (!isset($set['accent'])) {
            $accent = '#' . strtolower($L['accent']);
        }
        if (!isset($set['background'])) {
            $lbg = true;
            $bgSpec = ['type' => 'color', 'value' => '#' . strtolower($L['bg'])];
        }
        if ($listeP !== null) {   // aufbauende Liste: Farben (Schrift, Akzent, Hintergrund) stehen jetzt fest
            $text = $listeText($text, $listeP, $listeAktiv, (string)$fg, $listeFarbe ?? (string)$accent, ($bgSpec['type'] ?? '') === 'color' ? (string)$bgSpec['value'] : (string)$bg);
        }
        if ($L['title']) {
            $ts = is_array($L['titleStil']) && $L['titleStil'] ? $L['titleStil'] : $bs;
            $titleBox = [$toH($L['title']['x']), $toH($L['title']['y']), max(10, $toH($L['title']['w'])), max(10, $toH($L['title']['h']))];
            $tSize = max(24, min(200, (int)round((float)($ts['sz'] ?? $size * 1.1) / $k)));
            $tOpts = array_filter(['fontFamily' => $okFont($ts['f'] ?? null) && !isset($set['fontFamily']) ? $ts['f'] : null,
                'color' => !isset($set['color']) && preg_match('/^[0-9A-Fa-f]{6}$/', (string)($ts['c'] ?? '')) === 1 ? '#' . strtolower($ts['c']) : null,
                'fontWeight' => !empty($ts['b']) ? 'bold' : null, 'italic' => !empty($ts['i']) ? true : null,
                'setRole' => ($L['titleRole'] ?? '') !== '' ? $L['titleRole'] : null], static fn($v) => $v !== null);   // Rolle: die Verteilung beim Anwenden läuft nach Rollen
            // Erste Markdown-Überschrift der Folie («# Titel») wird zum Titel-Platzhalter, der Rest zum Text
            if ($text !== '' && preg_match('/\A#{1,3}[ \t]+([^\n]+)(?:\n+(.*))?\z/su', $text, $mt) === 1) {
                $titleText = trim($mt[1]);
                $text = trim($mt[2] ?? '');
            }
        }
    }
    if ($listeP !== null && $L === null) {
        $text = $listeText($text, $listeP, $listeAktiv, (string)$fg, $listeFarbe ?? (string)$accent, (string)$bg);
    }
    if ($listeP !== null && $L !== null && !$contents && ($L['slotObjs']['content'] ?? [])) {
        $contents = [$text];   // Liste ins Inhaltsfeld des Layouts (Lage und Schrift der Vorlage); Titel ging ins Titelfeld
        $text = '';
    }
    $nativeMain = [];
    $cSlots = $L['slotObjs']['content'] ?? [];
    if ($contents && $L !== null && $cSlots) {   // Inhalt k → k-ter Inhaltsplatzhalter; überzählige Texte → Warnung; leere Platzhalter bleiben leer (weggelassen)
        foreach ($contents as $ci => $ct) {
            if (!isset($cSlots[$ci])) {
                $warn[] = ['code' => 'contents_overflow', 'n' => $nr, 'layout' => $L['name'], 'slots' => count($cSlots)];
                break;
            }
            if ($ct !== '') {
                $nativeMain[] = LayoutSet::mergePlaceholderObject($cSlots[$ci], ['text' => $ct, 'setRole' => $cSlots[$ci]['setRole']]);
            }
        }
        if ($text !== '') {
            $warn[] = ['code' => 'text_ignored_with_contents', 'n' => $nr];
            $text = '';
        }
    } elseif ($contents) {
        $text = trim($text . "\n\n" . implode("\n\n", array_filter($contents, static fn($c) => $c !== '')));   // ohne Platzhalter: alles in den Text
    }
    $tH = $L !== null ? (int)round($mh * 0.25) : (int)($H * 0.2);   // Höhe des Folientexts, wenn Tabelle/Zeitstrahl/Bilder folgen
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
    if ($titleText !== '' && $titleBox !== null) {
        $mainObjs[] = $obj($titleText, $titleBox[0], $titleBox[1], $titleBox[2], $titleBox[3], $tSize, $tOpts);
    }
    if ($text !== '') {
        $mainObjs[] = $obj($text, $mx, $my, $mw, $below ? $tH : $mh, $size, ($L['bodyRole'] ?? '') !== '' ? ['setRole' => $L['bodyRole']] : []);
    }
    $imgTop = $text !== '' ? $my + $tH + 20 : $my;
    // Tabellen und Zeitstrahl teilen sich den Bereich unter dem Text; Bilder (falls auch da) bekommen den unteren Teil
    $blocks = count($tabs) + ($tlEvents ? 1 : 0);
    // Layouts mit niedrigem Inhaltsfeld (das Feld wächst nach unten): Blöcke dürfen bis kurz über den unteren Rand reichen (4.39.7)
    $areaBottom = $L !== null ? max($my + $mh, $H - 80) : $H - 40;
    if ($blocks && $imgs) {
        $imgTop = $imgTop + intdiv($areaBottom - $imgTop, 2);
        $areaBottom = $imgTop - 20;
    }
    $blockObjs = [];
    if ($blocks) {
        $startY = $text !== '' ? $my + $tH + 20 : $my;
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
        $onlyOne = $blocks === 1 && !$imgs;   // einziger Block: die ganze Inhaltsfläche nutzen, Block in der Fläche zentrieren (4.39.4)
        foreach ($tabs as [$rows, $cw, $cap, $hasHead]) {
            $capH = $cap !== '' ? 60 : 0;
            if ($capH) {
                $blockObjs[] = $obj($cap, $mx, $by, $mw, $capH, max(18, (int)($size * 0.55)), ['italic' => true]);
            }
            $availH = $onlyOne ? max(100, (int)floor($areaBottom - $startY - $capH - 20)) : (int)floor(count($rows) * $unitPx);
            $sumCw = array_sum($cw) ?: 1.0;
            $fit = $fitTable($rows, (bool)$hasHead, array_map(static fn($x) => $x / $sumCw, $cw), (float)$availH, (float)$mw);
            if ($fit['small']) {
                $warn[] = ['code' => 'table_small', 'n' => $nr];
            }
            $fs = $fit['fs'];
            $tblY = $by + $capH + ($onlyOne ? (int)floor(($availH - $fit['totH']) / 2) : 0);
            $tblId = 'o' . bin2hex(random_bytes(4));
            $tableFix[] = ['id' => $tblId, 'rows' => $rows, 'head' => (bool)$hasHead, 'cwn' => array_map(static fn($x) => $x / $sumCw, $cw), 'areaW' => (float)$mw,
                'availH' => (float)$availH, 'onlyOne' => $onlyOne, 'y0' => $by + $capH, 'fs' => $fs];
            $availH = $onlyOne ? $fit['totH'] : $availH;
            $blockObjs[] = [
                'id' => $tblId, 'type' => 'table', 'x' => $mx, 'y' => $tblY, 'w' => $mw, 'h' => $availH,
                'rotation' => 0, 'opacity' => 1, 'rows' => $rows, 'colWidths' => $cw,
                'fontFamily' => $font, 'fontSize' => $fs, 'color' => $fg, 'align' => 'left',
                'borderColor' => $fg, 'borderWidth' => 2, 'cellPadding' => $fit['pad'], 'lineHeight' => 1.25,
                'headerRow' => $hasHead, 'headerColor' => '', 'headerFill' => $accent, 'headerFillOpacity' => 0.25,
                'stripeRows' => false, 'stripeFill' => 'transparent', 'stripeOpacity' => 0.15,
            ];
            $by += $capH + $availH + 20;
        }
        if ($tlEvents) {
            $tlH = $onlyOne ? max(200, (int)floor($areaBottom - $startY)) : (int)floor($tlUnits * $unitPx);   // einziger Block: ganze Fläche, Strahl in der Mitte
            $tf = $fitTimeline($tlEvents, (float)$mw, (float)$tlH);
            if ($tf['dense']) {
                $warn[] = ['code' => 'zeitstrahl_dicht', 'n' => $nr];
            }
            $lab = $tf['lab'];
            $blockObjs[] = [
                'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'timeline', 'x' => $mx, 'y' => $by, 'w' => $mw, 'h' => $tlH, 'gap' => $tf['gap'],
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
    $imgObjs = $imgs ? $layoutImages($imgs, $imgTop, $mx, $mw, $L !== null ? max($my + $mh, $H - 80) : null) : [];
    if ($verseMode === 'inline' && $vs) {
        $y = $text !== '' ? ($L !== null ? $my + (int)($mh * 0.55) : (int)($H * 0.55)) : $my;
        $blocks = array_map(static fn($v) => ($v['ref'] !== '' ? '**' . $v['ref'] . '**' . ($v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '') . "\n" : '') . $v['text'], $vs);
        if ($mainObjs) {
            $mainObjs[0]['h'] = $y - $my - 20;
        }
        $mainObjs[] = $obj(implode("\n\n", $blocks), $mx, $y, $mw, ($L !== null ? $my + $mh : $H - 60) - $y, (int)($size * 0.85), ['italic' => true, 'color' => $accent]);
    }
    $mainObjs = array_merge($mainObjs, $blockObjs, $imgObjs);
    $slidesBefore = count($slides);
    $pendingNotes = '';
    // Hat die Folie Verse und selbst keinen sichtbaren Inhalt (nur Notizen), entsteht keine leere Hauptfolie: die Notizen gehen an die erste Versfolie (4.39.10)
    if ($mainObjs || $nativeMain || !$vs) {
        $slides[] = $slide($mainObjs, $notes, $bgSpec, $L, $lbg, $nativeMain, $lMark);
        if ($listeP !== null) {
            $slides[array_key_last($slides)]['_liste'] = count($listeP);   // Schrift der Liste nach dem Anwenden des Layouts an die Fläche anpassen
        }
    } elseif ($notes !== '') {
        $pendingNotes = $notes;
    }
    $rSlots = $L['slotObjs']['ref'] ?? [];
    $vSlots = $L['slotObjs']['verse'] ?? [];
    $cap = $L !== null ? max(count($rSlots), count($vSlots)) : 0;
    // 4.54.7/4.54.9: mehr Verse als Platzhalter → die überzähligen Verse stehen zusammen im letzten Platzhalter derselben Folie (eine Bibelstelle = eine Folie,
    // nicht ein Vers je Folie); ohne Verszahlen, mit Leerzeichen zu einem Text verbunden, Referenz als Bereich («Psalm 50,9-13»).
    if ($verseMode === 'slides' && count($vs) > max($cap, 1)) {   // ohne erkannte Vers-Platzhalter (cap 0, z. B. Rollen «bibelstelle1»/«bibelvers2») gilt Kapazität 1
        $rest = array_slice($vs, max($cap, 1) - 1);
        $nums = [];
        $lines = [];
        foreach ($rest as $rv) {
            $nm = preg_match('/[,:]\s*(\d+[a-z]?)\s*$/u', $rv['ref'], $mm) === 1 ? $mm[1] : '';
            $nums[] = $nm;
            $lines[] = trim($rv['text']);
        }
        $r0 = $rest[0]['ref'];
        $rl = $rest[count($rest) - 1]['ref'];
        $pre0 = $nums[0] !== '' ? preg_replace('/[,:]\s*\d+[a-z]?\s*$/u', '', $r0) : null;
        $preL = end($nums) !== '' ? preg_replace('/[,:]\s*\d+[a-z]?\s*$/u', '', $rl) : null;
        $refAll = $pre0 !== null && $pre0 === $preL
            ? $r0 . '-' . end($nums)
            : implode('; ', array_values(array_filter(array_column($rest, 'ref'), static fn($x) => $x !== '')));
        $merged = ['ref' => $clean($refAll, 200), 'bible' => $rest[0]['bible'], 'text' => implode(' ', array_filter($lines, static fn($x) => $x !== '')), 'style' => $rest[0]['style']];
        $vs = array_merge(array_slice($vs, 0, max($cap, 1) - 1), [$merged]);
    }
    if ($verseMode === 'slides' && $cap > 0) {
        // Bibelverse in die Platzhalter des Layouts (4.35.0): Vers k → k-ter Referenz- und k-ter Verstext-Platzhalter; mehr Verse als Platzhalter → weitere
        // Folien mit demselben Layout (je Folie so viele Verse wie Platzhalter); unbenutzte Platzhalter werden weggelassen (nicht mit Platzhaltertext stehen gelassen).
        foreach (array_chunk($vs, $cap) as $grp) {
            if (count($slides) >= SF_IMPORT_MAX_SLIDES) {
                $fail(422, 'limit', 'zu viele erzeugte Folien (höchstens ' . SF_IMPORT_MAX_SLIDES . ')');
            }
            $nat = [];
            foreach ($grp as $gi => $v) {
                $title = $v['ref'] . ($v['ref'] !== '' && $v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '');
                $rO = $rSlots[$gi] ?? null;
                $vO = $vSlots[$gi] ?? null;
                if ($rO !== null && $title !== '') {
                    $nat[] = LayoutSet::mergePlaceholderObject($rO, ['text' => $title, 'setRole' => $rO['setRole']]);
                }
                $vt = $v['text'];
                if ($rO === null && $title !== '') {
                    $vt = '**' . $title . "**\n" . $vt;   // Layout ohne Referenzfeld: Referenz vor den Vers
                }
                if ($vO !== null && trim($vt) !== '') {
                    $vo2 = LayoutSet::mergePlaceholderObject($vO, ['text' => $vt, 'setRole' => $vO['setRole']]);
                    if (in_array($v['style'], ['quote', 'zitat'], true)) {
                        $vo2['italic'] = true;
                    } elseif (in_array($v['style'], ['highlight', 'hervorgehoben'], true) && preg_match('/^#[0-9a-fA-F]{6}\z/', $accent) === 1) {
                        $vo2['color'] = $accent;
                    }
                    $nat[] = $vo2;
                }
            }
            if ($nat) {
                $slides[] = $slide([], $pendingNotes, $bgSpec, $L, $lbg, $nat, $lMark);
                $pendingNotes = '';
            }
        }
    } elseif ($verseMode === 'slides') {
        foreach ($vs as $v) {
            if (count($slides) >= SF_IMPORT_MAX_SLIDES) {
                $fail(422, 'limit', 'zu viele erzeugte Folien (höchstens ' . SF_IMPORT_MAX_SLIDES . ')');
            }
            $o = [];
            if (in_array($v['style'], ['quote', 'zitat'], true)) {
                $o = ['italic' => true];
            } elseif (in_array($v['style'], ['highlight', 'hervorgehoben'], true)) {
                $o = ['color' => $accent];
            }
            $title = $v['ref'] . ($v['ref'] !== '' && $v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '');
            $vo = [];
            if ($title !== '') {
                $vo[] = $titleBox !== null
                    ? $obj($title, $titleBox[0], $titleBox[1], $titleBox[2], $titleBox[3], $tSize, ['fontWeight' => 'bold', 'color' => $accent])
                    : $obj($title, 100, 60, $W - 200, 140, (int)($size * 1.1), ['fontWeight' => 'bold', 'color' => $accent]);
            }
            if ($v['text'] !== '') {
                $vo[] = $L !== null && $L['body'] ? $obj($v['text'], $mx, $my, $mw, $mh, $size, $o) : $obj($v['text'], 100, 240, $W - 200, $H - 340, $size, $o);
            }
            if ($vo) {
                $slides[] = $slide($vo, $pendingNotes, $bgSpec, $L, $lbg, [], $lMark);
                $pendingNotes = '';
            }
        }
    }
    if ($pendingNotes !== '') {   // keine Versfolie entstanden: Notizen nicht verlieren
        $slides[] = $slide([], $pendingNotes, $bgSpec, $L, $lbg, [], $lMark);
    }
    foreach (array_slice($slides, $slidesBefore) as $sNew) {   // Hinweis auf Folien ohne jeden Inhalt
        if (($sNew['objects'] ?? []) === []) {
            $warn[] = ['code' => 'folie_leer', 'n' => $nr];
        }
    }
    if (count($slides) > SF_IMPORT_MAX_SLIDES) {
        $fail(422, 'limit', 'zu viele erzeugte Folien (höchstens ' . SF_IMPORT_MAX_SLIDES . ')');
    }
}
// Eine Tabellenschrift je Präsentation (Urs 5.12.): die kleinste der angepassten Schriften gilt für alle Tabellen und Fortsetzungsfolien; Rand/Höhe neu gerechnet,
// Tabelle bleibt in der Fläche zentriert. (Ein fester Wert von 28 px liesse zu lange Tabellen überlaufen; so bleibt jede lesbar und alle gleich.)
if (count($tableFix) > 1) {
    $common = min(array_column($tableFix, 'fs'));
    foreach ($tableFix as $tfx) {
        if ($tfx['fs'] === $common) {
            continue;
        }
        $nf = $fitTable($tfx['rows'], $tfx['head'], $tfx['cwn'], $tfx['availH'], $tfx['areaW'], $common);
        foreach ($slides as &$slx) {
            foreach ($slx['objects'] as &$obx) {
                if (($obx['id'] ?? '') === $tfx['id']) {
                    $obx['fontSize'] = max(1, (int)round($common * $k));
                    $obx['cellPadding'] = max(1, (int)round($nf['pad'] * $k));
                    if ($tfx['onlyOne']) {
                        $obx['h'] = max(1, (int)round($nf['totH'] * $k));
                        $obx['y'] = (int)round(($tfx['y0'] + (int)floor(($tfx['availH'] - $nf['totH']) / 2)) * $k);
                    }
                }
            }
            unset($obx);
        }
        unset($slx);
    }
}
$title = $clean($in['title'] ?? '', 200);
$title = $title !== '' ? mb_substr(str_replace("\n", ' ', $title), 0, 200) : 'StudyForge';

$id = '';
try {
    $id = Presentation::create($person, $title, $vorlage['width'] ?? $W, $vorlage['height'] ?? $H);
    if (isset($vorlage['set'])) {
        Presentation::updateMeta($id, ['layout_set_id' => $vorlage['set']]);
    } elseif (($vorlage['kind'] ?? '') === 'cfs' && count($vorlage['layouts']) > 1) {
        // Vorlage ist ein Folien-Set (.cfs mit mehreren Layoutfolien) in FileForge (auch auf einem verbundenen Hub): als Arbeitskopie öffnen (wie
        // TemplateStore) und deren Id als Folien-Set der neuen Präsentation setzen (Menüband, Vorlagenliste, Layouts); das Recht prüft FileForge als die Person
        $ws = Workspace::open($person, (string)$vorlage['ref'], '');
        if (!empty($ws['ok'])) {
            Workspace::forgetRecent($person, (string)$vorlage['ref'], '');
            $wid = (string)$ws['id'];
            $wm = Presentation::getMeta($wid) ?? [];
            $want = ['is_template' => true, 'is_layout_set' => true, 'template_shared' => false];
            foreach ($want as $wk => $wv) {
                if (($wm[$wk] ?? null) !== $wv) {
                    Presentation::updateMeta($wid, $want);
                    break;
                }
            }
            Presentation::updateMeta($id, ['layout_set_id' => $wid]);
            $vorlage['setAssigned'] = $wid;
        } else {
            $warn[] = ['code' => 'folienset_nicht_zugewiesen', 'hint' => (string)preg_replace('/[^a-z0-9_]/i', '', (string)$ws['error'])];
        }
    }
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
    if ($vorlage !== null) {   // Hintergrund und Zierobjekte der gewählten Layouts (Master/Layout bzw. Layout-Satz), nativ, hinter dem Inhalt
        $layoutFull = [];
        if ($vorlage['kind'] === 'pptx') {
            $used = [];
            foreach ($slides as $sl) {
                $used[mb_strtolower((string)($sl['_layout'] ?? ''))] = true;
            }
            $full = PptxImporter::vorlage($vorlage['file'], $id, true, array_keys($used));
            foreach ($full['layouts'] as $l) {
                $layoutFull[mb_strtolower($l['name'])] ??= $l;
            }
            foreach (array_slice($full['warnings'], 0, 10) as $w) {
                $warn[] = ['code' => 'template_warning', 'text' => mb_substr((string)$w, 0, 300)];
            }
        } else {
            foreach ($vorlage['layouts'] as $l) {
                $layoutFull[mb_strtolower($l['name'])] ??= $l;
            }
            if ($vorlage['kind'] === 'cfs') {   // Medien der benutzten Layouts aus der .cfs holen und Verweise umschreiben
                $used = [];
                foreach ($slides as $sl) {
                    $used[mb_strtolower((string)($sl['_layout'] ?? ''))] = true;
                }
                $names = [];
                foreach ($layoutFull as $k2 => $l) {
                    if (isset($used[$k2])) {
                        preg_match_all('/(?<![A-Za-z0-9_.\/-])asset:([^"&\\\\\s]+)/u', (string)json_encode([$l['background'], $l['objects']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $mm);
                        foreach ($mm[1] as $nm) {
                            $names[] = rawurldecode($nm);
                        }
                    }
                }
                $map = CfsFile::vorlageMedien($vorlage['file'], $names, $id, 104857600, $warn);
                $umschreiben = static function ($v) use (&$umschreiben, $map, $id) {
                    if (is_array($v)) {
                        return array_map($umschreiben, $v);
                    }
                    if (is_string($v) && str_contains($v, 'asset:')) {
                        return (string)preg_replace_callback('/(?<![A-Za-z0-9_.\/-])asset:([^"&\\\\\s]+)/u', static function ($m) use ($map, $id) {
                            $o = rawurldecode($m[1]);
                            return isset($map[$o]) ? 'asset.php?id=' . $id . '&file=' . rawurlencode($map[$o]) : '';
                        }, $v);
                    }
                    return $v;
                };
                foreach ($layoutFull as $k2 => $l) {
                    $bgU = $umschreiben($l['background']);
                    $layoutFull[$k2]['background'] = is_array($bgU) && in_array($bgU['type'] ?? '', ['image', 'video'], true) && ($bgU['value'] ?? '') === '' ? null : $bgU;
                    $layoutFull[$k2]['objects'] = array_values(array_filter($umschreiben($l['objects']),
                        static fn($o) => !(in_array($o['type'] ?? '', ['image', 'video'], true) && ($o['src'] ?? '') === '')));
                }
            }
        }
        $decorTotal = 0;
        foreach ($slides as &$sl) {
            $F = $layoutFull[mb_strtolower((string)($sl['_layout'] ?? ''))] ?? null;
            $lbgOn = !empty($sl['_lbg']);
            $lmark = !empty($sl['_lmark']);
            $listeN = (int)($sl['_liste'] ?? 0);
            unset($sl['_layout'], $sl['_lbg'], $sl['_lmark'], $sl['_liste']);
            if ($F === null) {
                continue;
            }
            // Folien-Set zugewiesen (layoutSet oder Set-.cfs): dieselbe Kennung wie beim Anwenden im Editor (applyLayoutToSlide), damit das Vorlagen-Panel markiert
            if ($lmark && (($vorlage['kind'] ?? '') === 'set' || isset($vorlage['setAssigned']))) {
                $sl['layoutKey'] = (string)$F['name'];
                if (($F['slideId'] ?? '') !== '') {
                    $sl['layoutSetSlideId'] = (string)$F['slideId'];
                }
            }
            // Ausdrücklich gewähltes Layout eines Folien-Sets: genau der Codepfad des manuellen Zuweisens im Editor (api.php apply_layout_from_set →
            // LayoutSet::findLayout + applyLayoutToSlide): Inhalte in Lesereihenfolge auf die Rollen/Platzhalter, Hintergrund und Schmuck des Layouts.
            $applySetId = ($vorlage['kind'] ?? '') === 'set' ? (string)$vorlage['set'] : (string)($vorlage['setAssigned'] ?? '');
            if ($lmark && $applySetId !== '') {
                $layoutSlide = LayoutSet::findLayout($applySetId, (string)$F['name'], (string)($F['slideId'] ?? ''));
                if ($layoutSlide !== null) {
                    $sl = LayoutSet::applyLayoutToSlide($sl, $layoutSlide);
                    if ($listeN > 0) {   // Liste: Schrift so gross, dass alle Punkte in die Fläche unter der Überschrift passen (32…56 px bei 1920 Breite), Absatzformat bleibt
                        $sw = (float)($vorlage['width'] ?? 1920);
                        $shh = (float)($vorlage['height'] ?? 1080);
                        $ksz = $sw / 1920;
                        foreach ($sl['objects'] as $oi => $ob) {
                            $ot = (string)($ob['text'] ?? '');
                            if (($ob['type'] ?? '') !== 'text' || preg_match('/(^|\n)- /', $ot) !== 1) {
                                continue;
                            }
                            $avail = max(100.0, $shh - (float)($ob['y'] ?? 0) - 80 * $ksz);
                            $wd = max(100.0, (float)($ob['w'] ?? 1000) - 60 * $ksz);
                            $pick = 32;
                            for ($fsz = 56; $fsz >= 32; $fsz -= 4) {
                                $need = 0.0;
                                foreach (explode("\n", $ot) as $ln) {
                                    $plain = (string)preg_replace('/\[\/?color[^\]]*\]|\*\*|^- |^# /u', '', $ln);
                                    $need += $estLines($plain, $wd, $fsz * $ksz) * $fsz * $ksz * 1.35;
                                }
                                if ($need <= $avail) {
                                    $pick = $fsz;
                                    break;
                                }
                            }
                            $sl['objects'][$oi]['fontSize'] = (int)round($pick * $ksz);
                            $sl['objects'][$oi]['h'] = (int)round($avail);
                            break;
                        }
                    }
                    continue;
                }
            }
            if ($lbgOn && is_array($F['background'])) {
                $sl['background'] = $F['background'];
            }
            $decor = [];
            $decorTotal += min(200, count($F['objects']));
            if ($decorTotal > 20000) {   // Zierobjekte der Vorlage × erzeugte Folien
                Presentation::delete($id);
                $fail(422, 'limit', 'Zierobjekte der Vorlage × Folien zu viel (höchstens 20 000)');
            }
            foreach (array_slice($F['objects'], 0, 200) as $o) {
                $o['id'] = 'o' . bin2hex(random_bytes(4));
                $decor[] = $o;
            }
            $sl['objects'] = array_merge($decor, $sl['objects']);
        }
        unset($sl);
    }
    Storage::write(Presentation::dir($id) . '/slides.json', ['slides' => $slides ?: [Presentation::defaultSlide()]]);
} catch (Throwable $e) {
    if ($id !== '') {
        Presentation::delete($id);
    }
    error_log('SlideForge: StudyForge-Import fehlgeschlagen: ' . $e->getMessage());
    $fail(500, 'create_failed');
}
$out = ['ok' => true, 'id' => $id, 'url' => sf_base() . '/editor.php?id=' . rawurlencode($id)];
if ($ziel !== null) {   // 4.33.0: als neue .cfs in FileForge ablegen (Rechte der Person prüft FileForge), bei Fehler nichts zurücklassen
    $r = Workspace::alsNeueDatei($id, $person, $ziel['repo'], $ziel['dir'], $ziel['name'] !== '' ? $ziel['name'] : $title, true, '', (string)$ziel['folder']);
    if (empty($r['ok'])) {
        Presentation::delete($id);
        $code = preg_match('/^[a-z0-9_]{1,40}\z/i', (string)$r['error']) === 1 ? (string)$r['error'] : 'unknown';
        $denied = preg_match('/forbidden|denied|read_only|no_write|not_allowed|no_access/i', $code) === 1;
        $fail($denied ? 403 : 502, $denied ? 'target_denied' : 'target_failed', $code);
    }
    $out['ziel'] = ['ref' => (string)$r['ref'], 'name' => (string)$r['name']];
}
if ($vorlage !== null) {
    $out['template'] = ($vorlage['kind'] === 'set' ? ['layoutSet' => $vorlage['set']] : ($vorlage['kind'] === 'cfs' ? ['ref' => $vorlage['ref']] : []))
        + ['name' => $vorlage['name'], 'layouts' => count($vorlage['layouts'])];
}
if ($warn) {
    $out['warnings'] = array_slice($warn, 0, 50);
}
return $out;
}
