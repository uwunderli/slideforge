<?php
declare(strict_types=1);

/**
 * Migration 4.42.1: Design der Folien-Sets aus dem Altbestand aufbauen (Palette, Stile, Elemente → meta.json «design») und die
 * Standardvorlage markieren (default_layout_set). Eine Funktion für beide Aufrufer: `scripts/migrate-design.php` (von Hand, mit
 * Probelauf) und `scripts/update-haken.php` (Update-Haken des Hub-Installers, nach dem Ersetzen der Dateien, vor der Rauchprobe).
 *
 * Je Set: Sicherung `data/backups/design/<set-id>/meta.json.vor-design-<zeit>`, dann Design in die Arbeitskopie, dann Rückschreiben in die
 * FileForge-Datei (Workspace::save als Besitzer des Sets; lokale Sets ohne FileForge-Datei bleiben lokal). Idempotent: Sets mit
 * Design und eine schon gesetzte Marke bleiben unberührt; ein Fehler bei einem Set bricht die anderen nicht ab (Hub-Protokoll).
 * Erledigt-Marke `data/migration/design-4.42.1.json` nur nach einem Lauf ohne Fehler; der Update-Haken überspringt dann alles.
 * Ausgabe nennt nur Ids, keine Inhalte.
 */
final class DesignMigration
{
    private const MARKE = 'design-4.42.1.json';

    public static function markeDatei(): string
    {
        return DATA_PATH . '/migration/' . self::MARKE;
    }

    public static function erledigt(): bool
    {
        return is_file(self::markeDatei());
    }

    /**
     * @return array{built:int,ffSaved:int,ffFailed:int,local:int,failed:int,skipped:int}
     */
    public static function run(bool $run, callable $echo): array
    {
        $counts = ['built' => 0, 'ffSaved' => 0, 'ffFailed' => 0, 'local' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (scandir(PRESENTATIONS_PATH) ?: [] as $id) {
            if ($id === '.' || $id === '..' || !LayoutSet::isLayoutSet($id)) {
                continue;
            }
            if (Design::isBuilt($id)) {
                $counts['skipped']++;
                continue;
            }
            $echo('  Set ' . $id . ': Design fehlt' . ($run ? '' : ' (würde aufgebaut)'));
            if (!$run) {
                $counts['built']++;
                continue;
            }
            try {
                $meta = Presentation::getMeta($id) ?? [];
                $person = (string)($meta['owner_id'] ?? '');
                self::sichern($id);
                $r = Design::migrate($id, $person);
                $counts['built'] += $r['built'] ? 1 : 0;
                if ($r['ff']['local']) {
                    $counts['local']++;
                } elseif ($r['ff']['saved']) {
                    $counts['ffSaved']++;
                } else {
                    $counts['ffFailed']++;
                    $echo('    FileForge-Datei nicht aktualisiert: ' . $r['ff']['error'] . ' (Arbeitskopie ist gespeichert, nächstes Speichern holt es nach)');
                }
            } catch (Throwable $e) {
                $counts['failed']++;
                $echo('    Fehler bei ' . $id);
                if (class_exists('HubFehlerLog')) {
                    HubFehlerLog::melden($e);
                }
            }
        }

        $default = Presentation::defaultLayoutSetId();
        if ($default === null) {
            $echo('Standardvorlage: keine gefunden');
            if ($run && class_exists('HubApp')) {
                HubApp::log('design.migration.keine_standardvorlage', ['hinweis' => 'weder Marke default_layout_set noch freigegebenes Set «schlicht»'], 'warning');
            }
        } elseif (!empty((Presentation::getMeta($default) ?? [])['default_layout_set'])) {
            $echo('Standardvorlage ' . $default . ': Marke gesetzt');
        } elseif (!$run) {
            $echo('Standardvorlage ' . $default . ': würde markiert');
        } else {
            try {
                self::sichern($default);
                Presentation::markDefaultLayoutSet();
                $ff = Design::syncToFileForge($default, (string)((Presentation::getMeta($default) ?? [])['owner_id'] ?? ''));
                $echo('Standardvorlage ' . $default . ': markiert' . ($ff['local'] || $ff['saved'] ? '' : ' (FileForge-Datei nicht aktualisiert: ' . $ff['error'] . ')'));
            } catch (Throwable $e) {
                $counts['failed']++;
                $echo('Standardvorlage ' . $default . ': Fehler');
                if (class_exists('HubFehlerLog')) {
                    HubFehlerLog::melden($e);
                }
            }
        }
        return $counts;
    }

    /** Sicherung der meta.json unter `data/backups/design/<set-id>/` (Verzeichnis wie data/ angelegt). */
    private static function sichern(string $id): void
    {
        $dir = DATA_PATH . '/backups/design/' . $id;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Sicherungsordner nicht anlegbar');
        }
        if (!@copy(Presentation::dir($id) . '/meta.json', $dir . '/meta.json.vor-design-' . date('Ymd-His'))) {
            throw new RuntimeException('Sicherung der meta.json nicht möglich');
        }
    }

    /** «Erledigt» festhalten (nur nach einem Lauf ohne Fehler). */
    public static function markieren(array $counts): bool
    {
        $dir = dirname(self::markeDatei());
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        return Storage::write(self::markeDatei(), ['at' => gmdate('c'), 'counts' => $counts]);
    }
}
