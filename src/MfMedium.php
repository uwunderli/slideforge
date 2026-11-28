<?php
declare(strict_types=1);

/**
 * Medien aus der Medien-Bibliothek (MediaForge, 4.2.0). Der Editor wählt über den Hub-Baustein `HubMedia.choose` und bekommt nur
 * den Verweis `mf:<id>`; die Datei holt dieser Server über den AppCall-Haken `mediaforge/hooks/medium.php` als die angemeldete
 * Person (Recht prüft MediaForge) und legt eine Kopie in assets/ der Präsentation (kein Hotlink). Am Folienobjekt bzw. am
 * Hintergrund steht die Herkunft als `mediaRef`.
 *
 * Verwendungsnachweis (MediaForge 0.8, `_berichte/mediaforge/schnittstellen-mediaforge-0.8-2026-11-28.md`): Beim Speichern der .cfs
 * meldet SlideForge die Liste aller `mf:`-Verweise (`verwendung_setzen`, Schlüssel = FileForge-Verweis der .cfs). Gemeldet wird erst
 * nach der Antwort an den Browser; Fehler gehen nur ins Hub-Log, das Speichern hält nie an. Ohne MediaForge: still nichts.
 */
final class MfMedium
{
    public const ZWECK = 'folie';
    private const HAKEN = '/hooks/medium.php';
    private const MAX_REFS = 500;

    public static function validRef(string $ref): bool
    {
        return preg_match('/^mf:[A-Za-z0-9_-]{1,64}\z/', $ref) === 1;
    }

