<?php
declare(strict_types=1);

/**
 * Arbeitskopien von FileForge-Dateien (Hub-Editor, 27.11.2026). Die Datei bleibt in FileForge; zum Bearbeiten wird sie in eine
 * Präsentation unter data/presentations/<id> ausgepackt (eine Arbeitskopie je Datei-Verweis, von allen geteilt, die sie öffnen).
 * Speichern packt die Arbeitskopie wieder zur .cfs und legt sie als die Person in FileForge ab (nur wenn FileForge noch die
 * geladene Fassung hat, sonst «Als Kopie speichern»). Rechte kommen nur aus FileForge (`stat`), nie aus SlideForge.
 *
 * Zustand je Arbeitskopie: data/workspaces/<schlüssel>.json; zuletzt geöffnet je Person: data/recent/<sha1>.json.
 * Aufräumen nur über den Hub-Takt (hooks/takt.php → cleanup()).
 */
final class Workspace
{
    public const OWNER = 'ff';
    private const RECENT_MAX = 20;
    private const RECENT_RECHECK = 300;   // s: so lange gilt ein bestätigter Eintrag als vorhanden (4.4.1)
    private const RECENT_GONE_WAIT = 600; // s: «weg» muss so lange danach nochmals kommen, bevor ein Eintrag fällt (4.9.2)
    private const RECHECK_SECONDS = 300;
    public const IMPORT_EXT = ['pptx', 'ppt', 'odp'];

    private static function dir(): string
    {
        $d = DATA_PATH . '/workspaces';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d;
    }

    private static function key(string $ref, string $share, bool $import = false): string
    {
        return ($import ? 'i' : ($ref !== '' ? 'r' : 's')) . sha1($ref !== '' ? $ref : $share);
    }

    private static function path(string $key): string
    {
        return self::dir() . '/' . $key . '.json';
    }

    /** @return array<string,mixed>|null */
    public static function get(string $key): ?array
    {
        if (preg_match('/^[ris][a-f0-9]{40}\z/', $key) !== 1) {
            return null;
        }
        $w = Storage::read(self::path($key), null);
        return is_array($w) && Presentation::exists((string)($w['id'] ?? '')) ? $w : null;
    }

    /** Arbeitskopie zur Präsentation (null = keine FileForge-Datei). @return array<string,mixed>|null */
    public static function forPresentation(string $id): ?array
    {
        $meta = Presentation::getMeta($id);
        $key = is_array($meta) && is_array($meta['ff'] ?? null) ? (string)($meta['ff']['key'] ?? '') : '';
        return $key !== '' ? self::get($key) : null;
    }

    /** Präsentation-Id der Arbeitskopie zu einer FileForge-Datei (ohne Person; null = noch nicht geöffnet oder entfernt). */
    public static function idForRef(string $ref): ?string
    {
        if ($ref === '' || FfFile::parseRef($ref) === null) {
            return null;
        }
        $w = self::get(self::key($ref, '', false));
        return $w !== null ? (string)$w['id'] : null;
    }

    /** @param array<string,mixed> $w */
    private static function put(array $w): void
    {
        Storage::write(self::path((string)$w['key']), $w);
        $meta = Presentation::getMeta((string)$w['id']);
        if ((string)($meta['ff']['key'] ?? '') !== (string)$w['key']) {
            Presentation::updateMeta((string)$w['id'], ['ff' => ['key' => (string)$w['key']]]);
        }
    }

    private static function title(string $name): string
    {
        $t = trim((string)preg_replace('/\.[A-Za-z0-9]{1,5}\z/', '', $name));
        return $t !== '' ? $t : 'Präsentation';
    }

    /** Fingerabdruck der Arbeitskopie (geändert seit dem letzten Laden/Speichern?). */
    public static function signature(string $id): string
    {
        $dir = Presentation::dir($id);
        $parts = [];
        foreach (array_merge([$dir . '/slides.json'], glob($dir . '/assets/*') ?: []) as $f) {
            clearstatcache(true, $f);
            $parts[] = basename($f) . ':' . (int)@filesize($f) . ':' . (int)@filemtime($f);
        }
        $meta = Storage::read($dir . '/meta.json', []);
        foreach (['ff', 'updated_at', 'owner_id'] as $k) {
            unset($meta[$k]);
        }
        $parts[] = md5((string)json_encode($meta));
        return sha1(implode('|', $parts));
    }

    /** Anzahl Folien der Arbeitskopie (0 = leer oder unlesbar). */
    private static function slideCount(string $id): int
    {
        $d = Storage::read(Presentation::dir($id) . '/slides.json', ['slides' => []]);
        return is_array($d) && is_array($d['slides'] ?? null) ? count($d['slides']) : 0;
    }

