<?php
/**
 * Importiert eine .pptx-Datei (PowerPoint, öffnet auch aus LibreOffice Impress exportierte
 * PPTX-Dateien) in unser Folien-Objektmodell.
 *
 * WICHTIG - realistische Grenzen: PPTX-Dateien aus der freien Wildbahn sind sehr
 * unterschiedlich aufgebaut. Diese Klasse deckt die häufigsten Fälle ab (Rechtecke, Ellipsen,
 * einfache Formen, Text, Bilder, Verbindungslinien, gruppierte Objekte) - und überspringt
 * NICHT unterstützte Elemente statt beim ersten Problem komplett abzubrechen. Jedes
 * übersprungene/angenäherte Element landet als Warnung in $warnings, die dem Nutzer nach
 * dem Import angezeigt wird.
 *
 * Bekannte, bewusste Lücken:
 * - Tabellen, Diagramme, SmartArt: werden übersprungen (kein Gegenstück in unserem Modell).
 * - Theme-Farben (schemeClr) werden über clrMap und Theme der Quelldatei aufgelöst (4.16.1), aber ohne
 *   Abwandlungen wie lumMod/lumOff/tint/shade - Farbton kann abweichen.
 * - Text (4.16.1): Grösse, Farbe, fett/kursiv/unterstrichen je Lauf als Auszeichnung, mit Vererbung aus
 *   lstStyle, Layout-/Master-Platzhalter und txStyles/defaultTextStyle, normAutofit (fontScale/lnSpcReduction).
 *   Je Textobjekt nur EINE Schrift, Ausrichtung und EIN Zeilenabstand (vom Absatz mit den meisten Zeichen);
 *   Einzüge und Aufzählungsebenen gehen verloren (Aufzählung → «- »). Absatzabstände (spcBef/spcAft) ab 4.17.1 als leere Zeile.
 * - Linien (4.17.1): a:ln an Formen, Bildern und Verbindungen (auch lnRef/Theme) mit Breite, Farbe, Deckkraft; Strichart,
 *   Linienenden und abgerundete Ecken nicht (SF zeichnet durchgezogen, eckig).
 * - Video/Audio-Objekte in der PPTX werden übersprungen.
 * - Animationen/Übergänge werden nicht importiert.
 */
class PptxImporter
{
    private const EMU_PER_PX = 9525;

    /*
     * 4.16.1 (Urs 29.11. «Importfehler», Canva «Programm - Erwachsene»): Textformat-Kontext der gerade gelesenen Folie
     * für die PowerPoint-Vererbung Lauf → Formvorlage (lstStyle) → Layout-/Master-Platzhalter → Master txStyles /
     * defaultTextStyle der Präsentation, dazu Theme-Farben/-Schriften und die Farbzuordnung (clrMap) des Masters.
     */
    private static ?DOMDocument $presDom = null;
    private static ?DOMDocument $layoutDom = null;
    private static ?DOMDocument $masterDom = null;
    /** @var array<string,string> dk1/lt1/accent1… → RRGGBB */
    private static array $themeColors = [];
    /** @var array<string,string> major/minor → Schriftname */
    private static array $themeFonts = [];
    /** @var array<string,string> tx1/bg1/… → dk1/lt1/… */
    private static array $clrMap = [];
    /** @var DOMElement[] 4.17.1: Linienstile des Themes (fmtScheme/lnStyleLst), lnRef idx 1… → Eintrag idx-1 */
    private static array $themeLinien = [];
    /** @var array<string,DOMDocument> geladene Teile je Pfad (Layouts/Master/Theme werden von vielen Folien geteilt) */
    private static array $teilCache = [];

    private const SCHEME_COLOR_FALLBACK = [
        'dk1' => '000000', 'tx1' => '000000', 'lt1' => 'FFFFFF', 'bg1' => 'FFFFFF',
        'dk2' => '1F1F1F', 'tx2' => '1F1F1F', 'lt2' => 'EEEEEE', 'bg2' => 'EEEEEE',
        'accent1' => '3A6C8D', 'accent2' => '87B42B', 'accent3' => 'E0A030',
        'accent4' => 'C05050', 'accent5' => '7050A0', 'accent6' => '509090',
        'hlink' => '3A6C8D', 'folHlink' => '87B42B',
    ];

    /** @return array{slides: array, width: int, height: int, warnings: string[]} */
    public static function import(string $filePath, string $presentationId): array
    {
        $warnings = [];
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException(t('import.pptx_open_failed'));
        }

        $presXmlRaw = self::zipRead($zip, 'ppt/presentation.xml');
        if ($presXmlRaw === false) {
            $zip->close();
            throw new RuntimeException(t('import.pptx_invalid'));
        }
        $presDom = self::loadXml($presXmlRaw);
        self::$presDom = $presDom;
        self::$teilCache = [];

        $width = 1920;
        $height = 1080;
        $sldSzList = $presDom->getElementsByTagName('sldSz');
        if ($sldSzList->length > 0) {
            $sldSz = $sldSzList->item(0);
            $width = max(100, (int)round(((int)$sldSz->getAttribute('cx')) / self::EMU_PER_PX));
            $height = max(100, (int)round(((int)$sldSz->getAttribute('cy')) / self::EMU_PER_PX));
        }

        // Reihenfolge der Folien über presentation.xml.rels auflösen
        $relMap = self::readRels($zip, 'ppt/_rels/presentation.xml.rels');
        $slideFiles = [];
        foreach ($presDom->getElementsByTagName('sldId') as $sldId) {
            $rId = $sldId->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            if (isset($relMap[$rId])) {
                $slideFiles[] = 'ppt/' . ltrim($relMap[$rId], '/');
            }
        }
        if (empty($slideFiles)) {
            for ($i = 1; $zip->locateName('ppt/slides/slide' . $i . '.xml') !== false; $i++) {
                $slideFiles[] = 'ppt/slides/slide' . $i . '.xml';
            }
        }
        if (empty($slideFiles)) {
            $zip->close();
            throw new RuntimeException(t('import.pptx_no_slides'));
        }

        $mediaIndex = 1;
        $slides = [];
        foreach ($slideFiles as $idx => $slidePath) {
            $slideNum = $idx + 1;
            try {
                $slides[] = self::parseSlide($zip, $slidePath, $width, $height, $presentationId, $mediaIndex, $warnings, $slideNum);
            } catch (Throwable $e) {
                $warnings[] = t('import.pptx_slide_failed', ['n' => $slideNum, 'error' => $e->getMessage()]);
                $slides[] = ['id' => 'slide' . bin2hex(random_bytes(4)), 'background' => null, 'objects' => [], 'notes' => '', 'transition' => 'slide', 'autoAdvance' => 0];
            }
        }
        $zip->close();

