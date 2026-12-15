<?php
require __DIR__ . '/../config.php';
Auth::requireLogin();
$me = Auth::currentUser();
$isAdmin = Auth::isAdmin();

Presentation::removeOrphanSlideTemplates();

$msg = '';
$error = '';

/**
 * Vorlage der Person (eigene oder freigegebene) aus der einen Liste holen; dort steht auch, ob sie im Vorlagen-Ordner liegt (`ff_ref`).
 * @return array{0:?array,1:bool} [Meta, eigene?]
 */
$findTemplate = static function (string $id) use ($me): array {
    [$mine, $shared] = Presentation::listTemplatesForUser((string)$me['id']);
    foreach ($mine as $m) {
        if ((string)$m['id'] === $id) {
            return [$m, true];
        }
    }
    foreach ($shared as $m) {
        if ((string)$m['id'] === $id) {
            return [$m, false];
        }
    }
    return [null, false];
};
/** Neue lokale Vorlage in den Vorlagen-Ordner legen (nur wenn es dort keine gleichnamige Datei gibt; nie überschreiben). */
$toFolder = static function (string $id) use ($me): void {
    if (TemplateStore::dir((string)$me['id']) === null) {
        return;
    }
    try {
        foreach ((TemplateStore::plan((string)$me['id'])['items'] ?? []) as $it) {
            if ($it['id'] === $id && $it['effect'] === 'neu') {
                TemplateStore::migrate((string)$me['id'], [$id]);
            }
        }
    } catch (Throwable $e) {
        HubApp::log('vorlage.ordner.fehler', ['praesentation' => $id, 'fehler' => mb_substr($e->getMessage(), 0, 120)], 'warning');
    }
};

/**
 * Zustand der Standardvorlage nach frischer Liste: 'ok', 'unknown' (Datei zugeordnet, aber Arbeitskopie noch nicht geöffnet und hier
 * nicht prüfbar), 'missing' (nichts zugeordnet/ableitbar, oder die Zuordnung zeigt ins Leere: lokale Vorlage weg bzw. Datei aus dem
 * eigenen Vorlagen-Ordner verschwunden, z. B. in FileForge umbenannt oder verschoben).
 */
