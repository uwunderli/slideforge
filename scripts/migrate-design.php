<?php
declare(strict_types=1);

/**
 * Migration 4.42.1 von Hand (Aufbau und Marke in `DesignMigration`, dieselbe Funktion ruft der Update-Haken `update-haken.php`).
 *
 *   php scripts/migrate-design.php           Probelauf: zeigt, was geschrieben würde
 *   php scripts/migrate-design.php --standard=<FF-Ref|Id> [--run]   Standardvorlage ausdrücklich zuordnen (sonst abgeleitet: «Schlicht»)
 *   php scripts/migrate-design.php --run     schreiben (idempotent; setzt die Erledigt-Marke nach einem Lauf ohne Fehler)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/config.php';

$run = in_array('--run', $argv, true);
echo $run ? "Lauf\n" : "Probelauf (zum Schreiben: --run)\n";
$counts = DesignMigration::run($run, static function (string $line): void {
    echo $line . "\n";
});
$explizit = '';
foreach ($argv as $a) {
    if (str_starts_with($a, '--standard=')) {
        $explizit = substr($a, 11);
    }
}
$std = DesignMigration::standardvorlage($run, static function (string $line): void {
    echo $line . "\n";
}, $explizit);
if ($run && $counts['failed'] === 0) {
    DesignMigration::markieren($counts);
}
echo json_encode($counts) . "\n";
exit($counts['failed'] > 0 || $std === 'ungueltig' ? 1 : 0);
