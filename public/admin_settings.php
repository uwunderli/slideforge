<?php
/**
 * Einstellungen der FolienSchmiede, Hub › FolienSchmiede › Modul-Einstellungen (Katalog settingsPath /admin_settings.php).
 * 3.8.3 (Urs 27.11.): ein Einstieg für alles, was es im alten SlideForge gab — Vorlagen, Textvorlagen, Vorlageelemente, Schriftarten,
 * Farben (templates.php) und hier Allgemein, Rechtschreibung, Medien (nur Admin, wie bisher). Ohne Reiter → Folienvorlagen.
 * SMTP entfällt: die FolienSchmiede verschickt keine Mails mehr (Einladungen/Konten macht der Hub).
 * Speichern automatisch (Hub-Standard Einstellungen): Felder senden bei Änderung mit ajax=1, Antwort JSON.
 */
require __DIR__ . '/../config.php';
Auth::requireLogin();
$me = Auth::currentUser();
$isAdmin = Auth::isAdmin();

$allowedTabs = ['general', 'spellcheck', 'bibles'];
$activeTab = (string)($_GET['tab'] ?? '');
// 4.43.0: «Allgemein» zeigt allen den eigenen Vorlagen-Ordner; Spalten und Felder darunter sowie die übrigen Reiter nur der Verwaltung.
if (!in_array($activeTab, $allowedTabs, true) || (!$isAdmin && $activeTab !== 'general')) {
    redirect('templates.php?tab=slides');
    exit;
}
if (!$isAdmin && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(403);
    exit;
}

$msg = '';
$error = '';
$ajax = ($_POST['ajax'] ?? '') === '1';

