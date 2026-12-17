<?php
/**
 * Design eines Folien-Sets (4.42.0): Farbpalette, Schriftstile und Folienelemente liegen im Set selbst
 * (meta.json → «design», reist in der .cfs-Datei mit). Löst die globalen Textvorlagen und die
 * globale Element-Verknüpfung ab (Alt-Seiten bleiben bis E6).
 *
 * design = {
 *   palette:  [{id, name, color:#hex}],
 *   styles:   [{id, name, fontFamily, fontSize, fontWeight, italic, underline, strikethrough, uppercase,
 *               smallCaps, align, lineHeight?, letterSpacing?, quotes? (guillemets|straight|german), bullet? (dash|square|circle|check|arrow|none), w?, h?, colorRole | color}],
 *   elements: [{id, name, role, styleId}]
 * }
 *
 * Text-Objekte tragen «styleId»; beim Lesen (Presentation::getSlides) werden die konkreten Felder aus
 * dem Stil des Sets überschrieben, damit eine Änderung der Vorlage in allen Folien mitzieht.
 */
class Design
{
    private const ALIGNS = ['left', 'center', 'right', 'justify'];
    private const MAX_PALETTE = 40;
    private const MAX_STYLES = 80;
    private const MAX_ELEMENTS = 80;

    /** Felder, die der Stil im Objekt überschreibt. */
    /** Anführungszeichen je Stil (Urs 17.12.2026): Schlüssel => [öffnend, schliessend]. Leer = keine. */
    public const QUOTES = ['guillemets' => ['«', '»'], 'straight' => ['"', '"'], 'german' => ['„', '“']];

    /**
     * Setzt die Anführungszeichen des Stils um einen Text, aber nur, wo sie fehlen: beginnt der Text schon mit einem Anführungszeichen,
     * kommt vorn keines dazu; endet er mit einem, hinten keines. Mehrfach angewendet ergibt dasselbe (Idempotenz).
     */
    public static function mitAnfuehrungszeichen(string $text, string $art): string
    {
        if (!isset(self::QUOTES[$art]) || trim($text) === '') {
            return $text;
        }
        [$auf, $zu] = self::QUOTES[$art];
        $zeichen = '«»"„“”‹›‚‘’\'';
        $kern = trim($text);
        $vorn = $kern;
        $hinten = $kern;
        $hatVorn = preg_match('/^[' . preg_quote($zeichen, '/') . ']/u', $vorn) === 1;
        $hatHinten = preg_match('/[' . preg_quote($zeichen, '/') . ']$/u', $hinten) === 1;
        $neu = ($hatVorn ? '' : $auf) . $kern . ($hatHinten ? '' : $zu);
        return $neu === $kern ? $text : $neu;
    }

    /** Aufzählungszeichen je Stil (Urs 17.12.2026): Schlüssel => Zeichen; `none` = kein Zeichen. Leer/fehlt = Standard (•). */
    public const BULLETS = ['disc' => '•', 'dash' => '–', 'square' => '▪', 'circle' => '○', 'check' => '✓', 'arrow' => '➤', 'none' => 'none'];

    private const APPLY_BOOL = ['italic', 'underline', 'strikethrough', 'uppercase', 'smallCaps'];

    /**
     * Eine Feldliste für Anwendung (PHP, applyStyle) und Vergleich (editor.js, linkedStyleId): alle Stilfelder, die ein
     * verknüpftes Text-Objekt vom Stil übernimmt. Der Server liefert sie im Bootstrap (editor.php → designStyleFields).
     * Optionale Felder (lineHeight, letterSpacing) zählen nur, wenn der Stil sie setzt.
     */
    public const STYLE_FIELDS = ['fontFamily', 'fontSize', 'color', 'fontWeight', 'italic', 'underline', 'strikethrough',
        'uppercase', 'smallCaps', 'align', 'lineHeight', 'letterSpacing'];

    /** @var array<string, array<string,mixed>> */
    private static array $cache = [];
    private static array $building = [];

