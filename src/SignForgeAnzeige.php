<?php
declare(strict_types=1);

/**
 * Anzeige-Regeln für SignForge (4.55.0, Urs 1.1.2027: «Wann eine Slide präsentiert wird … in der FolienSchmiede definieren»).
 * Gespeichert in der Präsentation selbst (slides.json, geht mit in die .cfs):
 *   je Folie   `anzeige` = {termin?: {quelle:'of'|'ical', kalender, kalenderName | url, muster, auchText, stufen:[{n, einheit, bis, bisN?, bisEinheit?}]}, gruppe?: <id>,
 *                start?, ende?, tage?, jahr_von?, jahr_bis?}   (Zeitfenster wie in SignForge: `HH:MM` täglich oder `JJJJ-MM-TTTHH:MM`, `MM-TT`)
 *   je Datei   `sfGruppen` = [{id, name, modus:'eine'|'mischen'}]   («eine»: je Durchlauf eine zufällige Folie der Gruppe; «mischen»: alle, zufällige Reihenfolge)
 * Eine Folie ohne `anzeige` läuft immer, in der Reihe der Präsentation. SignForge liest das beim Abspielen (Bedingung `termin` wie SgTermin).
 * Der Reiter erscheint nur, wenn SignForge im selben Hub installiert ist (AppCall `hooks/info.php`).
 */
final class SignForgeAnzeige
{
    public const MAX_GRUPPEN = 30;
    public const MAX_STUFEN = 5;
    public const MODI = ['eine', 'mischen'];
    private const HALTEN = 300;
    private const MAX_BIS = ['minuten' => 43200, 'stunden' => 720, 'tage' => 60];

    /** @return array{ok:bool,version:string} ob SignForge im selben Hub antwortet (5 Min. in der Sitzung gemerkt) */
    public static function verfuegbar(string $person): array
    {
        $k = $_SESSION['sf_signforge_da'] ?? null;
        if (is_array($k) && ($k['p'] ?? '') === $person && (int)($k['t'] ?? 0) > time() - self::HALTEN) {
            return ['ok' => (bool)$k['ok'], 'version' => (string)($k['v'] ?? '')];
        }
        $r = class_exists('HubApp') ? HubApp::call('signforge', 'POST', '/hooks/info.php', [], $person, 4) : ['ok' => false];
        $ok = !empty($r['ok']) && is_array($r['json'] ?? null) && !empty($r['json']['ok']);
        $v = $ok ? mb_substr((string)($r['json']['version'] ?? ''), 0, 20) : '';
        $_SESSION['sf_signforge_da'] = ['p' => $person, 'ok' => $ok, 'v' => $v, 't' => time()];
        return ['ok' => $ok, 'version' => $v];
    }

    /** Bedingung «Termin» säubern (gleiche Form wie SignForge SgTermin::saeubern); null = keine Bedingung. @param mixed $t @return ?array<string,mixed> */
    public static function termin($t): ?array
    {
        if (!is_array($t)) {
            return null;
        }
        $q = (string)($t['quelle'] ?? '');
        if ($q === 'of') {
            $kal = (string)($t['kalender'] ?? '');
            if (preg_match('/^[A-Za-z0-9._:@+-]{1,128}\z/', $kal) !== 1) {
                return null;
            }
            $o = ['quelle' => 'of', 'kalender' => $kal, 'kalenderName' => mb_substr(trim((string)($t['kalenderName'] ?? '')), 0, 120)];
        } elseif ($q === 'ical') {
            $u = trim((string)($t['url'] ?? ''));
            if (preg_match('#^https?://[^\s]{3,1000}\z#i', $u) !== 1) {
                return null;
            }
            $o = ['quelle' => 'ical', 'url' => $u];
        } else {
            return null;
        }
        $o['muster'] = mb_substr(trim((string)($t['muster'] ?? '')), 0, 120);
        $o['auchText'] = !empty($t['auchText']);
        $stufen = [];
        foreach (array_slice(array_values(is_array($t['stufen'] ?? null) ? $t['stufen'] : []), 0, self::MAX_STUFEN) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $e = (string)($s['einheit'] ?? 'tage') === 'stunden' ? 'stunden' : 'tage';
            $bis = (string)($s['bis'] ?? 'ende');
            $st = ['n' => max(0, min($e === 'tage' ? 60 : 720, (int)($s['n'] ?? 0))), 'einheit' => $e, 'bis' => $bis === 'beginn' ? 'beginn' : ($bis === 'vor' ? 'vor' : 'ende')];
            if ($st['bis'] === 'vor') {
                $be = (string)($s['bisEinheit'] ?? '');
                $be = $be === 'minuten' || $be === 'stunden' ? $be : 'tage';
                $st['bisN'] = max(1, min(self::MAX_BIS[$be], (int)($s['bisN'] ?? 1)));
                $st['bisEinheit'] = $be;
            }
            $stufen[] = $st;
        }
        $o['stufen'] = $stufen !== [] ? $stufen : [['n' => 1, 'einheit' => 'tage', 'bis' => 'ende']];
        return $o;
    }

