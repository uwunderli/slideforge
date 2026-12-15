<?php
declare(strict_types=1);

/**
 * Vorlagen-Ordner in FileForge als Quelle der Wahrheit (4.36.0, Urs 5.12.2026: «Die Vorlagen im SlideForge werden die Master … anschliessend
 * wird eine Änderung immer im FF gespeichert. Hier ist nur die Zuweisung, was was ist.»).
 *
 * Hat die Person einen Vorlagen-Ordner gewählt (Einstellung `sf_template_dir`), gilt:
 *  - Folien-Sets liegen als .cfs im Unterordner `Folien-Sets/` (Datei = Set, jede Folie = Layout), Einzelvorlagen als .cfs im Ordner selbst.
 *  - Jede Datei hat im SlideForge-Speicher eine Arbeitskopie (Workspace, wie jede in FileForge geöffnete .cfs): dieselbe Präsentation, die der
 *    Editor und alle Listen (`Presentation::listTemplatesForUser`, `LayoutSet::listForUser`) benutzen. Geladen wird nur bei geänderter Datei
 *    (oid), gespeichert wird über den üblichen Weg zurück nach FileForge (Rechte der Person prüft FileForge).
 *  - Die Art (Folien-Set/Einzelvorlage) folgt dem Inhalt (mehr als eine Folie oder Unterordner `Folien-Sets` = Set); eine Datei im Ordner ist immer eine
 *    Vorlage (4.43.0: kein «aus», keine Zuordnung der Art). Nur der Anzeigename je Datei steht in `data/tplstore/<person>.json`.
 *  - Übernahme SlideForge → FileForge (`plan`/`migrate`): seit 4.43.0 ohne eigene Oberfläche; aufgerufen nur von `$toFolder` in `public/templates.php` für neue und duplizierte Vorlagen (nur Effekt «neu», nie überschreibend). Bestehende lokale Vorlagen werden nicht mehr übernommen (offen). Der SlideForge-Stand gewinnt, überschriebene Dateien
 *    werden vorher in `_vorher/` gesichert. Es wird nichts gelöscht.
 * Ohne gewählten Ordner bleibt alles wie bisher.
 */
final class TemplateStore
{
    public const SETS_DIR = 'Folien-Sets';
    public const BACKUP_DIR = '_vorher';
    private const TTL = 60;
    private const MAX_FILES = 40;

    /** @return array{ref:string,label:string}|null */
    public static function dir(string $person): ?array
    {
        $u = Auth::findById($person);
        $t = is_array($u['sf_template_dir'] ?? null) ? $u['sf_template_dir'] : null;
        return $t !== null && ($loc = FfFile::parseRef((string)($t['ref'] ?? ''))) !== null && $loc['dir']
            ? ['ref' => (string)$t['ref'], 'label' => (string)($t['label'] ?? '')] : null;
    }

    private static function stateFile(string $person): string
    {
        return DATA_PATH . '/tplstore/' . sha1($person) . '.json';
    }

    /** @return array{cache:array{at:int,items:list<array<string,mixed>>},migrated:array<string,string>,assign:array<string,array<string,string>>} */
    private static function state(string $person): array
    {
        $s = Storage::read(self::stateFile($person), []);
        $s = is_array($s) ? $s : [];
        return ['cache' => is_array($s['cache'] ?? null) ? $s['cache'] + ['at' => 0, 'items' => []] : ['at' => 0, 'items' => []],
            'migrated' => is_array($s['migrated'] ?? null) ? $s['migrated'] : [],
            'assign' => is_array($s['assign'] ?? null) ? $s['assign'] : []];
    }

    private static function update(string $person, callable $fn): void
    {
        $dir = dirname(self::stateFile($person));
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        Storage::update(self::stateFile($person), static function ($s) use ($fn) {
            $s = is_array($s) ? $s : [];
            return $fn($s);
        }, []);
    }

    public static function invalidate(string $person): void
    {
        self::update($person, static function (array $s): array {
            $s['cache'] = ['at' => 0, 'items' => $s['cache']['items'] ?? []];
            return $s;
        });
    }

