<?php
/**
 * Versgrenzen-Verzeichnis für den Logos-Import.
 *
 * Zweck: Ein langer Bibeltext aus einer Predigt soll versgenau auf mehrere Folien
 * verteilt werden ("Vers 14-16" / "Vers 17-19"), statt irgendwo im Satz zu brechen.
 * Der Logos-Export liefert den Wortlaut am Stück, ohne Versnummern - wo Vers 15
 * anfängt, steht nicht darin.
 *
 * Grundlage ist eine DRM-freie EPUB-Bibel des Benutzers. Bewusst wird daraus NICHT
 * der Bibeltext gespeichert, sondern je Vers nur ein kurzer, normalisierter
 * Erkennungsanfang (Kleinbuchstaben und Ziffern, ohne Satzzeichen). Der genügt, um
 * den Versanfang im Predigttext wiederzufinden, und ist keine lesbare Kopie der
 * Bibel. Der Wortlaut auf der Folie stammt weiterhin aus dem Predigt-Export.
 *
 * 4.29.0 (Urs 30.11.: Volltext aus der eigenen EPUB auf dem eigenen Server, Lizenz ist Sache
 * der Gemeinde): buildFromEpub() legt zusätzlich `<tr>.text.json` (Verstext je Kapitel/Vers)
 * und `<tr>.meta.json` (Name, Anzahl Verse, für die Liste) ab. Damit fügt der Editor Verse ein
 * (Einfügen › Bibelvers, public/bible.php). Index-Format und Logos-Import bleiben gleich.
 */
class BibleVerseIndex
{
    /** Zeichen des normalisierten Erkennungsanfangs je Vers. */
    private const FINGERPRINT_LENGTH = 40;

    /** Deutsche Buchnamen und gängige Kürzel auf die Dateikennungen der EPUB. */
    private const BOOKS = [
        'gen' => ['1. mose', '1 mose', 'genesis', '1. mo', '1mo'],
        'exo' => ['2. mose', '2 mose', 'exodus', '2. mo', '2mo'],
        'lev' => ['3. mose', '3 mose', 'levitikus', 'leviticus', '3. mo'],
        'num' => ['4. mose', '4 mose', 'numeri', '4. mo'],
        'deu' => ['5. mose', '5 mose', 'deuteronomium', '5. mo'],
        'jos' => ['josua', 'jos'],
        'jdg' => ['richter', 'ri'],
        'rut' => ['rut', 'ruth'],
        '1sa' => ['1. samuel', '1 samuel', '1. sam', '1sam'],
        '2sa' => ['2. samuel', '2 samuel', '2. sam', '2sam'],
        '1ki' => ['1. könige', '1 könige', '1. kön', '1kön', '1. kö'],
        '2ki' => ['2. könige', '2 könige', '2. kön', '2kön', '2. kö'],
        '1ch' => ['1. chronik', '1 chronik', '1. chr', '1chr'],
        '2ch' => ['2. chronik', '2 chronik', '2. chr', '2chr'],
        'ezr' => ['esra'],
        'neh' => ['nehemia', 'neh'],
        'est' => ['ester', 'esther'],
        'job' => ['hiob', 'ijob'],
        'psa' => ['psalm', 'psalmen', 'ps'],
        'pro' => ['sprüche', 'sprichwörter', 'spr'],
        'ecc' => ['prediger', 'kohelet', 'pred'],
        'sng' => ['hoheslied', 'hohelied', 'hld'],
        'isa' => ['jesaja', 'jes'],
        'jer' => ['jeremia', 'jer'],
        'lam' => ['klagelieder', 'klgl'],
        'ezk' => ['hesekiel', 'ezechiel', 'hes', 'hez'],
        'dan' => ['daniel', 'dan'],
        'hos' => ['hosea', 'hos'],
        'jol' => ['joel'],
        'amo' => ['amos'],
        'oba' => ['obadja', 'obd'],
        'jon' => ['jona'],
        'mic' => ['micha', 'mi'],
        'nam' => ['nahum', 'nah'],
        'hab' => ['habakuk', 'hab'],
        'zep' => ['zefanja', 'zeph'],
        'hag' => ['haggai', 'hag'],
        'zec' => ['sacharja', 'sach'],
        'mal' => ['maleachi', 'mal'],
        'mat' => ['matthäus', 'mt', 'matth'],
        'mrk' => ['markus', 'mk', 'mark'],
        'luk' => ['lukas', 'lk', 'luk'],
        'jhn' => ['johannes', 'joh', 'jh'],
        'act' => ['apostelgeschichte', 'apg'],
        'rom' => ['römer', 'röm'],
        '1co' => ['1. korinther', '1 korinther', '1. kor', '1kor'],
        '2co' => ['2. korinther', '2 korinther', '2. kor', '2kor'],
        'gal' => ['galater', 'gal'],
        'eph' => ['epheser', 'eph'],
        'php' => ['philipper', 'phil'],
        'col' => ['kolosser', 'kol'],
        '1th' => ['1. thessalonicher', '1. thess', '1thess'],
        '2th' => ['2. thessalonicher', '2. thess', '2thess'],
        '1ti' => ['1. timotheus', '1. tim', '1tim'],
        '2ti' => ['2. timotheus', '2. tim', '2tim'],
        'tit' => ['titus', 'tit'],
        'phm' => ['philemon', 'phlm'],
        'heb' => ['hebräer', 'hebr'],
        'jas' => ['jakobus', 'jak'],
        '1pe' => ['1. petrus', '1. petr', '1petr'],
        '2pe' => ['2. petrus', '2. petr', '2petr'],
        '1jn' => ['1. johannes', '1. joh', '1joh'],
        '2jn' => ['2. johannes', '2. joh', '2joh'],
        '3jn' => ['3. johannes', '3. joh', '3joh'],
        'jud' => ['judas'],
        'rev' => ['offenbarung', 'offb', 'apokalypse'],
    ];

