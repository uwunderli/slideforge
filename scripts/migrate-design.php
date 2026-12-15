<?php
declare(strict_types=1);

/**
 * Migration 4.42.1: Design der Folien-Sets aus dem Altbestand aufbauen (Palette, Stile, Elemente → meta.json «design») und die
 * Standardvorlage markieren (default_layout_set). Schritt der Update-Routine für den Sprung auf ≥ 4.42.1; vorher baut das Lesen
 * das Design nur im Speicher auf und schreibt nichts.
 *
 *   php scripts/migrate-design.php           Probelauf: zeigt, was geschrieben würde
 *   php scripts/migrate-design.php --run     schreiben
 *
 * Je Set: Sicherung `meta.json.vor-design-<zeit>` neben der Datei, dann Design in die Arbeitskopie, dann Rückschreiben in die
 * FileForge-Datei (Workspace::save als Besitzer des Sets; lokale Sets ohne FileForge-Datei bleiben lokal). Idempotent: Sets mit
 * Design und eine schon gesetzte Marke bleiben unberührt; ein Fehler bei einem Set bricht die anderen nicht ab (Hub-Protokoll).
 * Ausgabe nennt nur Ids, keine Inhalte.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/config.php';

$run = in_array('--run', $argv, true);
echo $run ? "Lauf\n" : "Probelauf (zum Schreiben: --run)\n";
$counts = ['built' => 0, 'ffSaved' => 0, 'ffFailed' => 0, 'local' => 0, 'failed' => 0, 'skipped' => 0];

foreach (scandir(PRESENTATIONS_PATH) ?: [] as $id) {
    if ($id === '.' || $id === '..' || !LayoutSet::isLayoutSet($id)) {
        continue;
    }
    if (Design::isBuilt($id)) {
        $counts['skipped']++;
        continue;
    }
    echo "  Set $id: Design fehlt" . ($run ? '' : ' (würde aufgebaut)') . "\n";
    if (!$run) {
        $counts['built']++;
        continue;
    }
    try {
        $meta = Presentation::getMeta($id) ?? [];
        $person = (string)($meta['owner_id'] ?? '');
        $metaFile = Presentation::dir($id) . '/meta.json';
        @copy($metaFile, $metaFile . '.vor-design-' . date('Ymd-His'));
        $r = Design::migrate($id, $person);
        $counts['built'] += $r['built'] ? 1 : 0;
        if ($r['ff']['local']) {
            $counts['local']++;
        } elseif ($r['ff']['saved']) {
            $counts['ffSaved']++;
        } else {
            $counts['ffFailed']++;
            echo "    FileForge-Datei nicht aktualisiert: " . $r['ff']['error'] . " (Arbeitskopie ist gespeichert, nächstes Speichern holt es nach)\n";
        }
    } catch (Throwable $e) {
        $counts['failed']++;
        echo "    Fehler bei $id\n";
        if (class_exists('HubFehlerLog')) {
            HubFehlerLog::melden($e);
        }
    }
}

$default = Presentation::defaultLayoutSetId();
if ($default === null) {
    echo "Standardvorlage: keine gefunden\n";
} elseif (!empty((Presentation::getMeta($default) ?? [])['default_layout_set'])) {
    echo "Standardvorlage $default: Marke gesetzt\n";
} elseif (!$run) {
    echo "Standardvorlage $default: würde markiert\n";
} else {
    Presentation::markDefaultLayoutSet();
    $ff = Design::syncToFileForge($default, (string)((Presentation::getMeta($default) ?? [])['owner_id'] ?? ''));
    echo "Standardvorlage $default: markiert" . ($ff['local'] || $ff['saved'] ? '' : ' (FileForge-Datei nicht aktualisiert: ' . $ff['error'] . ')') . "\n";
}
echo json_encode($counts) . "\n";
exit($counts['failed'] > 0 ? 1 : 0);