    /** Recht der Person in der Arbeitskopie eintragen (Präsentations-ACL; Quelle ist immer FileForge). */
    private static function grant(string $id, string $person, bool $canWrite): void
    {
        $user = Auth::findById($person);
        Storage::update(Presentation::dir($id) . '/acl.json', static function ($acl) use ($person, $canWrite, $user) {
            $acl = is_array($acl) ? $acl : [];
            $shares = [];
            foreach ((array)($acl['shares'] ?? []) as $s) {
                if (is_array($s) && (string)($s['user_id'] ?? '') !== $person) {
                    $shares[] = $s;
                }
            }
            $shares[] = ['user_id' => $person, 'username' => (string)($user['username'] ?? $person), 'permission' => $canWrite ? 'edit' : 'view'];
            $acl['shares'] = $shares;
            $acl['public'] = ['enabled' => false, 'token' => null, 'permission' => 'view'];
            return $acl;
        }, []);
    }

    private static function tmp(string $suffix): string
    {
        $d = DATA_PATH . '/cache/ff';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d . '/' . bin2hex(random_bytes(10)) . $suffix;
    }

    /**
     * Datei aus FileForge öffnen (Haken `open`, Dashboard, «Öffnen …»).
     *
     * @return array{ok:bool,error:string,id?:string,created?:bool,readOnly?:bool}
     */
    public static function open(string $person, string $ref, string $share): array
    {
        if ($person === '' || ($ref === '') === ($share === '') || ($ref !== '' && FfFile::parseRef($ref) === null) || ($share !== '' && !FfFile::validShare($share))) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
        $st = FfFile::stat($person, $ref, $share);
        if (!$st['ok']) {
            return ['ok' => false, 'error' => $st['error'] !== '' ? $st['error'] : 'unreachable'];
        }
        if (empty($st['canRead'])) {
            return ['ok' => false, 'error' => 'gone'];   // FileForge: gelöscht, verschoben oder kein Zugriff mehr (4.4.1)
        }
        $name = (string)$st['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $import = in_array($ext, self::IMPORT_EXT, true);
        if (!$import && $ext !== 'cfs') {
            return ['ok' => false, 'error' => 'bad_type'];
        }
        $key = self::key($ref, $share, $import);
        $lock = self::lock($key);
        try {
            $w = self::get($key);
            $created = false;
            if ($import && $w === null) {
                $r = self::importNew($person, $ref, $share, $name, $key);
                if (!$r['ok']) {
                    return $r;
                }
                $w = $r['ws'];
                $created = true;
            } elseif (!$import && ($w === null || ($w['oid'] !== $st['oid'] && self::signature((string)$w['id']) === (string)($w['sig'] ?? '')))) {
                // neu, oder in FileForge geändert und hier nichts Ungespeichertes: (neu) laden
                $id = $w !== null ? (string)$w['id'] : Presentation::create(self::OWNER, self::title($name), DEFAULT_SLIDE_WIDTH, DEFAULT_SLIDE_HEIGHT);
                $r = self::load($person, $ref, $share, $id);
                if (!$r['ok']) {
                    if ($w === null) {
                        Presentation::delete($id);
                    }
                    return ['ok' => false, 'error' => $r['error']];
                }
                $created = $w === null;
                $w = ['key' => $key, 'id' => $id, 'ref' => $ref !== '' ? $ref : (string)$st['ref'], 'share' => $share, 'name' => $name,
                    'slides' => self::slideCount($id),
                    'oid' => $r['oid'] !== '' ? $r['oid'] : (string)$st['oid'], 'external' => $r['external'], 'source' => 'cfs',
                    'sig' => self::signature($id), 'savedAt' => time(), 'savedBy' => ''];
            }
            $w['name'] = $import ? (string)$w['name'] : $name;
            $w['openedAt'] = time();
            $w['checked'][$person] = ['at' => time(), 'canWrite' => !empty($st['canWrite'])];
            self::put($w);
            self::grant((string)$w['id'], $person, !empty($st['canWrite']) || $import);
            self::touchRecent($person, $ref !== '' ? $ref : (string)$st['ref'], $share, $name);
            return ['ok' => true, 'error' => '', 'id' => (string)$w['id'], 'created' => $created, 'readOnly' => empty($st['canWrite']) && !$import];
        } finally {
            self::unlock($lock);
        }
    }

    /** .cfs aus FileForge in die Arbeitskopie laden. @return array{ok:bool,error:string,oid:string,external:array<string,string>} */
    private static function load(string $person, string $ref, string $share, string $id): array
    {
        $tmp = self::tmp('.cfs');
        try {
            $rd = FfFile::read($person, $ref, $share, $tmp);
            if (!$rd['ok']) {
                return ['ok' => false, 'error' => $rd['error'], 'oid' => '', 'external' => []];
            }
            $u = CfsFile::unpack($tmp, $id);
            if (!$u['ok']) {
                return ['ok' => false, 'error' => $u['error'], 'oid' => '', 'external' => []];
            }
            // Grosse Medien liegen als eigene Dateien in FileForge: als die Person dazuholen (ohne Recht bleibt das Medium leer)
            foreach ($u['external'] as $n => $eref) {
                $x = FfFile::read($person, $eref, '', Presentation::dir($id) . '/assets/' . $n);
                if (!$x['ok']) {
                    error_log('SlideForge: Medium nicht geladen (' . $x['error'] . ')');
                }
            }
            return ['ok' => true, 'error' => '', 'oid' => $rd['oid'], 'external' => $u['external']];
        } finally {
            @unlink($tmp);
        }
    }

    /** PowerPoint/ODP übernehmen: neue Arbeitskopie, gespeichert wird später als .cfs daneben. @return array{ok:bool,error:string,ws?:array<string,mixed>} */
    private static function importNew(string $person, string $ref, string $share, string $name, string $key): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'ppt') {
            return ['ok' => false, 'error' => 'ppt_unsupported'];
        }
        $tmp = self::tmp('.' . $ext);
        $id = Presentation::create(self::OWNER, self::title($name), DEFAULT_SLIDE_WIDTH, DEFAULT_SLIDE_HEIGHT);
        try {
            $rd = FfFile::read($person, $ref, $share, $tmp);
            if (!$rd['ok']) {
                Presentation::delete($id);
                return ['ok' => false, 'error' => $rd['error']];
            }
            $res = $ext === 'odp' ? OdpImporter::import($tmp, $id) : PptxImporter::import($tmp, $id);
            Presentation::updateMeta($id, ['width' => (int)$res['width'], 'height' => (int)$res['height']]);
            Storage::write(Presentation::dir($id) . '/slides.json', ['slides' => $res['slides'] ?: [Presentation::defaultSlide()]]);
        } catch (Throwable $e) {
            Presentation::delete($id);
            error_log('SlideForge: Übernahme fehlgeschlagen: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'import_failed'];
        } finally {
            @unlink($tmp);
        }
        return ['ok' => true, 'error' => '', 'ws' => ['key' => $key, 'id' => $id, 'ref' => $ref, 'share' => $share, 'name' => self::title($name) . '.cfs',
            'oid' => '', 'external' => [], 'source' => 'import', 'sig' => '', 'savedAt' => 0, 'savedBy' => '']];
    }

