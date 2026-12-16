<?php
/**
 * Arbeitsablage für Export und Import unter data/auftraege/<id>/ (Upload, Ergebnisdatei, job.json mit Zustand).
 * 4.47.0: keine eigene Warteschlange und kein eigener Prozessstart mehr. Die Arbeit bestellt `bestellen()` beim Task Manager des Hubs
 * (`api/tasks.php?op=lauf`); der Prozess Manager führt den Läufer aus `pm-laeufer.json` aus (scripts/run-export.php, run-import.php) und
 * der Task Manager zeigt und stoppt ihn. Die job.json hält nur das Ergebnis für das Fenster (Status-Abfrage, Download).
 * Die frühere Ablage data/jobs/ wird nicht weitergeführt (`alteAblageAufraeumen`).
 */
class BackgroundJob
{
    public static function rootDir(): string
    {
        $dir = DATA_PATH . '/auftraege';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        return $dir;
    }

    public static function jobDir(string $jobId): string
    {
        return self::rootDir() . '/' . $jobId;
    }

    public static function metaPath(string $jobId): string
    {
        return self::jobDir($jobId) . '/job.json';
    }

    public static function lockPath(string $jobId): string
    {
        return self::jobDir($jobId) . '/job.lock';
    }

    /** @return array<string,mixed> */
    public static function create(string $type, string $userId, array $payload = []): array
    {
        $jobId = bin2hex(random_bytes(16));
        $dir = self::jobDir($jobId);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Job-Verzeichnis konnte nicht angelegt werden.');
        }
        $job = [
            'id' => $jobId,
            'type' => $type,
            'user_id' => $userId,
            'status' => 'queued',
            'created_at' => gmdate('c'),
            'started_at' => null,
            'finished_at' => null,
            'error' => null,
            'payload' => $payload,
            'result' => null,
        ];
        self::write($jobId, $job);
        return $job;
    }

    /** @return array<string,mixed>|null */
    public static function read(string $jobId): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            return null;
        }
        $path = self::metaPath($jobId);
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    /** @param array<string,mixed> $job */
    public static function write(string $jobId, array $job): void
    {
        $path = self::metaPath($jobId);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        file_put_contents(
            $path,
            json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            LOCK_EX
        );
    }

    /** @param array<string,mixed> $patch */
    public static function patch(string $jobId, array $patch): ?array
    {
        $job = self::read($jobId);
        if ($job === null) {
            return null;
        }
        $job = array_merge($job, $patch);
        self::write($jobId, $job);
        return $job;
    }

    /**
     * Non-blocking Lock; false = anderer Worker hält den Job.
     * @return resource|false
     */
    public static function tryLock(string $jobId)
    {
        $path = self::lockPath($jobId);
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return false;
        }
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return false;
        }
        return $fh;
    }

    /** Läufer, die der Hub für diese App kennt (Manifest `pm-laeufer.json`). */
    public const LAEUFER = ['export', 'import'];

    /**
     * Arbeit beim Task Manager bestellen (Prozess Manager führt den Läufer aus). Kein Rückfall: kann der Hub nicht, ist es ein Fehler.
     *
     * @param list<string> $args
     * @return array{ok:bool,id:string,error:string}
     */
    public static function bestellen(string $laeufer, array $args, string $titel, string $person = ''): array
    {
        $body = ['name' => $laeufer, 'args' => array_values($args), 'title' => mb_substr($titel, 0, 160)];
        if (preg_match('/^(ct|u):[A-Za-z0-9._@:+-]{1,120}\z/', $person) === 1) {
            $body['person'] = $person;
        }
        $r = HubApp::hub('/api/tasks.php?op=lauf', $body, 8);
        if (!empty($r['ok']) && !empty($r['json']['ok'])) {
            return ['ok' => true, 'id' => (string)($r['json']['id'] ?? ''), 'error' => ''];
        }
        $grund = (string)($r['json']['detail'] ?? $r['json']['error'] ?? $r['error'] ?? 'unbekannt');
        return ['ok' => false, 'id' => '', 'error' => 'Prozess Manager nicht verfügbar: ' . mb_substr($grund, 0, 160)];
    }

    /**
     * Frühere Ablage data/jobs/ (eigene Warteschlange bis 4.46.x) entfernen. Offene Aufträge darin werden nicht weitergeführt: ihr Arbeiter
     * lief losgelöst und ist längst beendet; fertige Dateien galten nur für das Fenster, das sie bestellt hat. Aufruf aus dem Takt (Aufräumen).
     */
    public static function alteAblageAufraeumen(): int
    {
        $alt = DATA_PATH . '/jobs';
        if (!is_dir($alt) || is_link($alt)) {
            return 0;
        }
        $n = 0;
        foreach (glob($alt . '/*') ?: [] as $d) {
            if (is_dir($d) && !is_link($d) && time() - (int)@filemtime($d) > 86400) {
                ImportJob::cleanupDir($d);
                $n++;
            } elseif (is_file($d) && time() - (int)@filemtime($d) > 86400) {
                @unlink($d);
            }
        }
        @rmdir($alt);
        return $n;
    }

    /** Fertige und gescheiterte Aufträge der Ablage nach 2 Tagen entfernen (Aufruf aus dem Takt). */
    public static function aufraeumen(): int
    {
        $n = 0;
        foreach (glob(self::rootDir() . '/*') ?: [] as $d) {
            if (is_dir($d) && !is_link($d) && time() - (int)@filemtime($d . '/job.json') > 2 * 86400) {
                ImportJob::cleanupDir($d);
                $n++;
            }
        }
        return $n;
    }

    /** Öffentliche Status-Antwort ohne interne Payload-Secrets. */
    public static function publicStatus(array $job): array
    {
        $status = (string)($job['status'] ?? 'unknown');
        $error = $job['error'] ?? null;
        // Der Prozess Manager kann den Läufer stoppen oder verlieren, ohne dass er noch schreibt: ohne Lebenszeichen gilt der Auftrag als gescheitert
        // (nur Anzeige, nichts wird geschrieben). Zeitgrenzen = Laufzeitdeckel in pm-laeufer.json.
        $seit = strtotime((string)($job['started_at'] ?? $job['created_at'] ?? '')) ?: 0;
        if ($status === 'running' && $seit > 0 && time() > $seit + 960) {
            $status = 'failed';
            $error = 'Auftrag im Task Manager gestoppt oder abgebrochen.';
        } elseif ($status === 'queued' && $seit > 0 && time() > $seit + 3600) {
            $status = 'failed';
            $error = 'Auftrag wurde vom Prozess Manager nicht gestartet (siehe Task Manager).';
        }
        return [
            'id' => $job['id'] ?? '',
            'type' => $job['type'] ?? '',
            'status' => $status,
            'error' => $error,
            'result' => $job['result'] ?? null,
            'created_at' => $job['created_at'] ?? null,
            'finished_at' => $job['finished_at'] ?? null,
        ];
    }
}
