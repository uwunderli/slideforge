<?php
declare(strict_types=1);

/**
 * 4.21.0 Hintergrund-Video vorbereiten (Urs 30.11.: «ja, das bauen wir so»). Beim Speichern rechnet SlideForge für jedes
 * Hintergrund-Video mit Effekten eine fertige Wiedergabe-Datei, damit Präsentation, Presenter und Gerät (SignForge) das Video
 * nicht mehr live filtern, zoomen und springen müssen:
 *   Ausschnitt/Zoom (`ausschnitt`), Bildfilter ohne Überlagerung (`bildFilter`), Spiegeln (`spiegelH/V`), In/Out/Tempo (`vIn/vOut/vTempo`)
 *   → MP4 H.264 High yuv420p, Folienformat (höchstens 1920×1080 bzw. 1080×1920), ≤ 30 fps, CRF 22, +faststart, ohne Ton
 *   (Hintergrund-Videos laufen immer stumm, SlideRenderer::backgroundAttrs). Überlagerung (Farbe/Deckkraft) und alle Objekte bleiben live.
 *
 * Ablage: `assets/vorb-<h>.mp4` (+ Standbild `vorb-<h>.jpg`) der Arbeitskopie; <h> aus Einstellungen, Quelle (Name, Bytes) und Folienformat.
 * Abgeleitete Dateien: nicht in der Medienliste, nicht «unbenutzt», veraltete beim Speichern gelöscht. In die .cfs kommen sie nur mit
 * Verweis am Hintergrund (`vorbereitet {datei, poster, hash, quelle}`, nur im Paket gesetzt, CfsFile::pack) und nur, solange die Datei
 * unter der Paketgrenze bleibt (sonst Rückfall auf Live-Rechnen). `quelle` ist der Wert von `value` beim Packen: beide Felder laufen
 * durch dieselben Umschreibungen (asset.php → asset: → SignForge-Adresse), der Vergleich gilt darum überall.
 *
 * Ablauf: Workspace::save merkt Aufträge vor (keine Wartezeit), stösst die Haken-Kette über den Hub an (`api/cron-anstoss.php`,
 * Job `slideforge.aufraeumen`); hooks/takt.php macht je Aufruf einen Schritt (Ergebnis übernehmen, nächsten Arbeiter starten).
 * Arbeiter `scripts/vorbereiten.php` (CLI, losgelöst, höchstens einer: Sperre `data/vorbereiten/.lauf`), nice, -threads 2, Zeitlimit,
 * meldet Fortschritt im Task Manager und stösst am Ende die Kette wieder an. Fehler: Hub-Log `vorbereiten.fehler`, Medien › Hintergrund.
 */
final class Vorbereiten
{
    public const MAX_VERSUCHE = 3;
    private const PAUSE = 1800;
    private const START_GNADE = 90;
    private const VERSION = 'v1';
    private const DATEI_RE = '/^vorb-[0-9a-f]{16}\.(mp4|jpg)$/';
    private const ASSET_RE = '#(?:^|/)asset\.php\?id=([a-f0-9]+)&(?:amp;)?file=([^"&\\\\\s]+)$#';
    private const TASK = 'slideforge.vorbereiten:';

    public static function dir(): string
    {
        $d = DATA_PATH . '/vorbereiten';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d;
    }

    private static function auftraegeDatei(): string
    {
        return self::dir() . '/auftraege.json';
    }

    /** Abgeleitete Datei (vorbereitetes Video bzw. sein Standbild)? */
    public static function istAbgeleitet(string $name): bool
    {
        return preg_match(self::DATEI_RE, $name) === 1;
    }

    // ---------- Einstellungen und Namen ----------

    /**
     * Wirksame Einstellungen eines Hintergrund-Videos, die in die Datei gerechnet werden; null = keine (Live wie bisher).
     * @param array<string,mixed> $bg
     * @return array<string,mixed>|null
     */
    public static function einstellungen(array $bg): ?array
    {
        if (($bg['type'] ?? '') !== 'video' || !is_string($bg['value'] ?? null) || $bg['value'] === '') {
            return null;
        }
        $a = SlideRenderer::ausschnittOf($bg['ausschnitt'] ?? null);
        $f = SlideRenderer::bildFilterOf($bg['bildFilter'] ?? null);
        if ($f !== null) {
            unset($f['ueberlagerung']);
            if ($f['helligkeit'] === 0 && $f['kontrast'] === 0 && $f['saettigung'] === 0 && $f['unschaerfe'] === 0 && $f['schnellfilter'] === 'keiner') {
                $f = null;
            }
        }
        $sp = SlideRenderer::spiegelOf($bg);
        $z = SlideRenderer::videoZeitOf($bg);
        $zeit = $z['in'] > 0 || $z['out'] !== null || $z['tempo'] !== 1.0 ? $z : null;
        if ($a === null && $f === null && $sp === null && $zeit === null) {
            return null;
        }
        return ['a' => $a, 'f' => $f, 'sp' => $sp, 'z' => $zeit];
    }

    /** Hash der Einstellungen (Feld `vorbereitet.hash`). @param array<string,mixed> $e */
    public static function hash(array $e): string
    {
        return substr(sha1(self::VERSION . '|' . json_encode($e)), 0, 16);
    }

