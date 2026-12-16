#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * 4.21.0 Hintergrund-Video vorbereiten (Vorbereiten). PM-Lauf `vorbereiten` (pm-laeufer.json, seit 4.47.0): Vorbereiten::starten bestellt ihn
 * beim Task Manager des Hubs, der Prozess Manager führt ihn aus (ohne Shell, Umgebung leer, Ordner = App-Wurzel):
 *
 *   scripts/vorbereiten.php <auftragsschluessel>      (liest data/vorbereiten/<schluessel>.job.json)
 *
 * Höchstens ein Lauf zur Zeit (flock `data/vorbereiten/.lauf`, Exit 3 wenn belegt). ffprobe liest Grösse/Drehung/Dauer der Quelle,
 * ffmpeg rechnet mit `nice -n 10`, `-threads 2` und Zeitlimit nach `<auftrag>.neu.mp4`, dazu ein Standbild `<auftrag>.neu.jpg`.
 * Stoppen im Task Manager (SIGTERM) bricht den Lauf ab; der Fortschritt steht in Medien › Hintergrund (`-progress`-Datei). Ergebnis {ok, bytes?, fehler?,
 * abgebrochen?} nach `<auftrag>.ergebnis.json`; ins Medium übernimmt erst der nächste Takt-Schritt, den der Arbeiter am Ende anstösst.
 * Exit: 0 Ergebnis geschrieben · 2 Aufruf · 3 belegt.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$schluessel = (string)($argv[1] ?? '');
if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,100}\z/', $schluessel) !== 1) {
    fwrite(STDERR, "Aufruf: vorbereiten.php <auftragsschluessel>\n");
    exit(2);
}
umask(0027);
require dirname(__DIR__) . '/config.php';
$jobDatei = Vorbereiten::dir() . '/' . $schluessel . '.job.json';
$job = is_file($jobDatei) && !is_link($jobDatei) ? json_decode((string)file_get_contents($jobDatei), true) : null;
if (!is_array($job) || !is_string($job['quelle'] ?? null) || !is_string($job['neu'] ?? null) || !is_string($job['ergebnis'] ?? null)
    || !is_string($job['ffmpeg'] ?? null) || !is_string($job['ffprobe'] ?? null) || !is_array($job['einst'] ?? null) || !is_file($job['quelle'])) {
    fwrite(STDERR, "Auftrag nicht gefunden oder unvollständig (bereits abgeschlossen?)\n");
    exit(2);
}
$sperre = @fopen(dirname($jobDatei) . '/.lauf', 'c');
if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) {
    exit(3);
}
/* Stoppen im Task Manager: der Prozess Manager sendet SIGTERM; das Abbrechen läuft über denselben Weg wie zuvor (Ergebnis «abgebrochen»). */
$abbruch = false;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$abbruch): void {
        $abbruch = true;
    });
}

/**
 * Programm ohne Shell, stdout in Datei/verworfen, stderr nach `$err`, Zeitlimit; `$alle` wird alle 15 s aufgerufen (false = abbrechen).
 * @param list<string> $args @return array{code:int,out:string}
 */
function sfvLauf(array $args, int $sekunden, string $err, bool $ausgabe, ?callable $alle = null): array
{
    global $abbruch;
    $tmpOut = $ausgabe ? (string)tempnam(sys_get_temp_dir(), 'sfv') : '/dev/null';
    $p = @proc_open($args, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $tmpOut, 'w'], 2 => ['file', $err, 'w']], $pipes);
    if (!is_resource($p)) {
        return ['code' => -1, 'out' => ''];
    }
    $ende = time() + $sekunden;
    $naechste = time() + 15;
    $code = -2;
    while (true) {
        $st = proc_get_status($p);
        if (!$st['running']) {
            $code = (int)$st['exitcode'];
            break;
        }
        if ($abbruch) {
            proc_terminate($p, 9);
            $code = -4;
            break;
        }
        if (time() > $ende) {
            proc_terminate($p, 9);
            break;
        }
        if ($alle !== null && time() >= $naechste) {
            $naechste = time() + 15;
            if ($alle() === false) {
                proc_terminate($p, 9);
                $code = -4;
                break;
            }
        }
        usleep(250000);
    }
    proc_close($p);
    $out = $ausgabe ? (string)@file_get_contents($tmpOut, false, null, 0, 1048576) : '';
    if ($ausgabe) {
        @unlink($tmpOut);
    }
    return ['code' => $code, 'out' => $out];
}

