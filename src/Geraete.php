<?php

/**
 * **Auf Gerät zeigen** (Urs, 27.11.2026): SlideForge schickt eine Präsentation an ein Anzeige-Gerät des Hubs (`api/anzeige.php`,
 * Hub ≥ 2.33.0). Das Gerät öffnet `player.php` mit einem Einmal-Ticket des Hubs; SlideForge löst es ein und gibt dem Browser des
 * Geräts eine **Gerätesitzung nur für diese eine Präsentation** (Zuschauer-Ansicht, folgt dem Presenter/Tablet über `live.php`).
 * Das Gerät braucht kein Recht in FileForge und keine Person.
 */
final class Geraete
{
    private const SESSION = 'sf_geraet';

    /** Geräte der Person; `icons` = Icon-Liste des Hubs (≥ 2.34.3). @return array{ok:bool,geraete:list<array<string,mixed>>,icons:list<array<string,mixed>>,error:string} */
    public static function liste(string $person): array
    {
        $r = HubApp::hub('/api/anzeige.php?op=geraete', ['person' => $person], 8, $person);
        $g = is_array($r['json']['geraete'] ?? null) ? $r['json']['geraete'] : [];
        $i = is_array($r['json']['icons'] ?? null) ? $r['json']['icons'] : [];
        return ['ok' => $r['ok'], 'geraete' => array_values($g), 'icons' => array_values($i), 'error' => $r['error']];
    }

    /**
     * Name oder Icon eines Geräts ändern (3.9.9, Hub ≥ 2.34.3 `op=umbenennen`/`op=icon`); Recht (Besitzer oder Admin) prüft der Hub.
     * @return array{ok:bool,error:string}
     */
    public static function aendern(string $person, string $geraet, string $feld, string $wert): array
    {
        $op = $feld === 'icon' ? 'icon' : 'umbenennen';
        $r = HubApp::hub('/api/anzeige.php?op=' . $op, ['person' => $person, 'geraet' => $geraet, $feld === 'icon' ? 'icon' : 'name' => $wert], 8, $person);
        if ($r['ok']) {
            return ['ok' => true, 'error' => ''];
        }
        return ['ok' => false, 'error' => $r['status'] === 200 ? 'recht' : (string)($r['json']['error'] ?? $r['error'])];
    }

    /**
     * `$mit` (3.8.0, Mitlaufen): das Gerät folgt dem Editor statt dem Presenter und zeigt jede gespeicherte Änderung.
     * @return array{ok:bool,error:string}
     */
    public static function zeigen(string $person, string $geraet, string $id, string $titel, bool $mit = false): array
    {
        $url = $id === '' ? '' : self::basis() . '/player.php?p=' . rawurlencode($id) . ($mit ? '&mit=1' : '');
        $r = HubApp::hub('/api/anzeige.php?op=zeigen', ['person' => $person, 'geraet' => $geraet, 'url' => $url, 'titel' => $titel, 'inhalt' => $id], 8, $person);
        return ['ok' => $r['ok'], 'error' => $r['ok'] ? '' : (string)($r['json']['error'] ?? $r['error'])];
    }

    /* ---------- Bildschirme trennen (4.40.0) ---------- */

    /** Merkt, welches Gerät wir mit dieser Präsentation bespielt haben (`<Präsentation>/geraete.json`: Gerät → gesendeter Titel). */
    public static function merken(string $id, string $geraet, string $titel): void
    {
        Storage::update(Presentation::dir($id) . '/geraete.json', static function ($d) use ($geraet, $titel) {
            $d = is_array($d) ? $d : [];
            $d[$geraet] = ['titel' => $titel, 'seit' => time()];
            return $d;
        }, []);
    }

    /** Vergisst ein Gerät (geleert oder getrennt). */
    public static function vergessen(string $id, string $geraet): void
    {
        Storage::update(Presentation::dir($id) . '/geraete.json', static function ($d) use ($geraet) {
            $d = is_array($d) ? $d : [];
            unset($d[$geraet]);
            return $d;
        }, []);
    }

    /**
     * Geräte, die diese Präsentation jetzt noch zeigen: von uns gemerkt UND laut Hub aktuell mit dem damals gesendeten Titel belegt.
     * Ein Gerät, das inzwischen etwas anderes zeigt, zählt nicht (und wird vergessen).
     * @return array{ok:bool,geraete:list<array{id:string,name:string}>,error:string}
     */
    public static function verbundene(string $person, string $id): array
    {
        $gemerkt = Storage::read(Presentation::dir($id) . '/geraete.json', []);
        if (!is_array($gemerkt) || $gemerkt === []) {
            return ['ok' => true, 'geraete' => [], 'error' => ''];
        }
        $l = self::liste($person);
        if (!$l['ok']) {
            return ['ok' => false, 'geraete' => [], 'error' => $l['error'] !== '' ? $l['error'] : 'unreachable'];
        }
        $aus = [];
        foreach ($l['geraete'] as $g) {
            $gid = (string)($g['id'] ?? '');
            $m = $gemerkt[$gid] ?? null;
            if (is_array($m) && is_array($g['zeigt'] ?? null) && (string)($g['zeigt']['titel'] ?? '') === (string)($m['titel'] ?? '')) {
                $aus[] = ['id' => $gid, 'name' => (string)($g['name'] ?? '')];
            }
        }
        $ids = array_column($aus, 'id');
        foreach (array_keys($gemerkt) as $gid) {
            if (!in_array((string)$gid, $ids, true)) {
                self::vergessen($id, (string)$gid);
            }
        }
        return ['ok' => true, 'geraete' => $aus, 'error' => ''];
    }

