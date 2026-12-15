<?php
declare(strict_types=1);

/**
 * Migration 4.42.1: Design der Folien-Sets aus dem Altbestand aufbauen (Palette, Stile, Elemente → meta.json «design») und die
 * (4.45.0: die Standardvorlage steht nicht mehr als Marke in der meta.json, sondern als Zuordnung `default_template`, siehe `standardvorlage()`). Eine Funktion für beide Aufrufer: `scripts/migrate-design.php` (von Hand, mit
 * Probelauf) und `scripts/update-haken.php` (Update-Haken des Hub-Installers, nach dem Ersetzen der Dateien, vor der Rauchprobe).
 *
 * Je Set: Sicherung `data/backups/design/<set-id>/meta.json.vor-design-<zeit>`, dann Design in die Arbeitskopie, kein Rückschreiben:
 * Sets mit FileForge-Bindung (und die Marke bei ihnen) fasst die Migration nie an, ihr Design leitet der Code im Speicher aus dem
 * Altbestand ab und schreibt es beim ersten Speichern auf der Design-Seite (Arbeitskopie und FileForge-Datei zugleich). Idempotent: Sets mit
 * Design und eine schon gesetzte Marke bleiben unberührt; ein Fehler bei einem Set bricht die anderen nicht ab (Hub-Protokoll).
 * Erledigt-Marke `data/migration/design-4.42.1.json` nur nach einem Lauf ohne Fehler; der Update-Haken überspringt dann alles.
 * Ausgabe nennt nur Ids, keine Inhalte.
 */
final class DesignMigration
{
    private const MARKE = 'design-4.42.1.json';
    private const MARKE_STANDARD = 'standardvorlage-4.45.0.json';

    /**
     * 4.45.0: Zuordnung «Standardvorlage» (`default_template` in data/config.json) einmal schreiben, aus dem, was die Seite bisher las
     * (Presentation::deriveDefaultTemplate: FileForge-Datei oder lokales Set «Schlicht»). Schreibt nie in eine Vorlage. Mit `$explizit`
     * (Ref oder Id) wird genau diese Vorlage zugeordnet (scripts/migrate-design.php --standard=…). Eine schon gesetzte Zuordnung bleibt.
     * @return string 'gesetzt' | 'schon' | 'fehlt' | 'ungueltig'
     */
    public static function standardvorlage(bool $run, callable $echo, string $explizit = ''): string
    {
        if ($explizit === '' && Presentation::defaultTemplateValue() !== '') {
            $echo('Standardvorlage: Zuordnung steht schon (' . Presentation::defaultTemplateValue() . ')');
            return 'schon';
        }
        if ($explizit !== '') {
            $id = FfFile::parseRef($explizit) !== null ? Workspace::idForRef($explizit) : $explizit;
            if ($id === null || !LayoutSet::isLayoutSet($id)) {
                $echo('Standardvorlage: ' . $explizit . ' ist kein bekanntes Folien-Set (Datei zuerst in Vorlagen öffnen)');
                return 'ungueltig';
            }
            $wert = $explizit;
        } else {
            $d = Presentation::deriveDefaultTemplate();
            $wert = (string)$d['value'];
        }
        if ($wert === '') {
            $echo('Standardvorlage: «Schlicht» nicht gefunden; Knopf «Standardvorlage neu anlegen» auf der Vorlagen-Seite');
            if ($run && class_exists('HubApp')) {
                HubApp::log('design.migration.keine_standardvorlage', ['hinweis' => 'kein Folien-Set «Schlicht»'], 'warning');
            }
            return 'fehlt';
        }
        $echo('Standardvorlage: ' . $wert . ($run ? ' zugeordnet' : ' (würde zugeordnet)'));
        if ($run) {
            Presentation::setDefaultTemplate($wert);
            Storage::write(DATA_PATH . '/migration/' . self::MARKE_STANDARD, ['at' => gmdate('c'), 'wert' => $wert]);
        }
        return 'gesetzt';
    }

    public static function standardErledigt(): bool
    {
        return is_file(DATA_PATH . '/migration/' . self::MARKE_STANDARD);
    }

    public static function markeDatei(): string
    {
        return DATA_PATH . '/migration/' . self::MARKE;
    }

    public static function erledigt(): bool
    {
        return is_file(self::markeDatei());
    }

    /**
     * @return array{built:int,ffBound:int,local:int,failed:int,skipped:int}
     */
    public static function run(bool $run, callable $echo): array
    {
        $counts = ['built' => 0, 'ffBound' => 0, 'local' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (scandir(PRESENTATIONS_PATH) ?: [] as $id) {
            if ($id === '.' || $id === '..' || !LayoutSet::isLayoutSet($id)) {
                continue;
            }
            if (Design::isBuilt($id)) {
                $counts['skipped']++;
                continue;
            }
            if (Workspace::forPresentation($id) !== null) {
                // FileForge-Set: nie hier schreiben (ein Rückschreiben kann FF verfehlen, dann wichen Arbeitskopie und FF-Datei ab).
                // Das Design wird im Speicher aus dem Altbestand abgeleitet und beim ersten Speichern auf der Design-Seite geschrieben.
                $counts['ffBound']++;
                $echo('  Set ' . $id . ': in FileForge, Design folgt beim ersten Speichern');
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
                $sicherung = self::sichern($id);
                try {
                    $r = Design::migrate($id, $person);
                } catch (Throwable $e) {
                    self::sicherungVerwerfen($sicherung); // nichts geschrieben: keine Sicherung anhäufen
                    throw $e;
                }
                $counts['built'] += $r['built'] ? 1 : 0;
                $counts['local']++;
            } catch (Throwable $e) {
                $counts['failed']++;
                $echo('    Fehler bei ' . $id);
                if (class_exists('HubFehlerLog')) {
                    HubFehlerLog::melden($e);
                }
            }
        }

        return $counts;
    }

    /** Sicherung der meta.json unter `data/backups/design/<set-id>/` (Verzeichnis wie data/ angelegt). */
    private static function sichern(string $id): string
    {
        $dir = DATA_PATH . '/backups/design/' . $id;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Sicherungsordner nicht anlegbar');
        }
        $ziel = $dir . '/meta.json.vor-design-' . date('Ymd-His');
        if (!@copy(Presentation::dir($id) . '/meta.json', $ziel)) {
            throw new RuntimeException('Sicherung der meta.json nicht möglich');
        }
        return $ziel;
    }

    private static function sicherungVerwerfen(string $datei): void
    {
        @unlink($datei);
        @rmdir(dirname($datei));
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
