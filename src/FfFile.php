<?php
declare(strict_types=1);

/**
 * Dateien in FileForge als die angemeldete Person (FF-Haken `hooks/app-file.php`, FileForge ≥ 1.18.0, AppCall).
 * Ziel ist ein Verweis `ff:<hub>:<ablage>:<pfad>` oder eine Datei-Freigabe (`share`, 32 hex). Das Recht prüft FileForge.
 */
final class FfFile
{
    public const MAX_BYTES = 2147483648;   // wie FileForge (2 GiB)

    /** @return array{repo:string,path:string,dir:bool}|null */
    public static function parseRef(string $ref): ?array
    {
        $p = explode(':', $ref, 4);
        if (count($p) !== 4 || $p[0] !== 'ff' || $p[1] === '' || $p[2] === '' || $p[3] === '' || $p[3][0] !== '/'
            || strlen($ref) > 1000 || preg_match('/[\x00-\x1f\x7f]/', $ref) === 1) {
            return null;
        }
        return ['repo' => $p[2], 'path' => $p[3], 'dir' => str_ends_with($p[3], '/')];
    }

    public static function validShare(string $share): bool
    {
        return preg_match('/^[a-f0-9]{32}\z/', $share) === 1;
    }

    /** @return string Query-Teil `ref=…` bzw. `share=…` */
    private static function target(string $ref, string $share): string
    {
        return $ref !== '' ? 'ref=' . rawurlencode($ref) : 'share=' . rawurlencode($share);
    }

    /** @return array{ok:bool,error:string,status:int,name?:string,size?:int,oid?:string,canRead?:bool,canWrite?:bool,ref?:string,share?:string} */
    public static function stat(string $person, string $ref, string $share): array
    {
        $r = HubApp::call('fileforge', 'GET', '/hooks/app-file.php?action=stat&' . self::target($ref, $share), null, $person, 15);
        $j = is_array($r['json']) ? $r['json'] : [];
        if (empty($r['ok']) || empty($j['ok'])) {
            return ['ok' => false, 'error' => (string)($j['error'] ?? $r['error']), 'status' => (int)$r['status']];
        }
        return ['ok' => true, 'error' => '', 'status' => 200, 'name' => (string)($j['name'] ?? ''), 'size' => (int)($j['size'] ?? 0),
            'oid' => (string)($j['oid'] ?? ''), 'canRead' => !empty($j['canRead']), 'canWrite' => !empty($j['canWrite']),
            'ref' => (string)($j['ref'] ?? ''), 'share' => (string)($j['share'] ?? '')];
    }

    /**
     * Gibt es diese Dateien für die Person noch? Gleichzeitig (HubApp::getMany), zusammen höchstens `$budgetMs`.
     * `bad` bei ungültigem Verweis (bad_ref), `gone` bei stat canRead=false (gelöscht/verschoben/kein Zugriff, aber auch
     * Zugangsstörung in FileForge, darum vom Aufrufer nur vorzumerken, 4.9.2); Zeitüberschreitung, Fehler oder fehlende
     * Antwort = `unknown`. Ein `call()` an FileForge muss vorher gelaufen sein.
     *
     * @param array<int,array{ref:string,share:string}> $items
     * @return array<int,'ok'|'gone'|'bad'|'unknown'>
     */
    public static function existsMany(string $person, array $items, int $budgetMs = 3000): array
    {
        $paths = [];
        $out = [];
        foreach ($items as $k => $it) {
            $ref = (string)($it['ref'] ?? '');
            $share = (string)($it['share'] ?? '');
            if (($ref !== '' && self::parseRef($ref) === null) || ($share !== '' && !self::validShare($share)) || ($ref === '') === ($share === '')) {
                $out[$k] = 'bad';
                continue;
            }
            $out[$k] = 'unknown';
            $paths[$k] = '/hooks/app-file.php?action=stat&' . self::target($ref, $share);
        }
        foreach (HubApp::getMany('fileforge', $paths, $person, $budgetMs, 4) as $k => $r) {
            $j = is_array($r['json']) ? $r['json'] : [];
            if ($r['status'] === 200 && !empty($j['ok'])) {
                $out[$k] = !empty($j['canRead']) ? 'ok' : 'gone';
            } elseif ($r['status'] === 400 && ($j['error'] ?? '') === 'bad_ref') {
                $out[$k] = 'bad';
            }
        }
        return $out;
    }

