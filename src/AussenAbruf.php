<?php
/**
 * AussenAbruf — Abruf einer frei eingegebenen Adresse vom SlideForge-Server aus, mit harten Grenzen gegen SSRF (4.13.0).
 *
 * Eine gemeinsame Stelle für jeden Abruf nach aussen (Medium von URL, Prüfung «Webseite einbettbar?», iCal-Abruf des Kalenders …).
 * Wer eine Adresse vom Server aus holt, nimmt diese Klasse und baut keine eigene Prüfung daneben.
 *
 * Harte Grenzen (nicht abschaltbar, CLAUDE.md «Sperren»: nur Loopback/Metadaten/Grössenlimits):
 * - Schema nur http/https (Vorgabe; enger mit `schemata`), keine Zugangsdaten in der Adresse, Port nach `ports` (Vorgabe: alle).
 * - Der Host wird per DNS aufgelöst (A und AAAA); **jede** Adresse muss öffentlich sein, sonst wird nicht abgerufen.
 *   Gesperrt: 0/8, 10/8, 100.64/10 (CGNAT), 127/8, 169.254/16 (inkl. Metadaten 169.254.169.254), 172.16/12, 192.0.0/24,
 *   192.0.2/24, 192.168/16, 198.18/15, 198.51.100/24, 203.0.113/24, 224/4, 240/4; IPv6 ::, ::1, ::ffff:0:0/96 (Prüfung der
 *   eingebetteten IPv4), 64:ff9b::/96, 100::/64, 2001:db8::/32, 2002::/16, fc00::/7 (inkl. fd00:ec2::254), fe80::/10, fec0::/10, ff00::/8.
 * - curl verbindet nur mit der geprüften Adresse (CURLOPT_RESOLVE), damit eine zweite DNS-Antwort (Rebinding) nichts ändert;
 *   kein Proxy aus der Umgebung.
 * - Weiterleitungen folgt die Klasse selbst (nie CURLOPT_FOLLOWLOCATION), höchstens `weiterleitungen` (Vorgabe 3);
 *   jede Station wird neu geprüft.
 * - Gesamtzeit über alle Stationen `zeit` Sekunden (Vorgabe 5); Grösse höchstens `maxBytes` (Vorgabe 2 MB).
 *
 * Aufrufe:
 *   AussenAbruf::kopf($url, $opt)   nur Kopfzeilen (HEAD; lehnt der Server HEAD ab, GET mit Abbruch beim ersten Inhaltsbyte)
 *   AussenAbruf::laden($url, $opt)  Inhalt in den Speicher (`inhalt`) oder in eine Datei (`datei` => Pfad)
 *   AussenAbruf::ziel($url, $opt)   nur prüfen und auflösen, ohne Abruf
 *   AussenAbruf::ipOeffentlich($ip) eine einzelne Adresse prüfen
 * Rückgabe von kopf/laden: ['ok' => bool, 'fehler' => ''|'ungueltig'|'gesperrt'|'nicht_erreichbar'|'zu_gross'|'zu_viele_weiterleitungen',
 *   'status' => int, 'kopf' => [kleingeschriebener Name => list<string>], 'endUrl' => string, 'inhalt' => string (nur laden ohne datei)].
 * `ok` heisst: Antwort erhalten (auch 4xx/5xx); den Status wertet der Aufrufer aus.
 */
final class AussenAbruf
{
    public const MAX_WEITERLEITUNGEN = 3;
    public const ZEIT_SEKUNDEN = 5;
    public const MAX_BYTES = 2097152;

