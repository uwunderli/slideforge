<?php
declare(strict_types=1);

/**
 * Einmalige Übernahme bestehender lokaler Vorlagen in den Vorlagen-Ordner (FileForge) je Person (4.44.0). Handaktion (Gitwart/Hub-Admin),
 * kein Takt, nicht im Update-Haken, kein Knopf in der Oberfläche.
 *
 *   php scripts/migrate-vorlagen.php                     Probelauf: listet je Person, was übernommen würde (schreibt nichts)
 *   php scripts/migrate-vorlagen.php --run               übernehmen
 *   … --person=<Personenschlüssel>                       nur diese Person (z. B. u:urs)
 *
 * Betroffen sind nur Personen mit gewähltem Vorlagen-Ordner und nur ihre lokalen, nicht an FileForge gebundenen Vorlagen. Es wird nie
 * überschrieben: Gibt es im Ordner schon eine gleichnamige Datei, wird die Vorlage übersprungen und gemeldet (umbenennen, dann erneut laufen).
 * Vor dem Schreiben Sicherung von meta.json/slides.json nach data/backups/vorlagen/<Zeit>/<id>/. Erledigt-Marke je Person:
 * data/migration/vorlagen-<sha1>.json (übernommene Ids); ein zweiter Lauf tut nichts. Ergebnis zusätzlich im Hub-Protokoll.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/config.php';
@set_time_limit(0);

$opts = getopt('', ['run', 'person:']);
$run = isset($opts['run']);
$only = is_string($opts['person'] ?? null) ? (string)$opts['person'] : '';
$stamp = date('Ymd-His');
$tot = ['uebernommen' => 0, 'uebersprungen' => 0, 'fehler' => 0];
echo $run ? "Übernahme lokaler Vorlagen (--run)\n" : "Probelauf (nichts wird geschrieben; --run übernimmt)\n";

foreach (Auth::listAll() as $u) {
    $person = (string)($u['id'] ?? '');
    if ($person === '' || ($only !== '' && $only !== $person) || TemplateStore::dir($person) === null) {
        continue;
    }
    $markFile = DATA_PATH . '/migration/vorlagen-' . sha1($person) . '.json';
    $done = Storage::read($markFile, []);
    $done = is_array($done) ? $done : [];
    $plan = TemplateStore::plan($person);
    if (empty($plan['ok'])) {
        echo "{$person}: Ordner nicht lesbar (" . (string)($plan['error'] ?? '?') . ")\n";
        $tot['fehler']++;
        continue;
    }
    $ids = [];
    foreach ($plan['items'] as $it) {
        $id = (string)$it['id'];
        if (isset($done[$id]) || $it['effect'] === 'schon') {
            continue;
        }
        if (Workspace::forPresentation($id) !== null) {
            continue;   // schon an eine FileForge-Datei gebunden
        }
        if ($it['effect'] !== 'neu') {
            echo "{$person}: übersprungen, Name im Ordner vorhanden: {$it['target']} (Vorlage umbenennen und erneut laufen)\n";
            $tot['uebersprungen']++;
            continue;
        }
        echo "{$person}: " . ($run ? 'übernimmt' : 'würde übernehmen') . ": {$it['title']} → {$it['target']}\n";
        $ids[] = $id;
    }
    if (!$run || $ids === []) {
        continue;
    }
    foreach ($ids as $id) {   // Sicherung der lokalen Fassung
        $dst = DATA_PATH . '/backups/vorlagen/' . $stamp . '/' . $id;
        @mkdir($dst, 0770, true);
        foreach (['meta.json', 'slides.json'] as $f) {
            @copy(Presentation::dir($id) . '/' . $f, $dst . '/' . $f);
        }
    }
    $r = TemplateStore::migrate($person, $ids);
    foreach ((array)($r['results'] ?? []) as $row) {
        if ($row['status'] === 'ok') {
            $done[(string)$row['id']] = ['at' => date('c'), 'target' => (string)$row['target']];
            $tot['uebernommen']++;
        } else {
            echo "{$person}: Fehler bei {$row['title']}: {$row['error']}\n";
            $tot['fehler']++;
        }
    }
    if (empty($r['ok'])) {
        echo "{$person}: Übernahme abgebrochen (" . (string)($r['error'] ?? '?') . ")\n";
        $tot['fehler']++;
    }
    if (!is_dir(dirname($markFile))) {
        @mkdir(dirname($markFile), 0770, true);
    }
    Storage::write($markFile, $done);
}
echo json_encode($tot) . "\n";
if ($run) {
    HubApp::log('vorlagen.uebernahme', $tot, $tot['fehler'] > 0 ? 'warning' : 'info');
}
exit($tot['fehler'] > 0 ? 1 : 0);
