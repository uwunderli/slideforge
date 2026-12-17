<?php
/**
 * Verwaltung von Präsentationen: Metadaten, Zugriffsrechte (ACL), öffentliche Links.
 * Jede Präsentation lebt in data/presentations/<id>/ mit meta.json, acl.json, slides.json
 */
class Presentation
{
    public static function dir(string $id): string
    {
        return PRESENTATIONS_PATH . '/' . $id;
    }

    public static function exists(string $id): bool
    {
        // ID validieren, um Path-Traversal zu verhindern (nur Hex erlaubt, siehe generateId)
        if (!preg_match('/^[a-f0-9]+$/', $id)) {
            return false;
        }
        return is_dir(self::dir($id));
    }

    public static function create(string $ownerId, string $title, int $width, int $height, bool $isTemplate = false): string
    {
        $id = Storage::generateId(8);
        $dir = self::dir($id);
        mkdir($dir, 0770, true);
        mkdir($dir . '/assets', 0770, true);

        Storage::write($dir . '/meta.json', [
            'id' => $id,
            'owner_id' => $ownerId,
            'title' => $title !== '' ? $title : 'Unbenannte Präsentation',
            'width' => $width,
            'height' => $height,
            'presentation_duration' => 30,
            'safe_margin' => 100,
            'timebar_stops' => [
                ['pct' => 0, 'color' => '#4caf6b'],
                ['pct' => 60, 'color' => '#d9c23a'],
                ['pct' => 90, 'color' => '#dd8a2e'],
                ['pct' => 100, 'color' => '#d9483a'],
            ],
            'show_progress' => true,
            'show_controls' => false,
            'is_template' => $isTemplate,
            'template_shared' => false,
            'template_order' => microtime(true),
            'archived' => false,
            'created_at' => date('c'),
            'updated_at' => date('c'),
        ]);

        Storage::write($dir . '/acl.json', [
            'shares' => [],
            'public' => [
                'enabled' => false,
                'token' => null,
                'permission' => 'view',
            ],
        ]);

        // Platzhalter für Phase 2 (Editor)
        Storage::write($dir . '/slides.json', [
            'slides' => [
                [
                    'id' => Storage::generateId(4),
                    'background' => ['type' => 'color', 'value' => '#111111'],
                    'transition' => 'slide',
                    'objects' => [],
                ],
            ],
        ]);

        return $id;
    }

    /** Erstellt eine Folienvorlage (technisch eine Präsentation mit genau einer Folie, is_template=true). */
    public static function createTemplate(string $ownerId, string $title): string
    {
        return self::create($ownerId, $title, DEFAULT_SLIDE_WIDTH, DEFAULT_SLIDE_HEIGHT, true);
    }

    public static function isTemplate(string $id): bool
    {
        $meta = self::getMeta($id);
        return $meta !== null && !empty($meta['is_template']);
    }

    /** Dupliziert eine Folienvorlage komplett (Folien + referenzierte Bilder) als neue, eigenständige Vorlage. */
    public static function duplicateTemplate(string $id, string $ownerId): string
    {
        $meta = self::getMeta($id);
        if (!$meta || empty($meta['is_template'])) {
            throw new RuntimeException('Keine Folienvorlage.');
        }
        $newId = self::create($ownerId, $meta['title'] . ' (Kopie)', (int)$meta['width'], (int)$meta['height'], true);

        // Bild-Dateien 1:1 in den neuen Vorlagen-Ordner kopieren
        $srcAssets = self::dir($id) . '/assets';
        $dstAssets = self::dir($newId) . '/assets';
        if (is_dir($srcAssets)) {
            foreach (glob($srcAssets . '/*') ?: [] as $file) {
                copy($file, $dstAssets . '/' . basename($file));
            }
        }

        // Folien kopieren, dabei alle Bild-URLs von der alten auf die neue Präsentations-ID umschreiben
        // (Dateinamen bleiben gleich, nur die id= im asset.php-Link muss sich ändern).
        $slidesData = Storage::read(self::dir($id) . '/slides.json', ['slides' => []]);
        $json = json_encode($slidesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = str_replace('asset.php?id=' . urlencode($id) . '&', 'asset.php?id=' . urlencode($newId) . '&', $json);
        $slidesData = json_decode($json, true) ?? ['slides' => []];
        Storage::write(self::dir($newId) . '/slides.json', $slidesData);

        return $newId;
    }

    public static function setTemplateShared(string $id, bool $shared): void
    {
        self::updateMeta($id, ['template_shared' => $shared]);
    }

    /**
     * Alle Folienvorlagen, die ein User verwenden darf: eigene + von anderen freigegebene. Hat die Person einen Vorlagen-Ordner in FileForge
     * gewählt (4.36.0), kommen ihre Vorlagen (nur Folien-Sets) ausschliesslich aus diesem Ordner (Arbeitskopien, `ff_ref` gesetzt).
     */
    public static function listTemplatesForUser(string $userId): array
    {
        [$mine, $shared] = self::listLocalTemplatesForUser($userId);
        if (TemplateStore::dir($userId) === null) {
            return [$mine, $shared];
        }
        // 4.53.0 (Urs 17.12.2026): mit gewähltem Vorlagen-Ordner kommen die Vorlagen nur noch aus diesem Ordner (alles Folien-Sets);
        // lokale Altbestände und freigegebene lokale Vorlagen mischen sich nicht mehr unter.
        return [TemplateStore::items($userId), []];
    }

    /** Lokale (SlideForge-Speicher) Vorlagen: eigene + freigegebene, ohne Vorlagen-Ordner. */
    public static function listLocalTemplatesForUser(string $userId): array
    {
        $mine = [];
        $shared = [];
        if (!is_dir(PRESENTATIONS_PATH)) {
            return [$mine, $shared];
        }
        foreach (scandir(PRESENTATIONS_PATH) as $id) {
            if ($id === '.' || $id === '..') continue;
            $meta = self::getMeta($id);
            if (!$meta || empty($meta['is_template'])) continue;
            if ($meta['owner_id'] === $userId) {
                $mine[] = $meta;
            } elseif (!empty($meta['template_shared'])) {
                $shared[] = $meta;
            }
        }
        // Eigene Reihenfolge per Drag & Drop (template_order) hat Vorrang; ältere Vorlagen
        // ohne dieses Feld fallen auf das Änderungsdatum zurück (neueste zuerst).
        $sortFn = fn($a, $b) => ($a['template_order'] ?? 0) <=> ($b['template_order'] ?? 0)
            ?: strcmp($b['updated_at'], $a['updated_at']);
        usort($mine, $sortFn);
        usort($shared, $sortFn);
        return [$mine, $shared];
    }

    public static function getMeta(string $id): ?array
    {
        if (!self::exists($id)) {
            return null;
        }
        return Storage::read(self::dir($id) . '/meta.json', null);
    }

    public static function updateMeta(string $id, array $fields): void
    {
        Storage::update(self::dir($id) . '/meta.json', function ($meta) use ($fields) {
            foreach ($fields as $k => $v) {
                $meta[$k] = $v;
            }
            $meta['updated_at'] = date('c');
            return $meta;
        });
    }

    public static function getAcl(string $id): array
    {
        return Storage::read(self::dir($id) . '/acl.json', [
            'shares' => [],
            'public' => ['enabled' => false, 'token' => null, 'permission' => 'view'],
        ]);
    }

    public static function delete(string $id, bool $force = false): bool
    {
        $dir = self::dir($id);
        if (!is_dir($dir)) {
            return true;
        }
        if (!$force && self::isDefaultLayoutSet($id)) {
            return false;   // 4.42.0: die Standardvorlage ist nicht löschbar
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->isDir()) {
                if (!@rmdir($path)) {
                    return false;
                }
            } elseif (!@unlink($path)) {
                return false;
            }
        }
        return @rmdir($dir);
    }

    /**
     * Ermittelt die Berechtigung eines Users auf eine Präsentation.
     * Rückgabe: 'owner' | 'edit' | 'view' | null (kein Zugriff)
     */
    public static function checkPermission(string $id, ?string $userId): ?string
    {
        $meta = self::getMeta($id);
        if (!$meta) {
            return null;
        }
        if ($userId !== null && $meta['owner_id'] === $userId) {
            return 'owner';
        }
        if ($userId === null) {
            return null;
        }
        $acl = self::getAcl($id);
        foreach ($acl['shares'] as $share) {
            if ($share['user_id'] === $userId) {
                return $share['permission']; // 'edit' oder 'view'
            }
        }
        return null;
    }

    public static function canView(string $id, ?string $userId): bool
    {
        return in_array(self::checkPermission($id, $userId), ['owner', 'edit', 'view'], true);
    }

    public static function canEdit(string $id, ?string $userId): bool
    {
        return in_array(self::checkPermission($id, $userId), ['owner', 'edit'], true);
    }

    /** Liste aller Präsentationen, aufgeteilt in eigene und geteilte, für ein Dashboard. */
    public static function listForUser(string $userId): array
    {
        $owned = [];
        $shared = [];

        if (!is_dir(PRESENTATIONS_PATH)) {
            return [$owned, $shared];
        }

        foreach (scandir(PRESENTATIONS_PATH) as $id) {
            if ($id === '.' || $id === '..') continue;
            $meta = self::getMeta($id);
            if (!$meta || !empty($meta['is_template'])) continue;

            if ($meta['owner_id'] === $userId) {
                $owned[] = $meta;
            } else {
                $acl = self::getAcl($id);
                foreach ($acl['shares'] as $share) {
                    if ($share['user_id'] === $userId) {
                        $meta['my_permission'] = $share['permission'];
                        $shared[] = $meta;
                        break;
                    }
                }
            }
        }

        usort($owned, fn($a, $b) => strcmp($b['updated_at'], $a['updated_at']));
        usort($shared, fn($a, $b) => strcmp($b['updated_at'], $a['updated_at']));

        return [$owned, $shared];
    }

    public static function addShare(string $id, string $targetUserId, string $targetUsername, string $permission): void
    {
        $permission = in_array($permission, ['view', 'edit'], true) ? $permission : 'view';
        Storage::update(self::dir($id) . '/acl.json', function ($acl) use ($targetUserId, $targetUsername, $permission) {
            // Bestehenden Eintrag entfernen (falls Update der Berechtigung)
            $acl['shares'] = array_values(array_filter($acl['shares'], fn($s) => $s['user_id'] !== $targetUserId));
            $acl['shares'][] = [
                'user_id' => $targetUserId,
                'username' => $targetUsername,
                'permission' => $permission,
            ];
            return $acl;
        });
    }

