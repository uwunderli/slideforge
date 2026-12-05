<?php
declare(strict_types=1);

/**
 * Dateien in FileForge für die Oberfläche (Startseite und Editor). POST JSON mit csrf_token; GET nur zum Lesen.
 *
 *   GET  ?action=home                                  → {recent:[…], forme:[…], templateDir:{ref,label}|null}
 *   GET  ?action=templates                             → {items:[{name, ref}]}  .cfs im Vorlagen-Ordner der Person
 *   POST {action:open, ref|share}                      → {ok, id}; error gone = FileForge meldet weg (Eintrag vorgemerkt, beim 2. Befund ≥ 10 min später entfernt)
 *   home: «Zuletzt geöffnet» ohne Dateien, die FileForge eindeutig nicht mehr kennt (gleichzeitig geprüft, ≤ 3 s, 4.4.1)
 *   POST {action:create, dir, name, template?}         → {ok, id}           neue .cfs im Ordner (dir = ff-Verweis eines Ordners)
 *   POST {action:save, id}                             → {ok, saved, error?} error: changed | read_only | need_copy | …
 *   POST {action:save_copy, id, dir, name[, ueberschreiben:1]}      → {ok, name}
 *   POST {action:save_copy_only, id, dir, name[, ueberschreiben:1]} → {ok, name}  «Kopie speichern»: neue Datei, Arbeitskopie bleibt (4.4.2)
 *     `ueberschreiben` (4.28.0, Hub 2.46.0 «Speichern unter» mit Rückfrage): eine bestehende Datei dieses Namens im Ordner ersetzen;
 *     ohne bleibt es wie bisher (belegt → «Name (1).cfs»). Das Schreibrecht prüft FileForge.
 *   POST {action:save_template, id, name}              → {ok, name}         Kopie in den Vorlagen-Ordner der Person
 *   POST {action:status, id}                           → {ok, status}
 *   POST {action:template_dir, ref, label}             → {ok}               Vorlagen-Ordner der Person ('' = keiner)
 *   GET  ?action=template_items[&force=1]              → {items:[{id,ref,name,title,kind,readOnly}]}  Dateien des Vorlagen-Ordners (Arbeitskopien), kind set|template
 *   POST {action:template_assign, ref, kind, name}     → {ok}               Zuordnung je Datei: kind set|template|off, Anzeigename (4.36.0)
 *   POST {action:template_plan}                        → {ok, items:[{id,title,kind,target,effect}]}   Vorschau «In Vorlagen-Ordner übernehmen»; effect neu|ueberschreibt|schon
 *   POST {action:template_migrate, ids:[…]}            → {ok, results:[{id,title,target,effect,status,error}]}   SlideForge-Stand gewinnt; Überschriebenes vorher nach _vorher/; nichts wird gelöscht
 *   POST {action:forget, ref|share}                    → {ok}               aus «Zuletzt geöffnet» nehmen
 * Das Recht an jeder Datei prüft FileForge als die angemeldete Person.
 */