    /**
     * Speichern (Menüband, Ctrl+S, alle 30 s, beim Schliessen). Ohne Änderung nichts tun.
     *
     * @return array{ok:bool,error:string,saved?:bool,oid?:string}
     */
    public static function save(string $id, string $person, bool $force = false): array
    {
        $w = self::forPresentation($id);
        if ($w === null) {
            return ['ok' => false, 'error' => self::local($id, $person) !== null ? 'need_copy' : 'not_ff'];
        }
        $lock = self::lock((string)$w['key']);
        try {
            $w = self::get((string)$w['key']) ?? $w;
            // 4.21.0: Hintergrund-Videos mit Effekten vormerken (Arbeit im Hub-Takt), veraltete vorbereitete Dateien löschen
            Vorbereiten::abgleich($id, $person);
            $sig = self::signature($id);
            if (!$force && $w['source'] === 'cfs' && $sig === (string)($w['sig'] ?? '')) {
                return ['ok' => true, 'error' => '', 'saved' => false, 'oid' => (string)$w['oid']];
            }
            if ($w['source'] === 'import') {
                // Übernommene PowerPoint/ODP: als neue .cfs neben dem Original (über eine Freigabe geht das nicht: Kopie wählen)
                $loc = FfFile::parseRef((string)$w['ref']);
                if ($loc === null) {
                    return ['ok' => false, 'error' => 'need_copy'];
                }
                $dirPath = rtrim(dirname($loc['path']), '/') . '/';
                return self::createFrom($w, $person, $loc['repo'], $dirPath, (string)$w['name'], $sig);
            }
            // Schutz (3.2.6): eine .cfs wird nie durch eine Arbeitskopie ohne Folien ersetzt (auch Arbeitskopien von vor 3.2.6)
            if (self::slideCount($id) === 0) {
                error_log('SlideForge: Speichern abgelehnt, Arbeitskopie ohne Folien (' . $id . ')');
                return ['ok' => false, 'error' => 'empty'];
            }
            $fehler = self::paketPruefen($id, $person, FfFile::parseRef((string)$w['ref']) !== null);
            if ($fehler !== '') {
                return ['ok' => false, 'error' => $fehler];
            }
            $sig = self::signature($id);   // Videos können eben verkleinert worden sein
            $tmp = self::tmp('.cfs');
            try {
                $p = CfsFile::pack($id, $tmp, self::externalFn($w, $person));
                if (!$p['ok']) {
                    return ['ok' => false, 'error' => $p['error']];
                }
                $r = FfFile::replace($person, (string)($w['share'] !== '' ? '' : $w['ref']), (string)$w['share'], $tmp, (string)$w['oid']);
            } finally {
                @unlink($tmp);
            }
            if (!$r['ok']) {
                return ['ok' => false, 'error' => $r['error']];
            }
            $w['oid'] = $r['oid'];
            $w['sig'] = $sig;
            $w['savedAt'] = time();
            $w['savedBy'] = $person;
            self::put($w);
            return ['ok' => true, 'error' => '', 'saved' => true, 'oid' => $r['oid']];
        } finally {
            self::unlock($lock);
        }
    }