    /** Findet eine Präsentations-ID anhand des öffentlichen Tokens. */
    public static function getSlides(string $id): array
    {
        $data = Storage::read(self::dir($id) . '/slides.json', ['slides' => []]);
        // 4.42.0: Text-Objekte mit styleId folgen dem Design des Sets (eigenes Set, zugewiesenes Set oder Standardvorlage).
        try {
            return Design::applyToSlides($data, Design::setIdFor($id));
        } catch (Throwable $e) {
            if (class_exists('HubFehlerLog')) {
                HubFehlerLog::melden($e);   // Folien erscheinen dann ohne Design-Angleich, nicht still
            }
            return $data;
        }
    }

    public static function defaultSlide(): array
    {
        return [
            'id' => Storage::generateId(4),
            'background' => ['type' => 'color', 'value' => '#111111'],
            'transition' => 'slide',
            'objects' => [],
        ];
    }

    /** Ersetzt eine einzelne Folie (Hintergrund + Objekte) an gegebenem Index. */
    /**
     * $slideId (Folien-Id) ist massgeblich. Nur wenn sie fehlt, gilt $index —
     * Rückfall für Browser mit altem, zwischengespeichertem JavaScript.
     * Passt die Id zu keiner Folie, wird NICHTS geschrieben: lieber ein
     * verlorener Speichervorgang als ein Schreiben auf die falsche Folie.
     */
    /** Rollen-Kennungen (`setRole`, `logosRole`) an Objekten auf `[a-z0-9_]{1,40}` begrenzen, sonst entfernen (sie erscheinen als Wert und Name in Listen des Editors). */
    private static function cleanRoles(array $objects): array
    {
        foreach ($objects as $k => $o) {
            if (!is_array($o)) {
                continue;
            }
            foreach (['setRole', 'logosRole'] as $f) {
                if (array_key_exists($f, $o) && (!is_string($o[$f]) || preg_match('/^[A-Za-z0-9_]{1,40}\z/', $o[$f]) !== 1)) {
                    unset($o[$f]);
                }
            }
            foreach (['objects', 'children'] as $c) {
                if (isset($o[$c]) && is_array($o[$c])) {
                    $o[$c] = self::cleanRoles($o[$c]);
                }
            }
            $objects[$k] = $o;
        }
        return $objects;
    }

