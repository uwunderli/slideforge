<?php
declare(strict_types=1);

/**
 * Dateiformat `.cfs` (ChurchForge Slides, Fassung 1): ein ZIP mit
 *   meta.json    {cfs:1, app, version, title, width, height, … Präsentations-Einstellungen, external?:{datei: ff-Verweis}}
 *   slides.json  {slides:[…]} — Bilder/Videos als `asset:<datei>` (URL-kodiert wie in der Folie)
 *   assets/…     Medien, unkomprimiert gespeichert (Bilder/Videos sind schon gepackt)
 *   thumb.png    erste Folie, 320 px breit (CfsThumb, beim Packen neu; ohne GD keins)
 * Medien über 100 MB liegen nicht in der Datei, sondern als FileForge-Verweis in `meta.external` (Entscheid Urs 27.11.).
 * In der Arbeitskopie (data/presentations/<id>) stehen die Medien wie bisher als `asset.php?id=<id>&file=<datei>`.
 */
final class CfsFile
{
    public const VERSION = 1;
    public const EMBED_MAX = 100 * 1024 * 1024;
    private const MAX_ENTRIES = 5000;
    private const MAX_TOTAL = 2147483648;
    /** Felder der Arbeitskopie, die nicht in die Datei gehören (Besitz, Rechte, Ablage). */
    private const META_DROP = ['id', 'owner_id', 'is_template', 'template_shared', 'template_order', 'archived', 'ff', 'created_at', 'updated_at'];

