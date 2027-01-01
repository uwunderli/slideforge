<?php
/**
 * Startseite der FolienSchmiede im Hub (27.11.2026): Die Präsentationen liegen als .cfs in FileForge.
 * Zuletzt geöffnet (je Person, 20) · Für mich freigegeben (FileForge-Freigaben) · Neu / Öffnen / PowerPoint/ODP übernehmen ·
 * Einstellungen (Vorlagen, Textvorlagen, Schriftarten, Farben, Vorlagen-Ordner; Admin dazu Allgemein/Rechtschreibung/Medien): Knopf
 * «Einstellungen» hier oder Hub › FolienSchmiede › Modul-Einstellungen (admin_settings.php → templates.php).
 */
require __DIR__ . '/../config.php';
Auth::requireLogin();

$pageTitle = t('dashboard.title');
$hideTopbar = true;
$bodyClass = 'sf-home-page';
require __DIR__ . '/includes/header.php';
?>
<div class="hub-ribbon" id="sfRibbon" data-icon-size="small" role="region" aria-label="Menüband">
  <div class="hub-ribbon__tabs" role="tablist"><span class="hub-ribbon__tab is-active" role="tab" aria-selected="true">Start</span><span class="hub-ribbon__tabs-actions"><button type="button" class="hub-ribbon__customize" id="sfRibbonCustomize" title="Ribbon anpassen" aria-label="Ribbon anpassen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4.5h4.5M10.5 4.5h5"/><rect x="3" y="7" width="18" height="11.5" rx="1.5"/><rect x="5.5" y="9.5" width="3.8" height="6.5" rx="0.7"/><rect x="10.8" y="9.5" width="3.8" height="6.5" rx="0.7"/></svg></button></span></div>
  <div class="hub-ribbon__panels"><div class="hub-ribbon__panel" id="sfRibbonBody" role="tabpanel"></div></div>
</div>
<div class="sf-back" id="sfBack">
  <?php /* 4.56.0 (Urs 1.1.2027): seitliche Reiter wie im Office-Backstage: Zuletzt geöffnet | Öffnen (FileForge-Dateistruktur gleich hier). */ ?>
  <nav class="sf-back__nav" role="tablist" aria-label="Start" aria-orientation="vertical">
    <button type="button" class="sf-back__tab is-active" role="tab" id="sfTabRecent" data-sf-back="recent" aria-selected="true" aria-controls="sfPanelRecent">Zuletzt geöffnet</button>
    <button type="button" class="sf-back__tab" role="tab" id="sfTabTpl" data-sf-back="vorlagen" aria-selected="false" aria-controls="sfPanelTpl" tabindex="-1">Vorlagen</button>
    <button type="button" class="sf-back__tab" role="tab" id="sfTabOpen" data-sf-back="open" aria-selected="false" aria-controls="sfPanelOpen" tabindex="-1">Öffnen</button>
  </nav>
  <main class="sf-back__body">
    <section class="sf-home sf-back__panel" id="sfPanelRecent" data-sf-panel="recent" role="tabpanel" aria-labelledby="sfTabRecent">
      <div class="sf-home__block" aria-labelledby="sfRecentTitle">
        <h2 id="sfRecentTitle">Zuletzt geöffnet</h2>
        <div id="sfRecent"><p class="muted small">Lädt …</p></div>
      </div>
      <div class="sf-home__block" aria-labelledby="sfForMeTitle">
        <h2 id="sfForMeTitle">Für mich freigegeben</h2>
        <div id="sfForMe"><p class="muted small">Lädt …</p></div>
      </div>
    </section>
    <section class="sf-home sf-back__panel" id="sfPanelTpl" data-sf-panel="vorlagen" role="tabpanel" aria-labelledby="sfTabTpl" hidden>
      <div class="sf-home__block">
        <h2>Vorlagen</h2>
        <div id="sfVorlagen"><p class="muted small">Lädt …</p></div>
      </div>
    </section>
    <section class="sf-back__panel sf-back__panel--open" id="sfPanelOpen" data-sf-panel="open" role="tabpanel" aria-labelledby="sfTabOpen" hidden>
      <div class="sf-back__mount" id="sfOpenMount"></div>
    </section>
  </main>