$defaultState = static function () use ($me): string {
    Presentation::listTemplatesForUser((string)$me['id']);   // frischt Ordner und Arbeitskopien auf
    Presentation::resetDefaultCache();
    if (Presentation::defaultLayoutSetId() !== null) {
        return 'ok';
    }
    $v = Presentation::defaultTemplateValue();
    if ($v === '') {
        return Presentation::defaultTemplateKnown() ? 'unknown' : 'missing';
    }
    return FfFile::parseRef($v) !== null && TemplateStore::dir((string)$me['id']) === null ? 'unknown' : 'missing';
};
/** Gibt es in der Liste schon eine Vorlage, die exakt «Schlicht» heisst? */
$hasSchlicht = static function () use ($me): bool {
    [$a, $b] = Presentation::listTemplatesForUser((string)$me['id']);
    foreach (array_merge($a, $b) as $m) {
        if (mb_strtolower(trim((string)($m['title'] ?? ''))) === 'schlicht') {
            return true;
        }
    }
    return false;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // Neue Vorlage = Kopie der Standardvorlage (4.42.0), dann zum Bearbeiten
    if ($action === 'create_layout_set') {
        $title = t('tpl.default_layout_set_title');
        $defaultSetId = Presentation::defaultLayoutSetId();
        if ($defaultSetId !== null && LayoutSet::isLayoutSet($defaultSetId)) {
            $tid = LayoutSet::duplicate($defaultSetId, $me['id']);
            Presentation::updateMeta($tid, ['title' => $title]);
        } else {
            $tid = LayoutSet::create($me['id'], $title);
        }
        $toFolder($tid);
        redirect('editor.php?id=' . urlencode($tid));
        exit;
    }
    // Standardvorlage neu anlegen (4.45.0): nur auf diese Handlung, nur Admin (gilt für die ganze Instanz), nur wenn keine da ist
    if ($action === 'restore_default_template') {
        if (!$isAdmin) {
            $error = t('tpl.no_permission');
        } elseif ($defaultState() !== 'missing') {
            $error = t('tpl.default_restore_exists');
        } elseif ($hasSchlicht()) {
            $error = t('tpl.default_restore_named');
        } elseif (Presentation::restoreDefaultTemplate((string)$me['id']) === null) {
            $error = t('tpl.default_restore_failed');
        } else {
            $msg = t('tpl.default_restored');
        }
    }
    // Standardvorlage neu zuordnen (4.45.2): Ausweg, wenn die Zuordnung ins Leere zeigt (Datei umbenannt/verschoben). Nur Admin, nur im
    // Zustand «fehlt», nur auf ein Folien-Set aus der eigenen Liste; ändert keine Datei.
    if ($action === 'assign_default_template') {
        [$meta] = $findTemplate((string)($_POST['id'] ?? ''));
        if (!$isAdmin) {
            $error = t('tpl.no_permission');
        } elseif ($defaultState() !== 'missing') {
            $error = t('tpl.default_restore_exists');
        } elseif ($meta === null || empty($meta['is_layout_set'])) {
            $error = t('tpl.default_assign_invalid');
        } else {
            Presentation::setDefaultTemplate(!empty($meta['ff_ref']) ? (string)$meta['ff_ref'] : (string)$meta['id']);
            $msg = t('tpl.default_assigned');
        }
    }
    if ($action === 'rename_template') {   // Anzeigename (Autospeichern)
        [$meta] = $findTemplate((string)($_POST['id'] ?? ''));
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f]/', '', (string)($_POST['title'] ?? '')));
        // Rechte je Vorlage (kein Admin-Sonderweg): Datei im Vorlagen-Ordner = Anzeigename der Person, lokal = Bearbeitungsrecht
        if ($meta !== null && Presentation::isDefaultLayoutSet((string)$meta['id'])) {
            $error = t('design.default_cannot_rename');   // 4.45.0: die Standardvorlage behält ihren Namen (Backend, nicht nur das Feld)
        } elseif ($meta === null || (empty($meta['ff_ref']) && !Presentation::canEdit((string)$meta['id'], (string)$me['id']))) {
            $error = t('tpl.no_permission');
        } elseif (!empty($meta['ff_ref'])) {
            if (!TemplateStore::rename((string)$me['id'], (string)$meta['ff_ref'], $name)) {
                $error = t('tpl.rename_failed');
            }
        } elseif ($name === '') {
            $error = t('tpl.name_required');
        } else {
            Presentation::updateMeta((string)$meta['id'], ['title' => mb_substr($name, 0, 200)]);
        }
        $msg = $error === '' ? t('tpl.renamed') : '';
    }
    if ($action === 'duplicate_template') {
        [$meta] = $findTemplate((string)($_POST['id'] ?? ''));
        if ($meta === null) {
            $error = t('tpl.no_permission');
        } else {
            try {
                $copy = !empty($meta['is_layout_set'])
                    ? LayoutSet::duplicate((string)$meta['id'], $me['id'])
                    : Presentation::duplicateTemplate((string)$meta['id'], $me['id']);
                $toFolder((string)$copy);
                $msg = t('tpl.duplicated');
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
    if ($action === 'delete_template') {
        [$meta, $own] = $findTemplate((string)($_POST['id'] ?? ''));
        // Lokal: nur die Besitzerin/der Besitzer; Ordner-Datei: Recht entscheidet FileForge
        if ($meta === null || (empty($meta['ff_ref']) && (!$own || Presentation::checkPermission((string)$meta['id'], (string)$me['id']) !== 'owner'))) {
            $error = t('tpl.no_permission');
        } elseif (Presentation::isDefaultLayoutSet((string)$meta['id'])) {
            $error = t('design.default_cannot_delete');
        } elseif (!empty($meta['ff_ref'])) {
            // Datei im Vorlagen-Ordner: in den FileForge-Papierkorb (wiederherstellbar); das Schreibrecht prüft FileForge als die Person
            $r = !empty($meta['ff_readonly']) ? ['ok' => false, 'error' => 'read_only'] : FfFile::delete((string)$me['id'], (string)$meta['ff_ref']);
            if (!empty($r['ok'])) {
                TemplateStore::forget((string)$me['id'], (string)$meta['ff_ref']);
                Workspace::entfernen((string)$meta['id']);
                $msg = t('tpl.deleted_to_trash');
            } else {
                HubApp::log('vorlage.loeschen.fehler', ['praesentation' => (string)$meta['id'], 'fehler' => mb_substr((string)$r['error'], 0, 60)], 'warning');
                $error = in_array($r['error'], ['read_only', 'no_access', 'forbidden'], true) ? t('tpl.delete_no_right') : t('tpl.delete_failed');
            }
        } elseif (Presentation::delete((string)$meta['id'])) {
            $msg = t('tpl.deleted');
        } else {
            $error = t('tpl.delete_failed');
        }
    }
    if ($action === 'toggle_template_shared') {
        [$meta, $own] = $findTemplate((string)($_POST['id'] ?? ''));
        if ($meta !== null && $own && empty($meta['ff_ref']) && Presentation::checkPermission((string)$meta['id'], (string)$me['id']) === 'owner') {
            Presentation::setTemplateShared((string)$meta['id'], ($_POST['shared'] ?? '') === '1');
            $msg = t('tpl.share_updated');
        } else {
            $error = t('tpl.no_permission');
        }
    }

    // Automatisches Speichern (sf-settings.js): Antwort als JSON statt Seite.
    if (($_POST['ajax'] ?? '') === '1') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $error === '', 'error' => $error, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$activeTab = 'slides';
[$myTemplates, $sharedTemplates] = Presentation::listTemplatesForUser((string)$me['id']);
Presentation::resetDefaultCache();   // die Liste oben kann Arbeitskopien angelegt haben
$defaultId = (string)Presentation::defaultLayoutSetId();   // Standardvorlage: nicht löschbar, nicht umbenennbar
$defaultMissing = $defaultId === '' && $defaultState() === 'missing';   // Ordner-Datei zugeordnet, aber noch nicht geöffnet: nicht «fehlt»
// eine Liste: Standardvorlage zuerst, dann nach Name; freigegebene fremde zuletzt
$byName = static fn(array $a, array $b): int => strcasecmp((string)$a['title'], (string)$b['title']);
usort($myTemplates, $byName);
usort($sharedTemplates, $byName);
$rows = [];
foreach ($myTemplates as $m) {
    $rows[] = ['m' => $m, 'own' => true];
}
foreach ($sharedTemplates as $m) {
    $rows[] = ['m' => $m, 'own' => false];
}
usort($rows, static fn(array $a, array $b): int => ((string)$b['m']['id'] === $defaultId) <=> ((string)$a['m']['id'] === $defaultId));
$sizeText = static function (int $bytes): string {
    if ($bytes <= 0) {
        return '';
    }
    return $bytes >= 1048576 ? number_format($bytes / 1048576, $bytes >= 10485760 ? 0 : 1, '.', '') . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
};

$pageTitle = SettingsNav::label('slides');
require __DIR__ . '/includes/header.php';
?>
<div class="container sf-set">
  <?php $sfSetActive = $activeTab; $sfSetIsAdmin = $isAdmin; require __DIR__ . '/includes/settings_nav.php'; ?>

  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= nl2br(h($error)) ?></div><?php endif; ?>
  <?php if ($msg): ?><div class="alert alert-success" role="status"><?= h($msg) ?></div><?php endif; ?>

  <?php if ($defaultMissing): ?>
  <div class="alert alert-error" role="alert">
    <?= h(t('tpl.default_missing')) ?> <?= h(t($isAdmin ? 'tpl.default_missing_hint_admin' : 'tpl.default_missing_hint')) ?>
    <?php if ($isAdmin): ?>
    <?php $sets = array_values(array_filter($rows, static fn($r) => !empty($r['m']['is_layout_set']))); ?>
    <?php if ($sets): ?>
    <form method="post" class="sf-tplbar">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="assign_default_template">
      <label class="hub-admin-field"><span class="sr-only"><?= h(t('tpl.default_assign_label')) ?></span>
        <select name="id">
          <?php foreach ($sets as $r): ?><option value="<?= h((string)$r['m']['id']) ?>"><?= h((string)$r['m']['title']) ?></option><?php endforeach; ?>
        </select></label>
      <button type="submit" class="hub-btn hub-btn--primary hub-btn--sm"><?= h(t('tpl.default_assign')) ?></button>
    </form>
    <?php endif; ?>
    <?php if (!$hasSchlicht()): ?>
    <form method="post" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="restore_default_template">
      <button type="submit" class="hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.default_restore')) ?></button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <form method="post" class="sf-tplbar">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="create_layout_set">
    <button type="submit" class="hub-btn hub-btn--primary hub-btn--sm"><?= h(t('tpl.new_template')) ?></button>
  </form>

  <?php if (!$rows): ?>
    <p class="empty-state"><?= h(t('tpl.no_templates')) ?></p>
  <?php else: ?>
  <table class="hub-list sf-tpllist">
    <caption class="sr-only"><?= h(t('tpl.tab_slides')) ?></caption>
    <thead><tr><th scope="col"><?= h(t('tpl.name')) ?></th><th scope="col"><span class="sr-only"><?= h(t('tpl.actions')) ?></span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as ['m' => $t, 'own' => $own]):
        $tid = (string)$t['id'];
        $isSet = !empty($t['is_layout_set']);
        $isDefault = $tid === $defaultId;
        $inFolder = !empty($t['ff_ref']);
        $n = $inFolder ? (int)($t['ff_slides'] ?? -1) : count((array)(Presentation::getSlides($tid)['slides'] ?? []));
        $info = array_filter([
            $isSet ? t('tpl.kind_set') : t('tpl.kind_single'),
            $n > 0 ? t($n === 1 ? 'tpl.n_slide' : 'tpl.n_slides', ['n' => $n]) : '',
            $inFolder ? $sizeText((int)($t['ff_size'] ?? 0)) : '',
        ]);
        $canEditRow = $inFolder || Presentation::canEdit($tid, (string)$me['id']);   // Ordner-Datei: FileForge prüft beim Öffnen
        $isOwnerRow = $own && !$inFolder && Presentation::checkPermission($tid, (string)$me['id']) === 'owner';
    ?>
      <tr>
        <td class="hub-list__zelle">
          <?php if ($canEditRow && !$isDefault): ?>
          <form method="post" class="sf-tpllist__rename" data-sf-autosave>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="rename_template">
            <input type="hidden" name="id" value="<?= h($tid) ?>">
            <label class="hub-admin-field sf-tpllist__feld"><span class="sr-only"><?= h(t('tpl.name')) ?></span>
              <input type="text" name="title" value="<?= h((string)$t['title']) ?>" maxlength="200" autocomplete="off"></label>
            <span class="sf-set__state muted small" data-sf-save-state aria-live="polite"></span>
          </form>
          <?php else: ?>
          <strong><?= h((string)$t['title']) ?></strong>
          <?php endif; ?>
          <span class="sf-tpllist__info"><?= h(implode(' · ', $info)) ?></span>
          <?php if ($isDefault): ?><span class="perm-tag edit" title="<?= h(t('tpl.default_hint')) ?>">★ <?= h(t('tpl.default_badge')) ?></span><?php endif; ?>
          <?php if (!$own): ?><span class="perm-tag view"><?= h(t('tpl.foreign_badge')) ?></span>
          <?php elseif (!$inFolder && !empty($t['template_shared'])): ?><span class="perm-tag edit"><?= h(t('tpl.shared_badge')) ?></span><?php endif; ?>
        </td>
        <td class="sf-tpllist__akt">
          <?php if ($canEditRow): ?>
          <a href="editor.php?id=<?= urlencode($tid) ?>" class="hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.edit')) ?></a>
          <?php endif; ?>
          <?php if ($isSet): ?>
          <a href="design.php?set=<?= urlencode($tid) ?>" class="hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('design.ui_button')) ?></a>
          <?php endif; ?>
          <form method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="duplicate_template">
            <input type="hidden" name="id" value="<?= h($tid) ?>">
            <button type="submit" class="hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('tpl.duplicate')) ?></button>
          </form>
          <?php if ($isOwnerRow): ?>
          <form method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="toggle_template_shared">
            <input type="hidden" name="id" value="<?= h($tid) ?>">
            <input type="hidden" name="shared" value="<?= !empty($t['template_shared']) ? '' : '1' ?>">
            <button type="submit" class="hub-btn hub-btn--ghost hub-btn--sm"><?= !empty($t['template_shared']) ? h(t('tpl.make_private')) : h(t('tpl.share_all')) ?></button>
          </form>
          <?php endif; ?>
          <?php if (!$isDefault && ($inFolder ? empty($t['ff_readonly']) : $isOwnerRow)): ?>
          <form method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="delete_template">
            <input type="hidden" name="id" value="<?= h($tid) ?>">
            <button type="submit" class="hub-btn hub-btn--ghost hub-btn--sm" data-sf-confirm="<?= h(t('tpl.delete_confirm', ['name' => (string)$t['title']])) ?>" data-sf-confirm-danger><?= h(t('tpl.delete')) ?></button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<script src="assets/js/sf-settings.js?v=<?= ASSET_VERSION ?>"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