        return ['slides' => $slides, 'width' => $width, 'height' => $height, 'warnings' => $warnings];
    }

    /** @var int|null 4.33.1: verbleibende gelesene Bytes (nur während vorlage(); null = unbegrenzt wie beim normalen Import) */
    private static ?int $leseRest = null;
    /** @var int|null 4.33.1: verbleibende Bytes Medien, die in assets/ landen dürfen (nur während vorlage()) */
    private static ?int $medienRest = null;
    private const VORLAGE_MAX_MEDIEN = 104857600;   // 100 MB je Vorlage
    private const VORLAGE_MAX_KANTE = 12000;
    private const VORLAGE_MAX_PIXEL = 100000000;

    /**
     * Teil lesen. Während vorlage() zählen die tatsächlich gelesenen Bytes (nicht die Angabe im ZIP-Verzeichnis): je Teil
     * höchstens VORLAGE_MAX_PART (XML/rels VORLAGE_MAX_XML), insgesamt VORLAGE_MAX_TOTAL; Überschreitung → Ausnahme.
     * @return string|false
     */
    private static function zipRead(ZipArchive $zip, string $name)
    {
        if (self::$leseRest === null) {
            return $zip->getFromName($name);
        }
        $cap = preg_match('/\.(xml|rels)$/i', $name) === 1 ? self::VORLAGE_MAX_XML : self::VORLAGE_MAX_PART;
        $data = $zip->getFromName($name, min($cap, self::$leseRest) + 1);
        if ($data === false) {
            return false;
        }
        if (strlen($data) > $cap || strlen($data) > self::$leseRest) {
            throw new RuntimeException('zip_part_too_large');
        }
        self::$leseRest -= strlen($data);
        return $data;
    }

    /** Grenzen für Vorlagen aus fremden Aufrufen (Zip-Bomben): Einträge, einzelne Teile, Summe entpackt, Verhältnis. */
    public const VORLAGE_MAX_ENTRIES = 4000;
    public const VORLAGE_MAX_PART = 52428800;      // 50 MB je Teil entpackt
    public const VORLAGE_MAX_XML = 5242880;        // 5 MB je XML-/rels-Teil
    public const VORLAGE_MAX_TOTAL = 314572800;    // 300 MB Summe entpackt
    public const VORLAGE_MAX_LAYOUTS = 100;

    /**
     * ZIP vorab prüfen, ohne etwas zu entpacken (Zip-Bombe, Pfad-Tricks). Liest nur das Verzeichnis.
     * @return string '' = in Ordnung, sonst Fehlercode (zip_invalid | zip_too_many | zip_part_too_large | zip_too_large | zip_ratio | zip_path)
     */
    public static function pruefeZip(string $filePath, int $maxPart = self::VORLAGE_MAX_PART, int $maxTotal = self::VORLAGE_MAX_TOTAL, int $maxEntries = self::VORLAGE_MAX_ENTRIES): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return 'zip_invalid';
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $maxEntries) {
                return $zip->numFiles < 1 ? 'zip_invalid' : 'zip_too_many';
            }
            $sum = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                if (!is_array($st)) {
                    return 'zip_invalid';
                }
                $n = (string)$st['name'];
                if ($n === '' || $n[0] === '/' || str_contains($n, '\\') || str_contains($n, "\0") || preg_match('#(^|/)\.\.(/|$)#', $n) === 1) {
                    return 'zip_path';
                }
                $size = (int)$st['size'];
                $comp = max(1, (int)$st['comp_size']);
                $isXml = preg_match('/\.(xml|rels)$/i', $n) === 1;
                if ($size > $maxPart || ($isXml && $size > self::VORLAGE_MAX_XML)) {
                    return 'zip_part_too_large';
                }
                if ($size > 1048576 && $size / $comp > 200) {
                    return 'zip_ratio';
                }
                $sum += $size;
                if ($sum > $maxTotal) {
                    return 'zip_too_large';
                }
            }
        } finally {
            $zip->close();
        }
        return '';
    }

    /**
     * Vorlage (.pptx/.potx) lesen (4.33.0): die Layouts mit Namen (`p:cSld name`), je Layout Hintergrund (Layout → Master),
     * Zierobjekte ohne Platzhalter (Master, wenn das Layout sie zeigt, dann Layout) und die Lage/Schrift der Titel- und
     * Textplatzhalter. Folien der Datei werden nicht gelesen. Bilder (Hintergrund, Logos) landen in assets/ der Präsentation.
     * Geometrie und Schriftgrössen in px der Vorlage ($width × $height). Mit `$mitInhalt` = false nur Namen, Platzhalter und Themenfarben
     * (nichts wird in assets/ geschrieben); `$nur` = Layout-Namen (klein geschrieben), für die Hintergrund und Zierobjekte gelesen werden.
     *
     * @return array{slides:array,width:int,height:int,warnings:string[],layouts:list<array<string,mixed>>}
     */
    public static function vorlage(string $filePath, string $presentationId, bool $mitInhalt = true, ?array $nur = null): array
    {
        $warnings = [];
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException(t('import.pptx_open_failed'));
        }
        @set_time_limit(60);
        $ende = microtime(true) + 60;
        self::$leseRest = self::VORLAGE_MAX_TOTAL;
        self::$medienRest = self::VORLAGE_MAX_MEDIEN;
        try {
            $presXmlRaw = self::zipRead($zip, 'ppt/presentation.xml');
            if ($presXmlRaw === false) {
                throw new RuntimeException(t('import.pptx_invalid'));
            }
            self::$presDom = self::loadXml($presXmlRaw);
            self::$teilCache = [];
            $width = 1280;
            $height = 720;
            $sldSz = self::$presDom->getElementsByTagName('sldSz')->item(0);
            if ($sldSz) {
                $width = max(100, (int)round(((int)$sldSz->getAttribute('cx')) / self::EMU_PER_PX));
                $height = max(100, (int)round(((int)$sldSz->getAttribute('cy')) / self::EMU_PER_PX));
            }
            $pfade = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                if (preg_match('#^ppt/slideLayouts/slideLayout\d+\.xml$#', $n) === 1) {
                    $pfade[] = $n;
                }
            }
            natsort($pfade);
            $pfade = array_slice(array_values($pfade), 0, self::VORLAGE_MAX_LAYOUTS);
            if (!$pfade) {
                throw new RuntimeException(t('import.pptx_no_layouts'));
            }
            $mediaIndex = 1;
            $layouts = [];
            foreach ($pfade as $layPfad) {
                if (microtime(true) > $ende) {
                    throw new RuntimeException('zeitgrenze');
                }
                $layDom = self::teil($zip, $layPfad);
                if (!$layDom) {
                    continue;
                }
                $cSld = $layDom->getElementsByTagName('cSld')->item(0);
                $name = $cSld instanceof DOMElement ? trim($cSld->getAttribute('name')) : '';
                $name = $name !== '' ? mb_substr($name, 0, 100) : basename($layPfad, '.xml');
                self::ladeKontextAusLayout($zip, $layPfad);
                $L = ['name' => $name, 'background' => null, 'objects' => [], 'title' => null, 'body' => null,
                    'titleStil' => [], 'bodyStil' => [], 'bg' => 'FFFFFF', 'fg' => '000000', 'accent' => '3A6C8D'];
                $L['bg'] = self::$themeColors[self::$clrMap['bg1'] ?? 'lt1'] ?? 'FFFFFF';
                $L['fg'] = self::$themeColors[self::$clrMap['tx1'] ?? 'dk1'] ?? '000000';
                $L['accent'] = self::$themeColors['accent1'] ?? '3A6C8D';
                foreach (['title', 'body'] as $k) {
                    foreach ($layDom->getElementsByTagName('sp') as $sp) {
                        $ph = self::phOf($sp);
                        if (!$ph || self::phGruppe($ph['type']) !== $k) {
                            continue;
                        }
                        $xfrm = self::xfrmOf($sp);
                        if (!$xfrm) {
                            foreach (self::phVorlagen($ph) as $v) {
                                if ($xfrm = self::xfrmOf($v)) { break; }
                            }
                        }
                        if ($xfrm) {
                            [$x, $y, $w, $h] = self::resolveGeometry($xfrm, 0, 0, 1, 1);
                            $L[$k] = ['x' => (int)round($x), 'y' => (int)round($y), 'w' => (int)round($w), 'h' => (int)round($h)];
                            $L[$k . 'Stil'] = self::phStil($ph);
                        }
                        break;
                    }
                }
                $L['bodies'] = [];   // alle Textplatzhalter in Lesereihenfolge (4.35.1)
                foreach ($layDom->getElementsByTagName('sp') as $sp) {
                    $ph = self::phOf($sp);
                    if (!$ph || self::phGruppe($ph['type']) !== 'body') {
                        continue;
                    }
                    $xfrm = self::xfrmOf($sp);
                    if (!$xfrm) {
                        foreach (self::phVorlagen($ph) as $v) {
                            if ($xfrm = self::xfrmOf($v)) { break; }
                        }
                    }
                    if ($xfrm) {
                        [$x, $y, $w, $h] = self::resolveGeometry($xfrm, 0, 0, 1, 1);
                        $L['bodies'][] = ['x' => (int)round($x), 'y' => (int)round($y), 'w' => (int)round($w), 'h' => (int)round($h)];
                    }
                }
                $L['bodies'] = array_slice(LayoutSet::sortReadingOrder($L['bodies']), 0, 10);
                if (!$mitInhalt || ($nur !== null && !in_array(mb_strtolower($name), $nur, true))) {
                    $layouts[] = $L;
                    continue;
                }
                $layRels = self::readRels($zip, self::slideRelsPath($layPfad));
                $layDir = dirname($layPfad);
                $masPfad = '';
                $ziel = self::relZielNachTyp($zip, self::slideRelsPath($layPfad), '/slideMaster');
                if ($ziel !== '') {
                    $masPfad = self::resolvePath($layDir, $ziel);
                }
                $L['background'] = self::parseBackground($layDom, $zip, $layRels, $layDir, $presentationId, $mediaIndex, $warnings);
                if ($L['background'] === null && $masPfad !== '' && self::$masterDom) {
                    $L['background'] = self::parseBackground(self::$masterDom, $zip, self::readRels($zip, self::slideRelsPath($masPfad)), dirname($masPfad), $presentationId, $mediaIndex, $warnings);
                }
                $teile = [];
                if ($masPfad !== '' && self::$masterDom && $layDom->documentElement && $layDom->documentElement->getAttribute('showMasterSp') !== '0') {
                    $teile[] = [self::$masterDom, self::readRels($zip, self::slideRelsPath($masPfad)), dirname($masPfad)];
                }
                $teile[] = [$layDom, $layRels, $layDir];
                foreach ($teile as [$dom, $rels, $dir]) {
                    $baum = $dom->getElementsByTagName('spTree')->item(0);
                    if (!$baum) {
                        continue;
                    }
                    $kopie = $baum->cloneNode(true);
                    $phs = [];
                    foreach ((new DOMXPath($dom))->query('.//*[local-name()="ph"]', $kopie) ?: [] as $ph) {
                        $phs[] = $ph;
                    }
                    foreach ($phs as $ph) {
                        $form = $ph->parentNode?->parentNode?->parentNode;   // ph → nvPr → nvSpPr/nvPicPr → sp/pic
                        $form?->parentNode?->removeChild($form);
                    }
                    self::walkShapes($kopie, 0, 0, 1, 1, $zip, $rels, $dir, $presentationId, $mediaIndex, $L['objects'], $warnings, 0);
                }
                $layouts[] = $L;
            }
            return ['slides' => [], 'width' => $width, 'height' => $height, 'warnings' => array_slice($warnings, 0, 30), 'layouts' => $layouts];
        } finally {
            $zip->close();
            self::$teilCache = [];
            self::$presDom = self::$layoutDom = self::$masterDom = null;
            self::$leseRest = self::$medienRest = null;
        }
    }

    /** Grundstil (Ebene 1) eines Platzhalters aus Layout/Master: sz (px), b, i, c (RRGGBB), f (Schrift). */
    private static function phStil(array $ph): array
    {
        $kette = self::stilKette((new DOMDocument())->createElement('x'), $ph, self::phVorlagen($ph));
        $defs = [];
        foreach ($kette as $k) {
            if (($e = self::kind($k, 'lvl1pPr')) && ($d = self::kind($e, 'defRPr'))) {
                $defs[] = $d;
            }
        }
        return self::laufStil(null, $defs, 1.0);
    }

    private static function loadXml(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        // Sicherheit (Controller X1, 29.11.): keine Entitäten ersetzen, kein Netz, Teile mit DOCTYPE gar nicht laden (XXE/SSRF).
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return $dom;
        }
        $prev = libxml_use_internal_errors(true);
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        return $dom;
    }

    /** @return array<string,string> rId => Target */
    private static function readRels(ZipArchive $zip, string $relsPath): array
    {
        $raw = self::zipRead($zip, $relsPath);
        if ($raw === false) return [];
        $dom = self::loadXml($raw);
        $map = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            $map[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
        }
        return $map;
    }

    /** Ziel der ersten Beziehung, deren Type auf `$typEnde` endet ('' = keine). */
    private static function relZielNachTyp(ZipArchive $zip, string $relsPath, string $typEnde): string
    {
        $raw = self::zipRead($zip, $relsPath);
        if ($raw === false) return '';
        foreach (self::loadXml($raw)->getElementsByTagName('Relationship') as $rel) {
            if (str_ends_with($rel->getAttribute('Type'), $typEnde) && $rel->getAttribute('TargetMode') !== 'External') {
                return $rel->getAttribute('Target');
            }
        }
        return '';
    }

    private static function slideRelsPath(string $slidePath): string
    {
        $dir = dirname($slidePath);
        $base = basename($slidePath);
        return $dir . '/_rels/' . $base . '.rels';
    }

    private static function parseSlide(ZipArchive $zip, string $slidePath, int $slideWidth, int $slideHeight, string $presentationId, int &$mediaIndex, array &$warnings, int $slideNum): array
    {
        $raw = self::zipRead($zip, $slidePath);
        if ($raw === false) {
            throw new RuntimeException(t('import.pptx_missing_part', ['part' => $slidePath]));
        }
        $dom = self::loadXml($raw);
        $rels = self::readRels($zip, self::slideRelsPath($slidePath));
        $slideDir = dirname($slidePath);
        self::ladeTextKontext($zip, $slidePath);

        $background = self::parseBackground($dom, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $warnings);
        // 4.3.1 (Urs 29.11.: «Beim Import fehlen die Hintergrundbilder»): Hat die Folie keinen eigenen Hintergrund, gilt der des Layouts,
        // sonst der des Masters (PowerPoint-Vererbung; Canva legt ihn oft dort ab).
        $teil = $slidePath;
        foreach (['/slideLayout', '/slideMaster'] as $typ) {
            if ($background !== null) {
                break;
            }
            $ziel = self::relZielNachTyp($zip, self::slideRelsPath($teil), $typ);
            if ($ziel === '') {
                break;
            }
            $teil = self::resolvePath(dirname($teil), $ziel);
            $rawTeil = self::zipRead($zip, $teil);
            if ($rawTeil === false) {
                break;
            }
            $background = self::parseBackground(self::loadXml($rawTeil), $zip, self::readRels($zip, self::slideRelsPath($teil)), dirname($teil), $presentationId, $mediaIndex, $warnings);
        }

        $spTreeList = $dom->getElementsByTagName('spTree');
        $objects = [];
        if ($spTreeList->length > 0) {
            self::walkShapes($spTreeList->item(0), 0, 0, 1, 1, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
        }

        return [
            'id' => 'slide' . bin2hex(random_bytes(4)),
            'background' => $background,
            'objects' => $objects,
            'notes' => '',
            'transition' => 'slide',
            'autoAdvance' => 0,
        ];
    }

    private static function parseBackground(DOMDocument $dom, ZipArchive $zip, array $rels, string $slideDir, string $presentationId, int &$mediaIndex, array &$warnings): ?array
    {
        $bgList = $dom->getElementsByTagName('bg');
        if ($bgList->length === 0) return null;
        $bgPr = null;
        foreach ($bgList->item(0)->childNodes as $child) {
            if (($child->localName ?? '') === 'bgPr') { $bgPr = $child; break; }
        }
        if (!$bgPr) return null;

        foreach ($bgPr->childNodes as $node) {
            $local = $node->localName ?? '';
            if ($local === 'solidFill') {
                return ['type' => 'color', 'value' => '#' . self::resolveColor($node)];
            }
            if ($local === 'gradFill') {
                [$c1, $c2] = self::resolveGradientColors($node);
                return ['type' => 'gradient', 'value' => 'linear-gradient(90deg, #' . $c1 . ', #' . $c2 . ')'];
            }
            if ($local === 'blipFill') {
                $blip = $node->getElementsByTagName('blip')->item(0);
                if ($blip) {
                    $rId = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                    $url = self::importMedia($zip, $rels, $rId, $slideDir, $presentationId, $mediaIndex, $warnings);
                    if ($url) return ['type' => 'image', 'value' => $url];
                }
            }
        }
        return null;
    }

    private static function resolveColor(DOMNode $fillNode): string
    {
        foreach ($fillNode->childNodes as $c) {
            if ($c->localName === 'srgbClr') {
                $val = $c->getAttribute('val');
                if (preg_match('/^[0-9a-fA-F]{6}$/', $val)) return strtoupper($val);
            }
            if ($c->localName === 'schemeClr') {
                // 4.16.1: über die clrMap des Masters (tx1 → dk1 …) in die Theme-Farben, erst dann die feste Ersatzpalette
                $val = $c->getAttribute('val');
                $ziel = self::$clrMap[$val] ?? $val;
                return self::$themeColors[$ziel] ?? self::$themeColors[$val] ?? self::SCHEME_COLOR_FALLBACK[$val] ?? self::SCHEME_COLOR_FALLBACK[$ziel] ?? '888888';
            }
            if ($c->localName === 'sysClr') {
                $val = $c->getAttribute('lastClr');
                if (preg_match('/^[0-9a-fA-F]{6}$/', $val)) return strtoupper($val);
            }
        }
        return '888888';
    }

    /** 4.16.1: Deckkraft 0–100 aus a:alpha der ersten Farbe in einem Füll-/Farbknoten (ohne Angabe 100). */
    private static function resolveAlpha(DOMNode $fillNode): int
    {
        foreach ($fillNode->childNodes as $c) {
            if (in_array($c->localName ?? '', ['srgbClr', 'schemeClr', 'sysClr', 'prstClr', 'scrgbClr', 'hslClr'], true)) {
                foreach ($c->childNodes as $m) {
                    if (($m->localName ?? '') === 'alpha' && $m instanceof DOMElement) {
                        return (int)max(0, min(100, round(((int)$m->getAttribute('val')) / 1000)));
                    }
                }
                return 100;
            }
        }
        return 100;
    }

    /**
     * 4.16.1: Verlauf mit allen Farbpunkten samt Deckkraft (gradStops) und Winkel. OOXML a:lin ang: 0 = nach rechts, im Uhrzeigersinn
     * in 1/60000 Grad; CSS linear-gradient: 90deg = nach rechts → CSS = OOXML + 90. Pfad-Verläufe (a:path) bleiben senkrecht (90).
     * @return array{stops: array<int,array{c:string,a:int,p:int}>, angle: float}
     */
    private static function resolveGradient(DOMNode $gradFill): array
    {
        $stops = [];
        foreach ($gradFill->getElementsByTagName('gs') as $gs) {
            $stops[] = ['c' => '#' . self::resolveColor($gs), 'a' => self::resolveAlpha($gs), 'p' => (int)max(0, min(100, round(((int)$gs->getAttribute('pos')) / 1000)))];
        }
        if (count($stops) < 2) {
            $stops = [['c' => '#3A6C8D', 'a' => 100, 'p' => 0], ['c' => '#87B42B', 'a' => 100, 'p' => 100]];
        }
        usort($stops, fn($x, $y) => $x['p'] <=> $y['p']);
        $angle = 90.0;
        foreach ($gradFill->childNodes as $c) {
            if (($c->localName ?? '') === 'lin' && $c instanceof DOMElement) {
                $angle = fmod(((int)$c->getAttribute('ang')) / 60000 + 90, 360);
            }
        }
        return ['stops' => array_slice($stops, 0, 12), 'angle' => round($angle, 1)];
    }

    private static function resolveGradientColors(DOMNode $gradFill): array
    {
        $colors = [];
        $gsLst = $gradFill->getElementsByTagName('gs');
        foreach ($gsLst as $gs) {
            $colors[] = self::resolveColor($gs);
        }
        if (count($colors) < 2) $colors = ['3A6C8D', '87B42B'];
        return [$colors[0], $colors[count($colors) - 1]];
    }

    private static function importMedia(ZipArchive $zip, array $rels, string $rId, string $slideDir, string $presentationId, int &$mediaIndex, array &$warnings): ?string
    {
        if ($rId === '' || !isset($rels[$rId])) return null;
        $target = $rels[$rId];
        $mediaPath = self::resolvePath($slideDir, $target);
        $data = self::zipRead($zip, $mediaPath);
        if ($data === false) {
            $warnings[] = t('import.pptx_media_missing', ['path' => $mediaPath]);
            return null;
        }
        static $schon = [];   // 4.5.2: dieselbe Datei (Canva: Hintergrund/Logo auf jeder Folie) nur einmal in assets/
        if (isset($schon[$presentationId . "\n" . $mediaPath])) {
            return $schon[$presentationId . "\n" . $mediaPath];
        }
        $ext = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION)) ?: 'png';
        if ($ext === 'jpe' || $ext === 'jfif') $ext = 'jpg';
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'], true)) {
            $warnings[] = t('import.pptx_unsupported_media', ['ext' => $ext]);
            return null;
        }
        if ($ext === 'svg') {
            // 4.9.1 (Controller V1): SVG wie beim Hochladen bereinigen (Skripte, Ereignisse, fremde Verweise), sonst weglassen
            $clean = SvgHelper::sanitize($data);
            if ($clean === null) {
                $warnings[] = t('import.pptx_unsupported_media', ['ext' => $ext]);
                return null;
            }
            $data = $clean;
        }
        if (self::$medienRest !== null) {   // Vorlage (4.33.1): Pixel- und Summengrenze wie bei Direktbildern des Hakens
            if ($ext !== 'svg') {
                $info = @getimagesizefromstring($data);
                if (!is_array($info) || $info[0] < 1 || $info[1] < 1 || $info[0] > self::VORLAGE_MAX_KANTE || $info[1] > self::VORLAGE_MAX_KANTE
                    || $info[0] * $info[1] > self::VORLAGE_MAX_PIXEL) {
                    $warnings[] = t('import.pptx_unsupported_media', ['ext' => $ext]);
                    return null;
                }
            }
            if (strlen($data) > self::$medienRest) {
                $warnings[] = t('import.pptx_unsupported_media', ['ext' => $ext]);
                return null;
            }
            self::$medienRest -= strlen($data);
        }
        $filename = 'pptx_img' . $mediaIndex . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $mediaIndex++;
        $assetsDir = Presentation::dir($presentationId) . '/assets';
        file_put_contents($assetsDir . '/' . $filename, $data);
        return $schon[$presentationId . "\n" . $mediaPath] = 'asset.php?id=' . urlencode($presentationId) . '&file=' . urlencode($filename);
    }

    private static function resolvePath(string $baseDir, string $target): string
    {
        if (str_starts_with($target, '/')) return ltrim($target, '/');
        $parts = explode('/', $baseDir . '/' . $target);
        $stack = [];
        foreach ($parts as $part) {
            if ($part === '.' || $part === '') continue;
            if ($part === '..') { array_pop($stack); continue; }
            $stack[] = $part;
        }
        return implode('/', $stack);
    }

    // ---------- Formen (rekursiv, damit Gruppen korrekt aufgelöst werden) ----------

    private static function walkShapes(DOMNode $spTree, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, ZipArchive $zip, array $rels, string $slideDir, string $presentationId, int &$mediaIndex, array &$objects, array &$warnings, int $slideNum): void
    {
        foreach ($spTree->childNodes as $node) {
            $local = $node->localName ?? '';
            if ($local === 'sp') {
                self::parseSpBild($node, $groupOffX, $groupOffY, $scaleX, $scaleY, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
                self::parseSp($node, $groupOffX, $groupOffY, $scaleX, $scaleY, $objects, $warnings, $slideNum);
            } elseif ($local === 'pic') {
                self::parsePic($node, $groupOffX, $groupOffY, $scaleX, $scaleY, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
            } elseif ($local === 'cxnSp') {
                self::parseCxnSp($node, $groupOffX, $groupOffY, $scaleX, $scaleY, $objects);
            } elseif ($local === 'grpSp') {
                self::parseGroup($node, $groupOffX, $groupOffY, $scaleX, $scaleY, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
            } elseif ($local === 'AlternateContent') {
                // 4.3.1: Canva/neuere PowerPoint verpacken Bilder und Formen in mc:AlternateContent — Fallback lesen, sonst die erste Wahl
                $teil = null;
                foreach ($node->childNodes as $c) {
                    if (($c->localName ?? '') === 'Fallback') { $teil = $c; break; }
                    if (($c->localName ?? '') === 'Choice' && $teil === null) { $teil = $c; }
                }
                if ($teil) {
                    self::walkShapes($teil, $groupOffX, $groupOffY, $scaleX, $scaleY, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
                }
            } elseif (in_array($local, ['graphicFrame', 'contentPart'], true)) {
                $warnings[] = t('import.pptx_unsupported_object', ['n' => $slideNum, 'type' => $local === 'graphicFrame' ? t('import.pptx_type_table_chart') : $local]);
            }
        }
    }

    private static function xfrmOf(DOMNode $node): ?DOMNode
    {
        foreach ($node->childNodes as $c) {
            if (($c->localName ?? '') === 'spPr' || ($c->localName ?? '') === 'grpSpPr') {
                foreach ($c->childNodes as $c2) {
                    if (($c2->localName ?? '') === 'xfrm') return $c2;
                }
            }
        }
        return null;
    }

    /** Berechnet die absolute Position/Grösse/Rotation eines Objekts unter Berücksichtigung eines evtl. übergeordneten Gruppen-Koordinatenraums. */
    private static function resolveGeometry(?DOMNode $xfrm, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY): array
    {
        $x = 0.0; $y = 0.0; $w = 100.0; $h = 100.0; $rot = 0.0;
        if ($xfrm) {
            $rot = ((int)$xfrm->getAttribute('rot')) / 60000;
            foreach ($xfrm->childNodes as $c) {
                if (($c->localName ?? '') === 'off') { $x = (float)$c->getAttribute('x'); $y = (float)$c->getAttribute('y'); }
                if (($c->localName ?? '') === 'ext') { $w = (float)$c->getAttribute('cx'); $h = (float)$c->getAttribute('cy'); }
            }
        }
        $px = $groupOffX + $x * $scaleX;
        $py = $groupOffY + $y * $scaleY;
        $pw = $w * $scaleX;
        $ph = $h * $scaleY;
        return [$px / self::EMU_PER_PX, $py / self::EMU_PER_PX, max(2, $pw / self::EMU_PER_PX), max(2, $ph / self::EMU_PER_PX), $rot];
    }

    private static function parseGroup(DOMNode $grpSp, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, ZipArchive $zip, array $rels, string $slideDir, string $presentationId, int &$mediaIndex, array &$objects, array &$warnings, int $slideNum): void
    {
        $grpSpPr = null;
        foreach ($grpSp->childNodes as $c) { if (($c->localName ?? '') === 'grpSpPr') { $grpSpPr = $c; break; } }
        $xfrm = null;
        if ($grpSpPr) {
            foreach ($grpSpPr->childNodes as $c) { if (($c->localName ?? '') === 'xfrm') { $xfrm = $c; break; } }
        }
        $offX = 0.0; $offY = 0.0; $extCx = 1.0; $extCy = 1.0; $chOffX = 0.0; $chOffY = 0.0; $chExtCx = 1.0; $chExtCy = 1.0;
        if ($xfrm) {
            foreach ($xfrm->childNodes as $c) {
                $ln = $c->localName ?? '';
                if ($ln === 'off') { $offX = (float)$c->getAttribute('x'); $offY = (float)$c->getAttribute('y'); }
                if ($ln === 'ext') { $extCx = (float)$c->getAttribute('cx'); $extCy = (float)$c->getAttribute('cy'); }
                if ($ln === 'chOff') { $chOffX = (float)$c->getAttribute('x'); $chOffY = (float)$c->getAttribute('y'); }
                if ($ln === 'chExt') { $chExtCx = (float)$c->getAttribute('cx'); $chExtCy = (float)$c->getAttribute('cy'); }
            }
        }
        $childScaleX = $chExtCx != 0 ? ($extCx / $chExtCx) : 1.0;
        $childScaleY = $chExtCy != 0 ? ($extCy / $chExtCy) : 1.0;
        $newGroupOffX = $groupOffX + $offX * $scaleX - $chOffX * $childScaleX * $scaleX;
        $newGroupOffY = $groupOffY + $offY * $scaleY - $chOffY * $childScaleY * $scaleY;
        self::walkShapes($grpSp, $newGroupOffX, $newGroupOffY, $scaleX * $childScaleX, $scaleY * $childScaleY, $zip, $rels, $slideDir, $presentationId, $mediaIndex, $objects, $warnings, $slideNum);
    }

    private static function parseCxnSp(DOMNode $cxnSp, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, array &$objects): void
    {
        [$x, $y, $w, $h, $rot] = self::resolveGeometry(self::xfrmOf($cxnSp), $groupOffX, $groupOffY, $scaleX, $scaleY);
        // 4.17.1: Linie über linieVon (auch lnRef/Theme, Breite in Folienpixeln statt Punkten); ohne Angabe wie bisher weiss, 3 px
        $linie = self::linieVon($cxnSp, $scaleX, $scaleY) ?? ['stroke' => '#ffffff', 'strokeWidth' => 3];
        $objects[] = [
            'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'shape', 'shapeType' => 'line',
            'x' => round($x), 'y' => round($y), 'w' => round($w), 'h' => round($h), 'rotation' => round($rot, 1), 'opacity' => 1,
        ] + $linie;
    }

    private static function parsePic(DOMNode $pic, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, ZipArchive $zip, array $rels, string $slideDir, string $presentationId, int &$mediaIndex, array &$objects, array &$warnings, int $slideNum): void
    {
        $blip = $pic->getElementsByTagName('blip')->item(0);
        if (!$blip) return;
        $rId = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
        $url = self::importMedia($zip, $rels, $rId, $slideDir, $presentationId, $mediaIndex, $warnings);
        if (!$url) {
            $warnings[] = t('import.pptx_image_failed', ['n' => $slideNum]);
            return;
        }
        [$x, $y, $w, $h, $rot] = self::resolveGeometry(self::xfrmOf($pic), $groupOffX, $groupOffY, $scaleX, $scaleY);
        $objects[] = [
            'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'image',
            'x' => round($x), 'y' => round($y), 'w' => round($w), 'h' => round($h), 'rotation' => round($rot, 1), 'opacity' => 1,
            'src' => $url,
        ] + self::spiegelVon(self::xfrmOf($pic)) + (self::linieVon($pic, $scaleX, $scaleY) ?? []);   // 4.17.1: Bildrahmen (spPr/a:ln)
    }

    /** 4.3.1: Form mit Bildfüllung (spPr/blipFill, z. B. Canva-Bildrahmen und Hintergrundbilder) als Bild-Objekt unter die Form legen. */
    private static function parseSpBild(DOMNode $sp, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, ZipArchive $zip, array $rels, string $slideDir, string $presentationId, int &$mediaIndex, array &$objects, array &$warnings, int $slideNum): void
    {
        $blip = null;
        foreach ($sp->childNodes as $c) {
            if (($c->localName ?? '') !== 'spPr') continue;
            foreach ($c->childNodes as $c2) {
                if (($c2->localName ?? '') === 'blipFill') {
                    $blip = $c2->getElementsByTagName('blip')->item(0);
                }
            }
        }
        if (!$blip) return;
        // 4.5.2: Deckkraft (a:alphaModFix amt in 1/1000 %); Canva legt unsichtbare Bilder (amt=0) hinter Texteffekte — weglassen
        $opacity = 1.0;
        $amf = $blip->getElementsByTagName('alphaModFix')->item(0);
        if ($amf instanceof DOMElement && $amf->getAttribute('amt') !== '') {
            $opacity = max(0.0, min(1.0, (int)$amf->getAttribute('amt') / 100000));
        }
        if ($opacity <= 0.01) return;
        $rId = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
        $url = self::importMedia($zip, $rels, $rId, $slideDir, $presentationId, $mediaIndex, $warnings);
        if (!$url) {
            $warnings[] = t('import.pptx_image_failed', ['n' => $slideNum]);
            return;
        }
        [$x, $y, $w, $h, $rot] = self::resolveGeometry(self::xfrmOf($sp), $groupOffX, $groupOffY, $scaleX, $scaleY);
        $objects[] = [
            'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'image',
            'x' => round($x), 'y' => round($y), 'w' => round($w), 'h' => round($h), 'rotation' => round($rot, 1), 'opacity' => round($opacity, 2),
            'src' => $url,
        ] + self::spiegelVon(self::xfrmOf($sp)) + (self::linieVon($sp, $scaleX, $scaleY) ?? []);   // 4.17.1: Linie der Form als Rahmen des Bildes
    }

    /** 4.20.0: Spiegeln eines Bildes aus a:xfrm flipH/flipV («1» bzw. «true») als spiegelH/spiegelV. Gruppen-Spiegelung nicht. */
    private static function spiegelVon(?DOMNode $xfrm): array
    {
        $out = [];
        if ($xfrm instanceof DOMElement) {
            if (in_array($xfrm->getAttribute('flipH'), ['1', 'true'], true)) {
                $out['spiegelH'] = true;
            }
            if (in_array($xfrm->getAttribute('flipV'), ['1', 'true'], true)) {
                $out['spiegelV'] = true;
            }
        }
        return $out;
    }

    private static function PRESET_MAP(): array
    {
        return [
            'rect' => ['type' => 'rect'], 'roundRect' => ['type' => 'rect'], 'ellipse' => ['type' => 'ellipse'],
            'triangle' => ['shapeType' => 'triangle'],
            'star4' => ['shapeType' => 'star', 'starPoints' => 4], 'star5' => ['shapeType' => 'star', 'starPoints' => 5],
            'star6' => ['shapeType' => 'star', 'starPoints' => 6], 'star7' => ['shapeType' => 'star', 'starPoints' => 7],
            'star8' => ['shapeType' => 'star', 'starPoints' => 8], 'star10' => ['shapeType' => 'star', 'starPoints' => 10],
            'star12' => ['shapeType' => 'star', 'starPoints' => 12], 'star16' => ['shapeType' => 'star', 'starPoints' => 16],
            'star24' => ['shapeType' => 'star', 'starPoints' => 24], 'star32' => ['shapeType' => 'star', 'starPoints' => 32],
            'rightArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'right'], 'leftArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'left'],
            'upArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'up'], 'downArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'down'],
            'leftRightArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'double-h'], 'upDownArrow' => ['shapeType' => 'arrow', 'arrowStyle' => 'double-v'],
            'leftBracket' => ['shapeType' => 'bracket', 'bracketStyle' => 'round-left'], 'rightBracket' => ['shapeType' => 'bracket', 'bracketStyle' => 'round-right'],
            'leftBrace' => ['shapeType' => 'bracket', 'bracketStyle' => 'curly-left'], 'rightBrace' => ['shapeType' => 'bracket', 'bracketStyle' => 'curly-right'],
            'wedgeRectCallout' => ['shapeType' => 'speech-bubble', 'bubbleStyle' => 'rect-left'],
            'wedgeEllipseCallout' => ['shapeType' => 'speech-bubble', 'bubbleStyle' => 'oval'],
            'cloudCallout' => ['shapeType' => 'speech-bubble', 'bubbleStyle' => 'cloud'],
            'line' => ['shapeType' => 'line'],
        ];
    }

    private static function parseSp(DOMNode $sp, float $groupOffX, float $groupOffY, float $scaleX, float $scaleY, array &$objects, array &$warnings, int $slideNum): void
    {
        // 4.16.1: Platzhalter ohne eigene Lage erben sie vom Layout bzw. Master
        $ph = self::phOf($sp);
        $phSps = $ph ? self::phVorlagen($ph) : [];
        $xfrm = self::xfrmOf($sp);
        if (!$xfrm) {
            foreach ($phSps as $v) { $xfrm = self::xfrmOf($v); if ($xfrm) break; }
        }
        [$x, $y, $w, $h, $rot] = self::resolveGeometry($xfrm, $groupOffX, $groupOffY, $scaleX, $scaleY);

        // Textinhalt: Absätze mit Läufen samt geerbter Formatierung (4.16.1, vorher nur der erste Lauf für den ganzen Text)
        $txBody = self::kind($sp, 'txBody');
        $inhalt = $txBody ? self::leseAbsaetze($txBody, $ph, $phSps) : null;
        $hasVisibleText = $inhalt !== null;

        // Geometrie-Preset
        $geomList = [];
        foreach ($sp->childNodes as $c) { if (($c->localName ?? '') === 'spPr') { $geomList = $c->getElementsByTagName('prstGeom'); break; } }
        $prst = 'rect';
        if ($geomList instanceof DOMNodeList && $geomList->length > 0) {
            $prst = $geomList->item(0)->getAttribute('prst');
        }
        $map = self::PRESET_MAP();
        $isKnownShape = isset($map[$prst]);
        $shapeInfo = $map[$prst] ?? ['type' => 'rect'];

        $spPr = self::kind($sp, 'spPr');
        $hasNoFill = false;
        $fillColor = null;
        $fillAlpha = 100;
        $fillType = 'solid';
        $grad = null;
        if ($spPr) {
            foreach ($spPr->childNodes as $c) {
                $ln = $c->localName ?? '';
                if ($ln === 'noFill' || $ln === 'blipFill') $hasNoFill = true;   // 4.5.2: Bildfüllung kommt als Bild (parseSpBild)
                if ($ln === 'solidFill') { $fillColor = self::resolveColor($c); $fillAlpha = self::resolveAlpha($c); }
                if ($ln === 'gradFill') { $grad = self::resolveGradient($c); $fillType = 'gradient'; }
            }
        }
        /* 4.28.2 (Urs 30.11.: «Diese Fläche habe ich im Canva gespiegelt, scheinbar ging die Spiegelung durch das PPT nicht mit»):
           a:xfrm flipH/flipV einer Form spiegelt ihren linearen Verlauf. Winkel wie CSS (0 = nach oben, 90 = nach rechts):
           waagrecht gespiegelt 360 − w, senkrecht 180 − w. */
        if ($grad !== null) {
            $sp_ = self::spiegelVon(self::xfrmOf($sp));
            $w_ = (float)$grad['angle'];
            if (!empty($sp_['spiegelH'])) {
                $w_ = 360 - $w_;
            }
            if (!empty($sp_['spiegelV'])) {
                $w_ = 180 - $w_;
            }
            $grad['angle'] = round(fmod(fmod($w_, 360) + 360, 360), 1);
        }
        // 4.16.1: Ohne Füllung in spPr gilt die Formvorlage (p:style/a:fillRef, idx 0 = keine Füllung). Vorher wurde daraus
        // eine blaue Fläche (#3A6C8D) — Canva legt leere Textrahmen über seine Kästen.
        if (!$hasNoFill && $fillColor === null && $grad === null) {
            $fillRef = ($st = self::kind($sp, 'style')) ? self::kind($st, 'fillRef') : null;
            if ($fillRef instanceof DOMElement && (int)$fillRef->getAttribute('idx') > 0) {
                $fillColor = self::resolveColor($fillRef);
                $fillAlpha = self::resolveAlpha($fillRef);
            } else {
                $hasNoFill = true;
            }
        }

        $textObj = $hasVisibleText ? self::textObjekt($inhalt, $txBody, $phSps, $x, $y, $w, $h, $rot) : null;
        // 4.17.1: Linie/Rahmen (spPr/a:ln, style/lnRef → Theme)
        $linie = self::linieVon($sp, $scaleX, $scaleY);

        // Ein reiner Textrahmen (ohne Füllung und ohne Linie, Rechteck) wird nur als Text-Objekt importiert
        if ($textObj && $prst === 'rect' && $hasNoFill && !$linie) {
            $objects[] = $textObj;
            return;
        }

        // 4.5.2 (Canva): Bildrahmen ohne Text nicht zusätzlich als Fläche (lag deckend über dem Bild)
        if ($spPr && !$hasVisibleText && $spPr->getElementsByTagName('blipFill')->length > 0) {
            return;
        }
        // 4.16.1: Form ohne Füllung, ohne Text und (4.17.1) ohne Linie ist unsichtbar — weglassen
        if (!$hasVisibleText && $hasNoFill && !$linie) {
            return;
        }
        if (!$isKnownShape && $prst !== 'rect') {
            $warnings[] = t('import.pptx_unsupported_shape', ['n' => $slideNum, 'preset' => $prst]);
        }

        $obj = [
            'id' => 'o' . bin2hex(random_bytes(4)),
            'x' => round($x), 'y' => round($y), 'w' => round($w), 'h' => round($h), 'rotation' => round($rot, 1), 'opacity' => 1,
            'stroke' => $linie['stroke'] ?? 'transparent', 'strokeWidth' => $linie['strokeWidth'] ?? 0,
        ];
        if (($shapeInfo['type'] ?? '') === 'rect') { $obj['type'] = 'rect'; }
        elseif (($shapeInfo['type'] ?? '') === 'ellipse') { $obj['type'] = 'ellipse'; }
        else {
            $obj['type'] = 'shape';
            $obj['shapeType'] = $shapeInfo['shapeType'] ?? 'triangle';
            if (isset($shapeInfo['starPoints'])) $obj['starPoints'] = $shapeInfo['starPoints'];
            if (isset($shapeInfo['arrowStyle'])) $obj['arrowStyle'] = $shapeInfo['arrowStyle'];
            if (isset($shapeInfo['bracketStyle'])) $obj['bracketStyle'] = $shapeInfo['bracketStyle'];
            if (isset($shapeInfo['bubbleStyle'])) $obj['bubbleStyle'] = $shapeInfo['bubbleStyle'];
        }
        if ($fillType === 'gradient' && $grad) {
            // 4.16.1: alle Farbpunkte mit Deckkraft und der Winkel (vorher nur erste/letzte Farbe, deckend, senkrecht)
            $erste = $grad['stops'][0];
            $letzte = $grad['stops'][count($grad['stops']) - 1];
            $obj['fillType'] = 'gradient';
            $obj['gradColor1'] = $erste['c']; $obj['gradColor2'] = $letzte['c'];
            $obj['gradAlpha1'] = $erste['a']; $obj['gradAlpha2'] = $letzte['a'];
            $obj['gradStops'] = $grad['stops'];
            $obj['gradAngle'] = $grad['angle'];
        } elseif ($hasNoFill) {
            $obj['fillType'] = 'none';
        } else {
            $obj['fillType'] = 'solid'; $obj['fill'] = '#' . ($fillColor ?? '3A6C8D');
            if ($fillAlpha < 100) $obj['opacity'] = round($fillAlpha / 100, 2);
        }
        $objects[] = $obj;
        // 4.16.1: Text in einer gefüllten Form ging verloren — jetzt als Text-Objekt über der Form
        if ($textObj) {
            $objects[] = $textObj;
        }
    }

    /**
     * 4.17.1 (Urs 29.11. «farbiger Rahmen … im SF weg»): Linie einer Form, eines Bildes oder einer Verbindung.
     * Reihenfolge wie PowerPoint: Theme-Linienstil über p:style/a:lnRef (phClr = Farbe des lnRef), darüber spPr/a:ln.
     * Breite EMU → Folienpixel (× Gruppenmassstab, mindestens 1), Farbe #RRGGBB bzw. #RRGGBBAA bei Deckkraft < 100 %.
     * Strichart (prstDash), Linienenden und abgerundete Ecken kennt SF nicht: Linie wird durchgezogen.
     * @return array{stroke:string, strokeWidth:int}|null  null = keine sichtbare Linie
     */
    private static function linieVon(DOMNode $form, float $scaleX, float $scaleY): ?array
    {
        $spPr = self::kind($form, 'spPr');
        $ln = $spPr ? self::kind($spPr, 'ln') : null;
        $style = self::kind($form, 'style');
        $lnRef = $style ? self::kind($style, 'lnRef') : null;
        $refIdx = $lnRef ? (int)$lnRef->getAttribute('idx') : 0;
        $themaLn = $refIdx > 0 ? (self::$themeLinien[$refIdx - 1] ?? null) : null;
        if (!$ln && $refIdx <= 0) return null;

        $breite = null; $farbe = null; $alpha = 100; $keine = false;
        if ($refIdx > 0 && !$themaLn) {
            // Theme ohne Linienstil: Farbe vom lnRef, Breite wie PowerPoints erster Stil
            $farbe = self::resolveColor($lnRef); $alpha = self::resolveAlpha($lnRef);
        }
        foreach ([$themaLn, $ln] as $quelle) {
            if (!$quelle instanceof DOMElement) continue;
            if ($quelle->getAttribute('w') !== '') $breite = max(0, (int)$quelle->getAttribute('w'));
            foreach ($quelle->childNodes as $c) {
                if (!$c instanceof DOMElement) continue;
                $n = $c->localName;
                if ($n === 'noFill') { $keine = true; $farbe = null; }
                elseif ($n === 'solidFill' || $n === 'pattFill') {
                    $knoten = $n === 'pattFill' ? (self::kind($c, 'fgClr') ?? $c) : $c;
                    $sc = self::kind($knoten, 'schemeClr');
                    if ($sc && $sc->getAttribute('val') === 'phClr') $knoten = $lnRef ?? $knoten;
                    $keine = false;
                    $farbe = self::resolveColor($knoten); $alpha = self::resolveAlpha($knoten);
                } elseif ($n === 'gradFill') {
                    $g = self::resolveGradient($c)['stops'][0];
                    $keine = false;
                    $farbe = ltrim($g['c'], '#'); $alpha = $g['a'];
                }
            }
        }
        if ($keine || $farbe === null || $alpha <= 0) return null;
        $massstab = (abs($scaleX) + abs($scaleY)) / 2;
        $px = (int)max(1, round(($breite ?? 9525) / self::EMU_PER_PX * ($massstab > 0 ? $massstab : 1.0)));
        $stroke = '#' . strtoupper($farbe) . ($alpha < 100 ? sprintf('%02X', (int)round($alpha * 2.55)) : '');
        return ['stroke' => $stroke, 'strokeWidth' => min(200, $px)];
    }

    /* ---------- 4.16.1: Text mit Vererbung, Autofit, Läufen ---------- */

    /** Erstes Kind-Element mit diesem lokalen Namen. */
    private static function kind(?DOMNode $node, string $local): ?DOMElement
    {
        if (!$node) return null;
        foreach ($node->childNodes as $c) {
            if ($c instanceof DOMElement && $c->localName === $local) return $c;
        }
        return null;
    }

    /** Erster Wert des Attributs in der Reihenfolge der Knoten (Vererbungskette), null = nirgends gesetzt. */
    private static function ersterAttr(array $knoten, string $attr): ?string
    {
        foreach ($knoten as $k) {
            if ($k instanceof DOMElement && $k->hasAttribute($attr)) return $k->getAttribute($attr);
        }
        return null;
    }

    private static function teil(ZipArchive $zip, string $pfad): ?DOMDocument
    {
        if (!isset(self::$teilCache[$pfad])) {
            $raw = self::zipRead($zip, $pfad);
            if ($raw === false) return null;
            self::$teilCache[$pfad] = self::loadXml($raw);
        }
        return self::$teilCache[$pfad];
    }

    /** Layout, Master, clrMap und Theme der Folie laden (für Platzhalter-Vererbung, Theme-Farben und -Schriften). */
    private static function ladeTextKontext(ZipArchive $zip, string $slidePath): void
    {
        $ziel = self::relZielNachTyp($zip, self::slideRelsPath($slidePath), '/slideLayout');
        self::ladeKontextAusLayout($zip, $ziel === '' ? '' : self::resolvePath(dirname($slidePath), $ziel));
    }

    /** Kontext (Layout, Master, clrMap, Theme) ab einem Layout-Teil laden; '' = keiner. */
    private static function ladeKontextAusLayout(ZipArchive $zip, string $layPfad): void
    {
        self::$layoutDom = null; self::$masterDom = null;
        self::$themeColors = []; self::$themeFonts = []; self::$clrMap = []; self::$themeLinien = [];
        if ($layPfad === '') return;
        self::$layoutDom = self::teil($zip, $layPfad);
        if (!self::$layoutDom) return;
        $ziel = self::relZielNachTyp($zip, self::slideRelsPath($layPfad), '/slideMaster');
        if ($ziel === '') return;
        $masPfad = self::resolvePath(dirname($layPfad), $ziel);
        self::$masterDom = self::teil($zip, $masPfad);
        if (!self::$masterDom) return;
        $clrMap = self::$masterDom->getElementsByTagName('clrMap')->item(0);
        if ($clrMap instanceof DOMElement) {
            foreach ($clrMap->attributes as $a) { self::$clrMap[$a->name] = $a->value; }
        }
        $ziel = self::relZielNachTyp($zip, self::slideRelsPath($masPfad), '/theme');
        if ($ziel === '') return;
        $theme = self::teil($zip, self::resolvePath(dirname($masPfad), $ziel));
        if (!$theme) return;
        $schema = $theme->getElementsByTagName('clrScheme')->item(0);
        if ($schema) {
            foreach ($schema->childNodes as $c) {
                if (!$c instanceof DOMElement) continue;
                $farbe = self::kind($c, 'srgbClr');
                $wert = $farbe ? $farbe->getAttribute('val') : (($sys = self::kind($c, 'sysClr')) ? $sys->getAttribute('lastClr') : '');
                if (preg_match('/^[0-9a-fA-F]{6}$/', $wert)) self::$themeColors[$c->localName] = strtoupper($wert);
            }
        }
        $lnListe = $theme->getElementsByTagName('lnStyleLst')->item(0);
        if ($lnListe) {
            foreach ($lnListe->childNodes as $c) {
                if ($c instanceof DOMElement && $c->localName === 'ln') self::$themeLinien[] = $c;
            }
        }
        foreach (['major' => 'majorFont', 'minor' => 'minorFont'] as $k => $tag) {
            $latin = self::kind($theme->getElementsByTagName($tag)->item(0), 'latin');
            if ($latin && $latin->getAttribute('typeface') !== '') self::$themeFonts[$k] = $latin->getAttribute('typeface');
        }
    }

    /** @return array{type:string, idx:string}|null */
    private static function phOf(DOMNode $sp): ?array
    {
        $ph = self::kind(self::kind(self::kind($sp, 'nvSpPr'), 'nvPr'), 'ph');
        if (!$ph) return null;
        return ['type' => $ph->getAttribute('type') ?: 'obj', 'idx' => $ph->getAttribute('idx')];
    }

    private static function phGruppe(string $typ): string
    {
        if (in_array($typ, ['title', 'ctrTitle'], true)) return 'title';
        if (in_array($typ, ['body', 'subTitle', 'obj', ''], true)) return 'body';
        return $typ;
    }

    /** Passende Platzhalter in Layout (zuerst nach idx, sonst nach Art) und Master (nach Art). @return DOMElement[] */
    private static function phVorlagen(array $ph): array
    {
        $out = [];
        foreach ([self::$layoutDom, self::$masterDom] as $i => $dom) {
            if (!$dom) continue;
            $treffer = null;
            if ($i === 0 && $ph['idx'] !== '') {
                foreach ($dom->getElementsByTagName('sp') as $s) {
                    $p2 = self::phOf($s);
                    if ($p2 && $p2['idx'] === $ph['idx']) { $treffer = $s; break; }
                }
            }
            if (!$treffer) {
                foreach ($dom->getElementsByTagName('sp') as $s) {
                    $p2 = self::phOf($s);
                    if ($p2 && self::phGruppe($p2['type']) === self::phGruppe($ph['type'])) { $treffer = $s; break; }
                }
            }
            if ($treffer) $out[] = $treffer;
        }
        return $out;
    }

    /** Listen-Stile in Vererbungsreihenfolge: Form → Layout-/Master-Platzhalter → Master txStyles bzw. defaultTextStyle. */
    private static function stilKette(DOMNode $txBody, ?array $ph, array $phSps): array
    {
        $k = [];
        if ($ls = self::kind($txBody, 'lstStyle')) $k[] = $ls;
        foreach ($phSps as $v) {
            if ($ls = self::kind(self::kind($v, 'txBody'), 'lstStyle')) $k[] = $ls;
        }
        $txStyles = self::$masterDom ? self::$masterDom->getElementsByTagName('txStyles')->item(0) : null;
        if ($ph) {
            $g = self::phGruppe($ph['type']);
            if ($s = self::kind($txStyles, $g === 'title' ? 'titleStyle' : ($g === 'body' ? 'bodyStyle' : 'otherStyle'))) $k[] = $s;
        } else {
            $def = self::$presDom ? self::$presDom->getElementsByTagName('defaultTextStyle')->item(0) : null;
            if ($def instanceof DOMElement) $k[] = $def;
            if ($s = self::kind($txStyles, 'otherStyle')) $k[] = $s;
        }
        return $k;
    }

    /** Formatierung eines Laufs: eigenes rPr, dann defRPr der Ebene entlang der Kette. Grösse in px (× fontScale). */
    private static function laufStil(?DOMElement $rPr, array $defRPrs, float $fontScale): array
    {
        $q = array_merge($rPr ? [$rPr] : [], $defRPrs);
        $sz = self::ersterAttr($q, 'sz');
        $px = (($sz !== null && (int)$sz > 0) ? (int)$sz / 100 : 18) / 0.75 * $fontScale;
        $u = self::ersterAttr($q, 'u');
        $s = self::ersterAttr($q, 'strike');
        $b = in_array(self::ersterAttr($q, 'b'), ['1', 'true'], true);
        $i = in_array(self::ersterAttr($q, 'i'), ['1', 'true'], true);
        $farbe = null;
        $schrift = '';
        foreach ($q as $k) {
            if ($farbe === null && ($f = self::kind($k, 'solidFill'))) $farbe = self::resolveColor($f);
            if ($schrift === '' && ($l = self::kind($k, 'latin')) && $l->getAttribute('typeface') !== '') $schrift = $l->getAttribute('typeface');
        }
        if ($farbe === null) {
            $tx = self::$clrMap['tx1'] ?? 'dk1';
            $farbe = self::$themeColors[$tx] ?? 'FFFFFF';
        }
        if ($schrift === '+mj-lt') $schrift = self::$themeFonts['major'] ?? '';
        if ($schrift === '+mn-lt' || $schrift === '') $schrift = self::$themeFonts['minor'] ?? 'Open Sans';
        // 4.5.2 (Canva): «Arimo Bold»/«… Italic» → Familie «Arimo», Schnitt über fett/kursiv; 4.16.1 auch «Italics»/«Regular» («Myriad Italics»)
        if (preg_match('/^(.+?)\s+(Bold Italics?|Bold|Italics?|Regular)$/i', $schrift, $mm) === 1) {
            $schrift = $mm[1];
            if (stripos($mm[2], 'bold') !== false) $b = true;
            if (stripos($mm[2], 'italic') !== false) $i = true;
        }
        return [
            'sz' => $px, 'b' => $b, 'i' => $i,
            'u' => $u !== null && $u !== 'none', 's' => $s !== null && $s !== 'noStrike',
            'c' => strtoupper($farbe), 'f' => $schrift,
        ];
    }

    /**
     * Absätze eines Textkörpers mit ihren Läufen. null = kein sichtbarer Text.
     * @return array{absaetze: array<int,array>, lnRed: float}|null
     */
    private static function leseAbsaetze(DOMNode $txBody, ?array $ph, array $phSps): ?array
    {
        $kette = self::stilKette($txBody, $ph, $phSps);
        $fontScale = 1.0;
        $lnRed = 0.0;
        if ($na = self::kind(self::kind($txBody, 'bodyPr'), 'normAutofit')) {
            if ($na->getAttribute('fontScale') !== '') $fontScale = max(0.05, ((int)$na->getAttribute('fontScale')) / 100000);
            if ($na->getAttribute('lnSpcReduction') !== '') $lnRed = max(0.0, min(0.9, ((int)$na->getAttribute('lnSpcReduction')) / 100000));
        }
        $absaetze = [];
        $sichtbar = false;
        foreach ($txBody->childNodes as $p) {
            if (!$p instanceof DOMElement || $p->localName !== 'p') continue;
            $pPr = self::kind($p, 'pPr');
            $lvl = $pPr ? max(0, min(8, (int)$pPr->getAttribute('lvl'))) : 0;
            $ebenen = [];
            foreach ($kette as $k) {
                if ($e = self::kind($k, 'lvl' . ($lvl + 1) . 'pPr')) $ebenen[] = $e;
                if ($e = self::kind($k, 'defPPr')) $ebenen[] = $e;
            }
            $pQuellen = array_merge($pPr ? [$pPr] : [], $ebenen);
            $lnSpc = null;
            $spc = ['spcBef' => null, 'spcAft' => null];   // 4.17.1: Absatzabstände
            $aufzaehlung = false;
            $aufzSet = false;
            foreach ($pQuellen as $q) {
                if ($lnSpc === null && ($l = self::kind($q, 'lnSpc'))) {
                    if ($v = self::kind($l, 'spcPct')) $lnSpc = ['pct' => ((int)$v->getAttribute('val')) / 100000];
                    elseif ($v = self::kind($l, 'spcPts')) $lnSpc = ['pts' => ((int)$v->getAttribute('val')) / 100];
                }
                foreach ($spc as $sk => $sv) {
                    if ($sv === null && ($l = self::kind($q, $sk))) {
                        if ($v = self::kind($l, 'spcPct')) $spc[$sk] = ['pct' => max(0, (int)$v->getAttribute('val')) / 100000];
                        elseif ($v = self::kind($l, 'spcPts')) $spc[$sk] = ['pts' => max(0, (int)$v->getAttribute('val')) / 100];
                    }
                }
                if (!$aufzSet) {
                    if (self::kind($q, 'buNone')) { $aufzSet = true; }
                    elseif (self::kind($q, 'buChar') || self::kind($q, 'buAutoNum') || self::kind($q, 'buBlip')) { $aufzaehlung = true; $aufzSet = true; }
                }
            }
            $defRPrs = [];
            foreach ($ebenen as $e) { if ($d = self::kind($e, 'defRPr')) $defRPrs[] = $d; }
            $zeilen = [[]];
            foreach ($p->childNodes as $c) {
                $ln = $c->localName ?? '';
                if ($ln === 'br') { $zeilen[] = []; continue; }
                if ($ln !== 'r' && $ln !== 'fld') continue;
                $t = self::kind($c, 't');
                $txt = $t ? str_replace(["\r", "\n", "\t", "\u{000B}"], ' ', $t->textContent) : '';
                if ($txt === '') continue;
                $zeilen[count($zeilen) - 1][] = ['t' => $txt] + self::laufStil(self::kind($c, 'rPr'), $defRPrs, $fontScale);
                if (trim($txt) !== '') $sichtbar = true;
            }
            $absaetze[] = [
                'algn' => self::ersterAttr($pQuellen, 'algn') ?? 'l',
                'lnSpc' => $lnSpc,
                'spcBef' => $spc['spcBef'], 'spcAft' => $spc['spcAft'],
                'bullet' => $aufzaehlung,
                'zeilen' => $zeilen,
                'endSz' => self::laufStil(self::kind($p, 'endParaRPr'), $defRPrs, $fontScale)['sz'],
            ];
        }
        return $sichtbar ? ['absaetze' => $absaetze, 'lnRed' => $lnRed, 'fontScale' => $fontScale] : null;
    }

    /** Ein Lauf als SF-Auszeichnung relativ zur Grundformatierung des Textobjekts (sf-markup.js/Markdown.php). */
    private static function auszeichnen(array $r, array $basis): string
    {
        $t = $r['t'];
        if (trim($t) === '') return $t;
        preg_match('/^(\s*)(.*?)(\s*)$/su', $t, $m);
        $kern = $m[2];
        if ($r['b'] && !$basis['b']) $kern = '__' . $kern . '__';
        if ($r['i'] && !$basis['i']) $kern = '*' . $kern . '*';
        if ($r['u'] && !$basis['u']) $kern = '++' . $kern . '++';
        if ($r['s'] && !$basis['s']) $kern = '~~' . $kern . '~~';
        if ($r['c'] !== $basis['c']) $kern = '[color=#' . $r['c'] . ']' . $kern . '[/color]';
        $gr = (int)round($r['sz']);
        if ($gr !== $basis['sz']) $kern = '[size=' . max(6, min(400, $gr)) . ']' . $kern . '[/size]';
        return $m[1] . $kern . $m[3];
    }

    /**
     * Textobjekt aus den Absätzen. SF kennt je Objekt eine Schrift, Ausrichtung und einen Zeilenabstand: diese kommen vom
     * Absatz/Lauf mit den meisten Zeichen; Grösse, Farbe, fett/kursiv abweichender Läufe als Auszeichnung je Lauf.
     */
    private static function textObjekt(array $inhalt, DOMNode $txBody, array $phSps, float $x, float $y, float $w, float $h, float $rot): array
    {
        $absaetze = $inhalt['absaetze'];
        $lnRed = $inhalt['lnRed'];
        $fontScale = (float)($inhalt['fontScale'] ?? 1.0);
        $zaehl = []; $stile = [];
        $alle = ['b' => true, 'i' => true, 'u' => true, 's' => true];
        $domAbs = 0; $domZeichen = -1;
        foreach ($absaetze as $ai => $a) {
            $n = 0;
            foreach ($a['zeilen'] as $z) {
                foreach ($z as $r) {
                    $len = mb_strlen(trim($r['t']));
                    if ($len === 0) continue;
                    $n += $len;
                    $key = (int)round($r['sz']) . '|' . $r['c'] . '|' . $r['f'];
                    $zaehl[$key] = ($zaehl[$key] ?? 0) + $len;
                    $stile[$key] ??= $r;
                    foreach ($alle as $k => $v) { $alle[$k] = $v && $r[$k]; }
                }
            }
            if ($n > $domZeichen) { $domZeichen = $n; $domAbs = $ai; }
        }
        arsort($zaehl);
        $grund = $stile[array_key_first($zaehl)];
        $basis = ['sz' => max(6, min(400, (int)round($grund['sz']))), 'c' => $grund['c'], 'f' => $grund['f']] + $alle;

        // Zeilenabstand des Hauptabsatzes: Prozent → × 1.2 (einfacher Abstand in PowerPoint ≈ 1.2 × Schriftgrösse), abzüglich
        // lnSpcReduction (normAutofit); Punkte → durch die grösste Schrift des Absatzes (SF rechnet den Faktor je Lauf mit).
        $faktor = function (array $a) use ($lnRed): float {
            $sp = $a['lnSpc'];
            if ($sp && isset($sp['pts'])) {
                $max = 0.0;
                foreach ($a['zeilen'] as $z) { foreach ($z as $r) { if (trim($r['t']) !== '') $max = max($max, $r['sz']); } }
                if ($max <= 0) $max = $a['endSz'];
                return ($sp['pts'] / 0.75) / max(1.0, $max);
            }
            return 1.2 * max(0.1, ($sp['pct'] ?? 1.0) - $lnRed);
        };
        $lh = round(max(0.8, min(3.0, $faktor($absaetze[$domAbs]))), 2);
        $algn = $absaetze[$domAbs]['algn'];
        $align = match ($algn) { 'ctr' => 'center', 'r' => 'right', 'just', 'justLow', 'dist', 'thaiDist' => 'justify', default => 'left' };

        // 4.17.1: Absatzabstand in px (Punkte → px; Prozent der Zeilenhöhe der grössten Schrift im Absatz, ohne normAutofit-Abzug)
        $abstandPx = function (array $a, string $k) use ($fontScale): float {
            $sp = $a[$k] ?? null;
            if (!$sp) return 0.0;
            if (isset($sp['pts'])) return $sp['pts'] / 0.75 * $fontScale;
            $max = 0.0;
            foreach ($a['zeilen'] as $z) { foreach ($z as $r) { if (trim($r['t']) !== '') $max = max($max, $r['sz']); } }
            if ($max <= 0) $max = $a['endSz'];
            return $sp['pct'] * 1.2 * $max;
        };

        $zeilenOut = [];
        $textH = 0.0;
        foreach ($absaetze as $ai => $a) {
            // 4.17.1: SF kennt keinen Absatzabstand — Abstand nach dem vorigen + vor diesem Absatz als leere Zeile in passender
            // Grösse (wie leere Absätze); vor dem ersten Absatz nicht (PowerPoint lässt ihn dort weg). Unter 4 px weggelassen.
            if ($ai > 0) {
                $luecke = $abstandPx($absaetze[$ai - 1], 'spcAft') + $abstandPx($a, 'spcBef');
                if ($luecke >= 4) {
                    $gr = max(6, min(400, (int)round($luecke / $lh)));
                    $zeilenOut[] = '[size=' . $gr . "]\u{00A0}[/size]";
                    $textH += $gr * $lh;
                }
            }
            $hatText = false;
            foreach ($a['zeilen'] as $z) { foreach ($z as $r) { if (trim($r['t']) !== '') { $hatText = true; break 2; } } }
            if (!$hatText) {
                // Leerer Absatz: Markdown überspringt leere Zeilen — ein geschütztes Leerzeichen in der Höhe des Originals
                $sp = $a['lnSpc'];
                $hPx = ($sp && isset($sp['pts'])) ? $sp['pts'] / 0.75 : $a['endSz'] * 1.2 * max(0.1, ($sp['pct'] ?? 1.0) - $lnRed);
                $gr = max(6, min(400, (int)round($hPx / $lh)));
                $zeilenOut[] = abs($gr - $basis['sz']) <= 1 ? "\u{00A0}" : '[size=' . $gr . "]\u{00A0}[/size]";
                $textH += $gr * $lh;
                continue;
            }
            foreach ($a['zeilen'] as $zi => $z) {
                // gleich formatierte Nachbarläufe zusammenlegen (sonst __a____b__)
                $teile = [];
                foreach ($z as $r) {
                    $letzt = count($teile) - 1;
                    if ($letzt >= 0 && (int)round($teile[$letzt]['sz']) === (int)round($r['sz']) && $teile[$letzt]['c'] === $r['c']
                        && $teile[$letzt]['b'] === $r['b'] && $teile[$letzt]['i'] === $r['i'] && $teile[$letzt]['u'] === $r['u'] && $teile[$letzt]['s'] === $r['s']) {
                        $teile[$letzt]['t'] .= $r['t'];
                    } else {
                        $teile[] = $r;
                    }
                }
                $s = '';
                $max = 0.0;
                foreach ($teile as $r) {
                    $s .= self::auszeichnen($r, $basis);
                    if (trim($r['t']) !== '') $max = max($max, $r['sz']);
                }
                if (trim($s) === '') { $s = "\u{00A0}"; $max = $basis['sz']; }
                elseif ($zi === 0 && $a['bullet']) $s = '- ' . ltrim($s);
                $zeilenOut[] = $s;
                $textH += $max * $lh;
            }
        }
        $text = implode("\n", $zeilenOut);

        // Innenabstände (bodyPr lIns/tIns/rIns/bIns, Vorgabe 0.1"/0.05"), auch vom Layout-/Master-Platzhalter
        $bodies = [self::kind($txBody, 'bodyPr')];
        foreach ($phSps as $v) { $bodies[] = self::kind(self::kind($v, 'txBody'), 'bodyPr'); }
        $ins = function (string $n, int $vorgabe) use ($bodies): float {
            $v = self::ersterAttr($bodies, $n);
            return max(0, ($v !== null ? (int)$v : $vorgabe)) / self::EMU_PER_PX;
        };
        $l = $ins('lIns', 91440); $r = $ins('rIns', 91440); $t = $ins('tIns', 45720); $b = $ins('bIns', 45720);
        if ($w - $l - $r >= 10) { $x += $l; $w -= $l + $r; }
        if ($h - $t - $b >= 10) { $y += $t; $h -= $t + $b; }

        // 4.5.3 (Canva «WILKOMMEN» sass zu hoch): SF-Texte sitzen oben im Rahmen; bei unten/mittig den Rahmen auf die
        // Texthöhe verkleinern und verschieben (Näherung ohne Umbruch, ¼ Schriftgrösse für Ober-/Unterlänge).
        $anchor = self::ersterAttr($bodies, 'anchor') ?? 't';
        if ($anchor === 'b' || $anchor === 'ctr') {
            $textH += 0.25 * $basis['sz'];
            if ($textH < $h) {
                $y += $anchor === 'b' ? $h - $textH : ($h - $textH) / 2;
                $h = $textH;
            }
        }
        return [
            'id' => 'o' . bin2hex(random_bytes(4)), 'type' => 'text',
            'x' => round($x), 'y' => round($y), 'w' => round($w), 'h' => round($h), 'rotation' => round($rot, 1), 'opacity' => 1,
            'lineHeight' => $lh,
            'text' => $text, 'fontFamily' => $basis['f'], 'fontSize' => $basis['sz'],
            'fontWeight' => $basis['b'] ? 'bold' : 'normal', 'italic' => $basis['i'], 'underline' => $basis['u'], 'strikethrough' => $basis['s'],
            'color' => '#' . $basis['c'], 'align' => $align,
        ];
    }
}
