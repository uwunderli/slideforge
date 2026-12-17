<?php
/**
 * Design eines Folien-Sets (E3): Farben, Schriftstile, Folienelemente. Die Seite zeichnet alles im Browser
 * (assets/js/design-editor.js) aus der JSON-API design_api.php; Rechte prüft die API. Hier nur Kopf, Texte und Zugriffshinweis.
 */
require __DIR__ . '/../config.php';
Auth::requireLogin();
$me = Auth::currentUser();

/* Rechte entscheidet nur die API (design_api.php: get = canView/canUseTemplate, canEdit in der Antwort); hier nur Form des Schlüssels
   und «ist ein Folien-Set» wie in der API, damit der Titel nicht ohne Recht ausgegeben wird. */
$setId = (string)($_GET['set'] ?? '');
$meta = preg_match('/^[A-Za-z0-9_-]{1,64}$/', $setId) === 1 && Presentation::exists($setId) ? Presentation::getMeta($setId) : null;
$isSet = $meta && LayoutSet::isLayoutSet($setId)
    && (Presentation::canView($setId, (string)$me['id']) || Presentation::canUseTemplate($setId, (string)$me['id']));

$pageTitle = t('design.ui_title');
require __DIR__ . '/includes/header.php';

$keys = ['loading', 'load_failed', 'saving', 'saved', 'save_failed', 'read_only', 'tab_colors', 'tab_styles', 'tab_elements',
    'colors_hint', 'styles_hint', 'elements_hint', 'palette_empty', 'styles_empty', 'elements_empty', 'name', 'color', 'color_role',
    'color_free', 'add_color', 'add_style', 'add_element', 'remove', 'duplicate', 'move_up', 'move_down', 'font', 'size', 'line_height',
    'letter_spacing', 'align', 'align_left', 'align_center', 'align_right', 'align_justify', 'quotes', 'quotes_none', 'quotes_guillemets', 'quotes_straight', 'quotes_german', 'bullet', 'bullet_disc', 'bullet_dash', 'bullet_square', 'bullet_circle', 'bullet_check', 'bullet_arrow', 'bullet_none', 'role_dup', 'bold', 'italic', 'underline', 'strikethrough',
    'uppercase', 'smallcaps', 'format', 'preview', 'preview_text', 'role', 'style', 'style_none', 'new_color', 'new_style', 'new_element',
    'copy_suffix', 'confirm_remove', 'confirm_remove_style_used', 'palette_in_use', 'ff_not_saved',
    'hubset_label', 'hubset_choose', 'hubset_confirm', 'hubset_ok', 'hubset_done', 'hubset_notin'];
$tx = [];
foreach ($keys as $k) {
    $tx[$k] = t('design.ui_' . $k);
}
// Hub-Sets für «Palette übernehmen» (4.45.0): nur echte Farben, ohne Trennlinien/Umbrüche; Namen je Set eindeutig
$hubSets = [];
foreach ((array)(SfPalette::get()['sets'] ?? []) as $hs) {
    if (!is_array($hs)) {
        continue;
    }
    $cols = [];
    $seen = [];
    foreach ((array)($hs['colors'] ?? []) as $c) {
        $hex = is_array($c) && empty($c['sep']) && empty($c['break']) ? strtolower(trim((string)($c['hex'] ?? ''))) : '';
        if (preg_match('/^#[0-9a-f]{6}$/', $hex) !== 1) {
            continue;
        }
        $name = mb_substr(trim((string)($c['name'] ?? '')) !== '' ? trim((string)$c['name']) : $hex, 0, 60);
        $base = $name;
        for ($n = 2; isset($seen[mb_strtolower($name)]); $n++) {
            $name = $base . ' ' . $n;
        }
        $seen[mb_strtolower($name)] = true;
        $cols[] = ['name' => $name, 'hex' => $hex];
    }
    $setName = trim((string)($hs['name'] ?? $hs['title'] ?? $hs['id'] ?? ''));
    if ($cols && $setName !== '') {
        $hubSets[] = ['id' => (string)($hs['id'] ?? $setName), 'name' => $setName, 'colors' => $cols];
    }
}
?>
<div class="container sf-set sf-design" style="max-width: 860px;">
  <a href="templates.php?tab=slides" class="back-link sf-set-back">&larr; <?= h(t('design.ui_back')) ?></a>
  <h1 style="margin-top:14px;"><?= h(t('design.ui_title')) ?><?= $isSet ? ' · ' . h((string)($meta['title'] ?? '')) : '' ?></h1>
  <?php if (!$isSet): ?>
    <div class="alert alert-error"><?= h(t('design.ui_no_set')) ?></div>
  <?php else: ?>
    <div class="alert" id="sfDesignReadOnly" hidden><?= h(t('design.ui_read_only')) ?></div>
    <nav class="hub-list-tabs sf-design__tabs" role="tablist" aria-label="<?= h(t('design.ui_title')) ?>" id="sfDesignTabs"></nav>
    <p class="sf-set__state sf-design__state" id="sfDesignState" role="status" aria-live="polite"></p>
    <div id="sfDesignBody" class="sf-design__body" aria-busy="true"><p class="muted"><?= h(t('design.ui_loading')) ?></p></div>
  <?php endif; ?>
</div>
<?php if ($isSet): ?>
<script type="application/json" id="sf-font-data"><?= json_encode(['families' => FontLibrary::allFamilies(), 'hub' => FontLibrary::hubFamilyNames(), 'user' => (string)($me['id'] ?? '')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="assets/js/sf-font-select.js?v=<?= ASSET_VERSION ?>"></script>
<script type="application/json" id="sf-design-cfg"><?= json_encode(['setId' => $setId, 'csrf' => csrf_token(), 'tx' => $tx, 'hubSets' => $hubSets], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="assets/js/design-editor.js?v=<?= ASSET_VERSION ?>"></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