    private const GESPERRT_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];
    private const GESPERRT_V6 = [
        '::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /**
     * Adresse prüfen und auflösen.
     * @param array{schemata?: list<string>, ports?: list<int>|null} $opt
     * @return array{url: string, schema: string, host: string, port: int, ips: list<string>}|null  null = ungültig oder gesperrt
     */
    public static function ziel(string $url, array $opt = []): ?array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return null;
        }
        $p = parse_url($url);
        if (!is_array($p)) {
            return null;
        }
        $schema = strtolower((string)($p['scheme'] ?? ''));
        $schemata = $opt['schemata'] ?? ['http', 'https'];
        if (!in_array($schema, ['http', 'https'], true) || !in_array($schema, $schemata, true)) {
            return null;
        }
        // Zugangsdaten in der Adresse sind ein Umgehungsmuster.
        if (isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $host = strtolower(trim((string)($p['host'] ?? ''), '[]'));
        if ($host === '') {
            return null;
        }
        $port = (int)($p['port'] ?? ($schema === 'https' ? 443 : 80));
        if ($port < 1 || $port > 65535) {
            return null;
        }
        $ports = $opt['ports'] ?? null;
        if (is_array($ports) && !in_array($port, $ports, true)) {
            return null;
        }
        $ips = self::adressen($host);
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::ipOeffentlich($ip)) {
                return null;
            }
        }
        return ['url' => $url, 'schema' => $schema, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    /** Öffentliche, routbare Adresse? (siehe Kopf: Sperrliste) */
    public static function ipOeffentlich(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 16) {
            // IPv4 in IPv6 (::ffff:a.b.c.d und ::a.b.c.d): die eingebettete IPv4 entscheidet.
            if (substr($bin, 0, 10) === str_repeat("\0", 10) && (substr($bin, 10, 2) === "\xff\xff" || substr($bin, 10, 2) === "\0\0")
                && substr($bin, 12) !== "\0\0\0\0" && substr($bin, 12) !== "\0\0\0\1") {
                return self::ipOeffentlich((string)inet_ntop(substr($bin, 12)));
            }
            foreach (self::GESPERRT_V6 as $netz) {
                if (self::imNetz($bin, $netz)) {
                    return false;
                }
            }
        } else {
            foreach (self::GESPERRT_V4 as $netz) {
                if (self::imNetz($bin, $netz)) {
                    return false;
                }
            }
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** @return list<string> alle Adressen (A und AAAA) des Hosts; ein IP-Literal sich selbst */
    public static function adressen(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if (preg_match('/^[a-z0-9.-]{1,253}$/i', $host) !== 1) {
            return [];
        }
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $rec) {
            if (!empty($rec['ipv6'])) {
                $ips[] = (string)$rec['ipv6'];
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * Nur Kopfzeilen holen.
     * @param array{schemata?: list<string>, ports?: list<int>|null, zeit?: int, weiterleitungen?: int} $opt
     */
    public static function kopf(string $url, array $opt = []): array
    {
        return self::abruf($url, $opt, 'kopf');
    }

    /**
     * Inhalt holen: in den Speicher oder mit `datei` in eine Datei (wird je Station neu geschrieben).
     * @param array{schemata?: list<string>, ports?: list<int>|null, zeit?: int, weiterleitungen?: int, maxBytes?: int, datei?: string} $opt
     */
    public static function laden(string $url, array $opt = []): array
    {
        return self::abruf($url, $opt, 'laden');
    }

    /** Relative Location-Angabe gegen die Basis auflösen; null, wenn nicht möglich. */
    public static function absolut(string $basis, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return $location;
        }
        $p = parse_url($basis);
        if (!is_array($p) || empty($p['host']) || empty($p['scheme'])) {
            return null;
        }
        $host = str_contains((string)$p['host'], ':') && !str_starts_with((string)$p['host'], '[') ? '[' . $p['host'] . ']' : (string)$p['host'];
        $ursprung = $p['scheme'] . '://' . $host . (isset($p['port']) ? ':' . (int)$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return $p['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $ursprung . $location;
        }
        $pfad = (string)($p['path'] ?? '/');
        if (str_starts_with($location, '?')) {
            return $ursprung . $pfad . $location;
        }
        $ordner = substr($pfad, 0, (int)strrpos($pfad, '/') + 1);
        return $ursprung . ($ordner === '' ? '/' : $ordner) . $location;
    }

    private static function abruf(string $url, array $opt, string $art): array
    {
        $ergebnis = ['ok' => false, 'fehler' => '', 'status' => 0, 'kopf' => [], 'endUrl' => $url];
        if (!function_exists('curl_init')) {
            $ergebnis['fehler'] = 'nicht_erreichbar';
            return $ergebnis;
        }
        $maxHops = max(0, min(self::MAX_WEITERLEITUNGEN, (int)($opt['weiterleitungen'] ?? self::MAX_WEITERLEITUNGEN)));
        $ende = microtime(true) + max(1, min(60, (int)($opt['zeit'] ?? self::ZEIT_SEKUNDEN)));
        $maxBytes = max(1, (int)($opt['maxBytes'] ?? self::MAX_BYTES));

        for ($hop = 0; $hop <= $maxHops; $hop++) {
            $ziel = self::ziel($url, $opt);
            if ($ziel === null) {
                $schema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
                $ergebnis['fehler'] = (in_array($schema, ['http', 'https'], true) && (string)parse_url($url, PHP_URL_HOST) !== '') ? 'gesperrt' : 'ungueltig';
                $ergebnis['endUrl'] = $url;
                return $ergebnis;
            }
            $rest = (int)(($ende - microtime(true)) * 1000);
            if ($rest < 200) {
                $ergebnis['fehler'] = 'nicht_erreichbar';
                return $ergebnis;
            }
            $antwort = self::einzeln($ziel, $art, $rest, $maxBytes, $opt['datei'] ?? null);
            if ($art === 'kopf' && $antwort['ok'] && in_array($antwort['status'], [400, 403, 405, 501], true)) {
                // Manche Server lehnen HEAD ab: GET, Abbruch beim ersten Inhaltsbyte.
                $rest = (int)(($ende - microtime(true)) * 1000);
                if ($rest >= 200) {
                    $antwort = self::einzeln($ziel, 'kopf-get', $rest, $maxBytes, null);
                }
            }
            if (!$antwort['ok']) {
                $ergebnis['fehler'] = $antwort['fehler'];
                $ergebnis['endUrl'] = $url;
                return $ergebnis;
            }
            $status = $antwort['status'];
            $location = $antwort['kopf']['location'][0] ?? '';
            if ($status >= 300 && $status < 400 && $location !== '') {
                $naechste = self::absolut($url, $location);
                if ($naechste === null) {
                    $ergebnis['fehler'] = 'ungueltig';
                    return $ergebnis;
                }
                $url = $naechste;
                continue;
            }
            return ['ok' => true, 'fehler' => '', 'status' => $status, 'kopf' => $antwort['kopf'], 'endUrl' => $url]
                + ($art === 'laden' && !isset($opt['datei']) ? ['inhalt' => $antwort['inhalt']] : []);
        }
        $ergebnis['fehler'] = 'zu_viele_weiterleitungen';
        $ergebnis['endUrl'] = $url;
        return $ergebnis;
    }

    /** Ein Abruf ohne Weiterleitung, verbunden mit der geprüften Adresse. */
    private static function einzeln(array $ziel, string $art, int $restMs, int $maxBytes, ?string $datei): array
    {
        $kopf = [];
        $inhalt = '';
        $gelesen = 0;
        $zuGross = false;
        $fh = null;
        if ($art === 'laden' && $datei !== null) {
            $fh = @fopen($datei, 'wb');
            if ($fh === false) {
                return ['ok' => false, 'fehler' => 'nicht_erreichbar', 'status' => 0, 'kopf' => []];
            }
        }
        $ip = $ziel['ips'][0];
        $ch = curl_init($ziel['url']);
        $optionen = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $restMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($restMs, 3000),
            CURLOPT_USERAGENT => 'SlideForge/' . (defined('ASSET_VERSION') ? ASSET_VERSION : '0'),
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $zeile) use (&$kopf): int {
                $t = trim($zeile);
                if (stripos($t, 'HTTP/') === 0) {
                    $kopf = [];   // neue Antwort (z. B. nach 100 Continue)
                } elseif ($t !== '' && str_contains($t, ':')) {
                    [$name, $wert] = explode(':', $t, 2);
                    $name = strtolower(trim($name));
                    if (count($kopf) < 100) {
                        $kopf[$name][] = trim($wert);
                    }
                }
                return strlen($zeile);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $teil) use ($art, $fh, $maxBytes, &$inhalt, &$gelesen, &$zuGross): int {
                if ($art !== 'laden') {
                    return 0;   // nur Kopfzeilen: beim ersten Inhaltsbyte abbrechen
                }
                $gelesen += strlen($teil);
                if ($gelesen > $maxBytes) {
                    $zuGross = true;
                    return 0;
                }
                if ($fh !== null) {
                    return (int)fwrite($fh, $teil);
                }
                $inhalt .= $teil;
                return strlen($teil);
            },
        ];
        if (filter_var($ziel['host'], FILTER_VALIDATE_IP) === false) {
            // Nur mit der geprüften Adresse verbinden (kein zweites DNS, kein Rebinding).
            $optionen[CURLOPT_RESOLVE] = [$ziel['host'] . ':' . $ziel['port'] . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)];
        }
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $optionen[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $optionen[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($art === 'kopf') {
            $optionen[CURLOPT_NOBODY] = true;
        }
        curl_setopt_array($ch, $optionen);
        $ok = curl_exec($ch);
        $fehlerNr = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($fh !== null) {
            fclose($fh);
        }
        if ($zuGross) {
            return ['ok' => false, 'fehler' => 'zu_gross', 'status' => $status, 'kopf' => $kopf];
        }
        // Abbruch durch die Schreibfunktion (nur Kopf) ist gewollt: Kopfzeilen sind da.
        $abgebrochen = $art === 'kopf-get' && $fehlerNr === CURLE_WRITE_ERROR;
        if (($ok === false && !$abgebrochen) || $status === 0) {
            return ['ok' => false, 'fehler' => 'nicht_erreichbar', 'status' => $status, 'kopf' => $kopf];
        }
        return ['ok' => true, 'fehler' => '', 'status' => $status, 'kopf' => $kopf, 'inhalt' => $inhalt];
    }

    /** Liegt die binäre Adresse im Netz «a.b.c.d/n» bzw. «x::/n»? */
    private static function imNetz(string $bin, string $netz): bool
    {
        [$basis, $laenge] = explode('/', $netz, 2);
        $nb = @inet_pton($basis);
        if ($nb === false || strlen($nb) !== strlen($bin)) {
            return false;
        }
        $bits = (int)$laenge;
        $ganze = intdiv($bits, 8);
        if (substr($bin, 0, $ganze) !== substr($nb, 0, $ganze)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $maske = (0xff << (8 - $rest)) & 0xff;
        return (ord($bin[$ganze]) & $maske) === (ord($nb[$ganze]) & $maske);
    }
}
