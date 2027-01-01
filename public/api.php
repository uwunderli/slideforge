<?php
require __DIR__ . '/../config.php';
// Bei JSON-Endpunkten dürfen keine HTML-Warnungen/Fehlerseiten in die Antwort rutschen.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function (Throwable $e) {
    error_log('SlideForge api.php: ' . $e->getMessage());
    if (class_exists('HubFehlerLog')) {
        HubFehlerLog::melden($e);
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unerwarteter Serverfehler.']);
});

function json_fail(string $message, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

function json_ok(array $data = []): void {
    echo json_encode(['ok' => true] + $data);
    exit;
}

/**
 * Kurzer Ausschnitt um die erste Fundstelle — damit die Trefferliste zeigt, WO im Text
 * etwas steht, und nicht nur den Namen der Folie.
 */
function sf_match_excerpt(string $text, string $suche, bool $beachteGross, int $rand = 32): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    $pos = $beachteGross ? mb_strpos($text, $suche) : mb_stripos($text, $suche);
    if ($pos === false) {
        return mb_substr($text, 0, 2 * $rand);
    }
    $von = max(0, $pos - $rand);
    $laenge = mb_strlen($suche) + 2 * $rand;
    $aus = mb_substr($text, $von, $laenge);
    return ($von > 0 ? '…' : '') . $aus . ($von + $laenge < mb_strlen($text) ? '…' : '');
}

/** 4.4.0: Fehler beim Speichern in die Medienverwaltung als verständlicher Satz. */
function sf_mf_fehler(string $code, string $meldung = ''): string
{
    if ($meldung !== '' && in_array($code, ['mf_config', 'unreachable', 'no_access'], true)) {
        return $meldung;   // Satz von MediaForge (z. B. «Diese Sammlung hat keinen Speicherort.»)
    }
    return match ($code) {
        'mf_missing' => t('mf_save.error_missing'),
        'no_access' => t('mf_save.error_access'),
        'too_large' => t('mf_save.error_too_large'),
        'mf_config' => t('mf_save.error_config'),
        'bad_request' => t('mf_save.error_request'),
        default => t('mf_save.error_unreachable'),
    };
}

if (!Auth::isLoggedIn()) {
    json_fail('Nicht angemeldet.', 401);
}
$me = Auth::currentUser();

// Eingaben einlesen: entweder JSON-Body (POST) oder Query-String (GET)
$raw = file_get_contents('php://input');
$body = [];
if ($raw !== '' && str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $body = json_decode($raw, true) ?? [];
}

$action = $_GET['action'] ?? $body['action'] ?? '';
$id = $_GET['id'] ?? $body['id'] ?? '';

if (!Presentation::exists($id)) {
    json_fail('Präsentation nicht gefunden.', 404);
}

$perm = Presentation::checkPermission($id, $me['id']);
if (!$perm) {
    json_fail('Kein Zugriff.', 403);
}
$canEdit = in_array($perm, ['owner', 'edit'], true);

// Alle verändernden Aktionen brauchen Edit-Recht + gültiges CSRF-Token
$mutating = ['save_slide', 'save_slide_label', 'add_slide', 'delete_slide', 'restore_slides', 'duplicate_slide', 'reorder_slides', 'apply_slide_template', 'apply_layout_from_set', 'apply_transition_slides', 'apply_transition_all', 'apply_background_slides', 'notes_outline_to_path', 'notes_outline_style', 'clip_copy_slides', 'clip_paste_slides', 'insert_presentation_file', 'find_replace', 'import_slide_to_layout_set', 'save_layout_set_settings', 'save_logos_zones_accordion', 'set_display_options', 'save_meta', 'delete_media_asset', 'cleanup_unused_media', 'shrink_mf_videos', 'remove_image_background', 'mf_ziele', 'mf_ablegen', 'webseite_pruefen', 'kalender_of_liste', 'datenfeld_daten', 'datenfeld_kalender', 'datenfeld_buecher', 'datenfeld_orte', 'vorbereiten_neu', 'signforge_info', 'signforge_folie', 'signforge_gruppen', 'signforge_gruppe_zuordnen', 'signforge_folien'];
// 4.14.0 (Controller B1): Kalender-Vorschau mit frei gesendeten Einstellungen (`objekt`) nur wie ein Bearbeiten-Schritt (Recht Bearbeiten + CSRF);
// mit Leserecht nur das gespeicherte Objekt der Präsentation (objektId).
if ($action === 'kalender_daten' && is_array($body['objekt'] ?? null)) {
    $mutating[] = 'kalender_daten';
}
if (in_array($action, $mutating, true)) {
    if (!$canEdit) {
        json_fail('Keine Bearbeitungsrechte.', 403);
    }
    $token = $body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        json_fail('Ungültiges CSRF-Token.', 403);
    }
}

// Folienvorlagen (nicht Folien-Sets) dürfen immer nur genau eine Folie haben.
$multiSlideActions = ['add_slide', 'delete_slide', 'duplicate_slide', 'reorder_slides', 'restore_slides'];
if (in_array($action, $multiSlideActions, true) && Presentation::isTemplate($id) && !LayoutSet::isLayoutSet($id)) {
    json_fail('Folienvorlagen bestehen bewusst aus nur einer Folie.', 400);
}

