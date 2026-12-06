<?php
declare(strict_types=1);

/**
 * Kalender-Objekt (type 'kalender', 4.13): Modell normalisieren, Zeitraum, Auswahl und Zeichnen als SVG.
 *
 * Das SVG ist in Editor (Konva-Bild über api.php kalender_daten) und Wiedergabe (inline, Takt über kalender.php) dasselbe.
 * normalize() ist GLEICH aufgebaut wie SfKalender.normalize in public/assets/js/sf-kalender.js — wer hier ändert, ändert dort mit.
 * Alle Texte gehen durch h(); Farben nur #rrggbb, Schriftname nur nach festem Muster.
 */
class KalenderRenderer
{
    public const FELDER = ['datum', 'zeit', 'ende', 'titel', 'ort', 'beschreibung', 'kategorie', 'kalender'];
    public const DARSTELLUNGEN = ['tabelle', 'liste', 'monat'];
    public const ZEITRAEUME = ['heute', 'woche', 'tage', 'monat', 'naechster_monat'];
    public const DATUM_FORMATE = ['TTT, TT.MM.', 'TT.MM.JJJJ', 'TT.MM.', 'TT.MM.JJ', 'TTTT, TT. MMMM'];
    public const ZEIT_FORMATE = ['HH:MM', 'HH:MM–HH:MM'];

