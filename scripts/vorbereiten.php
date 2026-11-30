<?php
declare(strict_types=1);

/**
 * 4.21.0 Hintergrund-Video vorbereiten (Vorbereiten). Eigener CLI-Prozess, nie im FPM; Vorbereiten::schritt startet ihn losgelöst
 * per proc_open ohne Shell:
 *
 *   php -d max_execution_time=0 scripts/vorbereiten.php <data/vorbereiten/<auftrag>.job.json>
 *
 * Höchstens ein Lauf zur Zeit (flock `data/vorbereiten/.lauf`, Exit 3 wenn belegt). ffprobe liest Grösse/Drehung/Dauer der Quelle,
 * ffmpeg rechnet mit `nice -n 10`, `-threads 2` und Zeitlimit nach `<auftrag>.neu.mp4`, dazu ein Standbild `<auftrag>.neu.jpg`.
 * Fortschritt alle 15 s in den Task Manager des Hubs; verlangt dort jemand Stoppen, bricht der Lauf ab. Ergebnis {ok, bytes?, fehler?,
 * abgebrochen?} nach `<auftrag>.ergebnis.json`; ins Medium übernimmt erst der nächste Takt-Schritt, den der Arbeiter am Ende anstösst.
 * Exit: 0 Ergebnis geschrieben · 2 Aufruf · 3 belegt.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$jobDatei = (string)($argv[1] ?? '');
$job = is_file($jobDatei) && !is_link($jobDatei) ? json_decode((string)file_get_contents($jobDatei), true) : null;
if (!is_array($job) || !is_string($job['quelle'] ?? null) || !is_string($job['neu'] ?? null) || !is_string($job['ergebnis'] ?? null)
    || !is_string($job['ffmpeg'] ?? null) || !is_string($job['ffprobe'] ?? null) || !is_array($job['einst'] ?? null) || !is_file($job['quelle'])) {
    fwrite(STDERR, "Aufruf: vorbereiten.php <auftrag.job.json>\n");
    exit(2);
}
$sperre = @fopen(dirname($jobDatei) . '/.lauf', 'c');
if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) {
    exit(3);
}
umask(0027);
require dirname(__DIR__) . '/config.php';

/**
 * Programm ohne Shell, stdout in Datei/verworfen, stderr nach `$err`, Zeitlimit; `$alle` wird alle 15 s aufgerufen (false = abbrechen).
 * @param list<string> $args @return array{code:int,out:string}
 */
function sfvLauf(array $args, int $sekunden, string $err, bool $ausgabe, ?callable $alle = null): array
{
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
$task = is_array($job['task'] ?? null) ? $job['task'] : [];
$melden = static function (string $state, int $progress, string $detail = '') use ($task): ?array {
    if ((string)($task['id'] ?? '') === '') {
        return null;
    }
    $b = ['id' => (string)$task['id'], 'title' => (string)($task['title'] ?? ''), 'state' => $state, 'progress' => $progress, 'reportOnly' => true];
    if ((string)($task['person'] ?? '') !== '') {
        $b['person'] = (string)$task['person'];
    }
    if ($detail !== '') {
        $b['detail'] = $detail;
    }
    try {
        return HubApp::task($b, 4);
    } catch (Throwable) {
        return null;
    }
};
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
        $zeit = $a['dauer'] > 0 ? (int)min(14400, max(900, $a['dauer'] * 8 + 300)) : 3600;
        $k = (string)($job['key'] ?? '');
        $r = sfvLauf(array_merge($nice, $a['args']), $zeit, $err, false, static function () use ($melden, $k): bool {
            $rep = $melden('laeuft', Vorbereiten::fortschritt($k));
            return empty($rep['json']['cancelRequested']);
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