</div>
<script src="<?= h(sf_hub_asset('js/hub-shortcuts.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-ribbon-customize.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-ribbon.js')) ?>"></script>
<script src="assets/js/sf-ff.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-backstage.js?v=<?= ASSET_VERSION ?>"></script>
<script>
(function () {
  var act = SfFf.home(<?= json_encode(['csrf' => csrf_token()], JSON_HEX_TAG) ?>);
  if (window.SfBackstage) window.SfBackstage.init(act);
  var logosOn = <?= Auth::logosImporterEnabled(Auth::currentUser()) ? 'true' : 'false' ?>;
  if (!window.HubRibbon) return;
  var ic = function (p) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p + '</svg>'; };
  var commands = {
    newBlank: { id: 'newBlank', elId: 'sfNewBlank', shortcut: 'Ctrl+Alt+N', label: 'Neu', title: 'Neue leere Präsentation in FileForge anlegen', icon: ic('<rect x="4" y="5" width="16" height="12" rx="1.5"/><path d="M12 8v6M9 11h6"/>') },
    newFromTemplate: { id: 'newFromTemplate', elId: 'sfNewTpl', label: 'Aus Vorlage …', title: 'Neue Präsentation aus einer Vorlage (.cfs)', icon: ic('<rect x="3" y="4" width="18" height="14" rx="2"/><path d="M3 9h18M8 9v9"/>') },
    open: { id: 'open', elId: 'sfOpen', shortcut: 'Ctrl+Alt+O', label: 'Öffnen …', title: 'Präsentation (.cfs) aus FileForge öffnen', icon: ic('<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>') },
    settings: { id: 'settings', elId: 'sfSettings', label: 'Einstellungen', title: 'Vorlagen, Textvorlagen, Schriftarten, Farben und Vorlagen-Ordner', icon: ic('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>') },
    importPpt: { id: 'importPpt', elId: 'sfImport', shortcut: 'Ctrl+Alt+I', label: 'PowerPoint/ODP übernehmen …', title: 'PowerPoint (.pptx) oder ODP übernehmen; gespeichert wird als .cfs daneben', icon: ic('<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M9 13h4a2 2 0 0 1 0 4H9v-4zM9 17v2"/>') }
  };
  /* Logos-Predigt (HTML-Export) übernehmen: bestehende Import-Seite mit Vorschau/Optionen (Urs 27.11.); nur wenn für die Person freigeschaltet. */
  if (logosOn) commands.importLogos = { id: 'importLogos', elId: 'sfImportLogos', label: 'Logos-Predigt …', title: 'Predigt aus Logos (HTML-Export) in Folien übernehmen', icon: ic('<path d="M4 19.5V5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M6 21h13"/><path d="M12 7v6M9 10h6"/>') };
  HubRibbon.create({ root: document.getElementById('sfRibbon'), body: document.getElementById('sfRibbonBody'), commands: commands,
    defaultLayout: { iconSize: 'small', hideLabels: false, groups: [
      { id: 'neu', label: 'Neu', items: ['newBlank', 'newFromTemplate'] },
      { id: 'datei', label: 'Datei', items: logosOn ? ['open', 'importPpt', 'importLogos'] : ['open', 'importPpt'] },
      { id: 'vorlagen', label: 'Vorlagen', items: ['settings'] }
    ] }, storageKey: 'sf_home_ribbon_v1', dialogId: 'sf-home-ribbon-customize', customizeButton: document.getElementById('sfRibbonCustomize'), dialog: window.HubFloatDialog });
  var map = { sfNewBlank: 'newBlank', sfNewTpl: 'newFromTemplate', sfOpen: 'open', sfImport: 'importPpt', sfImportLogos: 'importLogos' };
  document.getElementById('sfRibbonBody').addEventListener('click', function (e) {
    var b = e.target.closest('button[id]');
    if (b && b.id === 'sfSettings') { window.location.href = 'templates.php?tab=slides'; return; }
    if (!b || b.disabled || !map[b.id]) return;
    if (b.id === 'sfOpen' && window.SfBackstage && window.SfBackstage.zeigen('open')) return;
    if (b.id === 'sfNewTpl' && window.SfBackstage && window.SfBackstage.zeigen('vorlagen')) return;   // 4.65.0: Vorlagen im Reiter statt im Dialog
    act[map[b.id]]();
  });
})();
</script>
<?php if (($_GET['hinweis'] ?? '') === 'kopie'): /* Arbeitskopie war weg (Neuladen im Hub nach dem Aufräumen) */ ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (window.CfStatus && window.CfStatus.show) {
    window.CfStatus.show('info', <?= json_encode(!empty($_GET['open'])
        ? 'Die Arbeitskopie gab es nicht mehr — die Präsentation wird neu aus FileForge geöffnet.'
        : 'Die Arbeitskopie gibt es nicht mehr. Bitte die Präsentation neu öffnen.', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>);
  }
});
</script>
<?php endif; ?>
<?php $sfStatusFile = ''; require __DIR__ . '/includes/statusbar.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