    /** Name des Mediums in dieser Präsentation aus `asset.php?id=<id>&file=<name>`, sonst null. @return array{0:string,1:string}|null */
    private static function lokal(string $value): ?array
    {
        if (preg_match(self::ASSET_RE, $value, $m) !== 1) {
            return null;
        }
        $n = rawurldecode(urldecode($m[2]));
        return $n !== '' && basename($n) === $n && !self::istAbgeleitet($n) && Presentation::exists($m[1]) ? [$m[1], $n] : null;
    }

    /** Foliengrösse aus meta.json. @return array{0:int,1:int} */
    private static function folie(string $id): array
    {
        static $mem = [];
        if (!isset($mem[$id])) {
            $m = Storage::read(Presentation::dir($id) . '/meta.json', []);
            $w = (int)($m['width'] ?? 0);
            $h = (int)($m['height'] ?? 0);
            $mem[$id] = $w > 0 && $h > 0 ? [$w, $h] : [DEFAULT_SLIDE_WIDTH, DEFAULT_SLIDE_HEIGHT];
        }
        return $mem[$id];
    }

    /** Zielgrösse der Datei: Folienformat, höchstens 1920×1080 (Hochformat 1080×1920), gerade Masse. @return array{0:int,1:int} */
    public static function ziel(int $w, int $h): array
    {
        $hoch = $h > $w;
        $f = min(1.0, ($hoch ? 1080 : 1920) / $w, ($hoch ? 1920 : 1080) / $h);
        return [max(2, (int)floor($w * $f / 2) * 2), max(2, (int)floor($h * $f / 2) * 2)];
    }

    /**
     * Soll-Datei für einen Hintergrund in Präsentation `$id`: null, wenn nichts vorzubereiten ist (keine Effekte, Medium nicht in
     * dieser Präsentation oder fehlt).
     * @param array<string,mixed> $bg
     * @return array{datei:string,poster:string,hash:string,quelle:string,einst:array<string,mixed>,breite:int,hoehe:int}|null
     */
    public static function soll(string $id, array $bg): ?array
    {
        $e = self::einstellungen($bg);
        $lok = $e !== null ? self::lokal((string)$bg['value']) : null;
        if ($lok === null || $lok[0] !== $id) {
            return null;
        }
        $pfad = Presentation::dir($id) . '/assets/' . $lok[1];
        if (!is_file($pfad) || is_link($pfad)) {
            return null;
        }
        [$fw, $fh] = self::folie($id);
        $hash = self::hash($e);
        $stamm = 'vorb-' . substr(sha1($hash . '|' . $lok[1] . '|' . (int)filesize($pfad) . '|' . $fw . 'x' . $fh), 0, 16);
        return ['datei' => $stamm . '.mp4', 'poster' => $stamm . '.jpg', 'hash' => $hash, 'quelle' => $lok[1], 'einst' => $e, 'breite' => $fw, 'hoehe' => $fh];
    }

    // ---------- Wiedergabe (SlideRenderer) ----------

    /**
     * Folie für die Wiedergabe: hat der Hintergrund eine passende vorbereitete Datei (Feld `vorbereitet` mit gleichem Hash und gleicher
     * Quelle, oder in der Arbeitskopie die Datei selbst), spielt der Hintergrund diese Datei ohne Ausschnitt, Filter, Spiegeln und
     * In/Out/Tempo (nur Schleife); die Überlagerung bleibt. Sonst unverändert (Live-Rechnen wie bisher).
     * @param array<string,mixed> $slide
     * @return array<string,mixed>
     */
    public static function fuerWiedergabe(array $slide): array
    {
        $bg = $slide['background'] ?? null;
        if (!is_array($bg)) {
            return $slide;
        }
        $e = self::einstellungen($bg);
        if ($e === null) {
            return $slide;
        }
        $datei = '';
        $poster = '';
        $v = $bg['vorbereitet'] ?? null;
        if (is_array($v) && ($v['hash'] ?? '') === self::hash($e) && ($v['quelle'] ?? null) === $bg['value']
            && is_string($v['datei'] ?? null) && $v['datei'] !== '') {
            $datei = $v['datei'];
            $poster = is_string($v['poster'] ?? null) ? $v['poster'] : '';
        } else {
            $lok = self::lokal((string)$bg['value']);
            $s = $lok !== null ? self::soll($lok[0], $bg) : null;
            if ($s !== null && is_file(Presentation::dir($lok[0]) . '/assets/' . $s['datei'])) {
                $datei = 'asset.php?id=' . $lok[0] . '&file=' . $s['datei'];
                $poster = is_file(Presentation::dir($lok[0]) . '/assets/' . $s['poster']) ? 'asset.php?id=' . $lok[0] . '&file=' . $s['poster'] : '';
            }
        }
        if ($datei === '') {
            return $slide;
        }
        $neu = $bg;
        foreach (['ausschnitt', 'spiegelH', 'spiegelV', 'vIn', 'vOut', 'vTempo', 'vorbereitet', 'bildFilter'] as $k) {
            unset($neu[$k]);
        }
        $f = SlideRenderer::bildFilterOf($bg['bildFilter'] ?? null);
        if ($f !== null && (int)$f['ueberlagerung']['deckkraft'] > 0) {
            $neu['bildFilter'] = ['ueberlagerung' => $f['ueberlagerung']];
        }
        $neu['value'] = $datei;
        if ($poster !== '') {
            $neu['poster'] = $poster;
        }
        $slide['background'] = $neu;
        return $slide;
    }

    // ---------- Paket (.cfs) ----------

