<?php
declare(strict_types=1);

/**
 * `.cft` aus FileForge öffnen (4.38.0, Urs 5.12.: «Dateien gehen einfach als Dateien durch»).
 *
 * Eine .cft (aus StudyForge) ist ein ZIP mit `manifest.json` (`folienVersion` 1), `text.md`, `einstellungen.json`, `media/*` und `folien.json`.
 * `folien.json` ist die Nutzlast des Hakens `import-studyforge` (title, settings, slides[], vorlage{ref}|layoutSet; ohne `ziel`). SlideForge liest
 * die .cft über FileForge als die Person (FileForge prüft das Recht), prüft sie streng und ruft DENSELBEN Importcode wie der Haken
 * (`sf_import_studyforge`); die erzeugte Präsentation wird als .cfs im selben Ordner wie die .cft abgelegt (Name = Titel, belegt → «Name (1).cfs»,
 * nie ersetzen). `text.md`, `einstellungen.json` und `media/*` bleiben unbeachtet.
 */
final class CftFile
{
    public const MAX_FILE = 104857600;       // 100 MB je .cft (wie eine Vorlagen-.cfs)
    private const MAX_MANIFEST = 65536;
    private const MAX_ENTRIES = 2000;
    private const MAX_PART = 67108864;       // folien.json bis 64 MB (Bilder als Base64), wie der Körper des Hakens
    private const MAX_TOTAL = 314572800;

    /**
     * @return array{ok:bool,error:string,hint?:string,ref?:string,id?:string,warnings?:list<array<string,mixed>>}
     */
    public static function convert(string $person, string $ref): array
    {
        $loc = FfFile::parseRef($ref);
        if ($loc === null || $loc['dir'] || preg_match('/\.cft\z/i', $loc['path']) !== 1 || str_contains($ref, '\\') || preg_match('//u', $ref) !== 1
            || preg_match('#(^|/)\.\.?(/|$)#', $loc['path']) === 1) {
            return ['ok' => false, 'error' => 'cft_invalid'];
        }
        require_once __DIR__ . '/StudyForgeImport.php';
        sf_import_memory();   // vor dem Lesen von folien.json (bis 64 MB)
        $tmp = (string)tempnam(sys_get_temp_dir(), 'sf-cft-');
        try {
            $r = FfFile::read($person, $ref, '', $tmp, self::MAX_FILE);
            if (empty($r['ok'])) {
                $e = (string)$r['error'];   // FileForge-Codes durchreichen (ff_api übersetzt sie in lesbare Meldungen)
                return ['ok' => false, 'error' => in_array($e, ['too_large', 'read_only', 'ref_unavailable', 'peer_timeout', 'unreachable', 'changed'], true) ? $e
                    : (in_array($e, ['no_access', 'no_person', 'gone'], true) ? 'no_access' : 'unreachable')];
            }
            if ((int)@filesize($tmp) > self::MAX_FILE) {
                return ['ok' => false, 'error' => 'too_large'];
            }
            $z = PptxImporter::pruefeZip($tmp, self::MAX_PART, self::MAX_TOTAL, self::MAX_ENTRIES);
            if ($z !== '') {
                return ['ok' => false, 'error' => 'cft_invalid', 'hint' => $z];
            }
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::RDONLY) !== true) {
                return ['ok' => false, 'error' => 'cft_invalid'];
            }
            try {
                $man = json_decode((string)$zip->getFromName('manifest.json', self::MAX_MANIFEST + 1), true, 8);
                if (!is_array($man)) {
                    return ['ok' => false, 'error' => 'cft_invalid', 'hint' => 'manifest'];
                }
                if ((int)($man['folienVersion'] ?? 0) !== 1) {
                    return ['ok' => false, 'error' => 'cft_version'];
                }
                if ($zip->locateName('folien.json') === false) {
                    return ['ok' => false, 'error' => 'cft_no_slides'];
                }
                $json = self::readCapped($zip, 'folien.json', self::MAX_PART);
            } finally {
                $zip->close();
            }
            if ($json === null) {
                return ['ok' => false, 'error' => 'cft_invalid', 'hint' => 'folien.json zu gross'];
            }
            $in = json_decode($json, true, 16);
            unset($json);
            if (!is_array($in) || !is_array($in['slides'] ?? null) || !array_is_list($in['slides']) || $in['slides'] === []) {
                return ['ok' => false, 'error' => 'cft_no_slides'];
            }
            // Nur Import: kein Ziel/keine Aktion aus der Datei; Ziel ist der Ordner der .cft
            unset($in['ziel'], $in['warnings'], $in['action']);
            $parts = explode(':', $ref, 4);
            $dirPath = substr($loc['path'], 0, (int)strrpos($loc['path'], '/') + 1);
            $title = is_string($in['title'] ?? null) && trim($in['title']) !== '' ? trim($in['title']) : (string)preg_replace('/\.cft\z/i', '', basename($loc['path']));
            $in['ziel'] = ['ref' => 'ff:' . $parts[1] . ':' . $parts[2] . ':' . $dirPath, 'name' => $title];
            $fail = static function (int $code, string $error, string $hint = ''): never {
                throw new RuntimeException($error . ($hint !== '' ? ':' . $hint : ''));
            };
            try {
                $res = sf_import_studyforge($in, $person, $fail);
            } catch (RuntimeException $e) {
                [$code, $hint] = array_pad(explode(':', $e->getMessage(), 2), 2, '');
                $code = preg_match('/^[a-z0-9_]{1,40}\z/', $code) === 1 ? $code : 'import_failed';
                if (in_array($code, ['target_denied', 'target_failed', 'template_fetch_failed'], true) && preg_match('/^[a-z0-9_]{1,40}\z/i', $hint) === 1) {
                    return ['ok' => false, 'error' => $hint, 'hint' => $code];   // Code von FileForge beim Ablegen (z. B. read_only, ref_unavailable)
                }
                return ['ok' => false, 'error' => $code, 'hint' => $hint];
            }
            $zref = (string)($res['ziel']['ref'] ?? '');
            if (empty($res['ok']) || $zref === '') {
                return ['ok' => false, 'error' => 'import_failed'];
            }
            return ['ok' => true, 'error' => '', 'ref' => $zref, 'id' => (string)($res['id'] ?? ''), 'warnings' => (array)($res['warnings'] ?? [])];
        } finally {
            @unlink($tmp);
        }
    }

    /** Eintrag lesen und die tatsächlich gelesenen Bytes zählen (nicht dem ZIP-Verzeichnis trauen); null = über der Grenze. */
    private static function readCapped(ZipArchive $zip, string $name, int $max): ?string
    {
        $in = $zip->getStream($name);
        if ($in === false) {
            return null;
        }
        $buf = '';
        while (!feof($in)) {
            $chunk = fread($in, 1048576);
            if ($chunk === false) {
                break;
            }
            $buf .= $chunk;
            if (strlen($buf) > $max) {
                fclose($in);
                return null;
            }
        }
        fclose($in);
        return $buf;
    }
}