    /** Lokale Präsentation-Ids, die schon im Ordner liegen (dann gilt nur noch die Datei). @return array<string,string> id => ref */
    public static function migrated(string $person): array
    {
        return self::state($person)['migrated'];
    }

    /** Alle übernommenen lokalen Vorlagen über alle Personen (data/tplstore/*.json), nur lesend. @return array<string,string> id => ref */
    public static function migratedAll(): array
    {
        $out = [];
        foreach (glob(DATA_PATH . '/tplstore/*.json') ?: [] as $f) {
            $s = Storage::read($f, []);
            foreach (is_array($s['migrated'] ?? null) ? $s['migrated'] : [] as $id => $ref) {
                if (is_string($ref) && $ref !== '') {
                    $out[(string)$id] = $ref;
                }
            }
        }
        return $out;
    }

    /** Anzeigename je Datei setzen (leer = Dateiname). */
    public static function rename(string $person, string $ref, string $name): bool
    {
        $loc = FfFile::parseRef($ref);
        $d = self::dir($person);
        $root = $d !== null ? FfFile::parseRef($d['ref']) : null;
        // nur Dateien im gewählten Vorlagen-Ordner (auch Unterordner), höchstens 500 Namen
        if ($loc === null || $loc['dir'] || $root === null || $loc['repo'] !== $root['repo'] || !str_starts_with($loc['path'], $root['path'])
            || count(self::state($person)['assign']) >= 500 && !isset(self::state($person)['assign'][$ref])) {
            return false;
        }
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]/', '', $name)), 0, 200);
        self::update($person, static function (array $s) use ($ref, $name): array {
            $s['assign'][$ref] = ['name' => $name];
            $s['cache']['at'] = 0;
            return $s;
        });
        return true;
    }

    /** Nach dem Löschen der Datei in FileForge: Anzeigename vergessen, Liste neu aufbauen. */
    public static function forget(string $person, string $ref): void
    {
        self::update($person, static function (array $s) use ($ref): array {
            unset($s['assign'][$ref]);
            $s['cache']['at'] = 0;
            $s['cache']['items'] = array_values(array_filter((array)($s['cache']['items'] ?? []), static fn($i) => (string)($i['ref'] ?? '') !== $ref));
            return $s;
        });
    }

    private static function stem(string $name): string
    {
        return (string)preg_replace('/\.cfs\z/i', '', $name);
    }

    /** Verzeichnis eines Unterordners im Vorlagen-Ordner. */
    private static function sub(string $dirRef, string $sub): string
    {
        return rtrim($dirRef, '/') . '/' . $sub . '/';
    }

    /**
     * Dateien des Vorlagen-Ordners als lokale Arbeitskopien (Metadaten wie `Presentation::getMeta`, dazu `ff_ref`, `ff_kind`, `ff_readonly`;
     * `owner_id` ist die Person, damit die Oberflächen sie als eigene zeigen). Höchstens alle 60 s Rückfrage bei FileForge.
     * @return list<array<string,mixed>>
     */
    public static function items(string $person, bool $force = false): array
    {
        $d = self::dir($person);
        if ($d === null) {
            return [];
        }
        $st = self::state($person);
        $lock = null;
        if ($force || (int)$st['cache']['at'] < time() - self::TTL) {
            // Nur eine Auffrischung zur Zeit je Person (Seite und Liste fragen oft gleichzeitig): wer die Sperre nicht bekommt, nimmt den letzten Stand
            @mkdir(dirname(self::stateFile($person)), 0770, true);
            $lock = @fopen(self::stateFile($person) . '.lock', 'c');
            if ($lock !== false && $lock !== null && !flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);
                $lock = false;
            }
        }
        if ($lock !== false && $lock !== null) {
            $t0 = microtime(true);
            $files = [];
            $failed = false;
            foreach ([['template', $d['ref']], ['set', self::sub($d['ref'], self::SETS_DIR)]] as [$kindDir, $dirRef]) {
                $l = FfFile::listing($person, $dirRef, ['cfs']);
                if (!$l['ok']) {
                    if ($kindDir === 'template') {
                        $failed = true;   // Ordner nicht lesbar: alten Stand behalten
                        break;
                    }
                    continue;   // Unterordner `Folien-Sets` gibt es (noch) nicht
                }
                foreach ($l['items'] as $it) {
                    if (!$it['isDir'] && preg_match('/\.cfs\z/i', $it['name']) === 1) {
                        $files[] = ['ref' => $it['ref'], 'name' => $it['name'], 'kind' => $kindDir];
                    }
                }
            }
            if (!$failed) {
                // Dieselbe Datei in Wurzel und in `Folien-Sets/` (Übernahme schreibt Sets dorthin, ältere Stände blieben in der Wurzel): nur die im
                // Unterordner zählt, jeder Name erscheint einmal (nichts wird gelöscht).
                $inSets = [];
                foreach ($files as $f) {
                    if ($f['kind'] === 'set') {
                        $inSets[mb_strtolower($f['name'])] = true;
                    }
                }
                $files = array_values(array_filter($files, static fn($f) => $f['kind'] === 'set' || !isset($inSets[mb_strtolower($f['name'])])));
                $items = [];
                $partial = false;   // etwas ging schief oder blieb liegen: der alte Stand dieser Dateien bleibt, bald erneut versuchen
                $oldBy = [];
                foreach ($st['cache']['items'] as $old) {
                    if (Presentation::exists((string)($old['id'] ?? ''))) {
                        $oldBy[(string)($old['ref'] ?? '')] = $old;
                    }
                }
                foreach (array_slice($files, 0, self::MAX_FILES) as $f) {
                    $kind = $f['kind'];
                    $title = (string)(($st['assign'][$f['ref']]['name'] ?? '') ?: self::stem($f['name']));
                    if (microtime(true) - $t0 > 25) {
                        $partial = true;
                        if (isset($oldBy[$f['ref']])) {
                            $items[] = ['kind' => $kind, 'title' => $title] + $oldBy[$f['ref']];
                        }
                        continue;
                    }
                    try {
                        $r = Workspace::open($person, $f['ref'], '');
                        if (empty($r['ok'])) {
                            $partial = true;
                            if (isset($oldBy[$f['ref']])) {   // FileForge gerade nicht erreichbar: bisherigen Stand der Datei behalten
                                $items[] = ['kind' => $kind, 'title' => $title] + $oldBy[$f['ref']];
                            }
                            continue;
                        }
                        Workspace::forgetRecent($person, $f['ref'], '');   // Vorlagen gehören nicht in «Zuletzt geöffnet»
                        $id = (string)$r['id'];
                        $meta = Presentation::getMeta($id) ?? [];
                        // Folienzahl, Grösse: nur Zusatzangaben; ein Fehler dabei wirft die Datei nicht aus der Liste («?» Folien, Einzelvorlage)
                        $nSlides = -1;
                        $size = 0;
                        $oid = '';
                        try {
                            $nSlides = count((array)(Presentation::getSlides($id)['slides'] ?? []));
                            $oid = (string)(Workspace::forPresentation($id)['oid'] ?? '');
                            $old = $oldBy[$f['ref']] ?? [];
                            $size = ($oid !== '' && ($old['oid'] ?? '') === $oid) ? (int)($old['size'] ?? 0) : 0;   // nur bei geänderter oid nachfragen
                            if ($size === 0) {
                                $size = (int)(FfFile::stat($person, $f['ref'], '')['size'] ?? 0);
                            }
                        } catch (Throwable $e) {
                            error_log('SlideForge: Vorlage ' . $f['name'] . ': Folienzahl/Grösse nicht ermittelt (' . $e->getMessage() . ')');
                        }
                        if ($f['kind'] === 'template') {
                            $kind = $nSlides > 1 ? 'set' : 'template';   // aus dem Inhalt: mehr als eine Folie = Folien-Set, sonst Einzelvorlage (Unterordner «Folien-Sets» bleibt Set)
                        }
                        // Die Arbeitskopie gehört allen Personen mit Zugriff auf die Datei: nur die nötigen Kennzeichen, nur bei Abweichung, nie den Titel
                        // (Anzeigename ist je Person und wird nur in der Liste eingesetzt).
                        $want = ['is_template' => true, 'is_layout_set' => $kind === 'set', 'template_shared' => false];
                        foreach ($want as $k => $v) {
                            if (($meta[$k] ?? null) !== $v) {
                                Presentation::updateMeta($id, $want);
                                break;
                            }
                        }
                        $items[] = ['id' => $id, 'ref' => $f['ref'], 'name' => $f['name'], 'title' => $title, 'kind' => $kind, 'readOnly' => !empty($r['readOnly']),
                            'slides' => $nSlides, 'size' => $size, 'oid' => $oid, 'where' => $f['kind']];
                    } catch (Throwable $e) {   // eine Datei darf die Liste nicht leeren
                        $partial = true;
                        error_log('SlideForge: Vorlage ' . $f['name'] . ' nicht gelesen (' . $e->getMessage() . ')');
                        if (isset($oldBy[$f['ref']])) {
                            $items[] = ['kind' => $kind, 'title' => $title] + $oldBy[$f['ref']];
                        }
                    }
                }
                $at = $partial ? time() - self::TTL + 15 : time();   // bei Teilstand in 15 s erneut versuchen
                self::update($person, static function (array $s) use ($items, $at): array {
                    $s['cache'] = ['at' => $at, 'items' => $items];
                    return $s;
                });
                $st['cache'] = ['at' => $at, 'items' => $items];
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $out = [];
        foreach ($st['cache']['items'] as $it) {
            $meta = Presentation::getMeta((string)($it['id'] ?? ''));
            if ($meta === null) {
                continue;
            }
            $meta['owner_id'] = $person;
            $meta['title'] = (string)(($it['title'] ?? '') !== '' ? $it['title'] : self::stem((string)($it['name'] ?? $meta['title'] ?? '')));
            $meta['ff_ref'] = (string)$it['ref'];
            $meta['ff_kind'] = (string)$it['kind'];
            $meta['ff_readonly'] = !empty($it['readOnly']);
            $meta['ff_name'] = (string)($it['name'] ?? '');
            $meta['ff_slides'] = (int)($it['slides'] ?? -1);
            $meta['ff_size'] = (int)($it['size'] ?? 0);
            $meta['ff_where'] = (string)($it['where'] ?? '');
            $out[] = $meta;
        }
        return $out;
    }

    /**
     * Vorschau der Übernahme SlideForge → Vorlagen-Ordner: je eigener Folien-Set/Einzelvorlage Ziel und Wirkung.
     * Wirkung: `neu`, `ueberschreibt` (Datei gleichen Namens liegt im Ordner, wird vorher in `_vorher/` gesichert), `schon` (schon übernommen).
     * @return array{ok:bool,error?:string,items?:list<array<string,string>>}
     */
    public static function plan(string $person): array
    {
        $d = self::dir($person);
        if ($d === null) {
            return ['ok' => false, 'error' => 'no_template_dir'];
        }
        $have = [];   // 'set|name' bzw. 'template|name' (klein) → vorhanden
        foreach ([['template', $d['ref']], ['set', self::sub($d['ref'], self::SETS_DIR)]] as [$kindDir, $dirRef]) {
            $l = FfFile::listing($person, $dirRef, ['cfs']);
            if ($l['ok']) {
                foreach ($l['items'] as $it) {
                    if (!$it['isDir']) {
                        $have[$kindDir . '|' . mb_strtolower($it['name'])] = true;
                    }
                }
            } elseif ($kindDir === 'template') {
                return ['ok' => false, 'error' => $l['error'] !== '' ? $l['error'] : 'unreachable'];
            }
        }
        $mig = self::migrated($person);
        [$mine] = Presentation::listLocalTemplatesForUser($person);
        $items = [];
        foreach ($mine as $m) {
            $set = !empty($m['is_layout_set']);
            $name = self::fileName((string)($m['title'] ?? ''));
            $key = ($set ? 'set' : 'template') . '|' . mb_strtolower($name);
            $effect = isset($mig[$m['id']]) && isset($have[($set ? 'set' : 'template') . '|' . mb_strtolower(basename($mig[$m['id']]))]) ? 'schon' : (isset($have[$key]) ? 'ueberschreibt' : 'neu');
            $items[] = ['id' => (string)$m['id'], 'title' => (string)($m['title'] ?? ''), 'kind' => $set ? 'set' : 'template',
                'target' => ($set ? self::SETS_DIR . '/' : '') . $name, 'effect' => $effect];
        }
        return ['ok' => true, 'items' => $items];
    }

    private static function fileName(string $title): string
    {
        $t = trim(str_replace(['/', '\\'], '-', (string)preg_replace('/[\x00-\x1f\x7f]/', '', $title)));
        $t = (string)preg_replace('/\.(cfs|pptx?|odp)\z/i', '', $t);
        return ($t !== '' ? mb_substr($t, 0, 200) : 'Vorlage') . '.cfs';
    }

    /**
     * Übernahme ausführen (nur gewählte Ids, nur `neu`/`ueberschreibt`). Die lokale Präsentation wird zur Arbeitskopie der Datei; eine
     * vorhandene Datei gleichen Namens wird vorher nach `_vorher/` gesichert und dann ersetzt. Es wird nichts gelöscht.
     * @param list<string> $ids @return array{ok:bool,error?:string,results?:list<array<string,string>>}
     */
    public static function migrate(string $person, array $ids): array
    {
        $p = self::plan($person);
        if (empty($p['ok'])) {
            return $p;
        }
        $d = (array)self::dir($person);
        $root = FfFile::parseRef($d['ref']);
        $results = [];
        foreach ($p['items'] as $it) {
            if (!in_array($it['id'], $ids, true) || $it['effect'] === 'schon') {
                continue;
            }
            $dirRef = $it['kind'] === 'set' ? self::sub($d['ref'], self::SETS_DIR) : rtrim($d['ref'], '/') . '/';
            $loc = FfFile::parseRef($dirRef);
            $row = ['id' => $it['id'], 'title' => $it['title'], 'target' => $it['target'], 'effect' => $it['effect'], 'status' => 'ok', 'error' => ''];
            try {
                if ($loc === null || $root === null) {
                    throw new RuntimeException('bad_request');
                }
                $name = basename($it['target']);
                if ($it['effect'] === 'ueberschreibt') {
                    $b = self::backup($person, $dirRef . $name, $d['ref'], $name);
                    if ($b !== '') {
                        throw new RuntimeException('backup_' . $b);
                    }
                }
                $r = Workspace::alsNeueDatei($it['id'], $person, $loc['repo'], $loc['path'], $name, true, $it['effect'] === 'ueberschreibt' ? $dirRef : '');
                if (empty($r['ok'])) {
                    throw new RuntimeException((string)$r['error']);
                }
                Workspace::forgetRecent($person, (string)$r['ref'], '');
                $ref = (string)$r['ref'];
                self::update($person, static function (array $s) use ($it, $ref): array {
                    $s['migrated'][$it['id']] = $ref;
                    $s['assign'][$ref] = ['name' => $it['title']];
                    return $s;
                });
            } catch (Throwable $e) {
                $row['status'] = 'fehler';
                $row['error'] = preg_match('/^[a-z0-9_]{1,60}\z/i', $e->getMessage()) === 1 ? $e->getMessage() : 'unknown';
            }
            $results[] = $row;
        }
        self::invalidate($person);
        return ['ok' => true, 'results' => $results];
    }

    /** Vorhandene Datei in `<Vorlagen-Ordner>/_vorher/<Name> <Zeit>.cfs` sichern. @return string '' = gesichert, sonst Fehlercode */
    private static function backup(string $person, string $fileRef, string $rootRef, string $name): string
    {
        $tmp = (string)tempnam(sys_get_temp_dir(), 'sf-tpl-');
        try {
            $r = FfFile::read($person, $fileRef, '', $tmp);
            if (empty($r['ok'])) {
                return $r['error'] !== '' ? (string)preg_replace('/[^a-z0-9_]/i', '', $r['error']) : 'read';
            }
            $loc = FfFile::parseRef(self::sub($rootRef, self::BACKUP_DIR));
            if ($loc === null) {
                return 'bad_request';
            }
            $c = FfFile::create($person, $loc['repo'], $loc['path'], self::stem($name) . ' vorher ' . date('Y-m-d His') . '.cfs', $tmp, true);
            return !empty($c['ok']) ? '' : ((string)preg_replace('/[^a-z0-9_]/i', '', $c['error']) ?: 'write');
        } finally {
            @unlink($tmp);
        }
    }
}