    /**
     * Felder `vorbereitet` für die .cfs: gesetzt, wo die Datei bereit ist und ins Budget passt (Bytes), sonst entfernt.
     * `$budget` < 0: alle entfernen. Unverändert, wenn nichts zu tun ist (kein Neu-Kodieren der Folien).
     * @return array{0:string,1:array<string,string>} [Folien-JSON, mitgenommene Dateien Name => Pfad]
     */
    public static function paketFelder(string $id, string $slidesRaw, int $budget): array
    {
        if (!str_contains($slidesRaw, '"video"')) {
            return [$slidesRaw, []];
        }
        $d = json_decode($slidesRaw);
        if (!is_object($d) || !is_array($d->slides ?? null)) {
            return [$slidesRaw, []];
        }
        $geaendert = false;
        $mit = [];
        $belegt = 0;
        $dir = Presentation::dir($id) . '/assets/';
        foreach ($d->slides as $slide) {
            if (!is_object($slide) || !is_object($slide->background ?? null)) {
                continue;
            }
            $bg = $slide->background;
            $arr = json_decode((string)json_encode($bg), true);
            $s = $budget >= 0 && is_array($arr) ? self::soll($id, $arr) : null;
            $ok = false;
            if ($s !== null && is_file($dir . $s['datei'])) {
                $b = (int)filesize($dir . $s['datei']) + (is_file($dir . $s['poster']) ? (int)filesize($dir . $s['poster']) : 0);
                if (isset($mit[$s['datei']]) || ($b <= CfsFile::EMBED_MAX && $belegt + $b <= $budget)) {
                    if (!isset($mit[$s['datei']])) {
                        $belegt += $b;
                        $mit[$s['datei']] = $dir . $s['datei'];
                        if (is_file($dir . $s['poster'])) {
                            $mit[$s['poster']] = $dir . $s['poster'];
                        }
                    }
                    $neu = (object)['datei' => 'asset.php?id=' . $id . '&file=' . $s['datei'], 'hash' => $s['hash'], 'quelle' => (string)$arr['value']];
                    if (isset($mit[$s['poster']])) {
                        $neu->poster = 'asset.php?id=' . $id . '&file=' . $s['poster'];
                    }
                    if (json_encode($bg->vorbereitet ?? null) !== json_encode($neu)) {
                        $bg->vorbereitet = $neu;
                        $geaendert = true;
                    }
                    $ok = true;
                }
            }
            if (!$ok && property_exists($bg, 'vorbereitet')) {
                unset($bg->vorbereitet);
                $geaendert = true;
            }
        }
        if (!$geaendert) {
            return [$slidesRaw, $mit];
        }
        return [(string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $mit];
    }

    // ---------- Aufträge ----------

    /** @return array<string,array<string,mixed>> */
    private static function alle(): array
    {
        $j = Storage::read(self::auftraegeDatei(), []);
        return is_array($j) ? $j : [];
    }

    /** @param callable(array<string,array<string,mixed>>): array<string,array<string,mixed>> $fn */
    private static function aendern(callable $fn): void
    {
        Storage::update(self::auftraegeDatei(), static function ($cur) use ($fn) {
            return $fn(is_array($cur) ? $cur : []);
        }, []);
    }

    /** Hintergründe der Arbeitskopie (Folienindex => Hintergrund). @return array<int,array<string,mixed>> */
    private static function hintergruende(string $id): array
    {
        $d = Storage::read(Presentation::dir($id) . '/slides.json', ['slides' => []]);
        $out = [];
        foreach (array_values(is_array($d['slides'] ?? null) ? $d['slides'] : []) as $i => $s) {
            if (is_array($s) && is_array($s['background'] ?? null)) {
                $out[$i] = $s['background'];
            }
        }
        return $out;
    }

    /**
     * Beim Speichern: fehlende Dateien vormerken, veraltete löschen, nicht mehr gebrauchte wartende Aufträge verwerfen; stösst die Kette an.
     * Bricht das Speichern nie ab. @return int vorgemerkt
     */
    public static function abgleich(string $id, string $person): int
    {
        try {
            $soll = [];
            foreach (self::hintergruende($id) as $bg) {
                $s = self::soll($id, $bg);
                if ($s !== null) {
                    $soll[$s['datei']] = $s;
                }
            }
            $dir = Presentation::dir($id) . '/assets/';
            foreach (glob($dir . 'vorb-*') ?: [] as $f) {
                $n = basename($f);
                if (self::istAbgeleitet($n) && !isset($soll[preg_replace('/\.jpg$/', '.mp4', $n)])) {
                    @unlink($f);
                }
            }
            $titel = (string)(Storage::read(Presentation::dir($id) . '/meta.json', [])['title'] ?? '');
            $neu = 0;
            self::aendern(static function (array $l) use ($id, $soll, $dir, $person, $titel, &$neu): array {
                foreach ($l as $k => $a) {
                    if (($a['praes'] ?? '') === $id && ($a['status'] ?? '') !== 'laeuft' && !isset($soll[(string)($a['datei'] ?? '')])) {
                        unset($l[$k]);
                    }
                }
                foreach ($soll as $datei => $s) {
                    $k = $id . '-' . substr($datei, 5, 16);
                    if (is_file($dir . $datei) || isset($l[$k])) {
                        continue;
                    }
                    $l[$k] = self::auftrag($k, $id, $s, $person, $titel);
                    $neu++;
                }
                return $l;
            });
            if ($neu > 0) {
                // nach der Antwort: Speichern wartet nicht auf den Hub
                register_shutdown_function(static function () use ($id, $neu): void {
                    if (function_exists('fastcgi_finish_request')) {
                        @fastcgi_finish_request();
                    }
                    HubApp::log('vorbereiten.vorgemerkt', ['praesentation' => $id, 'anzahl' => $neu]);
                    self::anstossen();
                });
            }
            return $neu;
        } catch (Throwable $e) {
            HubApp::log('vorbereiten.fehler', ['praesentation' => $id, 'error' => mb_substr($e->getMessage(), 0, 150), 'schritt' => 'abgleich'], 'warning');
            return 0;
        }
    }

    /** @param array<string,mixed> $s @return array<string,mixed> */
    private static function auftrag(string $k, string $id, array $s, string $person, string $titel): array
    {
        return ['key' => $k, 'praes' => $id, 'datei' => $s['datei'], 'poster' => $s['poster'], 'quelle' => $s['quelle'], 'einst' => $s['einst'],
            'breite' => $s['breite'], 'hoehe' => $s['hoehe'], 'person' => $person, 'titel' => mb_substr($titel, 0, 80), 'status' => 'wartet',
            'versuche' => 0, 'fehler' => '', 'pauseBis' => 0, 'gestartet' => 0, 'angelegt' => time()];
    }

    /** «Neu vorbereiten» (Medien › Hintergrund): Datei löschen, Auftrag neu (Versuche zurück). @return string '' ok | Fehlercode */
    public static function neu(string $id, int $folie, string $person): string
    {
        $bg = self::hintergruende($id)[$folie] ?? null;
        $s = is_array($bg) ? self::soll($id, $bg) : null;
        if ($s === null) {
            return 'nichts';
        }
        $k = $id . '-' . substr($s['datei'], 5, 16);
        if ((self::alle()[$k]['status'] ?? '') === 'laeuft') {
            return 'laeuft';
        }
        $dir = Presentation::dir($id) . '/assets/';
        @unlink($dir . $s['datei']);
        @unlink($dir . $s['poster']);
        $titel = (string)(Storage::read(Presentation::dir($id) . '/meta.json', [])['title'] ?? '');
        self::aendern(static function (array $l) use ($k, $id, $s, $person, $titel): array {
            $l[$k] = self::auftrag($k, $id, $s, $person, $titel);
            return $l;
        });
        self::anstossen();
        return '';
    }

    /**
     * Stand für Medien › Hintergrund: keine (nichts vorzubereiten) · offen (beim Speichern) · wartet · laeuft (+fortschritt) · bereit · fehler.
     * @return array<string,mixed>
     */
    public static function stand(string $id, int $folie): array
    {
        $bg = self::hintergruende($id)[$folie] ?? null;
        $s = is_array($bg) ? self::soll($id, $bg) : null;
        if ($s === null) {
            return ['stand' => 'keine'];
        }
        if (is_file(Presentation::dir($id) . '/assets/' . $s['datei'])) {
            return ['stand' => 'bereit', 'bytes' => (int)filesize(Presentation::dir($id) . '/assets/' . $s['datei'])];
        }
        $a = self::alle()[$id . '-' . substr($s['datei'], 5, 16)] ?? null;
        if (!is_array($a)) {
            return ['stand' => 'offen'];
        }
        $st = (string)($a['status'] ?? '');
        if ($st === 'laeuft') {
            return ['stand' => 'laeuft', 'fortschritt' => self::fortschritt((string)$a['key'])];
        }
        if ($st === 'fehler' || (string)($a['fehler'] ?? '') !== '') {
            return ['stand' => 'fehler', 'fehler' => (string)($a['fehler'] ?? ''), 'weiter' => $st !== 'fehler'];
        }
        return ['stand' => 'wartet'];
    }

    // ---------- Kette / Takt ----------

    /** Hub bitten, den Takt-Job jetzt zu starten (höchstens alle 3 s; scheitert es, holt es der Takt nach). */
    public static function anstossen(): void
    {
        $m = self::dir() . '/.kette';
        $frisch = is_file($m) && (int)@filemtime($m) > time() - 3;
        @touch($m);
        if ($frisch) {
            return;
        }
        $r = HubApp::hub('/api/cron-anstoss.php', ['template' => 'slideforge.aufraeumen'], 5);
        if (!$r['ok']) {
            HubApp::log('vorbereiten.anstoss_fehlgeschlagen', ['status' => $r['status'], 'error' => $r['error']], 'warning');
        }
    }

    /** Takt-Aufruf aus der Kette (Marke jünger als 10 min)? Dann nur ein Schritt, kein Aufräumen. */
    public static function kette(): bool
    {
        $m = self::dir() . '/.kette';
        return is_file($m) && (int)@filemtime($m) > time() - 600;
    }

    public static function arbeiterLaeuft(): bool
    {
        $fh = @fopen(self::dir() . '/.lauf', 'c');
        if ($fh === false) {
            return false;
        }
        $frei = flock($fh, LOCK_EX | LOCK_NB);
        if ($frei) {
            flock($fh, LOCK_UN);
        }
        fclose($fh);
        return !$frei;
    }

    /** Pfad eines Werkzeugs: ClipForge/ArchiveForge `runtime/bin` neben den Apps, dann System; sonst ''. */
    public static function werkzeug(string $name): string
    {
        static $mem = [];
        if (isset($mem[$name])) {
            return $mem[$name];
        }
        // ffmpeg/ffprobe zuerst vom Hub-Dienst; die Ordner darunter sind nur noch Rückfall (alter Hub).
        if (($name === 'ffmpeg' || $name === 'ffprobe') && ($hub = self::vomHub($name)) !== '') {
            return $mem[$name] = $hub;
        }
        $apps = dirname(BASE_PATH);
        foreach ([$apps . '/clipforge/runtime/bin', $apps . '/archiveforge/runtime/bin', '/var/www/html/clipforge/runtime/bin',
            '/data/www/clipforge/runtime/bin', '/usr/bin', '/usr/local/bin', '/bin'] as $d) {
            if (@is_file($d . '/' . $name) && @is_executable($d . '/' . $name)) {
                return $mem[$name] = $d . '/' . $name;
            }
        }
        return $mem[$name] = '';
    }

    /**
     * Pfad aus dem Hub-Dienst `ffmpeg` (Hub ≥ 2.86.0, `api/dienste.php`, signiert), sonst ''. Gemerkt in `data/cache/hub-ffmpeg.json`:
     * mit Programm 1 h, ohne 5 min. Antwortet der Hub nicht, gilt der gemerkte Pfad weiter. Der Arbeiter (CLI) bekommt die Pfade
     * mit seinem Auftrag (`starten()`).
     */
    private static function vomHub(string $name): string
    {
        $f = EXPORT_CACHE_PATH . '/hub-ffmpeg.json';
        $c = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
        $c = is_array($c) ? $c : [];
        $pfad = (string)($c[$name] ?? '');
        $da = $pfad !== '' && @is_executable($pfad);
        if (time() - (int)($c['zeit'] ?? 0) >= ($da ? 3600 : 300)) {
            $r = HubApp::hubGet('/api/dienste.php?dienst=ffmpeg', 4);
            if ($r['ok'] && is_array($r['json'])) {
                $c = ['ffmpeg' => (string)($r['json']['ffmpeg'] ?? ''), 'ffprobe' => (string)($r['json']['ffprobe'] ?? '')];
            }
            if ($r['error'] !== 'no_app_key') {
                $c['zeit'] = time();
                @file_put_contents($f, (string)json_encode($c, JSON_UNESCAPED_SLASHES), LOCK_EX);
            }
            $pfad = (string)($c[$name] ?? '');
            $da = $pfad !== '' && @is_executable($pfad);
        }
        return $da ? $pfad : '';
    }

    public static function bereit(): bool
    {
        return self::werkzeug('ffmpeg') !== '' && self::werkzeug('ffprobe') !== '' && function_exists('proc_open')
            && is_file(BASE_PATH . '/scripts/vorbereiten.php');
    }

    /**
     * Ein Schritt (hooks/takt.php): Ergebnis des Arbeiters übernehmen, dann nächsten wartenden Auftrag starten. Wartet nie.
     * @return array{uebernommen:int,gestartet:int,offen:int}
     */
    public static function schritt(): array
    {
        $out = ['uebernommen' => 0, 'gestartet' => 0, 'offen' => 0];
        foreach (self::alle() as $a) {
            if (($a['status'] ?? '') !== 'laeuft') {
                continue;
            }
            $job = self::dir() . '/' . $a['key'];
            $erg = is_file($job . '.ergebnis.json') ? json_decode((string)@file_get_contents($job . '.ergebnis.json'), true) : null;
            if (!is_array($erg)) {
                if (self::arbeiterLaeuft() || (int)($a['gestartet'] ?? 0) > time() - self::START_GNADE) {
                    $out['offen']++;
                    return $out;
                }
                $erg = ['ok' => false, 'fehler' => 'Arbeiter ohne Ergebnis beendet'];
            }
            self::uebernehmen($a, $erg);
            $out['uebernommen']++;
        }
        if (self::arbeiterLaeuft()) {
            return $out;
        }
        $jetzt = time();
        foreach (self::alle() as $a) {
            if (($a['status'] ?? '') !== 'wartet' || (int)($a['pauseBis'] ?? 0) > $jetzt) {
                continue;
            }
            $out['offen']++;
            if ($out['gestartet'] > 0) {
                continue;
            }
            $dir = Presentation::dir((string)$a['praes']) . '/assets/';
            if (!Presentation::exists((string)$a['praes']) || !is_file($dir . $a['quelle']) || is_file($dir . $a['datei'])) {
                self::weg((string)$a['key']);   // Präsentation/Quelle weg oder schon fertig
                continue;
            }
            if (!self::bereit()) {
                self::fehlschlag($a, 'ffmpeg/ffprobe nicht gefunden (Hub-Dienst ffmpeg oder System)', true);
                continue;
            }
            if (self::starten($a)) {
                $out['gestartet']++;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $a */
    private static function starten(array $a): bool
    {
        $k = (string)$a['key'];
        $job = self::dir() . '/' . $k;
        [$zb, $zh] = self::ziel((int)$a['breite'], (int)$a['hoehe']);
        $daten = ['key' => $k, 'quelle' => Presentation::dir((string)$a['praes']) . '/assets/' . $a['quelle'],
            'neu' => $job . '.neu.mp4', 'posterNeu' => $job . '.neu.jpg', 'ergebnis' => $job . '.ergebnis.json',
            'fortschritt' => $job . '.fortschritt', 'info' => $job . '.info.json', 'fehlerlog' => $job . '.err',
            'ffmpeg' => self::werkzeug('ffmpeg'), 'ffprobe' => self::werkzeug('ffprobe'), 'nice' => self::werkzeug('nice'),
            'einst' => $a['einst'], 'folieB' => (int)$a['breite'], 'folieH' => (int)$a['hoehe'], 'zielB' => $zb, 'zielH' => $zh,
            'task' => ['id' => self::TASK . $k, 'title' => self::taskTitel($a), 'person' => (string)($a['person'] ?? '')]];
        foreach (['.ergebnis.json', '.neu.mp4', '.neu.jpg', '.fortschritt', '.info.json', '.err'] as $e) {
            @unlink($job . $e);
        }
        file_put_contents($job . '.job.json', (string)json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($job . '.job.json', 0640);
        $args = [BackgroundJob::cliPhpBin(), '-d', 'max_execution_time=0', '-d', 'memory_limit=256M', BASE_PATH . '/scripts/vorbereiten.php', $job . '.job.json'];
        $setsid = self::werkzeug('setsid');
        if ($setsid !== '') {
            array_unshift($args, $setsid);   // eigene Sitzung: überlebt das Ende des FPM-Arbeiters
        }
        $p = @proc_open($args, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($p)) {
            @unlink($job . '.job.json');
            self::fehlschlag($a, 'Arbeiter liess sich nicht starten', false);
            return false;
        }
        // Kein proc_close (würde warten); der Arbeiter läuft weiter.
        self::aendern(static function (array $l) use ($k): array {
            if (isset($l[$k])) {
                $l[$k]['status'] = 'laeuft';
                $l[$k]['gestartet'] = time();
            }
            return $l;
        });
        self::melden($a, 'laeuft', 0, '');
        HubApp::log('vorbereiten.start', ['praesentation' => (string)$a['praes'], 'auftrag' => $k]);
        return true;
    }

    /** @param array<string,mixed> $a @param array<string,mixed> $erg */
    private static function uebernehmen(array $a, array $erg): void
    {
        $k = (string)$a['key'];
        $job = self::dir() . '/' . $k;
        $dir = Presentation::dir((string)$a['praes']) . '/assets/';
        if (!empty($erg['abgebrochen'])) {
            self::aufraeumen($job);
            self::weg($k);
            self::melden($a, 'abgebrochen', 0, '');
            return;
        }
        if (empty($erg['ok'])) {
            self::aufraeumen($job);
            self::fehlschlag($a, mb_substr((string)($erg['fehler'] ?? 'unbekannt'), 0, 200), false);
            return;
        }
        if (!Presentation::exists((string)$a['praes']) || !is_file($job . '.neu.mp4') || !@rename($job . '.neu.mp4', $dir . $a['datei'])) {
            self::aufraeumen($job);
            if (Presentation::exists((string)$a['praes'])) {
                self::fehlschlag($a, 'Datei liess sich nicht ablegen', false);
            } else {
                self::weg($k);
            }
            return;
        }
        @chmod($dir . $a['datei'], 0640);
        if (is_file($job . '.neu.jpg') && @rename($job . '.neu.jpg', $dir . $a['poster'])) {
            @chmod($dir . $a['poster'], 0640);
        }
        self::aufraeumen($job);
        self::weg($k);
        self::melden($a, 'fertig', 100, '');
        HubApp::log('vorbereiten.fertig', ['praesentation' => (string)$a['praes'], 'auftrag' => $k, 'bytes' => (int)@filesize($dir . $a['datei'])]);
    }

    private static function aufraeumen(string $job): void
    {
        foreach (['.job.json', '.ergebnis.json', '.neu.mp4', '.neu.jpg', '.fortschritt', '.info.json', '.err'] as $e) {
            @unlink($job . $e);
        }
    }

    private static function weg(string $k): void
    {
        self::aendern(static function (array $l) use ($k): array {
            unset($l[$k]);
            return $l;
        });
    }

    /** Fehlschlag: Hub-Log, sichtbar in Medien › Hintergrund, Pause (30 min × Versuch) bzw. nach MAX_VERSUCHE Schluss. @param array<string,mixed> $a */
    private static function fehlschlag(array $a, string $text, bool $endgueltig): void
    {
        $k = (string)$a['key'];
        $v = (int)($a['versuche'] ?? 0) + 1;
        $schluss = $endgueltig || $v >= self::MAX_VERSUCHE;
        self::aendern(static function (array $l) use ($k, $v, $text, $schluss): array {
            if (isset($l[$k])) {
                $l[$k]['versuche'] = $v;
                $l[$k]['fehler'] = $text;
                $l[$k]['status'] = $schluss ? 'fehler' : 'wartet';
                $l[$k]['pauseBis'] = $schluss ? 0 : time() + self::PAUSE * $v;
            }
            return $l;
        });
        HubApp::log('vorbereiten.fehler', ['praesentation' => (string)$a['praes'], 'auftrag' => $k, 'versuch' => $v, 'error' => $text,
            'endgueltig' => $schluss], 'warning');
        self::melden($a, $schluss ? 'fehler' : 'wartet', 0, $text);
    }

    /** @param array<string,mixed> $a */
    public static function taskTitel(array $a): string
    {
        $t = (string)($a['titel'] ?? '');
        return 'FolienSchmiede: Hintergrund-Video vorbereiten' . ($t !== '' ? ' – ' . $t : '');
    }

    /** Task Manager des Hubs (still). @param array<string,mixed> $a */
    private static function melden(array $a, string $state, int $progress, string $detail): void
    {
        try {
            $b = ['id' => self::TASK . (string)$a['key'], 'title' => self::taskTitel($a), 'state' => $state, 'progress' => $progress, 'reportOnly' => true];
            if ((string)($a['person'] ?? '') !== '') {
                $b['person'] = (string)$a['person'];
            }
            if ($detail !== '') {
                $b['detail'] = mb_substr($detail, 0, 200);
            }
            HubApp::task($b, 4);
        } catch (Throwable) {
        }
    }

    /** Fortschritt 0–99 aus der `-progress`-Datei von ffmpeg und der Dauer, die der Arbeiter in `.info.json` ablegt. */
    public static function fortschritt(string $k): int
    {
        $job = self::dir() . '/' . $k;
        $info = is_file($job . '.info.json') ? json_decode((string)@file_get_contents($job . '.info.json'), true) : null;
        $dauer = is_array($info) ? (float)($info['dauer'] ?? 0) : 0.0;
        $f = $job . '.fortschritt';
        if ($dauer <= 0 || !is_file($f)) {
            return 0;
        }
        $roh = (string)@file_get_contents($f, false, null, max(0, (int)@filesize($f) - 2048));
        if (preg_match_all('/^out_time_(?:us|ms)=(\d+)$/m', $roh, $t) < 1) {
            return 0;
        }
        return (int)max(0, min(99, floor((int)end($t[1]) / 1e6 / $dauer * 100)));
    }

    // ---------- ffmpeg ----------

    /**
     * Filterkette (-vf) für Quelle w×h (nach Drehung), Folie fw×fh, Ziel zb×zh. Gleiche Rechnung wie die Live-Darstellung:
     *   Ausschnitt: s = max(fw/w, fh/h) · zoom/100, sichtbar fw/s × fh/s ab ((w − fw/s)·x/100, (h − fh/s)·y/100) (SlideRenderer::ausschnittOf);
     *   Spiegeln nach dem Ausschnitt; Bildfilter wie CSS (Filter Effects, sRGB, je Schritt begrenzt): Schnellfilter, brightness,
     *   contrast, saturate als Farbmatrix (colorchannelmixer) bzw. Kennlinie (lutrgb), Unschärfe zuletzt (gblur, sigma in Zielpixeln);
     *   Tempo über setpts. In/Out stehen als -ss/-t vor der Eingabe (argumente()).
     * @param array<string,mixed> $e
     */
    public static function filterKette(array $e, int $w, int $h, int $fw, int $fh, int $zb, int $zh): string
    {
        $k = [];
        $tempo = is_array($e['z'] ?? null) ? (float)$e['z']['tempo'] : 1.0;
        $k[] = $tempo !== 1.0 ? 'setpts=(PTS-STARTPTS)/' . self::zahl($tempo) : 'setpts=PTS-STARTPTS';
        $a = is_array($e['a'] ?? null) ? $e['a'] : ['x' => 50, 'y' => 50, 'zoom' => 100];
        $s = max($fw / $w, $fh / $h) * ((int)$a['zoom'] / 100);
        $cw = max(2, min($w, (int)round($fw / $s)));
        $ch = max(2, min($h, (int)round($fh / $s)));
        $cx = max(0, min($w - $cw, (int)round(($w - $cw) * (int)$a['x'] / 100)));
        $cy = max(0, min($h - $ch, (int)round(($h - $ch) * (int)$a['y'] / 100)));
        if ($cw !== $w || $ch !== $h) {
            $k[] = 'crop=' . $cw . ':' . $ch . ':' . $cx . ':' . $cy;
        }
        $k[] = 'scale=' . $zb . ':' . $zh . ':flags=bicubic';
        $k[] = 'setsar=1';
        if (!empty($e['sp']['h'])) {
            $k[] = 'hflip';
        }
        if (!empty($e['sp']['v'])) {
            $k[] = 'vflip';
        }
        $f = is_array($e['f'] ?? null) ? $e['f'] : null;
        if ($f !== null) {
            $ops = match ((string)$f['schnellfilter']) {
                'schwarzweiss' => [['grayscale', 1.0]],
                'sepia' => [['sepia', 1.0]],
                'warm' => [['sepia', 0.3], ['saturate', 1.4]],
                'kalt' => [['hue', 180.0], ['sepia', 0.3], ['hue', 180.0], ['saturate', 1.2]],
                'verblasst' => [['contrast', 0.85], ['brightness', 1.1], ['saturate', 0.7]],
                default => [],
            };
            if ((int)$f['helligkeit'] !== 0) {
                $ops[] = ['brightness', 1 + (int)$f['helligkeit'] / 100];
            }
            if ((int)$f['kontrast'] !== 0) {
                $ops[] = ['contrast', 1 + (int)$f['kontrast'] / 100];
            }
            if ((int)$f['saettigung'] !== 0) {
                $ops[] = ['saturate', 1 + (int)$f['saettigung'] / 100];
            }
            if ($ops !== []) {
                $k[] = 'format=rgb24';
                foreach ($ops as [$op, $v]) {
                    $k[] = self::farbFilter((string)$op, (float)$v);
                }
            }
            if ((int)$f['unschaerfe'] > 0) {
                $k[] = 'format=gbrp';
                $k[] = 'gblur=sigma=' . self::zahl((int)$f['unschaerfe'] * $zb / $fw) . ':steps=3';
            }
        }
        $k[] = 'format=yuv420p';
        return implode(',', $k);
    }

    /** Ein CSS-Filterschritt als ffmpeg-Filter (Matrizen nach Filter Effects Level 1). */
    private static function farbFilter(string $op, float $v): string
    {
        if ($op === 'contrast') {
            $t = '(val-127.5)*' . self::zahl($v) . '+127.5';
            return 'lutrgb=r=' . $t . ':g=' . $t . ':b=' . $t;
        }
        if ($op === 'brightness') {
            $m = [[$v, 0, 0], [0, $v, 0], [0, 0, $v]];
        } elseif ($op === 'saturate') {
            $m = [[0.213 + 0.787 * $v, 0.715 - 0.715 * $v, 0.072 - 0.072 * $v],
                [0.213 - 0.213 * $v, 0.715 + 0.285 * $v, 0.072 - 0.072 * $v],
                [0.213 - 0.213 * $v, 0.715 - 0.715 * $v, 0.072 + 0.928 * $v]];
        } elseif ($op === 'grayscale') {
            $g = 1 - $v;
            $m = [[0.2126 + 0.7874 * $g, 0.7152 - 0.7152 * $g, 0.0722 - 0.0722 * $g],
                [0.2126 - 0.2126 * $g, 0.7152 + 0.2848 * $g, 0.0722 - 0.0722 * $g],
                [0.2126 - 0.2126 * $g, 0.7152 - 0.7152 * $g, 0.0722 + 0.9278 * $g]];
        } elseif ($op === 'sepia') {
            $g = 1 - $v;
            $m = [[0.393 + 0.607 * $g, 0.769 - 0.769 * $g, 0.189 - 0.189 * $g],
                [0.349 - 0.349 * $g, 0.686 + 0.314 * $g, 0.168 - 0.168 * $g],
                [0.272 - 0.272 * $g, 0.534 - 0.534 * $g, 0.131 + 0.869 * $g]];
        } else {   // hue-rotate (Grad)
            $c = cos(deg2rad($v));
            $s = sin(deg2rad($v));
            $m = [[0.213 + $c * 0.787 - $s * 0.213, 0.715 - $c * 0.715 - $s * 0.715, 0.072 - $c * 0.072 + $s * 0.928],
                [0.213 - $c * 0.213 + $s * 0.143, 0.715 + $c * 0.285 + $s * 0.140, 0.072 - $c * 0.072 - $s * 0.283],
                [0.213 - $c * 0.213 - $s * 0.787, 0.715 - $c * 0.715 + $s * 0.715, 0.072 + $c * 0.928 + $s * 0.072]];
        }
        $n = ['r', 'g', 'b'];
        $teile = [];
        foreach ($m as $i => $zeile) {
            foreach ($zeile as $j => $x) {
                $teile[] = $n[$i] . $n[$j] . '=' . self::zahl(max(-2.0, min(2.0, (float)$x)));
            }
        }
        return 'colorchannelmixer=' . implode(':', $teile);
    }

    /**
     * ffmpeg-Argumente (ohne nice) für eine Datei. `$dauerQuelle` = Länge der Quelle in s (0 = unbekannt).
     * @param array<string,mixed> $j Auftragsdatei
     * @return array{args:list<string>,dauer:float}
     */
    public static function argumente(array $j, int $w, int $h, float $dauerQuelle): array
    {
        $e = (array)$j['einst'];
        $z = is_array($e['z'] ?? null) ? $e['z'] : ['in' => 0.0, 'out' => null, 'tempo' => 1.0];
        $in = (float)$z['in'];
        $out = $z['out'] !== null ? (float)$z['out'] : null;
        $laenge = $out !== null ? $out - $in : ($dauerQuelle > 0 ? max(0.0, $dauerQuelle - $in) : 0.0);
        $args = [(string)$j['ffmpeg'], '-hide_banner', '-nostdin', '-v', 'error', '-y', '-progress', (string)$j['fortschritt'],
            '-protocol_whitelist', 'file'];
        if ($in > 0) {
            array_push($args, '-ss', self::zahl($in));
        }
        if ($out !== null) {
            array_push($args, '-t', self::zahl($out - $in));
        }
        array_push($args, '-i', (string)$j['quelle'], '-map', '0:v:0', '-an', '-sn', '-dn', '-map_metadata', '-1', '-map_chapters', '-1',
            '-vf', self::filterKette($e, $w, $h, (int)$j['folieB'], (int)$j['folieH'], (int)$j['zielB'], (int)$j['zielH']),
            '-fpsmax', '30', '-c:v', 'libx264', '-preset', 'fast', '-profile:v', 'high', '-level:v', '4.1', '-pix_fmt', 'yuv420p',
            '-crf', '22', '-maxrate', '8M', '-bufsize', '16M', '-threads', '2', '-movflags', '+faststart', '-f', 'mp4', (string)$j['neu']);
        return ['args' => $args, 'dauer' => $laenge > 0 ? $laenge / max(0.25, (float)$z['tempo']) : 0.0];
    }

    private static function zahl(float $v): string
    {
        $s = rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
        return ($s === '' || $s === '-0') ? '0' : $s;
    }
}
