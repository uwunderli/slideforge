<?php
declare(strict_types=1);

/**
 * Anzeige-Regeln für SignForge (4.55.0, Urs 1.1.2027: «Wann eine Slide präsentiert wird … in der FolienSchmiede definieren»).
 * Gespeichert in der Präsentation selbst (slides.json, geht mit in die .cfs):
 *   je Folie   `anzeige` = {termin?: {quelle:'of'|'ical', kalender, kalenderName | url, muster, auchText, stufen:[{n, einheit, bis}]}, gruppe?: <id>}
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
            $n = max(0, min($e === 'tage' ? 60 : 720, (int)($s['n'] ?? 0)));
            $stufen[] = ['n' => $n, 'einheit' => $e, 'bis' => (string)($s['bis'] ?? 'beginn') === 'ende' ? 'ende' : 'beginn'];
        }
        $o['stufen'] = $stufen !== [] ? $stufen : [['n' => 1, 'einheit' => 'tage', 'bis' => 'beginn']];
        return $o;
    }

    /** @param mixed $g @return list<array{id:string,name:string,modus:string}> */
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
            $name = mb_substr(trim((string)($x['name'] ?? '')), 0, 60);
            $ids[$id] = true;
            $out[] = ['id' => $id, 'name' => $name !== '' ? $name : 'Gruppe', 'modus' => in_array($x['modus'] ?? '', self::MODI, true) ? (string)$x['modus'] : 'eine'];
        }
        return $out;
    }

    /** @return array{gruppen:list<array<string,string>>} */
    public static function lesen(string $id): array
    {
        $d = Storage::read(Presentation::dir($id) . '/slides.json', ['slides' => []]);
        return ['gruppen' => self::gruppen($d['sfGruppen'] ?? [])];
    }

    /** Regel einer Folie setzen; leer = Regel entfernen. @param ?array<string,mixed> $termin */
    public static function folieSetzen(string $id, string $slideId, int $index, ?array $termin, string $gruppe): array
    {
        $res = Storage::update(Presentation::dir($id) . '/slides.json', function ($data) use ($slideId, $index, $termin, $gruppe) {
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
            $a = [];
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
