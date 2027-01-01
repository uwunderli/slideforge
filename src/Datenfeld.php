<?php
declare(strict_types=1);

/**
 * Datenfeld (type 'datenfeld', 4.15.0, SignForge G5 «Lebende Inhalte»): ein Textfeld, dessen Inhalt aus einer Quelle kommt —
 * Termine (OfficeForge-Kalender), Geburtstage (Adressbücher in OfficeForge, dort legt PD die Personen ab), Uhr, Datum, Wetter.
 *
 * Modell am Objekt:
 *   df        Einstellungen der Quelle (normalize(); GLEICH aufgebaut wie SfDatenfeld.normalize in public/assets/js/sf-datenfeld.js)
 *   dfFormat  Schrift, Grösse, Farbe, Fett/Kursiv, Ausrichtung, Zeilenabstand (wie ein Textfeld)
 *
 * Daten holt immer der Server, nie der Browser: OfficeForge per AppCall **mit einer Person** (OF entscheidet die Rechte, keine Regel
 * hier), Wetter von Open-Meteo über AussenAbruf (SSRF-Schutz). Zwischenspeicher über KalenderQuelle::mitSpeicher. Woher die Person kommt:
 *   - Editor-Vorschau (api.php datenfeld_daten): die angemeldete Person, Einstellungen aus der Anfrage (Bearbeiten-Recht + CSRF).
 *   - Andere Apps (hooks/datenfeld.php, nur signierter AppCall): die Person, die die aufrufende App im signierten Pfad (`_ap`) nennt.
 *
 * Quelle «termin» (4.16.0, «Termin dieses Eintrags»): SlideForge holt nichts. Den Termin liefert der Gastgeber (SignForge: der Termin,
 * auf den die Bedingung des Ablauf-Eintrags getroffen hat) über dieselbe `window.SF_DATENFELD_URL?objekt=<id>` als
 * {termin:{titel, beginn, ende, ort, ganztag}|null, fehler}. Formatiert wird im Gerät (runtimeJs) nach der Vorlage
 * (`df.termin.vorlage`, Platzhalter {wann} {zeit} {ende} {titel} {ort} {datum}) und den Wörtern aus den Einstellungen (woerter()).
 * Die Wiedergabe (html/runtimeJs) trägt keine Person: das Laufzeitskript holt die Zeilen über die Adresse, die die Gastgeber-Seite in
 * `window.SF_DATENFELD_URL` vorgibt (SignForge: Gerätesitzung → hooks/datenfeld.php); ohne sie laufen nur Uhr und Datum.
 */
final class Datenfeld
{
    public const QUELLEN = ['termine', 'geburtstage', 'uhr', 'datum', 'wetter', 'termin', 'countdown'];
    /** Quellen, deren Daten der Server holt (Uhr/Datum rechnet der Browser). */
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

    /** Vorlage der Quelle «termin» (4.16.0, Urs 29.11.: «Morgen BibleStudy», «Heute Mitgliederversammlung»). */
    public const TERMIN_VORLAGE = '{wann} {zeit} · {titel}';

    /** Wörter für {wann} und {datum}, Vorgabe Deutsch; gepflegt in Einstellungen › Allgemein (Config `datenfeld_woerter`). Wochentage ab Montag. */
    public const WOERTER_STANDARD = [
        'jetzt' => 'Jetzt', 'heute' => 'Heute', 'morgen' => 'Morgen', 'uebermorgen' => 'Übermorgen',
        'tage' => ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'],
        'kurz' => ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'],
    ];