    /** Folien-Set, dessen Design für diese Präsentation gilt (eigenes Set, zugewiesenes Set, sonst Standardvorlage). */
    public static function setIdFor(string $presentationId): ?string
    {
        $meta = Presentation::getMeta($presentationId);
        if (!$meta) {
            return null;
        }
        if (!empty($meta['is_layout_set'])) {
            return $presentationId;
        }
        $assigned = trim((string)($meta['layout_set_id'] ?? ''));
        if ($assigned !== '' && LayoutSet::isLayoutSet($assigned)) {
            return $assigned;
        }
        return Presentation::defaultLayoutSetId();
    }

    /**
     * Design eines Sets. Fehlt es noch (Altbestand), wird es nur im Speicher aus dem Altbestand abgeleitet, nicht gespeichert
     * (Lesen schreibt nicht); gespeichert wird es einmalig von migrate() in der Update-Routine.
     * @return array{palette:list,styles:list,elements:list}
     */
    public static function forSet(string $setId): array
    {
        if (isset(self::$cache[$setId])) {
            return self::$cache[$setId];
        }
        $meta = Presentation::getMeta($setId);
        if ($meta === null) {
            return self::emptyDesign();
        }
        if (isset($meta['design']) && is_array($meta['design'])) {
            return self::$cache[$setId] = self::normalize($meta['design']);
        }
        if (isset(self::$building[$setId])) {
            return self::emptyDesign();
        }
        self::$building[$setId] = true;
        try {
            $design = self::buildFromLegacy($meta, $setId);
        } finally {
            unset(self::$building[$setId]);
        }
        return self::$cache[$setId] = $design;
    }

    /** Hat das Set sein Design schon gespeichert (meta.json → design)? */
    public static function isBuilt(string $setId): bool
    {
        $meta = Presentation::getMeta($setId);
        return $meta !== null && isset($meta['design']) && is_array($meta['design']);
    }

    /**
     * Migration (Update-Routine, scripts/migrate-design.php): baut das Design aus dem Altbestand und schreibt es in die Arbeitskopie,
     * dann in die FileForge-Datei zurück. Idempotent: ein Set mit Design bleibt unberührt.
     * @return array{built:bool,ff:array{saved:bool,local:bool,error:string}}
     */
    public static function migrate(string $setId, string $person): array
    {
        $none = ['saved' => false, 'local' => true, 'error' => ''];
        if (!LayoutSet::isLayoutSet($setId) || self::isBuilt($setId)) {
            return ['built' => false, 'ff' => $none];
        }
        $meta = Presentation::getMeta($setId) ?? [];
        $design = self::buildFromLegacy($meta, $setId);
        Storage::update(Presentation::dir($setId) . '/meta.json', function ($m) use ($design) {
            if (!isset($m['design']) || !is_array($m['design'])) {
                $m['design'] = $design;
            }
            return $m;
        });
        unset(self::$cache[$setId]);
        return ['built' => true, 'ff' => self::syncToFileForge($setId, $person)];
    }

    /**
     * Schreibt die geänderte Arbeitskopie in die FileForge-Datei (Master) zurück, wie der Editor (Workspace::save). Sets ohne
     * FileForge-Datei (nur lokal) haben nichts zurückzuschreiben.
     * @return array{saved:bool,local:bool,error:string}
     */
    public static function syncToFileForge(string $setId, string $person): array
    {
        if (Workspace::forPresentation($setId) === null) {
            return ['saved' => false, 'local' => true, 'error' => ''];
        }
        $r = Workspace::save($setId, $person);
        return ['saved' => !empty($r['ok']), 'local' => false, 'error' => !empty($r['ok']) ? '' : (string)($r['error'] ?? 'save')];
    }

    /** Prüft und speichert (Arbeitskopie und FileForge-Datei). @return array{design:array<string,mixed>,ff:array{saved:bool,local:bool,error:string}} */
    public static function save(string $setId, array $design, string $person): array
    {
        if (!LayoutSet::isLayoutSet($setId)) {
            throw new RuntimeException(t('tpl.layout_set_invalid'));
        }
        $clean = self::normalize($design);
        Storage::update(Presentation::dir($setId) . '/meta.json', function ($m) use ($clean) {
            $m['design'] = $clean;
            $m['updated_at'] = date('c');
            return $m;
        });
        self::$cache[$setId] = $clean;
        return ['design' => $clean, 'ff' => self::syncToFileForge($setId, $person)];
    }

