<?php

class PresentRibbonLayout
{
    public const USER_KEY = 'present_ribbon_layout';

    /** @param array<string,bool> $flags */
    public static function buildContext(array $flags): array
    {
        return [
            'canBroadcast' => !empty($flags['canBroadcast']),
            'isOwner' => !empty($flags['isOwner']),
            'hasRemote' => !empty($flags['hasRemote']),
        ];
    }

    /**
     * Kontext beim Speichern: voller Katalog, nichts wegfiltern.
     *
     * @return array<string,bool>
     */
    public static function persistContext(): array
    {
        return [
            'canBroadcast' => true,
            'isOwner' => true,
            'hasRemote' => true,
        ];
    }

    /** @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>} */
    public static function defaultLayout(): array
    {
        require_once BASE_PATH . '/config/present_ribbon_default_layout.php';
        return present_ribbon_default_layout();
    }

    /** @return list<array<string,mixed>> */
    public static function catalog(): array
    {
        require_once BASE_PATH . '/config/present_ribbon_commands.php';
        return present_ribbon_command_catalog();
    }

    /**
     * @param array<string,bool> $context
     * @return list<array<string,mixed>>
     */
    public static function availableCatalog(array $context): array
    {
        $out = [];
        foreach (self::catalog() as $cmd) {
            if (self::isVisible($cmd, $context)) {
                $out[] = $cmd;
            }
        }
        return $out;
    }

    /**
     * @param array<string,bool> $context
     * @return array<string,array<string,mixed>>
     */
    public static function catalogIndex(array $context): array
    {
        $index = [];
        foreach (self::availableCatalog($context) as $cmd) {
            $index[(string)$cmd['id']] = $cmd;
        }
        $index['separator'] = ['id' => 'separator', 'kind' => 'separator', 'category' => 'layout', 'labelKey' => 'ribbon.separator'];
        $index['row_separator'] = ['id' => 'row_separator', 'kind' => 'row_separator', 'category' => 'layout', 'labelKey' => 'ribbon.row_separator'];
        return $index;
    }

