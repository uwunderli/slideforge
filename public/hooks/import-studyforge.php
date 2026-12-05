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
 * Vorlage, Layout, Ziel (4.33.0, alles optional, ohne diese Felder unverändert):
 *   vorlage:{name:"x.potx|x.pptx", data:<Base64>} (höchstens 30 MB roh; ZIP-Prüfung PptxImporter::pruefeZip). Gelesen werden nur Layouts, Master,
 *     Theme (Hintergrund, Zierobjekte ohne Platzhalter, Lage/Schrift von Titel- und Textfeld); Folien der Datei werden ignoriert. Die Präsentation
 *     hat die Grösse der Vorlage (settings.format entfällt), Schrift/Farben/Hintergrund kommen aus dem Layout, ausser settings nennt sie.
 *   layoutSet:"<Id>" (Layout-Satz von SlideForge, nur eigene/geteilte; schliesst vorlage aus → 422 template_conflict) wirkt wie eine Vorlage.
 *   slides[].layout:"<Name>" (PPTX: Layoutname, Satz: layoutKey oder Beschriftung; Gross-/Kleinschreibung egal). Unbekannt → Standardlayout und
 *     Warnung layout_unknown in warnings[]; ohne Vorlage → Warnung layout_ignored. Eine erste Markdown-Überschrift («# Titel») der Folie wird zum Titelfeld.
 *   ziel:{ablage:"own|<Ablage>", pfad:"/Ordner/Unter/", name?} oder {ref:"ff:<hub>:<ablage>:/Ordner/"}: neue .cfs in FileForge (Rechte der Person
 *     prüft FileForge, fehlende Ordner werden angelegt, belegter Name → «Name (1).cfs»); Antwort ziel:{ref,name}. Fehler 403 target_denied / 502 target_failed
 *     (hint = FileForge-Code), 422 target_invalid (Pfad mit .., Steuerzeichen, \ …); bei Fehler bleibt keine Präsentation zurück.
 *   Nur lesen: {action:"layouts", vorlage:{…}} → {ok, template:{name,width,height,layouts:[{n,key,title},…]}} (title bei .cfs/Layout-Satz wie im Editor: Beschriftung → layoutKey → Rolle, nur ohne alles Dateiname + Nummer; doppelte « (2)»; slides[].layout nimmt title, key oder n); {action:"vorlagen"} → Layout-Sätze der Person
 *     (layoutSets[{id,title,access,width,height,layouts[{key,title}]}]) und Import-Vorlagen (importTemplates, nur zur Anzeige, App-weit).
 *   vorlage:{ref:"ff:<hub>:<ablage>:/Vorlagen/SlideForge/Titel.cfs"} (4.34.0): .cfs aus FileForge als die Person (höchstens 100 MB, ZIP-Prüfung). Jede Folie der
 *     .cfs ist ein Layout (Name = layoutKey, sonst Beschriftung, bei einer Einzelfolie der Dateiname); slides[].layout wählt per Schlüssel, Beschriftung oder
 *     Nummer ("2"). Hintergrund und Nicht-Text-Objekte (Logos, Formen, Bilder) kommen als Zierobjekte, Titel-/Textfeld nach Rolle oder (ohne Rollen) nach Schriftgrösse/Fläche.
 *     Nur Lesen: {action:"cfs-vorlagen", ref:"ff:<hub>:<ablage>:/Vorlagen/SlideForge/", layouts?:true} → items[{name,ref,mtime,layouts?}]. Fehler 403 template_denied, 502 template_fetch_failed.
 *   Mehrere Verse/Inhalte je Folie (4.35.0, Layout aus Satz/.cfs): Rollen, die im Layout mehrfach vorkommen (scripture_ref, scripture_verse/-inline/-block, normal/list_item/lighttext),
 *     gelten als Platzhalter in Lesereihenfolge (oben→unten, gleiche Höhe links→rechts, Toleranz halbe Zeilenhöhe); nummerierte Rollen (scripture_ref_2 …) haben Vorrang.
 *     slides[].verses (verseMode "slides"): Vers k → k-ter Referenz- und Verstext-Platzhalter; mehr Verse als Platzhalter → weitere Folien mit demselben Layout (je Folie so viele
 *     Verse wie Platzhalter); unbenutzte Platzhalter entfallen. Ohne Verse-Platzhalter im Layout wie bisher eine Folie je Vers. slides[].contents:[Text,…] füllt die Inhaltsplatzhalter
 *     (überzählig → Warnung contents_overflow; `text` liefert dann nur den Titel). layouts[].slots = {verse, content} in den Aktionen layouts/cfs-vorlagen/vorlagen.
 *   Aufbauende Liste (4.37.0): slides[].liste:{punkte:[…≤30], aktiv:0-basiert|null, farbe?:"#rrggbb"} (farbe = Farbe des aktiven Punkts statt Akzent; Alias slides[].farbe; ungültig → Warnung liste_farbe_invalid). Punkte als Aufzählung (Inhaltsfeld des Layouts, sonst Textfeld), aktiver Punkt in der
 *     Akzentfarbe und fett, die übrigen auf 40 % abgeblendet, aktiv null = alle normal; ungültiger aktiv → alle normal + Warnung liste_aktiv_invalid. Titel = erste Markdown-Überschrift
 *     von `text`; die Aufzählung in `text` (Rückfall) wird ersetzt. Ohne `liste` unverändert.
 *   Zierobjekte fremder Vorlagen (.cfs/Layout-Satz, 4.34.2): nur Typen rect/ellipse/shape/image/line und nur erlaubte Felder je Typ (Zahlen, Farben, Aufzählungen,
 *     asset-Verweis; Positivliste, alles andere wird verworfen); Hintergrund nur Farbe/Verlauf/asset-Bild. Foliengrösse der Vorlage 100–20 000 px, Seitenverhältnis höchstens 10:1. Vorlagen über 300 MB entpackt
 *     werden abgelehnt (422 template_invalid, hint «entpackt über 300 MB»).
 *   Fehler Vorlage: 413 template_too_large, 422 template_invalid (hint: zip_*, kein ZIP, kein Base64 …), 404 layoutset_not_found, 422 layoutset_empty/layoutset_invalid.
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
const SF_IMPORT_MAX_CFS = 104857600;       // 100 MB je Vorlagen-.cfs aus FileForge
const SF_IMPORT_MAX_VORLAGE = 31457280;    // 30 MB roh je Vorlage (PPTX/POTX), zusätzlich zur Zip-Prüfung (PptxImporter::pruefeZip)
const SF_IMPORT_MAX_EDGE = 12000;
const SF_IMPORT_MAX_PIXELS = 100000000;
$sfMl = trim((string)ini_get('memory_limit'));
$sfMlBytes = (int)$sfMl * (['g' => 1073741824, 'm' => 1048576, 'k' => 1024][strtolower(substr($sfMl, -1))] ?? 1);
if ($sfMlBytes !== -1 && $sfMlBytes < 536870912) {
    @ini_set('memory_limit', '512M');   // Körper bis 64 MB: JSON + Base64 + Rohdaten; gilt nur in diesem Haken (Vorlage 30 MB: Base64 40 + Rohdaten 30 + ZIP-Lesen, Spitze ca. 100–150 MB)
}

$fail = static function (int $code, string $error, string $hint = ''): never {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error] + ($hint !== '' ? ['hint' => $hint] : []), JSON_UNESCAPED_UNICODE);
    exit;
};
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
    return ['repo' => $repo, 'dir' => '/' . ($teile ? implode('/', $teile) . '/' : ''), 'name' => mb_substr($name, 0, 200)];
};
$soft = false;   // beim Auflisten (cfs-vorlagen) werfen Fehler statt die Anfrage zu beenden, damit pro Datei gefangen wird
$failX = static function (int $code, string $error, string $hint = '') use ($fail, &$soft): never {
    if ($soft) {
        throw new RuntimeException($error . ($hint !== '' ? ': ' . $hint : ''));
    }
    $fail($code, $error, $hint);
};
const SF_IMPORT_ASSET_RE = '/^(asset\.php\?id=[a-f0-9]{1,64}&file=[^&"\s\x00-\x1f\x7f\\\\]{1,200}|asset:[^"&\s\x00-\x1f\x7f\\\\]{1,200})\z/';
const SF_IMPORT_COLOR_RE = '/^(#[0-9a-fA-F]{3,8}|transparent|rgba?\(\s*[0-9.]+%?\s*(,\s*[0-9.]+%?\s*){2,3}\))\z/';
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
        $layouts[] = ['name' => $key, 'label' => $label, 'n' => $n0 + 1, 'slotObjs' => $slotObjs, 'slots' => array_merge($slotsZahlen($slotObjs), ['content' => max(count($slotObjs['content']), $body ? 1 : 0)]), 'background' => $bg, 'objects' => array_slice($decor, 0, 200),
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
    try {
        $t = FfFile::fetchTemp($person, $ref, SF_IMPORT_MAX_CFS);
    } catch (Throwable $e) {
        $m = $e->getMessage();
        if (str_contains($m, 'zu gross')) {
            $failX(413, 'template_too_large');
        }
        $failX(str_contains($m, 'Kein Zugriff') ? 403 : 502, str_contains($m, 'Kein Zugriff') ? 'template_denied' : 'template_fetch_failed');
    }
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
unset($raw);
@set_time_limit(120);   // Vorlage lesen/bauen darf länger dauern als die 30 s der Vorgabe (Proxy: fastcgi_read_timeout 300)
if (!is_array($in)) {
    $fail(400, 'bad_request');
}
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
    echo json_encode(['ok' => true, 'layoutSets' => $sets, 'importTemplates' => $imp], JSON_UNESCAPED_UNICODE);
    exit;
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
    echo json_encode(['ok' => true, 'ref' => $dirRef, 'items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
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
    echo json_encode(['ok' => true, 'template' => ['name' => $vorlage['name'], 'width' => $vorlage['width'], 'height' => $vorlage['height'],
        'layouts' => array_map(static fn($i, $l) => ['n' => $l['n'] ?? $i + 1, 'key' => $l['name'], 'title' => $l['label'] ?? $l['name'], 'slots' => $l['slots'] ?? ['verse' => 0, 'content' => $l['body'] ? 1 : 0]], array_keys($vorlage['layouts']), $vorlage['layouts'])]], JSON_UNESCAPED_UNICODE);
    exit;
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
$defaultL = null;
$warn = [];
if ($vorlage !== null) {
    $k = $vorlage['width'] / 1920;
    $W = 1920;
    $H = max(200, min(6000, (int)round(1920 * $vorlage['height'] / $vorlage['width'])));
    foreach ($vorlage['layouts'] as $l) {
        $byName[mb_strtolower($l['name'])] ??= $l;
        if (isset($l['label'])) {
            $byName[mb_strtolower($l['label'])] ??= $l;   // Layout-Satz/.cfs: auch die Beschriftung gilt
        }
    }
    foreach ($vorlage['layouts'] as $l) {
        if (isset($l['n'])) {
            $byName[(string)$l['n']] ??= $l;   // … und die Nummer der Folie (1 = erste)
        }
    }
    foreach ([static fn($l) => $l['title'] && $l['body'], static fn($l) => (bool)$l['body'], static fn($l) => true] as $pred) {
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
/** Rechengrösse (1920 breit) auf die Grösse der Vorlage umrechnen (nur Mass-Schlüssel, nur Zahlen). */
$scale = static function (array $o) use (&$scale, $k): array {
    foreach ($o as $key => $v) {
        if (is_array($v)) {
            $o[$key] = $scale($v);
        } elseif ((is_int($v) || is_float($v)) && in_array($key, ['x', 'y'], true)) {
            $o[$key] = (int)round($v * $k);
        } elseif ((is_int($v) || is_float($v)) && in_array($key, ['w', 'h', 'fontSize', 'borderWidth', 'cellPadding', 'radius', 'width', 'dot', 'label', 'title', 'text'], true)) {
            $o[$key] = max(1, (int)round($v * $k));
        }
    }
    return $o;
};
$slide = static function (array $objects, string $notes, array $bgSpec, ?array $L, bool $lbg, array $native = []) use ($trans, $scale, $k): array {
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
$fg0 = $fg;
$size0 = $size;
$accent0 = $accent;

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
    if ($vorlage !== null) {
        $L = $defaultL;
        if ($layoutName !== '') {
            $L = $byName[mb_strtolower($layoutName)] ?? null;
            if ($L === null) {
                $L = $defaultL;
                $warn[] = ['code' => 'layout_unknown', 'n' => $nr, 'layout' => $layoutName];
            }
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
                'fontWeight' => !empty($ts['b']) ? 'bold' : null, 'italic' => !empty($ts['i']) ? true : null], static fn($v) => $v !== null);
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
        $mainObjs[] = $obj($text, $mx, $my, $mw, $below ? $tH : $mh, $size);
    }
    $imgTop = $text !== '' ? $my + $tH + 20 : $my;
    // Tabellen und Zeitstrahl teilen sich den Bereich unter dem Text; Bilder (falls auch da) bekommen den unteren Teil
    $blocks = count($tabs) + ($tlEvents ? 1 : 0);
    $areaBottom = $L !== null ? $my + $mh : $H - 40;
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
        foreach ($tabs as [$rows, $cw, $cap, $hasHead]) {
            $capH = $cap !== '' ? 60 : 0;
            if ($capH) {
                $blockObjs[] = $obj($cap, $mx, $by, $mw, $capH, max(18, (int)($size * 0.55)), ['italic' => true]);
            }
            $availH = (int)floor(count($rows) * $unitPx);
            $fs = (int)max(SF_IMPORT_MIN_TFS, min(40, floor($unitPx / 1.75)));
            $blockObjs[] = [
                'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'table', 'x' => $mx, 'y' => $by + $capH, 'w' => $mw, 'h' => $availH,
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
                'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'timeline', 'x' => $mx, 'y' => $by, 'w' => $mw, 'h' => (int)floor($tlUnits * $unitPx),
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
    $imgObjs = $imgs ? $layoutImages($imgs, $imgTop, $mx, $mw, $L !== null ? $my + $mh : null) : [];
    if ($verseMode === 'inline' && $vs) {
        $y = $text !== '' ? ($L !== null ? $my + (int)($mh * 0.55) : (int)($H * 0.55)) : $my;
        $blocks = array_map(static fn($v) => ($v['ref'] !== '' ? '**' . $v['ref'] . '**' . ($v['bible'] !== '' ? ' (' . $v['bible'] . ')' : '') . "\n" : '') . $v['text'], $vs);
        if ($mainObjs) {
            $mainObjs[0]['h'] = $y - $my - 20;
        }
        $mainObjs[] = $obj(implode("\n\n", $blocks), $mx, $y, $mw, ($L !== null ? $my + $mh : $H - 60) - $y, (int)($size * 0.85), ['italic' => true, 'color' => $accent]);
    }
    $mainObjs = array_merge($mainObjs, $blockObjs, $imgObjs);
    if ($mainObjs || $nativeMain || $notes !== '' || !$vs) {
        $slides[] = $slide($mainObjs, $notes, $bgSpec, $L, $lbg, $nativeMain);
    }
    $rSlots = $L['slotObjs']['ref'] ?? [];
    $vSlots = $L['slotObjs']['verse'] ?? [];
    $cap = $L !== null ? max(count($rSlots), count($vSlots)) : 0;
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
                $slides[] = $slide([], '', $bgSpec, $L, $lbg, $nat);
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
                $slides[] = $slide($vo, '', $bgSpec, $L, $lbg);
            }
        }
    }
    if (count($slides) > SF_IMPORT_MAX_SLIDES) {
        $fail(422, 'limit', 'zu viele erzeugte Folien (höchstens ' . SF_IMPORT_MAX_SLIDES . ')');
    }
}
$title = $clean($in['title'] ?? '', 200);
$title = $title !== '' ? mb_substr(str_replace("\n", ' ', $title), 0, 200) : 'StudyForge';

$id = '';
try {
    $id = Presentation::create($person, $title, $vorlage['width'] ?? $W, $vorlage['height'] ?? $H);
    if (isset($vorlage['set'])) {
        Presentation::updateMeta($id, ['layout_set_id' => $vorlage['set']]);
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
            unset($sl['_layout'], $sl['_lbg']);
            if ($F === null) {
                continue;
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
    $r = Workspace::alsNeueDatei($id, $person, $ziel['repo'], $ziel['dir'], $ziel['name'] !== '' ? $ziel['name'] : $title, true);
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
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