    /**
     * Alle Geräte dieser Präsentation leeren; das Recht je Gerät prüft der Hub.
     * @return array{ok:bool,getrennt:int,abgelehnt:int,error:string}
     */
    public static function trennen(string $person, string $id): array
    {
        $v = self::verbundene($person, $id);
        if (!$v['ok']) {
            return ['ok' => false, 'getrennt' => 0, 'abgelehnt' => 0, 'error' => $v['error']];
        }
        $ok = 0;
        $nein = 0;
        foreach ($v['geraete'] as $g) {
            $r = self::zeigen($person, $g['id'], '', '');
            if ($r['ok']) {
                self::vergessen($id, $g['id']);
                $ok++;
            } else {
                $nein++;
            }
        }
        return ['ok' => true, 'getrennt' => $ok, 'abgelehnt' => $nein, 'error' => ''];
    }

    /** Gerät die Seite neu laden lassen (3.6.6, Hub ≥ 2.33.11 `op=neuladen`); Recht prüft der Hub. @return array{ok:bool,error:string} */
    public static function neuladen(string $person, string $geraet): array
    {
        $r = HubApp::hub('/api/anzeige.php?op=neuladen', ['person' => $person, 'geraet' => $geraet], 8, $person);
        return ['ok' => $r['ok'], 'error' => $r['ok'] ? '' : (string)($r['json']['error'] ?? $r['error'])];
    }

    /**
     * Gerät mit dem Code von `device.php` koppeln (3.4.0, Hub ≥ 2.33.8 `op=koppeln`). Wer koppeln darf, prüft der Hub.
     * @return array{ok:bool,error:string,geraet:array<string,mixed>}
     */
    public static function koppeln(string $person, string $code, string $name, string $dauer): array
    {
        $r = HubApp::hub('/api/anzeige.php?op=koppeln', ['person' => $person, 'code' => $code, 'name' => $name, 'dauer' => $dauer, 'freigabe' => 'ich'], 8, $person);
        $g = is_array($r['json']['geraet'] ?? null) ? $r['json']['geraet'] : [];
        return ['ok' => $r['ok'], 'error' => $r['ok'] ? '' : (string)($r['json']['error'] ?? $r['error']), 'geraet' => $g];
    }

    /** Einmal-Ticket des Hubs einlösen; bei Erfolg Gerätesitzung für genau diese Präsentation. */
    public static function einloesen(string $geraet, string $ticket, string $id): bool
    {
        if ($geraet === '' || $ticket === '' || !Presentation::exists($id)) {
            return false;
        }
        $r = HubApp::hub('/api/anzeige.php?op=pruefe', ['geraet' => $geraet, 'ticket' => $ticket]);
        if (!$r['ok'] || (string)($r['json']['inhalt'] ?? '') !== $id) {
            return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION] = ['geraet' => $geraet, 'name' => (string)($r['json']['geraet']['name'] ?? ''), 'p' => $id, 'seit' => time()];
        return true;
    }

    /** Einmal-Tickets für SignForge (4.27.0): 120 s gültig, einmal einlösbar, an eine Präsentation gebunden. */
    private const SG_TTL = 120;

    private static function sgDir(): string
    {
        return DATA_PATH . '/sflive-tickets';
    }

    /**
     * Ticket für ein SignForge-Gerät ausstellen (Haken `hooks/live.php`, op `ticket`). In `data/sflive-tickets/` liegt nur der
     * Hash des Tickets als Dateiname; das Ticket selbst geht einzig an SignForge zurück.
     */
    public static function sgTicket(string $id, string $geraet): string
    {
        $dir = self::sgDir();
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return '';
        }
        // Abgelaufene Tickets wegräumen.
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            $mt = @filemtime($f);
            if ($mt !== false && (time() - $mt) > self::SG_TTL) {
                @unlink($f);
            }
        }
        $ticket = bin2hex(random_bytes(24));
        $daten = ['p' => $id, 'geraet' => mb_substr($geraet, 0, 120), 'bis' => time() + self::SG_TTL];
        if (@file_put_contents($dir . '/' . hash('sha256', $ticket) . '.json', json_encode($daten), LOCK_EX) === false) {
            return '';
        }
        return $ticket;
    }

    /** SignForge-Ticket einlösen (player.php `sg_t`); bei Erfolg Gerätesitzung für genau diese Präsentation. */
    public static function einloesenSg(string $id, string $ticket): bool
    {
        if ($ticket === '' || !preg_match('/^[a-f0-9]{48}$/', $ticket) || !Presentation::exists($id)) {
            return false;
        }
        $f = self::sgDir() . '/' . hash('sha256', $ticket) . '.json';
        $roh = @file_get_contents($f);
        // Einmal einlösbar: nur wer die Datei löschen kann, löst ein.
        if ($roh === false || !@unlink($f)) {
            return false;
        }
        $d = json_decode($roh, true);
        if (!is_array($d) || (int)($d['bis'] ?? 0) < time() || !hash_equals((string)($d['p'] ?? ''), $id)) {
            return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION] = ['geraet' => 'signforge', 'name' => (string)($d['geraet'] ?? ''), 'p' => $id, 'seit' => time()];
        return true;
    }

    /** Darf der Browser als Gerät diese Präsentation ansehen (Zuschauer-Ansicht, live.php lesen, Medien)? */
    public static function darf(string $id): bool
    {
        $s = $_SESSION[self::SESSION] ?? null;
        return is_array($s) && $id !== '' && hash_equals((string)($s['p'] ?? ''), $id);
    }

    /** Pfad der App unter dem Hub, z. B. `/slideforge`. */
    private static function basis(): string
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#^(/[a-z0-9_-]+)/public/#', $script, $m) === 1) {
            return $m[1];
        }
        return '/slideforge';
    }
}