    /**
     * Medium als die Person in `$dest` laden. Fragt zuerst `info` (Recht, Grösse; legt zugleich die Server-Adresse von MediaForge
     * für den signierten Download ab), dann `read`.
     *
     * @return array{ok:bool,error:string,name:string,mime:string,size:int}
     */
    public static function read(string $person, string $ref, string $dest, int $maxBytes): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'name' => '', 'mime' => '', 'size' => 0];
        if (!self::validRef($ref)) {
            return $fail('bad_request');
        }
        $info = HubApp::call('mediaforge', 'POST', self::HAKEN, ['action' => 'info', 'ref' => $ref], $person, 15);
        $j = is_array($info['json']) ? $info['json'] : [];
        if (empty($info['ok']) || empty($j['ok']) || !is_array($j['medium'] ?? null)) {
            $e = (string)($j['error'] ?? $info['error']);
            return $fail(in_array($e, ['not_found', 'forbidden', 'person_required'], true) ? 'no_access' : 'unreachable');
        }
        if ((int)($j['medium']['bytes'] ?? 0) > $maxBytes) {
            return $fail('too_large');
        }
        $r = HubApp::download('mediaforge', self::HAKEN . '?action=read&ref=' . rawurlencode($ref), $dest, $person, $maxBytes);
        if (empty($r['ok'])) {
            $e = (string)$r['error'];
            return $fail($e === 'too_large' ? 'too_large' : (in_array($e, ['not_found', 'forbidden', 'person_required'], true) ? 'no_access' : 'unreachable'));
        }
        return ['ok' => true, 'error' => '', 'name' => rawurldecode((string)($r['headers']['x-mf-name'] ?? '')),
            'mime' => (string)($r['headers']['x-mf-mime'] ?? ''), 'size' => (int)$r['size']];
    }

    /** Alle `mf:`-Verweise der Präsentation (Objekte samt Gruppen, Hintergründe), ohne Doppelte. @return list<string> */
    public static function refsOf(string $id): array
    {
        $refs = [];
        $walk = static function (mixed $v) use (&$walk, &$refs): void {
            if (!is_array($v)) {
                return;
            }
            foreach ($v as $k => $x) {
                if ($k === 'mediaRef' && is_string($x) && self::validRef($x)) {
                    $refs[$x] = true;
                } elseif (is_array($x)) {
                    $walk($x);
                }
            }
        };
        try {
            $walk(Presentation::getSlides($id));
        } catch (Throwable) {
            return [];
        }
        return array_slice(array_keys($refs), 0, self::MAX_REFS);
    }

    /**
     * Verwendung nach dem Speichern melden (Abgleich: für diese .cfs gilt genau diese Liste). Läuft nach der Antwort an den Browser.
     * `$schluessel` = FileForge-Verweis der .cfs (`ff:…`) bzw. `ff-share:<freigabe>`.
     */
    public static function meldeVerwendung(string $id, string $person, string $schluessel, string $titel): void
    {
        if ($schluessel === '' || $person === '' || !Presentation::exists($id)) {
            return;
        }
        $url = self::oeffnenUrl($schluessel);
        if (strlen($schluessel) > 300 || preg_match('/[|\x00-\x1f\x7f]/', $schluessel) === 1) {
            $schluessel = 'ff-sha256:' . hash('sha256', $schluessel);   // MediaForge: 1–300 Zeichen, ohne «|» und Steuerzeichen
        }
        $refs = self::refsOf($id);
        $titel = trim($titel) !== '' ? mb_substr(trim($titel), 0, 200) : 'Präsentation';
        $merker = DATA_PATH . '/cache/mf-verwendung/' . hash('sha256', $schluessel) . '.txt';
        $stand = hash('sha256', json_encode([$refs, $titel, $url, $person]) ?: '');
        $vorher = is_file($merker) ? trim((string)@file_get_contents($merker)) : '';
        if ($vorher === $stand || ($refs === [] && $vorher === '')) {
            return;   // nichts Neues (und nie Medien aus der Bibliothek gehabt)
        }
        register_shutdown_function(static function () use ($person, $schluessel, $titel, $url, $refs, $merker, $stand): void {
            try {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $obj = ['schluessel' => $schluessel, 'titel' => $titel];
                if ($url !== '') {
                    $obj['url'] = $url;
                }
                $r = HubApp::call('mediaforge', 'POST', self::HAKEN,
                    ['action' => 'verwendung_setzen', 'refs' => $refs, 'objekt' => $obj, 'zweck' => self::ZWECK], $person, 8);
                $j = is_array($r['json']) ? $r['json'] : [];
                if (!empty($r['ok']) && !empty($j['ok'])) {
                    @mkdir(dirname($merker), 0770, true);
                    @file_put_contents($merker, $stand, LOCK_EX);
                    return;
                }
                if (self::fehlt($r)) {
                    return;   // MediaForge nicht installiert: still nichts
                }
                HubApp::log('mediathek.verwendung_fehler', ['fehler' => (string)($j['error'] ?? $r['error']), 'status' => (int)$r['status'],
                    'medien' => count($refs)], 'warning');
            } catch (Throwable $e) {
                HubApp::log('mediathek.verwendung_fehler', ['fehler' => $e->getMessage()], 'warning');
            }
        });
    }

    /** MediaForge auf diesem Hub nicht installiert bzw. für SlideForge nicht erreichbar (kein AppCall-Ziel). @param array<string,mixed> $r */
    private static function fehlt(array $r): bool
    {
        $e = (string)($r['error'] ?? '');
        return in_array($e, ['no_app_call', 'target_unknown_or_denied'], true)
            || (int)($r['status'] ?? 0) === 404;
    }

    /** Pfad im Hub zum Öffnen in SlideForge (`/slideforge/index.php?open=<ff-Verweis>`); bei einer Freigabe leer. */
    private static function oeffnenUrl(string $schluessel): string
    {
        if (!str_starts_with($schluessel, 'ff:')) {
            return '';
        }
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $basis = preg_match('#^(/[a-z0-9_-]+)/#', $script, $m) === 1 && $m[1] !== '/public' ? $m[1] : '/slideforge';
        $url = $basis . '/index.php?open=' . rawurlencode($schluessel);
        return strlen($url) <= 500 ? $url : '';
    }
}