    /** Stile im Format der bisherigen Textvorlagen (Farbe aus der Farbrolle aufgelöst). @return list<array<string,mixed>> */
    public static function resolvedStyles(string $setId): array
    {
        $d = self::forSet($setId);
        $colors = self::paletteMap($d['palette']);
        $out = [];
        foreach ($d['styles'] as $s) {
            $out[] = self::resolveStyle($s, $colors);
        }
        return $out;
    }

    /** Palette für den Editor. @return list<array{id:string,name:string,color:string}> */
    public static function palette(string $setId): array
    {
        return self::forSet($setId)['palette'];
    }

    /** Aufgelöster Stil des Elements mit dieser Rolle (oder null). */
    public static function styleForRole(string $setId, string $role): ?array
    {
        $d = self::forSet($setId);
        $colors = self::paletteMap($d['palette']);
        foreach ($d['elements'] as $e) {
            if ($e['role'] !== $role || $e['styleId'] === '') {
                continue;
            }
            foreach ($d['styles'] as $s) {
                if ($s['id'] === $e['styleId']) {
                    return self::resolveStyle($s, $colors);
                }
            }
        }
        return null;
    }

    /** styleId des Elements mit dieser Rolle ('' wenn keines). */
    public static function styleIdForRole(string $setId, string $role): string
    {
        foreach (self::forSet($setId)['elements'] as $e) {
            if ($e['role'] === $role && $e['styleId'] !== '') {
                return $e['styleId'];
            }
        }
        return '';
    }

    /** Überschreibt in Text-Objekten mit styleId die Stilfelder aus dem Design des Sets. */
    public static function applyToSlides(array $slidesData, ?string $setId): array
    {
        if ($setId === null || $setId === '' || empty($slidesData['slides']) || !is_array($slidesData['slides'])) {
            return $slidesData;
        }
        $styles = null;
        $walk = function (array &$objects) use (&$walk, &$styles, $setId): void {
            foreach ($objects as &$o) {
                if (!is_array($o)) {
                    continue;
                }
                if (($o['type'] ?? '') === 'text' && !empty($o['styleId']) && is_string($o['styleId'])) {
                    if ($styles === null) {
                        $styles = [];
                        foreach (self::resolvedStyles($setId) as $s) {
                            $styles[$s['id']] = $s;
                        }
                    }
                    if (isset($styles[$o['styleId']])) {
                        $o = self::applyStyle($o, $styles[$o['styleId']]);
                    }
                }
                foreach (['objects', 'children'] as $k) {
                    if (isset($o[$k]) && is_array($o[$k])) {
                        $walk($o[$k]);
                    }
                }
            }
        };
        foreach ($slidesData['slides'] as &$slide) {
            if (is_array($slide) && isset($slide['objects']) && is_array($slide['objects'])) {
                $walk($slide['objects']);
            }
        }
        unset($slide);
        return $slidesData;
    }

    // ---------------------------------------------------------------------------------------------