    private const STANDARD_TITEL = [
        'datum' => 'Datum', 'zeit' => 'Zeit', 'ende' => 'Ende', 'titel' => 'Titel', 'ort' => 'Ort',
        'beschreibung' => 'Beschreibung', 'kategorie' => 'Kategorie', 'kalender' => 'Kalender',
    ];
    private const GEWICHT = ['datum' => 1.3, 'zeit' => 1.1, 'ende' => 0.9, 'titel' => 3.0, 'ort' => 2.0, 'beschreibung' => 3.0, 'kategorie' => 1.5, 'kalender' => 1.5];
    private const WT_KURZ = [1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    private const WT_LANG = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public const FORMAT_STANDARD = [
        'datum' => 'TTT, TT.MM.', 'zeit' => 'HH:MM',
        'schrift' => 'Open Sans', 'groesse' => 30, 'farbe' => '#ffffff',
        'kopfzeile' => true, 'kopfGroesse' => 30, 'kopfFarbe' => '#ffffff', 'kopfHg' => '#3a6c8d', 'kopfFett' => true,
        'hg' => '#000000', 'hgDeckkraft' => 0,
        'abwechselnd' => true, 'abwechselndFarbe' => '#ffffff',
        'linien' => true, 'linienFarbe' => '#ffffff',
        'heute' => true, 'heuteFarbe' => '#87b42b',
        'wochenende' => false, 'wochenendeFarbe' => '#3a6c8d',
        'rahmenFarbe' => '#ffffff', 'rahmenStaerke' => 0, 'rahmenRundung' => 8,
        'kategorieFarben' => true, 'leerText' => '',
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

    private static function farbe($v, string $def): string
    {
        $s = is_string($v) ? strtolower(trim($v)) : '';
        return preg_match('/^#[0-9a-f]{6}$/', $s) === 1 ? $s : $def;
    }

    public static function feldGueltig(string $f): bool
    {
        return in_array($f, self::FELDER, true) || preg_match('/^f:[A-Z0-9_]{1,40}$/', $f) === 1;
    }

    /**
     * Kalender-Teil eines Objekts in die feste Form bringen (fehlend/ungültig → Vorgabe).
     *
     * @return array{quelle:array,darstellung:string,spalten:list<array{feld:string,titel:string}>,zeitraum:array,maxEintraege:int,filter:array,kalFormat:array,takt:int}
     */
    /** @return array{kalender:list<string>,icals:list<array{url:string,name:string,farbe:string}>,farben:array<string,string>} */
    private static function quelleNorm(array $q, array $kal, bool $alt, string $art): array
    {
        $farbe = static fn($v): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) === 1 ? strtolower($v) : '';
        $icals = [];
        $roh = $alt ? ($art === 'ical' && (string)($q['url'] ?? '') !== '' ? [['url' => $q['url']]] : []) : $q['icals'];
        foreach ($roh as $i) {
            if (!is_array($i) || count($icals) >= 20) {
                continue;
            }
            $url = self::text(HubUrl::normalize(self::text($i['url'] ?? '', 2000)), 2000);   // Hub-Baustein «Adressfelder»
            $icals[] = ['url' => $url, 'name' => self::text($i['name'] ?? '', 60), 'farbe' => $farbe($i['farbe'] ?? '')];
        }
        if ($alt && $art === 'ical') {
            $kal = [];
        }
        $farben = [];
        foreach (is_array($q['farben'] ?? null) ? $q['farben'] : [] as $id => $f) {
            if (in_array((string)$id, $kal, true) && $farbe($f) !== '') {
                $farben[(string)$id] = $farbe($f);
            }
        }
        return ['kalender' => array_values($kal), 'icals' => $icals, 'farben' => $farben];
    }

    public static function normalize(array $o): array
    {
        $q = is_array($o['quelle'] ?? null) ? $o['quelle'] : [];
        /* 4.22.0 (Urs 30.11.): mehrere Kalender gemischt — OfficeForge-Kalender und iCal-Adressen, je mit Farbe.
           Alte Form {art, url, kalender}: es gilt nur die gewählte Art. */
        $alt = !is_array($q['icals'] ?? null);
        $art = ($q['art'] ?? '') === 'of' ? 'of' : 'ical';
        $kal = [];
        foreach (is_array($q['kalender'] ?? null) ? $q['kalender'] : [] as $id) {
            if (is_string($id) && preg_match('/^[A-Za-z0-9._:@-]{1,128}$/', $id) === 1 && !in_array($id, $kal, true)) {
                $kal[] = $id;
            }
            if (count($kal) >= 20) {
                break;
            }
        }
        $spalten = [];
        foreach (is_array($o['spalten'] ?? null) ? $o['spalten'] : [] as $s) {
            $feld = is_array($s) ? (string)($s['feld'] ?? '') : (is_string($s) ? $s : '');
            if (!self::feldGueltig($feld)) {
                continue;
            }
            $spalten[] = ['feld' => $feld, 'titel' => is_array($s) ? self::text($s['titel'] ?? '', 60) : '',
                'breite' => is_array($s) ? self::zahl($s['breite'] ?? 0, 0, 0, 90) : 0,
                'mitName' => is_array($s) && !empty($s['mitName'])];   // 4.24.0: «Thema: Josia»   // 4.23.0: Breite in % der Fläche, 0 = automatisch
            if (count($spalten) >= 8) {
                break;
            }
        }
        if ($spalten === []) {
            foreach (['datum', 'zeit', 'titel', 'ort'] as $f) {
                $spalten[] = ['feld' => $f, 'titel' => ''];
            }
        }
        $z = is_array($o['zeitraum'] ?? null) ? $o['zeitraum'] : [];
        $fi = is_array($o['filter'] ?? null) ? $o['filter'] : [];
        $f = is_array($o['kalFormat'] ?? null) ? $o['kalFormat'] : [];
        $d = self::FORMAT_STANDARD;
        $schrift = self::text($f['schrift'] ?? '', 60);
        $fmt = [
            'datum' => in_array($f['datum'] ?? null, self::DATUM_FORMATE, true) ? $f['datum'] : $d['datum'],
            'zeit' => in_array($f['zeit'] ?? null, self::ZEIT_FORMATE, true) ? $f['zeit'] : $d['zeit'],
            'schrift' => preg_match('/^[A-Za-z0-9 \-]{1,60}$/', $schrift) === 1 ? $schrift : $d['schrift'],
            'groesse' => self::zahl($f['groesse'] ?? null, $d['groesse'], 8, 200),
            'farbe' => self::farbe($f['farbe'] ?? null, $d['farbe']),
            'kopfzeile' => isset($f['kopfzeile']) ? (bool)$f['kopfzeile'] : $d['kopfzeile'],
            'kopfGroesse' => self::zahl($f['kopfGroesse'] ?? null, $d['kopfGroesse'], 8, 200),
            'kopfFarbe' => self::farbe($f['kopfFarbe'] ?? null, $d['kopfFarbe']),
            'kopfHg' => self::farbe($f['kopfHg'] ?? null, $d['kopfHg']),
            'kopfFett' => isset($f['kopfFett']) ? (bool)$f['kopfFett'] : $d['kopfFett'],
            'hg' => self::farbe($f['hg'] ?? null, $d['hg']),
            'hgDeckkraft' => self::zahl($f['hgDeckkraft'] ?? null, $d['hgDeckkraft'], 0, 100),
            'abwechselnd' => isset($f['abwechselnd']) ? (bool)$f['abwechselnd'] : $d['abwechselnd'],
            'abwechselndFarbe' => self::farbe($f['abwechselndFarbe'] ?? null, $d['abwechselndFarbe']),
            'linien' => isset($f['linien']) ? (bool)$f['linien'] : $d['linien'],
            'linienFarbe' => self::farbe($f['linienFarbe'] ?? null, $d['linienFarbe']),
            'heute' => isset($f['heute']) ? (bool)$f['heute'] : $d['heute'],
            'heuteFarbe' => self::farbe($f['heuteFarbe'] ?? null, $d['heuteFarbe']),
            'wochenende' => isset($f['wochenende']) ? (bool)$f['wochenende'] : $d['wochenende'],
            'wochenendeFarbe' => self::farbe($f['wochenendeFarbe'] ?? null, $d['wochenendeFarbe']),
            'rahmenFarbe' => self::farbe($f['rahmenFarbe'] ?? null, $d['rahmenFarbe']),
            'rahmenStaerke' => self::zahl($f['rahmenStaerke'] ?? null, $d['rahmenStaerke'], 0, 20),
            'rahmenRundung' => self::zahl($f['rahmenRundung'] ?? null, $d['rahmenRundung'], 0, 60),
            'kategorieFarben' => isset($f['kategorieFarben']) ? (bool)$f['kategorieFarben'] : $d['kategorieFarben'],
            'leerText' => self::text($f['leerText'] ?? '', 120),
        ];
        return [
            'quelle' => self::quelleNorm($q, $kal, $alt, $art),
            'darstellung' => in_array($o['darstellung'] ?? null, self::DARSTELLUNGEN, true) ? $o['darstellung'] : 'tabelle',
            'spalten' => $spalten,
            'zeitraum' => [
                'art' => in_array($z['art'] ?? null, self::ZEITRAEUME, true) ? $z['art'] : 'tage',
                'tage' => self::zahl($z['tage'] ?? null, 14, 1, 366),
            ],
            'maxEintraege' => self::zahl($o['maxEintraege'] ?? null, 10, 1, 100),
            'filter' => ['kategorie' => self::text($fi['kategorie'] ?? '', 100), 'stichwort' => self::text($fi['stichwort'] ?? '', 100)],
            'kalFormat' => $fmt,
            'takt' => self::zahl($o['takt'] ?? null, 5, 1, 1440),
        ];
    }

    /* ------------------------------------------------------------------ Zeitraum und Auswahl */

    private static function zone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get() ?: 'Europe/Zurich');
    }

    /**
     * Abrufzeitraum [von, bis). Monatsansicht: der ganze Monat (bzw. die angezeigten Wochen) ab Beginn des Zeitraums.
     *
     * @return array{0:int,1:int,2:DateTimeImmutable}  [von, bis, Monat der Monatsansicht]
     */
    public static function zeitraum(array $k, ?int $jetzt = null): array
    {
        $heute = (new DateTimeImmutable('@' . ($jetzt ?? time())))->setTimezone(self::zone())->setTime(0, 0);
        $art = $k['zeitraum']['art'];
        [$von, $bis] = match ($art) {
            'heute' => [$heute, $heute->modify('+1 day')],
            'woche' => [$heute->modify('-' . ((int)$heute->format('N') - 1) . ' days'), $heute->modify('-' . ((int)$heute->format('N') - 1) . ' days')->modify('+7 days')],
            'monat' => [$heute->modify('first day of this month'), $heute->modify('first day of next month')],
            'naechster_monat' => [$heute->modify('first day of next month'), $heute->modify('first day of next month')->modify('first day of next month')],
            default => [$heute, $heute->modify('+' . (int)$k['zeitraum']['tage'] . ' days')],
        };
        $monat = $von->modify('first day of this month');
        if ($k['darstellung'] === 'monat') {
            $ersterMontag = $monat->modify('-' . ((int)$monat->format('N') - 1) . ' days');
            return [$ersterMontag->getTimestamp(), $ersterMontag->modify('+42 days')->getTimestamp(), $monat];
        }
        return [$von->getTimestamp(), $bis->getTimestamp(), $monat];
    }

    /**
     * Filter, Vergangenes und Höchstzahl anwenden (Monatsansicht: ohne Höchstzahl, mit Vergangenem).
     *
     * @param list<array<string,mixed>> $eintraege
     * @return list<array<string,mixed>>
     */
    public static function auswahl(array $k, array $eintraege, ?int $jetzt = null): array
    {
        $jetzt ??= time();
        $kat = mb_strtolower($k['filter']['kategorie']);
        $wort = mb_strtolower($k['filter']['stichwort']);
        $aus = [];
        foreach ($eintraege as $e) {
            if ($k['darstellung'] !== 'monat' && (int)$e['ende'] <= $jetzt && !((int)$e['ende'] === (int)$e['start'] && (int)$e['start'] >= $jetzt)) {
                continue;   // vorbei
            }
            if ($kat !== '' && !str_contains(mb_strtolower($e['kategorie'] . ' ' . $e['kalender']), $kat)) {
                continue;
            }
            if ($wort !== '' && !str_contains(mb_strtolower($e['titel'] . ' ' . $e['beschreibung'] . ' ' . $e['ort']), $wort)) {
                continue;
            }
            $aus[] = $e;
            if ($k['darstellung'] !== 'monat' && count($aus) >= $k['maxEintraege']) {
                break;
            }
        }
        return $aus;
    }

    /**
     * Alles in einem: Einträge holen, auswählen. Für Editor (api.php), kalender.php und SlideRenderer.
     *
     * @return array{k:array,eintraege:list<array<string,mixed>>,stand:int,fehler:string,monat:DateTimeImmutable}
     */
    public static function daten(array $obj, bool $netz = true): array
    {
        $k = self::normalize($obj);
        [$von, $bis, $monat] = self::zeitraum($k);
        $r = KalenderQuelle::eintraege($k, $von, $bis, $netz);
        return ['k' => $k, 'eintraege' => self::auswahl($k, $r['eintraege']), 'stand' => $r['stand'], 'fehler' => $r['fehler'], 'monat' => $monat];
    }

    /* ------------------------------------------------------------------ Formatieren */

    private static function dt(int $ts): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $ts))->setTimezone(self::zone());
    }

    public static function datumText(int $ts, string $fmt): string
    {
        $d = self::dt($ts);
        return match ($fmt) {
            'TT.MM.JJJJ' => $d->format('d.m.Y'),
            'TT.MM.' => $d->format('d.m.'),
            'TT.MM.JJ' => $d->format('d.m.y'),
            'TTTT, TT. MMMM' => self::WT_LANG[(int)$d->format('N')] . ', ' . $d->format('j') . '. ' . self::MONATE[(int)$d->format('n')],
            default => self::WT_KURZ[(int)$d->format('N')] . ', ' . $d->format('d.m.'),
        };
    }

    public static function zeitText(array $e, string $fmt): string
    {
        if (!empty($e['ganztag'])) {
            return 'ganztägig';
        }
        $s = self::dt((int)$e['start'])->format('H:i');
        if ($fmt === 'HH:MM–HH:MM' && (int)$e['ende'] > (int)$e['start']) {
            return $s . '–' . self::dt((int)$e['ende'])->format('H:i');
        }
        return $s;
    }

    public static function feldText(array $e, string $feld, array $f): string
    {
        $wert = match ($feld) {
            'datum' => self::datumText((int)$e['start'], $f['datum']),
            'zeit' => self::zeitText($e, $f['zeit']),
            'ende' => !empty($e['ganztag']) ? '' : self::dt((int)$e['ende'])->format('H:i'),
            'titel' => (string)$e['titel'],
            'ort' => (string)$e['ort'],
            'beschreibung' => (string)$e['beschreibung'],
            'kategorie' => (string)$e['kategorie'],
            'kalender' => (string)$e['kalender'],
            default => str_starts_with($feld, 'f:') ? (string)($e['felder'][substr($feld, 2)] ?? '') : '',
        };
        return trim(preg_replace('/\s+/u', ' ', $wert) ?? $wert);
    }

    /** Zelleninhalt; mit «Feldname vor dem Wert» (4.24.0, Urs 30.11.) «Überschrift: Wert», leere Werte bleiben leer. */
    public static function zellText(array $e, array $sp, array $f): string
    {
        $t = self::feldText($e, $sp['feld'], $f);
        return $t !== '' && !empty($sp['mitName']) ? self::spaltenTitel($sp) . ': ' . $t : $t;
    }

    public static function spaltenTitel(array $s): string
    {
        if ($s['titel'] !== '') {
            return $s['titel'];
        }
        return self::STANDARD_TITEL[$s['feld']] ?? (str_starts_with($s['feld'], 'f:') ? substr($s['feld'], 2) : $s['feld']);
    }

    /** Auf die Breite kürzen (geschätzte Zeichenbreite wie TimelineRenderer). */
    private static function kuerzen(string $t, float $breite, float $groesse, bool $fett = false): string
    {
        $proZeichen = $groesse * ($fett ? 0.58 : 0.53);
        $max = (int)floor($breite / max(1.0, $proZeichen));
        if ($max <= 1) {
            return '';
        }
        return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    private static function txt(float $x, float $y, string $t, float $groesse, string $farbe, bool $fett = false, string $anker = 'start', float $deck = 1.0): string
    {
        return '<text x="' . self::num($x) . '" y="' . self::num($y) . '" font-size="' . self::num($groesse) . '" fill="' . $farbe . '"'
            . ($fett ? ' font-weight="700"' : '') . ($anker !== 'start' ? ' text-anchor="' . $anker . '"' : '')
            . ($deck < 1 ? ' fill-opacity="' . self::num($deck) . '"' : '') . ' dominant-baseline="central">' . h($t) . '</text>';
    }

    private static function rect(float $x, float $y, float $w, float $h, string $farbe, float $deck = 1.0): string
    {
        return '<rect x="' . self::num($x) . '" y="' . self::num($y) . '" width="' . self::num(max(0, $w)) . '" height="' . self::num(max(0, $h)) . '" fill="' . $farbe . '"'
            . ($deck < 1 ? ' fill-opacity="' . self::num($deck) . '"' : '') . '/>';
    }

    /* ------------------------------------------------------------------ Zeichnen */

    /** SVG des Kalenders in w×h. */
    public static function svg(array $k, array $eintraege, float $w, float $h, ?DateTimeImmutable $monat = null): string
    {
        $w = max(40.0, $w);
        $h = max(30.0, $h);
        $f = $k['kalFormat'];
        $r = min((float)$f['rahmenRundung'], $w / 2, $h / 2);
        $clip = 'sfk' . substr(hash('crc32b', json_encode($k) . $w . $h), 0, 8) . bin2hex(random_bytes(2));
        $innen = match ($k['darstellung']) {
            'liste' => self::liste($k, $eintraege, $w, $h),
            'monat' => self::monat($k, $eintraege, $w, $h, $monat ?? self::dt(time())->modify('first day of this month')),
            default => self::tabelle($k, $eintraege, $w, $h),
        };
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . self::num($w) . ' ' . self::num($h) . '" width="100%" height="100%" preserveAspectRatio="none"'
            . ' font-family="' . h($f['schrift']) . ', sans-serif">'
            . '<defs><clipPath id="' . $clip . '"><rect width="' . self::num($w) . '" height="' . self::num($h) . '" rx="' . self::num($r) . '"/></clipPath></defs>'
            . '<g clip-path="url(#' . $clip . ')">';
        if ($f['hgDeckkraft'] > 0) {
            $svg .= self::rect(0, 0, $w, $h, $f['hg'], $f['hgDeckkraft'] / 100);
        }
        $svg .= $innen . '</g>';
        if ($f['rahmenStaerke'] > 0) {
            $s = $f['rahmenStaerke'];
            $svg .= '<rect x="' . self::num($s / 2) . '" y="' . self::num($s / 2) . '" width="' . self::num(max(0, $w - $s)) . '" height="' . self::num(max(0, $h - $s)) . '"'
                . ' rx="' . self::num(max(0, $r - $s / 2)) . '" fill="none" stroke="' . $f['rahmenFarbe'] . '" stroke-width="' . self::num($s) . '"/>';
        }
        return $svg . '</svg>';
    }

    private static function leer(array $f, float $w, float $y, float $h): string
    {
        $t = $f['leerText'] !== '' ? $f['leerText'] : 'Keine Termine';
        return self::txt($w / 2, $y + $h / 2, self::kuerzen($t, $w * 0.9, $f['groesse']), $f['groesse'], $f['farbe'], false, 'middle', 0.7);
    }

    /**
     * Spaltenbreiten (4.23.0, Urs 30.11. «Spaltenbreite anpassen»): feste Spalten nehmen ihren Anteil in %; automatische Spalten
     * erhalten zuerst die Breite ihres längsten Inhalts (geschätzt wie kuerzen), der Rest verteilt sich nach Gewicht. Reicht der Platz
     * nicht, behalten kurze Spalten ihren Bedarf und lange werden schmaler.
     *
     * @return list<float>
     */
    private static function breiten(array $spalten, float $w, array $eintraege = [], array $f = [], float $pad = 0.0): array
    {
        $aus = array_fill(0, count($spalten), 0.0);
        $frei = $w;
        $auto = [];
        foreach ($spalten as $i => $sp) {
            $b = (int)($sp['breite'] ?? 0);
            if ($b > 0) {
                $aus[$i] = $w * $b / 100;
                $frei -= $aus[$i];
            } else {
                $auto[] = $i;
            }
        }
        if ($auto === []) {
            return $aus;
        }
        $frei = max(0.0, $frei);
        $bedarf = [];
        foreach ($auto as $i) {
            $sp = $spalten[$i];
            $n = $f !== [] && !empty($f['kopfzeile']) ? mb_strlen(self::spaltenTitel($sp)) * $f['kopfGroesse'] * ($f['kopfFett'] ? 0.58 : 0.53) : 0.0;
            if ($f !== []) {
                foreach (array_slice($eintraege, 0, 100) as $e) {
                    $n = max($n, mb_strlen(self::zellText($e, $sp, $f)) * $f['groesse'] * 0.53);
                }
            }
            $bedarf[$i] = $n > 0 ? $n + 2 * $pad + 2 : 0.0;
        }
        // Kurze Spalten (Datum, Zeit) bekommen ihren Bedarf ganz, solange er unter ihrem Anteil nach Gewicht liegt; den Rest teilen
        // sich die übrigen nach Gewicht (lange Titel werden gekürzt, nicht das Datum).
        $gew = static fn(int $i): float => self::GEWICHT[$spalten[$i]['feld']] ?? 2.0;
        $offen = $auto;
        $rest = $frei;
        $fertig = [];
        do {
            $weiter = false;
            $gs = array_sum(array_map($gew, $offen)) ?: 1.0;
            foreach ($offen as $n => $i) {
                if ($bedarf[$i] > 0 && $bedarf[$i] <= $rest * $gew($i) / $gs) {
                    $aus[$i] = $bedarf[$i];
                    $rest -= $bedarf[$i];
                    $fertig[] = $i;
                    unset($offen[$n]);
                    $weiter = true;
                    break;
                }
            }
        } while ($weiter && $offen !== []);
        $verteilen = $offen !== [] ? $offen : $fertig;
        $gs = array_sum(array_map($gew, $verteilen)) ?: 1.0;
        foreach ($verteilen as $i) {
            $aus[$i] += max(0.0, $rest) * $gew($i) / $gs;
        }
        return $aus;
    }

    private static function istHeute(int $ts): bool
    {
        return self::dt($ts)->format('Y-m-d') === self::dt(time())->format('Y-m-d');
    }

    private static function istWochenende(int $ts): bool
    {
        return (int)self::dt($ts)->format('N') >= 6;
    }

    /** Zeilenhintergrund: abwechselnd, Wochenende, Heute (in dieser Reihenfolge übereinander). */
    private static function zeilenHg(array $f, array $e, int $i, float $y, float $w, float $zh): string
    {
        $s = '';
        if ($f['abwechselnd'] && $i % 2 === 1) {
            $s .= self::rect(0, $y, $w, $zh, $f['abwechselndFarbe'], 0.08);
        }
        if ($f['wochenende'] && self::istWochenende((int)$e['start'])) {
            $s .= self::rect(0, $y, $w, $zh, $f['wochenendeFarbe'], 0.25);
        }
        if ($f['heute'] && self::istHeute((int)$e['start'])) {
            $s .= self::rect(0, $y, $w, $zh, $f['heuteFarbe'], 0.3);
        }
        if ($f['kategorieFarben'] && ($e['farbe'] ?? '') !== '') {
            $s .= self::rect(0, $y, max(4.0, $f['groesse'] * 0.18), $zh, $e['farbe']);
        }
        return $s;
    }

    private static function tabelle(array $k, array $eintraege, float $w, float $h): string
    {
        $f = $k['kalFormat'];
        $spalten = $k['spalten'];
        $pad = $f['groesse'] * 0.45;
        $breiten = self::breiten($spalten, $w, $eintraege, $f, $pad);
        $zh = $f['groesse'] * 1.6;
        $y = 0.0;
        $s = '';
        if ($f['kopfzeile']) {
            $kh = $f['kopfGroesse'] * 1.7;
            $s .= self::rect(0, 0, $w, $kh, $f['kopfHg']);
            $x = 0.0;
            foreach ($spalten as $i => $sp) {
                $s .= self::txt($x + $pad, $kh / 2, self::kuerzen(self::spaltenTitel($sp), $breiten[$i] - 2 * $pad, $f['kopfGroesse'], $f['kopfFett']), $f['kopfGroesse'], $f['kopfFarbe'], $f['kopfFett']);
                $x += $breiten[$i];
            }
            $y = $kh;
        }
        if ($eintraege === []) {
            return $s . self::leer($f, $w, $y, $h - $y);
        }
        foreach ($eintraege as $i => $e) {
            if ($y + $zh > $h + 0.5) {
                break;
            }
            $s .= self::zeilenHg($f, $e, $i, $y, $w, $zh);
            $x = 0.0;
            foreach ($spalten as $j => $sp) {
                $s .= self::txt($x + $pad, $y + $zh / 2, self::kuerzen(self::zellText($e, $sp, $f), $breiten[$j] - 2 * $pad, $f['groesse']), $f['groesse'], $f['farbe']);
                $x += $breiten[$j];
            }
            $y += $zh;
            if ($f['linien']) {
                $s .= self::rect(0, $y - 1, $w, 1, $f['linienFarbe'], 0.25);
            }
        }
        return $s;
    }

    /** Agenda: Datumskopf je Tag, darunter die Einträge mit den übrigen Spalten. */
    private static function liste(array $k, array $eintraege, float $w, float $h): string
    {
        $f = $k['kalFormat'];
        $spalten = array_values(array_filter($k['spalten'], static fn(array $s): bool => $s['feld'] !== 'datum'));
        if ($spalten === []) {
            $spalten = [['feld' => 'titel', 'titel' => '']];
        }
        $einzug = $f['groesse'] * 0.6;
        $pad = $f['groesse'] * 0.45;
        $breiten = self::breiten($spalten, $w - $einzug, $eintraege, ['kopfzeile' => false] + $f, $pad);
        $zh = $f['groesse'] * 1.55;
        $kh = $f['kopfGroesse'] * 1.6;
        if ($eintraege === []) {
            return self::leer($f, $w, 0, $h);
        }
        $s = '';
        $y = 0.0;
        $tag = '';
        $i = 0;
        foreach ($eintraege as $e) {
            $t = self::dt((int)$e['start'])->format('Y-m-d');
            if ($t !== $tag) {
                if ($y + $kh + $zh > $h + 0.5) {
                    break;
                }
                $tag = $t;
                if ($f['kopfzeile']) {
                    $s .= self::rect(0, $y, $w, $kh, $f['kopfHg']);
                }
                if ($f['heute'] && self::istHeute((int)$e['start'])) {
                    $s .= self::rect(0, $y, $w, $kh, $f['heuteFarbe'], 0.35);
                }
                $s .= self::txt($pad, $y + $kh / 2, self::kuerzen(self::datumText((int)$e['start'], $f['datum']), $w - 2 * $pad, $f['kopfGroesse'], $f['kopfFett']), $f['kopfGroesse'], $f['kopfFarbe'], $f['kopfFett']);
                $y += $kh;
                $i = 0;
            }
            if ($y + $zh > $h + 0.5) {
                break;
            }
            $s .= self::zeilenHg(array_merge($f, ['heute' => false]), $e, $i, $y, $w, $zh);
            $x = $einzug;
            foreach ($spalten as $j => $sp) {
                $s .= self::txt($x + $pad, $y + $zh / 2, self::kuerzen(self::zellText($e, $sp, $f), $breiten[$j] - 2 * $pad, $f['groesse']), $f['groesse'], $f['farbe']);
                $x += $breiten[$j];
            }
            $y += $zh;
            $i++;
            if ($f['linien']) {
                $s .= self::rect($einzug, $y - 1, $w - $einzug, 1, $f['linienFarbe'], 0.25);
            }
        }
        return $s;
    }

    /** Monatsansicht: Raster Mo–So, Einträge als Zeilen im Tag, «+n weitere» bei Platzmangel. */
    private static function monat(array $k, array $eintraege, float $w, float $h, DateTimeImmutable $monat): string
    {
        $f = $k['kalFormat'];
        $monat = $monat->setTime(0, 0);
        $ersterMontag = $monat->modify('-' . ((int)$monat->format('N') - 1) . ' days');
        $tageImMonat = (int)$monat->format('t');
        $wochen = (int)ceil(((int)$monat->format('N') - 1 + $tageImMonat) / 7);
        $s = '';
        $y0 = 0.0;
        if ($f['kopfzeile']) {
            $kh = $f['kopfGroesse'] * 1.6;
            $s .= self::rect(0, 0, $w, $kh * 2, $f['kopfHg']);
            $s .= self::txt($w / 2, $kh / 2, self::MONATE[(int)$monat->format('n')] . ' ' . $monat->format('Y'), $f['kopfGroesse'], $f['kopfFarbe'], $f['kopfFett'], 'middle');
            for ($t = 1; $t <= 7; $t++) {
                $s .= self::txt(($t - 0.5) * $w / 7, $kh * 1.5, self::WT_KURZ[$t], $f['kopfGroesse'] * 0.8, $f['kopfFarbe'], $f['kopfFett'], 'middle');
            }
            $y0 = $kh * 2;
        }
        $zw = $w / 7;
        $zhoehe = ($h - $y0) / max(1, $wochen);
        $nummer = $f['groesse'] * 0.8;
        $zeile = $f['groesse'] * 0.72;
        $zeilenH = $zeile * 1.35;
        // Einträge je Tag (mehrtägige an jedem Tag)
        $jeTag = [];
        foreach ($eintraege as $e) {
            $d = self::dt((int)$e['start'])->setTime(0, 0);
            $ende = max((int)$e['start'] + 1, (int)$e['ende']);
            for ($n = 0; $n < 42 && $d->getTimestamp() < $ende; $n++) {
                $jeTag[$d->format('Y-m-d')][] = $e;
                $d = $d->modify('+1 day');
            }
        }
        $heute = self::dt(time())->format('Y-m-d');
        for ($i = 0; $i < $wochen * 7; $i++) {
            $tag = $ersterMontag->modify('+' . $i . ' days');
            $x = ($i % 7) * $zw;
            $y = $y0 + intdiv($i, 7) * $zhoehe;
            $imMonat = $tag->format('n') === $monat->format('n');
            if ($f['wochenende'] && (int)$tag->format('N') >= 6) {
                $s .= self::rect($x, $y, $zw, $zhoehe, $f['wochenendeFarbe'], 0.25);
            } elseif ($f['abwechselnd'] && intdiv($i, 7) % 2 === 1) {
                $s .= self::rect($x, $y, $zw, $zhoehe, $f['abwechselndFarbe'], 0.08);
            }
            if ($f['heute'] && $tag->format('Y-m-d') === $heute) {
                $s .= self::rect($x, $y, $zw, $zhoehe, $f['heuteFarbe'], 0.3);
            }
            if ($f['linien']) {
                $s .= '<rect x="' . self::num($x) . '" y="' . self::num($y) . '" width="' . self::num($zw) . '" height="' . self::num($zhoehe) . '" fill="none" stroke="'
                    . $f['linienFarbe'] . '" stroke-opacity="0.25" stroke-width="1"/>';
            }
            $s .= self::txt($x + $nummer * 0.4, $y + $nummer * 0.75, $tag->format('j'), $nummer, $f['farbe'], true, 'start', $imMonat ? 1.0 : 0.4);
            $liste = $jeTag[$tag->format('Y-m-d')] ?? [];
            $platz = (int)floor(($zhoehe - $nummer * 1.5) / $zeilenH);
            $n = count($liste);
            $zeigen = $n > $platz ? max(0, $platz - 1) : $n;
            $yy = $y + $nummer * 1.5;
            for ($j = 0; $j < $zeigen; $j++) {
                $e = $liste[$j];
                $vor = empty($e['ganztag']) ? self::dt((int)$e['start'])->format('H:i') . ' ' : '';
                if ($f['kategorieFarben'] && ($e['farbe'] ?? '') !== '') {
                    $s .= self::rect($x + 2, $yy + 2, max(3.0, $zeile * 0.2), $zeilenH - 4, $e['farbe']);
                }
                $s .= self::txt($x + $zeile * 0.45, $yy + $zeilenH / 2, self::kuerzen($vor . $e['titel'], $zw - $zeile * 0.7, $zeile), $zeile, $f['farbe'], false, 'start', $imMonat ? 1.0 : 0.5);
                $yy += $zeilenH;
            }
            if ($n > $zeigen && $platz > 0) {
                $s .= self::txt($x + $zeile * 0.45, $yy + $zeilenH / 2, self::kuerzen('+' . ($n - $zeigen) . ' weitere', $zw - $zeile * 0.7, $zeile), $zeile, $f['farbe'], false, 'start', 0.7);
            }
        }
        return $s;
    }

    /* ------------------------------------------------------------------ Wiedergabe */

    /**
     * Inhalt für SlideRenderer: SVG inline; mit Präsentation zusätzlich die Quelle für das Nachladen im Takt (kalender.php).
     */
    public static function html(array $obj, float $w, float $h, ?string $praesentation, bool $netz): string
    {
        try {
            $d = self::daten($obj, $netz);
            $svg = self::svg($d['k'], $d['eintraege'], $w, $h, $d['monat']);
        } catch (Throwable $e) {
            HubApp::log('kalender.fehler', ['fehler' => $e->getMessage()], 'warning');
            return '';
        }
        $attr = '';
        $oid = (string)($obj['id'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $oid) === 1) {
            /* 4.41.0: Objekt-ID + Takt immer (Gastgeber-Vertrag SF_DATENFELD_URL, SignForge); `src` nur in SlideForge selbst. */
            $attr = ' data-sf-kal-id="' . h($oid) . '" data-sf-kal-takt="' . (int)$d['k']['takt'] . '"';
            if ($praesentation !== null && $praesentation !== '') {
                $attr .= ' data-sf-kal-src="' . h('kalender.php?id=' . rawurlencode($praesentation) . '&obj=' . rawurlencode($oid)) . '"';
            }
        }
        return '<div class="sf-kal"' . $attr . ' style="width:100%;height:100%;">' . $svg . '</div>';
    }

    /**
     * Laufzeit: lädt jedes Kalender-Objekt im Takt neu (fetch), bei Fehler bleibt der alte Stand. Öffentlich für den Render-Haken.
     */
    public static function js(): string
    {
        return <<<'JS'
(function(){if(window.__sfKal)return;window.__sfKal=1;
function neu(el,t){if(typeof t==="string"&&t.slice(0,4)==="<svg")el.innerHTML=t;}
function lade(el){var b=window.SF_DATENFELD_URL,id=el.getAttribute("data-sf-kal-id"),u=el.getAttribute("data-sf-kal-src");
if(typeof b==="string"&&b&&id){fetch(b+(b.indexOf("?")===-1?"?":"&")+"objekt="+encodeURIComponent(id)+"&art=kalender",{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw 0;return r.json();})
.then(function(j){if(j&&j.ok)neu(el,j.svg);}).catch(function(){});return;}
if(!u)return;
fetch(u+"&_="+Date.now(),{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw 0;return r.text();})
.then(function(t){neu(el,t);}).catch(function(){});}
function los(){Array.prototype.forEach.call(document.querySelectorAll("[data-sf-kal-id],[data-sf-kal-src]"),function(el){if(el.__sfKal)return;el.__sfKal=1;
var m=Math.max(1,parseInt(el.getAttribute("data-sf-kal-takt"),10)||5);
var iv=setInterval(function(){if(!document.documentElement.contains(el)){clearInterval(iv);return;}lade(el);},m*60000);});}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",los);else los();})();
JS;
    }

    /** Kalender-Objekt mit dieser id in den Folien suchen (auch in Gruppen). */
    public static function finden(array $slidesData, string $objId): ?array
    {
        $suche = static function (array $objekte) use (&$suche, $objId): ?array {
            foreach ($objekte as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (($o['id'] ?? null) === $objId && ($o['type'] ?? '') === 'kalender') {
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
}