    /**
     * «Als Kopie speichern» (nach 409, ohne Schreibrecht, oder von Hand): neue .cfs im gewählten Ordner; die Arbeitskopie
     * gehört danach zur neuen Datei.
     *
     * @return array{ok:bool,error:string,saved?:bool,oid?:string,ref?:string,name?:string}
     */
    public static function saveCopy(string $id, string $person, string $dirRef, string $name, bool $ueberschreiben = false): array
    {
        $w = self::forPresentation($id) ?? self::local($id, $person);
        $loc = FfFile::parseRef($dirRef);
        if ($w === null || $loc === null || !$loc['dir']) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
        $lock = self::lock((string)$w['key']);
        try {
            return self::createFrom($w, $person, $loc['repo'], $loc['path'], $name, self::signature($id), $ueberschreiben ? $dirRef : '');
        } finally {
            self::unlock($lock);
        }
    }

    /**
     * «Kopie speichern» (Urs 29.11.2026): neue .cfs im gewählten Ordner aus dem aktuellen Stand; die Arbeitskopie bleibt bei
     * der bisherigen Datei (kein Umhängen, kein neuer Eintrag). Grosse Medien werden eingebettet wie bei createFrom.
     *
     * @return array{ok:bool,error:string,ref?:string,name?:string}
     */
    public static function saveCopyOnly(string $id, string $person, string $dirRef, string $name, bool $ueberschreiben = false): array
    {
        $w = self::forPresentation($id) ?? self::local($id, $person);
        $loc = FfFile::parseRef($dirRef);
        if ($w === null || $loc === null || !$loc['dir']) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
        $c = ['ok' => false, 'error' => 'bad_request'];
        $lock = self::lock((string)$w['key']);
        try {
            $fehler = self::paketPruefen($id, $person, false);
            if ($fehler !== '') {
                return ['ok' => false, 'error' => $fehler];
            }
            $tmp = self::tmp('.cfs');
            try {
                $p = CfsFile::pack($id, $tmp, null);
                $c = $p['ok'] ? self::ablegen($person, $loc['repo'], $loc['path'], self::cfsName($name), $tmp, $ueberschreiben ? $dirRef : '')
                    : ['ok' => false, 'error' => $p['error']];
            } finally {
                @unlink($tmp);
            }
        } finally {
            self::unlock($lock);
        }
        if (empty($c['ok'])) {
            return ['ok' => false, 'error' => (string)$c['error']];
        }
        self::touchRecent($person, (string)$c['ref'], '', (string)$c['name']);
        return ['ok' => true, 'error' => '', 'ref' => (string)$c['ref'], 'name' => (string)$c['name']];
    }

    /** @param array<string,mixed> $w @return array{ok:bool,error:string,saved?:bool,oid?:string,ref?:string,name?:string} */
    private static function createFrom(array $w, string $person, string $repo, string $dir, string $name, string $sig, string $ersetzeIn = ''): array
    {
        $name = self::cfsName($name);
        $id = (string)$w['id'];
        $fehler = self::paketPruefen($id, $person, false);
        if ($fehler !== '') {
            return ['ok' => false, 'error' => $fehler];
        }
        $sig = self::signature($id);
        $tmp = self::tmp('.cfs');
        try {
            $p = CfsFile::pack($id, $tmp, null);
            if (!$p['ok']) {
                return ['ok' => false, 'error' => $p['error']];
            }
            $c = self::ablegen($person, $repo, $dir, $name, $tmp, $ersetzeIn);
        } finally {
            @unlink($tmp);
        }
        if (!$c['ok']) {
            return ['ok' => false, 'error' => $c['error']];
        }
        @unlink(self::path((string)$w['key']));
        $nw = ['key' => self::key($c['ref'], ''), 'id' => $id, 'ref' => $c['ref'], 'share' => '', 'name' => $c['name'], 'oid' => $c['oid'],
            'external' => [], 'source' => 'cfs', 'sig' => $sig, 'savedAt' => time(), 'savedBy' => $person, 'openedAt' => time(),
            'checked' => [$person => ['at' => time(), 'canWrite' => true]]];
        self::put($nw);
        self::grant($id, $person, true);
        self::touchRecent($person, $c['ref'], '', $c['name']);
        return ['ok' => true, 'error' => '', 'saved' => true, 'oid' => $c['oid'], 'ref' => $c['ref'], 'name' => $c['name']];
    }

