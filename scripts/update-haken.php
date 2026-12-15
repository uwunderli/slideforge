<?php
declare(strict_types=1);

/**
 * Update-Haken (Hub-Installer, `scripts/update-haken.php <von> <nach>`, 120 s, Exit ≠ 0 = Rückbau des Updates; Konvention
 * `AppInstaller::HAKEN` im Hub). Läuft nach dem Ersetzen der Dateien, vor der Rauchprobe, und führt die noch fehlenden Migrationen
 * aus. Jede ist idempotent, sichert vor dem Schreiben und trägt eine Erledigt-Marke unter `data/migration/`; ein zweiter Lauf tut nichts.
 * Kein eigener Takt, kein Cron: der Haken läuft nur im Update.
 *
 * → 4.42.1: Design der Folien-Sets aufbauen und Standardvorlage markieren (`DesignMigration`, wie `scripts/migrate-design.php --run`).
 *
 * Fehler bei einzelnen Sets oder eine nicht schreibbare `data/` kippen das Update nicht (Exit 0, Meldung): der Code leitet das Design
 * bis dahin im Speicher aus dem Altbestand ab (4.42.1), die Marke fehlt, der nächste Lauf holt es nach (Hub-Protokoll nennt den Fehler).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/config.php';

$von = (string)($argv[1] ?? '');
$nach = (string)($argv[2] ?? '');
echo "SlideForge {$von} → {$nach}\n";
if (!is_dir(PRESENTATIONS_PATH)) {
    echo "keine Daten, nichts zu tun\n";
    exit(0);
}
if (DesignMigration::erledigt()) {
    echo "Design: schon erledigt\n";
    exit(0);
}
if (!is_writable(PRESENTATIONS_PATH) || !is_writable(DATA_PATH)) {
    echo "Design: data/ nicht schreibbar, Migration folgt beim nächsten Lauf (scripts/migrate-design.php --run)\n";
    exit(0);
}
try {
    $counts = DesignMigration::run(true, static function (string $line): void {
        echo $line . "\n";
    });
    if ($counts['failed'] === 0) {
        DesignMigration::markieren($counts);
    }
    echo 'Design: ' . json_encode($counts) . "\n";
} catch (Throwable $e) {
    echo "Design: Fehler, Migration folgt beim nächsten Lauf\n";
    if (class_exists('HubFehlerLog')) {
        HubFehlerLog::melden($e);
    }
}
exit(0);
