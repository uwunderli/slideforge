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
     * `quelle` (4.12.1): Herkunft des Mediums laut MediaForge (`herkunft.quelle`, z. B. iconify bei Stock-Icons), sonst ''.
     *
     * @return array{ok:bool,error:string,name:string,mime:string,size:int,quelle:string}
     */
    public static function read(string $person, string $ref, string $dest, int $maxBytes): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'name' => '', 'mime' => '', 'size' => 0, 'quelle' => ''];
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
            'mime' => (string)($r['headers']['x-mf-mime'] ?? ''), 'size' => (int)$r['size'],
            'quelle' => is_string($j['medium']['herkunft']['quelle'] ?? null) ? (string)$j['medium']['herkunft']['quelle'] : ''];
    }

    /**
     * 4.20.5: Videos in assets/, die aus der Medienverwaltung stammen (`mediaRef` bekannt), durch die Abspielfassung von MediaForge
     * (1.9.0, `read` ohne `variante`, ≤ 1080p MP4) ersetzen, wenn diese kleiner ist. Gleicher Dateiname (nur .mp4), daher bleiben
     * Folien und Editor unverändert. Ohne Verweis, .webm, ohne Abspielfassung oder ohne Zugriff: übersprungen.
     * Auslöser: «Aufräumen» (api.php `shrink_mf_videos`) und Speichern über ~90 MB (Workspace::paketPruefen).
     *
     * @return array{verkleinert:list<array{datei:string,vorher:int,nachher:int}>,uebersprungen:list<array{datei:string,grund:string,bytes:int}>}
     */
    public static function videosVerkleinern(string $person, string $id): array
    {
        $out = ['verkleinert' => [], 'uebersprungen' => []];
        $dir = Presentation::dir($id) . '/assets';
        $refs = self::assetRefs($id);
        foreach (glob($dir . '/*') ?: [] as $pfad) {
            $datei = basename($pfad);
            $ext = strtolower(pathinfo($datei, PATHINFO_EXTENSION));
            if (!in_array($ext, ['mp4', 'webm'], true) || !is_file($pfad) || is_link($pfad)) {
                continue;
            }
            $vorher = (int)@filesize($pfad);
            $ref = $refs[$datei] ?? '';
            $skip = static function (string $grund) use (&$out, $datei, $vorher): void {
                $out['uebersprungen'][] = ['datei' => $datei, 'grund' => $grund, 'bytes' => $vorher];
            };
            if ($ref === '') {
                $skip('ohne_verweis');
                continue;
            }
            if ($ext !== 'mp4') {
                $skip('webm');
                continue;
            }
            $info = HubApp::call('mediaforge', 'POST', self::HAKEN, ['action' => 'info', 'ref' => $ref], $person, 15);
            $j = is_array($info['json']) ? $info['json'] : [];
            $m = is_array($j['medium'] ?? null) ? $j['medium'] : null;
            if (empty($info['ok']) || empty($j['ok']) || $m === null) {
                $skip('nicht_erreichbar');
                continue;
            }
            $neu = (int)($m['bytes'] ?? 0);
            if (empty($m['abspiel']) || (string)($m['mime'] ?? '') !== 'video/mp4' || $neu <= 0 || $neu >= $vorher) {
                $skip('schon_klein');
                continue;
            }
            $tmp = $dir . '/.' . $datei . '.part';   // Punkt-Datei: glob('*') der Medienliste sieht sie nicht
            @unlink($tmp);
            $r = HubApp::download('mediaforge', self::HAKEN . '?action=read&ref=' . rawurlencode($ref), $tmp, $person, $vorher, 300);
            $variante = strtolower((string)($r['headers']['x-mf-variante'] ?? ''));
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            $mime = $fi !== false && is_file($tmp) ? (string)@finfo_file($fi, $tmp) : '';
            $groesse = (int)@filesize($tmp);
            if (empty($r['ok']) || $variante !== 'abspiel' || $mime !== 'video/mp4' || $groesse <= 0 || $groesse >= $vorher || !@rename($tmp, $pfad)) {
                @unlink($tmp);
                $skip('nicht_erreichbar');
                continue;
            }
            $out['verkleinert'][] = ['datei' => $datei, 'vorher' => $vorher, 'nachher' => $groesse];
        }
        if ($out['verkleinert'] !== []) {
            HubApp::log('medien.verkleinert', ['praesentation' => $id, 'anzahl' => count($out['verkleinert']),
                'vorher' => array_sum(array_column($out['verkleinert'], 'vorher')), 'nachher' => array_sum(array_column($out['verkleinert'], 'nachher'))]);
        }
        return $out;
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

    /**
     * 4.4.0 (Urs 29.11.): Bild aus der Präsentation in die Medienverwaltung ablegen. Zuerst die Sammlungen, in die die Person ablegen
     * darf (`ziele`, MediaForge entscheidet nach ACL), dann `ablegen` mit dem Inhalt. Fehler: mf_missing | no_access | too_large |
     * mf_config | unreachable | bad_request; `meldung` = Satz von MediaForge (`fehler`), sonst leer.
     *
     * @return array{ok:bool,error:string,meldung:string,ziele:list<array{id:string,name:string,pfad:string}>}
     */
    public static function ziele(string $person): array
    {
        $r = HubApp::call('mediaforge', 'POST', self::HAKEN, ['action' => 'ziele'], $person, 15);
        $j = is_array($r['json']) ? $r['json'] : [];
        if (empty($r['ok']) || empty($j['ok']) || !is_array($j['ziele'] ?? null)) {
            return ['ok' => false, 'error' => self::fehlerVon($r, $j), 'meldung' => self::meldungVon($j), 'ziele' => []];
        }
        $ziele = [];
        foreach ($j['ziele'] as $z) {
            $zid = is_array($z) ? (string)($z['id'] ?? '') : '';
            if ($zid === '' || strlen($zid) > 128 || preg_match('/[\x00-\x1f\x7f]/', $zid) === 1) {
                continue;
            }
            $ziele[] = ['id' => $zid, 'name' => mb_substr((string)($z['name'] ?? $zid), 0, 200), 'pfad' => mb_substr((string)($z['pfad'] ?? ''), 0, 300)];
        }
        return ['ok' => true, 'error' => '', 'meldung' => '', 'ziele' => array_slice($ziele, 0, 500)];
    }

    /**
     * Datei `$datei` (aus assets/, vom Aufrufer geprüft) als die Person in die Sammlung legen. Herkunft = Präsentationstitel und, wenn sie
     * aus FileForge geöffnet ist, der Pfad zum Öffnen.
     *
     * @return array{ok:bool,error:string,meldung:string,ref:string}
     */
    public static function ablegen(string $person, string $datei, string $mime, string $sammlung, string $name, string $titel, string $schluessel): array
    {
        $fail = static fn(string $e, string $m = ''): array => ['ok' => false, 'error' => $e, 'meldung' => $m, 'ref' => ''];
        $inhalt = @file_get_contents($datei);
        if ($inhalt === false || $sammlung === '' || $name === '') {
            return $fail('bad_request');
        }
        $herkunft = ['titel' => trim($titel) !== '' ? mb_substr(trim($titel), 0, 200) : 'Präsentation'];
        $url = $schluessel !== '' ? self::oeffnenUrl($schluessel) : '';
        if ($url !== '') {
            $herkunft['url'] = $url;
        }
        $r = HubApp::call('mediaforge', 'POST', self::HAKEN, ['action' => 'ablegen', 'sammlung' => $sammlung, 'name' => $name,
            'mime' => $mime, 'inhalt' => base64_encode($inhalt), 'herkunft' => $herkunft], $person, 120);
        unset($inhalt);
        $j = is_array($r['json']) ? $r['json'] : [];
        $ref = (string)($j['ref'] ?? '');
        if (empty($r['ok']) || empty($j['ok']) || !self::validRef($ref)) {
            $e = self::fehlerVon($r, $j);
            if ($e === 'unreachable') {
                HubApp::log('mediathek.ablegen_fehler', ['fehler' => (string)($j['error'] ?? $r['error']), 'status' => (int)$r['status']], 'warning');
            }
            return $fail($e, self::meldungVon($j));
        }
        return ['ok' => true, 'error' => '', 'meldung' => '', 'ref' => $ref];
    }

    /**
     * Nach dem Ablegen: Bild-Objekte (auch in Gruppen) und Bild-Hintergründe, die `$datei` zeigen und noch keinen `mf:`-Verweis haben,
     * bekommen `mediaRef` = `$ref` (Verwendung wird beim nächsten Speichern gemeldet). @return array<int,mixed> Folien
     */
    public static function verweisSetzen(string $id, string $datei, string $ref): array
    {
        $passt = static fn(mixed $src): bool => is_string($src) && Presentation::assetFilenameFromUrl($src) === $datei;
        $setze = static function (array $obj) use (&$setze, $passt, $ref): array {
            $typ = (string)($obj['type'] ?? '');
            if ($typ === 'image' && $passt($obj['src'] ?? null) && !self::validRef((string)($obj['mediaRef'] ?? ''))) {
                $obj['mediaRef'] = $ref;
            } elseif ($typ === 'group' && is_array($obj['children'] ?? null)) {
                $obj['children'] = array_map(static fn($c) => is_array($c) ? $setze($c) : $c, $obj['children']);
            }
            return $obj;
        };
        Storage::update(Presentation::dir($id) . '/slides.json', static function ($data) use ($setze, $passt, $ref) {
            foreach (($data['slides'] ?? []) as $i => $folie) {
                $bg = is_array($folie['background'] ?? null) ? $folie['background'] : [];
                if (($bg['type'] ?? '') === 'image' && $passt($bg['value'] ?? null) && !self::validRef((string)($bg['mediaRef'] ?? ''))) {
                    $data['slides'][$i]['background']['mediaRef'] = $ref;
                }
                if (is_array($folie['objects'] ?? null)) {
                    $data['slides'][$i]['objects'] = array_map(static fn($o) => is_array($o) ? $setze($o) : $o, $folie['objects']);
                }
            }
            return $data;
        }, ['slides' => []]);
        return Presentation::getSlides($id)['slides'] ?? [];
    }

    /** Dateiname in assets/ → `mf:`-Verweis, wenn ein Objekt oder Hintergrund mit dieser Datei schon aus der Medienverwaltung stammt. @return array<string,string> */
    public static function assetRefs(string $id): array
    {
        $out = [];
        $merke = static function (mixed $src, mixed $ref) use (&$out): void {
            $fn = is_string($src) ? Presentation::assetFilenameFromUrl($src) : null;
            if ($fn !== null && is_string($ref) && self::validRef($ref)) {
                $out[$fn] = $ref;
            }
        };
        $walk = static function (array $obj) use (&$walk, $merke): void {
            $merke($obj['src'] ?? null, $obj['mediaRef'] ?? null);
            foreach (is_array($obj['children'] ?? null) ? $obj['children'] : [] as $c) {
                if (is_array($c)) {
                    $walk($c);
                }
            }
        };
        foreach (Presentation::getSlides($id)['slides'] ?? [] as $folie) {
            $bg = is_array($folie['background'] ?? null) ? $folie['background'] : [];
            $merke($bg['value'] ?? null, $bg['mediaRef'] ?? null);
            foreach (is_array($folie['objects'] ?? null) ? $folie['objects'] : [] as $o) {
                if (is_array($o)) {
                    $walk($o);
                }
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $r @param array<string,mixed> $j */
    private static function fehlerVon(array $r, array $j): string
    {
        if (!isset($j['error']) && self::fehlt($r)) {   // Antwort von MediaForge selbst (z. B. 404 not_found) zählt nicht als «fehlt»
            return 'mf_missing';
        }
        $e = (string)($j['error'] ?? $r['error'] ?? '');
        if (in_array($e, ['forbidden', 'person_required', 'not_found', 'no_access', 'sammlung_ohne_recht'], true) || (int)($r['status'] ?? 0) === 403) {
            return 'no_access';
        }
        if ($e === 'too_large' || (int)($r['status'] ?? 0) === 413) {
            return 'too_large';
        }
        if (in_array($e, ['sammlung_waehlen', 'kein_speicherort', 'kein_systemzugriff'], true) || (int)($r['status'] ?? 0) === 409) {
            return 'mf_config';   // MediaForge 1.2.0: Sammlung ohne Speicherort o. Ä., Text in `fehler`
        }
        return $e === 'bad_request' ? 'bad_request' : 'unreachable';
    }

    /** Verständlicher Satz von MediaForge (`fehler`), höchstens 300 Zeichen ohne Steuerzeichen. @param array<string,mixed> $j */
    private static function meldungVon(array $j): string
    {
        $m = is_string($j['fehler'] ?? null) ? trim((string)preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string)$j['fehler'])) : '';
        return mb_substr($m, 0, 300);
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
