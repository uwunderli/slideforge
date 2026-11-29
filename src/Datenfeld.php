<?php
declare(strict_types=1);

/**
 * Datenfeld (type 'datenfeld', 4.15.0, SignForge G5 «Lebende Inhalte»): ein Textfeld, dessen Inhalt aus einer Quelle kommt —
 * Termine (OfficeForge-Kalender), Geburtstage (Adressbücher in OfficeForge, dort legt PD die Personen ab), Uhr, Datum, Wetter.
 *
 * Modell am Objekt:
 *   df        Einstellungen der Quelle (normalize(); GLEICH aufgebaut wie SfDatenfeld.normalize in public/assets/js/sf-datenfeld.js)
 *   dfFormat  Schrift, Grösse, Farbe, Fett/Kursiv, Ausrichtung, Zeilenabstand (wie ein Textfeld)
 *   dfPerson  Personenschlüssel, mit dessen Rechten die Daten geholt werden (wer die Daten-Einstellungen zuletzt gesetzt hat)
 *   dfSig     HMAC des Servers über Objekt-ID, Person und Daten-Einstellungen (stempeln() beim Speichern der Folie)
 *
 * Daten holt immer der Server, nie der Browser: OfficeForge per AppCall **mit der Person `dfPerson`** (OF entscheidet die Rechte,
 * keine Regel hier), Wetter von Open-Meteo über AussenAbruf (SSRF-Schutz). Zwischenspeicher über KalenderQuelle::mitSpeicher.
 *
 * Abruf ohne Anmeldung (SignForge-Player, Präsentation, Vorschau): Beim Zeichnen eines gültig gestempelten Datenfelds legt der Server
 * einen Eintrag `data/datenfeld/<k>.json` an; `k` = HMAC des Servers über die Signatur. public/datenfeld.php?k=<k> liefert nur die
 * Daten genau dieses Eintrags (Quelle, Einstellungen und Person stehen im Eintrag, nicht in der Anfrage). Unbekanntes k → 404.
 */
final class Datenfeld
{
    public const QUELLEN = ['termine', 'geburtstage', 'uhr', 'datum', 'wetter'];
    /** Quellen, deren Daten der Server holt (brauchen Stempel und Schlüssel). */
    public const MIT_DATEN = ['termine', 'geburtstage', 'wetter'];

    private const OF_KALENDER = '/hooks/calendar-app.php';
    private const OF_KONTAKTE = '/hooks/contacts-app.php';
    private const TTL_TERMINE = 300;
    private const TTL_GEBURTSTAGE = 3600;
    private const TTL_WETTER = 1800;
    private const TTL_LISTEN = 300;
    private const WETTER_URL = 'https://api.open-meteo.com/v1/forecast';
    private const ORT_URL = 'https://geocoding-api.open-meteo.com/v1/search';

