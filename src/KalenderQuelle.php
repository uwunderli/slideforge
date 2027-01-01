<?php
declare(strict_types=1);

/**
 * Kalender-Objekt (4.13): Termine holen — iCal-Adresse oder OfficeForge-Kalender (AppCall im App-Kontext, Systembenutzer).
 *
 * Daten holt immer der Server, nie der Browser. Zwischenspeicher je Quelle 5 min in data/cache/kalender; ist die Quelle nicht
 * erreichbar, gilt der letzte Stand (beliebig alt), damit die Wiedergabe nicht leer wird.
 *
 * iCal-Abruf über AussenAbruf (gemeinsame SSRF-Schutzstelle, 4.13.0: nur http/https, DNS-Prüfung aller Adressen inkl. jeder
 * Weiterleitung, festgenagelt per CURLOPT_RESOLVE, ohne Proxy) mit 10 s, 5 MB, höchstens 3 Weiterleitungen; dazu nur Content-Type
 * text/calendar oder text/plain und Inhalt BEGIN:VCALENDAR.
 */
class KalenderQuelle
{
    public const TTL = 300;
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const TIMEOUT = 10;
    private const MAX_REDIRECTS = 3;
    private const MAX_EVENTS = 20000;
    private const MAX_VORKOMMEN = 2000;
    private const OF_HAKEN = '/hooks/calendar-events.php';

    /* ------------------------------------------------------------------ Einstieg */

    /**
     * Einträge für ein normalisiertes Kalender-Objekt im Zeitraum [von, bis).
     *
     * @param bool $netz false = nur Zwischenspeicher (Vorschaubilder), kein Abruf
     * @return array{ok:bool,eintraege:list<array<string,mixed>>,stand:int,fehler:string}
     */
    public static function eintraege(array $k, int $von, int $bis, bool $netz = true): array
    {
        $q = $k['quelle'] ?? [];
        /* 4.22.0: alle gewählten Quellen zusammen (OfficeForge-Kalender + iCal-Adressen), je mit ihrer Farbe. */
        $teile = [];
        if (($q['kalender'] ?? []) !== []) {
            $teile[] = self::ofEintraege((array)$q['kalender'], $von, $bis, $netz, (array)($q['farben'] ?? []));
        }
        foreach ((array)($q['icals'] ?? []) as $ic) {
            $url = (string)($ic['url'] ?? '');
            if ($url === '') {
                continue;
            }
            $r = self::icalEvents($url, $netz);
            $name = (string)($ic['name'] ?? '') !== '' ? (string)$ic['name'] : (string)(parse_url($url, PHP_URL_HOST) ?: $url);
            $liste = [];
            foreach (self::expandieren($r['events'], $von, $bis) as $e) {
                $e['kalender'] = $name;
                if ((string)($ic['farbe'] ?? '') !== '') {
                    $e['farbe'] = (string)$ic['farbe'];
                }
                $liste[] = $e;
            }
            $teile[] = ['ok' => $r['ok'], 'eintraege' => $liste, 'stand' => $r['zeit'], 'fehler' => $r['fehler']];
        }
        if ($teile === []) {
            return ['ok' => false, 'eintraege' => [], 'stand' => 0, 'fehler' => 'keine_quelle'];
        }
        $alle = [];
        $ok = false;
        $stand = 0;
        $fehler = '';
        foreach ($teile as $t) {
            $alle = array_merge($alle, $t['eintraege']);
            $ok = $ok || $t['ok'];
            $stand = max($stand, (int)$t['stand']);
            if ($fehler === '' && $t['fehler'] !== '') {
                $fehler = $t['fehler'];
            }
        }
        usort($alle, static fn(array $a, array $b): int => [$a['start'], !$a['ganztag'], $a['titel']] <=> [$b['start'], !$b['ganztag'], $b['titel']]);
        return ['ok' => $ok, 'eintraege' => $alle, 'stand' => $stand, 'fehler' => $fehler];
    }

    /** Fehlercode als Satz für den Editor. */
    public static function fehlerText(string $code): string
    {
        return match ($code) {
            '' => '',
            'keine_adresse' => 'Keine Adresse eingetragen.',
            'adresse' => 'Die Adresse ist ungültig (nur http:// oder https://).',
            'gesperrt' => 'Diese Adresse zeigt auf ein internes Netz und wird nicht abgerufen.',
            'weiterleitungen' => 'Zu viele Weiterleitungen (höchstens 3).',
            'zu_gross' => 'Die Datei ist grösser als 5 MB.',
            'typ' => 'Die Adresse liefert keinen Kalender (text/calendar).',
            'kein_kalender' => 'Die Antwort ist keine iCal-Datei.',
            'keine_kalender' => 'Keine OfficeForge-Kalender gewählt.',
            'keine_quelle' => 'Kein Kalender gewählt.',
            'of_nicht_erreichbar' => 'OfficeForge ist nicht erreichbar.',
            'of_kein_zugriff' => 'OfficeForge lässt SlideForge diese Kalender nicht lesen.',
            'nur_zwischenspeicher' => 'Noch nicht abgerufen.',
            default => str_starts_with($code, 'http_') ? 'Die Quelle antwortet mit Fehler ' . substr($code, 5) . '.' : 'Die Quelle ist nicht erreichbar.',
        };
    }