    /**
     * Gruppen säubern: {id, name, reihenfolge:'fest'|'zufall', anzahl:int (0 = alle; nur bei «zufall»)}. Alt (bis 4.61): `modus` 'eine' = zufall/1,
     * 'mischen' = zufall/alle; `modus` wird weiter mitgeschrieben (eine = zufall mit 1, sonst mischen), damit ältere Leser nichts verlieren.
     * @param mixed $g @return list<array{id:string,name:string,reihenfolge:string,anzahl:int,modus:string}>
     */
    public static function gruppen($g): array
    {
        $out = [];
        $ids = [];
        foreach (array_slice(array_values(is_array($g) ? $g : []), 0, self::MAX_GRUPPEN) as $x) {
            if (!is_array($x)) {
                continue;
            }
            $id = (string)($x['id'] ?? '');
            if (preg_match('/^[A-Za-z0-9_-]{1,32}\z/', $id) !== 1 || isset($ids[$id])) {
                continue;
            }
            if (isset($x['reihenfolge'])) {
                $rf = (string)$x['reihenfolge'] === 'fest' ? 'fest' : 'zufall';
                $an = $rf === 'zufall' ? max(0, min(500, (int)($x['anzahl'] ?? 1))) : 0;
            } else {
                $rf = 'zufall';   // alt: `modus`
                $an = (string)($x['modus'] ?? 'eine') === 'mischen' ? 0 : 1;
            }
            $name = mb_substr(trim((string)($x['name'] ?? '')), 0, 60);
            $ids[$id] = true;
            $ue = (string)($x['uebergang'] ?? '');   // 4.70.0: Start-Übergang der Gruppe: 'hart' | 'weich' | '' (wie die Playlist)
            $out[] = ['id' => $id, 'name' => $name !== '' ? $name : 'Gruppe', 'reihenfolge' => $rf, 'anzahl' => $an, 'modus' => $rf === 'zufall' && $an === 1 ? 'eine' : 'mischen']
                + (in_array($ue, ['hart', 'weich'], true) ? ['uebergang' => $ue] : []);
        }
        return $out;
    }

    /** @return array{gruppen:list<array<string,string>>} */
    public static function lesen(string $id): array
    {
        $d = Storage::read(Presentation::dir($id) . '/slides.json', ['slides' => []]);
        return ['gruppen' => self::gruppen($d['sfGruppen'] ?? [])];
    }