    private const WT_KURZ = [1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    private const WT_LANG = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public const FORMAT_STANDARD = [
        'schrift' => 'Open Sans', 'groesse' => 48, 'farbe' => '#ffffff', 'fett' => false, 'kursiv' => false,
        'ausrichtung' => 'links', 'vertikal' => 'oben', 'zeilenabstand' => 120,
    ];

    /** Basis-Adresse für den Abruf (leer = relativ zur Seite unter public/; der Render-Haken setzt die absolute Adresse). */
    private static string $basis = '';

    public static function setBasis(string $basis): void
    {
        self::$basis = $basis;
    }

    /* ------------------------------------------------------------------ Normalisieren */

    private static function zahl($v, int $def, int $min, int $max): int
    {
        $n = is_numeric($v) ? (int)round((float)$v) : $def;
        return max($min, min($max, $n));
    }

    private static function text($v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
    }

    private static function wahl($v, array $erlaubt, string $def): string
    {
        return is_string($v) && in_array($v, $erlaubt, true) ? $v : $def;
    }

    /** @return list<string> */
    private static function idListe($v): array
    {
        $aus = [];
        foreach (is_array($v) ? $v : [] as $id) {
            if (is_string($id) && preg_match('/^[A-Za-z0-9._:@+-]{1,128}$/', $id) === 1 && !in_array($id, $aus, true)) {
                $aus[] = $id;
            }
            if (count($aus) >= 30) {
                break;
            }
        }
        return $aus;
    }

    private static function koordinate($v, float $max): ?float
    {
        if (!is_numeric($v)) {
            return null;
        }
        $f = (float)$v;
        return $f >= -$max && $f <= $max ? round($f, 4) : null;
    }

    /**
     * Einstellungen der Quelle in die feste Form bringen (fehlend/ungültig → Vorgabe).
     *
     * @return array<string,mixed>
     */
    public static function normalize($df): array
    {
        $d = is_array($df) ? $df : [];
        $t = is_array($d['termine'] ?? null) ? $d['termine'] : [];
        $g = is_array($d['geburtstage'] ?? null) ? $d['geburtstage'] : [];
        $u = is_array($d['uhr'] ?? null) ? $d['uhr'] : [];
        $da = is_array($d['datum'] ?? null) ? $d['datum'] : [];
        $w = is_array($d['wetter'] ?? null) ? $d['wetter'] : [];
        $lat = self::koordinate($w['lat'] ?? null, 90.0);
        $lon = self::koordinate($w['lon'] ?? null, 180.0);
        if ($lat === null || $lon === null) {
            $lat = $lon = null;
        }
        return [
            'quelle' => self::wahl($d['quelle'] ?? null, self::QUELLEN, 'uhr'),
            'termine' => [
                'kalender' => self::idListe($t['kalender'] ?? null),
                'zeitraum' => self::wahl($t['zeitraum'] ?? null, ['heute', 'woche', 'tage'], 'heute'),
                'tage' => self::zahl($t['tage'] ?? null, 7, 1, 60),
                'anzahl' => self::zahl($t['anzahl'] ?? null, 5, 1, 30),
                'darstellung' => self::wahl($t['darstellung'] ?? null, ['liste', 'naechster'], 'liste'),
            ],
            'geburtstage' => [
                'buecher' => self::idListe($g['buecher'] ?? null),
                'zeitraum' => self::wahl($g['zeitraum'] ?? null, ['heute', 'woche'], 'heute'),
                'format' => self::wahl($g['format'] ?? null, ['voll', 'vorname'], 'voll'),
            ],
            'uhr' => ['sekunden' => !empty($u['sekunden'])],
            'datum' => ['format' => self::wahl($da['format'] ?? null, ['lang', 'kurz', 'wochentag'], 'lang')],
            'wetter' => [
                'ort' => self::text($w['ort'] ?? '', 120),
                'lat' => $lat,
                'lon' => $lon,
                'tag' => self::wahl($w['tag'] ?? null, ['heute', 'morgen'], 'heute'),
                'symbol' => array_key_exists('symbol', $w) ? !empty($w['symbol']) : true,
                'ortZeigen' => !empty($w['ortZeigen']),
            ],
            'leerText' => self::text($d['leerText'] ?? '', 120),
            'takt' => self::zahl($d['takt'] ?? null, 5, 1, 1440),
        ];
    }

    /** @return array<string,mixed> */
    public static function formatNormalize($f): array
    {
        $f = is_array($f) ? $f : [];
        $s = self::FORMAT_STANDARD;
        $schrift = self::text($f['schrift'] ?? '', 60);
        $farbe = is_string($f['farbe'] ?? null) ? strtolower(trim($f['farbe'])) : '';
        return [
            'schrift' => preg_match('/^[A-Za-z0-9 \-]{1,60}$/', $schrift) === 1 ? $schrift : $s['schrift'],
            'groesse' => self::zahl($f['groesse'] ?? null, $s['groesse'], 8, 400),
            'farbe' => preg_match('/^#[0-9a-f]{6}$/', $farbe) === 1 ? $farbe : $s['farbe'],
            'fett' => !empty($f['fett']),
            'kursiv' => !empty($f['kursiv']),
            'ausrichtung' => self::wahl($f['ausrichtung'] ?? null, ['links', 'mitte', 'rechts'], 'links'),
            'vertikal' => self::wahl($f['vertikal'] ?? null, ['oben', 'mitte', 'unten'], 'oben'),
            'zeilenabstand' => self::zahl($f['zeilenabstand'] ?? null, $s['zeilenabstand'], 80, 300),
        ];
    }

    /* ------------------------------------------------------------------ Stempel und Schlüssel */

    private static function geheim(): string
    {
        static $k = null;
        return $k ??= hash_hmac('sha256', 'slideforge-datenfeld-v1', CryptoHelper::appSecret());
    }

    /** Nur der Teil der Einstellungen, der bestimmt, WELCHE Daten geholt werden (Format, Leertext, Takt zählen nicht). */
    private static function datenTeil(array $df): array
    {
        $q = $df['quelle'];
        return ['quelle' => $q, $q => $df[$q] ?? []];
    }

    private static function signatur(string $objId, string $person, array $df): string
    {
        return hash_hmac('sha256', 'datenfeld|1|' . $objId . '|' . $person . '|'
            . json_encode(self::datenTeil($df), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::geheim());
    }

    private static function personGueltig(string $p): bool
    {
        return preg_match('/^[A-Za-z0-9._@:+-]{1,128}$/', $p) === 1;
    }

    /** Trägt das Objekt einen gültigen Stempel für seine aktuellen Daten-Einstellungen? */
    public static function stempelGueltig(array $obj): bool
    {
        $objId = (string)($obj['id'] ?? '');
        $person = (string)($obj['dfPerson'] ?? '');
        $sig = (string)($obj['dfSig'] ?? '');
        if ($objId === '' || !self::personGueltig($person) || preg_match('/^[a-f0-9]{64}$/', $sig) !== 1) {
            return false;
        }
        return hash_equals(self::signatur($objId, $person, self::normalize($obj['df'] ?? null)), $sig);
    }

    /**
     * Beim Speichern einer Folie (api.php save_slide): jedes Datenfeld mit Datenquelle bekommt den Stempel der speichernden Person,
     * ausser sein Stempel gilt schon für genau diese Einstellungen (dann bleibt die Person, die sie gesetzt hat). Uhr/Datum: ohne Stempel.
     *
     * @param array<int|string,mixed> $objekte
     * @return array<int|string,mixed>
     */
    public static function stempeln(array $objekte, string $person): array
    {
        foreach ($objekte as $i => $o) {
            if (!is_array($o)) {
                continue;
            }
            if (($o['type'] ?? '') === 'group' && is_array($o['children'] ?? null)) {
                $objekte[$i]['children'] = self::stempeln($o['children'], $person);
                continue;
            }
            if (($o['type'] ?? '') !== 'datenfeld') {
                continue;
            }
            $df = self::normalize($o['df'] ?? null);
            $objekte[$i]['df'] = $df;
            $objekte[$i]['dfFormat'] = self::formatNormalize($o['dfFormat'] ?? null);
            $objId = (string)($o['id'] ?? '');
            if (!in_array($df['quelle'], self::MIT_DATEN, true) || $objId === '' || !self::personGueltig($person)) {
                unset($objekte[$i]['dfPerson'], $objekte[$i]['dfSig']);
                continue;
            }
            if (self::stempelGueltig($objekte[$i])) {
                continue;
            }
            $objekte[$i]['dfPerson'] = $person;
            $objekte[$i]['dfSig'] = self::signatur($objId, $person, $df);
        }
        return $objekte;
    }

    private static function ordner(): string
    {
        $dir = DATA_PATH . '/datenfeld';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        return $dir;
    }

    /**
     * Schlüssel für den Abruf ohne Anmeldung; legt den Eintrag an bzw. führt ihn nach. null = kein gültiger Stempel.
     */
    public static function schluessel(array $obj): ?string
    {
        if (!self::stempelGueltig($obj)) {
            return null;
        }
        $df = self::normalize($obj['df'] ?? null);
        $sig = (string)$obj['dfSig'];
        $k = substr(hash_hmac('sha256', 'k|' . $sig, self::geheim()), 0, 40);
        $datei = self::ordner() . '/' . $k . '.json';
        $eintrag = ['v' => 1, 'objId' => (string)$obj['id'], 'person' => (string)$obj['dfPerson'], 'sig' => $sig, 'df' => $df];
        $json = (string)json_encode($eintrag, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $alt = is_file($datei) ? (string)@file_get_contents($datei) : null;
        if ($alt !== $json) {
            $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, $json) !== false) {
                @rename($tmp, $datei);
            } else {
                @unlink($tmp);
            }
        } elseif (time() - (int)@filemtime($datei) > 86400) {
            @touch($datei);   // genutzt: beim Aufräumen behalten
        }
        return $k;
    }

    /**
     * Eintrag zu einem Schlüssel (public/datenfeld.php). Der Stempel wird erneut geprüft.
     *
     * @return array{objId:string,person:string,df:array<string,mixed>}|null
     */
    public static function eintrag(string $k): ?array
    {
        if (preg_match('/^[a-f0-9]{40}$/', $k) !== 1) {
            return null;
        }
        $datei = DATA_PATH . '/datenfeld/' . $k . '.json';
        if (!is_file($datei) || is_link($datei)) {
            return null;
        }
        $e = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($e)) {
            return null;
        }
        $obj = ['id' => (string)($e['objId'] ?? ''), 'dfPerson' => (string)($e['person'] ?? ''), 'dfSig' => (string)($e['sig'] ?? ''), 'df' => $e['df'] ?? null];
        if (!self::stempelGueltig($obj) || !hash_equals(substr(hash_hmac('sha256', 'k|' . $obj['dfSig'], self::geheim()), 0, 40), $k)) {
            return null;
        }
        if (time() - (int)@filemtime($datei) > 86400) {
            @touch($datei);
        }
        return ['objId' => $obj['id'], 'person' => $obj['dfPerson'], 'df' => self::normalize($obj['df'])];
    }