    public const FORMAT_STANDARD = [
        'schrift' => 'Open Sans', 'groesse' => 48, 'farbe' => '#ffffff', 'fett' => false, 'kursiv' => false,
        'ausrichtung' => 'links', 'vertikal' => 'oben', 'zeilenabstand' => 120,
    ];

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
        $te = is_array($d['termin'] ?? null) ? $d['termin'] : [];
        $cd = is_array($d['countdown'] ?? null) ? $d['countdown'] : [];
        $vorlage = is_scalar($te['vorlage'] ?? null) ? mb_substr(str_replace("\r", '', (string)$te['vorlage']), 0, 300) : '';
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
            'uhr' => ['sekunden' => !empty($u['sekunden']), 'stil' => self::wahl($u['stil'] ?? null, ['digital', 'analog', 'studio'], 'digital'),
                'akzent' => is_string($u['akzent'] ?? null) && preg_match('/^#[0-9a-f]{6}$/', strtolower(trim($u['akzent']))) === 1 ? strtolower(trim($u['akzent'])) : '#e53935'],
            'datum' => ['format' => self::wahl($da['format'] ?? null, ['lang', 'kurz', 'wochentag'], 'lang')],
            'wetter' => [
                'ort' => self::text($w['ort'] ?? '', 120),
                'lat' => $lat,
                'lon' => $lon,
                'tag' => self::wahl($w['tag'] ?? null, ['heute', 'morgen'], 'heute'),
                'symbol' => array_key_exists('symbol', $w) ? !empty($w['symbol']) : true,
                'ortZeigen' => !empty($w['ortZeigen']),
            ],
            'termin' => ['vorlage' => trim($vorlage) !== '' ? $vorlage : self::TERMIN_VORLAGE],
            'countdown' => self::cdNormalize($cd),
            'leerText' => self::text($d['leerText'] ?? '', 120),
            'takt' => self::zahl($d['takt'] ?? null, 5, 1, 1440),
        ];
    }

    /**
     * Countdown (4.17.0), gleich wie SfZeitwort.cdNormalize (sf-zeitwort.js): ziel fest|termin|taeglich, datum ISO, zeit HH:MM,
     * tage 0–6 ab Montag (leer = jeden Tag), halten Minuten nach Ablauf (täglich), format mmss|hhmmss|tage|minuten|vorlage, ende text|null|aus.
     * @return array<string,mixed>
     */
    public static function cdNormalize(array $c): array
    {
        $tage = [];
        foreach (is_array($c['tage'] ?? null) ? $c['tage'] : [] as $t) {
            if (is_numeric($t) && (int)$t >= 0 && (int)$t <= 6 && !in_array((int)$t, $tage, true)) {
                $tage[] = (int)$t;
            }
        }
        sort($tage);
        $zeit = is_string($c['zeit'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $c['zeit']) === 1 ? $c['zeit'] : '10:00';
        $datum = is_string($c['datum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $c['datum']) === 1 ? $c['datum'] : '';
        $str = static fn($v): string => is_scalar($v) ? mb_substr(str_replace("\r", '', (string)$v), 0, 120) : '';
        return [
            'ziel' => self::wahl($c['ziel'] ?? null, ['fest', 'termin', 'taeglich'], 'taeglich'),
            'datum' => $datum,
            'zeit' => $zeit,
            'tage' => $tage,
            'halten' => self::zahl($c['halten'] ?? null, 60, 0, 1440),
            'format' => self::wahl($c['format'] ?? null, ['mmss', 'hhmmss', 'tage', 'minuten', 'vorlage'], 'hhmmss'),
            'vorlage' => $str($c['vorlage'] ?? ''),
            'ende' => self::wahl($c['ende'] ?? null, ['text', 'null', 'aus'], 'null'),
            'endeText' => $str($c['endeText'] ?? ''),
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

    /**
     * Wörter für {wann}/{datum} aus den Einstellungen; Leeres und Fehlendes → Vorgabe (je Wort einzeln).
     *
     * @param mixed $roh null = aus Config lesen
     * @return array{jetzt:string,heute:string,morgen:string,uebermorgen:string,tage:list<string>,kurz:list<string>}
     */
    public static function woerter($roh = null): array
    {
        $w = is_array($roh) ? $roh : Config::get('datenfeld_woerter', []);
        $w = is_array($w) ? $w : [];
        $aus = [];
        foreach (self::WOERTER_STANDARD as $k => $std) {
            if (is_array($std)) {
                $liste = is_array($w[$k] ?? null) ? array_values($w[$k]) : [];
                $aus[$k] = [];
                foreach ($std as $i => $s) {
                    $v = self::text($liste[$i] ?? '', 40);
                    $aus[$k][] = $v !== '' ? $v : $s;
                }
            } else {
                $v = self::text($w[$k] ?? '', 40);
                $aus[$k] = $v !== '' ? $v : $std;
            }
        }
        return $aus;
    }

    private static function personGueltig(string $p): bool
    {
        return preg_match('/^[A-Za-z0-9._@:+-]{1,128}$/', $p) === 1;
    }

    /* ------------------------------------------------------------------ Zeit */

    public static function zone(): DateTimeZone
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
            'keine_person' => 'Keine Person für den Abruf genannt.',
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
        if ($q === 'termin' || $q === 'countdown') {
            // Den Termin kennt nur der Gastgeber; der Countdown läuft im Gerät (Datenfeld::runtimeJs) (SignForge-Ablauf); hier gibt es nichts zu holen.
            return ['ok' => true, 'zeilen' => [], 'stand' => time(), 'fehler' => ''];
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
                    $felder = [];   // 4.69.0: Felder des Kalenders (OfficeForge), für die Wahl der Angabe im Dynamischen Feld
                    foreach (array_slice(is_array($c['fieldSchema'] ?? null) ? $c['fieldSchema'] : [], 0, 80) as $f) {
                        $n = strtoupper((string)($f['name'] ?? ''));
                        if (preg_match('/^[A-Z0-9_]{1,40}$/', $n) === 1) {
                            $felder[] = ['name' => $n, 'label' => mb_substr((string)($f['label'] ?? $n), 0, 80), 'type' => mb_substr((string)($f['type'] ?? 'text'), 0, 20)];
                        }
                    }
                    $liste[] = ['id' => $c['id'], 'label' => mb_substr((string)($c['label'] ?? $c['id']), 0, 120), 'felder' => $felder];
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

    /** Feldwerte eines OF-Termins (Hook `events`): Anzeigename der Person bei Dienst-Feldern (`fieldNames`), sonst der Wert; nur Skalare. @return array<string,string> */
    private static function ofFelder(array $it): array
    {
        $aus = [];
        $namen = is_array($it['fieldNames'] ?? null) ? $it['fieldNames'] : [];
        foreach (array_slice(is_array($it['fields'] ?? null) ? $it['fields'] : [], 0, 80, true) as $fn => $fv) {
            $n = strtoupper((string)$fn);
            if (preg_match('/^[A-Z0-9_]{1,40}$/', $n) !== 1 || !is_scalar($fv)) {
                continue;
            }
            $v = trim((string)($namen[$fn] ?? $namen[$n] ?? $fv));
            if ($v !== '') {
                $aus[$n] = mb_substr($v, 0, 300);
            }
        }
        return $aus;
    }

    /**
     * Termine aus OfficeForge-Kalendern mit den Rechten einer Person (4.67.0, Dynamisches Feld: «Termin aus eigenem Kalender»).
     * @param list<string> $ids @return list<array{t:string,s:int,e:int,g:bool,o:string,d:string,k:string}> sortiert nach Beginn
     */
    public static function ofTermine(array $ids, int $von, int $bis, string $person, bool $netz): array
    {
        $ids = array_values(array_filter(array_map('strval', $ids), static fn(string $i): bool => $i !== ''));
        if ($ids === [] || !self::personGueltig($person)) {
            return [];
        }
        sort($ids);
        $zone = self::zone();
        $pfad = self::OF_KALENDER . '?action=events&from=' . (new DateTimeImmutable('@' . $von))->setTimezone($zone)->format('Y-m-d')
            . '&to=' . (new DateTimeImmutable('@' . $bis))->setTimezone($zone)->format('Y-m-d') . '&calendarIds=' . rawurlencode(implode(',', $ids));
        $r = KalenderQuelle::mitSpeicher('df|dynt|' . $person . '|' . $pfad, $netz, static function () use ($pfad, $person): array {
            $a = HubApp::call('officeforge', 'GET', $pfad, null, $person, 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['items'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => self::ofFehler($a)];
            }
            $aus = [];
            foreach (array_slice($j['items'], 0, 2000) as $it) {
                if (is_array($it)) {
                    $aus[] = ['t' => mb_substr((string)($it['title'] ?? ''), 0, 200), 's' => (string)($it['start'] ?? ''), 'e' => (string)($it['end'] ?? ''), 'g' => !empty($it['allDay']),
                        'o' => mb_substr((string)($it['location'] ?? ''), 0, 200), 'd' => mb_substr((string)($it['description'] ?? ''), 0, 1000),
                        'k' => mb_substr(implode(' · ', array_slice(array_filter(array_map('strval', is_array($it['tags'] ?? null) ? $it['tags'] : []), static fn($x) => $x !== ''), 0, 20)), 0, 400),
                        'f' => self::ofFelder($it)];
                }
            }
            return ['ok' => true, 'daten' => $aus, 'fehler' => ''];
        }, self::TTL_TERMINE);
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
            $liste[] = ['t' => (string)$it['t'], 's' => $s->getTimestamp(), 'e' => max($s->getTimestamp(), $e->getTimestamp()), 'g' => $g, 'o' => (string)$it['o'], 'd' => (string)$it['d'], 'k' => (string)$it['k'], 'f' => is_array($it['f'] ?? null) ? $it['f'] : []];
        }
        usort($liste, static fn(array $a, array $b): int => [$a['s'], !$a['g'], $a['t']] <=> [$b['s'], !$b['g'], $b['t']]);
        return $liste;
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
     * Inhalt für SlideRenderer: Platzhalter wie ein Textfeld mit Daten-Attributen für die Laufzeit (keine Person, keine Daten von OF).
     * Attribute: data-sf-df=<Quelle>, data-sf-df-id=<Objekt-ID>; Uhr/Datum: data-sf-df-tz, data-sf-df-sek bzw. data-sf-df-fmt;
     * Termine/Geburtstage/Wetter: data-sf-df-takt=<Minuten>. Uhr/Datum mit erstem Stand vom Server, sonst leer bis zum ersten Abruf.
     * Termin (4.16.0): data-sf-df-takt, data-sf-df-tz, data-sf-df-vorlage (Text), data-sf-df-woerter (JSON von woerter()); leer bis zum Abruf.
     * Countdown (4.17.0): data-sf-df-tz, data-sf-df-cd (JSON von cdNormalize); data-sf-df-takt nur mit Ziel «termin»; leer bis zur ersten Sekunde.
     */
    public static function html(array $obj): string
    {
        $df = self::normalize($obj['df'] ?? null);
        $f = self::formatNormalize($obj['dfFormat'] ?? null);
        $q = $df['quelle'];
        $oid = (string)($obj['id'] ?? '');
        $attr = ' data-sf-df="' . h($q) . '"' . (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $oid) === 1 ? ' data-sf-df-id="' . h($oid) . '"' : '');
        $zeilen = [];
        if ($q === 'uhr' || $q === 'datum') {
            $attr .= ' data-sf-df-tz="' . h(self::zone()->getName()) . '"';
            $attr .= $q === 'uhr' ? ' data-sf-df-sek="' . ($df['uhr']['sekunden'] ? '1' : '0') . '"' : ' data-sf-df-fmt="' . h($df['datum']['format']) . '"';
            $zeilen = self::daten($df, '', false)['zeilen'];
            if ($q === 'uhr' && $df['uhr']['stil'] !== 'digital') {
                // 4.26.0: Analog/Studio zeichnet die Laufzeit auf ein Canvas (SfZeitwort.uhrZeichnen), kein Text.
                $attr .= ' data-sf-df-stil="' . h($df['uhr']['stil']) . '" data-sf-df-akz="' . h($df['uhr']['akzent']) . '"';
                $zeilen = [];
            }
        } else {
            if ($q !== 'countdown' || $df['countdown']['ziel'] === 'termin') {
                $attr .= ' data-sf-df-takt="' . (int)$df['takt'] . '"';
            }
            if ($q === 'countdown') {
                // 4.17.0: Countdown im Gerät; Takt/Abruf nur für das Ziel «Beginn des Termins».
                $attr .= ' data-sf-df-tz="' . h(self::zone()->getName()) . '"'
                    . ' data-sf-df-cd="' . h((string)json_encode($df['countdown'], JSON_UNESCAPED_UNICODE)) . '"';
            }
            if ($q === 'termin') {
                $attr .= ' data-sf-df-tz="' . h(self::zone()->getName()) . '"'
                    . ' data-sf-df-vorlage="' . h($df['termin']['vorlage']) . '"'
                    . ' data-sf-df-woerter="' . h((string)json_encode(self::woerter(), JSON_UNESCAPED_UNICODE)) . '"';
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

    /**
     * Gemeinsame Zeit-/Wort-Rechnung (4.17.0, public/assets/js/sf-zeitwort.js → window.SfZeitwort) für Datenfeld und Dynamisches
     * Textfeld; Editor lädt dieselbe Datei. Eine Kopie im Speicher je Anfrage.
     */
    public static function zeitwortJs(): string
    {
        static $js = null;
        if ($js === null) {
            $roh = @file_get_contents(BASE_PATH . '/public/assets/js/sf-zeitwort.js');
            if (!is_string($roh) || $roh === '') {
                // Controller U3: nicht still ausfallen — im Hub-Log und in der Konsole des Geräts melden.
                HubApp::log('datenfeld.zeitwort_fehlt', ['datei' => 'public/assets/js/sf-zeitwort.js'], 'error');
                $roh = 'if(window.console)console.error("SlideForge: sf-zeitwort.js fehlt, Datenfeld und Dynamisches Textfeld bleiben leer.");';
            }
            $js = str_replace('</', '<\\/', $roh);
        }
        return $js;
    }

    /**
     * Laufzeit (ohne Inline-Handler, mit Nonce einsetzbar): Uhr/Datum jede Sekunde aus der Uhr des Geräts in der Zone des Servers.
     * Termine/Geburtstage/Wetter nur, wenn die Gastgeber-Seite `window.SF_DATENFELD_URL` (String) setzt: GET <URL>[?|&]objekt=<Objekt-ID>
     * beim Erscheinen und dann im Takt (Minuten); erwartet {zeilen:[Text…], fehler:bool}. Ersetzt nur bei geändertem Text (kein Flackern),
     * bei Fehler bleibt der alte Stand. Neu eingefügte Folien (Player ohne Neuladen) werden jede Sekunde erkannt.
     * Termin (4.16.0): gleiche Adresse, erwartet {termin:{titel, beginn (ISO mit Zone), ende, ort, ganztag}|null, fehler}; termin:null
     * (ohne fehler) → Feld leer, bei fehler bleibt der alte Stand. Der Text wird jede Sekunde im Gerät neu gerechnet (Vorlage + Wörter),
     * damit «Jetzt/Heute/Morgen» bei Beginn und um Mitternacht ohne Abruf wechselt. {wann}: läuft (beginn ≤ jetzt < ende) → jetzt;
     * Tagesabstand in der Zone 0 → heute, 1 → morgen, 2 → übermorgen, 3–6 → Wochentag, sonst Kurzdatum «Do 4.12.»; ganztägig nie
     * «Jetzt», sondern «Heute» bis und mit letztem Tag (ende 00:00 gilt als ausschliesslich). {zeit}/{ende} HH:MM, ganztägig leer.
     */
    public static function runtimeJs(): string
    {
        return self::zeitwortJs() . "\n" . <<<'JS'
(function(){if(window.__sfDf)return;window.__sfDf=1;var Z=window.SfZeitwort;if(!Z)return;
function setze(el,z){var k=z.join("\n");if(el.__sfDfK===k)return;el.__sfDfK=k;var st="white-space:pre-wrap;overflow-wrap:anywhere;";
while(el.firstChild)el.removeChild(el.firstChild);z.forEach(function(t){var d=document.createElement("div");d.className="sf-df-z";d.setAttribute("style",st);d.textContent=String(t);el.appendChild(d);});}
function uhr(el){var p=Z.teile(el.getAttribute("data-sf-df-tz")),q=el.getAttribute("data-sf-df"),stil=el.getAttribute("data-sf-df-stil");
if(q==="uhr"&&stil&&Z.uhrZeichnen){var cv=el.__sfDfCv;if(!cv){while(el.firstChild)el.removeChild(el.firstChild);cv=document.createElement("canvas");cv.setAttribute("style","width:100%;height:100%;display:block");el.appendChild(cv);el.__sfDfCv=cv;}
var w=el.clientWidth||1,hh=el.clientHeight||1,k=Math.max(2,window.devicePixelRatio||1);if(cv.width!==Math.round(w*k)||cv.height!==Math.round(hh*k)){cv.width=Math.round(w*k);cv.height=Math.round(hh*k);}
var c=cv.getContext("2d");if(!c)return;var cs=getComputedStyle(el);c.setTransform(k,0,0,k,0,0);c.clearRect(0,0,w,hh);
Z.uhrZeichnen(c,w,hh,p,{stil:stil,sek:el.getAttribute("data-sf-df-sek")==="1",farbe:cs.color,akzent:el.getAttribute("data-sf-df-akz")||"",schriftCss:cs.fontFamily});return;}
if(q==="uhr"){setze(el,[Z.zwei(p.h)+":"+Z.zwei(p.mi)+(el.getAttribute("data-sf-df-sek")==="1"?":"+Z.zwei(p.s):"")]);return;}
setze(el,[Z.datumText(p,el.getAttribute("data-sf-df-fmt")||"lang")]);}
function woerter(el){if(el.__sfDfW)return el.__sfDfW;var w={};try{w=JSON.parse(el.getAttribute("data-sf-df-woerter")||"{}")||{};}catch(e){}
el.__sfDfW=Z.woerter(w);return el.__sfDfW;}
function termin(el){var v=Z.termin(el.__sfDfT,el.getAttribute("data-sf-df-tz"),woerter(el),new Date());if(!v){setze(el,[]);return;}
var z=String(el.getAttribute("data-sf-df-vorlage")||"").replace(/\{(wann|zeit|ende|titel|ort|datum)\}/g,function(m,k){return v[k];}).split("\n").map(function(x){return x.replace(/[ \t]{2,}/g," ").trim();}).filter(function(x){return x!=="";});
setze(el,z.slice(0,60));}
function cd(el){if(!el.__sfDfC){var c={};try{c=JSON.parse(el.getAttribute("data-sf-df-cd")||"{}")||{};}catch(e){}el.__sfDfC=Z.cdNormalize(c);}
var v=Z.countdown(el.__sfDfC,el.getAttribute("data-sf-df-tz"),new Date(),el.__sfDfT);setze(el,v===null||v===""?[]:[v]);}
function lade(el){var b=window.SF_DATENFELD_URL,id=el.getAttribute("data-sf-df-id");if(typeof b!=="string"||!b||!id)return;
fetch(b+(b.indexOf("?")===-1?"?":"&")+"objekt="+encodeURIComponent(id),{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){
if(!j)return;var q=el.getAttribute("data-sf-df");if(q==="termin"||q==="countdown"){if((j.termin&&typeof j.termin==="object")||(j.termin===null&&!j.fehler)){el.__sfDfT=j.termin;el.__sfDfHat=1;if(q==="termin")termin(el);else cd(el);}return;}
if(Array.isArray(j.zeilen)&&(j.zeilen.length||!j.fehler))setze(el,j.zeilen.slice(0,60));}).catch(function(){});}
function takt(){Array.prototype.forEach.call(document.querySelectorAll('[data-sf-df="uhr"],[data-sf-df="datum"]'),uhr);
Array.prototype.forEach.call(document.querySelectorAll('[data-sf-df="termin"]'),function(el){if(el.__sfDfHat)termin(el);});
Array.prototype.forEach.call(document.querySelectorAll('[data-sf-df="countdown"]'),cd);
if(typeof window.SF_DATENFELD_URL!=="string"||!window.SF_DATENFELD_URL)return;
Array.prototype.forEach.call(document.querySelectorAll("[data-sf-df-takt][data-sf-df-id]"),function(el){if(el.__sfDf)return;el.__sfDf=1;
var m=Math.max(1,parseInt(el.getAttribute("data-sf-df-takt"),10)||5);setTimeout(function(){lade(el);},Math.random()*3000);
var iv=setInterval(function(){if(!document.documentElement.contains(el)){clearInterval(iv);return;}lade(el);},m*60000);});}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",takt);else takt();setInterval(takt,1000);})();
JS;
    }
}