switch ($action) {
    case 'get_slides':
        $slides = Presentation::getSlides($id);
        $meta = Presentation::getMeta($id);
        json_ok(['slides' => $slides['slides'], 'meta' => $meta, 'permission' => $perm]);
        break;

    case 'kalender_daten':
        /* Kalender-Objekt (4.13), nur lesend: Einträge im Zeitraum und das SVG für den Editor.
           Ohne `objekt`: das gespeicherte Objekt dieser Präsentation (objektId), Leserecht genügt (oben geprüft).
           Mit `objekt` (aktuelle, evtl. ungespeicherte Einstellungen aus dem Editor): nur mit Recht Bearbeiten + CSRF (oben, $mutating,
           Controller B1). Abruf der Quelle nur auf dem Server, mit den harten Grenzen in KalenderQuelle; OF-Kalender nur, was OF dem
           Systembenutzer freigibt (OF calendar-events.php). */
        $objektId = (string)($body['objektId'] ?? '');
        $objekt = is_array($body['objekt'] ?? null) ? $body['objekt'] : null;
        if ($objekt === null) {
            $objekt = preg_match('/^[A-Za-z0-9_-]{1,64}$/', $objektId) === 1 ? KalenderRenderer::finden(Presentation::getSlides($id), $objektId) : null;
            if ($objekt === null) {
                json_fail('Kalender-Objekt nicht gefunden.', 404);
            }
        }
        $kd = KalenderRenderer::daten($objekt, true);
        $antwort = [
            'anzahl' => count($kd['eintraege']),
            'eintraege' => array_map(static fn(array $e): array => [
                'start' => date('c', (int)$e['start']), 'ende' => date('c', (int)$e['ende']), 'ganztag' => (bool)$e['ganztag'],
                'titel' => $e['titel'], 'ort' => $e['ort'], 'kategorie' => $e['kategorie'], 'kalender' => $e['kalender'],
            ], array_slice($kd['eintraege'], 0, 100)),
            'stand' => $kd['stand'] > 0 ? date('H:i', $kd['stand']) : '',
            'fehler' => KalenderQuelle::fehlerText($kd['fehler']),
        ];
        if (!empty($body['svg'])) {
            $sw = max(40, min(10000, (int)($body['w'] ?? $objekt['w'] ?? 800)));
            $sh = max(30, min(10000, (int)($body['h'] ?? $objekt['h'] ?? 400)));
            $antwort['svg'] = KalenderRenderer::svg($kd['k'], $kd['eintraege'], (float)$sw, (float)$sh, $kd['monat']);
        }
        json_ok($antwort);
        break;

    case 'kalender_of_liste':
        /* OfficeForge-Kalender mit Feldern (4.13, App-Kontext/Systembenutzer, Entscheid Urs 29.11.): OF liefert nur, was Menschen dem
           Systembenutzer freigegeben haben. Nur für die Auswahl im Editor: Recht Bearbeiten + CSRF (oben, $mutating, Controller B1). */
        $ol = KalenderQuelle::ofKalender(true);
        json_ok(['kalender' => $ol['kalender'], 'fehler' => KalenderQuelle::fehlerText($ol['fehler'])]);
        break;

    case 'datenfeld_daten':
        /* Datenfeld (4.15.0), Vorschau im Editor: Einstellungen aus der Anfrage, Daten nur mit den Rechten der angemeldeten Person
           (Bearbeiten-Recht + CSRF über $mutating). Keine fremde Person, kein Verweis auf gespeicherte Objekte. */
        $dd = Datenfeld::daten(Datenfeld::normalize(is_array($body['df'] ?? null) ? $body['df'] : null), (string)$me['id'], true);
        json_ok([
            'zeilen' => $dd['zeilen'],
            'stand' => $dd['stand'] > 0 ? date('H:i', $dd['stand']) : '',
            'fehler' => Datenfeld::fehlerText($dd['fehler']),
        ]);
        break;

    case 'dyn_termin':
        /* Dynamisches Feld (4.67.0), Vorschau im Editor: nächster Termin aus der Quelle des Feldes (`t`, Kalender + Muster) oder, ohne `t`,
           aus der Termin-Bedingung der Folie des Objekts (`obj`, gespeicherter Stand). Rechte der angemeldeten Person. */
        $dq = is_array($body['t'] ?? null) ? SignForgeAnzeige::termin($body['t']) : DynText::folienTermin(Presentation::getSlides($id), (string)($body['obj'] ?? ''));
        $dx = null;
        if ($dq !== null) {
            try {
                $dx = DynText::naechster($dq, (string)$me['id'], true);
            } catch (Throwable) {
                json_ok(['termin' => null, 'hat' => true, 'fehler' => true]);
                break;
            }
        }
        json_ok(['termin' => $dx, 'hat' => $dq !== null, 'fehler' => false]);
        break;

    case 'datenfeld_kalender':
        /* OF-Kalender, die die angemeldete Person sieht (AppCall mit Person; OfficeForge entscheidet). */
        $dk = Datenfeld::ofKalender((string)$me['id']);
        json_ok(['kalender' => $dk['kalender'], 'fehler' => Datenfeld::fehlerText($dk['fehler'])]);
        break;

    case 'datenfeld_buecher':
        /* OF-Adressbücher, die die angemeldete Person sieht (dort legt PD die Personen ab). */
        $db = Datenfeld::ofBuecher((string)$me['id']);
        json_ok(['buecher' => $db['buecher'], 'fehler' => Datenfeld::fehlerText($db['fehler'])]);
        break;

    case 'datenfeld_orte':
        /* Wetter: Ort → Koordinaten (Open-Meteo-Ortssuche über AussenAbruf). */
        $do = Datenfeld::orteSuchen((string)($body['name'] ?? ''));
        json_ok(['orte' => $do['orte'], 'fehler' => Datenfeld::fehlerText($do['fehler'])]);
        break;

    case 'slide_thumbnails':
        $slidesData = Presentation::getSlides($id);
        $meta = Presentation::getMeta($id) ?? [];
        $slideW = max(1, (int)($meta['width'] ?? 1920));
        $slideH = max(1, (int)($meta['height'] ?? 1080));
        $schematic = !empty($_GET['schematic']);
        $thumbnails = [];
        foreach ($slidesData['slides'] ?? [] as $slide) {
            $bg = $slide['background'] ?? null;
            $color = '#333333';
            if ($bg) {
                if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') {
                    $color = $bg['value'] ?? '#333333';
                } elseif (($bg['type'] ?? '') === 'image') {
                    $color = '#222222';
                }
            }
            $thumbnails[] = [
                'id' => $slide['id'],
                'html' => $schematic
                    ? SlideRenderer::renderSlideSchematicThumbnailHtml($slide, $slideW, $slideH)
                    : SlideRenderer::renderSlideThumbnailHtml($slide, null),
                'color' => $color,
            ];
        }
        json_ok(['thumbnails' => $thumbnails]);
        break;

    case 'save_slide':
        $index = (int)($body['index'] ?? -1);
        $background = $body['background'] ?? ['type' => 'color', 'value' => '#111111'];
        $objects = $body['objects'] ?? [];
        $transition = $body['transition'] ?? null;
        $autoAdvance = isset($body['autoAdvance']) ? (int)$body['autoAdvance'] : null;
        $notes = isset($body['notes']) ? (string)$body['notes'] : null;
        $layoutKey = array_key_exists('layoutKey', $body) ? (string)$body['layoutKey'] : null;
        $label = array_key_exists('label', $body) ? (string)$body['label'] : null;
        $layoutSetSlideId = array_key_exists('layoutSetSlideId', $body) ? (string)$body['layoutSetSlideId'] : null;
        $slideId = isset($body['slide_id']) ? (string)$body['slide_id'] : null;
        $result = Presentation::saveSlide($id, $index, $background, $objects, $transition, $autoAdvance, $notes, $layoutKey, $label, $layoutSetSlideId, $slideId);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'signforge_info':
        /* SignForge-Reiter (4.55.0): nur wenn SignForge im selben Hub antwortet; Gruppen dieser Datei. Bearbeiten-Recht + CSRF über $mutating. */
        $sv = SignForgeAnzeige::verfuegbar((string)$me['id']);
        json_ok(['verfuegbar' => $sv['ok'], 'version' => $sv['version']] + ($sv['ok'] ? SignForgeAnzeige::lesen($id) : ['gruppen' => []]));
        break;

    case 'signforge_folie':
        $r = SignForgeAnzeige::folieSetzen($id, (string)($body['slide_id'] ?? ''), (int)($body['index'] ?? -1), is_array($body['anzeige'] ?? null) ? $body['anzeige'] : []);
        if (isset($r['fehler'])) {
            json_fail((string)$r['fehler'], 400);
        }
        json_ok(['slides' => $r['slides']]);
        break;

    case 'signforge_folien':
        /* Mehrere markierte Folien: dieselben Zeiten/Termine (nur die mitgeschickten Felder); Bearbeiten-Recht + CSRF über $mutating. */
        $r = SignForgeAnzeige::folienAendern($id, is_array($body['slide_ids'] ?? null) ? $body['slide_ids'] : [], is_array($body['patch'] ?? null) ? $body['patch'] : []);
        if (isset($r['fehler'])) {
            json_fail((string)$r['fehler'], 400);
        }
        json_ok(['slides' => $r['slides']]);
        break;

    case 'signforge_gruppe_zuordnen':
        /* Mehrere markierte Folien einer (auch neuen) Gruppe zuordnen; Bearbeiten-Recht + CSRF über $mutating. */
        $r = SignForgeAnzeige::gruppeZuordnen($id, is_array($body['slide_ids'] ?? null) ? $body['slide_ids'] : [], (string)($body['gruppe'] ?? ''), is_array($body['neu'] ?? null) ? $body['neu'] : null);
        if (isset($r['fehler'])) {
            json_fail((string)$r['fehler'], 400);
        }
        json_ok(['slides' => $r['slides'], 'gruppen' => $r['gruppen']]);
        break;

    case 'signforge_gruppen':
        $r = SignForgeAnzeige::gruppenSetzen($id, $body['gruppen'] ?? []);
        json_ok(['slides' => $r['slides'], 'gruppen' => SignForgeAnzeige::lesen($id)['gruppen']]);
        break;

    case 'save_slide_label':
        $index = (int)($body['index'] ?? -1);
        $label = (string)($body['label'] ?? '');
        $result = Presentation::saveSlideLabel($id, $index, $label);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'add_slide':
        $afterIndex = isset($body['after_index']) ? (int)$body['after_index'] : null;
        $result = Presentation::addSlide($id, $afterIndex);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'notes_outline_style':
    case 'notes_outline_to_path':   // alter Name, damit ein noch geladener Editor weiterläuft
        /* Stellt die Gliederung am Anfang der Notizen zwischen zwei Schreibweisen um:
             headings  „# A", „## B", „### C"  (untereinander)
             path      „**A > B > C**"          (eine Zeile)
           Angefasst wird nur der zusammenhängende Block am Anfang; alles darunter
           bleibt Zeichen für Zeichen stehen. Beide Richtungen sind wiederholbar —
           eine fette Zeile ist keine Überschrift und umgekehrt. */
        $stil = strtolower(trim((string)($body['style'] ?? 'path')));
        if (!in_array($stil, ['path', 'headings'], true)) {
            $stil = 'path';
        }

        $ausNotizen = static function (string $notizen) use ($stil): ?string {
            $zeilen = preg_split('/\R/u', $notizen) ?: [];
            if ($zeilen === []) {
                return null;
            }
            $titel = [];
            $rest = [];
            if ($stil === 'path') {
                $rest = $zeilen;
                foreach ($zeilen as $k => $zeile) {
                    if (preg_match('/^\s*#{1,6}\s*(.+?)\s*$/u', $zeile, $m)) {
                        $titel[] = $m[1];
                        continue;
                    }
                    $rest = array_slice($zeilen, $k);
                    break;
                }
                if (count($titel) === count($zeilen)) {
                    $rest = [];
                }
                if ($titel === []) {
                    return null;
                }
                $kopf = ['**' . implode(' > ', $titel) . '**'];
            } else {
                /* Gegenrichtung: Die erste Zeile muss ganz fett sein. Die Teile werden
                   am „>" getrennt und bekommen wieder je eine Ebene. */
                if (!preg_match('/^\s*\*\*(.+?)\*\*\s*$/u', $zeilen[0], $m)) {
                    return null;
                }
                $titel = array_values(array_filter(
                    array_map('trim', explode('>', $m[1])),
                    fn($t) => $t !== ''
                ));
                if ($titel === []) {
                    return null;
                }
                $kopf = [];
                foreach ($titel as $ebene => $t) {
                    $kopf[] = str_repeat('#', min(6, $ebene + 1)) . ' ' . $t;
                }
                $rest = array_slice($zeilen, 1);
            }
            return $rest === []
                ? implode("\n", $kopf)
                : implode("\n", $kopf) . "\n" . implode("\n", $rest);
        };

        $slidesData = Presentation::getSlides($id);
        $umgestellt = 0;
        foreach (($slidesData['slides'] ?? []) as $i => $slide) {
            $notizen = (string)($slide['notes'] ?? '');
            if ($notizen === '') {
                continue;
            }
            $neu = $ausNotizen($notizen);
            if ($neu === null || $neu === $notizen) {
                continue;
            }
            Presentation::saveSlide(
                $id,
                $i,
                $slide['background'] ?? ['type' => 'color', 'value' => '#111111'],
                $slide['objects'] ?? [],
                $slide['transition'] ?? null,
                $slide['autoAdvance'] ?? null,
                $neu,
                $slide['layoutKey'] ?? null,
                $slide['label'] ?? null,
                $slide['layoutSetSlideId'] ?? null,
                (string)($slide['id'] ?? '')
            );
            $umgestellt++;
        }
        json_ok([
            'changed' => $umgestellt,
            'slides' => Presentation::getSlides($id)['slides'],
        ]);
        break;

    case 'find_replace':
        /* Suchen und Ersetzen über die ganze Präsentation. Ohne `replace` wird nur
           gesucht und nichts verändert — das ist die Liste, die der Dialog anzeigt. */
        $suche = (string)($body['search'] ?? '');
        if ($suche === '') {
            json_fail('Kein Suchbegriff angegeben.', 400);
        }
        $ersatz = array_key_exists('replace', $body) ? (string)$body['replace'] : null;
        $beachteGross = !empty($body['case_sensitive']);
        $auchNotizen = !empty($body['include_notes']);
        $nurIndices = is_array($body['indices'] ?? null)
            ? array_flip(array_map('intval', $body['indices']))
            : null;

        $slidesData = Presentation::getSlides($id);
        $treffer = [];
        $ersetzt = 0;
        foreach (($slidesData['slides'] ?? []) as $i => $slide) {
            if ($nurIndices !== null && !isset($nurIndices[$i])) {
                continue;
            }
            $anzahl = 0;
            $auszug = '';
            $neueObjekte = $slide['objects'] ?? [];
            foreach ($neueObjekte as $k => $obj) {
                if (($obj['type'] ?? '') !== 'text') {
                    continue;
                }
                $text = (string)($obj['text'] ?? '');
                $n = $beachteGross ? substr_count($text, $suche) : substr_count(mb_strtolower($text), mb_strtolower($suche));
                if ($n === 0) {
                    continue;
                }
                $anzahl += $n;
                if ($auszug === '') {
                    $auszug = sf_match_excerpt($text, $suche, $beachteGross);
                }
                if ($ersatz !== null) {
                    $neueObjekte[$k]['text'] = $beachteGross
                        ? str_replace($suche, $ersatz, $text)
                        : preg_replace('/' . preg_quote($suche, '/') . '/iu', str_replace('$', '\\$', $ersatz), $text);
                }
            }
            $notizen = (string)($slide['notes'] ?? '');
            $notizenNeu = $notizen;
            if ($auchNotizen && $notizen !== '') {
                $n = $beachteGross ? substr_count($notizen, $suche) : substr_count(mb_strtolower($notizen), mb_strtolower($suche));
                if ($n > 0) {
                    $anzahl += $n;
                    if ($auszug === '') {
                        $auszug = sf_match_excerpt($notizen, $suche, $beachteGross);
                    }
                    if ($ersatz !== null) {
                        $notizenNeu = $beachteGross
                            ? str_replace($suche, $ersatz, $notizen)
                            : preg_replace('/' . preg_quote($suche, '/') . '/iu', str_replace('$', '\\$', $ersatz), $notizen);
                    }
                }
            }
            if ($anzahl === 0) {
                continue;
            }
            $treffer[] = [
                'index' => $i,
                'count' => $anzahl,
                'label' => LayoutSet::slideLabel($slide),
                'excerpt' => $auszug,
            ];
            if ($ersatz !== null) {
                Presentation::saveSlide(
                    $id,
                    $i,
                    $slide['background'] ?? ['type' => 'color', 'value' => '#111111'],
                    $neueObjekte,
                    $slide['transition'] ?? null,
                    $slide['autoAdvance'] ?? null,
                    $notizenNeu,
                    $slide['layoutKey'] ?? null,
                    $slide['label'] ?? null,
                    $slide['layoutSetSlideId'] ?? null,
                    (string)($slide['id'] ?? '')
                );
                $ersetzt += $anzahl;
            }
        }
        json_ok([
            'matches' => $treffer,
            'replaced' => $ersetzt,
            'slides' => $ersatz !== null ? Presentation::getSlides($id)['slides'] : null,
        ]);
        break;

    case 'clip_copy_slides':
        $indices = is_array($body['indices'] ?? null) ? $body['indices'] : [];
        $slidesData = Presentation::getSlides($id);
        $auswahl = [];
        foreach ($indices as $i) {
            $i = (int)$i;
            if (isset($slidesData['slides'][$i])) {
                $auswahl[] = $slidesData['slides'][$i];
            }
        }
        if ($auswahl === []) {
            json_fail('Keine Folien ausgewählt.', 400);
        }
        $meta = Presentation::getMeta($id) ?? [];
        $anzahl = SlideClipboard::add($me['id'], $id, (string)($meta['title'] ?? ''), $auswahl);
        json_ok(['copied' => $anzahl, 'clipboard' => SlideClipboard::summary($me['id'])]);
        break;

    case 'clip_paste_slides':
        $afterIndex = isset($body['after_index']) ? (int)$body['after_index'] : null;
        $clipIds = is_array($body['clip_ids'] ?? null) ? $body['clip_ids'] : [];
        $geholt = SlideClipboard::fetchFor($me['id'], $clipIds, $id);
        if ($geholt['slides'] === []) {
            json_fail('Die Zwischenablage ist leer.', 400);
        }
        $result = Presentation::insertSlides($id, $geholt['slides'], $afterIndex);
        json_ok(['slides' => $result['slides'], 'warnings' => $geholt['warnings']]);
        break;

    case 'insert_presentation_file':
        /* Datei aus dem FileForge-Dialog (Urs 27.11.: «FF Piker verwenden»): `ref` wird als die angemeldete Person über
           AppCall geholt, das Recht prüft FileForge. Hochladen vom Rechner bietet der Dialog selbst. */
        $afterIndex = isset($body['after_index']) ? (int)$body['after_index'] : null;
        try {
            $ff = FfFile::fetchTemp((string)$me['id'], (string)($body['ref'] ?? ''));
            $geholt = PresentationInsert::slidesFromFile($id, $ff['path'], $ff['name'], (string)$me['id']);
        } catch (Throwable $e) {
            json_fail($e->getMessage(), 400);
        }
        if ($geholt['slides'] === []) {
            json_fail(t('insertpres.empty'), 400);
        }
        $result = Presentation::insertSlides($id, $geholt['slides'], $afterIndex);
        json_ok(['slides' => $result['slides'], 'inserted' => count($geholt['slides']), 'warnings' => $geholt['warnings']]);
        break;

    case 'duplicate_slide':
        $index = (int)($body['index'] ?? -1);
        $result = Presentation::duplicateSlide($id, $index);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'delete_slide':
        $index = (int)($body['index'] ?? -1);
        $result = Presentation::deleteSlide($id, $index);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'restore_slides':
        /* Rückgängig/Wiederholen von Folien-Aktionen (3.7.0): der Editor schickt die
           vollständige Folienliste aus seinem Verlauf. Recht = Bearbeiten wie alle Schreibwege. */
        $liste = $body['slides'] ?? null;
        if (!is_array($liste) || $liste === [] || !array_is_list($liste) || count($liste) > Presentation::MAX_RESTORE_SLIDES) {
            json_fail(t('editor.restore_invalid'), 400);
        }
        $result = Presentation::restoreSlides($id, $liste);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'toggle_slide_present_disabled':
        $index = (int)($body['index'] ?? -1);
        $result = Presentation::toggleSlidePresentDisabled($id, $index);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'reorder_slides':
        $order = $body['order'] ?? [];
        $result = Presentation::reorderSlides($id, $order);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'apply_transition_all':
        $transition = (string)($body['transition'] ?? 'slide');
        $autoAdvance = array_key_exists('autoAdvance', $body) ? max(0, (int)$body['autoAdvance']) : null;
        $result = Presentation::applyTransitionToAll($id, $transition, $autoAdvance);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'apply_transition_slides':
        $indices = array_values(array_filter(array_map('intval', $body['indices'] ?? []), fn($i) => $i >= 0));
        $transition = (string)($body['transition'] ?? 'slide');
        $autoAdvance = array_key_exists('autoAdvance', $body) ? max(0, (int)$body['autoAdvance']) : null;
        if ($indices === []) {
            json_fail('Keine Folien ausgewählt.', 400);
        }
        $result = Presentation::applyTransitionToSlides($id, $indices, $transition, $autoAdvance);
        json_ok(['slides' => $result['slides']]);
        break;

    case 'apply_background_slides':
        /* Hintergrund auf mehrere ausgewählte Folien (Urs 29.11. «Mehrfachzuweisung ermöglichen»): ganzer Hintergrund
           (Bild/Video) oder nur Bildfilter/Ausschnitt. Folien über ihre Kennung; Recht = Bearbeiten wie alle Schreibwege. */
        $ids = array_values(array_filter(is_array($body['ids'] ?? null) ? $body['ids'] : [], 'is_string'));
        if ($ids === [] || count($ids) > Presentation::MAX_RESTORE_SLIDES) {
            json_fail('Keine Folien ausgewählt.', 400);
        }
        $bgNeu = is_array($body['background'] ?? null) ? $body['background'] : null;
        $felder = is_array($body['felder'] ?? null) ? $body['felder'] : null;
        if ($bgNeu === null && $felder === null) {
            json_fail('Kein Hintergrund angegeben.', 400);
        }
        [$result, $geaendert] = Presentation::applyBackgroundToSlides($id, $ids, $bgNeu, $felder);
        json_ok(['slides' => $result['slides'], 'changed' => $geaendert]);
        break;

    case 'list_slide_templates':
        [$mine, $shared] = Presentation::listTemplatesForUser($me['id']);
        $enrichTemplateThumb = static function (array $meta): array {
            $slides = Presentation::getSlides($meta['id'])['slides'] ?? [];
            $slide = $slides[0] ?? null;
            if ($slide) {
                $bg = $slide['background'] ?? null;
                $color = '#333333';
                if ($bg) {
                    if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') {
                        $color = $bg['value'] ?? '#333333';
                    } elseif (($bg['type'] ?? '') === 'image') {
                        $color = '#222222';
                    }
                }
                $slideW = max(100, (int)($meta['width'] ?? 1920));
                $slideH = max(100, (int)($meta['height'] ?? 1080));
                $meta['thumbHtml'] = SlideRenderer::renderSlideSchematicThumbnailHtml($slide, $slideW, $slideH);
                $meta['thumbColor'] = $color;
            }
            return $meta;
        };
        json_ok([
            'mine' => array_map($enrichTemplateThumb, $mine),
            'shared' => array_map($enrichTemplateThumb, $shared),
        ]);
        break;

    case 'list_layout_sets':
        [$mine, $shared] = LayoutSet::listForUser($me['id']);
        json_ok(['mine' => $mine, 'shared' => $shared]);
        break;

    case 'list_layout_set_layouts':
        $setId = $body['layout_set_id'] ?? ($_GET['layout_set_id'] ?? '');
        if (!Presentation::exists((string)$setId)) {
            // Folien-Set gibt es in dieser FolienSchmiede nicht (z. B. aus einer anderen Installation übernommen): keine Fehlermeldung, Hinweis.
            json_ok(['layouts' => [], 'layout_set_id' => $setId, 'missing' => true]);
        }
        if (!LayoutSet::isLayoutSet($setId) || !Presentation::canUseTemplate($setId, $me['id'])) {
            json_fail('Keine Berechtigung für dieses Folien-Set.', 403);
        }
        $setMeta = Presentation::getMeta($setId);
        $slideW = max(100, (int)($setMeta['width'] ?? 1920));
        $slideH = max(100, (int)($setMeta['height'] ?? 1080));
        $layouts = [];
        foreach (Presentation::getSlides($setId)['slides'] ?? [] as $slide) {
            $key = LayoutSet::resolveSlideLayoutKey($slide);
            if ($key === '') {
                continue;
            }
            $bg = $slide['background'] ?? null;
            $color = '#333333';
            if ($bg) {
                if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') {
                    $color = $bg['value'] ?? '#333333';
                } elseif (($bg['type'] ?? '') === 'image') {
                    $color = '#222222';
                }
            }
            $layouts[] = [
                'slideId' => (string)($slide['id'] ?? ''),
                'layoutKey' => $key,
                'title' => LayoutSet::slideLabel($slide),
                'slide' => $slide,
                'thumbHtml' => SlideRenderer::renderSlideThumbnailHtml($slide, null),
                'thumbColor' => $color,
            ];
        }
        json_ok(['layouts' => $layouts, 'layout_set_id' => $setId]);
        break;

    case 'apply_layout_from_set':
        $index = (int)($body['index'] ?? -1);
        $setId = $body['layout_set_id'] ?? '';
        $layoutKey = (string)($body['layout_key'] ?? '');
        $layoutSlideId = trim((string)($body['layout_slide_id'] ?? ''));
        if (!LayoutSet::isLayoutSet($setId) || !Presentation::canUseTemplate($setId, $me['id'])) {
            json_fail('Keine Berechtigung für dieses Folien-Set.', 403);
        }
        $layoutSlide = $layoutSlideId !== ''
            ? LayoutSet::findLayout($setId, $layoutKey, $layoutSlideId)
            : LayoutSet::findLayout($setId, $layoutKey);
        if (!$layoutSlide) {
            json_fail('Layout nicht gefunden.', 404);
        }
        /* Mehrere Folien auf einmal: Wer im Raster eine Auswahl hat, will die Vorlage
           allen zuweisen. Ohne Auswahl bleibt es bei der aktuellen Folie. */
        $indices = is_array($body['indices'] ?? null) ? $body['indices'] : [];
        $indices = array_values(array_unique(array_map('intval', $indices)));
        if ($indices === []) {
            $indices = [$index];
        }
        sort($indices);

        $slidesData = Presentation::getSlides($id);
        $layoutLabel = trim((string)($layoutSlide['label'] ?? ''));
        if ($layoutLabel === '') {
            $layoutLabel = LayoutSet::slideLabel($layoutSlide);
        }
        $setSlideId = (string)($layoutSlide['id'] ?? $layoutSlideId);

        $result = null;
        $getroffen = 0;
        foreach ($indices as $i) {
            $current = $slidesData['slides'][$i] ?? null;
            if (!$current) {
                continue;
            }
            $merged = LayoutSet::applyLayoutToSlide($current, $layoutSlide);
            if ($layoutLabel !== '') {
                $merged['label'] = $layoutLabel;
            }
            if ($setSlideId !== '') {
                $merged['layoutSetSlideId'] = $setSlideId;
            }
            $result = Presentation::saveSlide(
                $id,
                $i,
                $merged['background'],
                $merged['objects'],
                $merged['transition'] ?? null,
                $merged['autoAdvance'] ?? null,
                $merged['notes'] ?? null,
                $merged['layoutKey'] ?? $layoutKey,
                $merged['label'] ?? null,
                $merged['layoutSetSlideId'] ?? null
            );
            $getroffen++;
        }
        if ($getroffen === 0) {
            json_fail('Folie nicht gefunden.', 404);
        }
        if (!empty($merged['label']) && empty($result['slides'][$index]['label'])) {
            $result = Presentation::saveSlideLabel($id, $index, (string)$merged['label']);
        }
        json_ok(['slides' => $result['slides']]);
        break;

    case 'import_slide_to_layout_set':
        $index = (int)($body['index'] ?? -1);
        $setId = trim((string)($body['layout_set_id'] ?? ''));
        $layoutKey = trim((string)($body['layout_key'] ?? ''));
        if (!LayoutSet::isLayoutSet($setId)) {
            json_fail(t('tpl.layout_set_invalid'), 400);
        }
        $setMeta = Presentation::getMeta($setId);
        $canEditSet = $setMeta
            && ($setMeta['owner_id'] === $me['id'] || Auth::isAdmin());
        if (!$canEditSet) {
            json_fail(t('tpl.no_permission'), 403);
        }
        if ($layoutKey === '') {
            $slidesData = Presentation::getSlides($id);
            $slide = $slidesData['slides'][$index] ?? null;
            $layoutKey = $slide ? LayoutSet::layoutKeyFromTitle(LayoutSet::slideLabel($slide)) : '';
        }
        try {
            LayoutSet::importPresentationSlide($setId, $id, $index, $layoutKey);
        } catch (Throwable $e) {
            json_fail($e->getMessage(), 400);
        }
        json_ok(['message' => t('editor.import_slide_to_set_done')]);
        break;

    case 'save_layout_set_settings':
        if (!LayoutSet::isLayoutSet($id) || !Presentation::canUseTemplate($id, $me['id'])) {
            json_fail('Keine Berechtigung.', 403);
        }
        $fields = [];
        if (isset($body['logosNotesOrder']) && is_array($body['logosNotesOrder'])) {
            $fields['logosNotesOrder'] = array_values(array_filter(
                array_map('strval', $body['logosNotesOrder']),
                fn($r) => in_array($r, LayoutSet::LOGOS_ROLES, true)
            ));
        }
        if (isset($body['elementZones']) && is_array($body['elementZones'])) {
            $zones = [];
            foreach (LayoutSet::ELEMENT_ZONES as $zone) {
                $roles = $body['elementZones'][$zone] ?? [];
                if (!is_array($roles)) {
                    continue;
                }
                $zones[$zone] = array_values(array_filter(
                    array_map('strval', $roles),
                    fn($r) => in_array($r, LayoutSet::LOGOS_ZONE_ROLES, true)
                ));
            }
            $fields['elementZones'] = $zones;
        }
        if (isset($body['elementTextLinks']) && is_array($body['elementTextLinks'])) {
            $links = [];
            foreach (ElementLink::allRoles() as $role) {
                if (!array_key_exists($role, $body['elementTextLinks'])) {
                    continue;
                }
                $val = $body['elementTextLinks'][$role];
                $links[$role] = ($val !== null && $val !== '') ? (string)$val : null;
            }
            $fields['elementTextLinks'] = $links;
        }
        if (isset($body['logosImportSettings']) && is_array($body['logosImportSettings'])) {
            $fields['logosImportSettings'] = LayoutSet::normalizeLogosImportSettings($body['logosImportSettings']);
        }
        if (!empty($fields)) {
            Presentation::updateMeta($id, $fields);
        }
        $meta = Presentation::getMeta($id) ?? [];
        json_ok([
            'meta' => $meta,
            'elementZones' => LayoutSet::elementZones($meta),
            'elementTextLinks' => LayoutSet::elementTextLinks($meta),
            'logosImportSettings' => LayoutSet::logosImportSettings($meta),
        ]);
        break;

    case 'save_logos_zones_accordion':
        Auth::setLogosZonesAccordionOpen($me['id'], !empty($body['open']));
        json_ok(['open' => Auth::logosZonesAccordionOpen(Auth::currentUser())]);
        break;

    case 'apply_slide_template':
        $index = (int)($body['index'] ?? -1);
        $templateId = $body['template_id'] ?? '';
        if (!Presentation::canUseTemplate($templateId, $me['id'])) {
            json_fail('Keine Berechtigung für diese Vorlage.', 403);
        }
        $slide = Presentation::getTemplateSlideContent($templateId);
        if (!$slide) {
            json_fail('Vorlage ist leer oder ungültig.', 404);
        }
        /* Mehrere Folien auf einmal: Die Rasteransicht schickt `indices`. Ohne das
           Feld bleibt es bei der einen Folie aus `index` — gleiches Vorgehen wie bei
           apply_layout_from_set. */
        $indices = is_array($body['indices'] ?? null) ? $body['indices'] : [];
        $indices = array_values(array_unique(array_map('intval', $indices)));
        if ($indices === []) {
            $indices = [$index];
        }
        sort($indices);
        $result = null;
        foreach ($indices as $i) {
            $result = Presentation::saveSlide(
                $id, $i,
                $slide['background'] ?? ['type' => 'color', 'value' => '#111111'],
                $slide['objects'] ?? [],
                $slide['transition'] ?? 'slide'
            );
        }
        json_ok(['slides' => $result['slides'] ?? Presentation::getSlides($id)['slides']]);
        break;

    case 'set_display_options':
        $fields = [];
        if (array_key_exists('show_progress', $body)) {
            $fields['show_progress'] = !empty($body['show_progress']);
        }
        if (array_key_exists('show_controls', $body)) {
            $fields['show_controls'] = !empty($body['show_controls']);
        }
        Presentation::updateMeta($id, $fields);
        json_ok(['meta' => Presentation::getMeta($id)]);
        break;

    case 'save_meta':
        $meta = Presentation::getMeta($id) ?? [];
        $fields = [];
        if (array_key_exists('title', $body)) {
            $title = trim((string)$body['title']);
            // 4.42.0: die Standardvorlage behält ihren Namen (sonst liesse sie sich über den Titel verlieren)
            if ($title !== '' && !Presentation::isDefaultLayoutSet($id)) {
                $fields['title'] = $title;
            }
        }
        if (array_key_exists('width', $body)) {
            $fields['width'] = max(100, (int)$body['width']);
        }
        if (array_key_exists('height', $body)) {
            $fields['height'] = max(100, (int)$body['height']);
        }
        if (array_key_exists('safe_margin', $body)) {
            $fields['safe_margin'] = max(0, (int)$body['safe_margin']);
        }
        if (empty($meta['is_template'])) {
            if (array_key_exists('presentation_duration', $body)) {
                $fields['presentation_duration'] = max(1, (int)$body['presentation_duration']);
            }
            if (array_key_exists('layout_set_id', $body)) {
                $fields['layout_set_id'] = trim((string)$body['layout_set_id']);
            }
        }
        if ($fields) {
            Presentation::updateMeta($id, $fields);
        }
        json_ok(['meta' => Presentation::getMeta($id)]);
        break;

    case 'list_media':
        json_ok(['items' => Presentation::listMediaAssets($id)]);
        break;

    case 'delete_media_asset':
        $filename = basename((string)($body['filename'] ?? ''));
        $result = Presentation::deleteMediaAsset($id, $filename);
        if (!$result['ok']) {
            $messages = [
                'invalid_filename' => 'Ungültiger Dateiname.',
                'in_use' => 'Datei wird noch auf mindestens einer Folie verwendet.',
                'not_found' => 'Datei nicht gefunden.',
                'delete_failed' => 'Löschen fehlgeschlagen.',
            ];
            json_fail($messages[$result['error']] ?? 'Löschen fehlgeschlagen.', 400);
        }
        json_ok(['items' => Presentation::listMediaAssets($id)]);
        break;

    case 'cleanup_unused_media':
        $result = Presentation::cleanupUnusedMediaAssets($id);
        if (!$result['ok']) {
            $messages = [
                'delete_failed' => 'Einige Dateien konnten nicht gelöscht werden.',
            ];
            json_fail($messages[$result['error']] ?? 'Aufräumen fehlgeschlagen.', 400);
        }
        json_ok([
            'items' => Presentation::listMediaAssets($id),
            'deleted' => $result['deleted'] ?? [],
            'count' => (int)($result['count'] ?? 0),
        ]);
        break;

    /* 4.21.0: Stand des vorbereiteten Hintergrund-Videos einer Folie (Medien › Hintergrund), Leserecht genügt. */
    case 'vorbereiten_stand':
        json_ok(Vorbereiten::stand($id, (int)($_GET['folie'] ?? $body['folie'] ?? 0)));
        break;

    /* 4.21.0: «Neu vorbereiten» (Bearbeiten + CSRF): Datei verwerfen, Auftrag neu, Kette anstossen. */
    case 'vorbereiten_neu':
        $f = Vorbereiten::neu($id, (int)($body['folie'] ?? 0), (string)$me['id']);
        $f === '' ? json_ok(Vorbereiten::stand($id, (int)($body['folie'] ?? 0))) : json_fail($f === 'laeuft' ? t('vorb.error_running') : t('vorb.error_nothing'), 409);
        break;

    /* 4.20.5: «Aufräumen», zweiter Schritt: Videos aus der Medienverwaltung auf die Abspielfassung von MediaForge verkleinern. */
    case 'shrink_mf_videos':
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // Abrufe bei MediaForge dauern; andere Anfragen der Person nicht aufhalten
        }
        @set_time_limit(600);
        $r = MfMedium::videosVerkleinern((string)$me['id'], $id);
        $g = CfsFile::groesse($id, false);
        json_ok([
            'items' => Presentation::listMediaAssets($id),
            'verkleinert' => $r['verkleinert'],
            'uebersprungen' => $r['uebersprungen'],
            'paket' => $g['bytes'],
            'grenze' => CfsFile::grenze(),
        ]);
        break;

    case 'remove_image_background':
        $filename = basename((string)($body['filename'] ?? ''));
        $result = ImageHelper::removeBackgroundFromAsset($id, $filename);
        if (!$result['ok']) {
            $messages = [
                'invalid_filename' => t('props.remove_background_invalid'),
                'not_found' => t('props.remove_background_not_found'),
                'unsupported_type' => t('props.remove_background_unsupported'),
                'process_failed' => t('props.remove_background_failed'),
                'save_failed' => t('props.remove_background_failed'),
            ];
            json_fail($messages[$result['error'] ?? ''] ?? t('props.remove_background_failed'), 400);
        }
        json_ok([
            'url' => $result['url'],
            'filename' => $result['filename'],
        ]);
        break;

    /* 4.4.0 (Urs 29.11.): Bild der Präsentation in die Medienverwaltung (MediaForge) speichern. Recht Bearbeiten + CSRF oben ($mutating);
       in welche Sammlung die Person ablegen darf, entscheidet MediaForge nach ACL (AppCall als die Person). */
    /* 4.13.0 Webseiten-Objekt: Einbettbarkeit prüfen. Recht Bearbeiten + CSRF oben ($mutating), weil der Server dabei nach aussen
       abruft; harte Grenzen (nur http/https, öffentliche Adressen, je Weiterleitung neu, höchstens 3, 5 s) in AussenAbruf. */
    case 'webseite_pruefen':
        $url = (string)($body['url'] ?? '');
        if ($url === '' || strlen($url) > 2048) {
            json_fail('Ungültige Adresse.', 400);
        }
        json_ok(Webseite::pruefen($url));
        break;

    case 'mf_ziele':
        $r = MfMedium::ziele((string)$me['id']);
        if (!$r['ok']) {
            json_fail(sf_mf_fehler($r['error'], $r['meldung']), $r['error'] === 'no_access' ? 403 : 502);
        }
        json_ok(['ziele' => $r['ziele'], 'zuletzt' => (string)($me['sf_mf_ziel'] ?? '')]);
        break;

    case 'mf_ablegen':
        $filename = (string)($body['filename'] ?? '');
        $sammlung = trim((string)($body['sammlung'] ?? ''));
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string)($body['name'] ?? '')));
        if (preg_match('/^[a-zA-Z0-9._-]{1,128}$/', $filename) !== 1 || $filename !== basename($filename) || $filename[0] === '.'
            || $sammlung === '' || strlen($sammlung) > 128) {
            json_fail(t('mf_save.error_request'), 400);
        }
        $name = mb_substr($name !== '' ? $name : $filename, 0, 200);
        $assetsDir = realpath(Presentation::dir($id) . '/assets');
        $pfad = $assetsDir !== false ? realpath($assetsDir . '/' . $filename) : false;
        if ($pfad === false || !str_starts_with($pfad, $assetsDir . '/') || !is_file($pfad) || is_link($assetsDir . '/' . $filename)) {
            json_fail(t('mf_save.error_not_found'), 404);
        }
        if (isset(MfMedium::assetRefs($id)[$filename])) {
            json_fail(t('mf_save.already'), 400);
        }
        if ((int)filesize($pfad) > MAX_IMAGE_SIZE) {
            json_fail(str_replace('{mb}', (string)round(MAX_IMAGE_SIZE / 1024 / 1024), t('mf_save.error_too_large_local')), 400);
        }
        $bildTypen = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
        $mime = $bildTypen[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? '';
        if ($mime === '') {
            json_fail(t('mf_save.error_type'), 400);
        }
        $w = Workspace::forPresentation($id);
        $schluessel = $w !== null && (string)($w['ref'] ?? '') !== '' ? (string)$w['ref'] : '';
        $r = MfMedium::ablegen((string)$me['id'], $pfad, $mime, $sammlung, $name, (string)(Presentation::getMeta($id)['title'] ?? ''), $schluessel);
        if (!$r['ok']) {
            json_fail(sf_mf_fehler($r['error'], $r['meldung']), in_array($r['error'], ['no_access', 'too_large', 'bad_request', 'mf_config'], true) ? 400 : 502);
        }
        $person = (string)$me['id'];
        Storage::update(USERS_FILE, static function ($users) use ($person, $sammlung) {
            foreach ($users as &$u) {
                if ((string)($u['id'] ?? '') === $person) {
                    $u['sf_mf_ziel'] = $sammlung;   // letzte Wahl je Person
                }
            }
            unset($u);
            return $users;
        }, []);
        json_ok(['ref' => $r['ref'], 'slides' => MfMedium::verweisSetzen($id, $filename, $r['ref'])]);
        break;

    default:
        json_fail('Unbekannte Aktion.', 400);
}