    public static function saveSlide(string $id, int $index, array $background, array $objects, ?string $transition = null, $autoAdvance = null, ?string $notes = null, ?string $layoutKey = null, ?string $label = null, ?string $layoutSetSlideId = null, ?string $slideId = null): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($index, $slideId, $background, $objects, $transition, $autoAdvance, $notes, $layoutKey, $label, $layoutSetSlideId) {
            $index = self::resolveSlideIndex($data, $slideId, $index);
            if ($index === null || !isset($data['slides'][$index])) {
                return $data;
            }
            $data['slides'][$index]['background'] = $background;
            $data['slides'][$index]['objects'] = self::cleanRoles($objects);
            if ($transition !== null) {
                $data['slides'][$index]['transition'] = $transition;
            }
            if ($autoAdvance !== null) {
                $data['slides'][$index]['autoAdvance'] = max(0, (int)$autoAdvance);
            }
            if ($notes !== null) {
                $data['slides'][$index]['notes'] = $notes;
            }
            if ($layoutKey !== null) {
                if ($layoutKey === '') {
                    unset($data['slides'][$index]['layoutKey']);
                } else {
                    $data['slides'][$index]['layoutKey'] = $layoutKey;
                }
            }
            if ($label !== null) {
                if ($label === '') {
                    unset($data['slides'][$index]['label']);
                } else {
                    $data['slides'][$index]['label'] = $label;
                }
            }
            if ($layoutSetSlideId !== null) {
                if ($layoutSetSlideId === '') {
                    unset($data['slides'][$index]['layoutSetSlideId']);
                } else {
                    $data['slides'][$index]['layoutSetSlideId'] = $layoutSetSlideId;
                }
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    /** Index der Folie mit dieser Id; null wenn die Id gesetzt ist, aber nicht vorkommt. */
    private static function resolveSlideIndex(array $data, ?string $slideId, int $fallbackIndex): ?int
    {
        $slideId = trim((string)$slideId);
        if ($slideId === '') {
            return $fallbackIndex;
        }
        foreach ($data['slides'] as $i => $s) {
            if ((string)($s['id'] ?? '') === $slideId) {
                return (int)$i;
            }
        }
        return null;
    }

    public static function saveSlideLabel(string $id, int $index, string $label): array
    {
        $label = trim($label);
        $isLayoutSet = LayoutSet::isLayoutSet($id);
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($index, $label, $id, $isLayoutSet) {
            if (!isset($data['slides'][$index])) {
                return $data;
            }
            if ($label === '') {
                unset($data['slides'][$index]['label']);
            } else {
                $data['slides'][$index]['label'] = $label;
            }
            if ($isLayoutSet && $label !== '') {
                $currentKey = trim((string)($data['slides'][$index]['layoutKey'] ?? ''));
                if ($currentKey === '' || str_starts_with($currentKey, 'slide_')) {
                    $data['slides'][$index]['layoutKey'] = LayoutSet::assignLayoutKeyForSlide(
                        $id,
                        $data['slides'][$index],
                        LayoutSet::layoutKeyFromTitle($label)
                    );
                }
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        if ($isLayoutSet) {
            LayoutSet::syncLayoutMap($id);
        }
        return $result;
    }

    /** Folie wird beim Präsentieren übersprungen, bleibt aber im Editor sichtbar. */
    public static function isSlidePresentDisabled(array $slide): bool
    {
        return !empty($slide['presentDisabled']);
    }

    /** @return bool[] */
    public static function slidePresentDisabledFlags(array $slidesData): array
    {
        return array_map(
            fn($slide) => self::isSlidePresentDisabled($slide),
            $slidesData['slides'] ?? []
        );
    }

    /** Nächste aktive Folie in Richtung $direction (-1 oder 1), ausgehend von $from (ohne $from). */
    public static function nearestPresentEnabledIndex(array $flags, int $from, int $direction): ?int
    {
        $n = count($flags);
        if ($n === 0 || ($direction !== -1 && $direction !== 1)) {
            return null;
        }
        $i = $from;
        while (true) {
            $i += $direction;
            if ($i < 0 || $i >= $n) {
                return null;
            }
            if (!$flags[$i]) {
                return $i;
            }
        }
    }

    public static function nextPresentEnabledIndex(array $flags, int $from): ?int
    {
        return self::nearestPresentEnabledIndex($flags, $from, 1);
    }

    /** Startfolie auf nächste präsentierbare Folie legen, falls $start deaktiviert ist. */
    public static function normalizePresentStartIndex(array $flags, int $start): int
    {
        if ($flags === []) {
            return 0;
        }
        $start = max(0, min(count($flags) - 1, $start));
        // $flags[$i] === true → Folie deaktiviert. Nur dann ausweichen.
        if (!empty($flags[$start])) {
            $next = self::nearestPresentEnabledIndex($flags, $start, 1);
            if ($next !== null) {
                return $next;
            }
            $prev = self::nearestPresentEnabledIndex($flags, $start, -1);
            if ($prev !== null) {
                return $prev;
            }
        }
        return $start;
    }

    public static function toggleSlidePresentDisabled(string $id, int $index): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($index) {
            if (!isset($data['slides'][$index])) {
                return $data;
            }
            $slide = &$data['slides'][$index];
            if (self::isSlidePresentDisabled($slide)) {
                unset($slide['presentDisabled']);
            } else {
                $slide['presentDisabled'] = true;
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    /** Übergang für ausgewählte Folien-Indizes setzen (Editor-Raster, Batch). */
    public static function applyTransitionToSlides(string $id, array $indices, string $transition, ?int $autoAdvance = null): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($indices, $transition, $autoAdvance) {
            foreach ($indices as $index) {
                $index = (int)$index;
                if (!isset($data['slides'][$index])) {
                    continue;
                }
                $data['slides'][$index]['transition'] = $transition;
                if ($autoAdvance !== null) {
                    $data['slides'][$index]['autoAdvance'] = max(0, $autoAdvance);
                }
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    /**
     * Hintergrund auf mehrere Folien (Urs 29.11. «Mehrfachzuweisung ermöglichen»), Folien über ihre Kennung.
     * $background: ganzer Hintergrund, nur Bild/Video mit Quelle (type, value, optional mediaRef); Filter und Ausschnitt entfallen.
     * $felder: nur `bildFilter` (Bild- und Video-Hintergründe) und/oder `ausschnitt` (Bild/Video); null = entfernen, fehlender Schlüssel =
     * unverändert; Werte normalisiert wie im Renderer (SlideRenderer::bildFilterOf/ausschnittOf). 4.20.0: `spiegelH`/`spiegelV`
     * (true = gespiegelt, sonst Feld entfernen).
     *
     * @return array{0:array,1:list<string>} Folien und Kennungen der geänderten Folien
     */
    public static function applyBackgroundToSlides(string $id, array $ids, ?array $background, ?array $felder): array
    {
        $neu = null;
        if ($background !== null) {
            $typ = $background['type'] ?? '';
            $wert = $background['value'] ?? '';
            if (!in_array($typ, ['image', 'video'], true) || !is_string($wert) || $wert === '' || strlen($wert) > 2048) {
                return [Storage::read(self::dir($id) . '/slides.json', ['slides' => []]), []];
            }
            $neu = ['type' => $typ, 'value' => $wert];
            if (is_string($background['mediaRef'] ?? null) && $background['mediaRef'] !== '' && strlen($background['mediaRef']) <= 256) {
                $neu['mediaRef'] = $background['mediaRef'];
            }
        }
        $setzeFilter = $felder !== null && array_key_exists('bildFilter', $felder);
        $setzeAus = $felder !== null && array_key_exists('ausschnitt', $felder);
        $filter = $setzeFilter ? SlideRenderer::bildFilterOf($felder['bildFilter']) : null;
        $aus = $setzeAus ? SlideRenderer::ausschnittOf($felder['ausschnitt']) : null;
        $spiegel = [];
        foreach (['spiegelH', 'spiegelV'] as $k) {
            if ($felder !== null && array_key_exists($k, $felder)) {
                $spiegel[$k] = $felder[$k] === true;
            }
        }
        $gewollt = array_flip($ids);
        $geaendert = [];
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($gewollt, $neu, $setzeFilter, $setzeAus, $filter, $aus, $spiegel, &$geaendert) {
            foreach ($data['slides'] ?? [] as $i => $slide) {
                $sid = is_string($slide['id'] ?? null) ? $slide['id'] : '';
                if ($sid === '' || !isset($gewollt[$sid])) {
                    continue;
                }
                if ($neu !== null) {
                    $data['slides'][$i]['background'] = $neu;
                    $geaendert[] = $sid;
                    continue;
                }
                $bg = is_array($slide['background'] ?? null) ? $slide['background'] : [];
                $typ = $bg['type'] ?? '';
                if (!in_array($typ, ['image', 'video'], true) || empty($bg['value'])) {
                    continue;
                }
                if ($setzeFilter) {   // 4.18.1: auch Hintergrund-Videos
                    if ($filter !== null) {
                        $bg['bildFilter'] = $filter;
                    } else {
                        unset($bg['bildFilter']);
                    }
                }
                if ($setzeAus) {
                    if ($aus !== null) {
                        $bg['ausschnitt'] = $aus;
                    } else {
                        unset($bg['ausschnitt']);
                    }
                }
                foreach ($spiegel as $k => $an) {   // 4.20.0
                    if ($an) {
                        $bg[$k] = true;
                    } else {
                        unset($bg[$k]);
                    }
                }
                $data['slides'][$i]['background'] = $bg;
                $geaendert[] = $sid;
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return [$result, $geaendert];
    }

    /** Übergang und optional Auto-Weiter für alle Folien (Editor-Raster). */
    public static function applyTransitionToAll(string $id, string $transition, ?int $autoAdvance = null): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($transition, $autoAdvance) {
            foreach ($data['slides'] as &$slide) {
                $slide['transition'] = $transition;
                if ($autoAdvance !== null) {
                    $slide['autoAdvance'] = max(0, $autoAdvance);
                }
            }
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    // ---------- Live-Position (für Präsentationsmodus + folgenden öffentlichen Link) ----------

    /** Reihenfolge der Uhr-Anzeigen im Präsentationsmodus (Klick wechselt zur nächsten). */
    public static function defaultClockOrder(): array
    {
        return ['analog', 'digital', 'studio'];
    }

    public static function normalizeClockOrder($order): array
    {
        $allowed = self::defaultClockOrder();
        if (!is_array($order)) {
            return $allowed;
        }
        $result = [];
        foreach ($order as $item) {
            if (is_string($item) && in_array($item, $allowed, true) && !in_array($item, $result, true)) {
                $result[] = $item;
            }
        }
        foreach ($allowed as $item) {
            if (!in_array($item, $result, true)) {
                $result[] = $item;
            }
        }
        return $result;
    }

    public static function defaultTimebarStops(): array
    {
        return [
            ['pct' => 0, 'color' => '#4caf6b'],
            ['pct' => 60, 'color' => '#d9c23a'],
            ['pct' => 90, 'color' => '#dd8a2e'],
            ['pct' => 100, 'color' => '#d9483a'],
        ];
    }

    public static function normalizeTimebarStops($stops): array
    {
        $defaults = self::defaultTimebarStops();
        if (!is_array($stops) || empty($stops)) {
            return $defaults;
        }
        $parsed = [];
        foreach ($stops as $s) {
            if (!is_array($s) || !isset($s['color']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $s['color'])) {
                continue;
            }
            $parsed[] = [
                'pct' => max(0, min(100, (float)($s['pct'] ?? 0))),
                'color' => $s['color'],
            ];
        }
        if (count($parsed) < 2) {
            return $defaults;
        }
        usort($parsed, fn($a, $b) => $a['pct'] <=> $b['pct']);
        $parsed[0]['pct'] = 0;
        $parsed[count($parsed) - 1]['pct'] = 100;
        return $parsed;
    }

    /**
     * Legt die mitgelieferten Standard-Folienvorlagen an (aus seed/templates/) - wird einmalig
     * aufgerufen, wenn der allererste Benutzer (automatisch Admin) registriert wird.
     * Vorlagen sind zunächst privat (nur Admin); „Für alle freigeben“ bewusst manuell.
     */
    public static function seedDefaultTemplates(string $ownerId): void
    {
        self::removeAllSlideTemplates();

        $seedDir = BASE_PATH . '/seed/templates';
        if (!is_dir($seedDir)) {
            return;
        }

        $entries = [];
        foreach (scandir($seedDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $metaPath = $seedDir . '/' . $entry . '/meta.json';
            $slidesPath = $seedDir . '/' . $entry . '/slides.json';
            if (!is_file($metaPath) || !is_file($slidesPath)) {
                continue;
            }
            $seedMeta = json_decode((string)file_get_contents($metaPath), true);
            if (!is_array($seedMeta)) {
                continue;
            }
            $entries[] = ['id' => $entry, 'meta' => $seedMeta, 'slidesPath' => $slidesPath];
        }

        usort($entries, fn($a, $b) => ($a['meta']['template_order'] ?? 0) <=> ($b['meta']['template_order'] ?? 0));

        foreach ($entries as $entry) {
            self::importSeedTemplate($ownerId, $entry['id'], $entry['meta'], $entry['slidesPath']);
        }

        self::seedDefaultLayoutSets($ownerId);
    }

    /**
     * Legt mitgelieferte Standard-Folien-Sets an (seed/layout-sets/) — freigegeben für alle.
     */
    public static function seedDefaultLayoutSets(string $ownerId): void
    {
        self::setDefaultTemplate('');
        self::removeAllLayoutSets();

        $seedDir = BASE_PATH . '/seed/layout-sets';
        if (!is_dir($seedDir)) {
            return;
        }

        $entries = [];
        foreach (scandir($seedDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $metaPath = $seedDir . '/' . $entry . '/meta.json';
            $slidesPath = $seedDir . '/' . $entry . '/slides.json';
            if (!is_file($metaPath) || !is_file($slidesPath)) {
                continue;
            }
            $seedMeta = json_decode((string)file_get_contents($metaPath), true);
            if (!is_array($seedMeta) || empty($seedMeta['is_layout_set'])) {
                continue;
            }
            $entries[] = ['id' => $entry, 'meta' => $seedMeta, 'slidesPath' => $slidesPath];
        }

        usort($entries, fn($a, $b) => ($a['meta']['template_order'] ?? 0) <=> ($b['meta']['template_order'] ?? 0));

        foreach ($entries as $entry) {
            $newId = self::importSeedLayoutSet($ownerId, $entry['id'], $entry['meta'], $entry['slidesPath']);
            if ($newId !== null && $entry['id'] === 'schlicht') {
                self::setDefaultTemplate($newId);   // 4.45.0: Zuordnung statt Marke in der meta.json
            }
        }
    }

    /**
     * Schreibt alle öffentlich freigegebenen Folienvorlagen aus data/presentations/ nach seed/templates/.
     * @return int Anzahl exportierter Vorlagen
     */
    public static function exportSharedTemplatesToSeed(): int
    {
        $seedDir = BASE_PATH . '/seed/templates';
        if (!is_dir($seedDir)) {
            mkdir($seedDir, 0770, true);
        }

        $shared = [];
        if (is_dir(PRESENTATIONS_PATH)) {
            foreach (scandir(PRESENTATIONS_PATH) as $id) {
                if ($id === '.' || $id === '..') {
                    continue;
                }
                $meta = self::getMeta($id);
                if ($meta && !empty($meta['is_template']) && !empty($meta['template_shared'])) {
                    $shared[] = $meta;
                }
            }
        }

        usort($shared, fn($a, $b) => ($a['template_order'] ?? 0) <=> ($b['template_order'] ?? 0));

        foreach (scandir($seedDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $seedDir . '/' . $entry;
            if (is_dir($path)) {
                self::removeDir($path);
            }
        }

        $count = 0;
        foreach ($shared as $meta) {
            $id = $meta['id'];
            $target = $seedDir . '/' . $id;
            mkdir($target, 0770, true);

            $seedMeta = [
                'title' => $meta['title'] ?? 'Vorlage',
                'width' => (int)($meta['width'] ?? DEFAULT_SLIDE_WIDTH),
                'height' => (int)($meta['height'] ?? DEFAULT_SLIDE_HEIGHT),
                'template_order' => (int)($meta['template_order'] ?? $count),
            ];
            file_put_contents(
                $target . '/meta.json',
                json_encode($seedMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
            );

            $slidesPath = self::dir($id) . '/slides.json';
            if (is_file($slidesPath)) {
                copy($slidesPath, $target . '/slides.json');
            }

            $srcAssets = self::dir($id) . '/assets';
            if (is_dir($srcAssets)) {
                $dstAssets = $target . '/assets';
                mkdir($dstAssets, 0770, true);
                foreach (glob($srcAssets . '/*') ?: [] as $file) {
                    if (is_file($file)) {
                        copy($file, $dstAssets . '/' . basename($file));
                    }
                }
            }

            $count++;
        }

        return $count;
    }

    /**
     * Importiert eine Seed-Präsentation (keine Vorlage) aus seed/<name>/.
     * @return string|null neue Präsentations-ID
     */
    public static function importSeedPresentation(string $ownerId, string $seedDir): ?string
    {
        $metaPath = $seedDir . '/meta.json';
        $slidesPath = $seedDir . '/slides.json';
        if (!is_file($metaPath) || !is_file($slidesPath)) {
            return null;
        }
        $seedMeta = json_decode((string)file_get_contents($metaPath), true);
        if (!is_array($seedMeta)) {
            return null;
        }
        $slidesData = json_decode((string)file_get_contents($slidesPath), true);
        if (!is_array($slidesData)) {
            return null;
        }

        $seedAssetId = (string)($seedMeta['seed_asset_id'] ?? basename($seedDir));

        $newId = self::create(
            $ownerId,
            $seedMeta['title'] ?? 'Showcase',
            (int)($seedMeta['width'] ?? DEFAULT_SLIDE_WIDTH),
            (int)($seedMeta['height'] ?? DEFAULT_SLIDE_HEIGHT),
            false
        );

        $seedAssets = $seedDir . '/assets';
        if (!is_dir($seedAssets)) {
            $parentAssets = dirname($seedDir) . '/assets';
            if (is_dir($parentAssets)) {
                $seedAssets = $parentAssets;
            }
        }
        $dstAssets = self::dir($newId) . '/assets';
        if (is_dir($seedAssets)) {
            foreach (glob($seedAssets . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    copy($file, $dstAssets . '/' . basename($file));
                }
            }
        }

        $json = json_encode($slidesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = str_replace('asset.php?id=' . urlencode($seedAssetId) . '&', 'asset.php?id=' . urlencode($newId) . '&', $json);
        $slidesData = json_decode($json, true) ?? ['slides' => []];
        Storage::write(self::dir($newId) . '/slides.json', $slidesData);

        if (!empty($seedMeta['public_link']['enabled'])) {
            $token = trim((string)($seedMeta['public_link']['token'] ?? ''));
            if ($token === '') {
                $token = Storage::generateId(12);
            }
            Storage::update(self::dir($newId) . '/acl.json', function ($acl) use ($token) {
                $acl['public'] = [
                    'enabled' => true,
                    'token' => $token,
                    'permission' => 'view',
                ];
                return $acl;
            });
        }

        $displayOpts = array_filter([
            'show_progress' => array_key_exists('show_progress', $seedMeta) ? (bool)$seedMeta['show_progress'] : null,
            'show_controls' => array_key_exists('show_controls', $seedMeta) ? (bool)$seedMeta['show_controls'] : null,
        ], fn ($v) => $v !== null);
        if ($displayOpts !== []) {
            self::updateMeta($newId, $displayOpts);
        }

        return $newId;
    }

    private static function importSeedTemplate(string $ownerId, string $seedId, array $seedMeta, string $slidesPath): void
    {
        $slidesData = json_decode((string)file_get_contents($slidesPath), true);
        if (!is_array($slidesData)) {
            return;
        }

        $newId = self::create(
            $ownerId,
            $seedMeta['title'] ?? 'Vorlage',
            (int)($seedMeta['width'] ?? DEFAULT_SLIDE_WIDTH),
            (int)($seedMeta['height'] ?? DEFAULT_SLIDE_HEIGHT),
            true
        );

        $seedAssets = BASE_PATH . '/seed/templates/' . $seedId . '/assets';
        $dstAssets = self::dir($newId) . '/assets';
        if (is_dir($seedAssets)) {
            foreach (glob($seedAssets . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    copy($file, $dstAssets . '/' . basename($file));
                }
            }
        }

        $json = json_encode($slidesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = str_replace('asset.php?id=' . urlencode($seedId) . '&', 'asset.php?id=' . urlencode($newId) . '&', $json);
        $slidesData = json_decode($json, true) ?? ['slides' => []];
        Storage::write(self::dir($newId) . '/slides.json', $slidesData);

        self::updateMeta($newId, [
            'template_shared' => false,
            'template_order' => $seedMeta['template_order'] ?? microtime(true),
        ]);
    }

    private static function importSeedLayoutSet(string $ownerId, string $seedId, array $seedMeta, string $slidesPath): ?string
    {
        $slidesData = json_decode((string)file_get_contents($slidesPath), true);
        if (!is_array($slidesData)) {
            return null;
        }

        $newId = self::create(
            $ownerId,
            $seedMeta['title'] ?? 'Folien-Set',
            (int)($seedMeta['width'] ?? DEFAULT_SLIDE_WIDTH),
            (int)($seedMeta['height'] ?? DEFAULT_SLIDE_HEIGHT),
            true
        );

        $seedAssets = BASE_PATH . '/seed/layout-sets/' . $seedId . '/assets';
        $dstAssets = self::dir($newId) . '/assets';
        if (is_dir($seedAssets)) {
            foreach (glob($seedAssets . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    copy($file, $dstAssets . '/' . basename($file));
                }
            }
        }

        $json = json_encode($slidesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = str_replace('asset.php?id=' . urlencode($seedId) . '&', 'asset.php?id=' . urlencode($newId) . '&', $json);
        $slidesData = json_decode($json, true) ?? ['slides' => []];
        $prepared = [];
        foreach ($slidesData['slides'] ?? [] as $slide) {
            if (is_array($slide)) {
                $prepared[] = LayoutSet::prepareLayoutSlide($slide);
            }
        }
        Storage::write(self::dir($newId) . '/slides.json', ['slides' => $prepared]);

        $metaUpdates = [
            'is_layout_set' => true,
            'template_shared' => !empty($seedMeta['template_shared']),
            'template_order' => $seedMeta['template_order'] ?? microtime(true),
        ];
        foreach ([
            'logosLayoutMap', 'logosLayoutSlideIds', 'logosNotesOrder', 'elementZones',
            'elementTextLinks', 'safe_margin',
        ] as $key) {
            if (array_key_exists($key, $seedMeta)) {
                $metaUpdates[$key] = $seedMeta[$key];
            }
        }
        self::updateMeta($newId, $metaUpdates);
        LayoutSet::syncLayoutMap($newId);
        return $newId;
    }

    /** Ist dies die Standardvorlage? Nicht löschbar, nicht umbenennbar (4.42.0, 4.45.0). */
    public static function isDefaultLayoutSet(string $id): bool
    {
        $meta = self::getMeta($id);
        return $meta !== null && !empty($meta['is_layout_set']) && self::defaultLayoutSetId() === $id;
    }

    /**
     * Die Standardvorlage («Schlicht», Entscheid 6 Urs 15.12.2026) steht als Zuordnung in der Instanz-Konfiguration (`default_template` in
     * data/config.json): eine FileForge-Ref (Datei im Vorlagen-Ordner) oder die Id einer lokalen Vorlage. In der .cfs steht dazu nichts.
     * Fehlt die Zuordnung (Altbestand), wird sie beim Lesen nur abgeleitet (deriveDefaultTemplate), nicht geschrieben; geschrieben wird
     * sie von der Update-Routine (DesignMigration) oder beim Anlegen aus dem Seed (restoreDefaultTemplate).
     */
    public static function defaultTemplateValue(): string
    {
        return trim((string)Config::get('default_template', ''));
    }

    /** FileForge-Ref der Standardvorlage ('' = lokal oder keine). */
    public static function defaultTemplateRef(): string
    {
        $v = self::defaultTemplateValue();
        if ($v === '') {
            $v = (string)(self::deriveDefaultTemplate()['value'] ?? '');
        }
        return FfFile::parseRef($v) !== null ? $v : '';
    }

    /**
     * Id der Standardvorlage oder null (fehlt: die Vorlagen-Seite meldet das und bietet das Neuanlegen an). Ohne gespeicherte
     * Zuordnung gilt die abgeleitete.
     */
    /** false = noch nicht ermittelt, null = ermittelt: keine (pro Anfrage gemerkt) */
    private static string|false|null $defaultIdCache = false;

    public static function resetDefaultCache(): void
    {
        self::$defaultIdCache = false;
    }

    /** Ist eine Standardvorlage zugeordnet oder ableitbar (auch wenn ihre Arbeitskopie noch nicht geöffnet ist)? */
    public static function defaultTemplateKnown(): bool
    {
        return self::defaultTemplateValue() !== '' || (string)(self::deriveDefaultTemplate()['value'] ?? '') !== '';
    }

    public static function defaultLayoutSetId(): ?string
    {
        if (self::$defaultIdCache !== false) {
            return self::$defaultIdCache;
        }
        $v = self::defaultTemplateValue();
        if ($v === '') {
            return self::$defaultIdCache = (self::deriveDefaultTemplate()['id'] ?? null);
        }
        $id = FfFile::parseRef($v) !== null ? Workspace::idForRef($v) : $v;
        $meta = $id !== null && $id !== '' && self::exists($id) ? self::getMeta($id) : null;
        return self::$defaultIdCache = ($meta !== null && !empty($meta['is_layout_set']) ? $id : null);
    }

    /**
     * Anfangswert für Altbestand, nur lesend: ein Folien-Set, das genau «Schlicht» heisst (Dateiname ohne .cfs bei FileForge-Dateien,
     * sonst Titel; Gross-/Kleinschreibung egal, «Schlicht - Logos» zählt nicht). Eine Datei im Vorlagen-Ordner geht vor einer lokalen Kopie.
     * Übergang: eine frühere Marke `default_layout_set` in der meta.json einer lokalen Vorlage gilt einmalig mit (wird nirgends mehr geschrieben).
     * @return array{id:?string,value:string}  value = Ref oder Id für die Zuordnung
     */
    public static function deriveDefaultTemplate(): array
    {
        $none = ['id' => null, 'value' => ''];
        if (!is_dir(PRESENTATIONS_PATH)) {
            return $none;
        }
        $local = null;
        $legacy = null;
        $migrated = TemplateStore::migratedAll();   // schon in den Vorlagen-Ordner übernommene lokale Kopien: unsichtbar, nie Standard
        $migratedRef = null;
        $ids = scandir(PRESENTATIONS_PATH) ?: [];
        sort($ids);
        foreach ($ids as $id) {
            if ($id === '.' || $id === '..') {
                continue;
            }
            $meta = self::getMeta($id);
            if (!$meta || empty($meta['is_template']) || empty($meta['is_layout_set'])) {
                continue;
            }
            $ws = Workspace::forPresentation((string)$id);
            if ($ws !== null && (string)($ws['ref'] ?? '') !== '') {
                $name = (string)preg_replace('/\.cfs\z/i', '', (string)($ws['name'] ?? ''));
                if (mb_strtolower(trim($name)) === 'schlicht') {
                    return ['id' => (string)$id, 'value' => (string)$ws['ref']];
                }
                continue;
            }
            if (isset($migrated[(string)$id])) {
                if ($migratedRef === null && mb_strtolower(trim((string)($meta['title'] ?? ''))) === 'schlicht') {
                    $migratedRef = $migrated[(string)$id];
                }
                continue;
            }
            if ($legacy === null && !empty($meta['default_layout_set'])) {
                $legacy = (string)$id;
            }
            if ($local === null && mb_strtolower(trim((string)($meta['title'] ?? ''))) === 'schlicht') {
                $local = (string)$id;
            }
        }
        if ($migratedRef !== null) {   // die Datei im Ordner gilt, auch wenn ihre Arbeitskopie (noch) fehlt: id dann null
            return ['id' => Workspace::idForRef($migratedRef), 'value' => $migratedRef];
        }
        $pick = $legacy ?? $local;
        return $pick !== null ? ['id' => $pick, 'value' => $pick] : $none;
    }

    /** Zuordnung schreiben (Update-Routine, Neuanlegen). Ref einer Ordner-Datei oder Id einer lokalen Vorlage. */
    public static function setDefaultTemplate(string $value): void
    {
        Config::update(['default_template' => trim($value)]);
        self::$defaultIdCache = false;
    }

    /**
     * Standardvorlage aus dem Seed (seed/layout-sets/schlicht) neu anlegen, freigegeben für alle, und zuordnen. Nur auf ausdrückliche
     * Handlung (Knopf in der Vorlagen-Liste, nur Admin) und nur wenn keine da ist. Berührt keine anderen Vorlagen.
     * @return string|null Id der neuen Vorlage
     */
    public static function restoreDefaultTemplate(string $ownerId): ?string
    {
        if (self::defaultLayoutSetId() !== null) {
            return null;   // da: nichts neu anlegen (ob die Zuordnung ins Leere zeigt, prüft die Vorlagen-Seite vor dem Aufruf)
        }
        $dir = BASE_PATH . '/seed/layout-sets/schlicht';
        $meta = json_decode((string)@file_get_contents($dir . '/meta.json'), true);
        if (!is_array($meta) || !is_file($dir . '/slides.json')) {
            return null;
        }
        $id = self::importSeedLayoutSet($ownerId, 'schlicht', $meta, $dir . '/slides.json');
        if ($id !== null) {
            self::setDefaultTemplate($id);
        }
        return $id;
    }

    /** Entfernt Folienvorlagen ohne gültigen Besitzer (z. B. nach Neuinstallation mit alten data/). */
    public static function removeOrphanSlideTemplates(): void
    {
        if (!is_dir(PRESENTATIONS_PATH)) {
            return;
        }
        $userIds = array_flip(array_column(Storage::read(USERS_FILE, []), 'id'));
        foreach (scandir(PRESENTATIONS_PATH) as $id) {
            if ($id === '.' || $id === '..') {
                continue;
            }
            $meta = self::getMeta($id);
            if (!$meta || empty($meta['is_template'])) {
                continue;
            }
            // Arbeitskopien aus FileForge (Workspace) gehören dem Dienstbesitzer `ff`, der in users.json nicht steht: nie als verwaist löschen.
            // Das tat bei jedem Aufruf von templates.php die Kopien der Vorlagen-Sets; die Liste zeigte dann mal drei, mal nur ein Set (4.55.0).
            if (($meta['owner_id'] ?? '') === Workspace::OWNER) {
                continue;
            }
            if (!isset($userIds[$meta['owner_id'] ?? ''])) {
                self::delete($id);
            }
        }
    }

    /** Entfernt alle Folienvorlagen (z. B. vor Neu-Seed bei frischer Admin-Installation). */
    private static function removeAllSlideTemplates(): void
    {
        if (!is_dir(PRESENTATIONS_PATH)) {
            return;
        }
        foreach (scandir(PRESENTATIONS_PATH) as $id) {
            if ($id === '.' || $id === '..') {
                continue;
            }
            $meta = self::getMeta($id);
            if ($meta && !empty($meta['is_template']) && empty($meta['is_layout_set'])) {
                self::delete($id);
            }
        }
    }

    /** Entfernt alle Folien-Sets (z. B. vor Neu-Seed bei frischer Admin-Installation). */
    private static function removeAllLayoutSets(): void
    {
        if (!is_dir(PRESENTATIONS_PATH)) {
            return;
        }
        foreach (scandir(PRESENTATIONS_PATH) as $id) {
            if ($id === '.' || $id === '..') {
                continue;
            }
            $meta = self::getMeta($id);
            if ($meta && !empty($meta['is_template']) && !empty($meta['is_layout_set'])) {
                self::delete($id, true);
            }
        }
    }

    private static function removeDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $f) {
            is_dir($f) ? self::removeDir($f) : @unlink($f);
        }
        @rmdir($dir);
    }

    private const PRESENT_LEADER_STALE_SEC = 25;

    private static function presentLeaderIsStale(?array $leader): bool
    {
        if (!is_array($leader) || ($leader['client_id'] ?? '') === '') {
            return true;
        }
        $ts = (int)($leader['ts'] ?? 0);

        return $ts <= 0 || (time() - $ts) > self::PRESENT_LEADER_STALE_SEC;
    }

    private static function normalizeControlKind(?string $kind): string
    {
        return in_array($kind, ['present', 'remote'], true) ? $kind : 'present';
    }

    private static function pruneControlClients(array &$data): void
    {
        if (!isset($data['control_clients']) || !is_array($data['control_clients'])) {
            $data['control_clients'] = [];

            return;
        }
        $now = time();
        foreach ($data['control_clients'] as $id => $client) {
            if (!is_array($client)) {
                unset($data['control_clients'][$id]);
                continue;
            }
            $ts = (int)($client['ts'] ?? 0);
            if ($ts <= 0 || ($now - $ts) > self::PRESENT_LEADER_STALE_SEC) {
                unset($data['control_clients'][$id]);
            }
        }
    }

    private static function registerControlClient(array &$data, string $clientId, string $kind, ?string $userId): void
    {
        if ($clientId === '') {
            return;
        }
        if (!isset($data['control_clients']) || !is_array($data['control_clients'])) {
            $data['control_clients'] = [];
        }
        $data['control_clients'][$clientId] = [
            'kind' => self::normalizeControlKind($kind),
            'ts' => time(),
            'user_id' => $userId,
        ];
        self::pruneControlClients($data);
    }

    private static function countActiveControlClients(array $data): int
    {
        $clients = $data['control_clients'] ?? [];
        if (!is_array($clients)) {
            return 0;
        }
        self::pruneControlClients($data);

        return count($data['control_clients'] ?? []);
    }

    /** @return array{is_leader: bool, leader_id: ?string, leader_kind: ?string} */
    public static function resolvePresentLeader(
        string $id,
        string $clientId,
        ?string $userId,
        bool $forceClaim = false,
        string $kind = 'present'
    ): array {
        $kind = self::normalizeControlKind($kind);
        $result = ['is_leader' => false, 'leader_id' => null, 'leader_kind' => null];
        if ($clientId === '') {
            $result['is_leader'] = true;
            $result['leader_kind'] = $kind;

            return $result;
        }
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($clientId, $userId, $forceClaim, $kind, &$result) {
            self::registerControlClient($data, $clientId, $kind, $userId);
            $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
            $currentId = self::presentLeaderIsStale($leader) ? '' : (string)($leader['client_id'] ?? '');
            if ($forceClaim || $currentId === '' || $currentId === $clientId) {
                $data['present_leader'] = [
                    'client_id' => $clientId,
                    'kind' => $kind,
                    'ts' => time(),
                    'user_id' => $userId,
                ];
                $result['is_leader'] = true;
                $result['leader_id'] = $clientId;
                $result['leader_kind'] = $kind;
            } else {
                $result['is_leader'] = false;
                $result['leader_id'] = $currentId !== '' ? $currentId : null;
                $result['leader_kind'] = is_array($leader) ? self::normalizeControlKind($leader['kind'] ?? null) : null;
            }

            return $data;
        }, []);

        return $result;
    }

    /** @return array{is_leader: bool, leader_id: ?string, leader_kind: ?string} */
    public static function presentHeartbeat(string $id, string $clientId, ?string $userId): array
    {
        return self::controlHeartbeat($id, $clientId, $userId, 'present');
    }

    /** @return array{is_leader: bool, leader_id: ?string, leader_kind: ?string} */
    public static function remoteHeartbeat(string $id, string $clientId, ?string $userId): array
    {
        return self::controlHeartbeat($id, $clientId, $userId, 'remote');
    }

    /** @return array{is_leader: bool, leader_id: ?string, leader_kind: ?string} */
    private static function controlHeartbeat(string $id, string $clientId, ?string $userId, string $kind): array
    {
        $kind = self::normalizeControlKind($kind);
        $result = ['is_leader' => false, 'leader_id' => null, 'leader_kind' => null];
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($clientId, $userId, $kind, &$result) {
            if (!isset($data['sessions']) || !is_array($data['sessions'])) {
                $data['sessions'] = [];
            }
            $sessionRole = $kind === 'remote' ? 'remote' : 'present';
            $data['sessions'][$sessionRole] = [
                'ts' => time(),
                'user_id' => $userId,
            ];

            if ($clientId === '') {
                $result['is_leader'] = true;
                $result['leader_kind'] = $kind;

                return $data;
            }

            self::registerControlClient($data, $clientId, $kind, $userId);

            $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
            $currentId = self::presentLeaderIsStale($leader) ? '' : (string)($leader['client_id'] ?? '');
            if ($currentId === '' || $currentId === $clientId) {
                $data['present_leader'] = [
                    'client_id' => $clientId,
                    'kind' => $kind,
                    'ts' => time(),
                    'user_id' => $userId,
                ];
                $result['is_leader'] = true;
                $result['leader_id'] = $clientId;
                $result['leader_kind'] = $kind;
                if ($kind === 'present' && isset($data['present']) && is_array($data['present'])) {
                    $data['present']['ts'] = time();
                }
                if ($kind === 'remote' && isset($data['present']) && is_array($data['present'])) {
                    $data['present']['ts'] = time();
                }
            } else {
                $result['is_leader'] = false;
                $result['leader_id'] = $currentId;
                $result['leader_kind'] = is_array($leader) ? self::normalizeControlKind($leader['kind'] ?? null) : null;
            }

            return $data;
        }, []);

        return $result;
    }

    private static function canClientControl(?array $leader, string $clientId): bool
    {
        if ($clientId === '') {
            return true;
        }
        if (self::presentLeaderIsStale($leader)) {
            return true;
        }
        $leaderId = (string)($leader['client_id'] ?? '');

        return $leaderId === '' || $leaderId === $clientId;
    }

    /**
     * @return array{accepted: bool, is_leader: bool, leader_id: ?string, leader_kind: ?string}
     */
    public static function setLivePosition(
        string $id,
        int $index,
        ?int $frag = null,
        string $channel = 'present',
        string $source = 'present',
        ?string $clientId = null,
        ?string $userId = null,
        bool $saved = false,
        ?bool $anim = null,
        bool $blank = false
    ): array {
        if (!in_array($channel, ['editor', 'present'], true)) {
            $channel = 'present';
        }
        if (!in_array($source, ['present', 'remote', 'editor'], true)) {
            $source = 'present';
        }
        $clientId = $clientId ?? '';
        $accepted = true;
        $leaderResult = ['is_leader' => true, 'leader_id' => null, 'leader_kind' => null];

        Storage::update(self::dir($id) . '/live.json', function ($data) use ($index, $frag, $channel, $source, $clientId, $userId, $saved, $anim, $blank, &$accepted, &$leaderResult) {
            if ($channel === 'present' && $source === 'present' && $clientId !== '') {
                self::registerControlClient($data, $clientId, 'present', $userId);
                $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
                $isInputLeader = self::canClientControl($leader, $clientId);
                $presentSessionActive = self::isLiveSessionActive($data, 'present');

                // Input-Steuerung nur für den Leader; Live-Position darf der Present-Modus
                // aber immer an die Zuschauer-Ansicht weiterleiten (genaue Folie + Fragmente).
                if (!$isInputLeader && !$presentSessionActive) {
                    $accepted = false;
                    $leaderResult = [
                        'is_leader' => false,
                        'leader_id' => (string)($leader['client_id'] ?? ''),
                        'leader_kind' => self::normalizeControlKind($leader['kind'] ?? null),
                    ];

                    return $data;
                }

                if ($isInputLeader) {
                    $data['present_leader'] = [
                        'client_id' => $clientId,
                        'kind' => 'present',
                        'ts' => time(),
                        'user_id' => $userId,
                    ];
                    $leaderResult = ['is_leader' => true, 'leader_id' => $clientId, 'leader_kind' => 'present'];
                } else {
                    $leaderResult = [
                        'is_leader' => false,
                        'leader_id' => (string)($leader['client_id'] ?? ''),
                        'leader_kind' => self::normalizeControlKind($leader['kind'] ?? null),
                    ];
                }
            }

            if (!$accepted) {
                return $data;
            }

            if (!isset($data[$channel]) || !is_array($data[$channel])) {
                $data[$channel] = [];
            }
            $data[$channel]['index'] = $index;
            $data[$channel]['frag'] = $frag;
            $data[$channel]['ts'] = time();
            $data[$channel]['source'] = $source;
            // 3.12.x: «weiter» nach dem letzten Schritt blendet aus; jede Position ohne das Feld blendet wieder ein.
            if ($channel === 'present') {
                $data['present']['blank'] = $blank;
            }
            // Mitlaufen (3.8.0): Speicherstand des Editors; Geräte laden die Folien nur neu, wenn er sich ändert.
            if ($channel === 'editor' && ($saved || !isset($data['editor']['rev']))) {
                $data['editor']['rev'] = (int)round(microtime(true) * 1000);
            }
            // 3.11.0: Geräte im Mitlaufen spielen beim Folienwechsel die Effekte ab (Schalter im Dialog «Auf Gerät»).
            if ($channel === 'editor' && $anim !== null) {
                $data['editor']['anim'] = $anim;
            }

            return $data;
        }, ['media' => null]);

        return array_merge(['accepted' => $accepted], $leaderResult);
    }

    /** @return array{accepted: bool, is_leader: bool, leader_id: ?string, leader_kind: ?string, live?: array{index: int, frag: ?int}} */
    public static function setLiveStep(string $id, string $direction, string $clientId = '', ?string $userId = null): array
    {
        if (!in_array($direction, ['next', 'prev'], true)) {
            return ['accepted' => false, 'is_leader' => false, 'leader_id' => null, 'leader_kind' => null];
        }
        $accepted = true;
        $leaderResult = ['is_leader' => true, 'leader_id' => null, 'leader_kind' => null];
        $liveOut = null;
        $disabled = self::slidePresentDisabledFlags(self::getSlides($id));
        $stepDir = $direction === 'prev' ? -1 : 1;

        Storage::update(self::dir($id) . '/live.json', function ($data) use ($direction, $clientId, $userId, $disabled, $stepDir, &$accepted, &$leaderResult, &$liveOut) {
            if ($clientId !== '') {
                self::registerControlClient($data, $clientId, 'remote', $userId);
            }
            $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
            if (!self::canClientControl($leader, $clientId)) {
                $accepted = false;
                $leaderResult = [
                    'is_leader' => false,
                    'leader_id' => (string)($leader['client_id'] ?? ''),
                    'leader_kind' => self::normalizeControlKind($leader['kind'] ?? null),
                ];

                return $data;
            }
            if ($clientId !== '') {
                $data['present_leader'] = [
                    'client_id' => $clientId,
                    'kind' => 'remote',
                    'ts' => time(),
                    'user_id' => $userId,
                ];
                $leaderResult = ['is_leader' => true, 'leader_id' => $clientId, 'leader_kind' => 'remote'];
            }

            if (!isset($data['present']) || !is_array($data['present'])) {
                $data['present'] = ['index' => 0, 'frag' => null, 'ts' => 0];
            }

            $presentActive = self::isLiveSessionActive($data, 'present');
            $currentIndex = (int)($data['present']['index'] ?? 0);
            $newIndex = self::nearestPresentEnabledIndex($disabled, $currentIndex, $stepDir) ?? $currentIndex;

            // Ohne aktiven Present-Modus: Live-Position direkt setzen (Zuschauer-Ansicht folgt per Poll).
            if (!$presentActive) {
                $data['present']['index'] = $newIndex;
                $data['present']['frag'] = null;
                $data['present']['ts'] = time();
                $data['present']['source'] = 'remote';
                $data['present']['blank'] = false;
                $liveOut = ['index' => $newIndex, 'frag' => null];
            } else {
                // Present-Modus aktiv: Sitzung für die Zuschauer-Ansicht am Leben halten; genaue Position kommt per Broadcast.
                $data['present']['ts'] = time();
            }

            if (!isset($data['sessions']) || !is_array($data['sessions'])) {
                $data['sessions'] = [];
            }
            $data['sessions']['remote'] = [
                'ts' => time(),
                'user_id' => $userId,
            ];

            $data['command'] = [
                'type' => 'step',
                'direction' => $direction,
                'cmd_ts' => microtime(true),
            ];

            return $data;
        }, []);

        $result = array_merge(['accepted' => $accepted], $leaderResult);
        if ($liveOut !== null) {
            $result['live'] = $liveOut;
        }

        return $result;
    }

    private static function isLiveSessionActive(array $data, string $role): bool
    {
        if (!in_array($role, ['present', 'remote'], true)) {
            return false;
        }
        $s = $data['sessions'][$role] ?? null;
        if (!is_array($s) || !isset($s['ts'])) {
            return false;
        }

        return (time() - (int)$s['ts']) <= 20;
    }

    public static function touchLiveSession(string $id, string $role, ?string $userId): void
    {
        if (!in_array($role, ['present', 'remote'], true)) {
            return;
        }
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($role, $userId) {
            if (!isset($data['sessions']) || !is_array($data['sessions'])) {
                $data['sessions'] = [];
            }
            $data['sessions'][$role] = [
                'ts' => time(),
                'user_id' => $userId,
            ];
            return $data;
        }, []);
    }

    public static function setLiveConfig(string $id, array $partial): void
    {
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($partial) {
            $prev = is_array($data['config'] ?? null) ? $data['config'] : [];
            $data['config'] = array_merge($prev, $partial, [
                'ts' => time(),
                'source' => 'remote',
            ]);
            return $data;
        }, []);
    }

    public static function setLiveMediaCommand(string $id, string $mediaId, string $mediaAction, ?float $mediaTime = null): void
    {
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($mediaId, $mediaAction, $mediaTime) {
            $entry = ['id' => $mediaId, 'action' => $mediaAction, 'cmd_ts' => microtime(true)];
            if ($mediaTime !== null && is_finite($mediaTime) && $mediaTime >= 0) {
                $entry['time'] = $mediaTime;
            }
            $data['media'] = $entry;
            $data['ts'] = time();
            return $data;
        }, ['index' => 0]);
    }

    /** @return array{accepted: bool, is_leader: bool, leader_id: ?string, leader_kind: ?string} */
    public static function setLiveLaser(
        string $id,
        bool $active,
        ?float $x,
        ?float $y,
        int $slideIndex,
        string $color,
        int $size,
        bool $trail = false,
        string $clientId = '',
        ?string $userId = null
    ): array {
        if ($active) {
            $x = max(0.0, min(1.0, $x ?? 0.0));
            $y = max(0.0, min(1.0, $y ?? 0.0));
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#ff0000';
        } else {
            $color = strtolower($color);
        }
        $size = max(8, min(64, $size));
        $accepted = true;
        $leaderResult = ['is_leader' => true, 'leader_id' => null, 'leader_kind' => null];
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($active, $x, $y, $slideIndex, $color, $size, $trail, $clientId, $userId, &$accepted, &$leaderResult) {
            if ($clientId !== '') {
                self::registerControlClient($data, $clientId, 'remote', $userId);
                $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
                if (!self::canClientControl($leader, $clientId)) {
                    $accepted = false;
                    $leaderResult = [
                        'is_leader' => false,
                        'leader_id' => (string)($leader['client_id'] ?? ''),
                        'leader_kind' => self::normalizeControlKind($leader['kind'] ?? null),
                    ];

                    return $data;
                }
                $data['present_leader'] = [
                    'client_id' => $clientId,
                    'kind' => 'remote',
                    'ts' => time(),
                    'user_id' => $userId,
                ];
                $leaderResult = ['is_leader' => true, 'leader_id' => $clientId, 'leader_kind' => 'remote'];
            }
            $data['laser'] = [
                'active' => $active,
                'x' => $active ? $x : null,
                'y' => $active ? $y : null,
                'slideIndex' => $slideIndex,
                'color' => $color,
                'size' => $size,
                'trail' => $trail,
                'ts' => microtime(true),
            ];

            return $data;
        }, []);

        return array_merge(['accepted' => $accepted], $leaderResult);
    }

    public static function getLivePosition(string $id, string $channel = 'present'): ?array
    {
        if (!in_array($channel, ['editor', 'present'], true)) {
            $channel = 'present';
        }
        $data = Storage::read(self::dir($id) . '/live.json', null);
        if (!$data) {
            return null;
        }

        // Altes Ein-Kanal-Format (nur Präsentationsmodus)
        if (isset($data['index'], $data['ts']) && !isset($data['present']) && !isset($data['editor'])) {
            $data['present'] = [
                'index' => $data['index'],
                'frag' => $data['frag'] ?? null,
                'ts' => $data['ts'],
            ];
        }

        $ch = $data[$channel] ?? null;
        if (!$ch || !isset($ch['index'], $ch['ts'])) {
            return null;
        }
        // Der Editor-Kanal (Mitlaufen, 3.8.0) bleibt stehen, auch wenn länger niemand bearbeitet: das Gerät zeigt die letzte Folie.
        if ($channel !== 'editor' && time() - (int)$ch['ts'] > 20) {
            return null;
        }

        $result = [
            'index' => (int)$ch['index'],
            'frag' => isset($ch['frag']) && $ch['frag'] !== null ? (int)$ch['frag'] : null,
            'ts' => (int)$ch['ts'],
            'source' => (string)($ch['source'] ?? 'present'),
        ];
        if (isset($ch['rev'])) {
            $result['rev'] = (int)$ch['rev'];
        }
        if ($channel === 'editor') {
            $result['anim'] = !empty($ch['anim']);
        }
        if ($channel === 'present' && !empty($ch['blank'])) {
            $result['blank'] = true;
        }
        if (!empty($data['media'])) {
            $result['media'] = $data['media'];
        }
        if (!empty($data['laser']) && is_array($data['laser'])) {
            $lz = $data['laser'];
            $age = microtime(true) - (float)($lz['ts'] ?? 0);
            if (!empty($lz['active']) && $age < 3.0 && isset($lz['x'], $lz['y'])) {
                $result['laser'] = [
                    'active' => true,
                    'x' => (float)$lz['x'],
                    'y' => (float)$lz['y'],
                    'slideIndex' => (int)($lz['slideIndex'] ?? 0),
                    'color' => is_string($lz['color'] ?? null) ? $lz['color'] : '#ff0000',
                    'size' => (int)($lz['size'] ?? 24),
                    'trail' => !empty($lz['trail']),
                    'ts' => (float)($lz['ts'] ?? 0),
                ];
            } elseif (empty($lz['active']) && $age < 0.4) {
                $result['laser'] = ['active' => false];
            }
        }
        return $result;
    }

    public static function getLiveFullState(string $id, string $channel = 'present'): array
    {
        $live = self::getLivePosition($id, $channel);
        $raw = Storage::read(self::dir($id) . '/live.json', null);
        if (!is_array($raw)) {
            $raw = [];
        }

        $sessions = [];
        foreach (['present', 'remote'] as $role) {
            $s = $raw['sessions'][$role] ?? null;
            $ts = is_array($s) && isset($s['ts']) ? (int)$s['ts'] : 0;
            $sessions[$role] = [
                'active' => $ts > 0 && (time() - $ts) <= 20,
                'ts' => $ts,
            ];
        }

        $config = null;
        if (!empty($raw['config']) && is_array($raw['config'])) {
            $config = $raw['config'];
        }

        $command = null;
        if (!empty($raw['command']) && is_array($raw['command'])) {
            $cmd = $raw['command'];
            // Länger als 2s: Hintergrund-Tabs/Tablets drosseln Polls oft stark;
            // sonst gehen Remote-Schritte während Wartezeiten verloren.
            $age = microtime(true) - (float)($cmd['cmd_ts'] ?? 0);
            if ($age >= 0 && $age < 30.0) {
                $command = $cmd;
            }
        }

        $leader = is_array($raw['present_leader'] ?? null) ? $raw['present_leader'] : null;
        $leaderId = is_array($leader) ? (string)($leader['client_id'] ?? '') : '';
        $leaderActive = $leaderId !== '' && !self::presentLeaderIsStale($leader);
        $controlCount = self::countActiveControlClients($raw);

        $bildschirme = self::bildschirmeAus($raw);

        return [
            'live' => $live,
            'sessions' => $sessions,
            'config' => $config,
            'bildschirme' => $bildschirme['an'],   // 4.27.0: Knopf «Bildschirme» zieht den Serverstand nach
            'bildschirme_seit' => $bildschirme['seit'],
            'command' => $command,
            'present_leader' => [
                'client_id' => $leaderActive ? $leaderId : null,
                'kind' => $leaderActive && is_array($leader) ? self::normalizeControlKind($leader['kind'] ?? null) : null,
                'active' => $leaderActive,
            ],
            'control_clients' => [
                'count' => $controlCount,
                'multiple' => $controlCount > 1,
            ],
        ];
    }

    public static function clearLivePosition(string $id): void
    {
        $path = self::dir($id) . '/live.json';
        if (file_exists($path)) {
            @unlink($path);
        }
    }

    /**
     * Beim Öffnen der Present-Konsole: Live-Index auf Startfolie setzen, alte Step-Commands verwerfen.
     */
    public static function seedPresentStart(string $id, int $startIndex, ?string $userId = null): void
    {
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($startIndex, $userId) {
            if (!is_array($data)) {
                $data = [];
            }
            $data['present'] = [
                'index' => max(0, $startIndex),
                'frag' => null,
                'ts' => time(),
                'source' => 'present',
            ];
            unset($data['command']);
            // 4.27.0: Neuer Start nach Absturz (kein Heartbeat mehr) → «Bildschirme» aus; ein Neuladen der laufenden Ansicht behält es.
            if (!self::presentLaeuft($data) && is_array($data['bildschirme'] ?? null) && !empty($data['bildschirme']['an'])) {
                $data['bildschirme']['an'] = false;
                $data['bildschirme']['seit'] = time();
            }
            if (!isset($data['sessions']) || !is_array($data['sessions'])) {
                $data['sessions'] = [];
            }
            $data['sessions']['present'] = [
                'ts' => time(),
                'user_id' => $userId,
            ];

            return $data;
        }, []);
    }

    /**
     * Present-Konsole beendet: Session/Leader freigeben, Live-Position für Remote/view behalten.
     */
    public static function endPresentSession(string $id, string $clientId = ''): void
    {
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($clientId) {
            if (!is_array($data)) {
                $data = [];
            }
            if (isset($data['sessions']) && is_array($data['sessions'])) {
                unset($data['sessions']['present']);
            }
            $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
            $leaderId = is_array($leader) ? (string)($leader['client_id'] ?? '') : '';
            if ($clientId === '' || $leaderId === '' || $leaderId === $clientId) {
                unset($data['present_leader']);
                // 4.27.0: Präsentation beendet → nichts mehr auf die SignForge-Bildschirme.
                if (is_array($data['bildschirme'] ?? null) && !empty($data['bildschirme']['an'])) {
                    $data['bildschirme']['an'] = false;
                    $data['bildschirme']['seit'] = time();
                }
            }
            if (isset($data['control_clients']) && is_array($data['control_clients']) && $clientId !== '') {
                unset($data['control_clients'][$clientId]);
            }

            return $data;
        }, []);
    }

    /* ---------- SlideForge live auf SignForge-Bildschirme (4.27.0) ---------- */

    /** Present-Sitzung gilt als laufend, solange ihr Heartbeat nicht älter ist (Plan 30.11.: ≤ 30 s). */
    private const PRESENT_LAEUFT_SEC = 30;

    /** Läuft die Referenten-Ansicht (Heartbeat der Present-Sitzung ≤ 30 s)? */
    private static function presentLaeuft(array $data): bool
    {
        $s = $data['sessions']['present'] ?? null;
        $ts = is_array($s) ? (int)($s['ts'] ?? 0) : 0;
        return $ts > 0 && (time() - $ts) <= self::PRESENT_LAEUFT_SEC;
    }

    /** Hub-Personenschlüssel der führenden Person (Leader), sonst die der Present-Sitzung. */
    private static function presentPerson(array $data): string
    {
        $leader = is_array($data['present_leader'] ?? null) ? $data['present_leader'] : null;
        if (!self::presentLeaderIsStale($leader) && (string)($leader['user_id'] ?? '') !== '') {
            return (string)$leader['user_id'];
        }
        return (string)($data['sessions']['present']['user_id'] ?? '');
    }

    /** @return array{an:bool,seit:int,auto:?int} */
    private static function bildschirmeAus(array $data): array
    {
        $b = is_array($data['bildschirme'] ?? null) ? $data['bildschirme'] : [];
        return [
            'an' => !empty($b['an']),
            'seit' => (int)($b['seit'] ?? 0),
            'auto' => isset($b['auto']) && $b['auto'] !== null ? (int)$b['auto'] : null,
        ];
    }

    /** Zustand «Bildschirme» einer Präsentation (für live.php GET und den Haken). @return array{an:bool,seit:int,auto:?int,laeuft:bool} */
    public static function getBildschirme(string $id): array
    {
        $raw = Storage::read(self::dir($id) . '/live.json', null);
        $raw = is_array($raw) ? $raw : [];
        return self::bildschirmeAus($raw) + ['laeuft' => self::presentLaeuft($raw)];
    }

    /** Knopf «Bildschirme» (Person mit Bearbeiten-Recht): an/aus; `seit` = jetzt, `auto` bleibt. */
    public static function setBildschirme(string $id, bool $an): void
    {
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($an) {
            $data = is_array($data) ? $data : [];
            $b = self::bildschirmeAus($data);
            $data['bildschirme'] = ['an' => $an, 'seit' => time(), 'auto' => $b['auto']];
            return $data;
        }, []);
    }

    /**
     * SignForge schaltet einmal je Fensterbeginn an (`start` = Unix-Zeit des Fensterbeginns). Nur wenn die Präsentation läuft und
     * für diesen Fensterbeginn noch nicht geschaltet wurde; hat die Person danach ausgeschaltet, bleibt es aus.
     */
    public static function autoBildschirme(string $id, int $start): bool
    {
        $an = false;
        Storage::update(self::dir($id) . '/live.json', function ($data) use ($start, &$an) {
            $data = is_array($data) ? $data : [];
            $b = self::bildschirmeAus($data);
            if (self::presentLaeuft($data) && $b['auto'] !== $start) {
                $data['bildschirme'] = ['an' => true, 'seit' => time(), 'auto' => $start];
                $b['an'] = true;
            }
            $an = $b['an'] && self::presentLaeuft($data);
            return $data;
        }, []);
        return $an;
    }

    /**
     * Laufende Präsentationen (Present-Heartbeat ≤ 30 s) für SignForge.
     * @return list<array{id:string,titel:string,person:string,bildschirme:bool,seit:int,auto:?int}>
     */
    public static function laufendeLive(): array
    {
        $out = [];
        foreach (glob(PRESENTATIONS_PATH . '/*/live.json') ?: [] as $file) {
            // Heartbeat schreibt live.json: ältere Dateien gar nicht erst lesen.
            $mt = @filemtime($file);
            if ($mt === false || (time() - $mt) > self::PRESENT_LAEUFT_SEC) {
                continue;
            }
            $id = basename(dirname($file));
            if (!self::exists($id)) {
                continue;
            }
            $data = Storage::read($file, null);
            if (!is_array($data) || !self::presentLaeuft($data)) {
                continue;
            }
            $b = self::bildschirmeAus($data);
            $meta = self::getMeta($id) ?? [];
            $out[] = [
                'id' => $id,
                'titel' => (string)($meta['title'] ?? ''),
                'person' => self::presentPerson($data),
                'bildschirme' => $b['an'],
                'seit' => $b['seit'],
                'auto' => $b['auto'],
            ];
        }
        return $out;
    }

    public static function addSlide(string $id, ?int $afterIndex = null): array
    {
        $isLayoutSet = LayoutSet::isLayoutSet($id);
        $newSlide = self::defaultSlide();
        $data = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($afterIndex, $newSlide, $id, $isLayoutSet) {
            $slides = $data['slides'] ?? [];
            if ($isLayoutSet) {
                $newSlide['layoutKey'] = LayoutSet::assignLayoutKeyForSlide($id, $newSlide);
            }
            if ($afterIndex === null || $afterIndex >= count($slides) - 1) {
                $slides[] = $newSlide;
            } else {
                array_splice($slides, $afterIndex + 1, 0, [$newSlide]);
            }
            $data['slides'] = $slides;
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        if ($isLayoutSet) {
            LayoutSet::syncLayoutMap($id);
        }
        return $data;
    }

    /**
     * Fügt fertige Folien ein — für die Zwischenablage. Gleiches Vorgehen wie
     * addSlide, nur mit mehreren und mit mitgebrachtem Inhalt.
     *
     * @param list<array> $newSlides
     */
    public static function insertSlides(string $id, array $newSlides, ?int $afterIndex = null): array
    {
        if ($newSlides === []) {
            return Storage::read(self::dir($id) . '/slides.json', ['slides' => []]);
        }
        $isLayoutSet = LayoutSet::isLayoutSet($id);
        $data = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($afterIndex, $newSlides, $id, $isLayoutSet) {
            $slides = $data['slides'] ?? [];
            foreach ($newSlides as $i => $slide) {
                // Jede Folie braucht eine eigene Kennung, sonst zeigen zwei Folien dieselbe.
                $slide['id'] = Storage::generateId(4);
                if ($isLayoutSet) {
                    $slide['layoutKey'] = LayoutSet::assignLayoutKeyForSlide($id, $slide);
                }
                if ($afterIndex === null || $afterIndex >= count($slides) - 1) {
                    $slides[] = $slide;
                } else {
                    array_splice($slides, $afterIndex + 1 + $i, 0, [$slide]);
                }
            }
            $data['slides'] = $slides;
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        if ($isLayoutSet) {
            LayoutSet::syncLayoutMap($id);
        }
        return $data;
    }

    public static function duplicateSlide(string $id, int $index): array
    {
        $isLayoutSet = LayoutSet::isLayoutSet($id);
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($index, $id, $isLayoutSet) {
            if (!isset($data['slides'][$index])) {
                return $data;
            }
            $copy = $data['slides'][$index];
            $copy['id'] = Storage::generateId(4);
            foreach ($copy['objects'] as &$obj) {
                $obj['id'] = Storage::generateId(4);
            }
            if ($isLayoutSet) {
                $sourceKey = trim((string)($copy['layoutKey'] ?? ''));
                $preferred = $sourceKey !== '' ? $sourceKey . '_copy' : null;
                $copy['layoutKey'] = LayoutSet::assignLayoutKeyForSlide($id, $copy, $preferred);
            }
            array_splice($data['slides'], $index + 1, 0, [$copy]);
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        if ($isLayoutSet) {
            LayoutSet::syncLayoutMap($id);
        }
        return $result;
    }

    public static function deleteSlide(string $id, int $index): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($index) {
            if (count($data['slides']) <= 1) {
                return $data; // mindestens eine Folie muss übrig bleiben
            }
            array_splice($data['slides'], $index, 1);
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    /** Obergrenze für restoreSlides (Grössenlimit). */
    public const MAX_RESTORE_SLIDES = 2000;

    /**
     * Ersetzt die Folienliste durch einen früheren Stand aus dem Editor-Verlauf
     * (Rückgängig/Wiederholen von Folien-Aktionen, 3.7.0). Kennungen bleiben,
     * damit der Editor die Folien wiederfindet; fehlende oder doppelte bekommen neue.
     *
     * @param list<mixed> $slides
     */
    public static function restoreSlides(string $id, array $slides): array
    {
        $saubere = [];
        $gesehen = [];
        foreach ($slides as $slide) {
            if (!is_array($slide)) {
                continue;
            }
            $sid = is_string($slide['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $slide['id']) ? $slide['id'] : '';
            if ($sid === '' || isset($gesehen[$sid])) {
                $sid = Storage::generateId(4);
            }
            $gesehen[$sid] = true;
            $slide['id'] = $sid;
            if (!is_array($slide['objects'] ?? null)) {
                $slide['objects'] = [];
            }
            $saubere[] = $slide;
        }
        if ($saubere === []) {
            return Storage::read(self::dir($id) . '/slides.json', ['slides' => []]);
        }
        $isLayoutSet = LayoutSet::isLayoutSet($id);
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($saubere) {
            $data['slides'] = $saubere;
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        if ($isLayoutSet) {
            LayoutSet::syncLayoutMap($id);
        }
        return $result;
    }

    /** $orderedIds = Array von Folien-IDs in der gewünschten neuen Reihenfolge. */
    public static function reorderSlides(string $id, array $orderedIds): array
    {
        $result = Storage::update(self::dir($id) . '/slides.json', function ($data) use ($orderedIds) {
            $byId = [];
            foreach ($data['slides'] as $s) {
                $byId[$s['id']] = $s;
            }
            $new = [];
            foreach ($orderedIds as $sid) {
                if (isset($byId[$sid])) {
                    $new[] = $byId[$sid];
                    unset($byId[$sid]);
                }
            }
            // übrig gebliebene (sollte nicht vorkommen) hinten anhängen
            foreach ($byId as $s) {
                $new[] = $s;
            }
            $data['slides'] = $new;
            return $data;
        }, ['slides' => []]);
        self::updateMeta($id, []);
        return $result;
    }

    public static function canUseTemplate(string $id, string $userId): bool
    {
        $meta = self::getMeta($id);
        if (!$meta || empty($meta['is_template'])) {
            return false;
        }
        if ($meta['owner_id'] === $userId || !empty($meta['template_shared'])) {
            return true;
        }
        // Arbeitskopie einer Vorlagen-Datei aus FileForge (4.36.0): das Recht hat FileForge beim Öffnen geprüft und die Person in die ACL eingetragen
        foreach ((array)(Storage::read(self::dir($id) . '/acl.json', [])['shares'] ?? []) as $sh) {
            if (is_array($sh) && (string)($sh['user_id'] ?? '') === $userId) {
                // Eintrag kann nach Entzug des Rechts in FileForge veraltet sein: beim Verwenden gegen FileForge prüfen (Workspace::recheck, Zeitfenster)
                return Workspace::forPresentation($id) !== null && Workspace::recheck($id, $userId) !== null;
            }
        }
        return false;
    }

    public static function getTemplateSlideContent(string $id): ?array
    {
        $data = self::getSlides($id);
        return $data['slides'][0] ?? null;
    }

    public static function setArchived(string $id, bool $archived): void
    {
        self::updateMeta($id, ['archived' => $archived]);
    }

    /** Dateiname aus asset.php-URL extrahieren. */
    public static function assetFilenameFromUrl(string $url): ?string
    {
        if (preg_match('/(?:[?&])file=([^&#]+)/', $url, $m)) {
            return basename(urldecode($m[1]));
        }
        return null;
    }

    /** Sammelt Medien-Referenzen: Dateiname => Folienindizes (0-basiert). */
    public static function collectMediaReferences(string $id): array
    {
        $slides = self::getSlides($id)['slides'] ?? [];
        $refs = [];
        foreach ($slides as $i => $slide) {
            $bg = $slide['background'] ?? [];
            $bgType = $bg['type'] ?? '';
            if (in_array($bgType, ['image', 'video'], true) && !empty($bg['value'])) {
                $fn = self::assetFilenameFromUrl((string)$bg['value']);
                if ($fn) {
                    $refs[$fn][] = $i;
                }
            }
            /* 4.17.3: Standbild des Hintergrund-Videos (`poster`) gilt als verwendet. */
            if ($bgType === 'video' && is_string($bg['poster'] ?? null) && $bg['poster'] !== '') {
                $fn = self::assetFilenameFromUrl($bg['poster']);
                if ($fn) {
                    $refs[$fn][] = $i;
                }
            }
            foreach ($slide['objects'] ?? [] as $obj) {
                self::collectObjectMediaRefs($obj, $i, $refs);
            }
        }
        foreach ($refs as &$indices) {
            $indices = array_values(array_unique($indices));
            sort($indices);
        }
        unset($indices);
        return $refs;
    }

    private static function collectObjectMediaRefs(array $obj, int $slideIndex, array &$refs): void
    {
        $type = $obj['type'] ?? '';
        if (in_array($type, ['image', 'video', 'audio'], true) && !empty($obj['src'])) {
            $fn = self::assetFilenameFromUrl((string)$obj['src']);
            if ($fn) {
                $refs[$fn][] = $slideIndex;
            }
        }
        /* 4.17.3: Standbild eines Videos (`poster`) gilt als verwendet. */
        if ($type === 'video' && is_string($obj['poster'] ?? null) && $obj['poster'] !== '') {
            $fn = self::assetFilenameFromUrl($obj['poster']);
            if ($fn) {
                $refs[$fn][] = $slideIndex;
            }
        }
        if ($type === 'group') {
            foreach ($obj['children'] ?? [] as $child) {
                self::collectObjectMediaRefs($child, $slideIndex, $refs);
            }
        }
    }

    /** Alle Mediendateien im assets/-Ordner inkl. Verwendung auflisten. */
    public static function listMediaAssets(string $id): array
    {
        $refs = self::collectMediaReferences($id);
        $assetsDir = self::dir($id) . '/assets';
        $items = [];
        if (!is_dir($assetsDir)) {
            return [];
        }
        $mfRefs = MfMedium::assetRefs($id);   // 4.4.0: schon aus der Medienverwaltung → kein «In Medienverwaltung speichern»
        foreach (glob($assetsDir . '/*') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (!preg_match('/^[a-zA-Z0-9._-]+$/', $name) || Vorbereiten::istAbgeleitet($name)) {   // 4.21.0: vorbereitete Videos
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4', 'webm'], true)) {
                $kind = 'video';
            } elseif (in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true)) {
                $kind = 'audio';
            } else {
                $kind = 'image';
            }
            $usedOn = array_values(array_unique($refs[$name] ?? []));
            sort($usedOn);
            $items[] = [
                'filename' => $name,
                'size' => filesize($path) ?: 0,
                'url' => 'asset.php?id=' . urlencode($id) . '&file=' . urlencode($name),
                'kind' => $kind,
                'usedOn' => $usedOn,
                'mediaRef' => $mfRefs[$name] ?? '',
            ];
        }
        usort($items, function (array $a, array $b): int {
            $aUnused = empty($a['usedOn']);
            $bUnused = empty($b['usedOn']);
            if ($aUnused !== $bUnused) {
                return $aUnused ? 1 : -1;
            }
            return strcasecmp($a['filename'], $b['filename']);
        });
        return $items;
    }

    /** Unbenutzte Mediendatei löschen. */
    public static function deleteMediaAsset(string $id, string $filename): array
    {
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            return ['ok' => false, 'error' => 'invalid_filename'];
        }
        $refs = self::collectMediaReferences($id);
        if (!empty($refs[$filename])) {
            return ['ok' => false, 'error' => 'in_use'];
        }
        $path = self::dir($id) . '/assets/' . $filename;
        if (!is_file($path)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (!@unlink($path)) {
            return ['ok' => false, 'error' => 'delete_failed'];
        }
        return ['ok' => true];
    }

    /** Alle unbenutzten Mediendateien löschen. */
    public static function cleanupUnusedMediaAssets(string $id): array
    {
        $refs = self::collectMediaReferences($id);
        $assetsDir = self::dir($id) . '/assets';
        $deleted = [];
        $failed = [];
        if (!is_dir($assetsDir)) {
            return ['ok' => true, 'deleted' => [], 'count' => 0];
        }
        foreach (glob($assetsDir . '/*') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (!preg_match('/^[a-zA-Z0-9._-]+$/', $name) || Vorbereiten::istAbgeleitet($name)) {   // 4.21.0: vorbereitete Videos
                continue;
            }
            if (!empty($refs[$name])) {
                continue;
            }
            if (@unlink($path)) {
                $deleted[] = $name;
            } else {
                $failed[] = $name;
            }
        }
        if ($failed !== []) {
            return ['ok' => false, 'error' => 'delete_failed', 'deleted' => $deleted, 'failed' => $failed];
        }
        return ['ok' => true, 'deleted' => $deleted, 'count' => count($deleted)];
    }
}
