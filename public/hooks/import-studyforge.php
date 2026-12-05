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
require dirname(__DIR__, 2) . '/src/StudyForgeImport.php';

sf_import_memory();   // vor dem Lesen des Körpers (bis 64 MB)
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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
unset($raw);
if (!is_array($in)) {
    $fail(400, 'bad_request');
}
echo json_encode(sf_import_studyforge($in, $person, $fail), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