    public static function indexPath(string $translation = 'lu17'): string
    {
        return DATA_PATH . '/bibles/' . preg_replace('/[^a-z0-9_-]/', '', strtolower($translation)) . '.json';
    }

    public static function available(string $translation = 'lu17'): bool
    {
        return is_file(self::indexPath($translation));
    }

    /** Kürzel einer Übersetzung bereinigen (a-z, 0-9, höchstens 16 Zeichen); leer = ungültig. */
    public static function cleanCode(string $translation): string
    {
        $code = strtolower(trim($translation));
        return preg_match('/^[a-z0-9]{1,16}$/', $code) ? $code : '';
    }

    public static function textPath(string $translation): string
    {
        return DATA_PATH . '/bibles/' . self::cleanCode($translation) . '.text.json';
    }

    public static function metaPath(string $translation): string
    {
        return DATA_PATH . '/bibles/' . self::cleanCode($translation) . '.meta.json';
    }

    /** Schöner Buchname (erste Form der BOOKS-Liste, z. B. «1. Mose», «Johannes»). */
    public static function bookName(string $code): string
    {
        $first = self::BOOKS[$code][0] ?? $code;
        return mb_convert_case($first, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Übersetzungen mit Volltext (für «Bibelvers einfügen»).
     *
     * @return list<array{code: string, name: string, verses: int}>
     */
    public static function translations(): array
    {
        $out = [];
        foreach (glob(DATA_PATH . '/bibles/*.text.json') ?: [] as $file) {
            $code = self::cleanCode(basename($file, '.text.json'));
            if ($code === '') {
                continue;
            }
            $meta = is_file(self::metaPath($code)) ? json_decode((string)@file_get_contents(self::metaPath($code)), true) : null;
            $out[] = [
                'code' => $code,
                'name' => is_array($meta) && trim((string)($meta['name'] ?? '')) !== '' ? (string)$meta['name'] : strtoupper($code),
                'verses' => is_array($meta) ? (int)($meta['verses'] ?? 0) : 0,
            ];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /** Übersetzung löschen (Index, Volltext, Angaben). */
    public static function delete(string $translation): bool
    {
        $code = self::cleanCode($translation);
        if ($code === '') {
            return false;
        }
        $any = false;
        foreach ([self::indexPath($code), self::textPath($code), self::metaPath($code)] as $file) {
            if (is_file($file)) {
                $any = @unlink($file) || $any;
            }
        }
        return $any;
    }

    /**
     * Bibelstelle als Verse aus dem Volltext.
     *
     * @return array{ref: string, translation: string, name: string, verses: list<array{v: int, text: string}>}
     * @throws RuntimeException mit einer Meldung für die Person
     */
    public static function passage(string $ref, string $translation, int $maxVerses = 60): array
    {
        $code = self::cleanCode($translation);
        $data = $code !== '' ? self::loadText($code) : null;
        if ($data === null) {
            throw new RuntimeException('Übersetzung nicht vorhanden.');
        }
        $parsed = self::parseReference($ref, true);
        if ($parsed === null) {
            throw new RuntimeException('Stelle nicht erkannt.');
        }
        $chapter = $data['books'][$parsed['book']][(string)$parsed['chapter']] ?? null;
        if (!is_array($chapter) || $chapter === []) {
            throw new RuntimeException('Kapitel/Vers nicht vorhanden.');
        }
        $numbers = array_map('intval', array_keys($chapter));
        sort($numbers);
        $from = $parsed['from'];
        $to = !empty($parsed['whole']) ? (int)end($numbers) : $parsed['to'];
        $verses = [];
        foreach ($numbers as $n) {
            if ($n >= $from && $n <= $to) {
                $verses[] = ['v' => $n, 'text' => (string)$chapter[(string)$n]];
            }
        }
        if ($verses === []) {
            throw new RuntimeException('Kapitel/Vers nicht vorhanden.');
        }
        if (count($verses) > $maxVerses) {
            throw new RuntimeException('Höchstens ' . $maxVerses . ' Verse auf einmal.');
        }
        $last = $verses[count($verses) - 1]['v'];
        $pretty = self::bookName($parsed['book']) . ' ' . $parsed['chapter'];
        if (empty($parsed['whole'])) {
            $pretty .= ',' . $verses[0]['v'] . ($last !== $verses[0]['v'] ? "\u{2013}" . $last : '');
        }
        $name = (string)($data['name'] ?? '');
        return ['ref' => $pretty, 'translation' => $code, 'name' => $name !== '' ? $name : strtoupper($code), 'verses' => $verses];
    }

    /** @return array{translation: string, name: string, books: array}|null */
    private static function loadText(string $code): ?array
    {
        static $cache = [];
        if (array_key_exists($code, $cache)) {
            return $cache[$code];
        }
        $path = self::textPath($code);
        $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        $cache[$code] = is_array($data) && is_array($data['books'] ?? null) ? $data : null;
        return $cache[$code];
    }

    /**
     * Normalisiert Text auf Buchstaben und Ziffern und merkt sich zu jedem behaltenen
     * Zeichen den Versatz im Ursprungstext. Nur so lässt sich eine Fundstelle später
     * wieder auf den unveränderten Predigttext abbilden.
     *
     * @return array{0: string, 1: list<int>}
     */
    public static function normalize(string $text): array
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $map = [];
        foreach ($chars as $i => $c) {
            $lower = mb_strtolower($c);
            if (preg_match('/[\p{L}\p{N}]/u', $lower)) {
                $out .= $lower;
                $map[] = $i;
            }
        }
        return [$out, $map];
    }

    /** Dateikennung zu einem deutschen Buchnamen, oder null. */
    public static function bookCode(string $name): ?string
    {
        $needle = mb_strtolower(trim($name));
        $needle = preg_replace('/\s+/u', ' ', $needle) ?? $needle;
        $needle = rtrim($needle, '.');
        foreach (self::BOOKS as $code => $names) {
            foreach ($names as $candidate) {
                if ($needle === rtrim($candidate, '.')) {
                    return $code;
                }
            }
        }
        return null;
    }

    /** Für den Vergleich: klein, ohne Punkte und Leerraum, Umlaute als Grundbuchstaben. */
    private static function foldName(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = preg_replace('/[\s.]+/u', '', $s) ?? $s;
        return strtr($s, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u']);
    }

    /**
     * Wie bookCode(), nimmt aber auch Kurzformen: «1Kor», «1. Kor», «Joh», «Ps», «Mt», «Offb»
     * und jeden eindeutigen Anfang eines Buchnamens («Mat», «Hebr», «Roem» nicht, «Röm» ja).
     */
    public static function bookCodeLenient(string $name): ?string
    {
        $exact = self::bookCode($name);
        if ($exact !== null) {
            return $exact;
        }
        $needle = self::foldName($name);
        if ($needle === '') {
            return null;
        }
        $prefix = [];
        foreach (self::BOOKS as $code => $names) {
            foreach ($names as $candidate) {
                $c = self::foldName($candidate);
                if ($c === $needle) {
                    return $code;
                }
                if (str_starts_with($c, $needle)) {
                    $prefix[$code] = true;
                }
            }
        }
        return count($prefix) === 1 ? (string)array_key_first($prefix) : null;
    }

    /**
     * Zerlegt eine Stellenangabe wie „2. Könige 19,14–19" oder „Johannes 3,14-15".
     *
     * $lenient (4.29.0, «Bibelvers einfügen»): Kurzformen der Buchnamen («Joh 3,16», «1Kor 13,4-7»)
     * und ganze Kapitel ohne Vers («Psalm 23», dann `whole` = true, from 1, to 0). Der Logos-Import
     * ruft ohne $lenient auf und bekommt das bisherige Verhalten. Verslisten («3,16.18») zählen nur
     * bis zur ersten Spanne.
     *
     * @return array{book: string, chapter: int, from: int, to: int, whole?: bool}|null
     */
    public static function parseReference(string $ref, bool $lenient = false): ?array
    {
        $ref = trim(preg_replace('/\s+/u', ' ', $ref) ?? $ref);
        if ($lenient) {
            if (!preg_match('/^((?:[1-5]\s*\.?\s*)?\p{L}[\p{L}\s.]*?)\s*(\d+)(?:\s*[,:]\s*(\d+)(?:\s*[-\x{2010}-\x{2015}]\s*(\d+))?)?/u', $ref, $m)) {
                return null;
            }
            $code = self::bookCodeLenient($m[1]);
            $chapter = (int)$m[2];
            if ($code === null || $chapter < 1) {
                return null;
            }
            if (!isset($m[3]) || $m[3] === '') {
                return ['book' => $code, 'chapter' => $chapter, 'from' => 1, 'to' => 0, 'whole' => true];
            }
            $from = (int)$m[3];
            $to = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : $from;
            if ($from < 1 || $to < $from) {
                return null;
            }
            return ['book' => $code, 'chapter' => $chapter, 'from' => $from, 'to' => $to];
        }
        // Buchname, Kapitel, dann Vers oder Versspanne (Bindestrich oder Gedankenstrich).
        if (!preg_match('/^(.+?)\s+(\d+)\s*[,:]\s*(\d+)(?:\s*[-\x{2010}-\x{2015}]\s*(\d+))?/u', $ref, $m)) {
            return null;
        }
        $code = self::bookCode($m[1]);
        if ($code === null) {
            return null;
        }
        $from = (int)$m[3];
        $to = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : $from;
        if ($to < $from) {
            return null;
        }
        return ['book' => $code, 'chapter' => (int)$m[2], 'from' => $from, 'to' => $to];
    }

    /**
     * Versanfänge im Predigttext bestimmen.
     *
     * @return list<array{verse: int, offset: int}> leer, wenn nichts zugeordnet werden konnte
     */
    public static function verseOffsets(string $text, array $parsed, string $translation = 'lu17'): array
    {
        $index = self::load($translation);
        $book = $index['books'][$parsed['book']][(string)$parsed['chapter']] ?? null;
        if (!is_array($book)) {
            return [];
        }

        [$haystack, $map] = self::normalize($text);
        $found = [];
        $searchFrom = 0;
        for ($v = $parsed['from']; $v <= $parsed['to']; $v++) {
            $fingerprint = (string)($book[(string)$v] ?? '');
            if ($fingerprint === '') {
                continue;
            }
            $pos = mb_strpos($haystack, $fingerprint, $searchFrom);
            if ($pos === false) {
                // Kürzeren Anfang versuchen: Predigten kürzen Verse gelegentlich.
                $short = mb_substr($fingerprint, 0, 18);
                $pos = mb_strlen($short) >= 12 ? mb_strpos($haystack, $short, $searchFrom) : false;
            }
            if ($pos === false) {
                continue;
            }
            $found[] = ['verse' => $v, 'offset' => $map[$pos] ?? 0];
            $searchFrom = $pos + 1;
        }
        return $found;
    }

    /** @return array{translation: string, books: array<string, array<string, array<string, string>>>} */
    private static function load(string $translation): array
    {
        static $cache = [];
        if (isset($cache[$translation])) {
            return $cache[$translation];
        }
        $path = self::indexPath($translation);
        $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        $cache[$translation] = is_array($data) ? $data : ['translation' => $translation, 'books' => []];
        return $cache[$translation];
    }

    /**
     * Baut das Verzeichnis aus einer DRM-freien EPUB-Bibel, seit 4.29.0 mit Volltext.
     * Erwartet je Buch eine Datei `<code>.xhtml` (zuerst `OPS/`, sonst irgendwo im Archiv)
     * mit Versmarken `<span id="vref-<kap>-<vers>">`.
     *
     * @return array{books: int, verses: int, path: string}
     */
    public static function buildFromEpub(string $epubPath, string $translation = 'lu17', string $name = ''): array
    {
        $translation = self::cleanCode($translation);
        if ($translation === '') {
            throw new RuntimeException('Ungültiges Kürzel (nur a-z und 0-9).');
        }
        if (!is_file($epubPath)) {
            throw new RuntimeException('EPUB nicht gefunden: ' . $epubPath);
        }
        $zip = new ZipArchive();
        if ($zip->open($epubPath) !== true) {
            throw new RuntimeException('EPUB liess sich nicht öffnen.');
        }
        if ($zip->locateName('META-INF/encryption.xml') !== false) {
            $zip->close();
            throw new RuntimeException('Die Datei ist kopiergeschützt; ein Kopierschutz wird nicht umgangen.');
        }

        // Buchdateien auch ausserhalb von OPS/ finden (andere EPUB-Werkzeuge nehmen OEBPS/ oder Text/).
        $byBase = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string)$zip->getNameIndex($i);
            if (preg_match('~(?:^|/)([a-z0-9]{3})\.x?html?$~i', $entry, $em)) {
                $byBase[strtolower($em[1])] ??= $entry;
            }
        }

        $books = [];
        $texts = [];
        $verseCount = 0;
        foreach (array_keys(self::BOOKS) as $code) {
            $raw = $zip->getFromName('OPS/' . $code . '.xhtml');
            if ($raw === false && isset($byBase[$code])) {
                $raw = $zip->getFromName($byBase[$code]);
            }
            if ($raw === false) {
                continue;
            }
            [$chapters, $chapterTexts] = self::versesFromBook($raw);
            if ($chapters === []) {
                continue;
            }
            $books[$code] = $chapters;
            $texts[$code] = $chapterTexts;
            foreach ($chapterTexts as $verses) {
                $verseCount += count($verses);
            }
        }
        $zip->close();
        if ($books === [] || $verseCount === 0) {
            throw new RuntimeException('In der EPUB wurden keine Verse gefunden (erwartet: je Buch eine Datei wie OPS/jhn.xhtml mit Versmarken vref-Kapitel-Vers).');
        }

        $path = self::indexPath($translation);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Verzeichnisordner liess sich nicht anlegen: ' . $dir);
        }
        $name = trim($name) !== '' ? mb_substr(trim($name), 0, 80) : strtoupper($translation);
        $files = [
            $path => ['translation' => $translation, 'books' => $books],
            self::textPath($translation) => ['translation' => $translation, 'name' => $name, 'books' => $texts],
            self::metaPath($translation) => ['translation' => $translation, 'name' => $name, 'books' => count($books),
                'verses' => $verseCount, 'built' => date('c')],
        ];
        foreach ($files as $file => $content) {
            $json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $tmp = $file . '.tmp';
            if ($json === false || file_put_contents($tmp, $json) === false || !@rename($tmp, $file)) {
                @unlink($tmp);
                throw new RuntimeException('Verzeichnis liess sich nicht schreiben.');
            }
        }

        return ['books' => count($books), 'verses' => $verseCount, 'path' => $path];
    }

    /**
     * Erkennungsanfänge und Volltext eines Buchs.
     *
     * @return array{0: array<string, array<string, string>>, 1: array<string, array<string, string>>}
     */
    private static function versesFromBook(string $xhtml): array
    {
        // Fussnotenzeichen und Fussnoten weg, sonst stünden ihre Nummern bzw. Texte im Verstext.
        $xhtml = preg_replace('/<a[^>]*epub:type="noteref"[^>]*>.*?<\/a>/su', '', $xhtml) ?? $xhtml;
        $xhtml = preg_replace('/<aside\b.*?<\/aside>/su', '', $xhtml) ?? $xhtml;
        // Überschriften zwischen Versen gehören nicht in den Verstext.
        $xhtml = preg_replace('/<h([1-6])\b[^>]*>.*?<\/h\1>/su', '', $xhtml) ?? $xhtml;
        if (!preg_match_all('/<span id="vref-(\d+)-(\d+)"[^>]*>.*?<\/span>/su', $xhtml, $m, PREG_OFFSET_CAPTURE)) {
            return [[], []];
        }
        // Fussnotenblock am Ende des Buchs (nach dem letzten Vers) abschneiden.
        $count = count($m[0]);
        $lastEnd = $m[0][$count - 1][1] + strlen($m[0][$count - 1][0]);
        if (preg_match('/<\w+\b[^>]*epub:type="[^"]*\b(?:footnotes?|endnotes?|rearnotes?)\b[^"]*"/su', $xhtml, $fm, PREG_OFFSET_CAPTURE, $lastEnd)) {
            $xhtml = substr($xhtml, 0, $fm[0][1]);
        }

        $finger = [];
        $text = [];
        for ($i = 0; $i < $count; $i++) {
            $start = $m[0][$i][1] + strlen($m[0][$i][0]);
            $end = ($i + 1 < $count) ? $m[0][$i + 1][1] : strlen($xhtml);
            $chunk = substr($xhtml, $start, max(0, $end - $start));
            // Zeilen- und Absatzgrenzen als Leerschlag, damit Wörter nicht zusammenkleben.
            $chunk = preg_replace('/<(?:br|\/p|\/div|\/li|\/blockquote|\/tr|\/td)\b[^>]*>/i', ' ', $chunk) ?? $chunk;
            $plain = html_entity_decode(strip_tags($chunk), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plain = trim(preg_replace('/[\s\x{00A0}\x{2000}-\x{200B}\x{202F}]+/u', ' ', $plain) ?? $plain);
            [$normalized] = self::normalize($plain);
            if ($normalized === '') {
                continue;
            }
            $kap = $m[1][$i][0];
            $vers = $m[2][$i][0];
            $finger[$kap][$vers] = mb_substr($normalized, 0, self::FINGERPRINT_LENGTH);
            $text[$kap][$vers] = $plain;
        }
        return [$finger, $text];
    }
}