    /* ------------------------------------------------------------------ Zwischenspeicher */

    private static function cacheDatei(string $schluessel): string
    {
        $dir = DATA_PATH . '/cache/kalender';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        return $dir . '/' . hash('sha256', $schluessel) . '.json';
    }

    /** @return array<string,mixed>|null */
    private static function cacheLesen(string $datei): ?array
    {
        if (!is_file($datei)) {
            return null;
        }
        $j = json_decode((string)@file_get_contents($datei), true);
        return is_array($j) ? $j : null;
    }

    private static function cacheSchreiben(string $datei, array $daten): void
    {
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) {
            @rename($tmp, $datei);
        } else {
            @unlink($tmp);
        }
    }

    /**
     * Gemeinsamer Ablauf: frischer Speicher → nehmen; sonst holen (eine Anfrage zugleich je Quelle, flock);
     * Fehlschlag → letzter Stand mit Fehlercode. Auch vom Datenfeld (4.15.0) genutzt, mit eigener Haltedauer `$ttl`.
     *
     * @param callable():array{ok:bool,daten:mixed,fehler:string} $holen
     * @return array{ok:bool,daten:mixed,zeit:int,fehler:string}
     */
    public static function mitSpeicher(string $schluessel, bool $netz, callable $holen, int $ttl = self::TTL): array
    {
        $datei = self::cacheDatei($schluessel);
        $alt = self::cacheLesen($datei);
        if ($alt !== null && (time() - (int)($alt['zeit'] ?? 0)) < $ttl) {
            return ['ok' => true, 'daten' => $alt['daten'] ?? [], 'zeit' => (int)$alt['zeit'], 'fehler' => ''];
        }
        if (!$netz) {
            return $alt !== null
                ? ['ok' => true, 'daten' => $alt['daten'] ?? [], 'zeit' => (int)$alt['zeit'], 'fehler' => '']
                : ['ok' => false, 'daten' => [], 'zeit' => 0, 'fehler' => 'nur_zwischenspeicher'];
        }
        $lock = @fopen($datei . '.lock', 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
            $neu = self::cacheLesen($datei);   // ein anderer Aufruf hat inzwischen geholt
            if ($neu !== null && (time() - (int)($neu['zeit'] ?? 0)) < $ttl) {
                flock($lock, LOCK_UN);
                fclose($lock);
                return ['ok' => true, 'daten' => $neu['daten'] ?? [], 'zeit' => (int)$neu['zeit'], 'fehler' => ''];
            }
        }
        try {
            $r = $holen();
            if ($r['ok']) {
                $zeit = time();
                self::cacheSchreiben($datei, ['zeit' => $zeit, 'daten' => $r['daten']]);
                return ['ok' => true, 'daten' => $r['daten'], 'zeit' => $zeit, 'fehler' => ''];
            }
            if ($alt !== null) {
                return ['ok' => false, 'daten' => $alt['daten'] ?? [], 'zeit' => (int)$alt['zeit'], 'fehler' => $r['fehler']];
            }
            return ['ok' => false, 'daten' => [], 'zeit' => 0, 'fehler' => $r['fehler']];
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /* ------------------------------------------------------------------ iCal */

    /** @return array{ok:bool,events:list<array<string,mixed>>,zeit:int,fehler:string} */
    private static function icalEvents(string $url, bool $netz): array
    {
        $r = self::mitSpeicher('ical|' . $url, $netz, static function () use ($url): array {
            $h = self::holen($url);
            if (!$h['ok']) {
                return ['ok' => false, 'daten' => [], 'fehler' => $h['fehler']];
            }
            if (stripos(ltrim($h['body'], "\xEF\xBB\xBF \r\n\t"), 'BEGIN:VCALENDAR') !== 0) {
                return ['ok' => false, 'daten' => [], 'fehler' => 'kein_kalender'];
            }
            return ['ok' => true, 'daten' => self::parsen($h['body']), 'fehler' => ''];
        });
        return ['ok' => $r['ok'], 'events' => is_array($r['daten']) ? $r['daten'] : [], 'zeit' => $r['zeit'], 'fehler' => $r['fehler']];
    }

    /**
     * Holt eine Adresse über AussenAbruf (gemeinsame SSRF-Schutzstelle, harte Grenzen dort) mit 10 s und 5 MB;
     * danach nur noch Status und Content-Type (text/calendar oder text/plain) prüfen.
     *
     * @return array{ok:bool,body:string,fehler:string}
     */
    public static function holen(string $url): array
    {
        $r = AussenAbruf::laden($url, ['zeit' => self::TIMEOUT, 'maxBytes' => self::MAX_BYTES, 'weiterleitungen' => self::MAX_REDIRECTS]);
        if (empty($r['ok'])) {
            $f = (string)($r['fehler'] ?? '');
            return ['ok' => false, 'body' => '', 'fehler' => match ($f) {
                'ungueltig' => 'adresse',
                'gesperrt' => 'gesperrt',
                'zu_gross' => 'zu_gross',
                'zu_viele_weiterleitungen' => 'weiterleitungen',
                default => 'netz',
            }];
        }
        $code = (int)($r['status'] ?? 0);
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'body' => '', 'fehler' => 'http_' . $code];
        }
        $typ = strtolower((string)(($r['kopf']['content-type'] ?? [''])[0] ?? ''));
        if (!in_array(trim(explode(';', $typ, 2)[0]), ['text/calendar', 'text/plain'], true)) {
            return ['ok' => false, 'body' => '', 'fehler' => 'typ'];
        }
        return ['ok' => true, 'body' => (string)($r['inhalt'] ?? ''), 'fehler' => ''];
    }

    /* ------------------------------------------------------------------ iCal parsen */

    /**
     * VEVENTs als flache Liste (noch nicht aufgelöst). Zeiten als lokale Zeichenkette + Zeitzone, damit Wiederholungen über
     * Sommerzeit-Wechsel richtig bleiben.
     *
     * @return list<array<string,mixed>>
     */
    public static function parsen(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/\n[ \t]/", '', $text) ?? $text;   // Zeilenfaltung
        $events = [];
        $ev = null;
        $tiefe = 0;
        foreach (explode("\n", $text) as $zeile) {
            if ($zeile === '') {
                continue;
            }
            $gross = strtoupper($zeile);
            if ($gross === 'BEGIN:VEVENT') {
                $ev = [];
                $tiefe = 0;
                continue;
            }
            if ($ev === null) {
                continue;
            }
            if (str_starts_with($gross, 'BEGIN:')) {
                $tiefe++;   // VALARM u. Ä. überspringen
                continue;
            }
            if (str_starts_with($gross, 'END:')) {
                if ($tiefe > 0) {
                    $tiefe--;
                    continue;
                }
                if ($gross === 'END:VEVENT') {
                    $e = self::eventAus($ev);
                    if ($e !== null) {
                        $events[] = $e;
                        if (count($events) >= self::MAX_EVENTS) {
                            break;
                        }
                    }
                    $ev = null;
                }
                continue;
            }
            if ($tiefe > 0) {
                continue;
            }
            $p = self::zeileZerlegen($zeile);
            if ($p !== null) {
                $ev[$p['name']][] = $p;
            }
        }
        return $events;
    }

    /** @return array{name:string,params:array<string,string>,wert:string}|null */
    private static function zeileZerlegen(string $zeile): ?array
    {
        // Name;PARAM=wert;PARAM="a:b":Wert — Doppelpunkt in Anführungszeichen gehört zum Parameter
        $len = strlen($zeile);
        $inQ = false;
        $pos = -1;
        for ($i = 0; $i < $len; $i++) {
            $c = $zeile[$i];
            if ($c === '"') {
                $inQ = !$inQ;
            } elseif ($c === ':' && !$inQ) {
                $pos = $i;
                break;
            }
        }
        if ($pos < 1) {
            return null;
        }
        $kopf = substr($zeile, 0, $pos);
        $wert = substr($zeile, $pos + 1);
        $stuecke = explode(';', $kopf);
        $name = strtoupper(array_shift($stuecke));
        $params = [];
        foreach ($stuecke as $s) {
            $kv = explode('=', $s, 2);
            if (count($kv) === 2) {
                $params[strtoupper($kv[0])] = trim($kv[1], '"');
            }
        }
        return ['name' => $name, 'params' => $params, 'wert' => $wert];
    }

    private static function textWert(string $v): string
    {
        return strtr($v, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']);
    }

    private static function standardZone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get() ?: 'Europe/Zurich');
    }

    private static function zone(string $tzid): DateTimeZone
    {
        $tzid = trim($tzid, "\"/ ");
        if ($tzid !== '') {
            try {
                return new DateTimeZone($tzid);
            } catch (Throwable) {
                $windows = [
                    'W. Europe Standard Time' => 'Europe/Zurich', 'Central Europe Standard Time' => 'Europe/Budapest',
                    'Romance Standard Time' => 'Europe/Paris', 'GMT Standard Time' => 'Europe/London', 'UTC' => 'UTC',
                    'Central European Standard Time' => 'Europe/Warsaw', 'E. Europe Standard Time' => 'Europe/Bucharest',
                ];
                if (isset($windows[$tzid])) {
                    return new DateTimeZone($windows[$tzid]);
                }
                if (preg_match('#([A-Za-z]+/[A-Za-z_]+)$#', $tzid, $m) === 1) {
                    try {
                        return new DateTimeZone($m[1]);
                    } catch (Throwable) {
                    }
                }
            }
        }
        return self::standardZone();
    }

    /**
     * Datum/Zeit-Wert → [DateTimeImmutable, ganztägig].
     *
     * @param array<string,string> $params
     * @return array{0:DateTimeImmutable,1:bool}|null
     */
    private static function zeitWert(string $wert, array $params): ?array
    {
        $wert = trim($wert);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $wert, $m) === 1 || strtoupper($params['VALUE'] ?? '') === 'DATE' && preg_match('/^(\d{4})(\d{2})(\d{2})/', $wert, $m) === 1) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1] . '-' . $m[2] . '-' . $m[3], self::standardZone());
            return $d ? [$d, true] : null;
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/i', $wert, $m) !== 1) {
            return null;
        }
        $zone = $m[7] !== '' ? new DateTimeZone('UTC') : self::zone((string)($params['TZID'] ?? ''));
        $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}", $zone);
        return $d ? [$d, false] : null;
    }

    private static function dauerSekunden(string $v): ?int
    {
        if (preg_match('/^([+-])?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', trim($v), $m) !== 1) {
            return null;
        }
        $s = ((int)($m[2] ?? 0)) * 604800 + ((int)($m[3] ?? 0)) * 86400 + ((int)($m[4] ?? 0)) * 3600 + ((int)($m[5] ?? 0)) * 60 + (int)($m[6] ?? 0);
        return ($m[1] ?? '') === '-' ? -$s : $s;
    }

    /** @param array<string,list<array{name:string,params:array<string,string>,wert:string}>> $ev */
    private static function eventAus(array $ev): ?array
    {
        $erst = static fn(string $n): ?array => $ev[$n][0] ?? null;
        $ds = $erst('DTSTART');
        if ($ds === null) {
            return null;
        }
        $start = self::zeitWert($ds['wert'], $ds['params']);
        if ($start === null) {
            return null;
        }
        [$sDt, $ganztag] = $start;
        if (strtoupper((string)($erst('STATUS')['wert'] ?? '')) === 'CANCELLED') {
            $abgesagt = true;
        }
        $dauer = null;
        $de = $erst('DTEND') ?? $erst('DUE');
        if ($de !== null) {
            $ende = self::zeitWert($de['wert'], $de['params']);
            if ($ende !== null) {
                $dauer = $ende[0]->getTimestamp() - $sDt->getTimestamp();
            }
        } elseif (($du = $erst('DURATION')) !== null) {
            $dauer = self::dauerSekunden($du['wert']);
        }
        if ($dauer === null || $dauer < 0) {
            $dauer = $ganztag ? 86400 : 0;
        }
        $exdates = [];
        foreach ($ev['EXDATE'] ?? [] as $x) {
            foreach (explode(',', $x['wert']) as $w) {
                $z = self::zeitWert($w, $x['params']);
                if ($z !== null) {
                    $exdates[] = $z[1] ? $z[0]->format('Y-m-d') : (string)$z[0]->getTimestamp();
                }
            }
        }
        $rid = null;
        if (($r = $erst('RECURRENCE-ID')) !== null) {
            $z = self::zeitWert($r['wert'], $r['params']);
            if ($z !== null) {
                $rid = $z[1] ? $z[0]->format('Y-m-d') : (string)$z[0]->getTimestamp();
            }
        }
        $farbe = strtolower(trim((string)($erst('COLOR')['wert'] ?? '')));
        if (preg_match('/^#[0-9a-f]{6}$/', $farbe) !== 1) {
            $farbe = '';
        }
        $kat = [];
        foreach ($ev['CATEGORIES'] ?? [] as $c) {
            foreach (preg_split('/(?<!\\\\),/', $c['wert']) ?: [] as $k) {
                $k = trim(self::textWert($k));
                if ($k !== '') {
                    $kat[] = $k;
                }
            }
        }
        return [
            'uid' => mb_substr((string)($erst('UID')['wert'] ?? ''), 0, 300),
            'lokal' => $sDt->format('Y-m-d H:i:s'),
            'tz' => $sDt->getTimezone()->getName(),
            'ganztag' => $ganztag,
            'dauer' => $dauer,
            'titel' => mb_substr(self::textWert((string)($erst('SUMMARY')['wert'] ?? '')), 0, 500),
            'ort' => mb_substr(self::textWert((string)($erst('LOCATION')['wert'] ?? '')), 0, 500),
            'beschreibung' => mb_substr(self::textWert((string)($erst('DESCRIPTION')['wert'] ?? '')), 0, 2000),
            'kategorie' => mb_substr(implode(', ', $kat), 0, 300),
            'farbe' => $farbe,
            'rrule' => ($rr = $erst('RRULE')) !== null ? mb_substr($rr['wert'], 0, 500) : '',
            'exdate' => array_slice($exdates, 0, 1000),
            'rid' => $rid,
            'abgesagt' => !empty($abgesagt),
        ];
    }

    /* ------------------------------------------------------------------ Wiederholungen */

    /**
     * Events → Einträge im Zeitraum [von, bis), Wiederholungen aufgelöst, Ausnahmen (EXDATE, RECURRENCE-ID) berücksichtigt.
     *
     * @param list<array<string,mixed>> $events
     * @return list<array<string,mixed>>
     */
    public static function expandieren(array $events, int $von, int $bis): array
    {
        $ersetzt = [];   // uid → [Schlüssel des ersetzten Vorkommens]
        foreach ($events as $e) {
            if (($e['rid'] ?? null) !== null && ($e['uid'] ?? '') !== '') {
                $ersetzt[$e['uid']][(string)$e['rid']] = true;
            }
        }
        $aus = [];
        foreach ($events as $e) {
            if (!empty($e['abgesagt'])) {
                continue;
            }
            try {
                $tz = new DateTimeZone((string)$e['tz']);
                $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$e['lokal'], $tz);
            } catch (Throwable) {
                continue;
            }
            if (!$start) {
                continue;
            }
            $dauer = (int)$e['dauer'];
            $starts = ($e['rrule'] ?? '') !== '' && ($e['rid'] ?? null) === null
                ? self::vorkommen($start, (string)$e['rrule'], $von - max(0, $dauer), $bis)
                : [$start];
            $ex = array_flip(array_map('strval', (array)($e['exdate'] ?? [])));
            foreach ($starts as $s) {
                $ts = $s->getTimestamp();
                $schluessel = !empty($e['ganztag']) ? $s->format('Y-m-d') : (string)$ts;
                if (($e['rid'] ?? null) === null && (isset($ex[$schluessel]) || isset($ersetzt[$e['uid'] ?? ''][$schluessel]))) {
                    continue;
                }
                $endeTs = !empty($e['ganztag']) ? $s->modify('+' . max(1, (int)round($dauer / 86400)) . ' days')->getTimestamp() : $ts + $dauer;
                if ($endeTs <= $von && $ts < $von || $ts >= $bis) {
                    continue;
                }
                if ($endeTs === $ts && $ts < $von) {
                    continue;
                }
                $aus[] = [
                    'start' => $ts, 'ende' => $endeTs, 'ganztag' => !empty($e['ganztag']),
                    'titel' => (string)$e['titel'], 'ort' => (string)$e['ort'], 'beschreibung' => (string)$e['beschreibung'],
                    'kategorie' => (string)$e['kategorie'], 'kalender' => '', 'farbe' => (string)$e['farbe'], 'felder' => [],
                ];
            }
        }
        usort($aus, static fn(array $a, array $b): int => [$a['start'], !$a['ganztag'], $a['titel']] <=> [$b['start'], !$b['ganztag'], $b['titel']]);
        return $aus;
    }

    private const WT = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    /**
     * Vorkommen einer RRULE (FREQ DAILY/WEEKLY/MONTHLY/YEARLY, INTERVAL, COUNT, UNTIL, BYDAY, BYMONTHDAY, BYMONTH) bis `bis`.
     * COUNT zählt ab dem ersten Vorkommen, auch vor dem Zeitraum.
     *
     * @return list<DateTimeImmutable>
     */
    public static function vorkommen(DateTimeImmutable $start, string $rrule, int $von, int $bis): array
    {
        $r = [];
        foreach (explode(';', strtoupper($rrule)) as $teil) {
            $kv = explode('=', $teil, 2);
            if (count($kv) === 2) {
                $r[trim($kv[0])] = trim($kv[1]);
            }
        }
        $freq = $r['FREQ'] ?? '';
        if (!in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            return [$start];
        }
        $intervall = max(1, (int)($r['INTERVAL'] ?? 1));
        $anzahl = isset($r['COUNT']) ? max(1, (int)$r['COUNT']) : 0;
        $bisTs = PHP_INT_MAX;
        if (isset($r['UNTIL'])) {
            $u = self::zeitWert($r['UNTIL'], []);
            if ($u !== null) {
                $bisTs = $u[1] ? $u[0]->modify('+1 day')->getTimestamp() - 1 : $u[0]->getTimestamp();
            }
        }
        $byDay = [];
        foreach (array_filter(explode(',', $r['BYDAY'] ?? '')) as $b) {
            if (preg_match('/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $b, $m) === 1) {
                $byDay[] = [(int)($m[1] ?? 0), self::WT[$m[2]]];
            }
        }
        $byMonthDay = array_values(array_filter(array_map('intval', array_filter(explode(',', $r['BYMONTHDAY'] ?? ''))), static fn(int $d): bool => $d !== 0 && abs($d) <= 31));
        $byMonth = array_values(array_filter(array_map('intval', array_filter(explode(',', $r['BYMONTH'] ?? ''))), static fn(int $m): bool => $m >= 1 && $m <= 12));

        [$h, $i, $s] = array_map('intval', explode(':', $start->format('H:i:s')));
        $startTs = $start->getTimestamp();
        $aus = [];
        $gezaehlt = 0;
        $tz = $start->getTimezone();
        $basisMontag = $start->modify('-' . ((int)$start->format('N') - 1) . ' days');
        $basisMonat = $start->modify('first day of this month');
        for ($p = 0; $p < 100000; $p++) {
            $kandidaten = [];
            if ($freq === 'DAILY') {
                $d = $start->modify('+' . ($p * $intervall) . ' days');
                if ((!$byDay || in_array((int)$d->format('N'), array_column($byDay, 1), true)) && (!$byMonth || in_array((int)$d->format('n'), $byMonth, true))) {
                    $kandidaten[] = $d;
                }
            } elseif ($freq === 'WEEKLY') {
                $woche = $basisMontag->modify('+' . ($p * $intervall * 7) . ' days');
                $tage = $byDay ? array_unique(array_column($byDay, 1)) : [(int)$start->format('N')];
                sort($tage);
                foreach ($tage as $wt) {
                    $d = $woche->modify('+' . ($wt - 1) . ' days');
                    $kandidaten[] = $d;
                }
            } elseif ($freq === 'MONTHLY') {
                $monat = $basisMonat->modify('+' . ($p * $intervall) . ' months');
                if (!$byMonth || in_array((int)$monat->format('n'), $byMonth, true)) {
                    $kandidaten = self::tageImMonat($monat, $byDay, $byMonthDay, (int)$start->format('j'));
                }
            } else {
                $jahr = (int)$start->format('Y') + $p * $intervall;
                foreach ($byMonth ?: [(int)$start->format('n')] as $mo) {
                    $monat = (new DateTimeImmutable('now', $tz))->setDate($jahr, $mo, 1);
                    foreach (self::tageImMonat($monat, $byDay, $byMonthDay, (int)$start->format('j')) as $d) {
                        $kandidaten[] = $d;
                    }
                }
            }
            usort($kandidaten, static fn($a, $b) => $a <=> $b);
            foreach ($kandidaten as $d) {
                $d = $d->setTime($h, $i, $s);
                $ts = $d->getTimestamp();
                if ($ts < $startTs) {
                    continue;
                }
                if ($ts > $bisTs || $ts >= $bis) {
                    return $aus;
                }
                $gezaehlt++;
                if ($anzahl && $gezaehlt > $anzahl) {
                    return $aus;
                }
                if ($ts >= $von) {
                    $aus[] = $d;
                    if (count($aus) >= self::MAX_VORKOMMEN) {
                        return $aus;
                    }
                }
            }
            // Ende auch dann, wenn ein Zeitraum keine Kandidaten hatte (z. B. 30. Februar)
            $periode = match ($freq) {
                'DAILY' => $start->modify('+' . ($p * $intervall) . ' days'),
                'WEEKLY' => $basisMontag->modify('+' . ($p * $intervall * 7) . ' days'),
                'MONTHLY' => $basisMonat->modify('+' . ($p * $intervall) . ' months'),
                default => $start->setDate((int)$start->format('Y') + $p * $intervall, 1, 1),
            };
            if ($periode->getTimestamp() >= $bis || $periode->getTimestamp() > $bisTs) {
                return $aus;
            }
        }
        return $aus;
    }

    /**
     * @param list<array{0:int,1:int}> $byDay
     * @param list<int> $byMonthDay
     * @return list<DateTimeImmutable>
     */
    private static function tageImMonat(DateTimeImmutable $monat, array $byDay, array $byMonthDay, int $startTag): array
    {
        $erster = $monat->setDate((int)$monat->format('Y'), (int)$monat->format('n'), 1);
        $tageZahl = (int)$erster->format('t');
        $aus = [];
        if ($byMonthDay) {
            foreach ($byMonthDay as $t) {
                $tag = $t > 0 ? $t : $tageZahl + 1 + $t;
                if ($tag >= 1 && $tag <= $tageZahl) {
                    $aus[$tag] = true;
                }
            }
        }
        if ($byDay) {
            $wtErster = (int)$erster->format('N');
            $treffer = [];
            foreach ($byDay as [$n, $wt]) {
                $alle = [];
                for ($tag = 1 + (($wt - $wtErster + 7) % 7); $tag <= $tageZahl; $tag += 7) {
                    $alle[] = $tag;
                }
                if ($n === 0) {
                    foreach ($alle as $tag) {
                        $treffer[$tag] = true;
                    }
                } else {
                    $idx = $n > 0 ? $n - 1 : count($alle) + $n;
                    if (isset($alle[$idx])) {
                        $treffer[$alle[$idx]] = true;
                    }
                }
            }
            $aus = $byMonthDay ? array_intersect_key($aus, $treffer) : $treffer;
        }
        if (!$byDay && !$byMonthDay && $startTag <= $tageZahl) {
            $aus[$startTag] = true;
        }
        $liste = [];
        foreach (array_keys($aus) as $tag) {
            $liste[] = $erster->setDate((int)$erster->format('Y'), (int)$erster->format('n'), (int)$tag);
        }
        return $liste;
    }

    /* ------------------------------------------------------------------ OfficeForge (App-Kontext) */

    /**
     * Geteilte OF-Kalender (ohne Eigentümer) mit Farbe und Feldern; Abruf als App (Systembenutzer, Entscheid Urs 29.11.).
     *
     * @return array{ok:bool,kalender:list<array<string,mixed>>,zeit:int,fehler:string}
     */
    public static function ofKalender(bool $netz = true): array
    {
        $r = self::mitSpeicher('of|kalender', $netz, static function (): array {
            $a = HubApp::call('officeforge', 'GET', self::OF_HAKEN . '?action=calendars', null, '', 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['calendars'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => in_array((int)$a['status'], [401, 403], true) ? 'of_kein_zugriff' : 'of_nicht_erreichbar'];
            }
            $liste = [];
            foreach ($j['calendars'] as $c) {
                if (!is_array($c) || !is_string($c['id'] ?? null) || $c['id'] === '') {
                    continue;
                }
                $felder = [];
                foreach (is_array($c['fieldSchema'] ?? null) ? $c['fieldSchema'] : [] as $f) {
                    $n = strtoupper((string)($f['name'] ?? ''));
                    if (preg_match('/^[A-Z0-9_]{1,40}$/', $n) === 1) {
                        // 4.22.1: an einen ChurchTools-Dienst gebundene Felder speichern die CT-Personennummer; Name kommt aus dem CT-Abzug.
                        $dienst = is_array($f['ct'] ?? null) && ($f['ct']['kind'] ?? '') === 'service' ? (int)($f['ct']['service'] ?? 0) : 0;
                        $felder[] = ['name' => $n, 'label' => mb_substr((string)($f['label'] ?? $n), 0, 80), 'dienst' => $dienst];
                    }
                }
                $farbe = strtolower((string)($c['color'] ?? ''));
                $liste[] = [
                    'id' => mb_substr((string)$c['id'], 0, 128),
                    'label' => mb_substr((string)($c['label'] ?? $c['id']), 0, 120),
                    'farbe' => preg_match('/^#[0-9a-f]{6}$/', $farbe) === 1 ? $farbe : '',
                    'felder' => $felder,
                ];
            }
            return ['ok' => true, 'daten' => $liste, 'fehler' => ''];
        });
        return ['ok' => $r['ok'], 'kalender' => is_array($r['daten']) ? $r['daten'] : [], 'zeit' => $r['zeit'], 'fehler' => $r['fehler']];
    }

    /**
     * Wert eines Dienst-Felds (CT-Personennummern, durch Komma getrennt) → Namen aus dem CT-Abzug von OfficeForge (assigned.items:
     * personId, name, stage). Abgesagte zählen nicht. Ohne Abzug oder ohne Treffer bleibt der Wert, wie er ist.
     */
    private static function dienstNamen(string $wert, mixed $items): string
    {
        if (!is_array($items)) {
            return $wert;
        }
        $namen = [];
        foreach ($items as $p) {
            if (is_array($p) && ($p['stage'] ?? '') !== 'declined' && trim((string)($p['name'] ?? '')) !== '') {
                $namen[(int)($p['personId'] ?? 0)] = trim((string)$p['name']);
            }
        }
        $aus = [];
        foreach (preg_split('/\s*[,;]\s*/', trim($wert)) ?: [] as $teil) {
            if ($teil === '') {
                continue;
            }
            $aus[] = ctype_digit($teil) && isset($namen[(int)$teil]) ? $namen[(int)$teil] : $teil;
        }
        return mb_substr(implode(', ', $aus), 0, 500);
    }

    /** @return array{ok:bool,eintraege:list<array<string,mixed>>,stand:int,fehler:string} */
    private static function ofEintraege(array $ids, int $von, int $bis, bool $netz, array $eigen = []): array
    {
        $ids = array_values(array_filter(array_map('strval', $ids), static fn(string $i): bool => $i !== ''));
        if ($ids === []) {
            return ['ok' => false, 'eintraege' => [], 'stand' => 0, 'fehler' => 'keine_kalender'];
        }
        sort($ids);
        $zone = self::standardZone();
        $vonTag = (new DateTimeImmutable('@' . $von))->setTimezone($zone)->format('Y-m-d');
        $bisTag = (new DateTimeImmutable('@' . $bis))->setTimezone($zone)->format('Y-m-d');
        $farben = [];
        $dienste = [];   // Kalender-ID => [Feldname => CT-Dienst-ID]
        foreach (self::ofKalender($netz)['kalender'] as $k) {
            $farben[$k['id']] = $k['farbe'];
            foreach ($k['felder'] ?? [] as $f) {
                if ((int)($f['dienst'] ?? 0) > 0) {
                    $dienste[$k['id']][$f['name']] = (int)$f['dienst'];
                }
            }
        }
        foreach ($eigen as $id => $f) {   // eigene Farbe je Kalender (4.22.0) vor der Farbe aus OfficeForge
            if (is_string($f) && preg_match('/^#[0-9a-f]{6}$/', $f) === 1) {
                $farben[(string)$id] = $f;
            }
        }
        $pfad = self::OF_HAKEN . '?from=' . rawurlencode($vonTag) . '&to=' . rawurlencode($bisTag) . '&calendarIds=' . rawurlencode(implode(',', $ids)) . '&include=ct';
        $r = self::mitSpeicher('of|' . $pfad, $netz, static function () use ($pfad): array {
            $a = HubApp::call('officeforge', 'GET', $pfad, null, '', 15);
            $j = is_array($a['json']) ? $a['json'] : [];
            if (empty($a['ok']) || empty($j['ok']) || !is_array($j['items'] ?? null)) {
                return ['ok' => false, 'daten' => [], 'fehler' => in_array((int)$a['status'], [401, 403], true) ? 'of_kein_zugriff' : 'of_nicht_erreichbar'];
            }
            return ['ok' => true, 'daten' => array_slice($j['items'], 0, self::MAX_EVENTS), 'fehler' => ''];
        });
        $aus = [];
        foreach (is_array($r['daten']) ? $r['daten'] : [] as $it) {
            if (!is_array($it)) {
                continue;
            }
            $ganztag = !empty($it['allDay']);
            try {
                $s = new DateTimeImmutable((string)($it['start'] ?? ''), $zone);
                $e = (string)($it['end'] ?? '') !== '' ? new DateTimeImmutable((string)$it['end'], $zone) : $s;
            } catch (Throwable) {
                continue;
            }
            if ($ganztag) {
                $s = $s->setTime(0, 0);
                $e = $e->setTime(0, 0);
                if ($e <= $s) {
                    $e = $s->modify('+1 day');
                }
            }
            $ts = $s->getTimestamp();
            $endeTs = max($ts, $e->getTimestamp());
            if ($ts >= $bis || ($endeTs <= $von && !($endeTs === $ts && $ts >= $von))) {
                continue;
            }
            $felder = [];
            foreach (is_array($it['fields'] ?? null) ? $it['fields'] : [] as $fn => $fv) {
                if (is_scalar($fv)) {
                    $felder[strtoupper((string)$fn)] = mb_substr((string)$fv, 0, 500);
                }
            }
            $cid = (string)($it['calendarId'] ?? '');
            foreach ($dienste[$cid] ?? [] as $fn => $sid) {
                if (isset($felder[$fn])) {
                    $felder[$fn] = self::dienstNamen($felder[$fn], $it['ct']['assigned'][(string)$sid]['items'] ?? null);
                }
            }
            $aus[] = [
                'start' => $ts, 'ende' => $endeTs, 'ganztag' => $ganztag,
                'titel' => mb_substr((string)($it['title'] ?? ''), 0, 500),
                'ort' => mb_substr((string)($it['location'] ?? ''), 0, 500),
                'beschreibung' => mb_substr((string)($it['description'] ?? ''), 0, 2000),
                'tags' => mb_substr(implode(' · ', array_slice(array_filter(array_map('strval', is_array($it['tags'] ?? null) ? $it['tags'] : []), static fn($x) => $x !== ''), 0, 20)), 0, 400),   // 4.66.0: für «auch in Tags suchen» (Marke {termin.*})
                'kategorie' => '',
                'kalender' => mb_substr((string)($it['calendarLabel'] ?? ''), 0, 200),
                'farbe' => $farben[$cid] ?? '',
                'felder' => $felder,
            ];
        }
        usort($aus, static fn(array $a, array $b): int => [$a['start'], !$a['ganztag'], $a['titel']] <=> [$b['start'], !$b['ganztag'], $b['titel']]);
        return ['ok' => $r['ok'], 'eintraege' => $aus, 'stand' => $r['zeit'], 'fehler' => $r['fehler']];
    }
}