    /** Hub-Takt (hooks/takt.php): Einträge entfernen, die seit `$tage` Tagen niemand gezeichnet oder abgerufen hat. */
    public static function aufraeumen(int $tage = 90): int
    {
        $dir = DATA_PATH . '/datenfeld';
        $n = 0;
        foreach (is_dir($dir) ? (glob($dir . '/*.json') ?: []) : [] as $f) {
            if (time() - (int)@filemtime($f) > $tage * 86400 && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }

    /* ------------------------------------------------------------------ Zeit */

    private static function zone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get() ?: 'Europe/Zurich');
    }

    private static function jetzt(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::zone());
    }

    public static function uhrText(array $df, ?DateTimeImmutable $t = null): string
    {
        $t ??= self::jetzt();
        return $t->format(!empty($df['uhr']['sekunden']) ? 'H:i:s' : 'H:i');
    }

    public static function datumText(array $df, ?DateTimeImmutable $t = null): string
    {
        $t ??= self::jetzt();
        $wt = (int)$t->format('N');
        return match ($df['datum']['format'] ?? 'lang') {
            'kurz' => $t->format('d.m.Y'),
            'wochentag' => self::WT_KURZ[$wt] . ', ' . $t->format('d.m.'),
            default => self::WT_LANG[$wt] . ', ' . (int)$t->format('j') . '. ' . self::MONATE[(int)$t->format('n')] . ' ' . $t->format('Y'),
        };
    }

    /* ------------------------------------------------------------------ Daten */

    /** Fehlercode als Satz für den Editor. */
    public static function fehlerText(string $code): string
    {
        return match ($code) {
            '' => '',
            'keine_kalender' => 'Keine Kalender gewählt.',
            'keine_buecher' => 'Kein Adressbuch gewählt.',
            'kein_ort' => 'Kein Ort gewählt.',
            'of_kein_zugriff' => 'OfficeForge gibt diese Daten nicht frei.',
            'of_nicht_erreichbar' => 'OfficeForge ist nicht erreichbar.',
            'wetter_nicht_erreichbar' => 'Der Wetterdienst ist nicht erreichbar.',
            'nur_zwischenspeicher' => 'Noch nicht abgerufen.',
            'keine_person' => 'Keine Person für den Abruf (Folie speichern).',
            default => 'Die Quelle ist nicht erreichbar.',
        };
    }

    private static function ofFehler(array $a): string
    {
        return in_array((int)($a['status'] ?? 0), [401, 403], true) ? 'of_kein_zugriff' : 'of_nicht_erreichbar';
    }

    /**
     * Zeilen für ein Datenfeld. Uhr/Datum rechnet der Server nur für den ersten Stand (danach die Laufzeit im Browser).
     *
     * @param bool $netz false = nur Zwischenspeicher (Vorschaubilder, erstes Zeichnen)
     * @return array{ok:bool,zeilen:list<string>,stand:int,fehler:string}
     */
    public static function daten(array $df, string $person, bool $netz = true): array
    {
        $df = self::normalize($df);
        $q = $df['quelle'];
        if ($q === 'uhr') {
            return ['ok' => true, 'zeilen' => [self::uhrText($df)], 'stand' => time(), 'fehler' => ''];
        }
        if ($q === 'datum') {
            return ['ok' => true, 'zeilen' => [self::datumText($df)], 'stand' => time(), 'fehler' => ''];
        }
        if ($q !== 'wetter' && !self::personGueltig($person)) {
            return ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => 'keine_person'];
        }
        try {
            $r = match ($q) {
                'termine' => self::termine($df, $person, $netz),
                'geburtstage' => self::geburtstage($df, $person, $netz),
                default => self::wetter($df, $netz),
            };
        } catch (Throwable $e) {
            HubApp::log('datenfeld.fehler', ['quelle' => $q, 'fehler' => $e->getMessage()], 'warning');
            $r = ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => 'quelle'];
        }
        if ($r['zeilen'] === [] && $r['fehler'] === '' && $df['leerText'] !== '') {
            $r['zeilen'] = [$df['leerText']];
        }
        return $r;
    }

    /** OF-Kalender, die diese Person sieht (Editor, Quelle «Termine»). @return array{kalender:list<array{id:string,label:string}>,fehler:string} */
    public static function ofKalender(string $person): array
    {
        $r = KalenderQuelle::mitSpeicher('df|kalender|' . $person, true, static function () use ($person): array {
            $a = HubApp::call('officeforge', 'GET', self::OF_KALENDER . '?action=calendars', null, $person, 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['calendars'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => self::ofFehler($a)];
            }
            $liste = [];
            foreach ($j['calendars'] as $c) {
                if (is_array($c) && is_string($c['id'] ?? null) && preg_match('/^[A-Za-z0-9._:@+-]{1,128}$/', $c['id']) === 1) {
                    $liste[] = ['id' => $c['id'], 'label' => mb_substr((string)($c['label'] ?? $c['id']), 0, 120)];
                }
            }
            return ['ok' => true, 'daten' => $liste, 'fehler' => ''];
        }, self::TTL_LISTEN);
        return ['kalender' => is_array($r['daten']) ? $r['daten'] : [], 'fehler' => $r['fehler']];
    }

    /** OF-Adressbücher, die diese Person sieht (Editor, Quelle «Geburtstage»). @return array{buecher:list<array{id:string,label:string}>,fehler:string} */
    public static function ofBuecher(string $person): array
    {
        $r = KalenderQuelle::mitSpeicher('df|buecher|' . $person, true, static function () use ($person): array {
            $a = HubApp::call('officeforge', 'GET', self::OF_KONTAKTE . '?action=books', null, $person, 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['items'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => self::ofFehler($a)];
            }
            $liste = [];
            foreach ($j['items'] as $b) {
                if (is_array($b) && is_string($b['id'] ?? null) && preg_match('/^[A-Za-z0-9._:@+-]{1,128}$/', $b['id']) === 1) {
                    $liste[] = ['id' => $b['id'], 'label' => mb_substr((string)($b['name'] ?? $b['id']), 0, 120)];
                }
            }
            return ['ok' => true, 'daten' => $liste, 'fehler' => ''];
        }, self::TTL_LISTEN);
        return ['buecher' => is_array($r['daten']) ? $r['daten'] : [], 'fehler' => $r['fehler']];
    }

    /** @return array{ok:bool,zeilen:list<string>,stand:int,fehler:string} */
    private static function termine(array $df, string $person, bool $netz): array
    {
        $t = $df['termine'];
        if ($t['kalender'] === []) {
            return ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => 'keine_kalender'];
        }
        $jetzt = self::jetzt();
        $heute = $jetzt->setTime(0, 0);
        $bisTag = match ($t['zeitraum']) {
            'heute' => $heute->modify('+1 day'),
            'woche' => $heute->modify('+' . (8 - (int)$heute->format('N')) . ' days'),   // bis und mit Sonntag
            default => $heute->modify('+' . $t['tage'] . ' days'),
        };
        if ($t['darstellung'] === 'naechster') {
            $bisTag = $heute->modify('+' . max(60, $t['tage']) . ' days');   // nächster Termin: weiter vorausschauen
        }
        $ids = $t['kalender'];
        sort($ids);
        $pfad = self::OF_KALENDER . '?action=events&from=' . $heute->format('Y-m-d') . '&to=' . $bisTag->format('Y-m-d')
            . '&calendarIds=' . rawurlencode(implode(',', $ids));
        $r = KalenderQuelle::mitSpeicher('df|termine|' . $person . '|' . $pfad, $netz, static function () use ($pfad, $person): array {
            $a = HubApp::call('officeforge', 'GET', $pfad, null, $person, 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['items'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => self::ofFehler($a)];
            }
            $aus = [];
            foreach (array_slice($j['items'], 0, 2000) as $it) {
                if (is_array($it)) {   // nur was angezeigt wird (keine Beschreibung, keine Felder) in den Zwischenspeicher
                    $aus[] = ['t' => mb_substr((string)($it['title'] ?? ''), 0, 200), 's' => (string)($it['start'] ?? ''), 'e' => (string)($it['end'] ?? ''), 'g' => !empty($it['allDay'])];
                }
            }
            return ['ok' => true, 'daten' => $aus, 'fehler' => ''];
        }, self::TTL_TERMINE);

        $zone = self::zone();
        $liste = [];
        foreach (is_array($r['daten']) ? $r['daten'] : [] as $it) {
            try {
                $s = new DateTimeImmutable((string)($it['s'] ?? ''), $zone);
                $e = (string)($it['e'] ?? '') !== '' ? new DateTimeImmutable((string)$it['e'], $zone) : $s;
            } catch (Throwable) {
                continue;
            }
            $g = !empty($it['g']);
            if ($g) {
                $s = $s->setTime(0, 0);
                $e = $e->setTime(0, 0);
                if ($e <= $s) {
                    $e = $s->modify('+1 day');
                }
            }
            if ($e <= $jetzt || $s >= $bisTag) {
                continue;   // vorbei oder ausserhalb
            }
            $liste[] = ['s' => $s, 'g' => $g, 't' => (string)($it['t'] ?? '')];
        }
        usort($liste, static fn(array $a, array $b): int => [$a['s']->getTimestamp(), !$a['g'], $a['t']] <=> [$b['s']->getTimestamp(), !$b['g'], $b['t']]);

        $zeilen = [];
        if ($t['darstellung'] === 'naechster') {
            // Nächster Termin: der erste, der noch nicht begonnen hat; sonst der laufende (ganztägige zählen erst, wenn sonst nichts kommt).
            $x = null;
            foreach ($liste as $c) {
                if (!$c['g'] && $c['s'] >= $jetzt) {
                    $x = $c;
                    break;
                }
            }
            $x ??= $liste[0] ?? null;
            if ($x !== null) {
                $tag = $x['s']->setTime(0, 0);
                $wann = $tag == $heute ? 'Heute' : ($tag == $heute->modify('+1 day') ? 'Morgen' : self::WT_KURZ[(int)$x['s']->format('N')] . ' ' . $x['s']->format('d.m.'));
                $zeilen[] = trim($wann . ($x['g'] ? '' : ' ' . $x['s']->format('H:i')) . ' ' . $x['t']);
            }
        } else {
            $mitDatum = $t['zeitraum'] === 'tage' && $t['tage'] > 6;
            foreach (array_slice($liste, 0, $t['anzahl']) as $x) {
                $wann = self::WT_KURZ[(int)$x['s']->format('N')] . ($mitDatum ? ' ' . $x['s']->format('d.m.') : '');
                $zeilen[] = trim($wann . ($x['g'] ? '' : ' ' . $x['s']->format('H:i')) . ' ' . $x['t']);
            }
        }
        return ['ok' => $r['ok'], 'zeilen' => $zeilen, 'stand' => $r['zeit'], 'fehler' => $zeilen === [] ? $r['fehler'] : ''];
    }

    /** @return array{ok:bool,zeilen:list<string>,stand:int,fehler:string} */
    private static function geburtstage(array $df, string $person, bool $netz): array
    {
        $g = $df['geburtstage'];
        if ($g['buecher'] === []) {
            return ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => 'keine_buecher'];
        }
        $ok = true;
        $fehler = '';
        $stand = 0;
        $personen = [];
        foreach ($g['buecher'] as $buch) {
            $pfad = self::OF_KONTAKTE . '?action=list&book=' . rawurlencode($buch);
            $r = KalenderQuelle::mitSpeicher('df|geburtstage|' . $person . '|' . $pfad, $netz, static function () use ($pfad, $person): array {
                $a = HubApp::call('officeforge', 'GET', $pfad, null, $person, 30);
                $j = is_array($a['json']) ? $a['json'] : [];
                if (empty($a['ok']) || empty($j['ok']) || !is_array($j['items'] ?? null)) {
                    return ['ok' => false, 'daten' => [], 'fehler' => self::ofFehler($a)];
                }
                $aus = [];
                foreach ($j['items'] as $p) {
                    // Nur Name und Tag/Monat in den Zwischenspeicher (kein Jahrgang, keine Adresse).
                    $bd = is_array($p) ? (string)($p['birthday'] ?? '') : '';
                    if (preg_match('/^(?:\d{4}|--)-?(\d{2})-(\d{2})$/', $bd, $m) === 1) {
                        $aus[] = ['v' => mb_substr(trim((string)($p['givenName'] ?? '')), 0, 80), 'n' => mb_substr(trim((string)($p['familyName'] ?? '')), 0, 80), 'md' => $m[1] . '-' . $m[2]];
                    }
                }
                return ['ok' => true, 'daten' => $aus, 'fehler' => ''];
            }, self::TTL_GEBURTSTAGE);
            if (!$r['ok']) {
                $ok = false;
                $fehler = $r['fehler'];
            }
            $stand = max($stand, $r['zeit']);
            foreach (is_array($r['daten']) ? $r['daten'] : [] as $p) {
                $personen[($p['md'] ?? '') . '|' . ($p['v'] ?? '') . '|' . ($p['n'] ?? '')] = $p;
            }
        }
        $heute = self::jetzt()->setTime(0, 0);
        $tage = [];
        if ($g['zeitraum'] === 'heute') {
            $tage[] = $heute;
        } else {
            $mo = $heute->modify('-' . ((int)$heute->format('N') - 1) . ' days');
            for ($i = 0; $i < 7; $i++) {
                $tage[] = $mo->modify('+' . $i . ' days');
            }
        }
        $zeilen = [];
        foreach ($tage as $tag) {
            $treffer = array_values(array_filter($personen, static fn(array $p): bool => ($p['md'] ?? '') === $tag->format('m-d')
                || (($p['md'] ?? '') === '02-29' && $tag->format('m-d') === '02-28' && !checkdate(2, 29, (int)$tag->format('Y')))));
            usort($treffer, static fn(array $a, array $b): int => [$a['v'], $a['n']] <=> [$b['v'], $b['n']]);
            foreach ($treffer as $p) {
                $name = $g['format'] === 'vorname' ? ($p['v'] !== '' ? $p['v'] : $p['n']) : trim($p['v'] . ' ' . $p['n']);
                if ($name === '') {
                    continue;
                }
                $zeilen[] = $g['zeitraum'] === 'heute' ? $name : self::WT_KURZ[(int)$tag->format('N')] . ' ' . $tag->format('d.m.') . ' ' . $name;
            }
        }
        return ['ok' => $ok, 'zeilen' => array_slice($zeilen, 0, 50), 'stand' => $stand, 'fehler' => $zeilen === [] ? $fehler : ''];
    }

    /** WMO-Wettercode → [Symbol, Text]. */
    private static function wetterCode(int $c): array
    {
        return match (true) {
            $c === 0 => ['☀', 'Sonnig'],
            $c === 1 => ['🌤', 'Meist sonnig'],
            $c === 2 => ['⛅', 'Teilweise bewölkt'],
            $c === 3 => ['☁', 'Bewölkt'],
            $c === 45 || $c === 48 => ['🌫', 'Nebel'],
            $c >= 51 && $c <= 57 => ['🌦', 'Nieselregen'],
            $c >= 61 && $c <= 67 => ['🌧', 'Regen'],
            $c >= 71 && $c <= 77 => ['🌨', 'Schnee'],
            $c >= 80 && $c <= 82 => ['🌦', 'Regenschauer'],
            $c === 85 || $c === 86 => ['🌨', 'Schneeschauer'],
            $c >= 95 => ['⛈', 'Gewitter'],
            default => ['', ''],
        };
    }

    private static function grad($v): string
    {
        return is_numeric($v) ? (string)(int)round((float)$v) . ' °C' : '–';
    }

    /** @return array{ok:bool,zeilen:list<string>,stand:int,fehler:string} */
    private static function wetter(array $df, bool $netz): array
    {
        $w = $df['wetter'];
        if ($w['lat'] === null || $w['lon'] === null) {
            return ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => 'kein_ort'];
        }
        $url = self::WETTER_URL . '?latitude=' . sprintf('%.4F', $w['lat']) . '&longitude=' . sprintf('%.4F', $w['lon'])
            . '&current=temperature_2m,weather_code&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max'
            . '&timezone=' . rawurlencode(self::zone()->getName()) . '&forecast_days=2';
        $r = KalenderQuelle::mitSpeicher('df|wetter|' . $url, $netz, static function () use ($url): array {
            $a = AussenAbruf::laden($url, ['schemata' => ['https'], 'zeit' => 8, 'maxBytes' => 262144, 'weiterleitungen' => 1]);
            $j = !empty($a['ok']) && (int)$a['status'] === 200 ? json_decode((string)($a['inhalt'] ?? ''), true) : null;
            if (!is_array($j) || !is_array($j['daily'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => 'wetter_nicht_erreichbar'];
            }
            $d = $j['daily'];
            return ['ok' => true, 'daten' => [
                'jetzt' => ['t' => $j['current']['temperature_2m'] ?? null, 'c' => $j['current']['weather_code'] ?? null],
                'tage' => [0, 1],
                'c' => array_slice((array)($d['weather_code'] ?? []), 0, 2),
                'max' => array_slice((array)($d['temperature_2m_max'] ?? []), 0, 2),
                'min' => array_slice((array)($d['temperature_2m_min'] ?? []), 0, 2),
                'regen' => array_slice((array)($d['precipitation_probability_max'] ?? []), 0, 2),
            ], 'fehler' => ''];
        }, self::TTL_WETTER);
        $d = is_array($r['daten']) ? $r['daten'] : [];
        if (!isset($d['c'])) {
            return ['ok' => false, 'zeilen' => [], 'stand' => 0, 'fehler' => $r['fehler'] ?: 'wetter_nicht_erreichbar'];
        }
        $i = $w['tag'] === 'morgen' ? 1 : 0;
        $zeilen = [];
        if ($w['ortZeigen'] && $w['ort'] !== '') {
            $zeilen[] = $w['ort'];
        }
        $sym = static fn($c): string => $w['symbol'] && is_numeric($c) && self::wetterCode((int)$c)[0] !== '' ? self::wetterCode((int)$c)[0] . ' ' : '';
        $txt = static fn($c): string => is_numeric($c) ? self::wetterCode((int)$c)[1] : '';
        $regen = $d['regen'][$i] ?? null;
        if ($i === 0) {
            $c = $d['jetzt']['c'] ?? ($d['c'][0] ?? null);
            $zeilen[] = trim($sym($c) . self::grad($d['jetzt']['t'] ?? null) . ($txt($c) !== '' ? ' · ' . $txt($c) : ''));
            $zeilen[] = 'Heute ' . self::grad($d['min'][0] ?? null) . ' bis ' . self::grad($d['max'][0] ?? null) . (is_numeric($regen) ? ' · Regen ' . (int)$regen . ' %' : '');
        } else {
            $c = $d['c'][1] ?? null;
            $zeilen[] = trim($sym($c) . 'Morgen' . ($txt($c) !== '' ? ' · ' . $txt($c) : ''));
            $zeilen[] = self::grad($d['min'][1] ?? null) . ' bis ' . self::grad($d['max'][1] ?? null) . (is_numeric($regen) ? ' · Regen ' . (int)$regen . ' %' : '');
        }
        return ['ok' => $r['ok'], 'zeilen' => $zeilen, 'stand' => $r['zeit'], 'fehler' => ''];
    }

    /**
     * Ort suchen (Editor, Quelle «Wetter»): Name → Koordinaten über die Ortssuche von Open-Meteo (ohne Schlüssel).
     *
     * @return array{orte:list<array{name:string,zusatz:string,lat:float,lon:float}>,fehler:string}
     */
    public static function orteSuchen(string $name): array
    {
        $name = mb_substr(trim($name), 0, 80);
        if (mb_strlen($name) < 2) {
            return ['orte' => [], 'fehler' => ''];
        }
        $url = self::ORT_URL . '?name=' . rawurlencode($name) . '&count=8&language=de&format=json';
        $r = KalenderQuelle::mitSpeicher('df|ort|' . mb_strtolower($name), true, static function () use ($url): array {
            $a = AussenAbruf::laden($url, ['schemata' => ['https'], 'zeit' => 8, 'maxBytes' => 262144, 'weiterleitungen' => 1]);
            $j = !empty($a['ok']) && (int)$a['status'] === 200 ? json_decode((string)($a['inhalt'] ?? ''), true) : null;
            if (!is_array($j)) {
                return ['ok' => false, 'daten' => [], 'fehler' => 'wetter_nicht_erreichbar'];
            }
            $aus = [];
            foreach (is_array($j['results'] ?? null) ? $j['results'] : [] as $o) {
                $lat = is_array($o) ? self::koordinate($o['latitude'] ?? null, 90.0) : null;
                $lon = is_array($o) ? self::koordinate($o['longitude'] ?? null, 180.0) : null;
                if ($lat === null || $lon === null) {
                    continue;
                }
                $zusatz = array_filter([self::text($o['admin1'] ?? '', 80), strtoupper(self::text($o['country_code'] ?? '', 2))]);
                $aus[] = ['name' => self::text($o['name'] ?? '', 120), 'zusatz' => implode(', ', $zusatz), 'lat' => $lat, 'lon' => $lon];
            }
            return ['ok' => true, 'daten' => $aus, 'fehler' => ''];
        }, 86400);
        return ['orte' => is_array($r['daten']) ? $r['daten'] : [], 'fehler' => $r['fehler']];
    }

    /* ------------------------------------------------------------------ Darstellung */

    /**
     * Inhalt für SlideRenderer: Zeilen als Text (wie ein Textfeld) mit Daten-Attributen für die Laufzeit.
     * Ohne Netz (Vorschaubilder): nur Zwischenspeicher.
     */
    public static function html(array $obj, bool $netz = false): string
    {
        $df = self::normalize($obj['df'] ?? null);
        $f = self::formatNormalize($obj['dfFormat'] ?? null);
        $q = $df['quelle'];
        $attr = ' data-sf-df="' . h($q) . '"';
        $zeilen = [];
        if ($q === 'uhr' || $q === 'datum') {
            $attr .= ' data-sf-df-tz="' . h(self::zone()->getName()) . '"';
            $attr .= $q === 'uhr' ? ' data-sf-df-sek="' . ($df['uhr']['sekunden'] ? '1' : '0') . '"' : ' data-sf-df-fmt="' . h($df['datum']['format']) . '"';
            $zeilen = self::daten($df, '', false)['zeilen'];
        } else {
            $k = self::schluessel($obj);
            if ($k !== null) {
                $attr .= ' data-sf-df-src="' . h(self::$basis . 'datenfeld.php?k=' . $k) . '" data-sf-df-takt="' . (int)$df['takt'] . '"';
                $zeilen = self::daten($df, (string)$obj['dfPerson'], $netz)['zeilen'];
            } elseif ($df['leerText'] !== '') {
                $zeilen = [$df['leerText']];
            }
        }
        $style = 'width:100%;height:100%;box-sizing:border-box;overflow:hidden;display:flex;flex-direction:column;'
            . 'justify-content:' . ['oben' => 'flex-start', 'mitte' => 'center', 'unten' => 'flex-end'][$f['vertikal']] . ';'
            . 'text-align:' . ['links' => 'left', 'mitte' => 'center', 'rechts' => 'right'][$f['ausrichtung']] . ';'
            . "font-family:'" . $f['schrift'] . "',sans-serif;font-size:" . $f['groesse'] . 'px;color:' . $f['farbe'] . ';'
            . 'font-weight:' . ($f['fett'] ? '700' : '400') . ';font-style:' . ($f['kursiv'] ? 'italic' : 'normal') . ';'
            . 'line-height:' . number_format($f['zeilenabstand'] / 100, 2, '.', '') . ';';
        $html = '<div class="sf-df"' . $attr . ' style="' . h($style) . '">';
        foreach ($zeilen as $z) {
            $html .= '<div class="sf-df-z" style="white-space:pre-wrap;overflow-wrap:anywhere;">' . h($z) . '</div>';
        }
        return $html . '</div>';
    }

    /** Hat die Objektliste ein Datenfeld (auch in Gruppen)? */
    public static function inObjekten(array $objekte): bool
    {
        foreach ($objekte as $o) {
            if (!is_array($o)) {
                continue;
            }
            if (($o['type'] ?? '') === 'datenfeld' || (($o['type'] ?? '') === 'group' && self::inObjekten(is_array($o['children'] ?? null) ? $o['children'] : []))) {
                return true;
            }
        }
        return false;
    }

    /** Datenfeld mit dieser id in den Folien suchen (auch in Gruppen). */
    public static function finden(array $slidesData, string $objId): ?array
    {
        $suche = static function (array $objekte) use (&$suche, $objId): ?array {
            foreach ($objekte as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (($o['id'] ?? null) === $objId && ($o['type'] ?? '') === 'datenfeld') {
                    return $o;
                }
                if (($o['type'] ?? '') === 'group' && is_array($o['children'] ?? null)) {
                    $t = $suche($o['children']);
                    if ($t !== null) {
                        return $t;
                    }
                }
            }
            return null;
        };
        foreach ($slidesData['slides'] ?? [] as $slide) {
            $t = $suche(is_array($slide['objects'] ?? null) ? $slide['objects'] : []);
            if ($t !== null) {
                return $t;
            }
        }
        return null;
    }

    /**
     * Laufzeit (ohne Inline-Handler, mit Nonce einsetzbar): Uhr/Datum jede Sekunde aus der Uhr des Geräts in der Zone des Servers;
     * Datenfelder holen ihre Zeilen beim Erscheinen und dann im Takt (Minuten) über data-sf-df-src. Ersetzt nur, wenn sich der Text
     * ändert (kein Flackern); bei Fehler bleibt der alte Stand. Neu eingefügte Folien (Player ohne Neuladen) werden jede Sekunde erkannt.
     */
    public static function runtimeJs(): string
    {
        return <<<'JS'
(function(){if(window.__sfDf)return;window.__sfDf=1;
var WK=["So","Mo","Di","Mi","Do","Fr","Sa"],WL=["Sonntag","Montag","Dienstag","Mittwoch","Donnerstag","Freitag","Samstag"],
MO=["Januar","Februar","März","April","Mai","Juni","Juli","August","September","Oktober","November","Dezember"];
function zwei(n){return(n<10?"0":"")+n;}
function teile(tz){var d=new Date(),p={y:d.getFullYear(),m:d.getMonth()+1,t:d.getDate(),h:d.getHours(),mi:d.getMinutes(),s:d.getSeconds()};
try{if(tz)new Intl.DateTimeFormat("de-CH",{timeZone:tz,year:"numeric",month:"numeric",day:"numeric",hour:"numeric",minute:"numeric",second:"numeric",hourCycle:"h23"}).formatToParts(d).forEach(function(x){
var v=parseInt(x.value,10);if(x.type==="year")p.y=v;else if(x.type==="month")p.m=v;else if(x.type==="day")p.t=v;else if(x.type==="hour")p.h=v%24;else if(x.type==="minute")p.mi=v;else if(x.type==="second")p.s=v;});}catch(e){}
p.w=new Date(Date.UTC(p.y,p.m-1,p.t)).getUTCDay();return p;}
function setze(el,z){var k=z.join("\n");if(el.__sfDfK===k)return;el.__sfDfK=k;var st="white-space:pre-wrap;overflow-wrap:anywhere;";
while(el.firstChild)el.removeChild(el.firstChild);z.forEach(function(t){var d=document.createElement("div");d.className="sf-df-z";d.setAttribute("style",st);d.textContent=String(t);el.appendChild(d);});}
function uhr(el){var p=teile(el.getAttribute("data-sf-df-tz")),q=el.getAttribute("data-sf-df");
if(q==="uhr"){setze(el,[zwei(p.h)+":"+zwei(p.mi)+(el.getAttribute("data-sf-df-sek")==="1"?":"+zwei(p.s):"")]);return;}
var f=el.getAttribute("data-sf-df-fmt");setze(el,[f==="kurz"?zwei(p.t)+"."+zwei(p.m)+"."+p.y:f==="wochentag"?WK[p.w]+", "+zwei(p.t)+"."+zwei(p.m)+".":WL[p.w]+", "+p.t+". "+MO[p.m-1]+" "+p.y]);}
function lade(el){var u=el.getAttribute("data-sf-df-src");if(!u)return;
fetch(u,{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){
if(j&&Array.isArray(j.zeilen)&&(j.zeilen.length||!j.fehler))setze(el,j.zeilen.slice(0,60));}).catch(function(){});}
function takt(){Array.prototype.forEach.call(document.querySelectorAll('[data-sf-df="uhr"],[data-sf-df="datum"]'),uhr);
Array.prototype.forEach.call(document.querySelectorAll("[data-sf-df-src]"),function(el){if(el.__sfDf)return;el.__sfDf=1;
var m=Math.max(1,parseInt(el.getAttribute("data-sf-df-takt"),10)||5);setTimeout(function(){lade(el);},Math.random()*3000);
var iv=setInterval(function(){if(!document.documentElement.contains(el)){clearInterval(iv);return;}lade(el);},m*60000);});}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",takt);else takt();setInterval(takt,1000);})();
JS;
    }
}