    /**
     * Neue, leere Präsentation direkt als .cfs im gewählten Ordner anlegen (oder aus einer Vorlage-.cfs).
     *
     * @return array{ok:bool,error:string,id?:string}
     */
    public static function createNew(string $person, string $dirRef, string $name, string $templateRef = ''): array
    {
        $loc = FfFile::parseRef($dirRef);
        if ($loc === null || !$loc['dir']) {
            return ['ok' => false, 'error' => 'bad_request'];
        }
        $id = Presentation::create(self::OWNER, self::title($name), DEFAULT_SLIDE_WIDTH, DEFAULT_SLIDE_HEIGHT);
        if ($templateRef !== '') {
            $r = self::load($person, $templateRef, '', $id);
            if (!$r['ok']) {
                Presentation::delete($id);
                return ['ok' => false, 'error' => $r['error']];
            }
        }
        Presentation::updateMeta($id, ['title' => self::title($name)]);
        $r = self::alsNeueDatei($id, $person, $loc['repo'], $loc['path'], $name, false);
        if (!$r['ok']) {
            Presentation::delete($id);
            return ['ok' => false, 'error' => $r['error']];
        }
        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    /**
     * Vorhandene lokale Präsentation `$id` als neue .cfs in FileForge ablegen (ersetzt nie; belegt → «Name (1).cfs») und als
     * Arbeitskopie dieser Datei eintragen (4.33.0, aus createNew herausgelöst; auch für den Haken import-studyforge mit Ziel).
     * `$repo` 'own' = eigene Ablage der Person; `$mkdirs` legt fehlende Ordner an. Das Schreibrecht prüft FileForge als `$person`.
     * Bei Fehler bleibt `$id` unberührt (der Aufrufer räumt auf).
     *
     * @return array{ok:bool,error:string,ref?:string,name?:string}
     */
    public static function alsNeueDatei(string $id, string $person, string $repo, string $dir, string $name, bool $mkdirs, string $ersetzeIn = '', string $folderRef = ''): array
    {
        $tmp = self::tmp('.cfs');
        try {
            $p = CfsFile::pack($id, $tmp, null);
            $c = $p['ok'] ? self::ablegen($person, $repo, $dir, self::cfsName($name), $tmp, $ersetzeIn, $mkdirs, $folderRef) : ['ok' => false, 'error' => $p['error']];
        } finally {
            @unlink($tmp);
        }
        if (empty($c['ok'])) {
            return ['ok' => false, 'error' => (string)$c['error']];
        }
        $w = ['key' => self::key((string)$c['ref'], ''), 'id' => $id, 'ref' => (string)$c['ref'], 'share' => '', 'name' => (string)$c['name'],
            'oid' => (string)$c['oid'], 'external' => [], 'source' => 'cfs', 'sig' => self::signature($id), 'savedAt' => time(),
            'savedBy' => $person, 'openedAt' => time(), 'checked' => [$person => ['at' => time(), 'canWrite' => true]]];
        self::put($w);
        self::grant($id, $person, true);
        self::touchRecent($person, (string)$c['ref'], '', (string)$c['name']);
        return ['ok' => true, 'error' => '', 'ref' => (string)$c['ref'], 'name' => (string)$c['name']];
    }

    /**
     * Neue .cfs ablegen. Mit `$ersetzeIn` (Ordner-Verweis, 4.28.0 «Speichern unter» mit Rückfrage im Hub-Dialog): gibt es im
     * Ordner schon eine Datei dieses Namens, wird sie ersetzt (FfFile::replace mit ihrem aktuellen Stand, wie `save`); das
     * Schreibrecht prüft FileForge. Gibt es sie nicht, wird sie angelegt.
     *
     * @return array{ok:bool,error:string,ref:string,name:string,oid:string}
     */
    private static function ablegen(string $person, string $repo, string $dir, string $name, string $file, string $ersetzeIn, bool $mkdirs = false, string $folderRef = ''): array
    {
        if ($ersetzeIn !== '' && str_ends_with($ersetzeIn, '/')) {
            $ref = $ersetzeIn . $name;
            $st = FfFile::parseRef($ref) !== null ? FfFile::stat($person, $ref, '') : ['ok' => false];
            if (!empty($st['ok']) && !empty($st['canRead']) && (string)($st['oid'] ?? '') !== '') {
                if (empty($st['canWrite'])) {
                    return ['ok' => false, 'error' => 'read_only', 'ref' => '', 'name' => '', 'oid' => ''];
                }
                $r = FfFile::replace($person, $ref, '', $file, (string)$st['oid']);
                if (!$r['ok']) {
                    return ['ok' => false, 'error' => $r['error'], 'ref' => '', 'name' => '', 'oid' => ''];
                }
                return ['ok' => true, 'error' => '', 'ref' => (string)(($st['ref'] ?? '') !== '' ? $st['ref'] : $ref), 'name' => $name, 'oid' => $r['oid']];
            }
        }
        return FfFile::create($person, $repo, $dir, $name, $file, $mkdirs, $folderRef);
    }

    private static function cfsName(string $name): string
    {
        // 4.54.5: FileForge legt neue Dateien nur mit Windows-tauglichen Namen an (FfPath::newName: keine <>:"|?*, kein Gerätename);
        // ein Titel wie «Predigt: Neubeginn?» scheiterte sonst mit bad_request (.cft aus verbundenem Hub, 19.12.)
        // 4.54.6 (Urs 19.12.): Zeichen, die FileForge nicht annimmt, werden weggelassen («Was kann ich Jesus geben?» → «Was kann ich Jesus geben.cfs»);
        // nur Schrägstriche trennen Wörter und werden zu «-»; mehrfache Leerzeichen zusammenziehen
        $name = (string)preg_replace('/[\/\\\\]+/u', '-', $name);
        $name = (string)preg_replace('/[<>:"|?*\x00-\x1f\x7f]/u', '', $name);
        $name = trim((string)preg_replace('/ {2,}/u', ' ', $name));
        $name = (string)preg_replace('/\.(cfs|pptx?|odp)\z/i', '', $name);
        $name = rtrim($name, '. ');
        if (preg_match('/^(con|prn|aux|nul|com[0-9¹²³]|lpt[0-9¹²³]|conin\$|conout\$)(\..*)?$/iu', $name) === 1) {
            $name = '_' . $name;
        }
        $name = mb_substr($name, 0, 200);
        while (strlen($name) > 240) {   // FileForge: höchstens 255 Byte je Name
            $name = mb_substr($name, 0, -1);
        }
        $name = rtrim($name, '. ');
        return ($name !== '' ? $name : 'Präsentation') . '.cfs';
    }

    /** 4.20.5: Angaben zur zu grossen .cfs für die Meldung (ff_api.php): bytes, grenze, top [{name, bytes, folien}]. @var array<string,mixed> */
    public static array $zuGross = [];

    /**
     * 4.20.5 (Biel 30.11.: HTTP 413 bei 125 MB): Grösse der .cfs vorab rechnen. Über Grenze − 10 MB werden Videos aus der
     * Medienverwaltung auf die Abspielfassung verkleinert; bleibt die Datei über der Grenze, gleich `paket_zu_gross` mit den
     * drei grössten Medien (statt des 413 nach dem Hochladen).
     */
    private static function paketPruefen(string $id, string $person, bool $extern): string
    {
        $grenze = CfsFile::grenze();
        $g = CfsFile::groesse($id, $extern);
        if ($g['bytes'] > $grenze - 10 * 1048576 && MfMedium::videosVerkleinern($person, $id)['verkleinert'] !== []) {
            $g = CfsFile::groesse($id, $extern);
        }
        if ($g['bytes'] <= $grenze) {
            return '';
        }
        $folien = Presentation::collectMediaReferences($id);
        self::$zuGross = ['bytes' => $g['bytes'], 'grenze' => $grenze, 'top' => array_map(static fn(array $m): array => $m + ['folien' => array_map(
            static fn(int $i): int => $i + 1, $folien[$m['name']] ?? [])], array_slice($g['medien'], 0, 3))];
        return 'paket_zu_gross';
    }

    /** Medien über 100 MB als eigene Datei neben der Präsentation ablegen (einmal je Medium). @param array<string,mixed> $w */
    private static function externalFn(array &$w, string $person): ?callable
    {
        $loc = FfFile::parseRef((string)$w['ref']);
        if ($loc === null) {
            return null;   // über eine Freigabe: einbetten
        }
        $dir = rtrim(dirname($loc['path']), '/') . '/';
        $stem = self::title((string)$w['name']);
        return static function (string $n, string $path) use (&$w, $person, $loc, $dir, $stem): ?string {
            if (isset($w['external'][$n])) {
                return (string)$w['external'][$n];
            }
            $c = FfFile::create($person, $loc['repo'], $dir, $stem . ' – ' . $n, $path);
            if (!$c['ok']) {
                return null;
            }
            $w['external'][$n] = $c['ref'];
            return $c['ref'];
        };
    }

    /**
     * Recht der Person neu bei FileForge holen, wenn die letzte Prüfung älter als 5 Minuten ist (Editor, Präsentieren).
     * @return string|null 'edit' | 'view' | null (kein Recht mehr); unverändert, wenn FileForge nicht antwortet
     */
    public static function recheck(string $id, string $person): ?string
    {
        $w = self::forPresentation($id);
        if ($w === null) {
            return Presentation::checkPermission($id, $person);
        }
        $c = is_array($w['checked'][$person] ?? null) ? $w['checked'][$person] : null;
        if ($c !== null && time() - (int)$c['at'] < self::RECHECK_SECONDS) {
            return Presentation::checkPermission($id, $person);
        }
        $st = FfFile::stat($person, (string)($w['share'] !== '' ? '' : $w['ref']), (string)$w['share']);
        if (!$st['ok']) {
            return Presentation::checkPermission($id, $person);
        }
        if (empty($st['canRead'])) {
            Storage::update(Presentation::dir($id) . '/acl.json', static function ($acl) use ($person) {
                $acl = is_array($acl) ? $acl : [];
                $acl['shares'] = array_values(array_filter((array)($acl['shares'] ?? []), static fn($s) => (string)($s['user_id'] ?? '') !== $person));
                return $acl;
            }, []);
            return null;
        }
        $can = !empty($st['canWrite']) || $w['source'] === 'import';
        $w['checked'][$person] = ['at' => time(), 'canWrite' => $can];
        Storage::write(self::path((string)$w['key']), $w);
        self::grant($id, $person, $can);
        return $can ? 'edit' : 'view';
    }

    /**
     * Präsentation, die noch nicht in FileForge liegt (Logos-/Agenda-Import, Übernahme): nur die Besitzerin darf sie mit
     * «Speichern unter …» als .cfs ablegen; danach ist sie eine gewöhnliche FileForge-Datei. @return array<string,mixed>|null
     */
    private static function local(string $id, string $person): ?array
    {
        if (Presentation::checkPermission($id, $person) !== 'owner') {
            return null;
        }
        $meta = Presentation::getMeta($id);
        return ['key' => 'l' . sha1($id), 'id' => $id, 'ref' => '', 'share' => '', 'name' => self::title((string)($meta['title'] ?? '')) . '.cfs',
            'oid' => '', 'external' => [], 'source' => 'local', 'sig' => '', 'savedAt' => 0, 'savedBy' => ''];
    }

    /** Für den Editor. @return array<string,mixed>|null */
    public static function status(string $id, string $person): ?array
    {
        $w = self::forPresentation($id) ?? self::local($id, $person);
        if ($w === null) {
            return null;
        }
        return ['name' => (string)$w['name'], 'source' => (string)$w['source'], 'viaShare' => (string)$w['share'] !== '',
            'dirty' => $w['source'] === 'import' || $w['source'] === 'local' || self::signature($id) !== (string)($w['sig'] ?? ''),
            'canWrite' => !empty($w['checked'][$person]['canWrite']), 'savedAt' => (int)($w['savedAt'] ?? 0)];
    }

    // --- zuletzt geöffnet ---

    private static function recentPath(string $person): string
    {
        $d = DATA_PATH . '/recent';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d . '/' . sha1($person) . '.json';
    }

    public static function touchRecent(string $person, string $ref, string $share, string $name): void
    {
        if ($ref === '' && $share === '') {
            return;
        }
        Storage::update(self::recentPath($person), static function ($list) use ($ref, $share, $name) {
            $out = [['ref' => $ref, 'share' => $share, 'name' => $name, 'at' => time(), 'seen' => time()]];
            foreach (is_array($list) ? $list : [] as $it) {
                if (is_array($it) && ((string)($it['ref'] ?? '') !== $ref || (string)($it['share'] ?? '') !== $share) && count($out) < self::RECENT_MAX) {
                    $out[] = $it;
                }
            }
            return $out;
        }, []);
    }

    /** @return list<array{ref:string,share:string,name:string,at:int}> */
    public static function recent(string $person): array
    {
        $list = Storage::read(self::recentPath($person), []);
        return array_values(array_filter(is_array($list) ? $list : [], 'is_array'));
    }

    /**
     * «Zuletzt geöffnet» ohne Dateien, die es in FileForge nicht mehr gibt (4.4.1, 4.9.2). Geprüft wird, was seit
     * RECENT_RECHECK nicht bestätigt oder als weg vorgemerkt ist, gleichzeitig und zusammen höchstens `$budgetMs`
     * (FfFile::existsMany). FileForge meldet canRead=false auch bei einer Zugangsstörung, darum fällt ein Eintrag nicht beim
     * ersten «weg»: Er wird mit `wegSeit` vorgemerkt (Liste zeigt ihn ausgegraut, «nicht erreichbar») und erst entfernt, wenn
     * eine Prüfung frühestens RECENT_GONE_WAIT danach wieder «weg» meldet; «ok» dazwischen löscht die Marke. Ungültige
     * Verweise (`bad`) fallen sofort. Meldet FileForge bei drei und mehr geprüften Einträgen alle als weg, gilt das als
     * Zugangsstörung und es wird nichts vorgemerkt oder entfernt. Zeitüberschreitung oder Fehler: Liste bleibt.
     *
     * @return list<array{ref:string,share:string,name:string,at:int,wegSeit?:int}>
     */
    public static function recentChecked(string $person, int $budgetMs = 3000): array
    {
        $list = self::recent($person);
        $now = time();
        $check = [];
        foreach ($list as $i => $it) {
            if (!empty($it['wegSeit']) || $now - (int)($it['seen'] ?? 0) >= self::RECENT_RECHECK) {
                $check[$i] = ['ref' => (string)($it['ref'] ?? ''), 'share' => (string)($it['share'] ?? '')];
            }
        }
        if ($check === []) {
            return $list;
        }
        $res = FfFile::existsMany($person, $check, $budgetMs);
        $befund = [];
        $nWeg = 0;
        foreach ($res as $i => $v) {
            if ($v === 'gone' || $v === 'bad' || $v === 'ok') {
                $befund[$check[$i]['ref'] . "\n" . $check[$i]['share']] = $v;
                $nWeg += $v === 'ok' ? 0 : 1;
            }
        }
        if (count($check) >= 3 && $nWeg === count($check)) {
            $n = count($check);
            register_shutdown_function(static function () use ($n): void {   // ins Hub-Log erst nach der Antwort
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                HubApp::log('recent_check_doubtful', ['count' => $n], 'warning');
            });
            return $list;
        }
        if ($befund === []) {
            return $list;
        }
        $kept = [];
        Storage::update(self::recentPath($person), static function ($cur) use ($befund, $now, &$kept) {
            $kept = [];
            foreach (is_array($cur) ? $cur : [] as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $v = $befund[(string)($it['ref'] ?? '') . "\n" . (string)($it['share'] ?? '')] ?? '';
                if ($v === 'ok') {
                    $it['seen'] = $now;
                    unset($it['wegSeit']);
                } elseif ($v === 'bad') {
                    continue;
                } elseif ($v === 'gone') {
                    $it = self::wegVormerken($it, $now);
                    if ($it === null) {
                        continue;
                    }
                }
                $kept[] = $it;
            }
            return $kept;
        }, []);
        return $kept;
    }

    /** Erster «weg»-Befund: vormerken; zweiter frühestens RECENT_GONE_WAIT danach: null (= entfernen). */
    private static function wegVormerken(array $it, int $now): ?array
    {
        $seit = (int)($it['wegSeit'] ?? 0);
        if ($seit > 0 && $now - $seit >= self::RECENT_GONE_WAIT) {
            return null;
        }
        if ($seit <= 0) {
            $it['wegSeit'] = $now;
        }
        return $it;
    }

    /**
     * `open` meldete `gone` (4.9.2): Eintrag vormerken statt sofort entfernen, ausser er ist schon seit RECENT_GONE_WAIT
     * vorgemerkt. @return bool true = entfernt, false = (weiter) vorgemerkt oder nicht in der Liste
     */
    public static function markRecentGone(string $person, string $ref, string $share): bool
    {
        $removed = false;
        $now = time();
        Storage::update(self::recentPath($person), static function ($list) use ($ref, $share, $now, &$removed) {
            $out = [];
            foreach (is_array($list) ? $list : [] as $it) {
                if (!is_array($it)) {
                    continue;
                }
                if ((string)($it['ref'] ?? '') === $ref && (string)($it['share'] ?? '') === $share) {
                    $it = self::wegVormerken($it, $now);
                    if ($it === null) {
                        $removed = true;
                        continue;
                    }
                }
                $out[] = $it;
            }
            return $out;
        }, []);
        return $removed;
    }

    public static function forgetRecent(string $person, string $ref, string $share): void
    {
        Storage::update(self::recentPath($person), static fn($list) => array_values(array_filter(is_array($list) ? $list : [],
            static fn($it) => is_array($it) && ((string)($it['ref'] ?? '') !== $ref || (string)($it['share'] ?? '') !== $share))), []);
    }

    /** Arbeitskopie samt lokaler Präsentation entfernen, nachdem die Datei in FileForge gelöscht wurde (die Datei selbst bleibt unberührt). */
    public static function entfernen(string $id): void
    {
        $meta = Presentation::getMeta($id);
        $key = is_array($meta) && is_array($meta['ff'] ?? null) ? (string)($meta['ff']['key'] ?? '') : '';
        if (Presentation::exists($id)) {
            Presentation::delete($id);
        }
        if (preg_match('/^[ris][a-f0-9]{40}\z/', $key) === 1) {
            @unlink(self::path($key));
        }
    }

    // --- Aufräumen (Hub-Takt) ---

    /** Arbeitskopien, die seit `$days` Tagen niemand geöffnet hat, entfernen (Ungespeichertes erst nach der doppelten Zeit). */
    public static function cleanup(int $days = 14): array
    {
        $removed = 0;
        $kept = 0;
        $defaultRef = Presentation::defaultTemplateRef();
        foreach (glob(self::dir() . '/*.json') ?: [] as $f) {
            $w = Storage::read($f, null);
            if (!is_array($w)) {
                continue;
            }
            $id = (string)($w['id'] ?? '');
            $age = time() - (int)($w['openedAt'] ?? 0);
            if ($defaultRef !== '' && (string)($w['ref'] ?? '') === $defaultRef) {
                $kept++;   // 4.45.0: die Arbeitskopie der Standardvorlage bleibt (sonst fände die Seite sie nicht mehr)
                continue;
            }
            $dirty = Presentation::exists($id) && ($w['source'] ?? '') === 'cfs' && self::signature($id) !== (string)($w['sig'] ?? '');
            if ($age < $days * 86400 || ($dirty && $age < 2 * $days * 86400)) {
                $kept++;
                continue;
            }
            $lock = self::lock((string)$w['key']);
            try {
                if (Presentation::exists($id)) {
                    Presentation::delete($id);
                }
                @unlink($f);
                $removed++;
            } finally {
                self::unlock($lock);
            }
        }
        foreach (glob(DATA_PATH . '/cache/ff/*') ?: [] as $t) {
            if (is_file($t) && time() - (int)@filemtime($t) > 86400) {
                @unlink($t);
            }
        }
        return ['removed' => $removed, 'kept' => $kept];
    }

    /** @return resource|null */
    private static function lock(string $key)
    {
        $fp = @fopen(self::dir() . '/' . preg_replace('/[^a-z0-9]/', '', $key) . '.lock', 'c');
        if ($fp !== false) {
            flock($fp, LOCK_EX);
            return $fp;
        }
        return null;
    }

    /** @param resource|null $fp */
    private static function unlock($fp): void
    {
        if (is_resource($fp)) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