    private static function applyStyle(array $o, array $s): array
    {
        foreach (['fontFamily', 'align'] as $k) {
            if (!empty($s[$k])) {
                $o[$k] = $s[$k];
            }
        }
        if (isset($s['fontSize'])) {
            $o['fontSize'] = (int)$s['fontSize'];
        }
        if (!empty($s['color'])) {
            $o['color'] = $s['color'];
        }
        $o['fontWeight'] = ($s['fontWeight'] ?? '') === 'bold' ? 'bold' : 'normal';
        foreach (self::APPLY_BOOL as $k) {
            $o[$k] = !empty($s[$k]);
        }
        foreach (['lineHeight', 'letterSpacing'] as $k) {   // optionale Felder der Liste STYLE_FIELDS
            if (isset($s[$k])) {
                $o[$k] = $s[$k];
            }
        }
        // Aufzählungszeichen: wie die Anführungszeichen nicht in STYLE_FIELDS; das Objekt trägt `bulletChar` nur zur Anzeige
        if (!empty($s['bullet']) && isset(self::BULLETS[(string)$s['bullet']]) && (string)$s['bullet'] !== 'disc') {
            $o['bulletChar'] = self::BULLETS[(string)$s['bullet']];
        }
        // Anführungszeichen (nicht in STYLE_FIELDS: das Objekt trägt kein Feld dafür, der Stil wirkt auf den Text)
        // Nur Anzeige (Urs 17.12.: «nicht in den Text speichern»): `quotesAuf`/`quotesZu` nennen die ergänzten Zeichen, der Editor nimmt sie beim Speichern wieder weg.
        if (!empty($s['quotes']) && isset($o['text']) && is_string($o['text'])) {
            $neu = self::mitAnfuehrungszeichen($o['text'], (string)$s['quotes']);
            if ($neu !== $o['text'] && isset(self::QUOTES[(string)$s['quotes']])) {
                [$auf, $zu] = self::QUOTES[(string)$s['quotes']];
                $kern = trim($o['text']);
                if (str_starts_with($neu, $auf) && !str_starts_with($kern, $auf) && $neu !== $kern . $zu) {
                    $o['quotesAuf'] = $auf;
                }
                if (str_ends_with($neu, $zu) && !str_ends_with($kern, $zu)) {
                    $o['quotesZu'] = $zu;
                }
            }
            $o['text'] = $neu;
        }
        return $o;
    }

    private static function resolveStyle(array $s, array $colors): array
    {
        $out = $s;
        $color = '#ffffff';
        if (!empty($s['colorRole']) && isset($colors[$s['colorRole']])) {
            $color = $colors[$s['colorRole']];
        } elseif (!empty($s['color'])) {
            $color = $s['color'];
        }
        $out['color'] = $color;
        return $out;
    }

    /** @return array<string,string> id => #hex */
    private static function paletteMap(array $palette): array
    {
        $m = [];
        foreach ($palette as $p) {
            $m[$p['id']] = $p['color'];
        }
        return $m;
    }

    private static function emptyDesign(): array
    {
        return ['palette' => [], 'styles' => [], 'elements' => []];
    }

    private static function cleanId($v): string
    {
        $v = (string)$v;
        return preg_match('/^[A-Za-z0-9_-]{1,40}$/', $v) === 1 ? $v : '';
    }