function sfvFehlerZeile(string $err): string
{
    $roh = trim((string)@file_get_contents($err, false, null, max(0, (int)@filesize($err) - 4096)));
    $zeilen = $roh === '' ? [] : preg_split('/\R/', $roh);
    $z = $zeilen ? (string)end($zeilen) : '';
    return mb_substr(preg_replace('/[^\P{C}]+/u', ' ', $z) ?? '', 0, 180);
}

$err = (string)($job['fehlerlog'] ?? '/dev/null');
$nice = is_string($job['nice'] ?? null) && $job['nice'] !== '' ? [$job['nice'], '-n', '10'] : [];
$erg = ['ok' => false, 'fehler' => 'unbekannt'];
try {
    $r = sfvLauf([$job['ffprobe'], '-v', 'error', '-protocol_whitelist', 'file', '-show_streams', '-show_format', '-of', 'json', $job['quelle']], 60, $err, true);
    $info = $r['code'] === 0 ? json_decode($r['out'], true) : null;
    $v = null;
    foreach ((array)($info['streams'] ?? []) as $s) {
        if (is_array($s) && ($s['codec_type'] ?? '') === 'video' && empty($s['disposition']['attached_pic'])) {
            $v = $s;
            break;
        }
    }
    if (!is_array($v) || (int)($v['width'] ?? 0) <= 0 || (int)($v['height'] ?? 0) <= 0) {
        $erg = ['ok' => false, 'fehler' => !is_array($info) ? 'ffprobe: ' . (sfvFehlerZeile($err) ?: 'Datei nicht lesbar') : 'keine Videospur'];
    } else {
        $w = (int)$v['width'];
        $h = (int)$v['height'];
        $dreh = (int)($v['tags']['rotate'] ?? 0);
        foreach ((array)($v['side_data_list'] ?? []) as $sd) {
            if (is_array($sd) && isset($sd['rotation'])) {
                $dreh = (int)$sd['rotation'];
            }
        }
        if (abs($dreh) % 180 === 90) {
            [$w, $h] = [$h, $w];   // ffmpeg dreht beim Umrechnen selbst; Masse nach der Drehung
        }
        $a = Vorbereiten::argumente($job, $w, $h, (float)($info['format']['duration'] ?? $v['duration'] ?? 0));
        @file_put_contents((string)$job['info'], (string)json_encode(['dauer' => $a['dauer']]));
        $zeit = $a['dauer'] > 0 ? (int)min(7000, max(900, $a['dauer'] * 8 + 300)) : 3600;   // unter dem Laufzeitdeckel max_sek (7200) in pm-laeufer.json
        $r = sfvLauf(array_merge($nice, $a['args']), $zeit, $err, false, static function () use (&$abbruch): bool {
            return !$abbruch;
        });
        $neu = (string)$job['neu'];
        if ($r['code'] === -4) {
            @unlink($neu);
            $erg = ['ok' => false, 'abgebrochen' => true];
        } elseif ($r['code'] === 0 && is_file($neu) && (int)filesize($neu) > 0) {
            // Standbild (erstes Bild) für data-sf-hg-poster; fehlt es, bleibt das Standbild des Originals
            sfvLauf(array_merge($nice, [$job['ffmpeg'], '-hide_banner', '-nostdin', '-v', 'error', '-y', '-protocol_whitelist', 'file',
                '-i', $neu, '-frames:v', '1', '-q:v', '3', '-f', 'image2', (string)$job['posterNeu']]), 120, '/dev/null', false);
            $erg = ['ok' => true, 'bytes' => (int)filesize($neu)];
        } else {
            @unlink($neu);
            $erg = ['ok' => false, 'fehler' => $r['code'] === -2 ? 'Zeitlimit überschritten' : 'ffmpeg: ' . (sfvFehlerZeile($err) ?: 'Code ' . $r['code'])];
        }
    }
} catch (Throwable $e) {
    $erg = ['ok' => false, 'fehler' => 'Arbeiter: ' . mb_substr($e->getMessage(), 0, 150)];
}
$tmp = $job['ergebnis'] . '.tmp';
file_put_contents($tmp, (string)json_encode($erg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
@chmod($tmp, 0640);
rename($tmp, $job['ergebnis']);
flock($sperre, LOCK_UN);
fclose($sperre);

// Kette anstossen: der nächste Takt-Schritt übernimmt das Ergebnis und startet den nächsten Auftrag (sonst holt es der Takt nach).
try {
    Vorbereiten::anstossen();
} catch (Throwable) {
}
exit(0);