    /** Uhrzeit `HH:MM` (täglich) oder `JJJJ-MM-TTTHH:MM`; '' = leer, null = ungültig (wie SignForge SgCore::zeit). @param mixed $v */
    private static function zeit($v): ?string
    {
        $s = trim((string)$v);
        if ($s === '') {
            return '';
        }
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d\z/', $s) === 1) {
            return $s;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $s) !== 1) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $s);
        return $d !== false && $d->format('Y-m-d\TH:i') === $s ? $s : null;
    }

    /** Tag im Jahr `MM-TT` (29.02. erlaubt); '' = leer, null = ungültig. @param mixed $v */
    private static function jahrTag($v): ?string
    {
        $s = trim((string)$v);
        if ($s === '') {
            return '';
        }
        return preg_match('/^(\d{2})-(\d{2})\z/', $s, $m) === 1 && checkdate((int)$m[1], (int)$m[2], 2024) ? $s : null;
    }

    /**
     * Zeitfenster einer Folie säubern und prüfen (gleiche Felder und Regeln wie SignForge): start, ende, tage (ISO 1–7), jahr_von/jahr_bis.
     * @param array<string,mixed> $in @return array{0:array<string,mixed>,1:string} [gesäubert, Fehlercode oder '']
     */
    public static function fenster(array $in): array
    {
        $out = [];
        $z = [];
        foreach (['start', 'ende'] as $k) {
            $v = self::zeit($in[$k] ?? '');
            if ($v === null) {
                return [[], 'ungueltig'];
            }
            $z[$k] = $v;
            if ($v !== '') {
                $out[$k] = $v;
            }
        }
        if ($z['start'] !== '' && $z['ende'] !== '') {
            $tz = static fn(string $x): bool => strlen($x) === 5;
            if ($tz($z['start']) !== $tz($z['ende'])) {
                return [[], 'zeit_mischform'];
            }
            if ($tz($z['start']) ? $z['start'] === $z['ende'] : strcmp($z['ende'], $z['start']) <= 0) {
                return [[], $tz($z['start']) ? 'zeit_gleich' : 'ende_vor_start'];
            }
        }
        $jv = self::jahrTag($in['jahr_von'] ?? '');
        $jb = self::jahrTag($in['jahr_bis'] ?? '');
        if ($jv === null || $jb === null) {
            return [[], 'jahr_ungueltig'];
        }
        if (($jv === '') !== ($jb === '')) {
            return [[], 'jahr_unvollstaendig'];
        }
        if ($jv !== '') {
            $out['jahr_von'] = $jv;
            $out['jahr_bis'] = $jb;
        }
        $tage = [];
        foreach (is_array($in['tage'] ?? null) ? $in['tage'] : [] as $t) {
            if (!(is_int($t) || (is_string($t) && preg_match('/^[1-7]\z/', $t) === 1)) || (int)$t < 1 || (int)$t > 7) {
                return [[], 'tage_ungueltig'];
            }
            $tage[(int)$t] = (int)$t;
        }
        ksort($tage);
        if ($tage !== [] && count($tage) < 7) {
            $out['tage'] = array_values($tage);
        }
        return [$out, ''];
    }

    /**
     * Regeln einer Folie setzen (`anzeige`: termin, gruppe, Zeitfenster); leer = Regeln entfernen. Rückgabe wie Storage::update oder
     * ['fehler' => code] bei ungültigem Zeitfenster. @param array<string,mixed> $anzeige
     */
    public static function folieSetzen(string $id, string $slideId, int $index, array $anzeige): array
    {
        [$fenster, $fehler] = self::fenster($anzeige);
        if ($fehler !== '') {
            return ['fehler' => $fehler];
        }
        $termin = self::termin($anzeige['termin'] ?? null);
        $gruppe = (string)($anzeige['gruppe'] ?? '');
        $res = Storage::update(Presentation::dir($id) . '/slides.json', function ($data) use ($slideId, $index, $termin, $gruppe, $fenster) {
            $i = null;
            foreach ((array)($data['slides'] ?? []) as $k => $s) {
                if ($slideId !== '' && (string)($s['id'] ?? '') === $slideId) {
                    $i = (int)$k;
                    break;
                }
            }
            $i ??= ($slideId === '' && isset($data['slides'][$index])) ? $index : null;
            if ($i === null) {
                return $data;
            }
            $ids = array_column(self::gruppen($data['sfGruppen'] ?? []), 'id');
            $a = $fenster;
            if ($termin !== null) {
                $a['termin'] = $termin;
            }
            if ($gruppe !== '' && in_array($gruppe, $ids, true)) {
                $a['gruppe'] = $gruppe;
            }
            if ($a === []) {
                unset($data['slides'][$i]['anzeige']);
            } else {
                $data['slides'][$i]['anzeige'] = $a;
            }
            return $data;
        }, ['slides' => []]);
        Presentation::updateMeta($id, []);
        return $res;
    }

    /**
     * Mehrere Folien auf einmal einer Gruppe zuordnen (`$gruppe` = Gruppen-ID, '' = aus der Gruppe nehmen). Mit `$neu` {name, modus} entsteht
     * zuerst eine neue Gruppe (ID vom Server). Rückgabe: Storage::update-Ergebnis plus `gruppen`, oder ['fehler' => code].
     * @param list<string> $slideIds @param array<string,mixed>|null $neu
     */
    public static function gruppeZuordnen(string $id, array $slideIds, string $gruppe, ?array $neu): array
    {
        $slideIds = array_values(array_unique(array_filter($slideIds, static fn($x) => is_string($x) && $x !== '')));
        if ($slideIds === [] || count($slideIds) > 500) {
            return ['fehler' => 'bad_request'];
        }
        $ok = true;
        $res = Storage::update(Presentation::dir($id) . '/slides.json', function ($data) use ($slideIds, $gruppe, $neu, &$ok) {
            $gr = self::gruppen($data['sfGruppen'] ?? []);
            if ($neu !== null) {
                if (count($gr) >= self::MAX_GRUPPEN) {
                    $ok = false;
                    return $data;
                }
                $gruppe = 'g' . substr(bin2hex(random_bytes(4)), 0, 7);
                $gr = self::gruppen(array_merge($gr, [['id' => $gruppe, 'name' => mb_substr(trim((string)($neu['name'] ?? '')), 0, 60) ?: 'Gruppe ' . (count($gr) + 1),
                    'reihenfolge' => 'zufall', 'anzahl' => 1]]));
                $data['sfGruppen'] = $gr;
            }
            if ($gruppe !== '' && !in_array($gruppe, array_column($gr, 'id'), true)) {
                $ok = false;
                return $data;
            }
            $wahl = array_flip($slideIds);
            foreach ((array)($data['slides'] ?? []) as $k => $sl) {
                if (!isset($wahl[(string)($sl['id'] ?? '')])) {
                    continue;
                }
                if ($gruppe === '') {
                    unset($data['slides'][$k]['anzeige']['gruppe']);
                    if (empty($data['slides'][$k]['anzeige'])) {
                        unset($data['slides'][$k]['anzeige']);
                    }
                } else {
                    $data['slides'][$k]['anzeige']['gruppe'] = $gruppe;
                }
            }
            return $data;
        }, ['slides' => []]);
        if (!$ok) {
            return ['fehler' => 'bad_request'];
        }
        Presentation::updateMeta($id, []);
        return $res + ['gruppen' => self::lesen($id)['gruppen']];
    }

    /**
     * Mehreren Folien gleichzeitig dieselben Zeiten/Termine geben (`$patch`: nur die mitgeschickten Felder start, ende, tage, jahr_von,
     * jahr_bis, termin; null/''/[] = Feld entfernen). Gruppe und übrige Felder jeder Folie bleiben. Ungültig → nichts geschrieben.
     * @param list<string> $slideIds @param array<string,mixed> $patch @return array<string,mixed> Storage::update-Ergebnis oder ['fehler' => code]
     */
    public static function folienAendern(string $id, array $slideIds, array $patch): array
    {
        $slideIds = array_values(array_unique(array_filter($slideIds, static fn($x) => is_string($x) && $x !== '')));
        $patch = array_intersect_key($patch, array_flip(['start', 'ende', 'tage', 'jahr_von', 'jahr_bis', 'termin']));
        if ($slideIds === [] || count($slideIds) > 500 || $patch === []) {
            return ['fehler' => 'bad_request'];
        }
        $fehler = '';
        $res = Storage::update(Presentation::dir($id) . '/slides.json', function ($data) use ($slideIds, $patch, &$fehler) {
            $wahl = array_flip($slideIds);
            $gruppenIds = array_column(self::gruppen($data['sfGruppen'] ?? []), 'id');
            $neu = [];
            foreach ((array)($data['slides'] ?? []) as $k => $sl) {
                if (!isset($wahl[(string)($sl['id'] ?? '')])) {
                    continue;
                }
                $a = is_array($sl['anzeige'] ?? null) ? $sl['anzeige'] : [];
                foreach ($patch as $key => $v) {
                    if ($v === null || $v === '' || $v === []) {
                        unset($a[$key]);
                    } else {
                        $a[$key] = $v;
                    }
                }
                [$fenster, $fe] = self::fenster($a);
                if ($fe !== '') {
                    $fehler = $fe;
                    return $data;
                }
                $t = self::termin($a['termin'] ?? null);
                $g = (string)($a['gruppe'] ?? '');
                $n = $fenster;
                if ($t !== null) {
                    $n['termin'] = $t;
                }
                if ($g !== '' && in_array($g, $gruppenIds, true)) {
                    $n['gruppe'] = $g;
                }
                $neu[$k] = $n;
            }
            foreach ($neu as $k => $n) {
                if ($n === []) {
                    unset($data['slides'][$k]['anzeige']);
                } else {
                    $data['slides'][$k]['anzeige'] = $n;
                }
            }
            return $data;
        }, ['slides' => []]);
        if ($fehler !== '') {
            return ['fehler' => $fehler];
        }
        Presentation::updateMeta($id, []);
        return $res;
    }

    /** Gruppen der Datei setzen; Folien mit einer gelöschten Gruppe verlieren nur den Gruppen-Verweis. @param mixed $gruppen */
    public static function gruppenSetzen(string $id, $gruppen): array
    {
        $neu = self::gruppen($gruppen);
        $res = Storage::update(Presentation::dir($id) . '/slides.json', function ($data) use ($neu) {
            $ids = array_column($neu, 'id');
            if ($neu === []) {
                unset($data['sfGruppen']);
            } else {
                $data['sfGruppen'] = $neu;
            }
            foreach ((array)($data['slides'] ?? []) as $k => $s) {
                $g = (string)($s['anzeige']['gruppe'] ?? '');
                if ($g !== '' && !in_array($g, $ids, true)) {
                    unset($data['slides'][$k]['anzeige']['gruppe']);
                    if (empty($data['slides'][$k]['anzeige'])) {
                        unset($data['slides'][$k]['anzeige']);
                    }
                }
            }
            return $data;
        }, ['slides' => []]);
        Presentation::updateMeta($id, []);
        return $res;
    }
}