    private static function cleanText($v, int $max = 80): string
    {
        $v = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)$v) ?? '');
        return mb_substr($v, 0, $max);
    }

    private static function cleanColor($v): ?string
    {
        $v = strtolower(trim((string)$v));
        if (preg_match('/^#([0-9a-f]{3})$/', $v, $m)) {
            return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $v) === 1 ? $v : null;
    }

    private static function uniqueId(string $id, array &$seen): string
    {
        if ($id === '' || isset($seen[$id])) {
            do {
                $id = Storage::generateId(6);
            } while (isset($seen[$id]));
        }
        $seen[$id] = true;
        return $id;
    }

    /** Bereinigt ein beliebiges Eingabe-Design auf die gültige Form. @return array{palette:list,styles:list,elements:list} */
    public static function normalize(array $in): array
    {
        $palette = [];
        $seen = [];
        foreach (array_slice(array_values((array)($in['palette'] ?? [])), 0, self::MAX_PALETTE) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $color = self::cleanColor($p['color'] ?? '');
            if ($color === null) {
                continue;
            }
            $id = self::uniqueId(self::cleanId($p['id'] ?? ''), $seen);
            $palette[] = ['id' => $id, 'name' => self::cleanText($p['name'] ?? '') ?: $id, 'color' => $color];
        }
        $roleIds = array_column($palette, 'id');

        $styles = [];
        $seen = [];
        foreach (array_slice(array_values((array)($in['styles'] ?? [])), 0, self::MAX_STYLES) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $id = self::uniqueId(self::cleanId($s['id'] ?? ''), $seen);
            $align = (string)($s['align'] ?? 'left');
            $row = [
                'id' => $id,
                'name' => self::cleanText($s['name'] ?? '') ?: $id,
                'fontFamily' => self::cleanText($s['fontFamily'] ?? '', 120) ?: 'Open Sans',
                'fontSize' => max(1, min(1000, (int)($s['fontSize'] ?? 32))),
                'fontWeight' => ($s['fontWeight'] ?? '') === 'bold' ? 'bold' : 'normal',
                'italic' => !empty($s['italic']),
                'underline' => !empty($s['underline']),
                'strikethrough' => !empty($s['strikethrough']),
                'uppercase' => !empty($s['uppercase']),
                'smallCaps' => !empty($s['smallCaps']),
                'align' => in_array($align, self::ALIGNS, true) ? $align : 'left',
            ];
            if (isset($s['lineHeight']) && is_numeric($s['lineHeight'])) {
                $row['lineHeight'] = max(0.5, min(5.0, (float)$s['lineHeight']));
            }
            if (isset($s['letterSpacing']) && is_numeric($s['letterSpacing'])) {
                $row['letterSpacing'] = max(-1.0, min(5.0, (float)$s['letterSpacing']));
            }
            if (isset($s['bullet']) && isset(self::BULLETS[(string)$s['bullet']]) && (string)$s['bullet'] !== 'disc') {
                $row['bullet'] = (string)$s['bullet'];
            }
            if (isset($s['quotes']) && isset(self::QUOTES[(string)$s['quotes']])) {
                $row['quotes'] = (string)$s['quotes'];
            }
            foreach (['w', 'h'] as $k) {
                if (isset($s[$k]) && is_numeric($s[$k])) {
                    $row[$k] = max(1, min(20000, (int)$s[$k]));
                }
            }
            $role = (string)($s['colorRole'] ?? '');
            $color = self::cleanColor($s['color'] ?? '');
            if ($role !== '' && in_array($role, $roleIds, true)) {
                $row['colorRole'] = $role;
            } else {
                $row['color'] = $color ?? '#ffffff';
            }
            $styles[] = $row;
        }
        $styleIds = array_column($styles, 'id');

        $elements = [];
        $seen = [];
        foreach (array_slice(array_values((array)($in['elements'] ?? [])), 0, self::MAX_ELEMENTS) as $e) {
            if (!is_array($e)) {
                continue;
            }
            $id = self::uniqueId(self::cleanId($e['id'] ?? ''), $seen);
            $role = preg_match('/^[A-Za-z0-9_]{1,40}$/', (string)($e['role'] ?? '')) === 1 ? strtolower((string)$e['role']) : '';   // klein: LayoutSet::canonicalLogosRole schreibt ebenfalls klein
            $styleId = (string)($e['styleId'] ?? '');
            $elements[] = [
                'id' => $id,
                'name' => self::cleanText($e['name'] ?? '') ?: $id,
                'role' => $role,
                'styleId' => in_array($styleId, $styleIds, true) ? $styleId : '',
            ];
        }
        return ['palette' => $palette, 'styles' => $styles, 'elements' => $elements];
    }

    /** Einmaliger Aufbau aus globalen Textvorlagen, Element-Verknüpfungen und festen Rollen. */
    private static function buildFromLegacy(array $setMeta, string $setId = ''): array
    {
        $tpls = TextTemplate::listAll();
        if (!$tpls) {
            $tpls = TextTemplate::seedDefaults();
        }

        // Palette: Quelle sind die echten Farben des Sets (Text-Objekte und Hintergründe der Layout-Folien), erst danach die
        // globalen Textvorlagen. Häufigste Textfarbe = Text, weitere der Reihe nach = Akzente, häufigster Hintergrund = Hintergrund.
        $count = [];
        $bgCount = [];
        if ($setId !== '') {
            $raw = Storage::read(Presentation::dir($setId) . '/slides.json', ['slides' => []]);
            foreach ((array)($raw['slides'] ?? []) as $sl) {
                $bg = is_array($sl) && is_array($sl['background'] ?? null) && ($sl['background']['type'] ?? '') === 'color'
                    ? self::cleanColor($sl['background']['value'] ?? '') : null;
                if ($bg !== null) {
                    $bgCount[$bg] = ($bgCount[$bg] ?? 0) + 1;
                }
                foreach ((array)($sl['objects'] ?? []) as $o) {
                    $c = is_array($o) && ($o['type'] ?? '') === 'text' ? self::cleanColor($o['color'] ?? '') : null;
                    if ($c !== null) {
                        $count[$c] = ($count[$c] ?? 0) + 1;
                    }
                }
            }
        }
        if (!$count) {
            foreach ($tpls as $t) {
                $c = self::cleanColor($t['color'] ?? '');
                if ($c !== null) {
                    $count[$c] = ($count[$c] ?? 0) + 1;
                }
            }
        }
        arsort($count);
        arsort($bgCount);
        $text = array_key_first($count) ?? '#ffffff';
        $background = array_key_first($bgCount) ?? '#111111';
        $others = [];
        foreach (array_keys($count) as $c) {
            if ($c !== $text && $c !== $background) {
                $others[] = $c;
            }
        }
        foreach ($tpls as $t) {
            $c = self::cleanColor($t['color'] ?? '');
            if ($c !== null && $c !== $text && $c !== $background && !in_array($c, $others, true)) {
                $others[] = $c;
            }
        }
        $quote = '#aaaaaa';
        $palette = [
            ['id' => 'background', 'name' => t('design.color_background'), 'color' => $background],
            ['id' => 'text', 'name' => t('design.color_text'), 'color' => $text],
            ['id' => 'accent1', 'name' => t('design.color_accent1'), 'color' => $others[0] ?? '#94c2dc'],
            ['id' => 'accent2', 'name' => t('design.color_accent2'), 'color' => $others[1] ?? '#f2c14e'],
            ['id' => 'quote', 'name' => t('design.color_quote'), 'color' => $quote],
        ];
        $byColor = [];
        foreach ($palette as $p) {
            if ($p['id'] !== 'background') {   // Hintergrund ist nie Farbrolle eines Stils (sonst verdrängt #111111 die Rolle «Text»)
                $byColor[$p['color']] ??= $p['id'];
            }
        }

        $styles = [];
        foreach ($tpls as $t) {
            if (!is_array($t) || ($t['id'] ?? '') === '') {
                continue;
            }
            $row = $t;
            $c = self::cleanColor($t['color'] ?? '');
            unset($row['color'], $row['isFallback']);
            if ($c !== null && isset($byColor[$c])) {
                $row['colorRole'] = $byColor[$c];
            } else {
                $row['color'] = $c ?? '#ffffff';
            }
            $styles[] = $row;
        }
        $base = $styles[0] ?? [];
        foreach ($styles as $s) {
            if ($s['id'] === TextTemplate::FALLBACK_ID) {
                $base = $s;
            }
        }
        // Stil für Zitat (Rolle lighttext), bisher nur Farbe/Kursiv im Layout.
        unset($base['colorRole'], $base['color']);
        $quoteId = 'quote';
        $taken = array_column($styles, 'id');
        for ($n = 2; in_array($quoteId, $taken, true); $n++) {   // Alt-Vorlage mit gleicher id nicht überschreiben lassen
            $quoteId = 'quote' . $n;
        }
        $styles[] = array_merge($base, [
            'id' => $quoteId, 'name' => t('design.style_quote'), 'italic' => true, 'colorRole' => 'quote',
        ]);

        $links = LayoutSet::elementTextLinks($setMeta);
        $styleIds = array_column($styles, 'id');
        $elements = [];
        $names = [
            'lighttext' => t('design.element_quote'),
            'scripture_verse' => t('design.element_verse'),
            'scripture_ref' => t('design.element_verse_ref'),
        ];
        foreach (ElementLink::allRoles() as $role) {
            $sid = (string)($links[$role] ?? '');
            if ($role === 'lighttext' && $sid === '') {   // bestehende Verknüpfung des Sets bleibt
                $sid = $quoteId;
            }
            if ($sid !== '' && !in_array($sid, $styleIds, true)) {
                $sid = '';
            }
            $label = $names[$role] ?? t('logos.role_' . $role);
            $elements[] = ['id' => $role, 'name' => $label, 'role' => $role, 'styleId' => $sid];
        }
        return self::normalize(['palette' => $palette, 'styles' => $styles, 'elements' => $elements]);
    }
}