    /** Datei in `$dest` laden. @return array{ok:bool,error:string,oid:string,name:string,size:int} */
    public static function read(string $person, string $ref, string $share, string $dest, int $maxBytes = self::MAX_BYTES): array
    {
        $r = HubApp::download('fileforge', '/hooks/app-file.php?action=read&' . self::target($ref, $share), $dest, $person, $maxBytes);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => $r['error'], 'oid' => '', 'name' => '', 'size' => 0];
        }
        return ['ok' => true, 'error' => '', 'oid' => (string)($r['headers']['x-ff-oid'] ?? ''),
            'name' => rawurldecode((string)($r['headers']['x-ff-name'] ?? '')), 'size' => (int)$r['size']];
    }

    /**
     * Datei aus dem FileForge-Dialog (`ref`) als die Person in eine Temp-Datei holen (Präsentation einfügen, Import, Traktanden,
     * Folien-Set, Logo). Die Temp-Datei wird am Ende der Anfrage gelöscht, sofern sie nicht verschoben wurde.
     * @return array{path:string,name:string,size:int} @throws RuntimeException mit lesbarem Text
     */
    public static function fetchTemp(string $person, string $ref, int $maxBytes = self::MAX_BYTES): array
    {
        $p = self::parseRef($ref);
        if ($p === null || $p['dir']) {
            throw new RuntimeException('Keine Datei gewählt.');
        }
        $tmp = (string)tempnam(sys_get_temp_dir(), 'sf-ff-');
        register_shutdown_function(static function () use ($tmp): void {
            if ($tmp !== '' && is_file($tmp)) {
                @unlink($tmp);
            }
        });
        $r = self::read($person, $ref, '', $tmp);
        $mb = (string)round($maxBytes / 1024 / 1024);
        if (!$r['ok']) {
            $msg = [
                'too_large' => 'Datei ist zu gross (max. ' . $mb . ' MB).',
                'no_access' => 'Kein Zugriff auf diese Datei.',
                'no_person' => 'Kein Zugriff auf diese Datei.',
                'busy' => 'FileForge ist gerade beschäftigt. Bitte gleich nochmals versuchen.',
            ];
            throw new RuntimeException($msg[$r['error']] ?? 'Die Datei liess sich aus FileForge nicht holen.');
        }
        $size = (int)@filesize($tmp);
        if ($size > $maxBytes) {
            throw new RuntimeException('Datei ist zu gross (max. ' . $mb . ' MB).');
        }
        $name = $r['name'] !== '' ? $r['name'] : basename($p['path']);
        return ['path' => $tmp, 'name' => $name, 'size' => $size];
    }

    /** Dateifeld für Formulare: versteckter `ref`, Knopf «Aus Dateien wählen …» (FileForge-Dialog, sf-ff.js), Dateiname, Entfernen. */
    public static function fieldHtml(string $name, string $id, array $accept, string $title, string $value = ''): string
    {
        $value = self::parseRef($value) !== null ? $value : '';
        $shown = $value !== '' ? basename((string)self::parseRef($value)['path']) : '';
        return '<div class="sf-ff-field" data-sf-ff-field data-accept="' . h(implode(',', $accept)) . '" data-title="' . h($title) . '">'
            . '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '" data-name="' . h($shown) . '">'
            . '<button type="button" class="hub-btn hub-btn--sm" id="' . h($id) . '" data-sf-ff-pick>' . h(t('ff.pick_file')) . '</button>'
            . '<span class="sf-ff-field-name" data-sf-ff-name data-empty="' . h(t('ff.no_file')) . '" aria-live="polite"></span>'
            . '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" data-sf-ff-clear hidden aria-label="' . h(t('ff.clear_file')) . '">' . h(t('ff.clear_file')) . '</button>'
            . '</div>';
    }

    /** Zeitgrenze für ein Hochladen an FileForge (Sekunden). */
    public const UPLOAD_TIMEOUT = 1800;

    /**
     * Angaben zum letzten Hochladen (4.20.4, für die genaue Meldung und `speichern.fehler`): Grösse in Byte, Dauer in ms,
     * HTTP-Status (0 = keine Antwort) und der rohe Fehler. Leer, solange nichts hochgeladen wurde.
     * @var array{size:int,ms:int,status:int,error:string}|array{}
     */
    public static array $letztesHochladen = [];

    /**
     * Signiert an FileForge streamen und den Fehler genau machen: keine Antwort nach Ablauf der Zeitgrenze → `timeout`,
     * keine Antwort vorher → `unreachable`, sonst `http_<Status>` bzw. der Fehler von FileForge.
     * @return array{ok:bool,status:int,json:?array<string,mixed>,error:string}
     */
    private static function hochladen(string $path, string $file, string $person): array
    {
        $size = (int)@filesize($file);
        $t0 = microtime(true);
        $r = HubApp::stream('fileforge', $path, $file, $person, self::UPLOAD_TIMEOUT);
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if (empty($r['ok']) && (string)$r['error'] === 'unreachable' && $ms >= (self::UPLOAD_TIMEOUT - 5) * 1000) {
            $r['error'] = 'timeout';
        }
        $j = is_array($r['json']) ? $r['json'] : [];
        self::$letztesHochladen = ['size' => $size, 'ms' => $ms, 'status' => (int)$r['status'],
            'error' => empty($r['ok']) || empty($j['ok']) ? (string)(($j['error'] ?? '') !== '' ? $j['error'] : $r['error']) : ''];
        return $r;
    }

    /** Neue Fassung ablegen, nur wenn FileForge noch `$expectOid` hat. 409 → `changed`. @return array{ok:bool,error:string,oid:string} */
    public static function replace(string $person, string $ref, string $share, string $file, string $expectOid): array
    {
        $r = self::hochladen('/hooks/app-file.php?action=replace&' . self::target($ref, $share) . '&expectOid=' . rawurlencode($expectOid), $file, $person);
        $j = is_array($r['json']) ? $r['json'] : [];
        if (empty($r['ok']) || empty($j['ok'])) {
            $e = (string)($j['error'] ?? '');
            return ['ok' => false, 'error' => $e !== '' ? $e : ((int)$r['status'] === 409 ? 'changed' : $r['error']), 'oid' => ''];
        }
        return ['ok' => true, 'error' => '', 'oid' => (string)($j['oid'] ?? '')];
    }

    /**
     * Kennung dieses Hubs in Datei-Verweisen (`ff:<Hub>:…`), wie FileForge sie bildet: `hub.refsHub`, sonst `hub.publicHost`, sonst der Host von
     * `hub.apiBaseUrl` (nicht bei einer IP/lokalen Adresse). '' = nicht bekannt.
     */
    public static function localHubId(): string
    {
        $hub = Config::get('hub', []);
        $hub = is_array($hub) ? $hub : [];
        $h = strtolower(trim((string)($hub['refsHub'] ?? ($hub['publicHost'] ?? ''))));
        if ($h === '') {
            $h = strtolower((string)(parse_url(trim((string)($hub['apiBaseUrl'] ?? '')), PHP_URL_HOST) ?: ''));
            if ($h === 'localhost' || str_starts_with($h, '127.') || $h === '::1' || filter_var($h, FILTER_VALIDATE_IP) !== false) {
                $h = '';
            }
        }
        return preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $h) === 1 ? $h : '';
    }

    /**
     * Soll der Ordner-Verweis als `folder=` an FileForge gehen? Ja bei fremder Hub-Kennung (verbundener Hub) und, wenn die eigene Kennung nicht
     * bekannt ist, immer (FileForge löst den Verweis selbst auf; nie raten und in eine gleichnamige lokale Ablage zielen).
     */
    public static function folderMode(string $folderRef): bool
    {
        $p = explode(':', $folderRef, 4);
        if (count($p) !== 4 || $p[0] !== 'ff' || $p[1] === '') {
            return false;
        }
        $local = self::localHubId();
        return $local === '' || strtolower($p[1]) !== $local;
    }

    /**
     * Neue Datei anlegen (ersetzt nie; belegt → «Name (1).ext»). Mit `$folderRef` (Ordner-Verweis `ff:<Hub>:<Ablage>:<Pfad>/`, 4.38.2) und
     * fremder Hub-Kennung geht der Verweis ganz als `folder=` an FileForge (verbundener Hub, Stufe «Bearbeiten» nötig), sonst wie bisher `repo`+`dir`.
     * @return array{ok:bool,error:string,ref:string,name:string,oid:string}
     */
    public static function create(string $person, string $repo, string $dir, string $name, string $file, bool $mkdirs = false, string $folderRef = ''): array
    {
        // repo 'own' = eigene Ablage der Person; mkdirs legt fehlende Ordner an (FileForge ≥ 1.18.1)
        $q = ($folderRef !== '' && str_ends_with($folderRef, '/') && self::parseRef($folderRef) !== null && self::folderMode($folderRef)
                ? 'action=create&folder=' . rawurlencode($folderRef)
                : 'action=create&repo=' . rawurlencode($repo) . '&dir=' . rawurlencode($dir))
            . '&name=' . rawurlencode($name) . ($mkdirs ? '&mkdirs=1' : '');
        $r = self::hochladen('/hooks/app-file.php?' . $q, $file, $person);
        $j = is_array($r['json']) ? $r['json'] : [];
        if (empty($r['ok']) || empty($j['ok'])) {
            return ['ok' => false, 'error' => (string)($j['error'] ?? $r['error']), 'ref' => '', 'name' => '', 'oid' => ''];
        }
        return ['ok' => true, 'error' => '', 'ref' => (string)($j['ref'] ?? ''), 'name' => (string)($j['name'] ?? $name), 'oid' => (string)($j['oid'] ?? '')];
    }

    /**
     * Datei in den Papierkorb von FileForge legen (nie endgültig; Wiederherstellen dort). Das Schreibrecht prüft FileForge als die Person.
     * @return array{ok:bool,error:string}
     */
    public static function delete(string $person, string $ref): array
    {
        if (self::parseRef($ref) === null) {
            return ['ok' => false, 'error' => 'bad_ref'];
        }
        $r = HubApp::call('fileforge', 'POST', '/hooks/app-file.php?action=delete&ref=' . rawurlencode($ref), null, $person, 20);
        $j = is_array($r['json']) ? $r['json'] : [];
        return !empty($r['ok']) && !empty($j['ok']) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => (string)(($j['error'] ?? '') !== '' ? $j['error'] : $r['error'])];
    }

    /** Datei-Freigaben an die Person. @return list<array{share:string,name:string,from:string,perm:string,changed:string}> */
    public static function forMe(string $person, array $exts): array
    {
        $ext = implode(',', array_filter($exts, static fn($x) => preg_match('/^[a-z0-9]{1,10}\z/', (string)$x) === 1));
        $r = HubApp::call('fileforge', 'GET', '/hooks/app-file.php?action=forme' . ($ext !== '' ? '&ext=' . $ext : ''), null, $person, 15);
        $j = is_array($r['json']) ? $r['json'] : [];
        $out = [];
        foreach ((array)($j['items'] ?? []) as $it) {
            if (is_array($it) && self::validShare((string)($it['share'] ?? ''))) {
                $out[] = ['share' => (string)$it['share'], 'name' => (string)($it['name'] ?? ''), 'from' => (string)($it['from'] ?? ''),
                    'perm' => (string)($it['perm'] ?? ''), 'changed' => (string)($it['changed'] ?? '')];
            }
        }
        return $out;
    }

    /**
     * Ordnerinhalt als die Person (FileForge ≥ 1.18.1, Aktion `list`), Dateien nur mit diesen Endungen.
     *
     * @param list<string> $exts
     * @return array{ok:bool,error:string,items:list<array{name:string,ref:string,isDir:bool,mtime:int}>}
     */
    public static function listing(string $person, string $dirRef, array $exts): array
    {
        $ext = implode(',', array_filter($exts, static fn($x) => preg_match('/^[a-z0-9]{1,10}\z/', (string)$x) === 1));
        $r = HubApp::call('fileforge', 'GET', '/hooks/app-file.php?action=list&ref=' . rawurlencode($dirRef) . ($ext !== '' ? '&ext=' . $ext : ''), null, $person, 15);
        $j = is_array($r['json']) ? $r['json'] : [];
        if (empty($r['ok']) || empty($j['ok'])) {
            return ['ok' => false, 'error' => (string)($j['error'] ?? $r['error']), 'items' => []];
        }
        $out = [];
        foreach ((array)($j['items'] ?? []) as $it) {
            if (is_array($it) && self::parseRef((string)($it['ref'] ?? '')) !== null) {
                $out[] = ['name' => (string)($it['name'] ?? ''), 'ref' => (string)$it['ref'], 'isDir' => !empty($it['isDir']), 'mtime' => (int)($it['mtime'] ?? 0)];
            }
        }
        return ['ok' => true, 'error' => '', 'items' => $out];
    }
}