/* 4.29.0: Zu grosse Uploads leert PHP das ganze POST (post_max_size) — dann nicht als CSRF-Fehler melden. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $error = 'Die Datei ist zu gross für den Server (Grenze post_max_size).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_general') {
        Config::update([
            'site_title' => trim($_POST['site_title'] ?? '') !== '' ? trim($_POST['site_title']) : APP_NAME,
        ]);
        $msg = t('admin.general_saved');
    }

    /* 4.16.0: Wörter der Datenfeld-Quelle «termin» ({wann}/{datum}); leere Felder → Vorgabe (Datenfeld::woerter). */
    if ($action === 'save_df_woerter') {
        $tage = [];
        $kurz = [];
        for ($i = 0; $i < 7; $i++) {
            $tage[] = trim((string)($_POST['df_tag_' . $i] ?? ''));
            $kurz[] = trim((string)($_POST['df_kurz_' . $i] ?? ''));
        }
        Config::update(['datenfeld_woerter' => Datenfeld::woerter([
            'jetzt' => (string)($_POST['df_jetzt'] ?? ''), 'heute' => (string)($_POST['df_heute'] ?? ''),
            'morgen' => (string)($_POST['df_morgen'] ?? ''), 'uebermorgen' => (string)($_POST['df_uebermorgen'] ?? ''),
            'tage' => $tage, 'kurz' => $kurz,
        ])]);
        $msg = t('admin.general_saved');
    }

    /* Logo aus dem FileForge-Dialog (Urs 27.11.: «FF Piker verwenden»), als die Person über AppCall geholt. SVG wird wie
       Medien entschärft (SvgHelper), weil es aus uploads/ auf derselben Domain ausgeliefert wird. */
    if ($action === 'upload_logo') {
        try {
            $ff = FfFile::fetchTemp((string)$me['id'], (string)($_POST['logo_ref'] ?? ''), MAX_LOGO_SIZE);
            $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? @finfo_file($finfo, $ff['path']) : false;
            if (in_array($mime, ['text/xml', 'application/xml', 'text/plain', 'image/svg'], true)
                && stripos((string)@file_get_contents($ff['path'], false, null, 0, 512), '<svg') !== false) {
                $mime = 'image/svg+xml';
            }
            if (!$mime || !isset($allowed[$mime])) {
                throw new RuntimeException(t('admin.logo_unsupported_type'));
            }
            $filename = 'logo-' . Storage::generateId(6) . '.' . $allowed[$mime];
            $dest = PUBLIC_UPLOADS_PATH . '/' . $filename;
            if ($mime === 'image/svg+xml') {
                $clean = SvgHelper::sanitize((string)@file_get_contents($ff['path']));
                $saved = $clean !== null && @file_put_contents($dest, $clean) !== false;
            } else {
                $saved = @rename($ff['path'], $dest) || (@copy($ff['path'], $dest) && @unlink($ff['path']));
            }
            if (!$saved) {
                throw new RuntimeException(t('admin.logo_save_failed'));
            }
            @chmod($dest, 0644);
            $oldLogo = Config::get('logo', '');
            Config::update(['logo' => $filename]);
            if ($oldLogo && file_exists(PUBLIC_UPLOADS_PATH . '/' . $oldLogo)) {
                @unlink(PUBLIC_UPLOADS_PATH . '/' . $oldLogo);
            }
            $msg = t('admin.logo_updated');
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }

    if ($action === 'remove_logo') {
        $oldLogo = Config::get('logo', '');
        if ($oldLogo && file_exists(PUBLIC_UPLOADS_PATH . '/' . $oldLogo)) {
            @unlink(PUBLIC_UPLOADS_PATH . '/' . $oldLogo);
        }
        Config::update(['logo' => '']);
        $msg = t('admin.logo_removed');
    }

    if ($action === 'save_languagetool') {
        $existing = Config::languageTool();
        // Adressfeld: erst richtigstellen (Hub-Standard «Adressfelder», HubUrl), dann prüfen.
        $ltUrl = HubUrl::normalize((string)($_POST['lt_api_url'] ?? ''));
        if ($ltUrl !== '' && !filter_var($ltUrl, FILTER_VALIDATE_URL)) {
            $error = t('admin.languagetool_url_invalid');
        } else {
            Config::update(['languagetool' => [
                'enabled' => isset($_POST['lt_enabled']),
                'api_url' => $ltUrl,
                'api_username' => trim($_POST['lt_api_username'] ?? ''),
                'api_key' => ($_POST['lt_api_key'] ?? '') !== '' ? $_POST['lt_api_key'] : ($existing['api_key'] ?? ''),
            ]]);
            $msg = t('admin.languagetool_saved');
        }
    }

    /* 4.29.0: Bibel aus einer DRM-freien EPUB hochladen (Volltext auf dem eigenen Server, Urs 30.11.). */
    if ($action === 'upload_bible') {
        try {
            $code = BibleVerseIndex::cleanCode((string)($_POST['bible_code'] ?? ''));
            $name = trim((string)($_POST['bible_name'] ?? ''));
            if ($code === '') {
                throw new RuntimeException('Kürzel: nur Kleinbuchstaben a–z und Ziffern, höchstens 16 Zeichen (z. B. lu17).');
            }
            if ($name === '') {
                throw new RuntimeException('Bitte einen Namen angeben (z. B. «Lutherbibel 2017»).');
            }
            $file = $_FILES['bible_epub'] ?? null;
            $err = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                throw new RuntimeException('Die Datei ist zu gross (Grenze des Servers).');
            }
            if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                throw new RuntimeException('Keine EPUB-Datei erhalten.');
            }
            if ((int)$file['size'] > 50 * 1024 * 1024) {
                throw new RuntimeException('Die Datei ist grösser als 50 MB.');
            }
            if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'epub') {
                throw new RuntimeException('Bitte eine .epub-Datei wählen.');
            }
            @set_time_limit(300);
            $res = BibleVerseIndex::buildFromEpub((string)$file['tmp_name'], $code, $name);
            $msg = $name . ' (' . strtoupper($code) . '): ' . $res['books'] . ' Bücher, ' . $res['verses'] . ' Verse übernommen.';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }

    if ($action === 'delete_bible') {
        $code = BibleVerseIndex::cleanCode((string)($_POST['bible_code'] ?? ''));
        if ($code !== '' && BibleVerseIndex::delete($code)) {
            $msg = 'Übersetzung ' . strtoupper($code) . ' gelöscht.';
        } else {
            $error = 'Übersetzung nicht gefunden.';
        }
    }

    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $error === '', 'error' => $error, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$cfg = Config::all();
$languagetool = Config::languageTool();
$keepPh = t('admin.smtp_password_unchanged');