    /**
     * @param array<string,mixed> $cmd
     * @param array<string,bool> $context
     */
    private static function isVisible(array $cmd, array $context): bool
    {
        $when = $cmd['visibleWhen'] ?? null;
        if (!is_array($when) || $when === []) {
            return true;
        }
        foreach ($when as $flag) {
            if (empty($context[(string)$flag])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,bool> $context
     * @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>,customized?:bool}
     */
    public static function getLayout(string $userId, array $context): array
    {
        $user = Auth::findById($userId);
        $stored = is_array($user[self::USER_KEY] ?? null) ? $user[self::USER_KEY] : null;
        $layout = self::sanitizeLayout($stored ?? self::defaultLayout(), $context);
        $layout['customized'] = $stored !== null;
        if ($stored !== null) {
            $forPersist = self::sanitizeLayout($stored, self::persistContext());
            $persisted = self::stripRuntimeKeys($forPersist);
            if (self::layoutItemsSignature($stored) !== self::layoutItemsSignature($persisted) || !is_array($stored['known'] ?? null)) {
                self::saveLayout($userId, $persisted);
            }
        }
        return $layout;
    }

    /** @param array<string,mixed> $layout */
    private static function layoutItemsSignature(array $layout): string
    {
        $sig = [];
        foreach ($layout['tabs'] ?? [] as $tab) {
            $tid = (string)($tab['id'] ?? '');
            foreach ($tab['groups'] ?? [] as $group) {
                $gid = (string)($group['id'] ?? '');
                foreach ($group['items'] ?? [] as $item) {
                    $sig[] = $tid . '/' . $gid . '/' . (is_array($item) ? (string)($item['id'] ?? '') : (string)$item);
                }
            }
        }
        return implode('|', $sig);
    }

    /**
     * @param array<string,mixed> $layout
     * @param array<string,bool> $context
     * @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>}
     */
    public static function sanitizeLayout(array $layout, array $context): array
    {
        $catalog = self::catalogIndex($context);
        $version = (int)($layout['version'] ?? 1);
        if ($version !== 1 || !isset($layout['tabs']) || !is_array($layout['tabs'])) {
            $layout = self::defaultLayout();
        }

        $legacyIds = [
            'remote_qr' => 'widget:remote',
            'settings_display' => 'panel_ghost',
        ];
        $legacyExpand = [
            'settings_panels' => ['panel_next', 'panel_clock', 'panel_timer', 'panel_studio', 'panel_timebar', 'panel_media', 'panel_slides', 'panel_ghost', 'panel_laser'],
        ];

        $tabs = [];
        foreach (($layout['tabs'] ?? []) as $tab) {
            if (!is_array($tab) || empty($tab['id'])) {
                continue;
            }
            $tabLabel = trim((string)($tab['label'] ?? ''));
            $tabLabelKey = trim((string)($tab['labelKey'] ?? ''));
            if ($tabLabel === '' && $tabLabelKey === '') {
                continue;
            }
            /* Tab «settings»: Anzeigename Ansicht (nicht mehr Einstellungen). */
            if ((string)$tab['id'] === 'settings') {
                if ($tabLabelKey === '' || $tabLabelKey === 'editor.settings_menu') {
                    $tabLabelKey = 'ribbon.tab_view';
                }
                if ($tabLabel !== '' && ($tabLabel === t('editor.settings_menu') || $tabLabel === t('ribbon.tab_view'))) {
                    $tabLabel = '';
                }
            }

            $groups = [];
            foreach (($tab['groups'] ?? []) as $group) {
                if (!is_array($group) || empty($group['id'])) {
                    continue;
                }
                $groupLabel = trim((string)($group['label'] ?? ''));
                $groupLabelKey = trim((string)($group['labelKey'] ?? ''));
                if ($groupLabel === '' && $groupLabelKey === '') {
                    continue;
                }

                $items = [];
                foreach (($group['items'] ?? []) as $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id !== '' && isset($legacyIds[$id])) {
                        $id = $legacyIds[$id];
                    }
                    if ($id !== '' && isset($legacyExpand[$id])) {
                        foreach ($legacyExpand[$id] as $expId) {
                            if (!isset($catalog[$expId])) {
                                continue;
                            }
                            $items[] = ['id' => $expId];
                        }
                        continue;
                    }
                    if ($id === '' || !isset($catalog[$id])) {
                        continue;
                    }
                    $entry = ['id' => $id];
                    if (is_array($item)) {
                        if (!empty($item['instanceId'])) {
                            $entry['instanceId'] = (string)$item['instanceId'];
                        }
                        if (!empty($item['gridSpan']) && is_array($item['gridSpan'])) {
                            $entry['gridSpan'] = [
                                'cols' => max(1, min(16, (int)($item['gridSpan']['cols'] ?? 1))),
                                'rows' => max(1, min(2, (int)($item['gridSpan']['rows'] ?? 1))),
                            ];
                        }
                        if (array_key_exists('showLabel', $item) && empty($item['showLabel'])) {
                            $entry['showLabel'] = false;
                        }
                    }
                    $items[] = $entry;
                }
                if ($items === []) {
                    continue;
                }
                $groupOut = [
                    'id' => (string)$group['id'],
                    'labelKey' => $groupLabelKey,
                    'label' => $groupLabel,
                    'items' => $items,
                ];
                if (!empty($group['rows']) && (int)$group['rows'] === 1) {
                    $groupOut['rows'] = 1;
                }
                $groups[] = $groupOut;
            }
            if ($groups === []) {
                continue;
            }
            $tabs[] = [
                'id' => (string)$tab['id'],
                'labelKey' => $tabLabelKey,
                'label' => $tabLabel,
                'groups' => $groups,
            ];
        }

        if ($tabs === []) {
            $settingsOnly = self::defaultLayout();
            $settingsOnly['tabs'] = array_values(array_filter(
                $settingsOnly['tabs'],
                static fn($t) => (string)($t['id'] ?? '') === 'settings'
            ));
            $settingsOnly['prefs']['activeTab'] = 'settings';
            return self::sanitizeLayout($settingsOnly, $context);
        }

        $prefs = is_array($layout['prefs'] ?? null) ? $layout['prefs'] : [];
        $active = (string)($prefs['activeTab'] ?? '');
        $tabIds = array_map(static fn($t) => (string)$t['id'], $tabs);
        if ($active === '' || !in_array($active, $tabIds, true)) {
            $prefs['activeTab'] = $tabIds[0];
        }

        /* Neue Befehle ergänzt seit 3.12.0 das Hub-Verfahren («known», HubRibbon). Die alten Nachrüstungen (Gruppe «Geräte» 3.4.0,
           Panel-Befehle) laufen nur noch einmal für Layouts ohne «known» (Übernahme). */
        $known = RibbonLayout::knownList($layout['known'] ?? null);
        $legacy = $known === null;
        if ($legacy && empty($prefs['devicesGroup'])) {
            $tabs = self::ensureDevicesGroup($tabs, $catalog);
        }
        if (!$legacy) {
            /* 4.18.1: neue Befehle an ihre Standardstelle (vorher stand der ganze Katalog schon in «known», HubRibbon ergänzte nie). */
            $tabs = RibbonLayout::mergeNewCommands($tabs, $known, self::defaultLayout()['tabs'] ?? [], $catalog);
        }
        $known = $known ?? [];
        foreach (self::catalogIndex(self::persistContext()) as $cid => $_c) {
            if ($cid !== 'separator' && $cid !== 'row_separator' && !in_array($cid, $known, true)) {
                $known[] = (string)$cid;
            }
        }

        $out = [
            'version' => 1,
            'tabs' => $tabs,
            'known' => array_slice($known, 0, RibbonLayout::KNOWN_MAX),
            'shortcuts' => RibbonLayout::shortcutMap($layout['shortcuts'] ?? null),
            'prefs' => [
                'activeTab' => (string)$prefs['activeTab'],
                'collapsed' => !empty($prefs['collapsed']),
                'iconSize' => in_array(($prefs['iconSize'] ?? ''), ['small', 'medium', 'large'], true)
                    ? (string)$prefs['iconSize'] : 'medium',
                'showLabels' => ($prefs['showLabels'] ?? true) !== false,
                'devicesGroup' => true,
            ],
        ];
        return $legacy ? self::ensurePanelCommands($out, $catalog) : $out;
    }

    /**
     * Gruppe «Geräte» (Registrieren, Geräte) in den Tab «present» setzen, nach «Mobile Fernsteuerung», sonst vor «Präsentieren»,
     * sonst ans Ende — nur wenn keiner der beiden Befehle schon irgendwo liegt.
     *
     * @param list<array<string,mixed>> $tabs
     * @param array<string,array<string,mixed>> $catalog
     * @return list<array<string,mixed>>
     */
    private static function ensureDevicesGroup(array $tabs, array $catalog): array
    {
        if (!isset($catalog['device_register']) && !isset($catalog['device_pick'])) {
            return $tabs;
        }
        $presentIdx = null;
        foreach ($tabs as $ti => $tab) {
            if (($tab['id'] ?? '') === 'present' && $presentIdx === null) {
                $presentIdx = $ti;
            }
            foreach ($tab['groups'] ?? [] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id === 'device_register' || $id === 'device_pick') {
                        return $tabs;
                    }
                }
            }
        }
        if ($presentIdx === null) {
            return $tabs;
        }
        $items = [];
        foreach (['device_register', 'device_pick'] as $id) {
            if (isset($catalog[$id])) {
                $items[] = ['id' => $id];
            }
        }
        $groupOut = ['id' => 'devices', 'labelKey' => 'present.device_group', 'label' => '', 'items' => $items];
        $groups = $tabs[$presentIdx]['groups'];
        $pos = count($groups);
        foreach ($groups as $gi => $group) {
            if (($group['id'] ?? '') === 'remote') {
                $pos = $gi + 1;
                break;
            }
            if (($group['id'] ?? '') === 'present') {
                $pos = $gi;
            }
        }
        array_splice($groups, $pos, 0, [$groupOut]);
        $tabs[$presentIdx]['groups'] = $groups;
        return $tabs;
    }

    /**
     * Fehlende Panel-Icons in gespeicherten Layouts nachziehen.
     *
     * @param array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>} $layout
     * @param array<string,array<string,mixed>> $catalog
     * @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>}
     */
    private static function ensurePanelCommands(array $layout, array $catalog): array
    {
        $insertAfter = [
            'panel_studio' => 'panel_timer',   // 4.43.0
            'panel_timebar' => 'panel_studio',
            'panel_media' => 'panel_timebar',
            'panel_ghost' => 'panel_slides',
            'panel_laser' => 'panel_ghost',
            'settings_notes' => 'settings_laser',
            'settings_fullscreen' => 'settings_notes',
            'bildschirme' => 'device_pick',   // 4.27.0: gespeicherte Layouts bekommen den Knopf neben «Gerät wählen»
        ];
        foreach ($insertAfter as $newId => $afterId) {
            if (!isset($catalog[$newId])) {
                continue;
            }
            $layout = self::insertCommandAfter($layout, $newId, $afterId);
        }
        /* Fortschritt/Navigation: aus Audience-Widget → eigene Befehle */
        if (isset($catalog['show_progress'])) {
            $layout = self::insertCommandBefore($layout, 'show_progress', 'widget:audience');
            if (!self::layoutHasCommand($layout, 'show_progress')) {
                $layout = self::insertCommandAfter($layout, 'show_progress', 'back_to_editor');
            }
        }
        if (isset($catalog['show_controls'])) {
            $layout = self::insertCommandAfter($layout, 'show_controls', 'show_progress');
            if (!self::layoutHasCommand($layout, 'show_controls')) {
                $layout = self::insertCommandBefore($layout, 'show_controls', 'widget:audience');
            }
        }
        return $layout;
    }

    /**
     * @param array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>} $layout
     */
    private static function layoutHasCommand(array $layout, string $cmdId): bool
    {
        foreach ($layout['tabs'] as $tab) {
            if (!is_array($tab['groups'] ?? null)) {
                continue;
            }
            foreach ($tab['groups'] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id === $cmdId) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * @param array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>} $layout
     * @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>}
     */
    private static function insertCommandBefore(array $layout, string $newId, string $beforeId): array
    {
        if (self::layoutHasCommand($layout, $newId)) {
            return $layout;
        }

        foreach ($layout['tabs'] as &$tab) {
            if (!is_array($tab['groups'] ?? null)) {
                continue;
            }
            foreach ($tab['groups'] as &$group) {
                $items = $group['items'] ?? [];
                if (!is_array($items)) {
                    continue;
                }
                foreach ($items as $i => $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id !== $beforeId) {
                        continue;
                    }
                    array_splice($items, $i, 0, [['id' => $newId]]);
                    $group['items'] = $items;
                    unset($group, $tab);
                    return $layout;
                }
            }
        }
        unset($group, $tab);
        return $layout;
    }

    /**
     * @param array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>} $layout
     * @return array{version:int,tabs:list<array<string,mixed>>,prefs:array<string,mixed>}
     */
    private static function insertCommandAfter(array $layout, string $newId, string $afterId): array
    {
        foreach ($layout['tabs'] as $tab) {
            if (!is_array($tab['groups'] ?? null)) {
                continue;
            }
            foreach ($tab['groups'] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id === $newId) {
                        return $layout;
                    }
                }
            }
        }

        foreach ($layout['tabs'] as &$tab) {
            if (!is_array($tab['groups'] ?? null)) {
                continue;
            }
            foreach ($tab['groups'] as &$group) {
                $items = $group['items'] ?? [];
                if (!is_array($items)) {
                    continue;
                }
                $afterIdx = null;
                foreach ($items as $i => $item) {
                    $id = is_array($item) ? (string)($item['id'] ?? '') : (string)$item;
                    if ($id === $afterId) {
                        $afterIdx = $i;
                    }
                }
                if ($afterIdx === null) {
                    continue;
                }
                array_splice($items, $afterIdx + 1, 0, [['id' => $newId]]);
                $group['items'] = $items;
                unset($group, $tab);
                return $layout;
            }
            unset($group);
        }
        unset($tab);
        return $layout;
    }

    /** @param array<string,mixed> $layout */
    public static function saveLayout(string $userId, array $layout): array
    {
        $layout = self::stripRuntimeKeys($layout);
        Storage::update(USERS_FILE, function (array $users) use ($userId, $layout) {
            foreach ($users as &$u) {
                if (($u['id'] ?? '') === $userId) {
                    $u[self::USER_KEY] = $layout;
                }
            }
            unset($u);
            return $users;
        }, []);
        return $layout;
    }

    /**
     * @param array<string,mixed> $prefsPartial
     * @return array<string,mixed>
     */
    public static function patchPrefs(string $userId, array $prefsPartial): array
    {
        $user = Auth::findById($userId);
        $stored = is_array($user[self::USER_KEY] ?? null) ? $user[self::USER_KEY] : self::defaultLayout();
        $prefs = is_array($stored['prefs'] ?? null) ? $stored['prefs'] : [];
        if (isset($prefsPartial['activeTab']) && is_string($prefsPartial['activeTab']) && $prefsPartial['activeTab'] !== '') {
            $prefs['activeTab'] = $prefsPartial['activeTab'];
        }
        if (array_key_exists('collapsed', $prefsPartial)) {
            $prefs['collapsed'] = !empty($prefsPartial['collapsed']);
        }
        if (isset($prefsPartial['iconSize']) && in_array($prefsPartial['iconSize'], ['small', 'medium', 'large'], true)) {
            $prefs['iconSize'] = $prefsPartial['iconSize'];
        }
        if (array_key_exists('showLabels', $prefsPartial)) {
            $prefs['showLabels'] = !empty($prefsPartial['showLabels']);
        }
        $stored['prefs'] = $prefs;
        $sanitized = self::sanitizeLayout($stored, self::persistContext());
        self::saveLayout($userId, $sanitized);
        return $sanitized['prefs'];
    }

    public static function resetLayout(string $userId): void
    {
        Storage::update(USERS_FILE, function (array $users) use ($userId) {
            foreach ($users as &$u) {
                if (($u['id'] ?? '') === $userId) {
                    unset($u[self::USER_KEY]);
                }
            }
            unset($u);
            return $users;
        }, []);
    }

    /** @param array<string,mixed> $layout @return array<string,mixed> */
    private static function stripRuntimeKeys(array $layout): array
    {
        unset($layout['customized']);
        return [
            'version' => 1,
            'tabs' => $layout['tabs'] ?? [],
            'known' => RibbonLayout::knownList($layout['known'] ?? null) ?? [],
            'shortcuts' => RibbonLayout::shortcutMap($layout['shortcuts'] ?? null),
            'prefs' => [
                'activeTab' => (string)($layout['prefs']['activeTab'] ?? 'present'),
                'collapsed' => !empty($layout['prefs']['collapsed']),
                'iconSize' => in_array($layout['prefs']['iconSize'] ?? '', ['small', 'medium', 'large'], true)
                    ? (string)$layout['prefs']['iconSize']
                    : 'medium',
                'showLabels' => !array_key_exists('showLabels', $layout['prefs'] ?? [])
                    || !empty($layout['prefs']['showLabels']),
                'devicesGroup' => !empty($layout['prefs']['devicesGroup']),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $layout
     * @param array<string,bool> $context
     * @return array<string,mixed>
     */
    public static function layoutForClient(array $layout, array $context): array
    {
        $layout = self::sanitizeLayout($layout, $context);
        $catalog = self::catalogIndex($context);
        $tabs = [];
        foreach ($layout['tabs'] as $tab) {
            $tabLabel = trim((string)($tab['label'] ?? ''));
            if ($tabLabel === '' && !empty($tab['labelKey'])) {
                $tabLabel = t((string)$tab['labelKey']);
            }
            $groups = [];
            foreach ($tab['groups'] as $group) {
                $groupLabel = trim((string)($group['label'] ?? ''));
                if ($groupLabel === '' && !empty($group['labelKey'])) {
                    $groupLabel = t((string)$group['labelKey']);
                }
                $items = [];
                foreach ($group['items'] as $item) {
                    $id = (string)($item['id'] ?? '');
                    if ($id === '' || !isset($catalog[$id])) {
                        continue;
                    }
                    $clientItem = ['id' => $id];
                    $labelKey = (string)($catalog[$id]['labelKey'] ?? $id);
                    if ($labelKey !== '') {
                        $clientItem['label'] = t($labelKey);
                    }
                    if (!empty($item['instanceId'])) {
                        $clientItem['instanceId'] = (string)$item['instanceId'];
                    }
                    if (!empty($item['gridSpan']) && is_array($item['gridSpan'])) {
                        $clientItem['gridSpan'] = [
                            'cols' => max(1, min(16, (int)($item['gridSpan']['cols'] ?? 1))),
                            'rows' => max(1, min(2, (int)($item['gridSpan']['rows'] ?? 1))),
                        ];
                    }
                    if (array_key_exists('showLabel', $item) && empty($item['showLabel'])) {
                        $clientItem['showLabel'] = false;
                    }
                    $items[] = $clientItem;
                }
                if ($items === []) {
                    continue;
                }
                $groupOut = [
                    'id' => (string)$group['id'],
                    'label' => $groupLabel !== '' ? $groupLabel : (string)$group['id'],
                    'items' => $items,
                ];
                if (!empty($group['rows']) && (int)$group['rows'] === 1) {
                    $groupOut['rows'] = 1;
                }
                $groups[] = $groupOut;
            }
            if ($groups === []) {
                continue;
            }
            $tabs[] = [
                'id' => (string)$tab['id'],
                'label' => $tabLabel !== '' ? $tabLabel : (string)$tab['id'],
                'groups' => $groups,
            ];
        }
        return [
            'version' => 1,
            'tabs' => $tabs,
            'known' => $layout['known'] ?? [],
            'shortcuts' => $layout['shortcuts'] ?? [],
            'prefs' => $layout['prefs'],
        ];
    }

    /** Standard-Layout für «Zurücksetzen» und neue Befehle im Browser (HubRibbon). @param array<string,bool> $context */
    public static function defaultForClient(array $context): array
    {
        $out = self::layoutForClient(self::defaultLayout(), $context);
        unset($out['known'], $out['shortcuts']);
        return $out;
    }

    /**
     * @param array<string,bool> $context
     * @return list<array<string,mixed>>
     */
    public static function catalogForClient(array $context): array
    {
        $out = [];
        foreach (self::availableCatalog($context) as $cmd) {
            $entry = [
                'id' => $cmd['id'],
                'kind' => $cmd['kind'],
                'category' => $cmd['category'] ?? 'present',
                'label' => t((string)($cmd['labelKey'] ?? $cmd['id'])),
            ];
            if (!empty($cmd['icon'])) {
                $entry['icon'] = $cmd['icon'];
            } elseif (($cmd['kind'] ?? '') === 'widget') {
                $entry['icon'] = 'widget';
            } elseif (($cmd['kind'] ?? '') === 'separator') {
                $entry['icon'] = 'separator';
            } elseif (($cmd['kind'] ?? '') === 'row_separator') {
                $entry['icon'] = 'row_separator';
            }
            if (!empty($cmd['gridSpan']) && is_array($cmd['gridSpan'])) {
                $entry['gridSpan'] = [
                    'cols' => max(1, min(16, (int)($cmd['gridSpan']['cols'] ?? 1))),
                    'rows' => max(1, min(2, (int)($cmd['gridSpan']['rows'] ?? 1))),
                ];
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * @param array<string,bool> $context
     * @return list<array<string,mixed>>
     */
    public static function commandDefsForClient(array $context): array
    {
        $out = [];
        foreach (self::availableCatalog($context) as $cmd) {
            $entry = [
                'id' => $cmd['id'],
                'kind' => $cmd['kind'],
                'label' => t((string)($cmd['labelKey'] ?? $cmd['id'])),
            ];
            if (($cmd['id'] ?? '') === 'back_to_editor') {
                $entry['title'] = t('present.back_to_editor');
            } elseif (!empty($cmd['titleKey'])) {
                $entry['title'] = t((string)$cmd['titleKey']);
            }
            foreach (['icon', 'domId', 'triggerId', 'settingsPanel', 'templateId', 'gridSpan', 'hrefKey', 'target'] as $key) {
                if (isset($cmd[$key]) && $cmd[$key] !== '' && $cmd[$key] !== []) {
                    $entry[$key] = $cmd[$key];
                }
            }
            $out[] = $entry;
        }
        return $out;
    }
}
