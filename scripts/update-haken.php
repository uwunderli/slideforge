<?php
declare(strict_types=1);

/**
 * Update-Haken (Hub-Installer, `scripts/update-haken.php <von> <nach>`, 120 s, Exit ≠ 0 = Rückbau des Updates; Konvention
 * `AppInstaller::HAKEN` im Hub). Läuft nach dem Ersetzen der Dateien, vor der Rauchprobe, und führt die noch fehlenden Migrationen
 * aus. Jede ist idempotent, sichert vor dem Schreiben und trägt eine Erledigt-Marke unter `data/migration/`; ein zweiter Lauf tut nichts.
 * Kein eigener Takt, kein Cron: der Haken läuft nur im Update.
 *
 * → 4.42.1: Design der Folien-Sets aufbauen (`DesignMigration`, wie `scripts/migrate-design.php --run`).
 * → 4.45.0: Zuordnung «Standardvorlage» (`default_template`) aus «Schlicht» ableiten und schreiben (`DesignMigration::standardvorlage`).
 *
 * Fehler bei einzelnen Sets oder eine nicht schreibbare `data/` kippen das Update nicht (Exit 0, Meldung): der Code leitet das Design
 * bis dahin im Speicher aus dem Altbestand ab (4.42.1), die Marke fehlt, der nächste Lauf holt es nach (Hub-Protokoll nennt den Fehler).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
define('SF_HAKEN', true);
// Schlanker Start: nur src/constants.php und Autoloader, kein config.php (Sitzung, Hub-Anmeldung, App-Schlüssel, Zeitzone, Schreiben in data/).
// Ein Fatal wird zu Exit 0 mit Hinweis (Rückbau nur bei echtem Fehler des Hubs, nie wegen der Migration).
$__sfHakenFertig = false;
register_shutdown_function(static function () use (&$__sfHakenFertig): void {
    if ($__sfHakenFertig) {
        return;
    }
    $e = error_get_last();
    echo 'SF-Haken: Fehler, Migration später (' . basename((string)($e['file'] ?? '?')) . ':' . (int)($e['line'] ?? 0) . ")\n";
    exit(0);
});
set_exception_handler(static function (Throwable $e) use (&$__sfHakenFertig): void {
    $__sfHakenFertig = true;
    echo 'SF-Haken: Fehler, Migration später (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    exit(0);
});
require_once dirname(__DIR__) . '/src/constants.php';
spl_autoload_register(static function ($class) {
    $file = BASE_PATH . '/src/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$von = (string)($argv[1] ?? '');
$nach = (string)($argv[2] ?? '');
class_exists('I18n'); // lädt src/I18n.php und damit die freie Funktion t() (Design::buildFromLegacy)
I18n::init('de');
echo "SF-Haken {$von} → {$nach}\n";
if (!is_dir(PRESENTATIONS_PATH)) {
    echo "keine Daten, nichts zu tun\n";
    $__sfHakenFertig = true;
    exit(0);
}
// 4.45.0: Zuordnung «Standardvorlage» (eigene Erledigt-Marke; nur wenn «Schlicht» gefunden wurde, sonst beim nächsten Lauf wieder)
if (!DesignMigration::standardErledigt() && is_writable(DATA_PATH)) {
    try {
        if (!is_dir(DATA_PATH . '/migration')) {
            @mkdir(DATA_PATH . '/migration', 0770, true);
        }
        DesignMigration::standardvorlage(true, static function (string $line): void {
            echo $line . "\n";
        });
    } catch (Throwable $e) {
        echo 'Standardvorlage: Fehler (' . basename($e->getFile()) . ':' . $e->getLine() . "), folgt später\n";
    }
}
if (DesignMigration::erledigt()) {
    echo "Design: schon erledigt\n";
    $__sfHakenFertig = true;
    exit(0);
}
if (!is_writable(PRESENTATIONS_PATH) || !is_writable(DATA_PATH)) {
    echo "Design: data/ nicht schreibbar, Migration folgt beim nächsten Lauf (scripts/migrate-design.php --run)\n";
    $__sfHakenFertig = true;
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
    echo 'Design: Fehler (' . basename($e->getFile()) . ':' . $e->getLine() . "), Migration folgt später\n";
}
$__sfHakenFertig = true;
exit(0);
