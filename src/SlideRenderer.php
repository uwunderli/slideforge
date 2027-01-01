<?php
/**
 * Wandelt unser slides.json-Format in reveal.js <section>-Markup um.
 * Phase 1: Hintergründe (Farbe/Verlauf/Bild/Video) + Übergang pro Slide.
 * Phase 2 wird hier die Objekt-Ausgabe (Formen/Text/Animationen) ergänzen.
 */
class SlideRenderer
{
    /** Kalender (4.13): Präsentation für das Nachladen im Takt (kalender.php); null = ohne Nachladen (Render-Haken, Export). */
    private static ?string $kalPraesentation = null;
    /** Kalender: false = nur Zwischenspeicher (Vorschaubilder sollen nicht auf Quellen warten). */
    private static bool $kalNetz = true;

    public static function setKalenderPraesentation(?string $id): void
    {
        self::$kalPraesentation = $id;
    }

    /** Hat die Folienliste ein Kalender-Objekt (auch in Gruppen)? */
    private static function objectsHaveKalender(array $objects): bool
    {
        foreach ($objects as $o) {
            if (!is_array($o)) {
                continue;
            }
            if (($o['type'] ?? '') === 'kalender' || (($o['type'] ?? '') === 'group' && self::objectsHaveKalender(is_array($o['children'] ?? null) ? $o['children'] : []))) {
                return true;
            }
        }
        return false;
    }

    /** @var array<string, array{mime:string, b64:string}> Eingebettete Medien für HTML-Export (Blob-Hydration) */
    private static array $inlineMedia = [];
    /** Webseiten-Objekt (4.13.0): in Vorschaubildern/Geister-Folie Platzhalter statt iframe; Signage (Render-Haken) nie interaktiv. */
    private static bool $wsPlatzhalter = false;
    private static bool $wsNieInteraktiv = false;
    /** Vorschaubilder (4.17.3): Video als Standbild (`poster`) oder Video-Symbol statt `<video>` (Filmstreifen blieb schwarz). */
    private static bool $miniatur = false;

    public static function setWebseiteNieInteraktiv(bool $an): void
    {
        self::$wsNieInteraktiv = $an;
    }

    public static function resetInlineMedia(): void
    {
        self::$inlineMedia = [];
    }

    /** @return array<string, array{mime:string, b64:string}> */
    public static function getInlineMedia(): array
    {
        return self::$inlineMedia;
    }

    private static function registerInlineMedia(string $src, string $objId): ?string
    {
        if (strpos($src, 'data:') !== 0) {
            return null;
        }
        /* Nur echtes Base64 und ein schlichter MIME-Typ: der Inhalt landet als Text in
           <script type="text/plain">; ein «</script>» darin würde ausbrechen (4.1.0, B1). */
        if (!preg_match('/^data:([a-zA-Z0-9.+\/-]+);base64,([A-Za-z0-9+\/=\s]++)$/', $src, $m)) {
            return null;
        }
        $mime = $m[1];
        if ($mime === 'application/octet-stream') {
            if (strncmp($m[2], 'UklGR', 5) === 0) {
                $mime = 'audio/wav';
            } elseif (strncmp($m[2], 'ID3', 3) === 0 || strncmp($m[2], '//u', 3) === 0) {
                $mime = 'audio/mpeg';
            }
        }
        $ref = 'sf-media-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $objId);
        self::$inlineMedia[$ref] = ['mime' => $mime, 'b64' => $m[2]];
        return $ref;
    }

    /*
     * Absicherung der Ausgabe (4.1.0, Controller-Befund SignForge B1, 28.11.2026):
     * Jeder Wert aus slides.json, der in style="…", ein SVG-Attribut oder ein anderes
     * Attribut gelangt, geht durch einen dieser Filter. Zahlen werden gecastet, Farben
     * und CSS-Schlüsselwörter nur nach festem Muster bzw. Positivliste übernommen,
     * sonst gilt die Vorgabe. Gültige Werte kommen unverändert heraus.
     */

    /** Endliche Zahl als Text (höchstens 4 Nachkommastellen), sonst Rückfall. */
    private static function num($v, float $fallback = 0.0): string
    {
        $f = (is_int($v) || is_float($v) || (is_string($v) && is_numeric(trim($v)))) ? (float)$v : $fallback;
        if (!is_finite($f)) {
            $f = $fallback;
        }
        $s = rtrim(rtrim(number_format($f, 4, '.', ''), '0'), '.');
        return ($s === '' || $s === '-0') ? '0' : $s;
    }

    /** CSS-/SVG-Farbe: #hex (3/4/6/8), rgb()/rgba()/hsl()/hsla() nur mit Zahlen, Farbnamen nur aus Buchstaben. */
    private static function color($v, string $fallback): string
    {
        if (!is_string($v)) {
            return $fallback;
        }
        $c = trim($v);
        if (preg_match('/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $c)
            || preg_match('/^(?:rgba?|hsla?)\(\s*-?[0-9.]+(?:deg|%)?(?:\s*[,\s]\s*-?[0-9.]+%?){2}(?:\s*[,\/]\s*[0-9.]+%?)?\s*\)$/i', $c)
            || preg_match('/^[a-zA-Z]{3,24}$/', $c)) {
            return $c;
        }
        return $fallback;
    }

    /** Hintergrund-Verlauf (CSS): nur *-gradient(…) aus Zahlen, Farben, Schlüsselwörtern; kein url()/var(). */
    private static function cssGradient($v): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $g = trim($v);
        if (preg_match('/^(?:repeating-)?(?:linear|radial|conic)-gradient\([#%.,()\sa-zA-Z0-9-]*\)$/', $g)
            && !preg_match('/url|var|expression|image|attr/i', $g)) {
            return $g;
        }
        return null;
    }

    /** Schriftfamilie: Buchstaben, Ziffern, Leerzeichen, _ . -; sonst Open Sans. */
    private static function fontFamily($v): string
    {
        return (is_string($v) && preg_match('/^[\p{L}\p{N} _.\-]{1,80}$/u', $v)) ? $v : 'Open Sans';
    }

    /** Schriftstärke aus Positivliste. */
    private static function fontWeight($v): string
    {
        $v = is_scalar($v) ? strtolower(trim((string)$v)) : '';
        return preg_match('/^(?:normal|bold|bolder|lighter|[1-9]00)$/', $v) ? $v : 'normal';
    }

    /** Textausrichtung aus Positivliste. */
    private static function textAlign($v): string
    {
        return in_array($v, ['left', 'right', 'center', 'justify', 'start', 'end'], true) ? $v : 'left';
    }