$pageTitle = SettingsNav::label((string)$activeTab); // Seitentitel = Name des Unterpunkts (3.9.3)
require __DIR__ . '/includes/header.php';
?>
<div class="container sf-set" style="max-width: 860px;">
  <?php $sfSetActive = $activeTab; $sfSetIsAdmin = $isAdmin; require __DIR__ . '/includes/settings_nav.php'; ?>

  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <?php if ($msg): ?><div class="alert alert-success" role="status"><?= h($msg) ?></div><?php endif; ?>

  <?php if ($activeTab === 'general'): ?>
    <?php /* Vorlagen-Ordner je Person (bisher auf «Folienvorlagen»): eine Zeile */ ?>
    <div class="section-header" style="margin-top:8px;"><h2><?= h(t('admin.tpl_dir_heading')) ?></h2></div>
    <p class="sf-set__row"><span class="muted small"><?= h(t('admin.tpl_dir_chosen')) ?></span> <strong id="sfTplDirLabel" aria-live="polite">…</strong>
      <button type="button" id="sfTplDirPick" class="hub-btn hub-btn--sm"><?= h(t('admin.tpl_dir_pick')) ?></button>
      <button type="button" id="sfTplDirClear" class="hub-btn hub-btn--ghost hub-btn--sm" hidden><?= h(t('admin.tpl_dir_clear')) ?></button></p>
    <?php if ($isAdmin): ?>
    <div class="section-header" style="margin-top:20px;"><h2><?= h(t('admin.general_heading')) ?></h2></div>
    <form method="post" class="sf-set__form" data-sf-autosave>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="save_general">
      <label class="hub-admin-field"><span><?= h(t('admin.site_title')) ?></span>
        <input type="text" name="site_title" value="<?= h($cfg['site_title'] ?? APP_NAME) ?>" autocomplete="off"></label>
      <span class="sf-set__state" data-sf-save-state aria-live="polite"></span>
    </form>

    <div class="section-header" style="margin-top:20px;"><h2><?= h(t('admin.logo_heading')) ?></h2></div>
    <?php if (Config::logoUrl()): ?>
      <img src="<?= h(Config::logoUrl()) ?>" alt="Logo" class="sf-set__logo">
    <?php else: ?>
      <p class="muted small"><?= h(t('admin.no_logo')) ?></p>
    <?php endif; ?>
    <?php /* Logo: Auswahl im FileForge-Dialog lädt sofort hoch (kein eigener Knopf), danach neu laden für die Vorschau. */ ?>
    <form method="post" class="sf-set__row" data-sf-submit-on-pick>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="upload_logo">
      <?= FfFile::fieldHtml('logo_ref', 'logo_file', ['png', 'jpg', 'jpeg', 'webp', 'svg'], 'Logo') ?>
    </form>
    <?php if (Config::logoUrl()): ?>
      <form method="post" style="margin-top:8px;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="remove_logo">
        <button type="submit" class="hub-btn hub-btn--ghost hub-btn--sm"><?= h(t('bg.remove')) ?> Logo</button>
      </form>
    <?php endif; ?>

    <?php /* 4.16.0: Wörter für das Datenfeld «Termin dieses Eintrags» (Urs 29.11.: Listen selbst definierbar). */
      $dfW = Datenfeld::woerter(); $dfStd = Datenfeld::WOERTER_STANDARD; ?>
    <div class="section-header" style="margin-top:20px;"><h2>Datenfeld: Wörter für Termine</h2></div>
    <p class="muted small">Für die Platzhalter {wann} und {datum} im Datenfeld «Termin dieses Eintrags» (z. B. «Morgen 19:30 · BibleStudy»). Leere Felder nehmen die Vorgabe.</p>
    <form method="post" class="sf-set__form" data-sf-autosave>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="save_df_woerter">
      <div class="sf-set__grid">
        <?php foreach (['jetzt' => 'Läuft gerade', 'heute' => 'Gleicher Tag', 'morgen' => 'Nächster Tag', 'uebermorgen' => 'In zwei Tagen'] as $k => $lbl): ?>
          <label class="hub-admin-field"><span><?= h($lbl) ?></span>
            <input type="text" name="df_<?= h($k) ?>" value="<?= h($dfW[$k]) ?>" placeholder="<?= h($dfStd[$k]) ?>" maxlength="40" autocomplete="off"></label>
        <?php endforeach; ?>
      </div>
      <div class="sf-set__grid">
        <?php for ($i = 0; $i < 7; $i++): ?>
          <label class="hub-admin-field"><span><?= h($dfStd['tage'][$i]) ?> (in 3 bis 6 Tagen)</span>
            <input type="text" name="df_tag_<?= $i ?>" value="<?= h($dfW['tage'][$i]) ?>" placeholder="<?= h($dfStd['tage'][$i]) ?>" maxlength="40" autocomplete="off"></label>
          <label class="hub-admin-field"><span>Kurzform <?= h($dfStd['kurz'][$i]) ?> (im Datum «<?= h($dfStd['kurz'][$i]) ?> 4.12.»)</span>
            <input type="text" name="df_kurz_<?= $i ?>" value="<?= h($dfW['kurz'][$i]) ?>" placeholder="<?= h($dfStd['kurz'][$i]) ?>" maxlength="40" autocomplete="off"></label>
        <?php endfor; ?>
      </div>
      <span class="sf-set__state" data-sf-save-state aria-live="polite"></span>
    </form>
    <?php endif; ?>

  <?php elseif ($activeTab === 'spellcheck'): ?>
    <div class="section-header" style="margin-top:8px;"><h2><?= h(t('admin.languagetool_heading')) ?></h2></div>
    <p class="muted small"><?= t('admin.languagetool_intro') ?></p>
    <form method="post" class="sf-set__form" data-sf-autosave>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="save_languagetool">
      <label class="hub-admin-check"><input type="checkbox" name="lt_enabled" <?= !empty($languagetool['enabled']) ? 'checked' : '' ?>>
        <span><?= h(t('admin.languagetool_enabled')) ?></span></label>
      <label class="hub-admin-field"><span><?= h(t('admin.languagetool_url')) ?></span>
        <input type="url" name="lt_api_url" value="<?= h($languagetool['api_url'] ?? '') ?>" placeholder="https://api.languagetool.org/v2/check" autocomplete="off"></label>
      <div class="sf-set__grid">
        <label class="hub-admin-field"><span><?= h(t('admin.languagetool_username')) ?></span>
          <input type="text" name="lt_api_username" value="<?= h($languagetool['api_username'] ?? '') ?>" placeholder="<?= h(t('admin.languagetool_optional')) ?>" autocomplete="off"></label>
        <label class="hub-admin-field"><span><?= h(t('admin.languagetool_api_key')) ?></span>
          <input type="password" name="lt_api_key" data-sf-secret placeholder="<?= !empty($languagetool['api_key']) ? h($keepPh) : h(t('admin.languagetool_optional')) ?>" data-keep-ph="<?= h($keepPh) ?>" autocomplete="new-password"></label>
      </div>
      <span class="sf-set__state" data-sf-save-state aria-live="polite"></span>
    </form>

  <?php elseif ($activeTab === 'bibles'): ?>
    <?php $bibles = BibleVerseIndex::translations(); ?>
    <div class="section-header" style="margin-top:8px;"><h2>Bibeln</h2></div>
    <p class="muted small">Übersetzungen für «Einfügen › Bibelvers» im Editor. Der Text wird aus einer DRM-freien EPUB auf diesem Server gespeichert; die Lizenz ist Sache der Gemeinde.</p>
    <?php if ($bibles === []): ?>
      <p class="muted small">Noch keine Bibel hinterlegt.</p>
    <?php else: ?>
      <table class="data-table sf-set__bibles">
        <thead><tr><th scope="col">Name</th><th scope="col">Kürzel</th><th scope="col">Verse</th><th scope="col"><span class="sr-only">Löschen</span></th></tr></thead>
        <tbody>
        <?php foreach ($bibles as $b): ?>
          <tr>
            <td><?= h($b['name']) ?></td>
            <td><?= h(strtoupper($b['code'])) ?></td>
            <td><?= h(number_format($b['verses'], 0, '.', '\'')) ?></td>
            <td>
              <form method="post" class="inline-form" data-sf-confirm="<?= h('«' . $b['name'] . '» löschen? Der gespeicherte Text und das Versverzeichnis dieser Übersetzung werden entfernt.') ?>" data-sf-confirm-danger>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_bible">
                <input type="hidden" name="bible_code" value="<?= h($b['code']) ?>">
                <button type="submit" class="hub-btn hub-btn--danger hub-btn--sm">Löschen</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <div class="section-header" style="margin-top:20px;"><h2>EPUB hochladen</h2></div>
    <p class="muted small">Bibel als EPUB ohne Kopierschutz, höchstens 50 MB. Gleiches Kürzel ersetzt die bisherige Übersetzung.</p>
    <form method="post" enctype="multipart/form-data" class="sf-set__form">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="upload_bible">
      <div class="sf-set__grid">
        <label class="hub-admin-field"><span>Kürzel</span>
          <input type="text" name="bible_code" required pattern="[a-z0-9]{1,16}" maxlength="16" placeholder="lu17" autocomplete="off"></label>
        <label class="hub-admin-field"><span>Name</span>
          <input type="text" name="bible_name" required maxlength="80" placeholder="Lutherbibel 2017" autocomplete="off"></label>
      </div>
      <label class="hub-admin-field"><span>EPUB-Datei</span>
        <input type="file" name="bible_epub" accept=".epub,application/epub+zip" required></label>
      <button type="submit" class="hub-btn hub-btn--primary">Hochladen</button>
    </form>

  <?php endif; ?>
</div>

<script src="<?= h(sf_hub_asset('js/hub-url.js')) ?>"></script>
<script src="assets/js/sf-ff.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-settings.js?v=<?= ASSET_VERSION ?>"></script>
<?php if ($activeTab === 'general'): ?>
<script>SfFf.templateSetting(<?= json_encode(['csrf' => csrf_token(), 'labelId' => 'sfTplDirLabel', 'pickId' => 'sfTplDirPick', 'clearId' => 'sfTplDirClear'], JSON_HEX_TAG) ?>);</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
