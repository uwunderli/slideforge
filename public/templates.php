<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/includes/element_icons.php';
Auth::requireLogin();
$me = Auth::currentUser();
$isAdmin = Auth::isAdmin();

Presentation::removeOrphanSlideTemplates();

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    // ---- Reihenfolge der Text-/Folienvorlagen (Drag & Drop, per fetch als JSON gesendet -
    // $_POST ist bei JSON-Bodies leer, daher eigene CSRF-Prüfung aus dem Body) ----
    header('Content-Type: application/json; charset=utf-8');
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $body['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Ungültiges CSRF-Token.']);
        exit;
    }
    $bodyAction = $body['action'] ?? '';
    if ($bodyAction === 'reorder_text_templates') {
        if (!$isAdmin) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Nur für Administratoren.']);
            exit;
        }
        if (is_array($body['ids'] ?? null)) {
            TextTemplate::reorder(array_map('strval', $body['ids']));
        }
    } elseif ($bodyAction === 'reorder_slide_templates') {
        if (is_array($body['ids'] ?? null)) {
            Presentation::reorderTemplates($me['id'], array_map('strval', $body['ids']));
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'export_layout_set') {
    $setId = (string)($_GET['id'] ?? '');
    $meta = Presentation::getMeta($setId);
    $canUse = $meta
        && LayoutSet::isLayoutSet($setId)
        && ($meta['owner_id'] === $me['id'] || !empty($meta['template_shared']) || $isAdmin);
    if (!$canUse) {
        http_response_code(403);
        die(t('tpl.no_permission'));
    }
    $filenameBase = Exporter::sanitizeFilename((string)($meta['title'] ?? t('tpl.default_layout_set_title')));
    $tmpArchive = sys_get_temp_dir() . '/sf_layoutset_' . bin2hex(random_bytes(6)) . '.chs';
    try {
        LayoutSet::exportArchive($setId, $tmpArchive);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filenameBase . '.chs"');
        header('Content-Length: ' . filesize($tmpArchive));
        readfile($tmpArchive);
    } finally {
        @unlink($tmpArchive);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // Schriftarten: Upload/Löschen entfällt (3.9.0) — die Schriften kommen aus dem Hub (Einstellungen › Hub › Palette › Schriften).

    // ---- Textvorlagen (nur Admin) ----
    if ($action === 'add_text_template' && $isAdmin) {
        TextTemplate::create(['name' => t('tpl.default_text_name')]);
        $msg = t('tpl.text_added');
    }
    if ($action === 'update_text_template' && $isAdmin) {
        TextTemplate::update($_POST['id'] ?? '', [
            'name' => trim($_POST['name'] ?? '') !== '' ? trim($_POST['name']) : t('tpl.default_text_name'),
            'fontFamily' => $_POST['fontFamily'] ?? 'Open Sans',
            'fontSize' => max(6, (int)($_POST['fontSize'] ?? 32)),
            'fontWeight' => ($_POST['fontWeight'] ?? '') === 'bold' ? 'bold' : 'normal',
            'italic' => isset($_POST['italic']),
            'underline' => isset($_POST['underline']),
            'strikethrough' => isset($_POST['strikethrough']),
            'uppercase' => isset($_POST['uppercase']),
            'smallCaps' => isset($_POST['smallCaps']),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#ffffff',
            'align' => in_array($_POST['align'] ?? '', ['left', 'center', 'right'], true) ? $_POST['align'] : 'left',
            'w' => max(20, (int)($_POST['w'] ?? 500)),
            'h' => max(10, (int)($_POST['h'] ?? 60)),
        ]);
        $msg = t('tpl.text_saved');
    }
    if ($action === 'delete_text_template' && $isAdmin) {
        $deleteId = (string)($_POST['id'] ?? '');
        if (TextTemplate::isFallback($deleteId)) {
            $error = t('tpl.text_fallback_cannot_delete');
        } else {
            TextTemplate::delete($deleteId);
            $msg = t('tpl.text_deleted');
        }
    }
    if ($action === 'duplicate_text_template' && $isAdmin) {
        TextTemplate::duplicate($_POST['id'] ?? '');
        $msg = t('tpl.text_duplicated');
    }

    if ($action === 'save_element_links' && $isAdmin) {
        $links = [];
        foreach (ElementLink::allRoles() as $role) {
            if (!array_key_exists($role, $_POST['el_text_template'] ?? [])) {
                continue;
            }
            $val = trim((string)$_POST['el_text_template'][$role]);
            $links[$role] = $val !== '' ? $val : null;
        }
        ElementLink::save($links);
        $msg = t('tpl.element_links_saved');
    }

    // ---- Folienvorlagen (jeder für eigene, Admin für alle) ----
    if ($action === 'create_slide_template') {
        $title = trim($_POST['title'] ?? '') !== '' ? trim($_POST['title']) : t('tpl.default_slide_title');
        $tid = Presentation::createTemplate($me['id'], $title);
        redirect('editor.php?id=' . urlencode($tid));
        exit;
    }
    if ($action === 'create_layout_set') {
        $title = trim($_POST['title'] ?? '') !== '' ? trim($_POST['title']) : t('tpl.default_layout_set_title');
        // 4.42.0: «Neue Vorlage» = Kopie der Standardvorlage (Palette, Stile, Elemente); ohne Standardvorlage leer.
        $defaultSetId = Presentation::defaultLayoutSetId();
        if ($defaultSetId !== null && LayoutSet::isLayoutSet($defaultSetId)) {
            $tid = LayoutSet::duplicate($defaultSetId, $me['id']);
            Presentation::updateMeta($tid, ['title' => $title]);
        } else {
            $tid = LayoutSet::create($me['id'], $title);
        }
        redirect('editor.php?id=' . urlencode($tid));
        exit;
    }
    if ($action === 'import_layout_set_archive') {
        // Datei aus dem FileForge-Dialog (Urs 27.11.: «FF Piker verwenden»), als die Person über AppCall geholt
        $archiveRef = (string)($_POST['layout_set_ref'] ?? '');
        if ($archiveRef === '') {
            $error = t('tpl.layout_set_import_no_file');
        } else {
            try {
                $ff = FfFile::fetchTemp((string)$me['id'], $archiveRef);
                if (!LayoutSet::isAllowedArchiveUpload($ff['path'], $ff['name'])) {
                    $error = t('tpl.layout_set_import_invalid_type');
                } else {
                    LayoutSet::importArchive($me['id'], $ff['path']);
                    $msg = t('tpl.layout_set_imported');
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
    if ($action === 'import_template_to_layout_set') {
        $setId = $_POST['layout_set_id'] ?? '';
        $templateId = $_POST['template_id'] ?? '';
        $layoutKey = trim((string)($_POST['layout_key'] ?? ''));
        $deleteSource = isset($_POST['delete_source']);
        $tMeta = Presentation::getMeta($templateId);
        $canUse = $tMeta && !empty($tMeta['is_template']) && empty($tMeta['is_layout_set'])
            && ($tMeta['owner_id'] === $me['id'] || !empty($tMeta['template_shared']) || $isAdmin);
        $canEditSet = LayoutSet::isLayoutSet($setId) && Presentation::canUseTemplate($setId, $me['id'])
            && (Presentation::getMeta($setId)['owner_id'] === $me['id'] || $isAdmin);
        if (!$canUse || !$canEditSet) {
            $error = t('tpl.no_permission');
        } else {
            try {
                if ($layoutKey === '') {
                    $layoutKey = LayoutSet::layoutKeyFromTitle($tMeta['title'] ?? '');
                }
                LayoutSet::importSlideTemplate($setId, $templateId, $layoutKey);
                if ($deleteSource && $tMeta['owner_id'] === $me['id']) {
                    Presentation::delete($templateId);
                    $msg = t('tpl.template_moved_to_set');
                } else {
                    $msg = t('tpl.template_imported_to_set');
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
    if ($action === 'duplicate_slide_template') {
        $tid = $_POST['id'] ?? '';
        $meta = Presentation::getMeta($tid);
        if ($meta && !empty($meta['is_template']) && ($meta['owner_id'] === $me['id'] || !empty($meta['template_shared']) || $isAdmin)) {
            Presentation::duplicateTemplate($tid, $me['id']);
            $msg = t('tpl.slide_duplicated');
        } else {
            $error = t('tpl.no_permission');
        }
    }
    if ($action === 'delete_slide_template') {
        $tid = $_POST['id'] ?? '';
        $meta = Presentation::getMeta($tid);
        if ($meta && !empty($meta['is_template']) && ($meta['owner_id'] === $me['id'] || $isAdmin)) {
            if (Presentation::delete($tid)) {
                $msg = t('tpl.slide_deleted');
            } else {
                $error = t('tpl.delete_failed');
            }
        } else {
            $error = t('tpl.no_permission');
        }
    }
    if ($action === 'toggle_slide_template_shared') {
        $tid = $_POST['id'] ?? '';
        $meta = Presentation::getMeta($tid);
        if ($meta && !empty($meta['is_template']) && ($meta['owner_id'] === $me['id'] || $isAdmin)) {
            Presentation::setTemplateShared($tid, ($_POST['shared'] ?? '') === '1');
            $msg = t('tpl.share_updated');
        } else {
            $error = t('tpl.no_permission');
        }
    }
    if ($action === 'duplicate_layout_set') {
        $setId = $_POST['id'] ?? '';
        $meta = Presentation::getMeta($setId);
        $canUse = $meta && LayoutSet::isLayoutSet($setId)
            && ($meta['owner_id'] === $me['id'] || !empty($meta['template_shared']) || $isAdmin);
        if (!$canUse) {
            $error = t('tpl.no_permission');
        } else {
            try {
                LayoutSet::duplicate($setId, $me['id']);
                $msg = t('tpl.layout_set_duplicated');
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
    if ($action === 'delete_layout_set') {
        $setId = $_POST['id'] ?? '';
        $meta = Presentation::getMeta($setId);
        if ($meta && Presentation::isDefaultLayoutSet($setId)) {
            $error = t('design.default_cannot_delete');
        } elseif ($meta && LayoutSet::isLayoutSet($setId) && ($meta['owner_id'] === $me['id'] || $isAdmin)) {
            if (Presentation::delete($setId)) {
                $msg = t('tpl.layout_set_deleted');
            } else {
                $error = t('tpl.delete_failed');
            }
        } else {
            $error = t('tpl.no_permission');
        }
    }

    // Automatisches Speichern (3.8.3, sf-settings.js): Antwort als JSON statt Seite.
    if (($_POST['ajax'] ?? '') === '1') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $error === '', 'error' => $error, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$logosImporterEnabled = Auth::logosImporterEnabled($me);
ElementLink::ensureDefaults();
$allowedTplTabs = ['slides', 'texts', 'vorlageelemente', 'fonts', 'colors'];
$activeTab = $_GET['tab'] ?? ($_POST['tab'] ?? 'slides');
if (!in_array($activeTab, $allowedTplTabs, true)) $activeTab = 'slides';

$brandColors = Config::brandColors();
$customFonts = FontLibrary::customFonts();
$fontFamilies = FontLibrary::allFamilies();
$textTemplates = TextTemplate::listAll();
$elementTextLinks = ElementLink::map();
[$myTemplates, $sharedTemplates] = Presentation::listTemplatesForUser($me['id']);
$mySlideTemplates = array_values(array_filter($myTemplates, fn($t) => empty($t['is_layout_set'])));
$sharedSlideTemplates = array_values(array_filter($sharedTemplates, fn($t) => empty($t['is_layout_set'])));
[$myLayoutSets, $sharedLayoutSets] = LayoutSet::listForUser($me['id']);
$defaultLayoutSetId = (string)Presentation::defaultLayoutSetId();   // 4.42.0: Standardvorlage, nicht löschbar
/* Vorlagen-Ordner gewählt (4.36.2): Gruppen «Im Vorlagen-Ordner» / «Noch nicht im Ordner»; sonst eine Gruppe ohne Überschrift */
$folderMode = TemplateStore::dir((string)$me['id']) !== null;
$groupList = static function (array $list) use ($folderMode): array {
    if (!$folderMode) {
        return [['key' => 'main', 'title' => '', 'hint' => '', 'items' => $list]];
    }
    return [
        ['key' => 'main', 'title' => 'Im Vorlagen-Ordner', 'hint' => 'Freigeben und Löschen im FileForge-Ordner.', 'items' => array_values(array_filter($list, static fn($t) => !empty($t['ff_ref'])))],
        ['key' => 'pending', 'title' => 'Noch nicht im Ordner', 'hint' => 'Diese liegen nur in der FolienSchmiede. «In Vorlagen-Ordner übernehmen …» legt sie in den Ordner.', 'items' => array_values(array_filter($list, static fn($t) => empty($t['ff_ref'])))],
    ];
};
$setGroups = $groupList($myLayoutSets);
$tplGroups = $groupList($mySlideTemplates);

$FONT_OPTIONS = $fontFamilies;

$pageTitle = SettingsNav::label((string)$activeTab); // Seitentitel = Name des Unterpunkts (3.9.3)
require __DIR__ . '/includes/header.php';
?>
<div class="container sf-set" style="max-width: 860px;">
  <?php /* Reiter für alle Einstellungen (3.8.3): Vorlagen hier, Allgemein/Rechtschreibung/Medien in admin_settings.php (nur Admin). */ ?>
  <?php $sfSetActive = $activeTab; $sfSetIsAdmin = $isAdmin; require __DIR__ . '/includes/settings_nav.php'; ?>

  <?php if ($error): ?><div class="alert alert-error"><?= nl2br(h($error)) ?></div><?php endif; ?>
  <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>

  <?php if ($activeTab === 'colors'): ?>

    <?php /* 3.9.2 (Regel Urs 09.11. «Markenfarben und Emojis: ein Standard»): Markenfarben gibt es nur noch im Hub (Einstellungen ›
             Branding › Palette). Hier nur zur Ansicht; jede Farbwahl der FolienSchmiede zeigt sie im «▾» des Farbfelds. */ ?>
    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.brand_colors_heading')) ?></h2></div>
    <p class="muted small"><?= h(t('tpl.brand_colors_hub_desc')) ?></p>
    <?php if ($brandColors): ?>
      <div class="brand-palette" role="list" style="grid-template-columns: repeat(auto-fill, minmax(40px,1fr)); max-width:500px;">
        <?php foreach ($brandColors as $c): ?>
          <div class="brand-swatch" role="listitem" style="background:<?= h($c['hex']) ?>; cursor:default;" title="<?= h($c['name']) ?> (<?= h($c['hex']) ?>)" aria-label="<?= h($c['name']) ?>"></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="muted small"><?= h(t('tpl.brand_colors_hub_unavailable')) ?></p>
    <?php endif; ?>
    <?php if ($isAdmin): ?>
      <p><a class="hub-btn hub-btn--sm" href="/admin/settings.php?tab=branding" target="_top"><?= h(t('tpl.brand_colors_hub_link')) ?></a></p>
    <?php endif; ?>

  <?php elseif ($activeTab === 'fonts'): ?>
    <?php /* 3.9.0: Schriften kommen aus dem Hub; hier nur Anzeige und Verweis. Alte eigene Schriften laufen im Übergang weiter. */
      $hubFams = FontLibrary::hubFamilies();
      $hubAdmin = (function_exists('churchforge_hub_url') ? rtrim((string)churchforge_hub_url(), '/') : '') . '/admin/settings.php?tab=branding#hub-schriften-admin'; ?>

    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.fonts_heading')) ?></h2></div>
    <p class="muted small"><?= h(t('tpl.fonts_hub_desc')) ?></p>
    <?php if ($isAdmin): ?>
      <p><a class="button button-sm hub-btn hub-btn--sm" href="<?= h($hubAdmin) ?>" target="_top"><?= h(t('tpl.fonts_hub_link')) ?></a></p>
    <?php endif; ?>

    <div class="options-subtitle"><?= h(t('tpl.fonts_hub_heading')) ?></div>
    <?php if (!$hubFams): ?>
      <p class="muted small"><?= h(t('tpl.fonts_hub_empty')) ?></p>
    <?php else: ?>
      <?php foreach ($hubFams as $f): ?>
        <div class="font-row">
          <div class="font-row-preview" style="font-family:'<?= h(FontLibrary::sanitizeFamily($f['family'])) ?>', sans-serif;">Aa Bb Cc 123</div>
          <div class="font-row-meta">
            <strong><?= h($f['family']) ?></strong>
            <span class="text-template-meta"><?= h(implode(' · ', array_map(static fn ($fc) => (int)($fc['weight'] ?? 400) . (($fc['style'] ?? '') === 'italic' ? ' kursiv' : ''), $f['faces']))) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <div class="options-subtitle" style="margin-top:20px;"><?= h(t('tpl.fonts_builtin')) ?></div>
    <p class="muted small"><?= h(implode(', ', FontLibrary::SYSTEM_FONTS)) ?></p>

    <?php if ($customFonts): ?>
      <div class="options-subtitle" style="margin-top:20px;"><?= h(t('tpl.fonts_legacy_heading')) ?></div>
      <p class="muted small"><?= h(t('tpl.fonts_legacy_desc')) ?></p>
      <?php foreach ($customFonts as $f): ?>
        <div class="font-row">
          <div class="font-row-preview" style="font-family:'<?= h(FontLibrary::sanitizeFamily((string)$f['family'])) ?>', sans-serif;">Aa Bb Cc 123</div>
          <div class="font-row-meta">
            <strong><?= h($f['name'] ?? $f['family']) ?></strong>
            <span class="text-template-meta"><?= h($f['family']) ?> · <?= h(strtoupper($f['format'] ?? '')) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

  <?php elseif ($activeTab === 'vorlageelemente'): ?>

    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.vorlageelemente_heading')) ?></h2></div>
    <p style="color:var(--text-muted); font-size:0.9rem;"><?= h(t('tpl.vorlageelemente_desc')) ?></p>

    <?php if (!$isAdmin): ?>
      <div class="alert alert-success"><?= h(t('tpl.admin_only_vorlageelemente')) ?></div>
    <?php endif; ?>

    <form method="post"<?= $isAdmin ? ' data-sf-autosave' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="save_element_links">
      <input type="hidden" name="tab" value="vorlageelemente">
      <div style="overflow-x:auto; margin-top:16px;">
        <table class="data-table element-links-table" style="width:100%; font-size:0.88rem;">
          <thead>
            <tr>
              <th></th>
              <th><?= h(t('tpl.sermon_element')) ?></th>
              <th><?= h(t('tpl.sermon_text_template')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php
            $linkRoles = LayoutSet::STANDARD_ELEMENT_ROLES;
            if ($logosImporterEnabled) {
                $linkRoles = array_values(array_unique(array_merge(
                    $linkRoles,
                    LayoutSet::LOGOS_ZONE_ROLES
                )));
            }
            foreach ($linkRoles as $role):
              $currentTpl = $elementTextLinks[$role] ?? '';
            ?>
            <tr>
              <td class="element-links-icon-cell"><span class="element-row-icon"><?= sf_element_icon($role) ?></span></td>
              <td>
                <?= h(t('logos.role_' . $role)) ?>
                <?php if ($logosImporterEnabled && in_array($role, LayoutSet::LOGOS_ZONE_ROLES, true)): ?>
                  <span class="element-links-logos-tag">Logos</span>
                <?php endif; ?>
              </td>
              <td>
                <select name="el_text_template[<?= h($role) ?>]" <?= $isAdmin ? '' : 'disabled' ?>>
                  <option value="">— <?= h(t('tpl.element_link_none')) ?> —</option>
                  <?php foreach ($textTemplates as $tt): ?>
                    <option value="<?= h($tt['id']) ?>" <?= $currentTpl === $tt['id'] ? 'selected' : '' ?>><?= h($tt['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($isAdmin): ?><span class="sf-set__state" data-sf-save-state aria-live="polite"></span><?php endif; ?>
    </form>

  <?php elseif ($activeTab === 'texts'): ?>

    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.texts_heading')) ?></h2></div>
    <p style="color:var(--text-muted); font-size:0.9rem;"><?= h(t('tpl.texts_desc')) ?></p>

    <?php if (!$isAdmin): ?>
      <div class="alert alert-success"><?= h(t('tpl.admin_only_texts')) ?></div>
    <?php endif; ?>

    <div id="textTemplatesList">
    <?php foreach ($textTemplates as $t): ?>
      <?php $isFallbackTpl = TextTemplate::isFallback((string)($t['id'] ?? '')); ?>
      <details class="text-template-row<?= $isFallbackTpl ? ' text-template-row--fallback' : '' ?>" <?= $isAdmin ? 'draggable="true" data-tpl-id="' . h($t['id']) . '"' : '' ?>>
        <summary class="text-template-summary">
          <?php if ($isAdmin): ?><span class="text-template-drag-handle" title="Ziehen zum Sortieren">⠿</span><?php endif; ?>
          <span class="text-template-preview" style="font-family:'<?= h($t['fontFamily']) ?>',sans-serif; font-weight:<?= h($t['fontWeight']) ?>; color:<?= h($t['color']) ?>;"><?= h($t['name']) ?></span>
          <?php if ($isFallbackTpl): ?>
            <span class="perm-tag edit"><?= h(t('tpl.text_fallback_badge')) ?></span>
          <?php endif; ?>
          <span class="text-template-meta"><?= (int)$t['fontSize'] ?>px &middot; <?= h($t['fontFamily']) ?></span>
        </summary>
        <?php if ($isFallbackTpl): ?>
          <p class="text-template-fallback-hint"><?= h(t('tpl.text_fallback_desc')) ?></p>
        <?php endif; ?>
        <form method="post" style="margin-top:14px;"<?= $isAdmin ? ' data-sf-autosave' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="update_text_template">
        <input type="hidden" name="id" value="<?= h($t['id']) ?>">
        <div class="row">
          <div>
            <label style="margin-top:0;"><?= h(t('tpl.name')) ?></label>
            <input type="text" name="name" value="<?= h($t['name']) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
          </div>
          <div>
            <label style="margin-top:0;"><?= h(t('tpl.font')) ?></label>
            <?php /* 3.9.10: durchsuchbare Schriftwahl (SfFontSelect); die Liste kommt einmal aus #sf-font-data, hier nur der Wert. */ ?>
            <select name="fontFamily" data-sf-font-select title="<?= h(t('tpl.font')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
              <option value="<?= h((string)$t['fontFamily']) ?>" selected><?= h((string)$t['fontFamily']) ?></option>
            </select>
          </div>
        </div>
        <div class="row">
          <div>
            <label><?= h(t('tpl.size')) ?></label>
            <input type="number" name="fontSize" value="<?= (int)$t['fontSize'] ?>" <?= $isAdmin ? '' : 'disabled' ?>>
          </div>
          <div>
            <label><?= h(t('tpl.width')) ?></label>
            <input type="number" name="w" value="<?= (int)$t['w'] ?>" <?= $isAdmin ? '' : 'disabled' ?>>
          </div>
          <div>
            <label><?= h(t('tpl.height')) ?></label>
            <input type="number" name="h" value="<?= (int)$t['h'] ?>" <?= $isAdmin ? '' : 'disabled' ?>>
          </div>
        </div>
        <div class="row" style="align-items:center;">
          <div>
            <label><?= h(t('tpl.color')) ?></label>
            <?php /* Farbfeld + «▾» mit den Markenfarben des Hubs: sf-color.js (HubColorPicker, 3.9.2) */ ?>
            <input type="color" id="color_<?= h($t['id']) ?>" name="color" value="<?= h($t['color']) ?>" aria-label="<?= h(t('tpl.color')) ?>" <?= $isAdmin ? '' : 'disabled' ?>>
          </div>
          <div>
            <label><?= h(t('tpl.align')) ?></label>
            <select name="align" <?= $isAdmin ? '' : 'disabled' ?>>
              <option value="left" <?= $t['align'] === 'left' ? 'selected' : '' ?>><?= h(t('tpl.align_left')) ?></option>
              <option value="center" <?= $t['align'] === 'center' ? 'selected' : '' ?>><?= h(t('tpl.align_center')) ?></option>
              <option value="right" <?= $t['align'] === 'right' ? 'selected' : '' ?>><?= h(t('tpl.align_right')) ?></option>
            </select>
          </div>
        </div>
        <label><?= h(t('tpl.format')) ?></label>
        <div class="format-toggle-group">
          <label class="format-toggle-btn" style="font-weight:700;" title="<?= h(t('props.bold')) ?>"><input type="checkbox" name="fontWeight" value="bold" hidden <?= $t['fontWeight'] === 'bold' ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>B</label>
          <label class="format-toggle-btn" style="font-style:italic;" title="<?= h(t('props.italic')) ?>"><input type="checkbox" name="italic" hidden <?= !empty($t['italic']) ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>I</label>
          <label class="format-toggle-btn" style="text-decoration:underline;" title="<?= h(t('props.underline')) ?>"><input type="checkbox" name="underline" hidden <?= !empty($t['underline']) ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>U</label>
          <label class="format-toggle-btn" style="text-decoration:line-through;" title="<?= h(t('props.strikethrough')) ?>"><input type="checkbox" name="strikethrough" hidden <?= !empty($t['strikethrough']) ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>S</label>
          <label class="format-toggle-btn" style="font-size:0.72em; letter-spacing:0.02em;" title="<?= h(t('props.uppercase')) ?>"><input type="checkbox" name="uppercase" hidden <?= !empty($t['uppercase']) ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>AA</label>
          <label class="format-toggle-btn" style="font-variant:small-caps;" title="<?= h(t('props.smallcaps')) ?>"><input type="checkbox" name="smallCaps" hidden <?= !empty($t['smallCaps']) ? 'checked' : '' ?> <?= $isAdmin ? '' : 'disabled' ?>>Aa</label>
        </div>
        <?php if ($isAdmin): ?>
        <div style="display:flex; gap:8px; margin-top:12px; align-items:center;">
          <?php if (!$isFallbackTpl): ?>
          <button type="submit" name="action" value="duplicate_text_template" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
          <button type="submit" name="action" value="delete_text_template" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" data-sf-confirm="<?= h(t('tpl.delete_text_confirm', ['name' => $t['name']])) ?>" data-sf-confirm-danger><?= h(t('tpl.delete')) ?></button>
          <?php endif; ?>
          <span class="sf-set__state" data-sf-save-state aria-live="polite"></span>
        </div>
        <?php endif; ?>
        </form>
      </details>
    <?php endforeach; ?>
    </div>

    <?php if ($isAdmin): ?>
      <form method="post" style="margin-top:10px;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="add_text_template">
        <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.add_text')) ?></button>
      </form>
    <?php endif; ?>

  <?php elseif ($activeTab === 'slides'): ?>

    <?php /* Je Person (Urs 27.11.: aus dem Menüband der Startseite in die Modul-Einstellungen; 3.8.3 für alle, nicht nur Admin). */ ?>
    <div class="section-header" style="margin-top:8px;"><h2>Vorlagen-Ordner</h2></div>
    <p class="muted small">Ordner in FileForge, aus dem «Aus Vorlage …» deine Vorlagen (.cfs) anbietet.</p>
    <p class="sf-set__row">Gewählt: <strong id="sfTplDirLabel" aria-live="polite">…</strong>
      <button type="button" id="sfTplDirPick" class="hub-btn hub-btn--sm">Ordner wählen …</button>
      <button type="button" id="sfTplDirClear" class="hub-btn hub-btn--ghost hub-btn--sm" hidden>Entfernen</button></p>
    <div id="sfTplFolder" class="sf-tplfolder" hidden>
      <p class="muted small">Ab jetzt liegen Folien-Sets (Unterordner «Folien-Sets») und Vorlagen in diesem Ordner. Jede Änderung wird dort gespeichert; Freigeben geht über FileForge.
        Hier legst du fest, was welche Datei ist. Hast du Sets in der FolienSchmiede geändert, übernimm sie mit «In Vorlagen-Ordner übernehmen …»; sie werden in den Unterordner «Folien-Sets» geschrieben.</p>
      <p class="sf-set__row"><button type="button" id="sfTplMigrate" class="hub-btn hub-btn--sm">In Vorlagen-Ordner übernehmen …</button>
        <span class="muted small" id="sfTplFolderState" aria-live="polite"></span></p>
      <div id="sfTplFolderList"></div>
    </div>

    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.layout_sets_heading')) ?></h2></div>
    <p style="color:var(--text-muted); font-size:0.9rem;"><?= h(t('tpl.layout_sets_desc')) ?></p>
    <form method="post" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin-bottom:10px;">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="create_layout_set">
      <div style="flex:1; min-width:200px;">
        <label style="margin-top:0;"><?= h(t('tpl.name')) ?></label>
        <input type="text" name="title" placeholder="<?= h(t('tpl.layout_set_name_placeholder')) ?>">
      </div>
      <button type="submit" class="button button-sm hub-btn hub-btn--primary hub-btn--sm"><?= h(t('tpl.create_layout_set')) ?></button>
    </form>
    <form method="post" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin-bottom:20px;" data-hub-page-busy="<?= h(t('tpl.layout_set_import_busy')) ?>">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="import_layout_set_archive">
      <div style="flex:1; min-width:240px;">
        <label for="layout_set_archive" style="margin-top:0;"><?= h(t('tpl.layout_set_import_label')) ?></label>
        <?= FfFile::fieldHtml('layout_set_ref', 'layout_set_archive', ['chs', 'zip'], t('tpl.layout_set_import_label')) ?>
      </div>
      <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.layout_set_import_submit')) ?></button>
    </form>
    <?php if (empty($myLayoutSets) && empty($sharedLayoutSets)): ?>
      <div class="empty-state"><?= h(t('tpl.no_layout_sets')) ?></div>
    <?php else: ?>
      <?php foreach ($setGroups as $grp): if (empty($grp['items'])) { continue; } ?>
      <?php if ($grp['title'] !== ''): ?><h3 class="sf-tplgrp"><?= h($grp['title']) ?></h3><p class="muted small sf-tplgrp__hint"><?= h($grp['hint']) ?></p><?php endif; ?>
      <ul class="share-list">
        <?php foreach ($grp['items'] as $t): ?>
          <li>
            <span><?= h($t['title']) ?> <span class="perm-tag <?= !empty($t['template_shared']) ? 'edit' : 'view' ?>"><?= !empty($t['template_shared']) ? h(t('tpl.shared_badge')) : h(t('tpl.private_badge')) ?></span></span>
            <div style="display:flex; gap:8px; align-items:center;">
              <a href="editor.php?id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.edit')) ?></a>
              <a href="design.php?set=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('design.ui_button')) ?></a>
              <a href="templates.php?tab=slides&action=export_layout_set&id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.layout_set_export')) ?></a>
<?php if (empty($t['ff_ref'])): ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="toggle_slide_template_shared">
                <input type="hidden" name="tab" value="slides">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <input type="hidden" name="shared" value="<?= !empty($t['template_shared']) ? '' : '1' ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= !empty($t['template_shared']) ? h(t('tpl.make_private')) : h(t('tpl.share_all')) ?></button>
              </form>
<?php endif; ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="duplicate_layout_set">
                <input type="hidden" name="tab" value="slides">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
              </form>
<?php if (empty($t['ff_ref']) && (string)$t['id'] !== $defaultLayoutSetId): ?>
              <form method="post" class="inline-form" data-sf-confirm="<?= h(t('tpl.delete_layout_set_confirm', ['name' => $t['title']])) ?>" data-sf-confirm-danger>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_layout_set">
                <input type="hidden" name="tab" value="slides">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.delete')) ?></button>
              </form>
<?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endforeach; ?>
      <?php if (!empty($sharedLayoutSets)): ?>
      <div class="section-header" style="margin-top:20px;"><h2><?= h(t('tpl.shared_by_others_heading')) ?></h2></div>
      <ul class="share-list">
        <?php foreach ($sharedLayoutSets as $t): ?>
          <li>
            <span><?= h($t['title']) ?></span>
            <div style="display:flex; gap:8px; align-items:center;">
              <a href="editor.php?id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.edit')) ?></a>
              <a href="design.php?set=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('design.ui_button')) ?></a>
              <a href="templates.php?tab=slides&action=export_layout_set&id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.layout_set_export')) ?></a>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="duplicate_layout_set">
                <input type="hidden" name="tab" value="slides">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    <?php endif; ?>

    <div class="section-header" style="margin-top:28px;"><h2><?= h(t('tpl.new_slide_heading')) ?></h2></div>
    <form method="post" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="create_slide_template">
      <div style="flex:1; min-width:200px;">
        <label style="margin-top:0;"><?= h(t('tpl.name')) ?></label>
        <input type="text" name="title" placeholder="<?= h(t('tpl.slide_name_placeholder')) ?>">
      </div>
      <button type="submit" class="button button-sm hub-btn hub-btn--primary hub-btn--sm"><?= t('tpl.create_and_edit') ?></button>
    </form>

    <div class="section-header"><h2><?= h(t('tpl.my_slides_heading')) ?></h2></div>
    <?php if (empty($mySlideTemplates)): ?>
      <div class="empty-state"><?= h(t('tpl.no_own_slides')) ?></div>
    <?php else: ?>
      <?php foreach ($tplGroups as $grp): if (empty($grp['items'])) { continue; } ?>
      <?php if ($grp['title'] !== ''): ?><h3 class="sf-tplgrp"><?= h($grp['title']) ?></h3><p class="muted small sf-tplgrp__hint"><?= h($grp['hint']) ?></p><?php endif; ?>
      <ul class="share-list"<?= $grp['key'] === 'main' ? ' id="slideTemplatesList"' : '' ?>>
        <?php foreach ($grp['items'] as $t): ?>
          <li draggable="true" data-tpl-id="<?= h($t['id']) ?>">
            <span><span class="text-template-drag-handle" title="Ziehen zum Sortieren">⠿</span> <?= h($t['title']) ?> <span class="perm-tag <?= !empty($t['template_shared']) ? 'edit' : 'view' ?>"><?= !empty($t['template_shared']) ? h(t('tpl.shared_badge')) : h(t('tpl.private_badge')) ?></span></span>
            <div style="display:flex; gap:8px; align-items:center;">
              <a href="editor.php?id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.edit')) ?></a>
<?php if (empty($t['ff_ref'])): ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="toggle_slide_template_shared">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <input type="hidden" name="shared" value="<?= !empty($t['template_shared']) ? '' : '1' ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= !empty($t['template_shared']) ? h(t('tpl.make_private')) : h(t('tpl.share_all')) ?></button>
              </form>
<?php endif; ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="duplicate_slide_template">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
              </form>
<?php if (empty($t['ff_ref'])): ?>
              <form method="post" class="inline-form" data-sf-confirm="<?= h(t('tpl.delete_slide_confirm', ['name' => $t['title']])) ?>" data-sf-confirm-danger>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_slide_template">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.delete')) ?></button>
              </form>
<?php endif; ?>
              <?php if (!empty($myLayoutSets) || !empty($sharedLayoutSets)): ?>
              <details class="template-import-to-set" style="display:inline-block;">
                <summary class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" style="cursor:pointer; list-style:none;"><?= h(t('tpl.to_layout_set')) ?></summary>
                <form method="post" style="position:absolute; z-index:5; margin-top:6px; padding:12px; background:var(--surface); border:1px solid var(--border); border-radius:8px; min-width:260px;">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="import_template_to_layout_set">
                  <input type="hidden" name="tab" value="slides">
                  <input type="hidden" name="template_id" value="<?= h($t['id']) ?>">
                  <label style="margin-top:0; font-size:0.85rem;"><?= h(t('tpl.layout_set_pick')) ?></label>
                  <select name="layout_set_id" required style="width:100%; margin-bottom:8px;">
                    <?php foreach (array_merge($myLayoutSets, $sharedLayoutSets) as $set): ?>
                      <?php if ($set['owner_id'] === $me['id'] || $isAdmin): ?>
                      <option value="<?= h($set['id']) ?>"><?= h($set['title']) ?></option>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                  <label style="font-size:0.85rem;"><?= h(t('tpl.layout_key_label')) ?></label>
                  <input type="text" name="layout_key" value="<?= h(LayoutSet::layoutKeyFromTitle($t['title'])) ?>" placeholder="heading1" style="width:100%; margin-bottom:8px;">
                  <label class="present-config-check" style="font-size:0.85rem; margin-bottom:8px;">
                    <input type="checkbox" name="delete_source" style="width:auto;">
                    <?= h(t('tpl.move_delete_source')) ?>
                  </label>
                  <button type="submit" class="button button-sm hub-btn hub-btn--primary hub-btn--sm"><?= h(t('tpl.import_to_set_submit')) ?></button>
                </form>
              </details>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endforeach; ?>
    <?php endif; ?>

    <div class="section-header"><h2><?= h(t('tpl.shared_by_others_heading')) ?></h2></div>
    <?php if (empty($sharedSlideTemplates)): ?>
      <div class="empty-state"><?= h(t('tpl.nothing_shared')) ?></div>
    <?php else: ?>
      <ul class="share-list">
        <?php foreach ($sharedSlideTemplates as $t): ?>
          <li>
            <span><?= h($t['title']) ?></span>
            <div style="display:flex; gap:8px;">
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="duplicate_slide_template">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
              </form>
              <?php if ($isAdmin): ?>
                <a href="editor.php?id=<?= urlencode($t['id']) ?>" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.edit')) ?></a>
                <form method="post" class="inline-form" data-sf-confirm="<?= h(t('tpl.delete_slide_confirm', ['name' => $t['title']])) ?>" data-sf-confirm-danger>
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="delete_slide_template">
                  <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                  <button type="submit" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.delete')) ?></button>
                </form>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <p style="color:var(--text-muted); font-size:0.85rem;"><?= t('tpl.apply_hint') ?></p>
    <?php endif; ?>

  <?php endif; ?>
</div>
<script>
(function () {
  function makeSortable(listId, rowSelector, reorderAction) {
    const list = document.getElementById(listId);
    if (!list) return;
    let dragEl = null;

    list.querySelectorAll(rowSelector).forEach((row) => {
      row.addEventListener('dragstart', () => {
        dragEl = row;
        row.classList.add('dragging');
      });
      row.addEventListener('dragend', () => {
        row.classList.remove('dragging');
        list.querySelectorAll('.drag-over').forEach((r) => r.classList.remove('drag-over'));
        persistOrder();
      });
      row.addEventListener('dragover', (e) => {
        e.preventDefault();
        if (row === dragEl) return;
        row.classList.add('drag-over');
        const rect = row.getBoundingClientRect();
        const before = (e.clientY - rect.top) < rect.height / 2;
        list.insertBefore(dragEl, before ? row : row.nextSibling);
      });
      row.addEventListener('dragleave', () => row.classList.remove('drag-over'));
      row.addEventListener('drop', (e) => { e.preventDefault(); row.classList.remove('drag-over'); });
    });

    function persistOrder() {
      const ids = Array.from(list.querySelectorAll(rowSelector)).map((r) => r.dataset.tplId);
      fetch('templates.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: reorderAction, ids: ids, csrf_token: '<?= csrf_token() ?>' }),
      }).catch(() => {});
    }
  }

  <?php if ($isAdmin): ?>
  makeSortable('textTemplatesList', '.text-template-row', 'reorder_text_templates');
  <?php endif; ?>
  makeSortable('slideTemplatesList', 'li', 'reorder_slide_templates');

})();
</script>
<script type="application/json" id="sf-font-data"><?= json_encode(['families' => $FONT_OPTIONS, 'hub' => FontLibrary::hubFamilyNames(), 'user' => (string)($me['id'] ?? '')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="assets/js/sf-font-select.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-ff.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-settings.js?v=<?= ASSET_VERSION ?>"></script>
<script>if (document.getElementById('sfTplDirLabel')) SfFf.templateSetting(<?= json_encode(['csrf' => csrf_token(), 'labelId' => 'sfTplDirLabel', 'pickId' => 'sfTplDirPick', 'clearId' => 'sfTplDirClear'], JSON_HEX_TAG) ?>);</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