    /** Klassennamen-Teil (Animationstyp): nur [A-Za-z0-9_-]. */
    private static function classToken($v): string
    {
        return is_scalar($v) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string)$v) : '';
    }

    /** Adresse für Attribute: keine fremden Schemata (javascript:, vbscript: …); erlaubt relativ, http(s), data:, blob:. */
    private static function safeUrl($v): string
    {
        if (!is_string($v)) {
            return '';
        }
        $u = trim($v);
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $u, $m) && !in_array(strtolower($m[1]), ['http', 'https', 'data', 'blob'], true)) {
            return '';
        }
        return $u;
    }

    /** Adresse für CSS url(…): wie safeUrl, dazu Anführungszeichen, Klammern, Backslash und Leerraum prozentkodiert. */
    private static function cssUrl($v): string
    {
        return strtr(self::safeUrl($v), ["'" => '%27', '"' => '%22', '(' => '%28', ')' => '%29', '\\' => '%5C', ' ' => '%20', "\t" => '%09', "\n" => '%0A', "\r" => '%0D']);
    }

    // Muss exakt zu den Formel-Funktionen in editor.js passen (buildShapePoints() dort),
    // damit Editor-Vorschau und exportierter Foliensatz identisch aussehen.
    private const SHAPE_POINTS = [
        'triangle' => [[50, 0], [100, 100], [0, 100]],
    ];
    private const SHAPE_OPEN = ['line' => true, 'bracket' => true];

    private static function starPoints(float $w, float $h, int $n): array
    {
        $n = max(3, min(20, $n));
        $cx = $w / 2; $cy = $h / 2; $rx = $w / 2; $ry = $h / 2; $innerRatio = 0.5;
        $pts = [];
        for ($i = 0; $i < $n * 2; $i++) {
            $r = ($i % 2 === 0) ? 1 : $innerRatio;
            $angle = -M_PI / 2 + $i * M_PI / $n;
            $pts[] = [$cx + $r * $rx * cos($angle), $cy + $r * $ry * sin($angle)];
        }
        return $pts;
    }

    /** Spitze (Länge %, Vorgabe 40) und Schaft (Dicke %, Vorgabe 30) einstellbar (3.12.10); gleiche Rechnung wie editor.js arrowPoints. */
    /** Verlaufsfarbe mit Deckkraft 0–100 als rgba() (3.12.23); gleiche Rechnung wie editor.js gradRgba. */
    /**
     * Farbpunkte des Verlaufs (3.12.29), aufsteigend nach Position: [['c'=>'#hex','a'=>0–100,'p'=>0–100], …].
     * Ohne gradStops: zwei Punkte aus gradColor1/2 und gradAlpha1/2 bei 0 % und 100 %. Gleiche Regeln wie editor.js normGradStops.
     */
    private static function gradStopsOf(array $obj): array
    {
        $out = [];
        if (is_array($obj['gradStops'] ?? null)) {
            foreach (array_slice($obj['gradStops'], 0, 12) as $s) {
                if (!is_array($s)) continue;
                $c = (string)($s['c'] ?? '');
                $out[] = [
                    'c' => preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#3a6c8d',
                    'a' => is_numeric($s['a'] ?? null) ? (int)max(0, min(100, (float)$s['a'])) : 100,
                    'p' => is_numeric($s['p'] ?? null) ? (int)max(0, min(100, (float)$s['p'])) : 0,
                ];
            }
        }
        if (count($out) < 2) {
            $c1 = (string)($obj['gradColor1'] ?? '#3a6c8d');
            $c2 = (string)($obj['gradColor2'] ?? '#87b42b');
            $out = [
                ['c' => preg_match('/^#[0-9a-fA-F]{6}$/', $c1) ? $c1 : '#3a6c8d', 'a' => (int)max(0, min(100, (float)($obj['gradAlpha1'] ?? 100))), 'p' => 0],
                ['c' => preg_match('/^#[0-9a-fA-F]{6}$/', $c2) ? $c2 : '#87b42b', 'a' => (int)max(0, min(100, (float)($obj['gradAlpha2'] ?? 100))), 'p' => 100],
            ];
        }
        usort($out, fn($x, $y) => $x['p'] <=> $y['p']);
        return $out;
    }

    private static function gradSvgStops(array $obj): string
    {
        $html = '';
        foreach (self::gradStopsOf($obj) as $s) {
            $html .= '<stop offset="' . ($s['p'] / 100) . '" stop-color="' . $s['c'] . '" stop-opacity="' . self::gradOpacity($s['a']) . '"/>';
        }
        return $html;
    }

    private static function gradOpacity($alpha): string
    {
        $a = max(0, min(100, $alpha === null || $alpha === '' ? 100 : (float)$alpha)) / 100;
        return rtrim(rtrim(number_format($a, 3, '.', ''), '0'), '.') ?: '0';
    }

    private static function gradRgba(string $hex, $alpha): string
    {
        $a = max(0, min(100, $alpha === null || $alpha === '' ? 100 : (float)$alpha)) / 100;
        if (!preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m)) {
            return self::color($hex, '#3a6c8d');
        }
        $n = hexdec($m[1]);
        return sprintf('rgba(%d,%d,%d,%s)', ($n >> 16) & 255, ($n >> 8) & 255, $n & 255, rtrim(rtrim(number_format($a, 3, '.', ''), '0'), '.') ?: '0');
    }

    private static function arrowPoints(float $w, float $h, string $style, $head = 40, $shaft = 30): array
    {
        $L = max(5, min(95, (float)$head ?: 40)) / 100;
        $d = $L / 2;
        $sv = (float)$shaft ?: 30;
        $sh1 = min(0.8, max(0.05, $sv / 100)) / 2;
        $sh2 = min(0.5, max(0.05, $sv / 100)) / 2;
        $a = 1 - $L;
        $base = [[0, 0.5 - $sh1], [$a, 0.5 - $sh1], [$a, 0.1], [1, 0.5], [$a, 0.9], [$a, 0.5 + $sh1], [0, 0.5 + $sh1]];
        $lo = 0.5 - $sh2; $hi = 0.5 + $sh2;
        $doubleH = [[0, 0.5], [$d, 0.25], [$d, $lo], [1 - $d, $lo], [1 - $d, 0.25], [1, 0.5], [1 - $d, 0.75], [1 - $d, $hi], [$d, $hi], [$d, 0.75]];
        $doubleV = [[0.5, 0], [0.25, $d], [$lo, $d], [$lo, 1 - $d], [0.25, 1 - $d], [0.5, 1], [0.75, 1 - $d], [$hi, 1 - $d], [$hi, $d], [0.75, $d]];
        if ($style === 'left') $tpl = array_map(fn($p) => [1 - $p[0], $p[1]], $base);
        elseif ($style === 'up') $tpl = array_map(fn($p) => [$p[1], 1 - $p[0]], $base);
        elseif ($style === 'down') $tpl = array_map(fn($p) => [$p[1], $p[0]], $base);
        elseif ($style === 'double-h') $tpl = $doubleH;
        elseif ($style === 'double-v') $tpl = $doubleV;
        else $tpl = $base;
        return array_map(fn($p) => [$p[0] * $w, $p[1] * $h], $tpl);
    }

    private static function sampleCubicBezier(
        float $x0, float $y0, float $x1, float $y1, float $x2, float $y2, float $x3, float $y3, int $steps
    ): array {
        $pts = [];
        $n = max(2, $steps);
        for ($i = 0; $i <= $n; $i++) {
            $t = $i / $n;
            $u = 1 - $t;
            $a = $u * $u * $u;
            $b = 3 * $u * $u * $t;
            $c = 3 * $u * $t * $t;
            $d = $t * $t * $t;
            $pts[] = [$a * $x0 + $b * $x1 + $c * $x2 + $d * $x3, $a * $y0 + $b * $y1 + $c * $y2 + $d * $y3];
        }
        return $pts;
    }

    private static function bracketPoints(float $w, float $h, string $style): array
    {
        $isRight = strpos($style, 'right') !== false;
        $pts = [];
        if (strpos($style, 'square') === 0) {
            if ($isRight) { $pts = [[0, 0], [1, 0], [1, 1], [0, 1]]; }
            else { $pts = [[1, 0], [0, 0], [0, 1], [1, 1]]; }
        } elseif (strpos($style, 'round') === 0) {
            // Rund: elliptischer Halbbogen (typografische Klammer), Spitzen mit horizontaler Tangente
            $k = 0.55228475;
            $segs = $isRight
                ? [
                    [0.00, 0.00, $k, 0.00, 1.00, 0.5 - $k * 0.5, 1.00, 0.50],
                    [1.00, 0.50, 1.00, 0.5 + $k * 0.5, $k, 1.00, 0.00, 1.00],
                ]
                : [
                    [1.00, 0.00, 1 - $k, 0.00, 0.00, 0.5 - $k * 0.5, 0.00, 0.50],
                    [0.00, 0.50, 0.00, 0.5 + $k * 0.5, 1 - $k, 1.00, 1.00, 1.00],
                ];
            foreach ($segs as $si => $s) {
                $sampled = self::sampleCubicBezier($s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], 16);
                $start = $si === 0 ? 0 : 1;
                for ($i = $start, $len = count($sampled); $i < $len; $i++) {
                    $pts[] = $sampled[$i];
                }
            }
        } else {
            // Geschweift: typografische Accolade aus 4 kubischen Béziers (wie editor.js)
            $segs = $isRight
                ? [
                    [0.08, 0.00, 0.08, 0.06, 0.52, 0.10, 0.52, 0.28],
                    [0.52, 0.28, 0.52, 0.42, 0.95, 0.46, 1.00, 0.50],
                    [1.00, 0.50, 0.95, 0.54, 0.52, 0.58, 0.52, 0.72],
                    [0.52, 0.72, 0.52, 0.90, 0.08, 0.94, 0.08, 1.00],
                ]
                : [
                    [0.92, 0.00, 0.92, 0.06, 0.48, 0.10, 0.48, 0.28],
                    [0.48, 0.28, 0.48, 0.42, 0.05, 0.46, 0.00, 0.50],
                    [0.00, 0.50, 0.05, 0.54, 0.48, 0.58, 0.48, 0.72],
                    [0.48, 0.72, 0.48, 0.90, 0.92, 0.94, 0.92, 1.00],
                ];
            foreach ($segs as $si => $s) {
                $sampled = self::sampleCubicBezier($s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], 12);
                $start = $si === 0 ? 0 : 1;
                for ($i = $start, $len = count($sampled); $i < $len; $i++) {
                    $pts[] = $sampled[$i];
                }
            }
        }
        return array_map(fn($p) => [$p[0] * $w, $p[1] * $h], $pts);
    }

    private static function bubblePoints(float $w, float $h, string $style): array
    {
        if ($style === 'rect-right') {
            $tpl = [[0, 0], [1, 0], [1, 0.75], [0.8, 0.75], [0.8, 1], [0.65, 0.75], [0, 0.75]];
            return array_map(fn($p) => [$p[0] * $w, $p[1] * $h], $tpl);
        }
        if ($style === 'oval') {
            $n = 32; $cx = 0.5; $cy = 0.4; $rx = 0.48; $ry = 0.36;
            $notchStart = 195; $notchEnd = 235;
            $raw = []; $inserted = false;
            for ($i = 0; $i <= $n; $i++) {
                $deg = ($i / $n) * 360;
                if ($deg >= $notchStart && $deg <= $notchEnd) {
                    if (!$inserted) {
                        $raw[] = [0.34, 0.73]; $raw[] = [0.16, 1]; $raw[] = [0.30, 0.76];
                        $inserted = true;
                    }
                    continue;
                }
                $rad = ($deg - 90) * M_PI / 180;
                $raw[] = [$cx + $rx * cos($rad), $cy + $ry * sin($rad)];
            }
            return array_map(fn($p) => [$p[0] * $w, $p[1] * $h], $raw);
        }
        if ($style === 'cloud') {
            $n = 48; $cx = 0.5; $cy = 0.42; $rx = 0.42; $ry = 0.32; $bumps = 6; $bumpAmp = 0.07;
            $notchStart = 205; $notchEnd = 235;
            $boundaryPoint = function ($deg) use ($cx, $cy, $rx, $ry, $bumps, $bumpAmp) {
                $t = ($deg / 360) * M_PI * 2;
                $r = 1 + $bumpAmp * sin($bumps * $t);
                return [$cx + $rx * $r * cos($t), $cy + $ry * $r * sin($t)];
            };
            $pts = []; $inserted = false;
            for ($i = 0; $i <= $n; $i++) {
                $deg = ($i / $n) * 360;
                if ($deg > $notchStart && $deg < $notchEnd) {
                    if (!$inserted) {
                        [$px1, $py1] = $boundaryPoint($notchStart);
                        [$px2, $py2] = $boundaryPoint($notchEnd);
                        $midX = ($px1 + $px2) / 2; $midY = ($py1 + $py2) / 2;
                        $dirX = $midX - $cx; $dirY = $midY - $cy;
                        $dirLen = sqrt($dirX * $dirX + $dirY * $dirY) ?: 1;
                        $tipX = $midX + ($dirX / $dirLen) * 0.32;
                        $tipY = $midY + ($dirY / $dirLen) * 0.32 + 0.16;
                        $pts[] = [$px1 * $w, $py1 * $h];
                        $pts[] = [$tipX * $w, $tipY * $h];
                        $pts[] = [$px2 * $w, $py2 * $h];
                        $inserted = true;
                    }
                    continue;
                }
                [$px, $py] = $boundaryPoint($deg);
                $pts[] = [$px * $w, $py * $h];
            }
            return $pts;
        }
        $tpl = [[0, 0], [1, 0], [1, 0.75], [0.35, 0.75], [0.2, 1], [0.2, 0.75], [0, 0.75]];
        return array_map(fn($p) => [$p[0] * $w, $p[1] * $h], $tpl);
    }

    private static function shapePoints(string $shapeType, float $w, float $h, array $obj): array
    {
        // Rückwärtskompatibilität für ältere shapeType-Werte aus Präsentationen von vor diesem Update.
        if ($shapeType === 'arrow-thin' || $shapeType === 'arrow-thick') return self::arrowPoints($w, $h, 'right');
        if ($shapeType === 'wave-banner') {
            $tpl = [[0, 15], [25, 0], [50, 15], [75, 0], [100, 15], [100, 85], [75, 100], [50, 85], [25, 100], [0, 85]];
            return array_map(fn($p) => [$p[0] / 100 * $w, $p[1] / 100 * $h], $tpl);
        }
        if ($shapeType === 'star') return self::starPoints($w, $h, (int)($obj['starPoints'] ?? 5));
        if ($shapeType === 'arrow') return self::arrowPoints($w, $h, $obj['arrowStyle'] ?? 'right', $obj['arrowHead'] ?? 40, $obj['arrowShaft'] ?? 30);
        if ($shapeType === 'bracket') return self::bracketPoints($w, $h, $obj['bracketStyle'] ?? 'curly-left');
        if ($shapeType === 'speech-bubble') return self::bubblePoints($w, $h, $obj['bubbleStyle'] ?? 'rect-left');
        if ($shapeType === 'line') return [[0, $h / 2], [$w, $h / 2]];
        $tpl = self::SHAPE_POINTS[$shapeType] ?? self::SHAPE_POINTS['triangle'];
        return array_map(fn($p) => [(float)$p[0] / 100 * $w, (float)$p[1] / 100 * $h], $tpl);
    }

    /** Ausblende-Effekte (animExit.type) → CSS-Klasse sf-exit-<typ>. */
    private const EXIT_TYPES = ['fade', 'up', 'down', 'left', 'right', 'shrink', 'grow'];

    /**
     * Ausblende-Effekt eines Objekts, bereinigt; null = keiner.
     * Form im Datenmodell: animExit {type, order, duration, auto} (3.10.0).
     * 4.12.0: start klick|mit|nach (fehlt = klick, wie bisher), verzoegerung (s) und bezug {id, teil ein|aus} für «mit/nach» ohne Klick.
     * Gleiche Regeln wie normExit() in editor.js. Ohne Klick ist das Ausblenden kein Fragment, textAnimJs (ordnen/ausStellen) startet es.
     */
    public static function exitOf(array $o): ?array
    {
        $e = $o['animExit'] ?? null;
        if (!is_array($e)) {
            return null;
        }
        $type = (string)($e['type'] ?? 'none');
        if (!in_array($type, self::EXIT_TYPES, true)) {
            return null;
        }
        $out = [
            'type' => $type,
            'order' => max(1, (int)($e['order'] ?? 1)),
            'duration' => max(0, min(60000, (int)($e['duration'] ?? 0))),
            'auto' => max(0, min(3600000, (int)($e['auto'] ?? 0))),
            'start' => in_array($e['start'] ?? '', ['mit', 'nach'], true) ? (string)$e['start'] : 'klick',
        ];
        if ($out['start'] !== 'klick') {
            $vz = is_numeric($e['verzoegerung'] ?? null) ? round(max(0, min(60, (float)$e['verzoegerung'])) * 10) / 10 : 0;
            if ($vz > 0) {
                $out['verzoegerung'] = $vz;
            }
            $bezug = self::bezugOf($e['bezug'] ?? null);
            if ($bezug !== null) {
                $out['bezug'] = $bezug;
            }
        }
        return $out;
    }

    /** Bezug eines Starts «mit/nach» (4.12.0): {id, teil ein|aus}; null = vorheriger Eintrag. Gleich wie normBezug() in editor.js. */
    public static function bezugOf($b): ?array
    {
        if (!is_array($b) || !is_scalar($b['id'] ?? null)) {
            return null;
        }
        $id = (string)$b['id'];
        if ($id === '' || strlen($id) > 64 || !preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }
        return ['id' => $id, 'teil' => ($b['teil'] ?? '') === 'aus' ? 'aus' : 'ein'];
    }

    /** Sammelt die Animations-Einheiten eines Objekts (auch der Kinder einer Gruppe). */
    private static function collectAnimUnits(array $o, string $key, array &$units): void
    {
        if (($o['type'] ?? '') === 'group') {
            foreach (array_values($o['children'] ?? []) as $ci => $child) {
                if (is_array($child)) {
                    self::collectAnimUnits($child, $key . '.' . $ci, $units);
                }
            }
        }
        $lastIn = null;
        if (($o['animType'] ?? 'none') !== 'none' && ($o['type'] ?? '') !== 'group') {
            $baseOrder = max(1, (int)($o['animOrder'] ?? 1));
            $ms = (int)($o['animAutoAdvance'] ?? 0);
            if (($o['type'] ?? '') === 'text' && !empty($o['animPerLine']) && self::textAnimOf($o) === null && self::textFormOf($o) === null) {
                $lines = preg_split('/\n/', $o['text'] ?? '');
                $sub = 0;
                foreach (array_keys($lines) as $lineIndex) {
                    if (!self::isAnimatablePerLineText($lines[$lineIndex])) {
                        continue;
                    }
                    $units[] = ['key' => $key, 'kind' => 'in', 'lineIndex' => $lineIndex, 'order' => $baseOrder, 'sub' => $sub, 'ms' => $ms];
                    $lastIn = [$baseOrder, $sub];
                    $sub++;
                }
            } else {
                $units[] = ['key' => $key, 'kind' => 'in', 'lineIndex' => -1, 'order' => $baseOrder, 'sub' => 0, 'ms' => $ms];
                $lastIn = [$baseOrder, 0];
            }
        }
        $exit = self::exitOf($o);
        // Ausblenden ohne Klick (4.12.0) ist kein Schritt: es läuft in der Abfolge (buildSlideFragmentPlan: ausPos/ausGruppe).
        if ($exit !== null && $exit['start'] === 'klick') {
            $order = $exit['order'];
            $sub = 0;
            // Ausblenden kommt immer nach dem letzten Einblende-Schritt desselben Objekts.
            if ($lastIn !== null && ($order < $lastIn[0] || ($order === $lastIn[0] && $sub <= $lastIn[1]))) {
                $order = $lastIn[0];
                $sub = $lastIn[1] + 1;
            }
            $units[] = ['key' => $key, 'kind' => 'exit', 'lineIndex' => -1, 'order' => $order, 'sub' => $sub, 'ms' => $exit['auto']];
        }
    }

    /**
     * Plant alle Animations-Schritte einer Folie und vergibt fortlaufende
     * Fragment-Indizes (1, 2, 3, …). Ein Schritt = eine Klick-Nummer: Objekte mit
     * derselben Nummer (Einblenden wie Ausblenden) kommen gleichzeitig, reveal.js
     * gruppiert gleiche data-fragment-index-Werte. Zeilen eines zeilenweise
     * animierten Textes bekommen Unterschritte (Nummer, Zeile) – so überlappen
     * zwei Textfelder nicht (links ab 1, rechts ab 2).
     */
    private static function buildSlideFragmentPlan(array $objects): array
    {
        $units = [];
        foreach (array_values($objects) as $objIndex => $o) {
            if (is_array($o)) {
                self::collectAnimUnits($o, (string)$objIndex, $units);
            }
        }

        usort($units, function (array $a, array $b): int {
            return [$a['order'], $a['sub']] <=> [$b['order'], $b['sub']];
        });

        $stepOf = [];
        $stepMs = [];
        $fragmentIndex = [];
        $exitIndex = [];
        foreach ($units as $u) {
            $k = $u['order'] . ':' . $u['sub'];
            if (!isset($stepOf[$k])) {
                $stepOf[$k] = count($stepOf) + 1;
                $stepMs[$stepOf[$k]] = 0;
            }
            $step = $stepOf[$k];
            if ($u['ms'] > $stepMs[$step]) {
                $stepMs[$step] = $u['ms'];
            }
            if ($u['kind'] === 'exit') {
                $exitIndex[$u['key']] = $step;
            } else {
                $fragmentIndex[$u['key']][$u['lineIndex']] = $step;
            }
        }

        /* Abfolge der Text-Animationen (4.7.0): Texte mit Anfang ohne Klick («mit/nach vorherigem») hängen am vorherigen Eintrag
           der Reihenfolge (animOrder, bei Gleichstand Lage im Stapel – wie die Liste im Editor). Steht davor ein Klick-Schritt,
           werden sie Teil seines Fragments (gleicher data-fragment-index, kein eigener Klick); sonst laufen sie ab Folienstart. */
        /* 4.12.0: das Ausblenden hat einen eigenen Eintrag (Nummer animExit.order, hinter dem Einblenden desselben Objekts).
           Mit Klick beginnt es eine Gruppe wie ein Klick-Einblenden; ohne Klick («mit/nach vorherigem», Bezug) läuft es in der Abfolge. */
        $eintraege = [];
        $seq = 0;
        $sammeln = function (array $o, string $key) use (&$sammeln, &$eintraege, &$seq): void {
            $seq++;
            $exit = self::exitOf($o);
            $istGruppe = ($o['type'] ?? '') === 'group';
            if ($istGruppe) {
                foreach (array_values($o['children'] ?? []) as $ci => $child) {
                    if (is_array($child)) {
                        $sammeln($child, $key . '.' . $ci);
                    }
                }
            } else {
                $ta = self::textAnimOf($o);
                $taIn = $ta !== null && $ta['effekt'] !== 'keiner' && $ta['wann'] !== 'ende';
                $kopf = ($o['animType'] ?? 'none') !== 'none';
                if ($kopf || $taIn) {
                    $eintraege[] = ['key' => $key, 'order' => max(1, (int)($o['animOrder'] ?? 1)), 'seq' => $seq, 'teil' => 0,
                        'kopf' => $kopf, 'ta' => $taIn, 'aus' => false];
                }
            }
            if ($exit !== null) {
                $eintraege[] = ['key' => $key, 'order' => $exit['order'], 'seq' => $seq, 'teil' => 1,
                    'kopf' => $exit['start'] === 'klick', 'ta' => false, 'aus' => true];
            }
        };
        foreach (array_values($objects) as $objIndex => $o) {
            if (is_array($o)) {
                $sammeln($o, (string)$objIndex);
            }
        }
        usort($eintraege, fn(array $a, array $b): int => [$a['order'], $a['seq'], $a['teil']] <=> [$b['order'], $b['seq'], $b['teil']]);
        $taPos = [];
        $taGruppe = [];
        $taStart = [];
        $ausPos = [];
        $ausGruppe = [];
        $pos = 0;
        $gruppe = 0;
        foreach ($eintraege as $e) {
            if ($e['kopf'] && $e['aus'] && isset($exitIndex[$e['key']])) {
                $gruppe = (int)$exitIndex[$e['key']];
            } elseif ($e['kopf'] && !$e['aus'] && isset($fragmentIndex[$e['key']])) {
                $gruppe = (int)min($fragmentIndex[$e['key']]);
            }
            if ($e['aus']) {
                if (!$e['kopf']) {
                    $ausPos[$e['key']] = ++$pos;
                    $ausGruppe[$e['key']] = $gruppe;
                }
                continue;
            }
            if (!$e['ta']) {
                continue;
            }
            $taPos[$e['key']] = ++$pos;
            $taGruppe[$e['key']] = $gruppe;
            if (!$e['kopf'] && $gruppe > 0) {
                $taStart[$e['key']] = $gruppe;
                $fragmentIndex[$e['key']][-1] = $gruppe;
            }
        }

        $autoAdvanceForOrder = [];
        $firstUnitAutoMs = null;
        $hasManualStep = false;
        foreach ($stepMs as $step => $ms) {
            if ($ms <= 0) {
                $hasManualStep = true;
                continue;
            }
            if ($step === 1) {
                // Erster Schritt nach Folienstart (ohne Klick)
                $firstUnitAutoMs = $ms;
                continue;
            }
            $autoAdvanceForOrder[$step - 1] = $ms;
        }

        return [
            'fragmentIndex' => $fragmentIndex,
            'exitIndex' => $exitIndex,
            'autoAdvanceForOrder' => $autoAdvanceForOrder,
            'firstUnitAutoMs' => $firstUnitAutoMs,
            'animStepCount' => count($stepMs),
            'wantsGhostPreview' => count($stepMs) >= 2 && $hasManualStep,
            'hasExit' => $exitIndex !== [] || $ausPos !== [],
            'ausPos' => $ausPos,
            'ausGruppe' => $ausGruppe,
            'taPos' => $taPos,
            'taGruppe' => $taGruppe,
            'taStart' => $taStart,
        ];
    }

    /**
     * CSS für Ausblende-Wrapper. reveal.js kennt nur fade-out als Ausgang; die
     * Richtungen und Grössen kommen von hier. Im Druck (PDF) bleibt alles sichtbar,
     * wie im Editor.
     */
    private static function exitCss(): string
    {
        $base = '.reveal .slides section .fragment.sf-exit';
        $aus = '.reveal .slides section .sf-exit.sf-aus';
        return '<style>'
            . $base . '{opacity:1;visibility:inherit;transform:none;}'
            . $base . '.visible{opacity:0;visibility:hidden;}'
            . $base . '.sf-exit-up.visible{transform:translateY(-40px);}'
            . $base . '.sf-exit-down.visible{transform:translateY(40px);}'
            . $base . '.sf-exit-left.visible{transform:translateX(-40px);}'
            . $base . '.sf-exit-right.visible{transform:translateX(40px);}'
            . $base . '.sf-exit-shrink.visible{transform:scale(0.7);}'
            . $base . '.sf-exit-grow.visible{transform:scale(1.3);}'
            . 'html.print-pdf ' . $base . ',html.reveal-print ' . $base
            . '{opacity:1 !important;visibility:inherit !important;transform:none !important;}'
            /* Ausblenden ohne Klick (4.12.0): kein Fragment, textAnimJs setzt sf-aus-los. Übergang wie reveal.js-Fragmente. */
            . $aus . '{opacity:1;visibility:inherit;transform:none;transition:all .2s ease;}'
            . $aus . '.sf-aus-los{opacity:0;visibility:hidden;}'
            . $aus . '.sf-exit-up.sf-aus-los{transform:translateY(-40px);}'
            . $aus . '.sf-exit-down.sf-aus-los{transform:translateY(40px);}'
            . $aus . '.sf-exit-left.sf-aus-los{transform:translateX(-40px);}'
            . $aus . '.sf-exit-right.sf-aus-los{transform:translateX(40px);}'
            . $aus . '.sf-exit-shrink.sf-aus-los{transform:scale(0.7);}'
            . $aus . '.sf-exit-grow.sf-aus-los{transform:scale(1.3);}'
            . $aus . '.sf-exit-ta.sf-aus-los{opacity:1;visibility:inherit;transform:none;}'
            . 'html.print-pdf ' . $aus . ',html.reveal-print ' . $aus
            . '{opacity:1 !important;visibility:inherit !important;transform:none !important;}'
            . '</style>';
    }

    /**
     * Legt um ein fertig gerendertes Objekt den Ausblende-Wrapper (äusseres Fragment).
     * $html ist das Objekt mit left/top 0 relativ zum Wrapper.
     */
    private static function wrapExit(string $html, array $exit, array $plan, string $key, $x, $y, $w, $h, string $extraClass = '', string $id = ''): string
    {
        $style = sprintf('position:absolute; left:%dpx; top:%dpx; width:%dpx; height:%dpx;', $x, $y, $w, $h);
        if ($exit['duration'] > 0) {
            $style .= 'transition-duration:' . (int)$exit['duration'] . 'ms !important;';
        }
        $idAttr = $id !== '' ? ' data-sf-aus="' . h($id) . '"' : '';
        if ($exit['start'] !== 'klick') {
            // Ohne Klick (4.12.0): kein Fragment; textAnimJs setzt sf-aus-los zur Zeit aus der Abfolge (ordnen).
            $bezug = $exit['bezug'] ?? null;
            return '<div class="sf-exit sf-aus sf-exit-' . h($exit['type']) . $extraClass . '"' . $idAttr
                . ' data-sf-ta-start="' . h($exit['start']) . '" data-sf-ta-vz="' . (int)round(($exit['verzoegerung'] ?? 0) * 1000) . '"'
                . ' data-sf-ta-pos="' . (int)($plan['ausPos'][$key] ?? 0) . '" data-sf-ta-gruppe="' . (int)($plan['ausGruppe'][$key] ?? 0) . '"'
                . ($bezug ? ' data-sf-bezug="' . h($bezug['id']) . '" data-sf-bezug-teil="' . h($bezug['teil']) . '"' : '')
                . ' style="' . $style . '">' . $html . "</div>\n";
        }
        $order = (int)($plan['exitIndex'][$key] ?? $exit['order']);
        return '<div class="fragment sf-exit sf-exit-' . h($exit['type']) . $extraClass . '" data-fragment-index="' . $order . '"'
            . self::fragmentAutoSlideAttr($plan, $order) . $idAttr . ' style="' . $style . '">' . $html . "</div>\n";
    }

    /** Kennung eines Objekts für Bezüge (4.12.0), nur wenn sie gültig ist. */
    private static function bezugId(array $o): string
    {
        $b = self::bezugOf(['id' => $o['id'] ?? null]);
        return $b === null ? '' : $b['id'];
    }

    private const TRANSITIONS = ['none', 'fade', 'slide', 'convex', 'concave', 'zoom'];

    /**
     * Übergang wie PowerPoint: er gehört zur kommenden Folie und gilt für beide Seiten des Wechsels.
     * Folie i kommt mit ihrem eigenen Übergang herein (-in, auch rückwärts verlassen) und geht mit dem
     * Übergang der nächsten gezeigten Folie hinaus (-out, auch rückwärts wieder betreten).
     * Ausgeblendete Folien (presentDisabled) werden beim Suchen der nächsten übersprungen.
     * @return array<int, array{0:string,1:string}> je Folie [in, out]
     */
    private static function transitionPairs(array $slides): array
    {
        $own = [];
        foreach ($slides as $i => $slide) {
            $t = (string)($slide['transition'] ?? '');
            $own[$i] = in_array($t, self::TRANSITIONS, true) ? $t : 'slide';
        }
        $pairs = [];
        $n = count($slides);
        for ($i = 0; $i < $n; $i++) {
            $out = $own[$i];
            for ($j = $i + 1; $j < $n; $j++) {
                if (empty($slides[$j]['presentDisabled'])) {
                    $out = $own[$j];
                    break;
                }
            }
            $pairs[$i] = [$own[$i], $out];
        }
        return $pairs;
    }

    /**
     * reveal.js kennt fade und none nur für beide Seiten; hier die getrennten -in/-out-Formen.
     * Die hereinkommende Folie (Zustand present) nimmt data-sf-enter: vorwärts ihr -in, rückwärts ihr -out.
     * Das Skript setzt data-sf-enter nach jedem Wechsel für den nächsten (Folien davor: out, danach: in).
     */
    private static function transitionCss(bool $withScript = true): string
    {
        $s = '.reveal .slides>section';
        return '<style>'
            . $s . '[data-transition~=fade-in].future,' . $s . '[data-transition~=fade-out].past,'
            . $s . '[data-sf-enter=fade].present'
            . '{transform:none;transition:opacity .5s;}'
            . $s . '[data-transition~=none-in].future,' . $s . '[data-transition~=none-out].past,'
            . $s . '[data-sf-enter=none].present'
            . '{transform:none;transition:none;}'
            /* 4.20.8: Hintergrund in der Folie (hgRahmenJs) – liegt unter den Objekten, bewegt/blendet mit der Folie, kein eigener Übergang. */
            . $s . '>.slide-background.sf-hg-in-folie{display:block!important;position:absolute!important;left:0!important;top:0!important;'
            . 'width:100%!important;height:100%!important;margin:0!important;opacity:1!important;visibility:inherit!important;'
            . 'transform:none!important;transition:none!important;z-index:0!important;pointer-events:none;'
            /* 4.20.10: abschneiden (Unschärfe/Zoom ragte über die Folie, vorher schnitt .backgrounds) und eigene Ebene
               (der unscharfe/grosse Hintergrund wird im Übergang nicht in jedem Bild neu gezeichnet). */
            . 'overflow:hidden!important;contain:paint;will-change:transform;}'
            . '</style>'
            . ($withScript ? '<script>' . self::transitionJs() . '</script>' : '');
    }

    /**
     * Laufzeit-Skript zu transitionCss() (setzt data-sf-enter nach jedem Wechsel). Öffentlich, damit der
     * Render-Haken es in runtimeJs statt als Inline-Skript in den Abschnitten liefert (Apps mit CSP-Nonce, 4.1.0).
     * Läuft auch, wenn es erst nach dem load-Ereignis eingesetzt wird.
     */
    public static function transitionJs(): string
    {
        return '(function(){function mark(){var R=window.Reveal;if(!R||!R.getIndices)return;'
            . 'var c=R.getIndices().h;'
            . 'document.querySelectorAll(".reveal .slides>section").forEach(function(s,i){'
            . 'var v=s.getAttribute(i<c?"data-sf-out":"data-sf-in");if(v)s.setAttribute("data-sf-enter",v);'
            . 'if(i!==c)hg(s,i<c?"data-sf-out":"data-sf-in");});}'
            /* 4.20.5: Hintergrund (.slide-background, auch Video) macht den Übergang der Folie: gehende Folie vorwärts ihr out,
               kommende ihr in; rückwärts umgekehrt (wie data-sf-enter). reveal.js kennt beim Hintergrund keine -in/-out-Form. */
            . 'function hg(s,a){var b=s&&s.slideBackgroundElement,v=s&&s.getAttribute(a);if(b&&v)b.setAttribute("data-background-transition",v);}'
            . 'function wechsel(e){var p=e&&e.previousSlide,n=e&&e.currentSlide;if(p&&n&&p!==n){'
            . 'var l=Array.prototype.slice.call(document.querySelectorAll(".reveal .slides>section")),vor=l.indexOf(n)>l.indexOf(p);'
            . 'hg(p,vor?"data-sf-out":"data-sf-in");hg(n,vor?"data-sf-in":"data-sf-out");}mark();}'
            /* 4.20.8 (Urs 30.11.: «dass ALLES im gleichen Übergang angezeigt wird und nicht nur der Hintergrund»): blende() aus 4.20.6
               (Inhalt erst aus, dann ein, Hintergrund getrennt) entfällt. Der Hintergrund liegt jetzt in der Folie (hgRahmenJs),
               die ganze Folie macht den Übergang als eine Einheit. */
            . 'function init(){var R=window.Reveal;if(!R||!R.on)return;'
            . 'R.on("ready",mark);R.on("slidechanged",wechsel);if(R.isReady&&R.isReady())mark();}'
            . 'if(document.readyState==="complete")init();else window.addEventListener("load",init);})();';
    }

    private const TA_EFFEKTE = ['schreibmaschine', 'aufstieg', 'verschiebung', 'unschaerfe', 'aufploppen', 'huepfen', 'stampfen',
        'rollen', 'wischen', 'zusammenfuehren', 'flackern'];
    /** Effekte mit Richtung (4.7.0): Aufstieg hoch|runter, sonst Bewegungsrichtung rechts|links. Übrige ohne Richtung. */
    private const TA_RICHTUNGEN = ['aufstieg' => ['hoch', 'runter'], 'verschiebung' => ['rechts', 'links'],
        'rollen' => ['rechts', 'links'], 'wischen' => ['rechts', 'links']];
    private const TA_BETONUNGEN = ['pulsieren', 'wackeln', 'atmen'];
    /** Effekte, deren Teile inline-block brauchen (transform/clip-path wirken nicht auf Inline-Elemente). */
    private const TA_BLOCK = ['aufploppen', 'stampfen', 'rollen', 'wischen'];

    /**
     * Bildfilter (4.9.0), nicht-destruktiv: Feld `bildFilter` am Bild-Objekt bzw. `background.bildFilter` (Hintergrundbild).
     * Das Original in assets/ bleibt unverändert; Editor (editor.js normBildFilter/bildFilterCss) und HTML rechnen gleich:
     *   Reihenfolge: Schnellfilter, dann brightness(1 + helligkeit/100), contrast(1 + kontrast/100), saturate(1 + saettigung/100),
     *   zuletzt blur(unschaerfe px in Folienpixeln). Danach Überlagerung = Farbfläche rgba(farbe, deckkraft/100)
     *   auf den Bildpixeln (4.9.4: Bild-Objekte per CSS mask mit demselben Bild, Bühne source-atop; Hintergrund weiter ganze Fläche).
     *   Schnellfilter: schwarzweiss grayscale(1) · sepia sepia(1) · warm sepia(.3) saturate(1.4)
     *   · kalt hue-rotate(180deg) sepia(.3) hue-rotate(180deg) saturate(1.2) · verblasst contrast(.85) brightness(1.1) saturate(.7).
     * Normalisierung: ganze Zahlen, helligkeit/kontrast/saettigung -100…100, unschaerfe 0…20, deckkraft 0…100, farbe #rrggbb
     * (sonst #000000), schnellfilter aus der Liste (sonst keiner). Alles neutral → null (Feld entfällt).
     */
    private const BF_SCHNELL = [
        'keiner' => [],
        'schwarzweiss' => [['grayscale', 1]],
        'sepia' => [['sepia', 1]],
        'warm' => [['sepia', 0.3], ['saturate', 1.4]],
        'kalt' => [['hue-rotate', 180], ['sepia', 0.3], ['hue-rotate', 180], ['saturate', 1.2]],
        'verblasst' => [['contrast', 0.85], ['brightness', 1.1], ['saturate', 0.7]],
    ];

    public static function bildFilterOf($f): ?array
    {
        if (!is_array($f) || array_is_list($f) && $f !== []) {
            return null;
        }
        $zahl = static function ($v, int $min, int $max): int {
            $n = (is_int($v) || is_float($v) || (is_string($v) && is_numeric(trim($v)))) ? (float)$v : 0.0;
            if (!is_finite($n)) {
                return 0;
            }
            return (int)max($min, min($max, round($n)));
        };
        $ue = is_array($f['ueberlagerung'] ?? null) ? $f['ueberlagerung'] : [];
        $farbe = is_string($ue['farbe'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $ue['farbe']) ? strtolower($ue['farbe']) : '#000000';
        $schnell = is_string($f['schnellfilter'] ?? null) && isset(self::BF_SCHNELL[$f['schnellfilter']]) ? $f['schnellfilter'] : 'keiner';
        $out = [
            'helligkeit' => $zahl($f['helligkeit'] ?? 0, -100, 100),
            'kontrast' => $zahl($f['kontrast'] ?? 0, -100, 100),
            'saettigung' => $zahl($f['saettigung'] ?? 0, -100, 100),
            'unschaerfe' => $zahl($f['unschaerfe'] ?? 0, 0, 20),
            'ueberlagerung' => ['farbe' => $farbe, 'deckkraft' => $zahl($ue['deckkraft'] ?? 0, 0, 100)],
            'schnellfilter' => $schnell,
        ];
        $neutral = $out['helligkeit'] === 0 && $out['kontrast'] === 0 && $out['saettigung'] === 0 && $out['unschaerfe'] === 0
            && $out['ueberlagerung']['deckkraft'] === 0 && $schnell === 'keiner';
        return $neutral ? null : $out;
    }

    /** CSS-Wert für `filter`; $blur = fertige Länge der Unschärfe (z. B. «8px» oder ein calc()). */
    private static function bildFilterCss(array $f, ?string $blur = null): string
    {
        $ops = self::BF_SCHNELL[$f['schnellfilter']] ?? [];
        if ($f['helligkeit'] !== 0) {
            $ops[] = ['brightness', 1 + $f['helligkeit'] / 100];
        }
        if ($f['kontrast'] !== 0) {
            $ops[] = ['contrast', 1 + $f['kontrast'] / 100];
        }
        if ($f['saettigung'] !== 0) {
            $ops[] = ['saturate', 1 + $f['saettigung'] / 100];
        }
        $teile = [];
        foreach ($ops as [$op, $wert]) {
            $teile[] = $op . '(' . self::num($wert) . ($op === 'hue-rotate' ? 'deg' : '') . ')';
        }
        if ($f['unschaerfe'] > 0) {
            $teile[] = 'blur(' . ($blur ?? ($f['unschaerfe'] . 'px')) . ')';
        }
        return $teile ? implode(' ', $teile) : 'none';
    }

    /** Farbe der Überlagerung als rgba() oder null (Deckkraft 0). */
    private static function bildFilterUeber(array $f): ?string
    {
        $d = $f['ueberlagerung']['deckkraft'] ?? 0;
        return $d > 0 ? self::gradRgba($f['ueberlagerung']['farbe'], $d) : null;
    }

    /**
     * Bild-Stil (4.9.3, Urs 29.11. «bei SVG-Bildern auch Konturen wie bei der Schrift»): Feld `bildStil {art, …}` nur an
     * Bild-Objekten (nicht am Folienhintergrund). Wirkt entlang der Form, also um die nicht transparenten Pixel (SVG, PNG mit
     * Transparenz); bei JPG ums Rechteck. Editor (editor.js normBildStil/bildStilCss) und HTML nutzen dieselbe CSS-Kette
     * (Bühne: ctx.filter auf einer grösseren Leinwand; HTML: CSS `filter` auf einer Hülle um Bild + Überlagerung), Längen in Folienpixeln:
     *   schatten: drop-shadow(abstand·cos(richtung) abstand·sin(richtung) unschaerfe rgba(farbe, deckkraft)), y nach unten.
     *   leuchten: drop-shadow(0 0 staerke/2 rgba) drop-shadow(0 0 staerke rgba).
     *   kontur:   gestapelte drop-shadow ohne Unschärfe in voller Farbe (keine Deckkraft: die Kette würde sie aufschaukeln):
     *             n = clamp(ceil(log2(staerke)), 0, 5); je Achse die Versätze staerke/2, staerke/4, …, staerke/2^n, staerke/2^n
     *             (Teilsummen 0…staerke in Schritten staerke/2^n ≤ ~1 px), danach −staerke. Jede drop-shadow schattet das bisherige
     *             Ergebnis, so entsteht die Ausweitung um ±staerke als Quadrat (wie feMorphology dilate) — erst x, dann y.
     *             Gewählt statt SVG-Filter url(#…), weil ctx.filter auf der Bühne dieselbe Kette ohne Dokument-Verweis zeichnet.
     * Reihenfolge: Bildfilter auf dem Bild, Überlagerung (mit Stil nur auf den Bildpixeln, nicht über der Kontur), dann der Stil.
     */
    private const BS_ARTEN = [
        'schatten' => ['farbe' => '#000000', 'abstand' => 10, 'richtung' => 45, 'unschaerfe' => 10, 'deckkraft' => 60],
        'kontur' => ['farbe' => '#ffffff', 'staerke' => 6],
        'leuchten' => ['farbe' => '#ffd400', 'staerke' => 16, 'deckkraft' => 80],
    ];
    private const BS_BEREICH = ['abstand' => [0, 100], 'richtung' => [0, 360], 'unschaerfe' => [0, 50], 'deckkraft' => [0, 100], 'staerke' => [1, 40]];

    /** Bild-Stil bereinigt (gleiche Regeln wie editor.js normBildStil); null = keiner. */
    public static function bildStilOf($s): ?array
    {
        if (!is_array($s) || !is_string($s['art'] ?? null) || !isset(self::BS_ARTEN[$s['art']])) {
            return null;
        }
        $out = ['art' => $s['art']];
        foreach (self::BS_ARTEN[$s['art']] as $k => $vorgabe) {
            $v = $s[$k] ?? null;
            if (is_string($vorgabe)) {
                $f = is_string($v) ? strtolower(trim($v)) : '';
                $out[$k] = preg_match('/^#[0-9a-f]{6}$/', $f) ? $f : $vorgabe;
            } else {
                [$min, $max] = self::BS_BEREICH[$k];
                $n = (is_int($v) || is_float($v) || (is_string($v) && is_numeric(trim($v)))) ? (float)$v : null;
                $out[$k] = ($n === null || !is_finite($n)) ? $vorgabe : (int)max($min, min($max, round($n)));
            }
        }
        return $out;
    }

    /** Zahl für die Stil-Kette: auf 2 Stellen gerundet, wie editor.js bsZahl. */
    private static function bsZahl(float $v): string
    {
        $s = rtrim(rtrim(number_format(round($v, 2), 2, '.', ''), '0'), '.');
        return ($s === '' || $s === '-0') ? '0' : $s;
    }

    /** Ausdehnung des Stils über den Rahmen hinaus in Folienpixeln (Bühne: Rand der Leinwand), wie editor.js bsRand. */
    public static function bildStilRand(array $s): float
    {
        if ($s['art'] === 'schatten') {
            return $s['abstand'] + 3 * $s['unschaerfe'] + 2;
        }
        if ($s['art'] === 'leuchten') {
            return 3 * $s['staerke'] + 2;
        }
        return $s['staerke'] + 2;
    }

    /** CSS-Wert für `filter` des Bild-Stils; $kx/$ky/$kb = Massstab Folienpixel → Zielpixel (HTML: 1). */
    public static function bildStilCss(array $s, float $kx = 1.0, float $ky = 1.0, float $kb = 1.0): string
    {
        $ds = static fn(float $x, float $y, float $b, string $farbe): string
            => 'drop-shadow(' . self::bsZahl($x) . 'px ' . self::bsZahl($y) . 'px ' . self::bsZahl($b) . 'px ' . $farbe . ')';
        if ($s['art'] === 'schatten') {
            $r = deg2rad($s['richtung']);
            return $ds($s['abstand'] * cos($r) * $kx, $s['abstand'] * sin($r) * $ky, $s['unschaerfe'] * $kb, self::gradRgba($s['farbe'], $s['deckkraft']));
        }
        if ($s['art'] === 'leuchten') {
            $c = self::gradRgba($s['farbe'], $s['deckkraft']);
            return $ds(0, 0, $s['staerke'] * 0.5 * $kb, $c) . ' ' . $ds(0, 0, $s['staerke'] * $kb, $c);
        }
        $st = (float)$s['staerke'];
        $n = (int)max(0, min(5, ceil(log(max(1.0, $st), 2))));
        $schritte = [];
        for ($i = 1; $i <= $n; $i++) {
            $schritte[] = $st / (2 ** $i);
        }
        $schritte[] = $n > 0 ? $st / (2 ** $n) : $st;
        $schritte[] = -$st;
        $teile = [];
        foreach ($schritte as $d) {
            $teile[] = $ds($d * $kx, 0, 0, $s['farbe']);
        }
        foreach ($schritte as $d) {
            $teile[] = $ds(0, $d * $ky, 0, $s['farbe']);
        }
        return implode(' ', $teile);
    }

    /**
     * Ausschnitt des Hintergrundbilds (Urs 29.11.: «Das ist ein Hochbild. Können wir das im Hintergrund nun so machen, dass ich
     * das schieben kann?»): Feld `background.ausschnitt {x, y, zoom}` bei Bild- und Video-Hintergründen. x/y = Fokuspunkt in %
     * (0–100, Bedeutung wie CSS background-position/object-position in %), zoom in % (100–400) = Vergrösserung über «cover» hinaus.
     * Normalisierung (editor.js normAusschnitt gleich): ganze Zahlen, begrenzt, fehlend 50/50/100; 50/50/100 = heutiges Verhalten
     * (cover, Mitte) → null, das Feld entfällt.
     * Formel (Bühne, HTML/reveal.js, Vorschaubilder, Geister-Folie, «Neu speichern», CfsThumb rechnen gleich):
     *   Folie W×H, Bild w×h, s0 = max(W/w, H/h) («cover»), s = s0 · zoom/100, gezeigt w·s × h·s,
     *   links = (W − w·s) · x/100, oben = (H − h·s) · y/100 (≤ 0).
     *   CSS ohne Bildmasse: Ebene W×H mit background-size:cover; background-position:x% y% (Video: object-fit:cover;
     *   object-position:x% y%), dazu transform:scale(zoom/100) mit transform-origin:x% y%. Skalieren um den Punkt P = W·x/100
     *   ergibt genau «links»: P + ((W − w·s0)·x/100 − P)·z = (W − w·s0·z)·x/100 (y gleich).
     *   Quellausschnitt (Leinwand, GD): Breite W/s, Höhe H/s, links (w − W/s)·x/100, oben (h − H/s)·y/100.
     *   Unschärfe des Bildfilters bleibt in Folienpixeln: blur(unschaerfe · 100/zoom) vor der Skalierung.
     */
    public static function ausschnittOf($a): ?array
    {
        if (!is_array($a) || array_is_list($a) && $a !== []) {
            return null;
        }
        $zahl = static function ($v, int $min, int $max, int $vorgabe): int {
            if (!(is_int($v) || is_float($v) || (is_string($v) && is_numeric(trim($v))))) {
                return $vorgabe;
            }
            $n = (float)$v;
            return is_finite($n) ? (int)max($min, min($max, round($n))) : $vorgabe;
        };
        $out = [
            'x' => $zahl($a['x'] ?? 50, 0, 100, 50),
            'y' => $zahl($a['y'] ?? 50, 0, 100, 50),
            'zoom' => $zahl($a['zoom'] ?? 100, 100, 400, 100),
        ];
        return $out['x'] === 50 && $out['y'] === 50 && $out['zoom'] === 100 ? null : $out;
    }

    /** Ausschnitt eines Hintergrunds (nur Bild/Video mit Quelle), sonst null. */
    private static function hgAusschnitt($bg): ?array
    {
        if (!is_array($bg) || !in_array($bg['type'] ?? '', ['image', 'video'], true) || empty($bg['value'])) {
            return null;
        }
        return self::ausschnittOf($bg['ausschnitt'] ?? null);
    }

    /** Bildfilter eines Hintergrunds (Bild, und seit 4.18.1 auch Video, mit Quelle), sonst null. */
    private static function hgBildFilter($bg): ?array
    {
        if (!is_array($bg) || !in_array($bg['type'] ?? '', ['image', 'video'], true) || empty($bg['value'])) {
            return null;
        }
        return self::bildFilterOf($bg['bildFilter'] ?? null);
    }

    /**
     * Hintergrund-Video bearbeiten (4.18.1, Urs 29.11.: «Das Video ist ein Hintergrund»): dieselben Felder wie beim Video-Objekt
     * (4.18.0) am Hintergrund — `ausschnitt`, `bildFilter`, `vIn`/`vOut`/`vTempo` (videoZeitOf) und `loop` (false = einmal
     * abspielen, fehlt = Schleife wie bisher). reveal.js baut das <video> selbst; die Zeitfelder stehen darum als
     * data-sf-hg-v-* an der <section>, videoJs überträgt sie aufs Hintergrund-Video. Leer, wenn keine Zeitfelder.
     */
    private static function hgVideoZeitAttrs(array $bg): string
    {
        $vz = self::videoZeitOf($bg);
        return ($vz['in'] > 0 ? ' data-sf-hg-v-in="' . self::num($vz['in']) . '"' : '')
            . ($vz['out'] !== null ? ' data-sf-hg-v-out="' . self::num($vz['out']) . '"' : '')
            . ($vz['tempo'] !== 1.0 ? ' data-sf-hg-v-tempo="' . self::num($vz['tempo']) . '"' : '');
    }

    /**
     * CSS für die Bild-Ebene (W×H, background-size:cover): Fokuspunkt und Zoom, dazu (4.20.0) Spiegeln $sp; leer ohne beides.
     */
    private static function ausschnittCss(?array $a, string $posEigenschaft = 'background-position', ?array $sp = null): string
    {
        $css = '';
        $pos = '';
        if ($a !== null) {
            $pos = $a['x'] . '% ' . $a['y'] . '%';
            $css .= $posEigenschaft . ':' . $pos . ';';
        }
        $tr = self::ausschnittTransform($a, $sp);
        if ($tr !== '') {
            $css .= 'transform:' . $tr . ';' . ($a !== null ? 'transform-origin:' . $pos . ';' : '');
        }
        return $css;
    }

    /**
     * Spiegeln (4.20.0, Urs 30.11.: «Ja bau das noch ein bei Bilder und bei Video und auch bei den Hintergründen»): Felder
     * `spiegelH`/`spiegelV` (nur true zählt) an Bild-/Video-Objekten und am Hintergrund (Bild/Video). Gespiegelt wird das sichtbare
     * Medium nach Ausschnitt/Zoom, nie Rahmen, Überlagerung oder Text. null = nicht gespiegelt. Gleiche Regel: editor.js normSpiegel.
     *
     * @return array{h:bool,v:bool}|null
     */
    public static function spiegelOf($o): ?array
    {
        if (!is_array($o)) {
            return null;
        }
        $h = ($o['spiegelH'] ?? false) === true;
        $v = ($o['spiegelV'] ?? false) === true;
        return ($h || $v) ? ['h' => $h, 'v' => $v] : null;
    }

    /** Spiegeln eines Hintergrunds (nur Bild/Video mit Quelle), sonst null. */
    private static function hgSpiegel($bg): ?array
    {
        if (!is_array($bg) || !in_array($bg['type'] ?? '', ['image', 'video'], true) || empty($bg['value'])) {
            return null;
        }
        return self::spiegelOf($bg);
    }

    /**
     * transform für Zoom um den Fokuspunkt P und Spiegeln um die Mitte der Ebene: Spiegelung um P plus Verschiebung um W − 2P,
     * also translate((100 − 2x) %) scale(−zoom) bei transform-origin P. Ohne Ausschnitt: scale(±1) um die Mitte. Leer = keiner.
     * Gleiche Rechnung: editor.js ausschnittTransform.
     */
    private static function ausschnittTransform(?array $a, ?array $sp): string
    {
        $z = $a !== null ? $a['zoom'] / 100 : 1.0;
        $sx = ($sp['h'] ?? false) ? -1 : 1;
        $sy = ($sp['v'] ?? false) ? -1 : 1;
        if ($sx === 1 && $sy === 1) {
            return $z != 1 ? 'scale(' . self::num($z) . ')' : '';
        }
        $tx = $a !== null && $sx < 0 ? 100 - 2 * $a['x'] : 0;
        $ty = $a !== null && $sy < 0 ? 100 - 2 * $a['y'] : 0;
        return ($tx !== 0 || $ty !== 0 ? 'translate(' . $tx . '%, ' . $ty . '%) ' : '')
            . 'scale(' . self::num($sx * $z) . ', ' . self::num($sy * $z) . ')';
    }

    /** Länge der Unschärfe in Ebenen-Pixeln: Folienpixel geteilt durch den Zoom (die Ebene wird danach skaliert). */
    private static function hgUnschaerfe(array $f, ?array $a): string
    {
        return self::num($f['unschaerfe'] * 100 / ($a['zoom'] ?? 100)) . 'px';
    }

    /**
     * Hintergrundbild mit Bildfilter und/oder Ausschnitt als Ebenen (Vorschaubilder, Geister-Folie): Bild (gefiltert, Ausschnitt),
     * darüber die Überlagerung. Leer, wenn weder Filter noch Ausschnitt.
     */
    private static function hgBildEbenen(array $bg, ?string $publicToken): string
    {
        if (($bg['type'] ?? '') !== 'image' || empty($bg['value'])) {
            return '';
        }
        $f = self::bildFilterOf($bg['bildFilter'] ?? null);
        $a = self::hgAusschnitt($bg);
        $sp = self::hgSpiegel($bg);   // 4.20.0
        if ($f === null && $a === null && $sp === null) {
            return '';
        }
        $src = self::assetUrl((string)$bg['value'], $publicToken);
        $html = '<div style="position:absolute; inset:0; background-image:url(\'' . h(self::cssUrl($src)) . '\'); background-size:cover; background-position:center;'
            . h(self::ausschnittCss($a, 'background-position', $sp)) . ($f !== null ? ' filter:' . h(self::bildFilterCss($f, self::hgUnschaerfe($f, $a))) . ';' : '') . '"></div>';
        $ue = $f !== null ? self::bildFilterUeber($f) : null;
        if ($ue !== null) {
            $html .= '<div style="position:absolute; inset:0; background:' . h($ue) . ';"></div>';
        }
        return $html;
    }

    /**
     * Klasse und CSS-Regel für den reveal.js-Hintergrund einer Folie (Bildfilter 4.9.0, Ausschnitt): reveal.js zeichnet
     * data-background-image/-video in .slide-background und trägt die Klassen der <section> dorthin mit (geprüft 4.11.2 im
     * Quelltext reveal.js 5.1.0, js/controllers/backgrounds.js createBackground: className der section ohne present|past|future,
     * bei jedem Neuaufbau der Hintergründe; der Hash ist hex und enthält nie «present»). Klasse nach Inhalt
     * (sf-bf-<hash>), damit gleiche Einstellungen dieselbe Regel teilen. Unschärfe mit --slide-scale von reveal.js, weil der
     * Hintergrund nicht mit der Folie skaliert wird. null = nichts zu tun.
     *
     * @return array{0:string,1:string}|null
     */
    private static function hgRevealRegel($bg): ?array
    {
        $bf = self::hgBildFilter($bg);
        $a = self::hgAusschnitt($bg);
        $sp = self::hgSpiegel($bg);   // 4.20.0
        if ($bf === null && $a === null && $sp === null) {
            return null;
        }
        $kl = 'sf-bf-' . substr(md5((string)json_encode($sp === null ? [$bf, $a] : [$bf, $a, $sp])), 0, 10);
        $sel = '.reveal .slide-background.' . $kl;
        $inhalt = '';
        if ($bf !== null) {
            $inhalt .= 'filter:' . self::bildFilterCss($bf, 'calc(' . self::hgUnschaerfe($bf, $a) . ' * var(--slide-scale, 1))') . ';';
        }
        $regel = '';
        if ($a !== null || $sp !== null) {
            $inhalt .= self::ausschnittCss($a, 'background-position', $sp);
            $regel .= $sel . '{overflow:hidden;}';
        }
        if ($a !== null) {
            $regel .= $sel . ' .slide-background-content video{object-position:' . $a['x'] . '% ' . $a['y'] . '%;}';
        }
        $regel .= $sel . ' .slide-background-content{' . $inhalt . '}';
        $ue = $bf !== null ? self::bildFilterUeber($bf) : null;
        if ($ue !== null) {
            $regel .= $sel . '::after{content:"";position:absolute;inset:0;background:' . $ue . ';pointer-events:none;}';
        }
        return [$kl, $regel];
    }

    /**
     * Text-Animation (4.5.0, wie Canva «Text»): Feld textAnim an Textobjekten. Bereinigt; null = keine.
     * effekt (TA_EFFEKTE, oder 'keiner' = nur Betonung), wann beide|anfang|ende, tempo 1–10, einheit zeichen|wort|zeile,
     * richtung nur bei TA_RICHTUNGEN, dauer = Anzeigedauer in s (4.6.0; 0,5er-Schritte, 0–600, nur bei beide|ende),
     * 4.7.0: umkehren (bool, nur bei beide|ende, Vorgabe true), start klick|mit|nach und verzoegerung (s, 0–60, 0,1er-Schritte)
     * nur mit Anfang, betonung pulsieren|wackeln|atmen (Dauerschleife am ganzen Objekt).
     * start: animType 'text' (Klick-Schritt) ist immer 'klick'; ältere Präsentationen ohne start mit 'text' gelten so als Klick.
     * Gleiche Regeln wie normTextAnim() in editor.js.
     */
    public static function textAnimOf(array $o): ?array
    {
        if (($o['type'] ?? '') !== 'text') {
            return null;
        }
        $t = $o['textAnim'] ?? null;
        if (!is_array($t)) {
            return null;
        }
        $betonung = in_array($t['betonung'] ?? '', self::TA_BETONUNGEN, true) ? (string)$t['betonung'] : 'keine';
        $tempo = is_numeric($t['tempo'] ?? null) ? max(1, min(10, (int)$t['tempo'])) : 5;
        if (!in_array($t['effekt'] ?? '', self::TA_EFFEKTE, true)) {
            return $betonung === 'keine' ? null : ['effekt' => 'keiner', 'wann' => 'anfang', 'tempo' => $tempo, 'betonung' => $betonung];
        }
        $effekt = (string)$t['effekt'];
        $wann = in_array($t['wann'] ?? '', ['beide', 'anfang', 'ende'], true) ? (string)$t['wann'] : 'anfang';
        $einheit = in_array($t['einheit'] ?? '', ['zeichen', 'wort', 'zeile'], true)
            ? (string)$t['einheit'] : ($effekt === 'schreibmaschine' ? 'zeichen' : 'wort');
        $out = ['effekt' => $effekt, 'wann' => $wann, 'tempo' => $tempo, 'einheit' => $einheit];
        if (isset(self::TA_RICHTUNGEN[$effekt])) {
            $richtungen = self::TA_RICHTUNGEN[$effekt];
            $out['richtung'] = in_array($t['richtung'] ?? '', $richtungen, true) ? (string)$t['richtung'] : $richtungen[0];
        }
        if ($wann !== 'anfang') {
            $out['umkehren'] = ($t['umkehren'] ?? true) !== false;
            $dauer = is_numeric($t['dauer'] ?? null) ? round(max(0, min(600, (float)$t['dauer'])) * 2) / 2 : 0;
            if ($dauer > 0) {
                $out['dauer'] = $dauer;
            }
        }
        if ($wann !== 'ende') {
            $out['start'] = ($o['animType'] ?? 'none') === 'text'
                ? 'klick' : (in_array($t['start'] ?? '', ['mit', 'nach'], true) ? (string)$t['start'] : 'mit');
            $vz = is_numeric($t['verzoegerung'] ?? null) ? round(max(0, min(60, (float)$t['verzoegerung'])) * 10) / 10 : 0;
            if ($vz > 0) {
                $out['verzoegerung'] = $vz;
            }
            $bezug = $out['start'] === 'klick' ? null : self::bezugOf($t['bezug'] ?? null);
            if ($bezug !== null) {
                $out['bezug'] = $bezug;
            }
        }
        if ($betonung !== 'keine') {
            $out['betonung'] = $betonung;
        }
        return $out;
    }

    /** Schrift-Stile (4.8.0) mit Vorgaben; gleich wie TS_ARTEN in editor.js. */
    private const TS_ARTEN = [
        'schatten' => ['farbe' => '#000000', 'abstand' => 30, 'richtung' => 45, 'unschaerfe' => 30, 'deckkraft' => 60],
        'anheben' => ['staerke' => 50],
        'hohl' => ['staerke' => 50],
        'kontur' => ['farbe' => '#000000', 'staerke' => 50],
        'spleissen' => ['farbe' => '#f2c94c', 'staerke' => 50, 'abstand' => 50, 'richtung' => 45],
        'echo' => ['farbe' => '', 'abstand' => 50, 'richtung' => 45],
        'glitch' => ['farbe' => '#00ffff', 'farbe2' => '#ff00ff', 'abstand' => 30, 'richtung' => 0],
        'neon' => ['farbe' => '', 'intensitaet' => 50],
        'hintergrund' => ['farbe' => '#000000', 'rundung' => 30, 'abstand' => 50, 'deckkraft' => 100],
    ];
    /** Arten, deren Farbe leer bleiben darf (= Schriftfarbe). */
    private const TS_FARBE_LEER = ['echo' => true, 'neon' => true];

    /**
     * Schrift-Stil eines Textobjekts bereinigt (4.8.0, Feld textStil {art, …}); null = keiner.
     * Gleiche Regeln wie normTextStil() in editor.js: Farben #rrggbb (klein), Zahlen gerundet, richtung 0–360, sonst 0–100.
     */
    public static function textStilOf(array $o): ?array
    {
        if (($o['type'] ?? '') !== 'text') {
            return null;
        }
        $t = $o['textStil'] ?? null;
        if (!is_array($t) || !is_string($t['art'] ?? null) || !isset(self::TS_ARTEN[$t['art']])) {
            return null;
        }
        $art = $t['art'];
        $out = ['art' => $art];
        foreach (self::TS_ARTEN[$art] as $k => $v) {
            if (is_string($v)) {
                $s = strtolower(trim(is_scalar($t[$k] ?? null) ? (string)$t[$k] : $v));
                $out[$k] = preg_match('/^#[0-9a-f]{6}$/', $s) ? $s
                    : (($s === '' && $k === 'farbe' && isset(self::TS_FARBE_LEER[$art])) ? '' : $v);
            } else {
                [$min, $max] = $k === 'richtung' ? [0, 360] : [0, 100];
                $out[$k] = is_numeric($t[$k] ?? null) ? (int)round(max($min, min($max, (float)$t[$k]))) : $v;
            }
        }
        return $out;
    }

    /** Textform bereinigt (4.8.0, Feld textForm {art:'kurve', kruemmung −100…100}); null = gerade. Wie normTextForm() in editor.js. */
    public static function textFormOf(array $o): ?array
    {
        if (($o['type'] ?? '') !== 'text') {
            return null;
        }
        $f = $o['textForm'] ?? null;
        if (!is_array($f) || ($f['art'] ?? '') !== 'kurve') {
            return null;
        }
        $k = is_numeric($f['kruemmung'] ?? null) ? (int)round(max(-100, min(100, (float)$f['kruemmung']))) : 50;
        return ['art' => 'kurve', 'kruemmung' => $k];
    }

    private static function tsRund(float $n): float
    {
        return round($n * 10000) / 10000;
    }

    private static function tsRgba(string $hex, float $a): string
    {
        $h = preg_match('/^#[0-9a-f]{6}$/i', $hex) ? strtolower($hex) : '#000000';
        $al = round(max(0.0, min(1.0, $a)) * 1000) / 1000;
        if ($al >= 1) {
            return $h;
        }
        return 'rgba(' . hexdec(substr($h, 1, 2)) . ',' . hexdec(substr($h, 3, 2)) . ',' . hexdec(substr($h, 5, 2)) . ',' . self::emZahl($al) . ')';
    }

    /** Zahl ohne überflüssige Nullen, Punkt als Dezimalzeichen. */
    private static function emZahl(float $v): string
    {
        $s = rtrim(rtrim(sprintf('%.4F', $v), '0'), '.');
        return ($s === '-0' || $s === '') ? '0' : $s;
    }

    /** @return array{0: float, 1: float} */
    private static function tsVersatz(float $abstandEm, float $richtung): array
    {
        $r = deg2rad($richtung);
        return [self::tsRund(cos($r) * $abstandEm), self::tsRund(sin($r) * $abstandEm)];
    }

    /**
     * Ebenen eines Schrift-Stils in em, gleich wie textStilEbenen() in editor.js:
     * schatten = von hinten nach vorne [dx, dy, blur, farbe], haupt = [fuellen, kontur [farbe|null, breite]|null, konturZuerst],
     * flaeche = [farbe, rundung, abstand]|null.
     */
    private static function textStilEbenen(?array $ts, string $textFarbe): array
    {
        $e = ['schatten' => [], 'haupt' => ['fuellen' => true, 'kontur' => null, 'konturZuerst' => false], 'flaeche' => null];
        if ($ts === null) {
            return $e;
        }
        $eigen = ($ts['farbe'] ?? '') !== '' ? $ts['farbe'] : $textFarbe;
        $sch = function (float $dx, float $dy, float $blur, string $farbe) use (&$e): void {
            $e['schatten'][] = ['dx' => $dx, 'dy' => $dy, 'blur' => $blur, 'farbe' => $farbe];
        };
        switch ($ts['art']) {
            case 'schatten':
                [$dx, $dy] = self::tsVersatz($ts['abstand'] * 0.005, $ts['richtung']);
                $sch($dx, $dy, self::tsRund($ts['unschaerfe'] * 0.005), self::tsRgba($ts['farbe'], $ts['deckkraft'] / 100));
                break;
            case 'anheben':
                $sch(0, self::tsRund(0.02 + $ts['staerke'] * 0.0006), self::tsRund(0.08 + $ts['staerke'] * 0.004),
                    self::tsRgba('#000000', 0.15 + $ts['staerke'] * 0.0045));
                break;
            case 'hohl':
                $e['haupt'] = ['fuellen' => false, 'kontur' => ['farbe' => null, 'breite' => self::tsRund(0.01 + $ts['staerke'] * 0.0009)], 'konturZuerst' => false];
                break;
            case 'kontur':
                $e['haupt'] = ['fuellen' => true, 'kontur' => ['farbe' => $ts['farbe'], 'breite' => self::tsRund(0.02 + $ts['staerke'] * 0.0018)], 'konturZuerst' => true];
                break;
            case 'spleissen':
                [$dx, $dy] = self::tsVersatz($ts['abstand'] * 0.003, $ts['richtung']);
                $sch($dx, $dy, 0, $ts['farbe']);
                $e['haupt'] = ['fuellen' => false, 'kontur' => ['farbe' => null, 'breite' => self::tsRund(0.01 + $ts['staerke'] * 0.0009)], 'konturZuerst' => false];
                break;
            case 'echo':
                [$dx2, $dy2] = self::tsVersatz($ts['abstand'] * 0.006, $ts['richtung']);
                [$dx1, $dy1] = self::tsVersatz($ts['abstand'] * 0.003, $ts['richtung']);
                $sch($dx2, $dy2, 0, self::tsRgba($eigen, 0.25));
                $sch($dx1, $dy1, 0, self::tsRgba($eigen, 0.5));
                break;
            case 'glitch':
                [$dx, $dy] = self::tsVersatz($ts['abstand'] * 0.002, $ts['richtung']);
                $sch(self::tsRund(-$dx), self::tsRund(-$dy), 0, $ts['farbe2']);
                $sch($dx, $dy, 0, $ts['farbe']);
                break;
            case 'neon':
                $k = 0.3 + $ts['intensitaet'] * 0.007;
                foreach ([0.4, 0.2, 0.08] as $b) {
                    $sch(0, 0, self::tsRund($b * $k), self::tsRgba($eigen, 1));
                }
                break;
            case 'hintergrund':
                $e['flaeche'] = ['farbe' => self::tsRgba($ts['farbe'], $ts['deckkraft'] / 100),
                    'rundung' => self::tsRund($ts['rundung'] * 0.01), 'abstand' => self::tsRund($ts['abstand'] * 0.006)];
                break;
        }
        return $e;
    }

    /**
     * CSS des Textcontainers für einen Schrift-Stil: Schatten-Ebenen als text-shadow (CSS: erste = oberste, darum umgekehrt),
     * Kontur als -webkit-text-stroke (+ paint-order, hohl: Füllung transparent, Kontur in der Farbe des Textes), Fläche als
     * Hintergrund, der um den Innenabstand über den Rahmen hinausragt (negativer Rand + Innenabstand, Text bleibt an Ort).
     * $mitText = false (Kurve): nur die Fläche, den Rest zeichnet das SVG.
     */
    private static function textStilCss(array $e, bool $mitText = true): string
    {
        $css = '';
        if ($mitText && $e['schatten']) {
            $teile = [];
            foreach (array_reverse($e['schatten']) as $s) {
                $teile[] = self::emZahl($s['dx']) . 'em ' . self::emZahl($s['dy']) . 'em ' . self::emZahl($s['blur']) . 'em ' . $s['farbe'];
            }
            $css .= 'text-shadow:' . implode(', ', $teile) . ';';
        }
        $k = $e['haupt']['kontur'];
        if ($mitText && $k !== null) {
            $css .= '-webkit-text-stroke-width:' . self::emZahl($k['breite']) . 'em;';
            if ($k['farbe'] !== null) {
                $css .= '-webkit-text-stroke-color:' . $k['farbe'] . ';';
            }
            if (!$e['haupt']['fuellen']) {
                $css .= '-webkit-text-fill-color:transparent;';
            }
            if ($e['haupt']['konturZuerst']) {
                $css .= 'paint-order:stroke fill;';
            }
        }
        if ($e['flaeche'] !== null) {
            $p = self::emZahl($e['flaeche']['abstand']) . 'em';
            $css .= 'margin:-' . $p . '; padding:' . $p . '; width:calc(100% + 2 * ' . $p . '); height:calc(100% + 2 * ' . $p . ');'
                . 'background:' . $e['flaeche']['farbe'] . '; border-radius:' . self::emZahl($e['flaeche']['rundung']) . 'em;';
        }
        return $css;
    }

    /** Klartext für Text in Kurve: Auszeichnung weg, Zeilen mit Leerschlag verbunden (wie sfKurveText() in editor.js). */
    private static function textKurveText(array $obj): string
    {
        $teile = [];
        foreach (preg_split('/\r?\n/', (string)($obj['text'] ?? '')) as $zeile) {
            $t = trim(html_entity_decode(strip_tags(Markdown::render($zeile, false)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($t !== '') {
                $teile[] = $t;
            }
        }
        $t = implode(' ', $teile);
        return !empty($obj['uppercase']) ? mb_strtoupper($t, 'UTF-8') : $t;
    }

    /**
     * Bogen für Text in Kurve, gleich wie textKurve() in editor.js: Bogenlänge = Breite, Winkel = kruemmung/100 × 1,9 π,
     * Grundlinie im Scheitel bei F × (Zeilenhöhe/2 + 0,32), Höhe = F × Zeilenhöhe + Stich.
     */
    public static function textKurve(float $w, float $F, float $LH, int $k): array
    {
        $yb = $F * ($LH / 2 + 0.32);
        $phi = (abs($k) / 100) * 1.9 * M_PI;
        if ($phi < 0.001) {
            return ['gerade' => true, 'w' => $w, 'yb' => $yb, 'hoehe' => $F * $LH];
        }
        $R = $w / $phi;
        $stich = $R * (1 - cos(min($phi / 2, M_PI)));
        $oben = $k > 0;
        return ['gerade' => false, 'w' => $w, 'yb' => $yb, 'R' => $R, 'phi' => $phi, 'oben' => $oben,
            'cx' => $w / 2, 'cy' => $oben ? $yb + $R : $yb + $stich - $R, 'hoehe' => $F * $LH + $stich];
    }

    private static int $kurveNr = 0;

    /**
     * Text in Kurve als SVG mit textPath (4.8.0): Pfad = Bogen aus textKurve(), Text mittig (startOffset 50 %, text-anchor middle);
     * Schrift erbt das SVG vom Textcontainer. Schatten-Ebenen als eigene <text> dahinter (versetzt, Unschärfe als Filter),
     * Kontur/hohl über stroke/paint-order — gleiche Ebenen wie die Bühne.
     */
    private static function textKurveSvg(array $obj, array $e, array $form, float $F, float $LH, string $color): string
    {
        $w = max(1.0, (float)($obj['w'] ?? 100));
        $K = self::textKurve($w, $F, $LH, (int)$form['kruemmung']);
        $n = ++self::$kurveNr;
        $id = 'sf-kurve-' . $n;
        $z = fn(float $v): string => self::emZahl($v);
        if ($K['gerade']) {
            $d = 'M 0 ' . $z($K['yb']) . ' L ' . $z($w) . ' ' . $z($K['yb']);
        } else {
            $h = $K['phi'] / 2;
            $x0 = $K['cx'] - $K['R'] * sin($h);
            $x1 = $K['cx'] + $K['R'] * sin($h);
            $yEnde = $K['oben'] ? $K['cy'] - $K['R'] * cos($h) : $K['cy'] + $K['R'] * cos($h);
            $gross = $K['phi'] > M_PI ? 1 : 0;
            $d = 'M ' . $z($x0) . ' ' . $z($yEnde) . ' A ' . $z($K['R']) . ' ' . $z($K['R']) . ' 0 ' . $gross . ' ' . ($K['oben'] ? 1 : 0)
                . ' ' . $z($x1) . ' ' . $z($yEnde);
        }
        $text = h(self::textKurveText($obj));
        $pfad = '<textPath href="#' . $id . '" startOffset="50%" text-anchor="middle">' . $text . '</textPath>';
        $defs = '<path id="' . $id . '" d="' . $d . '" fill="none"/>';
        $body = '';
        foreach ($e['schatten'] as $i => $s) {
            $filter = '';
            if ($s['blur'] > 0) {
                $defs .= '<filter id="' . $id . '-f' . $i . '" x="-50%" y="-50%" width="200%" height="200%">'
                    . '<feGaussianBlur stdDeviation="' . $z($s['blur'] * $F / 2) . '"/></filter>';
                $filter = ' filter="url(#' . $id . '-f' . $i . ')"';
            }
            $body .= '<text fill="' . h($s['farbe']) . '" transform="translate(' . $z($s['dx'] * $F) . ' ' . $z($s['dy'] * $F) . ')"' . $filter . '>' . $pfad . '</text>';
        }
        $hp = $e['haupt'];
        $attr = ' fill="' . ($hp['fuellen'] ? h($color) : 'none') . '"';
        if ($hp['kontur'] !== null) {
            $attr .= ' stroke="' . h($hp['kontur']['farbe'] ?? $color) . '" stroke-width="' . $z($hp['kontur']['breite'] * $F) . '" stroke-linejoin="round"'
                . ($hp['konturZuerst'] ? ' paint-order="stroke"' : '');
        }
        $body .= '<text' . $attr . '>' . $pfad . '</text>';
        return '<svg class="sf-text-kurve" xmlns="http://www.w3.org/2000/svg" width="' . $z($w) . '" height="' . $z($K['hoehe']) . '" viewBox="0 0 '
            . $z($w) . ' ' . $z($K['hoehe']) . '" style="display:block; overflow:visible;" aria-label="' . $text . '"><defs>' . $defs . '</defs>' . $body . '</svg>';
    }

    /**
     * Vorschau einer Text-Animation im Effekte-Reiter (4.7.1, preview.php?ta=…): die Folie ruhig, nur das Objekt $objId mit
     * seiner Text-Animation. Anfang ohne Klick und ohne Verzögerung, keine Anzeigedauer (das Ende stösst die Vorschau selbst an),
     * kein Übergang, kein automatischer Wechsel; alle anderen Effekte (Einblenden, Ausblenden, Text) der Folie entfallen.
     */
    public static function textAnimVorschauFolie(array $slide, string $objId): array
    {
        $slide['transition'] = 'none';
        unset($slide['autoAdvance'], $slide['presentDisabled']);
        $ruhig = function (array $objs) use (&$ruhig, $objId): array {
            foreach ($objs as $k => $o) {
                if (!is_array($o)) {
                    continue;
                }
                $ta = ($o['id'] ?? null) === $objId ? self::textAnimOf($o) : null;
                /* 4.27.2 (Urs 30.11.: «in der Vorschau startet es nicht sauber, sondern alle miteinander»): andere Objekte, die erst
                   eingeblendet werden (Einblenden oder Text-Animation mit Anfang), stehen beim Start noch nicht da — weglassen. */
                if (($o['id'] ?? null) !== $objId && ($o['type'] ?? '') !== 'group') {
                    $andere = self::textAnimOf($o);
                    if (($o['animType'] ?? 'none') !== 'none' || ($andere !== null && ($andere['effekt'] ?? 'keiner') !== 'keiner' && ($andere['wann'] ?? '') !== 'ende')) {
                        unset($objs[$k]);
                        continue;
                    }
                }
                unset($o['animExit'], $o['animOrder'], $o['animDuration'], $o['animAutoAdvance'], $o['animPerLine'], $o['textAnim']);
                $o['animType'] = 'none';
                if ($ta !== null) {
                    unset($ta['dauer'], $ta['verzoegerung']);
                    if ($ta['wann'] !== 'ende') {
                        $ta['start'] = 'mit';
                    }
                    $o['textAnim'] = $ta;
                }
                if (($o['type'] ?? '') === 'group' && is_array($o['children'] ?? null)) {
                    $o['children'] = array_values($ruhig($o['children']));
                }
                $objs[$k] = $o;
            }
            return $objs;
        };
        $slide['objects'] = array_values($ruhig(is_array($slide['objects'] ?? null) ? $slide['objects'] : []));
        return $slide;
    }

    /** Hat eine Objektliste (auch Gruppen-Kinder) ein Ausblenden ohne Klick (4.12.0)? */
    private static function objectsHaveAusOhneKlick(array $objects): bool
    {
        foreach ($objects as $o) {
            if (!is_array($o)) {
                continue;
            }
            $e = self::exitOf($o);
            if ($e !== null && $e['start'] !== 'klick') {
                return true;
            }
            if (($o['type'] ?? '') === 'group' && self::objectsHaveAusOhneKlick(array_values($o['children'] ?? []))) {
                return true;
            }
        }
        return false;
    }

    /** Hat eine Objektliste (auch Gruppen-Kinder) eine Text-Animation? */
    private static function objectsHaveTextAnim(array $objects): bool
    {
        foreach ($objects as $o) {
            if (!is_array($o)) {
                continue;
            }
            if (self::textAnimOf($o) !== null) {
                return true;
            }
            if (($o['type'] ?? '') === 'group' && self::objectsHaveTextAnim(array_values($o['children'] ?? []))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Zeiten und Versätze der Text-Animation: Abstand zwischen zwei Teilen (step) und Dauer je Teil (dur) in ms,
     * Versatz dx/dy in em, Drehung dr in Grad (Rollen), Takt der Betonung (bt) in ms.
     * Tempo 5 = Grundwert, jeder Schritt rund 25 % schneller bzw. langsamer; gilt auch für die Betonung.
     * @return array{step:int,dur:int,dx:string,dy:string,dr:int,bt:int}
     */
    private static function textAnimTiming(array $ta): array
    {
        $f = 2 ** ((5 - (int)$ta['tempo']) / 3);
        $effekt = $ta['effekt'];
        $einheit = $ta['einheit'] ?? 'wort';
        $richtung = $ta['richtung'] ?? '';
        $step = ['zeichen' => 55, 'wort' => 180, 'zeile' => 450][$einheit] ?? 180;
        $faktor = ['unschaerfe' => 1.2, 'huepfen' => 1.5, 'stampfen' => 1.1, 'rollen' => 1.3, 'wischen' => 1.1,
            'zusammenfuehren' => 1.3, 'flackern' => 1.8][$effekt] ?? 1.0;
        $dur = $effekt === 'schreibmaschine'
            ? 10
            : (['zeichen' => 450, 'wort' => 550, 'zeile' => 700][$einheit] ?? 550) * $f * $faktor;
        $dx = '0';
        $dy = '0';
        $dr = 0;
        if ($effekt === 'aufstieg') {
            $dy = $richtung === 'runter' ? '-0.6' : '0.6';
        } elseif ($effekt === 'verschiebung') {
            $dx = $richtung === 'links' ? '1' : '-1';
        } elseif ($effekt === 'rollen') {
            $dx = $richtung === 'links' ? '1.5' : '-1.5';
            $dr = $richtung === 'links' ? 360 : -360;
        }
        $bt = (['pulsieren' => 1400, 'wackeln' => 1800, 'atmen' => 4000][$ta['betonung'] ?? ''] ?? 0) * $f;
        return ['step' => max(1, (int)round($step * $f)), 'dur' => max(1, (int)round($dur)), 'dx' => $dx, 'dy' => $dy, 'dr' => $dr,
            'bt' => max(1, (int)round($bt))];
    }

    /**
     * Zerlegt fertiges Text-HTML (Markdown/sf-markup) in Teile <span class="sf-ta-u" style="--sf-ta-i:N">.
     * Nur Textknoten werden geteilt, Auszeichnung (fett, Farbe, Grösse …) und Umbruch bleiben, wie sie sind.
     * Zeichen: jedes Schriftzeichen eine Nummer. Wort: ein Wort eine Nummer, auch über Auszeichnungsgrenzen
     * («**Ge**samt» bleibt ein Wort). Zeile (4.11.6): ein Teil je Absatz/Zeilenumbruch (textAnimSplitZeile); textAnimJs()
     * teilt ihn im Browser nach dem Umbruch in sichtbare Zeilen.
     * 4.7.0: --sf-ta-s = -1 (gerade Nummer) bzw. 1 (ungerade) für «Zusammenführen»; bei «Zeichen» liegen die Zeichen eines Wortes
     * in <span class="sf-ta-w"> (kein Umbruch mitten im Wort, auch wenn die Teile inline-block sind). $max = höchste Nummer.
     */
    /**
     * 4.28.1 (Urs 30.11.: «Bei dieser Folie werden die Listenpunkte nicht animiert, bei einer Text Animation»): der Listenpunkt
     * (::marker) gehört zu keinem Teil und stand sofort da. Für die Text-Animation wird er ein eigenes Element `.sf-ta-mk` am Anfang
     * des <li> (Punkt je Ebene • ◦ ▪, nummerierte Listen mit «n.»); textAnimCss blendet den echten Marker aus und setzt den Ersatz
     * links neben die Zeile. So läuft er als Teil mit dem Text.
     */
    private static function textAnimListenpunkte(\DOMDocument $doc, \DOMNode $root): void
    {
        $xp = new \DOMXPath($doc);
        foreach (iterator_to_array($xp->query('.//li', $root) ?: []) as $li) {
            if (!($li instanceof \DOMElement)) {
                continue;
            }
            $liste = $li->parentNode instanceof \DOMElement ? $li->parentNode : null;
            $ol = $liste !== null && strtolower($liste->tagName) === 'ol';
            $stil = strtolower((string)($liste?->getAttribute('style') ?? '') . ';' . $li->getAttribute('style'));
            if (str_contains($stil, 'list-style-type:none') || str_contains($stil, 'list-style: none') || str_contains($stil, 'list-style:none')) {
                continue;
            }
            if ($ol) {
                $n = max(1, (int)($liste->getAttribute('start') ?: 1));
                foreach ($liste->childNodes as $sib) {
                    if ($sib === $li) {
                        break;
                    }
                    if ($sib instanceof \DOMElement && strtolower($sib->tagName) === 'li') {
                        $n++;
                    }
                }
                $zeichen = $n . '.';
            } else {
                $tiefe = 0;
                for ($e = $liste?->parentNode; $e instanceof \DOMElement; $e = $e->parentNode) {
                    if (in_array(strtolower($e->tagName), ['ul', 'ol'], true)) {
                        $tiefe++;
                    }
                }
                $zeichen = ['•', '◦', '▪'][min(2, $tiefe)];
            }
            $mk = $doc->createElement('span');
            $mk->setAttribute('class', 'sf-ta-mk');
            $mk->setAttribute('aria-hidden', 'true');
            $mk->appendChild($doc->createTextNode($zeichen));
            $li->insertBefore($mk, $li->firstChild);
        }
    }

    private static function textAnimSplit(string $html, string $einheit, int &$max = 0): string
    {
        if (trim($html) === '' || !class_exists('DOMDocument')) {
            return $html;
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML(
            '<div>' . mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8') . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->documentElement;
        if (!$ok || !$root) {
            return $html;
        }
        self::textAnimListenpunkte($doc, $root);
        $idx = -1;
        $neu = true;
        $bloecke = ['br', 'div', 'p', 'li', 'ul', 'ol'];
        if ($einheit === 'zeile') {
            self::textAnimSplitZeile($doc, $root, $bloecke, $idx);
            $max = max(0, $idx);
            $out = '';
            foreach ($root->childNodes as $c) {
                $out .= $doc->saveHTML($c);
            }
            return $out;
        }
        $walk = function (\DOMNode $node) use (&$walk, &$idx, &$neu, $doc, $einheit, $bloecke): void {
            foreach (iterator_to_array($node->childNodes) as $c) {
                if ($c instanceof \DOMElement) {
                    $block = in_array(strtolower($c->tagName), $bloecke, true);
                    if ($block) {
                        $neu = true;
                    }
                    $walk($c);
                    if ($block) {
                        $neu = true;
                    }
                    continue;
                }
                if (!($c instanceof \DOMText)) {
                    continue;
                }
                $teile = preg_split('/(\s+)/u', $c->data, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
                if (!$teile) {
                    continue;
                }
                $frag = $doc->createDocumentFragment();
                foreach ($teile as $teil) {
                    if (preg_match('/^\s+$/u', $teil)) {
                        $frag->appendChild($doc->createTextNode($teil));
                        $neu = true;
                        continue;
                    }
                    $stuecke = [$teil];
                    $ziel = $frag;
                    if ($einheit === 'zeichen' && preg_match_all('/\X/u', $teil, $m)) {
                        $stuecke = $m[0];
                        $ziel = $doc->createElement('span');
                        $ziel->setAttribute('class', 'sf-ta-w');
                        $frag->appendChild($ziel);
                    }
                    foreach ($stuecke as $stueck) {
                        if ($einheit === 'zeichen' || $neu) {
                            $idx++;
                        }
                        $neu = false;
                        $span = $doc->createElement('span');
                        $span->setAttribute('class', 'sf-ta-u');
                        $span->setAttribute('style', '--sf-ta-i:' . $idx . ';--sf-ta-s:' . ($idx % 2 === 0 ? '-1' : '1'));
                        $span->appendChild($doc->createTextNode($stueck));
                        $ziel->appendChild($span);
                    }
                }
                $node->replaceChild($frag, $c);
            }
        };
        $walk($root);
        $max = max(0, $idx);
        $out = '';
        foreach ($root->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }
        return $out;
    }

    /**
     * «Zeile» ohne Skript (4.11.6, Urs 29.11.: «Bei Zeile wird wortweise animiert statt zeilenweise»): ein Teil
     * <span class="sf-ta-u"> je Absatz bzw. Stück zwischen Zeilenumbrüchen (<br>, <p>, <div>, <li>, \n), nicht je Wort.
     * Eine Folge von Geschwistern ohne Block darin wird gemeinsam umhüllt (Auszeichnung bleibt drin); enthält ein Element
     * einen Block, geht es hinein. Die Nummer steigt nur an Blockgrenzen, Stücke derselben Zeile teilen sie.
     * textAnimJs() zerlegt die Teile danach in sichtbare Zeilen.
     *
     * @param string[] $bloecke
     */
    private static function textAnimSplitZeile(\DOMDocument $doc, \DOMNode $root, array $bloecke, int &$idx): void
    {
        $neu = true;
        $hatBlock = function (\DOMNode $n) use (&$hatBlock, $bloecke): bool {
            if ($n instanceof \DOMText) {
                return strpos($n->data, "\n") !== false;
            }
            if (!($n instanceof \DOMElement)) {
                return false;
            }
            if (in_array(strtolower($n->tagName), $bloecke, true)) {
                return true;
            }
            foreach ($n->childNodes as $c) {
                if ($hatBlock($c)) {
                    return true;
                }
            }
            return false;
        };
        $walk = function (\DOMNode $node) use (&$walk, &$idx, &$neu, $doc, $bloecke, $hatBlock): void {
            /* Textknoten mit \n in Stücke und Umbrüche teilen (white-space:pre-wrap zeigt \n als Umbruch). */
            foreach (iterator_to_array($node->childNodes) as $c) {
                if ($c instanceof \DOMText && strpos($c->data, "\n") !== false) {
                    $frag = $doc->createDocumentFragment();
                    foreach (preg_split('/(\n)/u', $c->data, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $t) {
                        $frag->appendChild($doc->createTextNode($t));
                    }
                    $node->replaceChild($frag, $c);
                }
            }
            $lauf = [];
            $huellen = function () use (&$lauf, &$idx, &$neu, $doc, $node): void {
                $text = '';
                foreach ($lauf as $n) {
                    $text .= $n->textContent;
                }
                if ($lauf && trim($text) !== '') {
                    if ($neu) {
                        $idx++;
                        $neu = false;
                    }
                    $span = $doc->createElement('span');
                    $span->setAttribute('class', 'sf-ta-u');
                    $span->setAttribute('style', '--sf-ta-i:' . $idx . ';--sf-ta-s:' . ($idx % 2 === 0 ? '-1' : '1'));
                    $node->insertBefore($span, $lauf[0]);
                    foreach ($lauf as $n) {
                        $span->appendChild($n);
                    }
                }
                $lauf = [];
            };
            foreach (iterator_to_array($node->childNodes) as $c) {
                $istUmbruch = ($c instanceof \DOMText && $c->data === "\n")
                    || ($c instanceof \DOMElement && in_array(strtolower($c->tagName), $bloecke, true));
                if (!$istUmbruch && !$hatBlock($c)) {
                    $lauf[] = $c;
                    continue;
                }
                $huellen();
                if ($istUmbruch) {
                    $neu = true;
                }
                if ($c instanceof \DOMElement) {
                    $walk($c);
                    if ($istUmbruch) {
                        $neu = true;
                    }
                }
            }
            $huellen();
        };
        $walk($root);
    }

    /**
     * Schlüsselbilder je Effekt (4.7.0): 'ein' = Anfang, 'weiter' = Ende setzt die Bewegung fort (umkehren false).
     * Das Ende mit umkehren (Vorgabe) ist 'ein' gespiegelt (textAnimCss). Schlüssel = Name der Schlüsselbilder,
     * 'grund' teilen sich Schreibmaschine, Aufstieg und Verschiebung (Versatz über --sf-ta-dx/--sf-ta-dy).
     * Jede Stufe nennt opacity, sonst gälte die Grund-Deckkraft 0 der Teile.
     */
    private const TA_KEYFRAMES = [
        'grund' => [
            'ein' => [0 => 'opacity:0;top:var(--sf-ta-dy);left:var(--sf-ta-dx)', 100 => 'opacity:1;top:0;left:0'],
            'weiter' => [0 => 'opacity:1;top:0;left:0', 100 => 'opacity:0;top:calc(var(--sf-ta-dy) * -1);left:calc(var(--sf-ta-dx) * -1)'],
        ],
        'unschaerfe' => [
            'ein' => [0 => 'opacity:0;filter:blur(.4em)', 100 => 'opacity:1;filter:blur(0)'],
            'weiter' => [0 => 'opacity:1;filter:blur(0)', 100 => 'opacity:0;filter:blur(.4em)'],
        ],
        'aufploppen' => [
            'ein' => [0 => 'opacity:0;transform:scale(0)', 60 => 'opacity:1;transform:scale(1.15)', 100 => 'opacity:1;transform:scale(1)'],
            'weiter' => [0 => 'opacity:1;transform:scale(1)', 100 => 'opacity:0;transform:scale(1.6)'],
        ],
        'huepfen' => [
            'ein' => [0 => 'opacity:0;top:-1.2em', 40 => 'opacity:1;top:0', 60 => 'opacity:1;top:-.35em', 78 => 'opacity:1;top:0',
                90 => 'opacity:1;top:-.1em', 100 => 'opacity:1;top:0'],
            'weiter' => [0 => 'opacity:1;top:0', 30 => 'opacity:1;top:-.35em', 100 => 'opacity:0;top:1.2em'],
        ],
        'stampfen' => [
            'ein' => [0 => 'opacity:0;transform:translateY(-.6em) scale(2.2)', 65 => 'opacity:1;transform:translateY(0) scale(.9)',
                82 => 'opacity:1;transform:translateY(0) scale(1.05)', 100 => 'opacity:1;transform:translateY(0) scale(1)'],
            'weiter' => [0 => 'opacity:1;transform:translateY(0) scale(1)', 100 => 'opacity:0;transform:translateY(.3em) scale(.4)'],
        ],
        'rollen' => [
            'ein' => [0 => 'opacity:0;transform:translateX(var(--sf-ta-dx)) rotate(var(--sf-ta-dr))', 100 => 'opacity:1;transform:translateX(0) rotate(0deg)'],
            'weiter' => [0 => 'opacity:1;transform:translateX(0) rotate(0deg)',
                100 => 'opacity:0;transform:translateX(calc(var(--sf-ta-dx) * -1)) rotate(calc(var(--sf-ta-dr) * -1))'],
        ],
        'wischen' => [
            'ein' => [0 => 'opacity:1;clip-path:inset(-.5em 100% -.5em -.5em)', 100 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em -.5em)'],
            'weiter' => [0 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em -.5em)', 100 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em 100%)'],
        ],
        'wischenl' => [
            'ein' => [0 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em 100%)', 100 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em -.5em)'],
            'weiter' => [0 => 'opacity:1;clip-path:inset(-.5em -.5em -.5em -.5em)', 100 => 'opacity:1;clip-path:inset(-.5em 100% -.5em -.5em)'],
        ],
        'zusammenfuehren' => [
            'ein' => [0 => 'opacity:0;left:calc(var(--sf-ta-s,1) * 1.5em)', 100 => 'opacity:1;left:0'],
            'weiter' => [0 => 'opacity:1;left:0', 100 => 'opacity:0;left:calc(var(--sf-ta-s,1) * -1.5em)'],
        ],
        'flackern' => [
            'ein' => [0 => 'opacity:0', 8 => 'opacity:.7', 12 => 'opacity:.1', 28 => 'opacity:.9', 33 => 'opacity:.15', 52 => 'opacity:1',
                57 => 'opacity:.35', 70 => 'opacity:1', 100 => 'opacity:1'],
        ],
    ];

    /** @param array<int,string> $stufen */
    private static function taKeyframes(string $name, array $stufen): string
    {
        ksort($stufen);
        $css = '@keyframes ' . $name . '{';
        foreach ($stufen as $p => $decl) {
            $css .= $p . '%{' . $decl . ';}';
        }
        return $css . '}';
    }

    /**
     * CSS der Text-Animation. Die Teile bewegen sich, wo es geht, über position:relative (top/left), nicht transform:
     * so bleiben sie Inline-Elemente, Unterstreichen/Durchstreichen und der Zeilenumbruch bleiben wie ohne Animation.
     * Skalieren, Drehen und Wischen (TA_BLOCK) brauchen inline-block; die Auszeichnung erben sie über text-decoration:inherit.
     * Anfang ohne Klick-Schritt läuft, sobald die Folie gezeigt wird (sf-ta-auto); mit Klick-Schritt oder nach einem fremden
     * Klick-Schritt («mit/nach vorherigem», 4.7.0), wenn das Fragment sichtbar wird. Startzeit --sf-ta-vz (textAnimJs rechnet die Abfolge).
     * Ende läuft im Ausblende-Schritt (sf-exit-ta) oder ohne Klick über sf-ta-gehen (textAnimJs: Anzeigedauer, Folienwechsel; 4.6.0).
     * Ende mit umkehren (sf-ta-umk, Vorgabe): gespiegelte Schlüsselbilder, letzter Teil zuerst (--sf-ta-r 1, --sf-ta-n = höchste Nummer);
     * ohne: Bewegung fortgesetzt, gleiche Reihenfolge. Beides setzt dieselbe Animation, die zweite startet sie nicht neu.
     * Betonung (4.7.0): Dauerschleife an .sf-ta-bw (Hülle um den Inhalt, nicht am Fragment und nicht an den Teilen: transform stösst
     * sich so weder mit reveal.js noch mit top/left/transform der Teile), Beginn nach dem Anfang (--sf-ta-bd).
     * Druck, Geist-Vorschau und Vorschaubilder zeigen den Endzustand.
     */
    private static function textAnimCss(): string
    {
        $s = '.reveal .slides section';
        $ein = 'animation:var(--sf-ta-ke) var(--sf-ta-dur) var(--sf-ta-ez) calc(var(--sf-ta-vz,0ms) + var(--sf-ta-i,0) * var(--sf-ta-step)) both;';
        $aus = 'animation:var(--sf-ta-ka) var(--sf-ta-dur) var(--sf-ta-az) calc((var(--sf-ta-r,0) * var(--sf-ta-n,0)'
            . ' + (1 - 2 * var(--sf-ta-r,0)) * var(--sf-ta-i,0)) * var(--sf-ta-step)) both;';
        $ruhe = '{opacity:1!important;animation:none!important;top:0!important;left:0!important;transform:none!important;'
            . 'filter:none!important;clip-path:none!important;}';
        $css = '';
        foreach (self::TA_KEYFRAMES as $k => $kf) {
            $css .= self::taKeyframes('sf-ta-k-' . $k . '-ein', $kf['ein']);
            $zurueck = [];
            foreach ($kf['ein'] as $p => $decl) {
                $zurueck[100 - $p] = $decl;
            }
            $css .= self::taKeyframes('sf-ta-k-' . $k . '-zurueck', $zurueck);
            $css .= self::taKeyframes('sf-ta-k-' . $k . '-weiter', $kf['weiter'] ?? $zurueck);
        }
        $css .= '.sf-ta{--sf-ta-ke:sf-ta-k-grund-ein;--sf-ta-ka:sf-ta-k-grund-weiter;--sf-ta-ez:cubic-bezier(.2,.7,.3,1);--sf-ta-az:cubic-bezier(.6,0,.8,.3);}'
            . '.sf-ta.sf-ta-umk{--sf-ta-ka:sf-ta-k-grund-zurueck;--sf-ta-az:cubic-bezier(.7,0,.8,.3);}';
        foreach (array_keys(self::TA_KEYFRAMES) as $k) {
            if ($k === 'grund') {
                continue;
            }
            $sel = $k === 'wischenl' ? '.sf-ta.sf-ta-wischen.sf-ta-r-links' : '.sf-ta.sf-ta-' . $k;
            $css .= $sel . '{--sf-ta-ke:sf-ta-k-' . $k . '-ein;--sf-ta-ka:sf-ta-k-' . $k . '-weiter;}'
                . $sel . '.sf-ta-umk{--sf-ta-ka:sf-ta-k-' . $k . '-zurueck;}';
        }
        $css .= '.sf-ta.sf-ta-aufploppen,.sf-ta.sf-ta-huepfen,.sf-ta.sf-ta-stampfen{--sf-ta-ez:ease-out;}'
            . '.sf-ta.sf-ta-flackern{--sf-ta-ez:step-end;--sf-ta-az:step-end;}';
        $block = implode(',', array_map(fn($e) => '.sf-ta-' . $e . ' .sf-ta-u', self::TA_BLOCK));
        return '<style>' . $css
            . '.sf-ta .sf-ta-u{position:relative;}'
            . '.sf-ta .sf-ta-w{white-space:nowrap;}'
            // 4.28.1: Listenpunkt als eigener Teil (textAnimListenpunkte) statt ::marker
            . '.sf-ta li:has(>.sf-ta-mk){list-style:none;position:relative;}'
            . '.sf-ta .sf-ta-mk{position:absolute;right:100%;top:0;padding-right:.4em;white-space:nowrap;}'
            . $block . '{display:inline-block;text-decoration:inherit;}'
            . $s . ' .fragment.sf-ta-frag{opacity:1;visibility:inherit;transform:none;transition:none;}'
            . $s . ' .sf-ta-in .sf-ta-u{opacity:0;}'
            . $s . '.present .sf-ta-in.sf-ta-auto .sf-ta-u,' . $s . ' .sf-ta-in.fragment.visible .sf-ta-u{' . $ein . '}'
            . $s . ' .fragment.sf-exit.sf-exit-ta.visible{opacity:1;visibility:inherit;transform:none;}'
            . $s . ' .fragment.sf-exit.sf-exit-ta.visible .sf-ta-out .sf-ta-u{' . $aus . '}'
            . $s . ' .sf-ta.sf-ta-out.sf-ta-gehen .sf-ta-u,' . $s . ' .sf-aus.sf-exit-ta.sf-aus-los .sf-ta-out .sf-ta-u{' . $aus . '}'
            . $s . ' .sf-ta-schreibmaschine .sf-ta-u{animation-timing-function:step-start!important;}'
            . '@keyframes sf-ta-b-pulsieren{0%,30%,100%{transform:scale(1);}15%{transform:scale(1.08);}}'
            . '@keyframes sf-ta-b-wackeln{0%,50%,100%{transform:rotate(0deg);}10%{transform:rotate(-3deg);}20%{transform:rotate(3deg);}'
            . '30%{transform:rotate(-2deg);}40%{transform:rotate(1deg);}}'
            . '@keyframes sf-ta-b-atmen{0%,100%{transform:scale(1);opacity:1;}50%{transform:scale(1.05);opacity:.85;}}'
            . '.sf-ta-bet-pulsieren{--sf-ta-bk:sf-ta-b-pulsieren;}.sf-ta-bet-wackeln{--sf-ta-bk:sf-ta-b-wackeln;}.sf-ta-bet-atmen{--sf-ta-bk:sf-ta-b-atmen;}'
            . '.sf-ta-bw{transform-origin:50% 50%;}'
            . $s . '.present .sf-ta-bet:not(.fragment) .sf-ta-bw,' . $s . ' .sf-ta-bet.fragment.visible .sf-ta-bw'
            . '{animation:var(--sf-ta-bk) var(--sf-ta-bt) ease-in-out var(--sf-ta-bd,0ms) infinite;}'
            . '.sf-ta-mess .sf-ta-u{display:inline!important;top:0!important;left:0!important;transform:none!important;}'
            . '.sf-slide-ghost .sf-ta-u,html.print-pdf .sf-ta-u,html.reveal-print .sf-ta-u' . $ruhe
            . '.sf-slide-ghost .sf-ta-bw,html.print-pdf .sf-ta-bw,html.reveal-print .sf-ta-bw{animation:none!important;}'
            . '@media (prefers-reduced-motion:reduce){' . $s . ' .sf-ta .sf-ta-u{--sf-ta-dx:0em;--sf-ta-dy:0em;'
            . '--sf-ta-ke:sf-ta-k-grund-ein;--sf-ta-ka:sf-ta-k-grund-weiter;display:inline;}'
            . $s . ' .sf-ta-bw{animation:none!important;}}'
            . '</style>';
    }

    /**
     * Laufzeit-Skript der Text-Animation.
     * «Zeile» (4.11.6): misst jedes Wort (Range) ohne Versatz und als inline (sf-ta-mess) und teilt die Absatz-Teile des Servers
     * an jedem sichtbaren Zeilenwechsel (Range.extractContents, Auszeichnung wird mitgeteilt): ein Teil = eine Zeile, auch bei
     * inline-block-Effekten (Wischen, Skalieren, Drehen …). Vorher bekam jedes Wort die Zeilennummer, Wischen lief so je Wort.
     * Gemessen wird erst, wenn der Text eine Grösse hat (ResizeObserver: Sichtbarwerden, Grössenänderung), bei Folienwechsel,
     * Schritt, nach dem Laden der Schriften (fonts.ready, loadingdone); geändert wird nur, wenn sich die Zeilen ändern
     * (sonst bliebe die laufende Animation nicht stehen), dann aus dem gemerkten Ausgangs-HTML neu.
     * Ende ohne Klick (4.6.0): Klasse sf-ta-gehen startet die Ende-Animation der Teile, sie läuft je Text höchstens einmal
     * (der Ausblende-Schritt setzt dieselbe Animation, die zweite startet sie nicht neu).
     *  - Anzeigedauer (data-sf-ta-dauer, ms): ab Erscheinen des Textes, bei «Beide» erst nach dem Ende des Anfangs.
     *  - Automatischer Folienwechsel: so früh, dass das Ende zum Wechsel fertig ist (Länge = letzter Teil × Abstand + Dauer je Teil,
     *    aus den CSS-Variablen der Box, gleich wie textAnimTiming). Den Zeitpunkt meldet reveal-autoslide.js (Ereignis
     *    sf-folienwechsel, Merker SlideForgeRevealAutoSlide.wechsel). Wo das Skript fehlt (Zuschauer-Ansicht), gilt die Zeit der
     *    Folie ohne Effekte (data-sf-slide-autoslide); beim Signage-Player die Folienzeit data-sg-dauer (Wachhund bei Folien mit Effekten).
     * Abfolge ohne Klick (4.7.0): ordnen() geht die Texte mit Anfang in der Reihenfolge (data-sf-ta-pos, aus buildSlideFragmentPlan) durch;
     * eine Gruppe (data-sf-ta-gruppe) ist der Folienstart (0) oder ein Klick-Schritt. «mit» startet mit dem vorherigen Text, «nach» an
     * dessen Ende, «klick» beginnt eine neue Abfolge; dazu je die Verzögerung (data-sf-ta-vz). Ergebnis in --sf-ta-vz (Startzeit des
     * Anfangs) und --sf-ta-bd (Beginn der Betonung = Ende des Anfangs). Die Anzeigedauer zählt ab dem Ende des so verschobenen Anfangs.
     * --sf-ta-n = höchste Teil-Nummer (Ende umgekehrt: letzter Teil zuerst).
     * Bezug «Nach «X» ausgeblendet» auf eine Text-Animation mit Ende (4.27.1, data-sf-ta-aus): Ende = Ende des Anfangs + Anzeigedauer
     * + Länge des Endes; ohne Anzeigedauer gibt es keine feste Zeit (Ende erst vor dem Folienwechsel), dann gilt «nach vorherigem».
     * Öffentlich für den Render-Haken (runtimeJs, wie transitionJs()).
     */
    public static function textAnimJs(): string
    {
        return <<<'JS'
(function(){if(window.__sfTaLauf)return;window.__sfTaLauf=1;
function setz(u,z){u.style.setProperty("--sf-ta-i",String(z));u.style.setProperty("--sf-ta-s",z%2?"1":"-1");}
function zeilen(box){var us=Array.prototype.slice.call(box.querySelectorAll(".sf-ta-u"));if(!us.length)return;
var b=box.getBoundingClientRect();if(!b.width||!b.height)return;
box.classList.add("sf-ta-mess");var ws=[],rg=document.createRange();
us.forEach(function(u){var tw=document.createTreeWalker(u,NodeFilter.SHOW_TEXT,null),n,m,re,r;
while((n=tw.nextNode())){re=/\S+/g;while((m=re.exec(n.data))){rg.setStart(n,m.index);rg.setEnd(n,m.index+m[0].length);
r=rg.getBoundingClientRect();if(r.height)ws.push({u:u,n:n,o:m.index,t:r.top,b:r.bottom});}}});
box.classList.remove("sf-ta-mess");if(!ws.length)return;
var z=-1,unten=0;ws.forEach(function(w){var mi=(w.t+w.b)/2;if(z<0||mi>unten){z++;unten=w.b;}w.z=z;});
var sig=ws.map(function(w){return w.z;}).join(",");if(sig===box._sfTaSig)return;
if(box._sfTaSig!=null&&box._sfTaOrig!=null){box.innerHTML=box._sfTaOrig;box._sfTaSig=null;zeilen(box);return;}
if(box._sfTaOrig==null)box._sfTaOrig=box.innerHTML;box._sfTaSig=sig;
us.forEach(function(u){var eig=ws.filter(function(w){return w.u===u;}),k,neu;if(!eig.length)return;setz(u,eig[0].z);
for(k=eig.length-1;k>0;k--){if(eig[k].z===eig[k-1].z)continue;rg.setStart(eig[k].n,eig[k].o);rg.setEnd(u,u.childNodes.length);
neu=u.cloneNode(false);neu.appendChild(rg.extractContents());u.parentNode.insertBefore(neu,u.nextSibling);setz(neu,eig[k].z);}});}
function lay(root){if(!root||!root.querySelectorAll)return;
root.querySelectorAll(".sf-ta[data-sf-ta-zeile]").forEach(zeilen);
(root.tagName==="SECTION"?[root]:Array.prototype.slice.call(root.querySelectorAll("section"))).forEach(ordnen);}
var ro=window.ResizeObserver?new ResizeObserver(function(es){es.forEach(function(e){var box=e.target,s;
if(!box.isConnected)return;zeilen(box);s=box.closest("section");if(s)ordnen(s);});}):null;
function beobachten(){if(ro)document.querySelectorAll(".sf-ta[data-sf-ta-zeile]").forEach(function(box){
if(!box._sfTaRo){box._sfTaRo=1;ro.observe(box);}});}
function hoechste(box){var us=box.querySelectorAll(".sf-ta-u"),m=0,i,v;
for(i=0;i<us.length;i++){v=parseFloat(us[i].style.getPropertyValue("--sf-ta-i"))||0;if(v>m)m=v;}return m;}
function tMs(el){var cs=getComputedStyle(el),d=String(cs.transitionDuration||"").split(","),v=String(cs.transitionDelay||"").split(","),m=0,i,x;
for(i=0;i<d.length;i++){x=(parseFloat(d[i])||0)*(d[i].indexOf("ms")>0?1:1000)+(parseFloat(v[i%v.length])||0)*((v[i%v.length]||"").indexOf("ms")>0?1:1000);if(x>m)m=x;}return m;}
function ausLaenge(el){if(el.classList.contains("sf-exit-ta")){var b=el.querySelector(".sf-ta-out");return b?laenge(b):0;}return tMs(el);}
function bezugZeit(s,z,id,teil,g){var k=id+":"+teil,el;if(z[k])return z[k];
el=s.querySelector(teil==="aus"?'.fragment[data-sf-aus="'+id+'"]':'.fragment[data-sf-ein="'+id+'"]');
if(el&&live(el)&&el.getAttribute("data-fragment-index")===g)return {s:0,e:teil==="aus"?ausLaenge(el):(el.classList.contains("sf-ta")?laenge(el):tMs(el))};
if(teil==="aus"){el=s.querySelector('.sf-ta-out[data-sf-ta-aus="'+id+'"][data-sf-ta-dauer]');
if(el&&live(el)&&!platz(el)&&!el.classList.contains("sf-ta-in")&&(el.classList.contains("fragment")?el.getAttribute("data-fragment-index"):"0")===g){
var du=parseInt(el.getAttribute("data-sf-ta-dauer"),10)||0;return {s:du,e:du+laenge(el)};}}
return null;}
function ordnen(s){var bs=Array.prototype.slice.call(s.querySelectorAll(".sf-ta")),g=null,ps=0,pe=0,z={},ende={};
bs.forEach(function(box){box.style.setProperty("--sf-ta-n",String(hoechste(box)));});
Array.prototype.slice.call(s.querySelectorAll("[data-sf-ta-pos]")).filter(live).sort(function(a,b){
return (parseInt(a.getAttribute("data-sf-ta-pos"),10)||0)-(parseInt(b.getAttribute("data-sf-ta-pos"),10)||0);}).forEach(function(box){
var st=box.getAttribute("data-sf-ta-start"),gr=box.getAttribute("data-sf-ta-gruppe")||"0",vz=parseInt(box.getAttribute("data-sf-ta-vz"),10)||0,t,
aus=box.classList.contains("sf-aus"),bid=box.getAttribute("data-sf-bezug"),b=null,lg;
if(gr!==g||st==="klick"){g=gr;ps=0;pe=0;z={};}
if(bid&&st!=="klick")b=bezugZeit(s,z,bid,box.getAttribute("data-sf-bezug-teil")==="aus"?"aus":"ein",g);
t=(b?(st==="nach"?b.e:b.s):(st==="nach"?pe:(st==="klick"?0:ps)))+vz;lg=aus?ausLaenge(box):laenge(box);
ps=t;pe=t+lg;ende[g]=Math.max(ende[g]||0,pe);
if(aus){box._sfAusT=t;z[box.getAttribute("data-sf-aus")+":aus"]={s:t,e:pe};return;}
if(box.hasAttribute("data-sf-ein"))z[box.getAttribute("data-sf-ein")+":ein"]={s:t,e:pe};
var du=parseInt(box.getAttribute("data-sf-ta-dauer"),10)||0;
if(du>0&&box.hasAttribute("data-sf-ta-aus")&&!platz(box))z[box.getAttribute("data-sf-ta-aus")+":aus"]={s:pe+du,e:pe+du+laenge(box)};
box.style.setProperty("--sf-ta-vz",t+"ms");
if(box.classList.contains("sf-ta-bet"))box.style.setProperty("--sf-ta-bd",pe+"ms");});
s._sfTaEnde=ende;}
function ende(s,g){if(!s)return 0;ordnen(s);return (s._sfTaEnde||{})[String(g||0)]||0;}
function ausWeg(el){if(el._sfAusUhr){clearTimeout(el._sfAusUhr);el._sfAusUhr=0;}el._sfAusLauf=0;el.classList.remove("sf-aus-los");}
function gruppeAn(s,g){if(g==="0")return true;return Array.prototype.some.call(s.querySelectorAll('.fragment[data-fragment-index="'+g+'"]'),function(f){
return live(f)&&f.classList.contains("visible");});}
function ausStellen(s){if(!s)return;s.querySelectorAll(".sf-aus").forEach(function(el){if(!live(el))return;
if(!gruppeAn(s,el.getAttribute("data-sf-ta-gruppe")||"0")){ausWeg(el);return;}if(el._sfAusLauf)return;el._sfAusLauf=1;
el._sfAusUhr=setTimeout(function(){el._sfAusUhr=0;el.classList.add("sf-aus-los");},Math.max(0,el._sfAusT||0));});}
function folie(){var R=window.Reveal;return R&&R.getCurrentSlide?R.getCurrentSlide():null;}
function cur(){lay(folie()||document);}
var aktiv=null,wUhren=[],wFolie=null;
function live(el){return !el.closest(".sf-slide-ghost");}
function cssMs(el,n){var v=parseFloat(getComputedStyle(el).getPropertyValue(n));return isFinite(v)?v:0;}
function laenge(box){if(!box.querySelector(".sf-ta-u"))return 0;return hoechste(box)*cssMs(box,"--sf-ta-step")+cssMs(box,"--sf-ta-dur");}
function gezeigt(box){for(var e=box;e&&e.tagName!=="SECTION";e=e.parentElement){
if(e.classList.contains("fragment")&&!e.classList.contains("sf-exit")&&!e.classList.contains("visible"))return false;}return true;}
function gehen(box){if(gezeigt(box))box.classList.add("sf-ta-gehen");}
function uhrWeg(box){if(box._sfTaUhr){clearTimeout(box._sfTaUhr);box._sfTaUhr=0;}}
function platz(box){return !!box.closest(".sf-exit");}
function stellen(s){if(!s)return;ausStellen(s);s.querySelectorAll(".sf-ta-out[data-sf-ta-dauer]").forEach(function(box){
if(!live(box)||platz(box))return;if(!gezeigt(box)){uhrWeg(box);box.classList.remove("sf-ta-gehen");return;}
if(box._sfTaUhr||box.classList.contains("sf-ta-gehen"))return;
var w=(parseInt(box.getAttribute("data-sf-ta-dauer"),10)||0)+(box.classList.contains("sf-ta-in")?cssMs(box,"--sf-ta-vz")+laenge(box):0);
box._sfTaUhr=setTimeout(function(){box._sfTaUhr=0;gehen(box);},w);});}
function wechselAb(){wUhren.forEach(clearTimeout);wUhren=[];wFolie=null;}
function wechselIn(ms,s){wechselAb();s=s||folie();if(!s||!(ms>0))return;wFolie=s;
s.querySelectorAll(".sf-ta-out").forEach(function(box){if(!live(box)||platz(box)||box.classList.contains("sf-ta-gehen"))return;
var frueh=box.classList.contains("sf-ta-in")?cssMs(box,"--sf-ta-vz")+laenge(box):0;
wUhren.push(setTimeout(function(){gehen(box);},Math.max(0,frueh,ms-laenge(box))));});}
function selbst(s){var A=window.SlideForgeRevealAutoSlide;
if(A&&A.wechsel&&A.wechsel.slide===s){wechselIn(A.wechsel.at-Date.now(),s);return;}
var fr=Array.prototype.filter.call(s.querySelectorAll(".fragment"),live).length;
var sg=parseInt(s.getAttribute("data-sg-dauer"),10)||0;if(sg>0&&fr){wechselIn(sg*1000,s);return;}
if(A||fr)return;var a=parseInt(s.getAttribute("data-sf-slide-autoslide")||s.getAttribute("data-autoslide")||"0",10)||0;
if(a>0)wechselIn(a+ende(s,0),s);}
function zeigen(){var s=folie();if(!s)return;if(s!==aktiv){wechselAb();
if(aktiv)abgang(aktiv,s);
s.querySelectorAll(".sf-aus").forEach(ausWeg);
s.querySelectorAll(".sf-ta-out").forEach(function(box){uhrWeg(box);box.classList.remove("sf-ta-gehen");});
aktiv=s;selbst(s);}stellen(s);}
/* 4.20.6: Die verlassene Folie behält ihre Ausblende-Zustände (vorher ausWeg: schon ausgeblendete Objekte wie das grosse Logo
kamen während des Übergangs zurück). Vorwärts spielen noch nicht gelaufene Ausblende-Effekte jetzt ab (Gerät: Wechsel vor ihrer Zeit);
rückwärts wie bisher zurückgesetzt. Beim Wiederbetreten setzt zeigen() alles zurück. */
function abgang(a,s){var l=Array.prototype.slice.call(document.querySelectorAll(".reveal .slides>section")),vor=l.indexOf(s)>l.indexOf(a);
a.querySelectorAll(".sf-ta-out").forEach(function(box){uhrWeg(box);if(vor&&live(box)&&!platz(box))gehen(box);});
a.querySelectorAll(".sf-aus").forEach(function(el){if(!vor||!live(el)){ausWeg(el);return;}
if(el._sfAusUhr){clearTimeout(el._sfAusUhr);el._sfAusUhr=0;}el._sfAusLauf=0;el.classList.add("sf-aus-los");});}
function schritt(){cur();stellen(folie());}
window.addEventListener("sf-folienwechsel",function(e){var d=e.detail||{};if(d.slide&&d.slide===folie())wechselIn(d.ms,d.slide);});
window.addEventListener("sf-folienwechsel-ab",function(e){var d=e.detail||{};if(!d.slide||d.slide===wFolie)wechselAb();});
window.SfTextAnim={wechselIn:wechselIn,wechselAb:wechselAb,ende:ende};
function init(){var R=window.Reveal;if(R&&R.on){R.on("ready",function(){cur();zeigen();});R.on("slidechanged",function(){cur();zeigen();});
R.on("resize",cur);R.on("fragmentshown",schritt);R.on("fragmenthidden",schritt);}
beobachten();cur();zeigen();if(document.fonts){if(document.fonts.ready)document.fonts.ready.then(cur);
if(document.fonts.addEventListener)document.fonts.addEventListener("loadingdone",cur);}}
if(document.readyState==="complete")init();else window.addEventListener("load",init);})();
JS;
    }

    /** @param bool $withScript false: ohne Inline-<script> (Render-Haken; das Skript kommt dann über transitionJs()). */
    public static function renderSections(array $slidesData, ?string $publicToken = null, bool $withScript = true): string
    {
        $html = '';
        $slidesList = array_values($slidesData['slides'] ?? []);
        /* 4.21.0: Hintergrund-Video mit Effekten als vorbereitete Datei (Vorbereiten::fuerWiedergabe), sonst Live wie bisher. */
        $slidesList = array_map(static fn($s) => is_array($s) ? Vorbereiten::fuerWiedergabe($s) : $s, $slidesList);
        $transitionPairs = self::transitionPairs($slidesList);
        if ($slidesList) {
            $html .= self::transitionCss($withScript) . "\n";
        }
        foreach ($slidesList as $slide) {
            // Ausblenden ohne Klick (4.12.0) braucht das Laufzeit-Skript der Text-Animation (Abfolge) auch ohne Text-Animation.
            if (self::objectsHaveTextAnim($slide['objects'] ?? []) || self::objectsHaveAusOhneKlick($slide['objects'] ?? [])) {
                $html .= self::textAnimCss() . ($withScript ? '<script>' . self::textAnimJs() . '</script>' : '') . "\n";
                break;
            }
        }
        /* Webseite (4.13.0): Laufzeit-Skript setzt src der iframes (ohne Skript kommt es mit runtimeJs des Render-Hakens). */
        if ($withScript && Webseite::inFolien($slidesList)) {
            $html .= '<script>' . Webseite::runtimeJs() . "</script>\n";
        }
        /* Datenfeld (4.15.0): Uhr/Datum und Nachladen (ohne Skript kommt es mit runtimeJs des Render-Hakens). */
        if ($withScript) {
            foreach ($slidesList as $slide) {
                if (Datenfeld::inObjekten($slide['objects'] ?? [])) {
                    $html .= '<script>' . Datenfeld::runtimeJs() . "</script>\n";
                    break;
                }
            }
        }
        /* Dynamisches Textfeld (4.17.0): Marken jede Sekunde nachrechnen, Termin über SF_DATENFELD_URL (ohne Skript: runtimeJs des Render-Hakens). */
        if ($withScript) {
            foreach ($slidesList as $slide) {
                if (DynText::inObjekten($slide['objects'] ?? [])) {
                    $html .= '<script>' . DynText::runtimeJs() . "</script>\n";
                    break;
                }
            }
        }
        /* Video bearbeiten (4.18.0): In/Out/Tempo (ohne Skript: runtimeJs des Render-Hakens). */
        if ($withScript) {
            foreach ($slidesList as $slide) {
                $hgBg = is_array($slide['background'] ?? null) ? $slide['background'] : [];
                if (self::objectsHaveVideoZeit(array_values((array)($slide['objects'] ?? [])))
                    || (($hgBg['type'] ?? '') === 'video' && !empty($hgBg['value']))) {   // 4.20.10: auch für Standbild/Vorladen
                    $html .= '<script>' . self::videoJs() . "</script>\n";
                    break;
                }
            }
        }
        /* Kalender (4.13): Nachladen im Takt. */
        if ($withScript && self::$kalPraesentation !== null) {
            foreach ($slidesList as $slide) {
                if (self::objectsHaveKalender($slide['objects'] ?? [])) {
                    $html .= '<script>' . KalenderRenderer::js() . "</script>\n";
                    break;
                }
            }
        }
        /* Bildfilter (4.9.0) und Ausschnitt am Hintergrund: Regeln je Inhalt (hgRevealRegel). */
        $bfRegeln = [];
        foreach ($slidesList as $slide) {
            $r = self::hgRevealRegel($slide['background'] ?? null);
            if ($r !== null) {
                $bfRegeln[$r[0]] = $r[1];
            }
        }
        if ($bfRegeln) {
            $html .= '<style>' . implode('', $bfRegeln) . "</style>\n";
        }
        foreach ($slidesList as $slideIdx => $slide) {
            $objects = $slide['objects'] ?? [];
            $plan = self::buildSlideFragmentPlan($objects);
            $plan['slideHasAutoAdvance'] = !empty($slide['autoAdvance']);

            $attrs = self::backgroundAttrs($slide['background'] ?? null, $publicToken);
            [$tIn, $tOut] = $transitionPairs[$slideIdx];
            /* 4.20.5 (Urs 30.11.: «Hintergrundvideos werden nicht animiert»): reveal.js überblendete den Hintergrund immer
               (backgroundTransition-Vorgabe fade), die Folie aber schob/zoomte. Hintergrund nimmt denselben Übergang;
               transitionJs setzt ihn je Richtung nach (in/out). */
            $attrs .= ' data-background-transition="' . h($tIn) . '"';
            $attrs .= ' data-transition="' . h($tIn === $tOut ? $tIn : $tIn . '-in ' . $tOut . '-out') . '"'
                . ' data-sf-in="' . h($tIn) . '" data-sf-out="' . h($tOut) . '" data-sf-enter="' . h($tIn) . '"';
            if (!empty($slide['autoAdvance'])) {
                // Nicht data-autoslide: das wertet reveal.js nativ aus (Boot-Pause greift nicht).
                $attrs .= ' data-sf-slide-autoslide="' . ((int)$slide['autoAdvance'] * 1000) . '"';
            } elseif (!empty($plan['firstUnitAutoMs'])) {
                $attrs .= ' data-sf-first-autoadvance="' . (int)$plan['firstUnitAutoMs'] . '"';
            }
            if (!empty($plan['wantsGhostPreview'])) {
                $attrs .= ' data-sf-ghost-preview="1"';
            }
            $klassen = [];
            if (!empty($slide['presentDisabled'])) {
                $attrs .= ' data-sf-slide-disabled="1"';
                $klassen[] = 'sf-slide-present-disabled';
            }
            $hgR = self::hgRevealRegel($slide['background'] ?? null);
            if ($hgR !== null) {
                $klassen[] = $hgR[0];
            }
            if ($klassen) {
                $attrs .= ' class="' . h(implode(' ', $klassen)) . '"';
            }
            $html .= "<section{$attrs} style=\"width:100%; height:100%;\">\n";
            if (!empty($plan['hasExit'])) {
                $html .= self::exitCss() . "\n";
            }
            DynText::folie($slide['anzeige']['termin'] ?? null);
            foreach (array_values($objects) as $objIndex => $obj) {
                $html .= self::renderObject($obj, $publicToken, $plan, $objIndex);
            }
            $html .= "</section>\n";
        }
        return $html;
    }

    private static function backgroundAttrs(?array $bg, ?string $publicToken = null): string
    {
        if (!$bg) {
            return '';
        }
        switch ($bg['type'] ?? 'color') {
            case 'color':
                return ' data-background-color="' . h(self::color($bg['value'] ?? '#111111', '#111111')) . '"';
            case 'gradient':
                $grad = self::cssGradient($bg['value'] ?? '');
                return $grad === null ? '' : ' data-background-gradient="' . h($grad) . '"';
            case 'image':
                return ' data-background-image="' . h(self::cssUrl(self::assetUrl((string)($bg['value'] ?? ''), $publicToken))) . '"';
            case 'video':
                return ' data-background-video="' . h(self::safeUrl(self::assetUrl((string)($bg['value'] ?? ''), $publicToken))) . '"'
                    . (($bg['loop'] ?? true) === false ? '' : ' data-background-video-loop') . ' data-background-video-muted'
                    . self::hgVideoZeitAttrs($bg)
                    . (($pv = self::videoPoster($bg['poster'] ?? null, $publicToken)) !== '' ? ' data-sf-hg-poster="' . h($pv) . '"' : '');
            default:
                return '';
        }
    }

    private static function assetUrl(string $url, ?string $publicToken): string
    {
        if ($url === '' || $publicToken === null) {
            return $url;
        }
        if (strpos($url, 'asset.php?') === 0) {
            return $url . '&token=' . urlencode($publicToken);
        }
        return $url;
    }

    private static function textLineHeight(array $obj): float
    {
        $lh = (float)($obj['lineHeight'] ?? 1.2);
        return max(0.8, min(3.0, $lh));
    }

    private static function textLetterSpacing(array $obj): string
    {
        $em = (float)($obj['letterSpacing'] ?? 0);
        $em = max(-0.2, min(1.0, $em));
        return $em . 'em';
    }

    /** Leerzeilen / nur Leerzeichen: kein eigener Animationsschritt bei «Jede Zeile». */
    private static function isAnimatablePerLineText(string $line): bool
    {
        if (trim($line) === '') {
            return false;
        }
        $rendered = Markdown::render($line, false);
        $plain = trim(html_entity_decode(strip_tags($rendered), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $plain !== '';
    }

    private static function fragmentAutoSlideAttr(array $plan, int $order): string
    {
        $autoAdvanceForOrder = $plan['autoAdvanceForOrder'] ?? [];
        if (isset($autoAdvanceForOrder[$order]) && (int)$autoAdvanceForOrder[$order] > 0) {
            // Nicht data-autoslide: reveal.js würde nativ weiterlaufen (Startfolie springt).
            return ' data-sf-fragment-autoslide="' . (int)$autoAdvanceForOrder[$order] . '"';
        }
        return '';
    }

    private static function renderTextPerLine(array $obj, string $outerStyle, string $animType, array $plan, string $objIndex): string
    {
        $fontFamily = self::fontFamily($obj['fontFamily'] ?? 'Open Sans');
        $fontSize = (int)(is_numeric($obj['fontSize'] ?? null) ? $obj['fontSize'] : 32);
        $fontWeight = self::fontWeight($obj['fontWeight'] ?? 'normal');
        $color = self::color($obj['color'] ?? '#ffffff', '#ffffff');
        $align = self::textAlign($obj['align'] ?? 'left');
        $fontStyleCss = !empty($obj['italic']) ? 'italic' : 'normal';
        $decoParts = [];
        if (!empty($obj['underline'])) $decoParts[] = 'underline';
        if (!empty($obj['strikethrough'])) $decoParts[] = 'line-through';
        $textDecoration = $decoParts ? implode(' ', $decoParts) : 'none';
        $textTransform = !empty($obj['uppercase']) ? 'uppercase' : 'none';
        $fontVariant = !empty($obj['smallCaps']) ? 'small-caps' : 'normal';
        $lineHeight = self::textLineHeight($obj);
        $letterSpacing = self::textLetterSpacing($obj);
        $baseTextStyle = sprintf(
            'font-family:%s,sans-serif; font-size:%dpx; font-weight:%s; font-style:%s; text-decoration:%s; text-transform:%s; font-variant:%s; color:%s; text-align:%s; white-space:pre-wrap; line-height:%s; letter-spacing:%s;',
            h($fontFamily), $fontSize, h($fontWeight), $fontStyleCss, $textDecoration, $textTransform, $fontVariant, h($color), h($align), $lineHeight, h($letterSpacing)
        );
        // Schrift-Stil (4.8.0): Schatten/Kontur an jeder Zeile, die Fläche am ganzen Text.
        $tsEbenen = self::textStilEbenen(self::textStilOf($obj), $color);
        $tsFlaeche = $tsEbenen['flaeche'];
        $tsEbenen['flaeche'] = null;
        $baseTextStyle .= self::textStilCss($tsEbenen);
        $flaecheCss = $tsFlaeche !== null ? self::textStilCss(['schatten' => [], 'haupt' => ['kontur' => null], 'flaeche' => $tsFlaeche]) : '';
        $durationCss = !empty($obj['animDuration']) ? 'transition-duration:' . (int)$obj['animDuration'] . 'ms !important;' : '';

        $autoAdvanceForOrder = $plan['autoAdvanceForOrder'] ?? [];
        $lineIndices = $plan['fragmentIndex'][$objIndex] ?? [];

        $lines = preg_split('/\n/', $obj['text'] ?? '');
        $linesHtml = '';
        foreach ($lines as $i => $line) {
            if (!self::isAnimatablePerLineText($line)) {
                // Abstand wie früher (&nbsp;), aber kein Fragment → kein Extra-Klick
                $linesHtml .= '<div class="sf-text-line sf-text-line-gap" aria-hidden="true" style="' . $baseTextStyle . '">&nbsp;</div>';
                continue;
            }
            $order = $lineIndices[$i] ?? ((int)($obj['animOrder'] ?? 1) + $i);
            $rendered = Markdown::render($line, false);
            $linesHtml .= '<div class="sf-text-line fragment ' . h($animType) . '" data-fragment-index="' . $order . '"' . self::fragmentAutoSlideAttr($plan, $order) . ' style="' . $baseTextStyle . $durationCss . '">' . $rendered . '</div>';
        }

        $opacity = self::num($obj['opacity'] ?? 1, 1.0);
        return '<div style="' . $outerStyle . '"><div class="sf-object sf-text" style="width:100%; height:100%; box-sizing:border-box; opacity:' . $opacity . ';' . $flaecheCss . '">' . $linesHtml . '</div></div>' . "\n";
    }

    /**
     * Ein Objekt mit Ausblende-Effekt steckt in einem äusseren Fragment (sf-exit),
     * das Einblenden bleibt das innere Fragment: reveal.js schachtelt beide, so
     * tauscht ein Klick A gegen B, wenn A-aus und B-ein dieselbe Nummer haben.
     *
     * @param int|string $objKey Index in der Folie, bei Gruppen-Kindern «i.k»
     */
    private static function renderObject(array $obj, ?string $publicToken = null, array $plan = [], $objKey = 0): string
    {
        $key = (string)$objKey;
        $exit = self::exitOf($obj);
        if ($exit === null) {
            return self::renderObjectInner($obj, $publicToken, $plan, $key);
        }
        $inner = $obj;
        $inner['x'] = 0;
        $inner['y'] = 0;
        // Text-Animation «Ende»/«Beide» (4.5.0): die Hülle bleibt stehen, die Teile des Textes gehen einzeln.
        $ta = self::textAnimOf($obj);
        $taOut = $ta !== null && $ta['effekt'] !== 'keiner' && $ta['wann'] !== 'anfang';
        return self::wrapExit(
            self::renderObjectInner($inner, $publicToken, $plan, $key),
            $exit, $plan, $key,
            $obj['x'] ?? 0, $obj['y'] ?? 0, $obj['w'] ?? 100, $obj['h'] ?? 100,
            $taOut ? ' sf-exit-ta' : '',
            self::bezugId($obj)
        );
    }

    private static function renderObjectInner(array $obj, ?string $publicToken, array $plan, string $objIndex): string
    {
        $autoAdvanceForOrder = $plan['autoAdvanceForOrder'] ?? [];
        $objectIndices = $plan['fragmentIndex'][$objIndex] ?? [];
        $x = $obj['x'] ?? 0;
        $y = $obj['y'] ?? 0;
        $w = $obj['w'] ?? 100;
        $h = $obj['h'] ?? 100;
        $rotation = self::num($obj['rotation'] ?? 0, 0.0);
        $opacity = self::num($obj['opacity'] ?? 1, 1.0);
        $type = $obj['type'] ?? 'rect';
        $animType = self::classToken($obj['animType'] ?? 'none');
        if ($animType === '') {
            $animType = 'none';
        }

        if ($type === 'group') {
            $childrenHtml = '';
            foreach (array_values($obj['children'] ?? []) as $ci => $child) {
                if (is_array($child)) {
                    $childrenHtml .= self::renderObject($child, $publicToken, $plan, $objIndex . '.' . $ci);
                }
            }
            $outerStyle = sprintf(
                'position:absolute; left:%dpx; top:%dpx; width:%dpx; height:%dpx; transform:rotate(%sdeg); transform-origin:top left; opacity:%s; box-sizing:border-box;',
                $x, $y, $w, $h, $rotation, $opacity
            );
            if ($animType !== 'none') {
                $outerStyle = sprintf(
                    'position:absolute; left:%dpx; top:%dpx; width:%dpx; height:%dpx; transform:rotate(%sdeg); transform-origin:top left; box-sizing:border-box;',
                    $x, $y, $w, $h, $rotation
                );
            }
            return '<div class="sf-object-group" style="' . $outerStyle . '">' . $childrenHtml . "</div>\n";
        }

        // Äusserer Wrapper übernimmt Position/Grösse/Drehung (statisch).
        // WICHTIG: hier KEINE Opacity/Transform-Animation, sonst überschreibt unser
        // Inline-Style reveal.js' eigene Fragment-CSS (opacity/transform), die auf
        // demselben Element ansetzen würde.
        // transform-origin muss exakt zu Konva passen: Ellipsen drehen dort um ihre
        // Mitte (Konva.Ellipse-Ursprung = Zentrum), alle anderen Formen um die obere
        // linke Ecke (Konva-Ursprung = Top-Left) - sonst landen gedrehte Objekte im
        // Export an einer anderen Stelle als im Editor.
        $transformOrigin = ($type === 'ellipse') ? 'center' : 'top left';
        $outerStyle = sprintf(
            'position:absolute; left:%dpx; top:%dpx; width:%dpx; height:%dpx; transform:rotate(%sdeg); transform-origin:%s; box-sizing:border-box;',
            $x, $y, $w, $h, $rotation, $transformOrigin
        );

        // Sonderfall: zeilenweise animierter Text - jede Zeile wird ein eigenes Fragment
        // statt der ganze Textblock auf einmal. Eigener, in sich geschlossener Zweig, da
        // die normale "1 Fragment pro Objekt"-Logik hier nicht passt.
        $ta = $type === 'text' ? self::textAnimOf($obj) : null;
        $taTeile = $ta !== null && $ta['effekt'] !== 'keiner';
        $taIn = $taTeile && $ta['wann'] !== 'ende';
        $taOut = $taTeile && $ta['wann'] !== 'anfang';
        if ($type === 'text' && !empty($obj['animPerLine']) && $animType !== 'none' && $ta === null && self::textFormOf($obj) === null) {
            $zeilenHtml = self::renderTextPerLine($obj, $outerStyle, $animType, $plan, $objIndex);
            return DynText::ist($obj) ? DynText::html($zeilenHtml, $obj, true, self::$kalPraesentation) : $zeilenHtml;   // 4.17.0: Marken des Dynamischen Textfelds
        }
        // «mit/nach vorherigem» hinter einem Klick-Schritt (4.7.0): wird Teil dieses Fragments, ohne eigenen Klick.
        if ($taIn && isset($plan['taStart'][$objIndex])) {
            $animType = 'text';
        }

        // Innerer Container: hier greift ggf. die reveal.js-Fragment-Animation
        // (opacity/transform). Eigene Deckkraft nur setzen, wenn NICHT animiert,
        // sonst würde sie den Fade-Effekt dauerhaft überschreiben.
        $innerStyle = 'width:100%; height:100%; box-sizing:border-box;';
        /* Eigenes Aussehen (Füllung, Rand) getrennt halten: Bei einem animierten Objekt
           mit eigener Deckkraft muss es auf die Deckkraft-Ebene, nicht auf das
           Fragment-Element — sonst malt das Fragment die Farbe voll deckend, und die
           Deckkraft-Ebene darin bleibt leer. Genau das machte den roten Balken opak. */
        $selfStyle = '';
        if ($animType === 'none') {
            $innerStyle .= 'opacity:' . $opacity . ';';
        } elseif (!empty($obj['animDuration'])) {
            // Überschreibt reveal.js' Standard-Übergangsdauer für dieses Fragment gezielt.
            $ms = (int)$obj['animDuration'];
            $innerStyle .= 'transition-duration:' . $ms . 'ms !important;';
        }

        $fragmentClass = '';
        $fragmentAttr = '';
        if ($animType !== 'none') {
            // Text-Animation beim Anfang: das Fragment ist nur der Klick-Schritt, sichtbar machen die Teile selbst.
            $fragmentClass = ' fragment ' . ($taIn ? 'sf-ta-frag' : h($animType));
            $order = $objectIndices[-1] ?? (int)($obj['animOrder'] ?? 1);
            $fragmentAttr = ' data-fragment-index="' . $order . '"';
            // Auto-Weiter nach diesem Fragment: nur setzen wenn > 0 ms. reveal.js wertet
            // data-autoslide="0" als explizites Stoppen und nutzt dann NICHT die Folien-
            // Verzögerung — deshalb Attribut weglassen statt 0.
            $fragmentAttr .= self::fragmentAutoSlideAttr($plan, $order);
        }
        // Bezug «mit/nach <Objekt>» (4.12.0): das Einblende-Element trägt die Kennung.
        $bid = self::bezugId($obj);
        if ($bid !== '' && ($animType !== 'none' || $taIn)) {
            $fragmentAttr .= ' data-sf-ein="' . h($bid) . '"';
        }

        $extraClass = '';
        $content = '';

        if ($type === 'text') {
            $fontFamily = self::fontFamily($obj['fontFamily'] ?? 'Open Sans');
            $fontSize = (int)(is_numeric($obj['fontSize'] ?? null) ? $obj['fontSize'] : 32);
            $fontWeight = self::fontWeight($obj['fontWeight'] ?? 'normal');
            $color = self::color($obj['color'] ?? '#ffffff', '#ffffff');
            $align = self::textAlign($obj['align'] ?? 'left');
            $fontStyleCss = !empty($obj['italic']) ? 'italic' : 'normal';
            $decoParts = [];
            if (!empty($obj['underline'])) $decoParts[] = 'underline';
            if (!empty($obj['strikethrough'])) $decoParts[] = 'line-through';
            $textDecoration = $decoParts ? implode(' ', $decoParts) : 'none';
            $textTransform = !empty($obj['uppercase']) ? 'uppercase' : 'none';
            $fontVariant = !empty($obj['smallCaps']) ? 'small-caps' : 'normal';
            $lineHeight = self::textLineHeight($obj);
            $letterSpacing = self::textLetterSpacing($obj);
            $innerStyle .= sprintf(
                'font-family:%s,sans-serif; font-size:%dpx; font-weight:%s; font-style:%s; text-decoration:%s; text-transform:%s; font-variant:%s; color:%s; text-align:%s; white-space:pre-wrap; line-height:%s; letter-spacing:%s;',
                h($fontFamily), $fontSize, h($fontWeight), $fontStyleCss, $textDecoration, $textTransform, $fontVariant, h($color), h($align), $lineHeight, h($letterSpacing)
            );
            // Spalten (4.50.0): wie der Editor — Text füllt die Spalte bis zur Objekthöhe, dann die nächste; Abstand in em.
            $spalten = (int)($obj['textCols'] ?? 1);
            if ($spalten > 1) {
                $spalten = min(4, $spalten);
                $abstand = max(0.0, min(3.0, is_numeric($obj['textColGap'] ?? null) ? (float)$obj['textColGap'] : 0.8));
                $innerStyle .= sprintf(' column-count:%d; column-gap:%sem; column-fill:auto;', $spalten, rtrim(rtrim(number_format($abstand, 2, '.', ''), '0'), '.') ?: '0');
            }
            // Schrift-Stil und Text im Bogen (4.8.0): gleiche Ebenen wie die Bühne (textStilEbenen).
            $tsForm = self::textFormOf($obj);
            $tsEbenen = self::textStilEbenen(self::textStilOf($obj), $color);
            $innerStyle .= self::textStilCss($tsEbenen, $tsForm === null);
            $content = $tsForm !== null
                ? self::textKurveSvg(DynText::ist($obj) ? DynText::mitStand($obj) : $obj, $tsEbenen, $tsForm, (float)$fontSize, $lineHeight, $color)
                : Markdown::render($obj['text'] ?? '', false);
            // Aufzählungszeichen des Stils (4.51.0): Zeichen aus der festen Liste Design::BULLETS (kein freier Text ins CSS)
            $bch = (string)($obj['bulletChar'] ?? '');
            if ($bch !== '' && $tsForm === null && in_array($bch, Design::BULLETS, true)) {
                $lst = $bch === 'none' ? 'none' : "'" . $bch . " '";   // einfache Anführungszeichen: ein " würde das style-Attribut schliessen (Controller B-1)
                $content = str_replace('<ul style="', '<ul style="list-style-type:' . $lst . ';', $content);
            }
            /* Dynamisches Textfeld (4.17.0): Marken als <span data-sf-dyn> (DynText::runtimeJs rechnet nach); im Bogen und bei
               Text-Animation mit Teilen nur der Stand beim Darstellen (die Teile/das SVG würden sonst zerfallen). */
            if (DynText::ist($obj) && $tsForm === null) {
                $content = DynText::html($content, $obj, !$taTeile, self::$kalPraesentation);
            }
            $extraClass = ' sf-text';
            if ($ta !== null) {
                $tm = self::textAnimTiming($ta);
                $taMax = 0;
                if ($taTeile) {
                    // Im Bogen gibt es keine Teile: das ganze SVG ist ein Teil (Animation fällt aufs ganze Objekt zurück).
                    $content = $tsForm !== null
                        ? '<span class="sf-ta-u" style="--sf-ta-i:0;--sf-ta-s:-1;display:block;">' . $content . '</span>'
                        : self::textAnimSplit($content, $ta['einheit'], $taMax);
                }
                $betonung = $ta['betonung'] ?? '';
                $vzMs = (int)round(($ta['verzoegerung'] ?? 0) * 1000);
                $extraClass .= ' sf-ta sf-ta-' . $ta['effekt'] . (isset($ta['richtung']) ? ' sf-ta-r-' . $ta['richtung'] : '')
                    . ($taIn ? ' sf-ta-in' : '') . ($taOut ? ' sf-ta-out' : '') . (!empty($ta['umkehren']) ? ' sf-ta-umk' : '')
                    . ($taIn && $animType === 'none' ? ' sf-ta-auto' : '') . ($betonung !== '' ? ' sf-ta-bet sf-ta-bet-' . $betonung : '');
                $innerStyle .= sprintf('--sf-ta-step:%dms; --sf-ta-dur:%dms; --sf-ta-dx:%sem; --sf-ta-dy:%sem; --sf-ta-dr:%ddeg; --sf-ta-n:%d; --sf-ta-r:%d; --sf-ta-vz:%dms;',
                    $tm['step'], $tm['dur'], $tm['dx'], $tm['dy'], $tm['dr'], $taMax, !empty($ta['umkehren']) ? 1 : 0, $vzMs);
                if ($betonung !== '') {
                    // Beginn der Betonung = Ende des Anfangs; textAnimJs rechnet es nach Umbruch und Abfolge genau nach.
                    $innerStyle .= sprintf('--sf-ta-bt:%dms; --sf-ta-bd:%dms;', $tm['bt'], $taIn ? $vzMs + $taMax * $tm['step'] + $tm['dur'] : 0);
                    $content = '<div class="sf-ta-bw" style="width:100%; height:100%;">' . $content . '</div>';
                }
                if ($taTeile && $ta['einheit'] === 'zeile' && $tsForm === null) {
                    $fragmentAttr .= ' data-sf-ta-zeile="1"';
                }
                if (!empty($ta['dauer'])) {
                    $fragmentAttr .= ' data-sf-ta-dauer="' . (int)round($ta['dauer'] * 1000) . '"';
                }
                // Ende der Text-Animation als Bezug «Nach «X» ausgeblendet» (4.27.1): textAnimJs (ordnen/bezugZeit) rechnet
                // Ende des Anfangs + Anzeigedauer, dieselbe Zeit, zu der stellen() sf-ta-gehen setzt.
                if ($taOut && $bid !== '') {
                    $fragmentAttr .= ' data-sf-ta-aus="' . h($bid) . '"';
                }
                if ($taIn && isset($ta['bezug'])) {
                    $fragmentAttr .= ' data-sf-bezug="' . h($ta['bezug']['id']) . '" data-sf-bezug-teil="' . h($ta['bezug']['teil']) . '"';
                }
                if ($taIn) {
                    $fragmentAttr .= ' data-sf-ta-start="' . h($ta['start']) . '" data-sf-ta-vz="' . $vzMs . '"'
                        . ' data-sf-ta-pos="' . (int)($plan['taPos'][$objIndex] ?? 0) . '" data-sf-ta-gruppe="' . (int)($plan['taGruppe'][$objIndex] ?? 0) . '"';
                }
            }
        } elseif ($type === 'image') {
            $src = self::safeUrl(self::assetUrl((string)($obj['src'] ?? ''), $publicToken));
            if (!empty($obj['iconColor']) && SvgHelper::normalizeHex((string)$obj['iconColor']) !== null) {
                $src .= (strpos($src, '?') !== false ? '&' : '?') . 'color=' . rawurlencode($obj['iconColor']);
            }
            $innerStyle .= 'overflow:visible; box-sizing:border-box;';
            $stroke = self::color($obj['stroke'] ?? 'transparent', 'transparent');
            $strokeWidth = (float)self::num($obj['strokeWidth'] ?? 0, 0.0);
            $viewW = max(1, (int)$w);
            $viewH = max(1, (int)$h);
            $rectStroke = '';
            if ($strokeWidth > 0 && $stroke !== 'transparent' && $stroke !== '') {
                // Wie Konva: Strich zentriert auf der Objekt-Kante, Bild darunter in voller Grösse.
                $rectStroke = sprintf(
                    '<rect x="0" y="0" width="%d" height="%d" fill="none" stroke="%s" stroke-width="%s"/>',
                    $viewW,
                    $viewH,
                    h($stroke),
                    self::num($strokeWidth)
                );
            }
            $bf = self::bildFilterOf($obj['bildFilter'] ?? null);
            $bs = self::bildStilOf($obj['bildStil'] ?? null);
            /* Spiegeln (4.20.0): nur das <image> (SVG-transform um die Mitte), Rahmen bleibt; die maskierte Überlagerung spiegelt mit. */
            $sp = self::spiegelOf($obj);
            $spTr = $sp === null ? '' : sprintf(
                ' transform="matrix(%d 0 0 %d %d %d)"',
                $sp['h'] ? -1 : 1,
                $sp['v'] ? -1 : 1,
                $sp['h'] ? $viewW : 0,
                $sp['v'] ? $viewH : 0
            );
            if ($bf === null && $bs === null) {
                $content = sprintf(
                    '<svg viewBox="0 0 %1$d %2$d" preserveAspectRatio="none" style="width:100%%;height:100%%;display:block;overflow:visible;">'
                    . '<image href="%3$s" x="0" y="0" width="%1$d" height="%2$d" preserveAspectRatio="none"%5$s/>'
                    . '%4$s'
                    . '</svg>',
                    $viewW,
                    $viewH,
                    h($src),
                    $rectStroke,
                    $spTr
                );
            } else {
                /* Bildfilter (4.9.0): Filter nur auf dem Bild (eigenes SVG), Überlagerung und Rahmen darüber ungefiltert — wie die Bühne.
                   Bild-Stil (4.9.3): Hülle um Bild + Überlagerung mit der Stil-Kette (bildStilCss); die Überlagerung ist dann auf die
                   Bildpixel maskiert (CSS mask mit demselben Bild), damit sie nicht über Kontur/Schatten liegt. Rahmen ausserhalb. */
                $ue = $bf !== null ? self::bildFilterUeber($bf) : null;
                $svgStil = 'position:absolute;left:0;top:0;width:100%;height:100%;display:block;overflow:visible;';
                $vb = 'viewBox="0 0 ' . $viewW . ' ' . $viewH . '" preserveAspectRatio="none"';
                $innen = '<svg ' . $vb . ' style="' . $svgStil . ($bf !== null ? 'filter:' . h(self::bildFilterCss($bf)) . ';' : '') . '">'
                    . '<image href="' . h($src) . '" x="0" y="0" width="' . $viewW . '" height="' . $viewH . '" preserveAspectRatio="none"' . $spTr . '/></svg>';
                if ($ue !== null) {
                    /* 4.9.4: Überlagerung immer auf die Bildpixel maskiert (vorher ohne Stil ein rect über dem ganzen Rahmen:
                       transparente PNG/SVG bekamen einen Farbkasten). */
                    $maske = "url('" . self::cssUrl($src) . "') 0 0 / 100% 100% no-repeat";
                    $innen .= '<div style="position:absolute;inset:0;background:' . h($ue) . ';-webkit-mask:' . h($maske) . ';mask:' . h($maske) . ';'
                        . ($sp !== null ? 'transform:scale(' . ($sp['h'] ? -1 : 1) . ',' . ($sp['v'] ? -1 : 1) . ');' : '') . '"></div>';
                }
                if ($bs !== null) {
                    $innen = '<div style="position:absolute;inset:0;filter:' . h(self::bildStilCss($bs)) . ';">' . $innen . '</div>';
                }
                if ($rectStroke !== '') {
                    $innen .= '<svg ' . $vb . ' style="' . $svgStil . '">' . $rectStroke . '</svg>';
                }
                $content = '<div style="position:relative;width:100%;height:100%;">' . $innen . '</div>';
            }
        } elseif ($type === 'video' || $type === 'audio') {
            $src = self::safeUrl(self::assetUrl((string)($obj['src'] ?? ''), $publicToken));
            $trigger = $obj['playTrigger'] ?? 'manual';
            if (!in_array($trigger, ['manual', 'click', 'timed'], true)) {
                $trigger = 'manual';
            }
            $mediaId = 'data-media-id="' . h(is_scalar($obj['id'] ?? '') ? (string)($obj['id'] ?? '') : '') . '"';
            /* 4.18.0 Nachtrag (Controller B1): mit Ausschnitt oder Filter keine native Bedienleiste (sie würde mitgezoomt,
               mitgefiltert und aus dem Rahmen geschoben) — stattdessen eigene Leiste über dem Rahmen (videoLeisteHtml). */
            $vBearbeitet = $type === 'video'
                && (self::ausschnittOf($obj['ausschnitt'] ?? null) !== null || self::bildFilterOf($obj['bildFilter'] ?? null) !== null
                    || self::spiegelOf($obj) !== null);   // 4.20.0: gespiegelte Bedienleiste vermeiden
            $nativControls = empty($obj['hideControls']) && !$vBearbeitet;
            $extraAttrs = ' preload="auto"' . ($nativControls ? ' controls' : '')
                . (!empty($obj['loop']) ? ' loop' : '') . ' ' . $mediaId
                . ' data-play-trigger="' . h($trigger) . '"'
                . (!empty($obj['keepPlaying']) ? ' data-keep-playing="1" data-ignore' : '');   /* 4.54.11: läuft über Folienwechsel weiter (sfResetMedia, Konsole); 4.54.12: data-ignore, sonst pausiert Reveal (stopEmbeddedContent) */
            if ($trigger === 'timed') {
                $delay = max(0, (int)($obj['playDelay'] ?? 0));
                $extraAttrs .= ' data-play-delay="' . $delay . '"';
            }
            $mediaRef = self::registerInlineMedia($src, is_scalar($obj['id'] ?? 'media') ? (string)($obj['id'] ?? 'media') : 'media');
            if ($mediaRef) {
                $extraAttrs .= ' data-sf-media-ref="' . h($mediaRef) . '"';
                $srcAttr = '';
            } else {
                $srcAttr = ' src="' . h($src) . '"';
            }
            $poster = self::videoPoster($obj['poster'] ?? null, $publicToken);
            /* Video bearbeiten (4.18.0): Ausschnitt/Zoom (`ausschnitt`, Formel ausschnittOf im Objektrahmen), Bildfilter
               (`bildFilter`, CSS-Filter wie beim Bild, Überlagerung als Fläche darüber), In/Out/Tempo (`vIn`/`vOut`/`vTempo`,
               data-v-* → videoJs). Ohne Neuberechnung des Videos. */
            $va = $type === 'video' ? self::ausschnittOf($obj['ausschnitt'] ?? null) : null;
            $vf = $type === 'video' ? self::bildFilterOf($obj['bildFilter'] ?? null) : null;
            $vsp = $type === 'video' ? self::spiegelOf($obj) : null;
            if ($type === 'video' && self::$miniatur) {
                $innerStyle .= 'overflow:hidden;position:relative;';
                $content = self::videoStandbildHtml($poster, $va, $vf, $vsp);
            } elseif ($type === 'video') {
                $innerStyle .= 'overflow:hidden;position:relative;';
                $vz = self::videoZeitOf($obj);
                $zeitAttr = ($vz['in'] > 0 ? ' data-v-in="' . self::num($vz['in']) . '"' : '')
                    . ($vz['out'] !== null ? ' data-v-out="' . self::num($vz['out']) . '"' : '')
                    . ($vz['tempo'] !== 1.0 ? ' data-v-tempo="' . self::num($vz['tempo']) . '"' : '');
                /* Rahmen-Container (overflow:hidden): Ausschnitt-Transform und Filter nur auf dem inneren <video>; Überlagerung
                   und eigene Leiste liegen daneben und werden nicht transformiert. Eigene Leiste nur dort, wo sonst controls
                   stünden, nicht in Signage (Render-Haken, nie interaktiv). */
                $leiste = $vBearbeitet && empty($obj['hideControls']) && !self::$wsNieInteraktiv;
                $content = '<div class="sf-vid-rahmen" style="position:absolute;inset:0;overflow:hidden;">'
                    . '<video' . $srcAttr . ($poster !== '' ? ' poster="' . h($poster) . '"' : '') . ' playsinline' . $extraAttrs . $zeitAttr
                    . ($leiste ? ' data-sf-vleiste' : '')
                    . ' style="' . h(self::videoBildCss($va, $vf, $vsp)) . '"></video>' . self::videoUeberHtml($vf) . '</div>'
                    . ($leiste ? self::videoLeisteHtml() : '');
            } else {
                $content = '<audio' . $srcAttr . $extraAttrs . ' style="width:100%; height:100%; display:block;"></audio>';
            }
        } elseif ($type === 'shape') {
            $content = self::renderShapeSvg($obj);
        } elseif ($type === 'table') {
            $content = self::renderTable($obj, (float)$w, (float)$h);
        } elseif ($type === 'timeline') {
            /* Zeitstrahl (3.12.48): SVG aus TimelineRenderer, gleiche Berechnung wie die Bühne (sf-timeline.js). */
            $content = TimelineRenderer::render($obj, (float)$w, (float)$h);
        } elseif ($type === 'webseite') {
            /* Webseite (4.13.0): iframe mit sandbox, src setzt Webseite::runtimeJs; Vorschaubilder nur Platzhalter. */
            $content = self::$wsPlatzhalter
                ? Webseite::platzhalter(Webseite::normalize($obj), '')
                : Webseite::render($obj, (float)$w, (float)$h, self::$wsNieInteraktiv);
        } elseif ($type === 'kalender') {
            /* Kalender (4.13): SVG vom Server (KalenderRenderer), gleich wie im Editor; Nachladen im Takt per kalender.php. */
            $content = KalenderRenderer::html($obj, (float)$w, (float)$h, self::$kalPraesentation, self::$kalNetz);
        } elseif ($type === 'datenfeld') {
            /* Datenfeld (4.15.0): Platzhalter (Objekt-ID, Quelle); Uhr/Datum und Abruf über window.SF_DATENFELD_URL macht Datenfeld::runtimeJs. */
            $content = Datenfeld::html($obj);
        } else {
            $fillType = $obj['fillType'] ?? 'solid';
            if ($fillType === 'gradient') {
                $c1 = $obj['gradColor1'] ?? '#3a6c8d';
                $c2 = $obj['gradColor2'] ?? '#87b42b';
                $angle = self::num($obj['gradAngle'] ?? 90, 90.0);
                $teile = [];
                foreach (self::gradStopsOf($obj) as $st) {
                    $teile[] = self::gradRgba($st['c'], $st['a']) . ' ' . $st['p'] . '%';
                }
                $fillCss = sprintf('linear-gradient(%sdeg, %s)', $angle, implode(', ', $teile));
            } elseif ($fillType === 'none') {
                $fillCss = 'transparent';
            } else {
                $fillCss = h(self::color($obj['fill'] ?? '#cccccc', '#cccccc'));
            }
            $stroke = self::color($obj['stroke'] ?? 'transparent', 'transparent');
            $strokeWidth = (int)(is_numeric($obj['strokeWidth'] ?? null) ? $obj['strokeWidth'] : 0);
            /* 4.69.2 (Urs 1.1.2027: «rechts und unten abgeschnitten», Rahmen mit Strich): `box-sizing:border-box` ausdrücklich — ausserhalb von reveal.css
               (Vorschaubilder im Editor, Filmstreifen, Raster) gilt sonst content-box, und der Kasten (Breite + Strichbreite + 2 × Rand) ragt über den Rand hinaus. */
            $selfStyle .= sprintf('box-sizing:border-box; background:%s; border:%dpx solid %s;', $fillCss, $strokeWidth, h($stroke));
            if ($strokeWidth > 0) {
                /* 4.20.10 (Urs 30.11.: «Grüner Rahmen stimmt noch nicht»): Strich zentriert auf der Objektkante wie im Editor
                   (Konva Rect/Ellipse, editor.js createNode), nicht ganz innen: Kasten um die halbe Strichbreite nach aussen. */
                $selfStyle .= sprintf('margin:%spx; width:calc(100%% + %dpx); height:calc(100%% + %dpx);', self::num(-$strokeWidth / 2), $strokeWidth, $strokeWidth);
            }
            if ($type === 'ellipse') {
                $selfStyle .= 'border-radius:50%;';
            }
        }

        /* Eigene Deckkraft eines ANIMIERTEN Objekts gehört auf eine eigene Ebene:
           reveal.js animiert opacity auf dem Fragment-Element, ein eigener Wert
           dort würde entweder den Effekt überschreiben oder verloren gehen. */
        if ($animType !== 'none' && (float)$opacity < 1) {
            $content = '<div class="sf-own-opacity" style="width:100%; height:100%; box-sizing:border-box; opacity:'
                . $opacity . ';' . $selfStyle . '">' . $content . '</div>';
        } else {
            $innerStyle .= $selfStyle;
        }

        return '<div style="' . $outerStyle . '"><div class="sf-object' . $extraClass . $fragmentClass . '"' . $fragmentAttr . ' style="' . $innerStyle . '">' . $content . "</div></div>\n";
    }

    /**
     * WICHTIG: Das <svg> braucht `display:block`. Ohne das ist es ein Inline-Element
     * und setzt sich auf die Schriftlinie seines Elternteils — es rutscht dann um die
     * geerbte Zeilenhöhe nach unten, in der Predigt gemessene 29 Punkte bei 2 Punkten
     * Objekthöhe. Weil die geerbte Schriftgrösse je nach Ansicht verschieden ist,
     * stimmte die Lage mal und mal nicht — der Rahmen sass immer richtig, nur der
     * Inhalt darin nicht.
     */
    /**
     * Tabellen-Objekt als echte `<table>`.
     *
     * Eine echte Tabelle statt gezeichneter Linien, damit Zeilenhöhen sich nach dem
     * Inhalt richten und lange Zellen umbrechen, statt über den Rand zu laufen. Die
     * Zelltexte gehen durch `Markdown::render()` wie jeder andere Text — also mit
     * demselben Schutz gegen Fremd-Markup (dort wird zuerst escaped) und denselben
     * Auszeichnungen (`**fett**`, `[color=…]`).
     *
     * Spaltenbreiten sind Anteile (`colWidths`); fehlen sie, werden alle Spalten
     * gleich breit.
     */
    private static function renderTable(array $obj, float $w, float $h): string
    {
        $rows = is_array($obj['rows'] ?? null) ? array_values($obj['rows']) : [];
        if ($rows === []) {
            return '';
        }
        $spalten = 0;
        foreach ($rows as $zeile) {
            $spalten = max($spalten, is_array($zeile) ? count($zeile) : 0);
        }
        if ($spalten === 0) {
            return '';
        }

        $schrift = (float)($obj['fontSize'] ?? 32);
        $familie = self::fontFamily($obj['fontFamily'] ?? 'Open Sans');
        $farbe = self::color($obj['color'] ?? '#ffffff', '#ffffff');
        $ausrichtung = self::textAlign($obj['align'] ?? 'left');
        $rahmen = self::color($obj['borderColor'] ?? '#ffffff', '#ffffff');
        $rahmenBreite = max(0.0, (float)($obj['borderWidth'] ?? 2));
        $innen = max(0.0, (float)($obj['cellPadding'] ?? 10));
        $zeilenhoehe = (float)($obj['lineHeight'] ?? 1.25);
        $kopfzeile = !empty($obj['headerRow']);
        $kopfSchrift = self::color($obj['headerColor'] ?? '', '');
        $kopfFuellung = $kopfzeile
            ? self::tabellenFuellung(self::color($obj['headerFill'] ?? 'transparent', 'transparent'), $obj['headerFillOpacity'] ?? 1)
            : null;
        $streifenFuellung = !empty($obj['stripeRows'])
            ? self::tabellenFuellung(self::color($obj['stripeFill'] ?? 'transparent', 'transparent'), $obj['stripeOpacity'] ?? 0.15)
            : null;

        $breiten = [];
        $rohBreiten = is_array($obj['colWidths'] ?? null) ? array_values($obj['colWidths']) : [];
        $summe = 0.0;
        for ($s = 0; $s < $spalten; $s++) {
            $wert = isset($rohBreiten[$s]) ? max(0.0, (float)$rohBreiten[$s]) : 0.0;
            $breiten[$s] = $wert;
            $summe += $wert;
        }
        if ($summe <= 0.0) {
            $breiten = array_fill(0, $spalten, 1.0);
            $summe = (float)$spalten;
        }

        /* Höhe **nicht** auf 100% zwingen: die Zeilen richten sich nach dem Inhalt,
           genau wie der Editor sie auf dem Canvas misst. Sonst stünde die Tabelle auf
           der Folie anders als im Editor. */
        $tabStil = sprintf(
            'width:100%%; border-collapse:collapse; table-layout:fixed;'
            . ' font-family:%s,sans-serif; font-size:%dpx; color:%s; text-align:%s; line-height:%s;',
            h($familie),
            (int)round($schrift),
            h($farbe),
            h($ausrichtung),
            h(rtrim(rtrim(number_format($zeilenhoehe, 2, '.', ''), '0'), '.') ?: '1.25')
        );
        $zellStil = sprintf(
            'padding:%dpx; vertical-align:top; word-wrap:break-word; overflow-wrap:break-word;',
            (int)round($innen)
        );
        if ($rahmenBreite > 0 && $rahmen !== '' && $rahmen !== 'transparent') {
            $zellStil .= sprintf('border:%dpx solid %s;', (int)round($rahmenBreite), h($rahmen));
        }

        $html = '<table style="' . $tabStil . '">';
        foreach ($breiten as $breite) {
            $html .= sprintf('<col style="width:%s%%;">', h((string)round($breite / $summe * 100, 4)));
        }
        foreach ($rows as $nr => $zeile) {
            $zeile = is_array($zeile) ? array_values($zeile) : [];
            $istKopf = $kopfzeile && $nr === 0;
            $zeilenStil = '';
            if ($istKopf && $kopfFuellung !== null) {
                $zeilenStil = ' style="background:' . h($kopfFuellung) . ';"';
            } elseif (!$istKopf && $streifenFuellung !== null
                && ($nr - ($kopfzeile ? 1 : 0)) % 2 === 1) {
                $zeilenStil = ' style="background:' . h($streifenFuellung) . ';"';
            }
            $html .= '<tr' . $zeilenStil . '>';
            for ($s = 0; $s < $spalten; $s++) {
                $text = (string)($zeile[$s] ?? '');
                $stil = $zellStil;
                if ($istKopf) {
                    $stil .= ' font-weight:bold;';
                    if ($kopfSchrift !== '' && $kopfSchrift !== 'transparent') {
                        $stil .= ' color:' . h($kopfSchrift) . ';';
                    }
                }
                $html .= '<td style="' . $stil . '">' . Markdown::render($text, false) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    }

    /**
     * Füllfarbe einer Tabellenzeile aus Farbe und Füllstärke — dieselbe Rechnung wie
     * `tableFuellung()` im Editor, damit die Folie aussieht wie die Zeichenfläche.
     * `null` heisst: keine Fläche.
     */
    private static function tabellenFuellung(string $hex, $anteil): ?string
    {
        $farbe = trim($hex);
        if ($farbe === '' || $farbe === 'transparent') {
            return null;
        }
        $a = max(0.0, min(1.0, is_numeric($anteil) ? (float)$anteil : 1.0));
        if ($a <= 0.0) {
            return null;
        }
        if ($a >= 1.0) {
            return $farbe;
        }
        if (preg_match('/^#?([0-9a-f]{6})$/i', $farbe, $m) !== 1) {
            return $farbe;
        }
        $z = hexdec($m[1]);
        return sprintf('rgba(%d,%d,%d,%s)', ($z >> 16) & 255, ($z >> 8) & 255, $z & 255, rtrim(rtrim(number_format($a, 3, '.', ''), '0'), '.'));
    }

    private static function renderShapeSvg(array $obj): string
    {
        $shapeType = $obj['shapeType'] ?? 'triangle';
        $isOpen = !empty(self::SHAPE_OPEN[$shapeType]);
        $points = self::shapePoints($shapeType, 100, 100, $obj);
        $pointsAttr = implode(' ', array_map(fn($p) => round($p[0], 3) . ',' . round($p[1], 3), $points));

        $stroke = self::color($obj['stroke'] ?? 'transparent', 'transparent');
        $strokeWidth = (float)self::num($obj['strokeWidth'] ?? 0, 0.0);
        $gradId = 'sfgrad-' . preg_replace('/[^a-zA-Z0-9]/', '', is_scalar($obj['id'] ?? null) ? (string)$obj['id'] : uniqid());

        if ($isOpen) {
            $lineColor = h(($obj['stroke'] ?? '') !== 'transparent' && !empty($obj['stroke']) ? self::color($obj['stroke'], '#ffffff') : '#ffffff');
            $lineWidth = $strokeWidth > 0 ? self::num($strokeWidth) : '3';
            /* Offene Formen im ECHTEN Pixelraster des Objekts zeichnen, nicht in einem
               100x100-viewBox: Bei einer 1720x2-Linie streckt "preserveAspectRatio=none"
               die Achsen um 17.2 bzw. 0.02, die Strichstärke wird dadurch unbrauchbar.
               Das bisherige "non-scaling-stroke" heilte das, band die Stärke aber an
               GERÄTE-Pixel - die Linie blieb beim Herunterskalieren der Folie gleich dick
               und war in der Vorschau doppelt so breit wie im Editor. Mit echtem viewBox
               skaliert der Strich wie bei Konva mit der Folie mit. */
            $vbW = max(1.0, (float)self::num($obj['w'] ?? 100, 100.0));
            $vbH = max(1.0, (float)self::num($obj['h'] ?? 100, 100.0));
            $pts = self::shapePoints($shapeType, $vbW, $vbH, $obj);
            $ptsAttr = implode(' ', array_map(fn($p) => round($p[0], 3) . ',' . round($p[1], 3), $pts));
            return '<svg viewBox="0 0 ' . $vbW . ' ' . $vbH . '" preserveAspectRatio="none" style="width:100%; height:100%; display:block; overflow:visible;">'
                . '<polyline points="' . $ptsAttr . '" fill="none" stroke="' . $lineColor . '" stroke-width="' . $lineWidth
                . '" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        }

        $defs = '';
        $fillType = $obj['fillType'] ?? 'solid';
        if ($fillType === 'gradient') {
            $angle = (float)self::num($obj['gradAngle'] ?? 90, 90.0);
            $rad = deg2rad($angle - 90);
            $dx = cos($rad); $dy = sin($rad);
            $x1 = 0.5 - $dx * 0.5; $y1 = 0.5 - $dy * 0.5;
            $x2 = 0.5 + $dx * 0.5; $y2 = 0.5 + $dy * 0.5;
            $defs = '<defs><linearGradient id="' . $gradId . '" x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '">'
                . self::gradSvgStops($obj) . '</linearGradient></defs>';
            $fillAttr = 'url(#' . $gradId . ')';
        } elseif ($fillType === 'none') {
            $fillAttr = 'none';
        } else {
            $fillAttr = h(self::color($obj['fill'] ?? '#cccccc', '#cccccc'));
        }

        return '<svg viewBox="0 0 100 100" preserveAspectRatio="none" style="width:100%; height:100%; display:block; overflow:visible;">'
            . $defs
            . '<polygon points="' . $pointsAttr . '" fill="' . $fillAttr . '"'
            . ($strokeWidth > 0 ? ' stroke="' . h($stroke) . '" stroke-width="' . self::num($strokeWidth) . '" vector-effect="non-scaling-stroke"' : '')
            . '/></svg>';
    }

    /**
     * Ghost-Layer im Präsentationsmodus: gleiche Fragment-Struktur wie die Live-Folie,
     * damit Schritt-für-Schritt-Animationen synchron einblendbar sind (nicht Endzustand).
     */
    public static function renderSlideGhostHtml(array $slide, ?string $publicToken = null): string
    {
        /* Ohne Hintergrund (4.11.2): den zeichnet reveal.js unter der Folie (.slide-background, auch Bildfilter/Ausschnitt). */
        $objects = $slide['objects'] ?? [];
        $plan = self::buildSlideFragmentPlan($objects);
        $html = '<div style="position:relative; width:100%; height:100%; box-sizing:border-box; overflow:hidden;">';
        $vorher = self::$wsPlatzhalter;
        self::$wsPlatzhalter = true;
        DynText::folie($slide['anzeige']['termin'] ?? null);
        try {
            foreach (array_values($objects) as $objIndex => $obj) {
                $html .= self::renderObject($obj, $publicToken, $plan, $objIndex);
            }
        } finally {
            self::$wsPlatzhalter = $vorher;
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * Statisches Vorschaubild einer einzelnen Folie (z.B. für den Filmstreifen im
     * Präsentationsmodus): zeigt alle Objekte im "Endzustand" nach allen Animationen,
     * da hier kein reveal.js/reveal.css läuft, das Fragmente anfangs ausblenden würde.
     * Hintergrund-Video wird aus Performance-Gründen nicht abgespielt, nur ein
     * dunkler Platzhalter gezeigt.
     */
    /**
     * Schematische Vorschau für Layout-Picker: Strich = einzeiliger Text / Linie,
     * Rechteck = Textblock oder Objekt.
     */
    public static function renderSlideSchematicThumbnailHtml(array $slide, int $slideW = 1920, int $slideH = 1080): string
    {
        $bg = $slide['background'] ?? null;
        $bgStyle = 'background:#161a12;';
        if ($bg) {
            if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') {
                $bgWert = ($bg['type'] ?? '') === 'gradient' ? self::cssGradient($bg['value'] ?? '') : self::color($bg['value'] ?? '#161a12', '#161a12');
                $bgStyle = 'background:' . h($bgWert ?? '#161a12') . ';';
            } elseif (($bg['type'] ?? '') === 'image' && !empty($bg['value'])) {
                $bgStyle = 'background:#222;';
            }
        }
        $html = '<div style="position:relative;width:100%;height:100%;box-sizing:border-box;' . $bgStyle . 'overflow:hidden;">';
        foreach ($slide['objects'] ?? [] as $obj) {
            $html .= self::renderSchematicObject($obj, $slideW, $slideH);
        }
        $html .= '</div>';
        return $html;
    }

    private static function isSingleLineTextObject(array $obj): bool
    {
        $text = str_replace("\r\n", "\n", (string)($obj['text'] ?? ''));
        if (str_contains($text, "\n")) {
            return false;
        }
        $fontSize = max(8, (int)($obj['fontSize'] ?? 32));
        $h = max(1, (int)($obj['h'] ?? (int)round($fontSize * 1.2)));
        return $h <= (int)ceil($fontSize * 1.75);
    }

    private static function renderSchematicObject(array $obj, int $slideW, int $slideH): string
    {
        if (($obj['type'] ?? '') === 'group') {
            $out = '';
            foreach ($obj['children'] ?? [] as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $gx = (float)($obj['x'] ?? 0);
                $gy = (float)($obj['y'] ?? 0);
                $child['x'] = $gx + (float)($child['x'] ?? 0);
                $child['y'] = $gy + (float)($child['y'] ?? 0);
                $out .= self::renderSchematicObject($child, $slideW, $slideH);
            }
            return $out;
        }

        $x = max(0, (float)($obj['x'] ?? 0));
        $y = max(0, (float)($obj['y'] ?? 0));
        $w = max(2, (float)($obj['w'] ?? 40));
        $h = max(2, (float)($obj['h'] ?? 20));
        $left = $x / $slideW * 100;
        $top = $y / $slideH * 100;
        $width = $w / $slideW * 100;
        $height = $h / $slideH * 100;
        $box = sprintf(
            'position:absolute;left:%.3f%%;top:%.3f%%;width:%.3f%%;height:%.3f%%;box-sizing:border-box;',
            $left,
            $top,
            $width,
            $height
        );

        $type = $obj['type'] ?? '';
        $lineStyle = 'width:100%;height:3px;background:rgba(220,235,248,0.96);border-radius:2px;box-shadow:0 0 2px rgba(0,0,0,0.5);';
        $rectStyle = 'border:1.5px solid rgba(186,220,240,0.95);background:rgba(148,194,220,0.28);border-radius:2px;box-shadow:0 0 3px rgba(0,0,0,0.45);';
        if ($type === 'text') {
            if (self::isSingleLineTextObject($obj)) {
                return '<div style="' . $box . 'display:flex;align-items:center;padding:0 1px;">' .
                    '<div style="' . $lineStyle . '"></div></div>';
            }
            return '<div style="' . $box . $rectStyle . '"></div>';
        }
        if ($type === 'webseite') {
            return Webseite::schema($box);
        }
        if ($type === 'timeline') {
            /* Zeitstrahl schematisch: Strich in der Mitte mit drei Punkten. */
            $dot = 'position:absolute;top:50%;width:7px;height:7px;margin:-3.5px 0 0 -3.5px;border-radius:50%;background:rgba(220,235,248,0.96);';
            return '<div style="' . $box . 'display:flex;align-items:center;padding:0 1px;">'
                . '<div style="' . $lineStyle . '"></div>'
                . '<div style="' . $dot . 'left:20%;"></div><div style="' . $dot . 'left:50%;"></div><div style="' . $dot . 'left:80%;"></div></div>';
        }
        if ($type === 'shape') {
            $shapeType = $obj['shapeType'] ?? 'triangle';
            if (!empty(self::SHAPE_OPEN[$shapeType]) || $shapeType === 'line') {
                return '<div style="' . $box . 'display:flex;align-items:center;padding:0 1px;">' .
                    '<div style="' . $lineStyle . '"></div></div>';
            }
        }
        return '<div style="' . $box . $rectStyle . '"></div>';
    }

    public static function renderSlideThumbnailHtml(array $slide, ?string $publicToken = null): string
    {
        $bg = $slide['background'] ?? null;
        $bgStyle = 'background:#161a12;';
        if ($bg) {
            if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') {
                $bgWert = ($bg['type'] ?? '') === 'gradient' ? self::cssGradient($bg['value'] ?? '') : self::color($bg['value'] ?? '#161a12', '#161a12');
                $bgStyle = 'background:' . h($bgWert ?? '#161a12') . ';';
            } elseif (($bg['type'] ?? '') === 'image' && !empty($bg['value'])) {
                $src = self::assetUrl((string)$bg['value'], $publicToken);
                $bgStyle = 'background-image:url(\'' . h(self::cssUrl($src)) . '\'); background-size:cover; background-position:center;';
            }
        }
        $objects = $slide['objects'] ?? [];
        $plan = self::buildSlideFragmentPlan($objects);
        $html = '<div style="position:relative; width:100%; height:100%; box-sizing:border-box; ' . $bgStyle . ' overflow:hidden;">';
        /* 4.17.3 (Urs 29.11.: «Film wird nicht dargestellt, wenigstens ein Symbolbild hinein»): Hintergrund-Video als Standbild. */
        if (is_array($bg) && ($bg['type'] ?? '') === 'video' && !empty($bg['value'])) {
            /* 4.18.1: mit Ausschnitt und Bildfilter des Hintergrund-Videos; Standbild = Bild bei In (editor.js standbildFuerHg). */
            $html .= '<div style="position:absolute; inset:0; overflow:hidden;">' . self::videoStandbildHtml(self::videoPoster($bg['poster'] ?? null, $publicToken),
                self::hgAusschnitt($bg), self::hgBildFilter($bg), self::hgSpiegel($bg)) . '</div>';
        }
        $bfEbenen = is_array($bg) ? self::hgBildEbenen($bg, $publicToken) : '';
        $ebenen = false;
        if ($bfEbenen !== '') {
            /* 4.64.8 (Urs 1.1.2027: «der Rahmen fehlt rechts und unten» im Filmstreifen): Ein Hintergrund mit Bildfilter (Unschärfe) wird vom
               Browser in eine eigene Grafikebene gelegt und verdeckte im kleinen, skalierten Vorschaubild die Objekte am rechten/unteren Rand.
               Darum Hintergrund und Objekte in zwei Ebenen mit fester Reihenfolge (z-index), der Hintergrund in sich abgeschlossen. */
            $html = str_replace($bgStyle, 'background:#161a12;', $html)
                . '<div style="position:absolute; inset:0; overflow:hidden; z-index:0; isolation:isolate; contain:paint;">' . $bfEbenen . '</div>'
                . '<div style="position:absolute; inset:0; z-index:1;">';
            $ebenen = true;
        }
        $vorher = self::$wsPlatzhalter;
        self::$wsPlatzhalter = true;
        $netz = self::$kalNetz;
        self::$kalNetz = false;   // Kalender in Vorschaubildern nur aus dem Zwischenspeicher
        $miniVorher = self::$miniatur;
        self::$miniatur = true;
        DynText::folie($slide['anzeige']['termin'] ?? null);
        try {
            foreach (array_values($objects) as $objIndex => $obj) {
                $html .= self::renderObject($obj, $publicToken, $plan, $objIndex);
            }
        } finally {
            self::$wsPlatzhalter = $vorher;
            self::$kalNetz = $netz;
            self::$miniatur = $miniVorher;
        }
        if ($ebenen) {
            $html .= '</div>';   // Objekt-Ebene
        }
        $html .= '</div>';
        return $html;
    }

    /** Standbild eines Videos (`poster`, vom Editor aus dem ersten Bild erzeugt) als sichere Adresse, sonst ''. */
    private static function videoPoster($poster, ?string $publicToken): string
    {
        if (!is_string($poster) || trim($poster) === '') {
            return '';
        }
        return self::safeUrl(self::assetUrl($poster, $publicToken));
    }

    /**
     * Video bearbeiten (4.18.0, Urs 29.11.: «Zoomen und verschieben wie bei den Bildern. In- & Out-Marker setzen.
     * Geschwindigkeit anpassen.»): Zeitfelder eines Video-Objekts. editor.js normVideoZeit gleich.
     *   vIn   Sekunden ab Anfang (0–86400, auf ms gerundet), 0 = Anfang (Feld entfällt)
     *   vOut  Sekunden, nur wenn > vIn + 0,04, sonst null = bis zum Ende
     *   vTempo 0,25–2 (auf 0,01 gerundet), 1 = normal (Feld entfällt); Wiedergabe über playbackRate, Tonhöhe vom Browser korrigiert
     * @return array{in: float, out: ?float, tempo: float}
     */
    public static function videoZeitOf(array $obj): array
    {
        $zahl = static function ($v): ?float {
            if (!(is_int($v) || is_float($v) || (is_string($v) && is_numeric(trim($v))))) {
                return null;
            }
            $n = (float)$v;
            return is_finite($n) ? $n : null;
        };
        $in = $zahl($obj['vIn'] ?? null);
        $in = $in === null ? 0.0 : round(max(0.0, min(86400.0, $in)), 3);
        $out = $zahl($obj['vOut'] ?? null);
        $out = $out === null ? null : round(min(86400.0, $out), 3);
        if ($out !== null && $out <= $in + 0.04) {
            $out = null;
        }
        $tempo = $zahl($obj['vTempo'] ?? null);
        $tempo = $tempo === null ? 1.0 : round(max(0.25, min(2.0, $tempo)), 2);
        return ['in' => $in, 'out' => $out, 'tempo' => $tempo];
    }

    /** Stil des Videos bzw. seines Standbilds im Objektrahmen: cover, Ausschnitt (Fokuspunkt/Zoom), Bildfilter, Spiegeln (4.20.0). */
    private static function videoBildCss(?array $a, ?array $f, ?array $sp = null): string
    {
        $css = 'width:100%; height:100%; object-fit:cover; display:block;' . self::ausschnittCss($a, 'object-position', $sp);
        if ($f !== null) {
            /* Unschärfe in Folienpixeln: vor der Skalierung durch den Zoom teilen (wie hgUnschaerfe). */
            $css .= 'filter:' . self::bildFilterCss($f, self::hgUnschaerfe($f, $a)) . ';';
        }
        return $css;
    }

    /** Eigene Bedienleiste (4.18.0 Nachtrag B1): Abspielen/Pause und Zeit, unten im Objekt, nicht transformiert; videoJs verdrahtet. */
    private static function videoLeisteHtml(): string
    {
        $tx = static fn(string $k, string $vorgabe): string => function_exists('t') ? (t($k) !== $k ? t($k) : $vorgabe) : $vorgabe;
        return '<div class="sf-vleiste" data-sf-vleiste-bar data-l-play="' . h($tx('video.play', 'Abspielen')) . '" data-l-pause="' . h($tx('video.pause', 'Anhalten')) . '">'
            . '<button type="button" class="sf-vleiste-knopf" aria-label="' . h($tx('video.play', 'Abspielen')) . '">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path class="sf-vl-play" d="M8 5v14l11-7z"/><path class="sf-vl-pause" d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg></button>'
            . '<span class="sf-vleiste-zeit">0:00</span></div>';
    }

    /** Überlagerung des Bildfilters als Fläche über dem Video (Video ist deckend, keine Maske nötig); Klicks gehen durch. */
    private static function videoUeberHtml(?array $f): string
    {
        $ue = $f !== null ? self::bildFilterUeber($f) : null;
        return $ue === null ? '' : '<div style="position:absolute;inset:0;pointer-events:none;background:' . h($ue) . ';"></div>';
    }

    /**
     * Hintergrund im Folienrahmen (4.20.2, Urs 30.11.: «Die Folie wäre 1920×1080 gross…»): reveal.js 5.1.0 zieht
     * `.reveal .backgrounds` (und damit .slide-background mit Bild, Video, Farbe) über die ganze .reveal-Fläche
     * (reveal.css `.reveal .backgrounds{width:100%;height:100%}`), die Folie aber steht skaliert und zentriert darin
     * (layout: left/top 50 %, translate(-50%,-50%) scale). In einer nicht 16:9-Fläche (Presenter «Live», Gerät, Vollbild
     * auf anderem Format) lief das Hintergrund-Video so über den Folienrahmen hinaus. Hier wird .backgrounds bei
     * ready/resize auf den Folienkasten (Breite × Höhe × Skalierung, zentriert) gesetzt; Ausschnitt, Spiegeln und
     * object-fit:cover beziehen sich damit auf die Folie. Übersicht und Druckansicht bleiben unverändert.
     * 4.20.5: overflow hidden im Folienkasten, damit ein schiebender Hintergrund (Übergang wie die Folie) nicht in den Rand ragt;
     * nur Position/Grösse inline, die Klassen past/present/future von reveal.js bleiben unberührt.
     * 4.20.8 (Urs 30.11.: «dass ALLES im gleichen Übergang angezeigt wird»): der Hintergrund jeder Folie (section.slideBackgroundElement)
     * wird als erstes Kind in die Folie gelegt (CSS sf-hg-in-folie in transitionCss) und macht damit jeden Übergang mit der Folie
     * als Einheit. In .backgrounds bleibt ein leerer Platzhalter, weil reveal.js dort nach Position zählt; Hintergrund-Videos startet
     * reveal.js über die Folie (startEmbeddedContent: closest .slide-background). Gleiches Video auf beiden Folien (data-background-hash):
     * tausch() reicht das laufende Video weiter wie reveal.js. Druckansicht unverändert.
     * 4.20.7 (Urs 30.11.: «Der grüne Rahmen sollte den Rand bilden»): Kasten = gemessener Kasten von .slides
     * (getBoundingClientRect, gleiche Fläche wie der Inhalt, auch mit margin/zoom); Rechnung nur noch als Rückfall.
     */
    public static function hgRahmenJs(): string
    {
        return <<<'JS'
(function(){if(window.__sfHgRahmen)return;window.__sfHgRahmen=1;
function setzen(){var r=window.Reveal;if(!r||!r.getRevealElement||!r.getBackgroundsElement)return;
var re=r.getRevealElement(),bg=r.getBackgroundsElement();if(!re||!bg)return;var st=bg.style;
if(re.classList.contains("overview")||(r.isPrintView&&r.isPrintView())){st.left=st.top=st.width=st.height=st.overflow="";return;}
var c=r.getConfig?r.getConfig():{},s=r.getScale?r.getScale():1,w=parseFloat(c.width),h=parseFloat(c.height);
if(!(w>0&&h>0&&s>0)||String(c.width).indexOf("%")>=0||String(c.height).indexOf("%")>=0){st.left=st.top=st.width=st.height=st.overflow="";return;}
w*=s;h*=s;var W=re.clientWidth,H=re.clientHeight,x=(W-w)/2,y=(H-h)/2;
var sl=r.getSlidesElement?r.getSlidesElement():null;if(sl&&sl.getBoundingClientRect){var a=re.getBoundingClientRect(),b=sl.getBoundingClientRect();
if(b.width>0&&b.height>0){x=b.left-a.left-re.clientLeft;y=b.top-a.top-re.clientTop;w=b.width;h=b.height;}}
st.left=x+"px";st.top=y+"px";st.width=w+"px";st.height=h+"px";st.overflow="hidden";}
function einbetten(){var r=window.Reveal;if(!r||!r.getSlides||(r.isPrintView&&r.isPrintView()))return;
r.getSlides().forEach(function(s){var b=s.slideBackgroundElement;
Array.prototype.forEach.call(s.querySelectorAll(":scope>.slide-background"),function(x){if(x!==b)x.parentNode.removeChild(x);});
if(!b||b.parentNode===s)return;var p=document.createElement("div");p.className="slide-background sf-hg-platz";p.setAttribute("aria-hidden","true");
if(b.parentNode)b.parentNode.replaceChild(p,b);b.classList.add("sf-hg-in-folie");b.style.setProperty("--slide-scale","1");s.insertBefore(b,s.firstChild);});}
function tausch(e){var a=e&&e.previousSlide&&e.previousSlide.slideBackgroundElement,b=e&&e.currentSlide&&e.currentSlide.slideBackgroundElement;
if(!a||!b||a===b)return;var h=a.getAttribute("data-background-hash");if(!h||h!==b.getAttribute("data-background-hash"))return;
var va=a.querySelector("video"),vb=b.querySelector("video");if(!va||!vb)return;var pa=va.parentNode,pb=vb.parentNode;pb.appendChild(va);pa.appendChild(vb);}
function spaeter(){einbetten();if(window.requestAnimationFrame)requestAnimationFrame(setzen);else setTimeout(setzen,0);}
window.sfHgRahmen=spaeter;
function an(){var r=window.Reveal;if(!r||!r.on)return false;r.on("slidechanged",tausch);
["ready","resize","overviewshown","overviewhidden","slidechanged"].forEach(function(n){r.on(n,spaeter);});
if(r.isReady&&r.isReady())spaeter();return true;}
if(!an()){var v=function(){if(!window.__sfHgRahmenAn&&an())window.__sfHgRahmenAn=1;};document.addEventListener("DOMContentLoaded",v);window.addEventListener("load",v);}
window.addEventListener("resize",spaeter);})();
JS;
    }

    /**
     * Laufzeit In/Out/Tempo (4.18.0) für <video data-v-in|data-v-out|data-v-tempo>: Start bei In, bei Out anhalten bzw. mit
     * der Schleifen-Option (loop) zurück zu In, Tempo über playbackRate (preservesPitch). Angehalten vor In (z. B. sfResetMedia
     * beim Folienwechsel setzt 0) → zurück auf In, damit das Bild bei In stehen bleibt. Hört am Dokument (Capture) auf die
     * Medien-Ereignisse, wirkt so auch mit Hydrierung (data-sf-media-ref), Presenter-Befehlen und im Render-Haken.
     */
    public static function videoJs(): string
    {
        return <<<'JS'
(function(){if(window.__sfVideoZeit)return;window.__sfVideoZeit=1;
function z(v,n){var x=parseFloat(v.getAttribute(n));return isFinite(x)?x:null;}
/* 4.18.1: Hintergrund-Video (reveal.js baut es selbst): Zeitfelder der <section> (data-sf-hg-v-*) einmal aufs <video> übertragen. */
function hg(v){if(!v||v.tagName!=="VIDEO"||v.__sfHg||!v.closest||!v.closest(".slide-background"))return;v.__sfHg=1;
/* 4.20.10: Standbild (Bild bei In) statt Schwarz, bis das Video ein Bild hat; ganz vorladen, damit es beim Wechsel bereit ist. */
var ps=document.querySelectorAll("section[data-sf-hg-poster]");for(var k=0;k<ps.length;k++){var pb=ps[k].slideBackgroundElement;
if(pb&&pb.contains(v)){if(!v.getAttribute("poster"))v.setAttribute("poster",ps[k].getAttribute("data-sf-hg-poster"));break;}}
if(v.preload!=="auto")v.preload="auto";
var l=document.querySelectorAll("section[data-sf-hg-v-in],section[data-sf-hg-v-out],section[data-sf-hg-v-tempo]");
for(var i=0;i<l.length;i++){var b=l[i].slideBackgroundElement;if(b&&b.contains(v)){["in","out","tempo"].forEach(function(n){var w=l[i].getAttribute("data-sf-hg-v-"+n);if(w!==null)v.setAttribute("data-v-"+n,w);});return;}}}
function ist(v){hg(v);return!!(v&&v.tagName==="VIDEO"&&(v.hasAttribute("data-v-in")||v.hasAttribute("data-v-out")||v.hasAttribute("data-v-tempo")));}
function werte(v){var b=z(v,"data-v-out"),a=Math.max(0,z(v,"data-v-in")||0),d=v.duration;if(isFinite(d)&&d>0){a=Math.min(a,Math.max(0,d-0.05));if(b!==null&&b>=d)b=null;}return{a:a,b:b,t:Math.min(2,Math.max(0.25,z(v,"data-v-tempo")||1))};}
function stellen(v,t){try{v.currentTime=t;}catch(e){}}
function tempo(v,w){if("preservesPitch" in v)v.preservesPitch=true;if(v.defaultPlaybackRate!==w.t)v.defaultPlaybackRate=w.t;if(v.playbackRate!==w.t)v.playbackRate=w.t;}
function pruefen(v){var w=werte(v),c=v.currentTime;
if(w.b!==null&&c>=w.b-0.01){if(v.loop){stellen(v,w.a);if(v.paused){var p=v.play();if(p&&p.catch)p.catch(function(){});}}
else{if(!v.paused)v.pause();if(c>w.b+0.05)stellen(v,w.b);}return;}
if(!v.paused&&c<w.a-0.05)stellen(v,w.a);}
function lauf(v){if(!v.requestVideoFrameCallback)return;var k=(v.__sfVz||0)+1;v.__sfVz=k;
var f=function(){if(v.__sfVz!==k||v.paused||v.ended)return;pruefen(v);v.requestVideoFrameCallback(f);};v.requestVideoFrameCallback(f);}
function bereit(v){var w=werte(v);tempo(v,w);if(v.currentTime<w.a-0.05||(w.b!==null&&v.currentTime>w.b))stellen(v,w.a);}
document.addEventListener("loadedmetadata",function(e){if(ist(e.target))bereit(e.target);},true);
document.addEventListener("play",function(e){var v=e.target;if(!ist(v))return;var w=werte(v),c=v.currentTime;tempo(v,w);
if(c<w.a-0.05||(w.b!==null&&c>=w.b-0.01))stellen(v,w.a);lauf(v);},true);
document.addEventListener("timeupdate",function(e){if(ist(e.target))pruefen(e.target);},true);
document.addEventListener("seeked",function(e){var v=e.target;if(!ist(v)||!v.paused)return;var w=werte(v);if(v.currentTime<w.a-0.05)stellen(v,w.a);},true);
function alle(){var h=document.querySelectorAll(".slide-background video");for(var j=0;j<h.length;j++)hg(h[j]);var l=document.querySelectorAll("video[data-v-in],video[data-v-out],video[data-v-tempo]");for(var i=0;i<l.length;i++){if(l[i].readyState>=1)bereit(l[i]);}leisten();}
/* Eigene Leiste (Nachtrag B1): Video mit Ausschnitt/Filter ohne native controls. */
function zt(t){t=Math.max(0,Math.floor(t||0));var m=Math.floor(t/60),s=t%60;return m+":"+(s<10?"0":"")+s;}
function leisteVon(v){var o=v.closest(".sf-object")||v.parentNode.parentNode;return o?o.querySelector("[data-sf-vleiste-bar]"):null;}
function stand(v){var b=leisteVon(v);if(!b)return;var w=ist(v)?werte(v):{a:0,b:null},d=isFinite(v.duration)?v.duration:0,e=w.b!==null?w.b:d;
b.classList.toggle("sf-laeuft",!v.paused);var k=b.querySelector("button");if(k)k.setAttribute("aria-label",b.getAttribute(v.paused?"data-l-play":"data-l-pause")||"");
var z=b.querySelector(".sf-vleiste-zeit");if(z)z.textContent=zt(v.currentTime-w.a)+(e>w.a?" / "+zt(e-w.a):"");}
function leisten(){if(document.getElementById("sf-vleiste-css"))return;if(!document.querySelector("[data-sf-vleiste-bar]"))return;var st=document.createElement("style");st.id="sf-vleiste-css";
st.textContent=".sf-vleiste{position:absolute;left:8px;bottom:8px;z-index:3;display:inline-flex;align-items:center;gap:6px;padding:3px 10px 3px 3px;border-radius:999px;background:rgba(20,22,26,.72);color:#fff;font:600 13px/1 system-ui,sans-serif;font-variant-numeric:tabular-nums;transition:opacity .2s}"
+".sf-object:not(:hover)>*>.sf-vleiste.sf-laeuft,.sf-object:not(:hover) .sf-vleiste.sf-laeuft{opacity:0}.sf-vleiste:focus-within{opacity:1!important}"
+".sf-vleiste-knopf{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;padding:0;border:0;border-radius:50%;background:rgba(255,255,255,.16);color:inherit;cursor:pointer}"
+".sf-vleiste-knopf:focus-visible{outline:2px solid #fff;outline-offset:2px}.sf-vleiste-knopf svg{width:16px;height:16px;fill:currentColor}"
+".sf-vleiste .sf-vl-pause,.sf-vleiste.sf-laeuft .sf-vl-play{display:none}.sf-vleiste.sf-laeuft .sf-vl-pause{display:inline}";
(document.head||document.documentElement).appendChild(st);}
["play","pause","timeupdate","loadedmetadata","seeked"].forEach(function(n){document.addEventListener(n,function(e){var v=e.target;if(v&&v.tagName==="VIDEO"&&v.hasAttribute("data-sf-vleiste"))stand(v);},true);});
function zuVideo(t){if(!t||!t.closest)return null;var v=t.closest("video[data-sf-vleiste]");if(v)return v;var k=t.closest("[data-sf-vleiste-bar]");if(!k)return null;
var o=k.closest(".sf-object")||k.parentNode;return o?o.querySelector("video[data-sf-vleiste]"):null;}
document.addEventListener("pointerdown",function(e){var v=zuVideo(e.target);if(v)v.__sfWarPausiert=v.paused;},true);
document.addEventListener("click",function(e){var t=e.target;if(!t||!t.closest)return;var v2=zuVideo(t);if(!v2)return;
if(t.closest("[data-sf-vleiste-bar]")){e.preventDefault();e.stopPropagation();}
var war=v2.__sfWarPausiert!==undefined?v2.__sfWarPausiert:v2.paused;v2.__sfWarPausiert=undefined;
/* «Bei Klick» startet die Medien-Laufzeit selbst; hier nur anhalten bzw. sonst umschalten. */
if(v2.getAttribute("data-play-trigger")==="click"&&war)return;if(war){var p=v2.play();if(p&&p.catch)p.catch(function(){});}else v2.pause();},false);
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",alle);else alle();})();
JS;
    }

    /** Ob ein Video-Objekt (auch in Gruppen) In/Out/Tempo, Ausschnitt oder Filter trägt (dann braucht es videoJs). */
    private static function objectsHaveVideoZeit(array $objects): bool
    {
        foreach ($objects as $o) {
            if (!is_array($o)) {
                continue;
            }
            if (($o['type'] ?? '') === 'group' && self::objectsHaveVideoZeit(array_values((array)($o['children'] ?? [])))) {
                return true;
            }
            if (($o['type'] ?? '') === 'video') {
                $vz = self::videoZeitOf($o);
                if ($vz['in'] > 0 || $vz['out'] !== null || $vz['tempo'] !== 1.0
                    || self::ausschnittOf($o['ausschnitt'] ?? null) !== null || self::bildFilterOf($o['bildFilter'] ?? null) !== null
                    || self::spiegelOf($o) !== null) {
                    return true;   // Nachtrag B1: eigene Leiste braucht das Skript auch ohne Zeitfelder
                }
            }
        }
        return false;
    }

    /** Video in Vorschaubildern: Standbild (mit Ausschnitt und Bildfilter, 4.18.0), sonst graue Fläche mit Video-Symbol (Strichstil wie die Hub-Symbole). */
    private static function videoStandbildHtml(string $poster, ?array $a = null, ?array $f = null, ?array $sp = null): string
    {
        if ($poster !== '') {
            return '<img src="' . h($poster) . '" alt="" style="' . h(self::videoBildCss($a, $f, $sp)) . '">' . self::videoUeberHtml($f);
        }
        return '<div style="width:100%; height:100%; background:#3a3f47; display:flex; align-items:center; justify-content:center;">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true" style="width:40%; height:40%;" fill="none" stroke="#c8ccd2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m16 10.5 6-3.5v10l-6-3.5"/></svg></div>';
    }
}