require __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$out = static function (array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (!Auth::isLoggedIn() || ($me = Auth::currentUser()) === null) {
    $out(['ok' => false, 'error' => 'login'], 401);
}
$person = (string)$me['id'];
$messages = [
    'changed' => 'Die Datei wurde inzwischen in FileForge geändert. Speichere deine Fassung mit «Speichern unter …».',
    'read_only' => 'Du darfst diese Datei nur lesen. Speichere deine Fassung mit «Speichern unter …».',
    'no_access' => 'Kein Zugriff auf diese Datei oder diesen Ordner.',
    'gone' => 'Die Datei gibt es in FileForge nicht mehr (gelöscht, verschoben oder kein Zugriff mehr). Sie ist aus «Zuletzt geöffnet» entfernt.',
    'gone_marked' => 'FileForge erreicht die Datei nicht (gelöscht, verschoben, kein Zugriff oder eine Störung). Sie bleibt vorerst in «Zuletzt geöffnet» und fällt weg, wenn sie in zehn Minuten noch immer nicht erreichbar ist.',
    'need_copy' => 'Wähle einen Ordner für die neue Datei.',
    'exists' => 'Im Ordner gibt es schon eine Datei mit diesem Namen. Wähle einen anderen Namen.',
    'resting' => 'Die Freigabe ruht.',
    'quota' => 'Der Speicherplatz in der Ablage ist voll.',
    'too_large' => 'Die Datei ist zu gross.',
    'busy' => 'FileForge ist gerade beschäftigt. Bitte gleich nochmals versuchen.',
    'not_cfs' => 'Die Datei ist keine gültige Präsentation.',
    'cfs_too_new' => 'Die Datei stammt aus einer neueren FolienSchmiede.',
    'ppt_unsupported' => 'Alte PowerPoint-Dateien (.ppt) gehen nicht. Bitte als .pptx speichern.',
    'import_failed' => 'Die Datei liess sich nicht übernehmen.',
    'bad_type' => 'Diese Datei kann die FolienSchmiede nicht öffnen.',
    'empty' => 'Nicht gespeichert: Die Präsentation hat keine Folien. Die Datei in FileForge bleibt unverändert.',
    'cft_invalid' => 'Die Datei ist keine gültige .cft-Datei von StudyForge.',
    'cft_version' => 'Diese .cft-Datei ist neuer als diese FolienSchmiede versteht. Bitte die FolienSchmiede aktualisieren.',
    'cft_no_slides' => 'In dieser .cft-Datei sind keine Folien markiert. Markiere in StudyForge zuerst Folien.',
    'peer_not_supported' => 'Dateien eines verbundenen Hubs kann die FolienSchmiede hier noch nicht öffnen.',
    'no_template_dir' => 'Lege zuerst in den Einstellungen einen Ordner für Vorlagen fest.',
];
/**
 * 4.20.4: Meldung genau machen statt pauschal «FileForge ist nicht erreichbar» (Biel 30.11.: Speichern mit vielen Videos).
 * Grösse und Dauer kommen vom letzten Hochladen (FfFile::$letztesHochladen), sofern es eines gab.
 */
$meldung = static function (string $error) use ($messages): string {
    if (str_starts_with($error, 'ff.err.')) {   // 4.38.2: FileForge-Codes beim Öffnen/Anlegen in (auch verbundenen) Ordnern, nie roh anzeigen
        $t = t($error);
        return $t !== $error ? $t : t('ff.err.generic');
    }
    if (isset($messages[$error])) {
        return $messages[$error];
    }
    if ($error === 'paket_zu_gross') {   // 4.20.5: vorab gerechnet, nicht hochgeladen
        $z = Workspace::$zuGross;
        $mbf = static fn(int $b): string => number_format($b / 1048576, 0, '.', '\'') . ' MB';
        $top = array_map(static fn(array $m): string => $m['name'] . ' ' . $mbf((int)$m['bytes'])
            . ($m['folien'] !== [] ? ' (Folie ' . implode(', ', $m['folien']) . ')' : ' (auf keiner Folie)'), $z['top'] ?? []);
        return 'Nicht gespeichert: Die Präsentation wäre ' . $mbf((int)($z['bytes'] ?? 0)) . ' gross, der Server nimmt höchstens '
            . $mbf((int)($z['grenze'] ?? 0)) . '. Am meisten machen aus: ' . implode(', ', $top) . '. Medien › Übersicht › «Aufräumen» '
            . 'löscht Unbenutztes und verkleinert Videos aus der Medienverwaltung; andere grosse Videos zuerst in die Medienverwaltung legen.';
    }
    $u = FfFile::$letztesHochladen;
    $mb = $u !== [] ? number_format($u['size'] / 1048576, 0, '.', '\'') . ' MB' : '';
    $s = $u !== [] ? (string)max(1, (int)round($u['ms'] / 1000)) . ' s' : '';
    $wie = $u !== [] ? ' (Datei ' . $mb . ', nach ' . $s . ')' : '';
    if ($error === 'timeout') {
        return 'FileForge hat nicht innert ' . (int)(FfFile::UPLOAD_TIMEOUT / 60) . ' Minuten geantwortet' . $wie . '. Die Präsentation ist vermutlich zu gross für die Verbindung.';
    }
    if ($error === 'unreachable') {
        return 'Die Verbindung zu FileForge brach ohne Antwort ab' . $wie . '.';
    }
    if ($error === 'http_413') {
        return 'Die Präsentation ist zu gross für den Server vor FileForge (HTTP 413' . ($mb !== '' ? ', Datei ' . $mb : '') . ').';
    }
    if (in_array($error, ['hash_mismatch', 'bad_hash', 'read_failed'], true)) {
        return 'Die Datei kam nicht vollständig bei FileForge an' . $wie . '. Vermutlich begrenzt der Server die Grösse eines Hochladens.';
    }
    if (in_array($error, ['no_app_call', 'no_app_key', 'target_unknown_or_denied'], true)) {
        return 'Die Verbindung zu FileForge über den Hub fehlt (' . $error . ').';
    }
    if (in_array($error, ['not_writable', 'not_found', 'file_unreadable'], true)) {
        return 'Die Präsentation liess sich auf dem Server der FolienSchmiede nicht packen (' . $error . ', Speicherplatz?).';
    }
    if (preg_match('/^http_(\d{3})\z/', $error, $m) === 1) {
        return 'FileForge antwortet mit Fehler ' . $m[1] . $wie . '.';
    }
    return 'FileForge meldet einen Fehler (' . ($error !== '' ? $error : 'ohne Angabe') . ')' . $wie . '.';
};
$fail = static function (string $error, int $code = 200) use ($out, $meldung): never {
    $out(['ok' => false, 'error' => $error, 'message' => $meldung($error)], $code);
};
/* 4.20.4: Speichern misslungen → Hub-Log `speichern.fehler` (nur Kennungen und Zahlen), dann die genaue Meldung. */
$speicherFehler = static function (string $aktion, string $id, string $error) use ($fail): never {
    $u = FfFile::$letztesHochladen;
    $erwartet = in_array($error, ['changed', 'read_only', 'need_copy', 'empty', 'exists', 'no_access', 'resting', 'paket_zu_gross'], true);
    HubApp::log('speichern.fehler', ['aktion' => $aktion, 'praesentation' => $id, 'fehler' => $error,
        'status' => (int)($u['status'] ?? 0), 'bytes' => (int)($u['size'] ?? 0), 'ms' => (int)($u['ms'] ?? 0)], $erwartet ? 'warning' : 'error');
    $fail($error);
};

$templateDir = static function () use ($me): ?array {
    $t = is_array($me['sf_template_dir'] ?? null) ? $me['sf_template_dir'] : null;
    return $t !== null && FfFile::parseRef((string)($t['ref'] ?? '')) !== null ? ['ref' => (string)$t['ref'], 'label' => (string)($t['label'] ?? '')] : null;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if (($_GET['action'] ?? '') === 'template_items') {
        if (TemplateStore::dir($person) === null) {
            $fail('no_template_dir');
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // das Auffrischen kann dauern (Laden geänderter Dateien)
        }
        $out(['ok' => true, 'items' => array_map(static fn($m) => ['id' => (string)$m['id'], 'ref' => (string)$m['ff_ref'], 'name' => (string)$m['ff_name'],
            'title' => (string)($m['title'] ?? ''), 'kind' => (string)$m['ff_kind'], 'readOnly' => !empty($m['ff_readonly']),
            'slides' => (int)$m['ff_slides'], 'size' => (int)$m['ff_size'], 'explicit' => !empty($m['ff_explicit']), 'where' => (string)$m['ff_where']], TemplateStore::items($person, !empty($_GET['force'])))]);
    }
    if (($_GET['action'] ?? '') === 'templates') {
        $t = $templateDir();
        if ($t === null) {
            $fail('no_template_dir');
        }
        $l = FfFile::listing($person, $t['ref'], ['cfs']);
        if (!$l['ok']) {
            $fail($l['error'] === 'no_access' ? 'no_access' : 'unreachable');
        }
        $items = array_values(array_filter($l['items'], static fn(array $i): bool => !$i['isDir']));
        $out(['ok' => true, 'items' => array_map(static fn(array $i): array => ['name' => $i['name'], 'ref' => $i['ref']], $items)]);
    }
    if (($_GET['action'] ?? '') !== 'home') {
        $fail('bad_request', 400);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();   // nur lesen; die FileForge-Aufrufe sollen keine anderen Anfragen der Person aufhalten
    }
    $forme = FfFile::forMe($person, ['cfs', 'pptx', 'odp']);
    $out(['ok' => true, 'recent' => Workspace::recentChecked($person, 3000), 'forme' => $forme, 'templateDir' => $templateDir()]);
}

$body = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
$body = is_array($body) ? $body : [];
$token = (string)($body['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
    $out(['ok' => false, 'error' => 'csrf'], 403);
}
$s = static fn(string $k): string => is_string($body[$k] ?? null) ? trim((string)$body[$k]) : '';
$action = $s('action');
$ueberschreiben = static fn(): bool => in_array($body['ueberschreiben'] ?? null, [1, '1', true], true);
@set_time_limit(300);

/** Recht auf die Arbeitskopie (Editor-Aktionen): nur wer sie über FileForge geöffnet hat. */
$needPresentation = static function (bool $write) use ($s, $person, $fail): string {
    $id = $s('id');
    $perm = Presentation::exists($id) ? Workspace::recheck($id, $person) : null;
    if ($perm === null || ($write && !in_array($perm, ['owner', 'edit'], true))) {
        $fail('no_access', 403);
    }
    return $id;
};

/* 4.2: Verwendung der Medien aus der Medien-Bibliothek an MediaForge melden (nach der Antwort, Fehler nur ins Hub-Log). */
$meldeMedien = static function (string $id, string $schluessel = '', string $titel = '') use ($person): void {
    $w = Workspace::forPresentation($id);
    if ($schluessel === '' && $w !== null) {
        $schluessel = (string)$w['ref'] !== '' ? (string)$w['ref'] : ((string)$w['share'] !== '' ? 'ff-share:' . (string)$w['share'] : '');
    }
    if ($titel === '') {
        $titel = (string)(Presentation::getMeta($id)['title'] ?? '');
    }
    MfMedium::meldeVerwendung($id, $person, $schluessel, $titel);
};

switch ($action) {
    case 'open':
        if ($s('ref') !== '' && preg_match('/\.cft\z/i', (string)(FfFile::parseRef($s('ref'))['path'] ?? '')) === 1) {
            // .cft (StudyForge): in eine Präsentation (.cfs) im selben Ordner umwandeln (derselbe Importcode wie der Haken) und diese öffnen
            $c = CftFile::convert($person, $s('ref'));
            if (empty($c['ok'])) {
                error_log('SlideForge: .cft nicht geöffnet (' . $c['error'] . (($c['hint'] ?? '') !== '' ? ': ' . $c['hint'] : '') . ')');
                $fail(in_array($c['error'], ['cft_invalid', 'cft_version', 'cft_no_slides', 'peer_not_supported'], true) ? $c['error'] : 'ff.err.' . $c['error']);
            }
            $r = Workspace::open($person, (string)$c['ref'], '');   // auch ein Verweis in einem verbundenen Hub; scheitert stat/read, lesbare Meldung
            // Warnungen als kurze Hinweise (Text statt Anzahl), höchstens fünf
            $hinweise = [];
            foreach (array_slice((array)($c['warnings'] ?? []), 0, 5) as $wn) {
                $wc = (string)($wn['code'] ?? '');
                $wt = t('ff.warn.' . $wc, ['n' => (string)($wn['n'] ?? ''), 'layout' => mb_substr((string)($wn['layout'] ?? ''), 0, 80), 'text' => mb_substr((string)($wn['text'] ?? ''), 0, 200), 'hint' => (string)($wn['hint'] ?? ''), 'fallback' => mb_substr((string)($wn['fallback'] ?? ''), 0, 80)]);
                $hinweise[] = $wt !== 'ff.warn.' . $wc ? $wt : t('ff.warn.generic', ['code' => preg_replace('/[^a-z0-9_]/i', '', $wc)]);
            }
            $r['ok'] ? $out(['ok' => true, 'id' => $r['id'], 'readOnly' => !empty($r['readOnly']), 'warnings' => count($c['warnings'] ?? []), 'hinweise' => $hinweise]) : $fail('ff.err.' . $r['error']);
        }
        $r = Workspace::open($person, $s('ref'), $s('share'));
        if (!$r['ok'] && $r['error'] === 'gone' && !Workspace::markRecentGone($person, $s('ref'), $s('share'))) {
            $out(['ok' => false, 'error' => 'gone', 'message' => $messages['gone_marked']]);   // 4.9.2: nur vorgemerkt
        }
        $r['ok'] ? $out(['ok' => true, 'id' => $r['id'], 'readOnly' => !empty($r['readOnly'])]) : $fail($r['error']);

    case 'create':
        $tpl = $s('template');
        $r = Workspace::createNew($person, $s('dir'), $s('name'), FfFile::parseRef($tpl) !== null ? $tpl : '');
        if ($r['ok']) {
            $meldeMedien((string)$r['id']);
        }
        $r['ok'] ? $out(['ok' => true, 'id' => $r['id']]) : $fail($r['error']);

    case 'save':
        $id = $needPresentation(true);
        $r = Workspace::save($id, $person);
        if ($r['ok'] && !empty($r['saved'])) {
            $meldeMedien($id);
        }
        $r['ok'] ? $out(['ok' => true, 'saved' => !empty($r['saved']), 'status' => Workspace::status($id, $person)]) : $speicherFehler('save', $id, (string)$r['error']);

    case 'save_copy':
        $id = $needPresentation(false);
        $r = Workspace::saveCopy($id, $person, $s('dir'), $s('name'), $ueberschreiben());
        if ($r['ok']) {
            $meldeMedien($id);
        }
        $r['ok'] ? $out(['ok' => true, 'name' => $r['name'], 'status' => Workspace::status($id, $person)]) : $speicherFehler('save_copy', $id, (string)$r['error']);

    case 'save_copy_only':
        $id = $needPresentation(false);
        $r = Workspace::saveCopyOnly($id, $person, $s('dir'), $s('name'), $ueberschreiben());
        if ($r['ok']) {
            $meldeMedien($id, (string)$r['ref'], (string)preg_replace('/\.cfs\z/i', '', (string)$r['name']));
        }
        $r['ok'] ? $out(['ok' => true, 'name' => $r['name']]) : $speicherFehler('save_copy_only', $id, (string)$r['error']);

    case 'save_template':
        $id = $needPresentation(false);
        $t = $templateDir();
        if ($t === null) {
            $fail('no_template_dir');
        }
        $tmp = DATA_PATH . '/cache/ff/' . bin2hex(random_bytes(10)) . '.cfs';
        @mkdir(dirname($tmp), 0770, true);
        $p = CfsFile::pack($id, $tmp, null);
        $loc = FfFile::parseRef($t['ref']);
        $c = $p['ok'] && $loc !== null ? FfFile::create($person, $loc['repo'], $loc['path'], (string)preg_replace('/\.cfs\z/i', '', $s('name') !== '' ? $s('name') : 'Vorlage') . '.cfs', $tmp) : ['ok' => false, 'error' => $p['error'] ?: 'bad_request'];
        @unlink($tmp);
        TemplateStore::invalidate($person);
        if (!empty($c['ok']) && (string)($c['ref'] ?? '') !== '') {
            $meldeMedien($id, (string)$c['ref'], (string)preg_replace('/\.cfs\z/i', '', (string)$c['name']));
        }
        !empty($c['ok']) ? $out(['ok' => true, 'name' => $c['name']]) : $speicherFehler('save_template', $id, (string)$c['error']);

    case 'status':
        $id = $needPresentation(false);
        $out(['ok' => true, 'status' => Workspace::status($id, $person)]);

    case 'template_dir':
        $ref = $s('ref');
        $loc = $ref === '' ? null : FfFile::parseRef($ref);
        if ($ref !== '' && ($loc === null || !$loc['dir'])) {
            $fail('bad_request', 400);
        }
        $label = mb_substr($s('label'), 0, 300);
        Storage::update(USERS_FILE, static function ($users) use ($person, $ref, $label) {
            foreach ($users as &$u) {
                if ((string)($u['id'] ?? '') === $person) {
                    if ($ref === '') {
                        unset($u['sf_template_dir']);
                    } else {
                        $u['sf_template_dir'] = ['ref' => $ref, 'label' => $label];
                    }
                }
            }
            unset($u);
            return $users;
        }, []);
        TemplateStore::invalidate($person);
        $out(['ok' => true]);

    case 'template_assign':
        TemplateStore::assign($person, $s('ref'), $s('kind'), $s('name')) ? $out(['ok' => true]) : $fail('bad_request', 400);

    case 'template_plan':
        $r = TemplateStore::plan($person);
        !empty($r['ok']) ? $out(['ok' => true, 'items' => $r['items']]) : $fail((string)$r['error']);

    case 'template_migrate':
        $ids = array_values(array_filter(array_map('strval', is_array($body['ids'] ?? null) ? $body['ids'] : []), static fn($i) => preg_match('/^[a-f0-9]{1,64}\z/', $i) === 1));
        $r = TemplateStore::migrate($person, $ids);
        if (!empty($r['ok'])) {
            $errText = static function (string $code): string {
                $k = 'ff.tpl_err.' . $code;
                $t = t($k);
                return $t !== $k ? $t : t('ff.tpl_err.unknown', ['code' => $code]);
            };
            $out(['ok' => true, 'results' => array_map(static function (array $row) use ($errText): array {
                $e = (string)$row['error'];
                $row['message'] = $e === '' ? '' : (str_starts_with($e, 'backup_') ? t('ff.tpl_err.backup', ['grund' => $errText(substr($e, 7))]) : $errText($e));
                return $row;
            }, $r['results'])]);
        }
        $fail((string)($r['error'] ?? 'unreachable'));

    case 'forget':
        Workspace::forgetRecent($person, $s('ref'), $s('share'));
        $out(['ok' => true]);
}
$fail('bad_request', 400);