    /**
     * Arbeitskopie zu einer .cfs packen.
     *
     * @param callable(string $name, string $path): ?string $external Medium über EMBED_MAX: liefert den FileForge-Verweis
     *        (dann nicht eingebettet) oder null (dann doch eingebettet)
     * @return array{ok:bool,error:string}
     */
    public static function pack(string $id, string $dest, ?callable $external = null): array
    {
        $dir = Presentation::dir($id);
        $meta = Storage::read($dir . '/meta.json', null);
        $slidesRaw = is_file($dir . '/slides.json') ? (string)file_get_contents($dir . '/slides.json') : '';
        if (!is_array($meta) || $slidesRaw === '') {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $assets = [];       // Name in der Datei => Pfad auf der Platte
        $rewrite = static function (string $json) use ($id, &$assets): string {
            return self::sammle($id, $json, $assets);
        };
        // 4.21.0: vorbereitete Hintergrund-Videos mitnehmen, soweit sie unter die Paketgrenze passen (Feld `vorbereitet`)
        $slidesRaw = Vorbereiten::paketFelder($id, $slidesRaw, self::vorbBudget($id, $external !== null))[0];
        $slidesOut = $rewrite($slidesRaw);
        foreach (self::META_DROP as $k) {
            unset($meta[$k]);
        }
        $metaJson = $rewrite((string)json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $meta = json_decode($metaJson, true) ?: [];
        self::eigeneMedien($dir, $assets);
        $ext = [];
        if ($external !== null) {
            foreach ($assets as $n => $p) {
                if ((int)@filesize($p) > self::EMBED_MAX) {
                    $ref = $external($n, $p);
                    if (is_string($ref) && $ref !== '') {
                        $ext[$n] = $ref;
                        unset($assets[$n]);
                    }
                }
            }
        }
        $meta = ['cfs' => self::VERSION, 'app' => 'slideforge', 'version' => trim((string)@file_get_contents(BASE_PATH . '/VERSION'))] + $meta;
        if ($ext !== []) {
            $meta['external'] = $ext;
        }
        $tmp = $dest . '.part';
        @unlink($tmp);
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'not_writable'];
        }
        $zip->addFromString('meta.json', (string)json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('slides.json', $slidesOut);
        foreach ($assets as $n => $p) {
            $zip->addFile($p, 'assets/' . $n);
            $zip->setCompressionName('assets/' . $n, ZipArchive::CM_STORE);
        }
        CfsThumb::make($id);
        $thumb = $dir . '/thumb.png';
        if (is_file($thumb) && !is_link($thumb)) {
            $zip->addFile($thumb, 'thumb.png');
            $zip->setCompressionName('thumb.png', ZipArchive::CM_STORE);
        }
        if (!$zip->close() || !@rename($tmp, $dest)) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'not_writable'];
        }
        return ['ok' => true, 'error' => ''];
    }

    /** Verweise `asset.php?id=…&file=…` in `$json` sammeln (`$assets`: Name in der Datei => Pfad) und durch `asset:<name>` ersetzen. */
    private static function sammle(string $id, string $json, array &$assets): string
    {
        return (string)preg_replace_callback('/asset\.php\?id=([a-f0-9]+)&(?:amp;)?file=([^"&\\\\\s]+)/u', static function (array $m) use ($id, &$assets): string {
            $plain = rawurldecode(urldecode($m[2]));
            if (basename($plain) !== $plain || $plain === '' || !Presentation::exists($m[1])) {
                return $m[0];
            }
            $src = Presentation::dir($m[1]) . '/assets/' . $plain;
            if (!is_file($src) || is_link($src)) {
                return $m[0];
            }
            $name = $m[1] === $id ? $plain : 'x' . $m[1] . '_' . $plain;   // Medium einer anderen Präsentation (Folien-Set): mitnehmen
            $assets[$name] = $src;
            return 'asset:' . rawurlencode($name);
        }, $json);
    }

    /** Medien der Präsentation, die (noch) keine Folie nennt, kommen mit (Medienbibliothek der Präsentation). 4.21.0: ohne abgeleitete
     *  Dateien (vorbereitete Videos kommen nur über das Feld `vorbereitet`). */
    private static function eigeneMedien(string $dir, array &$assets): void
    {
        foreach (glob($dir . '/assets/*') ?: [] as $f) {
            $n = basename($f);
            if (is_file($f) && !is_link($f) && !isset($assets[$n]) && !Vorbereiten::istAbgeleitet($n)) {
                $assets[$n] = $f;
            }
        }
    }

    /**
     * .cfs als Vorlage lesen (4.34.0): nur meta.json und slides.json, begrenzt gelesen (tatsächliche Bytes). Das ZIP-Verzeichnis wurde
     * vorher mit PptxImporter::pruefeZip geprüft. Nichts wird entpackt.
     *
     * @return array{ok:bool,error:string,meta?:array<string,mixed>,slides?:list<array<string,mixed>>}
     */
    public static function vorlageLesen(string $file): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return ['ok' => false, 'error' => 'not_cfs'];
        }
        try {
            $m = $zip->getFromName('meta.json', 1048577);
            $sl = $zip->getFromName('slides.json', 20971521);
            if (!is_string($m) || !is_string($sl) || strlen($m) > 1048576 || strlen($sl) > 20971520) {
                return ['ok' => false, 'error' => is_string($sl) && strlen($sl) > 20971520 ? 'too_large' : 'not_cfs'];
            }
            $meta = json_decode($m, true, 32);
            $slides = json_decode($sl, true, 64);
            if (!is_array($meta) || (int)($meta['cfs'] ?? 0) < 1 || !is_array($slides)) {
                return ['ok' => false, 'error' => 'not_cfs'];
            }
            if ((int)$meta['cfs'] > self::VERSION) {
                return ['ok' => false, 'error' => 'cfs_too_new'];
            }
            $list = array_values(array_filter((array)($slides['slides'] ?? []), 'is_array'));
            return $list ? ['ok' => true, 'error' => '', 'meta' => $meta, 'slides' => array_slice($list, 0, 100)] : ['ok' => false, 'error' => 'not_cfs'];
        } finally {
            $zip->close();
        }
    }

    /**
     * Medien (assets/<name>) einer Vorlagen-.cfs in assets/ der Präsentation `$id` holen, mit Grenzen wie bei Direktbildern:
     * Raster höchstens 12 000 px Kante / 100 MP, je Datei 50 MB, insgesamt `$budget` Bytes (gelesene Bytes zählen). Name im Ziel `vl_<name>`.
     *
     * @param list<string> $names
     * @return array<string,string> alter Name => neuer Name (nur übernommene)
     */
    public static function vorlageMedien(string $file, array $names, string $id, int $budget, array &$warnings): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return [];
        }
        $dir = Presentation::dir($id) . '/assets';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $out = [];
        try {
            foreach (array_slice(array_unique($names), 0, 300) as $n) {
                if ($n === '' || basename($n) !== $n || $n[0] === '.' || preg_match('/[\x00-\x1f\x7f\\\\]/', $n) === 1) {
                    continue;
                }
                $data = $zip->getFromName('assets/' . $n, min(52428800, $budget) + 1);
                if (!is_string($data)) {
                    $warnings[] = ['code' => 'template_media_missing', 'text' => mb_substr($n, 0, 100)];
                    continue;
                }
                if (strlen($data) > 52428800 || strlen($data) > $budget) {
                    $warnings[] = ['code' => 'template_media_too_large', 'text' => mb_substr($n, 0, 100)];
                    continue;
                }
                $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION));
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
                    $i = @getimagesizefromstring($data);
                    if (!is_array($i) || $i[0] < 1 || $i[1] < 1 || $i[0] > 12000 || $i[1] > 12000 || $i[0] * $i[1] > 100000000) {
                        $warnings[] = ['code' => 'template_media_invalid', 'text' => mb_substr($n, 0, 100)];
                        continue;
                    }
                } elseif ($ext === 'svg') {
                    $data = SvgHelper::sanitize($data);
                    if ($data === null) {
                        continue;
                    }
                } elseif (!in_array($ext, ['mp4', 'webm', 'mp3', 'ogg', 'm4a'], true)) {
                    continue;   // nur bekannte Medienarten
                }
                $budget -= strlen($data);
                $neu = 'vl_' . $n;
                if (file_put_contents($dir . '/' . $neu, $data) === false) {
                    continue;
                }
                @chmod($dir . '/' . $neu, 0640);
                $out[$n] = $neu;
            }
        } finally {
            $zip->close();
        }
        return $out;
    }

    /** 4.20.5: Grenze des Servers vor FileForge für eine .cfs (data/config.json `paket_max_mb`, Vorgabe 500 MB wie Biel seit 30.11.). */
    public static function grenze(): int
    {
        $mb = (int)Config::get('paket_max_mb', 500);
        return ($mb > 0 ? $mb : 100) * 1048576;
    }

    /**
     * 4.20.5: Grösse der .cfs vorab (gleiche Auswahl wie pack, ohne ZIP-Rahmen). `$extern`: Medien über EMBED_MAX gehen als
     * FileForge-Verweis hinaus und zählen nicht.
     *
     * @return array{bytes:int,medien:list<array{name:string,bytes:int}>} Medien absteigend nach Grösse
     */
    public static function groesse(string $id, bool $extern): array
    {
        $g = self::groesseOhneVorb($id, $extern);
        // 4.21.0: vorbereitete Hintergrund-Videos, die pack() mitnimmt (nur im Rest bis Grenze − 10 MB)
        $raw = (string)@file_get_contents(Presentation::dir($id) . '/slides.json');
        foreach (Vorbereiten::paketFelder($id, $raw, max(0, self::grenze() - 10 * 1048576 - $g['bytes']))[1] as $n => $p) {
            $b = (int)@filesize($p);
            $g['bytes'] += $b;
            $g['medien'][] = ['name' => (string)$n, 'bytes' => $b];
        }
        usort($g['medien'], static fn(array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        return $g;
    }

    /** 4.21.0: Rest bis Grenze − 10 MB für vorbereitete Videos. */
    private static function vorbBudget(string $id, bool $extern): int
    {
        return max(0, self::grenze() - 10 * 1048576 - self::groesseOhneVorb($id, $extern)['bytes']);
    }

    /** Grösse ohne vorbereitete Videos (Felder `vorbereitet` entfernt). @return array{bytes:int,medien:list<array{name:string,bytes:int}>} */
    private static function groesseOhneVorb(string $id, bool $extern): array
    {
        $dir = Presentation::dir($id);
        $assets = [];
        $bytes = 0;
        foreach (['slides.json', 'meta.json', 'thumb.png'] as $f) {
            $bytes += (int)@filesize($dir . '/' . $f);
        }
        foreach (['slides.json', 'meta.json'] as $f) {
            $raw = is_file($dir . '/' . $f) ? (string)file_get_contents($dir . '/' . $f) : '';
            self::sammle($id, $f === 'slides.json' ? Vorbereiten::paketFelder($id, $raw, -1)[0] : $raw, $assets);
        }
        self::eigeneMedien($dir, $assets);
        $medien = [];
        foreach ($assets as $n => $p) {
            $b = (int)@filesize($p);
            if ($extern && $b > self::EMBED_MAX) {
                continue;
            }
            $bytes += $b;
            $medien[] = ['name' => (string)$n, 'bytes' => $b];
        }
        usort($medien, static fn(array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        return ['bytes' => $bytes, 'medien' => $medien];
    }

    /**
     * .cfs in eine (leere oder zu ersetzende) Arbeitskopie auspacken. Behält `id`, `owner_id` und die übrigen Felder der
     * Arbeitskopie; alles andere kommt aus der Datei.
     *
     * @return array{ok:bool,error:string,external:array<string,string>}
     */
    public static function unpack(string $file, string $id): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'external' => []];
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return $fail('not_cfs');
        }
        try {
            $meta = json_decode((string)$zip->getFromName('meta.json'), true);
            $slides = $zip->getFromName('slides.json');
            if (!is_array($meta) || (int)($meta['cfs'] ?? 0) < 1 || !is_string($slides) || !is_array(json_decode($slides, true))) {
                return $fail('not_cfs');
            }
            if ((int)$meta['cfs'] > self::VERSION) {
                return $fail('cfs_too_new');
            }
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return $fail('too_large');
            }
            $total = 0;
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $n = is_array($st) ? (string)$st['name'] : '';
                $total += is_array($st) ? (int)$st['size'] : 0;
                if (str_starts_with($n, 'assets/')) {
                    $b = substr($n, 7);
                    if ($b !== '' && basename($b) === $b && $b[0] !== '.' && preg_match('/[\x00-\x1f\x7f]/', $b) !== 1) {
                        $entries[$i] = $b;
                    }
                }
            }
            if ($total > self::MAX_TOTAL) {
                return $fail('too_large');
            }
            $dir = Presentation::dir($id);
            $assetDir = $dir . '/assets';
            if (!is_dir($assetDir)) {
                @mkdir($assetDir, 0770, true);
            }
            foreach (glob($assetDir . '/*') ?: [] as $old) {
                if (is_file($old) || is_link($old)) {
                    @unlink($old);
                }
            }
            foreach ($entries as $i => $b) {
                $in = $zip->getStream($zip->getNameIndex($i));
                $out = @fopen($assetDir . '/' . $b, 'wb');
                if ($in === false || $out === false) {
                    return $fail('not_writable');
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
            $thumb = $zip->getFromName('thumb.png');
            if (is_string($thumb) && $thumb !== '') {
                file_put_contents($dir . '/thumb.png', $thumb);
            } else {
                @unlink($dir . '/thumb.png');
            }
        } finally {
            $zip->close();
        }
        $back = static fn(string $json): string => (string)preg_replace('/(?<![A-Za-z0-9_.\/-])asset:([^"&\\\\\s]+)/u', 'asset.php?id=' . $id . '&file=$1', $json);
        $external = [];
        foreach ((array)($meta['external'] ?? []) as $n => $ref) {
            if (is_string($n) && basename($n) === $n && is_string($ref) && str_starts_with($ref, 'ff:')) {
                $external[$n] = $ref;
            }
        }
        foreach (['cfs', 'app', 'version', 'external'] as $k) {
            unset($meta[$k]);
        }
        foreach (self::META_DROP as $k) {
            unset($meta[$k]);
        }
        $meta = json_decode($back((string)json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), true) ?: [];
        file_put_contents($dir . '/slides.json', $back($slides), LOCK_EX);
        Storage::update($dir . '/meta.json', static function ($old) use ($meta) {
            $old = is_array($old) ? $old : [];
            $keep = array_intersect_key($old, array_flip(self::META_DROP));
            return array_merge($meta, $keep, ['updated_at' => date('c')]);
        }, []);
        return ['ok' => true, 'error' => '', 'external' => $external];
    }
}
