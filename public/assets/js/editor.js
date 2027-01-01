(function () {
  'use strict';

  const boot = window.SF_BOOTSTRAP;
  const SF = {
    keyArea: 'stage', // zuletzt angeklickter Bereich für Pfeiltasten (3.12.3): stage | film | grid | other
    id: boot.id,
    meta: boot.meta,
    canEdit: boot.canEdit,
    csrfToken: boot.csrfToken,
    slides: [],
    currentIndex: 0,
    stage: null,
    layer: null,
    bgRect: null,
    transformer: null,
    selectedNode: null,
    selectedNodes: [],
    saveTimer: null,
    deckBusy: false,
    saving: false,
    currentBackground: { type: 'color', value: '#111111' },
    manualZoom: null,
    currentZoom: 1,
    transformSnapStart: null,
    activePropsTab: 'format',
    activeFormatGroup: null,
    notesHeight: Math.max(60, Math.min(900, parseInt((boot.editorUi && boot.editorUi.notesHeight), 10) || 140)),
    /* Trennerbreiten (HubSplit), Schlüssel ohne «split:», serverseitig in editor_ui.splits */
    splits: Object.assign({}, (boot.editorUi && boot.editorUi.splits && typeof boot.editorUi.splits === 'object' && !Array.isArray(boot.editorUi.splits)) ? boot.editorUi.splits : {}),
    /* Eingeklappte Seitenleisten (HubSplit-Griff, 3.9.4), serverseitig in editor_ui.collapsed */
    collapsed: Object.assign({}, (boot.editorUi && boot.editorUi.collapsed && typeof boot.editorUi.collapsed === 'object' && !Array.isArray(boot.editorUi.collapsed)) ? boot.editorUi.collapsed : {}),
    /* Mitlaufen: Geräte spielen beim Folienwechsel die Effekte ab (3.11.0), serverseitig in editor_ui.mitAnim */
    mitAnim: !!(boot.editorUi && boot.editorUi.mitAnim),
    /* Abspielen (3.11.0): Effekt-Schritt für den Live-Kanal «editor» (reveal-Fragment, -1 = Schritt 0); null = nicht am Abspielen */
    playFrag: null,
    activeSideTab: (boot.editorUi && boot.editorUi.sideTab) || 'templates',
    activePosSubtab: (boot.editorUi && boot.editorUi.posSubtab) || 'layout',
    // 4.8.0: Unterreiter «Text» weg; gespeichertes 'text' (oder Unbekanntes) fällt auf «Effekte» ('stil') zurück.
    activeFormatSubtab: ['stil', 'templates', 'format'].indexOf(boot.editorUi && boot.editorUi.formatSubtab) !== -1 ? boot.editorUi.formatSubtab : 'stil',
    /* Effekte-Untertab bei gewähltem Objekt (3.12.5): in | out | order, serverseitig in editor_ui.fxSubtab */
    activeFxSubtab: ['in', 'out', 'text', 'order'].indexOf(boot.editorUi && boot.editorUi.fxSubtab) !== -1 ? boot.editorUi.fxSubtab : 'in',
    /* Medien-Reiter (4.9.0; 4.9.3): overview | bild | hintergrund (Bildfilter), serverseitig in editor_ui.mediaSubtab */
    activeMediaSubtab: (function (v) { return v === 'edit' ? 'bild' : (['bild', 'hintergrund', 'overview'].indexOf(v) >= 0 ? v : ''); })(boot.editorUi && boot.editorUi.mediaSubtab),
    /* «Beim Wählen abspielen» (4.7.1): null = Vorgabe (an, bei «Bewegung reduzieren» aus), serverseitig editor_ui.fxAutoPlay */
    fxAutoPlayWahl: boot.editorUi && typeof boot.editorUi.fxAutoPlay === 'boolean' ? boot.editorUi.fxAutoPlay : null,
    layersPanelOpen: true,
    objectPanelOpen: boot.editorUi && typeof boot.editorUi.objectOpen === 'boolean'
      ? !!boot.editorUi.objectOpen
      : true,
    templatesPanelOpen: true,
    mediaPanelOpen: true,
    selectionPanelOpen: true,
    editorViewMode: 'slide',
    /* 4.64.0: Unterreiter im Reiter «SignForge» (zeit | termine | gruppen), serverseitig in editor_ui.sgSubtab */
    sgSubtab: ['zeit', 'termine', 'gruppen'].indexOf(boot.editorUi && boot.editorUi.sgSubtab) !== -1 ? boot.editorUi.sgSubtab : 'zeit',
    gridThumbMin: boot.editorGridThumbMin || 168,
    // Markenfarben des Hubs (Palette, 3.9.2); ohne Antwort des Hubs die Liste des Bausteins HubColorPicker
    brandColors: (boot.brandColors && boot.brandColors.length) ? boot.brandColors
      : (window.HubColorPicker ? HubColorPicker.brandColors().filter((c) => c && !c.break && !c.sep) : []),
    textTemplates: boot.textTemplates || [],
    designPalette: boot.designPalette || [],
    designSetId: boot.designSetId || '',
    templateMode: !!boot.templateMode,
    layoutSetMode: !!boot.layoutSetMode,
    masterSlideEditing: !!boot.masterSlideEditing,
    hasLayoutSet: !!boot.hasLayoutSet,
    canImportSlideToSet: !!boot.canImportSlideToSet,
    importLayoutSetId: boot.importLayoutSetId || '',
    logosImporterEnabled: !!boot.logosImporterEnabled,
    logosImportedRoles: boot.logosImportedRoles || [],
    logosExtraRoles: boot.logosExtraRoles || [],
    logosZonesAccordionOpen: boot.logosZonesAccordionOpen !== false,
    logosLayoutMap: boot.logosLayoutMap || {},
    logosLayoutSlideIds: boot.logosLayoutSlideIds || {},
    logosRoleLabels: boot.logosRoleLabels || {},
    logosPlaceholderRoles: boot.logosPlaceholderRoles || [],
    elementTextLinks: boot.elementTextLinks || {},
    elementLinkRoles: boot.elementLinkRoles || [],
    standardElementRoles: boot.standardElementRoles || [],
    logosElementLinkRoles: boot.logosElementLinkRoles || [],
    elementZones: boot.elementZones || {},
    logosImportSettings: boot.logosImportSettings || {},
    elementZoneKeys: boot.elementZoneKeys || ['slides', 'footer', 'custom', 'unused'],
    elementIconHtml: boot.elementIconHtml || {},
    logosBadgeHtml: boot.logosBadgeHtml || '',
    presentConfig: boot.presentConfig || null,
    share: boot.share || null,
    spellConfig: boot.spellcheck || null,
    mediathekConfig: boot.mediathek || null,
    i18n: boot.i18n || {},
  };

  const FONT_OPTIONS = Array.isArray(boot.fontFamilies) && boot.fontFamilies.length
    ? boot.fontFamilies
    : ['Open Sans', 'PT Sans', 'Georgia', 'Arial', 'Times New Roman', 'Courier New', 'Verdana'];

  const I = SF.i18n;
  let editorUiSaveTimer = null;

  function persistEditorUi(partial) {
    if (!partial || typeof partial !== 'object') return;
    SF.editorUi = Object.assign({}, SF.editorUi || boot.editorUi || {}, partial);
    clearTimeout(editorUiSaveTimer);
    editorUiSaveTimer = setTimeout(() => {
      fetch('user_api.php?action=set_editor_ui', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          ui: {
            sideTab: SF.activeSideTab,
            posSubtab: SF.activePosSubtab,
            formatSubtab: SF.activeFormatSubtab,
            fxSubtab: SF.activeFxSubtab,
            mediaSubtab: SF.activeMediaSubtab,
            fxAutoPlay: SF.fxAutoPlayWahl,
            objectOpen: SF.objectPanelOpen !== false,
            notesHeight: SF.notesHeight,
            splits: SF.splits,
            collapsed: SF.collapsed,
            mitAnim: !!SF.mitAnim,
            viewMode: SF.editorViewMode === 'grid' ? 'grid' : 'slide',   // 4.64.0: Ansicht merken
            sgSubtab: SF.sgSubtab,
          },
          csrf_token: SF.csrfToken,
        }),
      }).catch(() => {});
    }, 280);
  }

  /* 3.12.5: Die Klapp-Abschnitte des Effekte-Reiters (3.10.2) sind weg; ihre gemerkten Schlüssel fx_in_/fx_out_ auch. */
  (function altEffektKlappenWeg() {
    const c = SF.collapsed || {};
    const alt = Object.keys(c).filter((k) => /^fx_(in|out)_(auf|zu)$/.test(k));
    if (!alt.length) return;
    alt.forEach((k) => delete c[k]);
    persistEditorUi({});
  })();

  function migrateEditorUiFromLocalStorage() {
    let changed = false;
    try {
      const side = localStorage.getItem('sf_side_tab');
      const pos = localStorage.getItem('sf_pos_subtab');
      const format = localStorage.getItem('sf_format_subtab');
      const objectOpen = localStorage.getItem('sf_object_open');
      if (side) {
        SF.activeSideTab = side;
        changed = true;
      }
      if (pos) {
        SF.activePosSubtab = pos === 'layers' ? 'layers' : 'layout';
        changed = true;
      }
      if (format) {
        SF.activeFormatSubtab = ['stil', 'templates', 'format'].indexOf(format) !== -1 ? format : 'stil';   // altes 'text' (4.8.0)
        changed = true;
      }
      if (objectOpen !== null) {
        SF.objectPanelOpen = objectOpen === '1';
        changed = true;
      }
      if (changed) {
        persistEditorUi({});
        localStorage.removeItem('sf_side_tab');
        localStorage.removeItem('sf_pos_subtab');
        localStorage.removeItem('sf_format_subtab');
        localStorage.removeItem('sf_object_open');
      }
    } catch (e) { /* ignore */ }
  }
  migrateEditorUiFromLocalStorage();

  function applySpellcheckAttrs(el) {
    if (!el) return;
    if (SF.spellConfig?.browserEnabled) {
      el.spellcheck = true;
      el.lang = SF.spellConfig.htmlLang || SF.spellConfig.lang || 'de';
    } else {
      el.spellcheck = false;
    }
  }

  function effectSvg(inner) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + inner + '</svg>';
  }

  const ANIM_ICONS = {
    none: effectSvg('<rect x="7" y="7" width="10" height="10" rx="1.5"/><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/>'),
    'fade-in': effectSvg('<rect x="6" y="8" width="12" height="8" rx="1.5" opacity="0.35"/><rect x="6" y="8" width="12" height="8" rx="1.5" stroke-dasharray="2 2"/>'),
    'fade-out': effectSvg('<rect x="6" y="8" width="12" height="8" rx="1.5"/><rect x="6" y="8" width="12" height="8" rx="1.5" opacity="0.35" stroke-dasharray="2 2"/>'),
    'fade-up': effectSvg('<rect x="7" y="12" width="10" height="6" rx="1.5"/><path d="M12 5v4"/><path d="M9.5 7.5L12 5l2.5 2.5"/>'),
    'fade-down': effectSvg('<rect x="7" y="6" width="10" height="6" rx="1.5"/><path d="M12 19v-4"/><path d="M9.5 16.5L12 19l2.5-2.5"/>'),
    'fade-left': effectSvg('<rect x="6" y="7" width="6" height="10" rx="1.5"/><path d="M19 12h-4"/><path d="M16.5 9.5L19 12l-2.5 2.5"/>'),
    'fade-right': effectSvg('<rect x="12" y="7" width="6" height="10" rx="1.5"/><path d="M5 12h4"/><path d="M7.5 9.5L5 12l2.5 2.5"/>'),
    grow: effectSvg('<rect x="9" y="9" width="6" height="6" rx="1"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/>'),
    shrink: effectSvg('<rect x="8" y="8" width="8" height="8" rx="1"/><path d="M12 6v2M12 16v2M6 12h2M16 12h2M7.8 7.8l1.4 1.4M14.8 14.8l1.4 1.4M16.2 7.8l-1.4 1.4M9.2 14.8l-1.4 1.4"/>'),
    strike: effectSvg('<rect x="6" y="8" width="12" height="8" rx="1.5"/><line x1="5" y1="12" x2="19" y2="12"/>'),
  };

  const TRANSITION_ICONS = {
    none: effectSvg('<rect x="7" y="7" width="10" height="10" rx="1.5"/><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/>'),
    fade: effectSvg('<rect x="5" y="7" width="9" height="10" rx="1.5" opacity="0.45"/><rect x="10" y="7" width="9" height="10" rx="1.5"/>'),
    slide: effectSvg('<rect x="4" y="7" width="7" height="10" rx="1.5"/><rect x="13" y="7" width="7" height="10" rx="1.5"/><path d="M11 12h2"/><path d="M12.5 10.5L14 12l-1.5 1.5"/>'),
    convex: effectSvg('<path d="M4 17V7c4 0 6-4 8-4s4 4 8 4v10"/><rect x="4" y="7" width="16" height="10" rx="1.5" opacity="0.25"/>'),
    concave: effectSvg('<path d="M4 7h16v10c-4 0-6 4-8 4s-4-4-8-4V7z"/><rect x="4" y="7" width="16" height="10" rx="1.5" opacity="0.25"/>'),
    zoom: effectSvg('<rect x="9" y="9" width="6" height="6" rx="1"/><path d="M15 15l3 3"/><circle cx="12" cy="12" r="7"/>'),
  };

  const ANIMATIONS = [
    { value: 'none', label: I.optAnim?.none || 'None', icon: ANIM_ICONS.none },
    { value: 'fade-in', label: I.optAnim?.['fade-in'], icon: ANIM_ICONS['fade-in'] },
    { value: 'fade-out', label: I.optAnim?.['fade-out'], icon: ANIM_ICONS['fade-out'] },
    { value: 'fade-up', label: I.optAnim?.['fade-up'], icon: ANIM_ICONS['fade-up'] },
    { value: 'fade-down', label: I.optAnim?.['fade-down'], icon: ANIM_ICONS['fade-down'] },
    { value: 'fade-left', label: I.optAnim?.['fade-left'], icon: ANIM_ICONS['fade-left'] },
    { value: 'fade-right', label: I.optAnim?.['fade-right'], icon: ANIM_ICONS['fade-right'] },
    { value: 'grow', label: I.optAnim?.grow, icon: ANIM_ICONS.grow },
    { value: 'shrink', label: I.optAnim?.shrink, icon: ANIM_ICONS.shrink },
    { value: 'strike', label: I.optAnim?.strike, icon: ANIM_ICONS.strike },
  ];

  /* Ausblende-Effekte (animExit.type, 3.10.0): nur echte Ausgänge. */
  const EXIT_ANIMATIONS = [
    { value: 'none', label: I.optExit?.none || 'Keiner', icon: ANIM_ICONS.none },
    { value: 'fade', label: I.optExit?.fade || 'Ausblenden', icon: ANIM_ICONS['fade-out'] },
    { value: 'up', label: I.optExit?.up || 'Nach oben ausblenden', icon: ANIM_ICONS['fade-up'] },
    { value: 'down', label: I.optExit?.down || 'Nach unten ausblenden', icon: ANIM_ICONS['fade-down'] },
    { value: 'left', label: I.optExit?.left || 'Nach links ausblenden', icon: ANIM_ICONS['fade-left'] },
    { value: 'right', label: I.optExit?.right || 'Nach rechts ausblenden', icon: ANIM_ICONS['fade-right'] },
    { value: 'shrink', label: I.optExit?.shrink || 'Schrumpfend ausblenden', icon: ANIM_ICONS.shrink },
    { value: 'grow', label: I.optExit?.grow || 'Wachsend ausblenden', icon: ANIM_ICONS.grow },
  ];
  const EXIT_TYPES = EXIT_ANIMATIONS.map((a) => a.value).filter((v) => v !== 'none');

  /* Text-Animationen (4.5.0, Urs 29.11.: «wie in Canva»): Feld textAnim an Textobjekten.
     Gerechnet und gezeigt wird im SlideRenderer (Wiedergabe, Zuschauer, Signage, Abspielen im Editor). Start (4.7.0): start klick|mit|nach
     und verzoegerung; «Beim Klicken» = animType 'text' (Fragment ohne eigenen Effekt), «mit/nach vorherigem» ohne Klick in der Reihenfolge
     (animOrder, Reiter Reihenfolge). Ende im Ausblende-Schritt, nach der Anzeigedauer textAnim.dauer (4.6.0) oder von selbst vor einem
     automatischen Folienwechsel; umkehren (4.7.0) spiegelt den Anfang. Betonung (4.7.0): Dauerschleife, auch ohne Effekt (effekt 'keiner'). */
  const TA_ICONS = {
    schreibmaschine: effectSvg('<path d="M4 17l3-9 3 9"/><path d="M5 14h4"/><path d="M13 17v-6"/><path d="M17 8v9"/>'),
    aufstieg: effectSvg('<path d="M4 18h4M10 15h4M16 12h4"/><path d="M12 9V4"/><path d="M9.5 6.5L12 4l2.5 2.5"/>'),
    verschiebung: effectSvg('<path d="M10 9h10M10 13h8M10 17h10"/><path d="M3 13h4"/><path d="M5.5 10.5L8 13l-2.5 2.5"/>'),
    unschaerfe: effectSvg('<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" stroke-dasharray="2 3"/>'),
    aufploppen: effectSvg('<rect x="8" y="8" width="8" height="8" rx="1"/><path d="M4 4l2 2M20 4l-2 2M4 20l2-2M20 20l-2-2"/>'),
    huepfen: effectSvg('<circle cx="17" cy="15" r="2.5"/><path d="M3 5c3 0 4 13 7 13s3-6 5-6"/><path d="M3 20h18"/>'),
    stampfen: effectSvg('<path d="M8 3h8v6H8z"/><path d="M12 9v6"/><path d="M4 20h16"/><path d="M7 17l-2-1M17 17l2-1"/>'),
    rollen: effectSvg('<circle cx="14" cy="11" r="6"/><path d="M14 5v12M8 11h12"/><path d="M3 20h18"/>'),
    wischen: effectSvg('<rect x="4" y="6" width="16" height="12" rx="1"/><path d="M12 6v12"/><path d="M14 12h4"/><path d="M16.5 9.5L19 12l-2.5 2.5"/>'),
    zusammenfuehren: effectSvg('<path d="M3 12h6"/><path d="M6.5 9.5L9 12l-2.5 2.5"/><path d="M21 12h-6"/><path d="M17.5 9.5L15 12l2.5 2.5"/><path d="M12 6v12"/>'),
    flackern: effectSvg('<path d="M13 3L6 13h5l-1 8 7-10h-5l1-8z"/>'),
  };
  const TA_EFFEKTE = ['schreibmaschine', 'aufstieg', 'verschiebung', 'unschaerfe', 'aufploppen', 'huepfen', 'stampfen', 'rollen', 'wischen', 'zusammenfuehren', 'flackern'];
  /* Effekte mit Richtung (gleich wie SlideRenderer::TA_RICHTUNGEN); die übrigen haben kein Richtungsfeld. */
  const TA_RICHTUNGEN = { aufstieg: ['hoch', 'runter'], verschiebung: ['rechts', 'links'], rollen: ['rechts', 'links'], wischen: ['rechts', 'links'] };
  const TA_BETONUNGEN = ['pulsieren', 'wackeln', 'atmen'];
  const TEXT_ANIMATIONS = [{ value: 'none', label: I.optAnim?.none || 'Keine', icon: ANIM_ICONS.none }]
    .concat(TA_EFFEKTE.map((v) => ({ value: v, label: I.taEffekt?.[v] || v, icon: TA_ICONS[v] })));

  /**
   * Text-Animation bereinigt; null = keine (gleiche Regeln wie SlideRenderer::textAnimOf).
   * animType 'text' (Klick-Schritt) heisst immer start 'klick' — so gelten ältere Präsentationen ohne start mit Klick als «Beim Klicken».
   */
  function normTextAnim(t, animType) {
    if (!t || typeof t !== 'object') return null;
    const betonung = TA_BETONUNGEN.indexOf(t.betonung) !== -1 ? t.betonung : 'keine';
    const tempoRoh = parseInt(t.tempo, 10);
    const tempo = Number.isFinite(tempoRoh) ? Math.max(1, Math.min(10, tempoRoh)) : 5;
    if (TA_EFFEKTE.indexOf(t.effekt) === -1) {
      return betonung === 'keine' ? null : { effekt: 'keiner', wann: 'anfang', tempo: tempo, betonung: betonung };
    }
    const out = {
      effekt: t.effekt,
      wann: ['beide', 'anfang', 'ende'].indexOf(t.wann) !== -1 ? t.wann : 'anfang',
      tempo: tempo,
      einheit: ['zeichen', 'wort', 'zeile'].indexOf(t.einheit) !== -1 ? t.einheit : (t.effekt === 'schreibmaschine' ? 'zeichen' : 'wort'),
    };
    const richtungen = TA_RICHTUNGEN[t.effekt];
    if (richtungen) out.richtung = richtungen.indexOf(t.richtung) !== -1 ? t.richtung : richtungen[0];
    if (out.wann !== 'anfang') {
      out.umkehren = t.umkehren !== false;
      // Anzeigedauer in s (4.6.0): Schritte 0,5, 0–600, 0 = keine.
      const dauer = Math.round(Math.max(0, Math.min(600, parseFloat(t.dauer) || 0)) * 2) / 2;
      if (dauer > 0) out.dauer = dauer;
    }
    if (out.wann !== 'ende') {
      out.start = animType === 'text' ? 'klick' : (['mit', 'nach'].indexOf(t.start) !== -1 ? t.start : 'mit');
      const vz = Math.round(Math.max(0, Math.min(60, parseFloat(t.verzoegerung) || 0)) * 10) / 10;
      if (vz > 0) out.verzoegerung = vz;
      const bezug = out.start === 'klick' ? null : normBezug(t.bezug);
      if (bezug) out.bezug = bezug;
    }
    if (betonung !== 'keine') out.betonung = betonung;
    return out;
  }
  function nodeTextAnim(node) {
    return node && node.getAttr('objType') === 'text' ? normTextAnim(node.getAttr('textAnim'), node.getAttr('animType')) : null;
  }
  /** Text-Animation mit Anfang (Einblenden der Teile)? */
  function taMitAnfang(ta) {
    return !!ta && ta.effekt !== 'keiner' && ta.wann !== 'ende';
  }
  /** Text-Animation mit Ende (Ausblenden der Teile, 4.27.1): Bezug «Nach «X» ausgeblendet» möglich. */
  function taMitEnde(ta) {
    return !!ta && ta.effekt !== 'keiner' && ta.wann !== 'anfang';
  }
  /** Text mit Anfang ohne Klick («mit/nach vorherigem», 4.7.0): hat einen Platz in der Reihenfolge, aber keinen Klick-Schritt. */
  function taOhneKlick(node) {
    return !hatEinblenden(node) && taMitAnfang(nodeTextAnim(node));
  }
  /** Startart für Liste und Hinweise, z. B. «Nach vorherigem +0,5 s» oder «Nach «Begegne…» ausgeblendet» (Bezug, 4.12.0). */
  function taStartText(ta) {
    const s = ta.start || 'mit';
    let t = startOptionText(s, ta.bezug);
    if (ta.verzoegerung) t += ' +' + String(ta.verzoegerung).replace('.', ',') + ' s';
    return t;
  }

  /**
   * Bezug eines Starts «mit/nach» (4.12.0, Urs 29.11.: «Nach Begegne… — die animierten Textfelder, die noch kommen»):
   * {id, teil 'ein'|'aus'}; null = der vorherige Eintrag der Reihenfolge. Gleiche Regeln wie SlideRenderer::bezugOf.
   */
  function normBezug(b) {
    if (!b || typeof b !== 'object' || b.id == null || typeof b.id === 'object') return null;
    const id = String(b.id);
    if (!id || id.length > 64 || !/^[A-Za-z0-9_-]+$/.test(id)) return null;
    return { id: id, teil: b.teil === 'aus' ? 'aus' : 'ein' };
  }
  /** Name eines Objekts für die Start-Auswahl, gekürzt wie in der Reihenfolge-Liste. */
  function bezugName(id) {
    const n = (typeof findeAnimKnoten === 'function') ? findeAnimKnoten(id) : null;
    if (!n) return '';
    const name = layerItemLabel(n);
    return name.length > 24 ? name.slice(0, 24) + '…' : name;
  }
  /** Beschriftung einer Startart: klick/mit/nach, mit Bezug «Mit «X»», «Nach «X»», «Nach «X» ausgeblendet». */
  function startOptionText(start, bezug) {
    const name = bezug ? bezugName(bezug.id) : '';
    if (name && start === 'mit') return (I.startMitBezug || 'Mit «{name}»').replace('{name}', name);
    if (name && start === 'nach') {
      return bezug.teil === 'aus'
        ? (I.startNachBezugAus || 'Nach «{name}» ausgeblendet').replace('{name}', name)
        : (I.startNachBezug || 'Nach «{name}»').replace('{name}', name);
    }
    return (I.taStartOpt && I.taStartOpt[start]) || { klick: 'Beim Klicken', mit: 'Mit vorherigem', nach: 'Nach vorherigem' }[start] || start;
  }

  /* Schrift-Stile (4.8.0, Urs 29.11.: «wie Canva»): Feld textStil {art, …} an Textobjekten, eine Art zur Zeit, und textForm
     {art:'kurve', kruemmung} für Text im Bogen. Gleiche Regeln wie SlideRenderer::textStilOf/textFormOf/textStilEbenen.
     Gezeichnet wird aus «Ebenen» in em (Schriftgrösse des Objekts): schatten = Kopien hinter dem Text (Versatz, Unschärfe, Farbe),
     haupt = Füllung/Kontur des Textes, flaeche = Hintergrund. Die Bühne malt sie im SfRichText (sfRichDraw), der SlideRenderer
     schreibt dieselben Werte als text-shadow/-webkit-text-stroke bzw. als SVG (Kurve). */
  const TS_ARTEN = {
    schatten: { farbe: '#000000', abstand: 30, richtung: 45, unschaerfe: 30, deckkraft: 60 },
    anheben: { staerke: 50 },
    hohl: { staerke: 50 },
    kontur: { farbe: '#000000', staerke: 50 },
    spleissen: { farbe: '#f2c94c', staerke: 50, abstand: 50, richtung: 45 },
    echo: { farbe: '', abstand: 50, richtung: 45 },
    glitch: { farbe: '#00ffff', farbe2: '#ff00ff', abstand: 30, richtung: 0 },
    neon: { farbe: '', intensitaet: 50 },
    hintergrund: { farbe: '#000000', rundung: 30, abstand: 50, deckkraft: 100 },
  };
  /* Farbfelder, die leer bleiben dürfen (= Schriftfarbe). */
  const TS_FARBE_LEER = { echo: true, neon: true };
  const TS_BEREICH = { richtung: [0, 360] };

  /** Schrift-Stil bereinigt; null = keiner. */
  function normTextStil(t) {
    if (!t || typeof t !== 'object' || !Object.prototype.hasOwnProperty.call(TS_ARTEN, t.art)) return null;
    const vorgabe = TS_ARTEN[t.art];
    const out = { art: t.art };
    Object.keys(vorgabe).forEach((k) => {
      const v = vorgabe[k];
      if (typeof v === 'string') {
        const s = String(t[k] == null ? v : t[k]).trim().toLowerCase();
        out[k] = /^#[0-9a-f]{6}$/.test(s) ? s : ((s === '' && k === 'farbe' && TS_FARBE_LEER[t.art]) ? '' : v);
      } else {
        const b = TS_BEREICH[k] || [0, 100];
        const n = parseFloat(t[k]);
        out[k] = Number.isFinite(n) ? Math.round(Math.max(b[0], Math.min(b[1], n))) : v;
      }
    });
    return out;
  }
  /** Textform bereinigt; null = gerade. */
  function normTextForm(f) {
    if (!f || typeof f !== 'object' || f.art !== 'kurve') return null;
    const k = parseFloat(f.kruemmung);
    return { art: 'kurve', kruemmung: Number.isFinite(k) ? Math.round(Math.max(-100, Math.min(100, k))) : 50 };
  }
  function nodeTextStil(node) {
    return node && node.getAttr('objType') === 'text' ? normTextStil(node.getAttr('textStil')) : null;
  }
  function nodeTextForm(node) {
    return node && node.getAttr('objType') === 'text' ? normTextForm(node.getAttr('textForm')) : null;
  }
  /** Text zum Speichern: die vom Schriftstil nur zur Anzeige ergänzten Anführungszeichen (quotesAuf/quotesZu) wieder weglassen. */
  function textOhneStilZeichen(node) {
    let t = node.text();
    const auf = node.getAttr('quotesAuf');
    const zu = node.getAttr('quotesZu');
    if (auf && t.startsWith(auf)) t = t.slice(auf.length);
    if (zu && t.endsWith(zu)) t = t.slice(0, t.length - zu.length);
    return t;
  }
  /** Spalten des Textobjekts (4.50.0): 1–4, Abstand in em (Standard 0,8). */
  function nodeTextCols(node) {
    const n = node && node.getAttr ? parseInt(node.getAttr('textCols'), 10) : 1;
    return Number.isFinite(n) ? Math.max(1, Math.min(4, n)) : 1;
  }
  function nodeTextColGap(node) {
    const g = node && node.getAttr ? parseFloat(node.getAttr('textColGap')) : NaN;
    return Number.isFinite(g) ? Math.max(0, Math.min(3, g)) : 0.8;
  }
  function tsRund(n) { return Math.round(n * 10000) / 10000; }
  /** #rrggbb + Deckkraft 0–1 → rgba(). */
  function tsRgba(hex, a) {
    const h = /^#[0-9a-f]{6}$/i.test(hex || '') ? hex : '#000000';
    const al = Math.round(Math.max(0, Math.min(1, a)) * 1000) / 1000;
    if (al >= 1) return h.toLowerCase();
    return 'rgba(' + parseInt(h.slice(1, 3), 16) + ',' + parseInt(h.slice(3, 5), 16) + ',' + parseInt(h.slice(5, 7), 16) + ',' + al + ')';
  }
  function tsVersatz(abstandEm, richtung) {
    const r = richtung * Math.PI / 180;
    return { dx: tsRund(Math.cos(r) * abstandEm), dy: tsRund(Math.sin(r) * abstandEm) };
  }
  /**
   * Ebenen eines Schrift-Stils (alle Masse in em): schatten = Liste von hinten nach vorne {dx, dy, blur, farbe},
   * haupt = {fuellen, kontur: {farbe|null (= Farbe des Textes), breite} | null, konturZuerst}, flaeche = {farbe, rundung, abstand} | null.
   * textFarbe = Schriftfarbe des Objekts (für Echo/Neon ohne eigene Farbe).
   */
  function textStilEbenen(ts, textFarbe) {
    const e = { schatten: [], haupt: { fuellen: true, kontur: null, konturZuerst: false }, flaeche: null };
    if (!ts) return e;
    const eigen = ts.farbe || textFarbe || '#ffffff';
    switch (ts.art) {
      case 'schatten': {
        const v = tsVersatz(ts.abstand * 0.005, ts.richtung);
        e.schatten.push({ dx: v.dx, dy: v.dy, blur: tsRund(ts.unschaerfe * 0.005), farbe: tsRgba(ts.farbe, ts.deckkraft / 100) });
        break;
      }
      case 'anheben':
        e.schatten.push({ dx: 0, dy: tsRund(0.02 + ts.staerke * 0.0006), blur: tsRund(0.08 + ts.staerke * 0.004),
          farbe: tsRgba('#000000', 0.15 + ts.staerke * 0.0045) });
        break;
      case 'hohl':
        e.haupt = { fuellen: false, kontur: { farbe: null, breite: tsRund(0.01 + ts.staerke * 0.0009) }, konturZuerst: false };
        break;
      case 'kontur':
        e.haupt = { fuellen: true, kontur: { farbe: ts.farbe, breite: tsRund(0.02 + ts.staerke * 0.0018) }, konturZuerst: true };
        break;
      case 'spleissen': {
        const v = tsVersatz(ts.abstand * 0.003, ts.richtung);
        e.schatten.push({ dx: v.dx, dy: v.dy, blur: 0, farbe: ts.farbe });
        e.haupt = { fuellen: false, kontur: { farbe: null, breite: tsRund(0.01 + ts.staerke * 0.0009) }, konturZuerst: false };
        break;
      }
      case 'echo': {
        const v2 = tsVersatz(ts.abstand * 0.006, ts.richtung);
        const v1 = tsVersatz(ts.abstand * 0.003, ts.richtung);
        e.schatten.push({ dx: v2.dx, dy: v2.dy, blur: 0, farbe: tsRgba(eigen, 0.25) });
        e.schatten.push({ dx: v1.dx, dy: v1.dy, blur: 0, farbe: tsRgba(eigen, 0.5) });
        break;
      }
      case 'glitch': {
        const v = tsVersatz(ts.abstand * 0.002, ts.richtung);
        e.schatten.push({ dx: tsRund(-v.dx), dy: tsRund(-v.dy), blur: 0, farbe: ts.farbe2 });
        e.schatten.push({ dx: v.dx, dy: v.dy, blur: 0, farbe: ts.farbe });
        break;
      }
      case 'neon': {
        const k = 0.3 + ts.intensitaet * 0.007;
        [0.4, 0.2, 0.08].forEach((b) => e.schatten.push({ dx: 0, dy: 0, blur: tsRund(b * k), farbe: tsRgba(eigen, 1) }));
        break;
      }
      case 'hintergrund':
        e.flaeche = { farbe: tsRgba(ts.farbe, ts.deckkraft / 100), rundung: tsRund(ts.rundung * 0.01), abstand: tsRund(ts.abstand * 0.006) };
        break;
    }
    return e;
  }
  /**
   * Bogen für Text in Kurve (gleich wie SlideRenderer::textKurve): Bogenlänge = Breite w, Winkel = kruemmung/100 × 1,9 π,
   * Grundlinie im Scheitel bei F × (Zeilenhöhe/2 + 0,32); Höhe = F × Zeilenhöhe + Stich. k > 0 nach oben gewölbt, k < 0 nach unten.
   */
  function textKurve(w, F, LH, k) {
    const yb = F * (LH / 2 + 0.32);
    const phi = (Math.abs(k) / 100) * 1.9 * Math.PI;
    if (phi < 0.001) return { gerade: true, w: w, yb: yb, hoehe: F * LH };
    const R = w / phi;
    const stich = R * (1 - Math.cos(Math.min(phi / 2, Math.PI)));
    const oben = k > 0;
    return { gerade: false, w: w, yb: yb, R: R, phi: phi, oben: oben, cx: w / 2, cy: oben ? yb + R : yb + stich - R, hoehe: F * LH + stich };
  }

  /**
   * Ausblende-Effekt bereinigt; null = keiner. Gleiche Regeln wie SlideRenderer::exitOf.
   * 4.12.0: start klick|mit|nach (fehlt = klick), bei «mit/nach» verzoegerung (s) und bezug — dann läuft es ohne Klick in der Abfolge.
   */
  function normExit(e) {
    if (!e || typeof e !== 'object' || EXIT_TYPES.indexOf(e.type) === -1) return null;
    const out = {
      type: e.type,
      order: Math.max(1, parseInt(e.order, 10) || 1),
      duration: Math.max(0, Math.min(60000, parseInt(e.duration, 10) || 0)),
      auto: Math.max(0, Math.min(3600000, parseInt(e.auto, 10) || 0)),
      start: ['mit', 'nach'].indexOf(e.start) !== -1 ? e.start : 'klick',
    };
    if (out.start !== 'klick') {
      const vz = Math.round(Math.max(0, Math.min(60, parseFloat(e.verzoegerung) || 0)) * 10) / 10;
      if (vz > 0) out.verzoegerung = vz;
      const bezug = normBezug(e.bezug);
      if (bezug) out.bezug = bezug;
    }
    return out;
  }
  function nodeExit(node) {
    return node ? normExit(node.getAttr('animExit')) : null;
  }
  function hatEinblenden(node) {
    return (node.getAttr('animType') || 'none') !== 'none';
  }

  const TRANSITION_OPTIONS = [
    { value: 'none', label: I.optTransition?.none || 'None', icon: TRANSITION_ICONS.none },
    { value: 'fade', label: I.optTransition?.fade || 'Fade', icon: TRANSITION_ICONS.fade },
    { value: 'slide', label: I.optTransition?.slide || 'Slide', icon: TRANSITION_ICONS.slide },
    { value: 'convex', label: I.optTransition?.convex || 'Convex', icon: TRANSITION_ICONS.convex },
    { value: 'concave', label: I.optTransition?.concave || 'Concave', icon: TRANSITION_ICONS.concave },
    { value: 'zoom', label: I.optTransition?.zoom || 'Zoom', icon: TRANSITION_ICONS.zoom },
  ];

  const ANIM_DURATION_OPTIONS = [
    { value: 0, label: I.optSec?.[0] },
    { value: 500, label: I.optSec?.[500] },
    { value: 1000, label: I.optSec?.[1000] },
    { value: 2000, label: I.optSec?.[2000] },
    { value: 3000, label: I.optSec?.[3000] },
    { value: 5000, label: I.optSec?.[5000] },
  ];

  const ANIM_AUTOSTART_OPTIONS = [
    { value: 0, label: I.optAutostartOff },
    { value: 500, label: I.optSec?.[500] },
    { value: 1000, label: I.optSec?.[1000] },
    { value: 2000, label: I.optSec?.[2000] },
    { value: 3000, label: I.optSec?.[3000] },
    { value: 5000, label: I.optSec?.[5000] },
  ];

  const PLAY_TRIGGER_OPTIONS = [
    { value: 'manual', label: I.optPlay?.manual },
    { value: 'click', label: I.optPlay?.click },
    { value: 'timed', label: I.optPlay?.timed },
  ];

  const ARROW_STYLE_OPTIONS = [
    { value: 'right', label: I.optArrow?.right, icon: '→' },
    { value: 'left', label: I.optArrow?.left, icon: '←' },
    { value: 'up', label: I.optArrow?.up, icon: '↑' },
    { value: 'down', label: I.optArrow?.down, icon: '↓' },
    { value: 'double-h', label: I.optArrow?.['double-h'], icon: '⇄' },
    { value: 'double-v', label: I.optArrow?.['double-v'], icon: '⇅' },
  ];

  const BRACKET_STYLE_OPTIONS = [
    { value: 'square-left', label: I.optBracket?.['square-left'], icon: '[' },
    { value: 'square-right', label: I.optBracket?.['square-right'], icon: ']' },
    { value: 'round-left', label: I.optBracket?.['round-left'], icon: '(' },
    { value: 'round-right', label: I.optBracket?.['round-right'], icon: ')' },
    { value: 'curly-left', label: I.optBracket?.['curly-left'], icon: '{' },
    { value: 'curly-right', label: I.optBracket?.['curly-right'], icon: '}' },
  ];

  const BUBBLE_STYLE_OPTIONS = [
    { value: 'rect-left', label: I.optBubble?.['rect-left'], icon: '💬' },
    { value: 'rect-right', label: I.optBubble?.['rect-right'], icon: '💬', flip: true },
    { value: 'oval', label: I.optBubble?.oval, icon: '⬭' },
    { value: 'cloud', label: I.optBubble?.cloud, icon: '☁' },
  ];

  // Punkt-Templates (Anteile 0..1 von Breite/Höhe) für die zusätzlichen Objekt-Formen.
  // Werden sowohl im Konva-Editor als auch (als 0..100-Werte) im PHP-Renderer verwendet,
  // damit Editor-Vorschau und exportierter Foliensatz exakt gleich aussehen.
  const SHAPE_TEMPLATES = {
    triangle: [[0.5, 0], [1, 1], [0, 1]],
  };
  const SHAPE_LABELS = {
    triangle: I.shapeTriangle, star: I.shapeStar, arrow: I.shapeArrow, bracket: I.shapeBracket,
    'speech-bubble': I.shapeSpeechBubble, line: I.shapeLine,
  };
  const SHAPE_OPEN = { line: true, bracket: true }; // offene (ungefüllte) Formen: nur Umriss, kein Fill

  function starPoints(w, h, n) {
    n = Math.max(3, Math.min(20, n || 5));
    const cx = w / 2, cy = h / 2, rx = w / 2, ry = h / 2, innerRatio = 0.5;
    const pts = [];
    for (let i = 0; i < n * 2; i++) {
      const r = (i % 2 === 0) ? 1 : innerRatio;
      const angle = -Math.PI / 2 + i * Math.PI / n;
      pts.push(cx + r * rx * Math.cos(angle), cy + r * ry * Math.sin(angle));
    }
    return pts;
  }

  /* Spitze und Schaft einstellbar (3.12.10, Urs 27.11.: «dass man die Grösse der Spitze verändern kann»):
     head = Länge der Spitze in % der Pfeillänge (Vorgabe 40, beim Doppelpfeil je Spitze die Hälfte),
     shaft = Dicke des Schafts in % der Breite (Vorgabe 30). Vorgaben ergeben genau die bisherige Form.
     Gleiche Rechnung in src/SlideRenderer.php::arrowPoints. */
  function arrowPoints(w, h, style, head, shaft) {
    const L = Math.max(5, Math.min(95, Number(head) || 40)) / 100;
    const d = L / 2;
    const sh1 = Math.min(0.8, Math.max(0.05, (Number(shaft) || 30) / 100)) / 2;
    const sh2 = Math.min(0.5, Math.max(0.05, (Number(shaft) || 30) / 100)) / 2;
    const a = 1 - L;
    const base = [[0, 0.5 - sh1], [a, 0.5 - sh1], [a, 0.1], [1, 0.5], [a, 0.9], [a, 0.5 + sh1], [0, 0.5 + sh1]];
    const lo = 0.5 - sh2, hi = 0.5 + sh2;
    const doubleH = [[0, 0.5], [d, 0.25], [d, lo], [1 - d, lo], [1 - d, 0.25], [1, 0.5], [1 - d, 0.75], [1 - d, hi], [d, hi], [d, 0.75]];
    const doubleV = [[0.5, 0], [0.25, d], [lo, d], [lo, 1 - d], [0.25, 1 - d], [0.5, 1], [0.75, 1 - d], [hi, 1 - d], [hi, d], [0.75, d]];
    let tpl;
    if (style === 'left') tpl = base.map(([x, y]) => [1 - x, y]);
    else if (style === 'up') tpl = base.map(([x, y]) => [y, 1 - x]);
    else if (style === 'down') tpl = base.map(([x, y]) => [y, x]);
    else if (style === 'double-h') tpl = doubleH;
    else if (style === 'double-v') tpl = doubleV;
    else tpl = base; // 'right' (Standard)
    const pts = [];
    tpl.forEach(([fx, fy]) => pts.push(fx * w, fy * h));
    return pts;
  }

  function sampleCubicBezier(x0, y0, x1, y1, x2, y2, x3, y3, steps) {
    const pts = [];
    const n = Math.max(2, steps | 0);
    for (let i = 0; i <= n; i++) {
      const t = i / n;
      const u = 1 - t;
      const a = u * u * u;
      const b = 3 * u * u * t;
      const c = 3 * u * t * t;
      const d = t * t * t;
      pts.push(a * x0 + b * x1 + c * x2 + d * x3, a * y0 + b * y1 + c * y2 + d * y3);
    }
    return pts;
  }

  function bracketPoints(w, h, style) {
    const isRight = (style || '').indexOf('right') !== -1;
    const pts = [];
    const push = (fx, fy) => pts.push(fx * w, fy * h);
    if ((style || '').indexOf('square') === 0) {
      if (isRight) { push(0, 0); push(1, 0); push(1, 1); push(0, 1); }
      else { push(1, 0); push(0, 0); push(0, 1); push(1, 1); }
    } else if ((style || '').indexOf('round') === 0) {
      // Rund: elliptischer Halbbogen (typografische Klammer), Spitzen mit horizontaler Tangente
      // kappa ≈ 0.55228475 für Kreis-/Ellipsen-Viertelbögen
      const k = 0.55228475;
      const segs = isRight
        ? [
            [0.00, 0.00, k, 0.00, 1.00, 0.5 - k * 0.5, 1.00, 0.50],
            [1.00, 0.50, 1.00, 0.5 + k * 0.5, k, 1.00, 0.00, 1.00],
          ]
        : [
            [1.00, 0.00, 1 - k, 0.00, 0.00, 0.5 - k * 0.5, 0.00, 0.50],
            [0.00, 0.50, 0.00, 0.5 + k * 0.5, 1 - k, 1.00, 1.00, 1.00],
          ];
      segs.forEach((s, si) => {
        const sampled = sampleCubicBezier(s[0], s[1], s[2], s[3], s[4], s[5], s[6], s[7], 16);
        const start = si === 0 ? 0 : 2;
        for (let i = start; i < sampled.length; i += 2) {
          push(sampled[i], sampled[i + 1]);
        }
      });
    } else {
      // Geschweift: typografische Accolade aus 4 kubischen Béziers (PowerPoint-ähnlich)
      // Links: Spitze nach links; rechts: gespiegelt.
      const segs = isRight
        ? [
            [0.08, 0.00, 0.08, 0.06, 0.52, 0.10, 0.52, 0.28],
            [0.52, 0.28, 0.52, 0.42, 0.95, 0.46, 1.00, 0.50],
            [1.00, 0.50, 0.95, 0.54, 0.52, 0.58, 0.52, 0.72],
            [0.52, 0.72, 0.52, 0.90, 0.08, 0.94, 0.08, 1.00],
          ]
        : [
            [0.92, 0.00, 0.92, 0.06, 0.48, 0.10, 0.48, 0.28],
            [0.48, 0.28, 0.48, 0.42, 0.05, 0.46, 0.00, 0.50],
            [0.00, 0.50, 0.05, 0.54, 0.48, 0.58, 0.48, 0.72],
            [0.48, 0.72, 0.48, 0.90, 0.92, 0.94, 0.92, 1.00],
          ];
      segs.forEach((s, si) => {
        const sampled = sampleCubicBezier(s[0], s[1], s[2], s[3], s[4], s[5], s[6], s[7], 12);
        const start = si === 0 ? 0 : 2; // Endpunkt der vorigen Kurve nicht doppelt
        for (let i = start; i < sampled.length; i += 2) {
          push(sampled[i], sampled[i + 1]);
        }
      });
    }
    return pts;
  }

  function bubblePoints(w, h, style) {
    if (style === 'rect-right') {
      const tpl = [[0, 0], [1, 0], [1, 0.75], [0.8, 0.75], [0.8, 1], [0.65, 0.75], [0, 0.75]];
      const pts = []; tpl.forEach(([fx, fy]) => pts.push(fx * w, fy * h)); return pts;
    }
    if (style === 'oval') {
      // Ellipse mit einer Lücke im Rand, in die der Zeiger eingesetzt wird -
      // vorher wurde fälschlich eine VOLLE Ellipse gezeichnet und der Zeiger
      // einfach angehängt, was zu einem sich selbst überschneidenden Polygon führte.
      const n = 32, cx = 0.5, cy = 0.4, rx = 0.48, ry = 0.36;
      const notchStart = 195, notchEnd = 235; // Grad, 0° = oben, im Uhrzeigersinn
      const raw = [];
      let inserted = false;
      for (let i = 0; i <= n; i++) {
        const deg = (i / n) * 360;
        if (deg >= notchStart && deg <= notchEnd) {
          if (!inserted) { raw.push([0.34, 0.73], [0.16, 1], [0.30, 0.76]); inserted = true; }
          continue;
        }
        const rad = (deg - 90) * Math.PI / 180;
        raw.push([cx + rx * Math.cos(rad), cy + ry * Math.sin(rad)]);
      }
      const pts = []; raw.forEach(([fx, fy]) => pts.push(fx * w, fy * h)); return pts;
    }
    if (style === 'cloud') {
      // Gedankenwolke: der Zeiger wird aus den TATSÄCHLICHEN Randpunkten der
      // Wellenform berechnet (nicht aus festen Koordinaten), damit er nahtlos
      // anschliesst - sonst entsteht eine sichtbare Naht/Überschneidung.
      const n = 48, cx = 0.5, cy = 0.42, rx = 0.42, ry = 0.32, bumps = 6, bumpAmp = 0.07;
      const notchStart = 205, notchEnd = 235; // Grad, unten links
      const boundaryPoint = (deg) => {
        const t = (deg / 360) * Math.PI * 2;
        const r = 1 + bumpAmp * Math.sin(bumps * t);
        return [cx + rx * r * Math.cos(t), cy + ry * r * Math.sin(t)];
      };
      const pts = [];
      let inserted = false;
      for (let i = 0; i <= n; i++) {
        const deg = (i / n) * 360;
        if (deg > notchStart && deg < notchEnd) {
          if (!inserted) {
            const [px1, py1] = boundaryPoint(notchStart);
            const [px2, py2] = boundaryPoint(notchEnd);
            const midX = (px1 + px2) / 2, midY = (py1 + py2) / 2;
            const dirX = midX - cx, dirY = midY - cy;
            const dirLen = Math.sqrt(dirX * dirX + dirY * dirY) || 1;
            const tipX = midX + (dirX / dirLen) * 0.32;
            const tipY = midY + (dirY / dirLen) * 0.32 + 0.16;
            pts.push(px1 * w, py1 * h, tipX * w, tipY * h, px2 * w, py2 * h);
            inserted = true;
          }
          continue;
        }
        const [px, py] = boundaryPoint(deg);
        pts.push(px * w, py * h);
      }
      return pts;
    }
    // 'rect-left' (Standard)
    const tpl = [[0, 0], [1, 0], [1, 0.75], [0.35, 0.75], [0.2, 1], [0.2, 0.75], [0, 0.75]];
    const pts = []; tpl.forEach(([fx, fy]) => pts.push(fx * w, fy * h)); return pts;
  }

  function buildShapePoints(shapeType, w, h, obj) {
    obj = obj || {};
    // Rückwärtskompatibilität für ältere shapeType-Werte aus Präsentationen von vor diesem Update.
    if (shapeType === 'arrow-thin' || shapeType === 'arrow-thick') return arrowPoints(w, h, 'right');
    if (shapeType === 'wave-banner') {
      const tpl = [[0, 0.15], [0.25, 0], [0.5, 0.15], [0.75, 0], [1, 0.15], [1, 0.85], [0.75, 1], [0.5, 0.85], [0.25, 1], [0, 0.85]];
      const pts = []; tpl.forEach(([fx, fy]) => pts.push(fx * w, fy * h)); return pts;
    }
    if (shapeType === 'star') return starPoints(w, h, obj.starPoints || 5);
    if (shapeType === 'arrow') return arrowPoints(w, h, obj.arrowStyle || 'right', obj.arrowHead, obj.arrowShaft);
    if (shapeType === 'bracket') return bracketPoints(w, h, obj.bracketStyle || 'curly-left');
    if (shapeType === 'speech-bubble') return bubblePoints(w, h, obj.bubbleStyle || 'rect-left');
    if (shapeType === 'line') { return [0, h / 2, w, h / 2]; }
    const tpl = SHAPE_TEMPLATES[shapeType] || SHAPE_TEMPLATES.triangle;
    const pts = [];
    tpl.forEach(([fx, fy]) => { pts.push(fx * w, fy * h); });
    return pts;
  }

  function nodeShapeCfg(node) {
    return {
      starPoints: node.getAttr('starPoints'),
      arrowStyle: node.getAttr('arrowStyle'),
      arrowHead: node.getAttr('arrowHead'),
      arrowShaft: node.getAttr('arrowShaft'),
      bracketStyle: node.getAttr('bracketStyle'),
      bubbleStyle: node.getAttr('bubbleStyle'),
    };
  }

  // ---------- API ----------
  /* Strukturändernde Aktionen: vorher den anstehenden Automatikspeicher
     abschliessen. saveCurrentSlide adressiert die Folie über ihre POSITION
     (index). Feuert der 700-ms-Timer erst, nachdem Duplizieren/Löschen/
     Verschieben die Reihenfolge geändert hat, landet der Inhalt auf der
     falschen Folie. Zusätzlich eine Sperre, damit zwei Struktureingriffe
     nicht ineinanderlaufen und beide auf einem veralteten SF.slides rechnen. */
  const DECK_ACTIONS = [
    'add_slide', 'duplicate_slide', 'delete_slide', 'reorder_slides',
    'apply_slide_template', 'apply_layout_from_set', 'import_slide_to_layout_set',
    'clip_paste_slides', 'find_replace', 'notes_outline_style', 'insert_presentation_file',
    'restore_slides', 'mf_ablegen', 'apply_background_slides',
  ];
  /* Verlauf der Folien-Aktionen (siehe deckBegin/deckStep). */
  SF.deckUndo = [];
  SF.deckRedo = [];

  /* Warteschlange der Folien-Schritte (3.9.5). Früher warf ein zweiter Schritt während
     eines laufenden «Bitte warten – vorheriger Schritt läuft noch.» (Urs 27.11. bei «Neue Folie»).
     Jetzt läuft ein Schritt nach dem anderen: gleiche Aktion während sie läuft oder wartet
     (Doppelklick) wird still verworfen, andere Folien-Aktionen warten und laufen danach.
     SF.deckBusy = true, solange ein Schritt läuft; api() ruft Folien-Aktionen darin direkt auf. */
  SF.deckChain = Promise.resolve();
  SF.deckPending = new Set();

  /** fn als Folien-Schritt einreihen. key = gleiche Aktion verwerfen, solange sie läuft/wartet; null = immer einreihen. */
  function deckRun(key, fn) {
    if (key && SF.deckPending.has(key)) return Promise.resolve();
    if (key) SF.deckPending.add(key);
    const step = SF.deckChain.then(async () => {
      SF.deckBusy = true;
      try {
        return await fn();
      } finally {
        SF.deckBusy = false;
        if (key) SF.deckPending.delete(key);
      }
    });
    SF.deckChain = step.catch(() => {});
    return step;
  }

  /** Wie deckRun, für Bedien-Wege: Fehler sachlich anzeigen statt still abbrechen. */
  function deckUi(key, fn) {
    return deckRun(key, fn).catch((e) => {
      console.error(e);
      setSaveStatus('Fehler', true);
      if (window.CfStatus) CfStatus.show('error', (e && e.message) || 'Der Folien-Schritt ist fehlgeschlagen.');
    });
  }

  /** Folien-Nummern beim Auslösen in IDs umrechnen; wartet der Schritt, haben sich die Nummern evtl. verschoben. */
  function slideIdsAt(indices) {
    return indices.map((i) => (SF.slides[i] ? SF.slides[i].id : null)).filter(Boolean);
  }

  function slideIndicesOf(ids) {
    return ids.map((id) => SF.slides.findIndex((s) => s.id === id)).filter((i) => i >= 0);
  }

  async function api(action, data) {
    if (DECK_ACTIONS.indexOf(action) !== -1) {
      /* Ausserhalb eines Schritts (z. B. neuer Aufrufweg): selbst einreihen statt dazwischenfunken. */
      if (!SF.deckBusy) return deckRun(null, () => apiDeckSend(action, data));
      return apiDeckSend(action, data);
    }
    return apiSend(action, data);
  }

  async function apiDeckSend(action, data) {
    if (SF.saveTimer) {
      clearTimeout(SF.saveTimer);
      SF.saveTimer = null;
      await saveCurrentSlide(true);
    }
    return apiSend(action, data);
  }

  async function apiSend(action, data) {
    const res = await fetch('api.php?action=' + encodeURIComponent(action) + '&id=' + encodeURIComponent(SF.id), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SF.csrfToken },
      body: JSON.stringify(Object.assign({ action: action, id: SF.id, csrf_token: SF.csrfToken }, data || {})),
    });
    const json = await res.json();
    if (!json.ok) {
      throw new Error(json.error || 'Unbekannter Fehler');
    }
    return json;
  }

  async function apiGet(action) {
    const res = await fetch('api.php?action=' + encodeURIComponent(action) + '&id=' + encodeURIComponent(SF.id));
    const json = await res.json();
    if (!json.ok) throw new Error(json.error || 'Unbekannter Fehler');
    return json;
  }

  function setSaveStatus(text, isError) {
    const el = document.getElementById('saveStatus');
    if (!el) return;
    el.textContent = text;
    el.style.color = isError ? 'var(--danger)' : 'var(--text-muted)';
  }

  const RIBBON_COMMAND_DOM_IDS = {
    undo: 'undoBtn',
    redo: 'redoBtn',
    paste: 'pasteBtn',
    duplicate: 'dupObjBtn',
    copy: 'copyObjBtn',
    cut: 'cutObjBtn',
    group: 'groupObjBtn',
    ungroup: 'ungroupObjBtn',
    slide_grid_view: 'slideGridViewBtn',
    spellcheck: 'spellcheckBtn',
    add_slide: 'addSlideBtnRibbon',
    apply_transition_selected: 'applyTransitionSelectedBtn',
    find_replace: 'findReplaceBtn',
    notes_to_path: 'notesToPathBtn',
  };

  function setRibbonCommandsDisabled(commandKey, disabled) {
    const ribbonEl = document.getElementById('editorRibbon');
    if (!ribbonEl) return;
    const buttons = new Set();
    ribbonEl.querySelectorAll('[data-ribbon-command="' + commandKey + '"]').forEach((el) => {
      if (el.matches('button')) buttons.add(el);
    });
    const domId = RIBBON_COMMAND_DOM_IDS[commandKey];
    if (domId) {
      const el = document.getElementById(domId);
      if (el && ribbonEl.contains(el) && el.matches('button')) buttons.add(el);
    }
    buttons.forEach((btn) => { btn.disabled = disabled; });
  }

  function setRibbonCommandsHidden(commandKey, hidden) {
    const ribbonEl = document.getElementById('editorRibbon');
    if (!ribbonEl) return;
    const nodes = new Set();
    ribbonEl.querySelectorAll('[data-ribbon-command="' + commandKey + '"]').forEach((el) => nodes.add(el));
    const domId = RIBBON_COMMAND_DOM_IDS[commandKey];
    if (domId) {
      const el = document.getElementById(domId);
      if (el && ribbonEl.contains(el)) nodes.add(el);
    }
    nodes.forEach((el) => {
      const cell = el.closest('.ribbon-grid-cell');
      if (cell) cell.hidden = hidden;
      else el.hidden = hidden;
    });
  }

  function syncApplyTransitionSelectedVisibility() {
    setRibbonCommandsHidden('apply_transition_selected', SF.editorViewMode !== 'grid');
  }

  function syncRibbonCommandStates() {
    updateSelectionActionButtons();
    updatePasteButton();
    updateUndoRedoButtons();
    syncApplyTransitionSelectedVisibility();
  }

  function initRibbonCommandDelegation() {
    const ribbonEl = document.getElementById('editorRibbon');
    if (!ribbonEl || ribbonEl.dataset.ribbonCmdDelegate === '1') return;
    ribbonEl.dataset.ribbonCmdDelegate = '1';

    ribbonEl.addEventListener('click', (e) => {
      if (!SF.canEdit) return;

      const toolBtn = e.target.closest('.tool-btn-block, .ribbon-tool-btn, .ribbon-btn[data-tool], .ribbon-insert-icon[data-tool]');
      if (toolBtn && ribbonEl.contains(toolBtn)) {
        if (toolBtn.id === 'mediathekOpenBtn') return;
        if (toolBtn.closest('#logosSlideInsertButtons')) return;
        if (toolBtn.dataset.setRole) {
          addLogosPlaceholder(toolBtn.dataset.setRole);
          return;
        }
        if (toolBtn.dataset.tool) {
          addShape(toolBtn.dataset.tool);
          return;
        }
        if (toolBtn.dataset.preset) {
          addTextPreset(toolBtn.dataset.preset);
          return;
        }
      }

      const mediaBtn = e.target.closest('[data-media-action]');
      if (mediaBtn && ribbonEl.contains(mediaBtn)) {
        const action = mediaBtn.dataset.mediaAction;
        if (action === 'image' || action === 'audio' || action === 'video') pickObjectMedia(action);
        else if (action === 'mediathek') pickLibraryMedia();
        else if (action === 'fromurl') openInsertFromUrl();
        else if (action === 'qrcode') openInsertQrCode();
        else if (action === 'bible') openInsertBible();
        else if (action === 'insert_presentation') insertPresentationFile();
        return;
      }

      const bgTypeBtn = e.target.closest('.bg-type-btn[data-bgtype]');
      if (bgTypeBtn && ribbonEl.contains(bgTypeBtn)) {
        const type = bgTypeBtn.dataset.bgtype;
        if (type === 'gradient') {
          openSlideBgGradientModal();
          return;
        }
        setBgType(type);
        if (SF.canEdit && (type === 'image' || type === 'video')) {
          openSlideBgMediaModal(type);
        }
        return;
      }

      const cmdEl = e.target.closest('button[data-ribbon-command], a[data-ribbon-command], button[id], a[id]');
      if (!cmdEl || !ribbonEl.contains(cmdEl) || cmdEl.disabled || cmdEl.getAttribute('aria-disabled') === 'true' || cmdEl.classList.contains('is-master-disabled')) return;

      const cmdKey = cmdEl.dataset.ribbonCommand || ({
        undoBtn: 'undo',
        redoBtn: 'redo',
        pasteBtn: 'paste',
        dupObjBtn: 'duplicate',
        copyObjBtn: 'copy',
        cutObjBtn: 'cut',
        groupObjBtn: 'group',
        ungroupObjBtn: 'ungroup',
        slideGridViewBtn: 'slide_grid_view',
        addSlideBtnRibbon: 'add_slide',
        zoomInBtn: 'zoom_in',
        zoomOutBtn: 'zoom_out',
        zoomFitBtn: 'zoom_fit',
        masterSlideNavBtn: 'master_slide_nav',
        presentModeLink: 'present_mode',
        spellcheckBtn: 'spellcheck',
        applyTransitionSelectedBtn: 'apply_transition_selected',
        applyTransitionAllBtn: 'apply_transition_all',
        findReplaceBtn: 'find_replace',
        notesToPathBtn: 'notes_to_path',
      }[cmdEl.id] || '');

      switch (cmdKey) {
        case 'undo':
          undo();
          break;
        case 'delete_slides':
          deleteSlides(shortcutSlideIndices());
          break;
        case 'redo':
          redo();
          break;
        case 'paste':
          pasteClipboard();
          break;
        case 'duplicate':
          if (SF.selectedNode) duplicateNode(SF.selectedNode);
          break;
        case 'copy':
          copySelected();
          break;
        case 'cut':
          cutSelected();
          break;
        case 'group':
          groupSelectedNodes();
          break;
        case 'ungroup':
          ungroupSelected();
          break;
        case 'slide_grid_view':
          toggleSlideGridView();
          break;
        /* add_slide: kein Fall hier. Der Menüband-Knopf trägt data-ribbon-trigger="addSlideBtn"
           (config/ribbon_commands.php), ribbon.js klickt #addSlideBtn schon; ein zweiter Klick hier
           legte die Folie zweimal an bzw. löste «Bitte warten» aus (3.9.5). */
        case 'zoom_in':
          zoomBy(10);
          break;
        case 'zoom_out':
          zoomBy(-10);
          break;
        case 'zoom_fit':
          zoomFit();
          break;
        case 'master_slide_nav':
          handleMasterSlideNavClick(cmdEl, e);
          break;
        case 'present_mode':
          handlePresentModeLinkClick(cmdEl, e);
          break;
        case 'play_slide':
          openPlayOverlay();
          break;
        case 'export':
          e.preventDefault();
          openExportModal();
          break;
        case 'spellcheck':
          window.SlideForgeSpellcheck?.openPanel?.();
          break;
        case 'find_replace':
          openFindReplace();
          break;
        case 'notes_to_path':
          openNotesOutline();
          break;
        case 'format_painter':
          formatPinselKlick(e);
          break;
        case 'video_ausschnitt':
          videoAusschnittBefehl();
          break;
        case 'bild_aehnlich':
          aehnlichSuchen();
          break;
        case 'spiegeln_h':   // 4.20.0
          spiegelUmschalten('h');
          break;
        case 'spiegeln_v':
          spiegelUmschalten('v');
          break;
        case 'video_in':
          vzHier(vzBefehlZiel(), 'in');
          break;
        case 'video_out':
          vzHier(vzBefehlZiel(), 'out');
          break;
        case 'apply_transition_selected':
          applyTransitionSelectedFromRibbon();
          break;
        case 'apply_transition_all':
          applyTransitionAllFromRibbon();
          break;
        default:
          break;
      }
    });
  }

  // Export-Dialog (3.2.6 wiederhergestellt: 3.2.0 hatte ihn mit den Freigabe-Funktionen gelöscht, der Aufruf in der
  // Initialisierung blieb → ReferenceError, Editor ohne Folien)
  function openExportModal() {
    const modal = document.getElementById('exportModal');
    if (!modal) return;
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
  }

  function closeExportModal() {
    const modal = document.getElementById('exportModal');
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function initExportModal() {
    const modal = document.getElementById('exportModal');
    if (!modal) return;

    document.getElementById('exportModalClose')?.addEventListener('click', closeExportModal);
    document.getElementById('exportModalDone')?.addEventListener('click', closeExportModal);
    window.SFModalBackdrop?.bindDismiss(modal, closeExportModal);

    modal.querySelectorAll('[data-export-download]').forEach((link) => {
      link.addEventListener('click', async (e) => {
        e.preventDefault();
        const url = link.getAttribute('href');
        if (!url) return;
        if (SF.canEdit) {
          try {
            await saveCurrentSlide(true);
          } catch (err) {
            console.error(err);
          }
        }
        setSaveStatus(I.exportPreparing || 'Export wird vorbereitet…');
        if (window.CfStatus) CfStatus.show('info', I.exportPreparing || 'Export wird vorbereitet…');
        const busyTitle = I.exportPreparing || 'Export wird vorbereitet…';
        if (window.SFBusy) SFBusy.show(busyTitle);
        else if (window.HubPageBusy) HubPageBusy.show({ title: busyTitle, soft: true });
        try {
          const startRes = await fetch(url + (url.includes('?') ? '&' : '?') + 'async=1', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
          });
          const startJson = await startRes.json();
          if (!startJson.ok || !startJson.job_id) {
            throw new Error(startJson.error || I.exportFailed || 'Export fehlgeschlagen');
          }
          const jobId = startJson.job_id;
          for (;;) {
            const stRes = await fetch('export.php?action=status&job=' + encodeURIComponent(jobId), {
              credentials: 'same-origin',
            });
            const stJson = await stRes.json();
            if (!stJson.ok) throw new Error(stJson.error || I.exportFailed || 'Export fehlgeschlagen');
            const status = stJson.job && stJson.job.status;
            if (status === 'done') {
              if (window.SFBusy) SFBusy.hide();
              else if (window.HubPageBusy) HubPageBusy.hide();
              window.location.href = 'export.php?action=download&job=' + encodeURIComponent(jobId);
              setSaveStatus(I.exportStarted || 'Download gestartet');
              if (window.CfStatus) CfStatus.show('ok', I.exportStarted || 'Download gestartet');
              return;
            }
            if (status === 'failed') {
              throw new Error((stJson.job && stJson.job.error) || I.exportFailed || 'Export fehlgeschlagen');
            }
            await new Promise((r) => setTimeout(r, 700));
          }
        } catch (err) {
          if (window.SFBusy) SFBusy.hide();
          else if (window.HubPageBusy) HubPageBusy.hide();
          const msg = err?.message || I.exportFailed || 'Export fehlgeschlagen';
          setSaveStatus(msg);
          if (window.CfStatus) CfStatus.show('error', msg);
        }
      });
    });
  }


  async function handleMasterSlideNavClick(btn, e) {
    e.preventDefault();
    e.stopPropagation();
    const active = btn.classList.contains('active') || btn.getAttribute('aria-pressed') === 'true';
    let url;
    if (active) {
      const returnId = btn.dataset.returnId || '';
      if (!returnId) return;
      url = 'editor.php?id=' + encodeURIComponent(returnId) +
        '&slide=' + encodeURIComponent(btn.dataset.returnSlide || '0');
    } else {
      url = 'editor.php?id=' + encodeURIComponent(btn.dataset.setId || '') +
        '&return=' + encodeURIComponent(btn.dataset.presentationId || '') +
        '&return_slide=' + encodeURIComponent(String(SF.currentIndex));
    }
    if (SF.canEdit) {
      try {
        await saveCurrentSlide(true);
      } catch (err) {
        console.error(err);
      }
    }
    window.location.href = url;
  }

  function syncMasterSlidePresentCommands() {
    if (!SF.masterSlideEditing) return;
    const tip = window.SF_BOOTSTRAP?.ribbon?.meta?.masterSlideCommandsDisabled
      || SF.i18n?.masterSlideCommandsDisabled
      || 'Nicht verfügbar: Masterfolie wird bearbeitet';
    const ribbonEl = document.getElementById('editorRibbon');
    if (!ribbonEl) return;

    const commandIds = ['present_mode', 'export', 'preview_tab', 'preview_device', 'play_slide'];
    commandIds.forEach((cmdId) => {
      ribbonEl.querySelectorAll('[data-ribbon-command="' + cmdId + '"]').forEach((el) => {
        el.classList.add('is-master-disabled');
        el.setAttribute('aria-disabled', 'true');
        el.title = tip;
        if (el.matches('a')) {
          el.tabIndex = -1;
          el.removeAttribute('href');
        }
        if (el.matches('button') && !el.disabled) {
          el.addEventListener('click', (ev) => { ev.preventDefault(); ev.stopPropagation(); }, true);
        }
        const cell = el.closest('.ribbon-grid-cell');
        if (cell) cell.title = tip;
      });
    });

    const presentMode = document.getElementById('presentModeLink');
    if (presentMode) {
      presentMode.classList.add('is-master-disabled');
      presentMode.setAttribute('aria-disabled', 'true');
      presentMode.tabIndex = -1;
      presentMode.title = tip;
      presentMode.removeAttribute('href');
    }
  }

  async function handlePresentModeLinkClick(link, e) {
    updatePresentLinkOnSlideChange();
    if (!SF.spellConfig?.beforePresent || !window.SlideForgeSpellcheck?.ensureCleanBeforePresent) return;
    const href = link.href;
    if (!href) return;
    e.preventDefault();
    const allow = await window.SlideForgeSpellcheck.ensureCleanBeforePresent(href);
    if (allow) window.location.href = href;
  }

  function closeEditorSettingsMenu() {
    const wrap = document.querySelector('[data-settings-menu]');
    if (!wrap) return;
    wrap.querySelectorAll('[data-settings-panel]').forEach((p) => { p.hidden = true; });
    if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
      window.SFRibbon.resetFloatingSettingsPanels();
    }
  }

  function layoutPickerScale() {
    const listEl = document.getElementById('templatePickerList');
    const host = listEl?.closest('.props-templates-scroll') || listEl;
    const cellW = host ? Math.max(72, (host.clientWidth - 10) / 2) : 100;
    return cellW / SF.meta.width;
  }

  function updateTemplatesPickerLayout() {
    const scroll = document.querySelector('.props-templates-scroll');
    const listEl = document.getElementById('templatePickerList');
    if (!scroll || !listEl || !SF.templatesPanelOpen) {
      updatePropsSidebarOverflow();
      return;
    }
    const innerW = Math.max(160, scroll.clientWidth);
    const cellW = Math.max(72, (innerW - 10) / 2);
    scroll.style.minHeight = '';
    scroll.style.maxHeight = '';
    const scale = cellW / SF.meta.width;
    listEl.querySelectorAll('.layout-picker-thumb-scale').forEach((el) => {
      el.style.width = SF.meta.width + 'px';
      el.style.height = SF.meta.height + 'px';
      el.style.transform = 'scale(' + scale + ')';
    });
    updatePropsSidebarOverflow();
  }

  function layoutPickerThumbBlock(thumbHtml, thumbColor) {
    const scale = layoutPickerScale();
    return '<span class="layout-picker-thumb" style="--lp-color:' + escapeHtml(thumbColor || '#111') + '">' +
      '<span class="layout-picker-thumb-scale" style="width:' + SF.meta.width + 'px;height:' + SF.meta.height + 'px;transform:scale(' + scale + ');">' +
      (thumbHtml || '') + '</span></span>';
  }

  async function loadTemplatePickerPanel() {
    const listEl = document.getElementById('templatePickerList');
    if (!listEl) return;
    const setId = SF.meta.layout_set_id;
    if (!setId) {
      listEl.innerHTML = '<p class="props-video-note">' + escapeHtml(SF.i18n.empty) + '</p>';
      return;
    }
    listEl.innerHTML = '<p class="props-video-note">' + escapeHtml(SF.i18n.loading) + '</p>';
    try {
      const res = await fetch(
        'api.php?action=list_layout_set_layouts&id=' + encodeURIComponent(SF.id) +
        '&layout_set_id=' + encodeURIComponent(setId)
      ).then((r) => r.json());
      if (!res.ok) throw new Error(res.error || 'Fehler');
      if (res.missing) {
        listEl.innerHTML = '<p class="props-video-note">' + escapeHtml(SF.i18n.layoutSetMissing || SF.i18n.empty) + '</p>';
        return;
      }
      renderLayoutPickerInSettings(res.layouts || [], setId);
    } catch (e) {
      listEl.innerHTML = '<p class="props-video-note" style="color:var(--danger);">' + escapeHtml(SF.i18n.error) + '</p>';
    }
  }

  function renderLayoutPickerInSettings(layouts, setId) {
    const listEl = document.getElementById('templatePickerList');
    if (!listEl) return;
    if (!layouts.length) {
      listEl.innerHTML = '<p class="props-video-note">' + escapeHtml(SF.i18n.empty) + '</p>';
      return;
    }
    const currentSlide = SF.slides[SF.currentIndex] || {};
    listEl.innerHTML = layouts.map((l) => {
      const selected = l.layoutKey === currentSlide.layoutKey
        && (!currentSlide.layoutSetSlideId || l.slideId === currentSlide.layoutSetSlideId);
      return '<button type="button" class="layout-picker-item' + (selected ? ' selected' : '') + '" role="option"' +
        ' data-layout-key="' + escapeHtml(l.layoutKey) + '" data-layout-slide-id="' + escapeHtml(l.slideId || '') + '">' +
        '<span class="layout-picker-label">' + escapeHtml(l.title || l.layoutKey) + '</span>' +
        layoutPickerThumbBlock(l.thumbHtml, l.thumbColor) +
        '</button>';
    }).join('');
    listEl.querySelectorAll('.layout-picker-item').forEach((btn) => {
      btn.addEventListener('click', () => {
        applyLayoutFromSet(setId, btn.dataset.layoutKey, btn.getAttribute('data-layout-slide-id') || '');
      });
    });
    syncTemplatePickerSelection();
    requestAnimationFrame(() => {
      updateTemplatesPickerLayout();
      updatePropsSidebarOverflow();
    });
  }

  function syncTemplatePickerSelection() {
    const listEl = document.getElementById('templatePickerList');
    if (!listEl) return;
    const currentSlide = SF.slides[SF.currentIndex] || {};
    listEl.querySelectorAll('.layout-picker-item').forEach((btn) => {
      const selected = btn.dataset.layoutKey === currentSlide.layoutKey
        && (!currentSlide.layoutSetSlideId || btn.getAttribute('data-layout-slide-id') === currentSlide.layoutSetSlideId);
      btn.classList.toggle('selected', !!selected);
    });
  }

  function renderSlideTemplatePickerInSettings(mine, shared) {
    const listEl = document.getElementById('templatePickerList');
    if (!listEl) return;
    if (!mine.length && !shared.length) {
      listEl.innerHTML = '<p class="props-video-note">' + escapeHtml(SF.i18n.empty) + '</p>';
      return;
    }
    const renderGroup = (title, items) => {
      if (!items.length) return '';
      return '<div class="layout-picker-group-title">' + escapeHtml(title) + '</div>' +
        items.map((t) =>
          '<button type="button" class="layout-picker-item" role="option" data-template-id="' + escapeHtml(t.id) + '">' +
            '<span class="layout-picker-label">' + escapeHtml(t.title) + '</span>' +
            layoutPickerThumbBlock(t.thumbHtml, t.thumbColor) +
          '</button>'
        ).join('');
    };
    listEl.innerHTML = renderGroup(SF.i18n.own, mine) + renderGroup(SF.i18n.shared, shared);
    listEl.querySelectorAll('[data-template-id]').forEach((btn) => {
      btn.addEventListener('click', () => applySlideTemplate(btn.dataset.templateId));
    });
  }

  function renderLayoutSetPicker(layouts, setId) {
    const listEl = document.getElementById('templateList');
    if (!layouts.length) {
      listEl.innerHTML = '<p style="color:var(--text-muted); font-size:0.85rem;">' + SF.i18n.empty + '</p>';
      return;
    }
    listEl.innerHTML = layouts.map(l =>
      '<div class="template-pick-row" data-layout-key="' + escapeHtml(l.layoutKey) + '" data-layout-slide-id="' + escapeHtml(l.slideId || '') + '">' +
        '<span>' + escapeHtml(l.title || l.layoutKey) + '</span>' +
        '<button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" data-apply-layout="' + escapeHtml(l.layoutKey) + '" data-layout-slide-id="' + escapeHtml(l.slideId || '') + '">' + SF.i18n.apply + '</button>' +
      '</div>'
    ).join('');
    listEl.querySelectorAll('[data-apply-layout]').forEach(btn => {
      btn.addEventListener('click', () => {
        const slideId = btn.getAttribute('data-layout-slide-id') || '';
        applyLayoutFromSet(setId, btn.dataset.applyLayout, slideId);
      });
    });
  }

  function applyLayoutFromSet(setId, layoutKey, layoutSlideId) {
    return deckUi('apply_layout_from_set', () => applyLayoutFromSetNow(setId, layoutKey, layoutSlideId));
  }

  async function applyLayoutFromSetNow(setId, layoutKey, layoutSlideId) {
    setSaveStatus('Wende Layout an…');
    try {
      pushHistory();
      const payload = { index: SF.currentIndex, layout_set_id: setId, layout_key: layoutKey };
      /* In der Rasteransicht gilt die Mehrfachauswahl: Die Vorlage wird allen
         gewählten Folien zugewiesen, nicht nur der aktuellen. */
      if (SF.editorViewMode === 'grid' && gridSelectedIndices.size > 0) {
        payload.indices = [...gridSelectedIndices];
      }
      if (layoutSlideId) payload.layout_slide_id = layoutSlideId;
      await api('apply_layout_from_set', payload);
      const res = await apiGet('get_slides');
      SF.slides = res.slides;
      loadSlideIntoStage(SF.currentIndex, true);
      pushHistory();
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      closeEditorSettingsMenu();
      if (SF.templatesPanelOpen) renderTemplatesPanel();
      setSaveStatus('Gespeichert');
      mitlaufMelden(true);
    } catch (e) {
      setSaveStatus('Fehler beim Anwenden', true);
      console.error(e);
    }
  }

  function renderTemplatePicker(mine, shared) {
    const listEl = document.getElementById('templateList');
    if (!mine.length && !shared.length) {
      listEl.innerHTML = '<p style="color:var(--text-muted); font-size:0.85rem;">' + SF.i18n.empty + '</p>';
      return;
    }
    const renderGroup = (title, items) => {
      if (!items.length) return '';
      return '<div class="options-subtitle" style="margin-top:14px;">' + title + '</div>' +
        items.map(t =>
          '<div class="template-pick-row" data-template-id="' + t.id + '">' +
            '<span>' + escapeHtml(t.title) + '</span>' +
            '<button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" data-apply-template="' + t.id + '">' + SF.i18n.apply + '</button>' +
          '</div>'
        ).join('');
    };
    listEl.innerHTML = renderGroup(SF.i18n.own, mine) + renderGroup(SF.i18n.shared, shared);
    listEl.querySelectorAll('[data-apply-template]').forEach(btn => {
      btn.addEventListener('click', () => applySlideTemplate(btn.dataset.applyTemplate));
    });
  }

  function applySlideTemplate(templateId) {
    return deckUi('apply_slide_template', () => applySlideTemplateNow(templateId));
  }

  async function applySlideTemplateNow(templateId) {
    setSaveStatus('Wende Vorlage an…');
    try {
      pushHistory();
      const payload = { index: SF.currentIndex, template_id: templateId };
      /* In der Rasteransicht gilt die Mehrfachauswahl, wie bei applyLayoutFromSet. */
      if (SF.editorViewMode === 'grid' && gridSelectedIndices.size > 0) {
        payload.indices = [...gridSelectedIndices];
      }
      const ids = slideIdsAt(payload.indices || [SF.currentIndex]);
      await deckInhalt(ids, async () => {
        await api('apply_slide_template', payload);
        const res = await apiGet('get_slides');
        SF.slides = res.slides;
      });
      loadSlideIntoStage(SF.currentIndex, true);
      pushHistory();
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      closeEditorSettingsMenu();
      if (SF.templatesPanelOpen) renderTemplatesPanel();
      setSaveStatus('Gespeichert');
      mitlaufMelden(true);
    } catch (e) {
      setSaveStatus('Fehler beim Anwenden', true);
      console.error(e);
    }
  }

  // ---------- Bootstrapping ----------
  // Nur die Schriften laden, die die Folien brauchen (3.9.10): mit ~1000 Hub-Schriften wäre «alle laden» tausende Downloads.
  function usedFontFamilies(slides) {
    const set = new Set(['Open Sans']);
    const walk = (v, depth) => {
      if (!v || typeof v !== 'object' || depth > 12) return;
      if (Array.isArray(v)) { v.forEach((x) => walk(x, depth + 1)); return; }
      Object.keys(v).forEach((k) => {
        if (k === 'fontFamily' && typeof v[k] === 'string' && v[k].trim()) set.add(v[k].trim());
        else walk(v[k], depth + 1);
      });
    };
    walk(slides, 0);
    return Array.from(set).slice(0, 60);
  }

  function loadFontFamily(f, weights) {
    if (!document.fonts || !document.fonts.load || !f) return Promise.resolve();
    const fam = String(f).replace(/["\\]/g, '');
    return Promise.all((weights || ['400', '700']).map((w) => document.fonts.load(w + ' 32px "' + fam + '"').catch(() => {})))
      .then(() => { sfFontEpoch++; });   // SfRichText misst danach neu
  }

  /* ---------- SfRichText: Textobjekt mit sichtbarer Formatierung (Texteditor T2, 3.12.33) ----------
     Unterklasse von Konva.Text: alle Getter/Setter (text(), fontSize(), fill(), fontStyle(),
     textDecoration(), align(), lineHeight(), letterSpacing(), fontFamily(), fontVariant(), width())
     bleiben dieselben, und text() liefert weiter die Auszeichnung. Nur das Zeichnen und die Höhe
     kommen von hier: SfMarkup.parse() (gleiche Regeln wie Markdown.php) → Läufe → Zeilen nach
     Breite. Nachbau der CSS-Darstellung im SlideRenderer (white-space:pre-wrap, line-height ohne
     Einheit, Überschriften 1.6em…0.9em fett, Listen mit 1.1em Einzug und immer linksbündig,
     Leerzeilen ohne eigene Höhe wie in Markdown::render). Trefferfläche = Rechteck des Objekts
     (Konva.Text._hitFunc mit width() × height()). Ohne SfMarkup fällt alles auf Konva.Text zurück. */
  let sfFontEpoch = 0;
  let sfMeasureCtx = null;
  if (document.fonts && document.fonts.addEventListener) {
    document.fonts.addEventListener('loadingdone', () => { sfFontEpoch++; if (SF.layer) SF.layer.batchDraw(); });
  }
  function sfRichMeasureCtx() {
    if (!sfMeasureCtx) sfMeasureCtx = document.createElement('canvas').getContext('2d');
    return sfMeasureCtx;
  }
  function sfRichFamily(f) {
    return '"' + String(f || 'Open Sans').replace(/["\\]/g, '') + '", sans-serif';
  }
  function sfRichFont(st, px, familyCss) {
    return (st.italic ? 'italic ' : '') + (st.sc ? 'small-caps ' : '') + (st.bold ? 'bold ' : '') + px + 'px ' + familyCss;
  }

  /** Blöcke des Texts; Leerzeilen zwischen Text bleiben als leere Zeile (4.28.5, wie Markdown::render), am Anfang und Ende weg.
   *  Dynamisches Textfeld (4.17.0): Marken je Lauf durch den Wert ersetzt (SfDynText.vorschau). */
  function sfRichBlocks(node) {
    const alle = window.SfMarkup.parse(node.text() || '');
    let a = 0, e = alle.length;
    while (a < e && alle[a].type === 'blank') a++;
    while (e > a && alle[e - 1].type === 'blank') e--;
    const blocks = alle.slice(a, e);
    if (node.getAttr('dyn') && window.SfDynText) {
      blocks.forEach((b) => b.runs.forEach((r) => { r.text = window.SfDynText.vorschau(r.text, node.id ? node.id() : ''); }));
    }
    return blocks;
  }

  function sfRichLayout(node) {
    const ctx = sfRichMeasureCtx();
    const hasLs = 'letterSpacing' in ctx;
    const F = node.fontSize() || 32;
    const LH = node.lineHeight() || 1.2;
    const Wvoll = Math.max(1, node.width() || 1);
    /* Spalten (4.50.0): Text fliesst von Spalte zu Spalte, wenn die Spalte voll ist; Abstand in em der Schriftgrösse. */
    const cols = nodeTextCols(node);
    const gap = cols > 1 ? nodeTextColGap(node) * F : 0;
    const W = cols > 1 ? Math.max(1, (Wvoll - gap * (cols - 1)) / cols) : Wvoll;
    const ls = node.letterSpacing() || 0;
    const baseStyle = String(node.fontStyle() || 'normal');
    const baseBold = /bold|[6-9]00/.test(baseStyle);
    const baseItalic = /italic/.test(baseStyle);
    const baseSc = node.fontVariant() === 'small-caps' || !!node.getAttr('smallCaps');
    const baseUpper = !!node.getAttr('uppercase');
    const family = sfRichFamily(node.fontFamily());
    const align = node.align() || 'left';
    const bulletCh = String(node.getAttr('bulletChar') || '•');
    const mCache = {};
    function metrics(font, px) {
      if (mCache[font]) return mCache[font];
      ctx.font = font;
      const m = ctx.measureText('Hg');
      const asc = (typeof m.fontBoundingBoxAscent === 'number') ? m.fontBoundingBoxAscent : px * 0.9;
      const desc = (typeof m.fontBoundingBoxDescent === 'number') ? m.fontBoundingBoxDescent : px * 0.25;
      return (mCache[font] = { asc: asc, desc: desc });
    }
    function measure(font, txt) {
      ctx.font = font;
      if (hasLs) ctx.letterSpacing = '0px';
      return ctx.measureText(txt).width + ls * Array.from(txt).length;
    }

    const blocks = sfRichBlocks(node);
    const lines = [];
    let y = 0;
    blocks.forEach((b) => {
      const isH = b.type === 'h';
      const isLi = b.type === 'li';
      const blockPx = F * (isH ? b.scale : 1);
      const indent = isLi ? 1.1 * F : 0;
      const avail = Math.max(1, W - indent);
      const lineAlign = isLi ? 'left' : align;
      const strutFont = sfRichFont({ bold: baseBold || isH, italic: baseItalic, sc: baseSc }, blockPx, family);
      const strutM = metrics(strutFont, blockPx);

      const pieces = [];
      b.runs.forEach((r) => {
        const st = { bold: baseBold || isH || r.b, italic: baseItalic || r.i, sc: baseSc || r.sc };
        const px = r.size || blockPx;
        const font = sfRichFont(st, px, r.code ? 'monospace' : family);
        const m = metrics(font, px);
        const txt = (baseUpper || r.upper) ? r.text.toUpperCase() : r.text;
        const pad = r.code ? 5 : (r.mark ? 2 : 0);
        const parts = txt.split(/(\s+)/).filter((s) => s !== '');
        parts.forEach((t, idx) => {
          const padL = idx === 0 ? pad : 0;
          const padR = idx === parts.length - 1 ? pad : 0;
          pieces.push({ text: t, space: /^\s+$/.test(t), font: font, px: px, run: r, m: m,
            padL: padL, w: measure(font, t) + padL + padR });
        });
      });

      // Umbruch nur an Leerraum (wie pre-wrap); Leerraum vor dem Umbruch hängt an der alten Zeile.
      const bl = [{ items: [], w: 0 }];
      let i = 0;
      while (i < pieces.length) {
        let ln = bl[bl.length - 1];
        if (pieces[i].space) { ln.items.push(pieces[i]); ln.w += pieces[i].w; i++; continue; }
        let j = i, ww = 0;
        while (j < pieces.length && !pieces[j].space) { ww += pieces[j].w; j++; }
        if (ln.items.some((p) => !p.space) && ln.w + ww > avail + 0.01) {
          ln = { items: [], w: 0 };
          bl.push(ln);
        }
        for (let k = i; k < j; k++) { ln.items.push(pieces[k]); ln.w += pieces[k].w; }
        i = j;
      }

      bl.forEach((ln, idx) => {
        let above = 0, below = 0;
        const consider = (m, px) => {
          const hl = (LH * px - (m.asc + m.desc)) / 2;
          above = Math.max(above, m.asc + hl);
          below = Math.max(below, m.desc + hl);
        };
        consider(strutM, blockPx);
        ln.items.forEach((p) => consider(p.m, p.px));
        let last = ln.items.length - 1;
        let tw = ln.w;
        while (last >= 0 && ln.items[last].space) { tw -= ln.items[last].w; last--; }
        const x0 = indent + (lineAlign === 'center' ? (avail - tw) / 2 : (lineAlign === 'right' ? (avail - tw) : 0));
        lines.push({
          y: y, h: above + below, baseline: y + above, x0: x0, items: ln.items, lastContent: last,
          color: b.color || null,
          bullet: (isLi && idx === 0 && bulletCh !== 'none') ? { font: strutFont, ch: bulletCh, x: indent - measure(strutFont, bulletCh) - 0.35 * F } : null,
        });
        y += above + below;
      });
    });
    if (cols > 1 && lines.length) {
      /* Spaltenhöhe: feste Objekthöhe, sonst gleichmässig verteilt (Gesamthöhe / Spalten + eine Zeile Spielraum). */
      const ah = node.attrs.height;
      const fest = ah !== undefined && ah !== 'auto' && Number.isFinite(Number(ah));
      const maxH = lines.reduce((m, l) => Math.max(m, l.h), 0);
      const H = fest ? Number(ah) : y / cols + maxH;
      let col = 0, colTop = lines[0].y, unten = 0;
      lines.forEach((l, i) => {
        if (col < cols - 1 && l.y - colTop + l.h > H + 0.01 && l.y > colTop) { col++; colTop = l.y; }
        l.x0 += col * (W + gap);
        l.y -= colTop;
        l.baseline -= colTop;
        unten = Math.max(unten, l.y + l.h);
      });
      return { lines: lines, height: unten };
    }
    return { lines: lines, height: lines.length ? y : F * LH };
  }

  /* Zeilen zeichnen. modus.schatten: nur Glyphen, Aufzählungspunkte und Linien (wie CSS text-shadow), ohne Marker-/Code-Flächen;
     sonst Hauptebene mit Füllung und Kontur nach dem Schrift-Stil (4.8.0). */
  function sfRichLines(node, ctx, modus) {
    const L = node._sfGetLayout();
    const fill = node.fill() || '#000000';
    const deco = String(node.textDecoration() || '');
    const baseU = /underline/.test(deco);
    const baseS = /line-through/.test(deco);
    const ls = node.letterSpacing() || 0;
    const haupt = modus.haupt || { fuellen: true, kontur: null, konturZuerst: false };
    const F = node.fontSize() || 32;
    const hasLs = 'letterSpacing' in ctx;
    if (haupt.kontur) { ctx.lineWidth = haupt.kontur.breite * F; ctx.lineJoin = 'round'; }
    const glyphe = (txt, x, y, color) => {
      if (modus.schatten) { ctx.fillStyle = '#000000'; ctx.fillText(txt, x, y); return; }
      const strich = haupt.kontur ? (haupt.kontur.farbe || color) : null;
      if (strich && haupt.konturZuerst) { ctx.strokeStyle = strich; ctx.strokeText(txt, x, y); }
      if (haupt.fuellen) { ctx.fillStyle = color; ctx.fillText(txt, x, y); }
      if (strich && !haupt.konturZuerst) { ctx.strokeStyle = strich; ctx.strokeText(txt, x, y); }
    };
    L.lines.forEach((line) => {
      if (line.bullet) {
        ctx.font = line.bullet.font;
        if (hasLs) ctx.letterSpacing = '0px';
        glyphe(line.bullet.ch || '•', line.bullet.x, line.baseline, line.color || fill);
      }
      if (hasLs) ctx.letterSpacing = ls + 'px';
      let x = line.x0;
      line.items.forEach((p, idx) => {
        const r = p.run;
        const top = line.baseline - p.m.asc;
        const h = p.m.asc + p.m.desc;
        if (!modus.schatten) {
          if (r.mark) { ctx.fillStyle = r.mark; ctx.fillRect(x, top, p.w, h); }
          if (r.code) { ctx.fillStyle = 'rgba(127,127,127,0.25)'; ctx.fillRect(x, top, p.w, h); }
        }
        const color = r.color || line.color || fill;
        ctx.font = p.font;
        if (!p.space) glyphe(p.text, x + p.padL, line.baseline, color);
        if (idx <= line.lastContent) {
          ctx.fillStyle = modus.schatten ? '#000000' : color;
          const th = Math.max(1, p.px / 16);
          if (r.u || r.href || baseU) ctx.fillRect(x, line.baseline + p.px * 0.1, p.w, th);
          if (r.s || baseS) ctx.fillRect(x, line.baseline - p.px * 0.28, p.w, th);
        }
        x += p.w;
      });
    });
  }

  /** Klartext für Text in Kurve: Auszeichnung weg, Zeilen mit Leerschlag verbunden (gleich wie SlideRenderer::textKurveText). */
  function sfKurveText(node) {
    const blocks = sfRichBlocks(node);
    const t = blocks.map((b) => b.runs.map((r) => r.text).join('').trim()).filter((s) => s !== '').join(' ');
    return node.getAttr('uppercase') ? t.toUpperCase() : t;
  }

  /* Text in Kurve (4.8.0): Zeichen einzeln auf dem Bogen von textKurve, mittig, nur die Grundschrift des Objekts
     (wie das SVG mit textPath im SlideRenderer; Zeichen über die Bogenenden hinaus entfallen dort wie hier). */
  function sfKurveDraw(node, ctx, modus, form) {
    const F = node.fontSize() || 32;
    const baseStyle = String(node.fontStyle() || 'normal');
    const font = sfRichFont({ bold: /bold|[6-9]00/.test(baseStyle), italic: /italic/.test(baseStyle),
      sc: node.fontVariant() === 'small-caps' || !!node.getAttr('smallCaps') }, F, sfRichFamily(node.fontFamily()));
    const K = textKurve(Math.max(1, node.width() || 1), F, node.lineHeight() || 1.2, form.kruemmung);
    const ls = node.letterSpacing() || 0;
    const haupt = modus.haupt || { fuellen: true, kontur: null, konturZuerst: false };
    const color = node.fill() || '#000000';
    ctx.font = font;
    ctx.textBaseline = 'alphabetic';
    if ('letterSpacing' in ctx) ctx.letterSpacing = '0px';
    if (haupt.kontur) { ctx.lineWidth = haupt.kontur.breite * F; ctx.lineJoin = 'round'; }
    const zeichen = Array.from(sfKurveText(node));
    const breiten = zeichen.map((c) => ctx.measureText(c).width + ls);
    let s = -breiten.reduce((a, b) => a + b, 0) / 2;
    zeichen.forEach((c, i) => {
      const cw = breiten[i];
      const mitte = s + cw / 2;
      s += cw;
      if (Math.abs(mitte) > K.w / 2 + 0.01 || /^\s$/.test(c)) return;
      let x, y, rot = 0;
      if (K.gerade) { x = K.w / 2 + mitte; y = K.yb; } else {
        const th = mitte / K.R;
        x = K.cx + K.R * Math.sin(th);
        y = K.oben ? K.cy - K.R * Math.cos(th) : K.cy + K.R * Math.cos(th);
        rot = K.oben ? th : -th;
      }
      ctx.save();
      ctx.translate(x, y);
      if (rot) ctx.rotate(rot);
      const gx = -cw / 2;
      if (modus.schatten) { ctx.fillStyle = '#000000'; ctx.fillText(c, gx, 0); } else {
        const strich = haupt.kontur ? (haupt.kontur.farbe || color) : null;
        if (strich && haupt.konturZuerst) { ctx.strokeStyle = strich; ctx.strokeText(c, gx, 0); }
        if (haupt.fuellen) { ctx.fillStyle = color; ctx.fillText(c, gx, 0); }
        if (strich && !haupt.konturZuerst) { ctx.strokeStyle = strich; ctx.strokeText(c, gx, 0); }
      }
      ctx.restore();
    });
  }

  /* Rechteck mit runden Ecken als Pfad (Radius wie CSS auf die halbe Seite begrenzt). */
  function sfRundRechteck(ctx, x, y, w, h, r) {
    const rr = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + rr, y);
    ctx.arcTo(x + w, y, x + w, y + h, rr);
    ctx.arcTo(x + w, y + h, x, y + h, rr);
    ctx.arcTo(x, y + h, x, y, rr);
    ctx.arcTo(x, y, x + w, y, rr);
    ctx.closePath();
  }

  /**
   * Textobjekt zeichnen (T2 3.12.33, Schrift-Stile 4.8.0): Fläche, dann die Schatten-Ebenen von hinten nach vorne, dann der Text.
   * Schatten wie CSS text-shadow: nur der Schatten wird gemalt — der Text dazu liegt weit ausserhalb, der Canvas-Schatten
   * (Versatz in Gerätepixeln, unabhängig von Drehung/Zoom) holt ihn an die Stelle; Versatz und Unschärfe werden deshalb über
   * die aktuelle Matrix umgerechnet.
   */
  function sfRichDraw(node, context) {
    const ctx = context._context || context;
    const F = node.fontSize() || 32;
    const ebenen = textStilEbenen(nodeTextStil(node), node.fill());
    const form = nodeTextForm(node);
    const zeichnen = (modus) => (form ? sfKurveDraw(node, ctx, modus, form) : sfRichLines(node, ctx, modus));
    ctx.save();
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'left';
    if (ebenen.flaeche) {
      const fl = ebenen.flaeche;
      const p = fl.abstand * F;
      sfRundRechteck(ctx, -p, -p, (node.width() || 0) + 2 * p, (node.height() || 0) + 2 * p, fl.rundung * F);
      ctx.fillStyle = fl.farbe;
      ctx.fill();
    }
    if (ebenen.schatten.length && typeof ctx.getTransform === 'function') {
      const T = ctx.getTransform();
      const det = T.a * T.d - T.b * T.c;
      if (Math.abs(det) > 1e-9) {
        const WEIT = 30000;
        const ux = -T.d * WEIT / det, uy = T.b * WEIT / det;
        const mass = Math.sqrt(Math.abs(det));
        ebenen.schatten.forEach((s) => {
          ctx.save();
          ctx.shadowColor = s.farbe;
          ctx.shadowBlur = s.blur * F * mass;
          ctx.shadowOffsetX = WEIT;
          ctx.shadowOffsetY = 0;
          ctx.translate(s.dx * F + ux, s.dy * F + uy);
          zeichnen({ schatten: true });
          ctx.restore();
        });
      }
    }
    zeichnen({ haupt: ebenen.haupt });
    ctx.restore();
  }

  const SfRichText = (window.Konva && Konva.Text && window.SfMarkup) ? class extends Konva.Text {
    constructor(config) {
      super(config);
      this.on('uppercaseChange smallCapsChange textFormChange textStilChange', () => {
        this._sfLayout = null;
        const layer = this.getLayer();
        if (layer) layer.batchDraw();
      });
    }
    _setTextData() {
      super._setTextData();
      this._sfLayout = null;
    }
    _sfGetLayout() {
      const dynStand = this.getAttr('dyn') && window.SfDynText ? window.SfDynText.stand(this.text(), this.id ? this.id() : '') : '';
      if (!this._sfLayout || this._sfLayoutEpoch !== sfFontEpoch || this._sfDynStand !== dynStand) {
        this._sfLayout = sfRichLayout(this);
        this._sfLayoutEpoch = sfFontEpoch;
        this._sfDynStand = dynStand;
      }
      return this._sfLayout;
    }
    getHeight() {
      const h = this.attrs.height;
      if (h === undefined || h === 'auto') {
        const form = nodeTextForm(this);
        if (form) return textKurve(Math.max(1, this.width() || 1), this.fontSize() || 32, this.lineHeight() || 1.2, form.kruemmung).hoehe;
        return this._sfGetLayout().height;
      }
      return h;
    }
    _sceneFunc(context) {
      sfRichDraw(this, context);
    }
  } : null;

  async function ensureFontsLoaded(slides) {
    if (!document.fonts || !document.fonts.load) return;
    try { await Promise.all(usedFontFamilies(slides).map((f) => loadFontFamily(f))); } catch (e) { /* ignore */ }
    try { await document.fonts.ready; } catch (e) { /* ignore */ }
  }

  // Fehlt eine Schrift (nicht hochgeladen/nicht geladen), soll die Bühne wie die Präsentation (SlideRenderer: «font-family:X,sans-serif»)
  // auf die serifenlose Ersatzschrift fallen, nicht auf die Serif-Vorgabe des Canvas. Der gespeicherte Familienname bleibt unverändert.
  function addCanvasFontFallback() {
    const proto = window.Konva && Konva.Text && Konva.Text.prototype;
    if (!proto || typeof proto._getContextFont !== 'function' || proto._sfSansFallback) return;
    const orig = proto._getContextFont;
    proto._getContextFont = function () {
      const f = orig.call(this);
      return /(?:^|[\s,])(?:sans-serif|serif|monospace)\s*$/.test(f) ? f : f + ', sans-serif';
    };
    proto._sfSansFallback = true;
  }

  async function init() {
    addCanvasFontFallback();
    try {
      const res = await apiGet('get_slides');
      SF.slides = res.slides;
    } catch (e) {
      setSaveStatus('Fehler beim Laden', true);
      console.error(e);
      return;
    }
    await ensureFontsLoaded(SF.slides);
    renderTextTemplateButtons();
    if (SF.templateMode && !SF.layoutSetMode) {
      SF.currentIndex = 0;
    } else {
      SF.currentIndex = SF.templateMode
        ? 0
        : Math.min(initialSlideIndexFromUrl(), Math.max(0, SF.slides.length - 1));
      await loadLayoutSetTitles();
      await renderSlideFilmstrip();
    }
    buildStage();
    initTransitionPicker();
    loadSlideIntoStage(SF.currentIndex);
    renderTemplatesPanel();
    if (!SF.templateMode || SF.layoutSetMode) {
      updateFilmstripActive();
      const filmstrip = document.getElementById('slideFilmstrip');
      const activeItem = filmstrip?.querySelector('.filmstrip-item.active');
      if (activeItem) activeItem.scrollIntoView({ block: 'nearest' });
    }
    initCtrlWheelZoom();
    bindGlobalUI();
    initRibbonEditorHooks();
    initRibbonObjectColor();
    initRibbonObjectDelete();
    initSpellcheckPanel();
    initMediaSearchButtons();
    bindNotesResize();
    bindEditorSplit();
    initMediaLibraryPanel();
    initSideTabs();
    initMediaSidebarPanel();
    initPropsSidebarLayoutObserver();
    initElementsPanel();
    updatePresentLinkOnSlideChange();
    window.addEventListener('resize', resizeStageToFit);
    window.addEventListener('resize', updateTemplatesPickerLayout);
    window.addEventListener('resize', () => {
      if (SF.editorViewMode === 'grid') renderSlideGrid();
    });
    const canvasScrollEl = document.querySelector('.canvas-scroll');
    if (canvasScrollEl && window.ResizeObserver) {
      let resizeRaf = null;
      new ResizeObserver(() => {
        cancelAnimationFrame(resizeRaf);
        resizeRaf = requestAnimationFrame(resizeStageToFit);
      }).observe(canvasScrollEl);
    }
    /* 4.64.3: gemerkte Ansicht (Rasteransicht) erst wiederherstellen, wenn Folien und Bühne stehen (vorher lief es vor init()) */
    if (boot.editorUi && boot.editorUi.viewMode === 'grid' && SF.canEdit && SF.editorViewMode !== 'grid') setEditorViewMode('grid');
  }

  // ---------- Stage / Canvas ----------
  function buildStage() {
    const container = document.getElementById('stageContainer');
    SF.stage = new Konva.Stage({
      container: 'stageContainer',
      width: SF.meta.width,
      height: SF.meta.height,
    });
    SF.layer = new Konva.Layer();
    SF.stage.add(SF.layer);

    SF.bgRect = new Konva.Rect({
      x: 0, y: 0, width: SF.meta.width, height: SF.meta.height,
      fill: '#111111', listening: false,
    });
    SF.layer.add(SF.bgRect);

    if (SF.canEdit) {
      /* 4.17.3 (Urs 29.11.: Rahmen mit breitem Rand «kann ich mit der Maus beinahe nicht positionieren. Seitenverhältnisse
         ändern falsch»): Rahmen und Griffe auf der Objektkante, ohne die Kontur (`ignoreStroke`). Sonst rechnete der Transformer
         mit Breite + Kontur und der Rahmen sass bei 30 px Kontur 15 px ausserhalb. */
      SF.transformer = new Konva.Transformer({
        ignoreStroke: true,
        rotateAnchorOffset: 24,
        anchorSize: 9,
        borderStroke: '#3a6c8d',
        anchorStroke: '#3a6c8d',
        anchorFill: '#ffffff',
        boundBoxFunc: (_oldBox, newBox) => {
          newBox.width = Math.max(5, newBox.width);
          newBox.height = Math.max(5, newBox.height);
          return newBox;
        },
      });
      SF.transformer.on('transformstart', () => {
        SF.transformSnapStart = null;
      });
      SF.transformer.on('transform', () => {
        snapDuringTransform();
        /* 4.17.3: Grösse laufend einbacken (scale → Breite/Höhe), damit die Kontur beim Ziehen ihre Breite behält und nach dem
           Loslassen nicht springt — auch gedreht und bei Mehrfachauswahl (dort rastet snapDuringTransform nicht ein). */
        let geaendert = false;
        (SF.transformer.nodes() || []).forEach((n) => { if (skalaEinbacken(n)) geaendert = true; });
        if (geaendert) { SF.transformer.forceUpdate(); refreshCanvas(); }
      });
      SF.transformer.on('transformend', () => {
        clearSnapGuides();
        SF.transformSnapStart = null;
      });
      SF.layer.add(SF.transformer);

      initMarqueeSelection();
      /* Ausschnitt des Hintergrunds: Doppelklick auf eine leere Stelle der Folie startet das Verschieben auf der Bühne. */
      SF.stage.on('dblclick dbltap', (e) => {
        if (e.target === SF.stage || e.target === SF.bgRect) hgModusStarten();
      });
    }

    resizeStageToFit();
  }

  function initMarqueeSelection() {
    let selectStart = null;
    let selectRect = null;
    let isMarquee = false;

    SF.stage.on('mousedown touchstart', (e) => {
      if (e.target !== SF.stage && e.target !== SF.bgRect) return;
      const pos = SF.stage.getRelativePointerPosition();
      if (!pos) return;
      selectStart = { x: pos.x, y: pos.y };
      isMarquee = false;
    });

    SF.stage.on('mousemove touchmove', () => {
      if (!selectStart) return;
      const pos = SF.stage.getRelativePointerPosition();
      if (!pos) return;
      const dx = pos.x - selectStart.x;
      const dy = pos.y - selectStart.y;
      if (!isMarquee && Math.hypot(dx, dy) < 4) return;
      isMarquee = true;
      if (!selectRect) {
        selectRect = new Konva.Rect({
          fill: 'rgba(58,108,141,0.12)',
          stroke: '#3a6c8d',
          strokeWidth: 1,
          dash: [4, 4],
          listening: false,
          name: 'sf-guide',
        });
        SF.layer.add(selectRect);
      }
      selectRect.setAttrs({
        x: Math.min(selectStart.x, pos.x),
        y: Math.min(selectStart.y, pos.y),
        width: Math.abs(dx),
        height: Math.abs(dy),
      });
      if (SF.transformer) SF.transformer.moveToTop();
      refreshCanvas();
    });

    const finishMarquee = (e) => {
      if (!selectStart) return;
      if (isMarquee && selectRect) {
        const box = selectRect.getClientRect({ relativeTo: SF.layer });
        const hits = getTopLevelNodes().filter((node) => {
          const b = node.getClientRect({ relativeTo: SF.layer });
          return rectsIntersect(box, b);
        });
        selectNodes(hits);
      } else {
        /* 4.17.3 Nachtrag: Klick ins Innere einer Form ohne Füllung, unter der nichts liegt, wählt die Form
           (das Innere ist auf der Treffer-Leinwand offen, siehe flaechenTreffer). */
        const leer = leereFormUnterZeiger();
        if (leer && formatPinselZiel(leer)) { /* Pinsel hat übertragen */ }
        else if (leer && e && e.evt && e.evt.shiftKey) toggleSelectNode(leer);
        else if (leer) selectNodes([leer]);
        else deselect();
      }
      selectStart = null;
      isMarquee = false;
      if (selectRect) {
        selectRect.destroy();
        selectRect = null;
      }
      refreshCanvas();
    };

    SF.stage.on('mouseup touchend mouseupoutside touchendoutside', finishMarquee);
  }

  function computeFitScale() {
    const wrap = document.querySelector('.canvas-scroll');
    if (!wrap) return 1;
    const availableW = wrap.clientWidth - 64;
    const availableH = wrap.clientHeight - 64;
    const scaleW = availableW / SF.meta.width;
    const scaleH = availableH / SF.meta.height;
    return Math.max(0.05, Math.min(1, scaleW, scaleH));
  }

  function applyStageScale(scale) {
    if (!SF.stage) return;
    SF.currentZoom = scale;
    const w = SF.meta.width * scale, h = SF.meta.height * scale;
    SF.stage.width(w);
    SF.stage.height(h);
    SF.stage.scale({ x: scale, y: scale });
    const bgLayer = document.getElementById('stageBgLayer');
    if (bgLayer) { bgLayer.style.width = w + 'px'; bgLayer.style.height = h + 'px'; bgLayer.style.setProperty('--sf-zoom', String(scale)); }
    const wrapEl = document.getElementById('stageWrap');
    if (wrapEl) { wrapEl.style.width = w + 'px'; wrapEl.style.height = h + 'px'; }
    const label = document.getElementById('zoomLabel');
    if (label) label.textContent = Math.round(scale * 100) + '%';
  }

  function resizeStageToFit() {
    if (!SF.stage) return;
    applyStageScale(SF.manualZoom !== null ? SF.manualZoom : computeFitScale());
  }

  function zoomBy(deltaPercent) {
    const base = SF.manualZoom !== null ? SF.manualZoom : SF.currentZoom;
    const next = Math.max(0.1, Math.min(3, base + deltaPercent / 100));
    SF.manualZoom = next;
    applyStageScale(next);
  }

  function zoomFit() {
    SF.manualZoom = null;
    applyStageScale(computeFitScale());
  }

  function bgSwatchStyle(bg) {
    if (!bg) return 'background:#333';
    if (bg.type === 'color') return 'background:' + bg.value;
    if (bg.type === 'gradient') return 'background:' + (bg.value || '#333');
    if (bg.type === 'image' && bg.value) return "background-image:url('" + bg.value + "'); background-size:cover; background-position:center;";
    if (bg.type === 'video') return 'background:#2a2a2a;';
    return 'background:#333';
  }

  function slideBgColor(slide) {
    const bg = slide?.background;
    if (!bg) return '#333333';
    if (bg.type === 'color' || bg.type === 'gradient') return bg.value || '#333333';
    if (bg.type === 'image') return '#222222';
    return '#333333';
  }

  /**
   * Präsentation ab einer bestimmten Folie öffnen. Geht bewusst über denselben Weg
   * wie der Knopf im Menüband, damit die Rechtschreibprüfung vor dem Präsentieren
   * auch bei der Taste greift.
   */
  function presentLinkAvailable() {
    const link = document.getElementById('presentModeLink')
      || document.querySelector('a[data-ribbon-command="present_mode"]');
    /* Kein oder gesperrter Link heisst: hier wird nicht präsentiert (Folien-Set,
       Master-Folie). Dann bleibt F5 beim Browser und lädt wie gewohnt neu. */
    return !!link && link.getAttribute('aria-disabled') !== 'true' && !!link.getAttribute('href');
  }

  async function startPresentation(index) {
    const i = Math.max(0, Math.min(index | 0, SF.slides.length - 1));
    const href = 'present.php?id=' + encodeURIComponent(SF.id) + '&slide=' + i;
    if (SF.spellConfig?.beforePresent && window.SlideForgeSpellcheck?.ensureCleanBeforePresent) {
      const allow = await window.SlideForgeSpellcheck.ensureCleanBeforePresent(href);
      if (!allow) return;
    }
    window.location.href = href;
  }

  function updatePresentLink() {
    const presentHref = 'present.php?id=' + encodeURIComponent(SF.id) + '&slide=' + SF.currentIndex;
    const previewHref = 'preview.php?id=' + encodeURIComponent(SF.id) + '&slide=' + SF.currentIndex;
    const link = document.getElementById('presentModeLink');
    if (link) link.href = presentHref;
    const previewLink = document.getElementById('previewTabLink');
    if (previewLink) previewLink.href = previewHref;
    // Ribbon rendert eigene <a>-Links aus meta.urls — Href bei Folienwechsel nachziehen.
    document.querySelectorAll('a[data-ribbon-command="present_mode"]').forEach((el) => {
      el.href = presentHref;
    });
    document.querySelectorAll('a[data-ribbon-command="preview_tab"]').forEach((el) => {
      el.href = previewHref;
    });
  }

  function initialSlideIndexFromUrl() {
    const q = new URLSearchParams(window.location.search);
    // 4.14.2 (SignForge «Folie bearbeiten»): folie=<id der Folie>, sonst i<Position> (wie SignForge eine Folie ohne id führt).
    const folie = q.get('folie');
    if (folie) {
      const i = (SF.slides || []).findIndex((s) => s && s.id === folie);
      if (i >= 0) return i;
      const m = /^i(\d{1,5})$/.exec(folie);
      if (m) return parseInt(m[1], 10);
    }
    const raw = q.get('slide');
    if (raw === null || raw === '') return 0;
    const idx = parseInt(raw, 10);
    return Number.isFinite(idx) && idx >= 0 ? idx : 0;
  }

  // Mitlaufen (3.8.0, Urs 27.11.: «ein Player, der mir immer anzeigt, was ich gerade formatiere»): Folie und Speicherstand gehen in
  // den Live-Zustand, Kanal «editor» (live.php). Geräte und das «Web»-Fenster im Modus Mitlaufen fragen ihn im gewohnten Rhythmus ab.
  // Kein eigener Takt: gemeldet wird nur beim Folienwechsel und nach dem Speichern.
  let mitlaufTimer = null;
  let mitlaufSaved = false;
  function mitlaufMelden(saved) {
    if (!SF.canEdit || SF.masterSlideEditing) return;
    if (saved) mitlaufSaved = true;
    clearTimeout(mitlaufTimer);
    mitlaufTimer = setTimeout(() => { sendMitlauf(false); }, 150);
  }

  async function sendMitlauf(retry) {
    const saved = mitlaufSaved;
    mitlaufSaved = false;
    try {
      const res = await fetch('live.php?id=' + encodeURIComponent(SF.id), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ index: SF.currentIndex, frag: typeof SF.playFrag === 'number' ? SF.playFrag : null, anim: !!SF.mitAnim, channel: 'editor', source: 'editor', saved, csrf_token: SF.csrfToken }),
      });
      const json = await res.json().catch(() => null);
      if (json && json.error === 'csrf' && json.csrf_token && !retry) {
        SF.csrfToken = json.csrf_token;
        mitlaufSaved = mitlaufSaved || saved;
        await sendMitlauf(true);
      }
    } catch (e) { /* Mitlaufen ist Zugabe: Bearbeiten und Speichern laufen weiter */ }
  }

  function updatePresentLinkOnSlideChange() {
    updatePresentLink();
  }

  // ---------- Slide filmstrip (linke Spalte, Tab „Folien") ----------
  function getEditorFilmstripInnerWidth() {
    const container = document.getElementById('slideFilmstrip');
    if (container && container.clientWidth > 0) {
      const cs = getComputedStyle(container);
      const handle = SF.canEdit ? 18 : 0;
      return Math.max(120, Math.floor(
        container.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - handle
      ));
    }
    const side = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--editor-filmstrip-width'), 10) || 300;
    const handle = SF.canEdit ? 18 : 0;
    return Math.max(120, side - 28 - handle);
  }

  function filmstripScale() {
    return getEditorFilmstripInnerWidth() / Math.max(1, SF.meta.width);
  }

  function filmstripItemHeight() {
    return Math.max(52, Math.round(SF.meta.height * filmstripScale()));
  }

  function updateFilmstripDimensions() {
    const container = document.getElementById('slideFilmstrip');
    if (!container || !container.querySelector('.editor-filmstrip-item')) return;
    if (!container.clientWidth) return;   /* eingeklappt (3.9.4): beim Ausklappen rechnet der ResizeObserver neu */
    const fsScale = filmstripScale();
    const itemHeight = filmstripItemHeight();
    container.querySelectorAll('.editor-filmstrip-item').forEach((item) => {
      const wrap = item.querySelector('.filmstrip-thumb-wrap');
      /* 4.69.3 (Urs 1.1.2027: «rechts und unten abgeschnitten»): Massstab und Höhe aus der TATSÄCHLICHEN Breite des Vorschaufelds (abzüglich Griff), nicht aus
         der Breite des Streifens: Rahmen/Innenabstände der Kachel machten das Feld schmaler als gerechnet, die Folie ragte rechts und unten hinaus. */
      const avail = wrap ? wrap.clientWidth - (SF.canEdit ? 18 : 0) : 0;
      const sc = avail > 40 ? avail / Math.max(1, SF.meta.width) : fsScale;
      const hh = avail > 40 ? Math.max(1, Math.round(SF.meta.height * sc)) : itemHeight;
      if (wrap) {
        wrap.style.height = hh + 'px';
      } else if (!SF.layoutSetMode) {
        item.style.height = hh + 'px';
      }
      const scaleEl = item.querySelector('.filmstrip-thumb-scale');
      if (scaleEl) {
        scaleEl.style.width = SF.meta.width + 'px';
        scaleEl.style.height = SF.meta.height + 'px';
        scaleEl.style.transform = 'scale(' + sc + ')';
      }
    });
  }

  const NOTES_ICON_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h10M4 18h16"/></svg>';

  function slideHasNotes(slide) {
    return !!(slide?.notes && String(slide.notes).trim() !== '');
  }

  function filmstripNotesBadgeHtml() {
    return '<span class="filmstrip-notes-badge" title="' + escapeHtml(SF.i18n.notesTitle || 'Notizen') + '">' + NOTES_ICON_SVG + '</span>';
  }

  function humanizeLayoutKey(key) {
    const words = {
      ueberschrift: 'Überschrift',
      und: 'und',
      inhalt: 'Inhalt',
      inhalte: 'Inhalte',
      zwei: 'zwei',
      vergleich: 'Vergleich',
      listenpunkt: 'Listenpunkt',
      text: 'Text',
      document: 'Dokument',
      title: 'Titel',
      subtitle: 'Untertitel',
      heading: 'Überschrift',
      scripture: 'Bibelstelle',
      block: 'Block',
      lighttext: 'Blockzitat',
    };
    return String(key || '').split('_').filter(Boolean).map((part) => {
      const lower = part.toLowerCase();
      if (words[lower]) return words[lower];
      if (/^\d+$/.test(part)) return part;
      return part.charAt(0).toUpperCase() + part.slice(1);
    }).join(' ') || key;
  }

  function slideDisplayLabel(slide) {
    if (!slide) return SF.i18n.unnamedSlide || 'Unbenannte Folie';
    const stored = String(slide.label || '').trim();
    if (stored) return stored;
    const setSlideId = slide.layoutSetSlideId || '';
    if (setSlideId && SF.layoutSetTitlesByKey && SF.layoutSetTitlesByKey['id:' + setSlideId]) {
      return SF.layoutSetTitlesByKey['id:' + setSlideId];
    }
    const key = slide.layoutKey || '';
    if (key && SF.layoutSetTitlesByKey && SF.layoutSetTitlesByKey[key]) {
      return SF.layoutSetTitlesByKey[key];
    }
    if (key && SF.logosRoleLabels && SF.logosRoleLabels[key]) return SF.logosRoleLabels[key];
    if (key) return humanizeLayoutKey(key);
    const roleObj = (slide.objects || []).find((o) => o.setRole || o.logosRole);
    if (roleObj && SF.logosRoleLabels && SF.logosRoleLabels[roleObj.setRole || roleObj.logosRole]) {
      return SF.logosRoleLabels[roleObj.setRole || roleObj.logosRole];
    }
    return SF.i18n.unnamedSlide || 'Unbenannte Folie';
  }

  async function loadLayoutSetTitles() {
    SF.layoutSetTitlesByKey = {};
    if (SF.layoutSetMode || !SF.hasLayoutSet) return;
    const setId = SF.meta?.layout_set_id;
    if (!setId) return;
    try {
      const res = await fetch(
        'api.php?action=list_layout_set_layouts&id=' + encodeURIComponent(SF.id) +
        '&layout_set_id=' + encodeURIComponent(setId)
      ).then((r) => r.json());
      if (!res.ok) return;
      (res.layouts || []).forEach((l) => {
        if (l.slideId && l.title) {
          SF.layoutSetTitlesByKey['id:' + l.slideId] = l.title;
        }
        if (l.layoutKey && l.title && !SF.layoutSetTitlesByKey[l.layoutKey]) {
          SF.layoutSetTitlesByKey[l.layoutKey] = l.title;
        }
      });
    } catch (e) {
      console.error(e);
    }
  }

  function updateEditorContextTitle() {
    if (!SF.layoutSetMode) return;
    const slide = SF.slides[SF.currentIndex];
    const titleEl = document.querySelector('.topbar-context-title');
    if (!titleEl || !slide) return;
    const text = SF.meta.title + ' - ' + slideDisplayLabel(slide);
    titleEl.textContent = text;
    titleEl.title = text;
    const siteSuffix = document.title.includes('·')
      ? document.title.substring(document.title.lastIndexOf('·'))
      : '';
    document.title = 'Editor · ' + text + siteSuffix;
  }

  async function saveSlideLabel(index, label) {
    const slide = SF.slides[index];
    if (!slide) return;
    const trimmed = String(label || '').trim();
    const prev = String(slide.label || '').trim();
    if (trimmed === prev) return;
    const ids = slideIdsAt([index]);
    return deckUi('save_label:' + (ids[0] || ''), () => deckInhalt(ids, async () => {
      setSaveStatus('Speichere…');
      try {
        const i = slideIndicesOf(ids)[0];
        if (i === undefined) return;
        const res = await api('save_slide_label', { index: i, label: trimmed });
        SF.slides = res.slides;
        setSaveStatus('Gespeichert');
        updateEditorContextTitle();
      } catch (e) {
        setSaveStatus('Fehler', true);
        console.error(e);
      }
    }));
  }

  function bindFilmstripLabelInput(input, slideIndex) {
    if (!input) return;
    input.addEventListener('click', (e) => e.stopPropagation());
    input.addEventListener('mousedown', (e) => e.stopPropagation());
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        input.blur();
      }
    });
    input.addEventListener('blur', () => {
      const trimmed = input.value.trim();
      saveSlideLabel(slideIndex, trimmed);
    });
  }

  function syncFilmstripNotesBadge(slideIndex) {
    const slide = SF.slides[slideIndex];
    if (!slide) return;
    const item = document.querySelector('.editor-filmstrip-item[data-id="' + slide.id + '"]');
    if (!item) return;
    const host = item.querySelector('.filmstrip-thumb-wrap') || item;
    const hasNotes = slideHasNotes(slide);
    item.classList.toggle('has-notes', hasNotes);
    const badge = host.querySelector('.filmstrip-notes-badge');
    if (hasNotes && !badge) {
      host.insertAdjacentHTML('beforeend', filmstripNotesBadgeHtml());
    } else if (!hasNotes && badge) {
      badge.remove();
    }
  }

  function slideThumbnailsUrl() {
    return 'api.php?action=slide_thumbnails&id=' + encodeURIComponent(SF.id);
  }

  async function fetchSlideThumbnails() {
    const res = await fetch(slideThumbnailsUrl()).then((r) => r.json());
    if (!res.ok) throw new Error(res.error || 'Unbekannter Fehler');
    SF.thumbnails = {};
    (res.thumbnails || []).forEach((t) => { SF.thumbnails[t.id] = t; });
    return SF.thumbnails;
  }

  async function refreshCurrentFilmstripThumb() {
    const container = document.getElementById('slideFilmstrip');
    if (!container) return;
    try {
      const res = await fetch(slideThumbnailsUrl()).then((r) => r.json());
      if (!res.ok) throw new Error(res.error || 'Unbekannter Fehler');
      const slide = SF.slides[SF.currentIndex];
      if (!slide) return;
      const thumb = (res.thumbnails || []).find((t) => t.id === slide.id);
      if (!thumb) return;
      SF.thumbnails[slide.id] = thumb;
      const item = container.querySelector('.filmstrip-item[data-id="' + slide.id + '"]');
      if (!item) return;
      item.style.setProperty('--fs-color', thumb.color);
      const scaleEl = item.querySelector('.filmstrip-thumb-scale');
      if (scaleEl) scaleEl.innerHTML = thumb.html;
    } catch (e) {
      console.error(e);
    }
  }

  function updateFilmstripActive() {
    const container = document.getElementById('slideFilmstrip');
    if (!container) return;
    container.querySelectorAll('.filmstrip-item').forEach((item) => {
      const idx = SF.slides.findIndex((s) => s.id === item.dataset.id);
      item.classList.toggle('active', idx === SF.currentIndex);
    });
    updateFilmstripSelection();
  }

  function bindFilmstripReorder(container) {
    if (!container || container.dataset.reorderBound) return;
    container.dataset.reorderBound = '1';

    let dragItem = null;
    let dragMoved = false;
    let block = null;

    container.addEventListener('mousedown', (e) => {
      if (!SF.canEdit || e.button !== 0) return;
      const item = e.target.closest('.editor-filmstrip-item');
      if (!item || e.target.closest('.tab-action')) return;

      dragItem = item;
      dragMoved = false;
      block = null;
      /* Mehrfachauswahl (3.11.1): Strg/Umschalt-Klick ändert nur die Auswahl, zieht keinen Block. */
      const mitZusatz = e.ctrlKey || e.metaKey || e.shiftKey;
      const startY = e.clientY;
      let blockGeprueft = false;
      item.classList.add('dragging');
      document.body.classList.add('editor-filmstrip-dragging');

      const onMove = (ev) => {
        if (!dragItem) return;
        if (!blockGeprueft && !mitZusatz && Math.abs(ev.clientY - startY) >= 5) {
          blockGeprueft = true;
          block = slideDragBlockStart(container, '.editor-filmstrip-item', dragItem);
        }
        const after = getFilmstripAfterElement(container, ev.clientY);
        const prev = [...container.querySelectorAll('.editor-filmstrip-item')].map((el) => el.dataset.id);
        if (after == null) container.appendChild(dragItem);
        else if (after !== dragItem) container.insertBefore(dragItem, after);
        const next = [...container.querySelectorAll('.editor-filmstrip-item')].map((el) => el.dataset.id);
        if (prev.join(',') !== next.join(',')) {
          dragMoved = true;
          updateFilmstripNumbers(container);
        }
      };

      const onUp = () => {
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
        document.body.classList.remove('editor-filmstrip-dragging');
        if (!dragItem) return;
        dragItem.classList.remove('dragging');
        const order = dragMoved && block
          ? slideDragBlockOrder(container, '.editor-filmstrip-item', dragItem.dataset.id, block)
          : null;
        slideDragBlockEnd(container, '.editor-filmstrip-item');
        dragItem = null;
        block = null;
        if (dragMoved) {
          SF.filmstripSuppressClick = true;
          if (order) commitSlideOrder(order);
          else commitFilmstripOrder();
          setTimeout(() => { SF.filmstripSuppressClick = false; }, 100);
        }
      };

      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
      e.preventDefault();
    });
  }

  function updateFilmstripNumbers(container) {
    container.querySelectorAll('.editor-filmstrip-item').forEach((item, i) => {
      const num = item.querySelector('.filmstrip-num');
      if (num) num.textContent = String(i + 1);
    });
  }

  /* Nur wenn das Element ausserhalb des sichtbaren Bereichs liegt: knapp in den Blick, ohne Animation. */
  function scrollIntoViewIfHidden(scroller, el) {
    if (!scroller || !el) return;
    const sr = scroller.getBoundingClientRect();
    const er = el.getBoundingClientRect();
    if (er.top < sr.top || er.bottom > sr.bottom) el.scrollIntoView({ block: 'nearest' });
  }

  async function renderSlideFilmstrip() {
    const ae = document.activeElement;
    const hatteFilmstreifenFokus = !!(ae && ae.closest && ae.closest('#slideFilmstrip'));
    const container = document.getElementById('slideFilmstrip');
    if (!container) return;

    try {
      await fetchSlideThumbnails();
    } catch (e) {
      container.innerHTML = '<p style="color:var(--danger); font-size:0.85rem;">' + (SF.i18n.error || 'Fehler') + '</p>';
      console.error(e);
      return;
    }

    /* Bildlauf beim Neuaufbau halten (Urs 27.11.: «spult der Filmstreifen immer von anfang»):
       Stand vor dem Leeren merken, nach dem Aufbau im selben Schritt (vor dem Zeichnen) zurücksetzen. */
    const keepScrollTop = container.scrollTop;
    container.innerHTML = '';
    container.setAttribute('role', 'listbox');
    container.setAttribute('aria-multiselectable', 'true');
    const fsScale = filmstripScale();
    const itemHeight = filmstripItemHeight();

    const showSlideLabels = SF.layoutSetMode;
    SF.slides.forEach((slide, i) => {
      const thumb = SF.thumbnails[slide.id] || {};
      const hasNotes = slideHasNotes(slide);
      const presentOff = !!slide.presentDisabled;
      const tab = document.createElement('div');
      tab.className = 'filmstrip-item editor-filmstrip-item' +
        (showSlideLabels ? ' has-slide-label' : '') +
        (i === SF.currentIndex ? ' active' : '') +
        (hasNotes ? ' has-notes' : '') +
        (presentOff ? ' is-present-disabled' : '');
      tab.dataset.id = slide.id;
      /* Mehrfachauswahl (3.7.0): Strg/Cmd-Klick einzeln, Umschalt-Klick Bereich. */
      const istGewaehlt = gridSelectedIndices.size > 1 && gridSelectedIndices.has(i);
      if (istGewaehlt) tab.classList.add('selected');
      tab.setAttribute('role', 'option');
      tab.setAttribute('aria-selected', istGewaehlt || (gridSelectedIndices.size <= 1 && i === SF.currentIndex) ? 'true' : 'false');
      tab.setAttribute('aria-label', (SF.i18n.slideLabel || 'Folie') + ' ' + (i + 1));
      /* Anwählbar, damit die Eingabemarke hier stehen kann: Daran erkennen die
         Tastenkürzel, dass Strg+C/X/V/D der Folie gelten und nicht dem Objekt. */
      tab.tabIndex = 0;
      tab.style.setProperty('--fs-color', thumb.color || slideBgColor(slide));
      if (!showSlideLabels) {
        tab.style.height = itemHeight + 'px';
      }

      const labelHtml = showSlideLabels
        ? (SF.layoutSetMode && SF.canEdit
          ? '<input type="text" class="filmstrip-label-input" value="' + escapeHtml(slideDisplayLabel(slide)) + '" placeholder="' + escapeHtml(SF.i18n.filmstripLabelPlaceholder || 'Layout-Name') + '" title="' + escapeHtml(SF.i18n.filmstripLabelPlaceholder || 'Layout-Name') + '">'
          : '<span class="filmstrip-label-text">' + escapeHtml(slideDisplayLabel(slide)) + '</span>')
        : '';

      tab.innerHTML =
        '<div class="filmstrip-thumb-wrap"' + (showSlideLabels ? ' style="height:' + itemHeight + 'px;"' : '') + '>' +
        (SF.canEdit ? '<span class="editor-filmstrip-handle" title="' + (SF.i18n.reorderSlide || 'Ziehen zum Sortieren') + '">⋮⋮</span>' : '') +
        '<div class="filmstrip-thumb-scale" style="width:' + SF.meta.width + 'px; height:' + SF.meta.height + 'px; transform:scale(' + fsScale + ');">' +
          (thumb.html || '') +
        '</div>' +
        (hasNotes ? filmstripNotesBadgeHtml() : '') +
        '<span class="filmstrip-num">' + (i + 1) + '</span>' +
        (SF.canEdit
          ? '<span class="editor-filmstrip-actions">' +
              '<button type="button" class="tab-action' + (presentOff ? ' is-present-off' : '') + '" data-act="toggle-present" title="' + (presentOff ? (SF.i18n.slidePresentEnabled || 'Beim Präsentieren einblenden') : (SF.i18n.togglePresentDisabled || 'Beim Präsentieren überspringen')) + '">' + (presentOff ? '◉' : '⊘') + '</button>' +
              '<button type="button" class="tab-action" data-act="dup" title="' + (SF.i18n.duplicateSlide || 'Duplizieren') + '">⧉</button>' +
              (SF.canImportSlideToSet
                ? '<button type="button" class="tab-action" data-act="to-set" title="' + escapeHtml(I.importSlideToSet || 'In Set') + '">→</button>'
                : '') +
              (SF.slides.length > 1 ? '<button type="button" class="tab-action" data-act="del" title="' + (SF.i18n.deleteSlide || 'Löschen') + '">✕</button>' : '') +
            '</span>'
          : '') +
        '</div>' +
        labelHtml;

      sgMarkeAnwenden(tab, slide, '.filmstrip-thumb-wrap');

      tab.addEventListener('click', (e) => {
        if (SF.filmstripSuppressClick) return;
        if (e.target.closest('[data-act]') || e.target.closest('.editor-filmstrip-handle') || e.target.closest('.filmstrip-label-input')) return;
        const idx = SF.slides.findIndex((s) => s.id === tab.dataset.id);
        if (SF.canEdit && (e.ctrlKey || e.metaKey || e.shiftKey)) {
          e.preventDefault();
          filmstripSelectClick(e, idx);
          return;
        }
        if (gridSelectedIndices.size > 1) {
          gridSelectedIndices.clear();
          gridSelectedIndices.add(idx);
          gridLastClickedIndex = idx;
          updateFilmstripSelection();
        }
        switchToSlide(idx);
      });

      if (SF.canEdit) {
        const labelInput = tab.querySelector('.filmstrip-label-input');
        if (labelInput) bindFilmstripLabelInput(labelInput, i);
        const togglePresentBtn = tab.querySelector('[data-act="toggle-present"]');
        if (togglePresentBtn) togglePresentBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          toggleSlidePresentDisabled(SF.slides.findIndex((s) => s.id === tab.dataset.id));
        });
        const dupBtn = tab.querySelector('[data-act="dup"]');
        if (dupBtn) dupBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          duplicateSlide(SF.slides.findIndex((s) => s.id === tab.dataset.id));
        });
        const toSetBtn = tab.querySelector('[data-act="to-set"]');
        if (toSetBtn) toSetBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          importSlideToLayoutSet(SF.slides.findIndex((s) => s.id === tab.dataset.id));
        });
        const delBtn = tab.querySelector('[data-act="del"]');
        if (delBtn) delBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          deleteSlide(SF.slides.findIndex((s) => s.id === tab.dataset.id));
        });
      }

      container.appendChild(tab);
    });

    bindFilmstripReorder(container);
    updateFilmstripDimensions();

    if (window.ResizeObserver && !container.dataset.roBound) {
      container.dataset.roBound = '1';
      new ResizeObserver(() => updateFilmstripDimensions()).observe(container);
    }

    container.scrollTop = keepScrollTop;
    const activeItem = container.querySelector('.filmstrip-item.active');
    scrollIntoViewIfHidden(container, activeItem);
    /* Stand die Eingabemarke vor dem Neuzeichnen im Filmstreifen, gehört sie auch
       danach dorthin: Sonst gälte das nächste Strg+C wieder dem Objekt, und ein
       zweites Ausschneiden hintereinander wäre nicht möglich. */
    if (hatteFilmstreifenFokus && activeItem) activeItem.focus({ preventScroll: true });
  }

  /** Alle Folien wählen (3.12.16, Urs 27.11.): Rasteransicht und Filmstreifen, Befehl «Alle Folien wählen» (Vorgabe Ctrl+A). */
  function selectAllSlides() {
    gridSelectedIndices.clear();
    SF.slides.forEach((_, i) => gridSelectedIndices.add(i));
    gridLastClickedIndex = SF.currentIndex;
    window.getSelection()?.removeAllRanges();
    if (SF.editorViewMode === 'grid') {
      syncRibbonTransitionFieldsFromSlide(SF.currentIndex);
      renderSlideGrid();
    } else {
      updateFilmstripSelection();
    }
  }

  /** Strg/Cmd- oder Umschalt-Klick in der Folienleiste: Auswahl ändern, Folie bleibt offen. */
  function filmstripSelectClick(e, index) {
    if (index < 0) return;
    window.getSelection()?.removeAllRanges();
    if (!gridSelectedIndices.size) gridSelectedIndices.add(SF.currentIndex);
    if (e.shiftKey) {
      const anker = gridLastClickedIndex !== null ? gridLastClickedIndex : SF.currentIndex;
      const a = Math.min(anker, index);
      const b = Math.max(anker, index);
      gridSelectedIndices.clear();
      for (let i = a; i <= b; i++) gridSelectedIndices.add(i);
    } else {
      if (gridSelectedIndices.has(index) && gridSelectedIndices.size > 1) gridSelectedIndices.delete(index);
      else gridSelectedIndices.add(index);
      gridLastClickedIndex = index;
    }
    updateFilmstripSelection();
  }

  function updateFilmstripSelection() {
    const container = document.getElementById('slideFilmstrip');
    if (!container) return;
    if (window.SfSignForge) window.SfSignForge.refresh();   // 4.58.0: Reiter «SignForge» kennt die markierten Folien
    const mehrere = gridSelectedIndices.size > 1;
    container.querySelectorAll('.editor-filmstrip-item').forEach((item) => {
      const idx = SF.slides.findIndex((s) => s.id === item.dataset.id);
      const gewaehlt = mehrere ? gridSelectedIndices.has(idx) : idx === SF.currentIndex;
      item.classList.toggle('selected', mehrere && gewaehlt);
      item.setAttribute('aria-selected', gewaehlt ? 'true' : 'false');
    });
  }

  function getFilmstripAfterElement(container, y) {
    const items = [...container.querySelectorAll('.filmstrip-item:not(.dragging)')];
    return items.reduce((closest, child) => {
      const box = child.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) {
        return { offset: offset, element: child };
      }
      return closest;
    }, { offset: Number.NEGATIVE_INFINITY }).element;
  }

  async function commitFilmstripOrder() {
    const container = document.getElementById('slideFilmstrip');
    if (!container) return;
    const newOrderIds = [...container.querySelectorAll('.filmstrip-item')].map((el) => el.dataset.id);
    await commitSlideOrder(newOrderIds);
  }

  /* GRID_DRAG_HYSTERESE — die gezogene Karte bleibt im Rasterfluss und belegt
     weiterhin eine Zelle. Nach jedem Einfuegen ruecken die Nachbarn nach, der
     naechstgelegene Mittelpunkt wechselt, und die naechste Mausbewegung schiebt
     zurueck: das Raster flackert. Der Filmstreifen hat das nicht, weil er nur
     Elemente OBERHALB des Cursors betrachtet, also richtungsgebunden entscheidet.
     Hier dasselbe in zwei Dimensionen: erst Zeile ueber die Zeilenmitte waehlen,
     dann innerhalb der Zeile nur einfuegen, wenn der Cursor die Kartenmitte
     wirklich um GRID_DRAG_HYSTERESE ueberschritten hat. */
  const GRID_DRAG_HYSTERESE = 12;

  function getGridAfterElement(container, x, y) {
    const items = [...container.querySelectorAll('.editor-slide-grid-item:not(.dragging)')];
    if (!items.length) return null;

    const boxes = items.map((el) => ({ el: el, box: el.getBoundingClientRect() }));

    /* Zeile bestimmen: alle Karten, deren vertikale Ausdehnung den Cursor enthaelt.
       Liegt der Cursor zwischen zwei Zeilen, gilt die naechstgelegene. */
    let row = boxes.filter((b) => y >= b.box.top && y <= b.box.bottom);
    if (!row.length) {
      let best = null;
      let bestDy = Infinity;
      boxes.forEach((b) => {
        const cy = b.box.top + b.box.height / 2;
        const dy = Math.abs(y - cy);
        if (dy < bestDy) { bestDy = dy; best = b; }
      });
      if (!best) return null;
      const topRef = best.box.top;
      row = boxes.filter((b) => Math.abs(b.box.top - topRef) < 2);
    }

    /* Innerhalb der Zeile die erste Karte, deren Mitte der Cursor noch nicht
       ueberschritten hat. Die Hysterese verhindert das Hin- und Herkippen genau
       an der Mittellinie. */
    for (let i = 0; i < row.length; i++) {
      const cx = row[i].box.left + row[i].box.width / 2;
      if (x < cx - GRID_DRAG_HYSTERESE) return row[i].el;
    }

    /* Hinter die letzte Karte dieser Zeile: das naechste Element im Gesamtraster. */
    const lastEl = row[row.length - 1].el;
    const idx = items.indexOf(lastEl);
    return items[idx + 1] || null;
  }

  function updateGridNumbers(container) {
    container.querySelectorAll('.editor-slide-grid-item').forEach((item, i) => {
      const num = item.querySelector('.editor-slide-grid-id');
      if (num) num.textContent = String(i + 1);
      item.dataset.index = String(i);
    });
  }

  /* Notizfeld per Ziehen an der Trennlinie hoeher/niedriger machen.
     Nach oben ziehen vergroessert, die Hoehe steht in --notes-height und
     wird pro Nutzer serverseitig gespeichert (Regel user-prefs-server). */
  function applyNotesHeight(px) {
    const h = Math.max(60, Math.min(900, Math.round(px)));
    SF.notesHeight = h;
    const panel = document.querySelector('.notes-panel-editor');
    if (panel) panel.style.setProperty('--notes-height', h + 'px');
    return h;
  }

  /* Notizen formatiert bearbeiten (3.12.41, Urs 27.11.: «kleinen Editor für Markdown Befehle also Fett, kursiv und Farben.
     Gespeichert wird es wie jetzt»). #slideNotesInput ist ein contenteditable wie das Bearbeiten an Ort der Textobjekte:
     Inhalt SfMarkup.toHtml(notes), zurück mit SfMarkup.fromHtml() (gleiche Regeln wie Markdown.php); Enter, Einfügen
     (nur reiner Text) und Formatieren der Markierung über das Zeilenmodell (SfRichEdit), kein execCommand.
     Geladene Notizen gehen unverändert zurück, solange niemand im Feld schreibt (notesEd.raw). */
  /* 3.12.49 (Urs 27.11.: Leiste «etwas zu klotzig», «über die Schaltflächen im Ribbon lösen»): formatiert wird über
     Menüband «Start» › Zeichen/Schriftfarbe, wie beim Bearbeiten an Ort (T4). active = Notizfeld hat den Fokus oder
     zuletzt gehabt und seither nur ins Menüband geklickt; dann wirken die Knöpfe auf notesEd.saved. */
  const notesEd = { raw: '', saved: null, active: false };
  const NOTES_RIBBON_BTN_SEL = '#rb_bold, #rb_italic, #rb_underline, #rb_strikethrough, #rb_uppercase, #rb_smallcaps, #rb_mark_clear';
  const NOTES_RIBBON_ZONE_SEL = NOTES_RIBBON_BTN_SEL + ', ' + ['font', 'fontsize', 'bold', 'italic', 'underline', 'strike', 'uppercase', 'smallcaps',
    'color-apply', 'color', 'mark-apply', 'mark-color', 'mark-clear'].map((k) => '[data-widget-id="field-text-' + k + '"]').join(', ');   // 4.28.5
  function notesField() { return document.getElementById('slideNotesInput'); }
  function notesRich() { return !!(window.SfMarkup && window.SfRichEdit); }
  /* Grundfarbe des Felds: vom Browser beim Zusammenfügen kopierte Farben fallen weg (wie base() beim Bearbeiten an Ort). */
  function notesBase(el) { return { color: getComputedStyle(el).color }; }
  function getNotesText() {
    return notesField() ? notesEd.raw : '';
  }
  function setNotesText(text) {
    const el = notesField();
    notesEd.raw = String(text || '');
    notesEd.saved = null;
    if (!el) return;
    if (notesRich()) el.innerHTML = window.SfMarkup.toHtml(notesEd.raw);
    else el.textContent = notesEd.raw;
    syncNotesEmpty(el);
    syncNotesFormatState(null);
  }
  function syncNotesEmpty(el) {
    el.classList.toggle('is-empty', !(el.textContent || '').replace(/\u200b/g, '').length);
  }
  /* Feld geändert: Auszeichnung lesen, in die Folie schreiben, speichern. */
  function notesChanged() {
    const el = notesField();
    if (!el) return;
    notesEd.raw = notesRich()
      ? window.SfMarkup.fromHtml(el, { base: notesBase(el) })
      : String(el.innerText || '').replace(/\n$/, '');
    syncNotesEmpty(el);
    const slide = SF.slides[SF.currentIndex];
    if (slide) {
      slide.notes = notesEd.raw;
      syncFilmstripNotesBadge(SF.currentIndex);
    }
    scheduleSave();
  }
  /* Markierung im Feld; liegt der Fokus im Menüband (Farbfeld), gilt die zuletzt gemerkte. */
  function notesSelection() {
    const el = notesField();
    if (!el || !notesRich()) return null;
    const R = window.SfRichEdit;
    const cur = R.readSelection(el, notesBase(el));
    if (cur) return cur;
    if (!notesEd.saved) return null;
    return { lines: window.SfMarkup.readLines(el, { base: notesBase(el) }), a: notesEd.saved.a, b: notesEd.saved.b };
  }
  /** fn(lines, a, b) → lines auf die Markierung; false = keine Markierung. */
  function notesApply(fn) {
    const el = notesField();
    const cur = notesSelection();
    if (!el || !cur || window.SfRichEdit.isEmptyRange(cur.lines, cur.a, cur.b)) return false;
    window.SfRichEdit.render(el, fn(cur.lines, cur.a, cur.b), cur.a, cur.b, document.activeElement === el);
    notesEd.saved = { a: cur.a, b: cur.b };
    notesChanged();
    syncNotesFormatState({ lines: window.SfMarkup.readLines(el, { base: notesBase(el) }), a: cur.a, b: cur.b });
    return true;
  }
  function notesToggle(key) {
    return notesApply((lines, a, b) => window.SfRichEdit.toggle(lines, a, b, key));
  }
  function notesSetValue(key, val) {
    return notesApply((lines, a, b) => window.SfRichEdit.setValue(lines, a, b, key, val, false));
  }
  /** Modell-Eingriff an der Schreibmarke (Enter, Einfügen): fn(lines, a, b) → {lines, pos} */
  function notesModelEdit(fn) {
    const el = notesField();
    const cur = el && notesRich() ? window.SfRichEdit.readSelection(el, notesBase(el)) : null;
    if (!cur) return false;
    const res = fn(cur.lines, cur.a, cur.b);
    if (!res) return false;
    window.SfRichEdit.render(el, res.lines, res.pos, res.pos, true);
    notesChanged();
    return true;
  }
  /* Menüband zeigt im Notizfeld den Zustand an der Schreibmarke (bzw. am Anfang der Markierung); nur Zeichen und
     Schriftfarbe sind aktiv, Schriftart/Grösse/Absatz bleiben grau. */
  function syncNotesFormatState(cur) {
    if (!notesEd.active) return;
    const R = window.SfRichEdit;
    const r = (cur && R) ? R.propsAt(cur.lines, cur.a, R.cmp(cur.a, cur.b) !== 0) : {};
    Object.keys(RB_INLINE_KEY).forEach((id) => {
      const btn = document.getElementById(id);
      if (!btn) return;
      const on = !!r[RB_INLINE_KEY[id]];
      btn.disabled = false;
      btn.dataset.checked = on ? '1' : '0';
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    [['rb_color', r.color], ['rb_mark', r.mark]].forEach(([id, val]) => {
      const inp = document.getElementById(id);
      if (!inp) return;
      inp.disabled = false;
      if (document.activeElement !== inp && /^#[0-9a-f]{6}$/i.test(val || '')) inp.value = val;
    });
    ['rb_mark_clear', 'rb_color_apply', 'rb_mark_apply'].forEach((id) => {
      const b = document.getElementById(id);
      if (b) b.disabled = false;
    });
  }
  function notesRibbonOn() {
    if (notesEd.active || !notesRich()) return;
    notesEd.active = true;
    setRibbonStartEnabled(false);   // nur beim Einschalten: ein fokussiertes Farbfeld nicht kurz sperren (Fokus ginge verloren)
    syncNotesFormatState(notesSelection());
  }
  /* Fokus weg von Notizfeld und Menüband (z. B. Klick auf die Bühne): Menüband wieder fürs gewählte Objekt. */
  function notesRibbonOff() {
    if (!notesEd.active) return;
    notesEd.active = false;
    Object.keys(RB_INLINE_KEY).forEach((id) => document.getElementById(id)?.removeAttribute('aria-pressed'));
    syncRibbonStartTab();
  }
  function initNotesEditor() {
    const el = notesField();
    if (!el || el.dataset.bound) return;
    el.dataset.bound = '1';
    applySpellcheckAttrs(el);
    el.addEventListener('input', notesChanged);
    /* Format-Befehle des Browsers (z. B. ein anders belegtes Ctrl+B) nicht ins Feld lassen: sonst fremdes HTML. */
    el.addEventListener('beforeinput', (e) => {
      if (String(e.inputType || '').startsWith('format')) e.preventDefault();
    });
    el.addEventListener('keydown', (e) => {
      if (!notesRich()) return;
      if (e.key === 'Enter' && !e.isComposing && !e.ctrlKey && !e.metaKey && !e.altKey && !e.shiftKey) {
        e.preventDefault();
        notesModelEdit((lines, a, b) => {
          const d = window.SfRichEdit.deleteRange(lines, a, b);
          return window.SfRichEdit.splitLine(d.lines, d.pos);
        });
      }
    });
    /* Einfügen nur als reiner Text (Zeilenumbrüche → neue Zeilen, Format der Schreibmarke). */
    el.addEventListener('paste', (e) => {
      e.preventDefault();
      const txt = (e.clipboardData && e.clipboardData.getData('text/plain')) || '';
      if (!txt) return;
      if (!notesRich()) {
        const sel = window.getSelection();
        if (sel && sel.rangeCount) {
          const rg = sel.getRangeAt(0);
          rg.deleteContents();
          rg.insertNode(document.createTextNode(txt));
          rg.collapse(false);
        }
        notesChanged();
        return;
      }
      notesModelEdit((lines, a, b) => {
        const R = window.SfRichEdit;
        const props = R.propsAt(lines, a);
        const d = R.deleteRange(lines, a, b);
        return R.insertText(d.lines, d.pos, txt, props);
      });
    });
    el.addEventListener('drop', (e) => { e.preventDefault(); });
    document.addEventListener('selectionchange', () => {
      if (!notesRich()) return;
      const cur = window.SfRichEdit.readSelection(el, notesBase(el));
      if (!cur) return;
      notesEd.saved = { a: cur.a, b: cur.b };
      syncNotesFormatState(cur);
    });

    /* Menüband auf die Notizen umleiten (3.12.49): Knöpfe «Zeichen» nehmen beim mousedown den Fokus nicht,
       damit Markierung und Fokus im Feld bleiben; Felder (Schriftfarbe) bekommen den Fokus, es gilt notesEd.saved. */
    el.addEventListener('focusin', notesRibbonOn);
    document.addEventListener('mousedown', (e) => {
      if (!notesEd.active) return;
      const t = e.target;
      if (el.contains(t)) return;
      if (t && t.closest && t.closest(NOTES_RIBBON_ZONE_SEL)) {
        if (t.closest(NOTES_RIBBON_BTN_SEL)) e.preventDefault();
        return;
      }
      notesRibbonOff();
    }, true);
    document.addEventListener('focusin', (e) => {
      const t = e.target;
      if (!notesEd.active || el.contains(t) || (t && t.closest && t.closest(NOTES_RIBBON_ZONE_SEL))) return;
      notesRibbonOff();
    });
  }

  /* Notizen ein-/ausklappen (3.12.19, Urs 27.11.: «wie die Seitenleiste … bleibt der Play Button unten im Bild»).
     Gemerkt je Person in editor_ui.collapsed.sf_editor_notes; Befehl «Notizen ein-/ausblenden» im Katalog. */
  function toggleNotesPanel(force) {
    const panel = document.getElementById('notesPanel');
    const btn = document.getElementById('notesToggleBtn');
    if (!panel) return;
    const aus = typeof force === 'boolean' ? force : !panel.classList.contains('is-notes-off');
    panel.classList.toggle('is-notes-off', aus);
    SF.collapsed = SF.collapsed || {};
    if (aus) SF.collapsed.sf_editor_notes = true;
    else delete SF.collapsed.sf_editor_notes;
    if (btn) {
      const label = aus ? btn.dataset.labelShow : btn.dataset.labelHide;
      btn.setAttribute('aria-expanded', aus ? 'false' : 'true');
      if (label) { btn.setAttribute('aria-label', label); btn.title = label; }
    }
    if (!aus) document.getElementById('slideNotesInput')?.focus({ preventScroll: true });
    persistEditorUi({});
  }
  document.getElementById('notesToggleBtn')?.addEventListener('click', () => toggleNotesPanel());

  function bindNotesResize() {
    const handle = document.getElementById('notesResizeHandle');
    const input = document.getElementById('slideNotesInput');
    if (!handle || !input || handle.dataset.bound) return;
    handle.dataset.bound = '1';
    applyNotesHeight(SF.notesHeight);

    /* Wie der Hub-Trenner (HubSplit), nur senkrecht: Zeiger ziehen, Pfeiltasten je 24 px,
       Doppelklick zurück auf die Standardhöhe. Die Bühne passt sich über ihren ResizeObserver an. */
    handle.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      e.preventDefault();
      const startY = e.clientY;
      const startH = input.getBoundingClientRect().height;
      document.body.classList.add('notes-resizing');

      const onMove = (ev) => {
        ev.preventDefault();
        applyNotesHeight(startH + (startY - ev.clientY));
      };
      const onUp = () => {
        document.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerup', onUp);
        document.removeEventListener('pointercancel', onUp);
        document.body.classList.remove('notes-resizing');
        persistEditorUi({ notesHeight: SF.notesHeight });
      };
      document.addEventListener('pointermove', onMove, { passive: false });
      document.addEventListener('pointerup', onUp);
      document.addEventListener('pointercancel', onUp);
    });

    handle.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
      e.preventDefault();
      applyNotesHeight(SF.notesHeight + (e.key === 'ArrowUp' ? 24 : -24));
      persistEditorUi({ notesHeight: SF.notesHeight });
    });

    handle.addEventListener('dblclick', () => {
      applyNotesHeight(140);
      persistEditorUi({ notesHeight: SF.notesHeight });
    });
  }

  /* Ablage für HubSplit (Signatur von HubUserPrefsUi, wie FileForge ff-ribbon.js): «split:»-Schlüssel
     liegen je Person auf dem Server (editor_ui.splits über user_api.php set_editor_ui), alles andere
     (z. B. Schwebedialog-Lage von hub-float-dialog.js) wie bisher im Browser unter «sf_ui:». */
  function ensureUserPrefsUi() {
    if (window.HubUserPrefsUi) return;
    /* «split:<key>:off» = Seitenleiste eingeklappt (HubSplit 2.34.2); ohne Eintrag gilt der Stand im Markup (is-side-off/is-detail-off). */
    const offKey = (key) => {
      const m = /^split:([a-z0-9_]{1,40}):off$/.exec(String(key || ''));
      return m ? m[1] : null;
    };
    const splitKey = (key) => {
      const k = String(key || '');
      return k.indexOf('split:') === 0 ? k.slice(6) : null;
    };
    const local = {
      get(k) {
        try {
          const raw = localStorage.getItem('sf_ui:' + k);
          return raw == null ? null : JSON.parse(raw);
        } catch (_) { return null; }
      },
      set(k, v) {
        try {
          if (v == null) localStorage.removeItem('sf_ui:' + k);
          else localStorage.setItem('sf_ui:' + k, JSON.stringify(v));
        } catch (_) { /* ignore */ }
      },
    };
    window.HubUserPrefsUi = {
      ensure: () => Promise.resolve(),
      flush: () => {},
      get(key, fallback) {
        const ck = offKey(key);
        if (ck !== null) return Object.prototype.hasOwnProperty.call(SF.collapsed, ck) ? true : fallback;
        const sk = splitKey(key);
        if (sk !== null) return Object.prototype.hasOwnProperty.call(SF.splits, sk) ? SF.splits[sk] : fallback;
        const v = local.get(String(key || ''));
        return v == null ? fallback : v;
      },
      set(key, value) {
        const ck = offKey(key);
        if (ck !== null) {
          if (value === true) SF.collapsed[ck] = true;
          else delete SF.collapsed[ck];
          persistEditorUi({});
          return;
        }
        const sk = splitKey(key);
        if (sk !== null) {
          if (!/^[a-z0-9_]{1,40}$/.test(sk)) return;
          const px = parseInt(String(value == null ? '' : value), 10);
          if (px > 0) SF.splits[sk] = px;
          else delete SF.splits[sk];
          persistEditorUi({});
          return;
        }
        local.set(String(key || ''), value);
      },
      migrateLocal(lsKey, uiKey) {
        try {
          const raw = localStorage.getItem(lsKey);
          if (raw == null || raw === '') return;
          if (this.get(uiKey, null) == null) {
            let val = raw;
            try { val = JSON.parse(raw); } catch (_) { /* Text */ }
            this.set(uiKey, val);
          }
          localStorage.removeItem(lsKey);
        } catch (_) { /* ignore */ }
      },
    };
  }

  /* Folienleiste links und Seitenleiste rechts per Trenner verbreitern (Hub-Vorlage Lab › Layout)
     und per Griff ein-/ausklappen (3.9.4, wie PD; HubSplit 2.34.2, Stand in editor_ui.collapsed).
     Miniaturen und Bühne folgen über ihre ResizeObserver (updateFilmstripDimensions, resizeStageToFit). */
  function bindEditorSplit() {
    const root = document.querySelector('.editor-layout');
    if (!root || !window.HubSplit) return;
    ensureUserPrefsUi();
    window.HubSplit.bind(root, {
      sideVar: '--editor-filmstrip-width',
      sideStorage: 'sf_editor_filmstrip',
      sideMin: 160,
      sideDefault: 300,
      detailVar: '--editor-props-width',
      detailStorage: 'sf_editor_props',
      detailMin: 260,
      detailDefault: 300,
    });
  }

  function bindGridReorder(container) {
    if (!container || container.dataset.reorderBound) return;
    container.dataset.reorderBound = '1';

    let dragItem = null;
    let dragMoved = false;
    let startX = 0;
    let startY = 0;
    let dragging = false;
    let block = null;

    container.addEventListener('mousedown', (e) => {
      if (!SF.canEdit || e.button !== 0) return;
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      const item = e.target.closest('.editor-slide-grid-item');
      if (!item || e.target.closest('.tab-action')) return;

      dragItem = item;
      dragMoved = false;
      dragging = false;
      block = null;
      startX = e.clientX;
      startY = e.clientY;

      const onMove = (ev) => {
        if (!dragItem) return;
        const dx = ev.clientX - startX;
        const dy = ev.clientY - startY;
        if (!dragging) {
          if (dx * dx + dy * dy < 25) return;
          dragging = true;
          dragItem.classList.add('dragging');
          document.body.classList.add('editor-grid-dragging');
          /* Gehört die Kachel zu einer Mehrfachauswahl, wandern alle markierten mit (3.11.1). */
          block = slideDragBlockStart(container, '.editor-slide-grid-item', dragItem);
        }
        const after = getGridAfterElement(container, ev.clientX, ev.clientY);
        const prev = [...container.querySelectorAll('.editor-slide-grid-item')].map((el) => el.dataset.id);
        if (after == null) container.appendChild(dragItem);
        else if (after !== dragItem) container.insertBefore(dragItem, after);
        const next = [...container.querySelectorAll('.editor-slide-grid-item')].map((el) => el.dataset.id);
        if (prev.join(',') !== next.join(',')) {
          dragMoved = true;
          updateGridNumbers(container);
        }
      };

      const onUp = () => {
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
        document.body.classList.remove('editor-grid-dragging');
        if (!dragItem) return;
        dragItem.classList.remove('dragging');
        const order = dragMoved && block
          ? slideDragBlockOrder(container, '.editor-slide-grid-item', dragItem.dataset.id, block)
          : null;
        slideDragBlockEnd(container, '.editor-slide-grid-item');
        dragItem = null;
        block = null;
        if (dragMoved) {
          gridSuppressClick = true;
          if (order) commitSlideOrder(order);
          else commitGridOrder();
          setTimeout(() => { gridSuppressClick = false; }, 100);
        }
      };

      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
    });
  }

  /* Mehrere Folien verschieben (3.11.1, Urs 27.11.): Wird eine Folie gezogen, die zur
     Mehrfachauswahl gehört, wandern alle markierten als Block in ihrer bisherigen Reihenfolge
     an die Stelle der gezogenen Kachel. Die gezogene Kachel ist die Einfügemarke und trägt
     die Anzahl, die übrigen markierten bleiben halbtransparent an ihrem Platz. */
  function slideDragBlockStart(container, itemSel, dragItem) {
    const idx = SF.slides.findIndex((s) => s.id === dragItem.dataset.id);
    if (gridSelectedIndices.size < 2 || !gridSelectedIndices.has(idx)) return null;
    const ids = slideIdsAt([...gridSelectedIndices].sort((a, b) => a - b));
    if (ids.length < 2) return null;
    const set = new Set(ids);
    container.querySelectorAll(itemSel).forEach((el) => {
      if (el !== dragItem && set.has(el.dataset.id)) el.classList.add('slide-drag-companion');
    });
    dragItem.classList.add('slide-drag-lead');
    const badge = document.createElement('span');
    badge.className = 'slide-drag-count';
    badge.setAttribute('aria-hidden', 'true');
    badge.textContent = String(ids.length);
    dragItem.appendChild(badge);
    return ids;
  }

  function slideDragBlockEnd(container, itemSel) {
    container.querySelectorAll(itemSel).forEach((el) => el.classList.remove('slide-drag-companion', 'slide-drag-lead'));
    container.querySelectorAll('.slide-drag-count').forEach((el) => el.remove());
  }

  /** Neue Reihenfolge: an der Stelle der gezogenen Kachel steht der ganze Block. */
  function slideDragBlockOrder(container, itemSel, dragId, blockIds) {
    const set = new Set(blockIds);
    const out = [];
    container.querySelectorAll(itemSel).forEach((el) => {
      const id = el.dataset.id;
      if (id === dragId) out.push(...blockIds);
      else if (!set.has(id)) out.push(id);
    });
    return out;
  }

  /** Strg+Umschalt+Pfeil (3.11.1): markierte Folien um eine Stelle verschieben; Lücken bleiben,
      eine Folie am Rand oder direkt hinter einer blockierten bleibt stehen. Ein Rückgängig-Schritt. */
  function moveSelectedSlides(dir) {
    if (!SF.canEdit) return Promise.resolve();
    const ids = slideIdsAt(shortcutSlideIndices());
    return deckUi(null, () => {
      const order = SF.slides.map((s) => s.id);
      const set = new Set(ids);
      if (dir < 0) {
        for (let i = 1; i < order.length; i++) {
          if (set.has(order[i]) && !set.has(order[i - 1])) {
            const t = order[i - 1]; order[i - 1] = order[i]; order[i] = t;
          }
        }
      } else {
        for (let i = order.length - 2; i >= 0; i--) {
          if (set.has(order[i]) && !set.has(order[i + 1])) {
            const t = order[i + 1]; order[i + 1] = order[i]; order[i] = t;
          }
        }
      }
      return commitSlideOrderNow(order);
    });
  }

  function commitSlideOrder(newOrderIds) {
    return deckUi(null, () => commitSlideOrderNow(newOrderIds));
  }

  async function commitSlideOrderNow(newOrderIds) {
    const oldOrderIds = SF.slides.map((s) => s.id);
    if (JSON.stringify(newOrderIds) === JSON.stringify(oldOrderIds)) return;

    const currentId = SF.slides[SF.currentIndex] ? SF.slides[SF.currentIndex].id : null;
    const selectedIds = [...gridSelectedIndices]
      .map((i) => SF.slides[i] && SF.slides[i].id)
      .filter(Boolean);

    const before = await deckBegin();
    setSaveStatus('Speichere…');
    try {
      const res = await api('reorder_slides', { order: newOrderIds });
      SF.slides = res.slides;
      if (currentId) {
        const idx = SF.slides.findIndex((s) => s.id === currentId);
        if (idx >= 0) SF.currentIndex = idx;
      }
      gridSelectedIndices.clear();
      selectedIds.forEach((id) => {
        const idx = SF.slides.findIndex((s) => s.id === id);
        if (idx >= 0) gridSelectedIndices.add(idx);
      });
      setSaveStatus('Gespeichert');
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      mitlaufMelden(true);
      deckCommit(before);
    } catch (e) {
      setSaveStatus('Fehler', true);
      console.error(e);
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
    }
  }

  async function commitGridOrder() {
    const grid = document.getElementById('slideGrid');
    if (!grid) return;
    const newOrderIds = [...grid.querySelectorAll('.editor-slide-grid-item')].map((el) => el.dataset.id);
    await commitSlideOrder(newOrderIds);
  }

  async function switchToSlide(index, opts) {
    if (index === SF.currentIndex) return;
    if (play.el && !(opts && opts.keepPlay)) closePlayOverlay(false);
    SF.skipPreviewReload = true;
    await saveCurrentSlide(true);
    SF.skipPreviewReload = false;
    loadSlideIntoStage(index);
    updateFilmstripActive();
    const container = document.getElementById('slideFilmstrip');
    scrollIntoViewIfHidden(container, container?.querySelector('.filmstrip-item.active'));
  }

  function loadSlideIntoStage(index, skipHistoryReset) {
    hgModusBeenden();   // Verschieben des Hintergrunds gehört zur bisherigen Folie
    SF.currentIndex = index;
    const slide = SF.slides[index];
    if (!slide) return;
    if (window.SfSignForge) window.SfSignForge.refresh();
    /* In der Folienansicht folgt die Auswahl der geöffneten Folie; Strg/Umschalt-Klick
       in der Folienleiste erweitert sie, ohne die Folie zu wechseln. */
    if (SF.editorViewMode !== 'grid') {
      gridSelectedIndices.clear();
      gridSelectedIndices.add(index);
      gridLastClickedIndex = index;
    }
    // Hub-Adresse folgt der offenen Folie (Ctrl+R im Hub öffnet sie wieder, Urs 27.11.)
    if (window.SFAppOrt && !SF.templateMode) window.SFAppOrt.melde({ slide: index });

    // Alte Objekte entfernen (ausser Hintergrund + Transformer)
    getTopLevelNodes().forEach((n) => n.destroy());
    SF.layer.find('.sf-badge, .sf-guide').forEach((n) => n.destroy());
    deselect();

    const bg = slide.background || { type: 'color', value: '#111111' };
    SF.currentBackground = bg;
    applyBackgroundVisual(bg);

    /* Doppelte Kennungen heilen: Vor einer Korrektur im Renderer übernahmen Kopien
       eines Vorlagen-Schmucks die Kennung der Vorlage. Zwei Objekte mit derselben
       Kennung lassen sich in der Ebenenliste nicht auseinanderhalten — ein Klick wählte
       immer dasselbe. Beim nächsten Speichern ist die Folie dauerhaft in Ordnung. */
    (function () {
      const gesehen = new Set();
      (slide.objects || []).forEach((obj) => {
        const id = String(obj.id || '');
        if (id === '' || gesehen.has(id)) {
          obj.id = 'x' + Math.random().toString(36).slice(2, 9);
        }
        gesehen.add(String(obj.id));
      });
    })();

    (slide.objects || []).forEach((obj) => {
      const node = createNode(obj);
      node.name('sf-node');
      SF.layer.add(node);
      bindNodeEvents(node);
      updateAnimationBadge(node);
    });
    if (SF.transformer) SF.layer.add(SF.transformer);
    drawSafeMarginGuide();
    SF.layer.draw();

    if (SF.canEdit) {
      populateBackgroundControls(bg);
      setTransitionPickerValue(slide.transition || 'slide');
      document.getElementById('autoAdvanceInput').value = slide.autoAdvance || 0;
      setNotesText(slide.notes || '');
    }
    if (!skipHistoryReset) resetHistoryForCurrentSlide();
    updatePresentLinkOnSlideChange();
    mitlaufMelden(false);
    updateEditorContextTitle();
    renderLayersPanel();
    /* Die rechte Leiste gehört zur neuen Folie: `deselect()` ganz oben hat sie
       gezeichnet, als die alten Objekte schon weg und die neuen noch nicht da
       waren — die Effekt-Liste blieb darum leer, bis man auf die Folie klickte
       (Urs, 24.10.2026). */
    refreshPropsPanel();
    syncTemplatePickerSelection();
  }

  // ---------- Hintergrund ----------
  function applyBackgroundVisual(bg) {
    const bgLayer = document.getElementById('stageBgLayer');
    if (bgLayer) bgLayer.innerHTML = '';
    if (!SF.bgRect) return;

    if (bg.type === 'gradient') {
      const w = SF.meta.width, h = SF.meta.height;
      const angle = bg.angle || 0;
      const rad = (angle - 90) * Math.PI / 180;
      const dx = Math.cos(rad), dy = Math.sin(rad);
      const half = Math.sqrt(w * w + h * h) / 2;
      SF.bgRect.fillLinearGradientStartPoint({ x: w / 2 - dx * half, y: h / 2 - dy * half });
      SF.bgRect.fillLinearGradientEndPoint({ x: w / 2 + dx * half, y: h / 2 + dy * half });
      SF.bgRect.fillLinearGradientColorStops([0, bg.color1 || '#3a6c8d', 1, bg.color2 || '#87b42b']);
      SF.bgRect.fillPriority('linear-gradient');
      if (bgLayer) bgLayer.style.background = 'none';
    } else if (bg.type === 'image') {
      SF.bgRect.fillPriority('color');
      SF.bgRect.fill('rgba(0,0,0,0)');
      if (bgLayer) {
        const bf = bg.value ? normBildFilter(bg.bildFilter) : null;
        if (bf || hgAusschnitt(bg) || hgSpiegel(bg)) {
          /* Bildfilter (4.9.0) und Ausschnitt: Bild und Überlagerung als eigene Ebenen, CSS wie im HTML-Rendering;
             die Unschärfe folgt dem Zoom der Bühne (--sf-zoom, applyStageScale). */
          bgLayer.style.background = 'none';
          bgFilterEbenen(bgLayer, bg);
        } else {
          bgLayer.style.background = bg.value ? "center / cover no-repeat url('" + bg.value + "')" : 'none';
        }
      }
    } else if (bg.type === 'video') {
      SF.bgRect.fillPriority('color');
      SF.bgRect.fill('rgba(0,0,0,0)');
      if (bgLayer && bg.value) {
        bgLayer.style.background = 'none';
        bgVideoEbenen(bgLayer, bg);
      }
      if (SF.canEdit && bg.value && !bg.poster) standbildFuerHg(bg.value);
    } else if (bg.type === 'none') {
      SF.bgRect.fillPriority('color');
      SF.bgRect.fill('#111111');
      if (bgLayer) bgLayer.style.background = 'none';
    } else {
      SF.bgRect.fillPriority('color');
      SF.bgRect.fill(bg.value || '#111111');
      if (bgLayer) bgLayer.style.background = 'none';
    }
    refreshCanvas();
    videoBefehleStand();   // 4.18.1: Menüband-Befehle «Video» wirken auch aufs Hintergrund-Video
    /* 4.9.3: Reiter Medien › Hintergrund folgt dem Hintergrund der Folie (nicht während der eigenen Schieber). */
    if (SF.activeMediaSubtab === 'hintergrund' && !SF.bfHgSetzen) renderBildBearbeiten();
  }

  function bgFilterEbenen(bgLayer, bg) {
    const bf = normBildFilter(bg.bildFilter);
    const ha = hgAusschnitt(bg);
    let bild = bgLayer.querySelector('.stage-bg-bild');
    if (!bild || bild.dataset.src !== bg.value) {
      bgLayer.innerHTML = '';
      bild = document.createElement('div');
      bild.className = 'stage-bg-bild';
      bild.dataset.src = bg.value;
      bild.style.background = "center / cover no-repeat url('" + bg.value + "')";
      bgLayer.appendChild(bild);
    }
    ausschnittAufElement(bild, ha, 'backgroundPosition', hgSpiegel(bg));
    bild.style.filter = bgFilterCss(bf, ha);
    bgUeberEbene(bgLayer, bf);
  }

  /** Filter der Hintergrund-Ebene; Unschärfe in Folienpixeln: vor der Skalierung durch den Zoom teilen (SlideRenderer::hgUnschaerfe). */
  function bgFilterCss(bf, ha) {
    return bf ? bildFilterCss(bf, 'calc(' + (Math.round(bf.unschaerfe * 10000 / (ha ? ha.zoom : 100)) / 100) + 'px * var(--sf-zoom, 1))') : 'none';
  }

  /** Hintergrund-Video auf der Bühne (4.18.1): Standbild bei In (angehalten), Ausschnitt, Bildfilter und Überlagerung wie in der
      Präsentation (SlideRenderer::hgRevealRegel). Das Standbild `poster` zeigt sich, solange das Video noch lädt. */
  function bgVideoEbenen(bgLayer, bg) {
    let video = bgLayer.querySelector('video.stage-bg-video');
    if (!video || video.dataset.src !== bg.value) {
      bgLayer.innerHTML = '';
      video = document.createElement('video');
      video.className = 'stage-bg-video';
      video.dataset.src = bg.value;
      video.muted = true; video.playsInline = true; video.autoplay = true; video.preload = 'auto';
      video.setAttribute('aria-hidden', 'true');
      /* autoplay lädt auch auf dem iPad das Bild; sofort anhalten und auf In stellen. */
      video.addEventListener('play', () => { video.pause(); hgVideoAufIn(video); });
      video.addEventListener('loadedmetadata', () => hgVideoAufIn(video));
      /* 4.20.1: Video ohne Bild (Codec fehlt, z. B. Vivaldi/Chromium unter Linux: Dauer bekannt, Bild schwarz) oder nicht
         lesbar → Video ausblenden, Standbild als Fläche zeigen und es in der Statuszeile sagen, statt Schwarz. */
      const ohneBild = () => {
        if (video.dataset.ohneBild === '1' || !video.isConnected) return;
        video.dataset.ohneBild = '1';
        video.style.visibility = 'hidden';
        const p = (SF.currentBackground || {}).poster || video.poster;
        if (p) { bgLayer.style.background = "center / cover no-repeat url('" + p + "')"; }
        setSaveStatus(I.vid_no_picture || 'Video ohne Bild: Format wird von diesem Browser nicht abgespielt.', true);
      };
      video.addEventListener('error', ohneBild);
      video.addEventListener('loadeddata', () => { if (!video.videoWidth) ohneBild(); });
      video.src = bg.value;
      bgLayer.appendChild(video);
    }
    if (bg.poster) video.poster = bg.poster;
    const ha = hgAusschnitt(bg);
    ausschnittAufElement(video, ha, 'objectPosition', hgSpiegel(bg));
    const bf = normBildFilter(bg.bildFilter);
    video.style.filter = bgFilterCss(bf, ha);
    bgUeberEbene(bgLayer, bf);
    if (video.readyState >= 1) hgVideoAufIn(video);
  }

  function hgVideoAufIn(video) {
    const bg = SF.currentBackground;
    if (!bg || bg.type !== 'video' || bg.value !== video.dataset.src) return;
    const d = video.duration;
    let t = normVideoZeit(bg).vIn;
    if (Number.isFinite(d) && d > 0) t = Math.min(t, Math.max(0, d - 0.05));
    if (Math.abs(video.currentTime - t) > 0.02) { try { video.currentTime = t; } catch (e) { /* Metadaten fehlen noch */ } }
  }

  /** Überlagerung des Bildfilters über dem Hintergrund (Bild und Video). */
  function bgUeberEbene(bgLayer, bf) {
    let ueber = bgLayer.querySelector('.stage-bg-ueber');
    const farbe = bf ? bfUeber(bf) : null;
    if (farbe) {
      if (!ueber) {
        ueber = document.createElement('div');
        ueber.className = 'stage-bg-ueber';
        bgLayer.appendChild(ueber);
      }
      ueber.style.background = farbe;
    } else if (ueber) {
      ueber.remove();
    }
  }

  function isFillBgType(type) {
    return type === 'color' || type === 'gradient' || type === 'none';
  }

  function updateBgFillPreview(bg) {
    const swatch = document.getElementById('bgFillPreview');
    const wrap = document.getElementById('bgFillPreviewWrap');
    if (!swatch) return;
    if (bg.type === 'gradient') {
      const value = bg.value || ('linear-gradient(' + (bg.angle ?? 90) + 'deg, ' + (bg.color1 || '#3a6c8d') + ', ' + (bg.color2 || '#87b42b') + ')');
      swatch.style.background = value;
      swatch.classList.remove('is-none');
      if (wrap) wrap.title = I.bgGradient || I.slideBgPreview || '';
    } else if (bg.type === 'none') {
      swatch.style.background = '';
      swatch.classList.add('is-none');
      if (wrap) wrap.title = I.bgNonePreview || 'Kein Hintergrund';
    } else {
      swatch.style.background = bg.value || '#111111';
      swatch.classList.remove('is-none');
      if (wrap) wrap.title = I.bgColor || I.slideBgPreview || '';
    }
  }

  function syncBgPreviewPanels(bg) {
    const mediaPanel = document.querySelector('.ribbon-slide-bg-preview-inner, .ribbon-slide-bg-panel');
    const mediaSep = document.querySelector('.ribbon-slide-bg-sep-media');
    if (mediaPanel) mediaPanel.hidden = false;
    if (mediaSep) mediaSep.hidden = !(bg.type === 'image' || bg.type === 'video');
    document.querySelectorAll('.ribbon-slide-bg-preview-inner .bg-panel, .ribbon-slide-bg-panel .bg-panel').forEach((p) => {
      if (p.dataset.bgtype === 'fill') {
        p.hidden = !isFillBgType(bg.type);
      } else {
        p.hidden = p.dataset.bgtype !== bg.type;
      }
    });
    if (isFillBgType(bg.type)) updateBgFillPreview(bg);
  }

  function populateBackgroundControls(bg) {
    document.querySelectorAll('.bg-type-btn').forEach(b => b.classList.toggle('active', b.dataset.bgtype === bg.type));

    syncBgPreviewPanels(bg);

    document.getElementById('bgColorInput').value = bg.type === 'color' ? bg.value : (bg.type === 'gradient' ? (bg.color1 || '#3a6c8d') : '#111111');
    document.getElementById('bgGradColor1').value = bg.color1 || '#3a6c8d';
    document.getElementById('bgGradColor2').value = bg.color2 || '#87b42b';
    document.getElementById('bgGradAngle').value = bg.angle ?? 90;

    const imgWrap = document.getElementById('bgImagePreviewWrap');
    if (bg.type === 'image' && bg.value) {
      document.getElementById('bgImagePreview').src = bg.value;
      imgWrap.hidden = false;
    } else {
      imgWrap.hidden = true;
    }

    const vidWrap = document.getElementById('bgVideoPreviewWrap');
    if (bg.type === 'video' && bg.value) {
      document.getElementById('bgVideoPreview').src = bg.value;
      vidWrap.hidden = false;
    } else {
      vidWrap.hidden = true;
    }
  }

  function buildGradientBg() {
    const c1 = document.getElementById('bgGradColor1').value;
    const c2 = document.getElementById('bgGradColor2').value;
    const angle = parseInt(document.getElementById('bgGradAngle').value, 10) || 0;
    return { type: 'gradient', color1: c1, color2: c2, angle: angle, value: 'linear-gradient(' + angle + 'deg, ' + c1 + ', ' + c2 + ')' };
  }

  function updateSlideBgGradientPreview() {
    const c1 = document.getElementById('bgGradColor1')?.value || '#3a6c8d';
    const c2 = document.getElementById('bgGradColor2')?.value || '#87b42b';
    const angle = parseInt(document.getElementById('bgGradAngle')?.value, 10) || 0;
    const preview = document.getElementById('slideBgGradientPreview');
    const label = document.getElementById('bgGradAngleLabel');
    if (preview) preview.style.background = 'linear-gradient(' + angle + 'deg, ' + c1 + ', ' + c2 + ')';
    if (label) label.textContent = (I.angle || I.bgAngle || 'Winkel') + ' (' + angle + '°)';
  }

  function openSlideBgGradientModal() {
    const modal = document.getElementById('slideBgGradientModal');
    if (!modal) return;
    const bg = SF.currentBackground;
    const c1 = document.getElementById('bgGradColor1');
    const c2 = document.getElementById('bgGradColor2');
    const angle = document.getElementById('bgGradAngle');
    if (bg.type === 'gradient') {
      if (c1) c1.value = bg.color1 || '#3a6c8d';
      if (c2) c2.value = bg.color2 || '#87b42b';
      if (angle) angle.value = String(bg.angle ?? 90);
    }
    updateSlideBgGradientPreview();
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
  }

  function closeSlideBgGradientModal() {
    const modal = document.getElementById('slideBgGradientModal');
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function applySlideBgGradient() {
    SF.currentBackground = buildGradientBg();
    applyBackgroundVisual(SF.currentBackground);
    populateBackgroundControls(SF.currentBackground);
    updateCurrentTabSwatch();
    scheduleSave();
    closeSlideBgGradientModal();
  }

  function initSlideBgGradientModal() {
    const modal = document.getElementById('slideBgGradientModal');
    if (!modal || modal.dataset.wired === '1') return;
    modal.dataset.wired = '1';
    ['bgGradColor1', 'bgGradColor2', 'bgGradAngle'].forEach((id) => {
      document.getElementById(id)?.addEventListener('input', updateSlideBgGradientPreview);
    });
    document.getElementById('slideBgGradientModalClose')?.addEventListener('click', closeSlideBgGradientModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeSlideBgGradientModal();
    });
    document.getElementById('slideBgGradientModalApply')?.addEventListener('click', applySlideBgGradient);
    if (window.SFModalBackdrop) {
      window.SFModalBackdrop.bindDismiss(modal, closeSlideBgGradientModal);
    }
  }

  function setBgType(type) {
    document.querySelectorAll('.bg-type-btn').forEach(b => b.classList.toggle('active', b.dataset.bgtype === type));

    let bg;
    if (type === 'color') {
      bg = { type: 'color', value: document.getElementById('bgColorInput').value };
    } else if (type === 'gradient') {
      bg = buildGradientBg();
    } else if (type === 'image') {
      bg = SF.currentBackground.type === 'image' ? SF.currentBackground : { type: 'image', value: '' };
    } else if (type === 'none') {
      bg = { type: 'none' };
    } else {
      bg = SF.currentBackground.type === 'video' ? SF.currentBackground : { type: 'video', value: '' };
    }
    SF.currentBackground = bg;
    syncBgPreviewPanels(bg);
    applyBackgroundVisual(bg);
    updateCurrentTabSwatch();
    scheduleSave();
  }

  /* ---------- Standbild für Videos (4.17.3) ----------
     Urs 29.11.: «Film wird nicht dargestellt, wenigstens ein Symbolbild hinein.» Vorschaubilder (Filmstreifen, Folien-Wähler)
     zeigen statt <video> das Standbild `poster` (SlideRenderer::videoStandbildHtml), ohne Standbild ein Video-Symbol.
     Erzeugt wird es hier im Browser: Bild nach 1 s (bzw. 1/10 der Länge) per <video> + canvas, JPEG über upload.php wie
     «Neu speichern» in die Präsentation. Für neue und bestehende Videos ohne Standbild, einmal je Video und Sitzung;
     schlägt es fehl (Format, Zeitüberschreitung), bleibt das Symbol. */
  SF.standbilder = new Map();
  function videoStandbild(src, zeit) {
    if (!src) return Promise.resolve(null);
    /* 4.18.0: Standbild = Bild bei In (zeit > 0), sonst wie bisher nach 1 s bzw. 1/10 der Länge. */
    const bei = Number(zeit) > 0 ? Number(zeit) : 0;
    const schluessel = bei ? src + '@' + bei : src;
    if (SF.standbilder.has(schluessel)) return SF.standbilder.get(schluessel);
    const versuch = new Promise((ok) => {
      const v = document.createElement('video');
      let fertig = false;
      const ende = (wert) => {
        if (fertig) return;
        fertig = true;
        clearTimeout(uhr);
        try { v.removeAttribute('src'); v.load(); } catch (e) { /* egal */ }
        ok(wert);
      };
      const uhr = setTimeout(() => ende(null), 20000);
      v.muted = true; v.playsInline = true; v.preload = 'auto';
      v.addEventListener('error', () => ende(null), { once: true });
      v.addEventListener('loadeddata', () => {
        const d = v.duration;
        const ziel = bei ? (isFinite(d) && d > 0 ? Math.min(bei, Math.max(0, d - 0.05)) : bei) : ((isFinite(d) && d > 0) ? Math.min(1, d / 10) : 0.1);
        try { v.currentTime = ziel; } catch (e) { ende(null); }
      }, { once: true });
      v.addEventListener('seeked', () => {
        try {
          const vw = v.videoWidth, vh = v.videoHeight;
          if (!vw || !vh) { ende(null); return; }
          const f = Math.min(1, 960 / vw);
          const c = document.createElement('canvas');
          c.width = Math.round(vw * f); c.height = Math.round(vh * f);
          c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
          c.toBlob((bl) => ende(bl || null), 'image/jpeg', 0.85);
        } catch (e) { ende(null); }   // z. B. fremde Quelle (Leinwand gesperrt)
      }, { once: true });
      v.src = src;
    }).then(async (blob) => {
      if (!blob) return null;
      const roh = String(src).split(/[?#]/)[0].split('/').pop() || 'video';
      const name = decodeURIComponent(roh).replace(/\.[a-z0-9]+$/i, '').replace(/[^\w.-]+/g, '-').slice(0, 60) + '-standbild.jpg';
      const fd = new FormData();
      fd.append('id', SF.id);
      fd.append('kind', 'image');
      fd.append('csrf_token', SF.csrfToken);
      fd.append('name', name);
      fd.append('file', blob, name);
      const res = await fetch('upload.php', { method: 'POST', body: fd });
      const json = await res.json().catch(() => ({ ok: false }));
      return json.ok && json.url ? json.url : null;
    }).catch((e) => { console.error(e); return null; });
    SF.standbilder.set(schluessel, versuch);
    return versuch;
  }

  /* 4.18.0 Nachtrag B2: Video-Knoten, deren Standbild nicht erstellt werden konnte (Format, Zeitüberschreitung, fremde Quelle). */
  const VID_STILL_FEHLER = new WeakSet();

  /** neu = true (4.18.0, In geändert): vorhandenes Standbild ersetzen; das alte bleibt sichtbar, bis das neue da ist. */
  function standbildFuerKnoten(node, neu) {
    const src = node.getAttr('src');
    const vIn = normVideoZeit({ vIn: node.getAttr('vIn') }).vIn;
    videoStandbild(src, vIn).then((url) => {
      if (node.getAttr('src') !== src || !node.getLayer()) return;
      if (!url) {
        /* Fehler sichtbar: Statuszeile, Hinweis in Medien › Bild (mit Mouseover); Ausschnitt geht über die Video-Vorschau. */
        if (!src) return;
        VID_STILL_FEHLER.add(node);
        if (SF.selectedNode === node) {
          setSaveStatus(I.vid_still_failed || 'Standbild konnte nicht erstellt werden', true);
          if (SF.activeSideTab === 'media' && SF.activeMediaSubtab === 'bild') renderBildBearbeiten();
        }
        return;
      }
      VID_STILL_FEHLER.delete(node);
      if (neu ? normVideoZeit({ vIn: node.getAttr('vIn') }).vIn !== vIn : node.getAttr('poster')) return;
      if (node.getAttr('poster') === url) return;
      node.setAttr('poster', url);
      vidBildLaden(node);
      scheduleSave();
    });
  }

  /** Standbild des Hintergrund-Videos (4.17.3); 4.18.1: Bild bei In, neu = true (In geändert) ersetzt das vorhandene.
      Fehler sichtbar wie beim Video-Objekt (Statuszeile, Hinweis in Medien › Hintergrund). */
  function standbildFuerHg(src, neu) {
    const folie = (SF.slides[SF.currentIndex] || {}).id;
    const vIn = normVideoZeit(SF.currentBackground || {}).vIn;
    videoStandbild(src, vIn).then((url) => {
      const bg = SF.currentBackground;
      if (!bg || bg.type !== 'video' || bg.value !== src || (SF.slides[SF.currentIndex] || {}).id !== folie) return;
      if (!url) {
        SF.hgStillFehler = src;
        setSaveStatus(I.vid_still_failed || 'Standbild konnte nicht erstellt werden', true);
        if (SF.activeSideTab === 'media' && SF.activeMediaSubtab === 'hintergrund') renderBildBearbeiten();
        return;
      }
      if (SF.hgStillFehler === src) SF.hgStillFehler = null;
      if (neu ? normVideoZeit(bg).vIn !== vIn : bg.poster) return;
      if (bg.poster === url) return;
      SF.currentBackground = Object.assign({}, bg, { poster: url });
      const v = document.querySelector('#stageBgLayer video.stage-bg-video');
      if (v) v.poster = url;
      scheduleSave();
    });
  }

  async function uploadAsset(kind, src) {
    if (!src) return;
    setSaveStatus(src.mediaRef ? (SF.mediathekConfig?.i18n?.importing || 'Medium wird übernommen …') : 'Übernimmt ' + (kind === 'video' ? 'Video' : 'Bild') + ' aus FileForge…');
    try {
      const json = await storeMediaAsset(kind, src);
      const neu = { type: kind, value: json.url };
      if (src.mediaRef) neu.mediaRef = src.mediaRef;
      /* Mehrere Folien ausgewählt: auf alle (ein Rückgängig-Schritt). */
      if (hgAufAuswahl({ background: neu })) { closeSlideBgMediaModal(); return; }
      SF.currentBackground = neu;
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
      closeSlideBgMediaModal();
    } catch (e) {
      setSaveStatus(e.message || 'Die Datei liess sich nicht übernehmen.', true);
      console.error(e);
    }
  }

  function updateCurrentTabSwatch() {
    const slide = SF.slides[SF.currentIndex];
    if (!slide) return;
    const item = document.querySelector('.filmstrip-item[data-id="' + slide.id + '"]');
    if (!item) return;
    item.style.setProperty('--fs-color', slideBgColor({ background: SF.currentBackground }));
  }

  function updateSlideBgMediaModalPreview() {
    const preview = document.getElementById('slideBgMediaModalPreview');
    const removeBtn = document.getElementById('slideBgMediaModalRemove');
    const kind = SF.slideBgMediaModalKind;
    if (!preview || !kind) return;
    const bg = SF.currentBackground;
    const hasMedia = bg.type === kind && bg.value;
    if (!hasMedia) {
      preview.hidden = true;
      preview.innerHTML = '';
      if (removeBtn) removeBtn.disabled = true;
      syncSlideBgMediaModalSelection();
      return;
    }
    preview.hidden = false;
    if (removeBtn) removeBtn.disabled = false;
    if (kind === 'video') {
      preview.innerHTML = '<video src="' + escapeHtml(bg.value) + '" muted loop autoplay playsinline controls></video>';
    } else {
      preview.innerHTML = '<img src="' + escapeHtml(bg.value) + '" alt="">';
    }
    syncSlideBgMediaModalSelection();
  }

  function syncSlideBgMediaModalSelection() {
    const grid = document.getElementById('slideBgMediaModalExistingGrid');
    if (!grid) return;
    const current = (SF.currentBackground && SF.currentBackground.type === SF.slideBgMediaModalKind)
      ? (SF.currentBackground.value || '')
      : '';
    grid.querySelectorAll('[data-url]').forEach((btn) => {
      btn.classList.toggle('is-selected', !!current && btn.dataset.url === current);
      btn.setAttribute('aria-pressed', btn.classList.contains('is-selected') ? 'true' : 'false');
    });
  }

  let slideBgMediaModalLoadSeq = 0;

  async function loadSlideBgMediaModalExisting(kind) {
    const section = document.getElementById('slideBgMediaModalExisting');
    const grid = document.getElementById('slideBgMediaModalExistingGrid');
    const emptyEl = document.getElementById('slideBgMediaModalExistingEmpty');
    const titleEl = document.getElementById('slideBgMediaModalExistingTitle');
    const mediaKind = kind === 'video' ? 'video' : 'image';
    if (!section || !grid || !emptyEl) return;

    const seq = ++slideBgMediaModalLoadSeq;
    if (titleEl) {
      titleEl.textContent = I.slideMediaExisting || 'Aus dieser Präsentation';
    }
    section.hidden = false;
    grid.innerHTML = '';
    emptyEl.hidden = true;
    emptyEl.textContent = I.slideMediaExistingEmpty || 'Noch keine passenden Medien in dieser Präsentation.';

    let items = [];
    try {
      const res = await api('list_media');
      if (seq !== slideBgMediaModalLoadSeq) return;
      items = (res.items || []).filter((item) => item.kind === mediaKind);
    } catch (err) {
      if (seq !== slideBgMediaModalLoadSeq) return;
      items = [];
    }

    if (seq !== slideBgMediaModalLoadSeq) return;

    if (!items.length) {
      emptyEl.hidden = false;
      return;
    }

    const current = (SF.currentBackground && SF.currentBackground.type === mediaKind)
      ? (SF.currentBackground.value || '')
      : '';

    grid.innerHTML = items.map((item) => {
      const selected = current && item.url === current;
      const label = escapeHtml(item.filename || (mediaKind === 'video' ? 'Video' : 'Bild'));
      const thumb = mediaKind === 'video'
        ? '<span class="slide-bg-media-modal-existing-thumb slide-bg-media-modal-existing-thumb--video">' +
            '<span class="slide-bg-media-modal-existing-play" aria-hidden="true"></span>' +
            '<video src="' + escapeHtml(item.url) + '" muted preload="metadata" playsinline></video>' +
            '<span class="slide-bg-media-modal-existing-name">' + label + '</span>' +
          '</span>'
        : '<img src="' + escapeHtml(item.url) + '" alt="">';
      return '<button type="button" class="slide-bg-media-modal-existing-item' + (selected ? ' is-selected' : '') + '" data-url="' + escapeHtml(item.url) + '" role="listitem" aria-pressed="' + (selected ? 'true' : 'false') + '" title="' + label + '">' +
        thumb +
        '</button>';
    }).join('');
  }

  function applySlideBgMediaFromLibrary(url) {
    const kind = SF.slideBgMediaModalKind === 'video' ? 'video' : 'image';
    if (!url) return;
    if (hgAufAuswahl({ background: { type: kind, value: url } })) { closeSlideBgMediaModal(); return; }
    setBgType(kind);
    SF.currentBackground = { type: kind, value: url };
    applyBackgroundVisual(SF.currentBackground);
    populateBackgroundControls(SF.currentBackground);
    updateCurrentTabSwatch();
    scheduleSave();
    closeSlideBgMediaModal();
  }

  function openSlideBgMediaModal(kind) {
    if (!SF.canEdit) return;
    const modal = document.getElementById('slideBgMediaModal');
    if (!modal) return;
    const mediaKind = kind === 'video' ? 'video' : 'image';
    SF.slideBgMediaModalKind = mediaKind;
    const title = document.getElementById('slideBgMediaModalTitle');
    if (title) title.textContent = mediaKind === 'video' ? (I.bgVideo || 'Video') : (I.bgImage || 'Bild');
    const existing = document.getElementById('slideBgMediaModalExisting');
    if (existing) existing.hidden = false;
    updateSlideBgMediaModalPreview();
    loadSlideBgMediaModalExisting(mediaKind);
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
  }

  function closeSlideBgMediaModal() {
    const modal = document.getElementById('slideBgMediaModal');
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
    SF.slideBgMediaModalKind = null;
  }

  function initSlideBgMediaModal() {
    const modal = document.getElementById('slideBgMediaModal');
    if (!modal || modal.dataset.wired === '1') return;
    modal.dataset.wired = '1';
    document.getElementById('slideBgMediaModalClose')?.addEventListener('click', closeSlideBgMediaModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeSlideBgMediaModal();
    });
    document.getElementById('slideBgMediaModalBrowse')?.addEventListener('click', async () => {
      const kind = SF.slideBgMediaModalKind === 'video' ? 'video' : 'image';
      const src = await pickMediaSource(kind);
      if (!src) return;
      await uploadAsset(kind, src);
    });
    document.getElementById('slideBgMediaModalRemove')?.addEventListener('click', () => {
      const kind = SF.slideBgMediaModalKind;
      if (kind === 'video') {
        SF.currentBackground = { type: 'video', value: '' };
      } else {
        SF.currentBackground = { type: 'image', value: '' };
      }
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
      updateSlideBgMediaModalPreview();
    });
    document.getElementById('slideBgMediaModalLibrary')?.addEventListener('click', async () => {
      const kind = SF.slideBgMediaModalKind === 'video' ? 'video' : 'image';
      const L = SF.mediathekConfig?.i18n || {};
      const src = await chooseLibraryMedia(kind === 'video' ? ['video'] : ['bild'],
        { aktionen: [{ id: 'hintergrund', label: L.actionBackground || 'Als Hintergrund', icon: 'bild', primaer: true }] });
      if (!src) return;
      await uploadAsset(kind, src);
    });
    document.getElementById('slideBgMediaModalExistingGrid')?.addEventListener('click', (e) => {
      const btn = e.target.closest('.slide-bg-media-modal-existing-item[data-url]');
      if (!btn || !modal.contains(btn)) return;
      applySlideBgMediaFromLibrary(btn.dataset.url);
    });
    if (window.SFModalBackdrop) {
      window.SFModalBackdrop.bindDismiss(modal, closeSlideBgMediaModal);
    }
  }

  async function duplicateSlide(index) {
    await duplicateSlides(slideActionIndices(index));
  }

  /** Mehrere Folien duplizieren — ein Schritt im Verlauf. Von hinten nach vorn,
      damit die Kopien die noch offenen Nummern nicht verschieben. */
  function duplicateSlides(indices) {
    const ids = slideIdsAt(indices);
    return deckUi('duplicate_slide', () => duplicateSlidesNow(slideIndicesOf(ids)));
  }

  async function duplicateSlidesNow(indices) {
    if (!indices.length) return;
    const before = await deckBegin();
    try {
      setSaveStatus('Speichere…');
      for (const i of [...indices].sort((a, b) => b - a)) {
        const res = await api('duplicate_slide', { index: i });
        SF.slides = res.slides;
      }
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      setSaveStatus('Gespeichert');
      mitlaufMelden(true);
    } catch (e) {
      setSaveStatus('Fehler', true);
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
    deckCommit(before);
  }

  /** Knopf an einer Folie: Gehört sie zur Mehrfachauswahl, gilt die ganze Auswahl. */
  function slideActionIndices(index) {
    if (index < 0) return [];
    const sel = shortcutSlideIndices();
    return sel.length > 1 && sel.includes(index) ? sel : [index];
  }

  function suggestedLayoutKey(slide) {
    const raw = (slideDisplayLabel(slide) || '').toLowerCase();
    const key = raw.replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 48);
    return key || 'slide';
  }

  async function importSlideToLayoutSet(index) {
    if (!SF.canImportSlideToSet || !SF.importLayoutSetId) return;
    const slide = SF.slides[index];
    if (!slide) return;
    const defaultKey = suggestedLayoutKey(slide);
    const layoutKey = await SFDialog.prompt(I.importSlideToSetPrompt || 'Layout-Schlüssel:', defaultKey);
    if (layoutKey === null) return;
    await deckUi('import_slide_to_layout_set', async () => {
      const idx = SF.slides.findIndex((s) => s.id === slide.id);
      if (idx < 0) return;
      try {
        setSaveStatus('Speichere…');
        const res = await api('import_slide_to_layout_set', {
          index: idx,
          layout_set_id: SF.importLayoutSetId,
          layout_key: layoutKey.trim(),
        });
        setSaveStatus(res.message || I.importSlideToSetDone || 'Gespeichert');
      } catch (e) {
        setSaveStatus('Fehler', true);
        await SFDialog.alert(e.message || 'Import fehlgeschlagen.');
        console.error(e);
      }
    });
  }

  async function deleteSlide(index) {
    await deleteSlides(slideActionIndices(index));
  }

  /** Eine oder mehrere Folien löschen (Urs 27.11.: «kann ich auch mehrere Folien gleichzeitig löschen?»).
      Die letzte Folie bleibt; rückgängig mit Strg+Z. */
  async function deleteSlides(indices) {
    indices = [...new Set(indices)].filter((i) => i >= 0 && i < SF.slides.length).sort((a, b) => a - b);
    if (!indices.length) return;
    if (indices.length >= SF.slides.length) {
      await SFDialog.alert(SF.slides.length <= 1
        ? 'Die letzte verbleibende Folie kann nicht gelöscht werden.'
        : 'Alle Folien zu löschen geht nicht: Mindestens eine Folie muss bleiben.');
      return;
    }
    const frage = indices.length === 1
      ? 'Diese Folie wirklich löschen?'
      : (I.deleteSlidesConfirm || '{n} Folien löschen?').replace('{n}', String(indices.length));
    /* Steht die Rückfrage schon, löst eine weitere Entf-Taste keine zweite aus. */
    if (SF.deleteAsking) return;
    SF.deleteAsking = true;
    let ja = false;
    try {
      ja = await SFDialog.confirm(frage, { danger: true });
    } finally {
      SF.deleteAsking = false;
    }
    if (!ja) return;
    const ids = slideIdsAt(indices);
    await deckUi('delete_slide', () => deleteSlidesNow(ids));
  }

  async function deleteSlidesNow(ids) {
    const indices = slideIndicesOf(ids).sort((a, b) => a - b);
    if (!indices.length || indices.length >= SF.slides.length) return;
    const before = await deckBegin();
    const currentId = currentSlideId();
    const removedIds = new Set(ids);
    try {
      setSaveStatus('Speichere…');
      /* Von hinten nach vorn, sonst verschieben sich die Nummern der noch zu löschenden Folien. */
      for (const i of [...indices].reverse()) {
        const res = await api('delete_slide', { index: i });
        SF.slides = res.slides;
      }
      setSaveStatus('Gespeichert');
    } catch (e) {
      setSaveStatus('Fehler', true);
      await SFDialog.alert(e.message || 'Folie konnte nicht gelöscht werden.');
      console.error(e);
    }
    if (SF.currentIndex >= SF.slides.length) SF.currentIndex = SF.slides.length - 1;
    await afterDeckChange(removedIds.has(currentId) ? null : currentId);
    deckCommit(before);
  }

  async function toggleSlidePresentDisabled(index) {
    if (index < 0) return;
    const ids = slideIdsAt([index]);
    return deckUi('toggle_present:' + (ids[0] || ''), () => deckInhalt(ids, async () => {
      setSaveStatus('Speichere…');
      const i = slideIndicesOf(ids)[0];
      if (i === undefined) return;
      const res = await api('toggle_slide_present_disabled', { index: i });
      SF.slides = res.slides;
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      setSaveStatus('Gespeichert');
      mitlaufMelden(true);
    }));
  }

  // ---------- Slide grid (Raster-Ansicht) ----------
  const gridSelectedIndices = new Set();
  let gridLastClickedIndex = null;
  let gridSuppressClick = false;
  let gridThumbSaveTimer = null;
  let gridThumbSliderBound = false;

  function gridThumbMinPx() {
    return SF.gridThumbMin || 168;
  }

  function applyGridThumbMin(px, opts = {}) {
    const min = Math.max(100, Math.min(360, Math.round(px) || 168));
    SF.gridThumbMin = min;
    const grid = document.getElementById('slideGrid');
    if (grid) grid.style.setProperty('--grid-thumb-min', min + 'px');
    const slider = document.getElementById('gridThumbSizeSlider');
    const label = document.getElementById('gridThumbSizeLabel');
    if (slider && !opts.fromSlider) slider.value = String(min);
    if (label) label.textContent = min + ' px';
    if (opts.rerender !== false && SF.editorViewMode === 'grid') renderSlideGrid();
    if (opts.save) scheduleGridThumbSave();
  }

  function scheduleGridThumbSave() {
    if (gridThumbSaveTimer) clearTimeout(gridThumbSaveTimer);
    gridThumbSaveTimer = setTimeout(saveGridThumbMin, 400);
  }

  async function saveGridThumbMin() {
    try {
      const res = await fetch('user_api.php?action=set_editor_grid_thumb_min', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ csrf_token: SF.csrfToken, thumb_min: gridThumbMinPx() }),
      });
      const data = await res.json();
      if (data.thumb_min) applyGridThumbMin(data.thumb_min, { save: false, rerender: false });
    } catch (e) {
      console.error(e);
    }
  }

  /* Ctrl/Cmd + Mausrad (auch Zwei-Finger-Zoom am Trackpad) zoomt die Folie bzw. die Miniaturen
     der Rasteransicht statt der ganzen Seite (Urs 27.11.2026). */
  function initCtrlWheelZoom() {
    const onWheel = (ev, grid) => {
      if (!(ev.ctrlKey || ev.metaKey) || !ev.deltaY) return;
      ev.preventDefault();
      const dir = ev.deltaY < 0 ? 1 : -1;
      if (grid) applyGridThumbMin(gridThumbMinPx() + dir * 16, { save: true });
      else zoomBy(dir * 10);
    };
    document.getElementById('stageWrap')?.addEventListener('wheel', (ev) => onWheel(ev, false), { passive: false });
    document.getElementById('slideGrid')?.addEventListener('wheel', (ev) => onWheel(ev, true), { passive: false });
    /* Klick aufs Mausrad (mittlere Taste) setzt zurück: Folie auf «Einpassen», Raster auf Standardgrösse (Urs 27.11.). */
    const onMiddle = (ev, grid) => {
      if (ev.button !== 1) return;
      ev.preventDefault();
      if (ev.type !== 'mousedown') return;
      if (grid) applyGridThumbMin(168, { save: true });
      else zoomFit();
    };
    ['mousedown', 'auxclick'].forEach((t) => {
      document.getElementById('stageWrap')?.addEventListener(t, (ev) => onMiddle(ev, false));
      document.getElementById('slideGrid')?.addEventListener(t, (ev) => onMiddle(ev, true));
    });
  }

  function initGridThumbSlider() {
    if (gridThumbSliderBound) return;
    const slider = document.getElementById('gridThumbSizeSlider');
    if (!slider) return;
    gridThumbSliderBound = true;
    applyGridThumbMin(gridThumbMinPx(), { save: false, rerender: false });
    slider.addEventListener('input', () => {
      applyGridThumbMin(parseInt(slider.value, 10) || 168, { fromSlider: true, save: true });
    });
  }

  function transitionOptionLabel(value) {
    const opt = transitionOption(value);
    return opt ? opt.label : (value || 'slide');
  }

  function transitionOption(value) {
    const v = value || 'slide';
    return TRANSITION_OPTIONS.find((o) => o.value === v)
      || TRANSITION_OPTIONS.find((o) => o.value === 'slide')
      || TRANSITION_OPTIONS[0];
  }

  function gridSlideMetaHtml(slide, index) {
    const opt = transitionOption(slide.transition);
    const label = opt.label || (slide.transition || 'slide');
    const icon = opt.icon || TRANSITION_ICONS.slide;
    const aa = Math.max(0, parseInt(slide.autoAdvance, 10) || 0);
    const timeText = aa > 0 ? (aa + 's') : '—';
    return '<div class="editor-slide-grid-meta">' +
      '<span class="editor-slide-grid-id">' + (index + 1) + '</span>' +
      '<span class="editor-slide-grid-sep" aria-hidden="true">|</span>' +
      '<span class="editor-slide-grid-effect-icon" title="' + escapeHtml(I.transitionTitle || 'Übergang') + ': ' + escapeHtml(label) + '" aria-hidden="true">' + icon + '</span>' +
      '<span class="editor-slide-grid-sep" aria-hidden="true">|</span>' +
      '<span class="editor-slide-grid-autoadvance" title="' + escapeHtml(I.autoAdvanceLabel || 'Zeit') + '">' + escapeHtml(timeText) + '</span>' +
      '<span class="editor-slide-grid-effect-label" title="' + escapeHtml(label) + '">' + escapeHtml(label) + '</span>' +
    '</div>';
  }

  function gridCellScale() {
    const min = gridThumbMinPx();
    const grid = document.getElementById('slideGrid');
    if (!grid || !grid.clientWidth) return min / SF.meta.width;
    const gap = 14;
    const cols = Math.max(1, Math.floor((grid.clientWidth + gap) / (min + gap)));
    const cellW = (grid.clientWidth - (cols - 1) * gap) / cols;
    return Math.max(80, cellW) / SF.meta.width;
  }

  function syncEditorViewModeUi() {
    const isGrid = SF.editorViewMode === 'grid';
    const canvasArea = document.getElementById('canvasArea');
    const slideView = document.getElementById('canvasSlideView');
    const gridView = document.getElementById('canvasGridView');
    const gridBtn = document.getElementById('slideGridViewBtn');
    if (canvasArea) canvasArea.classList.toggle('grid-view-active', isGrid);
    if (slideView) slideView.hidden = isGrid;
    if (gridView) gridView.hidden = !isGrid;
    if (gridBtn) gridBtn.classList.toggle('active', isGrid);
    syncApplyTransitionSelectedVisibility();
  }

  function setEditorViewMode(mode) {
    const next = mode === 'grid' ? 'grid' : 'slide';
    if (next === SF.editorViewMode) return;
    if (next === 'grid') {
      if (!document.getElementById('canvasGridView')) return;
      gridSelectedIndices.clear();
      gridSelectedIndices.add(SF.currentIndex);
      gridLastClickedIndex = SF.currentIndex;
      syncRibbonTransitionFieldsFromSlide(SF.currentIndex);
      initGridThumbSlider();
      SF.editorViewMode = 'grid';
      applyGridThumbMin(gridThumbMinPx(), { save: false, rerender: false });
      syncEditorViewModeUi();
      renderSlideGrid();
      if (window.SFRibbon?.setTab) window.SFRibbon.setTab('design');
      persistEditorUi({ viewMode: 'grid' });
      return;
    }
    SF.editorViewMode = 'slide';
    syncEditorViewModeUi();
    syncRibbonTransitionFieldsFromSlide(SF.currentIndex);
    updateGridSelectionUi();
    persistEditorUi({ viewMode: 'slide' });
  }

  function toggleSlideGridView() {
    setEditorViewMode(SF.editorViewMode === 'grid' ? 'slide' : 'grid');
  }

  function openSlideGridView() {
    setEditorViewMode('grid');
  }

  function closeSlideGridView() {
    setEditorViewMode('slide');
  }

  function ribbonAutoAdvanceValue() {
    const el = document.getElementById('autoAdvanceInput');
    return el ? Math.max(0, parseInt(el.value, 10) || 0) : 0;
  }

  function syncRibbonTransitionFieldsFromSlide(index) {
    const slide = SF.slides[index];
    if (!slide || !SF.canEdit) return;
    setTransitionPickerValue(slide.transition || 'slide');
    const aa = document.getElementById('autoAdvanceInput');
    if (aa) aa.value = slide.autoAdvance || 0;
  }

  function updateGridSelectionUi() {
    const info = document.getElementById('slideGridSelectionInfo');
    const applyBtn = document.getElementById('applyTransitionSelectedBtn');
    const n = gridSelectedIndices.size;
    const tpl = SF.i18n.slideGridSelected || '{n} ausgewählt';
    if (info) info.textContent = tpl.replace('{n}', String(n));
    if (window.SfSignForge) {   // 4.61.0: Gruppen-Symbole (Bilden, in Gruppe legen, Auflösen)
      window.SfSignForge.refresh();
      window.SfSignForge.gridLeiste(document.getElementById('slideGridGruppen'));
    }
    if (applyBtn) {
      applyBtn.disabled = n === 0 || !SF.canEdit;
    }
  }

  /** 4.60.0: Gruppe aus dem Reiter «SignForge» an Kachel/Filmstreifen-Eintrag: Farbrahmen um die Folie und Namensschild. */
  function sgMarkeAnwenden(karte, slide, thumbSel) {
    const m = window.SfSignForge && window.SfSignForge.marke ? window.SfSignForge.marke(slide) : null;
    if (!m) return;
    karte.classList.add('has-sg-gruppe');
    karte.style.setProperty('--sg-grp', m.farbe);
    const th = karte.querySelector(thumbSel);
    if (!th) return;
    const b = document.createElement('span');
    b.className = 'sf-grid-gruppe';
    b.textContent = m.name;
    b.title = 'Gruppe «' + m.name + '» (' + m.art + ')';
    th.appendChild(b);
  }


  /* 4.69.3: Raster-Miniaturen: Massstab und Seitenverhältnis aus der tatsächlichen Breite der Kachel (nicht aus der Rechnung über die Spalten),
     damit Rahmen/Striche rechts und unten nicht abgeschnitten werden und sich beim Ändern der Miniatur-Grösse Breite und Höhe gleich ändern. */
  function gridThumbsEinpassen() {
    const grid = document.getElementById('slideGrid');
    if (!grid || !SF.meta || !SF.meta.width) return;
    grid.querySelectorAll('.editor-slide-grid-thumb').forEach((th) => {
      const w = th.clientWidth;
      if (w < 40) return;
      th.style.aspectRatio = SF.meta.width + ' / ' + SF.meta.height;
      const sc = th.querySelector('.filmstrip-thumb-scale');
      if (sc) sc.style.transform = 'scale(' + (w / SF.meta.width) + ')';
    });
    if (!grid.dataset.roThumbs && window.ResizeObserver) {
      grid.dataset.roThumbs = '1';
      let last = grid.clientWidth;
      new ResizeObserver(() => {
        if (grid.clientWidth !== last) { last = grid.clientWidth; gridThumbsEinpassen(); }
      }).observe(grid);
    }
  }

  function renderSlideGrid() {
    const grid = document.getElementById('slideGrid');
    if (!grid) return;
    const scale = gridCellScale();
    /* Bildlauf halten wie im Filmstreifen (kein Springen an den Anfang beim Löschen/Verschieben). */
    const gridScroller = grid.closest('.editor-slide-grid-scroll') || grid;
    const keepGridScroll = gridScroller.scrollTop;
    grid.innerHTML = '';
    SF.slides.forEach((slide, i) => {
      const thumb = SF.thumbnails[slide.id] || {};
      const presentOff = !!slide.presentDisabled;
      const card = document.createElement('div');
      card.setAttribute('role', 'button');
      card.tabIndex = 0;
      card.className = 'editor-slide-grid-item'
        + (gridSelectedIndices.has(i) ? ' selected' : '')
        + (i === SF.currentIndex ? ' is-current' : '')
        + (presentOff ? ' is-present-disabled' : '');
      card.dataset.index = String(i);
      card.dataset.id = slide.id;
      const actionsHtml = SF.canEdit
        ? '<span class="editor-slide-grid-actions">' +
            '<button type="button" class="tab-action' + (presentOff ? ' is-present-off' : '') + '" data-act="toggle-present" title="' +
              (presentOff ? (SF.i18n.slidePresentEnabled || 'Beim Präsentieren einblenden') : (SF.i18n.togglePresentDisabled || 'Beim Präsentieren überspringen')) + '">' +
              (presentOff ? '◉' : '⊘') + '</button>' +
            '<button type="button" class="tab-action" data-act="dup" title="' + (SF.i18n.duplicateSlide || 'Duplizieren') + '">⧉</button>' +
            (SF.canImportSlideToSet
              ? '<button type="button" class="tab-action" data-act="to-set" title="' + escapeHtml(I.importSlideToSet || 'In Set') + '">→</button>'
              : '') +
            (SF.slides.length > 1 ? '<button type="button" class="tab-action" data-act="del" title="' + (SF.i18n.deleteSlide || 'Löschen') + '">✕</button>' : '') +
          '</span>'
        : '';
      card.innerHTML =
        '<div class="editor-slide-grid-thumb">' +
          actionsHtml +
          '<div class="filmstrip-thumb-scale" style="width:' + SF.meta.width + 'px;height:' + SF.meta.height + 'px;transform:scale(' + scale + ');">' +
            (thumb.html || '') +
          '</div>' +
        '</div>' +
        gridSlideMetaHtml(slide, i);
      sgMarkeAnwenden(card, slide, '.editor-slide-grid-thumb');
      card.addEventListener('mousedown', (e) => {
        /* Shift/Ctrl: Browser-Textselektion in Miniaturen unterbinden */
        if (e.shiftKey || e.ctrlKey || e.metaKey) e.preventDefault();
      });
      card.addEventListener('click', (e) => {
        if (gridSuppressClick) return;
        if (e.target.closest('[data-act]')) return;
        if (e.detail === 2) {
          switchToSlide(i);
          closeSlideGridView();
          return;
        }
        handleGridSelectionClick(e, i);
      });
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (e.target.closest('[data-act]')) return;
          handleGridSelectionClick(e, i);
        }
      });
      if (SF.canEdit) {
        const togglePresentBtn = card.querySelector('[data-act="toggle-present"]');
        if (togglePresentBtn) togglePresentBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          toggleSlidePresentDisabled(i);
        });
        const dupBtn = card.querySelector('[data-act="dup"]');
        if (dupBtn) dupBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          duplicateSlide(i);
        });
        const toSetBtn = card.querySelector('[data-act="to-set"]');
        if (toSetBtn) toSetBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          importSlideToLayoutSet(i);
        });
        const delBtn = card.querySelector('[data-act="del"]');
        if (delBtn) delBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          deleteSlide(i);
        });
      }
      grid.appendChild(card);
    });
    gridScroller.scrollTop = keepGridScroll;
    gridThumbsEinpassen();
    bindGridReorder(grid);
    updateGridSelectionUi();
  }

  function handleGridSelectionClick(e, index) {
    e.preventDefault();
    window.getSelection()?.removeAllRanges();
    if (e.shiftKey && gridLastClickedIndex !== null) {
      const a = Math.min(gridLastClickedIndex, index);
      const b = Math.max(gridLastClickedIndex, index);
      for (let i = a; i <= b; i++) gridSelectedIndices.add(i);
    } else if (e.ctrlKey || e.metaKey) {
      if (gridSelectedIndices.has(index)) gridSelectedIndices.delete(index);
      else gridSelectedIndices.add(index);
      gridLastClickedIndex = index;
    } else {
      gridSelectedIndices.clear();
      gridSelectedIndices.add(index);
      gridLastClickedIndex = index;
    }
    syncRibbonTransitionFieldsFromSlide(index);
    document.querySelectorAll('.editor-slide-grid-item').forEach((el) => {
      const idx = parseInt(el.dataset.index, 10);
      el.classList.toggle('selected', gridSelectedIndices.has(idx));
    });
    updateGridSelectionUi();
    /* Raster und Filmstreifen gleich (3.12.22, Urs 27.11.: «Grid und Filmstreifen sind nicht gleich mit der Markierung»):
       die zuletzt angeklickte Folie wird auch die offene Folie; die Auswahl im Raster bleibt. */
    if (gridSelectedIndices.has(index) && index !== SF.currentIndex) {
      switchToSlide(index).then(() => updateFilmstripSelection()).catch(() => {});
    } else {
      updateFilmstripSelection();
    }
  }

  async function applyTransitionToIndices(indices) {
    if (!indices.length) return;
    const transition = getTransitionValue();
    const autoAdvance = ribbonAutoAdvanceValue();
    const ids = slideIdsAt(indices);
    return deckUi('apply_transition:' + ids.join(','), () => deckInhalt(ids, async () => {
      setSaveStatus('Speichere…');
      try {
        const res = await api('apply_transition_slides', { indices: slideIndicesOf(ids), transition, autoAdvance });
        SF.slides = res.slides;
        setSaveStatus('Gespeichert');
        if (SF.editorViewMode === 'grid') renderSlideGrid();
        await renderSlideFilmstrip();
        syncRibbonTransitionFieldsFromSlide(SF.currentIndex);
        mitlaufMelden(true);
      } catch (err) {
        setSaveStatus('Fehler beim Speichern');
      }
    }));
  }

  async function applyTransitionSelectedFromRibbon() {
    if (SF.editorViewMode === 'grid') {
      await applyTransitionToIndices([...gridSelectedIndices]);
      return;
    }
    await applyTransitionToIndices([SF.currentIndex]);
  }

  async function applyTransitionAllFromRibbon() {
    const transition = getTransitionValue();
    const autoAdvance = ribbonAutoAdvanceValue();
    setSaveStatus('Speichere…');
    try {
      const res = await api('apply_transition_all', { transition, autoAdvance });
      SF.slides = res.slides;
      setSaveStatus('Gespeichert');
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      await renderSlideFilmstrip();
      mitlaufMelden(true);
    } catch (e) {
      setSaveStatus('Fehler beim Speichern');
    }
  }

  // ---------- Shape creation / conversion ----------
  function defaultIconColor() {
    return SF.brandColors[0]?.hex || '#3a6c8d';
  }

  function isIconSrc(src) {
    if (!src) return false;
    const match = String(src).match(/[?&]file=([^&]+)/);
    if (!match) return false;
    try {
      return /^ic_.*\.svg$/i.test(decodeURIComponent(match[1]));
    } catch {
      return /^ic_.*\.svg$/i.test(match[1]);
    }
  }

  function isClipartIconId(iconId) {
    return String(iconId || '').startsWith('oc:');
  }

  function assetFilenameFromSrc(src) {
    if (!src) return '';
    const match = String(src).match(/[?&]file=([^&]+)/);
    if (!match) return '';
    try {
      return decodeURIComponent(match[1]);
    } catch {
      return match[1];
    }
  }

  function isIconObject(obj) {
    if (isClipartIconId(obj?.iconId)) return false;
    return !!(obj?.iconId || isIconSrc(obj?.src));
  }

  function iconDisplaySrc(src, iconColor) {
    if (!src || !iconColor) return src;
    return src + (src.includes('?') ? '&' : '?') + 'color=' + encodeURIComponent(iconColor);
  }

  function measureImageNaturalSize(src) {
    return new Promise((resolve, reject) => {
      if (!src) {
        reject(new Error('no src'));
        return;
      }
      const img = new Image();
      img.onload = () => {
        const w = img.naturalWidth || img.width || 0;
        const h = img.naturalHeight || img.height || 0;
        if (w > 0 && h > 0) resolve({ w, h, image: img });
        else reject(new Error('no dimensions'));
      };
      img.onerror = () => reject(new Error('load failed'));
      img.src = src;
    });
  }

  function fitImageInsertSize(naturalW, naturalH, opts = {}) {
    const maxW = opts.maxW ?? 480;
    const maxH = opts.maxH ?? 480;
    const minLongest = opts.minLongest ?? 80;
    const fallback = opts.fallback ?? { w: 400, h: 240 };
    if (!naturalW || !naturalH) return { ...fallback };

    let w = naturalW;
    let h = naturalH;
    const down = Math.min(maxW / w, maxH / h, 1);
    w = Math.round(w * down);
    h = Math.round(h * down);
    const longest = Math.max(w, h);
    if (longest > 0 && longest < minLongest) {
      const up = minLongest / longest;
      w = Math.round(w * up);
      h = Math.round(h * up);
    }
    return { w: Math.max(1, w), h: Math.max(1, h) };
  }

  async function insertImageObjectAtCenter(url, extra = {}) {
    const sizeOpts = extra.sizeOptions || {};
    let size = fitImageInsertSize(0, 0, sizeOpts);
    let preloaded = null;
    try {
      const measured = await measureImageNaturalSize(url);
      size = fitImageInsertSize(measured.w, measured.h, sizeOpts);
      preloaded = measured.image;
    } catch (_) { /* fallback size */ }

    const centerX = Math.round(SF.meta.width / 2) - size.w / 2;
    const centerY = Math.round(SF.meta.height / 2) - size.h / 2;
    const id = 'o' + Math.random().toString(16).slice(2, 10);
    const obj = Object.assign({
      id, type: 'image', x: centerX, y: centerY, w: size.w, h: size.h,
      rotation: 0, opacity: 1, src: url, deferImageLoad: true,
    }, extra.objProps || {});
    const node = createNode(obj);
    node.setAttr('aspectRatio', size.w / size.h);
    insertNode(node);
    loadImageAsync(node, url, obj.iconColor, preloaded);
    return node;
  }

  /** 4.25.0: QR-Code einfügen. Text oder Adresse eingeben; wie eine Web-Adresse aussieht, wird mit HubUrl richtiggestellt. */
  async function openInsertQrCode() {
    if (!SF.canEdit) return;
    const answer = await SFDialog.prompt({
      title: I.qrTitle || 'QR-Code einfügen',
      message: I.qrMessage || '',
      placeholder: I.qrPlaceholder || 'https://…',
    });
    let text = (answer || '').trim();
    if (!text) return;
    /* Nur was nach Web-Adresse aussieht (kein Leerzeichen, Punkt im Namen, kein anderes Schema wie mailto:/tel:/WIFI:). */
    if (!/\s/.test(text) && (/^h+t+p+s?:?\/*/i.test(text) || (/^[a-z0-9-]+(\.[a-z0-9-]+)+([\/:?#].*)?$/i.test(text)))
        && window.HubUrl && typeof window.HubUrl.normalize === 'function') {
      text = window.HubUrl.normalize(text);
    }
    let data = null;
    try {
      const res = await fetch('qr_insert.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SF.csrfToken },
        body: JSON.stringify({ id: SF.id, text: text, csrf_token: SF.csrfToken }),
      });
      data = await res.json();
    } catch (_) { data = null; }
    if (!data || !data.ok) {
      await SFDialog.alert((data && data.error) || I.qrFailed || 'Der QR-Code konnte nicht erstellt werden.');
      return;
    }
    await insertImageObjectAtCenter(data.url);
    SF.refreshMediaLibrary?.();
  }

  /* 4.29.0: Bibelvers einfügen (Einfügen › Medien › «Bibelvers»). Text aus der hinterlegten EPUB-Bibel (Einstellungen › Bibeln,
     public/bible.php), eingefügt als normales Textobjekt in der Auszeichnung: Verse in einem Absatz, Versnummern klein ([size]),
     darunter eine Leerzeile und die Stellenangabe. Dialog: Hub-Schwebedialog wie «In Medien speichern» (sf-dev, Lab-Felder). */
  function bibleFetch(params) {
    return fetch('bible.php?' + new URLSearchParams(params).toString(), {
      headers: { 'X-CSRF-Token': SF.csrfToken }, credentials: 'same-origin',
    }).then((r) => r.json().catch(() => ({ ok: false })));
  }

  /** Auszeichnungszeichen aus dem Bibeltext nehmen, damit sie nicht als fett/kursiv/Code gelesen werden. */
  function bibleTextClean(t) {
    return String(t || '').replace(/[*`]/g, '').replace(/~~/g, '~').replace(/\+\+/g, '+').replace(/\s+/g, ' ').trim();
  }

  async function openInsertBible() {
    if (!SF.canEdit || !window.HubFloatDialog) return;
    let list = [];
    const res = await bibleFetch({ op: 'list' }).catch(() => null);
    if (!res || !res.ok) {
      await SFDialog.alert((res && res.error) || I.bibleFailed || 'Der Bibeltext konnte nicht geladen werden.');
      return;
    }
    list = Array.isArray(res.translations) ? res.translations : [];
    if (!list.length) {
      await SFDialog.alert(I.bibleNone || 'Noch keine Bibel hinterlegt – in den Einstellungen › Bibeln eine EPUB hochladen.');
      return;
    }
    let zuletzt = '';
    try { zuletzt = localStorage.getItem('sf.bible.tr') || ''; } catch (_) { zuletzt = ''; }
    if (!list.some((b) => b.code === zuletzt)) zuletzt = list[0].code;
    const options = list.map((b) => '<option value="' + escapeHtml(b.code) + '"' + (b.code === zuletzt ? ' selected' : '') + '>' +
      escapeHtml(b.name) + ' (' + escapeHtml(String(b.code).toUpperCase()) + ')</option>').join('');
    const html = '<form class="sf-dev sf-bible" novalidate><div class="sf-dev__stack">' +
      '<label class="hub-admin-field"><span>' + escapeHtml(I.bibleTranslation || 'Übersetzung') + '</span><select name="tr">' + options + '</select></label>' +
      '<label class="hub-admin-field"><span>' + escapeHtml(I.bibleReference || 'Stelle') + '</span><input type="text" name="ref" maxlength="120" autocomplete="off" placeholder="' +
      escapeHtml(I.biblePlaceholder || 'z. B. Joh 3,16 oder Psalm 23') + '"><span class="hub-admin-field-hint">' + escapeHtml(I.bibleHint || '') + '</span></label>' +
      toggleRow('name="nums"', true, I.bibleVerseNumbers || 'Versnummern') +
      toggleRow('name="showref"', true, I.bibleShowRef || 'Stellenangabe darunter') +
      '<div class="sf-bible__vorschau" aria-live="polite" aria-label="' + escapeHtml(I.biblePreview || 'Vorschau') + '"></div>' +
      '<div class="sf-dev__msg" hidden></div></div></form>' +
      '<div class="hub-dialog-actions" data-hub-dialog-footer>' +
      '<button type="button" class="hub-btn hub-btn--ghost sf-bible__cancel">' + escapeHtml(I.bibleCancel || 'Abbrechen') + '</button>' +
      '<button type="button" class="hub-btn hub-btn--primary sf-bible__ok" data-hub-primary disabled>' + escapeHtml(I.bibleInsert || 'Einfügen') + '</button></div>';
    HubFloatDialog.open(I.bibleTitle || 'Bibelvers einfügen', html, { id: 'sfBible', width: 520, bind: (body, dlg) => {
      const host = dlg || body;
      const form = body.querySelector('form');
      const refIn = form.elements.ref;
      const trSel = form.elements.tr;
      const msg = form.querySelector('.sf-dev__msg');
      const vorschau = form.querySelector('.sf-bible__vorschau');
      const okBtn = host.querySelector('.sf-bible__ok');
      const cancelBtn = host.querySelector('.sf-bible__cancel');
      let passage = null;
      let abfrage = 0;
      function zeigen() {
        if (!passage) { vorschau.innerHTML = ''; return; }
        const nums = form.elements.nums.checked;
        const verse = passage.verses.map((v) => (nums ? '<sup>' + escapeHtml(String(v.v)) + '</sup>' : '') + escapeHtml(v.text)).join(' ');
        vorschau.innerHTML = '<div>' + verse + '</div>' + (form.elements.showref.checked
          ? '<div class="sf-bible__ref">' + escapeHtml(passage.ref + ' (' + String(passage.translation).toUpperCase() + ')') + '</div>' : '');
      }
      async function laden() {
        const ref = String(refIn.value).trim();
        passage = null;
        if (okBtn) okBtn.disabled = true;
        zeigen();
        if (!ref) { mfSaveMsg(msg, ''); return; }
        const nr = ++abfrage;
        mfSaveMsg(msg, I.bibleLoading || 'Lädt…', 'busy');
        const r = await bibleFetch({ op: 'passage', tr: trSel.value, ref }).catch(() => null);
        if (nr !== abfrage) return;
        if (!r || !r.ok || !Array.isArray(r.verses) || !r.verses.length) {
          refIn.setAttribute('aria-invalid', 'true');
          mfSaveMsg(msg, (r && r.error) || I.bibleFailed || 'Der Bibeltext konnte nicht geladen werden.', 'error');
          return;
        }
        refIn.removeAttribute('aria-invalid');
        mfSaveMsg(msg, '');
        passage = r;
        refIn.value = r.ref;
        zeigen();
        if (okBtn) okBtn.disabled = false;
      }
      function einfuegen() {
        if (!passage) { laden(); return; }
        insertBiblePassage(passage, form.elements.nums.checked, form.elements.showref.checked);
        HubFloatDialog.close('sfBible');
      }
      trSel.addEventListener('change', () => {
        try { localStorage.setItem('sf.bible.tr', trSel.value); } catch (_) { /* privat/gesperrt */ }
        if (String(refIn.value).trim()) laden();
      });
      refIn.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        if (passage && String(refIn.value).trim() === passage.ref) einfuegen(); else laden();
      });
      refIn.addEventListener('input', () => { if (passage) { passage = null; if (okBtn) okBtn.disabled = true; zeigen(); } });
      form.elements.nums.addEventListener('change', zeigen);
      form.elements.showref.addEventListener('change', zeigen);
      form.addEventListener('submit', (e) => { e.preventDefault(); laden(); });
      if (okBtn) okBtn.addEventListener('click', einfuegen);
      if (cancelBtn) cancelBtn.addEventListener('click', () => HubFloatDialog.close('sfBible'));
      refIn.focus();
    } });
  }

  /** Passage als neues Textobjekt auf die aktuelle Folie (gleich wie addShape('text'), Grösse nach Textlänge geschätzt). */
  function insertBiblePassage(passage, nums, showRef) {
    const fs = 48;
    const klein = Math.round(fs * 0.6);
    const body = passage.verses.map((v) => (nums ? '[size=' + klein + ']' + v.v + '[/size] ' : '') + bibleTextClean(v.text)).join(' ');
    const refText = bibleTextClean(passage.ref + ' (' + String(passage.translation).toUpperCase() + ')');
    const text = body + (showRef ? '\n\n[size=' + Math.round(fs * 0.7) + ']' + refText + '[/size]' : '');
    const W = SF.meta.width, H = SF.meta.height;
    const w = Math.round(W * 0.8);
    const proZeile = Math.max(10, Math.floor(w / (fs * 0.5)));
    const zeilen = Math.ceil(body.replace(/\[\/?size(=\d+)?\]/g, '').length / proZeile) + (showRef ? 2 : 0);
    const h = Math.min(Math.round(H * 0.9), Math.max(70, Math.round(zeilen * fs * 1.25)));
    const id = 'o' + Math.random().toString(16).slice(2, 10);
    const obj = { id, type: 'text', x: Math.round((W - w) / 2), y: Math.max(20, Math.round((H - h) / 2)), w, h, text,
      fontFamily: 'Open Sans', fontSize: fs, fontWeight: 'normal', color: '#ffffff', align: 'left', rotation: 0, opacity: 1 };
    insertNode(createNode(obj));
  }

  async function openInsertFromUrl() {
    if (!SF.canEdit) return;
    const answer = await SFDialog.prompt({
      title: I.fromUrlTitle || 'Von URL einfügen',
      message: I.fromUrlMessage || '',
      placeholder: I.fromUrlPlaceholder || 'https://…',
    });
    const url = (answer || '').trim();
    if (!url) return;

    let data = null;
    try {
      const res = await fetch('media_url.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SF.csrfToken },
        body: JSON.stringify({ id: SF.id, url: url, csrf_token: SF.csrfToken }),
      });
      data = await res.json();
    } catch (_) {
      await SFDialog.alert(I.fromUrlFailed || 'Das Einfügen ist fehlgeschlagen.');
      return;
    }
    if (!data || !data.ok) {
      await SFDialog.alert((data && data.error) || I.fromUrlFailed || 'Das Einfügen ist fehlgeschlagen.');
      return;
    }

    if (data.kind === 'image') {
      await insertImageObjectAtCenter(data.url);
    } else {
      const size = data.kind === 'audio' ? { w: 280, h: 56 } : { w: 400, h: 240 };
      const obj = {
        id: 'o' + Math.random().toString(16).slice(2, 10),
        type: data.kind,
        x: Math.round(SF.meta.width / 2) - size.w / 2,
        y: Math.round(SF.meta.height / 2) - size.h / 2,
        w: size.w, h: size.h, rotation: 0, opacity: 1, src: data.url,
      };
      insertNode(createNode(obj));
    }
    SF.refreshMediaLibrary?.();
  }

  function loadImageAsync(node, src, iconColor, preloaded) {
    if (preloaded) {
      bildSetzen(node, preloaded);
      return;
    }
    const baseSrc = src || node.getAttr('src') || '';
    const color = iconColor ?? node.getAttr('iconColor');
    const displaySrc = (node.getAttr('iconId') || isIconSrc(baseSrc)) && color
      ? iconDisplaySrc(baseSrc, color)
      : baseSrc;
    if (!displaySrc) return;
    const img = new Image();
    img.onload = () => bildSetzen(node, img);
    img.src = displaySrc;
  }

  // ---------- Bildfilter (4.9.0) ----------
  /* Nicht-destruktiv: Feld `bildFilter` am Bild-Objekt bzw. `background.bildFilter`. Das Original in assets/ bleibt; die Bühne
     zeichnet eine gefilterte Kopie (Leinwand) und setzt sie als Bild des Konva.Image, der Rahmen (stroke) bleibt ungefiltert.
     Gleiche Formel wie SlideRenderer::bildFilterOf/bildFilterCss (dort beschrieben): Schnellfilter, brightness(1+h/100),
     contrast(1+k/100), saturate(1+s/100), blur(u px in Folienpixeln), danach die Überlagerung als Farbfläche auf den Bildpixeln (4.9.4; vorher ganzer Rahmen).
     Die Leinwand nutzt ctx.filter mit genau dieser CSS-Kette (Chrome, Firefox, Safari ab 18); ohne ctx.filter rechnet bfPixel die
     Farbmatrizen der Filter-Effects-Spezifikation nach, die Unschärfe dann angenähert über Konva.Filters.Blur.
     Gezeichnet wird nur bei Änderung (Bild geladen, Filter geändert, Grösse bei Unschärfe), nicht bei jedem Neuzeichnen. */
  const BF_SCHNELL = {
    keiner: [],
    schwarzweiss: [['grayscale', 1]],
    sepia: [['sepia', 1]],
    warm: [['sepia', 0.3], ['saturate', 1.4]],
    kalt: [['hue-rotate', 180], ['sepia', 0.3], ['hue-rotate', 180], ['saturate', 1.2]],
    verblasst: [['contrast', 0.85], ['brightness', 1.1], ['saturate', 0.7]],
  };
  const BF_ORIG = new WeakMap();     // Konva.Image → geladenes Original
  const BF_LEINWAND = new WeakMap(); // Konva.Image → Leinwand mit der gefilterten Kopie
  const BF_PLAN = new Set();
  let bfPlanUhr = 0;
  let bfCtxFilterOk = null;

  /** Gleiche Regeln wie SlideRenderer::bildFilterOf: ganze Zahlen begrenzt, alles neutral → null. */
  function normBildFilter(f) {
    if (!f || typeof f !== 'object' || Array.isArray(f)) return null;
    const zahl = (v, min, max) => {
      const n = (typeof v === 'number' || (typeof v === 'string' && v.trim() !== '')) ? Number(v) : 0;
      return Number.isFinite(n) ? Math.max(min, Math.min(max, Math.round(n))) : 0;
    };
    const ue = (f.ueberlagerung && typeof f.ueberlagerung === 'object') ? f.ueberlagerung : {};
    const out = {
      helligkeit: zahl(f.helligkeit, -100, 100),
      kontrast: zahl(f.kontrast, -100, 100),
      saettigung: zahl(f.saettigung, -100, 100),
      unschaerfe: zahl(f.unschaerfe, 0, 20),
      ueberlagerung: {
        farbe: (typeof ue.farbe === 'string' && /^#[0-9a-f]{6}$/i.test(ue.farbe)) ? ue.farbe.toLowerCase() : '#000000',
        deckkraft: zahl(ue.deckkraft, 0, 100),
      },
      schnellfilter: Object.prototype.hasOwnProperty.call(BF_SCHNELL, f.schnellfilter) ? f.schnellfilter : 'keiner',
    };
    const neutral = !out.helligkeit && !out.kontrast && !out.saettigung && !out.unschaerfe
      && !out.ueberlagerung.deckkraft && out.schnellfilter === 'keiner';
    return neutral ? null : out;
  }

  /* Ausschnitt des Hintergrunds (Urs 29.11. «Das ist ein Hochbild … so machen, dass ich das schieben kann»): Feld
     `background.ausschnitt {x, y, zoom}`; Regeln und Formel wie SlideRenderer::ausschnittOf (dort beschrieben):
     x/y Fokuspunkt in % wie background-position, zoom 100–400 % über «cover» hinaus; 50/50/100 → null (Feld entfällt). */
  function normAusschnitt(a) {
    if (!a || typeof a !== 'object' || Array.isArray(a)) return null;
    const zahl = (v, min, max, vorgabe) => {
      if (!(typeof v === 'number' || (typeof v === 'string' && v.trim() !== ''))) return vorgabe;
      const n = Number(v);
      return Number.isFinite(n) ? Math.max(min, Math.min(max, Math.round(n))) : vorgabe;
    };
    const out = { x: zahl(a.x, 0, 100, 50), y: zahl(a.y, 0, 100, 50), zoom: zahl(a.zoom, 100, 400, 100) };
    return (out.x === 50 && out.y === 50 && out.zoom === 100) ? null : out;
  }

  /** Ausschnitt eines Hintergrunds (nur Bild/Video mit Quelle), sonst null. */
  function hgAusschnitt(bg) {
    if (!bg || (bg.type !== 'image' && bg.type !== 'video') || !bg.value) return null;
    return normAusschnitt(bg.ausschnitt);
  }

  /** Fokuspunkt und Zoom auf eine Ebene W×H mit «cover» legen (posEig: backgroundPosition bzw. objectPosition);
      sp (4.20.0): Spiegeln {h, v} des sichtbaren Ergebnisses (ausschnittTransform). */
  function ausschnittAufElement(el, a, posEig, sp) {
    const pos = a ? a.x + '% ' + a.y + '%' : '';
    el.style[posEig] = pos || (posEig === 'backgroundPosition' ? 'center' : '');
    const tr = ausschnittTransform(a, sp);
    el.style.transform = tr;
    el.style.transformOrigin = tr && a ? pos : '';
  }

  /* ---------- Spiegeln (4.20.0) ----------
     Urs 30.11.: «Ja bau das noch ein bei Bilder und bei Video und auch bei den Hintergründen». Felder `spiegelH`/`spiegelV`
     (nur true, sonst fehlt das Feld) am Bild-/Video-Objekt und am Hintergrund (Bild/Video). Gespiegelt wird das sichtbare
     Medium (nach Ausschnitt/Zoom), nie Rahmen, Überlagerung oder Text. Gleiche Rechnung wie SlideRenderer::ausschnittCss. */
  function normSpiegel(o) {
    const h = !!(o && o.spiegelH === true), v = !!(o && o.spiegelV === true);
    return h || v ? { h: h, v: v } : null;
  }
  function knotenSpiegel(node) {
    return node ? normSpiegel({ spiegelH: node.getAttr('spiegelH'), spiegelV: node.getAttr('spiegelV') }) : null;
  }
  function spiegelAnKnoten(node, obj) {
    const sp = normSpiegel(obj);
    node.setAttr('spiegelH', sp && sp.h ? true : undefined);
    node.setAttr('spiegelV', sp && sp.v ? true : undefined);
  }
  function spiegelInDaten(node, data) {
    const sp = knotenSpiegel(node);
    if (sp && sp.h) data.spiegelH = true;
    if (sp && sp.v) data.spiegelV = true;
  }
  /** Spiegeln eines Hintergrunds (nur Bild/Video mit Quelle), sonst null. */
  function hgSpiegel(bg) {
    if (!bg || (bg.type !== 'image' && bg.type !== 'video') || !bg.value) return null;
    return normSpiegel(bg);
  }
  /** CSS-transform für Zoom (um den Fokuspunkt) und Spiegeln um die Mitte der Ebene: Spiegelung um den Fokuspunkt P plus
      Verschiebung um W − 2P, also translate((100 − 2x) %) scale(−zoom). Ohne Ausschnitt: scale(±1) um die Mitte. */
  function ausschnittTransform(a, sp) {
    const z = a ? a.zoom / 100 : 1;
    const sx = sp && sp.h ? -1 : 1, sy = sp && sp.v ? -1 : 1;
    if (sx === 1 && sy === 1) return z !== 1 ? 'scale(' + z + ')' : '';
    const tx = a && sx < 0 ? 100 - 2 * a.x : 0, ty = a && sy < 0 ? 100 - 2 * a.y : 0;
    return (tx || ty ? 'translate(' + tx + '%, ' + ty + '%) ' : '') + 'scale(' + (sx * z) + ', ' + (sy * z) + ')';
  }

  /** Gezeigte Bildgrösse in Folienpixeln (Formel s = max(W/w, H/h) · zoom/100); w/h = Eigenmasse.
      rahmen (4.18.0, Video-Objekt): {W, H} des Objektrahmens statt der Folie. */
  function ausschnittMasse(w, h, a, rahmen) {
    const W = rahmen ? rahmen.W : ((SF.meta && SF.meta.width) || 1920), H = rahmen ? rahmen.H : ((SF.meta && SF.meta.height) || 1080);
    const s = Math.max(W / w, H / h) * ((a ? a.zoom : 100) / 100);
    return { W: W, H: H, s: s, dw: w * s, dh: h * s };
  }

  /* ---------- Video bearbeiten (4.18.0) ----------
     Urs 29.11.: «Zoomen und verschieben wie bei den Bildern. In- & Out-Marker setzen. Geschwindigkeit anpassen.» und «Kann man
     da auch Farbfilter darauf schmeissen, wie bei den Bildern?». Felder am Video-Objekt, ohne Neuberechnung des Videos:
     `ausschnitt {x, y, zoom}` (normAusschnitt, Formel SlideRenderer::ausschnittOf mit dem Objektrahmen statt der Folie),
     `bildFilter` (normBildFilter), `vIn`/`vOut`/`vTempo` (normVideoZeit = SlideRenderer::videoZeitOf). Bühne: Standbild
     (`poster`, Bild bei In) mit Ausschnitt und Filter; Präsentation/Export/Render-Haken: SlideRenderer (CSS + videoJs). */
  const VZ_TEMPI = [0.25, 0.5, 0.75, 1, 1.25, 1.5, 2];

  function normVideoZeit(o) {
    const zahl = (v) => {
      if (!(typeof v === 'number' || (typeof v === 'string' && v.trim() !== ''))) return null;
      const n = Number(v);
      return Number.isFinite(n) ? n : null;
    };
    let vIn = zahl(o && o.vIn);
    vIn = vIn === null ? 0 : Math.round(Math.max(0, Math.min(86400, vIn)) * 1000) / 1000;
    let vOut = zahl(o && o.vOut);
    vOut = vOut === null ? null : Math.round(Math.min(86400, vOut) * 1000) / 1000;
    if (vOut !== null && vOut <= vIn + 0.04) vOut = null;
    let vTempo = zahl(o && o.vTempo);
    vTempo = vTempo === null ? 1 : Math.round(Math.max(0.25, Math.min(2, vTempo)) * 100) / 100;
    return { vIn: vIn, vOut: vOut, vTempo: vTempo };
  }

  /** Zeit als mm:ss,f (Zehntel; ab einer Stunde h:mm:ss,f). */
  function vzText(t) {
    const z = Math.max(0, Math.round((Number(t) || 0) * 10));
    const f = z % 10, sek = Math.floor(z / 10) % 60, min = Math.floor(z / 600) % 60, std = Math.floor(z / 36000);
    const zw = (n) => (n < 10 ? '0' : '') + n;
    return (std ? std + ':' + zw(min) : zw(min)) + ':' + zw(sek) + ',' + f;
  }

  /** Eingabe lesen: «1:23,4», «1:23.4», «83,4», «1:02:03» → Sekunden; leer/ungültig → null. */
  function vzLesen(text) {
    const t = String(text || '').trim().replace(',', '.');
    if (!t) return null;
    if (!/^\d+(:\d{1,2}){0,2}(\.\d+)?$/.test(t)) return null;
    const teile = t.split(':');
    let sek = 0;
    teile.forEach((teil) => { sek = sek * 60 + Number(teil); });
    return Number.isFinite(sek) ? sek : null;
  }

  /** Rahmen des Video-Objekts in Folienpixeln (Gruppe skaliert, baseW/baseH). */
  function vidRahmen(node) {
    return {
      W: Math.max(1, (node.getAttr('baseW') || 400) * Math.abs(node.scaleX() || 1)),
      H: Math.max(1, (node.getAttr('baseH') || 260) * Math.abs(node.scaleY() || 1)),
    };
  }

  /* Standbild auf der Bühne: geladenes Bild (poster) je Gruppe, dazu die gefilterte Kopie (Leinwand, nur bei Änderung). */
  const VID_BILD = new WeakMap();   // Konva.Group → { url, img, leinwand, schluessel }

  function vidBildLaden(group) {
    const url = group.getAttr('poster') || '';
    const alt = VID_BILD.get(group);
    if (alt && alt.url === url) return;
    if (!url) { VID_BILD.delete(group); vidBildBeschriftung(group); return; }
    const e = { url: url, img: null, leinwand: null, schluessel: '' };
    VID_BILD.set(group, e);
    const img = new Image();
    img.decoding = 'async';
    img.onload = () => {
      if (VID_BILD.get(group) !== e) return;
      e.img = img;
      vidBildBeschriftung(group);
      if (group.getLayer()) group.getLayer().batchDraw();
      if (SF.activeSideTab === 'media' && SF.activeMediaSubtab === 'bild' && SF.selectedNode === group) renderBildBearbeiten();
    };
    img.src = url;
  }

  function vidBildBeschriftung(group) {
    const e = VID_BILD.get(group);
    const label = group.findOne('.sf-vid-label');
    if (label) label.visible(!(e && e.img));
  }

  /** sceneFunc des Standbilds: cover im Objektrahmen mit Ausschnitt, Bildfilter (gefilterte Kopie), Überlagerung darüber. */
  function vidBildSzene(ctx, shape) {
    const group = shape.getParent();
    if (!group) return;
    const e = VID_BILD.get(group);
    if (!e || e.url !== (group.getAttr('poster') || '')) { vidBildLaden(group); return; }
    if (!e.img) return;
    const bw = group.getAttr('baseW') || 400, bh = group.getAttr('baseH') || 260;
    const sx = Math.abs(group.scaleX() || 1), sy = Math.abs(group.scaleY() || 1);
    const R = vidRahmen(group);
    const nw = e.img.naturalWidth || 1, nh = e.img.naturalHeight || 1;
    const a = normAusschnitt(group.getAttr('ausschnitt'));
    const g = ausschnittMasse(nw, nh, a, R);
    const links = (R.W - g.dw) * (a ? a.x : 50) / 100, oben = (R.H - g.dh) * (a ? a.y : 50) / 100;
    const f = normBildFilter(group.getAttr('bildFilter'));
    let quelle = e.img;
    if (f) {
      const schluessel = JSON.stringify(f) + '|' + Math.round(g.dw);
      if (e.schluessel !== schluessel) {
        const mass = Math.min(1, 1600 / Math.max(nw, nh));
        const c = e.leinwand || document.createElement('canvas');
        c.width = Math.max(1, Math.round(nw * mass));
        c.height = Math.max(1, Math.round(nh * mass));
        const cx = c.getContext('2d');
        cx.clearRect(0, 0, c.width, c.height);
        /* Unschärfe in Folienpixeln → Pixel der Leinwand (gezeigt dw breit). */
        const blurPx = f.unschaerfe > 0 ? f.unschaerfe * c.width / g.dw : 0;
        if (bfCtxFilter()) {
          cx.filter = bildFilterCss(f, (Math.round(blurPx * 100) / 100) + 'px');
          cx.drawImage(e.img, 0, 0, c.width, c.height);
          cx.filter = 'none';
        } else {
          cx.drawImage(e.img, 0, 0, c.width, c.height);
          try {
            const data = cx.getImageData(0, 0, c.width, c.height);
            bfPixel(data, bfOps(f));
            cx.putImageData(data, 0, 0);
          } catch (err) { /* fremde Herkunft: ungefiltert */ }
        }
        e.leinwand = c;
        e.schluessel = schluessel;
      }
      quelle = e.leinwand;
    }
    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, bw, bh);
    ctx.clip();
    /* 4.20.0: Spiegeln um die Mitte des Rahmens (Überlagerung ist eine Fläche, bleibt gleich). */
    const sp = knotenSpiegel(group);
    if (sp) {
      ctx.translate(sp.h ? bw : 0, sp.v ? bh : 0);
      ctx.scale(sp.h ? -1 : 1, sp.v ? -1 : 1);
    }
    /* In Gruppenkoordinaten (baseW × baseH, danach mit scaleX/scaleY gestreckt): Masse durch den Massstab teilen. */
    ctx.drawImage(quelle, links / sx, oben / sy, g.dw / sx, g.dh / sy);
    const ue = bfUeber(f);
    if (ue) {
      ctx.setAttr('fillStyle', ue);
      ctx.fillRect(0, 0, bw, bh);
    }
    ctx.restore();
  }

  function bfOps(f) {
    const ops = BF_SCHNELL[f.schnellfilter].slice();
    if (f.helligkeit) ops.push(['brightness', 1 + f.helligkeit / 100]);
    if (f.kontrast) ops.push(['contrast', 1 + f.kontrast / 100]);
    if (f.saettigung) ops.push(['saturate', 1 + f.saettigung / 100]);
    return ops;
  }

  /** CSS-Wert für `filter`; blur = fertige Länge der Unschärfe (z. B. «8px» oder calc()). */
  function bildFilterCss(f, blur) {
    const teile = bfOps(f).map(([op, v]) => op + '(' + (Math.round(v * 10000) / 10000) + (op === 'hue-rotate' ? 'deg' : '') + ')');
    if (f.unschaerfe > 0) teile.push('blur(' + (blur || (f.unschaerfe + 'px')) + ')');
    return teile.length ? teile.join(' ') : 'none';
  }

  function bfUeber(f) {
    return f && f.ueberlagerung.deckkraft > 0 ? gradRgba(f.ueberlagerung.farbe, f.ueberlagerung.deckkraft) : null;
  }

  function bfCtxFilter() {
    if (bfCtxFilterOk === null) {
      try {
        const t = document.createElement('canvas').getContext('2d');
        t.filter = 'blur(1px)';
        bfCtxFilterOk = t.filter === 'blur(1px)';
      } catch (e) { bfCtxFilterOk = false; }
    }
    return bfCtxFilterOk;
  }

  /** Farbmatrix (3×3 + Verschiebung in 0–255) einer CSS-Filterfunktion, Werte nach der Filter-Effects-Spezifikation (sRGB). */
  function bfMatrix(op, a) {
    if (op === 'brightness') return [[a, 0, 0], [0, a, 0], [0, 0, a], 0];
    if (op === 'contrast') return [[a, 0, 0], [0, a, 0], [0, 0, a], (0.5 - 0.5 * a) * 255];
    if (op === 'saturate') {
      return [[0.213 + 0.787 * a, 0.715 - 0.715 * a, 0.072 - 0.072 * a],
        [0.213 - 0.213 * a, 0.715 + 0.285 * a, 0.072 - 0.072 * a],
        [0.213 - 0.213 * a, 0.715 - 0.715 * a, 0.072 + 0.928 * a], 0];
    }
    if (op === 'grayscale') {
      const g = 1 - Math.min(1, a);
      return [[0.2126 + 0.7874 * g, 0.7152 - 0.7152 * g, 0.0722 - 0.0722 * g],
        [0.2126 - 0.2126 * g, 0.7152 + 0.2848 * g, 0.0722 - 0.0722 * g],
        [0.2126 - 0.2126 * g, 0.7152 - 0.7152 * g, 0.0722 + 0.9278 * g], 0];
    }
    if (op === 'sepia') {
      const g = 1 - Math.min(1, a);
      return [[0.393 + 0.607 * g, 0.769 - 0.769 * g, 0.189 - 0.189 * g],
        [0.349 - 0.349 * g, 0.686 + 0.314 * g, 0.168 - 0.168 * g],
        [0.272 - 0.272 * g, 0.534 - 0.534 * g, 0.131 + 0.869 * g], 0];
    }
    if (op === 'hue-rotate') {
      const r = a * Math.PI / 180, c = Math.cos(r), n = Math.sin(r);
      return [[0.213 + c * 0.787 - n * 0.213, 0.715 - c * 0.715 - n * 0.715, 0.072 - c * 0.072 + n * 0.928],
        [0.213 - c * 0.213 + n * 0.143, 0.715 + c * 0.285 + n * 0.140, 0.072 - c * 0.072 - n * 0.283],
        [0.213 - c * 0.213 - n * 0.787, 0.715 - c * 0.715 + n * 0.715, 0.072 + c * 0.928 + n * 0.072], 0];
    }
    return null;
  }

  /** Ersatz ohne ctx.filter: Farbmatrizen nacheinander, nach jedem Schritt auf 0–255 begrenzt (wie die Filterkette im Browser). */
  function bfPixel(data, ops) {
    const ms = ops.map(([op, a]) => bfMatrix(op, a)).filter(Boolean);
    if (!ms.length) return;
    const d = data.data;
    const k = (v) => (v < 0 ? 0 : (v > 255 ? 255 : v));
    for (let i = 0; i < d.length; i += 4) {
      let r = d[i], g = d[i + 1], b = d[i + 2];
      for (let j = 0; j < ms.length; j++) {
        const m = ms[j];
        const o = m[3];
        const nr = k(m[0][0] * r + m[0][1] * g + m[0][2] * b + o);
        const ng = k(m[1][0] * r + m[1][1] * g + m[1][2] * b + o);
        const nb = k(m[2][0] * r + m[2][1] * g + m[2][2] * b + o);
        r = nr; g = ng; b = nb;
      }
      d[i] = r; d[i + 1] = g; d[i + 2] = b;
    }
  }

  /** Geladenes Bild an den Knoten: Original merken, mit Filter die gefilterte Kopie zeigen. */
  function bildSetzen(node, img) {
    BF_ORIG.set(node, img);
    if (normBildFilter(node.getAttr('bildFilter')) || normBildStil(node.getAttr('bildStil')) || knotenSpiegel(node)) bildFilterZeichnen(node);
    else node.image(img);
    if (SF.layer) SF.layer.batchDraw();
  }

  function bildFilterZeichnen(node) {
    const orig = BF_ORIG.get(node);
    if (!orig) {
      /* Kopie eines Knotens (clone) ohne gemerktes Original: neu laden, bildSetzen filtert dann. */
      if (node.getAttr('src')) loadImageAsync(node, node.getAttr('src'), node.getAttr('iconColor'));
      return;
    }
    const f = normBildFilter(node.getAttr('bildFilter'));
    const st = normBildStil(node.getAttr('bildStil'));
    const sp = knotenSpiegel(node);   // 4.20.0: gespiegelte Kopie (Stil/Schatten danach ungespiegelt wie im HTML)
    if (!f && !sp) {
      if (node.image() !== orig) node.image(orig);
      bildStilZeichnen(node, orig, st);
      if (SF.layer) SF.layer.batchDraw();
      return;
    }
    const w = Math.max(1, node.width() * Math.abs(node.scaleX() || 1));
    const h = Math.max(1, node.height() * Math.abs(node.scaleY() || 1));
    const nw = orig.naturalWidth || orig.width || w;
    const nh = orig.naturalHeight || orig.height || h;
    const mass = Math.min(1, 2560 / Math.max(nw, nh));
    const cw = Math.max(1, Math.round(nw * mass));
    const ch = Math.max(1, Math.round(nh * mass));
    let c = BF_LEINWAND.get(node);
    if (!c) { c = document.createElement('canvas'); BF_LEINWAND.set(node, c); }
    c.width = cw;
    c.height = ch;
    const ctx = c.getContext('2d');
    ctx.setTransform(sp && sp.h ? -1 : 1, 0, 0, sp && sp.v ? -1 : 1, sp && sp.h ? cw : 0, sp && sp.v ? ch : 0);
    /* Unschärfe in Folienpixeln → Pixel der Leinwand (Bild wird auf w×h gestreckt). */
    const blurPx = f && f.unschaerfe > 0 ? f.unschaerfe * Math.sqrt((cw / w) * (ch / h)) : 0;
    if (!f) {
      ctx.drawImage(orig, 0, 0, cw, ch);
    } else if (bfCtxFilter()) {
      ctx.filter = bildFilterCss(f, (Math.round(blurPx * 100) / 100) + 'px');
      ctx.drawImage(orig, 0, 0, cw, ch);
      ctx.filter = 'none';
    } else {
      ctx.drawImage(orig, 0, 0, cw, ch);
      try {
        const data = ctx.getImageData(0, 0, cw, ch);
        bfPixel(data, bfOps(f));
        if (blurPx > 0 && Konva.Filters && Konva.Filters.Blur) {
          Konva.Filters.Blur.call({ blurRadius: () => Math.round(blurPx * 2) }, data);
        }
        ctx.putImageData(data, 0, 0);
      } catch (e) { /* fremde Herkunft: ungefiltert zeigen */ }
    }
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    const ue = f ? bfUeber(f) : null;
    if (ue) {
      /* 4.9.4: immer nur auf den Bildpixeln (source-atop): Transparenz (PNG/SVG) bleibt, kein Farbkasten über dem ganzen Rahmen;
         mit Bild-Stil liegt die Überlagerung so auch nicht über Kontur/Schatten (4.9.3). */
      ctx.globalCompositeOperation = 'source-atop';
      ctx.fillStyle = ue;
      ctx.fillRect(0, 0, cw, ch);
      ctx.globalCompositeOperation = 'source-over';
    }
    node.image(c);
    bildStilZeichnen(node, c, st);
    if (SF.layer) SF.layer.batchDraw();
  }

  /** Beim Schieben nur einmal je Bild und Frame zeichnen. */
  function bildFilterPlanen(node) {
    BF_PLAN.add(node);
    if (bfPlanUhr) return;
    bfPlanUhr = requestAnimationFrame(() => {
      bfPlanUhr = 0;
      const liste = [...BF_PLAN];
      BF_PLAN.clear();
      liste.forEach((n) => bildFilterZeichnen(n));
    });
  }

  /** Nach Grössenänderung: Unschärfe hängt am Massstab Leinwand/Rahmen. */
  function bildFilterNachGroesse(node) {
    const f = normBildFilter(node.getAttr('bildFilter'));
    if ((f && f.unschaerfe > 0) || normBildStil(node.getAttr('bildStil'))) bildFilterPlanen(node);
  }

  // ---------- Bild-Stil (4.9.3) ----------
  /* Feld `bildStil {art, …}` nur an Bild-Objekten (Urs 29.11.: «bei SVG-Bildern auch Konturen wie bei der Schrift»).
     Gleiche Regeln und dieselbe CSS-Kette wie SlideRenderer::bildStilOf/bildStilCss (Formel dort beschrieben):
     schatten/leuchten = drop-shadow, kontur = gestapelte drop-shadow (Ausweitung ±staerke). Die Bühne zeichnet das Bild
     (gefilterte Kopie bzw. Original) mit ctx.filter = Kette auf eine um den Rand bsRand grössere Leinwand, stanzt das Bild selbst
     wieder aus (destination-out) und malt diese Ebene im sceneFunc des Konva.Image unter dem Bild. Ohne ctx.filter kein Stil auf
     der Bühne (HTML zeigt ihn trotzdem). */
  const BS_ARTEN = {
    schatten: { farbe: '#000000', abstand: 10, richtung: 45, unschaerfe: 10, deckkraft: 60 },
    kontur: { farbe: '#ffffff', staerke: 6 },
    leuchten: { farbe: '#ffd400', staerke: 16, deckkraft: 80 },
  };
  const BS_BEREICH = { abstand: [0, 100], richtung: [0, 360], unschaerfe: [0, 50], deckkraft: [0, 100], staerke: [1, 40] };
  const BS_EBENE = new WeakMap();   // Konva.Image → { c: Leinwand, fx, fy: Rand als Anteil der Bildbreite/-höhe }

  /** Bild-Stil bereinigt (gleiche Regeln wie SlideRenderer::bildStilOf); null = keiner. */
  function normBildStil(s) {
    if (!s || typeof s !== 'object' || Array.isArray(s) || typeof s.art !== 'string'
      || !Object.prototype.hasOwnProperty.call(BS_ARTEN, s.art)) return null;
    const out = { art: s.art };
    Object.keys(BS_ARTEN[s.art]).forEach((k) => {
      const vorgabe = BS_ARTEN[s.art][k];
      const v = s[k];
      if (typeof vorgabe === 'string') {
        const f = typeof v === 'string' ? v.trim().toLowerCase() : '';
        out[k] = /^#[0-9a-f]{6}$/.test(f) ? f : vorgabe;
      } else {
        const b = BS_BEREICH[k];
        const n = (typeof v === 'number' || (typeof v === 'string' && v.trim() !== '')) ? Number(v) : NaN;
        out[k] = Number.isFinite(n) ? Math.max(b[0], Math.min(b[1], Math.round(n))) : vorgabe;
      }
    });
    return out;
  }

  function bsZahl(v) {
    const r = Math.round(v * 100) / 100;
    return (r === 0 || Object.is(r, -0)) ? '0' : String(r);
  }

  /** Ausdehnung über den Rahmen hinaus in Folienpixeln (wie SlideRenderer::bildStilRand). */
  function bsRand(s) {
    if (s.art === 'schatten') return s.abstand + 3 * s.unschaerfe + 2;
    if (s.art === 'leuchten') return 3 * s.staerke + 2;
    return s.staerke + 2;
  }

  /** CSS-Kette für `filter`; kx/ky/kb = Massstab Folienpixel → Leinwandpixel (HTML: 1). */
  function bildStilCss(s, kx, ky, kb) {
    kx = kx || 1; ky = ky || 1; kb = kb || 1;
    const ds = (x, y, b, farbe) => 'drop-shadow(' + bsZahl(x) + 'px ' + bsZahl(y) + 'px ' + bsZahl(b) + 'px ' + farbe + ')';
    if (s.art === 'schatten') {
      const r = s.richtung * Math.PI / 180;
      return ds(s.abstand * Math.cos(r) * kx, s.abstand * Math.sin(r) * ky, s.unschaerfe * kb, gradRgba(s.farbe, s.deckkraft));
    }
    if (s.art === 'leuchten') {
      const c = gradRgba(s.farbe, s.deckkraft);
      return ds(0, 0, s.staerke * 0.5 * kb, c) + ' ' + ds(0, 0, s.staerke * kb, c);
    }
    const st = s.staerke;
    const n = Math.max(0, Math.min(5, Math.ceil(Math.log2(Math.max(1, st)))));
    const schritte = [];
    for (let i = 1; i <= n; i++) schritte.push(st / Math.pow(2, i));
    schritte.push(n > 0 ? st / Math.pow(2, n) : st);
    schritte.push(-st);
    return schritte.map((d) => ds(d * kx, 0, 0, s.farbe)).concat(schritte.map((d) => ds(0, d * ky, 0, s.farbe))).join(' ');
  }

  /** Stil-Ebene zu Quelle `quelle` (Bild oder gefilterte Leinwand) zeichnen bzw. entfernen; sceneFunc einmal setzen. */
  function bildStilZeichnen(node, quelle, st) {
    if (!st || !bfCtxFilter()) {
      BS_EBENE.delete(node);
      return;
    }
    const w = Math.max(1, node.width() * Math.abs(node.scaleX() || 1));
    const h = Math.max(1, node.height() * Math.abs(node.scaleY() || 1));
    let cw = quelle.naturalWidth || quelle.width || w;
    let ch = quelle.naturalHeight || quelle.height || h;
    const mass = Math.min(1, 2560 / Math.max(cw, ch));
    cw = Math.max(1, Math.round(cw * mass));
    ch = Math.max(1, Math.round(ch * mass));
    const kx = cw / w, ky = ch / h;
    const rand = bsRand(st);
    const px = Math.ceil(rand * kx), py = Math.ceil(rand * ky);
    const alt = BS_EBENE.get(node);
    const c = (alt && alt.c) || document.createElement('canvas');
    c.width = cw + 2 * px;
    c.height = ch + 2 * py;
    const ctx = c.getContext('2d');
    ctx.clearRect(0, 0, c.width, c.height);
    ctx.filter = bildStilCss(st, kx, ky, Math.sqrt(kx * ky));
    ctx.drawImage(quelle, px, py, cw, ch);
    ctx.filter = 'none';
    /* Nur die Wirkung behalten: das Bild darüber zeichnet Konva selbst (mit Rahmen). */
    ctx.globalCompositeOperation = 'destination-out';
    ctx.drawImage(quelle, px, py, cw, ch);
    ctx.globalCompositeOperation = 'source-over';
    BS_EBENE.set(node, { c: c, fx: px / cw, fy: py / ch });
    if (node.getAttr('sceneFunc') !== bsSzene) node.sceneFunc(bsSzene);
  }

  /** sceneFunc der Bild-Knoten mit Stil: Ebene unter dem Bild, dann die normale Konva-Zeichnung (Bild + Rahmen). */
  function bsSzene(ctx, shape) {
    const e = BS_EBENE.get(shape);
    if (e && normBildStil(shape.getAttr('bildStil'))) {
      const bw = shape.width(), bh = shape.height();
      ctx.drawImage(e.c, -e.fx * bw, -e.fy * bh, bw * (1 + 2 * e.fx), bh * (1 + 2 * e.fy));
    }
    bildSzene(ctx, shape);
  }

  /** sceneFunc aller Bild-Knoten (4.17.2): Bild zuerst, Rahmen darüber, mittig auf der Kante — wie SlideRenderer (rect nach image)
      und PowerPoint. Konva.Image zeichnet den Strich vor dem Bild, das Bild deckte so die innere Hälfte zu; lag die äussere
      Hälfte ausserhalb der Folie, war vom Rahmen auf der Bühne nichts zu sehen (Fall Urs 29.11., PPTX-Rahmen 30 px). */
  function bildSzene(ctx, shape) {
    const w = shape.width(), h = shape.height();
    if (shape.hasFill()) {
      ctx.beginPath();
      ctx.rect(0, 0, w, h);
      ctx.closePath();
      ctx.fillShape(shape);
    }
    const img = shape.image();
    if (img) {
      const cw = shape.cropWidth(), ch = shape.cropHeight();
      if (cw && ch) ctx.drawImage(img, shape.cropX(), shape.cropY(), cw, ch, 0, 0, w, h);
      else ctx.drawImage(img, 0, 0, w, h);
    }
    if (shape.hasStroke()) {
      ctx.beginPath();
      ctx.rect(0, 0, w, h);
      ctx.closePath();
      ctx.strokeShape(shape);
    }
  }

  /* Verlaufsfarbe mit Deckkraft (0–100) als rgba; gleiche Rechnung in SlideRenderer::gradStop (3.12.23). */
  function gradRgba(hex, alpha) {
    const a = Math.max(0, Math.min(100, alpha === undefined || alpha === null || alpha === '' ? 100 : Number(alpha))) / 100;
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim());
    if (!m) return hex;
    const n = parseInt(m[1], 16);
    return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  /* Farbpunkte des Verlaufs (3.12.29): [{c:'#hex', a:0–100, p:0–100}], mindestens zwei. Ältere Objekte haben nur
     gradColor1/2 (+ gradAlpha1/2) → zwei Punkte bei 0 % und 100 %. gradColor1/2 und gradAlpha1/2 bleiben als erster/letzter
     Punkt gespeichert (PPTX/ODP-Export). Gleiche Regeln in SlideRenderer::gradStopsOf. */
  function normGradStops(list) {
    if (!Array.isArray(list)) return null;
    const out = list.map((s) => ({
      c: /^#[0-9a-f]{6}$/i.test(String(s && s.c || '')) ? String(s.c) : '#3a6c8d',
      a: Number.isFinite(parseInt(s && s.a, 10)) ? Math.max(0, Math.min(100, parseInt(s.a, 10))) : 100,
      p: Number.isFinite(parseInt(s && s.p, 10)) ? Math.max(0, Math.min(100, parseInt(s.p, 10))) : 0,
    })).slice(0, 12);
    return out.length >= 2 ? out : null;
  }
  function getGradStops(node) {
    const own = normGradStops(node.getAttr('gradStops'));
    if (own) return own;
    return [
      { c: node.getAttr('gradColor1') || '#3a6c8d', a: gradAlpha(node, 1), p: 0 },
      { c: node.getAttr('gradColor2') || '#87b42b', a: gradAlpha(node, 2), p: 100 },
    ];
  }
  function setGradStops(node, stops) {
    const list = normGradStops(stops) || getGradStops(node);
    node.setAttr('gradStops', list);
    const sorted = list.slice().sort((x, y) => x.p - y.p);
    node.setAttr('gradColor1', sorted[0].c);
    node.setAttr('gradColor2', sorted[sorted.length - 1].c);
    node.setAttr('gradAlpha1', sorted[0].a);
    node.setAttr('gradAlpha2', sorted[sorted.length - 1].a);
  }
  function gradCss(stops, angle) {
    const sorted = stops.slice().sort((x, y) => x.p - y.p);
    return 'linear-gradient(' + angle + 'deg, ' + sorted.map((s) => gradRgba(s.c, s.a) + ' ' + s.p + '%').join(', ') + ')';
  }

  function gradAlpha(node, i) {
    const v = node.getAttr('gradAlpha' + i);
    return v === undefined || v === null ? 100 : Math.max(0, Math.min(100, parseInt(v, 10)));
  }

  function applyShapeGradientVisual(node) {
    const type = node.getAttr('objType');
    const angle = node.getAttr('gradAngle') || 0;
    const c1 = gradRgba(node.getAttr('gradColor1') || '#3a6c8d', gradAlpha(node, 1));
    const c2 = gradRgba(node.getAttr('gradColor2') || '#87b42b', gradAlpha(node, 2));
    let w, h, ox = 0, oy = 0;
    if (type === 'ellipse') {
      w = node.radiusX() * 2; h = node.radiusY() * 2;
      ox = -node.radiusX(); oy = -node.radiusY();
    } else if (type === 'shape') {
      w = node.getAttr('baseW') || 100; h = node.getAttr('baseH') || 100;
    } else {
      w = node.width(); h = node.height();
    }
    const rad = (angle - 90) * Math.PI / 180;
    const dx = Math.cos(rad), dy = Math.sin(rad);
    /* Länge der Verlaufslinie wie CSS linear-gradient (Präsentation, Miniaturen): |w·sin α| + |h·cos α|; vorher die Diagonale,
       dadurch lagen die Farbpunkte auf der Bühne weiter auseinander als in der Präsentation (3.12.34, Urs 27.11.). */
    const a = angle * Math.PI / 180;
    const half = (Math.abs(w * Math.sin(a)) + Math.abs(h * Math.cos(a))) / 2;
    const cx = ox + w / 2, cy = oy + h / 2;
    node.fillLinearGradientStartPoint({ x: cx - dx * half, y: cy - dy * half });
    node.fillLinearGradientEndPoint({ x: cx + dx * half, y: cy + dy * half });
    const flat = [];
    getGradStops(node).slice().sort((x, y) => x.p - y.p).forEach((s) => flat.push(s.p / 100, gradRgba(s.c, s.a)));
    node.fillLinearGradientColorStops(flat.length >= 4 ? flat : [0, c1, 1, c2]);
    node.fillPriority('linear-gradient');
  }

  /* 4.17.3 (Urs 29.11.: Rahmen mit Fläche «Keine» «kann ich mit der Maus beinahe nicht positionieren»), Nachtrag:
     Trefferfläche für Rechteck, Ellipse und Formen. Die Form der Bühne wird nachgezeichnet (eigene sceneFunc der Art) mit
     - Kontur immer greifbar, Streifen mindestens 10 Bildpunkte am Bildschirm (auch dünne Linien und Formen ohne Kontur);
     - Innere einer Form ohne Füllung nur, solange sie markiert ist (dann zum Ziehen greifbar). Sonst geht der Klick zum
       Objekt darunter; liegt dort nichts, wählt finishMarquee die Form (leereFormUnterZeiger), Aufziehen beginnt wie auf
       leerer Fläche. Formen mit Füllung sind auf der ganzen Fläche greifbar wie bisher. */
  function trefferStreifen(shape) {
    const sc = Math.abs(shape.getAbsoluteScale().x) || 1;
    const hsw = shape.hitStrokeWidth();
    const basis = hsw === 'auto' ? ((shape.strokeEnabled() && shape.stroke()) ? (shape.strokeWidth() || 0) : 0) : (Number(hsw) || 0);
    return Math.max(basis, 10 / sc);
  }

  function formOhneFuellung(shape) {
    return !shape.fillEnabled() || shape.getAttr('fillType') === 'none';
  }

  function flaechenTreffer(ctx, shape) {
    const szene = typeof shape.getSceneFunc === 'function' ? shape.getSceneFunc() : shape._sceneFunc;
    if (typeof szene !== 'function') return;
    const innen = !formOhneFuellung(shape) || (SF.selectedNodes || []).indexOf(shape) !== -1;
    const flaeche = () => { if (innen) { ctx.setAttr('fillStyle', shape.colorKey); ctx.fill(); } };
    const kontur = () => { ctx.setAttr('lineWidth', trefferStreifen(shape)); ctx.setAttr('strokeStyle', shape.colorKey); ctx.stroke(); };
    const p = Object.create(ctx);
    p.fillStrokeShape = () => { flaeche(); kontur(); };
    p.fillShape = flaeche;
    p.strokeShape = kontur;
    szene.call(shape, p, shape);
  }

  /** Oberste geschlossene Form ohne Füllung, in deren Innerem der Zeiger steht (Rechteck/Form: Umriss-Box, Ellipse genau). */
  function leereFormUnterZeiger() {
    const pos = SF.stage && SF.stage.getPointerPosition();
    if (!pos) return null;
    const liste = getTopLevelNodes().filter((n) => n.isVisible() && n.listening()
      && typeof n.hitFunc === 'function' && n.hitFunc() === flaechenTreffer
      && !(typeof n.closed === 'function' && !n.closed())
      && formOhneFuellung(n)).sort((a, b) => b.zIndex() - a.zIndex());
    for (const n of liste) {
      const t = n.getAbsoluteTransform().copy().invert().point(pos);
      if (n.getAttr('objType') === 'ellipse') {
        const rx = n.radiusX(), ry = n.radiusY();
        if (rx > 0 && ry > 0 && (t.x * t.x) / (rx * rx) + (t.y * t.y) / (ry * ry) <= 1) return n;
        continue;
      }
      const r = n.getSelfRect();
      if (t.x >= r.x && t.x <= r.x + r.width && t.y >= r.y && t.y <= r.y + r.height) return n;
    }
    return null;
  }

  function setShapeFill(node, obj) {
    if (obj.fillType === 'gradient') {
      node.setAttr('fillType', 'gradient');
      node.setAttr('gradColor1', obj.gradColor1 || '#3a6c8d');
      node.setAttr('gradColor2', obj.gradColor2 || '#87b42b');
      node.setAttr('gradAngle', obj.gradAngle !== undefined ? obj.gradAngle : 90);
      node.setAttr('gradAlpha1', obj.gradAlpha1 !== undefined ? obj.gradAlpha1 : 100);
      node.setAttr('gradAlpha2', obj.gradAlpha2 !== undefined ? obj.gradAlpha2 : 100);
      if (normGradStops(obj.gradStops)) node.setAttr('gradStops', normGradStops(obj.gradStops));
      node.fillEnabled(true);
      applyShapeGradientVisual(node);
    } else if (obj.fillType === 'none') {
      node.setAttr('fillType', 'none');
      node.fillEnabled(false);
    } else {
      node.setAttr('fillType', 'solid');
      node.fillEnabled(true);
      node.fillPriority('color');
      node.fill(obj.fill || '#cccccc');
    }
  }

  /* ---------- Tabelle ----------
     Eine Tabelle ist eine Konva-Gruppe: je Zelle ein Rahmen-Rechteck und ein Text.
     Die Zeilenhöhe richtet sich nach dem Inhalt (gemessen, nicht geraten) — so steht
     die Tabelle auf der Folie gleich wie im Editor, denn der Renderer lässt die
     Zeilen ebenfalls vom Inhalt wachsen. */
  const TABLE_DEFAULTS = {
    fontFamily: 'Open Sans', fontSize: 44, color: '#ffffff', align: 'left',
    borderColor: '#ffffff', borderWidth: 2, cellPadding: 10, lineHeight: 1.25,
    headerRow: true, headerColor: '', headerFill: 'transparent', headerFillOpacity: 1,
    stripeRows: false, stripeFill: 'transparent', stripeOpacity: 0.15,
  };

  /**
   * Füllfarbe einer Zeile aus Farbe und Füllstärke. Gibt `null` zurück, wenn nichts
   * zu füllen ist — eine Konva-Form ohne `fill` zeichnet keine Fläche.
   */
  function tableFuellung(hex, anteil) {
    const farbe = String(hex || '');
    if (!farbe || farbe === 'transparent') return null;
    const a = Math.max(0, Math.min(1, Number(anteil ?? 1)));
    if (!(a > 0)) return null;
    if (a >= 1) return farbe;
    const m = /^#?([0-9a-f]{6})$/i.exec(farbe);
    if (!m) return farbe;
    const z = parseInt(m[1], 16);
    return 'rgba(' + ((z >> 16) & 255) + ',' + ((z >> 8) & 255) + ',' + (z & 255) + ',' + a.toFixed(3) + ')';
  }

  function normalizeTableRows(rows) {
    if (!Array.isArray(rows) || rows.length === 0) return [['', ''], ['', '']];
    const cols = rows.reduce((m, r) => Math.max(m, Array.isArray(r) ? r.length : 0), 0) || 1;
    return rows.map((r) => {
      const row = Array.isArray(r) ? r.slice(0, cols) : [];
      while (row.length < cols) row.push('');
      return row.map((c) => (c === null || c === undefined ? '' : String(c)));
    });
  }

  function tableAttr(group, key) {
    const v = group.getAttr(key);
    return (v === undefined || v === null) ? TABLE_DEFAULTS[key] : v;
  }

  /** Spaltenbreiten in Pixeln aus den Anteilen. */
  function tableColPixels(group, cols) {
    const totalW = Math.max(40, group.getAttr('tableW') || 800);
    let parts = group.getAttr('tableColWidths');
    if (!Array.isArray(parts) || parts.length !== cols) {
      parts = new Array(cols).fill(1);
    }
    const sauber = parts.map((p) => Math.max(0, Number(p) || 0));
    const sum = sauber.reduce((a, b) => a + b, 0);
    /* Sind alle Anteile null (oder Unsinn), werden die Spalten gleich breit —
       sonst käme eine Tabelle mit Breite null heraus, also eine unsichtbare. */
    if (sum <= 0) return new Array(cols).fill(totalW / cols);
    return sauber.map((p) => (p / sum) * totalW);
  }

  /** Zeichnet die Gruppe neu und gibt die Gesamthöhe zurück. */
  function drawTable(group) {
    const rows = normalizeTableRows(group.getAttr('tableRows'));
    group.setAttr('tableRows', rows);
    const cols = rows[0].length;
    const colW = tableColPixels(group, cols);
    const pad = Math.max(0, Number(tableAttr(group, 'cellPadding')) || 0);
    const fontSize = Math.max(6, Number(tableAttr(group, 'fontSize')) || 32);
    const fontFamily = tableAttr(group, 'fontFamily');
    const color = tableAttr(group, 'color');
    const align = tableAttr(group, 'align');
    const lineHeight = Number(tableAttr(group, 'lineHeight')) || 1.25;
    const borderColor = tableAttr(group, 'borderColor');
    const borderWidth = Math.max(0, Number(tableAttr(group, 'borderWidth')) || 0);
    const headerRow = !!tableAttr(group, 'headerRow');
    const headerColor = tableAttr(group, 'headerColor') || color;
    const kopfFuellung = headerRow
      ? tableFuellung(tableAttr(group, 'headerFill'), tableAttr(group, 'headerFillOpacity'))
      : null;
    const streifenFuellung = tableAttr(group, 'stripeRows')
      ? tableFuellung(tableAttr(group, 'stripeFill'), tableAttr(group, 'stripeOpacity'))
      : null;

    group.destroyChildren();

    /* Erst messen, dann zeichnen: die Höhe einer Zeile ist die höchste Zelle darin.
       Der Markdown-Auszeichnungen wegen wird roh gemessen — ein `**` mehr oder
       weniger verschiebt die Höhe nicht nennenswert. */
    const texts = [];
    const rowH = rows.map((row, r) => {
      let hoch = fontSize * lineHeight;
      row.forEach((cell, c) => {
        const t = new Konva.Text({
          text: String(cell || ''),
          width: Math.max(10, colW[c] - 2 * pad),
          fontSize: fontSize,
          fontFamily: fontFamily,
          fontStyle: (headerRow && r === 0) ? 'bold' : 'normal',
          lineHeight: lineHeight,
          fill: (headerRow && r === 0) ? headerColor : color,
          align: align,
          listening: false,
        });
        texts.push({ node: t, r: r, c: c });
        hoch = Math.max(hoch, t.height());
      });
      return Math.round(hoch + 2 * pad);
    });

    let y = 0;
    rows.forEach((row, r) => {
      let x = 0;
      /* Kopfzeile zuerst; sonst jede zweite Zeile unterhalb der Kopfzeile. */
      const fuellung = (headerRow && r === 0)
        ? kopfFuellung
        : ((streifenFuellung && (r - (headerRow ? 1 : 0)) % 2 === 1) ? streifenFuellung : null);
      row.forEach((cell, c) => {
        group.add(new Konva.Rect({
          x: x, y: y, width: colW[c], height: rowH[r],
          fill: fuellung || undefined,
          stroke: (borderWidth > 0 && borderColor && borderColor !== 'transparent') ? borderColor : undefined,
          strokeWidth: borderWidth,
          listening: false,
        }));
        x += colW[c];
      });
      y += rowH[r];
    });
    texts.forEach((eintrag) => {
      let x = 0;
      for (let i = 0; i < eintrag.c; i++) x += colW[i];
      let oben = 0;
      for (let i = 0; i < eintrag.r; i++) oben += rowH[i];
      eintrag.node.x(x + pad);
      eintrag.node.y(oben + pad);
      group.add(eintrag.node);
    });

    const gesamtH = rowH.reduce((a, b) => a + b, 0);
    group.setAttr('tableH', gesamtH);
    group.setAttr('tableRowH', rowH);
    /* Trefferfläche, damit die ganze Tabelle anklickbar ist und nicht nur die Linien:
       ein fast durchsichtiges Rechteck zuunterst, dasselbe Mittel wie bei den
       Objektgruppen (`sf-group-hit`). Eine Gruppe kennt kein `hitFunc` — das ist
       Sache einer Form, und der Aufruf warf einen Fehler, bevor die Tabelle
       überhaupt auf die Folie kam (Urs, 24.10.). */
    const treffer = new Konva.Rect({
      name: 'sf-table-hit',
      x: 0,
      y: 0,
      width: Math.max(40, group.getAttr('tableW') || 800),
      height: Math.max(20, gesamtH),
      fill: 'rgba(0,0,0,0.001)',
      listening: true,
    });
    group.add(treffer);
    treffer.moveToBottom();

    /* Spaltenbreite ziehen: über jeder Trennlinie liegt ein schmaler Griff. Gezogen
       wird nur er; die Tabelle selbst wird erst beim Loslassen neu gezeichnet, denn
       `destroyChildren()` würde den Griff mitten im Ziehen zerstören. */
    let grenze = 0;
    for (let i = 0; i < cols - 1; i++) {
      grenze += colW[i];
      const griff = new Konva.Rect({
        name: 'sf-table-col',
        x: grenze - 5,
        y: 0,
        width: 10,
        height: gesamtH,
        fill: 'rgba(0,0,0,0.001)',
        draggable: true,
        dragBoundFunc: function (pos) {
          /* Nur waagrecht: die Höhe bleibt, wo sie beim Anfassen war. */
          const y = this.getAttr('zieheY');
          return { x: pos.x, y: (y === undefined || y === null) ? pos.y : y };
        },
      });
      griff.setAttr('colIndex', i);
      const zeigen = (farbe, zeiger) => {
        griff.fill(farbe);
        const buehne = SF.stage && SF.stage.container();
        if (buehne) buehne.style.cursor = zeiger;
        refreshCanvas();
      };
      griff.on('mouseenter', () => zeigen('rgba(255,255,255,0.28)', 'col-resize'));
      griff.on('mouseleave', () => { if (!griff.isDragging()) zeigen('rgba(0,0,0,0.001)', ''); });
      griff.on('dragstart', () => {
        griff.setAttr('zieheY', griff.absolutePosition().y);
        zeigen('rgba(255,255,255,0.55)', 'col-resize');
      });
      griff.on('dragend', () => {
        const breiten = tableColPixels(group, cols);
        const nr = griff.getAttr('colIndex');
        const links = breiten.slice(0, nr).reduce((a, b) => a + b, 0);
        const rechts = links + breiten[nr] + breiten[nr + 1];
        const mindestens = 24;
        const neu = Math.min(Math.max(griff.x() + 5, links + mindestens), rechts - mindestens);
        breiten[nr] = neu - links;
        breiten[nr + 1] = rechts - neu;
        /* Pixel taugen als Anteile: `tableColPixels()` rechnet sie über ihre Summe
           ohnehin wieder auf die Tabellenbreite um. */
        group.setAttr('tableColWidths', breiten);
        const buehne = SF.stage && SF.stage.container();
        if (buehne) buehne.style.cursor = '';
        drawTable(group);
        refreshCanvas();
        scheduleSave();
      });
      group.add(griff);
    }
    return gesamtH;
  }

  /** Zeitstrahl neu zeichnen (nach jeder Änderung am Modell oder an der Grösse). */
  function drawTimeline(group) {
    window.SfTimeline.draw(group, group.getAttr('tlData'), group.getAttr('tlW') || 1600, group.getAttr('tlH') || 700);
  }

  /* ---------- Webseite (4.13.0) ----------
     Felder wie src/Webseite.php::normalize (gleiche Regeln); `pruefung` ist nur die Anzeige der letzten Prüfung im Editor. */
  function wsUrlRichtig(v) {
    let u = String(v == null ? '' : v);
    u = (window.HubUrl && typeof window.HubUrl.normalize === 'function') ? window.HubUrl.normalize(u) : u.replace(/\s+/g, '');
    if (u.length > 2048 || !/^https?:\/\/[^\/?#\s"'<>`]+/i.test(u) || /[\x00-\x20\x7f"'<>`]/.test(u)) return '';
    /* 4.13.2 (Controller Befund 1): gleiche strenge Host-Regel wie Webseite::hostAus */
    const m = /^https?:\/\/([^\/?#]*)/i.exec(u);
    const aut = m ? m[1].toLowerCase() : '';
    if (!aut || /[@\\%]/.test(aut) || !/^(\[[0-9a-f:.]+\]|[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::\d{1,5})?$/.test(aut)) return '';
    return u;
  }
  function wsZahl(v, min, max, vorgabe) {
    const n = Math.round(Number(v));
    return Number.isFinite(n) ? Math.max(min, Math.min(max, n)) : vorgabe;
  }
  function normWebseite(o) {
    const src = o && typeof o === 'object' ? o : {};
    const a = src.ausschnitt && typeof src.ausschnitt === 'object' ? src.ausschnitt : {};
    const sb = src.sandbox && typeof src.sandbox === 'object' ? src.sandbox : {};
    const takt = Math.round(Number(src.takt) || 0);
    const out = {
      url: wsUrlRichtig(src.url),
      zoom: wsZahl(src.zoom == null ? 100 : src.zoom, 25, 200, 100),
      ausschnitt: { x: wsZahl(a.x || 0, 0, 20000, 0), y: wsZahl(a.y || 0, 0, 20000, 0) },
      takt: takt <= 0 ? 0 : Math.min(1440, takt),
      interaktiv: !!src.interaktiv,
      sandbox: { formulare: !!sb.formulare, popups: !!sb.popups },
    };
    const p = src.pruefung;
    if (p && typeof p === 'object' && ['ja', 'nein', 'unbekannt'].indexOf(p.einbettbar) !== -1) {
      out.pruefung = { einbettbar: p.einbettbar, grund: /^[a-z_]{1,32}$/.test(String(p.grund || '')) ? String(p.grund) : '' };
    }
    return out;
  }
  function wsText(key, fallback) {
    return (I.ws && I.ws[key]) || fallback;
  }
  /** Zustand als Text: «einbettbar» / «blockiert: Grund» / «nicht geprüft». */
  function wsZustand(d) {
    if (!d.url) return { text: wsText('keinUrl', 'Adresse eingeben'), farbe: '#b8c4ce' };
    const p = d.pruefung;
    if (!p) return { text: wsText('stateOffen', 'nicht geprüft'), farbe: '#b8c4ce' };
    const grund = p.grund && p.grund !== 'ok' ? wsText('grund' + p.grund.replace(/_([a-z])/g, (m, c) => c.toUpperCase()).replace(/^./, (c) => c.toUpperCase()), p.grund) : '';
    if (p.einbettbar === 'ja') return { text: wsText('stateJa', 'einbettbar'), farbe: '#7fd18b' };
    if (p.einbettbar === 'nein') return { text: wsText('stateNein', 'blockiert') + (grund ? ': ' + grund : ''), farbe: '#ff8a80' };
    return { text: wsText('stateUnbekannt', 'unbekannt') + (grund ? ': ' + grund : ''), farbe: '#ffd27f' };
  }
  function wsHost(url) {
    try { return new URL(url).hostname; } catch (e) { return ''; }
  }
  /** Vorschau-Feld auf der Bühne: Rahmen, Kopfleiste, Globus, Host, Adresse, Zustand (kein iframe auf der Leinwand). */
  function drawWebseite(group) {
    const K = window.Konva;
    const d = normWebseite(group.getAttr('wsData'));
    const W = Math.max(40, group.getAttr('wsW') || 1000), H = Math.max(40, group.getAttr('wsH') || 560);
    group.destroyChildren();
    const basis = Math.max(14, Math.min(48, Math.min(W, H) / 14));
    const kopfH = Math.min(H * 0.14, basis * 1.6);
    group.add(new K.Rect({ name: 'sf-ws-hit', x: 0, y: 0, width: W, height: H, fill: '#1a222b', stroke: '#9dc3dc', strokeWidth: 2, strokeScaleEnabled: false }));
    group.add(new K.Rect({ x: 0, y: 0, width: W, height: kopfH, fill: '#2a3642' }));
    [0, 1, 2].forEach((i) => group.add(new K.Circle({ x: kopfH * (0.5 + i * 0.55), y: kopfH / 2, radius: kopfH * 0.16, fill: '#5d6f7f' })));
    const zustand = wsZustand(d);
    const g = Math.min(W, H) * 0.2;
    const gx = W / 2 - g / 2, gy = kopfH + (H - kopfH) * 0.12;
    group.add(new K.Circle({ x: W / 2, y: gy + g / 2, radius: g * 0.375, stroke: '#dce8f2', strokeWidth: Math.max(1.5, g / 16) }));
    group.add(new K.Path({ x: gx, y: gy, scaleX: g / 24, scaleY: g / 24, data: 'M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z',
      stroke: '#dce8f2', strokeWidth: 1.8, lineCap: 'round', lineJoin: 'round' }));
    let y = gy + g + basis * 0.6;
    const zeile = (text, size, farbe, bold) => {
      if (y + size > H - 4) return;
      group.add(new K.Text({ x: basis, y: y, width: W - 2 * basis, text: text, fontSize: size, fontFamily: 'Open Sans',
        fontStyle: bold ? 'bold' : 'normal', fill: farbe, align: 'center', wrap: 'none', ellipsis: true }));
      y += size * 1.35;
    };
    zeile(d.url ? wsHost(d.url) : wsText('type', 'Webseite'), basis * 1.15, '#ffffff', true);
    if (d.url) zeile(d.url, basis * 0.75, '#b8c4ce', false);
    zeile(zustand.text, basis * 0.8, zustand.farbe, true);
    group.getChildren().forEach((c) => c.listening(false));
    group.findOne('.sf-ws-hit').listening(true);
  }

  /* Kalender (4.13): das Bild zeichnet der Server (api.php kalender_daten → SVG, wie in der Wiedergabe); hier nur Fläche + Bild. */
  function drawKalender(group) {
    const w = group.getAttr('kalW') || 1200, h = group.getAttr('kalH') || 600;
    let flaeche = group.findOne('.kalFlaeche');
    let bild = group.findOne('.kalBild');
    let hinweis = group.findOne('.kalHinweis');
    if (!flaeche) {
      flaeche = new Konva.Rect({ name: 'kalFlaeche', stroke: 'rgba(255,255,255,0.35)', strokeWidth: 2, dash: [10, 6], fill: 'rgba(0,0,0,0.01)' });
      bild = new Konva.Image({ name: 'kalBild', listening: false });
      hinweis = new Konva.Text({ name: 'kalHinweis', fill: 'rgba(255,255,255,0.75)', fontSize: 28, align: 'center', verticalAlign: 'middle', listening: false, text: '' });
      group.add(flaeche, bild, hinweis);
    }
    flaeche.size({ width: w, height: h });
    hinweis.size({ width: w, height: h });
    const img = group._kalImg;
    bild.image(img || null);
    bild.size({ width: w, height: h });
    bild.visible(!!img);
    flaeche.strokeEnabled(!img);
    hinweis.text(img ? '' : (group._kalStatus && group._kalStatus.laedt === false && group._kalStatus.fehler ? group._kalStatus.fehler : 'Kalender wird geladen …'));
  }

  function kalStatusZeigen(group) {
    if (SF.selectedNode === group && window.SfKalender) window.SfKalender.status(document.getElementById('sfKalPanel'), group._kalStatus);
  }

  /** SVG des Kalenders beim Server holen (Einstellungen aus dem Editor, auch ungespeichert); bei Fehler bleibt das alte Bild. */
  function kalLaden(group, sofort) {
    if (!window.SfKalender) return;
    clearTimeout(group._kalT);
    group._kalT = setTimeout(async () => {
      const seq = (group._kalSeq || 0) + 1;
      group._kalSeq = seq;
      const alt = group._kalStatus || {};
      group._kalStatus = Object.assign({}, alt, { laedt: true });
      kalStatusZeigen(group);
      try {
        const w = Math.round(group.getAttr('kalW') || 1200), h = Math.round(group.getAttr('kalH') || 600);
        // Ungespeicherte Einstellungen (`objekt`) nur mit Bearbeiten-Recht (Server prüft); sonst das gespeicherte Objekt
        const q = { objektId: group.id(), svg: 1, w: w, h: h };
        if (SF.canEdit) q.objekt = window.SfKalender.normalize(group.getAttr('kalData'));
        const r = await apiSend('kalender_daten', q);
        if (seq !== group._kalSeq) return;
        group._kalStatus = { laedt: false, stand: r.stand || alt.stand || '', fehler: r.fehler || '', anzahl: r.anzahl };
        if (r.svg) {
          const img = new Image();
          img.onload = () => {
            if (seq !== group._kalSeq) return;
            group._kalImg = img;
            drawKalender(group);
            if (group.getLayer()) refreshCanvas();
          };
          img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(r.svg);
        }
      } catch (e) {
        if (seq !== group._kalSeq) return;
        group._kalStatus = { laedt: false, stand: alt.stand || '', fehler: (e && e.message) || 'Fehler', anzahl: alt.anzahl };
      }
      drawKalender(group);
      if (group.getLayer()) refreshCanvas();
      kalStatusZeigen(group);
    }, sofort ? 0 : 400);
  }

  /* Datenfeld (4.15.0): Text wie ein Textfeld. Zeilen für Termine/Geburtstage/Wetter holt der Server (api.php datenfeld_daten),
     Uhr/Datum rechnet der Browser (SfDatenfeld.lokal, nachgeführt von dfUhrTakt). */
  function drawDatenfeld(group) {
    if (!window.SfDatenfeld) return;
    const w = group.getAttr('dfW') || 600, h = group.getAttr('dfH') || 120;
    const f = window.SfDatenfeld.formatNormalize(group.getAttr('dfFormat'));
    const df = window.SfDatenfeld.normalize(group.getAttr('dfData'));
    let flaeche = group.findOne('.dfFlaeche');
    let txt = group.findOne('.dfText');
    if (!flaeche) {
      flaeche = new Konva.Rect({ name: 'dfFlaeche', stroke: 'rgba(255,255,255,0.35)', strokeWidth: 2, dash: [10, 6], fill: 'rgba(0,0,0,0.01)' });
      txt = new Konva.Text({ name: 'dfText', listening: false, wrap: 'word', ellipsis: true });
      group.add(flaeche, txt);
    }
    flaeche.size({ width: w, height: h });
    const zeilen = window.SfDatenfeld.lokal(df) || group._dfZeilen || [];
    const st = group._dfStatus || {};
    let inhalt = zeilen.join('\n');
    const leer = !inhalt;
    if (leer) inhalt = st.laedt ? 'Wird geladen …' : (st.fehler || df.leerText || (I.typeDatenfeld || 'Datenfeld'));
    txt.setAttrs({
      width: w, height: h, text: inhalt, fontFamily: f.schrift, fontSize: f.groesse, fill: leer ? 'rgba(255,255,255,0.65)' : f.farbe,
      fontStyle: f.fett && f.kursiv ? 'italic bold' : (f.fett ? 'bold' : (f.kursiv ? 'italic' : 'normal')),
      align: { links: 'left', mitte: 'center', rechts: 'right' }[f.ausrichtung],
      verticalAlign: { oben: 'top', mitte: 'middle', unten: 'bottom' }[f.vertikal],
      lineHeight: f.zeilenabstand / 100,
    });
    flaeche.strokeEnabled(leer);
    /* 4.26.0: Uhr analog/Studio — gleiche Zeichnung wie auf dem Bildschirm (SfZeitwort.uhrZeichnen), statt Text. */
    const bild = df.quelle === 'uhr' && df.uhr && df.uhr.stil !== 'digital' && window.SfZeitwort && window.SfZeitwort.uhrZeichnen;
    let uhr = group.findOne('.dfUhr');
    if (bild && !uhr) {
      uhr = new Konva.Shape({ name: 'dfUhr', listening: false, sceneFunc: (ctx) => {
        const g = uhr.getParent(), d = g && window.SfDatenfeld.normalize(g.getAttr('dfData')), ff = g && window.SfDatenfeld.formatNormalize(g.getAttr('dfFormat'));
        if (!d || !ff) return;
        window.SfZeitwort.uhrZeichnen(ctx._context, g.getAttr('dfW') || 600, g.getAttr('dfH') || 120, window.SfZeitwort.teile('', new Date()),
          { stil: d.uhr.stil, sek: d.uhr.sekunden, farbe: ff.farbe, akzent: d.uhr.akzent, schrift: ff.schrift });
      } });
      group.add(uhr);
    }
    if (uhr) uhr.visible(!!bild);
    txt.visible(!bild);
    if (bild) flaeche.strokeEnabled(false);
  }

  function dfStatusZeigen(group) {
    if (SF.selectedNode === group && window.SfDatenfeld) window.SfDatenfeld.status(document.getElementById('sfDfPanel'), group._dfStatus);
  }

  /** Zeilen beim Server holen (Einstellungen aus dem Editor, auch ungespeichert); bei Fehler bleibt der alte Stand. */
  function dfLaden(group, sofort) {
    if (!window.SfDatenfeld) return;
    clearTimeout(group._dfT);
    const df = window.SfDatenfeld.normalize(group.getAttr('dfData'));
    if (window.SfDatenfeld.MIT_DATEN.indexOf(df.quelle) === -1) {
      group._dfStatus = {};
      drawDatenfeld(group);
      if (group.getLayer()) refreshCanvas();
      return;
    }
    group._dfT = setTimeout(async () => {
      const seq = (group._dfSeq || 0) + 1;
      group._dfSeq = seq;
      const alt = group._dfStatus || {};
      group._dfStatus = Object.assign({}, alt, { laedt: true });
      dfStatusZeigen(group);
      try {
        // Vorschau nur mit Bearbeiten-Recht (Server prüft): Einstellungen aus dem Editor, Daten mit den Rechten der angemeldeten Person.
        if (!SF.canEdit) throw new Error('Vorschau der Daten nur mit Bearbeiten-Recht.');
        const r = await apiSend('datenfeld_daten', { df: df });
        if (seq !== group._dfSeq) return;
        group._dfZeilen = Array.isArray(r.zeilen) && (r.zeilen.length || !r.fehler) ? r.zeilen.map(String) : (group._dfZeilen || []);
        group._dfStatus = { laedt: false, stand: r.stand || alt.stand || '', fehler: r.fehler || '' };
      } catch (e) {
        if (seq !== group._dfSeq) return;
        group._dfStatus = { laedt: false, stand: alt.stand || '', fehler: (e && e.message) || 'Fehler' };
      }
      drawDatenfeld(group);
      if (group.getLayer()) refreshCanvas();
      dfStatusZeigen(group);
    }, sofort ? 0 : 400);
  }

  /** Uhr/Datum auf der Bühne nachführen (eine Prüfung je Sekunde, gezeichnet nur bei geändertem Text). */
  function dfUhrTakt() {
    if (!SF.layer || !window.SfDatenfeld) return;
    let neu = false;
    SF.layer.find((n) => n.getAttr && n.getAttr('objType') === 'datenfeld').forEach((g) => {
      const z = window.SfDatenfeld.lokal(g.getAttr('dfData'));
      const t = g.findOne('.dfText');
      const u = g.findOne('.dfUhr');
      if (u && u.visible()) { neu = true; return; }   // 4.26.0: Analog/Studio jede Sekunde neu
      if (z && t && t.text() !== z.join('\n')) { drawDatenfeld(g); neu = true; }
    });
    if (neu) SF.layer.batchDraw();
  }
  setInterval(dfUhrTakt, 1000);

  function createNode(obj) {
    const common = {
      id: obj.id,
      rotation: obj.rotation || 0,
      opacity: obj.opacity !== undefined ? obj.opacity : 1,
      draggable: SF.canEdit,
      animType: obj.animType || 'none',
      animOrder: obj.animOrder || 1,
      animAutoAdvance: obj.animAutoAdvance || 0,
      animDuration: obj.animDuration || 0,
      animExit: normExit(obj.animExit) || undefined,
    };
    if (obj.type === 'text') {
      const styleParts = [];
      if (obj.italic) styleParts.push('italic');
      if (obj.fontWeight === 'bold') styleParts.push('bold');
      const decoParts = [];
      if (obj.underline) decoParts.push('underline');
      if (obj.strikethrough) decoParts.push('line-through');
      // SfRichText (3.12.33) zeichnet die Auszeichnung formatiert; ohne sf-markup.js wie bisher Konva.Text.
      const TextClass = SfRichText || Konva.Text;
      const node = new TextClass(Object.assign({}, common, {
        x: obj.x, y: obj.y, width: obj.w,
        text: obj.text || 'Text',
        fontVariant: obj.smallCaps ? 'small-caps' : 'normal',
        fontSize: obj.fontSize || 32,
        fontFamily: obj.fontFamily || 'Open Sans',
        fontStyle: styleParts.length ? styleParts.join(' ') : 'normal',
        textDecoration: decoParts.length ? decoParts.join(' ') : '',
        fill: obj.color || '#ffffff',
        align: obj.align || 'left',
        lineHeight: obj.lineHeight || 1.2,
      }));
      node.setAttr('objType', 'text');
      const setRole = obj.setRole || obj.logosRole;
      if (setRole) node.setAttr('setRole', setRole);
      if (obj.styleId) node.setAttr('styleId', obj.styleId);   // 4.42.0: Verknüpfung mit dem Stil des Set-Designs
      node.setAttr('lineHeight', obj.lineHeight || 1.2);
      node.setAttr('letterSpacing', obj.letterSpacing || 0);
      node.letterSpacing((obj.letterSpacing || 0) * (obj.fontSize || 32));
      node.setAttr('uppercase', !!obj.uppercase);
      node.setAttr('smallCaps', !!obj.smallCaps);
      node.setAttr('animPerLine', !!obj.animPerLine);
      node.setAttr('textAnim', normTextAnim(obj.textAnim, obj.animType) || undefined);
      node.setAttr('textStil', normTextStil(obj.textStil) || undefined);
      node.setAttr('textForm', normTextForm(obj.textForm) || undefined);
      node.setAttr('quotesAuf', typeof obj.quotesAuf === 'string' && obj.quotesAuf ? obj.quotesAuf : undefined);   // 4.52.0: vom Stil ergänzt, nur Anzeige
      node.setAttr('quotesZu', typeof obj.quotesZu === 'string' && obj.quotesZu ? obj.quotesZu : undefined);
      node.setAttr('bulletChar', typeof obj.bulletChar === 'string' && obj.bulletChar ? obj.bulletChar : undefined);   // 4.51.0: Zeichen kommt vom Stil
      node.setAttr('textCols', obj.textCols > 1 ? Math.min(4, parseInt(obj.textCols, 10) || 1) : undefined);
      node.setAttr('textColGap', obj.textCols > 1 && obj.textColGap != null ? obj.textColGap : undefined);
      /* Dynamisches Textfeld (4.17.0): Marken im Text, Takt für Termin-Marken (Minuten). */
      if (obj.dyn) {
        node.setAttr('dyn', true);
        node.setAttr('dynTakt', Math.max(1, Math.min(1440, parseInt(obj.dynTakt, 10) || 5)));
        if (obj.dynTermin && typeof obj.dynTermin === 'object') node.setAttr('dynTermin', obj.dynTermin);   // 4.67.0: eigene Termin-Quelle des Feldes
      }
      return node;
    }
    if (obj.type === 'ellipse') {
      const rx = (obj.w || 160) / 2, ry = (obj.h || 120) / 2;
      const node = new Konva.Ellipse(Object.assign({}, common, {
        x: (obj.x || 0) + rx, y: (obj.y || 0) + ry,
        radiusX: rx, radiusY: ry,
        stroke: (obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : undefined,
        strokeWidth: obj.strokeWidth || 0,
        hitFunc: flaechenTreffer,
      }));
      node.setAttr('objType', 'ellipse');
      setShapeFill(node, obj);
      return node;
    }
    if (obj.type === 'image') {
      const node = new Konva.Image(Object.assign({}, common, {
        x: obj.x || 0, y: obj.y || 0,
        width: obj.w || 400, height: obj.h || 260,
        stroke: (obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : undefined,
        strokeWidth: obj.strokeWidth || 0,
        sceneFunc: bildSzene,
      }));
      node.setAttr('objType', 'image');
      node.setAttr('src', obj.src || '');
      if (obj.iconId) node.setAttr('iconId', obj.iconId);
      if (obj.iconColor) node.setAttr('iconColor', obj.iconColor);
      if (obj.mediaRef) node.setAttr('mediaRef', obj.mediaRef);
      const bf = normBildFilter(obj.bildFilter);
      if (bf) node.setAttr('bildFilter', bf);
      const bs = normBildStil(obj.bildStil);
      if (bs) node.setAttr('bildStil', bs);
      spiegelAnKnoten(node, obj);   // 4.20.0
      if (!obj.deferImageLoad) loadImageAsync(node, obj.src, obj.iconColor);
      return node;
    }
    if (obj.type === 'video') {
      const w = obj.w || 400, h = obj.h || 260;
      const group = new Konva.Group(Object.assign({}, common, { x: obj.x || 0, y: obj.y || 0 }));
      const rect = new Konva.Rect({ width: w, height: h, fill: '#0c0e12', stroke: '#3a6c8d', strokeWidth: 1 });
      const label = new Konva.Text({
        width: w, height: h, text: I.typeVideo || 'Video', align: 'center', verticalAlign: 'middle',
        fill: '#8b92a3', fontSize: 22, fontFamily: 'Open Sans', name: 'sf-vid-label',
      });
      /* 4.18.0: Standbild mit Ausschnitt und Bildfilter (vidBildSzene). */
      const bild = new Konva.Shape({ width: w, height: h, listening: false, name: 'sf-vid-bild', sceneFunc: vidBildSzene });
      group.add(rect);
      group.add(bild);
      group.add(label);
      group.setAttr('objType', 'video');
      const va = normAusschnitt(obj.ausschnitt);
      if (va) group.setAttr('ausschnitt', va);
      const vf = normBildFilter(obj.bildFilter);
      if (vf) group.setAttr('bildFilter', vf);
      spiegelAnKnoten(group, obj);   // 4.20.0
      const vz = normVideoZeit(obj);
      if (vz.vIn) group.setAttr('vIn', vz.vIn);
      if (vz.vOut !== null) group.setAttr('vOut', vz.vOut);
      if (vz.vTempo !== 1) group.setAttr('vTempo', vz.vTempo);
      group.setAttr('src', obj.src || '');
      group.setAttr('baseW', w);
      group.setAttr('baseH', h);
      group.setAttr('playTrigger', obj.playTrigger || 'manual');
      group.setAttr('playDelay', obj.playDelay || 0);
      group.setAttr('hideControls', !!obj.hideControls);
      group.setAttr('loop', !!obj.loop);
      group.setAttr('keepPlaying', !!obj.keepPlaying);
      if (obj.mediaRef) group.setAttr('mediaRef', obj.mediaRef);
      if (obj.poster) group.setAttr('poster', obj.poster);
      else if (SF.canEdit && obj.src) standbildFuerKnoten(group);
      return group;
    }
    if (obj.type === 'audio') {
      const w = obj.w || 280, h = obj.h || 56;
      const group = new Konva.Group(Object.assign({}, common, { x: obj.x || 0, y: obj.y || 0 }));
      const rect = new Konva.Rect({ width: w, height: h, fill: '#0c0e12', stroke: '#87b42b', strokeWidth: 1, cornerRadius: 6 });
      const label = new Konva.Text({
        width: w, height: h, text: I.typeAudio || 'Audio', align: 'center', verticalAlign: 'middle',
        fill: '#8b92a3', fontSize: 16, fontFamily: 'Open Sans',
      });
      group.add(rect);
      group.add(label);
      group.setAttr('objType', 'audio');
      group.setAttr('src', obj.src || '');
      group.setAttr('baseW', w);
      group.setAttr('baseH', h);
      group.setAttr('playTrigger', obj.playTrigger || 'manual');
      group.setAttr('playDelay', obj.playDelay || 0);
      group.setAttr('hideControls', !!obj.hideControls);
      group.setAttr('loop', !!obj.loop);
      group.setAttr('keepPlaying', !!obj.keepPlaying);
      return group;
    }
    if (obj.type === 'shape') {
      const w = obj.w || 200, h = obj.h || 200;
      const shapeType = obj.shapeType || 'triangle';
      const isOpen = !!SHAPE_OPEN[shapeType];
      const node = new Konva.Line(Object.assign({}, common, {
        x: obj.x || 0, y: obj.y || 0,
        points: buildShapePoints(shapeType, w, h, obj),
        closed: !isOpen,
        lineCap: isOpen ? 'round' : 'butt',
        lineJoin: isOpen ? 'round' : 'miter',
        stroke: isOpen ? ((obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : '#ffffff') : ((obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : undefined),
        strokeWidth: isOpen ? (obj.strokeWidth || 3) : (obj.strokeWidth || 0),
        /* Trefferfläche mindestens 12 Punkte breit: Eine 2 Punkte dünne Linie liesse
           sich sonst kaum anklicken — bei 80 % Zoom sind das keine zwei Bildpunkte.
           Betrifft nur das Anwählen, nicht die Darstellung. */
        hitStrokeWidth: Math.max(12, (isOpen ? (obj.strokeWidth || 3) : (obj.strokeWidth || 0)) + 8),
        hitFunc: flaechenTreffer,
      }));
      node.setAttr('objType', 'shape');
      node.setAttr('shapeType', shapeType);
      node.setAttr('baseW', w);
      node.setAttr('baseH', h);
      node.setAttr('starPoints', obj.starPoints || 5);
      node.setAttr('arrowStyle', obj.arrowStyle || 'right');
      node.setAttr('arrowHead', obj.arrowHead || 40);
      node.setAttr('arrowShaft', obj.arrowShaft || 30);
      node.setAttr('bracketStyle', obj.bracketStyle || 'curly-left');
      node.setAttr('bubbleStyle', obj.bubbleStyle || 'rect-left');
      if (!isOpen) setShapeFill(node, obj);
      return node;
    }
    if (obj.type === 'table') {
      const group = new Konva.Group(Object.assign({}, common, {
        x: obj.x || 0, y: obj.y || 0,
      }));
      group.setAttr('objType', 'table');
      group.setAttr('tableRows', normalizeTableRows(obj.rows));
      group.setAttr('tableColWidths', Array.isArray(obj.colWidths) ? obj.colWidths.slice() : null);
      group.setAttr('tableW', obj.w || 800);
      group.setAttr('tableH', obj.h || 300);
      Object.keys(TABLE_DEFAULTS).forEach((k) => {
        if (obj[k] !== undefined) group.setAttr(k, obj[k]);
      });
      drawTable(group);
      return group;
    }
    if (obj.type === 'timeline') {
      /* Zeitstrahl (3.12.48): Modell in `tlData`, Zeichnen und Berechnung in sf-timeline.js. */
      const group = new Konva.Group(Object.assign({}, common, {
        x: obj.x || 0, y: obj.y || 0,
      }));
      group.setAttr('objType', 'timeline');
      group.setAttr('tlData', window.SfTimeline.normalize(obj));
      group.setAttr('tlW', Math.max(40, obj.w || 1600));
      group.setAttr('tlH', Math.max(40, obj.h || 700));
      drawTimeline(group);
      return group;
    }
    if (obj.type === 'webseite') {
      const group = new Konva.Group(Object.assign({}, common, { x: obj.x || 0, y: obj.y || 0 }));
      group.setAttr('objType', 'webseite');
      group.setAttr('wsData', normWebseite(obj));
      group.setAttr('wsW', Math.max(40, obj.w || 1000));
      group.setAttr('wsH', Math.max(40, obj.h || 560));
      drawWebseite(group);
      return group;
    }
    if (obj.type === 'kalender') {
      const group = new Konva.Group(Object.assign({}, common, { x: obj.x || 0, y: obj.y || 0 }));
      group.setAttr('objType', 'kalender');
      group.setAttr('kalData', window.SfKalender ? window.SfKalender.normalize(obj) : {});
      group.setAttr('kalW', Math.max(40, obj.w || 1200));
      group.setAttr('kalH', Math.max(30, obj.h || 600));
      drawKalender(group);
      kalLaden(group, true);
      return group;
    }
    if (obj.type === 'datenfeld') {
      const group = new Konva.Group(Object.assign({}, common, { x: obj.x || 0, y: obj.y || 0 }));
      group.setAttr('objType', 'datenfeld');
      group.setAttr('dfData', window.SfDatenfeld ? window.SfDatenfeld.normalize(obj.df) : (obj.df || {}));
      group.setAttr('dfFormat', window.SfDatenfeld ? window.SfDatenfeld.formatNormalize(obj.dfFormat) : (obj.dfFormat || {}));
      group.setAttr('dfW', Math.max(40, obj.w || 600));
      group.setAttr('dfH', Math.max(20, obj.h || 120));
      drawDatenfeld(group);
      dfLaden(group, true);
      return group;
    }
    if (obj.type === 'group') {
      const group = new Konva.Group(Object.assign({}, common, {
        x: obj.x || 0, y: obj.y || 0,
      }));
      group.setAttr('objType', 'objectGroup');
      (obj.children || []).forEach((childObj) => {
        const child = createNode(childObj);
        group.add(child);
        child.listening(false);
        child.draggable(false);
      });
      updateGroupHitRect(group);
      return group;
    }
    const node = new Konva.Rect(Object.assign({}, common, {
      x: obj.x || 0, y: obj.y || 0,
      width: obj.w || 200, height: obj.h || 120,
      stroke: (obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : undefined,
      strokeWidth: obj.strokeWidth || 0,
      hitFunc: flaechenTreffer,
    }));
    node.setAttr('objType', 'rect');
    setShapeFill(node, obj);
    return node;
  }

  function shapeFillData(node) {
    const fillType = node.getAttr('fillType') || 'solid';
    if (fillType === 'gradient') {
      return {
        fillType: 'gradient',
        gradColor1: node.getAttr('gradColor1') || '#3a6c8d',
        gradColor2: node.getAttr('gradColor2') || '#87b42b',
        gradAngle: node.getAttr('gradAngle') || 90,
        gradAlpha1: gradAlpha(node, 1),
        gradAlpha2: gradAlpha(node, 2),
        gradStops: getGradStops(node),
      };
    }
    if (fillType === 'none') {
      return { fillType: 'none' };
    }
    return { fillType: 'solid', fill: node.fill() || '#cccccc' };
  }

  /* 4.11.5 (Urs 29.11.: «Das Logo wird plötzlich nicht mehr recht angezeigt»): Läuft gerade die Effekt-Vorschau auf der Bühne
     (playEffectOnStage, z. B. «Beim Wählen abspielen»), stehen x/y/Deckkraft/Massstab nur vorübergehend auf Tween-Werten.
     Gespeichert wird immer der Bearbeitungsstand vor der Vorschau — sonst landete z. B. Deckkraft 0 in der Datei. */
  /**
   * 4.42.0: styleId bleibt nur, solange das Objekt noch dem Stil entspricht. Ändert jemand von Hand
   * Schrift, Grösse, Farbe, Schnitt oder Ausrichtung, ist die Verknüpfung gelöst (zentral beim Serialisieren,
   * der Stil-Anwendungspfad bleibt unberührt). Ohne bekannten Stil bleibt die Verknüpfung stehen.
   */
  function linkedStyleId(node, obj) {
    const sid = node.getAttr('styleId');
    if (!sid) return '';
    const t = (SF.textTemplates || []).find((tt) => tt.id === sid);
    if (!t) return sid;
    // Feldliste vom Server (Design::STYLE_FIELDS, wie PHP applyStyle): jedes dort angewendete Feld zählt für «Handformatierung».
    // lineHeight/letterSpacing nur, wenn der Stil sie setzt.
    const fields = Array.isArray(SF.designStyleFields) && SF.designStyleFields.length
      ? SF.designStyleFields
      : ['fontFamily', 'fontSize', 'color', 'fontWeight', 'italic', 'underline', 'strikethrough', 'uppercase', 'smallCaps', 'align'];
    const nah = (a, b) => Math.abs(Number(a) - Number(b)) < 0.02;
    const same = fields.every((k) => {
      switch (k) {
        case 'fontFamily': return (t.fontFamily || 'Open Sans') === obj.fontFamily;
        case 'fontSize': return Math.round(t.fontSize || 32) === obj.fontSize;
        case 'color': return String(t.color || '#ffffff').toLowerCase() === String(obj.color || '').toLowerCase();
        case 'fontWeight': return (t.fontWeight === 'bold' ? 'bold' : 'normal') === obj.fontWeight;
        case 'align': return (t.align || 'left') === obj.align;
        case 'lineHeight':
        case 'letterSpacing':
          return t[k] === undefined || t[k] === null || nah(t[k], obj[k]);
        default: return !!t[k] === !!obj[k];
      }
    });
    if (!same) {
      node.setAttr('styleId', null);
      return '';
    }
    return sid;
  }

  function nodeToObject(node) {
    const b = node && node._sfPlayBase;
    if (!b) return nodeToObjectRoh(node);
    const jetzt = { x: node.x(), y: node.y(), opacity: node.opacity(), scaleX: node.scaleX(), scaleY: node.scaleY() };
    node.setAttrs(b);
    try { return nodeToObjectRoh(node); } finally { node.setAttrs(jetzt); }
  }

  function nodeToObjectRoh(node) {
    const type = node.getAttr('objType');
    const base = {
      id: node.id(),
      type: type,
      rotation: Math.round(node.rotation()),
      opacity: Math.round((node.opacity() + Number.EPSILON) * 100) / 100,
      animType: node.getAttr('animType') || 'none',
      animOrder: node.getAttr('animOrder') || 1,
      animAutoAdvance: node.getAttr('animAutoAdvance') || 0,
      animDuration: node.getAttr('animDuration') || 0,
    };
    const baseExit = nodeExit(node);
    if (baseExit) base.animExit = baseExit;
    if (type === 'text') {
      const styleStr = node.fontStyle() || '';
      const decoStr = node.textDecoration() || '';
      const textObj = Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round(node.width() * node.scaleX()), h: Math.round(node.height() * node.scaleY()),
        text: textOhneStilZeichen(node),
        fontFamily: node.fontFamily(),
        fontSize: Math.round(node.fontSize()),
        fontWeight: styleStr.indexOf('bold') !== -1 ? 'bold' : 'normal',
        italic: styleStr.indexOf('italic') !== -1,
        underline: decoStr.indexOf('underline') !== -1,
        strikethrough: decoStr.indexOf('line-through') !== -1,
        uppercase: !!node.getAttr('uppercase'),
        smallCaps: !!node.getAttr('smallCaps'),
        animPerLine: !!node.getAttr('animPerLine'),
        textAnim: nodeTextAnim(node) || undefined,
        textStil: nodeTextStil(node) || undefined,
        textForm: nodeTextForm(node) || undefined,
        textCols: nodeTextCols(node) > 1 ? nodeTextCols(node) : undefined,
        textColGap: nodeTextCols(node) > 1 && node.getAttr('textColGap') != null ? nodeTextColGap(node) : undefined,
        lineHeight: node.getAttr('lineHeight') || node.lineHeight() || 1.2,
        letterSpacing: node.getAttr('letterSpacing') ?? (node.letterSpacing() / Math.max(1, node.fontSize())),
        color: node.fill(),
        align: node.align(),
      });
      const setRole = node.getAttr('setRole') || node.getAttr('logosRole');
      if (setRole) textObj.setRole = setRole;
      const styleId = linkedStyleId(node, textObj);
      if (styleId) textObj.styleId = styleId;
      if (node.getAttr('dyn')) {
        textObj.dyn = true;
        textObj.dynTakt = node.getAttr('dynTakt') || 5;
        if (node.getAttr('dynTermin')) textObj.dynTermin = node.getAttr('dynTermin');
      }
      return textObj;
    }
    if (type === 'table') {
      const rows = normalizeTableRows(node.getAttr('tableRows'));
      const breite = Math.round((node.getAttr('tableW') || 800) * (node.scaleX() || 1));
      const hoehe = Math.round((node.getAttr('tableH') || 200) * (node.scaleY() || 1));
      const tabelle = Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: breite, h: hoehe,
        rows: rows,
      });
      const spalten = node.getAttr('tableColWidths');
      if (Array.isArray(spalten) && spalten.length === rows[0].length) {
        tabelle.colWidths = spalten.slice();
      }
      Object.keys(TABLE_DEFAULTS).forEach((k) => {
        tabelle[k] = tableAttr(node, k);
      });
      return tabelle;
    }
    if (type === 'datenfeld') {
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round((node.getAttr('dfW') || 600) * (node.scaleX() || 1)),
        h: Math.round((node.getAttr('dfH') || 120) * (node.scaleY() || 1)),
        df: JSON.parse(JSON.stringify(window.SfDatenfeld ? window.SfDatenfeld.normalize(node.getAttr('dfData')) : (node.getAttr('dfData') || {}))),
        dfFormat: JSON.parse(JSON.stringify(window.SfDatenfeld ? window.SfDatenfeld.formatNormalize(node.getAttr('dfFormat')) : (node.getAttr('dfFormat') || {}))),
      });
    }
    if (type === 'kalender') {
      const daten = JSON.parse(JSON.stringify(window.SfKalender ? window.SfKalender.normalize(node.getAttr('kalData')) : (node.getAttr('kalData') || {})));
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round((node.getAttr('kalW') || 1200) * (node.scaleX() || 1)),
        h: Math.round((node.getAttr('kalH') || 600) * (node.scaleY() || 1)),
      }, daten);
    }
    if (type === 'timeline') {
      const daten = JSON.parse(JSON.stringify(window.SfTimeline.normalize(node.getAttr('tlData'))));
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round((node.getAttr('tlW') || 1600) * (node.scaleX() || 1)),
        h: Math.round((node.getAttr('tlH') || 700) * (node.scaleY() || 1)),
      }, daten);
    }
    if (type === 'webseite') {
      const ws = JSON.parse(JSON.stringify(normWebseite(node.getAttr('wsData'))));
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round((node.getAttr('wsW') || 1000) * (node.scaleX() || 1)),
        h: Math.round((node.getAttr('wsH') || 560) * (node.scaleY() || 1)),
      }, ws);
    }
    if (type === 'ellipse') {
      const rx = node.radiusX() * node.scaleX(), ry = node.radiusY() * node.scaleY();
      return Object.assign(base, {
        x: Math.round(node.x() - rx), y: Math.round(node.y() - ry),
        w: Math.round(rx * 2), h: Math.round(ry * 2),
        stroke: node.stroke() || 'transparent', strokeWidth: node.strokeWidth() || 0,
      }, shapeFillData(node));
    }
    if (type === 'image') {
      const data = {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round(node.width() * node.scaleX()), h: Math.round(node.height() * node.scaleY()),
        src: node.getAttr('src') || '',
        stroke: node.stroke() || 'transparent',
        strokeWidth: node.strokeWidth() || 0,
      };
      const iconId = node.getAttr('iconId');
      const iconColor = node.getAttr('iconColor');
      if (iconId) data.iconId = iconId;
      if (iconColor) data.iconColor = iconColor;
      const mediaRef = node.getAttr('mediaRef');
      if (mediaRef) data.mediaRef = mediaRef;
      const bf = normBildFilter(node.getAttr('bildFilter'));
      if (bf) data.bildFilter = bf;
      const bs = normBildStil(node.getAttr('bildStil'));
      if (bs) data.bildStil = bs;
      spiegelInDaten(node, data);   // 4.20.0
      return Object.assign(base, data);
    }
    if (type === 'video') {
      const baseW = node.getAttr('baseW') || 400, baseH = node.getAttr('baseH') || 260;
      const videoData = {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round(baseW * node.scaleX()), h: Math.round(baseH * node.scaleY()),
        src: node.getAttr('src') || '',
        playTrigger: node.getAttr('playTrigger') || 'manual',
        playDelay: node.getAttr('playDelay') || 0,
        hideControls: !!node.getAttr('hideControls'),
        loop: !!node.getAttr('loop'),
        keepPlaying: !!node.getAttr('keepPlaying'),
      };
      if (node.getAttr('mediaRef')) videoData.mediaRef = node.getAttr('mediaRef');
      if (node.getAttr('poster')) videoData.poster = node.getAttr('poster');
      const va = normAusschnitt(node.getAttr('ausschnitt'));
      if (va) videoData.ausschnitt = va;
      const vf = normBildFilter(node.getAttr('bildFilter'));
      if (vf) videoData.bildFilter = vf;
      spiegelInDaten(node, videoData);   // 4.20.0
      const vz = normVideoZeit({ vIn: node.getAttr('vIn'), vOut: node.getAttr('vOut'), vTempo: node.getAttr('vTempo') });
      if (vz.vIn) videoData.vIn = vz.vIn;
      if (vz.vOut !== null) videoData.vOut = vz.vOut;
      if (vz.vTempo !== 1) videoData.vTempo = vz.vTempo;
      return Object.assign(base, videoData);
    }
    if (type === 'audio') {
      const baseW = node.getAttr('baseW') || 280, baseH = node.getAttr('baseH') || 56;
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round(baseW * node.scaleX()), h: Math.round(baseH * node.scaleY()),
        src: node.getAttr('src') || '',
        playTrigger: node.getAttr('playTrigger') || 'manual',
        playDelay: node.getAttr('playDelay') || 0,
        hideControls: !!node.getAttr('hideControls'),
        loop: !!node.getAttr('loop'),
        keepPlaying: !!node.getAttr('keepPlaying'),
      });
    }
    if (type === 'objectGroup') {
      const parent = node.getParent();
      const rect = node.getClientRect({ relativeTo: parent || SF.layer });
      return {
        id: node.id(),
        type: 'group',
        x: Math.round(node.x()),
        y: Math.round(node.y()),
        w: Math.max(1, Math.round(rect.width)),
        h: Math.max(1, Math.round(rect.height)),
        rotation: Math.round(node.rotation()),
        opacity: Math.round((node.opacity() + Number.EPSILON) * 100) / 100,
        animType: node.getAttr('animType') || 'none',
        animOrder: node.getAttr('animOrder') || 1,
        animAutoAdvance: node.getAttr('animAutoAdvance') || 0,
        animDuration: node.getAttr('animDuration') || 0,
        children: getGroupContentChildren(node).map((child) => nodeToObject(child)),
      };
    }
    if (type === 'shape') {
      const baseW = node.getAttr('baseW') || 200, baseH = node.getAttr('baseH') || 200;
      return Object.assign(base, {
        x: Math.round(node.x()), y: Math.round(node.y()),
        w: Math.round(baseW * node.scaleX()), h: Math.round(baseH * node.scaleY()),
        shapeType: node.getAttr('shapeType') || 'triangle',
        starPoints: node.getAttr('starPoints') || 5,
        arrowStyle: node.getAttr('arrowStyle') || 'right',
        arrowHead: node.getAttr('arrowHead') || 40,
        arrowShaft: node.getAttr('arrowShaft') || 30,
        bracketStyle: node.getAttr('bracketStyle') || 'curly-left',
        bubbleStyle: node.getAttr('bubbleStyle') || 'rect-left',
        stroke: node.stroke() || 'transparent', strokeWidth: node.strokeWidth() || 0,
      }, shapeFillData(node));
    }
    return Object.assign(base, {
      x: Math.round(node.x()), y: Math.round(node.y()),
      w: Math.round(node.width() * node.scaleX()), h: Math.round(node.height() * node.scaleY()),
      stroke: node.stroke() || 'transparent', strokeWidth: node.strokeWidth() || 0,
    }, shapeFillData(node));
  }

  function normalizeScale(node) {
    const type = node.getAttr('objType');
    if (type === 'ellipse') {
      node.radiusX(Math.max(5, node.radiusX() * node.scaleX()));
      node.radiusY(Math.max(5, node.radiusY() * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
    } else if (type === 'rect') {
      node.width(Math.max(5, node.width() * node.scaleX()));
      node.height(Math.max(5, node.height() * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
    } else if (type === 'image') {
      node.width(Math.max(5, node.width() * node.scaleX()));
      node.height(Math.max(5, node.height() * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      bildFilterNachGroesse(node);
    } else if (type === 'text') {
      node.width(Math.max(20, node.width() * node.scaleX()));
      node.scaleX(1); node.scaleY(1);
    } else if (type === 'table') {
      /* Nur die Breite wird eingebacken, die Höhe ergibt sich aus dem Inhalt —
         sonst sähe die Tabelle nach dem Neuladen anders aus als beim Ziehen, weil
         der Renderer die Zeilen ebenfalls vom Inhalt wachsen lässt. */
      node.setAttr('tableW', Math.max(60, (node.getAttr('tableW') || 800) * node.scaleX()));
      node.scaleX(1); node.scaleY(1);
      drawTable(node);
    } else if (type === 'timeline') {
      node.setAttr('tlW', Math.max(40, (node.getAttr('tlW') || 1600) * node.scaleX()));
      node.setAttr('tlH', Math.max(40, (node.getAttr('tlH') || 700) * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      drawTimeline(node);
    } else if (type === 'webseite') {
      node.setAttr('wsW', Math.max(40, (node.getAttr('wsW') || 1000) * node.scaleX()));
      node.setAttr('wsH', Math.max(40, (node.getAttr('wsH') || 560) * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      drawWebseite(node);
    } else if (type === 'kalender') {
      node.setAttr('kalW', Math.max(40, (node.getAttr('kalW') || 1200) * node.scaleX()));
      node.setAttr('kalH', Math.max(30, (node.getAttr('kalH') || 600) * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      drawKalender(node);
      kalLaden(node);
    } else if (type === 'datenfeld') {
      node.setAttr('dfW', Math.max(40, (node.getAttr('dfW') || 600) * node.scaleX()));
      node.setAttr('dfH', Math.max(20, (node.getAttr('dfH') || 120) * node.scaleY()));
      node.scaleX(1); node.scaleY(1);
      drawDatenfeld(node);
    } else if (type === 'shape') {
      const newW = Math.max(10, (node.getAttr('baseW') || 100) * node.scaleX());
      const newH = Math.max(10, (node.getAttr('baseH') || 100) * node.scaleY());
      node.points(buildShapePoints(node.getAttr('shapeType'), newW, newH, nodeShapeCfg(node)));
      node.setAttr('baseW', newW);
      node.setAttr('baseH', newH);
      node.scaleX(1); node.scaleY(1);
      if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
    }
    // 'video' (Konva.Group): Skalierung bewusst NICHT zurücksetzen,
    // w/h werden beim Speichern aus baseW/baseH * scale berechnet.
  }

  function scaleChildNode(child, sx, sy) {
    const type = child.getAttr('objType');
    if (type === 'ellipse') {
      child.radiusX(Math.max(5, child.radiusX() * sx));
      child.radiusY(Math.max(5, child.radiusY() * sy));
      child.scaleX(1); child.scaleY(1);
      if (child.getAttr('fillType') === 'gradient') applyShapeGradientVisual(child);
    } else if (type === 'rect') {
      child.width(Math.max(5, child.width() * sx));
      child.height(Math.max(5, child.height() * sy));
      child.scaleX(1); child.scaleY(1);
      if (child.getAttr('fillType') === 'gradient') applyShapeGradientVisual(child);
    } else if (type === 'image') {
      child.width(Math.max(5, child.width() * sx));
      child.height(Math.max(5, child.height() * sy));
      child.scaleX(1); child.scaleY(1);
      bildFilterNachGroesse(child);
    } else if (type === 'text') {
      child.width(Math.max(20, child.width() * sx));
      child.scaleX(1); child.scaleY(1);
    } else if (type === 'shape') {
      const newW = Math.max(10, (child.getAttr('baseW') || 100) * sx);
      const newH = Math.max(10, (child.getAttr('baseH') || 100) * sy);
      child.points(buildShapePoints(child.getAttr('shapeType'), newW, newH, nodeShapeCfg(child)));
      child.setAttr('baseW', newW);
      child.setAttr('baseH', newH);
      child.scaleX(1); child.scaleY(1);
      if (child.getAttr('fillType') === 'gradient') applyShapeGradientVisual(child);
    } else if (type === 'video' || type === 'audio') {
      child.setAttr('baseW', Math.max(10, (child.getAttr('baseW') || 100) * sx));
      child.setAttr('baseH', Math.max(10, (child.getAttr('baseH') || 100) * sy));
      const rect = child.findOne('Rect');
      const label = child.findOne('Text');
      if (rect) { rect.width(child.getAttr('baseW')); rect.height(child.getAttr('baseH')); }
      if (label) { label.width(child.getAttr('baseW')); label.height(child.getAttr('baseH')); }
      child.scaleX(1); child.scaleY(1);
    } else if (type === 'timeline') {
      child.setAttr('tlW', Math.max(40, (child.getAttr('tlW') || 1600) * sx));
      child.setAttr('tlH', Math.max(40, (child.getAttr('tlH') || 700) * sy));
      child.scaleX(1); child.scaleY(1);
      drawTimeline(child);
    } else if (type === 'webseite') {
      child.setAttr('wsW', Math.max(40, (child.getAttr('wsW') || 1000) * sx));
      child.setAttr('wsH', Math.max(40, (child.getAttr('wsH') || 560) * sy));
      child.scaleX(1); child.scaleY(1);
      drawWebseite(child);
    } else if (type === 'kalender') {
      child.setAttr('kalW', Math.max(40, (child.getAttr('kalW') || 1200) * sx));
      child.setAttr('kalH', Math.max(30, (child.getAttr('kalH') || 600) * sy));
      child.scaleX(1); child.scaleY(1);
      drawKalender(child);
      kalLaden(child);
    } else if (type === 'datenfeld') {
      child.setAttr('dfW', Math.max(40, (child.getAttr('dfW') || 600) * sx));
      child.setAttr('dfH', Math.max(20, (child.getAttr('dfH') || 120) * sy));
      child.scaleX(1); child.scaleY(1);
      drawDatenfeld(child);
    } else if (type === 'objectGroup') {
      child.getChildren().forEach((grand) => {
        grand.x(grand.x() * sx);
        grand.y(grand.y() * sy);
        scaleChildNode(grand, sx, sy);
      });
      child.scaleX(1); child.scaleY(1);
    }
  }

  function normalizeGroupScale(group) {
    const sx = group.scaleX(), sy = group.scaleY();
    if (Math.abs(sx - 1) < 0.0001 && Math.abs(sy - 1) < 0.0001) return;
    group.getChildren().forEach((child) => {
      child.x(child.x() * sx);
      child.y(child.y() * sy);
      if (child.name() === 'sf-group-hit') return;
      scaleChildNode(child, sx, sy);
    });
    group.scaleX(1);
    group.scaleY(1);
    updateGroupHitRect(group);
  }

  function isObjectGroup(node) {
    return node && node.getAttr('objType') === 'objectGroup';
  }

  function getGroupContentChildren(group) {
    return group.getChildren().filter((c) => c.name() !== 'sf-group-hit');
  }

  function updateGroupHitRect(group) {
    if (!isObjectGroup(group)) return;
    const content = getGroupContentChildren(group);
    if (!content.length) return;

    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    content.forEach((child) => {
      const box = child.getClientRect({ relativeTo: group, skipStroke: false });
      minX = Math.min(minX, box.x);
      minY = Math.min(minY, box.y);
      maxX = Math.max(maxX, box.x + box.width);
      maxY = Math.max(maxY, box.y + box.height);
    });

    let hit = group.findOne('.sf-group-hit');
    if (!hit) {
      hit = new Konva.Rect({
        name: 'sf-group-hit',
        fill: 'rgba(0,0,0,0.001)',
        listening: true,
        draggable: false,
      });
      group.add(hit);
      hit.moveToBottom();
    }
    hit.setAttrs({
      x: minX,
      y: minY,
      width: Math.max(1, maxX - minX),
      height: Math.max(1, maxY - minY),
    });
  }

  function isTopLevelNode(node) {
    return node && node.name() === 'sf-node' && node.getParent() === SF.layer;
  }

  function getTopLevelNodes() {
    if (!SF.layer) return [];
    return SF.layer.getChildren().filter((n) => n.name() === 'sf-node');
  }

  function rectsIntersect(a, b) {
    return !(a.x + a.width < b.x || b.x + b.width < a.x || a.y + a.height < b.y || b.y + b.height < a.y);
  }

  function getNodesBounds(nodes, relativeTo) {
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    nodes.forEach((node) => {
      const box = node.getClientRect({ relativeTo: relativeTo || SF.layer });
      minX = Math.min(minX, box.x);
      minY = Math.min(minY, box.y);
      maxX = Math.max(maxX, box.x + box.width);
      maxY = Math.max(maxY, box.y + box.height);
    });
    return { minX, minY, width: maxX - minX, height: maxY - minY };
  }

  function decomposeRelativeTo(node, reference) {
    const matrix = node.getAbsoluteTransform().copy();
    matrix.multiply(reference.getAbsoluteTransform().copy().invert());
    return matrix.decompose();
  }

  function bakeNodeScale(node, sx, sy) {
    if (Math.abs(sx - 1) < 0.0001 && Math.abs(sy - 1) < 0.0001) {
      node.scaleX(1);
      node.scaleY(1);
      return;
    }
    const type = node.getAttr('objType');
    if (type === 'text') {
      node.width(Math.max(20, node.width() * sx));
      node.scaleX(1);
      node.scaleY(1);
    } else {
      scaleChildNode(node, sx, sy);
    }
  }

  function absoluteTransformToParent(node, newParent) {
    const absPos = node.getAbsolutePosition();
    const absRot = node.getAbsoluteRotation();
    const sx = node.scaleX();
    const sy = node.scaleY();
    node.moveTo(newParent);
    const inv = newParent.getAbsoluteTransform().copy().invert();
    node.position(inv.point(absPos));
    node.rotation(absRot - newParent.getAbsoluteRotation());
    node.scaleX(sx);
    node.scaleY(sy);
  }

  function absoluteTransformToLayer(node) {
    const absPos = node.getAbsolutePosition();
    const absRot = node.getAbsoluteRotation();
    const scale = decomposeRelativeTo(node, SF.layer);
    node.moveTo(SF.layer);
    const layerInv = SF.layer.getAbsoluteTransform().copy().invert();
    node.position(layerInv.point(absPos));
    node.rotation(absRot);
    bakeNodeScale(node, scale.scaleX, scale.scaleY);
  }

  function groupSelectedNodes() {
    if (!SF.canEdit) return;
    const nodes = SF.selectedNodes.filter(isTopLevelNode);
    if (nodes.length < 2) return;

    const bounds = getNodesBounds(nodes, SF.layer);
    const group = new Konva.Group({
      id: 'o' + Math.random().toString(16).slice(2, 10),
      x: bounds.minX,
      y: bounds.minY,
      draggable: true,
      rotation: 0,
      opacity: 1,
      animType: 'none',
      animOrder: 1,
      animAutoAdvance: 0,
      animDuration: 0,
    });
    group.setAttr('objType', 'objectGroup');
    group.name('sf-node');

    const minZ = Math.min(...nodes.map((n) => n.zIndex()));
    SF.layer.add(group);
    group.zIndex(minZ);

    nodes.slice().sort((a, b) => a.zIndex() - b.zIndex()).forEach((node) => {
      removeAnimationBadge(node);
      absoluteTransformToParent(node, group);
      node.name('sf-group-child');
      node.listening(false);
      node.draggable(false);
    });

    updateGroupHitRect(group);
    bindNodeEvents(group);
    if (SF.transformer) SF.transformer.moveToTop();
    selectNodes([group]);
    refreshCanvas();
    scheduleSave();
  }

  function ungroupSelected() {
    if (!SF.canEdit) return;
    const group = SF.selectedNodes.length === 1 ? SF.selectedNodes[0] : null;
    if (!isObjectGroup(group)) return;

    const children = getGroupContentChildren(group);
    const newNodes = [];
    children.forEach((child) => {
      absoluteTransformToLayer(child);
      child.name('sf-node');
      child.listening(true);
      child.draggable(true);
      bindNodeEvents(child);
      newNodes.push(child);
    });
    removeAnimationBadge(group);
    group.destroy();
    selectNodes(newNodes);
    refreshCanvas();
    scheduleSave();
  }

  function removeAnimationBadge(node) {
    if (node._sfBadge) { node._sfBadge.destroy(); node._sfBadge = null; }
  }

  /** Plaketten-Text: «1» nur ein, «1→2» ein und aus, «→2» nur aus. */
  function animBadgeText(node) {
    const ein = hatEinblenden(node) ? String(Math.max(1, parseInt(node.getAttr('animOrder'), 10) || 1)) : '';
    const aus = nodeExit(node);
    if (!ein && !aus) return '';
    return aus ? ein + '→' + aus.order : ein;
  }

  /** Schritt-Abzeichen der Effektliste: Pille je Schritt, «5 → 6» lesbar auch zweistellig (3.12.2). */
  function animBadgeHtml(node) {
    const ta = taOhneKlick(node) ? nodeTextAnim(node) : null;
    /* Text ohne Klick (4.7.0): «+» mit vorherigem, «↳» nach vorherigem statt einer Klick-Nummer. */
    const ein = hatEinblenden(node) ? String(Math.max(1, parseInt(node.getAttr('animOrder'), 10) || 1)) : (ta ? (ta.start === 'nach' ? '↳' : '+') : '');
    const aus = nodeExit(node);
    const titel = animBadgeText(node);
    let html = '<span class="props-effect-order" title="' + escapeHtml(titel) + '">';
    if (ein) html += '<span class="props-effect-pill">' + escapeHtml(ein) + '</span>';
    if (aus) {
      html += '<span class="props-effect-arrow" aria-hidden="true">→</span>'
        + '<span class="props-effect-pill props-effect-pill--out">' + escapeHtml(String(aus.order)) + '</span>';
    }
    return html + '</span>';
  }

  function updateAnimationBadge(node) {
    removeAnimationBadge(node);
    const text = animBadgeText(node);
    if (!text || !SF.layer) return;
    const box = node.getClientRect({ relativeTo: SF.layer });
    /* Pille mit gemessener Textbreite (min. Kreis 22 px, 7 px Rand je Seite) — «12→13» passt (3.12.2). */
    const schrift = new Konva.Text({ x: 0, y: 0, height: 22, text: text, fontSize: 12, fontFamily: 'JetBrains Mono', fill: '#ffffff', verticalAlign: 'middle' });
    const breite = Math.max(22, Math.ceil(schrift.width()) + 14);
    schrift.x(Math.round((breite - schrift.width()) / 2));
    const badge = new Konva.Group({ x: box.x - 11, y: box.y - 11, listening: false, name: 'sf-badge' });
    badge.add(new Konva.Rect({ x: 0, y: 0, width: breite, height: 22, cornerRadius: 11, fill: '#3a6c8d', stroke: '#ffffff', strokeWidth: 1 }));
    badge.add(schrift);
    SF.layer.add(badge);
    badge.moveToTop();
    if (SF.transformer) SF.transformer.moveToTop();
    node._sfBadge = badge;
  }

  const SNAP_THRESHOLD_PX = 6; // Bildschirm-Pixel

  function clearSnapGuides() {
    if (SF.snapLineX) { SF.snapLineX.destroy(); SF.snapLineX = null; }
    if (SF.snapLineY) { SF.snapLineY.destroy(); SF.snapLineY = null; }
  }

  function getSafeMargin() {
    const margin = Math.max(0, parseInt(SF.meta.safe_margin, 10) || 0);
    if (margin <= 0 || margin * 2 >= SF.meta.width || margin * 2 >= SF.meta.height) return 0;
    return margin;
  }

  function drawSafeMarginGuide() {
    if (SF.marginGuide) { SF.marginGuide.destroy(); SF.marginGuide = null; }
    const margin = getSafeMargin();
    if (margin <= 0) return;
    SF.marginGuide = new Konva.Rect({
      x: margin, y: margin,
      width: SF.meta.width - margin * 2, height: SF.meta.height - margin * 2,
      stroke: 'rgba(255,255,255,0.25)', strokeWidth: 1, dash: [4, 4],
      listening: false, name: 'sf-guide sf-margin-guide',
    });
    SF.layer.add(SF.marginGuide);
    refreshCanvas();
  }

  function getSnapTargets(excludeNodes) {
    const exclude = new Set(excludeNodes || []);
    const targetXs = [0, SF.meta.width / 2, SF.meta.width];
    const targetYs = [0, SF.meta.height / 2, SF.meta.height];
    const margin = getSafeMargin();
    if (margin > 0) {
      targetXs.push(margin, SF.meta.width - margin);
      targetYs.push(margin, SF.meta.height - margin);
    }
    getTopLevelNodes().forEach((n) => {
      if (exclude.has(n)) return;
      const b = n.getClientRect({ relativeTo: SF.layer });
      targetXs.push(b.x, b.x + b.width / 2, b.x + b.width);
      targetYs.push(b.y, b.y + b.height / 2, b.y + b.height);
    });
    return { targetXs, targetYs };
  }

  function drawSnapGuideLines(snappedX, snappedY) {
    clearSnapGuides();
    const guideExtent = Math.max(SF.meta.width, SF.meta.height) * 2;
    if (snappedX !== null) {
      SF.snapLineX = new Konva.Line({
        points: [snappedX, -guideExtent, snappedX, guideExtent],
        stroke: '#e8a33d', strokeWidth: 1, dash: [5, 4], listening: false, name: 'sf-guide',
      });
      SF.layer.add(SF.snapLineX);
      SF.snapLineX.moveToTop();
    }
    if (snappedY !== null) {
      SF.snapLineY = new Konva.Line({
        points: [-guideExtent, snappedY, guideExtent, snappedY],
        stroke: '#e8a33d', strokeWidth: 1, dash: [5, 4], listening: false, name: 'sf-guide',
      });
      SF.layer.add(SF.snapLineY);
      SF.snapLineY.moveToTop();
    }
    if (SF.transformer) SF.transformer.moveToTop();
  }

  function nearestSnapCoord(value, targets, threshold) {
    let best = null;
    let bestDist = threshold;
    for (const t of targets) {
      const dist = Math.abs(value - t);
      if (dist <= bestDist) {
        bestDist = dist;
        best = t;
      }
    }
    return best;
  }

  function transformAnchorEdges(anchor) {
    return {
      left: anchor === 'top-left' || anchor === 'middle-left' || anchor === 'bottom-left',
      right: anchor === 'top-right' || anchor === 'middle-right' || anchor === 'bottom-right',
      top: anchor === 'top-left' || anchor === 'top-center' || anchor === 'top-right',
      bottom: anchor === 'bottom-left' || anchor === 'bottom-center' || anchor === 'bottom-right',
    };
  }

  const SNAP_RESIZE_TYPES = new Set(['text', 'rect', 'ellipse', 'image', 'shape']);

  /** 4.17.3: Massstab einer Form/eines Bildes in Breite/Höhe übernehmen (scale 1, strokeWidth bleibt). true, wenn etwas geändert wurde.
      Filter-Leinwand und Verlauf folgen in normalizeScale beim Loslassen. */
  function skalaEinbacken(node) {
    const sx = node.scaleX(), sy = node.scaleY();
    if (Math.abs(sx - 1) < 1e-6 && Math.abs(sy - 1) < 1e-6) return false;
    const type = node.getAttr('objType');
    if (type === 'rect' || type === 'image') {
      node.width(Math.max(5, node.width() * sx));
      node.height(Math.max(5, node.height() * sy));
    } else if (type === 'ellipse') {
      node.radiusX(Math.max(2.5, node.radiusX() * sx));
      node.radiusY(Math.max(2.5, node.radiusY() * sy));
    } else if (type === 'shape') {
      const newW = Math.max(10, (node.getAttr('baseW') || 100) * sx);
      const newH = Math.max(10, (node.getAttr('baseH') || 100) * sy);
      node.points(buildShapePoints(node.getAttr('shapeType'), newW, newH, nodeShapeCfg(node)));
      node.setAttr('baseW', newW);
      node.setAttr('baseH', newH);
    } else {
      return false;
    }
    node.scaleX(1); node.scaleY(1);
    return true;
  }

  function applyClientRectToNode(node, x, y, w, h) {
    const type = node.getAttr('objType');
    node.scaleX(1);
    node.scaleY(1);
    if (type === 'text') {
      node.position({ x, y });
      node.width(Math.max(20, w));
      return;
    }
    if (type === 'rect' || type === 'image') {
      node.position({ x, y });
      node.width(Math.max(5, w));
      node.height(Math.max(5, h));
      return;
    }
    if (type === 'ellipse') {
      const rx = Math.max(2.5, w / 2);
      const ry = Math.max(2.5, h / 2);
      node.position({ x: x + rx, y: y + ry });
      node.radiusX(rx);
      node.radiusY(ry);
      if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
      return;
    }
    if (type === 'shape') {
      const baseW = Math.max(10, w);
      const baseH = Math.max(10, h);
      node.position({ x, y });
      node.points(buildShapePoints(node.getAttr('shapeType'), baseW, baseH, nodeShapeCfg(node)));
      node.setAttr('baseW', baseW);
      node.setAttr('baseH', baseH);
      if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
    }
  }

  function snapDuringTransform() {
    if (SF._snapTransformLock) return;
    const nodes = SF.transformer?.nodes() || [];
    if (nodes.length !== 1) return;
    const node = nodes[0];
    if (isObjectGroup(node)) return;
    const type = node.getAttr('objType');
    if (!SNAP_RESIZE_TYPES.has(type)) return;
    if (Math.abs(node.rotation()) > 0.5) return;

    const anchor = SF.transformer.getActiveAnchor();
    if (!anchor || anchor === 'rotater') return;

    SF._snapTransformLock = true;
    try {
    /* 4.17.3: Objektkante ohne Kontur. Mit Kontur setzte applyClientRectToNode bei jedem Mausschritt die Aussenkante als neue
       Objektkante: das Objekt wuchs je Schritt um die Konturbreite (30 px) und wanderte um die halbe nach links/oben. */
    const box = node.getClientRect({ relativeTo: SF.layer, skipStroke: true, skipShadow: true });
    if (!SF.transformSnapStart) {
      SF.transformSnapStart = {
        anchor,
        left: box.x,
        right: box.x + box.width,
        top: box.y,
        bottom: box.y + box.height,
      };
    }

    const edges = transformAnchorEdges(anchor);
    const threshold = SNAP_THRESHOLD_PX / (SF.currentZoom || 1);
    const { targetXs, targetYs } = getSnapTargets([node]);
    const start = SF.transformSnapStart;

    let x, y, w, h;
    let snappedX = null;
    let snappedY = null;

    if (edges.left) {
      const tx = nearestSnapCoord(box.x, targetXs, threshold);
      x = tx !== null ? tx : box.x;
      w = start.right - x;
      if (tx !== null) snappedX = tx;
    } else if (edges.right) {
      const tx = nearestSnapCoord(box.x + box.width, targetXs, threshold);
      const right = tx !== null ? tx : box.x + box.width;
      x = start.left;
      w = right - start.left;
      if (tx !== null) snappedX = tx;
    } else {
      x = box.x;
      w = box.width;
    }

    if (edges.top) {
      const ty = nearestSnapCoord(box.y, targetYs, threshold);
      y = ty !== null ? ty : box.y;
      h = start.bottom - y;
      if (ty !== null) snappedY = ty;
    } else if (edges.bottom) {
      const ty = nearestSnapCoord(box.y + box.height, targetYs, threshold);
      const bottom = ty !== null ? ty : box.y + box.height;
      y = start.top;
      h = bottom - start.top;
      if (ty !== null) snappedY = ty;
    } else {
      y = box.y;
      h = box.height;
    }

    /* 4.17.3: Eckgriff mit gehaltenem Seitenverhältnis (Transformer hält es gerade): rastet eine Kante ein, folgt die andere im
       Verhältnis vom Start, statt das Verhältnis zu verbiegen. Ist es beim Ziehen frei (Box weicht vom Startverhältnis ab), bleibt es frei. */
    const ecke = (edges.left || edges.right) && (edges.top || edges.bottom);
    const startW = start.right - start.left, startH = start.bottom - start.top;
    if (ecke && startW > 0 && startH > 0 && box.height > 0 && (snappedX !== null || snappedY !== null)) {
      const r = startW / startH;
      if (Math.abs(box.width / box.height - r) < 0.01 * r) {
        if (snappedX !== null) { h = w / r; snappedY = null; } else { w = h * r; snappedX = null; }
        if (edges.left) x = start.right - w;
        if (edges.top) y = start.bottom - h;
      }
    }

    applyClientRectToNode(
      node,
      Math.round(x),
      Math.round(y),
      Math.round(Math.max(5, w)),
      Math.round(Math.max(5, h))
    );
    drawSnapGuideLines(snappedX, snappedY);
    if (SF.transformer) SF.transformer.forceUpdate();
    refreshCanvas();
    } finally {
      SF._snapTransformLock = false;
    }
  }

  function updateSnapGuides(node) {
    const threshold = SNAP_THRESHOLD_PX / (SF.currentZoom || 1);
    const box = node.getClientRect({ relativeTo: SF.layer });
    const selfXs = [box.x, box.x + box.width / 2, box.x + box.width];
    const selfYs = [box.y, box.y + box.height / 2, box.y + box.height];
    const { targetXs, targetYs } = getSnapTargets([node]);

    let dx = 0;
    let snappedX = null;
    for (const sx of selfXs) {
      const tx = nearestSnapCoord(sx, targetXs, threshold);
      if (tx !== null) {
        dx = tx - sx;
        snappedX = tx;
        break;
      }
    }
    let dy = 0;
    let snappedY = null;
    for (const sy of selfYs) {
      const ty = nearestSnapCoord(sy, targetYs, threshold);
      if (ty !== null) {
        dy = ty - sy;
        snappedY = ty;
        break;
      }
    }

    if (snappedX !== null) node.x(node.x() + dx);
    if (snappedY !== null) node.y(node.y() + dy);

    drawSnapGuideLines(snappedX, snappedY);
    refreshCanvas();
  }

  /* Ctrl/Cmd+Klick wählt das Objekt eine Ebene tiefer unter dem Mauszeiger, jeder weitere Ctrl+Klick noch eine tiefer,
     nach dem untersten wieder das oberste (3.12.24, Urs 27.11.: «ein Objekt tiefer wählt, mit dem nächsten Klick noch tiefer»).
     Umschalt+Klick bleibt Mehrfachauswahl. Gesucht wird über die Umrisse (Rahmen) der Objekte. */
  function selectDeeperAtPointer(clicked) {
    const pos = SF.stage && SF.stage.getPointerPosition();
    if (!pos) { selectNodes([clicked]); return; }
    const unter = getTopLevelNodes().filter((n) => {
      if (!n.isVisible || !n.isVisible()) return false;
      const r = n.getClientRect();
      return pos.x >= r.x && pos.x <= r.x + r.width && pos.y >= r.y && pos.y <= r.y + r.height;
    }).sort((a, b) => b.zIndex() - a.zIndex());   // oberstes zuerst
    if (unter.length < 2) { selectNodes([clicked]); return; }
    const jetzt = SF.selectedNodes.length === 1 ? unter.indexOf(SF.selectedNodes[0]) : -1;
    const idx = jetzt >= 0 ? (jetzt + 1) % unter.length : 1;
    const naechstes = unter[idx];
    selectNodes([naechstes]);
    /* 3.12.25 (Urs 27.11.: «… verschiebe ich doch das Objekt darüber und ich kann die Vierecke am Rahmen gar nicht fassen»):
       die Objekte darüber nehmen keine Maus an, solange das tiefere gewählt ist; die nächste andere Auswahl gibt sie frei. */
    const darueber = unter.slice(0, idx);
    darueber.forEach((n) => n.listening(false));
    SF.deepCovers = darueber;
    if (SF.layer) SF.layer.batchDraw();
  }

  SF.deepCovers = [];
  function restoreDeepCovers() {
    if (!SF.deepCovers || !SF.deepCovers.length) return;
    SF.deepCovers.forEach((n) => { try { if (n.getLayer()) n.listening(true); } catch (e) { /* schon weg */ } });
    SF.deepCovers = [];
    if (SF.layer) SF.layer.batchDraw();
  }

  function bindNodeEvents(node) {
    if (!SF.canEdit) return;
    node.on('click tap', (e) => {
      e.cancelBubble = true;
      if (formatPinselZiel(node)) return;   // 4.10.0: Pinsel-Modus überträgt das Format statt zu wählen
      if (e.evt.shiftKey) toggleSelectNode(node);
      else if (e.evt.ctrlKey || e.evt.metaKey) selectDeeperAtPointer(node);
      else {
        /* 4.54.17: Tipp auf ein bereits (allein) gewähltes Textobjekt startet die Textbearbeitung mit der Schreibmarke an der
           getippten Stelle. Konva feuert click/tap nur ohne Ziehen (dragDistance), Verschieben bleibt also Verschieben. */
        const warGewaehlt = SF.selectedNodes.length === 1 && SF.selectedNodes[0] === node;
        selectNodes([node]);
        if (warGewaehlt && node.getAttr('objType') === 'text' && !SF.inlineEdit) editTextInline(node, e.evt);
      }
    });
    node.on('dragmove', () => {
      if (isObjectGroup(node)) {
        node.getChildren().forEach((child) => updateAnimationBadge(child));
      } else {
        updateSnapGuides(node);
      }
    });
    node.on('dragend', () => {
      clearSnapGuides();
      if (isObjectGroup(node)) {
        updateGroupHitRect(node);
        getGroupContentChildren(node).forEach((child) => updateAnimationBadge(child));
      } else {
        updateAnimationBadge(node);
      }
      refreshCanvas();
      scheduleSave();
      refreshPropsPanel();
    });
    node.on('transformend', () => {
      clearSnapGuides();
      SF.transformSnapStart = null;
      if (isObjectGroup(node)) {
        normalizeGroupScale(node);
        updateGroupHitRect(node);
        getGroupContentChildren(node).forEach((child) => updateAnimationBadge(child));
      } else {
        normalizeScale(node);
        updateAnimationBadge(node);
      }
      scheduleSave();
      refreshPropsPanel();
    });
    if (node.getAttr('objType') === 'text') {
      node.on('dblclick dbltap', (ev) => {
        /* 4.54.17: läuft die Bearbeitung schon (der zweite Tipp hat sie gestartet), markiert der Doppeltipp das Wort an der Stelle. */
        const ie = SF.inlineEdit;
        if (ie && ie.node === node) ie.wortAn(ev && ev.evt);
        else editTextInline(node, ev && ev.evt, true);
      });
    }
    if (node.getAttr('objType') === 'table') {
      node.on('dblclick dbltap', () => editTableCell(node));
    }
    if (node.getAttr('objType') === 'timeline') {
      node.on('dblclick dbltap', () => openTimelineTab(node));
    }
  }

  /**
   * Zelle einer Tabelle beschriften: Doppelklick öffnet ein Eingabefeld genau über
   * der getroffenen Zelle — dasselbe Vorgehen wie beim Textobjekt, nur dass der Text
   * in die Zelle zurückgeschrieben wird. Tab springt zur nächsten Zelle.
   */
  function editTableCell(group, zeile, spalte) {
    selectNode(group);
    const rows = normalizeTableRows(group.getAttr('tableRows'));
    const cols = rows[0].length;
    const colW = tableColPixels(group, cols);
    const rowH = group.getAttr('tableRowH') || [];
    if (!rowH.length) return;

    let r = zeile, c = spalte;
    if (r === undefined || c === undefined) {
      const p = group.getRelativePointerPosition();
      if (!p) return;
      let x = 0;
      c = 0;
      for (let i = 0; i < cols; i++) {
        if (p.x < x + colW[i] || i === cols - 1) { c = i; break; }
        x += colW[i];
      }
      let y = 0;
      r = 0;
      for (let i = 0; i < rows.length; i++) {
        if (p.y < y + rowH[i] || i === rows.length - 1) { r = i; break; }
        y += rowH[i];
      }
    }
    if (r < 0 || c < 0 || r >= rows.length || c >= cols) return;

    const pad = Math.max(0, Number(tableAttr(group, 'cellPadding')) || 0);
    const fontSize = Math.max(6, Number(tableAttr(group, 'fontSize')) || 32);
    const scale = SF.stage.scaleX();
    const stageBox = SF.stage.container().getBoundingClientRect();
    const basis = group.absolutePosition();
    let offX = 0;
    for (let i = 0; i < c; i++) offX += colW[i];
    let offY = 0;
    for (let i = 0; i < r; i++) offY += rowH[i];

    const textarea = document.createElement('textarea');
    document.body.appendChild(textarea);
    textarea.value = rows[r][c] || '';
    applySpellcheckAttrs(textarea);
    Object.assign(textarea.style, {
      position: 'fixed',
      top: (stageBox.top + basis.y + offY * scale) + 'px',
      left: (stageBox.left + basis.x + offX * scale) + 'px',
      width: (colW[c] * scale) + 'px',
      height: (rowH[r] * scale) + 'px',
      fontSize: (fontSize * scale) + 'px',
      fontFamily: tableAttr(group, 'fontFamily') + ', sans-serif',
      fontWeight: (tableAttr(group, 'headerRow') && r === 0) ? 'bold' : 'normal',
      color: tableAttr(group, 'color'),
      textAlign: tableAttr(group, 'align'),
      lineHeight: String(tableAttr(group, 'lineHeight')),
      border: '1px dashed #87b42b',
      padding: (pad * scale) + 'px',
      margin: '0',
      boxSizing: 'border-box',
      overflow: 'hidden',
      background: 'rgba(0,0,0,0.75)',
      outline: 'none',
      resize: 'none',
      zIndex: 1000,
      whiteSpace: 'pre-wrap',
    });
    if (SF.transformer) SF.transformer.hide();
    refreshCanvas();
    textarea.focus();
    textarea.select();

    let fertig = false;
    function schliessen(speichern, weiterZu) {
      if (fertig) return;
      fertig = true;
      if (speichern) {
        const neu = normalizeTableRows(group.getAttr('tableRows'));
        neu[r][c] = textarea.value;
        group.setAttr('tableRows', neu);
        drawTable(group);
      }
      if (SF.transformer) SF.transformer.show();
      document.body.removeChild(textarea);
      document.removeEventListener('mousedown', aussenKlick);
      refreshCanvas();
      if (speichern) { scheduleSave(); refreshPropsPanel(); }
      if (weiterZu) setTimeout(() => editTableCell(group, weiterZu.r, weiterZu.c), 0);
    }
    function aussenKlick(e) {
      if (e.target !== textarea) schliessen(true);
    }
    textarea.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); schliessen(false); return; }
      if (e.key === 'Tab') {
        e.preventDefault();
        let nr = r, nc = c + (e.shiftKey ? -1 : 1);
        if (nc >= cols) { nc = 0; nr = Math.min(rows.length - 1, r + 1); }
        if (nc < 0) { nc = cols - 1; nr = Math.max(0, r - 1); }
        schliessen(true, { r: nr, c: nc });
      }
    });
    textarea.addEventListener('blur', () => schliessen(true));
    setTimeout(() => document.addEventListener('mousedown', aussenKlick), 0);
  }

  /* Bearbeiten an Ort (Texteditor T3, 3.12.36): contenteditable-Feld mit sichtbarer Formatierung statt
     des Rohtexts. Inhalt SfMarkup.toHtml(text), Grundstil vom Objekt; Masse in Folien-px, das Feld wird
     per transform auf die Bühne skaliert (so bleiben [size=NN]-Angaben im Feld in Folien-px). Enter und
     Einfügen laufen über das Zeilenmodell (SfRichEdit), damit beim Speichern SfMarkup.fromHtml() sauberes
     HTML liest. Esc verwirft, Klick daneben/Verlassen speichert. Ohne sf-markup.js/sf-richedit.js: Rohtext. */
  /** Marke einfügen (4.17.0): an der Schreibmarke; ohne laufende Bearbeitung wechselt der Klick in die Bearbeitung
      (Schreibmarke am Textende) und fügt dort ein (Controller U2). Ohne Rich-Editor: ans Ende des Texts. */
  function dynMarkeEinfuegen(node, marke) {
    if (!SF.canEdit) return;
    let ie = SF.inlineEdit;
    if (!(ie && ie.node === node) && window.SfMarkup && window.SfRichEdit) {
      editTextInline(node);
      ie = SF.inlineEdit;
      if (ie && ie.node === node) {
        try {
          const sel = window.getSelection();
          sel.selectAllChildren(ie.el);
          sel.collapseToEnd();
        } catch (e) { /* Schreibmarke bleibt, wo sie ist */ }
      }
    }
    if (ie && ie.node === node && ie.insertMarke && ie.insertMarke(marke)) return;
    pushHistory();
    const t = String(node.text() || '');
    node.text(t === '' ? marke : t + (/\s$/.test(t) ? '' : ' ') + marke);
    refreshCanvas();
    scheduleSave();
  }
  /* Bühne: Dynamische Textfelder neu zeichnen — mit Countdown-Marke jede Sekunde, sonst alle 20 s (Mitternacht, {zeit});
     SfRichText rechnet nur neu, wenn sich SfDynText.stand() geändert hat. */
  let dynTick = 0;
  setInterval(() => {
    if (!SF.layer || !window.SfDynText) return;
    dynTick++;
    if (dynTick % 3 === 0) dynTerminPruefen();   // Folienwechsel: Termin der neuen Folie holen (nur bei geändertem Schlüssel)
    const knoten = SF.layer.find((n) => n.getAttr && n.getAttr('dyn'));
    if (!knoten.length) return;
    if (dynTick % 20 === 0 || knoten.some((n) => String(n.text() || '').indexOf('{countdown:') !== -1)) SF.layer.batchDraw();
  }, 1000);

  /** Bereich an der Zeigerposition (Maus, Touch, Stift) im Feld el; null, wenn nicht ermittelbar. */
  function textBereichAmZeiger(el, ptrEv) {
    const pt = ptrEv && (ptrEv.changedTouches && ptrEv.changedTouches[0] ? ptrEv.changedTouches[0] : ptrEv);
    if (!pt || !Number.isFinite(pt.clientX) || !Number.isFinite(pt.clientY)) return null;
    let rg = null;
    if (document.caretPositionFromPoint) {
      const cp = document.caretPositionFromPoint(pt.clientX, pt.clientY);
      if (cp && el.contains(cp.offsetNode)) { rg = document.createRange(); rg.setStart(cp.offsetNode, cp.offset); rg.collapse(true); }
    } else if (document.caretRangeFromPoint) {
      const cr = document.caretRangeFromPoint(pt.clientX, pt.clientY);
      if (cr && el.contains(cr.startContainer)) rg = cr;
    }
    return rg;
  }
  /** Zusammengeklappten Bereich auf das Wort ausdehnen (Buchstaben/Ziffern); kein Wort an der Stelle: unverändert. */
  function textWortAusdehnen(rg) {
    const n = rg && rg.startContainer;
    if (!n || n.nodeType !== 3) return rg;
    const t = n.nodeValue;
    const w = (c) => !!c && /[\p{L}\p{N}_]/u.test(c);
    let a = rg.startOffset, b = a;
    if (!w(t[a]) && !w(t[a - 1])) return rg;
    while (a > 0 && w(t[a - 1])) a--;
    while (b < t.length && w(t[b])) b++;
    rg.setStart(n, a);
    rg.setEnd(n, b);
    return rg;
  }

  function editTextInline(node, ptrEv, wort) {
    if (!window.SfMarkup || !window.SfRichEdit) { editTextInlineRaw(node); return; }
    if (SF.inlineEdit) SF.inlineEdit.finish(true);
    selectNode(node);
    const R = window.SfRichEdit;
    const el = document.createElement('div');
    el.className = 'sf-inline-rich';
    el.contentEditable = 'true';
    el.setAttribute('role', 'textbox');
    el.setAttribute('aria-multiline', 'true');
    el.setAttribute('aria-label', I.text || 'Text');
    /* Dynamisches Textfeld (4.17.0): Marken als Chips; SfRichEdit.render liest die Option am Feld. */
    if (node.getAttr('dyn') && window.SfDynText) el.__sfMarkupOpts = { marken: window.SfDynText.chipHtml };
    el.innerHTML = window.SfMarkup.toHtml(node.text(), el.__sfMarkupOpts);
    applySpellcheckAttrs(el);
    document.body.appendChild(el);

    const base = () => ({ color: node.fill(), size: node.fontSize() });
    function restyle() {
      const scale = SF.stage.scaleX();
      const stageBox = SF.stage.container().getBoundingClientRect();
      const pos = node.absolutePosition();
      const st = String(node.fontStyle() || 'normal');
      const fs = node.fontSize() || 32;
      /* 4.54.19: sichtbarer Faktor der Bühne (CSS-px je Bühnen-px). Position kommt aus dem getBoundingClientRect (sichtbar), der Massstab
         bisher nur aus stage.scaleX(): stimmt nur, wenn die Bühne 1:1 dargestellt wird. k=1 bei unskalierter Bühne (Desktop), sonst
         gemessen (transformierte Eltern/Zoom). Schrift, Zeilenhöhe, Breite und Position laufen alle mit k. */
      const stW = SF.stage.width();
      const k = (stW > 0 && stageBox.width > 0 && Number.isFinite(stageBox.width / stW)) ? stageBox.width / stW : 1;
      Object.assign(el.style, {
        top: stageBox.top + pos.y * k + 'px',
        left: stageBox.left + pos.x * k + 'px',
        width: Math.max(1, node.width()) + 'px',
        minHeight: Math.max(1, node.height()) + 'px',
        padding: '0',   // SfRichText zeichnet ohne Innenabstand
        fontFamily: sfRichFamily(node.fontFamily()),
        fontSize: fs + 'px',
        fontWeight: /bold|[6-9]00/.test(st) ? 'bold' : 'normal',
        fontStyle: /italic/.test(st) ? 'italic' : 'normal',
        textDecoration: node.textDecoration() || 'none',
        color: node.fill(),
        textAlign: node.align() || 'left',
        lineHeight: String(node.lineHeight() || 1.2),
        letterSpacing: (node.letterSpacing() || 0) + 'px',
        textTransform: node.getAttr('uppercase') ? 'uppercase' : 'none',
        fontVariant: (node.getAttr('smallCaps') || node.fontVariant() === 'small-caps') ? 'small-caps' : 'normal',
        transform: (node.rotation() ? 'rotate(' + node.rotation() + 'deg) ' : '') +
          'scale(' + (scale * k * node.scaleX()) + ',' + (scale * k * node.scaleY()) + ')',
      });
    }
    restyle();
    node.hide();
    if (SF.transformer) SF.transformer.hide();
    refreshCanvas();
    el.focus();
    try {
      const sel = window.getSelection();
      let rg = null;
      /* 4.54.16: Einstieg per Doppelklick/Doppeltipp (Maus, Touch, Stift) setzt die Schreibmarke an die getippte Stelle;
         vorher markierte jeder Einstieg den ganzen Text, ein weiterer Tipp ersetzte ihn. Ohne Zeigerposition (Rechtschreib-Sprung): alles markiert. */
      if (ptrEv && (Number.isFinite(ptrEv.clientX) || (ptrEv.changedTouches && ptrEv.changedTouches[0]))) {
        rg = textBereichAmZeiger(el, ptrEv);
        if (!rg) { rg = document.createRange(); rg.selectNodeContents(el); rg.collapse(false); }
        else if (wort) textWortAusdehnen(rg);
      } else {
        rg = document.createRange();
        rg.selectNodeContents(el);
      }
      sel.removeAllRanges();
      sel.addRange(rg);
    } catch (e) { /* Markierung ist Komfort */ }

    let done = false;
    let dirty = false;
    const ie = {
      node, el, restyle,
      markDirty() { dirty = true; },
      /** Doppeltipp/-klick: Wort an der Zeigerposition markieren. */
      wortAn(evt) {
        try {
          const rg = textBereichAmZeiger(el, evt);
          if (!rg) return;
          textWortAusdehnen(rg);
          const sel = window.getSelection();
          sel.removeAllRanges();
          sel.addRange(rg);
        } catch (err) { /* Komfort */ }
      },
      base,
      /* T4: Format-Bedienelemente, die die Bearbeitung nicht beenden */
      keepZone: (t) => !!(t && t.closest && inlineEditKeepZone(t)),
      finish,
      /** Schalter auf die Markierung; false = keine Markierung (dann wirkt der Knopf aufs ganze Objekt). */
      applyToggle: (key) => applyToSelection((lines, a, b) => R.toggle(lines, a, b, key)),
      /** Wert (color, mark, size) auf die Markierung; gleich dem Grundstil = Angabe entfernen. */
      applyValue(key, val, toggleSame) {
        let v = val;
        if (key === 'color' && v && String(v).toLowerCase() === String(node.fill() || '').toLowerCase()) v = null;
        if (key === 'size' && v && Math.round(v) === Math.round(node.fontSize())) v = null;
        return applyToSelection((lines, a, b) => R.setValue(lines, a, b, key, v, !!toggleSame));
      },
      /** Marke (Dynamisches Textfeld, 4.17.0) an der Schreibmarke einfügen; ersetzt eine Markierung. */
      insertMarke(txt) {
        let cur = R.readSelection(el, base());
        if (!cur && saved) cur = { lines: window.SfMarkup.readLines(el, { base: base() }), a: saved.a, b: saved.b };
        if (!cur) return false;
        const props = R.propsAt(cur.lines, cur.a);
        const d = R.deleteRange(cur.lines, cur.a, cur.b);
        const res = R.insertText(d.lines, d.pos, txt, props);
        el.focus();
        R.render(el, res.lines, res.pos, res.pos, true);
        saved = { a: res.pos, b: res.pos };
        dirty = true;
        return true;
      },
    };
    SF.inlineEdit = ie;
    let saved = null;   // letzte Markierung im Feld {a, b} — bleibt, wenn der Fokus in ein Format-Feld geht

    function applyToSelection(fn) {
      const focused = document.activeElement === el;
      let cur = R.readSelection(el, base());
      if (!cur && saved) cur = { lines: window.SfMarkup.readLines(el, { base: base() }), a: saved.a, b: saved.b };
      if (!cur || R.isEmptyRange(cur.lines, cur.a, cur.b)) return false;
      R.render(el, fn(cur.lines, cur.a, cur.b), cur.a, cur.b, focused);
      saved = { a: cur.a, b: cur.b };
      dirty = true;
      syncInlineState(cur.a, cur.b);
      return true;
    }
    /* Knöpfe zeigen den Zustand an der Schreibmarke (bzw. am Anfang der Markierung). */
    function syncInlineState(a, b) {
      const lines = window.SfMarkup.readLines(el, { base: base() });
      const r = R.propsAt(lines, a, !!b && R.cmp(a, b) !== 0);
      const st = String(node.fontStyle() || '');
      const deco = String(node.textDecoration() || '');
      const on = {
        rb_bold: !!r.b || /bold|[6-9]00/.test(st),
        rb_italic: !!r.i || /italic/.test(st),
        rb_underline: !!r.u || /underline/.test(deco),
        rb_strikethrough: !!r.s || /line-through/.test(deco),
        rb_uppercase: !!r.upper || !!node.getAttr('uppercase'),
        rb_smallcaps: !!r.sc || !!node.getAttr('smallCaps'),
      };
      Object.keys(on).forEach((id) => {
        const b2 = document.getElementById(id);
        if (!b2) return;
        b2.classList.toggle('active', on[id]);
        b2.setAttribute('aria-pressed', on[id] ? 'true' : 'false');
      });
      const sizeEl = document.getElementById('rb_fontsize');
      if (sizeEl && document.activeElement !== sizeEl) sizeEl.value = r.size || Math.round(node.fontSize());
      const colorEl = document.getElementById('rb_color');
      if (colorEl && document.activeElement !== colorEl && /^#[0-9a-f]{6}$/i.test(r.color || node.fill() || '')) colorEl.value = r.color || node.fill();
    }
    function onSelChange() {
      if (done) return;
      const cur = R.readSelection(el, base());
      if (!cur) return;
      saved = { a: cur.a, b: cur.b };
      syncInlineState(cur.a, cur.b);
    }
    document.addEventListener('selectionchange', onSelChange);

    /** Modell-Eingriff an der Markierung: fn(lines, a, b) → {lines, pos} */
    function modelEdit(fn) {
      const cur = R.readSelection(el, base());
      if (!cur) return false;
      const res = fn(cur.lines, cur.a, cur.b);
      if (!res) return false;
      R.render(el, res.lines, res.pos, res.pos, true);
      dirty = true;
      return true;
    }

    function finish(save) {
      if (done) return;
      done = true;
      if (SF.inlineEdit === ie) SF.inlineEdit = null;
      if (save && dirty) node.text(window.SfMarkup.fromHtml(el, { base: base() }));
      node.show();
      if (SF.transformer) SF.transformer.show();
      el.remove();
      document.removeEventListener('mousedown', onOutsideDown, true);
      document.removeEventListener('selectionchange', onSelChange);
      refreshCanvas();
      if (save && dirty) scheduleSave();
      refreshPropsPanel();
      ['rb_bold', 'rb_italic', 'rb_underline', 'rb_strikethrough', 'rb_uppercase', 'rb_smallcaps'].forEach((id) => document.getElementById(id)?.removeAttribute('aria-pressed'));
      syncRibbonStartTab();
    }
    function onOutsideDown(e) {
      if (el.contains(e.target)) return;
      if (ie.keepZone(e.target)) {
        if (e.target.closest(INLINE_EDIT_BTN_SEL)) e.preventDefault();   // Fokus und Markierung bleiben im Feld
        return;
      }
      finish(true);
    }
    el.addEventListener('input', () => { dirty = true; });
    /* 4.54.17: Doppelklick/-tipp markiert das Wort, Dreifachklick/-tipp den ganzen Text des Felds (Maus, Touch, Stift gleich). */
    el.addEventListener('dblclick', (e) => { ie.wortAn(e); });
    el.addEventListener('click', (e) => {
      if (e.detail < 3) return;
      try {
        const rg = document.createRange();
        rg.selectNodeContents(el);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(rg);
      } catch (err) { /* Komfort */ }
    });
    el.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); finish(false); return; }
      if (e.key === 'Enter' && !e.isComposing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        e.preventDefault();
        modelEdit((lines, a, b) => {
          const d = R.deleteRange(lines, a, b);
          return R.splitLine(d.lines, d.pos);
        });
      }
    });
    /* Einfügen nur als reiner Text, Zeilenumbrüche bleiben (neue Zeilen), Format der Schreibmarke. */
    el.addEventListener('paste', (e) => {
      e.preventDefault();
      const txt = (e.clipboardData && e.clipboardData.getData('text/plain')) || '';
      if (!txt) return;
      modelEdit((lines, a, b) => {
        const props = R.propsAt(lines, a);
        const d = R.deleteRange(lines, a, b);
        return R.insertText(d.lines, d.pos, txt, props);
      });
    });
    el.addEventListener('drop', (e) => { e.preventDefault(); });
    el.addEventListener('blur', () => {
      setTimeout(() => {
        if (done) return;
        const ae = document.activeElement;
        if (ae && (ae === el || el.contains(ae) || ie.keepZone(ae))) return;
        if (!document.hasFocus()) return;   // Fenster gewechselt: weiter bearbeiten
        finish(true);
      }, 0);
    });
    setTimeout(() => { if (!done) document.addEventListener('mousedown', onOutsideDown, true); }, 0);
  }

  /* Bedienelemente, die eine laufende Bearbeitung an Ort nicht beenden (Texteditor T4, 3.12.37):
     Menüband «Zeichen»/«Farben» (die Format-Knöpfe des Reiters «Text» sind seit 4.8.0 weg). Bei den Knöpfen verhindert
     mousedown den Fokuswechsel, damit Fokus und Markierung im Feld bleiben; Felder (Grösse, Farbe)
     bekommen den Fokus, die Markierung merkt sich das Feld (saved). */
  const INLINE_EDIT_BTN_SEL = '#rb_bold, #rb_italic, #rb_underline, #rb_strikethrough, #rb_uppercase, #rb_smallcaps, #rb_mark_clear, #rb_color_apply, #rb_mark_apply, #sfDynPanel [data-dyn-marke]';
  /* 4.28.5: Menüband aus Einzelbefehlen (3.12.55) hat keine Gruppen-Kennungen mehr → Zellen der Gruppen Zeichen und Schriftfarbe. */
  const RB_TEXT_ZONE_SEL = ['font', 'fontsize', 'bold', 'italic', 'underline', 'strike', 'uppercase', 'smallcaps',
    'color-apply', 'color', 'mark-apply', 'mark-color', 'mark-clear'].map((k) => '[data-widget-id="field-text-' + k + '"]').join(', ');
  const INLINE_EDIT_ZONE_SEL = INLINE_EDIT_BTN_SEL + ', ' + RB_TEXT_ZONE_SEL + ', #sfDynPanel';   // 4.17.0: Marken-Knöpfe/Versatz
  function inlineEditKeepZone(t) {
    return !!(t && t.closest && t.closest(INLINE_EDIT_ZONE_SEL));
  }
  /* Run-Schlüssel der Menüband-Knöpfe */
  const RB_INLINE_KEY = { rb_bold: 'b', rb_italic: 'i', rb_underline: 'u', rb_strikethrough: 's', rb_uppercase: 'upper', rb_smallcaps: 'sc' };

  /* Rohtext-Bearbeitung (bis 3.12.35), nur noch ohne sf-markup.js/sf-richedit.js. */
  function editTextInlineRaw(node) {
    selectNode(node);
    const scale = SF.stage.scaleX();
    const stageBox = SF.stage.container().getBoundingClientRect();
    const pos = node.absolutePosition();

    const textarea = document.createElement('textarea');
    document.body.appendChild(textarea);
    textarea.value = node.text();
    applySpellcheckAttrs(textarea);
    Object.assign(textarea.style, {
      position: 'fixed',
      top: stageBox.top + pos.y + 'px',
      left: stageBox.left + pos.x + 'px',
      width: (node.width() * node.scaleX() * scale) + 'px',
      height: (node.height() * node.scaleY() * scale) + 'px',
      fontSize: (node.fontSize() * scale) + 'px',
      fontFamily: node.fontFamily() + ', sans-serif',
      fontWeight: node.fontStyle() === 'bold' ? 'bold' : 'normal',
      color: node.fill(),
      textAlign: node.align(),
      lineHeight: String(node.getAttr('lineHeight') || node.lineHeight() || 1.2),
      letterSpacing: String((node.getAttr('letterSpacing') ?? (node.letterSpacing() / Math.max(1, node.fontSize()))) + 'em'),
      border: '1px dashed #3a6c8d',
      padding: '0',
      margin: '0',
      overflow: 'hidden',
      background: 'rgba(0,0,0,0.55)',
      outline: 'none',
      resize: 'none',
      zIndex: 1000,
      transformOrigin: 'left top',
      transform: node.rotation() ? 'rotate(' + node.rotation() + 'deg)' : 'none',
      whiteSpace: 'pre-wrap',
    });
    node.hide();
    if (SF.transformer) SF.transformer.hide();
    refreshCanvas();
    textarea.focus();
    textarea.select();

    function autoGrowOverlay() {
      const minH = node.height() * node.scaleY() * scale;
      textarea.style.height = 'auto';
      textarea.style.height = Math.max(minH, textarea.scrollHeight) + 'px';
    }
    textarea.addEventListener('input', autoGrowOverlay);
    setTimeout(autoGrowOverlay, 0);

    let done = false;
    function finish(save) {
      if (done) return;
      done = true;
      if (save) node.text(textarea.value);
      node.show();
      if (SF.transformer) SF.transformer.show();
      document.body.removeChild(textarea);
      document.removeEventListener('mousedown', onOutsideClick);
      refreshCanvas();
      if (save) { scheduleSave(); refreshPropsPanel(); }
    }
    function onOutsideClick(e) {
      if (e.target !== textarea) finish(true);
    }
    textarea.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); finish(false); }
    });
    textarea.addEventListener('blur', () => finish(true));
    setTimeout(() => document.addEventListener('mousedown', onOutsideClick), 0);
  }

  // ---------- Selection & properties panel ----------
  const LAYER_ICON_SVG = {
    text: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h10M4 18h7"/></svg>',
    table: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="5" width="16" height="14" rx="1.5"/><path d="M4 10h16"/><path d="M4 14.5h16"/><path d="M9.5 10v9"/><path d="M15 10v9"/></svg>',
    rect: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="6" width="16" height="12" rx="1.5"/></svg>',
    kalender: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="2.2"/><path d="M8 3.5v3M16 3.5v3M3.5 10h17"/></svg>',
    datenfeld: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="M6.5 12.5h3l1.5-3.5 2.5 7 1.5-3.5h2.5"/></svg>',
    timeline: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 12h16"/><path d="M17 9l3 3-3 3"/><circle cx="7" cy="12" r="1.6"/><circle cx="13" cy="12" r="1.6"/><path d="M7 10V5"/><path d="M13 14v5"/></svg>',
    ellipse: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="12" rx="8" ry="6"/></svg>',
    webseite: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>',
    shape: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 3l8 15H4z"/></svg>',
    image: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="M21 15l-5-5-9 9"/></svg>',
    video: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l6 3-6 3V9z"/></svg>',
    audio: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18V6l10-2v14"/><circle cx="7" cy="18" r="3"/><circle cx="17" cy="16" r="3"/></svg>',
    objectGroup: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>',
  };

  const ALIGN_EDGE_ICONS = {
    /* Canva-Stil: eine Kante + ein Block, Mitte exakt zentriert */
    top: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16"/><rect x="9" y="5" width="6" height="10" rx="1.5"/></svg>',
    left: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4v16"/><rect x="5" y="9" width="10" height="6" rx="1.5"/></svg>',
    vcenter: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16"/><rect x="9" y="7" width="6" height="10" rx="1.5"/></svg>',
    hcenter: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16"/><rect x="7" y="9" width="10" height="6" rx="1.5"/></svg>',
    bottom: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19h16"/><rect x="9" y="9" width="6" height="10" rx="1.5"/></svg>',
    right: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M19 4v16"/><rect x="9" y="9" width="10" height="6" rx="1.5"/></svg>',
  };

  function alignGridButtonsHtml() {
    const edges = [
      ['top', I.alTop],
      ['left', I.alLeft],
      ['vcenter', I.alVCenter],
      ['hcenter', I.alHCenter],
      ['bottom', I.alBottom],
      ['right', I.alRight],
    ];
    return '<div class="align-grid">' + edges.map(([edge, label]) => {
      const hint = I.alignClickHint ? (' — ' + I.alignClickHint) : '';
      return '<button type="button" class="align-grid-btn" data-align-edge="' + edge + '" title="' + escapeHtml(label + hint) + '" aria-label="' + escapeHtml(label + hint) + '">' +
        '<span class="align-grid-btn-icon" aria-hidden="true">' + (ALIGN_EDGE_ICONS[edge] || '') + '</span>' +
        '<span class="align-grid-btn-label">' + escapeHtml(label) + '</span>' +
      '</button>';
    }).join('') + '</div>';
  }

  function positionActionBtnHtml({ attrs, icon, label, title, id, disabled }) {
    return '<button type="button" class="position-action-btn"' +
      (id ? ' id="' + id + '"' : '') +
      (attrs ? ' ' + attrs : '') +
      (disabled ? ' disabled' : '') +
      ' title="' + escapeHtml(title || label) + '" aria-label="' + escapeHtml(title || label) + '">' +
      '<span class="position-action-btn-icon" aria-hidden="true">' + icon + '</span>' +
      '<span class="position-action-btn-label">' + escapeHtml(label) + '</span>' +
      '</button>';
  }

  function alignGridRibbonHtml() {
    const edges = [
      ['top', I.alTop],
      ['left', I.alLeft],
      ['vcenter', I.alVCenter],
      ['hcenter', I.alHCenter],
      ['bottom', I.alBottom],
      ['right', I.alRight],
    ];
    const hint = I.alignClickHint ? (' — ' + I.alignClickHint) : '';
    return '<div class="position-action-grid">' + edges.map(([edge, label]) =>
      positionActionBtnHtml({
        attrs: 'data-align-edge="' + edge + '"',
        icon: ALIGN_EDGE_ICONS[edge] || '',
        label,
        title: label + hint,
      })
    ).join('') + '</div>';
  }

  function getSlideLayerNodes() {
    if (!SF.layer) return [];
    return getTopLevelNodes().slice().reverse();
  }

  function collectLayerOrderFromDom() {
    const list = document.querySelector('.props-layers-list');
    if (!list) return [];
    return [...list.querySelectorAll('li[data-layer-id]')].map((li) => li.dataset.layerId).filter(Boolean);
  }

  /** Content nodes only (excludes bgRect, badges, transformer) — avoids “ghost layers”. */
  function restackContentNodes(bottomToTop) {
    if (!SF.layer) return;
    if (SF.bgRect) SF.bgRect.moveToBottom();
    bottomToTop.forEach((node) => {
      if (node && node.getParent() === SF.layer) node.moveToTop();
    });
    getTopLevelNodes().forEach((node) => {
      if (node._sfBadge) node._sfBadge.moveToTop();
    });
    if (SF.transformer) SF.transformer.moveToTop();
    SF.layer.draw();
  }

  function contentNodesBottomToTop() {
    return getTopLevelNodes().slice().sort((a, b) => a.zIndex() - b.zIndex());
  }

  function applyLayerOrder(topFirstIds) {
    if (!SF.layer || !topFirstIds.length) return;
    const bottomToTop = topFirstIds.slice().reverse()
      .map((id) => findNodeById(id))
      .filter(Boolean);
    restackContentNodes(bottomToTop);
    scheduleSave();
  }

  function nudgeContentLayer(node, action) {
    if (!node || !isTopLevelNode(node)) return;
    const ordered = contentNodesBottomToTop();
    const idx = ordered.indexOf(node);
    if (idx < 0) return;
    if (action === 'up' && idx < ordered.length - 1) {
      ordered.splice(idx, 1);
      ordered.splice(idx + 1, 0, node);
    } else if (action === 'down' && idx > 0) {
      ordered.splice(idx, 1);
      ordered.splice(idx - 1, 0, node);
    } else if (action === 'front') {
      ordered.splice(idx, 1);
      ordered.push(node);
    } else if (action === 'back') {
      ordered.splice(idx, 1);
      ordered.unshift(node);
    } else {
      return;
    }
    restackContentNodes(ordered);
  }

  function bindLayersListDrag(listEl) {
    if (!listEl || listEl.dataset.dragBound) return;
    listEl.dataset.dragBound = '1';
    let dragLi = null;

    listEl.addEventListener('dragstart', (e) => {
      dragLi = e.target.closest('li[data-layer-id]');
      if (!dragLi) return;
      dragLi.classList.add('dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragLi.dataset.layerId || '');
      }
    });

    listEl.addEventListener('dragover', (e) => {
      if (!dragLi) return;
      e.preventDefault();
      const li = e.target.closest('li[data-layer-id]');
      if (li && li !== dragLi) {
        const items = [...listEl.querySelectorAll('li[data-layer-id]')];
        const from = items.indexOf(dragLi);
        const to = items.indexOf(li);
        if (from < 0 || to < 0) return;
        if (from < to) li.after(dragLi);
        else li.before(dragLi);
      } else if (!li) {
        listEl.appendChild(dragLi);
      }
    });

    listEl.addEventListener('drop', (e) => {
      e.preventDefault();
      if (!dragLi) return;
      applyLayerOrder(collectLayerOrderFromDom());
      dragLi.classList.remove('dragging');
      dragLi = null;
      renderLayersPanel();
    });

    listEl.addEventListener('dragend', () => {
      if (dragLi) dragLi.classList.remove('dragging');
      dragLi = null;
    });
  }

  /* Kapitaelchen im Canvas sichtbar machen — der HTML-Renderer setzt dafuer
     font-variant:small-caps, Konva kann das ueber fontVariant. Grossschreibung zeichnet
     seit 3.12.33 SfRichText selbst (Attribut uppercase). */
  function refreshTextCase(node) {
    if (!node || typeof node.fontVariant !== "function") return;
    node.fontVariant(node.getAttr("smallCaps") ? "small-caps" : "normal");
    if (SF.layer) SF.layer.batchDraw();
  }

  function findNodeById(id) {
    if (!SF.layer || !id) return null;
    return getTopLevelNodes().find((n) => n.id() === id) || null;
  }

  function layerTypeLabel(obj) {
    if (obj.type === 'group') return I.typeGroup || 'Gruppe';
    if (obj.type === 'shape') return SHAPE_LABELS[obj.shapeType] || I.typeShape;
    return ({
      text: I.typeText,
      rect: I.typeRect,
      ellipse: I.typeEllipse,
      image: I.typeImage,
      video: I.typeVideo,
      audio: I.typeAudio,
      table: I.typeTable,
      timeline: I.typeTimeline,
      webseite: wsText('type', 'Webseite'),
      kalender: I.typeKalender || 'Kalender',
      datenfeld: I.typeDatenfeld || 'Datenfeld',
    }[obj.type] || obj.type);
  }

  function humanizeAssetFilename(filename) {
    if (!filename) return '';
    let base = filename.replace(/\.[^.]+$/, '').replace(/_nobg$/, '');

    const ic = base.match(/^ic_([a-z0-9][a-z0-9-]*)_([a-z0-9][a-z0-9._-]*)_[a-z0-9]+$/i);
    if (ic) return ic[1] + ':' + ic[2];

    const oc = base.match(/^oc_\d+_(.+?)_[a-z0-9]+$/i);
    if (oc) return oc[1].replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    const px = base.match(/^px(\d+)_/i);
    if (px) return 'Pixabay ' + px[1];

    if (/^[a-f0-9]{8,}$/i.test(base)) return '';
    /* 4.17.2: Namen aus dem Import (pptx_img2_966512, odp_img…, pdfpage3_…) tragen nur Nummer und Kennung — kein sprechender Name. */
    if (/^(?:pptx_img|odp_img|pdfpage)\d*_[a-f0-9]+$/i.test(base)) return '';

    const plain = base.replace(/^img_|^pptx_img|^odp_img|^pdfpage\d+_/i, '').replace(/[-_]+/g, ' ').trim();
    if (!plain) return '';
    return plain.replace(/\b\w/g, (c) => c.toUpperCase());
  }

  function layerItemLabel(node) {
    const obj = nodeToObject(node);
    if (obj.type === 'group') {
      const count = (obj.children || []).length;
      return (I.typeGroup || 'Gruppe') + ' (' + count + ')';
    }
    if (obj.type === 'text') {
      const preview = textObjektKlartext(obj.text, obj.dyn, obj.id).replace(/\s+/g, ' ').trim();
      if (!preview) return I.typeText;
      return preview.length > 30 ? preview.slice(0, 30) + '…' : preview;
    }
    if ((obj.type === 'image' || obj.type === 'video' || obj.type === 'audio') && obj.src) {
      if (obj.iconId && !isClipartIconId(obj.iconId) && !String(obj.iconId).startsWith('mf:')) {
        const label = obj.iconId;
        return label.length > 36 ? label.slice(0, 36) + '…' : label;
      }
      const filename = assetFilenameFromSrc(obj.src);
      if (filename) {
        const label = humanizeAssetFilename(filename);
        if (label) return label.length > 36 ? label.slice(0, 36) + '…' : label;
      }
      /* Ohne sprechenden Dateinamen: «Bild n» = n-tes Objekt dieser Art auf der Folie (Ebenen von unten). */
      const gleiche = getTopLevelNodes().filter((n) => n.getAttr('objType') === obj.type);
      const nr = gleiche.indexOf(node) + 1;
      if (nr > 0 && gleiche.length > 1) return layerTypeLabel(obj) + ' ' + nr;
    }
    return layerTypeLabel(obj);
  }

  /** Reiner Text eines Textobjekts für Namen (Ebenen, Effekte, Bezug): Auszeichnung weg (SfMarkup.plainText, gleiche Regeln
      wie Markdown.php), beim Dynamischen Textfeld die Marken als Wert wie auf der Bühne (SfDynText.vorschau). 4.17.2. */
  function textObjektKlartext(text, dyn, id) {
    let t = String(text || '');
    if (window.SfMarkup) {
      try { t = window.SfMarkup.plainText(t); } catch (e) { /* Rohtext bleibt */ }
    }
    if (dyn && window.SfDynText) {
      try { t = window.SfDynText.vorschau(t, id); } catch (e) { /* Marken bleiben stehen */ }
    }
    return t;
  }

  function layerIconHtml(node) {
    const type = node.getAttr('objType') || 'rect';
    return LAYER_ICON_SVG[type] || LAYER_ICON_SVG.rect;
  }

  function syncLayersPropsLayout() {
    const wrap = document.getElementById('propsPanelWrap');
    if (!wrap) return;
    wrap.classList.remove('side-tab-templates', 'side-tab-format', 'side-tab-position', 'side-tab-effects', 'side-tab-spell', 'side-tab-media', 'side-tab-timeline', 'side-tab-signforge');
    wrap.classList.add('side-tab-' + (SF.activeSideTab || 'templates'));
    requestAnimationFrame(updatePropsSidebarOverflow);
  }

  function setSideTab(tabId, opts) {
    const tabs = document.querySelectorAll('#propsSideTabs [data-side-tab]');
    const panels = document.querySelectorAll('#propsSidePanels [data-side-panel]');
    if (!tabs.length) return;
    /* Ausgeblendete Reiter (Zeitstrahl ohne markierten Zeitstrahl) sind nicht wählbar. */
    const available = [...tabs].filter((t) => !t.hidden).map((t) => t.dataset.sideTab);
    let next = tabId;
    if (!available.includes(next)) next = available[0] || 'templates';
    SF.activeSideTab = next;
    if (!opts || opts.persist !== false) {
      persistEditorUi({ sideTab: next });
    }
    tabs.forEach((btn) => {
      const on = btn.dataset.sideTab === next;
      btn.setAttribute('aria-selected', on ? 'true' : 'false');
      btn.classList.toggle('active', on);
    });
    panels.forEach((panel) => {
      const on = panel.dataset.sidePanel === next;
      panel.classList.toggle('is-active', on);
      panel.hidden = !on;
    });
    if (next === 'clipboard' && typeof refreshClipboard === 'function') {
      // Liste erst beim Öffnen holen, nicht bei jedem Seitenaufbau.
      refreshClipboard();
    }
    if (next === 'templates') {
      SF.templatesPanelOpen = true;
      renderTemplatesPanel();
    }
    if (next === 'position') {
      SF.layersPanelOpen = true;
      renderLayersPanel();
      setPosSubtab(SF.activePosSubtab || 'layout', { persist: false });
    }
    if (next === 'media') {
      SF.mediaPanelOpen = true;
      document.getElementById('propsMediaAccordion')?.classList.add('open');
      /* 4.9.3: noch nie gewählt → «Bild», wenn ein Bild markiert ist, sonst «Hintergrund». */
      const einBild = SF.selectedNodes.length === 1 && SF.selectedNode && ['image', 'video'].includes(SF.selectedNode.getAttr('objType'));
      setMediaSubtab(SF.activeMediaSubtab || (einBild ? 'bild' : 'hintergrund'), { persist: false });
    }
    if (next === 'signforge' && window.SfSignForge) {
      window.SfSignForge.open();
    }
    if (next === 'spell' && window.SlideForgeSpellcheck?.ensureOpen) {
      window.SlideForgeSpellcheck.ensureOpen();
    }
    if (next === 'effects' || next === 'format') {
      refreshPropsPanel();
    }
    syncLayersPropsLayout();
    requestAnimationFrame(updateTemplatesPickerLayout);
  }

  /* Unterreiter im Reiter Medien (4.9.0, Urs 29.11.: «Hier einen Tab für die Medienbearbeitung?»), gleiche Klassen wie Position.
     4.9.3 (Urs 29.11.: «Können wir noch einen Tab "Hintergrund" machen, mit den gleichen Einstellungsmöglichkeiten?»):
     Übersicht | Bild (nur das markierte Bild) | Hintergrund (immer das Hintergrundbild der aktuellen Folie, unabhängig von der
     Markierung). Gemerkt in editor_ui.mediaSubtab (overview|bild|hintergrund; alter Wert edit → bild, siehe Auth.php). */
  const MEDIA_SUBTABS = ['bild', 'hintergrund', 'overview'];   // Reihenfolge der Knöpfe (Urs 29.11.: Übersicht ganz rechts)
  function normMediaSubtab(v) {
    if (v === 'edit') return 'bild';
    return MEDIA_SUBTABS.indexOf(v) >= 0 ? v : 'overview';
  }

  function setMediaSubtab(subId, opts) {
    const next = normMediaSubtab(subId);
    const changed = next !== SF.activeMediaSubtab;
    SF.activeMediaSubtab = next;
    if (changed && (!opts || opts.persist !== false)) persistEditorUi({});
    document.querySelectorAll('#propsMediaSubtabs [data-media-subtab]').forEach((btn) => {
      const on = btn.dataset.mediaSubtab === next;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-selected', on ? 'true' : 'false');
      btn.tabIndex = on ? 0 : -1;
    });
    document.querySelectorAll('#propsSidePanelMedia [data-media-panel]').forEach((panel) => {
      const on = panel.dataset.mediaPanel === next;
      panel.hidden = !on;
      panel.classList.toggle('is-active', on);
    });
    if (next === 'overview') {
      if (SF.refreshMediaLibrary) SF.refreshMediaLibrary();
    } else {
      renderBildBearbeiten();
    }
    requestAnimationFrame(updatePropsSidebarOverflow);
  }

  /** Ziel des aktiven Unterreiters: «Bild» = genau ein markiertes Bild, «Hintergrund» = Hintergrundbild der Folie; sonst null. */
  function bildBearbeitenZiel() {
    if (SF.activeMediaSubtab === 'hintergrund') {
      const bg = SF.currentBackground;
      /* 4.18.1: auch Hintergrund-Videos (Urs 29.11.: «Das Video ist ein Hintergrund»). */
      return (bg && (bg.type === 'image' || bg.type === 'video') && bg.value) ? { art: 'hg', video: bg.type === 'video' } : null;
    }
    if (SF.selectedNodes.length === 1 && SF.selectedNode && SF.selectedNode.getAttr('objType') === 'image') {
      return { art: 'bild', node: SF.selectedNode };
    }
    /* 4.18.0: markiertes Video — Ausschnitt und dieselben Bildfilter (Vorschau über das Standbild). */
    if (SF.selectedNodes.length === 1 && SF.selectedNode && SF.selectedNode.getAttr('objType') === 'video') {
      return { art: 'video', node: SF.selectedNode };
    }
    return null;
  }

  const BF_LEER = { helligkeit: 0, kontrast: 0, saettigung: 0, unschaerfe: 0, ueberlagerung: { farbe: '#000000', deckkraft: 0 }, schnellfilter: 'keiner' };
  const BS_ART_LISTE = ['keiner'].concat(Object.keys(BS_ARTEN));
  const BS_EINHEIT = { abstand: 'px', unschaerfe: 'px', staerke: 'px', richtung: '°', deckkraft: '%' };
  /* Kleines Form-Symbol (Stern) für die Stil-Kacheln, statt «Ag» der Schrift-Stile; feste Klassen, keine Nutzerwerte. */
  const BS_FORM_SVG = '<svg class="sf-bs-form" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
    + '<path d="M12 2.5l2.8 6.1 6.7.7-5 4.5 1.4 6.6L12 17l-5.9 3.4 1.4-6.6-5-4.5 6.7-.7z"/></svg>';

  function bfRegler(id, label, min, max, wert, einheit) {
    return '<label class="sf-arrow-slider sf-bf-regler" for="' + id + '">'
      + '<span class="sf-arrow-slider-label">' + escapeHtml(label) + '</span>'
      + '<input type="range" id="' + id + '" min="' + min + '" max="' + max + '" step="1" value="' + (parseInt(wert, 10) || 0)
      + '" aria-label="' + escapeHtml(label) + '" data-hub-range' + (einheit ? ' data-hub-range-unit="' + einheit + '"' : '') + '>'
      + '</label>';
  }

  function bfZielFilter(ziel) {
    return normBildFilter(ziel.node ? ziel.node.getAttr('bildFilter') : SF.currentBackground.bildFilter);
  }

  /** Bildquelle für Vorschau und Kacheln: dieselbe URL wie die Bühne (schon geladen, aus dem Zwischenspeicher). */
  function bfQuelle(ziel) {
    if (ziel.art === 'video') {
      /* Standbild (poster) als Vorschau; Breite = Objektrahmen. */
      const e = VID_BILD.get(ziel.node);
      const still = (e && e.img && e.img.src) || ziel.node.getAttr('poster') || '';
      return {
        src: still || ziel.node.getAttr('src') || '', video: !still,
        name: bfDateiname(ziel.node.getAttr('src') || ''), breite: vidRahmen(ziel.node).W,
      };
    }
    if (ziel.art === 'bild') {
      const img = BF_ORIG.get(ziel.node);
      const roh = ziel.node.getAttr('src') || '';
      return { src: (img && img.src) || roh, name: bfDateiname(roh), breite: Math.max(1, ziel.node.width() * Math.abs(ziel.node.scaleX() || 1)) };
    }
    const v = SF.currentBackground.value || '';
    if (ziel.video) {
      /* Hintergrund-Video (4.18.1): Standbild (Bild bei In) als Vorschau, ohne Standbild das Video selbst. */
      const still = SF.currentBackground.poster || '';
      return { src: still || v, video: !still, name: bfDateiname(v), breite: Math.max(1, (SF.meta && SF.meta.width) || 1920) };
    }
    return { src: v, name: bfDateiname(v), breite: Math.max(1, (SF.meta && SF.meta.width) || 1920) };
  }

  function bfDateiname(url) {
    /* asset.php?id=…&file=<name>: der Name steht im Parameter file. */
    try {
      const datei = new URL(String(url || ''), location.href).searchParams.get('file');
      if (datei) return datei;
    } catch (e) { /* weiter mit dem Pfad */ }
    const pfad = String(url || '').split(/[?#]/)[0];
    const teil = pfad.slice(pfad.lastIndexOf('/') + 1);
    try { return decodeURIComponent(teil); } catch (e) { return teil; }
  }

  /** Vorschau oben im Panel (4.9.3, Urs 29.11. «Zeig noch das Bild an, das gerade bearbeitet wird»): Breite des Panels,
      höchstens 110 px hoch (4.9.4), contain auf Karo; Filter, Überlagerung und Bild-Stil live mit derselben CSS-Kette wie die Bühne. */
  function bfVorschauHtml(q, mitRahmen) {
    /* Ausschnitt (Hintergrund): Rahmen in Folienform über dem Bild, mit Maus/Touch/Pfeilen verschiebbar (wireHgAusschnitt). */
    const rahmen = mitRahmen
      ? '<div class="sf-ha-rahmen" hidden tabindex="' + (SF.canEdit ? '0' : '-1') + '" role="group" aria-label="'
        + escapeHtml(I.ha_frame_aria || 'Ausschnitt: ziehen oder mit den Pfeiltasten verschieben') + '"></div>'
      : '';
    return '<div class="sf-bf-vs' + (mitRahmen ? ' sf-bf-vs--hg' : '') + '">'
      + '<div class="sf-bf-vs-flaeche"><div class="sf-bf-vs-huelle">'
      + (q.video
        /* 4.18.0 Nachtrag B2: Video ohne Standbild → Vorschau direkt aus dem Video (erstes Bild bzw. bei In). */
        ? '<video class="sf-bf-vs-bild" src="' + escapeHtml(q.src) + '" muted playsinline preload="metadata" aria-hidden="true"></video>'
        : '<img class="sf-bf-vs-bild" src="' + escapeHtml(q.src) + '" alt="" decoding="async">')
      + '<div class="sf-bf-vs-ueber" hidden></div>'
      + rahmen
      + '</div></div>'
      + '<div class="sf-bf-vs-info"><span class="sf-bf-vs-name" title="' + escapeHtml(q.name) + '">' + escapeHtml(q.name) + '</span>'
      + '<span class="sf-bf-vs-masse"></span></div></div>';
  }

  function bfVorschauAktualisieren(panel, ziel) {
    const box = panel.querySelector('.sf-bf-vs');
    if (!box) return;
    const img = box.querySelector('.sf-bf-vs-bild');
    const huelle = box.querySelector('.sf-bf-vs-huelle');
    const ueber = box.querySelector('.sf-bf-vs-ueber');
    const f = bfZielFilter(ziel);
    const st = ziel.art === 'bild' ? normBildStil(ziel.node.getAttr('bildStil')) : null;
    const q = bfQuelle(ziel);
    const nw = img.naturalWidth || img.videoWidth, nh = img.naturalHeight || img.videoHeight;
    /* Massstab Folienpixel → Vorschau: gezeigte Bildbreite (contain) durch die Breite auf der Folie. */
    let k = 0.15;
    if (nw && nh && img.clientWidth && img.clientHeight) {
      k = (nw * Math.min(img.clientWidth / nw, img.clientHeight / nh)) / q.breite;
    }
    img.style.filter = f ? bildFilterCss(f, (Math.round(f.unschaerfe * k * 100) / 100) + 'px') : 'none';
    const farbe = f ? bfUeber(f) : null;
    ueber.hidden = !farbe;
    if (farbe) {
      ueber.style.background = farbe;
      const maske = q.video ? 'none' : 'url("' + String(q.src).replace(/["\\\n\r]/g, '') + '") center / contain no-repeat';
      ueber.style.webkitMask = maske;
      ueber.style.mask = maske;
    }
    huelle.style.filter = st ? bildStilCss(st, k, k, k) : 'none';
  }

  function bfVorschauVerdrahten(panel, ziel) {
    const img = panel.querySelector('.sf-bf-vs-bild');
    if (!img) return;
    const istVideo = img.tagName === 'VIDEO';
    const fertig = () => {
      const m = panel.querySelector('.sf-bf-vs-masse');
      const nw = img.naturalWidth || img.videoWidth, nh = img.naturalHeight || img.videoHeight;
      if (m && nw) m.textContent = nw + ' × ' + nh + ' px';
      bfVorschauAktualisieren(panel, ziel);
      if (ziel.art === 'hg') hgRahmenAktualisieren();
      if (ziel.art === 'video') hgRahmenAktualisieren(vidZugriff(ziel.node));
    };
    if (istVideo) {
      /* Bild bei In zeigen; Fehler sichtbar statt still (B2). */
      const vIn = ziel.node ? normVideoZeit({ vIn: ziel.node.getAttr('vIn') }).vIn : (ziel.video ? normVideoZeit(SF.currentBackground || {}).vIn : 0);
      img.addEventListener('loadedmetadata', () => { if (vIn) { try { img.currentTime = vIn; } catch (e) { /* egal */ } } }, { once: true });
      img.addEventListener('loadeddata', fertig, { once: true });
      img.addEventListener('error', () => {
        const m = panel.querySelector('.sf-bf-vs-masse');
        if (m) { m.textContent = I.vz_load_failed || 'Video nicht lesbar'; m.title = m.textContent; }
      }, { once: true });
      if (img.readyState >= 2) fertig();
      return;
    }
    if (img.complete && img.naturalWidth) fertig();
    else img.addEventListener('load', fertig, { once: true });
  }

  /** Kachel des Schnellfilters: dasselbe Bild verkleinert, nur mit diesem Schnellfilter (CSS filter). */
  function bfKachelHtml(k, aktiv, src, aus) {
    const name = I['bf_q_' + k] || k;
    const css = bildFilterCss(Object.assign({}, BF_LEER, { schnellfilter: k }));
    return '<button type="button" class="format-toggle-btn sf-ts-tile sf-bf-tile' + (aktiv ? ' active' : '') + '" role="radio" data-bf-q="' + escapeHtml(k)
      + '" aria-checked="' + (aktiv ? 'true' : 'false') + '" tabindex="' + (aktiv ? '0' : '-1') + '" title="' + escapeHtml(name) + '"' + aus + '>'
      + '<span class="sf-bf-mini" aria-hidden="true">' + (src
        ? '<img src="' + escapeHtml(src) + '" alt="" decoding="async" style="filter:' + escapeHtml(css) + '">'
        : '<span class="sf-bf-muster" style="filter:' + escapeHtml(css) + '"></span>') + '</span>'
      + '<span class="sf-ts-name">' + escapeHtml(name) + '</span></button>';
  }

  function bsKachelHtml(art, aktiv, aus) {
    const name = I['bs_' + art] || art;
    return '<button type="button" class="format-toggle-btn sf-ts-tile sf-bs-tile' + (aktiv ? ' active' : '') + '" role="radio" data-bs-art="' + escapeHtml(art)
      + '" aria-checked="' + (aktiv ? 'true' : 'false') + '" tabindex="' + (aktiv ? '0' : '-1') + '" title="' + escapeHtml(name) + '"' + aus + '>'
      + '<span class="sf-bs-symbol sf-bs-symbol--' + escapeHtml(art) + '">' + BS_FORM_SVG + '</span>'
      + '<span class="sf-ts-name">' + escapeHtml(name) + '</span></button>';
  }

  /** Kachelraster als Optionsgruppe: Klick wählt, Pfeile (links/rechts ±1, hoch/runter ±4 Spalten), Pos1/Ende. */
  function bfOptionsGruppe(grid, attr, waehlen) {
    if (!grid) return;
    const knoepfe = () => [...grid.querySelectorAll('[' + attr + ']')];
    const setzen = (btn, perTaste) => {
      knoepfe().forEach((b) => {
        const on = b === btn;
        b.classList.toggle('active', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        b.tabIndex = on ? 0 : -1;
      });
      if (perTaste) btn.focus();
      waehlen(btn.getAttribute(attr), perTaste);
    };
    grid.addEventListener('click', (e) => {
      const b = e.target.closest('[' + attr + ']');
      if (b && !b.disabled) setzen(b, false);
    });
    grid.addEventListener('keydown', (e) => {
      const l = knoepfe();
      const i = l.indexOf(document.activeElement);
      if (i < 0) return;
      let j = -1;
      if (e.key === 'ArrowRight') j = Math.min(l.length - 1, i + 1);
      else if (e.key === 'ArrowLeft') j = Math.max(0, i - 1);
      else if (e.key === 'ArrowDown') j = Math.min(l.length - 1, i + 4);
      else if (e.key === 'ArrowUp') j = Math.max(0, i - 4);
      else if (e.key === 'Home') j = 0;
      else if (e.key === 'End') j = l.length - 1;
      if (j < 0) return;
      e.preventDefault();
      if (j !== i) setzen(l[j], true);
    });
  }

  function renderBildBearbeiten() {
    const sub = SF.activeMediaSubtab;
    if (SF.activeSideTab !== 'media' || (sub !== 'bild' && sub !== 'hintergrund')) return;
    const panel = document.getElementById(sub === 'hintergrund' ? 'propsMediaBgPanel' : 'propsMediaEditPanel');
    if (!panel) return;
    /* Gleiche IDs in beiden Unterreitern: den verborgenen leeren. */
    const anderes = document.getElementById(sub === 'hintergrund' ? 'propsMediaEditPanel' : 'propsMediaBgPanel');
    if (anderes) anderes.innerHTML = '';
    const ziel = bildBearbeitenZiel();
    /* 4.19.1 (Urs 30.11.: Medien › Bild begann bei «Schnellfilter», ohne Zielzeile, Vorschau und «Ähnliche suchen …»): der
       Unterreiter scrollt selbst und behielt beim Neuzeichnen die Bildlauf-Stelle des vorher bearbeiteten Ziels. Anderes Ziel → oben. */
    const zielKey = ziel ? ziel.art + ':' + (ziel.node ? ziel.node._id : ((SF.slides[SF.currentIndex] || {}).id || SF.currentIndex)) : '';
    SF.bfPanelZiel = SF.bfPanelZiel || {};
    if (SF.bfPanelZiel[sub] !== zielKey && panel.parentElement) panel.parentElement.scrollTop = 0;
    SF.bfPanelZiel[sub] = zielKey;
    if (!ziel) {
      if (sub === 'hintergrund') {
        panel.innerHTML = '<div class="props-empty">' + escapeHtml(I.bf_hint_bg || 'Diese Folie hat kein Hintergrundbild und kein Hintergrund-Video.') + '</div>'
          + (SF.canEdit ? '<div class="props-transfer-row sf-bf-hg-knoepfe">'
            + '<button type="button" class="hub-btn hub-btn--sm sf-bf-hg-waehlen" id="bf_hg_waehlen">' + escapeHtml(I.bf_bg_open || 'Hintergrundbild wählen …') + '</button>'
            + '<button type="button" class="hub-btn hub-btn--sm sf-bf-hg-waehlen" id="bf_hg_waehlen_video">' + escapeHtml(I.bf_bg_open_video || 'Hintergrund-Video wählen …') + '</button>'
            + '</div>' : '');
        document.getElementById('bf_hg_waehlen')?.addEventListener('click', () => openSlideBgMediaModal('image'));
        document.getElementById('bf_hg_waehlen_video')?.addEventListener('click', () => openSlideBgMediaModal('video'));
        return;
      }
      panel.innerHTML = '<div class="props-empty">' + escapeHtml(I.bf_hint_bild || 'Bild auf der Folie markieren') + '</div>';
      /* 4.20.0: mehrere markierte Bilder/Videos gemeinsam spiegeln. */
      const medien = spiegelKnoten();
      if (SF.canEdit && medien.length && SF.selectedNodes.length > 1) {
        panel.insertAdjacentHTML('beforeend', spiegelKnoepfeHtml({ knoten: medien }));
        spiegelKnoepfeVerdrahten(panel, { knoten: medien });
      }
      /* 4.9.2: mehrere Bilder markiert und Filter bzw. Stil kopiert: nur «einfügen» (auf alle markierten Bilder). */
      const bilder = SF.selectedNodes.filter((n) => n && n.getAttr('objType') === 'image');
      if (SF.canEdit && bilder.length > 1 && bilder.length === SF.selectedNodes.length && (SF.bildFilterClipboard || SF.bildStilClipboard)) {
        const knopf = (id, label) => '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + id + '">'
          + hubSpriteIcon('inbox') + '<span>' + escapeHtml(label) + '</span></button>';
        panel.insertAdjacentHTML('beforeend', '<div class="props-transfer-row props-fx-row">'
          + (SF.bildFilterClipboard ? knopf('bf_paste', I.bf_paste || 'Filter einfügen') : '')
          + (SF.bildStilClipboard ? knopf('bs_paste', I.bs_paste || 'Stil einfügen') : '') + '</div>');
        document.getElementById('bf_paste')?.addEventListener('click', () => {
          const c = SF.bildFilterClipboard;
          bilder.forEach((n) => bildFilterSetzen({ art: 'bild', node: n }, c && c.f ? JSON.parse(JSON.stringify(c.f)) : null));
        });
        document.getElementById('bs_paste')?.addEventListener('click', () => bildStilSetzen(bilder, SF.bildStilClipboard.s));
      }
      return;
    }
    const f = bfZielFilter(ziel) || JSON.parse(JSON.stringify(BF_LEER));
    const aus = SF.canEdit ? '' : ' disabled';
    const q = bfQuelle(ziel);
    const titel = ziel.art === 'bild'
      ? (I.bf_target_image || 'Markiertes Bild')
      : (ziel.art === 'video' ? (I.bf_target_video || 'Markiertes Video')
        : (I.bf_target_bg_n || 'Hintergrund der Folie {n}').replace('{n}', String((SF.currentIndex || 0) + 1)));
    const vid = ziel.art === 'video';
    const hgVid = ziel.art === 'hg' && !!ziel.video;   // 4.18.1: Hintergrund-Video
    const hgBg = SF.currentBackground || {};
    let html = '<div class="props-hint sf-bf-ziel">' + escapeHtml(titel) + '</div>'
      + (((vid && VID_STILL_FEHLER.has(ziel.node)) || (hgVid && SF.hgStillFehler === hgBg.value)) && q.video
        ? '<div class="props-empty sf-vid-fehler" role="alert" title="' + escapeHtml(I.vid_still_failed || 'Standbild konnte nicht erstellt werden') + '">'
          + escapeHtml(I.vid_still_failed || 'Standbild konnte nicht erstellt werden') + '</div>'
        : '')
      + bfVorschauHtml(q, ziel.art !== 'bild')
      /* 4.18.1: Hintergrund ersetzen/entfernen direkt hier (Bild und Video). */
      + (ziel.art === 'hg' && SF.canEdit ? '<div class="props-transfer-row sf-bf-hg-datei">'
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_hg_ersetzen">' + escapeHtml(I.bf_replace || 'Ersetzen …') + '</button>'
        + (hgVid ? '' : '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_aehnlich">' + escapeHtml(SF.mediathekConfig?.i18n?.similar || 'Ähnliche suchen …') + '</button>')
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_hg_entfernen">' + escapeHtml(I.bf_remove || 'Entfernen') + '</button>'
        + '</div>' : '')
      /* 4.19.0: Bild ersetzen bzw. ähnliche suchen direkt hier. */
      + (ziel.art === 'bild' && SF.canEdit ? '<div class="props-transfer-row sf-bf-hg-datei">'
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_bild_ersetzen">' + escapeHtml(I.bf_replace || 'Ersetzen …') + '</button>'
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_aehnlich">' + escapeHtml(SF.mediathekConfig?.i18n?.similar || 'Ähnliche suchen …') + '</button>'
        + '</div>' : '')
      /* 4.20.0: Spiegeln (Bild, Video, Hintergrund). */
      + (SF.canEdit ? spiegelKnoepfeHtml(ziel.art === 'hg' ? { hg: true } : { knoten: [ziel.node] }) : '')
      + (ziel.art === 'hg' ? hgAusschnittHtml(aus) : '')
      + (vid ? hgAusschnittHtml(aus, vidZugriff(ziel.node)) : '')
      + '<div class="options-subtitle" id="bf_schnell_titel">' + escapeHtml(I.bf_quick || 'Schnellfilter') + '</div>'
      + '<div class="sf-ts-grid sf-bf-grid" id="bf_schnell" role="radiogroup" aria-labelledby="bf_schnell_titel">'
      + Object.keys(BF_SCHNELL).map((k) => bfKachelHtml(k, k === f.schnellfilter, q.video ? '' : q.src, aus)).join('') + '</div>'
      + '<div class="sf-arrow-sliders sf-bf-regler-liste">'
      + bfRegler('bf_hell', I.bf_brightness || 'Helligkeit', -100, 100, f.helligkeit, '')
      + bfRegler('bf_kontr', I.bf_contrast || 'Kontrast', -100, 100, f.kontrast, '')
      + bfRegler('bf_saett', I.bf_saturation || 'Sättigung', -100, 100, f.saettigung, '')
      + bfRegler('bf_unsch', I.bf_blur || 'Unschärfe', 0, 20, f.unschaerfe, 'px')
      + '</div>'
      + '<div class="options-subtitle">' + escapeHtml(I.bf_overlay || 'Überlagerung') + '</div>'
      + '<div class="sf-bf-feld"><label for="bf_farbe">' + escapeHtml(I.bf_overlay_color || 'Farbe') + '</label><input type="color" id="bf_farbe" value="' + escapeHtml(f.ueberlagerung.farbe) + '"' + aus + '></div>'   // HubColorPicker via sf-color.js (siehe fieldColor)
      + '<div class="sf-arrow-sliders">' + bfRegler('bf_deck', I.bf_overlay_opacity || 'Deckkraft', 0, 100, f.ueberlagerung.deckkraft, '%') + '</div>'
      + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm sf-bf-reset" id="bf_reset"' + aus + '>' + escapeHtml(I.bf_reset || 'Zurücksetzen') + '</button>'
      + (SF.canEdit ? propsTransferRowHtml('bf_copy', 'bf_paste', I.bf_copy || 'Filter kopieren', I.bf_paste || 'Filter einfügen', !!SF.bildFilterClipboard, ['files', 'inbox']) : '')
      + (vid || hgVid ? '' : '<p class="props-video-note">' + escapeHtml(I.bf_note || '') + '</p>');
    if (ziel.art === 'bild') html += bildStilHtml(ziel.node, aus);
    /* 4.18.1: Hintergrund-Video mit derselben Zeitleiste (In/Out, Tempo) wie das Video-Objekt, dazu die Schleife. */
    if (hgVid) {
      html += vzHtml({ src: hgBg.value, poster: hgBg.poster, vIn: hgBg.vIn, vOut: hgBg.vOut, vTempo: hgBg.vTempo }, 'vzh')
        + toggleRow('id="hg_loop"' + aus, hgBg.loop !== false, I.loop || 'In Dauerschleife wiederholen')
        /* 4.21.0: Stand der vorbereiteten Wiedergabe-Datei (vorbStandLaden) */
        + '<div class="props-transfer-row sf-vorb" id="sf_vorb" hidden><span class="props-hint" id="sf_vorb_text" role="status" aria-live="polite"></span>'
        + (SF.canEdit ? '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="sf_vorb_neu" hidden>' + escapeHtml(I.vorb_neu || 'Neu vorbereiten') + '</button>' : '')
        + '</div>';
    }
    if (!vid && !hgVid) html += neuSpeichernHtml(ziel);   // Video: ohne Neuberechnung (4.18.0)
    panel.innerHTML = html;
    bfVorschauVerdrahten(panel, ziel);
    if (hgVid) wireVideoZeit(hgZeitZugriff());
    if (hgVid) vorbStandLaden(400);
    if (!SF.canEdit) {
      panel.querySelectorAll('input:not(.sf-vz-pos)').forEach((el) => { el.disabled = true; });
      return;
    }
    document.getElementById('bf_aehnlich')?.addEventListener('click', () => aehnlichSuchen(ziel.art === 'hg' ? aehnlichZielHg() : aehnlichZiel()));
    document.getElementById('bf_bild_ersetzen')?.addEventListener('click', () => pickObjectMedia('image', ziel.node));
    spiegelKnoepfeVerdrahten(panel, ziel.art === 'hg' ? { hg: true } : { knoten: [ziel.node] });   // 4.20.0
    if (ziel.art === 'hg') {
      document.getElementById('bf_hg_ersetzen')?.addEventListener('click', () => openSlideBgMediaModal(hgVid ? 'video' : 'image'));
      document.getElementById('bf_hg_entfernen')?.addEventListener('click', () => {
        /* Wie das × an der Vorschau im Menüband (bgImageRemove/bgVideoRemove): Art bleibt, Quelle leer. */
        SF.currentBackground = { type: hgVid ? 'video' : 'image', value: '' };
        applyBackgroundVisual(SF.currentBackground);
        populateBackgroundControls(SF.currentBackground);
        updateCurrentTabSwatch();
        scheduleSave();
      });
    }
    document.getElementById('hg_loop')?.addEventListener('change', (e) => {
      const bg = Object.assign({}, SF.currentBackground);
      if (e.target.checked) delete bg.loop;
      else bg.loop = false;
      SF.currentBackground = bg;
      scheduleSave();
    });
    const wert = (id) => parseInt(document.getElementById(id)?.value, 10) || 0;
    let schnell = f.schnellfilter;
    const lesen = () => ({
      helligkeit: wert('bf_hell'),
      kontrast: wert('bf_kontr'),
      saettigung: wert('bf_saett'),
      unschaerfe: wert('bf_unsch'),
      ueberlagerung: { farbe: document.getElementById('bf_farbe')?.value || '#000000', deckkraft: wert('bf_deck') },
      schnellfilter: schnell,
    });
    const anwenden = () => {
      bildFilterSetzen(ziel, lesen());
      bfVorschauAktualisieren(panel, ziel);
    };
    ['bf_hell', 'bf_kontr', 'bf_saett', 'bf_unsch', 'bf_deck'].forEach((id) => {
      document.getElementById(id)?.addEventListener('input', anwenden);
    });
    bfOptionsGruppe(document.getElementById('bf_schnell'), 'data-bf-q', (k) => { schnell = k; anwenden(); });
    document.getElementById('bf_farbe')?.addEventListener('input', () => {
      /* Farbe ohne Deckkraft wäre unsichtbar und ginge beim Normalisieren verloren: dann 40 % vorschlagen. */
      const deck = document.getElementById('bf_deck');
      if (deck && wert('bf_deck') === 0) {
        deck.value = '40';
        deck.dispatchEvent(new Event('input', { bubbles: true }));
        return;
      }
      anwenden();
    });
    document.getElementById('bf_reset')?.addEventListener('click', () => {
      /* Mehrere Folien ausgewählt: Filter auf allen zurücksetzen (ein Rückgängig-Schritt). */
      if (ziel.art === 'hg' && hgAuswahlIds()) { hgAufAuswahl({ felder: { bildFilter: null } }); return; }
      bildFilterSetzen(ziel, null);
      renderBildBearbeiten();
    });
    /* 4.9.2: Filter kopieren/einfügen wie Animation kopieren. 4.9.3: im Reiter «Bild» auf alle markierten Bilder, im Reiter
       «Hintergrund» aufs Hintergrundbild. Ein Speichern = ein Rückgängig-Schritt. */
    document.getElementById('bf_copy')?.addEventListener('click', () => {
      SF.bildFilterClipboard = { f: normBildFilter(lesen()) };
      setSaveStatus(I.propsCopied || 'Kopiert');
      renderBildBearbeiten();
    });
    document.getElementById('bf_paste')?.addEventListener('click', () => {
      const c = SF.bildFilterClipboard;
      if (!c) return;
      const neu = () => (c.f ? JSON.parse(JSON.stringify(c.f)) : null);
      if (ziel.art === 'hg' && hgAuswahlIds()) { hgAufAuswahl({ felder: { bildFilter: neu() } }); return; }
      if (ziel.art === 'hg' || ziel.art === 'video') bildFilterSetzen(ziel, neu());
      else SF.selectedNodes.filter((n) => n && n.getAttr('objType') === 'image').forEach((n) => bildFilterSetzen({ art: 'bild', node: n }, neu()));
      renderBildBearbeiten();
    });
    if (ziel.art === 'bild') wireBildStil(panel, ziel);
    if (ziel.art === 'hg') wireHgAusschnitt(panel);
    if (vid) wireHgAusschnitt(panel, vidZugriff(ziel.node));
    else if (!hgVid) wireNeuSpeichern(panel, ziel);
  }

  /* «Neu speichern» (4.9.3, Urs 29.11.: «so kann man dann das Bild mehrfach wieder verwenden»): rechnet das Bild mit allen
     Einstellungen (Schnellfilter, Schieber, Überlagerung, Bild-Stil samt Rand) im Browser auf eine Leinwand in Originalgrösse
     (SVG gerastert: natürliche Grösse, kleine mindestens 2×, höchstens 4096 px Kante) und lädt es über upload.php (CSRF, Rechte
     wie Hochladen) als NEUE Datei «<alt>-bearbeitet.png|jpg» in die Präsentation. Das Original bleibt. Danach wahlweise
     «Auf der Folie verwenden»: Quelle ersetzen, bildFilter/bildStil zurücksetzen (ein Speichern = ein Rückgängig-Schritt). */
  function bfZielSchluessel(ziel) {
    return ziel.art === 'bild' ? 'bild:' + (ziel.node.id() || ziel.node._id) : 'hg:' + ((SF.slides[SF.currentIndex] || {}).id || SF.currentIndex);
  }

  function neuSpeichernHtml(ziel) {
    if (!SF.canEdit) return '';
    const e = SF.bfNeuErgebnis && SF.bfNeuErgebnis.schluessel === bfZielSchluessel(ziel) ? SF.bfNeuErgebnis : null;
    return '<div class="options-subtitle">' + escapeHtml(I.bf_save_new || 'Neu speichern') + '</div>'
      + '<button type="button" class="hub-btn hub-btn--sm sf-bf-neu" id="bf_neu">' + hubSpriteIcon('files') + '<span>' + escapeHtml(I.bf_save_new || 'Neu speichern') + '</span></button>'
      + '<div class="sf-bf-neu-meldung" id="bf_neu_meldung" role="status" aria-live="polite">'
      + (e ? escapeHtml((I.bf_saved || 'Als neue Datei gespeichert') + ': ' + e.filename)
        + ' <button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="bf_neu_verwenden">' + escapeHtml(I.bf_use || 'Auf der Folie verwenden') + '</button>' : '')
      + '</div>'
      + '<p class="props-video-note">' + escapeHtml(I.bf_save_note || 'Rechnet alle Einstellungen in eine neue Datei; das Original bleibt.') + '</p>';
  }

  function wireNeuSpeichern(panel, ziel) {
    const knopf = document.getElementById('bf_neu');
    const meldung = document.getElementById('bf_neu_meldung');
    if (!knopf || !meldung) return;
    knopf.addEventListener('click', async () => {
      knopf.disabled = true;
      meldung.textContent = I.bf_saving || 'Wird gespeichert …';
      try {
        const json = await bildNeuRechnenUndHochladen(ziel);
        SF.bfNeuErgebnis = { schluessel: bfZielSchluessel(ziel), url: json.url, filename: json.filename };
        if (typeof SF.refreshMediaLibrary === 'function') SF.refreshMediaLibrary();   // neue Datei in der Übersicht
        renderBildBearbeiten();
      } catch (e) {
        meldung.textContent = e && e.name === 'SecurityError' ? (I.bf_tainted || 'Das Bild kommt von einer fremden Adresse; der Browser erlaubt das Neu-Speichern nicht.')
          : ((e && e.message) || I.bf_save_failed || 'Neu speichern fehlgeschlagen.');
        knopf.disabled = false;
      }
    });
    document.getElementById('bf_neu_verwenden')?.addEventListener('click', () => {
      const e = SF.bfNeuErgebnis;
      if (!e) return;
      if (ziel.art === 'bild') {
        const n = ziel.node;
        n.setAttr('bildFilter', undefined);
        n.setAttr('bildStil', undefined);
        n.setAttr('mediaRef', undefined);
        n.setAttr('iconId', undefined);
        n.setAttr('iconColor', undefined);
        n.setAttr('src', e.url);
        BS_EBENE.delete(n);
        loadImageAsync(n, e.url);
      } else {
        const altSp = hgSpiegel(SF.currentBackground);   // 4.20.0: Spiegeln ist nicht eingerechnet, bleibt als Feld
        SF.currentBackground = { type: 'image', value: e.url };
        if (altSp && altSp.h) SF.currentBackground.spiegelH = true;
        if (altSp && altSp.v) SF.currentBackground.spiegelV = true;
        applyBackgroundVisual(SF.currentBackground);
        populateBackgroundControls(SF.currentBackground);
        updateCurrentTabSwatch();
      }
      SF.bfNeuErgebnis = null;
      scheduleSave();
      renderBildBearbeiten();
    });
  }

  function bfBildLaden(src) {
    return new Promise((ok, fehler) => {
      const img = new Image();
      img.decoding = 'async';
      img.onload = () => ok(img);
      img.onerror = () => fehler(new Error(I.bf_save_failed || 'Neu speichern fehlgeschlagen.'));
      img.src = src;
    });
  }

  async function bildNeuRechnenUndHochladen(ziel) {
    if (!bfCtxFilter()) throw new Error(I.bf_save_failed || 'Neu speichern fehlgeschlagen.');
    const q = bfQuelle(ziel);
    const f = bfZielFilter(ziel);
    const st = ziel.art === 'bild' ? normBildStil(ziel.node.getAttr('bildStil')) : null;
    const img = (ziel.art === 'bild' && BF_ORIG.get(ziel.node)) || await bfBildLaden(q.src);
    const roh = ziel.art === 'bild' ? (ziel.node.getAttr('src') || '') : q.src;
    const svg = /\.svg($|[?#&])/i.test(String(roh)) || /image\/svg/i.test(String(roh));
    let nw = img.naturalWidth || img.width;
    let nh = img.naturalHeight || img.height;
    /* Folienmasse des Ziels: Bild = Rahmen; Hintergrund = «cover» über die Folie. Hintergrund mit Ausschnitt: nur der
       gewählte Ausschnitt in Folienform (Quellrechteck nach SlideRenderer::ausschnittOf: W/s × H/s ab (w − W/s)·x/100). */
    let fw, fh;
    let quelle = null;
    if (ziel.art === 'bild') {
      fw = Math.max(1, ziel.node.width() * Math.abs(ziel.node.scaleX() || 1));
      fh = Math.max(1, ziel.node.height() * Math.abs(ziel.node.scaleY() || 1));
    } else {
      const sw = (SF.meta && SF.meta.width) || 1920, sh = (SF.meta && SF.meta.height) || 1080;
      const ha = hgAusschnitt(SF.currentBackground);
      if (ha && nw && nh) {
        const g = ausschnittMasse(nw, nh, ha);
        const cw = Math.min(nw, sw / g.s), ch = Math.min(nh, sh / g.s);
        quelle = [(nw - cw) * ha.x / 100, (nh - ch) * ha.y / 100, cw, ch];
        fw = sw; fh = sh;
      } else {
        const cov = (nw && nh) ? Math.max(sw / nw, sh / nh) : 1;
        fw = (nw || sw) * cov; fh = (nh || sh) * cov;
      }
    }
    if (!nw || !nh) { nw = Math.round(fw); nh = Math.round(fh); }   // SVG ohne Eigenmasse: Grösse auf der Folie
    const bw = quelle ? quelle[2] : nw, bh = quelle ? quelle[3] : nh;
    /* SVG: mindestens 2× und mindestens so gross wie auf der Folie (kleine Icons sonst unscharf). */
    let mass = 1;
    if (svg) mass = Math.max(2, fw / bw, fh / bh);
    mass = Math.min(mass, 4096 / Math.max(bw, bh));
    const w = Math.max(1, Math.round(bw * mass)), h = Math.max(1, Math.round(bh * mass));
    const kx = w / fw, ky = h / fh, kb = Math.sqrt(kx * ky);
    const a = document.createElement('canvas');
    a.width = w; a.height = h;
    const ca = a.getContext('2d');
    if (f) ca.filter = bildFilterCss(f, (Math.round(f.unschaerfe * kb * 100) / 100) + 'px');
    if (quelle) ca.drawImage(img, quelle[0], quelle[1], quelle[2], quelle[3], 0, 0, w, h);
    else ca.drawImage(img, 0, 0, w, h);
    ca.filter = 'none';
    const ue = f ? bfUeber(f) : null;
    if (ue) {
      ca.globalCompositeOperation = 'source-atop';   // 4.9.4: nur auf den Bildpixeln, Transparenz bleibt
      ca.fillStyle = ue;
      ca.fillRect(0, 0, w, h);
      ca.globalCompositeOperation = 'source-over';
    }
    let aus = a;
    if (st) {
      const px = Math.ceil(bsRand(st) * kx), py = Math.ceil(bsRand(st) * ky);
      const scale = Math.min(1, 4096 / Math.max(w + 2 * px, h + 2 * py));
      const b = document.createElement('canvas');
      b.width = Math.round((w + 2 * px) * scale); b.height = Math.round((h + 2 * py) * scale);
      const cb = b.getContext('2d');
      cb.filter = bildStilCss(st, kx * scale, ky * scale, kb * scale);
      cb.drawImage(a, px * scale, py * scale, w * scale, h * scale);
      cb.filter = 'none';
      aus = b;
    }
    /* Transparenz prüfen (verkleinert); wirft SecurityError, wenn die Leinwand durch ein fremdes Bild «tainted» ist. */
    const t = document.createElement('canvas');
    t.width = Math.min(256, aus.width); t.height = Math.min(256, aus.height);
    const ct = t.getContext('2d');
    ct.drawImage(aus, 0, 0, t.width, t.height);
    const d = ct.getImageData(0, 0, t.width, t.height).data;
    let durchsichtig = false;
    for (let i = 3; i < d.length; i += 4) { if (d[i] < 255) { durchsichtig = true; break; } }
    /* 4.9.4: JPEG nur, wenn die Quelle selbst JPEG ist (hat keinen Alphakanal). PNG/WebP/GIF bleiben PNG, auch wenn die
       verkleinerte Probe zufällig keine durchsichtigen Pixel trifft — sonst würde Transparenz beim Speichern gefüllt. */
    const jpegQuelle = /\.jpe?g($|[?#&])/i.test(String(q.name || roh)) || /image\/jpe?g/i.test(String(roh));
    const png = !!st || svg || durchsichtig || !jpegQuelle;
    const blob = await new Promise((ok, fehler) => {
      try { aus.toBlob((bl) => (bl ? ok(bl) : fehler(new Error(I.bf_save_failed || 'Neu speichern fehlgeschlagen.'))), png ? 'image/png' : 'image/jpeg', 0.9); } catch (e) { fehler(e); }
    });
    const name = (q.name || 'bild').replace(/\.[a-z0-9]+$/i, '') + '-bearbeitet.' + (png ? 'png' : 'jpg');
    const fd = new FormData();
    fd.append('id', SF.id);
    fd.append('kind', 'image');
    fd.append('csrf_token', SF.csrfToken);
    fd.append('name', name);
    fd.append('file', blob, name);
    const res = await fetch('upload.php', { method: 'POST', body: fd });
    const json = await res.json().catch(() => ({ ok: false }));
    if (!json.ok) throw new Error(json.error || I.bf_save_failed || 'Neu speichern fehlgeschlagen.');
    return json;
  }

  /** Abschnitt Bild-Stil (4.9.3) unter den Filtern: Kacheln wie Format › Effekte, darunter die Felder der gewählten Art. */
  function bildStilHtml(node, aus) {
    const st = normBildStil(node.getAttr('bildStil'));
    const art = st ? st.art : 'keiner';
    let html = '<div class="options-subtitle" id="bs_titel">' + escapeHtml(I.bs_title || 'Bild-Stil') + '</div>'
      + '<div class="sf-ts-grid sf-bs-grid" id="bs_art" role="radiogroup" aria-labelledby="bs_titel">'
      + BS_ART_LISTE.map((a) => bsKachelHtml(a, a === art, aus)).join('') + '</div>';
    if (st) {
      Object.keys(BS_ARTEN[art]).forEach((k) => {
        const label = I['bs_f_' + k] || k;
        if (typeof BS_ARTEN[art][k] === 'string') {
          html += '<div class="sf-bf-feld"><label for="bs_' + k + '">' + escapeHtml(label) + '</label><input type="color" id="bs_' + k + '" value="' + escapeHtml(st[k]) + '"' + aus + '></div>';   // HubColorPicker via sf-color.js
        } else {
          const b = BS_BEREICH[k];
          html += '<div class="sf-arrow-sliders">' + bfRegler('bs_' + k, label, b[0], b[1], st[k], BS_EINHEIT[k] || '') + '</div>';
        }
      });
    }
    html += '<p class="props-video-note">' + escapeHtml(I.bs_note || 'Wirkt um die Form: SVG und PNG mit Transparenz; bei JPG ums Rechteck.') + '</p>';
    if (SF.canEdit) {
      html += propsTransferRowHtml('bs_copy', 'bs_paste', I.bs_copy || 'Stil kopieren', I.bs_paste || 'Stil einfügen', !!SF.bildStilClipboard, ['files', 'inbox']);
    }
    return html;
  }

  function wireBildStil(panel, ziel) {
    const node = ziel.node;
    bfOptionsGruppe(document.getElementById('bs_art'), 'data-bs-art', (art, perTaste) => {
      const alt = normBildStil(node.getAttr('bildStil'));
      bildStilSetzen([node], art === 'keiner' ? null : (alt && alt.art === art ? alt : { art: art }));
      renderBildBearbeiten();
      if (perTaste) document.querySelector('#bs_art [data-bs-art].active')?.focus();
    });
    const st = normBildStil(node.getAttr('bildStil'));
    if (st) {
      Object.keys(BS_ARTEN[st.art]).forEach((k) => {
        document.getElementById('bs_' + k)?.addEventListener('input', (e) => {
          const neu = Object.assign({}, normBildStil(node.getAttr('bildStil')));
          neu[k] = e.target.value;
          bildStilSetzen([node], neu);
          bfVorschauAktualisieren(panel, ziel);
        });
      });
    }
    /* Eigene Ablage für den Bild-Stil; Einfügen auf alle markierten Bilder. */
    document.getElementById('bs_copy')?.addEventListener('click', () => {
      SF.bildStilClipboard = { s: normBildStil(node.getAttr('bildStil')) };
      setSaveStatus(I.propsCopied || 'Kopiert');
      renderBildBearbeiten();
    });
    document.getElementById('bs_paste')?.addEventListener('click', () => {
      const c = SF.bildStilClipboard;
      if (!c) return;
      bildStilSetzen(SF.selectedNodes.filter((n) => n && n.getAttr('objType') === 'image'), c.s);
      renderBildBearbeiten();
    });
  }

  /** Bild-Stil setzen (live), über die normale Speicherkette sichern (Rückgängig über pushHistory beim Speichern). */
  function bildStilSetzen(nodes, s) {
    (nodes || []).forEach((n) => {
      const norm = normBildStil(s ? JSON.parse(JSON.stringify(s)) : null);
      n.setAttr('bildStil', norm || undefined);
      bildFilterPlanen(n);
    });
    scheduleSave();
  }

  /** Filter setzen (live auf der Bühne) und über die normale Speicherkette sichern; Rückgängig über pushHistory beim Speichern. */
  function bildFilterSetzen(ziel, f) {
    const norm = normBildFilter(f);
    if (ziel.art === 'video') {
      ziel.node.setAttr('bildFilter', norm || undefined);
      if (ziel.node.getLayer()) ziel.node.getLayer().batchDraw();
    } else if (ziel.art === 'bild') {
      if (norm) ziel.node.setAttr('bildFilter', norm);
      else ziel.node.setAttr('bildFilter', undefined);
      bildFilterPlanen(ziel.node);
    } else {
      /* Neues Objekt statt Änderung am alten: der Verlauf hält den alten Hintergrund als Verweis. */
      const bg = Object.assign({}, SF.currentBackground);
      if (norm) bg.bildFilter = norm;
      else delete bg.bildFilter;
      SF.currentBackground = bg;
      hgBuehneAktualisieren(bg);
    }
    scheduleSave();
  }

  /** Hintergrund auf der Bühne nach einer Einstellung nachführen, ohne das Panel neu zu bauen (Schieber behält den Fokus):
      Video (4.18.1) und Bild mit Ebenen direkt, sonst neu zeichnen. */
  function hgBuehneAktualisieren(bg) {
    const bgLayer = document.getElementById('stageBgLayer');
    SF.bfHgSetzen = true;
    try {
      if (bgLayer && bg.type === 'video' && bg.value) bgVideoEbenen(bgLayer, bg);
      else if (bgLayer && bg.type === 'image' && bgLayer.querySelector('.stage-bg-bild')) bgFilterEbenen(bgLayer, bg);
      else applyBackgroundVisual(bg);
    } finally {
      SF.bfHgSetzen = false;
    }
  }

  /* ---------- Ausschnitt des Hintergrunds (Urs 29.11.) ----------
     Bedienung: Rahmen in Folienform in der Vorschau (Medien › Hintergrund) ziehen, Schieber «Zoom», «Mitte»; auf der Bühne
     Doppelklick auf eine leere Stelle oder «Auf der Folie verschieben»: Ziehen verschiebt, Mausrad zoomt, Pfeile 1 % (Umschalt 10 %),
     Esc/Enter/«Fertig» beendet. Formel: SlideRenderer::ausschnittOf. */
  const HA_VORGABE = { x: 50, y: 50, zoom: 100 };

  function hgAusschnittJetzt() {
    return hgAusschnitt(SF.currentBackground) || Object.assign({}, HA_VORGABE);
  }

  /** Zugriff auf einen Ausschnitt (4.18.0): Hintergrund der Folie oder Video-Objekt (Rahmen = Objektrahmen statt Folie). */
  function hgZugriff() {
    return { art: 'hg', jetzt: hgAusschnittJetzt, setzen: hgAusschnittSetzen, rahmen: null, panel: 'propsMediaBgPanel' };
  }

  function vidZugriff(node) {
    return {
      art: 'video', node: node, rahmen: vidRahmen(node), panel: 'propsMediaEditPanel',
      jetzt: () => normAusschnitt(node.getAttr('ausschnitt')) || Object.assign({}, HA_VORGABE),
      setzen: (a) => vidAusschnittSetzen(node, a),
    };
  }

  /** Ausschnitt eines Video-Objekts setzen (live auf der Bühne), über die normale Speicherkette sichern. */
  function vidAusschnittSetzen(node, a) {
    const norm = normAusschnitt(a);
    if (JSON.stringify(norm) === JSON.stringify(normAusschnitt(node.getAttr('ausschnitt')))) { hgRahmenAktualisieren(vidZugriff(node)); return; }
    node.setAttr('ausschnitt', norm || undefined);
    if (node.getLayer()) node.getLayer().batchDraw();
    scheduleSave();
    hgRahmenAktualisieren(vidZugriff(node));
  }

  function hgAusschnittHtml(aus, zg) {
    if (zg && zg.art === 'video') {
      const va = zg.jetzt();
      return '<div class="options-subtitle">' + escapeHtml(I.ha_title || 'Ausschnitt') + '</div>'
        + '<div class="sf-arrow-sliders">' + bfRegler('ha_zoom', I.ha_zoom || 'Zoom', 100, 400, va.zoom, '%') + '</div>'
        + '<div class="props-transfer-row sf-ha-knoepfe">'
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="ha_mitte"' + aus + '>' + escapeHtml(I.ha_center || 'Mitte') + '</button>'
        + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="ha_buehne"' + aus + '>' + escapeHtml(I.ha_on_stage || 'Auf der Folie verschieben') + '</button>'
        + '</div>';
    }
    const a = hgAusschnittJetzt();
    const mehrere = SF.canEdit && hgAuswahlIds();
    return '<div class="options-subtitle">' + escapeHtml(I.ha_title || 'Ausschnitt') + '</div>'
      + '<div class="sf-arrow-sliders">' + bfRegler('ha_zoom', I.ha_zoom || 'Zoom', 100, 400, a.zoom, '%') + '</div>'
      + '<div class="props-transfer-row sf-ha-knoepfe">'
      + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="ha_mitte"' + aus + '>' + escapeHtml(I.ha_center || 'Mitte') + '</button>'
      + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="ha_buehne"' + aus + '>' + escapeHtml(I.ha_on_stage || 'Auf der Folie verschieben') + '</button>'
      + '</div>'
      + (mehrere ? '<button type="button" class="hub-btn hub-btn--sm sf-ha-alle" id="ha_alle">'
        + escapeHtml(I.ha_apply_selected || 'Auf alle ausgewählten Folien anwenden') + '</button>' : '')
      + (SF.canEdit ? propsTransferRowHtml('ha_copy', 'ha_paste', I.ha_copy || 'Position kopieren', I.ha_paste || 'Position einfügen', !!SF.hgAusschnittClipboard, ['files', 'inbox']) : '')
      + '<p class="props-video-note">' + escapeHtml(I.ha_note || 'Rahmen in der Vorschau ziehen. Doppelklick auf eine leere Stelle der Folie verschiebt direkt auf der Folie.') + '</p>';
  }

  /** Lage des Bilds in der Vorschau (contain) und des Rahmens, in Pixeln der Vorschau. */
  function hgRahmenGeometrie(img, a, rahmen) {
    const nw = img.naturalWidth || img.videoWidth, nh = img.naturalHeight || img.videoHeight;
    if (!nw || !nh || !img.clientWidth || !img.clientHeight) return null;
    const k = Math.min(img.clientWidth / nw, img.clientHeight / nh);
    const bw = nw * k, bh = nh * k;
    const g = ausschnittMasse(nw, nh, a, rahmen);
    const fw = Math.min(bw, g.W / g.s * k), fh = Math.min(bh, g.H / g.s * k);
    return {
      ox: img.offsetLeft + (img.clientWidth - bw) / 2, oy: img.offsetTop + (img.clientHeight - bh) / 2,
      bw: bw, bh: bh, fw: fw, fh: fh,
    };
  }

  function hgRahmenAktualisieren(zg) {
    zg = zg || hgZugriff();
    const r = document.querySelector('#' + zg.panel + ' .sf-ha-rahmen');
    if (!r) return;
    const img = r.parentElement.querySelector('.sf-bf-vs-bild');
    const a = zg.jetzt();
    const geo = img ? hgRahmenGeometrie(img, a, zg.rahmen) : null;
    if (!geo) { r.hidden = true; return; }
    r.hidden = false;
    r.style.left = (geo.ox + (geo.bw - geo.fw) * a.x / 100) + 'px';
    r.style.top = (geo.oy + (geo.bh - geo.fh) * a.y / 100) + 'px';
    r.style.width = geo.fw + 'px';
    r.style.height = geo.fh + 'px';
    r.title = 'x ' + a.x + ' % · y ' + a.y + ' % · ' + (I.ha_zoom || 'Zoom') + ' ' + a.zoom + ' %';
    const z = document.getElementById('ha_zoom');
    if (z && document.activeElement !== z && parseInt(z.value, 10) !== a.zoom) {
      z.value = String(a.zoom);
      z.dispatchEvent(new Event('input', { bubbles: true }));   // Anzeige des Schiebers; hgAusschnittSetzen bleibt ohne Änderung
    }
  }

  function wireHgAusschnitt(panel, zg) {
    zg = zg || hgZugriff();
    const r = panel.querySelector('.sf-ha-rahmen');
    const huelle = r ? r.parentElement : null;
    const img = huelle ? huelle.querySelector('.sf-bf-vs-bild') : null;
    if (huelle && img) {
      let zug = null;
      huelle.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        const a = zg.jetzt();
        const geo = hgRahmenGeometrie(img, a, zg.rahmen);
        if (!geo) return;
        e.preventDefault();
        const box = huelle.getBoundingClientRect();
        let x = a.x, y = a.y;
        if (e.target !== r) {
          /* Klick neben den Rahmen: Rahmen dorthin mitten, dann weiterziehen. */
          const px = e.clientX - box.left - geo.ox - geo.fw / 2, py = e.clientY - box.top - geo.oy - geo.fh / 2;
          if (geo.bw - geo.fw > 0.5) x = px / (geo.bw - geo.fw) * 100;
          if (geo.bh - geo.fh > 0.5) y = py / (geo.bh - geo.fh) * 100;
          zg.setzen({ x: x, y: y, zoom: a.zoom });
          x = Math.max(0, Math.min(100, x)); y = Math.max(0, Math.min(100, y));
        }
        zug = { id: e.pointerId, cx: e.clientX, cy: e.clientY, x: x, y: y, zoom: a.zoom, geo: geo };
        try { huelle.setPointerCapture(e.pointerId); } catch (err) { /* ohne Capture weiter */ }
        r.focus({ preventScroll: true });
      });
      huelle.addEventListener('pointermove', (e) => {
        if (!zug || e.pointerId !== zug.id) return;
        const g = zug.geo;
        const x = g.bw - g.fw > 0.5 ? zug.x + (e.clientX - zug.cx) / (g.bw - g.fw) * 100 : zug.x;
        const y = g.bh - g.fh > 0.5 ? zug.y + (e.clientY - zug.cy) / (g.bh - g.fh) * 100 : zug.y;
        zg.setzen({ x: x, y: y, zoom: zug.zoom });
      });
      const ende = (e) => { if (zug && e.pointerId === zug.id) zug = null; };
      huelle.addEventListener('pointerup', ende);
      huelle.addEventListener('pointercancel', ende);
      r.addEventListener('keydown', (e) => {
        const d = e.shiftKey ? 10 : 1;
        const a = zg.jetzt();
        if (e.key === 'ArrowLeft') a.x -= d;
        else if (e.key === 'ArrowRight') a.x += d;
        else if (e.key === 'ArrowUp') a.y -= d;
        else if (e.key === 'ArrowDown') a.y += d;
        else return;
        e.preventDefault();
        zg.setzen(a);
      });
      if (window.ResizeObserver) new ResizeObserver(() => hgRahmenAktualisieren(zg)).observe(img);
    }
    document.getElementById('ha_zoom')?.addEventListener('input', (e) => {
      const a = zg.jetzt();
      a.zoom = parseInt(e.target.value, 10) || 100;
      zg.setzen(a);
    });
    document.getElementById('ha_mitte')?.addEventListener('click', () => {
      const a = zg.jetzt();
      zg.setzen({ x: 50, y: 50, zoom: a.zoom });
    });
    document.getElementById('ha_buehne')?.addEventListener('click', () => hgModusStarten(zg));
    document.getElementById('ha_alle')?.addEventListener('click', () => {
      const bg = SF.currentBackground || {};
      hgAufAuswahl({ felder: { bildFilter: normBildFilter(bg.bildFilter), ausschnitt: hgAusschnitt(bg) } });
    });
    /* 4.14.1 (Urs 29.11.): Position (Ausschnitt x/y/Zoom) kopieren und auf einer anderen Folie einfügen, wie Filter kopieren.
       Mehrere Folien ausgewählt: auf alle (ein Rückgängig-Schritt); sonst auf den Hintergrund der aktuellen Folie. */
    document.getElementById('ha_copy')?.addEventListener('click', () => {
      SF.hgAusschnittClipboard = { a: Object.assign({}, zg.jetzt()) };
      setSaveStatus(I.propsCopied || 'Kopiert');
      renderBildBearbeiten();
    });
    document.getElementById('ha_paste')?.addEventListener('click', () => {
      const c = SF.hgAusschnittClipboard;
      if (!c) return;
      if (hgAuswahlIds()) { hgAufAuswahl({ felder: { ausschnitt: normAusschnitt(c.a) } }); return; }
      zg.setzen(Object.assign({}, c.a));
    });
  }

  /** Ausschnitt setzen (live auf der Bühne), über die normale Speicherkette sichern (Rückgängig über pushHistory beim Speichern). */
  function hgAusschnittSetzen(a) {
    const bg = Object.assign({}, SF.currentBackground);
    if (bg.type !== 'image' && bg.type !== 'video') return;
    const norm = normAusschnitt(a);
    const alt = hgAusschnitt(SF.currentBackground);
    if (JSON.stringify(norm) === JSON.stringify(alt)) { hgRahmenAktualisieren(); return; }
    if (norm) bg.ausschnitt = norm;
    else delete bg.ausschnitt;
    SF.currentBackground = bg;
    hgBuehneAktualisieren(bg);   // Panel nicht neu bauen (Fokus und Zug im Rahmen bleiben)
    scheduleSave();
    hgRahmenAktualisieren();
  }

  /** Eigenmasse des Hintergrunds (Bild: geladen, Video: Metadaten der Bühne); null, wenn unbekannt. */
  function hgMasse(bg) {
    if (!bg || !bg.value) return Promise.resolve(null);
    const c = SF.hgMasseCache;
    if (c && c.src === bg.value) return Promise.resolve(c);
    const merken = (w, h) => (w && h ? (SF.hgMasseCache = { src: bg.value, w: w, h: h }) : null);
    if (bg.type === 'video') {
      const v = document.querySelector('#stageBgLayer video');
      if (!v) return Promise.resolve(null);
      if (v.videoWidth) return Promise.resolve(merken(v.videoWidth, v.videoHeight));
      return new Promise((ok) => v.addEventListener('loadedmetadata', () => ok(merken(v.videoWidth, v.videoHeight)), { once: true }));
    }
    return bfBildLaden(bg.value).then((img) => merken(img.naturalWidth, img.naturalHeight)).catch(() => null);
  }

  const haModus = { flaeche: null, leiste: null, zug: null, masse: null, zg: null };

  /** Eigenmasse eines Videos aus den Metadaten (Nachtrag B2, Video ohne Standbild); null bei Fehler oder nach 15 s. */
  function vidMetaMasse(src) {
    if (!src) return Promise.resolve(null);
    return new Promise((ok) => {
      const v = document.createElement('video');
      let fertig = false;
      const ende = (m) => { if (fertig) return; fertig = true; clearTimeout(uhr); try { v.removeAttribute('src'); v.load(); } catch (e) { /* egal */ } ok(m); };
      const uhr = setTimeout(() => ende(null), 15000);
      v.muted = true; v.preload = 'metadata';
      v.addEventListener('loadedmetadata', () => ende(v.videoWidth && v.videoHeight ? { w: v.videoWidth, h: v.videoHeight } : null), { once: true });
      v.addEventListener('error', () => ende(null), { once: true });
      v.src = src;
    });
  }

  /** zg (4.18.0): Ausschnitt-Zugriff (hgZugriff/vidZugriff); ohne = Hintergrund der Folie. */
  async function hgModusStarten(zg) {
    if (!SF.canEdit || haModus.flaeche || play.el || SF.editorViewMode === 'grid') return;
    zg = (zg && zg.jetzt) ? zg : hgZugriff();
    const bg = SF.currentBackground;
    if (zg.art === 'hg' && (!bg || (bg.type !== 'image' && bg.type !== 'video') || !bg.value)) return;
    const vidMasse = zg.art === 'video' ? (VID_BILD.get(zg.node) || {}).img : null;
    const wrap = document.getElementById('stageWrap');
    const host = document.getElementById('canvasArea');
    if (!wrap || !host) return;
    if (zg.art === 'hg') deselect();
    haModus.zg = zg;
    const flaeche = document.createElement('div');
    flaeche.className = 'sf-ha-flaeche';
    flaeche.tabIndex = 0;
    flaeche.setAttribute('role', 'application');
    flaeche.setAttribute('aria-label', zg.art === 'video'
      ? (I.vid_stage_aria || 'Video-Ausschnitt verschieben: ziehen oder Pfeiltasten, Mausrad zoomt, Esc oder Enter beendet')
      : (I.ha_stage_aria || 'Hintergrund verschieben: ziehen oder Pfeiltasten, Mausrad zoomt, Esc oder Enter beendet'));
    const leiste = document.createElement('div');
    leiste.className = 'sf-ha-leiste';
    leiste.innerHTML = '<span class="sf-ha-leiste-text">' + escapeHtml(I.ha_stage_hint || 'Ziehen verschiebt, Mausrad zoomt') + '</span>'
      + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" data-ha="mitte">' + escapeHtml(I.ha_center || 'Mitte') + '</button>'
      + '<button type="button" class="hub-btn hub-btn--primary hub-btn--sm" data-ha="fertig">' + escapeHtml(I.ha_done || 'Fertig') + '</button>';
    wrap.appendChild(flaeche);
    host.appendChild(leiste);
    haModus.flaeche = flaeche;
    haModus.leiste = leiste;
    haModus.masse = null;
    if (vidMasse) haModus.masse = { w: vidMasse.naturalWidth, h: vidMasse.naturalHeight };
    else if (zg.art === 'video') {
      /* Nachtrag B2: ohne Standbild die Masse aus den Metadaten des Videos; scheitert auch das, sichtbar melden und beenden. */
      vidMetaMasse(zg.node.getAttr('src')).then((m) => {
        if (haModus.flaeche !== flaeche) return;
        if (m) { haModus.masse = m; return; }
        setSaveStatus(I.vz_load_failed || 'Video nicht lesbar', true);
        hgModusBeenden();
      });
    } else hgMasse(bg).then((m) => { if (haModus.flaeche === flaeche) haModus.masse = m; });
    leiste.addEventListener('click', (e) => {
      const b = e.target.closest('[data-ha]');
      if (!b) return;
      if (b.dataset.ha === 'fertig') hgModusBeenden();
      else { const a = haModus.zg.jetzt(); haModus.zg.setzen({ x: 50, y: 50, zoom: a.zoom }); flaeche.focus({ preventScroll: true }); }
    });
    flaeche.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      e.preventDefault();
      const a = haModus.zg.jetzt();
      haModus.zug = { id: e.pointerId, cx: e.clientX, cy: e.clientY, a: a };
      try { flaeche.setPointerCapture(e.pointerId); } catch (err) { /* ohne Capture weiter */ }
      flaeche.classList.add('is-ziehen');
      flaeche.focus({ preventScroll: true });
    });
    flaeche.addEventListener('pointermove', (e) => {
      const z = haModus.zug;
      if (!z || e.pointerId !== z.id || !haModus.masse) return;
      /* Bild folgt dem Zeiger: Versatz in Folienpixeln durch den Überstand (gezeigt − Folie) ergibt die Prozent. */
      const zoom = SF.currentZoom || 1;
      const g = ausschnittMasse(haModus.masse.w, haModus.masse.h, z.a, haModus.zg.rahmen);
      const ux = g.dw - g.W, uy = g.dh - g.H;
      haModus.zg.setzen({
        x: ux > 0.5 ? z.a.x - (e.clientX - z.cx) / zoom / ux * 100 : z.a.x,
        y: uy > 0.5 ? z.a.y - (e.clientY - z.cy) / zoom / uy * 100 : z.a.y,
        zoom: z.a.zoom,
      });
    });
    const ende = (e) => {
      if (haModus.zug && e.pointerId === haModus.zug.id) haModus.zug = null;
      flaeche.classList.remove('is-ziehen');
    };
    flaeche.addEventListener('pointerup', ende);
    flaeche.addEventListener('pointercancel', ende);
    flaeche.addEventListener('wheel', (e) => {
      e.preventDefault();
      const a = haModus.zg.jetzt();
      a.zoom += e.deltaY < 0 ? 10 : -10;
      haModus.zg.setzen(a);
    }, { passive: false });
    document.addEventListener('keydown', hgModusTaste, true);
    document.addEventListener('pointerdown', hgModusDraussen, true);
    flaeche.focus({ preventScroll: true });
  }

  /** Tasten im Modus (vor den Editor-Kürzeln): Pfeile verschieben das Bild wie Ziehen, +/− zoomen, Esc/Enter beenden. */
  function hgModusTaste(e) {
    if (!haModus.flaeche) return;
    if (haModus.leiste && haModus.leiste.contains(e.target)) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); hgModusBeenden(); }
      return;   // Eingabe/Leertaste auf den Knöpfen der Leiste
    }
    const d = e.shiftKey ? 10 : 1;
    const a = haModus.zg.jetzt();
    if (e.key === 'Escape' || e.key === 'Enter') { hgModusBeenden(); }
    else if (e.key === 'ArrowLeft') { a.x += d; haModus.zg.setzen(a); }
    else if (e.key === 'ArrowRight') { a.x -= d; haModus.zg.setzen(a); }
    else if (e.key === 'ArrowUp') { a.y += d; haModus.zg.setzen(a); }
    else if (e.key === 'ArrowDown') { a.y -= d; haModus.zg.setzen(a); }
    else if (e.key === '+' || e.key === '=') { a.zoom += 10; haModus.zg.setzen(a); }
    else if (e.key === '-') { a.zoom -= 10; haModus.zg.setzen(a); }
    else if (e.key === 'Tab') return;
    else if (e.ctrlKey || e.metaKey) return;   // Ctrl+Z, Ctrl+S … bleiben
    else return;
    e.preventDefault();
    e.stopPropagation();
  }

  function hgModusDraussen(e) {
    if (!haModus.flaeche) return;
    if (haModus.flaeche.contains(e.target) || (haModus.leiste && haModus.leiste.contains(e.target))) return;
    hgModusBeenden();
  }

  function hgModusBeenden() {
    if (!haModus.flaeche) return;
    document.removeEventListener('keydown', hgModusTaste, true);
    document.removeEventListener('pointerdown', hgModusDraussen, true);
    haModus.flaeche.remove();
    if (haModus.leiste) haModus.leiste.remove();
    haModus.flaeche = null;
    haModus.leiste = null;
    haModus.zug = null;
    haModus.zg = null;
  }

  /* ---------- Hintergrund auf mehrere Folien (Urs 29.11. «Mehrfachzuweisung ermöglichen») ----------
     Gleiche Auswahl wie Raster/Folienleiste (gridSelectedIndices, shortcutSlideIndices). Nur bei mehr als einer gewählten Folie;
     sonst bleibt alles bei der aktuellen Folie. Ein Rückgängig-Schritt (Folien-Verlauf, nur der Hintergrund wird zurückgesetzt). */
  function hgAuswahlIds() {
    const idx = shortcutSlideIndices();
    if (idx.length < 2) return null;
    const ids = slideIdsAt(idx);
    return ids.length > 1 ? ids : null;
  }

  /** daten: { background } setzt den ganzen Hintergrund (Bild/Video), { felder: { bildFilter?, ausschnitt? } } nur diese Felder
      (null = entfernen). true = auf mehrere Folien angewendet; false = keine Mehrfachauswahl (Aufrufer macht die aktuelle Folie). */
  function hgAufAuswahl(daten) {
    const ids = hgAuswahlIds();
    if (!ids) return false;
    deckUi('apply_background_slides', async () => {
      const vorher = await deckBegin();
      const res = await api('apply_background_slides', Object.assign({ ids: ids }, daten));
      SF.slides = res.slides;
      if (vorher) {
        SF.deckUndo.push({ before: vorher.slides, beforeCurrent: vorher.current, after: cloneSlides(SF.slides), afterCurrent: currentSlideId(), nurHg: ids });
        if (SF.deckUndo.length > DECK_HISTORY_MAX) SF.deckUndo.shift();
        SF.deckRedo = [];
      }
      hgAktuelleFolieNeuZeigen();
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      mitlaufMelden(true);
      if (daten.background && typeof SF.refreshMediaLibrary === 'function') SF.refreshMediaLibrary();   // Verwendung in der Übersicht
      const n = Array.isArray(res.changed) ? res.changed.length : ids.length;
      const text = (I.hg_multi_done || 'Hintergrund auf {n} Folien gesetzt').replace('{n}', String(n));
      setSaveStatus(text);
      if (window.CfStatus) CfStatus.show('ok', text);
    });
    return true;
  }

  /** Hintergrund der offenen Folie aus SF.slides übernehmen, ohne die Folie neu zu laden (die Mehrfachauswahl bleibt). */
  function hgAktuelleFolieNeuZeigen() {
    const slide = SF.slides[SF.currentIndex];
    if (!slide) return;
    SF.currentBackground = slide.background || { type: 'color', value: '#111111' };
    applyBackgroundVisual(SF.currentBackground);
    if (SF.canEdit) populateBackgroundControls(SF.currentBackground);
    updateCurrentTabSwatch();
    resetHistoryForCurrentSlide();
    if (SF.activeSideTab === 'media' && SF.activeMediaSubtab === 'hintergrund') renderBildBearbeiten();
  }

  function setPosSubtab(subId, opts) {
    const buttons = document.querySelectorAll('#propsPosSubtabs [data-pos-subtab]');
    const panels = document.querySelectorAll('#propsSidePanelPosition [data-pos-panel]');
    if (!buttons.length) return;
    const next = subId === 'layers' ? 'layers' : 'layout';
    SF.activePosSubtab = next;
    if (!opts || opts.persist !== false) {
      persistEditorUi({ posSubtab: next });
    }
    buttons.forEach((btn) => {
      const on = btn.dataset.posSubtab === next;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    panels.forEach((panel) => {
      const on = panel.dataset.posPanel === next;
      panel.hidden = !on;
      panel.classList.toggle('is-active', on);
    });
    if (next === 'layers') renderLayersPanel();
  }

  function formatSubtabAvailability(node) {
    const single = !!(node && SF.selectedNodes.length === 1 && !isObjectGroup(node));
    const isText = single && node.getAttr('objType') === 'text';
    return {
      stil: isText,
      templates: isText && !!SF.hasLayoutSet,
      /* Fläche/Kontur/Form — auch bei Text (ggf. deaktiviert), sonst nur dieses Panel */
      format: single,
    };
  }

  function setFormatSubtab(subId, opts) {
    const tabBar = document.getElementById('propsFormatSubtabs');
    const buttons = document.querySelectorAll('#propsFormatSubtabs [data-format-subtab]');
    const panels = document.querySelectorAll('#propsSidePanelFormat [data-format-panel]');
    if (!buttons.length || !panels.length) return;

    const avail = (opts && opts.availability) || formatSubtabAvailability(SF.selectedNode);
    const allowed = ['stil', 'templates', 'format'].filter((id) => avail[id]);
    let next = subId;
    if (!allowed.includes(next)) {
      next = allowed.includes(SF.activeFormatSubtab) ? SF.activeFormatSubtab : (allowed[0] || 'format');
    }
    if (!allowed.includes(next)) next = 'format';

    /* 4.9.4 (Urs 29.11. «Springt immer auf Format … speichere immer den letzten Zustand»): SF.activeFormatSubtab ist die Wahl der
       Person und ändert sich nur per Klick. Vorher überschrieb jeder Neuaufbau (Form/Bild/nichts markiert → nur «Format»
       verfügbar) die Wahl mit 'format', und der nächste persistEditorUi speicherte das. */
    SF.shownFormatSubtab = next;
    if (!opts || opts.persist !== false) {
      SF.activeFormatSubtab = next;
      persistEditorUi({ formatSubtab: next });
    }

    if (tabBar) {
      const showTabs = allowed.length > 1;
      tabBar.hidden = !showTabs;
      buttons.forEach((btn) => {
        const id = btn.dataset.formatSubtab;
        const visible = !!avail[id];
        btn.hidden = !visible;
        const on = visible && id === next;
        btn.classList.toggle('active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    }

    panels.forEach((panel) => {
      const id = panel.dataset.formatPanel;
      const on = id === next;
      panel.hidden = !on;
      panel.classList.toggle('is-active', on);
    });
  }

  function syncFormatSubtabs(node) {
    const avail = formatSubtabAvailability(node);
    let preferred = SF.activeFormatSubtab;
    if (!avail[preferred]) {
      preferred = avail.stil ? 'stil' : (avail.templates ? 'templates' : 'format');
    }
    setFormatSubtab(preferred, { availability: avail, persist: false });
  }

  function initSideTabs() {
    const tabs = document.getElementById('propsSideTabs');
    if (!tabs || tabs.dataset.wired === '1') return;
    tabs.dataset.wired = '1';
    tabs.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-side-tab]');
      if (!btn || btn.id === 'ribbonCustomizeBtn') return;
      e.preventDefault();
      setSideTab(btn.dataset.sideTab);
    });
    document.getElementById('propsPosSubtabs')?.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-pos-subtab]');
      if (!btn) return;
      e.preventDefault();
      setPosSubtab(btn.dataset.posSubtab);
    });
    document.getElementById('propsFormatSubtabs')?.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-format-subtab]');
      if (!btn || btn.hidden) return;
      e.preventDefault();
      setFormatSubtab(btn.dataset.formatSubtab);
    });
    const mediaTabs = document.getElementById('propsMediaSubtabs');
    mediaTabs?.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-media-subtab]');
      if (!btn) return;
      e.preventDefault();
      setMediaSubtab(btn.dataset.mediaSubtab);
    });
    mediaTabs?.addEventListener('keydown', (e) => {
      if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
      e.preventDefault();
      const i = MEDIA_SUBTABS.indexOf(SF.activeMediaSubtab);
      const ziel = e.key === 'Home' ? MEDIA_SUBTABS[0] : (e.key === 'End' ? MEDIA_SUBTABS[MEDIA_SUBTABS.length - 1]
        : MEDIA_SUBTABS[(i + (e.key === 'ArrowLeft' ? MEDIA_SUBTABS.length - 1 : 1)) % MEDIA_SUBTABS.length]);
      setMediaSubtab(ziel);
      mediaTabs.querySelector('[data-media-subtab="' + ziel + '"]')?.focus();
    });
    window.addEventListener('sf-side-tab', (e) => {
      if (e?.detail) setSideTab(String(e.detail));
    });
    setSideTab(SF.activeSideTab || 'templates', { persist: false });
  }

  function initSelectionSidebarPanel() {
    /* Akkordeon entfernt — SoftMaker-Tabs via initSideTabs() */
  }

  function updatePropsSidebarOverflow() {
    const sidebar = document.getElementById('editorRightSidebar');
    const wrap = document.getElementById('propsPanelWrap');
    if (!sidebar || !wrap) return;
    wrap.classList.remove('props-sidebar-overflow');
  }

  function initPropsSidebarLayoutObserver() {
    const sidebar = document.getElementById('editorRightSidebar');
    const wrap = document.getElementById('propsPanelWrap');
    if (!sidebar || !wrap || wrap.dataset.layoutRo === '1') return;
    wrap.dataset.layoutRo = '1';
    if (window.ResizeObserver) {
      new ResizeObserver(() => {
        requestAnimationFrame(() => {
          updatePropsSidebarOverflow();
          updateTemplatesPickerLayout();
        });
      }).observe(sidebar);
    }
    window.addEventListener('resize', updatePropsSidebarOverflow);
  }

  function objectPanelTitle(node) {
    const prefix = I.objectsTitle || 'Objekte';
    if (!node) return prefix;
    return prefix + ' – ' + layerItemLabel(node);
  }

  function wrapObjectPanelContent(title, innerHtml) {
    const isOpen = SF.objectPanelOpen !== false;
    return '<div class="props-object-accordion' + (isOpen ? ' open' : '') + '" id="propsObjectAccordion">' +
      '<button type="button" class="props-layers-header" id="propsObjectToggle">' +
      '<span>' + escapeHtml(title) + '</span>' +
      '<span class="props-accordion-chevron">▾</span></button>' +
      '<div class="props-object-body">' + innerHtml + '</div></div>';
  }

  function bindObjectPanelToggle() {
    document.getElementById('propsObjectToggle')?.addEventListener('click', () => {
      SF.objectPanelOpen = !SF.objectPanelOpen;
      persistEditorUi({ objectOpen: SF.objectPanelOpen });
      document.getElementById('propsObjectAccordion')?.classList.toggle('open', SF.objectPanelOpen);
      syncLayersPropsLayout();
      requestAnimationFrame(updateTemplatesPickerLayout);
    });
  }

  function renderLayersPanel() {
    const panel = document.getElementById('propsLayersPanel');
    if (!panel || !SF.canEdit) return;

    const nodes = getSlideLayerNodes();
    let html = '<div class="props-layers-accordion open" id="propsLayersAccordion">' +
      '<div class="props-layers-body">';

    if (!nodes.length) {
      html += '<div class="props-layers-empty">' + escapeHtml(I.layersEmpty || '') + '</div>';
    } else {
      html += '<p class="props-layers-hint">' + escapeHtml(I.layersHint || '') + '</p>';
      html += '<ul class="props-layers-list">';
      nodes.forEach((node) => {
        const id = node.id();
        const active = SF.selectedNodes.includes(node);
        // 4.11.1 (Urs 29.11.: «auf der ganzen Fläche fassen»): die ganze Zeile ist ziehbar; Eintrag als div[role=button],
        // weil Firefox aus einem <button> heraus kein Ziehen beginnt.
        html += '<li data-layer-id="' + escapeHtml(id) + '" draggable="true">' +
          '<span class="props-layer-drag-handle" title="' + escapeHtml(I.layersDrag || 'Ziehen zum Sortieren') + '" aria-hidden="true">⠿</span>' +
          '<div role="button" tabindex="0" class="props-layer-item' + (active ? ' active' : '') + '" data-layer-id="' + escapeHtml(id) + '">' +
          '<span class="props-layer-icon" aria-hidden="true">' + layerIconHtml(node) + '</span>' +
          '<span class="props-layer-name">' + escapeHtml(layerItemLabel(node)) + '</span>' +
          '</div></li>';
      });
      html += '</ul>';
    }

    html += '</div></div>';
    panel.innerHTML = html;

    panel.querySelectorAll('.props-layer-item').forEach((btn) => {
      btn.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); btn.click(); }
      });
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const node = findNodeById(btn.dataset.layerId);
        if (node) {
          if (e.shiftKey) toggleSelectNode(node);
          else selectNodes([node]);
        }
      });
    });

    bindLayersListDrag(panel.querySelector('.props-layers-list'));
    syncLayersPropsLayout();
  }

  function renderTemplatesPanel() {
    const panel = document.getElementById('propsTemplatesPanel');
    if (!panel) return;

    const setId = SF.meta.layout_set_id;
    if (!setId || SF.layoutSetMode || SF.templateMode || !SF.canEdit) {
      panel.hidden = false;
      panel.innerHTML = '<div class="props-templates-accordion open"><div class="props-templates-body">' +
        '<p class="props-video-note props-templates-hint">' + escapeHtml(I.sideTemplatesEmpty || I.templatePickerHint || '') + '</p>' +
        '</div></div>';
      syncLayersPropsLayout();
      return;
    }

    panel.hidden = false;
    let html = '<div class="props-templates-accordion open" id="propsTemplatesAccordion">' +
      '<div class="props-templates-body">' +
      '<p class="props-video-note props-templates-hint">' + escapeHtml(I.templatePickerHint || '') + '</p>' +
      '<div class="props-templates-scroll"><div class="editor-layout-picker" id="templatePickerList" role="listbox">' +
      '<p class="props-video-note">' + escapeHtml(SF.i18n.loading) + '</p>' +
      '</div></div></div></div>';
    panel.innerHTML = html;
    loadTemplatePickerPanel();
    syncLayersPropsLayout();
    requestAnimationFrame(updateTemplatesPickerLayout);
  }

  function selectNodes(nodes) {
    restoreDeepCovers();
    /* Rahmen mit Ziehpunkten immer zuoberst (3.12.26, Urs 27.11.: «wenn ich das Objekt vergrössern möchte, verschiebe ich das Objekt»):
       nach Ebenen-Änderungen (Vordergrund, Ebenen-Liste) lag ein Objekt über dem Rahmen und fing die Ziehpunkte ab. */
    if (SF.transformer) SF.transformer.moveToTop();
    const list = (Array.isArray(nodes) ? nodes : [nodes]).filter(Boolean);
    SF.selectedNodes = list;
    SF.selectedNode = list.length === 1 ? list[0] : (list.length ? list[list.length - 1] : null);
    if (SF.transformer) {
      if (!list.length) {
        SF.transformer.nodes([]);
      } else if (list.length === 1) {
        const type = list[0].getAttr('objType');
        SF.transformer.resizeEnabled(true);
        SF.transformer.enabledAnchors(type === 'text'
          ? ['middle-left', 'middle-right']
          : ['top-left', 'top-center', 'top-right', 'middle-left', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right']);
        SF.transformer.nodes([list[0]]);
      } else {
        SF.transformer.enabledAnchors(['top-left', 'top-center', 'top-right', 'middle-left', 'middle-right', 'bottom-left', 'bottom-center', 'bottom-right']);
        SF.transformer.nodes(list);
      }
    }
    SF.layer.draw();
    refreshPropsPanel();
    renderLayersPanel();
    updateSelectionActionButtons();
  }

  function selectNode(node) {
    selectNodes([node]);
  }

  function toggleSelectNode(node) {
    if (!node) return;
    const idx = SF.selectedNodes.indexOf(node);
    if (idx >= 0) {
      const next = SF.selectedNodes.filter((n) => n !== node);
      selectNodes(next);
    } else {
      selectNodes([...SF.selectedNodes, node]);
    }
  }

  function deselect() {
    restoreDeepCovers();
    SF.selectedNodes = [];
    SF.selectedNode = null;
    if (SF.transformer) { SF.transformer.nodes([]); SF.layer.draw(); }
    renderPropsPanel(null);
    renderLayersPanel();
    updateSelectionActionButtons();
    syncRibbonStartTab();
  }

  function updateSelectionActionButtons() {
    const count = SF.selectedNodes.length;
    const hasMultiTopLevel = SF.selectedNodes.filter(isTopLevelNode).length >= 2 && SF.canEdit;
    const canUngroup = count === 1 && isObjectGroup(SF.selectedNodes[0]) && SF.canEdit;
    const hasAny = count >= 1 && SF.canEdit;   // 3.12.17: auch mehrere Objekte
    setRibbonCommandsDisabled('duplicate', !hasAny);
    setRibbonCommandsDisabled('copy', !hasAny);
    setRibbonCommandsDisabled('cut', !hasAny);
    setRibbonCommandsDisabled('group', !hasMultiTopLevel);
    setRibbonCommandsDisabled('ungroup', !canUngroup);
    videoBefehleStand();
    syncRibbonStartTab();
  }

  /** Video-Befehle (4.18.0) bei genau einem markierten Video; 4.18.1 auch ohne Markierung, wenn die Folie ein Hintergrund-Video hat. */
  function videoBefehleStand() {
    const n = SF.selectedNode;
    const anz = (SF.selectedNodes || []).length;
    const ein = SF.canEdit && ((anz === 1 && !!n && n.getAttr('objType') === 'video') || (!anz && hgIstVideo()));
    ['video_ausschnitt', 'video_in', 'video_out'].forEach((k) => setRibbonCommandsDisabled(k, !ein));
    setRibbonCommandsDisabled('bild_aehnlich', !aehnlichZiel());   // 4.19.0: markiertes Bild oder (ohne Markierung) Hintergrundbild
    spiegelStand();   // 4.20.0
  }

  /* ---------- Spiegeln: Befehle (4.20.0) ----------
     Ziele: markierte Bild-/Video-Objekte (auch mehrere; andere markierte Objekte bleiben unberührt), ohne Markierung der
     Hintergrund (Bild/Video). Umschalter: bei mehreren an, sobald eines noch nicht gespiegelt ist. Ein Speichern = ein
     Rückgängig-Schritt; bei mehreren gewählten Folien geht der Hintergrund über hgAufAuswahl (ein Schritt im Folien-Verlauf). */
  const SPIEGEL_SVG = {
    h: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 3v18" stroke-dasharray="2 2"/><path d="M9 6L3 18h6z"/><path d="M15 6l6 12h-6z"/></svg>',
    v: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M3 12h18" stroke-dasharray="2 2"/><path d="M6 9L18 3v6z"/><path d="M6 15l12 6v-6z"/></svg>',
  };

  function spiegelKnoten() {
    return (SF.selectedNodes || []).filter((n) => n && (n.getAttr('objType') === 'image' || n.getAttr('objType') === 'video' || formVerlauf(n)));
  }
  /* 4.28.3 (Urs 30.11.: «Wie spiegle ich das?» – «Ja bauen»): Formen mit Verlauf (Rechteck, Ellipse, Form) spiegeln ihren Verlauf
     (Winkel wie CSS: waagrecht 360 − w, senkrecht 180 − w); kein bleibender Schalter, jeder Klick spiegelt. */
  function formVerlauf(n) {
    return ['rect', 'ellipse', 'shape'].indexOf(n.getAttr('objType')) !== -1 && n.getAttr('fillType') === 'gradient';
  }

  function spiegelZiele() {
    if (!SF.canEdit) return null;
    const knoten = spiegelKnoten();
    if (knoten.length) return { knoten: knoten };
    if (!(SF.selectedNodes || []).length && hgSpiegelbar()) return { hg: true };
    return null;
  }

  function hgSpiegelbar() {
    const bg = SF.currentBackground;
    return !!(bg && (bg.type === 'image' || bg.type === 'video') && bg.value);
  }

  /** Gedrückt-Stand je Achse für die Ziele: true/false. */
  function spiegelAn(ziele, achse) {
    const k = achse === 'v' ? 'spiegelV' : 'spiegelH';
    if (!ziele) return false;
    if (ziele.hg) return !!(SF.currentBackground && SF.currentBackground[k] === true);
    const k2 = ziele.knoten.filter((n) => !formVerlauf(n));
    return k2.length > 0 && k2.every((n) => n.getAttr(k) === true);
  }

  function spiegelUmschalten(achse, ziele) {
    ziele = ziele || spiegelZiele();
    if (!ziele || !SF.canEdit) return false;
    const k = achse === 'v' ? 'spiegelV' : 'spiegelH';
    const an = !spiegelAn(ziele, achse);
    if (ziele.hg) {
      if (!hgSpiegelbar()) return false;
      if (hgAufAuswahl({ felder: { [k]: an } })) return true;
      const bg = Object.assign({}, SF.currentBackground);
      if (an) bg[k] = true;
      else delete bg[k];
      SF.currentBackground = bg;
      hgBuehneAktualisieren(bg);
    } else {
      ziele.knoten.forEach((n) => {
        if (formVerlauf(n)) {
          const w = Number(n.getAttr('gradAngle')) || 0;
          n.setAttr('gradAngle', Math.round((((achse === 'v' ? 180 - w : 360 - w) % 360) + 360) % 360 * 10) / 10);
          applyShapeGradientVisual(n);
          if (n === SF.selectedNode) syncObjectFillModePanels(n, true);   // Winkel im Reiter Format nachziehen
          return;
        }
        n.setAttr(k, an ? true : undefined);
        if (n.getAttr('objType') === 'image') bildFilterPlanen(n);
      });
      if (SF.layer) SF.layer.batchDraw();
    }
    scheduleSave();
    spiegelStand();
    if (SF.activeSideTab === 'media' && (SF.activeMediaSubtab === 'bild' || SF.activeMediaSubtab === 'hintergrund')) renderBildBearbeiten();
    return true;
  }

  /** Menüband: aktiv mit Ziel, aria-pressed nach dem Stand der Ziele. */
  function spiegelStand() {
    const ziele = spiegelZiele();
    ['h', 'v'].forEach((a) => {
      const id = 'spiegeln_' + a;
      setRibbonCommandsDisabled(id, !ziele);
      const on = spiegelAn(ziele, a);
      document.querySelectorAll('#editorRibbon [data-ribbon-command="' + id + '"]').forEach((b) => {
        b.classList.toggle('active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    });
  }

  /** Zwei Umschalter für Medien › Bild bzw. Hintergrund; ziele wie spiegelZiele. */
  function spiegelKnoepfeHtml(ziele) {
    const knopf = (a, label) => {
      const on = spiegelAn(ziele, a);
      return '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm sf-spiegel-knopf' + (on ? ' active' : '') + '" data-sf-spiegel="' + a + '" aria-pressed="'
        + (on ? 'true' : 'false') + '" title="' + escapeHtml(label) + '">' + SPIEGEL_SVG[a] + '<span>' + escapeHtml(label) + '</span></button>';
    };
    return '<div class="props-transfer-row sf-bf-spiegeln">' + knopf('h', I.bf_flip_h || 'Waagrecht spiegeln') + knopf('v', I.bf_flip_v || 'Senkrecht spiegeln') + '</div>';
  }

  function spiegelKnoepfeVerdrahten(panel, ziele) {
    panel.querySelectorAll('[data-sf-spiegel]').forEach((b) => {
      b.addEventListener('click', () => spiegelUmschalten(b.dataset.sfSpiegel, ziele));
    });
  }

  /** «Ausschnitt bearbeiten» (4.18.0): Medien › Bild zeigen und den Ausschnitt direkt auf der Folie verschieben;
      ohne Markierung (4.18.1) Medien › Hintergrund und der Ausschnitt des Hintergrund-Videos. */
  function videoAusschnittBefehl() {
    const node = SF.selectedNode;
    if (!SF.canEdit) return false;
    if (SF.selectedNodes.length === 1 && node && node.getAttr('objType') === 'video') {
      setSideTab('media');
      setMediaSubtab('bild');
      hgModusStarten(vidZugriff(node));
      return true;
    }
    if (SF.selectedNodes.length || !hgIstVideo()) return false;
    setSideTab('media');
    setMediaSubtab('hintergrund');
    hgModusStarten(hgZugriff());
    return true;
  }

  function textTemplatePreviewCss(t, scale) {
    const ratio = scale || 0.22;
    const size = Math.max(11, Math.min(30, Math.round((t.fontSize || 32) * ratio)));
    const parts = [
      'font-family:' + (t.fontFamily || 'Open Sans') + ',sans-serif',
      'font-size:' + size + 'px',
      'font-weight:' + (t.fontWeight === 'bold' ? 'bold' : 'normal'),
      'font-style:' + (t.italic ? 'italic' : 'normal'),
      'color:' + (t.color || '#ffffff'),
    ];
    const deco = [];
    if (t.underline) deco.push('underline');
    if (t.strikethrough) deco.push('line-through');
    if (deco.length) parts.push('text-decoration:' + deco.join(' '));
    if (t.uppercase) parts.push('text-transform:uppercase');
    if (t.smallCaps) parts.push('font-variant:small-caps');
    return parts.join(';');
  }

  function textTemplateMatchesObject(t, obj) {
    const lhT = t.lineHeight != null ? t.lineHeight : 1.2;
    const lhO = obj.lineHeight != null ? obj.lineHeight : 1.2;
    const lsT = t.letterSpacing != null ? t.letterSpacing : 0;
    const lsO = obj.letterSpacing != null ? obj.letterSpacing : 0;
    return (t.fontFamily || 'Open Sans') === (obj.fontFamily || 'Open Sans')
      && (t.fontSize || 32) === (obj.fontSize || 32)
      && (t.color || '#ffffff') === (obj.color || '#ffffff')
      && (t.fontWeight || 'normal') === (obj.fontWeight || 'normal')
      && !!t.italic === !!obj.italic
      && !!t.underline === !!obj.underline
      && !!t.strikethrough === !!obj.strikethrough
      && !!t.uppercase === !!obj.uppercase
      && !!t.smallCaps === !!obj.smallCaps
      && (t.align || 'left') === (obj.align || 'left')
      && Math.abs(lhT - lhO) < 0.001
      && Math.abs(lsT - lsO) < 0.001;
  }

  function matchTextTemplateFromObject(obj) {
    if (!SF.textTemplates || !SF.textTemplates.length) return null;
    return SF.textTemplates.find((t) => textTemplateMatchesObject(t, obj)) || null;
  }

  function applyRibbonTextTemplate(templateId) {
    const node = ribbonStartTextNode();
    const t = SF.textTemplates.find((tt) => tt.id === templateId);
    if (!node || !t) return;
    applyTextTemplateToNode(node, t);
    refreshCanvas();
    scheduleSave();
    closeRibbonTemplateDropdown();
    syncRibbonStartTab();
  }

  function ribbonTemplateVisibleCount() {
    const gallery = document.getElementById('rb_templateGallery');
    if (!gallery) return 1;
    const tileW = 80; /* 76px tile + 4px gap */
    const width = gallery.clientWidth || 0;
    if (width < 8) return 1;
    return Math.max(1, Math.floor(width / tileW));
  }

  function updateRibbonTemplateTrigger(obj) {
    const matched = obj ? matchTextTemplateFromObject(obj) : null;
    const matchedId = matched ? matched.id : '';
    document.querySelectorAll('#rb_templateGallery .ribbon-template-tile').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.templateId === matchedId);
    });
    document.querySelectorAll('#rb_templatePalette .ribbon-template-item').forEach((btn) => {
      btn.classList.toggle('active', btn.dataset.templateId === matchedId);
    });
  }

  function setRibbonTemplateControlsEnabled(enabled) {
    const templateBtn = document.getElementById('rb_templateBtn');
    if (templateBtn) templateBtn.disabled = !enabled;
    document.querySelectorAll('#rb_templateGallery .ribbon-template-tile').forEach((btn) => {
      btn.disabled = !enabled;
    });
    document.querySelectorAll('#rb_templatePalette .ribbon-template-item').forEach((btn) => {
      btn.disabled = !enabled;
    });
  }

  function renderRibbonTemplateGallery(force) {
    const gallery = document.getElementById('rb_templateGallery');
    const panel = document.getElementById('rb_templatePalette');
    if (!gallery || !panel) return;
    const templates = SF.textTemplates || [];
    const visible = templates.length === 0 ? 0 : Math.min(templates.length, ribbonTemplateVisibleCount());
    const key = templates.length + ':' + visible;
    if (!force && gallery.dataset.galleryKey === key && gallery.childElementCount === visible) {
      const node = ribbonStartTextNode();
      setRibbonTemplateControlsEnabled(!!node);
      updateRibbonTemplateTrigger(node ? nodeToObject(node) : null);
      return;
    }
    gallery.dataset.galleryKey = key;
    const sample = I.templateStyleSample || 'AaBbCc';
    const shown = templates.slice(0, visible);

    gallery.innerHTML = shown.map((t) =>
      '<button type="button" class="ribbon-template-tile" role="option" data-template-id="' + escapeHtml(t.id) + '" title="' + escapeHtml(t.name) + '">' +
        '<span class="ribbon-template-tile-preview" style="' + textTemplatePreviewCss(t, 0.22) + '">' + escapeHtml(sample) + '</span>' +
        '<span class="ribbon-template-tile-name">' + escapeHtml(t.name) + '</span>' +
      '</button>'
    ).join('');

    gallery.querySelectorAll('.ribbon-template-tile').forEach((btn) => {
      btn.addEventListener('click', () => applyRibbonTextTemplate(btn.dataset.templateId));
    });

    panel.innerHTML = templates.map((t) =>
      '<button type="button" class="ribbon-template-item" role="menuitem" data-template-id="' + escapeHtml(t.id) + '">' +
        '<span class="ribbon-template-item-preview" style="' + textTemplatePreviewCss(t, 0.2) + '">' + escapeHtml(t.name) + '</span>' +
      '</button>'
    ).join('');
    panel.querySelectorAll('.ribbon-template-item').forEach((btn) => {
      btn.addEventListener('click', () => applyRibbonTextTemplate(btn.dataset.templateId));
    });

    const node = ribbonStartTextNode();
    setRibbonTemplateControlsEnabled(!!node);
    updateRibbonTemplateTrigger(node ? nodeToObject(node) : null);
  }

  function renderRibbonTemplateMenu() {
    renderRibbonTemplateGallery(true);
  }

  function closeRibbonTemplateDropdown() {
    const panel = document.getElementById('rb_templatePalette');
    const btn = document.getElementById('rb_templateBtn');
    if (panel) {
      panel.hidden = true;
      panel.style.left = '';
      panel.style.top = '';
      panel.style.minWidth = '';
    }
    if (btn) btn.setAttribute('aria-expanded', 'false');
  }

  function positionRibbonTemplateDropdown() {
    const panel = document.getElementById('rb_templatePalette');
    const btn = document.getElementById('rb_templateBtn');
    if (!panel || !btn) return;
    const rect = btn.getBoundingClientRect();
    panel.style.left = Math.max(8, Math.min(rect.right - 220, window.innerWidth - 228)) + 'px';
    panel.style.top = (rect.bottom + 4) + 'px';
    panel.style.minWidth = '220px';
  }

  function toggleRibbonTemplateDropdown() {
    const panel = document.getElementById('rb_templatePalette');
    const btn = document.getElementById('rb_templateBtn');
    if (!panel || !btn || btn.disabled) return;
    const willOpen = panel.hidden;
    closeRibbonTemplateDropdown();
    if (willOpen) {
      panel.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      positionRibbonTemplateDropdown();
    }
  }

  function initRibbonTemplateGalleryObserver() {
    const wrap = document.getElementById('rb_templateGalleryWrap');
    const gallery = document.getElementById('rb_templateGallery');
    if (!wrap || wrap.dataset.galleryObs === '1') return;
    wrap.dataset.galleryObs = '1';
    let raf = 0;
    const schedule = () => {
      cancelAnimationFrame(raf);
      raf = requestAnimationFrame(() => renderRibbonTemplateGallery(false));
    };
    if (typeof ResizeObserver !== 'undefined') {
      const ro = new ResizeObserver(schedule);
      ro.observe(wrap);
      if (gallery) ro.observe(gallery);
    }
    window.addEventListener('resize', schedule);
  }

  function stripLineListPrefix(line) {
    return line.replace(/^\s*\d+\.\s+/, '').replace(/^\s*[-*]\s+/, '');
  }

  function detectTextListMode(text) {
    const lines = (text || '').split('\n').filter((l) => l.trim() !== '');
    if (!lines.length) return 'none';
    if (lines.every((l) => /^\s*[-*]\s+/.test(l))) return 'bullet';
    if (lines.every((l) => /^\s*\d+\.\s+/.test(l))) return 'number';
    return 'none';
  }

  function applyTextListMode(node, mode) {
    const lines = node.text().split('\n');
    const cleaned = lines.map((line) => (line.trim() === '' ? line : stripLineListPrefix(line)));
    if (mode === 'bullet') {
      node.text(cleaned.map((line) => (line.trim() === '' ? line : '* ' + line)).join('\n'));
    } else if (mode === 'number') {
      let n = 1;
      node.text(cleaned.map((line) => {
        if (line.trim() === '') return line;
        return (n++) + '. ' + line;
      }).join('\n'));
    } else {
      node.text(cleaned.join('\n'));
    }
    refreshCanvas();
    scheduleSave();
  }

  /* Auszeichnung (z. B. mark) auf den ganzen Text eines Textobjekts; null entfernt sie (3.12.49). */
  function setTextObjectRunValue(node, key, val) {
    const M = window.SfMarkup, R = window.SfRichEdit;
    if (!M || !R || !M.readLines || !R.lineLen) return false;
    const lines = M.readLines(M.toHtml(String(node.text() || '')), { base: { color: node.fill(), size: node.fontSize() } });
    if (!lines.length) return false;
    const a = { l: 0, ch: 0 };
    const b = { l: lines.length - 1, ch: R.lineLen(lines[lines.length - 1]) };
    if (R.isEmptyRange(lines, a, b)) return false;
    node.text(M.linesToMarkup(R.setValue(lines, a, b, key, val, false)));
    refreshCanvas();
    scheduleSave();
    refreshPropsPanel();
    return true;
  }

  function ribbonStartTextNode() {
    if (SF.selectedNodes.length !== 1 || !SF.selectedNode) return null;
    const type = SF.selectedNode.getAttr('objType');
    return type === 'text' ? SF.selectedNode : null;
  }

  function setRibbonStartEnabled(enabled) {
    const ids = ['rb_bold', 'rb_italic', 'rb_underline', 'rb_strikethrough', 'rb_uppercase', 'rb_smallcaps',
      'rb_font', 'rb_fontsize', 'rb_lineheight', 'rb_letterspacing', 'rb_color', 'rb_color_apply', 'rb_mark', 'rb_mark_apply', 'rb_mark_clear', 'rb_opacity',
      'rb_bullet', 'rb_number', 'rb_align_left', 'rb_align_center', 'rb_align_right'];
    ids.forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = !enabled;
    });
    setRibbonTemplateControlsEnabled(enabled);
    if (!enabled) {
      closeRibbonTemplateDropdown();
    }
  }

  function syncRibbonStartTab() {
    if (notesEd.active) { syncNotesFormatState(notesSelection()); return; }   // 3.12.49: Menüband gehört den Notizen
    const node = ribbonStartTextNode();
    if (!node) {
      setRibbonStartEnabled(false);
      ['rb_bold', 'rb_italic', 'rb_underline', 'rb_strikethrough', 'rb_uppercase', 'rb_smallcaps',
        'rb_bullet', 'rb_number', 'rb_align_left', 'rb_align_center', 'rb_align_right'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) {
          el.classList.remove('active');
          el.dataset.checked = '0';
        }
      });
      updateRibbonTemplateTrigger(null);
      return;
    }
    const obj = nodeToObject(node);
    setRibbonStartEnabled(true);
    const toggles = [
      ['rb_bold', obj.fontWeight === 'bold'],
      ['rb_italic', !!obj.italic],
      ['rb_underline', !!obj.underline],
      ['rb_strikethrough', !!obj.strikethrough],
      ['rb_uppercase', !!obj.uppercase],
      ['rb_smallcaps', !!obj.smallCaps],
    ];
    toggles.forEach(([id, active]) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.dataset.checked = active ? '1' : '0';
      el.classList.toggle('active', active);
    });
    const fontEl = document.getElementById('rb_font');
    if (fontEl) {
      if (window.SfFontSelect) window.SfFontSelect.setValue(fontEl, obj.fontFamily || 'Open Sans');
      else fontEl.value = obj.fontFamily || 'Open Sans';
    }
    const sizeEl = document.getElementById('rb_fontsize');
    if (sizeEl) sizeEl.value = obj.fontSize || 32;
    const lhEl = document.getElementById('rb_lineheight');
    if (lhEl) lhEl.value = obj.lineHeight || 1.2;
    const lsEl = document.getElementById('rb_letterspacing');
    if (lsEl) lsEl.value = obj.letterSpacing ?? 0;
    const colorEl = document.getElementById('rb_color');
    if (colorEl) colorEl.value = obj.color || '#ffffff';
    const opEl = document.getElementById('rb_opacity');
    const opVal = Math.round((obj.opacity ?? 1) * 100);
    if (opEl) {
      opEl.value = opVal;
      opEl.setAttribute('aria-label', (I.opacity || 'Deckkraft') + ' ' + opVal + '%');
    }
    const opLabel = document.getElementById('rb_opacityVal');
    if (opLabel) opLabel.textContent = String(opVal);
    const opIcon = document.getElementById('rb_opacityIcon');
    if (opIcon) opIcon.title = (I.opacity || 'Deckkraft') + ' ' + opVal + '%';
    const listMode = detectTextListMode(node.text());
    ['rb_bullet', 'rb_number'].forEach((id) => {
      const el = document.getElementById(id);
      if (!el) return;
      const active = (id === 'rb_bullet' && listMode === 'bullet') || (id === 'rb_number' && listMode === 'number');
      el.dataset.checked = active ? '1' : '0';
      el.classList.toggle('active', active);
    });
    const align = obj.align || 'left';
    ['left', 'center', 'right'].forEach((a) => {
      const el = document.getElementById('rb_align_' + a);
      if (!el) return;
      const active = align === a;
      el.dataset.checked = active ? '1' : '0';
      el.classList.toggle('active', active);
    });
    updateRibbonTemplateTrigger(obj);
  }

  function initRibbonStartTab() {
    const fontEl = document.getElementById('rb_font');
    if (!fontEl || fontEl.dataset.wired === '1') return;
    fontEl.dataset.wired = '1';
    fontEl.innerHTML = FONT_OPTIONS.map((f) =>
      '<option value="' + escapeHtml(f) + '">' + escapeHtml(f) + '</option>'
    ).join('');
    // 3.9.10: durchsuchbare Schriftwahl; das <select> bleibt versteckt die Quelle des Werts (change-Handler unten unverändert).
    if (window.SfFontSelect) {
      window.SfFontSelect.attach(fontEl, {
        families: FONT_OPTIONS,
        hub: Array.isArray(boot.fontHubFamilies) ? boot.fontHubFamilies : [],
        user: boot.fontRecentUser || '',
      });
    }

    renderRibbonTemplateMenu();
    initRibbonTemplateGalleryObserver();
    document.getElementById('rb_templateBtn')?.addEventListener('click', (e) => {
      e.stopPropagation();
      toggleRibbonTemplateDropdown();
    });
    document.addEventListener('click', (e) => {
      if (!e.target.closest('[data-ribbon-template-menu]')) closeRibbonTemplateDropdown();
    });

    const bindRbToggle = (id, onToggle) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('click', () => {
        /* 3.12.49: Notizfeld aktiv → auf die Markierung der Notizen (ohne Markierung zurück ins Feld). */
        if (notesEd.active && RB_INLINE_KEY[id]) {
          if (!notesToggle(RB_INLINE_KEY[id])) notesField()?.focus();
          return;
        }
        const node = ribbonStartTextNode();
        if (!node) return;
        /* T4: Bearbeiten an Ort mit Markierung → nur die Markierung; sonst wie bisher das ganze Objekt. */
        const ie = SF.inlineEdit && SF.inlineEdit.node === node ? SF.inlineEdit : null;
        if (ie && RB_INLINE_KEY[id] && ie.applyToggle(RB_INLINE_KEY[id])) return;
        const next = el.dataset.checked !== '1';
        el.dataset.checked = next ? '1' : '0';
        el.classList.toggle('active', next);
        onToggle(node, next);
        if (ie) ie.restyle();
      });
    };

    const updateRbFontStyle = (node) => {
      const parts = [];
      if (document.getElementById('rb_italic')?.dataset.checked === '1') parts.push('italic');
      if (document.getElementById('rb_bold')?.dataset.checked === '1') parts.push('bold');
      node.fontStyle(parts.length ? parts.join(' ') : 'normal');
      node.setAttr('fontWeight', document.getElementById('rb_bold')?.dataset.checked === '1' ? 'bold' : 'normal');
      node.setAttr('italic', document.getElementById('rb_italic')?.dataset.checked === '1');
      refreshCanvas();
      scheduleSave();
    };

    const updateRbTextDecoration = (node) => {
      const parts = [];
      if (document.getElementById('rb_underline')?.dataset.checked === '1') parts.push('underline');
      if (document.getElementById('rb_strikethrough')?.dataset.checked === '1') parts.push('line-through');
      node.textDecoration(parts.join(' '));
      node.setAttr('underline', document.getElementById('rb_underline')?.dataset.checked === '1');
      node.setAttr('strikethrough', document.getElementById('rb_strikethrough')?.dataset.checked === '1');
      refreshCanvas();
      scheduleSave();
    };

    bindRbToggle('rb_bold', (node) => updateRbFontStyle(node));
    bindRbToggle('rb_italic', (node) => updateRbFontStyle(node));
    bindRbToggle('rb_underline', (node) => updateRbTextDecoration(node));
    bindRbToggle('rb_strikethrough', (node) => updateRbTextDecoration(node));
    bindRbToggle('rb_uppercase', (node, state) => { node.setAttr('uppercase', state); scheduleSave(); });
    bindRbToggle('rb_smallcaps', (node, state) => { node.setAttr('smallCaps', state); refreshTextCase(node); scheduleSave(); });

    const bindRbListToggle = (id, mode) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('click', () => {
        const node = ribbonStartTextNode();
        if (!node) return;
        const current = detectTextListMode(node.text());
        applyTextListMode(node, current === mode ? 'none' : mode);
        syncRibbonStartTab();
      });
    };
    bindRbListToggle('rb_bullet', 'bullet');
    bindRbListToggle('rb_number', 'number');

    ['left', 'center', 'right'].forEach((align) => {
      document.getElementById('rb_align_' + align)?.addEventListener('click', () => {
        const node = ribbonStartTextNode();
        if (!node) return;
        node.align(align);
        refreshCanvas();
        scheduleSave();
        syncRibbonStartTab();
      });
    });

    document.getElementById('rb_font')?.addEventListener('change', (e) => {
      const node = ribbonStartTextNode();
      if (!node) return;
      node.fontFamily(e.target.value);
      refreshCanvas();
      scheduleSave();
      loadFontFamily(e.target.value).then(() => refreshCanvas());   // Schrift erst bei Wahl laden, dann neu zeichnen
    });
    document.getElementById('rb_fontsize')?.addEventListener('input', (e) => {
      const node = ribbonStartTextNode();
      if (!node) return;
      const ie = SF.inlineEdit && SF.inlineEdit.node === node ? SF.inlineEdit : null;
      const want = parseInt(e.target.value, 10);
      if (ie && want > 0 && ie.applyValue('size', Math.max(6, Math.min(400, want)))) return;   // T4: nur die Markierung
      node.fontSize(parseInt(e.target.value, 10) || 1);
      const ls = parseFloat(node.getAttr('letterSpacing')) || 0;
      node.letterSpacing(ls * node.fontSize());
      refreshCanvas();
      scheduleSave();
    });
    document.getElementById('rb_lineheight')?.addEventListener('input', (e) => {
      const node = ribbonStartTextNode();
      if (!node) return;
      const lh = Math.max(0.8, Math.min(3, parseFloat(e.target.value) || 1.2));
      node.lineHeight(lh);
      node.setAttr('lineHeight', lh);
      refreshCanvas();
      scheduleSave();
    });
    document.getElementById('rb_letterspacing')?.addEventListener('input', (e) => {
      const node = ribbonStartTextNode();
      if (!node) return;
      const ls = Math.max(-0.2, Math.min(1, parseFloat(e.target.value) || 0));
      node.setAttr('letterSpacing', ls);
      node.letterSpacing(ls * node.fontSize());
      refreshCanvas();
      scheduleSave();
    });
    document.getElementById('rb_color')?.addEventListener('input', (e) => {
      if (notesEd.active) {   // 3.12.49: Schriftfarbe auf die gemerkte Markierung der Notizen
        if (/^#[0-9a-f]{6}$/i.test(e.target.value)) notesSetValue('color', e.target.value.toLowerCase());
        return;
      }
      const node = ribbonStartTextNode();
      if (!node) return;
      const ie = SF.inlineEdit && SF.inlineEdit.node === node ? SF.inlineEdit : null;
      if (ie && /^#[0-9a-f]{6}$/i.test(e.target.value) && ie.applyValue('color', e.target.value.toLowerCase())) return;   // T4
      node.fill(e.target.value);
      refreshCanvas();
      scheduleSave();
    });
    /* Markerfarbe (3.12.49): Notizfeld bzw. Bearbeiten an Ort → Markierung; nur Objekt gewählt → ganzer Text.
       Beim Bearbeiten an Ort ohne Markierung bleibt es still (der offene Editor würde den ganzen Text überschreiben). */
    const applyRbMark = (val) => {
      if (notesEd.active) {
        if (!notesSetValue('mark', val)) notesField()?.focus();
        return;
      }
      const node = ribbonStartTextNode();
      if (!node) return;
      const ie = SF.inlineEdit && SF.inlineEdit.node === node ? SF.inlineEdit : null;
      if (ie) { ie.applyValue('mark', val); return; }
      setTextObjectRunValue(node, 'mark', val);
    };
    document.getElementById('rb_mark')?.addEventListener('input', (e) => {
      if (/^#[0-9a-f]{6}$/i.test(e.target.value)) applyRbMark(e.target.value.toLowerCase());
    });
    document.getElementById('rb_mark_clear')?.addEventListener('click', () => applyRbMark(null));
    /* 3.12.52 (Urs 27.11.): «A»/Marker wenden die zuletzt gewählte Farbe an. Gemerkt wird jede Wahl im Farbfeld
       (auch Markenpunkte); das Nachführen an der Schreibmarke setzt nur value ohne Ereignis und zählt nicht. */
    const rbLastPick = { rb_color: null, rb_mark: '#fff176' };
    const rbShowPick = (id) => {
      const btn = document.querySelector('.ribbon-color-apply[data-apply-for="' + id + '"]');
      const val = rbLastPick[id] || document.getElementById(id)?.value || '';
      if (btn && /^#[0-9a-f]{6}$/i.test(val)) btn.style.setProperty('--apply-color', val);
    };
    ['rb_color', 'rb_mark'].forEach((id) => {
      const inp = document.getElementById(id);
      inp?.addEventListener('input', (e) => {
        if (/^#[0-9a-f]{6}$/i.test(inp.value)) { rbLastPick[id] = inp.value.toLowerCase(); rbShowPick(id); }
      });
      rbShowPick(id);
    });
    document.querySelectorAll('.ribbon-color-apply[data-apply-for]').forEach((btn) => {
      btn.addEventListener('mousedown', (e) => e.preventDefault());   // Markierung im Text/Notizfeld behalten
      btn.addEventListener('click', () => {
        const id = btn.dataset.applyFor;
        const inp = document.getElementById(id);
        const val = rbLastPick[id] || inp?.value;
        if (!inp || !/^#[0-9a-f]{6}$/i.test(val || '')) return;
        inp.value = val;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
    document.getElementById('rb_opacity')?.addEventListener('input', (e) => {
      const node = ribbonStartTextNode();
      if (!node) return;
      const val = parseInt(e.target.value, 10) || 0;
      node.opacity(val / 100);
      const label = document.getElementById('rb_opacityVal');
      if (label) label.textContent = String(val);
      const aria = (I.opacity || 'Deckkraft') + ' ' + val + '%';
      e.target.setAttribute('aria-label', aria);
      const opIcon = document.getElementById('rb_opacityIcon');
      if (opIcon) opIcon.title = aria;
      refreshCanvas();
      scheduleSave();
    });

    document.addEventListener('scroll', () => {
      const templatePanel = document.getElementById('rb_templatePalette');
      if (templatePanel && !templatePanel.hidden) positionRibbonTemplateDropdown();
    }, true);
    window.addEventListener('resize', () => {
      const templatePanel = document.getElementById('rb_templatePalette');
      if (templatePanel && !templatePanel.hidden) positionRibbonTemplateDropdown();
    });

    syncRibbonStartTab();
  }

  function initMediaSidebarPanel() {
    const accordion = document.getElementById('propsMediaAccordion');
    if (!accordion) return;
    accordion.classList.add('open');
    SF.mediaPanelOpen = true;
  }

  function initRibbonEditorHooks() {
    initRibbonStartTab();
    syncRibbonCommandStates();
    if (window.SlideForgeSpellcheck?.rewire) {
      window.SlideForgeSpellcheck.rewire();
    }
  }

  function ribbonObjectColorNode() {
    const node = SF.selectedNode;
    if (!node || SF.selectedNodes.length !== 1) return null;
    const type = node.getAttr('objType');
    if (type === 'text' || type === 'video' || type === 'audio') return null;
    if (type === 'rect' || type === 'ellipse' || type === 'shape' || type === 'image') return node;
    return null;
  }

  function shapeSupportsRibbonFill(node) {
    const type = node.getAttr('objType');
    if (type === 'image') return false;
    if (type === 'shape' && SHAPE_OPEN[node.getAttr('shapeType')]) return false;
    return type === 'rect' || type === 'ellipse' || type === 'shape';
  }

  function setRibbonObjectColorEnabled(enabled, fillSupported) {
    const fillGroup = document.getElementById('ribbonObjectFillGroup');
    const strokeGroup = document.getElementById('ribbonObjectStrokeGroup');
    if (fillGroup) fillGroup.classList.toggle('is-disabled', !enabled);
    if (strokeGroup) strokeGroup.classList.toggle('is-disabled', !enabled);
    ['rb_objStroke', 'rb_objStrokeWidth'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = !enabled;
    });
    const fillColors = document.getElementById('ribbonObjectFillColors');
    if (fillColors) fillColors.classList.toggle('is-disabled', !enabled || !fillSupported);
    ['rb_objFillNone', 'rb_objFillSolid', 'rb_objFillGradient', 'rb_objFill'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = !enabled || !fillSupported;
    });
    const opEl = document.getElementById('rb_objOpacity');
    if (opEl) opEl.disabled = !enabled;
  }

  function applyObjectFillNone(node) {
    if (!node) return;
    node.setAttr('fillType', 'none');
    node.fillEnabled(false);
    refreshCanvas();
    scheduleSave();
    syncRibbonObjectColor();
  }

  function applyObjectFillSolid(node, color) {
    if (!node) return;
    node.setAttr('fillType', 'solid');
    node.fillEnabled(true);
    node.fillPriority('color');
    node.fill(color || node.fill() || '#cccccc');
    refreshCanvas();
    scheduleSave();
    syncRibbonObjectColor();
  }

  function applyObjectFillGradient(node, c1, c2, angle) {
    if (!node) return;
    node.setAttr('fillType', 'gradient');
    node.setAttr('gradColor1', c1 || '#3a6c8d');
    node.setAttr('gradColor2', c2 || '#87b42b');
    node.setAttr('gradAngle', angle !== undefined ? angle : 90);
    node.fillEnabled(true);
    applyShapeGradientVisual(node);
    refreshCanvas();
    scheduleSave();
    syncRibbonObjectColor();
  }

  function updateObjectGradientPreview(node) {
    const angle = parseInt(document.getElementById('objGradAngle')?.value, 10) || 0;
    const preview = document.getElementById('objectGradientPreview');
    const label = document.getElementById('objGradAngleLabel');
    const n = node || ribbonObjectColorNode();
    if (preview && n && (n.getAttr('fillType') === 'gradient')) preview.style.background = gradCss(getGradStops(n), angle);
    if (label) label.textContent = (I.angle || 'Winkel') + ' (' + angle + '°)';
  }

  /* Liste der Farbpunkte zeichnen (nur bei Objektwechsel, Hinzufügen, Entfernen — nicht bei jeder Eingabe, sonst springt der Regler). */
  function renderGradStops(node, enabled) {
    const box = document.getElementById('objGradStops');
    const add = document.getElementById('objGradAddStop');
    if (add) add.disabled = !enabled || !node || getGradStops(node).length >= 12;
    if (!box) return;
    if (!node || !enabled) { box.innerHTML = ''; return; }
    const stops = getGradStops(node);
    const tAlpha = escapeHtml(I.gradAlpha || 'Deckkraft');
    const tPos = escapeHtml(I.gradPos || 'Position');
    box.innerHTML = stops.map((s, i) => {
      const name = escapeHtml((I.gradColorN || 'Farbe {n}').replace('{n}', String(i + 1)));
      return '<div class="sf-grad-stop" data-i="' + i + '">'
        + '<div class="sf-grad-stop-head"><span>' + name + '</span>'
        + '<label class="ribbon-color-picker-wrap ribbon-object-grad-picker"><span class="sr-only">' + name + '</span>'
        + '<input type="color" data-k="c" value="' + escapeHtml(s.c) + '" title="' + name + '"></label>'
        + (stops.length > 2 ? '<button type="button" class="hub-icon-btn sf-grad-del" data-del="' + i + '" title="' + escapeHtml(I.gradRemove || 'Farbe entfernen')
          + '" aria-label="' + escapeHtml(I.gradRemove || 'Farbe entfernen') + '">' + ICON_TRASH + '</button>' : '')
        + '</div>'
        + '<span class="sf-grad-sub">' + tAlpha + '</span>'
        + '<input type="range" data-k="a" min="0" max="100" step="1" value="' + s.a + '" data-hub-range data-hub-range-unit="%" aria-label="' + name + ': ' + tAlpha + '">'
        + '<span class="sf-grad-sub" title="' + escapeHtml(I.gradPosHint || '') + '">' + tPos + '</span>'
        + '<input type="range" data-k="p" min="0" max="100" step="1" value="' + s.p + '" data-hub-range data-hub-range-unit="%" aria-label="' + name + ': ' + tPos + '" title="' + escapeHtml(I.gradPosHint || '') + '">'
        + '</div>';
    }).join('');
  }

  function gradStopsChanged(node) {
    applyShapeGradientVisual(node);
    updateObjectGradientPreview(node);
    refreshCanvas();
    scheduleSave();
  }

  (function bindGradStops() {
    const box = document.getElementById('objGradStops');
    const add = document.getElementById('objGradAddStop');
    if (box) {
      box.addEventListener('input', (e) => {
        const el = e.target;
        const row = el.closest && el.closest('.sf-grad-stop');
        const node = ribbonObjectColorNode();
        if (!row || !el.dataset.k || !node || !shapeSupportsRibbonFill(node)) return;
        const stops = getGradStops(node);
        const s = stops[parseInt(row.dataset.i, 10)];
        if (!s) return;
        if (el.dataset.k === 'c') s.c = el.value;
        else s[el.dataset.k] = Math.max(0, Math.min(100, parseInt(el.value, 10) || 0));
        setGradStops(node, stops);
        gradStopsChanged(node);
      });
      box.addEventListener('click', (e) => {
        const del = e.target.closest && e.target.closest('[data-del]');
        const node = ribbonObjectColorNode();
        if (!del || !node) return;
        const stops = getGradStops(node);
        if (stops.length <= 2) return;
        stops.splice(parseInt(del.dataset.del, 10), 1);
        setGradStops(node, stops);
        gradStopsChanged(node);
        renderGradStops(node, true);
      });
    }
    add?.addEventListener('click', () => {
      const node = ribbonObjectColorNode();
      if (!node || !shapeSupportsRibbonFill(node)) return;
      const stops = getGradStops(node);
      if (stops.length >= 12) return;
      /* Neuer Punkt in der Mitte der grössten Lücke, mit der Farbe des Punkts davor. */
      const sorted = stops.slice().sort((x, y) => x.p - y.p);
      let best = 0, at = 50, col = sorted[0].c;
      for (let i = 0; i < sorted.length - 1; i++) {
        const gap = sorted[i + 1].p - sorted[i].p;
        if (gap > best) { best = gap; at = Math.round((sorted[i].p + sorted[i + 1].p) / 2); col = sorted[i].c; }
      }
      stops.push({ c: col, a: 100, p: at });
      setGradStops(node, stops);
      gradStopsChanged(node);
      renderGradStops(node, true);
    });
  })();

  function syncObjectFillModePanels(node, fillSupported) {
    const solid = document.getElementById('ribbonObjectFillSolid');
    const gradient = document.getElementById('ribbonObjectFillGradientEditor');
    const opacity = document.getElementById('ribbonObjectFillOpacity');
    const fillType = node && fillSupported
      ? (node.getAttr('fillType') || 'solid')
      : '';
    const isNone = fillType === 'none';
    const isGrad = fillType === 'gradient';
    const isSolid = fillSupported && !!node && !isNone && !isGrad;

    if (solid) solid.hidden = !isSolid;
    if (gradient) gradient.hidden = !isGrad;
    if (opacity) opacity.hidden = !node || (fillSupported && isNone);

    document.getElementById('rb_objFillNone')?.classList.toggle('active', fillSupported && isNone);
    document.getElementById('rb_objFillSolid')?.classList.toggle('active', isSolid);
    document.getElementById('rb_objFillGradient')?.classList.toggle('active', fillSupported && isGrad);

    const angle = document.getElementById('objGradAngle');
    if (angle) angle.disabled = !isGrad;
    if (isGrad && node && angle) angle.value = String(node.getAttr('gradAngle') !== undefined ? node.getAttr('gradAngle') : 90);
    /* Liste nur neu zeichnen, wenn ein anderes Objekt gewählt ist oder der Modus wechselt (sonst springt der Regler beim Ziehen). */
    const schluessel = isGrad && node ? node.id() + ':' + getGradStops(node).length : '';
    const box = document.getElementById('objGradStops');
    if (box && box.dataset.for !== schluessel) { renderGradStops(node, isGrad); box.dataset.for = schluessel; }
    else { const add = document.getElementById('objGradAddStop'); if (add) add.disabled = !isGrad || getGradStops(node).length >= 12; }
    updateObjectGradientPreview();
  }

  function applyObjectGradientFromEditor(node) {
    if (!node) return;
    const angle = parseInt(document.getElementById('objGradAngle')?.value, 10) || 0;
    node.setAttr('gradAngle', angle);
    applyShapeGradientVisual(node);
    updateObjectGradientPreview(node);
    refreshCanvas();
    scheduleSave();
  }

  /* 4.9.4 (Urs 29.11.): Fläche/Kontur wirken nicht auf Text (gewollt; Text hat Hintergrund/Kontur unter «Effekte»). Statt blasser
     Felder in der Seitenleiste: Gruppen ausblenden und einen Hinweis zeigen. Im Menüband bleiben sie ausgegraut (feste Breite). */
  function syncFormatTextHinweis() {
    const host = document.getElementById('propsObjectWidgets');
    if (!host) return;
    const n = SF.selectedNode;
    const istText = !!(n && SF.selectedNodes.length === 1 && n.getAttr('objType') === 'text');
    const istKalender = !!(n && SF.selectedNodes.length === 1 && ['kalender', 'datenfeld'].indexOf(n.getAttr('objType')) !== -1);   // 4.13/4.15: Farben im Unterreiter Format
    ['ribbonObjectFillGroup', 'ribbonObjectStrokeGroup'].forEach((id) => {
      const g = host.querySelector('#' + id);
      if (g) g.classList.toggle('sf-fuer-text-aus', istText || istKalender);
    });
    let hinweis = host.querySelector('.sf-format-text-hinweis');
    if (istText && !hinweis) {
      hinweis = document.createElement('p');
      hinweis.className = 'props-video-note sf-format-text-hinweis';
      hinweis.textContent = I.fmt_text_hint || 'Fläche und Kontur gelten für Formen und Bilder. Für Text: Unterreiter «Effekte» (Hintergrund, Kontur).';
      host.insertBefore(hinweis, host.firstChild);
    }
    if (hinweis) hinweis.hidden = !istText;
  }

  function syncRibbonObjectColor() {
    syncFormatTextHinweis();
    const node = ribbonObjectColorNode();
    const fillSupported = node ? shapeSupportsRibbonFill(node) : false;
    if (!node) {
      setRibbonObjectColorEnabled(false, false);
      syncObjectFillModePanels(null, false);
      return;
    }
    setRibbonObjectColorEnabled(true, fillSupported);
    const obj = nodeToObject(node);
    const fillType = node.getAttr('fillType') || obj.fillType || 'solid';
    syncObjectFillModePanels(node, fillSupported);
    const fillEl = document.getElementById('rb_objFill');
    if (fillEl && fillSupported && fillType === 'solid') {
      fillEl.value = node.fill() || obj.fill || '#cccccc';
    }
    const strokeVal = (obj.stroke && obj.stroke !== 'transparent') ? obj.stroke : '#ffffff';
    const strokeEl = document.getElementById('rb_objStroke');
    if (strokeEl) strokeEl.value = strokeVal;
    const swEl = document.getElementById('rb_objStrokeWidth');
    if (swEl) swEl.value = String(obj.strokeWidth || 0);
    const opEl = document.getElementById('rb_objOpacity');
    const opVal = Math.round((obj.opacity ?? 1) * 100);
    if (opEl) {
      opEl.value = opVal;
      opEl.setAttribute('aria-label', (I.opacity || 'Deckkraft') + ' ' + opVal + '%');
    }
    const opLabel = document.getElementById('rb_objOpacityVal');
    if (opLabel) opLabel.textContent = String(opVal);
    const opIcon = document.getElementById('rb_objOpacityIcon');
    if (opIcon) opIcon.title = (I.opacity || 'Deckkraft') + ' ' + opVal + '%';
  }

  function initRibbonObjectColor() {
    const fillModes = document.getElementById('ribbonObjectFillModes');
    if (!fillModes || fillModes.dataset.wired === '1') return;
    fillModes.dataset.wired = '1';

    document.getElementById('rb_objFillNone')?.addEventListener('click', () => {
      const node = ribbonObjectColorNode();
      if (!node || !shapeSupportsRibbonFill(node)) return;
      applyObjectFillNone(node);
    });
    document.getElementById('rb_objFillSolid')?.addEventListener('click', () => {
      const node = ribbonObjectColorNode();
      if (!node || !shapeSupportsRibbonFill(node)) return;
      const color = node.getAttr('gradColor1') || document.getElementById('rb_objFill')?.value || node.fill() || '#3a6c8d';
      applyObjectFillSolid(node, color);
    });
    document.getElementById('rb_objFill')?.addEventListener('input', (e) => {
      const node = ribbonObjectColorNode();
      if (!node || !shapeSupportsRibbonFill(node)) return;
      applyObjectFillSolid(node, e.target.value);
    });
    document.getElementById('rb_objFillGradient')?.addEventListener('click', () => {
      const node = ribbonObjectColorNode();
      if (!node || !shapeSupportsRibbonFill(node)) return;
      const c1 = node.getAttr('gradColor1') || node.fill() || '#3a6c8d';
      const c2 = node.getAttr('gradColor2') || '#87b42b';
      const angle = node.getAttr('gradAngle') !== undefined ? node.getAttr('gradAngle') : 90;
      const angleEl = document.getElementById('objGradAngle');
      if (angleEl) angleEl.value = String(angle);
      applyObjectFillGradient(node, c1, c2, angle);
    });
    document.getElementById('rb_objStroke')?.addEventListener('input', (e) => {
      const node = ribbonObjectColorNode();
      if (!node) return;
      node.stroke(e.target.value);
      refreshCanvas();
      scheduleSave();
    });
    document.getElementById('rb_objStrokeWidth')?.addEventListener('input', (e) => {
      const node = ribbonObjectColorNode();
      if (!node) return;
      node.strokeWidth(parseInt(e.target.value, 10) || 0);
      refreshCanvas();
      scheduleSave();
    });
    document.getElementById('rb_objOpacity')?.addEventListener('input', (e) => {
      const node = ribbonObjectColorNode();
      if (!node) return;
      const val = parseInt(e.target.value, 10) || 0;
      node.opacity(val / 100);
      const label = document.getElementById('rb_objOpacityVal');
      if (label) label.textContent = String(val);
      const aria = (I.opacity || 'Deckkraft') + ' ' + val + '%';
      e.target.setAttribute('aria-label', aria);
      const opIcon = document.getElementById('rb_objOpacityIcon');
      if (opIcon) opIcon.title = aria;
      refreshCanvas();
      scheduleSave();
    });

    ['objGradAngle'].forEach((id) => {
      document.getElementById(id)?.addEventListener('input', () => {
        const node = ribbonObjectColorNode();
        if (!node || !shapeSupportsRibbonFill(node)) {
          updateObjectGradientPreview();
          return;
        }
        applyObjectGradientFromEditor(node);
      });
    });

    syncRibbonObjectColor();
  }

  function syncRibbonObjectDelete() {
    const btn = document.getElementById('deleteObjBtn');
    if (!btn) return;
    btn.disabled = !(SF.canEdit && SF.selectedNodes.length === 1 && SF.selectedNode);
  }

  function initRibbonObjectDelete() {
    const btn = document.getElementById('deleteObjBtn');
    if (!btn || btn.dataset.wired === '1') return;
    btn.dataset.wired = '1';
    btn.addEventListener('click', () => {
      const node = SF.selectedNode;
      if (!node || SF.selectedNodes.length !== 1 || !SF.canEdit) return;
      removeAnimationBadge(node);
      node.destroy();
      deselect();
      refreshCanvas();
      scheduleSave();
    });
    syncRibbonObjectDelete();
  }

  /* 4.54.13/15: Vorhören im Eigenschaftspanel (Audio/Video), nur im Editor. Das Audio-Element lebt ausserhalb des Panels und läuft
     über Panel-Neuaufbau, Auswahl- und Folienwechsel weiter; Stopp nur per ⏹ (auch nach Rückkehr zum Objekt), Esc, Ende der Datei
     oder Verlassen der Seite. vorhoerAnschliessen hängt Knopf/Regler/Zeit des neu gezeichneten Panels wieder an. */
  let vorhoerEl = null;
  let vorhoerSrc = '';
  function vorhoerStopp() {
    const a = vorhoerEl;
    vorhoerEl = null;
    vorhoerSrc = '';
    if (a) { try { a.pause(); } catch (e) { /* ignore */ } }
    vorhoerZeigen();
  }
  function vorhoerZeitText(sec) {
    if (!Number.isFinite(sec) || sec < 0) return '&ndash;';
    const s = Math.floor(sec);
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  }
  /* Anzeige im gerade vorhandenen Panel; gehört das Panel zu einer anderen Datei, bleibt es im Ruhezustand. */
  function vorhoerZeigen() {
    const btn = document.getElementById('vorhoerBtn');
    const zeit = document.getElementById('vorhoerZeit');
    const pos = document.getElementById('vorhoerPos');
    if (!btn || !zeit || !pos) return;
    const a = (vorhoerEl && btn.dataset.src === vorhoerSrc) ? vorhoerEl : null;
    const dauer = a && Number.isFinite(a.duration) ? a.duration : 0;
    pos.disabled = !a || dauer <= 0;
    pos.max = String(dauer);
    if (pos.dataset.ziehen !== '1') pos.value = String(a ? a.currentTime : 0);   // beim Ziehen nicht zurückspringen
    zeit.innerHTML = vorhoerZeitText(a ? a.currentTime : 0) + ' / ' + vorhoerZeitText(a ? a.duration : NaN);
    btn.innerHTML = a && !a.paused ? '&#9724;' : '&#9654;';
  }
  function vorhoerAnschliessen(src) {
    const btn = document.getElementById('vorhoerBtn');
    const pos = document.getElementById('vorhoerPos');
    if (!btn || !pos || !src) return;
    btn.dataset.src = src;
    pos.addEventListener('pointerdown', () => { pos.dataset.ziehen = '1'; });
    ['pointerup', 'pointercancel', 'change'].forEach((ev) => pos.addEventListener(ev, () => { pos.dataset.ziehen = '0'; }));
    pos.addEventListener('input', () => {
      if (vorhoerEl && vorhoerSrc === src) { try { vorhoerEl.currentTime = parseFloat(pos.value) || 0; } catch (e) { /* ignore */ } }
    });
    btn.addEventListener('click', () => {
      if (vorhoerEl && vorhoerSrc === src) { vorhoerStopp(); return; }
      vorhoerStopp();   // anderes Vorhören beenden
      const a = new Audio(src);
      vorhoerEl = a;
      vorhoerSrc = src;
      ['timeupdate', 'loadedmetadata', 'play', 'pause'].forEach((ev) => a.addEventListener(ev, vorhoerZeigen));
      a.addEventListener('ended', () => { if (vorhoerEl === a) { vorhoerEl = null; vorhoerSrc = ''; } vorhoerZeigen(); });
      a.play().catch(() => { if (vorhoerEl === a) { vorhoerEl = null; vorhoerSrc = ''; } vorhoerZeigen(); });
    });
    vorhoerZeigen();
  }
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && vorhoerEl) vorhoerStopp(); });
  window.addEventListener('pagehide', () => { if (vorhoerEl) vorhoerStopp(); });

  function refreshPropsPanel() {
    const textPanel = document.getElementById('propsTextStilPanel');
    const templatesPanel = document.getElementById('propsTextTemplatesPanel');
    const positionPanel = document.getElementById('propsPositionPanel');
    if (SF.selectedNodes.length > 1) {
      const panel = document.getElementById('propsObjectPanel');
      if (textPanel) textPanel.innerHTML = propsPanelEmptyHtml();
      if (templatesPanel) templatesPanel.innerHTML = '';
      renderTimelinePanel(null);
      if (positionPanel) {
        const label = (I.multiSelect || '{n} selected').replace('{n}', String(SF.selectedNodes.length));
        positionPanel.innerHTML = '<div class="props-empty">' + escapeHtml(label) + '</div>';
      }
      if (panel) {
        const label = (I.multiSelect || '{n} selected').replace('{n}', String(SF.selectedNodes.length));
        panel.innerHTML = '<div class="props-empty">' + escapeHtml(label) + '</div>';
      }
      syncFormatSubtabs(null);
      syncRibbonStartTab();
      syncRibbonObjectColor();
      syncRibbonObjectShapes(null);
      syncRibbonObjectDelete();
      renderBildBearbeiten();
      return;
    }
    renderPropsPanel(SF.selectedNode);
    syncRibbonStartTab();
    syncRibbonObjectColor();
    syncRibbonObjectDelete();
    renderBildBearbeiten();
  }

  function propsPanelEmptyHtml() {
    const html = escapeHtml(I.propsEmpty || '').replace(/&lt;br\s*\/?&gt;/gi, '<br>');
    return '<div class="props-empty">' + html + '</div>';
  }

  function ribbonPropsSection(label, bodyHtml, extraClass) {
    if (!bodyHtml) return '';
    const noLabel = !label;
    const extra = extraClass ? ' ' + extraClass : '';
    return '<div class="ribbon-group ribbon-props-section' + extra + (noLabel ? ' ribbon-props-section--no-label' : '') + '">' +
      '<div class="ribbon-group-content ribbon-props-section-body">' + bodyHtml + '</div>' +
      (noLabel ? '' : '<div class="ribbon-group-label">' + escapeHtml(label) + '</div>') +
      '</div>';
  }

  function logosPlaceholderSelectHtml(currentRole) {
    const roles = (SF.logosPlaceholderRoles.length ? SF.logosPlaceholderRoles : Object.keys(SF.logosRoleLabels)).slice();
    if (currentRole && /^[A-Za-z0-9_]{1,40}$/.test(currentRole) && roles.indexOf(currentRole) === -1) roles.push(currentRole);   // 4.54.0: eine schon gesetzte Rolle bleibt wählbar, auch wenn das Design sie nicht (mehr) kennt
    const labels = SF.logosRoleLabels || {};
    const options = [{ value: '', label: I.setPlaceholderNone || '—' }];
    // Werte und Namen kommen aus dem Design (frei eingebbar): für HTML maskieren (fieldSelectKV setzt sie roh ein)
    roles.forEach((r) => options.push({ value: escapeHtml(String(r)), label: escapeHtml(String(labels[r] || r)) }));
    let html = fieldSelectKV('p_setRole', I.setPlaceholderRole || 'Set-Platzhalter', options, escapeHtml(String(currentRole || '')));
    html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="refreshSetPlaceholderBtn" style="width:100%; margin-top:8px;"' +
      (currentRole ? '' : ' disabled') + '>' + escapeHtml(I.setPlaceholderRefresh || 'Aktualisieren') + '</button>';
    html += '<div class="props-video-note" style="margin-top:6px;">' + escapeHtml(I.setPlaceholderRefreshHint || '') + '</div>';
    return html;
  }

  /** Eigenschaften der Webseite (Reiter Format, 4.13.0): Adresse (HubUrl), Prüfung, Zoom, Ausschnitt, Takt, Schalter, Live-Vorschau. */
  function webseitePropsHtml(obj) {
    const d = normWebseite(obj);
    const z = wsZustand(d);
    const klasse = !d.url || !d.pruefung ? 'offen' : d.pruefung.einbettbar;
    let html = '<div><label for="p_wsUrl">' + escapeHtml(wsText('url', 'Adresse')) + '</label>'
      + '<input type="url" id="p_wsUrl" value="' + escapeHtml(d.url) + '" placeholder="https://…" autocomplete="off" spellcheck="false" inputmode="url"></div>';
    html += '<div class="sf-ws-pruefung"><span class="sf-ws-zustand sf-ws-zustand--' + escapeHtml(klasse) + '" id="p_wsZustand" role="status" aria-live="polite">'
      + escapeHtml(z.text) + '</span>'
      + '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="p_wsPruefen"' + (d.url ? '' : ' disabled') + '>'
      + escapeHtml(wsText('pruefen', 'Prüfen')) + '</button></div>';
    if (d.url && !(d.pruefung && d.pruefung.einbettbar === 'nein')) {
      html += '<div class="sf-ws-vorschau" id="p_wsVorschau" aria-label="' + escapeHtml(wsText('vorschau', 'Vorschau')) + '"></div>';
    }
    html += fieldNumber('p_wsZoom', escapeHtml(wsText('zoom', 'Zoom (%)')), d.zoom);
    html += '<div class="sf-ws-paar">' + fieldNumber('p_wsX', escapeHtml(wsText('ausschnittX', 'Ausschnitt X (px)')), d.ausschnitt.x)
      + fieldNumber('p_wsY', escapeHtml(wsText('ausschnittY', 'Ausschnitt Y (px)')), d.ausschnitt.y) + '</div>';
    html += fieldNumber('p_wsTakt', escapeHtml(wsText('takt', 'Neu laden alle … Minuten (0 = nie)')), d.takt);
    html += toggleRow('id="p_wsInteraktiv"', d.interaktiv, wsText('interaktiv', 'Bedienbar (Maus)'));
    html += toggleRow('id="p_wsFormulare"', d.sandbox.formulare, wsText('formulare', 'Formulare erlauben'));
    html += toggleRow('id="p_wsPopups"', d.sandbox.popups, wsText('popups', 'Pop-ups erlauben'));
    html += '<div class="props-video-note">' + escapeHtml(wsText('hinweis', 'Die Seite läuft in Präsentation, Zuschauer-Ansicht und Signage live; die Bühne zeigt nur das Feld. In der Signage ist sie nie bedienbar.')) + '</div>';
    return '<div class="props-table-fields sf-ws-fields">' + html + '</div>';
  }

  /** sandbox wie Webseite::sandboxWert; gleicher Host wie SlideForge → ohne allow-same-origin. */
  function wsSandbox(d) {
    const t = ['allow-scripts'];
    /* 4.13.2 (Controller Befund 1): die Vorschau im Editor bekommt nie allow-same-origin (nicht bedienbar, kein Bedarf). */
    if (d.sandbox.formulare) t.push('allow-forms');
    if (d.sandbox.popups) t.push('allow-popups', 'allow-popups-to-escape-sandbox');
    return t.join(' ');
  }

  /** Kleine Live-Vorschau im Eigenschaften-Bereich (nicht bedienbar), gleiche Rechnung wie die Wiedergabe. */
  function wsVorschauFuellen(node) {
    const box = document.getElementById('p_wsVorschau');
    if (!box) return;
    const d = normWebseite(node.getAttr('wsData'));
    const W = node.getAttr('wsW') || 1000, H = node.getAttr('wsH') || 560;
    const breite = box.clientWidth || 240;
    const k = breite / W;
    box.style.height = Math.round(H * k) + 'px';
    const z = d.zoom / 100;
    const f = document.createElement('iframe');
    f.className = 'sf-ws-vorschau-frame';
    f.setAttribute('sandbox', wsSandbox(d));
    f.setAttribute('referrerpolicy', 'no-referrer');
    f.setAttribute('tabindex', '-1');
    f.setAttribute('aria-hidden', 'true');
    f.style.width = Math.ceil(W / z + d.ausschnitt.x) + 'px';
    f.style.height = Math.ceil(H / z + d.ausschnitt.y) + 'px';
    f.style.transform = 'scale(' + (k * z) + ') translate(' + (-d.ausschnitt.x) + 'px,' + (-d.ausschnitt.y) + 'px)';
    f.src = d.url;
    box.appendChild(f);
  }

  /** Einbettbarkeit prüfen (api webseite_pruefen); Ergebnis als `pruefung` am Objekt. */
  async function wsPruefen(node) {
    const d = normWebseite(node.getAttr('wsData'));
    if (!d.url) return;
    const el = document.getElementById('p_wsZustand');
    if (el) { el.textContent = wsText('prueft', 'wird geprüft …'); el.className = 'sf-ws-zustand sf-ws-zustand--offen'; }
    let p;
    try {
      const res = await api('webseite_pruefen', { url: d.url });
      p = { einbettbar: res.einbettbar, grund: res.grund };
    } catch (e) {
      p = { einbettbar: 'unbekannt', grund: 'nicht_erreichbar' };
    }
    const jetzt = normWebseite(node.getAttr('wsData'));
    if (jetzt.url !== d.url) return;   // inzwischen andere Adresse
    jetzt.pruefung = p;
    node.setAttr('wsData', normWebseite(jetzt));
    drawWebseite(node);
    refreshCanvas();
    scheduleSave();
    if (SF.selectedNode === node) refreshPropsPanel();
  }

  function buildRibbonShapesPropsHtml(node, obj) {
    let html = '';

    if (obj.type === 'shape') {
      const st = obj.shapeType;
      if (st === 'bracket') {
        html += fieldRibbonShapePicker('p_bracketStyle', BRACKET_STYLE_OPTIONS, obj.bracketStyle || 'curly-left');
      } else if (st === 'star') {
        html += fieldRibbonStarPoints('p_starPoints', obj.starPoints || 5);
      } else if (st === 'arrow') {
        html += fieldRibbonShapePicker('p_arrowStyle', ARROW_STYLE_OPTIONS, obj.arrowStyle || 'right');
        /* Spitze und Schaft in einer Zeile über die volle Breite (3.12.13, Urs 27.11.: «Mach die Regler in einer Zeile»). */
        html += '<div class="sf-arrow-sliders">'
          + fieldArrowRange('p_arrowHead', I.arrowHead || 'Spitze', 5, 95, obj.arrowHead || 40)
          + fieldArrowRange('p_arrowShaft', I.arrowShaft || 'Schaft', 5, 80, obj.arrowShaft || 30)
          + '</div>';
      } else if (st === 'speech-bubble') {
        html += fieldRibbonShapePicker('p_bubbleStyle', BUBBLE_STYLE_OPTIONS, obj.bubbleStyle || 'rect-left');
      }
      return html;
    }

    if (obj.type === 'image') {
      const isIcon = isIconObject(obj);
      const previewSrc = isIcon && obj.iconColor ? iconDisplaySrc(obj.src, obj.iconColor) : obj.src;
      const filename = assetFilenameFromSrc(obj.src);
      const isSvgAsset = isIcon || /\.svg$/i.test(filename);
      const previewClass = 'props-asset-preview' + (isSvgAsset ? ' props-asset-preview--svg' : '');
      html += '<div class="' + previewClass + '"><img src="' + previewSrc + '" alt=""></div>';
      if (isIcon) {
        html += fieldColor('p_iconColor', I.iconColor, obj.iconColor || defaultIconColor());
      }
      html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="replaceAssetBtn" style="width:100%;">' + I.replaceImage + '</button>';
      /* 4.19.0: ähnliche Bilder in der Medien-Bibliothek suchen und damit ersetzen. */
      html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="similarAssetBtn" style="width:100%; margin-top:8px;">' + escapeHtml(SF.mediathekConfig?.i18n?.similar || 'Ähnliche suchen …') + '</button>';
      html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="removeBgBtn" style="width:100%; margin-top:8px;">' + I.removeBackground + '</button>';
      html += '<div class="props-video-note" style="margin-top:8px;">' + I.removeBackgroundHint + '</div>';
      /* 4.4.0: in die Medienverwaltung speichern; stammt das Bild schon daraus (mediaRef mf:…), nur der Hinweis. */
      const mfI = boot.mfSave?.enabled ? boot.mfSave.i18n : null;
      if (mfI && filename) {
        html += /^mf:/.test(String(obj.mediaRef || ''))
          ? '<div class="props-video-note" style="margin-top:8px;">' + escapeHtml(mfI.already) + '</div>'
          : '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="saveToMfBtn" style="width:100%; margin-top:8px;">' + escapeHtml(mfI.button) + '</button>';
      }
      return html;
    }

    if (obj.type === 'table') {
      const zeilen = obj.rows.length;
      const spalten = obj.rows[0] ? obj.rows[0].length : 0;
      const prozent = (v) => Math.round(Math.max(0, Math.min(1, Number(v ?? 1))) * 100);
      /* Ein Farbfeld kann kein «durchsichtig» anzeigen: dann steht die erste
         Markenfarbe drin, und die Füllstärke entscheidet, ob man sie sieht. */
      const farbwert = (v) => (!v || v === 'transparent') ? defaultIconColor() : v;

      html += '<div class="props-video-note">' + escapeHtml((I.tableSizeHint || '{r} × {c}').replace('{r}', String(zeilen)).replace('{c}', String(spalten))) + '</div>';
      html += '<div style="display:flex; gap:6px; margin-top:8px;">'
        + tableBtn('tblRowAdd', I.tableRowAdd || '+ Zeile')
        + tableBtn('tblRowDel', I.tableRowDel || '− Zeile')
        + '</div>';
      html += '<div style="display:flex; gap:6px; margin-top:6px;">'
        + tableBtn('tblColAdd', I.tableColAdd || '+ Spalte')
        + tableBtn('tblColDel', I.tableColDel || '− Spalte')
        + '</div>';

      html += tableHead(I.tableSectionText || 'Text');
      html += fieldNumber('p_tblFontSize', escapeHtml(I.tableFontSize || 'Schriftgrösse'), obj.fontSize || 44);
      html += tableColorField('p_tblColor', I.tableTextColor || 'Textfarbe', obj.color || '#ffffff');

      html += tableHead(I.tableSectionHeader || 'Kopfzeile');
      html += tableCheck('p_tblHeader', I.tableHeaderRow || 'Kopfzeile hervorheben', obj.headerRow);
      if (obj.headerRow) {
        html += tableColorField('p_tblHeaderColor', I.tableHeaderColor || 'Schriftfarbe', obj.headerColor || obj.color || '#ffffff');
        html += tableColorField('p_tblHeaderFill', I.tableHeaderFill || 'Hintergrund', farbwert(obj.headerFill));
        html += fieldRange('p_tblHeaderFillOpacity', escapeHtml(I.tableFillStrength || 'Füllstärke'),
          (!obj.headerFill || obj.headerFill === 'transparent') ? 0 : prozent(obj.headerFillOpacity));
      }

      html += tableHead(I.tableSectionStripes || 'Zeilen abwechselnd');
      html += tableCheck('p_tblStripe', I.tableStripeRows || 'Zeilen abwechselnd färben', obj.stripeRows);
      if (obj.stripeRows) {
        html += tableColorField('p_tblStripeFill', I.tableStripeColor || 'Farbe', farbwert(obj.stripeFill));
        html += fieldRange('p_tblStripeOpacity', escapeHtml(I.tableFillStrength || 'Füllstärke'), prozent(obj.stripeOpacity));
      }

      html += tableHead(I.tableSectionBorder || 'Rahmen');
      html += tableColorField('p_tblBorderColor', I.tableBorderColor || 'Rahmenfarbe', obj.borderColor || '#ffffff');
      html += fieldNumber('p_tblBorderWidth', escapeHtml(I.tableBorderWidth || 'Rahmenstärke'), obj.borderWidth === undefined ? 2 : obj.borderWidth);

      html += '<div class="props-video-note" style="margin-top:10px;">' + escapeHtml(I.tableEditHint || 'Doppelklick in eine Zelle zum Schreiben, Tab springt zur nächsten.')
        + ' ' + escapeHtml(I.tableColDragHint || 'Die Linie zwischen zwei Spalten ziehen ändert die Spaltenbreite.') + '</div>';
      /* Eine eigene Hülle: in der schmalen Seitenleiste stünden Beschriftungen sonst
         mittig und die Felder halb so breit wie der Platz. */
      return '<div class="props-table-fields">' + html + '</div>';
    }

    if (obj.type === 'webseite') {
      return webseitePropsHtml(obj);
    }

    if (obj.type === 'datenfeld') {
      /* Datenfeld (4.15.0): Unterreiter Quelle | Format zeichnet sf-datenfeld.js (wirePropsPanel). */
      return '<div class="props-df" id="sfDfPanel"></div>';
    }

    if (obj.type === 'kalender') {
      /* Kalender (4.13): Unterreiter Quelle | Darstellung | Format zeichnet sf-kalender.js (wirePropsPanel). */
      return '<div class="props-kal" id="sfKalPanel"></div>';
    }

    if (obj.type === 'timeline') {
      html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="tlOpenTabBtn" style="width:100%;" title="'
        + escapeHtml((I.tl && I.tl.openHint) || '') + '">' + escapeHtml((I.tl && I.tl.open) || 'Zeitstrahl bearbeiten') + '</button>';
      return html;
    }

    if (obj.type === 'video' || obj.type === 'audio') {
      const isAudio = obj.type === 'audio';
      html += '<div class="props-video-note">' + I.mediaPlaceholderHint.replace(/\{type\}/g, isAudio ? I.mediaAudio : I.mediaVideo) + '</div>';
      if (obj.src) {
        html += '<div class="sf-vorhoer">'
          + '<button type="button" class="button hub-btn hub-btn--ghost hub-btn--sm sf-vorhoer-btn" id="vorhoerBtn" aria-label="' + escapeHtml(I.vorhoeren) + '" title="' + escapeHtml(I.vorhoeren) + '">&#9654;</button>'
          + '<input type="range" id="vorhoerPos" class="sf-vorhoer-pos" min="0" max="0" step="0.1" value="0" aria-label="' + escapeHtml(I.vorhoerenPos) + '" disabled>'
          + '<span id="vorhoerZeit" class="sf-vorhoer-zeit" aria-live="off">0:00 / &ndash;</span></div>';
      }
      html += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="replaceAssetBtn" style="width:100%;">' + (isAudio ? I.replaceAudio : I.replaceVideo) + '</button>';
      html += fieldSelectKV('p_playTrigger', I.playTrigger, PLAY_TRIGGER_OPTIONS, obj.playTrigger || 'manual');
      if ((obj.playTrigger || 'manual') === 'timed') {
        html += fieldNumber('p_playDelay', I.playDelay, obj.playDelay || 0);
      }
      html += '<label style="display:flex; align-items:center; gap:8px; margin-top:10px;"><input type="checkbox" id="p_hideControls" style="width:auto;" ' + (obj.hideControls ? 'checked' : '') + '> ' + I.hideControls + '</label>';
      html += '<label style="display:flex; align-items:center; gap:8px; margin-top:8px;"><input type="checkbox" id="p_loop" style="width:auto;" ' + (obj.loop ? 'checked' : '') + '> ' + I.loop + '</label>';
      html += '<label style="display:flex; align-items:center; gap:8px; margin-top:8px;"><input type="checkbox" id="p_keepPlaying" style="width:auto;" ' + (obj.keepPlaying ? 'checked' : '') + '> ' + I.keepPlaying + '</label>';
      html += '<div class="props-video-note">' + I.keepPlayingHint + '</div>';
      html += '<div class="props-video-note">' + I.playTriggerHint + '</div>';
      if (!isAudio) html += vzHtml(obj, 'vz');
    }

    return html;
  }

  /* ---------- Zeitleiste In/Out und Tempo (4.18.0) ----------
     Vorschau-Video (stumm) mit Positionsschieber, Bereich In–Out, Felder In/Out (mm:ss,f, tippbar), «In hier»/«Out hier»/
     «Zurücksetzen», Tempo als Stufen + frei. Felder vIn/vOut/vTempo (normVideoZeit); Standbild = Bild bei In. */
  const VID_POS = new Map();   // Schlüssel des Videos (vzZugriff) → zuletzt gezeigte Position der Zeitleiste (Befehle «In hier»/«Out hier»)
  const VZ_UHR = new Map();    // Schlüssel → Uhr des verzögerten Standbilds nach geändertem In

  /* Zugriff auf die Zeitfelder (4.18.1): Video-Objekt oder Hintergrund-Video der Folie, damit Zeitleiste, «In hier»/«Out hier»
     und Tempo für beide dieselben Funktionen nutzen. p = Kennungs-Vorsatz der Felder (vz im Reiter Format, vzh in Medien ›
     Hintergrund), damit beide Zeitleisten nebeneinander bestehen können. */
  function vidZeitZugriff(node) {
    return {
      p: 'vz', schluessel: 'n' + node._id,
      werte: () => normVideoZeit({ vIn: node.getAttr('vIn'), vOut: node.getAttr('vOut'), vTempo: node.getAttr('vTempo') }),
      schreiben: (vz) => {
        node.setAttr('vIn', vz.vIn || undefined);
        node.setAttr('vOut', vz.vOut === null ? undefined : vz.vOut);
        node.setAttr('vTempo', vz.vTempo === 1 ? undefined : vz.vTempo);
      },
      loop: () => !!node.getAttr('loop'),
      filter: () => normBildFilter(node.getAttr('bildFilter')),
      standbild: () => standbildFuerKnoten(node, true),
      oeffnen: () => setSideTab('format'),
    };
  }

  function hgZeitZugriff() {
    const slide = SF.slides[SF.currentIndex] || {};
    return {
      p: 'vzh', schluessel: 'hg:' + (slide.id || SF.currentIndex),
      werte: () => normVideoZeit(SF.currentBackground || {}),
      schreiben: (vz) => {
        const bg = Object.assign({}, SF.currentBackground);
        if (vz.vIn) bg.vIn = vz.vIn; else delete bg.vIn;
        if (vz.vOut !== null) bg.vOut = vz.vOut; else delete bg.vOut;
        if (vz.vTempo !== 1) bg.vTempo = vz.vTempo; else delete bg.vTempo;
        SF.currentBackground = bg;
        hgBuehneAktualisieren(bg);
      },
      loop: () => !!SF.currentBackground && SF.currentBackground.loop !== false,
      filter: () => normBildFilter((SF.currentBackground || {}).bildFilter),
      standbild: () => { const bg = SF.currentBackground; if (bg && bg.type === 'video' && bg.value) standbildFuerHg(bg.value, true); },
      oeffnen: () => { setSideTab('media'); setMediaSubtab('hintergrund'); },
    };
  }

  /** Ziel der Befehle «In hier»/«Out hier»: markiertes Video, sonst (nichts markiert) das Hintergrund-Video der Folie. */
  function vzBefehlZiel() {
    const n = SF.selectedNode;
    if (SF.selectedNodes.length === 1 && n && n.getAttr('objType') === 'video') return vidZeitZugriff(n);
    if (!(SF.selectedNodes || []).length && hgIstVideo()) return hgZeitZugriff();
    return null;
  }

  function hgIstVideo() {
    const bg = SF.currentBackground;
    return !!(bg && bg.type === 'video' && bg.value);
  }
  const VZ_PAUSE_SVG = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M9 5v14M15 5v14"/></svg>';

  function vzTempoText(t) {
    return String(t).replace('.', ',') + '×';
  }

  /** 4.21.0: Stand des vorbereiteten Hintergrund-Videos (Medien › Hintergrund): Vorbereitet ✓ · wird vorbereitet · Fehler; «Neu vorbereiten».
      Gilt für den gespeicherten Stand der Folie; läuft etwas, wird alle 5 s nachgefragt, solange das Feld sichtbar ist. */
  function vorbStandLaden(warten) {
    clearTimeout(SF.vorbUhr);
    SF.vorbUhr = setTimeout(() => {
      const box = document.getElementById('sf_vorb');
      if (!box) return;
      const folie = SF.currentIndex || 0;
      fetch('api.php?action=vorbereiten_stand&id=' + encodeURIComponent(SF.id) + '&folie=' + folie)
        .then((r) => r.json())
        .then((j) => { if (j && j.ok && document.getElementById('sf_vorb') === box && (SF.currentIndex || 0) === folie) vorbStandZeigen(box, j, folie); })
        .catch(() => {});
    }, warten || 0);
  }

  function vorbStandZeigen(box, j, folie) {
    const text = document.getElementById('sf_vorb_text');
    const knopf = document.getElementById('sf_vorb_neu');
    const st = j.stand || 'keine';
    box.hidden = st === 'keine';
    if (st === 'keine') return;
    let t = '';
    if (st === 'bereit') t = I.vorb_bereit || 'Vorbereitet ✓';
    else if (st === 'offen') t = I.vorb_offen || 'Wird beim Speichern vorbereitet';
    else if (st === 'wartet') t = I.vorb_wartet || 'Wird vorbereitet …';
    else if (st === 'laeuft') t = (I.vorb_laeuft || 'Wird vorbereitet … {p} %').replace('{p}', String(j.fortschritt || 0));
    else if (st === 'fehler') t = (I.vorb_fehler || 'Fehler: {f}').replace('{f}', j.fehler || '') + (j.weiter ? ' ' + (I.vorb_weiter || '(neuer Versuch folgt)') : '');
    text.textContent = t;
    text.classList.toggle('sf-vid-fehler', st === 'fehler');
    if (knopf) {
      knopf.hidden = !(st === 'bereit' || st === 'fehler');
      knopf.onclick = () => {
        knopf.disabled = true;
        window.SFEditor.flush().then(() => api('vorbereiten_neu', { folie: folie }))
          .then((r) => vorbStandZeigen(box, r, folie))
          .catch((e) => setSaveStatus(e.message, true))
          .finally(() => { knopf.disabled = false; });
      };
    }
    if (st === 'wartet' || st === 'laeuft') vorbStandLaden(5000);
  }

  /** p: Kennungs-Vorsatz (vz/vzh); obj: src, poster, vIn/vOut/vTempo. */
  function vzHtml(obj, p) {
    const id = (n) => p + '_' + n;
    const vz = normVideoZeit(obj);
    const aus = SF.canEdit ? '' : ' disabled';
    const tempoKnopf = (t) => {
      const on = Math.abs(t - vz.vTempo) < 0.001;
      return '<button type="button" class="format-toggle-btn' + (on ? ' active' : '') + '" role="radio" data-vz-tempo="' + t
        + '" aria-checked="' + (on ? 'true' : 'false') + '" tabindex="' + (on ? '0' : '-1') + '"' + aus + '>' + escapeHtml(vzTempoText(t)) + '</button>';
    };
    const knopf = (kid, label) => '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" id="' + kid + '"' + aus + '>' + escapeHtml(label) + '</button>';
    return '<div class="options-subtitle" id="' + id('titel') + '">' + escapeHtml(I.vz_title || 'Zeitleiste') + '</div>'
      + '<div class="sf-vz" role="group" aria-labelledby="' + id('titel') + '">'
      + '<div class="sf-vz-vorschau"><video class="sf-vz-video" id="' + id('video') + '" src="' + escapeHtml(obj.src || '') + '"'
      + (obj.poster ? ' poster="' + escapeHtml(obj.poster) + '"' : '') + ' preload="metadata" muted playsinline aria-hidden="true"></video></div>'
      + '<div class="sf-vz-leiste"><div class="sf-vz-schiene" aria-hidden="true"></div><div class="sf-vz-bereich" id="' + id('bereich') + '" aria-hidden="true"></div>'
      + '<input type="range" class="sf-vz-pos" id="' + id('pos') + '" min="0" max="0" step="0.01" value="0" aria-label="' + escapeHtml(I.vz_position || 'Position') + '">'
      /* 4.21.0 (Urs 30.11.: «Kannst du hier die In- und Out-Marker noch anzeigen?»): Marker bei In und Out, ziehbar; Tastatur über die Felder In/Out. */
      + '<span class="sf-vz-marke sf-vz-marke--in" id="' + id('m_in') + '" aria-hidden="true"' + (SF.canEdit ? '' : ' data-fest="1"') + '></span>'
      + '<span class="sf-vz-marke sf-vz-marke--out" id="' + id('m_out') + '" aria-hidden="true"' + (SF.canEdit ? '' : ' data-fest="1"') + '></span></div>'
      + '<div class="sf-vz-zeile">'
      + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm sf-vz-play" id="' + id('play') + '" aria-pressed="false" aria-label="' + escapeHtml(I.vz_play || 'Abspielen') + '" title="' + escapeHtml(I.vz_play || 'Abspielen') + '">' + hubSpriteIcon('play') + '</button>'
      + '<span class="sf-vz-jetzt" id="' + id('jetzt') + '">' + vzText(vz.vIn) + '</span><span class="sf-vz-dauer" id="' + id('dauer') + '"></span></div>'
      + '<div class="sf-vz-felder">'
      + '<div><label for="' + id('in') + '">' + escapeHtml(I.vz_in || 'In') + '</label><input type="text" id="' + id('in') + '" inputmode="decimal" autocomplete="off" spellcheck="false" value="' + escapeHtml(vzText(vz.vIn)) + '"' + aus + '></div>'
      + '<div><label for="' + id('out') + '">' + escapeHtml(I.vz_out || 'Out') + '</label><input type="text" id="' + id('out') + '" inputmode="decimal" autocomplete="off" spellcheck="false" value="' + escapeHtml(vz.vOut === null ? '' : vzText(vz.vOut)) + '"' + aus + '></div>'
      + '</div>'
      + '<div class="props-transfer-row sf-vz-knoepfe">' + knopf(id('in_hier'), I.vz_in_here || 'In hier') + knopf(id('out_hier'), I.vz_out_here || 'Out hier')
      + knopf(id('reset'), I.vz_reset || 'Zurücksetzen') + '</div>'
      + '<div class="options-subtitle" id="' + id('tempo_titel') + '">' + escapeHtml(I.vz_tempo || 'Tempo') + '</div>'
      + '<div class="format-toggle-group sf-vz-tempi" id="' + id('tempi') + '" role="radiogroup" aria-labelledby="' + id('tempo_titel') + '">' + VZ_TEMPI.map(tempoKnopf).join('') + '</div>'
      + '<div><label for="' + id('tempo') + '">' + escapeHtml(I.vz_tempo_free || 'Tempo frei') + '</label><input type="number" id="' + id('tempo') + '" min="0.25" max="2" step="0.05" value="' + vz.vTempo + '" data-hub-step' + aus + '></div>'
      + '</div>';
  }

  /** Werte der Zeitfelder setzen (Neutralwerte entfallen), Bühne/Speichern; In geändert → neues Standbild (verzögert).
      zz: vidZeitZugriff/hgZeitZugriff. */
  function vzSetzen(zz, neu) {
    const alt = zz.werte();
    const vz = normVideoZeit(Object.assign({}, alt, neu));
    zz.schreiben(vz);
    scheduleSave();
    if (vz.vIn !== alt.vIn && SF.canEdit) {
      clearTimeout(VZ_UHR.get(zz.schluessel));
      VZ_UHR.set(zz.schluessel, setTimeout(() => { VZ_UHR.delete(zz.schluessel); zz.standbild(); }, 600));
    }
    return vz;
  }

  /** Befehle «In hier»/«Out hier» (Menüband/Kürzel und Knöpfe): Position der Zeitleiste des Videos (Objekt oder Hintergrund). */
  function vzHier(zz, teil) {
    if (!SF.canEdit || !zz) return false;
    const v = document.getElementById(zz.p + '_video');
    const t = v && v.dataset.sfVzNode === zz.schluessel ? v.currentTime : VID_POS.get(zz.schluessel);
    if (!Number.isFinite(t)) {
      /* Zeitleiste noch nicht offen: Reiter mit der Zeitleiste zeigen, Position dort wählen. */
      zz.oeffnen();
      setSaveStatus(I.vz_pick_position || 'Position in der Zeitleiste wählen', true);
      return true;
    }
    const w = zz.werte();
    if (teil === 'in') {
      vzSetzen(zz, { vIn: t, vOut: (w.vOut !== null && t >= w.vOut - 0.04) ? null : w.vOut });
    } else {
      if (t <= w.vIn + 0.04) { setSaveStatus(I.vz_out_before_in || 'Out muss nach In liegen', true); return true; }
      vzSetzen(zz, { vOut: t });
    }
    const z = SF.vzZeichner && SF.vzZeichner[zz.p];
    if (typeof z === 'function') z();
    return true;
  }

  function wireVideoZeit(zz) {
    const el = (n) => document.getElementById(zz.p + '_' + n);
    const v = el('video');
    if (!v) return;
    v.dataset.sfVzNode = zz.schluessel;
    const pos = el('pos');
    const jetzt = el('jetzt');
    const dauer = el('dauer');
    const bereich = el('bereich');
    const inF = el('in');
    const outF = el('out');
    const playBtn = el('play');
    const tempoF = el('tempo');
    let D = 0;
    const werte = zz.werte;
    if ('preservesPitch' in v) v.preservesPitch = true;
    /* Filter wie auf der Folie auch in der Vorschau (ohne Ausschnitt, damit In/Out am ganzen Bild gewählt wird). */
    const f = zz.filter();
    if (f) v.style.filter = bildFilterCss(f, '0px').replace(/\s*blur\([^)]*\)/, '') || 'none';
    const mIn = el('m_in');
    const mOut = el('m_out');
    /* 4.21.0: Bereich In–Out und Marker zeichnen (auch während des Ziehens mit vorläufigen Werten). */
    const markenZeichnen = (vIn, ende) => {
      if (!(D > 0)) return;
      bereich.style.left = (vIn / D * 100) + '%';
      bereich.style.width = (Math.max(0, ende - vIn) / D * 100) + '%';
      [[mIn, vIn, (I.vz_in || 'In') + ' ' + vzText(vIn)], [mOut, ende, (I.vz_out || 'Out') + ' ' + vzText(ende)]].forEach(([m, t, txt]) => {
        if (!m) return;
        m.style.left = (t / D * 100) + '%';
        m.title = txt;
        m.classList.add('is-sichtbar');
      });
    };
    const zeichnen = () => {
      const w = werte();
      const ende = w.vOut === null ? D : w.vOut;
      markenZeichnen(w.vIn, ende);
      if (document.activeElement !== inF) { inF.value = vzText(w.vIn); inF.classList.remove('is-invalid'); inF.removeAttribute('aria-invalid'); }
      if (document.activeElement !== outF) { outF.value = w.vOut === null ? '' : vzText(w.vOut); outF.classList.remove('is-invalid'); outF.removeAttribute('aria-invalid'); }
      outF.placeholder = D > 0 ? vzText(D) : '';
      if (document.activeElement !== tempoF) tempoF.value = String(w.vTempo);
      el('tempi').querySelectorAll('[data-vz-tempo]').forEach((b) => {
        const on = Math.abs(Number(b.dataset.vzTempo) - w.vTempo) < 0.001;
        b.classList.toggle('active', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        b.tabIndex = on ? 0 : -1;
      });
      v.playbackRate = w.vTempo;
    };
    SF.vzZeichner = SF.vzZeichner || {};
    SF.vzZeichner[zz.p] = () => { if (el('video') === v) zeichnen(); };
    const stelle = (t) => {
      const z = Math.max(0, D > 0 ? Math.min(D, t) : t);
      try { v.currentTime = z; } catch (e) { /* Metadaten fehlen noch */ }
      pos.value = String(z);
      jetzt.textContent = vzText(z);
      VID_POS.set(zz.schluessel, z);
    };
    v.addEventListener('loadedmetadata', () => {
      D = Number.isFinite(v.duration) ? v.duration : 0;
      pos.max = String(D);
      dauer.textContent = D > 0 ? ' / ' + vzText(D) : '';
      stelle(VID_POS.has(zz.schluessel) ? VID_POS.get(zz.schluessel) : werte().vIn);
      zeichnen();
    });
    v.addEventListener('error', () => { dauer.textContent = ' · ' + (I.vz_load_failed || 'Video nicht lesbar'); });
    v.addEventListener('timeupdate', () => {
      const w = werte();
      if (!v.paused && w.vOut !== null && v.currentTime >= w.vOut) {
        if (zz.loop()) v.currentTime = w.vIn;
        else v.pause();
      }
      pos.value = String(v.currentTime);
      jetzt.textContent = vzText(v.currentTime);
      VID_POS.set(zz.schluessel, v.currentTime);
    });
    const knopfStand = () => {
      const laeuft = !v.paused;
      playBtn.setAttribute('aria-pressed', laeuft ? 'true' : 'false');
      const label = laeuft ? (I.vz_pause || 'Anhalten') : (I.vz_play || 'Abspielen');
      playBtn.setAttribute('aria-label', label);
      playBtn.title = label;
      playBtn.innerHTML = laeuft ? VZ_PAUSE_SVG : hubSpriteIcon('play');
    };
    v.addEventListener('play', knopfStand);
    v.addEventListener('pause', knopfStand);
    playBtn.addEventListener('click', () => {
      if (!v.paused) { v.pause(); return; }
      const w = werte();
      if (v.currentTime < w.vIn - 0.05 || (w.vOut !== null && v.currentTime >= w.vOut - 0.02)) stelle(w.vIn);
      v.playbackRate = w.vTempo;
      const p = v.play();
      if (p && p.catch) p.catch(() => {});
    });
    pos.addEventListener('input', () => stelle(Number(pos.value) || 0));
    if (!SF.canEdit) return;
    const feldFehler = (el, fehler) => {
      el.classList.toggle('is-invalid', fehler);
      if (fehler) el.setAttribute('aria-invalid', 'true');
      else el.removeAttribute('aria-invalid');
    };
    inF.addEventListener('change', () => {
      const roh = inF.value.trim();
      const t = roh === '' ? 0 : vzLesen(roh);
      if (t === null || (D > 0 && t >= D)) { feldFehler(inF, true); return; }
      feldFehler(inF, false);
      const w = werte();
      vzSetzen(zz, { vIn: t, vOut: (w.vOut !== null && t >= w.vOut - 0.04) ? null : w.vOut });
      stelle(t);
      inF.blur();
      zeichnen();
    });
    outF.addEventListener('change', () => {
      const roh = outF.value.trim();
      if (roh === '') { feldFehler(outF, false); vzSetzen(zz, { vOut: null }); zeichnen(); return; }
      const t = vzLesen(roh);
      if (t === null || t <= werte().vIn + 0.04) { feldFehler(outF, true); return; }
      feldFehler(outF, false);
      vzSetzen(zz, { vOut: D > 0 && t >= D ? null : t });
      stelle(t);
      outF.blur();
      zeichnen();
    });
    [inF, outF].forEach((el) => el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); el.dispatchEvent(new Event('change')); }
    }));
    /* 4.21.0: Marker ziehen — vorläufig zeichnen, beim Loslassen einmal setzen (ein Schritt Rückgängig). */
    [[mIn, 'in'], [mOut, 'out']].forEach(([m, teil]) => {
      if (!m) return;
      let zieht = false;
      let t = 0;
      const zeit = (e) => {
        const r = pos.getBoundingClientRect();
        const w = werte();
        const roh = r.width > 0 ? (e.clientX - r.left) / r.width * D : 0;
        return teil === 'in'
          ? Math.max(0, Math.min(roh, (w.vOut === null ? D : w.vOut) - 0.05))
          : Math.max(w.vIn + 0.05, Math.min(D, roh));
      };
      m.addEventListener('pointerdown', (e) => {
        if (!(D > 0) || e.button !== 0) return;
        e.preventDefault();
        zieht = true;
        t = zeit(e);
        try { m.setPointerCapture(e.pointerId); } catch (err) { /* älterer Browser */ }
        m.classList.add('is-aktiv');
      });
      m.addEventListener('pointermove', (e) => {
        if (!zieht) return;
        t = zeit(e);
        const w = werte();
        if (teil === 'in') { markenZeichnen(t, w.vOut === null ? D : w.vOut); inF.value = vzText(t); }
        else { markenZeichnen(w.vIn, t); outF.value = vzText(t); }
        stelle(t);
      });
      const fertig = () => {
        if (!zieht) return;
        zieht = false;
        m.classList.remove('is-aktiv');
        if (teil === 'in') vzSetzen(zz, { vIn: Math.round(t * 1000) / 1000 });
        else vzSetzen(zz, { vOut: t >= D - 0.02 ? null : Math.round(t * 1000) / 1000 });
        zeichnen();
      };
      m.addEventListener('pointerup', fertig);
      m.addEventListener('pointercancel', fertig);
    });
    el('in_hier')?.addEventListener('click', () => vzHier(zz, 'in'));
    el('out_hier')?.addEventListener('click', () => vzHier(zz, 'out'));
    el('reset')?.addEventListener('click', () => {
      vzSetzen(zz, { vIn: 0, vOut: null });
      stelle(0);
      zeichnen();
    });
    const tempoSetzen = (t) => {
      const w = vzSetzen(zz, { vTempo: t });
      v.playbackRate = w.vTempo;
      zeichnen();
    };
    bfOptionsGruppe(el('tempi'), 'data-vz-tempo', (t) => tempoSetzen(Number(t)));
    tempoF.addEventListener('change', () => {
      const t = Number(String(tempoF.value).replace(',', '.'));
      if (!Number.isFinite(t) || t < 0.25 || t > 2) { feldFehler(tempoF, true); return; }
      feldFehler(tempoF, false);
      tempoSetzen(t);
    });
  }

  function syncRibbonObjectShapes(node) {
    const group = document.getElementById('ribbonObjectShapesGroup');
    const panel = document.getElementById('ribbonObjectShapesPanel');
    if (!group || !panel) return;
    if (!node || SF.selectedNodes.length !== 1 || isObjectGroup(node)) {
      group.hidden = true;
      panel.innerHTML = '';
      return;
    }
    const obj = nodeToObject(node);
    if (obj.type === 'text') {
      /* Dynamisches Textfeld (4.17.0): Marken-Knöpfe zeichnet sf-dyntext.js (wirePropsPanel). */
      group.hidden = !(obj.dyn && window.SfDynText);
      panel.innerHTML = group.hidden ? '' : '<div class="props-dyn" id="sfDynPanel"></div>';
      return;
    }
    const html = buildRibbonShapesPropsHtml(node, obj);
    if (!html) {
      group.hidden = true;
      panel.innerHTML = '';
      return;
    }
    /* 4.21.2 (Urs 30.11. «UI beachten»): Kalender/Datenfeld/Webseite tragen ihren Namen statt «Formen». */
    const titel = group.querySelector('.ribbon-group-label');
    if (titel) {
      if (!titel.dataset.formen) titel.dataset.formen = titel.textContent;
      const namen = { kalender: I.typeKalender || 'Kalender', datenfeld: I.typeDatenfeld || 'Datenfeld', webseite: (I.ws && I.ws.type) || 'Webseite' };
      titel.textContent = namen[obj.type] || titel.dataset.formen;
    }
    group.hidden = false;
    panel.innerHTML = html;
  }

  const LOCK_ICON_OPEN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.75-1.5"/></svg>';
  const LOCK_ICON_CLOSED = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
  /* Canva-Stil: Pfeil über/unter Linie(n) */
  const ICON_LAYER_UP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v10"/><path d="M8 8l4-4 4 4"/><path d="M5 18h14"/></svg>';
  const ICON_LAYER_DOWN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 6h14"/><path d="M12 10v10"/><path d="M8 16l4 4 4-4"/></svg>';
  const ICON_LAYER_TOP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v9"/><path d="M8 7l4-4 4 4"/><path d="M5 15h14"/><path d="M5 19h14"/></svg>';
  const ICON_LAYER_BOTTOM = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 5h14"/><path d="M5 9h14"/><path d="M12 12v9"/><path d="M8 17l4 4 4-4"/></svg>';
  const ICON_POSITION_COPY = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>';
  const ICON_POSITION_PASTE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="4" width="8" height="4" rx="1"/><path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="10" y="11" width="6" height="6" rx="1"/></svg>';

  function ribbonPositionTallBtn({ id, className, attrs, icon, label, title, disabled }) {
    return '<button type="button" class="ribbon-btn ribbon-btn-tall' + (className ? ' ' + className : '') + '"' +
      (id ? ' id="' + id + '"' : '') +
      (attrs ? ' ' + attrs : '') +
      (disabled ? ' disabled' : '') +
      ' title="' + escapeHtml(title || label) + '" aria-label="' + escapeHtml(title || label) + '">' +
      icon +
      '<span class="ribbon-btn-label">' + escapeHtml(label) + '</span>' +
      '</button>';
  }

  function fieldRibbonNum(id, label, value) {
    return '<label class="ribbon-position-field" for="' + id + '">' +
      '<span class="ribbon-position-field-label">' + escapeHtml(label) + '</span>' +
      '<input type="number" id="' + id + '" value="' + value + '" aria-label="' + escapeHtml(label) + '">' +
      '</label>';
  }

  function buildRibbonCoordsHtml(node, obj, isText) {
    const wLabel = I.width || 'B';
    const hLabel = I.height || 'H';
    const rotLabel = I.rotationShort || I.rotation || '°';
    let html = '<div class="ribbon-position-coords">';
    html += '<div class="ribbon-position-coords-row ribbon-position-coords-row--size">';
    html += fieldRibbonNum('p_w', wLabel, obj.w);
    if (!isText) {
      html += fieldRibbonNum('p_h', hLabel, obj.h);
      html += '<div class="ribbon-position-lock-cell">' +
        '<button type="button" id="aspectLockBtn" class="aspect-lock-btn" title="' + escapeHtml(I.aspectLock) + '">' +
        (node.getAttr('aspectLocked') ? LOCK_ICON_CLOSED : LOCK_ICON_OPEN) + '</button></div>';
    }
    html += '</div>';
    html += '<div class="ribbon-position-coords-row ribbon-position-coords-row--place">';
    html += fieldRibbonNum('p_x', 'X', obj.x);
    html += fieldRibbonNum('p_y', 'Y', obj.y);
    html += fieldRibbonNum('p_rotation', rotLabel, obj.rotation || 0);
    html += '</div></div>';
    return html;
  }

  function buildRibbonGroupCoordsHtml(obj) {
    const countLabel = (I.groupChildCount || '{n} Objekte').replace('{n}', String((obj.children || []).length));
    const rotLabel = I.rotationShort || I.rotation || '°';
    let html = '<div class="ribbon-position-coords">';
    html += '<div class="ribbon-position-coords-row ribbon-position-coords-row--group">';
    html += '<span class="ribbon-position-group-badge" title="' + escapeHtml(countLabel) + '">' + escapeHtml(countLabel) + '</span>';
    html += fieldRibbonNum('p_x', 'X', obj.x);
    html += fieldRibbonNum('p_y', 'Y', obj.y);
    html += fieldRibbonNum('p_rotation', rotLabel, obj.rotation || 0);
    html += '<label class="ribbon-position-field ribbon-position-field-range" for="p_opacity">' +
      '<span class="ribbon-position-field-label">%</span>' +
      '<input type="range" id="p_opacity" min="0" max="100" value="' + Math.round((obj.opacity || 1) * 100) + '" data-hub-range data-hub-range-unit="%" aria-label="%">' +
      '</label>';
    html += '</div></div>';
    return html;
  }

  function buildRibbonLayerHtml() {
    const layers = [
      ['up', I.layerUp, ICON_LAYER_UP],
      ['down', I.layerDown, ICON_LAYER_DOWN],
      ['front', I.layerFront, ICON_LAYER_TOP],
      ['back', I.layerBack, ICON_LAYER_BOTTOM],
    ];
    return '<div class="position-action-grid">' + layers.map(([action, label, icon]) =>
      positionActionBtnHtml({
        attrs: 'data-layer="' + action + '"',
        icon,
        label,
        title: label,
      })
    ).join('') + '</div>';
  }

  function buildRibbonPositionTransferHtml() {
    const canPaste = !!SF.positionClipboard;
    return '<div class="position-action-grid position-action-grid--2">' +
      positionActionBtnHtml({
        id: 'copyPositionBtn',
        icon: ICON_POSITION_COPY,
        label: I.positionCopyShort || I.positionCopy,
        title: I.positionCopy,
      }) +
      positionActionBtnHtml({
        id: 'pastePositionBtn',
        icon: ICON_POSITION_PASTE,
        label: I.positionPasteShort || I.positionPaste,
        title: I.positionPaste,
        disabled: !canPaste,
      }) +
      '</div>';
  }

  function buildRibbonPositionPanelHtml(node, obj) {
    const isText = obj.type === 'text';
    const isGroup = isObjectGroup(node);
    let html = '';
    /* Canva-Reihenfolge: Anordnen → Ausrichten → Erweitert → Übertragen */
    if (!isGroup && !isText) {
      html += ribbonPropsSection('', buildRibbonLayerHtml());
    }
    html += ribbonPropsSection(I.alignToSlide || I.positionAlign, alignGridRibbonHtml());
    if (isGroup) {
      html += ribbonPropsSection(I.advanced || I.positionSize, buildRibbonGroupCoordsHtml(obj));
    } else {
      html += ribbonPropsSection(I.advanced || I.positionSize, buildRibbonCoordsHtml(node, obj, isText));
    }
    html += ribbonPropsSection(I.positionTransfer || I.positionCopy, buildRibbonPositionTransferHtml());
    return html;
  }

  function renderPositionPanel(node) {
    const panel = document.getElementById('propsPositionPanel');
    if (!panel) return;
    if (!node || SF.selectedNodes.length !== 1) {
      panel.innerHTML = propsPanelEmptyHtml();
      return;
    }
    const obj = nodeToObject(node);
    panel.innerHTML = '<div class="ribbon-props-sections ribbon-position-sections">' +
      buildRibbonPositionPanelHtml(node, obj) + '</div>';
  }

  /** Schritt-Nummer mit «Mit vorherigem» / «Nach vorherigem». */
  function effektSchrittHtml(id, wert, texte) {
    const t = texte || {};
    const mitTitel = t.mitTitel || I.animWithPrevHint || 'Gleichzeitig mit dem letzten Schritt dieser Folie';
    const nachTitel = t.nachTitel || I.animAfterPrevHint || 'Ein Klick nach dem letzten Schritt dieser Folie';
    /* ‹ Nummer › über den Hub-Baustein HubNumberStep (3.12.14, vorher Eigenbau 3.12.11). */
    return '<div><label for="' + id + '">' + escapeHtml(I.animStep || 'Schritt (Klick-Nr.)') + '</label>'
      + '<input type="number" id="' + id + '" min="1" step="1" value="' + (parseInt(wert, 10) || 1) + '" data-hub-step aria-label="'
      + escapeHtml(I.animStep || 'Schritt (Klick-Nr.)') + '"></div>'
      + '<div class="props-transfer-row props-fx-row">'
      + '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + id + '_mit" title="'
      + escapeHtml(mitTitel) + '">' + hubSpriteIcon('link') + '<span>' + escapeHtml(t.mit || I.animWithPrev || 'Mit vorherigem') + '</span></button>'
      + '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + id + '_nach" title="'
      + escapeHtml(nachTitel) + '">' + hubSpriteIcon('play') + '<span>' + escapeHtml(t.nach || I.animAfterPrev || 'Nach vorherigem') + '</span></button>'
      + '</div>';
  }


  /** Abschnitt «Ausblenden» im Effekte-Reiter. */
  function buildExitPropsHtml(node) {
    const ex = nodeExit(node);
    let html = fieldIconPicker('p_exit', escapeHtml(I.exitEffect || 'Effekt'), EXIT_ANIMATIONS, ex ? ex.type : 'none', 'effect-icon-grid anim-icon-grid');
    if (ex) {
      /* Start (4.12.0): Beim Klicken = Schritt wie bisher; mit/nach (auch mit Bezug) = ohne Klick an seinem Platz in der Reihenfolge. */
      html += ausStartHtml('p_exitStart', 'p_exitVerz', node, ex, false);
    }
    if (ex && ex.start === 'klick') {
      /* Ausblenden (Urs 27.11.: «müsste das hier nicht ‹mit nächstem› sein?»): «Mit nächstem» = zusammen mit dem nächsten
         Einblenden eines anderen Objekts (tauscht beide mit einem Klick), «Beim nächsten Klick» = ein Klick nach dem eigenen Einblenden. */
      html += effektSchrittHtml('p_exitOrder', ex.order, {
        mit: 'Mit nächstem',
        mitTitel: 'Gleichzeitig mit dem nächsten Objekt, das danach eingeblendet wird',
        nach: 'Beim nächsten Klick',
        nachTitel: 'Ein Klick nach dem eigenen Einblenden',
      });
      html += fxSelectPairHtml(
        { id: 'p_exitDuration', icon: 'clock', label: I.animDuration, options: ANIM_DURATION_OPTIONS, value: ex.duration },
        { id: 'p_exitAuto', icon: 'refresh', label: I.animAutostart, options: ANIM_AUTOSTART_OPTIONS, value: ex.auto }
      );
      html += '<div class="props-video-note">' + escapeHtml(I.exitHint
        || 'Das Objekt verschwindet bei diesem Schritt. Hat ein anderes Objekt dieselbe Nummer beim Einblenden, tauscht ein Klick die beiden.') + '</div>';
    } else if (ex) {
      html += '<div class="props-fx-row props-fx-selects">' + fieldSelectKV('p_exitDuration', hubSpriteIcon('clock') + '<span>' + I.animDuration + '</span>',
        ANIM_DURATION_OPTIONS, ex.duration) + '</div>';
      html += '<div class="props-video-note">' + escapeHtml(I.exitOhneKlickHint
        || 'Ohne Klick: das Ausblenden läuft an seinem Platz im Reiter Reihenfolge, ein automatischer Folienwechsel wartet darauf.') + '</div>';
    }
    return html;
  }

  /**
   * Start und Verzögerung eines Ausblendens (4.12.0), auch fürs Ende einer Text-Animation (Reiter Text).
   * ohneText: erster Wert «Ohne Platz» (Ende nach Anzeigedauer bzw. zum Folienwechsel), dann ohne «Beim Klicken».
   */
  function ausStartHtml(idStart, idVerz, node, ex, ohneText, imTextReiter) {
    const wert = ex ? startWert(ex.start, ex.bezug) : 'ohne';
    const vzText = I.taVerzoegerung || 'Verzögerung (s)';
    let html = '<div class="props-fx-row props-fx-selects">'
      + fieldSelectKV(idStart, escapeHtml(imTextReiter ? (I.taEndeStartLabel || 'Ausblenden – Start') : (I.exitStart || 'Start')), startOptionen(node, !ohneText, ohneText || ''), escapeHtml(wert));
    if (ex && ex.start !== 'klick') {
      html += '<div><label for="' + idVerz + '">' + escapeHtml(vzText) + '</label>'
        + '<input type="number" id="' + idVerz + '" min="0" max="60" step="0.1" value="' + (ex.verzoegerung || 0) + '" data-hub-step aria-label="'
        + escapeHtml(vzText) + '"></div>';
    }
    return html + '</div>';
  }

  /** Reiter «Text» (4.5.0/4.7.0), nur bei Textobjekten: Effekt, Start, Ende, darunter die Betonung. */
  function buildTextAnimHtml(ta, obj, taNode) {
    const opts = (werte, texte) => werte.map((v) => ({ value: v, label: escapeHtml((texte && texte[v]) || v) }));
    const mitEffekt = !!ta && ta.effekt !== 'keiner';
    let html = fieldIconPicker('p_textAnim', escapeHtml(I.textAnim || 'Text-Animation'), TEXT_ANIMATIONS, mitEffekt ? ta.effekt : 'none', 'effect-icon-grid anim-icon-grid');
    if (mitEffekt) {
      html += fieldKachelWahl('p_taWann', escapeHtml(I.taWann || 'Animieren'),
          ['beide', 'anfang', 'ende'].map((v) => ({ value: v, label: (I.taWannOpt && I.taWannOpt[v]) || v, icon: TA_WANN_ICONS[v] })), ta.wann, 3)
        + fieldKachelWahl('p_taEinheit', escapeHtml(I.taEinheit || 'Schreibstil'),
          ['zeichen', 'wort', 'zeile'].map((v) => ({ value: v, label: (I.taEinheitOpt && I.taEinheitOpt[v]) || v, icon: TA_EINHEIT_ICONS[v] })), ta.einheit, 3);
      if (TA_RICHTUNGEN[ta.effekt]) {
        /* 4.20.3 (Urs 30.11.: «Mach Richtungen auch als Schaltfläche»): Kacheln wie «Animieren»/«Schreibstil». */
        html += fieldKachelWahl('p_taRichtung', escapeHtml(I.taRichtung || 'Richtung'),
          TA_RICHTUNGEN[ta.effekt].map((v) => ({ value: v, label: (I.taRichtungOpt && I.taRichtungOpt[v]) || v, icon: TA_RICHTUNG_ICONS[v] || '' })), ta.richtung, 3);
      }
    }
    if (ta) {
      const tempoText = I.taTempo || 'Geschwindigkeit';
      html += '<div><label for="p_taTempo">' + escapeHtml(tempoText) + '</label>'
        + '<input type="range" id="p_taTempo" min="1" max="10" step="1" value="' + ta.tempo + '" data-hub-range aria-label="' + escapeHtml(tempoText) + '"></div>';
    }
    if (taMitAnfang(ta)) {
      const vzText = I.taVerzoegerung || 'Verzögerung (s)';
      html += '<div class="props-fx-row props-fx-selects">'
        + fieldSelectKV('p_taStart', escapeHtml(I.taStartLabel || 'Einblenden – Start'), startOptionen(taNode, true, ''), escapeHtml(startWert(ta.start, ta.bezug)))
        + '<div><label for="p_taVerz">' + escapeHtml(vzText) + '</label>'
        + '<input type="number" id="p_taVerz" min="0" max="60" step="0.1" value="' + (ta.verzoegerung || 0) + '" data-hub-step aria-label="'
        + escapeHtml(vzText) + '"></div>'
        + '</div>';
    }
    if (mitEffekt && ta.wann !== 'anfang' && taNode) {
      /* Start des Endes (4.12.0): eigener Platz in der Reihenfolge (Ausblenden animExit) oder «Ohne Platz» (Anzeigedauer/Folienwechsel);
         ohne Platz nur, wenn das Ende von selbst läuft (sonst legt taFolgen den Ausblende-Schritt an). */
      const aaEl = document.getElementById('autoAdvanceInput');
      const vonSelbst = !!ta.dauer || (aaEl && (parseInt(aaEl.value, 10) || 0) > 0);
      const ex = nodeExit(taNode);
      html += ausStartHtml('p_taEndeStart', 'p_taEndeVerz', taNode, ex && (ex.start !== 'klick' || !vonSelbst) ? ex : null,
        vonSelbst ? (I.taEndeAutomatisch || 'Automatisch (nach Anzeigedauer bzw. vor dem Folienwechsel)') : '', true);
    }
    if (mitEffekt && ta.wann !== 'anfang') {
      html += toggleRow('id="p_taUmkehren"', !!ta.umkehren, I.taUmkehren || 'Beim Ausblenden umkehren');
      const dauerText = I.taDauer || 'Anzeigedauer (s)';
      html += '<div><label for="p_taDauer">' + escapeHtml(dauerText) + '</label>'
        + '<input type="number" id="p_taDauer" min="0" max="600" step="0.5" value="' + (ta.dauer || 0) + '" data-hub-step aria-label="'
        + escapeHtml(dauerText) + '"></div>'
        + '<div class="props-video-note">' + escapeHtml(I.taDauerHint || '0 = bis zum Folienwechsel bzw. Klick') + '</div>';
      html += '<div class="props-video-note">' + escapeHtml(ta.dauer
        ? (I.taEndeDauerHint || 'Das Ende läuft nach der Anzeigedauer von selbst, bei automatischem Folienwechsel spätestens zum Wechsel.')
        : (I.taEndeHint || 'Das Ende läuft beim Ausblende-Schritt (Reiter Ausblenden), bei automatischem Folienwechsel von selbst davor.')) + '</div>';
    }
    html += '<div class="props-fx-row props-fx-selects">'
      + fieldSelectKV('p_taBetonung', escapeHtml(I.taBetonung || 'Betonung'), opts(['keine'].concat(TA_BETONUNGEN), I.taBetonungOpt), (ta && ta.betonung) || 'keine')
      + '</div>';
    if (ta && ta.betonung) {
      html += '<div class="props-video-note">' + escapeHtml(I.taBetonungHint || 'Läuft immer wieder, solange der Text steht (nach dem Anfang bis zum Ende).') + '</div>';
    }
    return html;
  }

  function buildEffectPropsHtml(node, obj, isText) {
    const ta = isText ? normTextAnim(obj.textAnim, obj.animType) : null;
    const taIn = taMitAnfang(ta);
    let html = taIn ? '' : fieldIconPicker('p_anim', I.effect, ANIMATIONS, obj.animType || 'none', 'effect-icon-grid anim-icon-grid');
    if (taIn) {
      html += '<div class="props-video-note">' + escapeHtml(I.taImReiterText || 'Dieser Text hat eine Text-Animation (Reiter «Text»).') + '</div>';
    }
    html += propsTransferRowHtml('copyAnimationBtn', 'pasteAnimationBtn', I.animationCopy, I.animationPaste, !!SF.animationClipboard, ['files', 'inbox']);
    if ((obj.animType || 'none') !== 'none') {
      html += effektSchrittHtml('p_animOrder', obj.animOrder || 1);
      if (taIn) {
        html += '<div class="props-fx-row props-fx-selects">' + fieldSelectKV('p_animAuto', hubSpriteIcon('refresh') + '<span>' + I.animAutostart + '</span>',
          ANIM_AUTOSTART_OPTIONS, obj.animAutoAdvance || 0) + '</div>';
      } else {
        html += fxSelectPairHtml(
          { id: 'p_animDuration', icon: 'clock', label: I.animDuration, options: ANIM_DURATION_OPTIONS, value: obj.animDuration || 0 },
          { id: 'p_animAuto', icon: 'refresh', label: I.animAutostart, options: ANIM_AUTOSTART_OPTIONS, value: obj.animAutoAdvance || 0 }
        );
      }
      if (isText && !ta && !normTextForm(obj.textForm)) {   // Text im Bogen (4.8.0): keine Zeilen einzeln
        html += toggleRow('id="p_animPerLine"', !!obj.animPerLine, I.animPerLine);
        html += '<div class="props-video-note">' + I.animPerLineHint + '</div>';
      }
      html += '<div class="props-video-note">' + I.animHint + '</div>';
    }
    return html;
  }

  function applyTextTemplateToNode(node, t) {
    if (!node || !t) return;
    node.fontFamily(t.fontFamily || 'Open Sans');
    if ((SF.textTemplates || []).indexOf(t) !== -1) node.setAttr('styleId', t.id);   // 4.42.0: Verknüpfung mit dem Stil des Set-Designs (nur echte Stile, nicht eingefügte Werte)
    node.fontSize(t.fontSize || 32);
    node.fill(t.color || '#ffffff');
    node.align(t.align || 'left');
    const styleParts = [];
    if (t.italic) styleParts.push('italic');
    if (t.fontWeight === 'bold') styleParts.push('bold');
    node.fontStyle(styleParts.length ? styleParts.join(' ') : 'normal');
    const decoParts = [];
    if (t.underline) decoParts.push('underline');
    if (t.strikethrough) decoParts.push('line-through');
    node.textDecoration(decoParts.length ? decoParts.join(' ') : '');
    node.setAttr('fontWeight', t.fontWeight === 'bold' ? 'bold' : 'normal');
    node.setAttr('italic', !!t.italic);
    node.setAttr('underline', !!t.underline);
    node.setAttr('strikethrough', !!t.strikethrough);
    node.setAttr('uppercase', !!t.uppercase);
    node.setAttr('smallCaps', !!t.smallCaps);
    if (t.lineHeight != null) {
      node.setAttr('lineHeight', t.lineHeight);
      node.lineHeight(t.lineHeight);
    }
    if (t.letterSpacing != null) {
      node.setAttr('letterSpacing', t.letterSpacing);
      node.letterSpacing(t.letterSpacing * (parseInt(t.fontSize, 10) || node.fontSize() || 32));
    }
  }

  async function refreshSetPlaceholder(node) {
    const target = node || SF.selectedNode;
    if (!target || target.getAttr('objType') !== 'text') return;
    const role = target.getAttr('setRole') || target.getAttr('logosRole');
    if (!role) return;

    const setId = SF.layoutSetMode ? SF.id : (SF.meta?.layout_set_id || '');
    if (!setId || (!SF.hasLayoutSet && !SF.layoutSetMode)) {
      setSaveStatus(I.setPlaceholderRefreshNoSet || 'Kein Folien-Set zugewiesen.', true);
      return;
    }

    const slide = SF.slides[SF.currentIndex];
    const layoutKey = slide?.layoutKey || layoutKeyForLogosRole(role);
    if (!layoutKey) {
      setSaveStatus(I.setPlaceholderRefreshNoLayout || 'Kein Layout für dieses Element gefunden.', true);
      return;
    }

    let layoutSlideId = slide?.layoutSetSlideId || '';
    if (!layoutSlideId) {
      layoutSlideId = (SF.logosLayoutSlideIds || {})[layoutKey] || '';
    }
    if (!layoutSlideId && (role === 'scripture_ref' || role === 'scripture_verse')) {
      layoutSlideId = (SF.logosLayoutSlideIds || {}).scripture_block || '';
    }
    if (!layoutSlideId && SF.layoutSetMode && slide?.id) {
      layoutSlideId = slide.id;
    }

    await applyLayoutFromSet(setId, layoutKey, layoutSlideId);
    const refreshed = findNodeByLogosRole(role);
    if (refreshed) selectNode(refreshed);
    refreshPropsPanel();
  }

  /** Alle Objekte der Folie, auch die in Gruppen — ein Effekt kann überall hängen. */
  function animierbareKnoten() {
    const liste = [];
    getTopLevelNodes().forEach((n) => {
      liste.push(n);
      if (isObjectGroup(n)) getGroupContentChildren(n).forEach((k) => liste.push(k));
    });
    return liste;
  }

  function knotenMitEffekt() {
    return animierbareKnoten().filter((n) => hatEinblenden(n) || !!nodeExit(n) || taOhneKlick(n));
  }

  /**
   * Höchster Schritt der Folie (Einblenden und Ausblenden). Der eigene Wert des
   * gerade bearbeiteten Feldes zählt nicht mit, sonst zählte «nach vorherigem»
   * bei jedem Klick weiter. Beim Einblenden zählt auch das eigene Ausblenden nicht.
   */
  function hoechsterSchritt(node, feld) {
    let max = 0;
    animierbareKnoten().forEach((n) => {
      const ex = nodeExit(n);
      if (n !== node || feld === 'exit') {
        if ((hatEinblenden(n) || taOhneKlick(n)) && !(n === node && feld === 'in')) {
          max = Math.max(max, parseInt(n.getAttr('animOrder'), 10) || 1);
        }
      }
      if (ex && n !== node) max = Math.max(max, ex.order);
    });
    return max;
  }

  /** Schritt des eigenen Einblendens (ohne Einblenden: höchster Schritt der übrigen Objekte). */
  function eigenerEinSchritt(node) {
    return hatEinblenden(node) ? (parseInt(node.getAttr('animOrder'), 10) || 1) : hoechsterSchritt(node, 'exit');
  }

  /** Kleinster Einblende-Schritt eines anderen Objekts nach dem eigenen Einblenden; sonst eigener Schritt + 1. */
  function naechsterEinSchritt(node) {
    const eigen = eigenerEinSchritt(node);
    let best = 0;
    animierbareKnoten().forEach((n) => {
      if (n === node || !hatEinblenden(n)) return;
      const o = parseInt(n.getAttr('animOrder'), 10) || 1;
      if (o > eigen && (!best || o < best)) best = o;
    });
    return best || eigen + 1;
  }

  /**
   * Hält animType und animExit zur Text-Animation passend (4.5.0): Anfang mit Klick = animType 'text',
   * ohne Anfang kein 'text'; Ende/Beide braucht einen Ausblende-Schritt — fehlt er, kommt einer nach dem Einblenden dazu.
   */
  function taFolgen(node) {
    const ta = nodeTextAnim(node);
    const typ = node.getAttr('animType') || 'none';
    if (!taMitAnfang(ta)) {
      if (typ === 'text') node.setAttr('animType', 'none');
    } else if (typ !== 'none' && typ !== 'text') {
      node.setAttr('animType', 'text');
    }
    /* Ende ohne Klick (4.6.0): mit Anzeigedauer oder automatischem Folienwechsel läuft das Ende von selbst,
       ein Ausblende-Schritt wäre ein zweiter Auslöser (und hielte den Auto-Wechsel an). Den selbst angelegten
       Schritt (Verblassen ohne eigene Zeiten) wieder weg; ein vom Nutzer eingestellter bleibt, das Ende läuft trotzdem nur einmal. */
    const aaEl = document.getElementById('autoAdvanceInput');
    const vonSelbst = !!ta && ta.wann !== 'anfang' && (!!ta.dauer || (aaEl && (parseInt(aaEl.value, 10) || 0) > 0));
    const ex = nodeExit(node);
    if (vonSelbst) {
      /* 4.12.0: ein Ausblenden ohne Klick (eigener Platz in der Reihenfolge) hat der Nutzer gewählt, es bleibt. */
      if (ex && ex.type === 'fade' && !ex.duration && !ex.auto && ex.start === 'klick') node.setAttr('animExit', undefined);
    } else if (ta && ta.wann !== 'anfang' && !ex) {
      node.setAttr('animExit', { type: 'fade', order: eigenerEinSchritt(node) + 1, duration: 0, auto: 0 });
    } else if ((!ta || ta.wann === 'anfang') && ex && ex.type === 'fade' && !ex.duration && !ex.auto && ex.start === 'klick') {
      /* 4.20.11 (Urs 30.11. Café 47: «Anfang» eingestellt, Text blendet trotzdem aus): der oben für Ende/Beide selbst angelegte
         Ausblende-Schritt blieb beim Zurückstellen auf «Anfang» stehen; ohne Klick (Gerät, Auto-Weiter) lief er nach dem Anfang ab. */
      node.setAttr('animExit', undefined);
    }
    exitNachEinblenden(node);
  }

  /** Ausblenden kommt nach dem eigenen Einblenden (mind. ein Schritt später). */
  function exitNachEinblenden(node) {
    const ex = nodeExit(node);
    if (!ex || !hatEinblenden(node)) return;
    const ein = parseInt(node.getAttr('animOrder'), 10) || 1;
    if (ex.order <= ein) node.setAttr('animExit', Object.assign({}, ex, { order: ein + 1 }));
  }

  const ICON_TRASH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v6M14 11v6"/></svg>';

  /**
   * Die Effekte der Folie in der Reihenfolge, in der sie erscheinen. 4.12.0 (Urs 29.11.: «Ausblenden als eigener Eintrag»):
   * je Objekt ein Eintrag fürs Einblenden (teil 'ein', Nummer animOrder) und einer fürs Ausblenden (teil 'aus', animExit.order);
   * bei gleicher Nummer entscheidet die Lage im Stapel, beim selben Objekt kommt das Einblenden zuerst (wie buildSlideFragmentPlan).
   */
  function effekteDerFolie() {
    const zeilen = [];
    animierbareKnoten().forEach((n, i) => {
      const ex = nodeExit(n);
      const ohneKlick = taOhneKlick(n);   // 4.7.0: Texte «mit/nach vorherigem» haben einen Platz ohne Klick
      if (hatEinblenden(n) || ohneKlick) {
        const ta = nodeTextAnim(n);
        zeilen.push({ node: n, teil: 'ein', ohneKlick: ohneKlick, bezug: ohneKlick && ta ? ta.bezug || null : null,
          nr: Math.max(1, parseInt(n.getAttr('animOrder'), 10) || 1), tiefe: i });
      }
      if (ex) zeilen.push({ node: n, teil: 'aus', ohneKlick: ex.start !== 'klick', bezug: ex.bezug || null, nr: ex.order, tiefe: i });
    });
    return zeilen.sort((a, b) => (a.nr - b.nr) || (a.tiefe - b.tiefe) || ((a.teil === 'aus' ? 1 : 0) - (b.teil === 'aus' ? 1 : 0)));
  }
  function effektSchluessel(id, teil) { return id + ':' + teil; }

  function animationLabel(typ, node) {
    if (typ === 'text') {
      const ta = nodeTextAnim(node);
      return (ta && I.taEffekt?.[ta.effekt]) || I.textAnim || 'Text-Animation';
    }
    const eintrag = ANIMATIONS.find((a) => a.value === typ);
    return (eintrag && eintrag.label) || typ || '';
  }

  function exitLabel(typ) {
    const eintrag = EXIT_ANIMATIONS.find((a) => a.value === typ);
    return (eintrag && eintrag.label) || typ || '';
  }

  /** Effekt-Beschreibung für die Liste (4.12.0 je Eintrag): Einblenden bzw. Ausblenden mit Startart. */
  function effektBeschreibung(node, teil) {
    if (teil === 'aus') {
      const ex = nodeExit(node);
      if (!ex) return '';
      const ta = nodeTextAnim(node);
      const name = ta && ta.effekt !== 'keiner' && ta.wann !== 'anfang'
        ? ((I.taEffekt && I.taEffekt[ta.effekt]) || I.textAnim || 'Text-Animation') : exitLabel(ex.type);
      let start = startOptionText(ex.start, ex.bezug);
      if (ex.verzoegerung) start += ' +' + String(ex.verzoegerung).replace('.', ',') + ' s';
      return name + ' (' + start + ')';
    }
    const ta = nodeTextAnim(node);
    if (taMitAnfang(ta)) return ((I.taEffekt && I.taEffekt[ta.effekt]) || I.textAnim || 'Text-Animation') + ' (' + taStartText(ta) + ')';
    return hatEinblenden(node) ? animationLabel(node.getAttr('animType'), node) : '';
  }

  function findeAnimKnoten(id) {
    return animierbareKnoten().find((n) => n.id() === id) || null;
  }

  function effektWeg(node) {
    ['animType', 'animOrder', 'animDuration', 'animAutoAdvance', 'animPerLine', 'animExit', 'textAnim'].forEach((k) => node.setAttr(k, undefined));
    updateAnimationBadge(node);
  }

  /**
   * Was im Effekte-Bereich steht, wenn **nichts** ausgewählt ist (Urs, 24.10.2026):
   * die Liste aller Effekte der Folie — jeder einzeln löschbar, die Reihenfolge
   * mit Ziehen änderbar — und darunter der Schalter, der alle wegnimmt. Der
   * Folien-Übergang gehört nicht dazu, der sitzt im Menüband.
   */
  function buildSlideEffectsHtml() {
    const eintraege = effekteDerFolie();
    const anzahl = eintraege.length;
    let body = '';

    if (!anzahl) {
      body += '<div class="props-video-note">' + escapeHtml(I.effectsClearNone || 'Kein Objekt dieser Folie hat einen Effekt.') + '</div>';
    } else {
      body += '<ul class="props-effects-list">';
      /* Auf der Folie gewählte Objekte (auch Teile einer gewählten Gruppe) sind in der Liste markiert (Urs 27.11.: «Wenn angewählt, markier das hier auch»). */
      const gewaehlt = (n) => {
        for (let p = n; p && p.getParent; p = p.getParent()) if (SF.selectedNodes.includes(p)) return true;
        return false;
      };
      eintraege.forEach((e) => {
        const an = gewaehlt(e.node);
        const name = layerItemLabel(e.node) + (e.teil === 'aus' ? ' – ' + (I.effectsRowAus || 'Ausblenden') : '');
        body += '<li' + (an ? ' class="active" aria-current="true"' : '') + ' data-effect-id="' + escapeHtml(e.node.id()) + '" data-fx-teil="' + e.teil + '"'
          + ' data-anim-order="' + e.nr + '"' + (e.ohneKlick ? ' data-ta-ohne-klick="1"' : '')
          + (e.bezug ? ' data-bezug="' + escapeHtml(effektSchluessel(e.bezug.id, e.bezug.teil)) + '"' : '') + ' tabindex="0" title="'
          + escapeHtml(I.effectsRowOpen || 'Klick: Objekt wählen · Doppelklick: Effekt bearbeiten') + '">'
          + '<span class="props-layer-drag-handle" draggable="true" title="'
          + escapeHtml(I.effectsListDrag || 'Ziehen ändert die Reihenfolge') + '" aria-hidden="true">⠿</span>'
          + animBadgeHtml(e.node)
          + '<span class="props-effect-text">'
          + '<span class="props-effect-name">' + escapeHtml(name) + '</span>'
          + '<span class="props-effect-anim">' + escapeHtml(effektBeschreibung(e.node, e.teil)) + '</span>'
          + '</span>'
          + '<button type="button" class="props-effect-del" data-effect-id="' + escapeHtml(e.node.id()) + '" data-fx-teil="' + e.teil + '" title="'
          + escapeHtml(I.effectsRowDelete || 'Diesen Effekt löschen') + '" aria-label="'
          + escapeHtml(I.effectsRowDelete || 'Diesen Effekt löschen') + '">' + ICON_TRASH + '</button>'
          + '</li>';
      });
      body += '</ul>';
      body += '<div class="props-video-note">' + escapeHtml(I.effectsListHint
        || 'Ziehen ändert die Reihenfolge. Objekte mit derselben Nummer erscheinen gleichzeitig.') + '</div>';
      if (eintraege.some((e) => e.bezug)) {
        body += '<div class="props-video-note">' + escapeHtml(I.effectsListBezugHint
          || 'Einträge mit «Mit/Nach «Name»» stehen hinter ihrem Bezug. Zieht man einen davor, gilt wieder «vorheriger».') + '</div>';
      }
      body += '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="clearSlideEffectsBtn"'
        + ' style="width:100%; margin-top:8px;">'
        + escapeHtml(I.effectsClear || 'Alle Effekte dieser Folie löschen') + '</button>';
    }

    return '<div class="ribbon-props-sections">'
      + ribbonPropsSection(I.tabEffect || I.sideTabEffects || 'Effekte', body)
      + '</div>';
  }

  /**
   * Neue Nummern aus der Reihenfolge in der Liste. Zwei Objekte, die vorher
   * dieselbe Nummer hatten und nebeneinander geblieben sind, behalten eine
   * gemeinsame Nummer — sonst ginge «gleichzeitig» bei jedem Ziehen verloren.
   * Das gezogene Objekt bekommt immer eine eigene Nummer.
   * 4.12.0: Zeilen sind Einträge {id, teil, alt, ohneKlick}; gezogen = Schlüssel id:teil.
   */
  function effektNummern(zeilen, gezogen) {
    let nr = 0;
    return zeilen.map((z, i) => {
      const vorige = i > 0 ? zeilen[i - 1] : null;
      const k = effektSchluessel(z.id, z.teil);
      /* Einträge ohne Klick (4.7.0/4.12.0) bekommen immer einen eigenen Platz: ihre Abfolge regelt die Startart. */
      const zusammen = vorige !== null && z.alt === vorige.alt && !z.ohneKlick && !vorige.ohneKlick
        && k !== gezogen && effektSchluessel(vorige.id, vorige.teil) !== gezogen;
      if (!zusammen) nr++;
      return { id: z.id, teil: z.teil, nr: nr };
    });
  }
  function effektZeilenAusListe(listEl) {
    return [...listEl.querySelectorAll('li[data-effect-id]')].map((li) => ({
      id: li.dataset.effectId,
      teil: li.dataset.fxTeil === 'aus' ? 'aus' : 'ein',
      alt: parseInt(li.dataset.animOrder, 10) || 1,
      ohneKlick: li.dataset.taOhneKlick === '1',
      bezug: li.dataset.bezug || '',
    }));
  }
  /** Bezug eines Eintrags lesen bzw. setzen (Text-Einblenden: textAnim.bezug, Ausblenden: animExit.bezug). */
  function eintragBezug(node, teil) {
    if (teil === 'aus') { const ex = nodeExit(node); return ex && ex.start !== 'klick' ? ex.bezug || null : null; }
    const ta = nodeTextAnim(node);
    return taOhneKlick(node) && ta ? ta.bezug || null : null;
  }
  function eintragBezugSetzen(node, teil, bezug) {
    if (teil === 'aus') {
      const ex = nodeExit(node);
      if (!ex) return;
      const neu = Object.assign({}, ex);
      if (bezug) neu.bezug = bezug; else delete neu.bezug;
      node.setAttr('animExit', neu);
      return;
    }
    const ta = nodeTextAnim(node);
    if (!ta) return;
    const neu = Object.assign({}, ta);
    if (bezug) neu.bezug = bezug; else delete neu.bezug;
    node.setAttr('textAnim', normTextAnim(neu, node.getAttr('animType')) || undefined);
  }
  /**
   * Nummern aus einer Zeilenfolge übernehmen. Einträge mit Bezug, die vor ihrem Bezug stehen (gezogen), verlieren ihn
   * und gelten wieder «mit/nach vorherigem» (4.12.0; verständlicher als ein gesperrter Eintrag).
   */
  function effektNummernAnwenden(zeilen, gezogen) {
    const stelle = {};
    zeilen.forEach((z, i) => { stelle[effektSchluessel(z.id, z.teil)] = i; });
    // Ende einer Text-Animation ohne eigene Zeile (4.27.1): «X ausgeblendet» steht an der Stelle von X.
    zeilen.forEach((z, i) => { const k = effektSchluessel(z.id, 'aus'); if (z.teil === 'ein' && !(k in stelle)) stelle[k] = i; });
    zeilen.forEach((z, i) => {
      if (!z.bezug) return;
      if (!(z.bezug in stelle) || stelle[z.bezug] > i) {
        const node = findeAnimKnoten(z.id);
        if (node) eintragBezugSetzen(node, z.teil, null);
      }
    });
    effektNummern(zeilen, gezogen).forEach((z) => {
      const node = findeAnimKnoten(z.id);
      if (!node) return;
      if (z.teil === 'aus') {
        const ex = nodeExit(node);
        if (ex) node.setAttr('animExit', Object.assign({}, ex, { order: z.nr }));
      } else {
        node.setAttr('animOrder', z.nr);
      }
    });
    zeilen.forEach((z) => {
      const node = findeAnimKnoten(z.id);
      if (node) { exitNachEinblenden(node); updateAnimationBadge(node); }
    });
  }

  /**
   * Bezug für einen Eintrag wählen (4.12.0). Zyklen (A nach B nach A, auch über «Ausblenden nach dem eigenen Einblenden»)
   * werden abgelehnt (false). Steht der Eintrag vor seinem Bezug, rückt er direkt dahinter.
   */
  function bezugWaehlen(node, teil, bezug) {
    const eigen = effektSchluessel(node.id(), teil);
    if (bezug) {
      const gesehen = new Set();
      let k = effektSchluessel(bezug.id, bezug.teil);
      const kette = [k];
      while (kette.length) {
        k = kette.pop();
        if (k === eigen) {
          setSaveStatus(I.startBezugZyklus || 'Dieser Bezug ergäbe einen Kreis (A nach B nach A) und wurde nicht übernommen.', true);
          return false;
        }
        if (gesehen.has(k)) continue;
        gesehen.add(k);
        const [id, t] = [k.slice(0, k.lastIndexOf(':')), k.slice(k.lastIndexOf(':') + 1)];
        const n = findeAnimKnoten(id);
        if (!n) continue;
        const b = eintragBezug(n, t);
        if (b) kette.push(effektSchluessel(b.id, b.teil));
        if (t === 'aus' && (hatEinblenden(n) || taOhneKlick(n))) kette.push(effektSchluessel(id, 'ein'));
      }
    }
    eintragBezugSetzen(node, teil, bezug);
    if (!bezug) return true;
    const zeilen = effekteDerFolie().map((e) => ({
      id: e.node.id(), teil: e.teil, alt: e.nr, ohneKlick: e.ohneKlick, bezug: e.bezug ? effektSchluessel(e.bezug.id, e.bezug.teil) : '',
    }));
    const von = zeilen.findIndex((z) => effektSchluessel(z.id, z.teil) === eigen);
    let ziel = zeilen.findIndex((z) => effektSchluessel(z.id, z.teil) === effektSchluessel(bezug.id, bezug.teil));
    // Ende einer Text-Animation hat keine eigene Zeile (4.27.1): Ziel ist die Zeile von X.
    if (ziel < 0 && bezug.teil === 'aus') ziel = zeilen.findIndex((z) => effektSchluessel(z.id, z.teil) === effektSchluessel(bezug.id, 'ein'));
    if (von >= 0 && ziel >= 0 && von < ziel) {
      const [z] = zeilen.splice(von, 1);
      zeilen.splice(ziel, 0, z);   // ziel ist nach dem Herausnehmen um eins nach vorne gerückt: direkt hinter dem Bezug
      effektNummernAnwenden(zeilen, eigen);
    }
    return true;
  }

  /**
   * Auswahl «Start» (4.12.0) für Einblenden (Text) und Ausblenden: Beim Klicken | Mit vorherigem | Nach vorherigem, dazu je animiertem
   * Objekt der Folie (ausser sich selbst) «Mit «X»», «Nach «X»» und bei Objekten mit Ausblenden oder Text-Animation mit Ende
   * (4.27.1) «Nach «X» ausgeblendet».
   * Wert 'start' bzw. 'start:id:teil'. ohne = zusätzlicher erster Wert (Ende ohne Platz).
   */
  function startOptionen(node, mitKlick, ohne) {
    const opts = [];
    if (ohne) opts.push({ value: 'ohne', label: escapeHtml(ohne) });
    (mitKlick ? ['klick', 'mit', 'nach'] : ['mit', 'nach']).forEach((v) => opts.push({ value: v, label: escapeHtml(startOptionText(v, null)) }));
    const gesehen = new Set();
    effekteDerFolie().forEach((e) => {
      const id = e.node.id();
      if (e.node === node || !normBezug({ id: id }) || gesehen.has(id)) return;
      gesehen.add(id);
      if (hatEinblenden(e.node) || taOhneKlick(e.node)) {
        opts.push({ value: escapeHtml('mit:' + id + ':ein'), label: escapeHtml(startOptionText('mit', { id: id, teil: 'ein' })) });
        opts.push({ value: escapeHtml('nach:' + id + ':ein'), label: escapeHtml(startOptionText('nach', { id: id, teil: 'ein' })) });
      }
      if (nodeExit(e.node) || taMitEnde(nodeTextAnim(e.node))) opts.push({ value: escapeHtml('nach:' + id + ':aus'), label: escapeHtml(startOptionText('nach', { id: id, teil: 'aus' })) });
    });
    return opts;
  }
  /** Wert der Start-Auswahl aus start/bezug; ein Bezug auf ein fehlendes Objekt gilt als «vorheriger». */
  function startWert(start, bezug) {
    if (bezug && (start === 'mit' || start === 'nach') && findeAnimKnoten(bezug.id)) return start + ':' + bezug.id + ':' + bezug.teil;
    return start;
  }
  function startAusWert(v) {
    const teile = String(v || '').split(':');
    if (teile.length !== 3) return { start: teile[0], bezug: null };
    return { start: teile[0], bezug: normBezug({ id: teile[1], teil: teile[2] }) };
  }

  function wireSlideEffectsPanel() {
    const panel = document.getElementById('propsEffectsPanel');
    if (!panel) return;

    panel.querySelectorAll('.props-effect-del').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const node = findeAnimKnoten(btn.dataset.effectId);
        if (!node) return;
        /* 4.12.0: der Ausblende-Eintrag löscht nur das Ausblenden. */
        if (btn.dataset.fxTeil === 'aus') {
          node.setAttr('animExit', undefined);
          updateAnimationBadge(node);
        } else {
          effektWeg(node);
        }
        refreshCanvas();
        scheduleSave();
        refreshPropsPanel();
      });
    });

    bindEffectsListDrag(panel.querySelector('.props-effects-list'));

    /* Doppelklick (oder Eingabe) auf einen Eintrag wählt das Objekt auf der Folie und zeigt seine Effekte
       Einblenden/Ausblenden zum Bearbeiten (Urs 27.11.: «doppelklick springt gleich auf das Objekt und öffnet die Effekte»). */
    const oeffneEffekt = (li) => {
      const node = li && findeAnimKnoten(li.dataset.effectId);
      if (!node) return;
      const tab = li.dataset.fxTeil === 'aus' ? 'out' : 'in';   // 4.12.0: Ausblende-Eintrag öffnet den Reiter Ausblenden
      SF.activeFxSubtab = tab;
      persistEditorUi({});
      selectNode(node);
      document.getElementById('fxTab_' + tab)?.focus();
    };
    /* Ein Klick wählt das Objekt auf der Folie, die Liste bleibt stehen und markiert es (Urs 27.11.: «Bei einem Klick schon auf das
       Objekt springen und es im Fenster markieren»). Zweiter Klick auf dieselbe Zeile kurz danach = Doppelklick → Effekt bearbeiten;
       von Hand gezählt, weil die Liste nach dem ersten Klick neu gezeichnet wird und der Browser dann kein dblclick meldet. */
    const waehleObjekt = (li) => {
      const node = li && findeAnimKnoten(li.dataset.effectId);
      if (!node) return;
      const id = li.dataset.effectId;
      SF.activeFxSubtab = 'order';
      persistEditorUi({});
      selectNode(node);
      const neu = [...panel.querySelectorAll('.props-effects-list > li[data-effect-id]')].find((x) => x.dataset.effectId === id);
      if (neu) neu.focus({ preventScroll: true });
    };
    panel.querySelectorAll('.props-effects-list > li[data-effect-id]').forEach((li) => {
      li.addEventListener('click', (e) => {
        if (e.target.closest('.props-effect-del, .props-layer-drag-handle')) return;
        e.preventDefault();
        const jetzt = Date.now();
        const vorher = SF.fxListClick;
        SF.fxListClick = { id: li.dataset.effectId, t: jetzt };
        if (vorher && vorher.id === li.dataset.effectId && jetzt - vorher.t < 450) {
          SF.fxListClick = null;
          oeffneEffekt(li);
          return;
        }
        waehleObjekt(li);
      });
      li.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.target !== li) return;
        e.preventDefault();
        oeffneEffekt(li);
      });
    });

    const btn = document.getElementById('clearSlideEffectsBtn');
    if (!btn) return;
    btn.addEventListener('click', async () => {
      const treffer = knotenMitEffekt();
      if (!treffer.length) return;
      if (!(await SFDialog.confirm(
        (I.effectsClearConfirm || 'Alle Effekte dieser Folie löschen?').replace('{n}', String(treffer.length)),
        { danger: true }
      ))) return;
      treffer.forEach(effektWeg);
      refreshCanvas();
      scheduleSave();
      setSaveStatus((I.effectsClearDone || 'Effekte gelöscht: {n}').replace('{n}', String(treffer.length)));
      refreshPropsPanel();
    });
  }

  /** Ziehen in der Effekt-Liste — dasselbe Vorgehen wie in der Ebenen-Liste. */
  function bindEffectsListDrag(listEl) {
    if (!listEl || listEl.dataset.dragBound) return;
    listEl.dataset.dragBound = '1';
    let dragLi = null;

    listEl.addEventListener('dragstart', (e) => {
      if (!e.target.closest('.props-layer-drag-handle')) {
        e.preventDefault();
        return;
      }
      dragLi = e.target.closest('li[data-effect-id]');
      if (!dragLi) return;
      dragLi.classList.add('dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragLi.dataset.effectId || '');
      }
    });

    listEl.addEventListener('dragover', (e) => {
      if (!dragLi) return;
      e.preventDefault();
      const li = e.target.closest('li[data-effect-id]');
      if (li && li !== dragLi) {
        const zeilen = [...listEl.querySelectorAll('li[data-effect-id]')];
        const von = zeilen.indexOf(dragLi);
        const nach = zeilen.indexOf(li);
        if (von < 0 || nach < 0) return;
        if (von < nach) li.after(dragLi);
        else li.before(dragLi);
      } else if (!li) {
        listEl.appendChild(dragLi);
      }
    });

    listEl.addEventListener('drop', (e) => {
      e.preventDefault();
      if (!dragLi) return;
      effektNummernAnwenden(effektZeilenAusListe(listEl), effektSchluessel(dragLi.dataset.effectId, dragLi.dataset.fxTeil === 'aus' ? 'aus' : 'ein'));
      dragLi.classList.remove('dragging');
      dragLi = null;
      refreshCanvas();
      scheduleSave();
      refreshPropsPanel();
    });

    listEl.addEventListener('dragend', () => {
      if (dragLi) dragLi.classList.remove('dragging');
      dragLi = null;
    });
  }

  /* ---- Abspielen (3.11.0, Urs 27.11.: «… dass ich die Animation gleich im Editor und im Vorschaufenster testen kann») ----
     3.12.3 (Urs 27.11.: «←→ im Editor die Animationen weiter klickt … und wenn die Effekte auf der Folie fertig sind springt er
     auf die nächste Folie» / «Braucht es Esc?»): Das Abspiel-Bild (iframe preview.php?play=1, derselbe Renderer wie die
     Präsentation, ganze Präsentation ab der aktuellen Folie) liegt genau über der Folie (#stageWrap) und lässt Klicks durch.
     Jede Bearbeitungsabsicht beendet das Abspielen und wirkt sofort: Klick irgendwo (auf der Bühne wird wie sonst ausgewählt),
     jede Taste ausser den Abspiel-Tasten (Katalog scope «play»); Esc beendet zusätzlich. Der Editor folgt der Folie im
     Hintergrund (switchToSlide), Mitlaufen folgt Folie und Schritt (frag im Live-Kanal «editor»). Kleiner Hinweis oben:
     «Abspielen · Folie x · Schritt y/z». */
  const play = { el: null, frame: null, slide: 0, step: 0, total: 0, ready: false, prevFocus: null, sync: null };

  /* Abspielen-Knopf über der Folie (3.12.7, vorher im Effekte-Bereich). */
  const stagePlayBtn = document.getElementById('stagePlayBtn');
  if (stagePlayBtn) {
    stagePlayBtn.addEventListener('click', () => openPlayOverlay());
    /* Kürzel im Mouseover (DESIGN Hub § Tastenkürzel), immer das aktuell eingestellte. */
    const tipBase = stagePlayBtn.title;
    stagePlayBtn.addEventListener('mouseenter', () => {
      const h = window.SFRibbon && typeof window.SFRibbon.hub === 'function' ? window.SFRibbon.hub() : null;
      const k = h && typeof h.formatShortcut === 'function' ? h.formatShortcut('stage_play') : '';
      stagePlayBtn.title = k ? tipBase + ' (' + k + ')' : tipBase;
    });
  }

  function wirePlayBar(panel, node) {
    panel.querySelectorAll('[data-fx-play-one]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (btn.dataset.fxPlayOne === 'ta') taVorschauNochmals();
        else playEffectOnStage(node, btn.dataset.fxPlayOne);
      });
    });
    panel.querySelectorAll('[data-fx-auto-play]').forEach((cb) => {
      cb.addEventListener('change', () => {
        SF.fxAutoPlayWahl = !!cb.checked;
        persistEditorUi({});
      });
    });
  }

  /* go: 'next' (Vorgabe, auch ▶ und →) = aktuelle Folie ab Schritt 0; 'prev' (←) = Endzustand, dann einen Schritt zurück. */
  async function openPlayOverlay(go) {
    if (play.el || SF.masterSlideEditing || SF.editorViewMode === 'grid') return;
    const host = document.getElementById('canvasArea');
    const wrap = document.getElementById('stageWrap');
    if (!host || !wrap || !SF.slides[SF.currentIndex]) return;
    play.prevFocus = document.activeElement;
    play.slide = SF.currentIndex;
    play.step = 0;
    play.total = 0;
    play.ready = false;
    play.sync = null;
    const el = document.createElement('div');
    el.className = 'sf-play-hint';
    const closeTip = I.animPlayClose || 'Abspielen beenden (Esc)';
    const helpTip = I.animPlayHelp || '';
    el.innerHTML = '<span class="sf-play-step" role="status" aria-live="polite">' + escapeHtml(I.animPlayLoading || 'Folie wird geladen…') + '</span>'
      + '<button type="button" class="hub-icon-btn sf-play-close" title="' + escapeHtml(closeTip + (helpTip ? ' · ' + helpTip : '')) + '" aria-label="' + escapeHtml(closeTip) + '">'
      + '<span aria-hidden="true">✕</span></button>';
    /* 3.12.21 (Urs 27.11.: «Mach das auch in die Liste hier»): Anzeige in der Notizen-Leiste an Stelle des Abspielen-Knopfs;
       ohne Notizen-Leiste (nur lesen) oben über der Folie wie bisher. */
    const playBtn = document.getElementById('stagePlayBtn');
    if (playBtn && playBtn.closest('.notes-panel-header')) {
      el.classList.add('sf-play-hint--bar');
      playBtn.after(el);
    } else {
      host.appendChild(el);
    }
    const frame = document.createElement('iframe');
    frame.className = 'sf-play-frame';
    frame.title = I.animPlay || 'Abspielen';
    frame.setAttribute('tabindex', '-1');
    frame.setAttribute('aria-hidden', 'true');
    wrap.appendChild(frame);
    play.el = el;
    play.frame = frame;
    el.querySelector('.sf-play-close').addEventListener('click', () => closePlayOverlay(true));
    /* Fokus aus Knöpfen/Panels nehmen: sonst löste Leertaste/Eingabe den Knopf nochmals aus. */
    const ae = document.activeElement;
    if (ae && ae !== document.body && typeof ae.blur === 'function' && !(ae.closest && ae.closest('#canvasArea'))) ae.blur();
    document.addEventListener('keydown', playKeydown, true);
    document.addEventListener('pointerdown', playPointerdown, true);
    try {
      if (SF.canEdit && window.SFEditor) await window.SFEditor.flush();
    } catch (e) { /* Speichern meldet selbst */ }
    if (!play.el || play.el !== el) return;
    frame.addEventListener('load', () => {
      let ok = false;
      try { ok = !!(frame.contentWindow && frame.contentWindow.sfPlay); } catch (e) { ok = false; }
      if (!ok && play.el === el) {
        const st = el.querySelector('.sf-play-step');
        if (st) { st.textContent = I.animPlayError || 'Folie konnte nicht geladen werden.'; st.classList.add('is-error'); }
      }
    });
    frame.src = 'preview.php?id=' + encodeURIComponent(SF.id) + '&slide=' + SF.currentIndex + '&play=1'
      + (go === 'prev' ? '&go=prev' : '') + '&_=' + Date.now();
  }

  /* restoreFocus nur bei Esc/✕; bei Klick oder anderer Taste geht die Eingabe dorthin, wo sie hingehört. */
  function closePlayOverlay(restoreFocus) {
    if (!play.el) return;
    document.removeEventListener('keydown', playKeydown, true);
    document.removeEventListener('pointerdown', playPointerdown, true);
    play.el.remove();
    if (play.frame) play.frame.remove();
    play.el = null;
    play.frame = null;
    play.ready = false;
    play.sync = null;
    if (SF.playFrag !== null) {
      SF.playFrag = null;
      mitlaufMelden(false);
    }
    const back = play.prevFocus;
    play.prevFocus = null;
    if (restoreFocus === true && back && back !== document.body && document.contains(back) && back.focus) back.focus({ preventScroll: true });
  }

  function playControl(dir) {
    try {
      const w = play.frame && play.frame.contentWindow;
      if (w && w.sfPlay) w.sfPlay[dir]();
    } catch (e) { /* Seite im iframe noch nicht bereit */ }
  }

  /* Klick irgendwo ausser auf ✕: Abspielen endet, der Klick wirkt weiter (Bühne wählt aus, Filmstreifen wechselt …). */
  function playPointerdown(e) {
    if (!play.el) return;
    if (e.target && e.target.closest && e.target.closest('.sf-play-close')) return;
    closePlayOverlay(false);
  }

  /* Tasten beim Abspielen (3.12.1/3.12.3): Befehle aus dem Katalog, scope «play» (Vorgaben Leertaste/Eingabe/→/↓/Bild↓ weiter,
     ←/↑/Bild↑ zurück, Esc beenden), umstellbar unter «Weitere Befehle». Jede andere Taste beendet das Abspielen und wirkt wie sonst. */
  const PLAY_MOD_KEYS = ['Control', 'Shift', 'Alt', 'Meta', 'AltGraph', 'CapsLock'];
  function playKeyCommand(e) {
    if (PLAY_MOD_KEYS.includes(e.key)) return 'ignore';
    return window.SFScopeCmd ? window.SFScopeCmd(e, 'play') : '';
  }
  function runPlayCommand(cmd) {
    if (cmd === 'play_close') closePlayOverlay(true);
    else if (cmd === 'play_next') playControl('next');
    else if (cmd === 'play_prev') playControl('prev');
    else if (cmd !== 'ignore') closePlayOverlay(false);
  }
  function playKeydown(e) {
    if (!play.el) return;
    const closeBtn = play.el.querySelector('.sf-play-close');
    const plain = !e.ctrlKey && !e.metaKey && !e.altKey;
    if (plain && e.key === 'Enter' && document.activeElement === closeBtn) return; // Eingabe auf ✕ beendet
    const cmd = playKeyCommand(e);
    if (cmd && cmd !== 'ignore') {
      e.preventDefault();
      e.stopPropagation();
    }
    runPlayCommand(cmd);
  }

  function renderPlayStep() {
    const st = play.el && play.el.querySelector('.sf-play-step');
    if (!st) return;
    st.classList.remove('is-error');
    st.textContent = (I.animPlayStatus || 'Abspielen · Folie {s} · Schritt {x}/{y}')
      .replace('{s}', String(play.slide + 1)).replace('{x}', String(play.step)).replace('{y}', String(play.total));
  }

  /* Editor folgt der abgespielten Folie im Hintergrund; nacheinander, damit schnelles Weiterklicken nicht überholt. */
  function playFollowSlide() {
    play.sync = (play.sync || Promise.resolve()).then(async () => {
      if (!play.el || play.slide === SF.currentIndex || !SF.slides[play.slide]) return;
      await switchToSlide(play.slide, { keepPlay: true });
    }).catch(() => {}).then(() => { if (play.el) mitlaufMelden(false); });
  }

  window.addEventListener('message', (e) => {
    if (!play.el || !play.frame || e.origin !== window.location.origin || e.source !== play.frame.contentWindow) return;
    const d = e.data || {};
    if (d.type === 'sf-play-step') {
      const last = Math.max(0, SF.slides.length - 1);
      play.slide = Math.max(0, Math.min(last, parseInt(d.slide, 10) || 0));
      play.step = Math.max(0, parseInt(d.step, 10) || 0);
      play.total = Math.max(0, parseInt(d.total, 10) || 0);
      if (!play.ready) { play.ready = true; play.frame.classList.add('is-ready'); }
      renderPlayStep();
      SF.playFrag = play.step - 1;
      playFollowSlide();
    } else if (d.type === 'sf-play-key') {
      /* Taste aus dem Abspiel-iframe (falls es doch den Fokus hat): gleiche Regeln wie playKeydown. */
      const ev = { key: String(d.key || ''), code: String(d.code || ''), ctrlKey: !!d.ctrlKey, metaKey: !!d.metaKey, altKey: !!d.altKey, shiftKey: !!d.shiftKey };
      runPlayCommand(playKeyCommand(ev));
    }
  });

  /* Kleines ▶ in den Kopfzeilen Einblenden/Ausblenden: diesen Effekt einmal auf der Konva-Bühne nachspielen.
     Nur Darstellung: Tween von/zu den gespeicherten Werten, danach exakt der alte Zustand; nichts wird gespeichert. */
  const PLAY_SHIFT = 40;      // wie die Richtungseffekte im Renderer (translate 40px)
  const PLAY_DEFAULT_MS = 600;
  function playEffectOnStage(node, teil) {
    if (!node || !SF.layer || typeof Konva === 'undefined') return;
    /* 4.7.1: läuft schon eine Vorführung (schnelle Wahl nacheinander), diese sofort beenden und neu beginnen. */
    if (node._sfPlaying) {
      if (typeof node._sfPlayStop !== 'function') return;
      node._sfPlayStop();
    }
    /* Text-Animation (4.5.0): die Bühne zeichnet Text als Ganzes; gezeigt wird über Abspielen (gleiches Rendering wie die Wiedergabe). */
    const ta = nodeTextAnim(node);
    if (ta && (teil === 'out' ? ta.wann !== 'anfang' && !!nodeExit(node) : taMitAnfang(ta))) {
      openPlayOverlay('next');
      return;
    }
    let type = '';
    let ms = 0;
    if (teil === 'out') {
      const ex = nodeExit(node);
      if (!ex) return;
      type = 'exit-' + ex.type;
      ms = ex.duration;
    } else {
      type = node.getAttr('animType') || 'none';
      ms = parseInt(node.getAttr('animDuration'), 10) || 0;
    }
    if (type === 'none') return;
    const dur = (ms > 0 ? ms : PLAY_DEFAULT_MS) / 1000;
    const base = { x: node.x(), y: node.y(), opacity: node.opacity(), scaleX: node.scaleX(), scaleY: node.scaleY() };
    const box = node.getClientRect({ relativeTo: node.getParent() });
    const cx = box.x + box.width / 2;
    const cy = box.y + box.height / 2;
    const scaled = (k) => ({ scaleX: base.scaleX * k, scaleY: base.scaleY * k, x: cx + (base.x - cx) * k, y: cy + (base.y - cy) * k });
    let from = null;
    let to = null;
    switch (type) {
      case 'fade-in': from = { opacity: 0 }; to = { opacity: base.opacity }; break;
      case 'fade-out': case 'exit-fade': from = {}; to = { opacity: 0 }; break;
      case 'fade-up': from = { opacity: 0, y: base.y + PLAY_SHIFT }; to = { opacity: base.opacity, y: base.y }; break;
      case 'fade-down': from = { opacity: 0, y: base.y - PLAY_SHIFT }; to = { opacity: base.opacity, y: base.y }; break;
      case 'fade-left': from = { opacity: 0, x: base.x + PLAY_SHIFT }; to = { opacity: base.opacity, x: base.x }; break;
      case 'fade-right': from = { opacity: 0, x: base.x - PLAY_SHIFT }; to = { opacity: base.opacity, x: base.x }; break;
      case 'grow': from = {}; to = scaled(1.3); break;
      case 'shrink': from = {}; to = scaled(0.7); break;
      case 'strike': from = { opacity: base.opacity * 0.4 }; to = { opacity: base.opacity }; break;
      case 'exit-up': from = {}; to = { opacity: 0, y: base.y - PLAY_SHIFT }; break;
      case 'exit-down': from = {}; to = { opacity: 0, y: base.y + PLAY_SHIFT }; break;
      case 'exit-left': from = {}; to = { opacity: 0, x: base.x - PLAY_SHIFT }; break;
      case 'exit-right': from = {}; to = { opacity: 0, x: base.x + PLAY_SHIFT }; break;
      case 'exit-shrink': from = {}; to = Object.assign({ opacity: 0 }, scaled(0.7)); break;
      case 'exit-grow': from = {}; to = Object.assign({ opacity: 0 }, scaled(1.3)); break;
      default: return;
    }
    node._sfPlaying = true;
    node._sfPlayBase = base;
    const hadTransformer = SF.transformer && SF.transformer.nodes().includes(node);
    if (hadTransformer) SF.transformer.visible(false);
    removeAnimationBadge(node);
    node.setAttrs(from);
    SF.layer.batchDraw();
    let tween = null;
    let nachUhr = 0;
    const restore = () => {
      clearTimeout(nachUhr);
      if (tween) { tween.destroy(); tween = null; }
      node._sfPlayStop = null;
      node._sfPlayBase = null;
      node.setAttrs(base);
      node._sfPlaying = false;
      if (hadTransformer && SF.transformer) SF.transformer.visible(true);
      updateAnimationBadge(node);
      refreshCanvas();
    };
    node._sfPlayStop = restore;
    tween = new Konva.Tween(Object.assign({ node, duration: dur, easing: Konva.Easings.EaseInOut }, to, {
      onFinish: () => {
        /* Ende kurz stehen lassen, dann zurück in den Bearbeitungsstand. */
        nachUhr = setTimeout(restore, 400);
      },
    }));
    tween.play();
  }

  function renderEffectsPanel(node, obj, isText) {
    const panel = document.getElementById('propsEffectsPanel');
    if (!panel) return;
    const einzeln = !!(node && SF.selectedNodes.length === 1 && !isObjectGroup(node));
    let aktiv = einzeln ? SF.activeFxSubtab : 'order';
    if (aktiv === 'text' && !isText) aktiv = 'in';   // 4.5.4: Reiter Text nur bei Textobjekten
    let inhalt = '';
    let ex = null;
    if (aktiv === 'order') {
      if (SF.canEdit) {
        inhalt = buildSlideEffectsHtml();
        if (!einzeln) {
          inhalt += '<div class="props-video-note props-fx-pick">' + escapeHtml(I.fxPickObjectHint
            || 'Objekt wählen, um Ein- und Ausblenden zu bearbeiten.') + '</div>';
        }
      } else {
        inhalt = propsPanelEmptyHtml();
      }
    } else if (aktiv === 'text') {
      const ta = normTextAnim(obj.textAnim, obj.animType);
      const vorschau = !!ta && !SF.masterSlideEditing;
      inhalt = fxPlayOneHtml(vorschau ? 'ta' : 'in', I.textAnim || 'Text-Animation', !!ta) + (vorschau ? taVorschauHtml() : '') + buildTextAnimHtml(ta, obj, node);
    } else if (aktiv === 'in') {
      const hatEin = (obj.animType || 'none') !== 'none' || (isText && taMitAnfang(normTextAnim(obj.textAnim, obj.animType)));
      inhalt = fxPlayOneHtml('in', I.animIn || 'Einblenden', hatEin) + buildEffectPropsHtml(node, obj, isText);
    } else {
      ex = nodeExit(node);
      inhalt = fxPlayOneHtml('out', I.animOut || 'Ausblenden', !!ex) + buildExitPropsHtml(node);
    }
    panel.innerHTML = fxTabsHtml(aktiv, einzeln, isText)
      + '<div class="props-fx-tabpanel" id="fxTabPanel" role="tabpanel" aria-labelledby="fxTab_' + aktiv + '">'
      + '<div class="props-fx-body">' + inhalt + '</div></div>';
    if (aktiv === 'order' && SF.canEdit) {
      wireSlideEffectsPanel();
      const an = panel.querySelector('.props-effects-list > li.active');
      if (an) an.scrollIntoView({ block: 'nearest' });
    }
    wireFxTabs(panel);
    wirePlayBar(panel, einzeln ? node : null);
    taVorschauVerbinden(panel, einzeln ? node : null);
  }

  /* Untertabs im Effekte-Reiter (3.12.5, Urs 27.11.: «drei Tabs … Einblenden, ausblenden und Reihenfolge? Je mit einem Icon»):
     gleiche Klassen wie Position («Grösse & Lage | Ebenen»), role=tablist, Pfeiltasten wechseln. Ohne gewähltes Objekt
     nur «Reihenfolge»; mit Objekt der zuletzt benutzte Tab (editor_ui.fxSubtab), Vorgabe Einblenden. */
  const FX_TABS = [
    { id: 'in', icon: 'sun', label: () => I.animIn || 'Einblenden' },
    { id: 'out', icon: 'moon', label: () => I.animOut || 'Ausblenden' },
    { id: 'text', icon: 'pencil', label: () => I.fxText || 'Text' },   // 4.5.4 (Urs 29.11.): eigener Reiter für Text-Animationen
    { id: 'order', icon: 'list', label: () => I.fxOrder || 'Reihenfolge' },
  ];

  function fxTabsHtml(aktiv, einzeln, isText) {
    const pick = I.fxPickObject || 'Objekt wählen';
    return '<div class="props-pos-subtabs props-fx-subtabs" role="tablist" aria-label="' + escapeHtml(I.tabEffect || I.sideTabEffects || 'Effekte') + '">'
      + FX_TABS.map((t) => {
        const an = t.id === aktiv;
        const aus = (!einzeln && t.id !== 'order') || (t.id === 'text' && !isText);
        return '<button type="button" class="props-pos-subtab props-fx-subtab' + (an ? ' active' : '') + '" role="tab" id="fxTab_' + t.id
          + '" data-fx-subtab="' + t.id + '" aria-selected="' + (an ? 'true' : 'false') + '" aria-controls="fxTabPanel" tabindex="' + (an ? '0' : '-1') + '"'
          + (aus ? ' disabled aria-disabled="true" title="' + escapeHtml(pick) + '"' : '') + '>'
          + hubSpriteIcon(t.icon) + '<span>' + escapeHtml(t.label()) + '</span></button>';
      }).join('')
      + '</div>';
  }

  function wireFxTabs(panel) {
    const leiste = panel.querySelector('.props-fx-subtabs');
    if (!leiste) return;
    const wechsle = (id) => {
      if (['in', 'out', 'text', 'order'].indexOf(id) === -1 || id === SF.activeFxSubtab) return;
      SF.activeFxSubtab = id;
      persistEditorUi({});
      refreshPropsPanel();
      document.getElementById('fxTab_' + id)?.focus();
    };
    leiste.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-fx-subtab]');
      if (!btn || btn.disabled) return;
      e.preventDefault();
      wechsle(btn.dataset.fxSubtab);
    });
    leiste.addEventListener('keydown', (e) => {
      if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
      const tabs = [...leiste.querySelectorAll('[data-fx-subtab]:not([disabled])')];
      if (tabs.length < 2) return;
      const i = Math.max(0, tabs.indexOf(document.activeElement));
      let n = i;
      if (e.key === 'ArrowLeft') n = (i - 1 + tabs.length) % tabs.length;
      if (e.key === 'ArrowRight') n = (i + 1) % tabs.length;
      if (e.key === 'Home') n = 0;
      if (e.key === 'End') n = tabs.length - 1;
      e.preventDefault();
      wechsle(tabs[n].dataset.fxSubtab);
    });
  }

  /** Kopfzeile im Tab: Häkchen «Beim Wählen abspielen» (4.7.1) und kleines ▶ (3.11.0): zeigt diesen Effekt einmal auf der Bühne,
      im Reiter Text (teil 'ta') in der Vorschau darunter. */
  function fxPlayOneHtml(teil, titel, abspielbar) {
    const auto = toggleRow('data-fx-auto-play', fxAutoPlayAn(), I.fxAutoPlay || 'Beim Wählen abspielen', 'props-fx-auto');
    let knopf = '';
    if (abspielbar) {
      const tip = teil === 'ta'
        ? (I.taPreviewPlay || 'Vorschau nochmals abspielen')
        : (I.animPlayOne || 'Diesen Effekt einmal auf der Bühne zeigen') + ' (' + titel + ')';
      knopf = '<button type="button" class="hub-icon-btn props-fx-play" data-fx-play-one="' + teil + '" title="' + escapeHtml(tip)
        + '" aria-label="' + escapeHtml(tip) + '"><span aria-hidden="true">▶</span></button>';
    }
    return '<div class="props-fx-tabhead">' + auto + knopf + '</div>';
  }

  /* ---- Gleich abspielen beim Wählen (4.7.1, Urs 29.11.: «wenn ich einen Effekt anwähle, der gleich mal abspielt») ----
     Einblenden/Ausblenden: der gewählte Effekt läuft einmal auf der Bühne (wie ▶). Text: kleine Vorschau oben im Reiter
     (iframe preview.php?ta=<Objekt>, gleicher Renderer wie die Wiedergabe, Rechte wie Abspielen); vor dem Laden wird gespeichert
     (SFEditor.flush wie beim Abspielen), darum zeigt sie den aktuellen Stand. Schnelle Wahl nacheinander: nur die letzte (250 ms). */
  const FX_WAHL_MS = 250;
  function fxAutoPlayAn() {
    if (SF.fxAutoPlayWahl === true || SF.fxAutoPlayWahl === false) return SF.fxAutoPlayWahl;
    try { return !window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) { return true; }
  }

  let fxWahlUhr = null;
  function fxWahlAbspielen(node, teil) {
    if (!fxAutoPlayAn()) return;
    clearTimeout(fxWahlUhr);
    fxWahlUhr = setTimeout(() => {
      fxWahlUhr = null;
      if (!node || typeof node.getLayer !== 'function' || !node.getLayer()) return;   // inzwischen gelöscht
      /* Text-Animation am Objekt: die Bühne kann sie nicht zeigen, ▶ öffnete dafür Abspielen; beim Wählen nicht. */
      const ta = nodeTextAnim(node);
      if (ta && (teil === 'out' ? ta.wann !== 'anfang' && !!nodeExit(node) : taMitAnfang(ta))) return;
      playEffectOnStage(node, teil);
    }, FX_WAHL_MS);
  }

  const taVor = { frame: null, box: null, node: null, uhr: null, auto: false, lauf: 0 };

  function taVorschauHtml() {
    const w = Math.max(1, parseInt(SF.meta && SF.meta.width, 10) || 1920);
    const h = Math.max(1, parseInt(SF.meta && SF.meta.height, 10) || 1080);
    const titel = I.taPreview || 'Vorschau der Text-Animation';
    return '<div class="props-fx-tav is-loading" style="aspect-ratio:' + w + ' / ' + h + ';" role="img" aria-label="' + escapeHtml(titel) + '">'
      + '<iframe class="props-fx-tav-frame" title="' + escapeHtml(titel) + '" tabindex="-1" aria-hidden="true"></iframe></div>';
  }

  /* Nach jedem Aufbau des Reiters: neue Vorschau laden (ruhig), ausser eine Wahl steht an — die lädt gleich mit Abspielen. */
  function taVorschauVerbinden(panel, node) {
    const frame = node ? panel.querySelector('.props-fx-tav-frame') : null;
    taVor.frame = frame;
    taVor.box = frame ? frame.parentElement : null;
    taVor.node = frame ? node : null;
    if (!frame) return;
    frame.addEventListener('load', () => {
      let ok = false;
      try { ok = !!(frame.contentWindow && frame.contentWindow.sfTaVorschau); } catch (e) { ok = false; }
      if (!ok && frame.getAttribute('src') && frame.parentElement) {
        frame.parentElement.classList.remove('is-loading');
        frame.parentElement.classList.add('is-error');
        frame.parentElement.setAttribute('title', I.animPlayError || 'Folie konnte nicht geladen werden.');
      }
    });
    if (taVor.uhr) return;
    taVorschauLaden();
  }

  /* Wahl im Reiter Text: Vorschau entprellt neu laden, mit Abspielen, wenn «Beim Wählen abspielen» an ist. */
  function taVorschauWahl() {
    if (fxAutoPlayAn()) taVor.auto = true;
    clearTimeout(taVor.uhr);
    taVor.uhr = setTimeout(() => {
      taVor.uhr = null;
      taVorschauLaden();
    }, FX_WAHL_MS);
  }

  async function taVorschauLaden() {
    const frame = taVor.frame;
    const node = taVor.node;
    if (!frame || !node || !document.contains(frame)) return;
    const lauf = ++taVor.lauf;
    try {
      if (SF.canEdit && window.SFEditor) await window.SFEditor.flush();
    } catch (e) { /* Speichern meldet selbst */ }
    if (lauf !== taVor.lauf || taVor.frame !== frame || !document.contains(frame)) return;
    const auto = taVor.auto;
    taVor.auto = false;
    if (taVor.box) { taVor.box.classList.add('is-loading'); taVor.box.classList.remove('is-error'); taVor.box.removeAttribute('title'); }
    frame.src = 'preview.php?id=' + encodeURIComponent(SF.id) + '&slide=' + SF.currentIndex + '&ta=' + encodeURIComponent(node.id())
      + (auto ? '&auto=1' : '') + '&_=' + Date.now();
  }

  /* ▶ im Reiter Text: geladene Vorschau von vorn abspielen, sonst neu laden mit Abspielen. */
  function taVorschauNochmals() {
    let w = null;
    try { w = taVor.frame && taVor.frame.contentWindow && taVor.frame.contentWindow.sfTaVorschau; } catch (e) { w = null; }
    if (w && !taVor.uhr && taVor.box && !taVor.box.classList.contains('is-loading')) { w.abspielen(); return; }
    taVor.auto = true;
    clearTimeout(taVor.uhr);
    taVor.uhr = null;
    taVorschauLaden();
  }

  window.addEventListener('message', (e) => {
    if (!taVor.frame || e.origin !== window.location.origin || e.source !== taVor.frame.contentWindow) return;
    if ((e.data || {}).type === 'sf-ta-vorschau-bereit' && taVor.box) taVor.box.classList.remove('is-loading');
  });

  /* ---------- Reiter «Zeitstrahl» (3.12.48) ----------
     Der Reiter ist nur sichtbar, solange genau ein Zeitstrahl markiert ist (Urs 27.11.). Eingaben ändern das Modell
     im Knoten, zeichnen die Bühne neu und laufen über scheduleSave() (Speichern und Rückgängig wie jede Änderung). */
  function isTimelineNode(node) {
    return !!(node && node.getAttr && node.getAttr('objType') === 'timeline');
  }

  function renderTimelinePanel(node, opts) {
    const tab = document.getElementById('propsSideTabTimeline');
    const panel = document.getElementById('propsTimelinePanel');
    const tl = (isTimelineNode(node) && SF.selectedNodes.length === 1) ? node : null;
    if (tab) tab.hidden = !tl;
    if (!tl) {
      SF.tlPanelNode = null;
      if (panel) panel.innerHTML = '';
      if (SF.activeSideTab === 'timeline') setSideTab('format', { persist: false });
      return;
    }
    if (!panel) return;
    /* Während des Tippens nicht neu aufbauen (sonst springt die Schreibmarke weg). */
    const force = !!(opts && opts.force);
    if (!force && SF.tlPanelNode === tl && panel.contains(document.activeElement)) return;
    SF.tlPanelNode = tl;
    const daten = window.SfTimeline.normalize(tl.getAttr('tlData'));
    tl.setAttr('tlData', daten);
    window.SfTimeline.panel(panel, daten, {
      I: I,
      colors: (SF.brandColors || []).map((c) => c && c.hex),
      focus: opts && opts.focus,
      onChange: (rebuild, info) => {
        tl.setAttr('tlData', window.SfTimeline.normalize(daten));
        drawTimeline(tl);
        refreshCanvas();
        scheduleSave();
        if (rebuild) renderTimelinePanel(tl, { force: true, focus: info && info.focus });
      },
    });
  }

  function openTimelineTab(node) {
    if (!isTimelineNode(node)) return;
    if (SF.selectedNode !== node || SF.selectedNodes.length !== 1) selectNode(node);
    renderTimelinePanel(node, { force: true });
    setSideTab('timeline');
  }

  function renderPropsPanel(node) {
    const textPanel = document.getElementById('propsTextStilPanel');
    const templatesPanel = document.getElementById('propsTextTemplatesPanel');
    const objectPanel = document.getElementById('propsObjectPanel');
    if (!textPanel && !objectPanel && !document.getElementById('propsEffectsPanel')) return;

    renderTimelinePanel(node);
    if (!node) {
      if (textPanel) textPanel.innerHTML = '';
      if (templatesPanel) templatesPanel.innerHTML = '';
      if (objectPanel) objectPanel.innerHTML = '';
      renderPositionPanel(null);
      renderEffectsPanel(null, null, false);
      syncFormatSubtabs(null);
      syncRibbonObjectColor();
      syncRibbonObjectShapes(null);
      syncRibbonObjectDelete();
      return;
    }

    const obj = nodeToObject(node);
    const isText = obj.type === 'text';

    renderPositionPanel(node);
    renderEffectsPanel(node, obj, isText);

    if (isText) {
      if (objectPanel) objectPanel.innerHTML = '';
      renderTextStilPanel(textPanel, node, obj);
      renderTextTemplatesPanel(templatesPanel, obj);
      syncFormatSubtabs(node);
      syncRibbonObjectShapes(node);   // 4.17.0: Dynamisches Textfeld zeigt hier seine Marken-Knöpfe, sonst ausgeblendet
      wirePropsPanel(node, obj);
      syncRibbonObjectColor();
      syncRibbonObjectDelete();
      return;
    }

    if (textPanel) textPanel.innerHTML = '';
    if (templatesPanel) templatesPanel.innerHTML = '';
    if (objectPanel) objectPanel.innerHTML = '';
    syncFormatSubtabs(node);
    syncRibbonObjectShapes(node);
    wirePropsPanel(node, obj);
    syncRibbonObjectColor();
    syncRibbonObjectDelete();
  }

  /* Unterreiter «Effekte» (4.8.0): Schrift-Stile wie Canva, an der Stelle des früheren Reiters «Text» (Rohtext + Format-Knöpfe;
     Text wird auf der Folie bearbeitet, formatiert im Menüband). Kacheln mit «Ag»-Vorschau (feste Klassen, keine Nutzerwerte). */
  const TS_ART_LISTE = ['keiner'].concat(Object.keys(TS_ARTEN));
  const TS_EINHEIT = { richtung: '°', deckkraft: '%' };
  function tsText(key, fallback) {
    return (I.textStil && I.textStil[key]) || fallback;
  }
  function tsArtName(art) {
    return (I.textStil && I.textStil.art && I.textStil.art[art]) || art;
  }
  function tsKachelHtml(art, aktiv) {
    const name = tsArtName(art);
    return '<button type="button" class="format-toggle-btn sf-ts-tile' + (aktiv ? ' active' : '') + '" data-ts-art="' + escapeHtml(art)
      + '" aria-pressed="' + (aktiv ? 'true' : 'false') + '" title="' + escapeHtml(name) + '">'
      + '<span class="sf-ts-ag sf-ts-ag--' + escapeHtml(art) + '" aria-hidden="true">Ag</span>'
      + '<span class="sf-ts-name">' + escapeHtml(name) + '</span></button>';
  }
  function tsRangeHtml(id, label, min, max, value, unit) {
    return '<div><label for="' + id + '">' + escapeHtml(label) + '</label>'
      + '<input type="range" id="' + id + '" min="' + min + '" max="' + max + '" step="1" value="' + value + '" data-hub-range'
      + (unit ? ' data-hub-range-unit="' + escapeHtml(unit) + '"' : '') + ' aria-label="' + escapeHtml(label) + '"></div>';
  }

  function renderTextStilPanel(panel, node, obj) {
    if (!panel) return;
    const ts = normTextStil(obj.textStil);
    const form = normTextForm(obj.textForm);
    const art = ts ? ts.art : 'keiner';
    let body = '<label>' + escapeHtml(tsText('stil', 'Stil')) + '</label>'
      + '<div class="sf-ts-grid" id="p_tsArt" role="group" aria-label="' + escapeHtml(tsText('stil', 'Stil')) + '">'
      + TS_ART_LISTE.map((a) => tsKachelHtml(a, a === art)).join('') + '</div>';
    if (ts) {
      Object.keys(TS_ARTEN[art]).forEach((k) => {
        const id = 'p_ts_' + k;
        const label = tsText(k, k);
        if (typeof TS_ARTEN[art][k] === 'string') {
          const leer = k === 'farbe' && TS_FARBE_LEER[art];
          const wert = ts[k] || (obj.color && /^#[0-9a-f]{6}$/i.test(obj.color) ? obj.color.toLowerCase() : '#ffffff');
          body += '<div><label for="' + id + '">' + escapeHtml(label) + '</label>'
            + '<input type="color" id="' + id + '" value="' + escapeHtml(wert) + '" aria-label="' + escapeHtml(label) + '"></div>';   // HubColorPicker via sf-color.js (siehe fieldColor)
          if (leer) {
            body += toggleRow('id="p_ts_farbeText"', !ts.farbe, tsText('wieSchrift', 'Wie die Schriftfarbe'));
          }
        } else {
          const b = TS_BEREICH[k] || [0, 100];
          body += tsRangeHtml(id, label, b[0], b[1], ts[k], TS_EINHEIT[k] || '');
        }
      });
    }
    const spN = nodeTextCols(node);
    body += '<div class="props-row"><label for="p_tcCols">' + escapeHtml(tsText('spalten', 'Spalten')) + '</label>'
      + '<select id="p_tcCols"' + (SF.canEdit ? '' : ' disabled') + '>'
      + [1, 2, 3, 4].map((n) => '<option value="' + n + '"' + (n === spN ? ' selected' : '') + '>' + n + '</option>').join('') + '</select></div>';
    if (spN > 1) body += tsRangeHtml('p_tcGap', tsText('spaltenAbstand', 'Spaltenabstand (Zehntel der Schrifthöhe)'), 0, 30, Math.round(nodeTextColGap(node) * 10), '');
    body += toggleRow('id="p_tfKurve"', !!form, tsText('kurve', 'Text im Bogen'));
    if (form) {
      body += tsRangeHtml('p_tfKruemmung', tsText('kruemmung', 'Krümmung'), -100, 100, form.kruemmung, '');
      body += '<div class="props-video-note">' + escapeHtml(tsText('kurveHint', 'Im Bogen steht der Text in einer Zeile in der Grundschrift des Objekts; eine Text-Animation läuft fürs ganze Objekt.')) + '</div>';
    }
    if (SF.canEdit) {
      body += propsTransferRowHtml('copyTextStilBtn', 'pasteTextStilBtn', tsText('kopieren', 'Stil kopieren'), tsText('einfuegen', 'Stil einfügen'),
        !!SF.textStilClipboard, ['files', 'inbox']);
    }
    panel.innerHTML = ribbonPropsSection('', body, 'props-text-stil');
  }

  /** Schrift-Stil kopieren/einfügen (4.9.2, Urs 29.11. «Möglichkeit, den Effekt zu kopieren»): wie Animation kopieren,
      Einfügen wirkt auf alle markierten Textobjekte; ein Speichern = ein Rückgängig-Schritt (pushHistory beim Speichern). */
  function copyTextStilFromNode(node) {
    const ts = nodeTextStil(node);
    const tf = nodeTextForm(node);
    SF.textStilClipboard = { textStil: ts ? JSON.parse(JSON.stringify(ts)) : null, textForm: tf ? JSON.parse(JSON.stringify(tf)) : null };
    setSaveStatus(I.propsCopied || 'Kopiert');
  }
  function pasteTextStilToSelection(node) {
    const c = SF.textStilClipboard;
    if (!c) return;
    const ziele = (SF.selectedNodes.length ? SF.selectedNodes : [node]).filter((n) => n && n.getAttr('objType') === 'text');
    if (!ziele.length) return;
    ziele.forEach((n) => {
      n.setAttr('textStil', c.textStil ? normTextStil(JSON.parse(JSON.stringify(c.textStil))) || undefined : undefined);
      n.setAttr('textForm', c.textForm ? normTextForm(JSON.parse(JSON.stringify(c.textForm))) || undefined : undefined);
    });
    refreshCanvas();
    scheduleSave();
    refreshPropsPanel();
  }

  function wireTextStilPanel(node) {
    const grid = document.getElementById('p_tsArt');
    if (!grid) return;
    document.getElementById('copyTextStilBtn')?.addEventListener('click', () => { copyTextStilFromNode(node); refreshPropsPanel(); });
    document.getElementById('pasteTextStilBtn')?.addEventListener('click', () => pasteTextStilToSelection(node));
    const nach = (neu) => { refreshCanvas(); scheduleSave(); if (neu) refreshPropsPanel(); };
    grid.querySelectorAll('[data-ts-art]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const art = btn.dataset.tsArt;
        const alt = nodeTextStil(node);
        node.setAttr('textStil', art === 'keiner' ? undefined : normTextStil(alt && alt.art === art ? alt : { art: art }) || undefined);
        nach(true);
      });
    });
    const ts = nodeTextStil(node);
    if (ts) {
      Object.keys(TS_ARTEN[ts.art]).forEach((k) => {
        const el = document.getElementById('p_ts_' + k);
        if (!el) return;
        el.addEventListener('input', () => {
          const neu = Object.assign({}, nodeTextStil(node));
          neu[k] = el.value;
          node.setAttr('textStil', normTextStil(neu) || undefined);
          const leer = document.getElementById('p_ts_farbeText');
          if (k === 'farbe' && leer) leer.checked = false;
          nach(false);
        });
      });
      const leer = document.getElementById('p_ts_farbeText');
      if (leer) {
        leer.addEventListener('change', () => {
          const neu = Object.assign({}, nodeTextStil(node));
          const feld = document.getElementById('p_ts_farbe');
          neu.farbe = leer.checked ? '' : ((feld && feld.value) || '#ffffff');
          node.setAttr('textStil', normTextStil(neu) || undefined);
          nach(false);
        });
      }
    }
    const spSel = document.getElementById('p_tcCols');
    if (spSel) {
      spSel.addEventListener('change', () => {
        const n = parseInt(spSel.value, 10) || 1;
        node.setAttr('textCols', n > 1 ? n : undefined);
        if (n > 1) node.setAttr('animPerLine', undefined);   // Zeilenweise Animation kennt keine Spalten
        node._sfLayout = null;
        nach(true);
      });
    }
    const spGap = document.getElementById('p_tcGap');
    if (spGap) {
      spGap.addEventListener('input', () => {
        node.setAttr('textColGap', Math.max(0, Math.min(3, (parseFloat(spGap.value) || 0) / 10)));
        node._sfLayout = null;
        nach(false);
      });
    }
    const kurve = document.getElementById('p_tfKurve');
    if (kurve) {
      kurve.addEventListener('change', () => {
        node.setAttr('textForm', kurve.checked ? normTextForm({ art: 'kurve', kruemmung: 50 }) : undefined);
        if (kurve.checked) node.setAttr('animPerLine', undefined);   // im Bogen gibt es keine Zeilen einzeln
        nach(true);
      });
    }
    const kr = document.getElementById('p_tfKruemmung');
    if (kr) {
      kr.addEventListener('input', () => {
        node.setAttr('textForm', normTextForm({ art: 'kurve', kruemmung: kr.value }));
        nach(false);
      });
    }
  }

  function renderTextTemplatesPanel(panel, obj) {
    if (!panel) return;
    if (!SF.hasLayoutSet) {
      panel.innerHTML = '';
      return;
    }
    let phBody = logosPlaceholderSelectHtml(obj.setRole || obj.logosRole || '');
    phBody += '<div class="props-video-note" style="margin-top:8px;">' + I.setPlaceholderHint + '</div>';
    panel.innerHTML = ribbonPropsSection('', phBody, 'props-text-placeholders');
  }

  function propsHelpOpen(id) {
    try {
      return localStorage.getItem('sf_props_help_' + id) === '1';
    } catch (e) {
      return false;
    }
  }

  function propsHelpDisclosure(id, title, bodyHtml) {
    return '<details class="props-help-disclosure"' + (propsHelpOpen(id) ? ' open' : '') + ' data-help-id="' + escapeHtml(id) + '">' +
      '<summary class="props-help-summary">' + escapeHtml(title) + '</summary>' +
      '<div class="props-help-body">' + bodyHtml + '</div>' +
      '</details>';
  }

  function bindPropsHelpDisclosures(root) {
    if (!root) return;
    root.querySelectorAll('.props-help-disclosure[data-help-id]').forEach((el) => {
      if (el.dataset.wired === '1') return;
      el.dataset.wired = '1';
      el.addEventListener('toggle', () => {
        try {
          localStorage.setItem('sf_props_help_' + el.dataset.helpId, el.open ? '1' : '0');
        } catch (e) { /* ignore */ }
      });
    });
  }

  function fieldNumber(id, label, value) {
    return '<div><label for="' + id + '">' + label + '</label><input type="number" id="' + id + '" value="' + value + '" data-hub-step></div>';
  }
  /* Farbfelder im Editor (fieldColor, Schrift-Stile p_ts_*, Bildfilter bf_farbe, …): sf-color.js (über includes/header.php)
     hüllt jedes <input type="color"> per MutationObserver in HubColorPicker (Farbfeld + «Marken ▾»); ein Klick auf eine
     Markenfarbe meldet `input`. Darum hier nur das nackte Feld und kein data-sf-color="aus" (4.9.2, Controller U1). */
  function fieldColor(id, label, value) {
    return '<div><label for="' + id + '">' + label + '</label><input type="color" id="' + id + '" value="' + value + '"></div>';
  }
  /** Hub-Schalter (4.9.2, Urs 29.11. «mach ein toggle»): .hub-toggle wie Lab, Beschriftung links, Schalter rechts, eine Zeile.
      `attrs` sind feste Attribute aus dem Code (id/data-*), keine Nutzerwerte; die Beschriftung wird maskiert. */
  function toggleRow(attrs, checked, label, extraClass) {
    return '<label class="hub-toggle sf-toggle' + (extraClass ? ' ' + extraClass : '') + '"><span class="hub-toggle-label">' + escapeHtml(label || '')
      + '</span><input type="checkbox" role="switch" ' + attrs + (checked ? ' checked' : '') + '><span class="hub-toggle-track" aria-hidden="true"></span></label>';
  }
  /** Häkchen-Zeile in den Tabellen-Eigenschaften. */
  function tableCheck(id, label, checked) {
    return '<label class="props-check-row"><input type="checkbox" id="' + id + '" style="width:auto;"'
      + (checked ? ' checked' : '') + '> ' + escapeHtml(label) + '</label>';
  }
  /** Zwischenüberschrift in den Tabellen-Eigenschaften. */
  function tableHead(label) {
    return '<div class="options-subtitle">' + escapeHtml(label) + '</div>';
  }
  /** Farbfeld mit den Markenfarben darunter. */
  function tableColorField(id, label, value) {
    return fieldColor(id, escapeHtml(label), value);
  }
  /** Kleiner Knopf für die Tabellen-Eigenschaften (Zeile/Spalte mehr oder weniger). */
  function tableBtn(id, label) {
    return '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="'
      + id + '" style="flex:1;">' + escapeHtml(label) + '</button>';
  }
  function fieldRange(id, label, value) {
    return '<div><label for="' + id + '">' + label + ' (' + value + '%)</label><input type="range" id="' + id + '" min="0" max="100" value="' + value + '" data-hub-range data-hub-range-unit="%"></div>';
  }
  function fieldRangePlain(id, label, min, max, value) {
    return '<div><label for="' + id + '">' + label + ' (' + value + '°)</label><input type="range" id="' + id + '" min="' + min + '" max="' + max + '" value="' + value + '" data-hub-range data-hub-range-unit="°"></div>';
  }
  function fieldTextarea(id, label, value) {
    return '<label for="' + id + '">' + label + '</label><textarea id="' + id + '" class="props-text-autoheight" rows="1">' + escapeHtml(value) + '</textarea>';
  }
  function fieldSelect(id, label, options, selected) {
    return '<div><label for="' + id + '">' + label + '</label><select id="' + id + '">' +
      options.map(o => '<option value="' + o + '"' + (o === selected ? ' selected' : '') + '>' + o + '</option>').join('') +
      '</select></div>';
  }
  function fieldSelectKV(id, label, options, selected) {
    return '<div><label for="' + id + '">' + label + '</label><select id="' + id + '">' +
      options.map(o => '<option value="' + o.value + '"' + (o.value === selected ? ' selected' : '') + '>' + o.label + '</option>').join('') +
      '</select></div>';
  }
  function accordionGroup(id, label, bodyHtml) {
    const isOpen = SF.activeFormatGroup === id;
    return '<div class="props-accordion-group props-panel-accordion' + (isOpen ? ' open' : '') + '" data-accordion-group="' + id + '">' +
      '<button type="button" class="props-layers-header props-panel-accordion-header">' + escapeHtml(label) + '<span class="props-accordion-chevron">▾</span></button>' +
      '<div class="props-accordion-body props-panel-accordion-body">' + bodyHtml + '</div>' +
      '</div>';
  }
  function fieldRibbonShapePicker(id, options, selected) {
    return '<div class="ribbon-tall-row ribbon-shape-style-row" id="' + id + '_group" data-picker-field="' + id + '">' +
      options.map(o => {
        const flipCls = o.flip ? ' ribbon-shape-style-btn--flip' : '';
        const glyph = o.icon || '•';
        return '<button type="button" class="ribbon-btn ribbon-btn-tall ribbon-shape-style-btn' + (o.value === selected ? ' active' : '') + flipCls +
          '" data-icon-value="' + o.value + '" title="' + escapeHtml(o.label) + '" aria-label="' + escapeHtml(o.label) + '">' +
          '<span class="ribbon-shape-glyph" aria-hidden="true">' + glyph + '</span>' +
          '<span class="ribbon-btn-label">' + escapeHtml(o.label) + '</span></button>';
      }).join('') +
      '</div>';
  }

  /* Regler für Pfeil-Spitze/-Schaft (3.12.10), Aufbau wie der Deckkraft-Regler im Positionsbereich. */
  function fieldArrowRange(id, label, min, max, value) {
    const v = parseInt(value, 10) || min;
    /* Regler + Zahlenfeld über HubNumberStep (data-hub-range, Standard seit Hub 2.37.0). */
    return '<label class="sf-arrow-slider" for="' + id + '" title="' + escapeHtml(label) + '">'
      + '<span class="sf-arrow-slider-label">' + escapeHtml(label) + '</span>'
      + '<input type="range" id="' + id + '" min="' + min + '" max="' + max + '" value="' + v + '" aria-label="' + escapeHtml(label) + '" data-hub-range data-hub-range-unit="%">'
      + '</label>';
  }


  function fieldRibbonStarPoints(id, value) {
    const fullLabel = I.starPoints || 'Anzahl Zacken';
    const shortLabel = I.starPointsLabel || 'Zacken';
    return '<div class="ribbon-shape-star-field">' +
      '<span class="ribbon-btn-label ribbon-shape-star-label">' + escapeHtml(shortLabel) + '</span>' +
      '<input type="number" id="' + id + '" min="3" max="20" step="1" value="' + value + '" title="' + escapeHtml(fullLabel) + '" aria-label="' + escapeHtml(fullLabel) + '">' +
      '</div>';
  }

  /* 4.13.1 (Urs 29.11.: «Kannst du das in Icons setzen?»): Auswahl als Kacheln mit Symbol und Namen (Raster wie Format › Effekte),
     gleiche Bindung wie fieldIconPicker (bindValueIconPicker, data-icon-value). */
  function fieldKachelWahl(id, label, options, selected, spalten) {
    return '<label>' + label + '</label><div class="sf-ts-grid sf-ta-wahl" style="grid-template-columns:repeat(' + (spalten || options.length)
      + ',minmax(0,1fr))" id="' + id + '_group" data-picker-field="' + id + '" role="radiogroup" aria-label="' + escapeHtml(String(label).replace(/<[^>]*>/g, '')) + '">'
      + options.map((o) => '<button type="button" class="format-toggle-btn sf-ts-tile' + (o.value === selected ? ' active' : '') + '" role="radio" aria-checked="'
        + (o.value === selected ? 'true' : 'false') + '" data-icon-value="' + escapeHtml(o.value) + '" title="' + escapeHtml(o.label) + '">'
        + '<span class="sf-ta-wahl-ico" aria-hidden="true">' + o.icon + '</span><span class="sf-ts-name">' + escapeHtml(o.label) + '</span></button>').join('')
      + '</div>';
  }
  const TA_WANN_ICONS = {
    beide: effectSvg('<path d="M4 12h4"/><path d="M7 9l3 3-3 3"/><rect x="10" y="8" width="4" height="8" rx="1"/><path d="M16 12h4"/><path d="M17 9l3 3-3 3"/>'),
    anfang: effectSvg('<path d="M3 12h7"/><path d="M7 8l4 4-4 4"/><rect x="13" y="7" width="7" height="10" rx="1.5"/>'),
    ende: effectSvg('<rect x="4" y="7" width="7" height="10" rx="1.5"/><path d="M13 12h7"/><path d="M17 8l4 4-4 4"/>'),
  };
  const TA_EINHEIT_ICONS = {
    zeichen: effectSvg('<path d="M7 18l5-12 5 12"/><path d="M9 14h6"/>'),
    wort: effectSvg('<path d="M3 15l2-6 2 6"/><path d="M3.8 13h2.4"/><path d="M10 9v6h2.5a1.5 1.5 0 0 0 0-3H10h2a1.5 1.5 0 0 0 0-3H10"/><path d="M20 10a3 3 0 1 0 0 4"/>'),
    zeile: effectSvg('<path d="M4 8h16"/><path d="M4 12h16"/><path d="M4 16h10"/>'),
  };

  const TA_RICHTUNG_ICONS = {
    hoch: effectSvg('<path d="M12 19V5"/><path d="M6 11l6-6 6 6"/>'),
    runter: effectSvg('<path d="M12 5v14"/><path d="M6 13l6 6 6-6"/>'),
    links: effectSvg('<path d="M19 12H5"/><path d="M11 6l-6 6 6 6"/>'),
    rechts: effectSvg('<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>'),
  };

  function fieldIconPicker(id, label, options, selected, groupClass) {
    const cls = 'format-toggle-group effect-icon-grid' + (groupClass ? ' ' + groupClass : '');
    return '<label>' + label + '</label><div class="' + cls + '" id="' + id + '_group" data-picker-field="' + id + '">' +
      options.map(o => '<button type="button" class="format-toggle-btn effect-icon-btn' + (o.value === selected ? ' active' : '') + '" data-icon-value="' + o.value + '" title="' + escapeHtml(o.label) + '" aria-label="' + escapeHtml(o.label) + '"' + (o.flip ? ' style="transform:scaleX(-1);"' : '') + '>' + o.icon + '</button>').join('') +
      '</div>';
  }

  function bindValueIconPicker(fieldId, onPick) {
    const group = document.getElementById(fieldId + '_group');
    if (!group) return;
    group.querySelectorAll('[data-icon-value]').forEach(btn => {
      btn.addEventListener('click', () => {
        group.querySelectorAll('[data-icon-value]').forEach(b => { b.classList.remove('active'); if (b.hasAttribute('aria-checked')) b.setAttribute('aria-checked', 'false'); });
        btn.classList.add('active');
        if (btn.hasAttribute('aria-checked')) btn.setAttribute('aria-checked', 'true');
        onPick(btn.dataset.iconValue);
      });
    });
  }

  function getTransitionValue() {
    const hidden = document.getElementById('transitionSelect');
    return hidden ? hidden.value : 'slide';
  }

  /* 4.0: Übergänge sind Einzelbefehle im Menüband (transition_*); die Knöpfe liegen im Vorrat oder in ihrer Zelle. */
  function transitionButtons() {
    return document.querySelectorAll('.sf-transition-btn[data-icon-value]');
  }

  function setTransitionPickerValue(value) {
    const hidden = document.getElementById('transitionSelect');
    if (!hidden) return;
    hidden.value = value || 'slide';
    transitionButtons().forEach(btn => {
      btn.classList.toggle('active', btn.dataset.iconValue === hidden.value);
      btn.setAttribute('aria-pressed', btn.dataset.iconValue === hidden.value ? 'true' : 'false');
    });
  }

  function initTransitionPicker() {
    const hidden = document.getElementById('transitionSelect');
    if (!hidden) return;
    transitionButtons().forEach(btn => {
      const o = TRANSITION_OPTIONS.find((x) => x.value === btn.dataset.iconValue);
      if (!o) return;
      btn.innerHTML = o.icon + '<span class="ribbon-btn-label">' + escapeHtml(o.label) + '</span>';
      btn.title = o.label;
      btn.classList.toggle('active', o.value === hidden.value);
      btn.setAttribute('aria-pressed', o.value === hidden.value ? 'true' : 'false');
    });
    transitionButtons().forEach(btn => {
      btn.addEventListener('click', () => {
        hidden.value = btn.dataset.iconValue;
        setTransitionPickerValue(hidden.value);
        /* Raster: Werte nur vorbereiten — Speichern über «Auf Auswahl/alle anwenden». */
        if (SF.editorViewMode === 'grid') return;
        scheduleSave();
      });
    });
  }
  function fieldFormatToggles(obj) {
    const items = [
      { id: 'p_bold', label: 'B', style: 'font-weight:700;', active: obj.fontWeight === 'bold', title: I.bold },
      { id: 'p_italic', label: 'I', style: 'font-style:italic;', active: !!obj.italic, title: I.italic },
      { id: 'p_underline', label: 'U', style: 'text-decoration:underline;', active: !!obj.underline, title: I.underline },
      { id: 'p_strikethrough', label: 'S', style: 'text-decoration:line-through;', active: !!obj.strikethrough, title: I.strikethrough },
      { id: 'p_uppercase', label: 'AA', style: 'font-size:0.72em; letter-spacing:0.02em;', active: !!obj.uppercase, title: I.uppercase },
      { id: 'p_smallcaps', label: 'Aa', style: 'font-variant:small-caps;', active: !!obj.smallCaps, title: I.smallcaps },
    ];
    return '<label>' + I.format + '</label><div class="format-toggle-group">' + items.map(it =>
      '<button type="button" class="format-toggle-btn' + (it.active ? ' active' : '') + '" id="' + it.id + '" data-checked="' + (it.active ? '1' : '0') + '" title="' + it.title + '" style="' + it.style + '">' + it.label + '</button>'
    ).join('') + '</div>';
  }

  function fieldCheckbox(id, label, checked) {
    return '<div><label for="' + id + '">&nbsp;</label><label style="display:flex; align-items:center; gap:6px; font-size:0.9rem; color:var(--text);"><input type="checkbox" id="' + id + '" style="width:auto;" ' + (checked ? 'checked' : '') + '> ' + label + '</label></div>';
  }
  function fieldCheckboxCompact(id, label, checked) {
    return '<label class="checkbox-compact"><input type="checkbox" id="' + id + '" style="width:auto;" ' + (checked ? 'checked' : '') + '> ' + label + '</label>';
  }
  function escapeHtml(s) {
    return (s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function applyWidth(node, type, w) {
    if (type === 'ellipse') { node.radiusX(w / 2); }
    else if (type === 'video' || type === 'audio') { node.scaleX(w / (node.getAttr('baseW') || w)); }
    else if (type === 'shape') {
      node.points(buildShapePoints(node.getAttr('shapeType'), w, node.getAttr('baseH'), nodeShapeCfg(node)));
      node.setAttr('baseW', w);
    } else if (type === 'table') {
      /* Die Tabelle rechnet mit `tableW`, nicht mit der Breite der Gruppe. */
      node.setAttr('tableW', Math.max(60, w));
      drawTable(node);
    } else if (type === 'timeline') {
      node.setAttr('tlW', Math.max(40, w));
      drawTimeline(node);
    } else if (type === 'webseite') {
      node.setAttr('wsW', Math.max(40, w));
      drawWebseite(node);
    } else if (type === 'kalender') {
      node.setAttr('kalW', Math.max(40, w));
      drawKalender(node);
      kalLaden(node);
    } else if (type === 'datenfeld') {
      node.setAttr('dfW', Math.max(40, w));
      drawDatenfeld(node);
    } else { node.width(w); }
    if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
  }

  function applyHeight(node, type, h) {
    if (type === 'ellipse') { node.radiusY(h / 2); }
    else if (type === 'video' || type === 'audio') { node.scaleY(h / (node.getAttr('baseH') || h)); }
    else if (type === 'shape') {
      node.points(buildShapePoints(node.getAttr('shapeType'), node.getAttr('baseW'), h, nodeShapeCfg(node)));
      node.setAttr('baseH', h);
    } else if (type === 'table') {
      /* Nichts: die Höhe einer Tabelle wächst mit ihrem Inhalt — von Hand gesetzt
         wäre der Wert beim nächsten Zeichnen wieder weg. */
    } else if (type === 'timeline') {
      node.setAttr('tlH', Math.max(40, h));
      drawTimeline(node);
    } else if (type === 'webseite') {
      node.setAttr('wsH', Math.max(40, h));
      drawWebseite(node);
    } else if (type === 'kalender') {
      node.setAttr('kalH', Math.max(30, h));
      drawKalender(node);
      kalLaden(node);
    } else if (type === 'datenfeld') {
      node.setAttr('dfH', Math.max(20, h));
      drawDatenfeld(node);
    } else { node.height(h); }
    if (node.getAttr('fillType') === 'gradient') applyShapeGradientVisual(node);
  }

  /** Symbol aus dem Hub-Icon-Satz (Sprite des Hubs, wie sf-ff.js devIcon); Name nur nach Muster. */
  function hubSpriteIcon(name) {
    const n = /^[a-z0-9-]{1,24}$/.test(String(name || '')) ? String(name) : 'list';
    return '<svg class="props-fx-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="'
      + escapeHtml(location.origin + '/assets/icons/hub-icons.svg#hub-i-' + n) + '"></use></svg>';
  }

  /** Zwei Knöpfe nebeneinander; mit `icons` [links, rechts] je Symbol + Text (Effekte, 3.12.2). */
  function propsTransferRowHtml(copyId, pasteId, copyLabel, pasteLabel, canPaste, icons) {
    const ico = (i) => (icons && icons[i] ? hubSpriteIcon(icons[i]) : '');
    return '<div class="props-transfer-row' + (icons ? ' props-fx-row' : '') + '">' +
      '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + copyId + '">' + ico(0) + '<span>' + escapeHtml(copyLabel) + '</span></button>' +
      '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + pasteId + '"' + (canPaste ? '' : ' disabled') + '>' + ico(1) + '<span>' + escapeHtml(pasteLabel) + '</span></button>' +
      '</div>';
  }

  /** Zwei Auswahlfelder nebeneinander (Dauer + Automatisch starten), Beschriftung mit Symbol. */
  function fxSelectPairHtml(a, b) {
    const feld = (f) => fieldSelectKV(f.id, hubSpriteIcon(f.icon) + '<span>' + f.label + '</span>', f.options, f.value);
    return '<div class="props-fx-row props-fx-selects">' + feld(a) + feld(b) + '</div>';
  }

  function copyPositionFromNode(node) {
    const obj = nodeToObject(node);
    SF.positionClipboard = {
      x: obj.x,
      y: obj.y,
      w: obj.w,
      h: obj.h,
      rotation: obj.rotation || 0,
      aspectLocked: !!node.getAttr('aspectLocked'),
      aspectRatio: node.getAttr('aspectRatio') || (obj.h ? obj.w / obj.h : 1),
    };
    setSaveStatus(I.propsCopied || 'Kopiert');
  }

  function pastePositionToNode(node) {
    if (!SF.positionClipboard || !node) return;
    const c = SF.positionClipboard;
    const type = node.getAttr('objType');
    node.scaleX(1);
    node.scaleY(1);
    if (type === 'ellipse') {
      node.x(c.x + c.w / 2);
      node.y(c.y + c.h / 2);
      applyWidth(node, type, c.w);
      applyHeight(node, type, c.h);
    } else if (type === 'objectGroup') {
      node.x(c.x);
      node.y(c.y);
      node.rotation(c.rotation || 0);
    } else {
      node.x(c.x);
      node.y(c.y);
      applyWidth(node, type, c.w);
      if (type !== 'text') applyHeight(node, type, c.h);
      node.rotation(c.rotation || 0);
      if (type !== 'text') {
        node.setAttr('aspectLocked', c.aspectLocked);
        node.setAttr('aspectRatio', c.aspectRatio);
      }
    }
    updateAnimationBadge(node);
    if (SF.transformer && SF.selectedNodes.includes(node)) SF.transformer.forceUpdate();
    refreshCanvas();
    scheduleSave();
    refreshPropsPanel();
  }

  function copyAnimationFromNode(node) {
    /* 4.10.0: Felder aus der gemeinsamen Liste FORMAT_FELDER.anim (gleiche Quelle wie «Format übertragen»). */
    const w = formatWerte(node, FORMAT_FELDER.anim);
    SF.animationClipboard = {
      animType: w.animType || 'none',
      animOrder: node.getAttr('animOrder') || 1,
      animAutoAdvance: w.animAutoAdvance || 0,
      animDuration: w.animDuration || 0,
      animPerLine: !!w.animPerLine,
      animExit: w.animExit || null,
      textAnim: w.textAnim || null,
    };
    setSaveStatus(I.propsCopied || 'Kopiert');
  }

  /* ---------- Format übertragen (4.10.0, Urs 29.11.: «nicht einfach nur "Format", sondern auch alle Effekte und
     Einstellungen») ----------
     Eine Feldliste je Art. Übertragen wird alles ausser Inhalt, Position/Grösse, Drehung, Kennung, Bildquelle, Ebene und
     Platz in der Reihenfolge (animOrder bleibt beim Ziel; kommt ein Einblenden neu dazu, ans Ende). Zwischen verschiedenen
     Arten nur die gemeinsamen Felder (Schnittmenge). Inline-Auszeichnungen im Text des Ziels (einzelne farbige Wörter) bleiben;
     übertragen wird die Grundformatierung des Objekts. «Animation kopieren» liest dieselbe Liste (FORMAT_FELDER.anim). */
  const FORMAT_FELDER = {
    anim: ['animType', 'animDuration', 'animAutoAdvance', 'animExit', 'animPerLine', 'textAnim'],
    alle: ['opacity'],
    text: ['fontFamily', 'fontSize', 'fontWeight', 'italic', 'underline', 'strikethrough', 'uppercase', 'smallCaps',
      'lineHeight', 'letterSpacing', 'color', 'align', 'textStil', 'textForm', 'textCols', 'textColGap'],
    flaeche: ['fillType', 'fill', 'gradColor1', 'gradColor2', 'gradAngle', 'gradAlpha1', 'gradAlpha2', 'gradStops'],
    kontur: ['stroke', 'strokeWidth'],
    bild: ['bildFilter', 'bildStil'],
    kalender: ['kalFormat'],
    datenfeld: ['dfFormat'],
  };
  /** Felder, die ein Objekt dieser Art trägt (für die Schnittmenge zwischen Quelle und Ziel). */
  function formatFelderFuer(type) {
    const f = FORMAT_FELDER;
    const basis = f.alle.concat(f.anim.filter((k) => k !== 'animPerLine' && k !== 'textAnim'));
    if (type === 'text') return basis.concat(['animPerLine', 'textAnim'], f.text);
    if (type === 'rect' || type === 'ellipse' || type === 'shape') return basis.concat(f.flaeche, f.kontur);
    if (type === 'image') return basis.concat(f.bild, f.kontur);
    if (type === 'video') return basis.concat(['bildFilter']);   // 4.18.0
    if (type === 'kalender') return basis.concat(f.kalender);
    if (type === 'datenfeld') return basis.concat(f.datenfeld);
    return basis;   // Tabelle, Zeitstrahl, Video, Ton, Gruppe: Deckkraft und Animationen
  }
  /** Werte der genannten Felder aus dem Objekt (tiefe Kopie). Fehlende Effekte als null, damit sie beim Ziel wegfallen. */
  function formatWerte(node, felder) {
    const obj = nodeToObject(node);
    const w = {};
    (felder || []).forEach((k) => {
      if (obj[k] !== undefined && obj[k] !== null) w[k] = JSON.parse(JSON.stringify(obj[k]));
    });
    (felder || []).forEach((k) => { if (!(k in w)) w[k] = null; });
    return w;
  }

  SF.formatClipboard = null;   // {type, werte}
  SF.formatPinsel = null;      // null | 'einmal' | 'dauer'

  /** Format des markierten Objekts aufnehmen (Kürzel bzw. Klick auf den Pinsel). */
  function formatAufnehmen() {
    const node = SF.selectedNode || (SF.selectedNodes && SF.selectedNodes[0]);
    if (!node) {
      setSaveStatus(I.formatNoSource || 'Zuerst ein Objekt markieren', true);
      return false;
    }
    const type = node.getAttr('objType');
    SF.formatClipboard = { type: type, werte: formatWerte(node, formatFelderFuer(type)) };
    setSaveStatus(I.formatCopied || 'Format kopiert');
    return true;
  }

  /** Format auf ein Objekt anwenden; nur die Felder, die Quelle und Ziel gemeinsam haben. */
  function formatAnwendenAuf(node, c) {
    const type = node.getAttr('objType');
    const erlaubt = formatFelderFuer(type);
    const w = {};
    Object.keys(c.werte).forEach((k) => {
      if (erlaubt.indexOf(k) !== -1) w[k] = c.werte[k] === null ? null : JSON.parse(JSON.stringify(c.werte[k]));
    });
    const hat = (k) => Object.prototype.hasOwnProperty.call(w, k);
    if (hat('opacity')) node.opacity(Math.max(0, Math.min(1, Number(w.opacity))));
    /* Animationen: Platz in der Reihenfolge bleibt; kommt ein Einblenden neu dazu, ans Ende (wie beim Wählen im Reiter). */
    if (hat('animType')) {
      let anim = w.animType || 'none';
      if (anim === 'text' && type !== 'text') anim = 'fade-in';   // Klick-Schritt ohne Text: gewöhnliches Einblenden
      const warOhne = !hatEinblenden(node) && !taOhneKlick(node);
      node.setAttr('animType', anim);
      let ta = null;
      if (type === 'text' && hat('textAnim')) {
        ta = normTextAnim(w.textAnim, anim);
        node.setAttr('textAnim', ta || undefined);
      }
      if (warOhne && (anim !== 'none' || taMitAnfang(ta))) node.setAttr('animOrder', hoechsterSchritt(node, 'in') + 1);
    }
    if (hat('animDuration')) node.setAttr('animDuration', w.animDuration || 0);
    if (hat('animAutoAdvance')) node.setAttr('animAutoAdvance', w.animAutoAdvance || 0);
    if (hat('animPerLine')) node.setAttr('animPerLine', !!w.animPerLine);
    if (hat('animExit')) {
      const ex = normExit(w.animExit);
      const alt = nodeExit(node);
      if (!ex) node.setAttr('animExit', undefined);
      else node.setAttr('animExit', Object.assign({}, ex, { order: alt ? alt.order : hoechsterSchritt(node, 'exit') + 1 }));
      exitNachEinblenden(node);
    }
    if (type === 'text' && hat('fontFamily')) {
      applyTextTemplateToNode(node, w);
      refreshTextCase(node);
      loadFontFamily(w.fontFamily).then(() => refreshCanvas()).catch(() => {});
    }
    if (type === 'text' && hat('textStil')) node.setAttr('textStil', normTextStil(w.textStil) || undefined);
    if (type === 'text' && hat('textForm')) node.setAttr('textForm', normTextForm(w.textForm) || undefined);
    if (hat('fillType')) setShapeFill(node, w);
    if (hat('stroke')) {
      const s = w.stroke && w.stroke !== 'transparent' ? w.stroke : undefined;
      node.stroke(s);
      node.strokeWidth(s ? (w.strokeWidth || 0) : 0);
    }
    if (type === 'datenfeld' && hat('dfFormat') && w.dfFormat && window.SfDatenfeld) {
      node.setAttr('dfFormat', window.SfDatenfeld.formatNormalize(w.dfFormat));
      drawDatenfeld(node);
    }
    if (type === 'kalender' && hat('kalFormat') && w.kalFormat && window.SfKalender) {
      node.setAttr('kalData', window.SfKalender.normalize(Object.assign({}, node.getAttr('kalData'), { kalFormat: w.kalFormat })));
      kalLaden(node);
    }
    if (type === 'image' && (hat('bildFilter') || hat('bildStil'))) {
      if (hat('bildFilter')) node.setAttr('bildFilter', normBildFilter(w.bildFilter) || undefined);
      if (hat('bildStil')) node.setAttr('bildStil', normBildStil(w.bildStil) || undefined);
      bildFilterPlanen(node);
    }
    if (type === 'video' && hat('bildFilter')) node.setAttr('bildFilter', normBildFilter(w.bildFilter) || undefined);   // 4.18.0
    updateAnimationBadge(node);
  }

  /** Format auf die Ziele anwenden: ein Rückgängig-Schritt je Übertragung, Statusmeldung «Format übertragen». */
  function formatEinfuegen(ziele) {
    const c = SF.formatClipboard;
    const liste = (ziele || []).filter((n) => n && n.getAttr && n.getAttr('objType'));
    if (!c || !liste.length || !SF.canEdit) return false;
    liste.forEach((n) => formatAnwendenAuf(n, c));
    if (SF.transformer) SF.transformer.forceUpdate();
    refreshCanvas();
    pushHistory();
    scheduleSave();
    setSaveStatus(I.formatApplied || 'Format übertragen');
    refreshPropsPanel();
    return true;
  }

  /** Pinsel-Modus: Knopf gedrückt, Mauszeiger Pinsel über der Folienfläche; bleibt beim Folienwechsel. */
  function formatPinselSetzen(modus) {
    SF.formatPinsel = modus || null;
    document.getElementById('canvasArea')?.classList.toggle('sf-format-pinsel', !!SF.formatPinsel);
    document.querySelectorAll('[data-ribbon-command="format_painter"]').forEach((b) => {
      b.classList.toggle('active', !!SF.formatPinsel);
      b.setAttribute('aria-pressed', SF.formatPinsel ? 'true' : 'false');
    });
    if (!SF.formatPinsel) return;
    setSaveStatus(modus === 'dauer'
      ? (I.formatPainterHoldHint || 'Format übertragen: auf Objekte klicken, Esc beendet')
      : (I.formatPainterHint || 'Format übertragen: auf ein Objekt klicken'));
  }

  /** Klick auf den Pinsel im Menüband: einfacher Klick = einmal, Doppelklick = Dauer-Modus bis Esc oder erneuter Klick. */
  function formatPinselKlick(e) {
    if (!SF.canEdit) return;
    if (e && e.detail >= 2) {
      if (SF.formatClipboard) formatPinselSetzen('dauer');
      return;
    }
    if (SF.formatPinsel) { formatPinselSetzen(null); return; }
    if (formatAufnehmen()) formatPinselSetzen('einmal');
  }

  /** Klick auf ein Objekt im Pinsel-Modus (aus bindNodeEvents). true = erledigt. */
  function formatPinselZiel(node) {
    if (!SF.formatPinsel || !SF.formatClipboard) return false;
    selectNodes([node]);
    formatEinfuegen([node]);
    if (SF.formatPinsel === 'einmal') formatPinselSetzen(null);
    return true;
  }

  function pasteAnimationToNode(node) {
    if (!SF.animationClipboard || !node) return;
    const c = SF.animationClipboard;
    node.setAttr('animType', c.animType);
    node.setAttr('animOrder', c.animOrder);
    node.setAttr('animAutoAdvance', c.animAutoAdvance);
    node.setAttr('animDuration', c.animDuration);
    node.setAttr('animExit', c.animExit ? Object.assign({}, c.animExit) : undefined);
    if (node.getAttr('objType') === 'text') {
      node.setAttr('animPerLine', c.animPerLine);
      node.setAttr('textAnim', c.textAnim ? Object.assign({}, c.textAnim) : undefined);
    } else if (c.animType === 'text') {
      node.setAttr('animType', 'fade-in');   // Klick-Schritt ohne Text: gewöhnliches Einblenden
    }
    updateAnimationBadge(node);
    refreshCanvas();
    scheduleSave();
    refreshPropsPanel();
  }

  function wirePropsTransferButtons(node) {
    const on = (id, event, fn) => {
      const el = document.getElementById(id);
      if (el) el.addEventListener(event, fn);
    };
    on('copyPositionBtn', 'click', () => {
      copyPositionFromNode(node);
      refreshPropsPanel();
    });
    on('pastePositionBtn', 'click', () => pastePositionToNode(node));
    on('copyAnimationBtn', 'click', () => {
      copyAnimationFromNode(node);
      refreshPropsPanel();
    });
    on('pasteAnimationBtn', 'click', () => pasteAnimationToNode(node));
  }

  function alignObjectToSlide(node, type, edge, toEdge) {
    const o = nodeToObject(node);
    const w = o.w, h = o.h;
    const m = toEdge ? 0 : getSafeMargin();
    const slideW = SF.meta.width;
    const slideH = SF.meta.height;
    if (type === 'group') {
      if (edge === 'left') node.x(m);
      if (edge === 'hcenter') node.x(Math.round((slideW - w) / 2));
      if (edge === 'right') node.x(slideW - m - w);
      if (edge === 'top') node.y(m);
      if (edge === 'vcenter') node.y(Math.round((slideH - h) / 2));
      if (edge === 'bottom') node.y(slideH - m - h);
      return;
    }
    if (type === 'ellipse') {
      const rx = w / 2, ry = h / 2;
      if (edge === 'left') node.x(m + rx);
      if (edge === 'hcenter') node.x(slideW / 2);
      if (edge === 'right') node.x(slideW - m - rx);
      if (edge === 'top') node.y(m + ry);
      if (edge === 'vcenter') node.y(slideH / 2);
      if (edge === 'bottom') node.y(slideH - m - ry);
    } else {
      if (edge === 'left') node.x(m);
      if (edge === 'hcenter') node.x(Math.round((slideW - w) / 2));
      if (edge === 'right') node.x(slideW - m - w);
      if (edge === 'top') node.y(m);
      if (edge === 'vcenter') node.y(Math.round((slideH - h) / 2));
      if (edge === 'bottom') node.y(slideH - m - h);
    }
  }

  function wirePropsPanel(node, obj) {
    const type = obj.type;
    const on = (id, evt, fn) => { const el = document.getElementById(id); if (el) el.addEventListener(evt, fn); };

    document.querySelectorAll('.props-tab-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        SF.activePropsTab = btn.dataset.propstab;
        refreshPropsPanel();
      });
    });


    if (type === 'text') {
      wireTextStilPanel(node);
      if (node.getAttr('dyn') && window.SfDynText) {
        window.SfDynText.panel(document.getElementById('sfDynPanel'), {
          takt: node.getAttr('dynTakt') || 5,
          fieldNumber: fieldNumber,
          einfuegen: (marke) => dynMarkeEinfuegen(node, marke),
          text: String(node.text() || ''),
          objId: node.id ? node.id() : '',
          dynTermin: node.getAttr('dynTermin') || null,
          kalenderListe: () => apiSend('datenfeld_kalender', {}),
          terminHolen: (t) => apiSend('dyn_termin', t ? { t: t } : { obj: node.id ? node.id() : '' }),
          neuZeichnen: () => { refreshCanvas(); },
          dynTerminSetzen: (t) => {
            if (!SF.canEdit) return;
            pushHistory();
            node.setAttr('dynTermin', t || null);
            refreshCanvas();
            scheduleSave();
          },
          /* 4.67.0: ganzer Inhalt des Feldes auf eine Marke setzen (Auswahl «Zeigt/Angabe»); offene Text-Bearbeitung vorher schliessen. */
          textSetzen: (t) => {
            if (!SF.canEdit) return;
            const ie = SF.inlineEdit;
            if (ie && ie.node === node && ie.finish) ie.finish(false);
            pushHistory();
            node.text(t);
            refreshCanvas();
            scheduleSave();
          },
          taktSetzen: (min) => {
            pushHistory();
            node.setAttr('dynTakt', min);
            scheduleSave();
          },
        });
      }

      const refreshSetBtn = document.getElementById('refreshSetPlaceholderBtn');
      if (refreshSetBtn) {
        refreshSetBtn.addEventListener('click', async (e) => {
          e.preventDefault();
          e.stopPropagation();
          await refreshSetPlaceholder(node);
        });
      }

      on('p_setRole', 'change', (e) => {
        const role = e.target.value;
        const refreshBtn = document.getElementById('refreshSetPlaceholderBtn');
        if (refreshBtn) refreshBtn.disabled = !role;
        if (role) {
          node.setAttr('setRole', role);
          node.setAttr('logosRole', null);
          const label = SF.logosRoleLabels[role] || role;
          if (!node.text().trim()) node.text('«' + label + '»');
        } else {
          node.setAttr('setRole', null);
          node.setAttr('logosRole', null);
        }
        refreshCanvas();
        scheduleSave();
      });
    } else if (type === 'rect' || type === 'ellipse' || type === 'shape') {
      function recomputeShapePoints() {
        const baseW = node.getAttr('baseW'), baseH = node.getAttr('baseH');
        node.points(buildShapePoints(node.getAttr('shapeType'), baseW, baseH, nodeShapeCfg(node)));
      }
      on('p_starPoints', 'input', (e) => {
        node.setAttr('starPoints', Math.max(3, Math.min(20, parseInt(e.target.value, 10) || 5)));
        recomputeShapePoints(); refreshCanvas(); scheduleSave();
      });
      function bindIconPicker(fieldId, attrName) {
        const group = document.getElementById(fieldId + '_group');
        if (!group) return;
        group.querySelectorAll('[data-icon-value]').forEach(btn => {
          btn.addEventListener('click', () => {
            group.querySelectorAll('[data-icon-value]').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            node.setAttr(attrName, btn.dataset.iconValue);
            recomputeShapePoints(); refreshCanvas(); scheduleSave();
          });
        });
      }
      bindIconPicker('p_arrowStyle', 'arrowStyle');
      /* Zahlenfeld daneben setzt der Hub-Baustein (data-hub-range) und löst am Regler «input» aus. */
      on('p_arrowHead', 'input', (e) => {
        node.setAttr('arrowHead', Math.max(5, Math.min(95, parseInt(e.target.value, 10) || 40)));
        recomputeShapePoints(); refreshCanvas(); scheduleSave();
      });
      on('p_arrowShaft', 'input', (e) => {
        node.setAttr('arrowShaft', Math.max(5, Math.min(80, parseInt(e.target.value, 10) || 30)));
        recomputeShapePoints(); refreshCanvas(); scheduleSave();
      });
      bindIconPicker('p_bracketStyle', 'bracketStyle');
      bindIconPicker('p_bubbleStyle', 'bubbleStyle');
    } else if (type === 'kalender') {
      if (window.SfKalender) {
        window.SfKalender.panel(document.getElementById('sfKalPanel'), node.getAttr('kalData'), {
          status: node._kalStatus,
          fonts: FONT_OPTIONS,
          fontAttach: (sel) => {
            if (!sel || !window.SfFontSelect) return;
            window.SfFontSelect.attach(sel, { families: FONT_OPTIONS, hub: Array.isArray(boot.fontHubFamilies) ? boot.fontHubFamilies : [], user: boot.fontRecentUser || '' });
          },
          toggleRow: toggleRow,
          apply: (k) => {
            pushHistory();
            node.setAttr('kalData', k);
            kalLaden(node);
            scheduleSave();
          },
          aktualisieren: () => kalLaden(node, true),
          ofListe: () => apiSend('kalender_of_liste', {}),
        });
      }
    } else if (type === 'datenfeld') {
      if (window.SfDatenfeld) {
        window.SfDatenfeld.panel(document.getElementById('sfDfPanel'), { df: node.getAttr('dfData'), dfFormat: node.getAttr('dfFormat') }, {
          status: node._dfStatus,
          fonts: FONT_OPTIONS,
          fontAttach: (sel) => {
            if (!sel || !window.SfFontSelect) return;
            window.SfFontSelect.attach(sel, { families: FONT_OPTIONS, hub: Array.isArray(boot.fontHubFamilies) ? boot.fontHubFamilies : [], user: boot.fontRecentUser || '' });
          },
          toggleRow: toggleRow,
          apply: (df, fmt) => {
            pushHistory();
            const datenNeu = JSON.stringify(window.SfDatenfeld.normalize(node.getAttr('dfData'))) !== JSON.stringify(df);
            node.setAttr('dfData', df);
            node.setAttr('dfFormat', fmt);
            if (datenNeu) dfLaden(node); else drawDatenfeld(node);
            refreshCanvas();
            scheduleSave();
          },
          aktualisieren: () => dfLaden(node, true),
          kalenderListe: () => apiSend('datenfeld_kalender', {}),
          buecherListe: () => apiSend('datenfeld_buecher', {}),
          orteSuchen: (name) => apiSend('datenfeld_orte', { name: name }),
        });
      }
    } else if (type === 'timeline') {
      on('tlOpenTabBtn', 'click', () => openTimelineTab(node));
    } else if (type === 'webseite') {
      const wsSetzen = (fn, neuPruefen) => {
        const d = normWebseite(node.getAttr('wsData'));
        fn(d);
        if (neuPruefen) delete d.pruefung;
        node.setAttr('wsData', normWebseite(d));
        drawWebseite(node);
        refreshCanvas();
        scheduleSave();
      };
      on('p_wsUrl', 'change', (e) => {
        const neu = wsUrlRichtig(e.target.value);
        if (e.target.value.trim() !== '' && !neu) {
          e.target.setAttribute('aria-invalid', 'true');
          e.target.classList.add('is-invalid');
          const z = document.getElementById('p_wsZustand');
          if (z) { z.textContent = wsText('stateNein', 'blockiert') + ': ' + wsText('grundUngueltig', 'ungültige Adresse'); z.className = 'sf-ws-zustand sf-ws-zustand--nein'; }
          return;
        }
        if (neu === normWebseite(node.getAttr('wsData')).url) return;
        wsSetzen((d) => { d.url = neu; }, true);
        refreshPropsPanel();
        if (neu) wsPruefen(node);
      });
      on('p_wsPruefen', 'click', () => wsPruefen(node));
      on('p_wsZoom', 'change', (e) => { wsSetzen((d) => { d.zoom = e.target.value; }); refreshPropsPanel(); });
      on('p_wsX', 'change', (e) => { wsSetzen((d) => { d.ausschnitt.x = e.target.value; }); refreshPropsPanel(); });
      on('p_wsY', 'change', (e) => { wsSetzen((d) => { d.ausschnitt.y = e.target.value; }); refreshPropsPanel(); });
      on('p_wsTakt', 'change', (e) => { wsSetzen((d) => { d.takt = e.target.value; }); refreshPropsPanel(); });
      on('p_wsInteraktiv', 'change', (e) => wsSetzen((d) => { d.interaktiv = e.target.checked; }));
      on('p_wsFormulare', 'change', (e) => { wsSetzen((d) => { d.sandbox.formulare = e.target.checked; }); refreshPropsPanel(); });
      on('p_wsPopups', 'change', (e) => { wsSetzen((d) => { d.sandbox.popups = e.target.checked; }); refreshPropsPanel(); });
      wsVorschauFuellen(node);
    } else if (type === 'table') {
      function tabelleNeu() {
        drawTable(node);
        refreshCanvas();
        scheduleSave();
        refreshPropsPanel();
      }
      function rowsJetzt() {
        return normalizeTableRows(node.getAttr('tableRows'));
      }
      on('tblRowAdd', 'click', () => {
        const rows = rowsJetzt();
        rows.push(new Array(rows[0].length).fill(''));
        node.setAttr('tableRows', rows);
        tabelleNeu();
      });
      on('tblRowDel', 'click', () => {
        const rows = rowsJetzt();
        // Eine Zeile muss bleiben, sonst verschwindet die Tabelle lautlos.
        if (rows.length <= 1) return;
        rows.pop();
        node.setAttr('tableRows', rows);
        tabelleNeu();
      });
      on('tblColAdd', 'click', () => {
        const rows = rowsJetzt().map((r) => r.concat(['']));
        const breiten = node.getAttr('tableColWidths');
        if (Array.isArray(breiten)) node.setAttr('tableColWidths', breiten.concat([1]));
        node.setAttr('tableRows', rows);
        tabelleNeu();
      });
      on('tblColDel', 'click', () => {
        const alt = rowsJetzt();
        if (!alt[0] || alt[0].length <= 1) return;
        const rows = alt.map((r) => r.slice(0, -1));
        const breiten = node.getAttr('tableColWidths');
        if (Array.isArray(breiten)) node.setAttr('tableColWidths', breiten.slice(0, -1));
        node.setAttr('tableRows', rows);
        tabelleNeu();
      });
      /* Beim Schieben eines Reglers steht der Wert in der Beschriftung — die wird
         hier nachgeführt, statt die ganze Leiste neu zu zeichnen (das schlösse ein
         offenes Farbfenster). */
      function reglerBeschriftung(id, text, wert) {
        const l = document.querySelector('label[for="' + id + '"]');
        if (l) l.textContent = text + ' (' + wert + '%)';
      }
      function tabelleZeichnen() {
        drawTable(node); refreshCanvas(); scheduleSave();
      }
      on('p_tblHeader', 'change', (e) => {
        node.setAttr('headerRow', !!e.target.checked);
        tabelleNeu();
      });
      on('p_tblStripe', 'change', (e) => {
        const an = !!e.target.checked;
        node.setAttr('stripeRows', an);
        if (an) {
          /* Eingeschaltet soll man sofort etwas sehen. */
          const farbe = node.getAttr('stripeFill');
          if (!farbe || farbe === 'transparent') node.setAttr('stripeFill', defaultIconColor());
          if (!(Number(node.getAttr('stripeOpacity')) > 0)) node.setAttr('stripeOpacity', 0.15);
        }
        tabelleNeu();
      });
      on('p_tblFontSize', 'input', (e) => {
        node.setAttr('fontSize', Math.max(6, parseInt(e.target.value, 10) || 44));
        tabelleZeichnen();
      });
      on('p_tblColor', 'input', (e) => {
        node.setAttr('color', e.target.value);
        tabelleZeichnen();
      });
      on('p_tblHeaderColor', 'input', (e) => {
        node.setAttr('headerColor', e.target.value);
        tabelleZeichnen();
      });
      on('p_tblHeaderFill', 'input', (e) => {
        node.setAttr('headerFill', e.target.value);
        if (!(Number(node.getAttr('headerFillOpacity')) > 0)) node.setAttr('headerFillOpacity', 1);
        const regler = document.getElementById('p_tblHeaderFillOpacity');
        if (regler) {
          regler.value = String(Math.round(Math.max(0, Math.min(1, Number(node.getAttr('headerFillOpacity') ?? 1))) * 100));
          reglerBeschriftung('p_tblHeaderFillOpacity', I.tableFillStrength || 'Füllstärke', regler.value);
        }
        tabelleZeichnen();
      });
      on('p_tblHeaderFillOpacity', 'input', (e) => {
        const wert = Math.max(0, Math.min(100, parseInt(e.target.value, 10) || 0));
        node.setAttr('headerFillOpacity', wert / 100);
        reglerBeschriftung('p_tblHeaderFillOpacity', I.tableFillStrength || 'Füllstärke', wert);
        tabelleZeichnen();
      });
      on('p_tblStripeFill', 'input', (e) => {
        node.setAttr('stripeFill', e.target.value);
        tabelleZeichnen();
      });
      on('p_tblStripeOpacity', 'input', (e) => {
        const wert = Math.max(0, Math.min(100, parseInt(e.target.value, 10) || 0));
        node.setAttr('stripeOpacity', wert / 100);
        reglerBeschriftung('p_tblStripeOpacity', I.tableFillStrength || 'Füllstärke', wert);
        tabelleZeichnen();
      });
      on('p_tblBorderColor', 'input', (e) => {
        node.setAttr('borderColor', e.target.value);
        drawTable(node); refreshCanvas(); scheduleSave();
      });
      on('p_tblBorderWidth', 'input', (e) => {
        node.setAttr('borderWidth', Math.max(0, parseInt(e.target.value, 10) || 0));
        drawTable(node); refreshCanvas(); scheduleSave();
      });
    } else if (type === 'image') {
      const replaceBtn = document.getElementById('replaceAssetBtn');
      if (replaceBtn) replaceBtn.addEventListener('click', () => {
        pickObjectMedia('image', node);
      });
      document.getElementById('similarAssetBtn')?.addEventListener('click', () => aehnlichSuchen(aehnlichZiel()));
      const saveToMfBtn = document.getElementById('saveToMfBtn');
      if (saveToMfBtn) saveToMfBtn.addEventListener('click', () => saveAssetToMf(assetFilenameFromSrc(node.getAttr('src'))));
      const removeBgBtn = document.getElementById('removeBgBtn');
      if (removeBgBtn) removeBgBtn.addEventListener('click', async () => {
        const filename = assetFilenameFromSrc(node.getAttr('src'));
        if (!filename) {
          setSaveStatus(I.removeBackgroundFailed, true);
          return;
        }
        removeBgBtn.disabled = true;
        setSaveStatus(I.removeBackgroundWorking);
        try {
          const res = await api('remove_image_background', { filename });
          node.setAttr('src', res.url);
          if (isClipartIconId(node.getAttr('iconId'))) {
            node.setAttr('iconId', '');
            node.setAttr('iconColor', '');
          }
          loadImageAsync(node, res.url);
          refreshCanvas();
          scheduleSave();
          refreshPropsPanel();
          setSaveStatus(SF.i18n?.saved || 'Gespeichert');
        } catch (e) {
          setSaveStatus(e.message || I.removeBackgroundFailed, true);
        } finally {
          removeBgBtn.disabled = false;
        }
      });
      on('p_iconColor', 'input', (e) => {
        const color = e.target.value;
        node.setAttr('iconColor', color);
        loadImageAsync(node, node.getAttr('src'), color);
        refreshCanvas();
        scheduleSave();
        const preview = document.querySelector('.props-asset-preview img');
        if (preview) preview.src = iconDisplaySrc(node.getAttr('src'), color);
      });
    } else if (type === 'video' || type === 'audio') {
      const replaceBtn = document.getElementById('replaceAssetBtn');
      if (replaceBtn) replaceBtn.addEventListener('click', () => {
        pickObjectMedia(type === 'audio' ? 'audio' : 'video', node);
      });
      vorhoerAnschliessen(obj.src);
      on('p_playTrigger', 'change', (e) => {
        node.setAttr('playTrigger', e.target.value);
        scheduleSave();
        refreshPropsPanel();
      });
      on('p_playDelay', 'input', (e) => {
        node.setAttr('playDelay', Math.max(0, parseInt(e.target.value, 10) || 0));
        scheduleSave();
      });
      on('p_hideControls', 'change', (e) => {
        node.setAttr('hideControls', e.target.checked);
        scheduleSave();
      });
      on('p_loop', 'change', (e) => {
        node.setAttr('loop', e.target.checked);
        scheduleSave();
      });
      on('p_keepPlaying', 'change', (e) => {
        node.setAttr('keepPlaying', e.target.checked);
        scheduleSave();
      });
      if (type === 'video') wireVideoZeit(vidZeitZugriff(node));
    }

    // ---- Tab "Position" ----
    on('p_x', 'input', (e) => {
      const v = parseInt(e.target.value, 10) || 0;
      node.x(type === 'ellipse' ? v + node.radiusX() * node.scaleX() : v);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave();
    });
    on('p_y', 'input', (e) => {
      const v = parseInt(e.target.value, 10) || 0;
      node.y(type === 'ellipse' ? v + node.radiusY() * node.scaleY() : v);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave();
    });
    on('p_w', 'input', (e) => {
      const w = parseInt(e.target.value, 10) || 1;
      applyWidth(node, type, w);
      if (node.getAttr('aspectLocked')) {
        const ratio = node.getAttr('aspectRatio') || 1;
        const h = Math.max(1, Math.round(w / ratio));
        applyHeight(node, type, h);
        const hInput = document.getElementById('p_h');
        if (hInput) hInput.value = h;
      }
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave();
    });
    on('p_h', 'input', (e) => {
      const h = parseInt(e.target.value, 10) || 1;
      applyHeight(node, type, h);
      if (node.getAttr('aspectLocked')) {
        const ratio = node.getAttr('aspectRatio') || 1;
        const w = Math.max(1, Math.round(h * ratio));
        applyWidth(node, type, w);
        const wInput = document.getElementById('p_w');
        if (wInput) wInput.value = w;
      }
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave();
    });
    on('aspectLockBtn', 'click', () => {
      const locked = !node.getAttr('aspectLocked');
      node.setAttr('aspectLocked', locked);
      if (locked) {
        const o = nodeToObject(node);
        node.setAttr('aspectRatio', o.h ? o.w / o.h : 1);
      }
      refreshPropsPanel();
    });
    on('p_rotation', 'input', (e) => { node.rotation(parseInt(e.target.value, 10) || 0); refreshCanvas(); scheduleSave(); });
    on('p_opacity', 'input', (e) => { node.opacity(parseInt(e.target.value, 10) / 100); refreshCanvas(); scheduleSave(); });

    document.querySelectorAll('[data-align-edge]').forEach(btn => {
      let clickTimer = null;
      const applyAlign = (toEdge) => {
        alignObjectToSlide(node, type, btn.dataset.alignEdge, toEdge);
        updateAnimationBadge(node);
        refreshCanvas();
        scheduleSave();
        refreshPropsPanel();
      };
      btn.addEventListener('click', () => {
        clearTimeout(clickTimer);
        clickTimer = setTimeout(() => applyAlign(false), 250);
      });
      btn.addEventListener('dblclick', (e) => {
        e.preventDefault();
        clearTimeout(clickTimer);
        applyAlign(true);
      });
    });

    document.querySelectorAll('[data-layer]').forEach(btn => {
      btn.addEventListener('click', () => {
        const action = btn.dataset.layer === 'up' ? 'up'
          : btn.dataset.layer === 'down' ? 'down'
          : btn.dataset.layer === 'front' ? 'front'
          : 'back';
        nudgeContentLayer(node, action);
        refreshCanvas(); scheduleSave(); renderLayersPanel();
      });
    });

    // ---- Tab "Effekt" ----
    bindValueIconPicker('p_anim', (value) => {
      const wasNone = (node.getAttr('animType') || 'none') === 'none';
      node.setAttr('animType', value);
      if (value !== 'none' && wasNone) {
        // Neu: ein Klick nach dem letzten Schritt der Folie («nach vorherigem»).
        node.setAttr('animOrder', hoechsterSchritt(node, 'in') + 1);
      }
      exitNachEinblenden(node);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave(); refreshPropsPanel();
      fxWahlAbspielen(node, 'in');
    });
    const setzeEinSchritt = (nr) => {
      node.setAttr('animOrder', Math.max(1, nr));
      exitNachEinblenden(node);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave(); refreshPropsPanel();
    };
    on('p_animOrder', 'change', (e) => setzeEinSchritt(parseInt(e.target.value, 10) || 1));
    on('p_animOrder_mit', 'click', () => setzeEinSchritt(hoechsterSchritt(node, 'in') || 1));
    on('p_animOrder_nach', 'click', () => setzeEinSchritt(hoechsterSchritt(node, 'in') + 1));

    const setzeExit = (teil) => {
      const ex = nodeExit(node);
      if (!ex) return;
      node.setAttr('animExit', Object.assign({}, ex, teil));
      exitNachEinblenden(node);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave();
    };
    bindValueIconPicker('p_exit', (value) => {
      const ex = nodeExit(node);
      if (value === 'none') {
        node.setAttr('animExit', undefined);
      } else if (ex) {
        node.setAttr('animExit', Object.assign({}, ex, { type: value }));
      } else {
        node.setAttr('animExit', { type: value, order: hoechsterSchritt(node, 'exit') + 1, duration: 0, auto: 0 });
      }
      exitNachEinblenden(node);
      updateAnimationBadge(node);
      refreshCanvas(); scheduleSave(); refreshPropsPanel();
      fxWahlAbspielen(node, 'out');
    });
    on('p_exitOrder', 'change', (e) => { setzeExit({ order: Math.max(1, parseInt(e.target.value, 10) || 1) }); refreshPropsPanel(); });
    on('p_exitOrder_mit', 'click', () => { setzeExit({ order: naechsterEinSchritt(node) }); refreshPropsPanel(); });
    on('p_exitOrder_nach', 'click', () => { setzeExit({ order: eigenerEinSchritt(node) + 1 }); refreshPropsPanel(); });
    on('p_exitDuration', 'change', (e) => { setzeExit({ duration: parseInt(e.target.value, 10) || 0 }); fxWahlAbspielen(node, 'out'); });
    on('p_exitAuto', 'change', (e) => setzeExit({ auto: parseInt(e.target.value, 10) || 0 }));
    /* Start des Ausblendens (4.12.0): klick | mit | nach, mit Bezug «…:id:teil». Ein Bezug mit Kreis wird abgelehnt (bezugWaehlen meldet). */
    const ausStartSetzen = (wert, basis) => {
      const { start, bezug } = startAusWert(wert);
      const ex = nodeExit(node) || basis;
      if (!ex) return;
      const neu = Object.assign({}, ex, { start: start });
      delete neu.bezug;
      if (start === 'klick') delete neu.verzoegerung;
      node.setAttr('animExit', normExit(neu) || undefined);
      if (bezug) bezugWaehlen(node, 'aus', bezug);
      exitNachEinblenden(node);
      updateAnimationBadge(node);
    };
    on('p_exitStart', 'change', (e) => {
      ausStartSetzen(e.target.value, null);
      refreshCanvas(); scheduleSave(); refreshPropsPanel();
    });
    on('p_exitVerz', 'change', (e) => setzeExit({ verzoegerung: parseFloat(String(e.target.value).replace(',', '.')) || 0 }));
    /* Ende der Text-Animation (4.12.0): «Ohne Platz» nimmt das Ausblenden weg, sonst eigener Eintrag (Verblassen-Hülle wie bisher). */
    on('p_taEndeStart', 'change', (e) => {
      if (e.target.value === 'ohne') {
        node.setAttr('animExit', undefined);
        updateAnimationBadge(node);
      } else {
        ausStartSetzen(e.target.value, { type: 'fade', order: eigenerEinSchritt(node) + 1, duration: 0, auto: 0 });
      }
      taFertig(false);
    });
    on('p_taEndeVerz', 'change', (e) => setzeExit({ verzoegerung: parseFloat(String(e.target.value).replace(',', '.')) || 0 }));
    on('p_animAuto', 'change', (e) => {
      node.setAttr('animAutoAdvance', parseInt(e.target.value, 10) || 0);
      scheduleSave();
    });
    /* Text-Animation (4.5.0) */
    /* spielen (4.7.1): Vorschau im Reiter Text gleich abspielen (vor refreshPropsPanel, damit der Neuaufbau nicht ruhig lädt). */
    const taFertig = (spielen) => {
      taFolgen(node);
      updateAnimationBadge(node);
      if (spielen) taVorschauWahl();
      refreshCanvas(); scheduleSave(); refreshPropsPanel();
    };
    const setzeTa = (teil, spielen) => {
      const alt = nodeTextAnim(node);
      if (!alt) return;
      node.setAttr('textAnim', normTextAnim(Object.assign({}, alt, teil), node.getAttr('animType')) || undefined);
      taFertig(spielen);
    };
    bindValueIconPicker('p_textAnim', (value) => {
      const alt = nodeTextAnim(node);
      const altEffekt = alt && alt.effekt !== 'keiner' ? alt : null;
      if (value === 'none') {
        node.setAttr('textAnim', alt && alt.betonung ? normTextAnim({ effekt: 'keiner', tempo: alt.tempo, betonung: alt.betonung }) : undefined);
      } else {
        /* Neu (4.7.0): Start «Mit vorherigem», am Ende der Reihenfolge. */
        if (!altEffekt && !hatEinblenden(node)) node.setAttr('animOrder', hoechsterSchritt(node, 'in') + 1);
        const basis = altEffekt || { wann: 'anfang', tempo: alt ? alt.tempo : 5, start: 'mit', betonung: alt && alt.betonung };
        node.setAttr('textAnim', normTextAnim(Object.assign({}, basis, altEffekt ? {} : { einheit: undefined }, { effekt: value }), node.getAttr('animType')));
        node.setAttr('animPerLine', undefined);
      }
      taFertig(true);
    });
    bindValueIconPicker('p_taWann', (v) => setzeTa({ wann: v }, true));
    bindValueIconPicker('p_taEinheit', (v) => setzeTa({ einheit: v }, true));
    bindValueIconPicker('p_taRichtung', (v) => setzeTa({ richtung: v }, true));
    on('p_taDauer', 'change', (e) => setzeTa({ dauer: parseFloat(String(e.target.value).replace(',', '.')) || 0 }));
    on('p_taVerz', 'change', (e) => setzeTa({ verzoegerung: parseFloat(String(e.target.value).replace(',', '.')) || 0 }));
    on('p_taUmkehren', 'change', (e) => setzeTa({ umkehren: !!e.target.checked }, true));
    on('p_taTempo', 'change', (e) => {
      const alt = nodeTextAnim(node);
      if (!alt) return;
      node.setAttr('textAnim', normTextAnim(Object.assign({}, alt, { tempo: parseInt(e.target.value, 10) || 5 }), node.getAttr('animType')));
      scheduleSave();
      taVorschauWahl();
    });
    /* Start (4.7.0) ersetzt «Bei Klicken einblenden»: Klick = animType 'text' (eigener Schritt), sonst ohne Klick am bisherigen Platz. */
    on('p_taStart', 'change', (e) => {
      const alt = nodeTextAnim(node);
      if (!alt) return;
      const { start, bezug } = startAusWert(e.target.value);   // 4.12.0: auch «mit/nach <Objekt>»
      if (start === 'klick') {
        if (!hatEinblenden(node)) node.setAttr('animOrder', parseInt(node.getAttr('animOrder'), 10) || (hoechsterSchritt(node, 'in') + 1));
        node.setAttr('animType', 'text');
      } else {
        node.setAttr('animType', 'none');
      }
      const neu = Object.assign({}, alt, { start: start });
      delete neu.bezug;
      node.setAttr('textAnim', normTextAnim(neu, node.getAttr('animType')) || undefined);
      if (bezug) bezugWaehlen(node, 'ein', bezug);
      taFertig(false);
    });
    on('p_taBetonung', 'change', (e) => {
      const alt = nodeTextAnim(node);
      const wert = e.target.value === 'keine' ? undefined : e.target.value;
      node.setAttr('textAnim', normTextAnim(Object.assign({ effekt: 'keiner' }, alt || {}, { betonung: wert }), node.getAttr('animType')) || undefined);
      if (wert) node.setAttr('animPerLine', undefined);
      taFertig(true);
    });

    on('p_animPerLine', 'change', (e) => {
      node.setAttr('animPerLine', e.target.checked);
      scheduleSave();
    });
    on('p_animDuration', 'change', (e) => {
      node.setAttr('animDuration', parseInt(e.target.value, 10) || 0);
      scheduleSave();
      fxWahlAbspielen(node, 'in');
    });

    wirePropsTransferButtons(node);
  }

  /* 4.67.5/4.67.7: Dynamische Textfelder mit Termin-Marken zeigen auf der Bühne den echten nächsten Termin (nicht den Beispieltermin), JE FELD
     nach dessen eigener Quelle (`dynTermin`) bzw. dem Termin der Folie — auch ohne dass das Feld markiert ist. Je Quelle ein Abruf, 5 Minuten gemerkt. */
  const dynTerminMerk = {};
  function dynTerminPruefen() {
    if (!window.SfDynText || !window.SfDynText.echtSetzenFuer || !SF.layer) return;
    const knoten = SF.layer.find((n) => n.getAttr && n.getAttr('dyn') && /\{(termin\.|countdown:termin)/.test(String(n.text() || '')));
    knoten.forEach((n) => {
      const nid = n.id ? n.id() : '';
      const t = n.getAttr('dynTermin') || null;
      if (!nid || (t && !t.kalender)) return;
      const key = t ? 'f|' + JSON.stringify(t) : 'folie|' + SF.id + '|' + (SF.currentIndex != null ? SF.currentIndex : '') + '|' + nid;
      const m = dynTerminMerk[key];
      const jetzt = Date.now();
      if (m && m.ok !== undefined && jetzt - m.zeit < 300000) {
        if (n._dynKey !== key) { window.SfDynText.echtSetzenFuer(nid, m.ok ? m.termin : undefined); n._dynKey = key; }
        return;
      }
      if (m && m.laeuft) return;
      dynTerminMerk[key] = { laeuft: true, zeit: jetzt };
      apiSend('dyn_termin', t ? { t: t } : { obj: nid }).then((r) => {
        const ok = !!(r && r.hat && !r.fehler);
        dynTerminMerk[key] = { ok: ok, termin: ok ? (r.termin || null) : undefined, zeit: Date.now() };
        window.SfDynText.echtSetzenFuer(nid, ok ? (r.termin || null) : undefined);
        n._dynKey = key;
        SF.layer.batchDraw();
        try { if (typeof renderLayersPanel === 'function' && document.getElementById('propsLayersPanel')) renderLayersPanel(); } catch (e) { /* Ebenenliste nachführen ist Komfort */ }
      }).catch(() => { delete dynTerminMerk[key]; });
    });
  }

  function refreshCanvas() {
    if (SF.inlineEdit) SF.inlineEdit.restyle();   // Bearbeiten an Ort: Grundstil des Objekts nachführen (T4)
    if (SF.transformer) SF.transformer.forceUpdate();
    SF.layer.draw();
    dynTerminPruefen();
  }

  // ---------- Toolbar ----------
  function addShape(type) {
    if (type === 'image' || type === 'video' || type === 'audio') { pickObjectMedia(type); return; }

    const centerX = Math.round(SF.meta.width / 2) - 100;
    const centerY = Math.round(SF.meta.height / 2) - 60;
    const id = 'o' + Math.random().toString(16).slice(2, 10);
    let obj;
    if (type === 'text') {
      obj = { id, type: 'text', x: centerX, y: centerY, w: 599, h: 70, text: 'Neuer Text', fontFamily: 'Open Sans', fontSize: 65, fontWeight: 'normal', color: '#ffffff', align: 'left', rotation: 0, opacity: 1 };
    } else if (type === 'dyntext') {
      /* Dynamisches Textfeld (4.17.0): Textobjekt mit Marken; Knöpfe im Reiter Format. */
      obj = { id, type: 'text', dyn: true, dynTakt: 5, x: centerX - 200, y: centerY, w: 900, h: 70, text: '{datum}', fontFamily: 'Open Sans', fontSize: 56, fontWeight: 'normal', color: '#ffffff', align: 'left', rotation: 0, opacity: 1 };
    } else if (type === 'markdown-text') {
      const label = I.textFieldDefault || 'Textfeld';
      obj = { id, type: 'text', x: centerX, y: centerY, w: 599, h: 70, text: label, fontFamily: 'Open Sans', fontSize: 65, fontWeight: 'normal', color: '#ffffff', align: 'left', rotation: 0, opacity: 1 };
    } else if (type === 'table') {
      /* Drei Spalten, Kopfzeile und zwei Zeilen — eine Tabelle, die man sofort
         sieht und füllt, statt einer leeren Fläche. Breite wie ein Textfeld. */
      const kopf = I.tableHeaderCell || 'Überschrift';
      obj = Object.assign({
        id, type: 'table', x: centerX - 200, y: centerY, w: 1000, h: 200, rotation: 0, opacity: 1,
        rows: [[kopf, kopf, kopf], ['', '', ''], ['', '', '']],
        colWidths: [1, 1, 1],
      }, TABLE_DEFAULTS);
    } else if (type === 'timeline') {
      /* Zeitstrahl mit drei Beispiel-Ereignissen über die Folienbreite (3.12.48). */
      const tw = Math.round(SF.meta.width * 0.84), th = Math.round(SF.meta.height * 0.64);
      obj = Object.assign({
        id, type: 'timeline', rotation: 0, opacity: 1,
        x: Math.round((SF.meta.width - tw) / 2), y: Math.round((SF.meta.height - th) / 2), w: tw, h: th,
      }, window.SfTimeline.create(I, (SF.brandColors || []).map((c) => c && c.hex)));
    } else if (type === 'webseite') {
      /* Webseite (4.13.0): Feld über 60 % der Folie, Adresse im Reiter Format. */
      const ww = Math.round(SF.meta.width * 0.6), wh = Math.round(SF.meta.height * 0.6);
      obj = Object.assign({
        id, type: 'webseite', rotation: 0, opacity: 1,
        x: Math.round((SF.meta.width - ww) / 2), y: Math.round((SF.meta.height - wh) / 2), w: ww, h: wh,
      }, normWebseite({}));
    } else if (type === 'kalender') {
      /* Kalender (4.13): Tabelle über gut die halbe Folie; Quelle wird im Reiter Format › Quelle eingetragen. */
      const kw = Math.round(SF.meta.width * 0.6), kh = Math.round(SF.meta.height * 0.6);
      obj = Object.assign({
        id, type: 'kalender', rotation: 0, opacity: 1,
        x: Math.round((SF.meta.width - kw) / 2), y: Math.round((SF.meta.height - kh) / 2), w: kw, h: kh,
      }, window.SfKalender.create((SF.brandColors || []).map((c) => c && c.hex)));
    } else if (type === 'datenfeld') {
      /* Datenfeld (4.15.0): Textzeile im oberen Drittel; Quelle im Reiter Format › Quelle. */
      const dw = Math.round(SF.meta.width * 0.4), dh = Math.round(SF.meta.height * 0.15);
      obj = Object.assign({
        id, type: 'datenfeld', rotation: 0, opacity: 1,
        x: Math.round((SF.meta.width - dw) / 2), y: Math.round(SF.meta.height * 0.2), w: dw, h: dh,
      }, window.SfDatenfeld.create());
    } else if (type === 'ellipse') {
      obj = { id, type: 'ellipse', x: centerX, y: centerY, w: 200, h: 200, fillType: 'solid', fill: '#3a6c8d', stroke: 'transparent', strokeWidth: 0, rotation: 0, opacity: 1 };
    } else if (type === 'rect') {
      obj = { id, type: 'rect', x: centerX, y: centerY, w: 240, h: 140, fillType: 'solid', fill: '#87b42b', stroke: 'transparent', strokeWidth: 0, rotation: 0, opacity: 1 };
    } else if (type === 'line') {
      obj = { id, type: 'shape', shapeType: 'line', x: centerX - 20, y: centerY + 80, w: 240, h: 4, stroke: '#ffffff', strokeWidth: 4, rotation: 0, opacity: 1 };
    } else if (type === 'bracket') {
      obj = { id, type: 'shape', shapeType: 'bracket', x: centerX + 60, y: centerY - 100, w: 72, h: 280, stroke: '#ffffff', strokeWidth: 6, rotation: 0, opacity: 1, bracketStyle: 'curly-left' };
    } else if (SHAPE_LABELS[type]) {
      obj = { id, type: 'shape', shapeType: type, x: centerX - 20, y: centerY - 20, w: 220, h: 200, fillType: 'solid', fill: '#3a6c8d', stroke: 'transparent', strokeWidth: 0, rotation: 0, opacity: 1, starPoints: 5, arrowStyle: 'right', bracketStyle: 'curly-left', bubbleStyle: 'rect-left' };
    } else {
      obj = { id, type: 'rect', x: centerX, y: centerY, w: 240, h: 140, fillType: 'solid', fill: '#87b42b', stroke: 'transparent', strokeWidth: 0, rotation: 0, opacity: 1 };
    }
    insertNode(createNode(obj));
    if (type === 'webseite' || type === 'kalender' || type === 'datenfeld' || type === 'dyntext') setSideTab('format');
  }

  function addTextPreset(templateId) {
    const t = SF.textTemplates.find(t => t.id === templateId);
    if (!t) return;
    const w = t.w || 500, h = t.h || 60;
    const centerX = Math.round(SF.meta.width / 2) - w / 2;
    const centerY = Math.round(SF.meta.height / 2) - h / 2;
    const id = 'o' + Math.random().toString(16).slice(2, 10);
    const obj = {
      id, type: 'text', x: centerX, y: centerY, w, h, rotation: 0, opacity: 1,
      text: t.name || 'Text',
      fontFamily: t.fontFamily || 'Open Sans',
      fontSize: t.fontSize || 32,
      fontWeight: t.fontWeight || 'normal',
      italic: !!t.italic,
      underline: !!t.underline,
      strikethrough: !!t.strikethrough,
      uppercase: !!t.uppercase,
      smallCaps: !!t.smallCaps,
      color: t.color || '#ffffff',
      align: t.align || 'left',
      styleId: t.id,   // 4.42.0: verknüpft mit dem Stil des Set-Designs
    };
    insertNode(createNode(obj));
  }

  function addLogosPlaceholder(role, placement) {
    const label = SF.logosRoleLabels[role] || role;
    const tplId = SF.elementTextLinks[role];
    const tpl = tplId ? SF.textTemplates.find(t => t.id === tplId) : null;
    const w = placement?.w ?? tpl?.w ?? 1720;
    const h = placement?.h ?? tpl?.h ?? 100;
    const centerX = Math.round((SF.meta.width - w) / 2);
    const centerY = Math.round(SF.meta.height / 3);
    const id = 'o' + Math.random().toString(16).slice(2, 10);
    const obj = {
      id, type: 'text', setRole: role,
      x: placement?.x ?? centerX,
      y: placement?.y ?? centerY,
      w, h, rotation: placement?.rotation ?? 0, opacity: placement?.opacity ?? 1,
      text: placement?.text ?? ('«' + label + '»'),
      fontFamily: placement?.fontFamily ?? tpl?.fontFamily ?? 'Open Sans',
      fontSize: placement ? (parseInt(placement.fontSize, 10) || 48) : (tpl ? (parseInt(tpl.fontSize, 10) || 48) : 48),
      fontWeight: (placement?.fontWeight ?? tpl?.fontWeight) === 'bold' ? 'bold' : 'normal',
      italic: placement?.italic ?? !!tpl?.italic,
      color: placement?.color ?? tpl?.color ?? '#ffffff',
      align: placement?.align ?? tpl?.align ?? 'left',
    };
    if (!placement && tpl) obj.styleId = tpl.id;   // 4.42.0
    insertNode(createNode(obj));
  }

  function layoutKeyForLogosRole(role) {
    const idx = findSlideIndexForLogosRole(role);
    if (idx >= 0 && SF.slides[idx]?.layoutKey) {
      return SF.slides[idx].layoutKey;
    }
    const map = SF.logosLayoutMap || {};
    if (role === 'scripture_ref' || role === 'scripture_verse') {
      return map.scripture_block || map.scripture_ref || 'scripture_block';
    }
    return map[role] || role;
  }

  function findSlideIndexForLogosRole(role) {
    const slideIds = SF.logosLayoutSlideIds || {};
    const cachedId = slideIds[role]
      || (role === 'scripture_ref' || role === 'scripture_verse' ? slideIds.scripture_block : null);
    if (cachedId) {
      const cachedIdx = SF.slides.findIndex((s) => s.id === cachedId);
      if (cachedIdx >= 0) return cachedIdx;
    }
    const searchRoles = role === 'scripture_block'
      ? ['scripture_block', 'scripture_ref', 'scripture_verse']
      : (role === 'scripture_ref' || role === 'scripture_verse')
        ? ['scripture_ref', 'scripture_verse', 'scripture_block']
        : [role];
    for (let i = 0; i < SF.slides.length; i++) {
      const slide = SF.slides[i];
      if (!(slide.layoutKey || '').length) continue;
      const objects = slide.objects || [];
      if (searchRoles.some((r) => objects.some((o) => (o.setRole || o.logosRole) === r))) {
        return i;
      }
    }
    const layoutKey = (SF.logosLayoutMap || {})[role] || role;
    return SF.slides.findIndex((s) => (s.layoutKey || '') === layoutKey);
  }

  function findNodeByLogosRole(role) {
    if (!SF.layer || !role) return null;
    return getTopLevelNodes().find((n) => (n.getAttr('setRole') || n.getAttr('logosRole')) === role) || null;
  }

  async function insertLogosSlideElement(role) {
    if (!SF.layoutSetMode) {
      addLogosPlaceholder(role);
      return;
    }
    let slideIndex = findSlideIndexForLogosRole(role);
    if (slideIndex < 0) {
      /* Neue Folie für die Rolle: als Folien-Schritt einreihen (3.9.5). */
      await deckUi('logos_add_slide:' + role, async () => {
        if (findSlideIndexForLogosRole(role) >= 0) return;
        await saveCurrentSlide(true);
        const res = await api('add_slide', { after_index: SF.slides.length - 1 });
        SF.slides = res.slides;
        const idx = SF.slides.length - 1;
        SF.slides[idx].layoutKey = layoutKeyForLogosRole(role);
        SF.currentIndex = idx;
        loadSlideIntoStage(idx);
        await renderSlideFilmstrip();
        addLogosPlaceholder(role);
        scheduleSave();
      });
      return;
    }
    if (slideIndex !== SF.currentIndex) {
      await switchToSlide(slideIndex);
    }
    const existing = findNodeByLogosRole(role);
    if (existing) {
      selectNode(existing);
      return;
    }
    const templateObj = SF.slides[slideIndex].objects?.find((o) => (o.setRole || o.logosRole) === role);
    addLogosPlaceholder(role, templateObj || undefined);
  }

  function renderTextTemplateButtons() {
    const el = document.getElementById('textTemplateButtons');
    if (!el) return;
    el.innerHTML = SF.textTemplates.map(t =>
      '<button type="button" class="ribbon-tool-btn" data-preset="' + t.id + '">' + escapeHtml(t.name) + '</button>'
    ).join('');
  }

  function slideInsertRolesFromZones(elementZones) {
    const slides = (elementZones && elementZones.slides) ? elementZones.slides : [];
    const insert = [];
    slides.forEach(role => {
      if (role === 'scripture_block') {
        insert.push('scripture_ref', 'scripture_verse');
      } else {
        insert.push(role);
      }
    });
    return [...new Set(insert)];
  }

  function additionalLogosSlideRolesFromZones(elementZones) {
    const roles = slideInsertRolesFromZones(elementZones);
    const standard = new Set(SF.standardElementRoles || []);
    return roles.filter((role) => !standard.has(role));
  }

  function collectElementZonesFromDom(root) {
    const elementZones = {};
    const scope = root || document;
    scope.querySelectorAll('.element-zone-list').forEach(list => {
      const zone = list.dataset.elementZone;
      if (!zone) return;
      elementZones[zone] = [...list.querySelectorAll('li')].map(li => li.dataset.role).filter(Boolean);
    });
    return elementZones;
  }

  function zoneLabelsMap() {
    return {
      slides: I.zoneSlides || 'Folien',
      footer: I.zoneFooter || 'Fusszeile',
      custom: I.zoneCustom || 'Eigener Bereich',
      unused: I.zoneUnused || 'Nicht verwendet',
    };
  }

  function renderElementLinkTableRows(roles, options) {
    const icons = SF.elementIconHtml || {};
    const labels = SF.logosRoleLabels || {};
    const badge = SF.logosBadgeHtml || '';
    const showLogosBadge = options?.showLogosBadge === true;
    return roles.map((role) => {
      const currentTpl = SF.elementTextLinks[role] || '';
      const selectOptions = '<option value="">' + escapeHtml(I.elementLinkNone || 'Standard') + '</option>' +
        SF.textTemplates.map((tt) =>
          '<option value="' + escapeHtml(tt.id) + '"' + (currentTpl === tt.id ? ' selected' : '') + '>' +
          escapeHtml(tt.name) + '</option>'
        ).join('');
      const logosBadge = showLogosBadge && showLogosBadgeForRole(role) ? badge : '';
      return '<tr>' +
        '<td class="element-links-icon-cell"><span class="element-row-icon">' + (icons[role] || '') + '</span></td>' +
        '<td class="element-links-name-cell">' + escapeHtml(labels[role] || role) + logosBadge + '</td>' +
        '<td><select class="element-link-select" data-element-link-role="' + escapeHtml(role) + '">' + selectOptions + '</select></td>' +
        '</tr>';
    }).join('');
  }

  function renderElementLinkTable(roles, showLogosBadge) {
    if (!roles.length) return '';
    return '<table class="data-table element-links-table">' +
      '<thead><tr><th></th><th>' + escapeHtml(I.elementLinkElement || 'Element') + '</th>' +
      '<th>' + escapeHtml(I.elementLinkTextTemplate || 'Textvorlage') + '</th></tr></thead>' +
      '<tbody>' + renderElementLinkTableRows(roles, { showLogosBadge }) + '</tbody></table>';
  }

  function renderElementZonesHtml(zones) {
    const zoneLabels = zoneLabelsMap();
    const icons = SF.elementIconHtml || {};
    const labels = SF.logosRoleLabels || {};
    const zoneKeys = SF.elementZoneKeys.length ? SF.elementZoneKeys : Object.keys(zoneLabels);
    return zoneKeys.map((zone) => {
      const roles = zones[zone] || [];
      const items = roles.map((role) =>
        '<li data-role="' + escapeHtml(role) + '" draggable="true">' +
          '<span class="text-template-drag-handle" aria-hidden="true">⠿</span>' +
          '<span class="element-zone-item-icon" aria-hidden="true">' + (icons[role] || '') + '</span>' +
          '<span>' + escapeHtml(labels[role] || role) + '</span>' +
        '</li>'
      ).join('');
      return '<div class="element-zone-block">' +
        '<div class="element-zone-title">' + escapeHtml(zoneLabels[zone] || zone) + '</div>' +
        '<ul class="element-zone-list" data-element-zone="' + escapeHtml(zone) + '">' + items + '</ul>' +
        '</div>';
    }).join('');
  }

  function bindElementZoneDragDrop(container, onZonesChange) {
    if (!container || container.dataset.zonesBound) return;
    container.dataset.zonesBound = '1';
    let dragItem = null;

    container.addEventListener('dragstart', (e) => {
      const li = e.target.closest('.element-zone-list li');
      if (!li) return;
      dragItem = li;
    });

    container.addEventListener('dragover', (e) => {
      if (!dragItem) return;
      e.preventDefault();
    });

    container.addEventListener('drop', (e) => {
      if (!dragItem) return;
      e.preventDefault();
      const list = e.target.closest('.element-zone-list');
      const li = e.target.closest('.element-zone-list li');
      if (!list) return;
      if (li && li !== dragItem) {
        if (dragItem.parentElement !== list) {
          list.insertBefore(dragItem, li);
        } else {
          const items = [...list.querySelectorAll('li')];
          const from = items.indexOf(dragItem);
          const to = items.indexOf(li);
          if (from >= 0 && to >= 0) {
            if (from < to) li.after(dragItem);
            else li.before(dragItem);
          }
        }
      } else if (!li && dragItem.parentElement !== list) {
        list.appendChild(dragItem);
      }
      dragItem = null;
      if (onZonesChange) onZonesChange();
    });

    container.addEventListener('dragend', () => {
      dragItem = null;
      if (onZonesChange) onZonesChange();
    });
  }

  function bindLogosInsertButtons(container) {
    if (!container || container.dataset.logosInsertBound) return;
    container.dataset.logosInsertBound = '1';
    container.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-set-role]');
      if (!btn || !container.contains(btn)) return;
      e.preventDefault();
      e.stopPropagation();
      insertLogosSlideElement(btn.dataset.setRole);
    });
  }

  function renderLogosSlideInsertButtons(elementZones) {
    const container = document.getElementById('logosSlideInsertButtons');
    const section = document.getElementById('logosSlideInsertSection');
    if (!container) return;
    const roles = additionalLogosSlideRolesFromZones(elementZones);
    const labels = SF.logosRoleLabels || {};
    const icons = SF.elementIconHtml || {};
    const badge = SF.logosBadgeHtml || '';
    if (!roles.length) {
      const emptyText = SF.i18n.logosInsertEmpty || '';
      container.innerHTML = emptyText
        ? '<p class="elements-panel-hint elements-panel-hint-empty">' + escapeHtml(emptyText) + '</p>'
        : '';
      if (section) section.style.display = emptyText ? '' : 'none';
      return;
    }
    if (section) section.style.display = '';
    container.innerHTML = roles.map(role =>
      '<button type="button" class="element-row-btn ribbon-tool-btn" data-set-role="' + escapeHtml(role) + '">' +
      '<span class="element-row-icon" aria-hidden="true">' + (icons[role] || '') + '</span>' +
      '<span class="element-row-label">' + escapeHtml(labels[role] || role) + '</span>' +
      badge + '</button>'
    ).join('');
    bindLogosInsertButtons(container);
  }

  function initElementsPanel() {
    if (!SF.layoutSetMode) return;
    bindLogosInsertButtons(document.getElementById('logosSlideInsertButtons'));
    renderLogosSlideInsertButtons(SF.elementZones || {});
    initElementLinksModal();
  }

  function activeLogosRolesFromZones() {
    const zones = SF.elementZones || {};
    const active = new Set();
    Object.keys(zones).forEach((zone) => {
      if (zone === 'unused') return;
      (zones[zone] || []).forEach((role) => active.add(role));
    });
    return active;
  }

  function showLogosBadgeForRole(role) {
    if (!SF.logosImporterEnabled || !role) return false;
    return activeLogosRolesFromZones().has(role);
  }

  function renderLogosImportSettingsHtml(settings) {
    const s = settings || SF.logosImportSettings || {};
    const h1 = s.h1Opener || 'always_separate';
    const sh = s.scriptureHeading || 'combine_if_layout_fits';
    const lg = String(s.listGrouping ?? 'layout');
    const tc = String(s.textMaxCharacters ?? 500);
    const h1Opts = [
      ['always_separate', I.logosImportH1Separate || 'Immer eigene Folie'],
      ['combine_with_first', I.logosImportH1Combine || 'Mit erstem Inhalt kombinieren'],
    ];
    const scriptureOpts = [
      ['scripture_always_separate', I.logosImportScriptureSeparate || ''],
      ['combine_if_layout_fits', I.logosImportScriptureCombineFit || ''],
      ['always_combined', I.logosImportScriptureCombineAlways || ''],
    ];
    const listOpts = [
      ['1', '1'],
      ['3', '3'],
      ['5', '5'],
      ['0', I.logosImportListUnlimited || 'Unbegrenzt'],
      ['layout', I.logosImportListLayout || 'Layout-abhängig'],
    ];
    const textOpts = [
      ['280', '280'],
      ['500', '500'],
      ['800', '800'],
      ['0', I.logosImportListUnlimited || 'Unbegrenzt'],
      ['layout', I.logosImportListLayout || 'Layout-abhängig'],
    ];
    const selectHtml = (name, cur, opts) =>
      '<select class="logos-import-select" data-logos-import-field="' + name + '">' +
      opts.map(([val, label]) =>
        '<option value="' + escapeHtml(val) + '"' + (String(cur) === val ? ' selected' : '') + '>' + escapeHtml(label) + '</option>'
      ).join('') + '</select>';
    return '<div class="logos-import-settings-form">' +
      '<div class="logos-import-field"><label class="options-subtitle">' + escapeHtml(I.logosImportH1Opener || 'Überschrift 1 – Eröffnungsfolie') + '</label>' + selectHtml('h1Opener', h1, h1Opts) + '</div>' +
      '<div class="logos-import-field"><label class="options-subtitle">' + escapeHtml(I.logosImportScriptureHeading || '') + '</label>' + selectHtml('scriptureHeading', sh, scriptureOpts) + '</div>' +
      '<div class="logos-import-field"><label class="options-subtitle">' + escapeHtml(I.logosImportListGrouping || '') + '</label>' + selectHtml('listGrouping', lg, listOpts) + '</div>' +
      '<div class="logos-import-field"><label class="options-subtitle">' + escapeHtml(I.logosImportTextMaxChars || '') + '</label>' + selectHtml('textMaxCharacters', tc, textOpts) + '</div>' +
      '</div>';
  }

  function collectLogosImportSettingsFromModal() {
    const root = document.getElementById('elementLinksLogosImportPanel');
    if (!root) return SF.logosImportSettings || {};
    const h1 = root.querySelector('[data-logos-import-field="h1Opener"]');
    const sh = root.querySelector('[data-logos-import-field="scriptureHeading"]');
    const lg = root.querySelector('[data-logos-import-field="listGrouping"]');
    const tc = root.querySelector('[data-logos-import-field="textMaxCharacters"]');
    return {
      h1Opener: h1 ? h1.value : 'always_separate',
      scriptureHeading: sh ? sh.value : 'combine_if_layout_fits',
      listGrouping: lg ? (lg.value === 'layout' ? 'layout' : parseInt(lg.value, 10)) : 'layout',
      textMaxCharacters: tc ? (tc.value === 'layout' ? 'layout' : parseInt(tc.value, 10)) : 500,
    };
  }

  let elementLinksMainTab = 'assignments';

  function bindElementLinksMainTabs() {
    const body = document.getElementById('elementLinksModalBody');
    if (!body) return;
    body.querySelectorAll('[data-el-main-tab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        elementLinksMainTab = btn.dataset.elMainTab || 'assignments';
        body.querySelectorAll('[data-el-main-tab]').forEach((b) => {
          b.classList.toggle('active', b.dataset.elMainTab === elementLinksMainTab);
        });
        body.querySelectorAll('[data-el-main-panel]').forEach((p) => {
          p.hidden = p.dataset.elMainPanel !== elementLinksMainTab;
        });
      });
    });
  }

  function renderElementLinksModalBody() {
    const body = document.getElementById('elementLinksModalBody');
    if (!body) return;

    const standardRoles = SF.standardElementRoles.length
      ? SF.standardElementRoles
      : (SF.elementLinkRoles || []);
    const logosRoles = SF.logosImporterEnabled
      ? (SF.logosElementLinkRoles.length ? SF.logosElementLinkRoles : [])
      : [];
    const standardRoleSet = new Set(standardRoles);
    const zones = SF.elementZones || {};
    const slideZoneRoles = (zones.slides || []).filter((role) => !standardRoleSet.has(role));
    const logosOnlyRoles = slideZoneRoles.filter((role) => logosRoles.includes(role));
    const badge = SF.logosBadgeHtml || '';
    const logosEnabled = SF.logosImporterEnabled && logosRoles.length > 0;

    let html = '';
    if (logosEnabled) {
      html += '<div class="page-tabs element-links-main-tabs">';
      html += '<button type="button" class="page-tab-btn' + (elementLinksMainTab === 'assignments' ? ' active' : '') + '" data-el-main-tab="assignments">' + escapeHtml(I.elementLinksTabAssignments || 'Zuweisungen') + '</button>';
      html += '<button type="button" class="page-tab-btn' + (elementLinksMainTab === 'logos-import' ? ' active' : '') + '" data-el-main-tab="logos-import">' + escapeHtml(I.elementLinksTabLogosImport || 'Logos Import') + '</button>';
      html += '</div>';
    }

    html += '<div class="element-links-main-panel" data-el-main-panel="assignments"' + (logosEnabled && elementLinksMainTab !== 'assignments' ? ' hidden' : '') + '>';
    html += '<div class="element-links-modal-layout element-links-modal-layout--two-col">';
    html += '<div class="element-links-modal-col element-links-modal-col--left">';
    html += '<div class="element-links-tab-panel active" data-el-tab-panel="standard">';
    html += '<h3 class="element-links-modal-col-title">' + escapeHtml(I.elementLinksColStandard || 'Standard-Elemente') + '</h3>';
    html += '<p class="elements-panel-hint">' + escapeHtml(I.elementLinksColStandardDesc || '') + '</p>';
    html += renderElementLinkTable(standardRoles, true);
    html += '</div>';

    if (logosEnabled) {
      html += '<div class="element-links-tab-panel active" data-el-tab-panel="logos-elements">';
      html += '<h3 class="element-links-modal-col-title element-links-modal-col-title--logos">' +
        escapeHtml(I.elementLinksColLogosElements || 'Logos Elemente') + badge + '</h3>';
      html += '<p class="elements-panel-hint">' + escapeHtml(I.elementLinksColLogosDesc || '') + '</p>';
      html += renderElementLinkTable(logosOnlyRoles, true);
      html += '</div>';
    }
    html += '</div>';

    if (logosEnabled) {
      html += '<div class="element-links-modal-col element-links-modal-col--right">';
      html += '<div class="element-links-tab-panel active" data-el-tab-panel="logos-zones">';
      html += '<h3 class="element-links-modal-col-title element-links-modal-col-title--logos">' +
        escapeHtml(I.elementLinksColLogosMapping || I.elementLinksZonesTitle || 'Logos-Zuordnung') + '</h3>';
      html += '<p class="elements-panel-hint">' + escapeHtml(I.elementLinksZonesDesc || '') + '</p>';
      html += '<div id="elementLinksModalZones">' + renderElementZonesHtml(zones) + '</div>';
      html += '</div>';
      html += '</div>';
    }
    html += '</div></div>';

    if (logosEnabled) {
      html += '<div class="element-links-main-panel" id="elementLinksLogosImportPanel" data-el-main-panel="logos-import"' + (elementLinksMainTab !== 'logos-import' ? ' hidden' : '') + '>';
      html += renderLogosImportSettingsHtml(SF.logosImportSettings);
      html += '</div>';
    }

    body.innerHTML = html;
    bindElementLinksMainTabs();
  }

  function refreshStandardElementBadges() {
    const root = document.getElementById('standardElementButtons');
    if (!root) return;
    const active = activeLogosRolesFromZones();
    const badgeHtml = SF.logosBadgeHtml || '';
    root.querySelectorAll('[data-set-role]').forEach((btn) => {
      const role = btn.dataset.setRole || '';
      let badge = btn.querySelector('.element-row-logos-badge');
      const shouldShow = SF.logosImporterEnabled && active.has(role);
      if (shouldShow && !badge && badgeHtml) {
        btn.insertAdjacentHTML('beforeend', badgeHtml);
        badge = btn.querySelector('.element-row-logos-badge');
      }
      if (badge) {
        badge.style.display = shouldShow ? '' : 'none';
      }
    });
  }

  function collectElementLinksFromModal() {
    const links = {};
    document.querySelectorAll('#elementLinksModalBody [data-element-link-role]').forEach((sel) => {
      const role = sel.dataset.elementLinkRole;
      if (!role) return;
      links[role] = sel.value || null;
    });
    return links;
  }

  function initElementLinksModal() {
    const openBtn = document.getElementById('configureElementLinksBtn');
    const modal = document.getElementById('elementLinksModal');
    const closeBtn = document.getElementById('elementLinksModalClose');
    const saveBtn = document.getElementById('elementLinksModalSave');
    if (!openBtn || !modal) return;

    const previewZoneInsertButtons = () => {
      if (!SF.logosImporterEnabled) return;
      const zonesRoot = document.getElementById('elementLinksModalZones');
      if (!zonesRoot) return;
      renderLogosSlideInsertButtons(collectElementZonesFromDom(zonesRoot));
    };

    let saveZonesTimer = null;
    const saveZonesLive = async () => {
      if (!SF.logosImporterEnabled) return;
      const zonesRoot = document.getElementById('elementLinksModalZones');
      if (!zonesRoot) return;
      const elementZones = collectElementZonesFromDom(zonesRoot);
      const custom = elementZones.custom || [];
      const payload = {
        elementZones,
        logosNotesOrder: ['normal', 'list_item', ...custom.filter(r => r !== 'normal' && r !== 'list_item')]
      };
      try {
        const res = await api('save_layout_set_settings', payload);
        if (res.elementZones) SF.elementZones = res.elementZones;
        renderElementLinksModalBody();
        const zonesRootUpdated = document.getElementById('elementLinksModalZones');
        if (zonesRootUpdated) {
          bindElementZoneDragDrop(zonesRootUpdated, () => {
            previewZoneInsertButtons();
            if (saveZonesTimer) clearTimeout(saveZonesTimer);
            saveZonesTimer = setTimeout(saveZonesLive, 120);
          });
        }
        refreshStandardElementBadges();
        renderLogosSlideInsertButtons(SF.elementZones || {});
      } catch (e) {
        console.error(e);
      }
    };

    const closeModal = () => {
      modal.classList.remove('open');
      renderLogosSlideInsertButtons(SF.elementZones || {});
    };

    openBtn.addEventListener('click', () => {
      renderElementLinksModalBody();
      const zonesRoot = document.getElementById('elementLinksModalZones');
      if (zonesRoot) {
        bindElementZoneDragDrop(zonesRoot, () => {
          previewZoneInsertButtons();
          if (saveZonesTimer) clearTimeout(saveZonesTimer);
          saveZonesTimer = setTimeout(saveZonesLive, 120);
        });
      }
      modal.classList.add('open');
    });
    closeBtn?.addEventListener('click', closeModal);
    SFModalBackdrop?.bindDismiss(modal, closeModal);

    saveBtn?.addEventListener('click', async () => {
      const elementTextLinks = collectElementLinksFromModal();
      const payload = { elementTextLinks };
      if (SF.logosImporterEnabled) {
        const zonesRoot = document.getElementById('elementLinksModalZones');
        if (zonesRoot) {
          const elementZones = collectElementZonesFromDom(zonesRoot);
          const custom = elementZones.custom || [];
          payload.elementZones = elementZones;
          payload.logosNotesOrder = ['normal', 'list_item', ...custom.filter(r => r !== 'normal' && r !== 'list_item')];
        }
        payload.logosImportSettings = collectLogosImportSettingsFromModal();
      }
      setSaveStatus('Speichere…');
      try {
        const res = await api('save_layout_set_settings', payload);
        SF.elementTextLinks = res.elementTextLinks || elementTextLinks;
        if (res.elementZones) SF.elementZones = res.elementZones;
        if (res.logosImportSettings) SF.logosImportSettings = res.logosImportSettings;
        renderElementLinksModalBody();
        const zonesRootUpdated = document.getElementById('elementLinksModalZones');
        if (zonesRootUpdated) {
          bindElementZoneDragDrop(zonesRootUpdated, previewZoneInsertButtons);
        }
        refreshStandardElementBadges();
        renderLogosSlideInsertButtons(SF.elementZones || {});
        setSaveStatus(I.elementLinksSaved || 'Gespeichert');
        closeModal();
      } catch (e) {
        setSaveStatus('Fehler', true);
        console.error(e);
      }
    });
  }

  function insertNode(node) {
    node.name('sf-node');
    SF.layer.add(node);
    bindNodeEvents(node);
    updateAnimationBadge(node);
    if (SF.transformer) SF.transformer.moveToTop();
    selectNode(node);
    refreshCanvas();
    scheduleSave();
  }

  // ---------- Duplizieren / Kopieren / Ausschneiden / Einfügen ----------
  SF.clipboard = null;
  SF.positionClipboard = null;
  SF.animationClipboard = null;
  SF.textStilClipboard = null;    // 4.9.2: Schrift-Stil {textStil, textForm} zum Einfügen auf markierte Textobjekte
  SF.bfNeuErgebnis = null;        // 4.9.3: letztes «Neu speichern» {schluessel, url, filename} für «Auf der Folie verwenden»
  SF.bildStilClipboard = null;    // 4.9.3: Bild-Stil {s} zum Einfügen auf markierte Bilder (eigene Ablage)
  SF.bildFilterClipboard = null;  // 4.9.2: Bildfilter zum Einfügen auf markierte Bilder bzw. Folienhintergrund

  /* Mehrere Objekte (3.12.17, Urs 27.11.: «Kann ich auch alle Objekte die ich angewählt habe kopieren?»):
     Kopieren/Ausschneiden/Duplizieren nehmen alle gewählten Objekte in ihrer Ebenen-Reihenfolge; Einfügen setzt alle
     und wählt sie. Auf einer anderen Folie landen sie an derselben Stelle, auf derselben Folie je 24 px versetzt. */
  function gewaehlteObjekte() {
    const list = (SF.selectedNodes && SF.selectedNodes.length) ? SF.selectedNodes : (SF.selectedNode ? [SF.selectedNode] : []);
    const top = list.filter((n) => n && n.getLayer && n.getLayer() && isTopLevelNode(n));
    return (top.length ? top : list.filter(Boolean)).slice().sort((x, y) => x.zIndex() - y.zIndex());
  }

  function insertNodes(nodes) {
    if (!nodes.length) return;
    nodes.forEach((node) => {
      node.name('sf-node');
      SF.layer.add(node);
      bindNodeEvents(node);
      updateAnimationBadge(node);
    });
    if (SF.transformer) SF.transformer.moveToTop();
    if (nodes.length === 1) selectNode(nodes[0]);
    else selectNodes(nodes);
    refreshCanvas();
    scheduleSave();
  }

  function duplicateNode(node, offset) {
    if (!node || !SF.canEdit) return;
    const liste = gewaehlteObjekte().includes(node) ? gewaehlteObjekte() : [node];
    const d = offset ?? 24;
    insertNodes(liste.map((n) => {
      const obj = cloneObjectWithNewIds(nodeToObject(n));
      obj.x = (obj.x || 0) + d;
      obj.y = (obj.y || 0) + d;
      return createNode(obj);
    }));
  }

  function cloneObjectWithNewIds(obj) {
    const copy = JSON.parse(JSON.stringify(obj));
    function assignIds(item) {
      item.id = 'o' + Math.random().toString(16).slice(2, 10);
      if (item.type === 'group' && Array.isArray(item.children)) {
        item.children.forEach(assignIds);
      }
    }
    assignIds(copy);
    return copy;
  }

  function copySelected() {
    const liste = gewaehlteObjekte();
    if (!liste.length) return;
    SF.clipboard = liste.map(nodeToObject);
    SF.clipboardSlideId = SF.slides[SF.currentIndex] ? SF.slides[SF.currentIndex].id : null;
    SF.pasteCount = 0;
    updatePasteButton();
  }

  function updatePasteButton() {
    setRibbonCommandsDisabled('paste', !SF.clipboard || !SF.canEdit);
  }

  function cutSelected() {
    const liste = gewaehlteObjekte();
    if (!liste.length || !SF.canEdit) return;
    copySelected();
    liste.forEach((n) => { removeAnimationBadge(n); n.destroy(); });
    deselect();
    refreshCanvas();
    scheduleSave();
  }

  SF.pasteCount = 0;
  function pasteClipboard() {
    if (!SF.clipboard || !SF.canEdit) return;
    const items = Array.isArray(SF.clipboard) ? SF.clipboard : [SF.clipboard];
    const hier = SF.slides[SF.currentIndex] ? SF.slides[SF.currentIndex].id : null;
    if (hier !== SF.clipboardSlideId) { SF.clipboardSlideId = hier; SF.pasteCount = 0; }
    else SF.pasteCount++;
    const d = 24 * SF.pasteCount;
    insertNodes(items.map((it) => {
      const obj = cloneObjectWithNewIds(it);
      obj.x = (obj.x || 0) + d;
      obj.y = (obj.y || 0) + d;
      return createNode(obj);
    }));
  }

  let replaceTargetNode = null;

  /* Medien wählt man im FileForge-Dialog des Hubs (Urs 27.11.: «FF Piker verwenden, bei Bilder, Audio Video auch»);
     Hochladen vom Rechner bietet der Dialog selbst an. upload.php holt die Datei als die Person über AppCall und legt sie
     als Kopie in assets/ ab, damit sie in der .cfs steckt. Dateitypen hier nur als Filter; geprüft wird in upload.php. */
  const MEDIA_ACCEPT = { image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], video: ['mp4', 'webm'], audio: ['mp3', 'wav', 'ogg', 'm4a'] };
  const MEDIA_LABEL = { video: 'Video', audio: 'Audio', image: 'Bild' };

  async function pickMediaSource(kind) {
    if (!SF.canEdit) return null;
    if (!window.SfFf || !window.SfFf.pickMedia) {
      setSaveStatus('Der Dateidialog von FileForge ist nicht erreichbar.', true);
      return null;
    }
    return window.SfFf.pickMedia(MEDIA_ACCEPT[kind] || MEDIA_ACCEPT.image, (MEDIA_LABEL[kind] || 'Datei') + ' wählen');
  }

  /** {ref} aus dem FileForge-Dialog an upload.php → {ok, url, filename} */
  async function storeMediaAsset(kind, src) {
    const formData = new FormData();
    formData.append('id', SF.id);
    formData.append('kind', kind);
    formData.append('csrf_token', SF.csrfToken);
    if (src.mediaRef) formData.append('media_ref', src.mediaRef);
    else formData.append('ref', src.ref);
    const res = await fetch('upload.php', { method: 'POST', body: formData });
    const json = await res.json().catch(() => ({ ok: false }));
    if (!json.ok) throw new Error(json.error || 'Die Datei liess sich nicht übernehmen.');
    return json;
  }

  /**
   * Medien-Bibliothek (4.2, MediaForge über den Hub-Baustein HubMedia): gewählt wird als die angemeldete Person, die App bekommt nur
   * `mf:<id>`; upload.php holt die Datei über den AppCall-Haken von MediaForge und legt eine Kopie in assets/ (kein Hotlink).
   * Fehlt MediaForge, zeigt HubMedia.choose selbst die Meldung (Ergebnis null). → {mediaRef, kind, name, mime, aktion} oder null
   * 4.7.2 (Urs 29.11.): `extra.aktionen` = Knöpfe im Wähler (Hub 2.42.0, MediaForge 1.4.0); `aktion` = id des gedrückten Knopfs,
   * ohne aktionen 'waehlen' (ältere Hub/MF melden die Standard-Aktion bzw. nichts → 'waehlen').
   */
  async function chooseLibraryMedia(arten, extra) {
    if (!SF.canEdit) return null;
    const L = SF.mediathekConfig?.i18n || {};
    if (!window.HubMedia || !window.HubMedia.choose) {
      setSaveStatus(L.error || 'Die Medien-Bibliothek ist nicht erreichbar.', true);
      return null;
    }
    let r = null;
    try {
      r = await window.HubMedia.choose(Object.assign({ arten, zweck: 'folie', title: L.choose || 'Medium wählen' }, extra || {}));
    } catch (e) {
      if (e && e.code !== 'busy') setSaveStatus(L.error || 'Die Medien-Bibliothek ist nicht erreichbar.', true);
      return null;
    }
    if (!r || !r.ref) return null;
    const mime = String(r.mime || '');
    const kind = r.art === 'video' || mime.startsWith('video/') ? 'video' : 'image';
    return { mediaRef: r.ref, kind, name: r.name || '', mime, aktion: typeof r.aktion === 'string' && r.aktion ? r.aktion : 'waehlen' };
  }

  /** Knöpfe im Wähler (4.7.2): «Einfügen» (primaer), mit `mitHintergrund` dazu «Als Hintergrund» (nur bei Bild-/Video-Arten). */
  function libraryActions(mitHintergrund) {
    const L = SF.mediathekConfig?.i18n || {};
    const a = [{ id: 'einfuegen', label: L.actionInsert || 'Einfügen', icon: 'uebernehmen', primaer: true }];
    if (mitHintergrund) a.push({ id: 'hintergrund', label: L.actionBackground || 'Als Hintergrund', icon: 'bild' });
    return a;
  }

  /* 4.4.0 (Urs 29.11.): Bild der Präsentation (z. B. aus einem PPTX-Import) in die Medienverwaltung speichern. Die Sammlungen, in die
     die Person ablegen darf, liefert MediaForge (api.php mf_ziele); nach dem Ablegen tragen die Bilder `mediaRef` = mf:<id>, die
     Verwendung meldet das nächste Speichern. Dialog: Hub-Schwebedialog, Felder wie Lab (hub-admin-field in .sf-dev, sf-ff.css). */
  function mfSaveMsg(el, text, kind) {
    if (!el) return;
    if (!text) { el.hidden = true; el.className = 'sf-dev__msg'; el.innerHTML = ''; return; }
    el.hidden = false;
    if (kind === 'busy') { el.className = 'sf-dev__msg sf-dev__msg--busy'; el.setAttribute('role', 'status'); el.textContent = text; return; }
    el.className = 'sf-dev__msg hub-status hub-status--' + (kind === 'error' ? 'error' : 'info');
    el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    el.innerHTML = '<span class="hub-status__icon" aria-hidden="true">' + (kind === 'error' ? '!' : 'i') + '</span>' +
      '<div class="hub-status__body"><span>' + escapeHtml(text) + '</span></div>';
  }

  async function saveAssetToMf(filename) {
    const I = boot.mfSave?.i18n;
    if (!I || !SF.canEdit || !filename || !window.HubFloatDialog) return;
    setSaveStatus(I.loading);
    let res;
    try {
      res = await api('mf_ziele');
    } catch (e) {
      setSaveStatus(e.message, true);
      if (window.CfStatus) CfStatus.show('error', e.message);
      return;
    }
    setSaveStatus('');
    const ziele = Array.isArray(res.ziele) ? res.ziele : [];
    if (!ziele.length) {
      setSaveStatus(I.noTargets, true);
      if (window.CfStatus) CfStatus.show('error', I.noTargets);
      return;
    }
    const zuletzt = ziele.some((z) => z.id === res.zuletzt) ? res.zuletzt : ziele[0].id;
    const options = ziele.map((z) => '<option value="' + escapeHtml(z.id) + '"' + (z.id === zuletzt ? ' selected' : '') +
      (z.pfad ? ' title="' + escapeHtml(z.pfad) + '"' : '') + '>' + escapeHtml(z.pfad || z.name) + '</option>').join('');
    const html = '<form class="sf-dev sf-mf-save" novalidate><div class="sf-dev__stack">' +
      '<label class="hub-admin-field"><span>' + escapeHtml(I.collection) + '</span><select name="sammlung">' + options + '</select></label>' +
      '<label class="hub-admin-field"><span>' + escapeHtml(I.name) + '</span><input type="text" name="name" maxlength="200" autocomplete="off" value="' +
      escapeHtml(filename) + '"></label>' +
      '<div class="sf-dev__msg" hidden></div></div></form>' +
      '<div class="hub-dialog-actions" data-hub-dialog-footer>' +
      '<button type="button" class="hub-btn hub-btn--ghost sf-mf-save__cancel">' + escapeHtml(I.cancel) + '</button>' +
      '<button type="button" class="hub-btn hub-btn--primary sf-mf-save__ok" data-hub-primary>' + escapeHtml(I.save) + '</button></div>';
    HubFloatDialog.open(I.title, html, { id: 'sfMfSave', width: 380, bind: (body, dlg) => {
      const host = dlg || body;
      const form = body.querySelector('form');
      const nameIn = form.elements.name;
      const msg = form.querySelector('.sf-dev__msg');
      const okBtn = host.querySelector('.sf-mf-save__ok');
      const cancelBtn = host.querySelector('.sf-mf-save__cancel');
      let busy = false;
      async function speichern() {
        if (busy) return;
        const name = String(nameIn.value).trim();
        if (!name) {
          nameIn.setAttribute('aria-invalid', 'true');
          mfSaveMsg(msg, I.nameEmpty, 'error');
          nameIn.focus();
          return;
        }
        nameIn.removeAttribute('aria-invalid');
        busy = true;
        if (okBtn) okBtn.disabled = true;
        mfSaveMsg(msg, I.saving, 'busy');
        try {
          const r = await api('mf_ablegen', { filename, sammlung: form.elements.sammlung.value, name });
          if (Array.isArray(r.slides) && r.slides.length) {
            SF.slides = r.slides;
            loadSlideIntoStage(Math.min(SF.currentIndex, SF.slides.length - 1));
          }
          HubFloatDialog.close('sfMfSave');
          setSaveStatus(I.done);
          if (window.CfStatus) CfStatus.show('ok', I.done);
          if (typeof SF.refreshMediaLibrary === 'function') SF.refreshMediaLibrary();
        } catch (e) {
          mfSaveMsg(msg, e.message, 'error');
          busy = false;
          if (okBtn) okBtn.disabled = false;
        }
      }
      form.addEventListener('submit', (e) => { e.preventDefault(); speichern(); });
      nameIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); speichern(); } });
      if (okBtn) okBtn.addEventListener('click', speichern);
      if (cancelBtn) cancelBtn.addEventListener('click', () => HubFloatDialog.close('sfMfSave'));
      nameIn.focus();
      nameIn.select();
    } });
  }

  /** Menüband «Medien-Bibliothek»: Bild, Video oder Clipart wählen und als Objekt einfügen oder (4.7.2) als Folienhintergrund setzen. */
  async function pickLibraryMedia() {
    replaceTargetNode = null;
    const src = await chooseLibraryMedia(['bild', 'video', 'clipart'], { aktionen: libraryActions(true) });
    if (!src) return;
    if (src.aktion === 'hintergrund' && (src.kind === 'image' || src.kind === 'video')) {
      await uploadAsset(src.kind, src);   // gleicher Weg wie der Hintergrund-Dialog (mediaRef → Verwendung beim Speichern)
      return;
    }
    await uploadObjectAsset(src.kind, src);
  }

  /** Menüband «Einfügen» und «Ersetzen» in den Eigenschaften: Datei wählen, übernehmen, einfügen bzw. ersetzen. */
  async function pickObjectMedia(kind, targetNode) {
    replaceTargetNode = targetNode || null;
    const src = await pickMediaSource(kind);
    if (!src) { replaceTargetNode = null; return; }
    await uploadObjectAsset(kind, src);
  }

  /* 4.19.0 (Urs 30.11.: Bild auf der Folie → ähnliche Bilder finden und es damit ersetzen): Ziel ist das eine markierte Bild,
     ohne Markierung das Hintergrundbild der Folie (keine Videos). HubMedia.choose bekommt `aehnlich`: `mf:<id>`, wenn das Bild aus
     MediaForge stammt, sonst das Bild selbst als Datei (höchstens 15 MB, sonst auf 2000 px Kante als JPEG verkleinert). Ältere
     Hubs übergehen die Option und zeigen den gewohnten Wähler. Der Treffer ersetzt über denselben Weg wie «Ersetzen». */
  const AEHNLICH_MAX_BYTES = 15 * 1024 * 1024;
  const AEHNLICH_MAX_KANTE = 2000;

  function aehnlichZiel() {
    if (!SF.canEdit) return null;
    const n = SF.selectedNode;
    const anz = (SF.selectedNodes || []).length;
    if (anz === 1 && n && n.getAttr('objType') === 'image' && n.getAttr('src')) {
      return { art: 'bild', node: n, src: String(n.getAttr('src')), ref: String(n.getAttr('mediaRef') || '') };
    }
    const bg = SF.currentBackground;
    if (!anz && bg && bg.type === 'image' && bg.value) return { art: 'hg', src: String(bg.value), ref: String(bg.mediaRef || '') };
    return null;
  }

  /** Hintergrundbild der Folie als Ziel (Knopf in Medien › Hintergrund, unabhängig von der Markierung). */
  function aehnlichZielHg() {
    const bg = SF.currentBackground;
    return SF.canEdit && bg && bg.type === 'image' && bg.value ? { art: 'hg', src: String(bg.value), ref: String(bg.mediaRef || '') } : null;
  }

  /** Bild als JPEG mit höchstens AEHNLICH_MAX_KANTE px Kante (auch für Dateien ohne image/-Typ). */
  function aehnlichVerkleinern(blob) {
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(blob);
      const img = new Image();
      img.onload = () => {
        try {
          const w0 = img.naturalWidth || 0;
          const h0 = img.naturalHeight || 0;
          if (!w0 || !h0) throw new Error('size');
          const f = Math.min(1, AEHNLICH_MAX_KANTE / Math.max(w0, h0));
          const c = document.createElement('canvas');
          c.width = Math.max(1, Math.round(w0 * f));
          c.height = Math.max(1, Math.round(h0 * f));
          const ctx = c.getContext('2d');
          ctx.fillStyle = '#ffffff';   // JPEG ohne Transparenz: weiss statt schwarz
          ctx.fillRect(0, 0, c.width, c.height);
          ctx.drawImage(img, 0, 0, c.width, c.height);
          c.toBlob((b) => (b ? resolve(b) : reject(new Error('toBlob'))), 'image/jpeg', 0.88);
        } catch (e) {
          reject(e);
        } finally {
          URL.revokeObjectURL(url);
        }
      };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode')); };
      img.src = url;
    });
  }

  async function aehnlichDatei(src) {
    const res = await fetch(src, { credentials: 'same-origin' });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    let blob = await res.blob();
    if (blob.size > AEHNLICH_MAX_BYTES || !String(blob.type || '').startsWith('image/')) blob = await aehnlichVerkleinern(blob);
    if (blob.size > AEHNLICH_MAX_BYTES) throw new Error('size');
    const roh = (assetFilenameFromSrc(src) || 'bild').replace(/\.[a-z0-9]+$/i, '');
    const name = roh + (blob.type === 'image/jpeg' ? '.jpg' : '.' + (String(blob.type).split('/')[1] || 'img').replace(/\+.*$/, ''));
    try {
      return new File([blob], name, { type: blob.type });
    } catch (e) {
      return blob;   // Browser ohne File-Konstruktor
    }
  }

  async function aehnlichSuchen(ziel) {
    ziel = ziel || aehnlichZiel();
    if (!ziel || !SF.canEdit) return;
    const L = SF.mediathekConfig?.i18n || {};
    let aehnlich = /^mf:/.test(ziel.ref) ? ziel.ref : null;
    if (!aehnlich) {
      setSaveStatus(L.similarLoading || 'Bild wird vorbereitet …');
      try {
        aehnlich = await aehnlichDatei(ziel.src);
      } catch (e) {
        setSaveStatus(L.similarFailed || 'Das Bild liess sich nicht lesen.', true);
        console.error(e);
        return;
      }
      setSaveStatus('');
    }
    /* 4.19.1 (Urs 30.11.: «Wie suche ich nun ein Video, das ähnlich wie dieses Bild ist?»): Bilder und Videos zur Wahl. */
    const src = await chooseLibraryMedia(['bild', 'video'], {
      aehnlich,
      title: L.similarTitle || 'Ähnliche Bilder suchen',
      aktionen: [{ id: 'ersetzen', label: L.actionReplace || 'Ersetzen', icon: 'uebernehmen', primaer: true }],
    });
    if (!src || (src.kind !== 'image' && src.kind !== 'video')) return;
    if (ziel.art === 'hg') {
      /* wie «Ersetzen» im Hintergrund (bei mehreren gewählten Folien auf alle); ein Video macht den Hintergrund zum Hintergrund-Video */
      await uploadAsset(src.kind, src);
      return;
    }
    if (!ziel.node.getStage()) return;   // Bild inzwischen gelöscht
    if (src.kind === 'video') {
      await bildDurchVideoErsetzen(ziel.node, src);
      return;
    }
    replaceTargetNode = ziel.node;
    await uploadObjectAsset('image', src);
  }

  /** 4.19.1: Bildobjekt durch ein Video-Objekt an gleicher Stelle und Grösse ersetzen (Drehung, Deckkraft, Ebene und Effekte
      bleiben). Entfernen und Einfügen im selben Durchgang: ein Rückgängig-Schritt (Verlauf beim Speichern). */
  async function bildDurchVideoErsetzen(node, src) {
    setSaveStatus(SF.mediathekConfig?.i18n?.importing || 'Medium wird übernommen …');
    try {
      const json = await storeMediaAsset('video', src);
      if (!node.getStage()) return;   // Bild inzwischen gelöscht
      const alt = nodeToObject(node);
      const obj = {
        id: 'o' + Math.random().toString(16).slice(2, 10), type: 'video',
        x: alt.x, y: alt.y, w: Math.max(1, alt.w), h: Math.max(1, alt.h), rotation: alt.rotation, opacity: alt.opacity,
        animType: alt.animType, animOrder: alt.animOrder, animAutoAdvance: alt.animAutoAdvance, animDuration: alt.animDuration,
        src: json.url,
      };
      if (alt.animExit) obj.animExit = alt.animExit;
      if (src.mediaRef) obj.mediaRef = src.mediaRef;
      const eltern = node.getParent();
      const ebene = node.zIndex();
      const neu = createNode(obj);
      removeAnimationBadge(node);
      node.destroy();
      if (eltern === SF.layer) {
        insertNode(neu);
        neu.zIndex(Math.min(ebene, SF.layer.getChildren().length - 1));
        if (SF.transformer) SF.transformer.moveToTop();
      } else {
        /* Bild in einer Gruppe: Video an derselben Stelle in der Gruppe (Kinder wie in createNode: nicht einzeln greifbar). */
        neu.listening(false);
        neu.draggable(false);
        eltern.add(neu);
        neu.zIndex(Math.min(ebene, eltern.getChildren().length - 1));
        let oben = eltern;
        while (oben.getParent() && oben.getParent() !== SF.layer) { if (typeof updateGroupHitRect === 'function') updateGroupHitRect(oben); oben = oben.getParent(); }
        if (typeof updateGroupHitRect === 'function') updateGroupHitRect(oben);
        selectNode(oben);
        scheduleSave();
      }
      refreshCanvas();
      refreshPropsPanel();
    } catch (e) {
      setSaveStatus(e.message || 'Die Datei liess sich nicht übernehmen.', true);
      console.error(e);
    }
  }

  async function uploadObjectAsset(kind, src) {
    if (!src) return;
    setSaveStatus(src.mediaRef ? (SF.mediathekConfig?.i18n?.importing || 'Medium wird übernommen …') : 'Übernimmt ' + (MEDIA_LABEL[kind] || kind) + ' aus FileForge…');
    try {
      const json = await storeMediaAsset(kind, src);

      if (replaceTargetNode) {
        const node = replaceTargetNode;
        replaceTargetNode = null;
        node.setAttr('src', json.url);
        node.setAttr('mediaRef', src.mediaRef || '');
        if (kind === 'image') loadImageAsync(node, json.url);
        if (kind === 'video') { node.setAttr('poster', ''); node.setAttr('vIn', undefined); node.setAttr('vOut', undefined); vidBildLaden(node); standbildFuerKnoten(node); }   // 4.18.0: neues Video → In/Out zurück
        refreshCanvas();
        refreshPropsPanel();
        scheduleSave();
        return;
      }

      const defaultSize = kind === 'audio' ? { w: 280, h: 56 } : { w: 400, h: 240 };
      const centerX = Math.round(SF.meta.width / 2) - defaultSize.w / 2;
      const centerY = Math.round(SF.meta.height / 2) - defaultSize.h / 2;
      const id = 'o' + Math.random().toString(16).slice(2, 10);
      if (kind === 'image' && src.mediaRef && json.iconify) {
        /* 4.12.1: Icon aus Stock Iconify (Medien-Bibliothek; MediaForge meldet herkunft.quelle iconify, upload.php `iconify`) bleibt
           einfärbbar wie früher über den Knopf «Icons»: `iconId` = Verweis, `iconColor` = erste Markenfarbe (asset.php color=, SvgHelper). */
        const color = defaultIconColor();
        const node = await insertImageObjectAtCenter(json.url, {
          sizeOptions: { maxW: 128, maxH: 128, minLongest: 128, fallback: { w: 128, h: 128 } },
          objProps: { mediaRef: src.mediaRef, iconId: src.mediaRef, iconColor: color },
        });
        loadImageAsync(node, json.url, color);   // eingefärbt neu laden (vorgeladen war das Original)
        return;
      }
      if (kind === 'image') {
        await insertImageObjectAtCenter(json.url, src.mediaRef ? { objProps: { mediaRef: src.mediaRef } } : {});
        return;
      }
      const obj = { id, type: kind, x: centerX, y: centerY, w: defaultSize.w, h: defaultSize.h, rotation: 0, opacity: 1, src: json.url };
      if (src.mediaRef) obj.mediaRef = src.mediaRef;
      insertNode(createNode(obj));
    } catch (e) {
      replaceTargetNode = null;
      setSaveStatus(e.message || 'Die Datei liess sich nicht übernehmen.', true);
      console.error(e);
    }
  }

  function initMediaSearchButtons() {
    document.getElementById('mediathekOpenBtn')?.addEventListener('click', () => pickLibraryMedia());
  }

  function initMediaLibraryPanel() {
    const cfg = boot.mediaLibrary?.i18n;
    const listEl = document.getElementById('mediaLibraryList');
    const statusEl = document.getElementById('mediaLibraryStatus');
    const refreshBtn = document.getElementById('mediaLibraryRefresh');
    const cleanupBtn = document.getElementById('mediaLibraryCleanup');
    if (!cfg || !listEl || !statusEl) return;

    function syncCleanupBtn(items) {
      if (!cleanupBtn) return;
      const unusedCount = (items || []).filter((item) => !item.usedOn || !item.usedOn.length).length;
      /* 4.20.5: auch Videos aus der Medienverwaltung (zweiter Schritt «verkleinern») */
      const mfVideos = (items || []).filter((item) => item.kind === 'video' && /^mf:/.test(String(item.mediaRef || ''))).length;
      cleanupBtn.disabled = unusedCount === 0 && mfVideos === 0;
    }

    /* 4.20.5: Video ohne Herkunft aus der Medienverwaltung → «Original (x MB)», über 20 MB mit Hinweis (nur Hinweis, keine Sperre). */
    function videoHinweis(item) {
      if (item.kind !== 'video' || /^mf:/.test(String(item.mediaRef || ''))) return '';
      let t = (cfg.videoOriginal || 'Original ({mb})').replace('{mb}', formatBytes(item.size));
      if (item.size > 20 * 1024 * 1024) t += ' – ' + (cfg.videoGross || '');
      return '<div class="media-library-details media-library-video-note">' + escapeHtml(t) + '</div>';
    }

    function formatBytes(n) {
      if (n < 1024) return n + ' B';
      if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
      return (n / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function kindLabel(kind) {
      if (kind === 'video') return cfg.kindVideo;
      if (kind === 'audio') return cfg.kindAudio;
      return cfg.kindImage;
    }

    async function insertMediaAsset(url, kind) {
      if (!SF.canEdit || !url) return;
      if (kind === 'image') {
        await insertImageObjectAtCenter(url);
      } else {
        let size;
        if (kind === 'audio') size = { w: 280, h: 56 };
        else size = { w: 400, h: 260 };
        const centerX = Math.round(SF.meta.width / 2) - size.w / 2;
        const centerY = Math.round(SF.meta.height / 2) - size.h / 2;
        const id = 'o' + Math.random().toString(16).slice(2, 10);
        const obj = {
          id,
          type: kind === 'video' ? 'video' : 'audio',
          x: centerX,
          y: centerY,
          w: size.w,
          h: size.h,
          rotation: 0,
          opacity: 1,
          src: url,
        };
        insertNode(createNode(obj));
      }
      scheduleSave();
      statusEl.textContent = cfg.inserted || '';
      setTimeout(() => {
        if (statusEl.textContent === (cfg.inserted || '')) statusEl.textContent = '';
      }, 2000);
      refreshMediaLibrary();
    }

    function setMediaBackground(url, kind) {
      if (!SF.canEdit || !url) return;
      if (kind !== 'image' && kind !== 'video') return;
      if (hgAufAuswahl({ background: { type: kind, value: url } })) return;
      setBgType(kind);
      SF.currentBackground = { type: kind, value: url };
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
      statusEl.textContent = cfg.backgroundSet || '';
      setTimeout(() => {
        if (statusEl.textContent === (cfg.backgroundSet || '')) statusEl.textContent = '';
      }, 2000);
      refreshMediaLibrary();
    }

    function renderList(items) {
      syncCleanupBtn(items);
      if (!items.length) {
        listEl.innerHTML = '<p class="media-library-empty">' + escapeHtml(cfg.empty) + '</p>';
        requestAnimationFrame(updatePropsSidebarOverflow);
        return;
      }
      listEl.innerHTML = items.map((item) => {
        const unused = !item.usedOn || !item.usedOn.length;
        const usageHtml = unused
          ? '<span class="media-library-unused">' + escapeHtml(cfg.unused) + '</span>'
          : '<span class="media-library-used">' + escapeHtml(cfg.usedOn) + ' ' +
            item.usedOn.map((i) =>
              '<button type="button" class="media-library-slide-link" data-slide="' + i + '">' +
              escapeHtml(cfg.slideN.replace('{n}', String(i + 1))) + '</button>'
            ).join(' ') + '</span>';
        const thumb = item.kind === 'image'
          ? '<img src="' + escapeHtml(item.url) + '" alt="" class="media-library-thumb">'
          : '<div class="media-library-thumb media-library-thumb--' + item.kind + '">' + escapeHtml(kindLabel(item.kind)) + '</div>';
        const deleteBtn = (SF.canEdit && unused)
          ? '<button type="button" class="media-library-delete hub-btn hub-btn--danger hub-btn--sm" data-file="' + escapeHtml(item.filename) + '">' + escapeHtml(cfg.delete) + '</button>'
          : '';
        const bgBtn = (SF.canEdit && (item.kind === 'image' || item.kind === 'video'))
          ? '<button type="button" class="media-library-bg-btn hub-btn hub-btn--ghost hub-btn--sm">' + escapeHtml(cfg.useBackground || 'Als Hintergrund') + '</button>'
          : '';
        const mfI = boot.mfSave?.enabled ? boot.mfSave.i18n : null;
        const mfBtn = (mfI && item.kind === 'image')
          ? (/^mf:/.test(String(item.mediaRef || ''))
            ? '<span class="media-library-mf-note">' + escapeHtml(mfI.already) + '</span>'
            : '<button type="button" class="media-library-mf-btn hub-btn hub-btn--ghost hub-btn--sm" data-file="' + escapeHtml(item.filename) + '">' + escapeHtml(mfI.button) + '</button>')
          : '';
        const insertable = SF.canEdit ? ' is-insertable' : '';
        return '<div class="media-library-item' + (unused ? ' is-unused' : '') + insertable + '" data-url="' + escapeHtml(item.url) + '" data-kind="' + escapeHtml(item.kind) + '"' + (SF.canEdit ? ' role="button" tabindex="0"' : '') + '>' +
          thumb +
          '<div class="media-library-meta">' +
            '<div class="media-library-name" title="' + escapeHtml(item.filename) + '">' + escapeHtml(item.filename) + '</div>' +
            '<div class="media-library-details">' + escapeHtml(kindLabel(item.kind)) + ' · ' + formatBytes(item.size) + '</div>' +
            videoHinweis(item) +
            usageHtml +
            // Aktionen in eigener Zeile unter dem Text (3.3.7): «Löschen» lag neben dem Namen und überdeckte ihn in der schmalen Leiste.
            ((bgBtn || deleteBtn || mfBtn) ? '<div class="media-library-actions">' + bgBtn + mfBtn + deleteBtn + '</div>' : '') +
          '</div>' +
        '</div>';
      }).join('');

      listEl.querySelectorAll('.media-library-item.is-insertable').forEach((row) => {
        const activate = () => insertMediaAsset(row.dataset.url, row.dataset.kind);
        row.addEventListener('click', (e) => {
          if (e.target.closest('.media-library-delete, .media-library-slide-link, .media-library-bg-btn, .media-library-mf-btn')) return;
          activate();
        });
        row.addEventListener('keydown', (e) => {
          if (e.key !== 'Enter' && e.key !== ' ') return;
          if (e.target.closest('.media-library-delete, .media-library-slide-link, .media-library-bg-btn, .media-library-mf-btn')) return;
          e.preventDefault();
          activate();
        });
      });

      listEl.querySelectorAll('.media-library-bg-btn').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const row = btn.closest('.media-library-item');
          if (!row) return;
          setMediaBackground(row.dataset.url, row.dataset.kind);
        });
      });

      listEl.querySelectorAll('.media-library-mf-btn').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          saveAssetToMf(btn.dataset.file || '');
        });
      });

      listEl.querySelectorAll('.media-library-slide-link').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const idx = parseInt(btn.dataset.slide, 10);
          if (!isNaN(idx)) switchToSlide(idx);
        });
      });

      listEl.querySelectorAll('.media-library-delete').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.stopPropagation();
          const file = btn.dataset.file;
          if (!file || !(await SFDialog.confirm(cfg.deleteConfirm.replace('{name}', file), { danger: true }))) return;
          try {
            const res = await api('delete_media_asset', { filename: file });
            renderList(res.items || []);
            statusEl.textContent = '';
          } catch (err) {
            statusEl.textContent = err.message || cfg.errorGeneric;
          }
        });
      });
      requestAnimationFrame(updatePropsSidebarOverflow);
    }

    SF.refreshMediaLibrary = () => refreshMediaLibrary();
    async function refreshMediaLibrary() {
      statusEl.textContent = cfg.loading;
      try {
        const res = await api('list_media');
        renderList(res.items || []);
        statusEl.textContent = '';
      } catch (e) {
        statusEl.textContent = e.message || cfg.errorGeneric;
        listEl.innerHTML = '';
        syncCleanupBtn([]);
      }
    }

    async function cleanupUnusedMedia() {
      if (!SF.canEdit) return;
      let items = [];
      try {
        const res = await api('list_media');
        items = res.items || [];
      } catch (e) {
        statusEl.textContent = e.message || cfg.errorGeneric;
        return;
      }
      const unused = items.filter((item) => !item.usedOn || !item.usedOn.length);
      const zeilen = [];
      if (!unused.length) {
        zeilen.push(cfg.cleanupNone || '');
      } else if (await SFDialog.confirm((cfg.cleanupConfirm || '').replace('{count}', String(unused.length)), { danger: true })) {
        statusEl.textContent = cfg.loading;
        try {
          const res = await api('cleanup_unused_media', {});
          items = res.items || [];
          renderList(items);
          zeilen.push((cfg.cleanupDone || '').replace('{count}', String(res.count || 0)));
        } catch (e) {
          statusEl.textContent = e.message || cfg.errorGeneric;
          return;
        }
      }
      /* 4.20.5 zweiter Schritt: Videos aus der Medienverwaltung auf die Abspielfassung von MediaForge verkleinern (vorher/nachher MB). */
      const videos = items.filter((item) => item.kind === 'video');
      if (videos.length) {
        statusEl.textContent = cfg.shrinkRunning || '';
        try {
          const res = await api('shrink_mf_videos', {});
          renderList(res.items || []);
          const v = res.verkleinert || [];
          if (v.length) {
            const vorher = v.reduce((a, x) => a + (x.vorher || 0), 0);
            const nachher = v.reduce((a, x) => a + (x.nachher || 0), 0);
            zeilen.push((cfg.shrinkDone || '').replace('{count}', String(v.length)).replace('{vorher}', formatBytes(vorher)).replace('{nachher}', formatBytes(nachher)));
          } else {
            zeilen.push(cfg.shrinkNone || '');
          }
          const ohne = (res.uebersprungen || []).filter((x) => x.grund === 'ohne_verweis' || x.grund === 'webm').length;
          if (ohne) zeilen.push((cfg.shrinkSkipped || '').replace('{count}', String(ohne)));
          zeilen.push((cfg.paketSize || '').replace('{mb}', formatBytes(res.paket || 0)).replace('{grenze}', formatBytes(res.grenze || 0)));
        } catch (e) {
          zeilen.push(e.message || cfg.errorGeneric);
        }
      }
      statusEl.textContent = '';
      syncCleanupBtn(items);
      await SFDialog.alert(zeilen.filter(Boolean).join(' '));
    }

    /* «Aus Dateien einfügen»: Datei im FileForge-Dialog wählen, Art aus der Endung, dann wie Menüband «Einfügen». */
    async function insertFromFiles() {
      if (!SF.canEdit) return;
      if (!window.SfFf || !window.SfFf.pickMedia) {
        statusEl.textContent = 'Der Dateidialog von FileForge ist nicht erreichbar.';
        return;
      }
      const accept = [].concat(MEDIA_ACCEPT.image, MEDIA_ACCEPT.video, MEDIA_ACCEPT.audio);
      const src = await window.SfFf.pickMedia(accept, cfg.insertFromFiles || 'Aus Dateien einfügen');
      if (!src) return;
      const ext = String(src.name || src.ref || '').split('.').pop().toLowerCase();
      const kind = MEDIA_ACCEPT.video.includes(ext) ? 'video' : (MEDIA_ACCEPT.audio.includes(ext) ? 'audio' : 'image');
      replaceTargetNode = null;
      await uploadObjectAsset(kind, src);
      refreshMediaLibrary();
    }

    refreshBtn?.addEventListener('click', refreshMediaLibrary);
    cleanupBtn?.addEventListener('click', cleanupUnusedMedia);
    document.getElementById('mediaLibraryInsertFf')?.addEventListener('click', insertFromFiles);

    SF.refreshMediaLibrary = refreshMediaLibrary;
    if (SF.mediaPanelOpen) refreshMediaLibrary();
  }

  function initSpellcheckPanel() {
    if (!SF.spellConfig?.enabled || !window.SlideForgeSpellcheck) return;

    async function persistSlideData(index) {
      const slide = SF.slides[index];
      if (!slide) return;
      await api('save_slide', {
        index,
        background: slide.background || { type: 'color', value: '#111111' },
        objects: slide.objects || [],
        transition: slide.transition || 'slide',
        autoAdvance: slide.autoAdvance || 0,
        notes: slide.notes || '',
      });
    }

    function replaceSegmentText(text, issue, suggestion) {
      const needle = issue.plainWrong || issue.wrong || '';
      const letter = /[\p{L}\p{M}']/u;

      if (!needle) {
        const start = issue.origOffset ?? 0;
        const len = issue.origLength ?? 0;
        return text.slice(0, start) + suggestion + text.slice(start + len);
      }

      const hint = Math.max(0, (issue.origOffset ?? 0) - 10);
      let idx = text.indexOf(needle, hint);
      if (idx < 0) idx = text.indexOf(needle);
      if (idx < 0 && issue.wrong && issue.wrong !== needle) {
        idx = text.indexOf(issue.wrong, hint);
        if (idx < 0) idx = text.indexOf(issue.wrong);
      }
      if (idx < 0) {
        const start = issue.origOffset ?? 0;
        return text.slice(0, start) + suggestion + text.slice(start + (issue.origLength ?? 0));
      }

      const start = idx;
      let end = idx + needle.length;
      // Nur nach vorne erweitern, wenn LanguageTool nur einen Wortanfang markiert hat (z. B. «Lucka» statt «Luckas»).
      while (end < text.length && letter.test(text[end])) {
        end++;
      }

      return text.slice(0, start) + suggestion + text.slice(end);
    }

    function finishGotoIssue(issue) {
      if (issue.kind === 'title') {
        document.querySelector('[data-settings-open="slides"]')?.click();
        document.getElementById('edTitle')?.focus();
        return;
      }
      if (issue.kind === 'notes') {
        document.getElementById('slideNotesInput')?.focus();
        return;
      }
      const parts = (issue.segmentId || '').split(':');
      const objId = parts[parts.length - 1];
      const node = SF.layer.findOne('#' + objId);
      if (node) {
        selectNode(node);
        editTextInline(node);
      }
    }

    window.SlideForgeSpellcheck.init({
      id: SF.id,
      spellConfig: SF.spellConfig,
      syncCurrentSlide: () => saveCurrentSlide(true),
      async applyCorrection(issue, suggestion) {
        if (issue.segmentId === 'title') {
          const titleEl = document.getElementById('edTitle');
          const text = titleEl?.value ?? SF.meta.title ?? '';
          const next = replaceSegmentText(text, issue, suggestion);
          if (titleEl) titleEl.value = next;
          SF.meta.title = next;
          const headerTitle = document.querySelector('.topbar-context-title');
          if (headerTitle) headerTitle.textContent = next;
          await api('save_meta', { title: next });
          return true;
        }
        const slideIndex = issue.slideIndex;
        if (slideIndex == null || !SF.slides[slideIndex]) return false;
        const slide = SF.slides[slideIndex];

        if (issue.kind === 'notes') {
          const next = replaceSegmentText(slide.notes || '', issue, suggestion);
          slide.notes = next;
          if (SF.currentIndex === slideIndex) {
            setNotesText(next);
            syncFilmstripNotesBadge(slideIndex);
            scheduleSave();
          } else {
            await persistSlideData(slideIndex);
          }
          return true;
        }

        const parts = (issue.segmentId || '').split(':');
        const objId = parts[parts.length - 1];
        const obj = (slide.objects || []).find((o) => o.id === objId);
        if (!obj) return false;
        obj.text = replaceSegmentText(obj.text || '', issue, suggestion);
        if (SF.currentIndex === slideIndex) {
          const node = SF.layer.findOne('#' + objId);
          if (node) node.text(obj.text);
          refreshCanvas();
          refreshPropsPanel();
          scheduleSave();
        } else {
          await persistSlideData(slideIndex);
        }
        return true;
      },
      gotoIssue(issue) {
        if (issue.kind === 'title') {
          finishGotoIssue(issue);
          return;
        }
        const slideIndex = issue.slideIndex;
        if (slideIndex != null && slideIndex !== SF.currentIndex) {
          saveCurrentSlide(true).then(() => {
            loadSlideIntoStage(slideIndex);
            updateFilmstripActive();
            finishGotoIssue(issue);
          });
        } else {
          finishGotoIssue(issue);
        }
      },
    });
  }

  function bindGlobalUI() {
    if (!SF.canEdit) return;

    document.getElementById('addSlideBtn')?.addEventListener('click', () => deckUi('add_slide', async () => {
      await saveCurrentSlide(true);
      const before = await deckBegin();
      try {
        const res = await api('add_slide', { after_index: einfuegeNach() });
        SF.slides = res.slides;
      } catch (e) {
        if (window.CfStatus) CfStatus.show('error', e.message);
        return;
      }
      await afterDeckChange(SF.slides[SF.currentIndex + 1] ? SF.slides[SF.currentIndex + 1].id : null);
      deckCommit(before);
    }));

    (function initMetaSettingsAutoSave() {
      const titleEl = document.getElementById('edTitle');
      const widthEl = document.getElementById('edWidth');
      const heightEl = document.getElementById('edHeight');
      const marginEl = document.getElementById('edSafeMargin');
      const durationEl = document.getElementById('edDuration');
      const layoutEl = document.getElementById('edLayoutSet');
      if (!titleEl && !widthEl && !heightEl && !marginEl && !durationEl && !layoutEl) return;

      let timer = null;
      let saving = false;
      let pendingReload = false;

      function collectPayload() {
        const payload = {};
        if (titleEl) {
          const title = (titleEl.value || '').trim();
          if (title !== '') payload.title = title;
        }
        if (widthEl) payload.width = Math.max(100, parseInt(widthEl.value, 10) || SF.meta.width || 1920);
        if (heightEl) payload.height = Math.max(100, parseInt(heightEl.value, 10) || SF.meta.height || 1080);
        if (marginEl) payload.safe_margin = Math.max(0, parseInt(marginEl.value, 10) || 0);
        if (durationEl && !SF.templateMode) {
          payload.presentation_duration = Math.max(1, parseInt(durationEl.value, 10) || 30);
        }
        if (layoutEl && !SF.templateMode) {
          payload.layout_set_id = layoutEl.value || '';
        }
        return payload;
      }

      function needsReload(payload) {
        if (payload.width != null && payload.width !== (SF.meta.width | 0)) return true;
        if (payload.height != null && payload.height !== (SF.meta.height | 0)) return true;
        if (payload.layout_set_id != null && payload.layout_set_id !== (SF.meta.layout_set_id || '')) return true;
        return false;
      }

      async function flush() {
        if (saving || !SF.canEdit) return;
        const payload = collectPayload();
        if (!Object.keys(payload).length) return;
        const reload = needsReload(payload) || pendingReload;
        pendingReload = false;
        saving = true;
        setSaveStatus('Speichere…');
        try {
          const res = await api('save_meta', payload);
          if (res.meta) {
            Object.assign(SF.meta, res.meta);
          } else {
            Object.assign(SF.meta, payload);
          }
          if (titleEl && payload.title) {
            const headerTitle = document.querySelector('.topbar-context-title');
            if (headerTitle) {
              const slideLabel = headerTitle.textContent.includes(' - ')
                ? headerTitle.textContent.split(' - ').slice(1).join(' - ')
                : '';
              headerTitle.textContent = slideLabel ? (payload.title + ' - ' + slideLabel) : payload.title;
            }
          }
          if (payload.safe_margin != null && typeof drawSafeMarginGuide === 'function') {
            drawSafeMarginGuide();
          }
          if (reload) {
            setSaveStatus('Gespeichert');
            window.location.reload();
            return;
          }
          setSaveStatus('Gespeichert');
        } catch (err) {
          setSaveStatus('Fehler beim Speichern', true);
          console.error(err);
        } finally {
          saving = false;
        }
      }

      function scheduleMetaSave(opts) {
        if (opts && opts.reload) pendingReload = true;
        clearTimeout(timer);
        timer = setTimeout(flush, opts && opts.immediate ? 0 : 500);
      }

      titleEl?.addEventListener('change', () => scheduleMetaSave());
      titleEl?.addEventListener('blur', () => scheduleMetaSave({ immediate: true }));
      widthEl?.addEventListener('change', () => scheduleMetaSave({ reload: true }));
      heightEl?.addEventListener('change', () => scheduleMetaSave({ reload: true }));
      marginEl?.addEventListener('change', () => scheduleMetaSave());
      marginEl?.addEventListener('blur', () => scheduleMetaSave({ immediate: true }));
      durationEl?.addEventListener('change', () => scheduleMetaSave());
      durationEl?.addEventListener('blur', () => scheduleMetaSave({ immediate: true }));
      layoutEl?.addEventListener('change', () => scheduleMetaSave({ reload: true, immediate: true }));
    })();

    (function initSpellcheckBeforePresentToggle() {
      const cb = document.getElementById('spellcheckBeforePresentToggle');
      if (!cb || !SF.spellConfig?.enabled) return;
      const syncActive = () => {
        const label = cb.closest('.ribbon-settings-spellcheck');
        if (label) label.classList.toggle('active', !!cb.checked);
      };
      syncActive();
      cb.addEventListener('change', async () => {
        const enabled = cb.checked;
        syncActive();
        try {
          const res = await fetch('user_api.php?action=set_spellcheck_before_present', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: SF.csrfToken, before_present: enabled }),
          });
          const data = await res.json();
          if (!data.ok) {
            cb.checked = !enabled;
            syncActive();
            return;
          }
          SF.spellConfig.beforePresent = !!data.before_present;
        } catch (err) {
          cb.checked = !enabled;
          syncActive();
        }
      });
    })();

    if (SF.presentConfig?.enabled && window.SlideForgePresentConfig) {
      SF.presentConfigApi = window.SlideForgePresentConfig.init({
        id: SF.id,
        csrfToken: SF.csrfToken,
        i18n: SF.presentConfig.i18n,
      });
      document.addEventListener('sf:ribbon-settings-open', (e) => {
        if (e.detail?.panelId === 'present_display') {
          SF.presentConfigApi?.refreshScreens?.();
        }
      });
      SF.presentConfigApi?.refreshScreens?.();
    }

    (function initEditorSettingsPanels() {
      const wrap = document.querySelector('[data-settings-menu]');
      if (!wrap) return;

      function closeSettingsHost() {
        wrap.querySelectorAll('[data-settings-panel]').forEach((p) => { p.hidden = true; });
        if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
          window.SFRibbon.resetFloatingSettingsPanels();
        }
        document.querySelectorAll('#editorRibbon [data-ribbon-settings].active').forEach((b) => {
          b.classList.remove('active');
        });
      }

      wrap.querySelectorAll('[data-menu-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeSettingsHost());
      });
    })();

    function initEditorTopbarMenus() {
      function closeSettingsPanels(wrap) {
        wrap.querySelectorAll('[data-settings-panel]').forEach((p) => { p.hidden = true; });
        const submenu = wrap.querySelector('[data-settings-submenu]');
        if (submenu) submenu.hidden = true;
      }

      function closeWrap(wrap) {
        const btn = wrap.querySelector('[data-menu-btn]');
        if (wrap.hasAttribute('data-settings-menu')) {
          closeSettingsPanels(wrap);
          if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
            window.SFRibbon.resetFloatingSettingsPanels();
          }
        } else {
          const panel = wrap.querySelector('[data-menu-panel]');
          if (panel) panel.hidden = true;
        }
        if (btn) {
          btn.setAttribute('aria-expanded', 'false');
          btn.classList.remove('open');
        }
      }

      function closeAll() {
        document.querySelectorAll('[data-editor-menu]').forEach(closeWrap);
      }

      const wraps = document.querySelectorAll('[data-editor-menu]');
      if (!wraps.length) return;

      function isSettingsOpen(wrap) {
        const submenu = wrap.querySelector('[data-settings-submenu]');
        if (submenu && !submenu.hidden) return true;
        return Array.from(wrap.querySelectorAll('[data-settings-panel]')).some((p) => !p.hidden);
      }

      wraps.forEach((wrap) => {
        if (wrap.dataset.editorMenuWired) return;
        wrap.dataset.editorMenuWired = '1';
        const btn = wrap.querySelector('[data-menu-btn]');
        if (!btn) return;

        if (wrap.hasAttribute('data-settings-menu')) {
          const submenu = wrap.querySelector('[data-settings-submenu]');
          const panels = wrap.querySelectorAll('[data-settings-panel]');

          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = !isSettingsOpen(wrap);
            closeAll();
            if (willOpen && submenu) {
              if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
                window.SFRibbon.resetFloatingSettingsPanels();
              }
              submenu.hidden = false;
              btn.setAttribute('aria-expanded', 'true');
              btn.classList.add('open');
            }
          });

          wrap.querySelectorAll('[data-settings-open]').forEach((item) => {
            item.addEventListener('click', (e) => {
              e.stopPropagation();
              const id = item.getAttribute('data-settings-open');
              if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
                window.SFRibbon.resetFloatingSettingsPanels();
              }
              if (submenu) submenu.hidden = true;
              panels.forEach((p) => { p.hidden = p.getAttribute('data-settings-panel') !== id; });
            });
          });

          wrap.querySelectorAll('[data-settings-back]').forEach((backBtn) => {
            backBtn.addEventListener('click', () => {
              closeSettingsPanels(wrap);
              if (window.SFRibbon && window.SFRibbon.resetFloatingSettingsPanels) {
                window.SFRibbon.resetFloatingSettingsPanels();
              }
              if (submenu) submenu.hidden = false;
            });
          });

          wrap.querySelectorAll('[data-menu-close]').forEach((closeBtn) => {
            closeBtn.addEventListener('click', () => closeWrap(wrap));
          });
          return;
        }

        const panel = wrap.querySelector('[data-menu-panel]');
        if (!panel) return;

        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          const willOpen = panel.hidden;
          closeAll();
          if (willOpen) {
            updatePresentLinkOnSlideChange();
            if (wrap.hasAttribute('data-present-menu')) {
              SF.presentConfigApi?.refreshScreens?.();
            }
            panel.hidden = false;
            btn.setAttribute('aria-expanded', 'true');
            btn.classList.add('open');
          }
        });

        panel.querySelectorAll('[data-menu-close]').forEach((closeBtn) => {
          closeBtn.addEventListener('click', () => closeWrap(wrap));
        });
        panel.querySelectorAll('.dropdown-menu-item').forEach((item) => {
          item.addEventListener('click', () => closeWrap(wrap));
        });
      });

      if (!initEditorTopbarMenus.globalWired) {
        initEditorTopbarMenus.globalWired = true;
        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape') closeAll();
        });
        document.addEventListener('click', (e) => {
          if (e.target.closest('[data-editor-menu]')) return;
          closeAll();
        });
      }
    }
    initEditorTopbarMenus.globalWired = false;
    initEditorTopbarMenus();
    window.SFEditorMenus = { init: initEditorTopbarMenus };

    /* bg-type-btn + apply_transition_all: Delegation in initRibbonCommandDelegation */

    document.getElementById('bgColorInput').addEventListener('input', (e) => {
      SF.currentBackground = { type: 'color', value: e.target.value };
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
    });

    initSlideBgMediaModal();
    initSlideBgGradientModal();

    document.getElementById('bgImageRemove').addEventListener('click', () => {
      SF.currentBackground = { type: 'image', value: '' };
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
    });
    document.getElementById('bgVideoRemove').addEventListener('click', () => {
      SF.currentBackground = { type: 'video', value: '' };
      applyBackgroundVisual(SF.currentBackground);
      populateBackgroundControls(SF.currentBackground);
      updateCurrentTabSwatch();
      scheduleSave();
    });

    document.querySelectorAll('.tool-btn-block, .ribbon-tool-btn').forEach((btn) => {
      if (btn.closest('#editorRibbon')) return;
      if (btn.id === 'mediathekOpenBtn') return;
      if (btn.closest('#logosSlideInsertButtons')) return;
      if (btn.dataset.toolWiredOutsideRibbon === '1') return;
      btn.dataset.toolWiredOutsideRibbon = '1';
      btn.addEventListener('click', () => {
        if (btn.dataset.setRole) addLogosPlaceholder(btn.dataset.setRole);
        else if (btn.dataset.tool) addShape(btn.dataset.tool);
        else if (btn.dataset.preset) addTextPreset(btn.dataset.preset);
      });
    });

    document.getElementById('slideGridSelectAllBtn')?.addEventListener('click', () => selectAllSlides());
    document.getElementById('slideGridSelectNoneBtn')?.addEventListener('click', () => {
      gridSelectedIndices.clear();
      gridLastClickedIndex = null;
      renderSlideGrid();
    });
    // Akkordeon-Umschaltung, gescoped je Container (data-accordion-name) - funktioniert
    // gleichermassen für das Eigenschaften-Panel (Text) und den Folien-Eigenschaften-Dialog,
    // ohne dass sich mehrere Akkordeons auf der Seite gegenseitig zuklappen.
    document.addEventListener('click', (e) => {
      const header = e.target.closest('.props-accordion-header, .props-panel-accordion-header');
      if (!header) return;
      const container = header.closest('.props-accordion');
      const group = header.closest('.props-accordion-group');
      if (!container || !group) return;
      const groupId = group.dataset.accordionGroup;
      const willOpen = !group.classList.contains('open');
      if (container.dataset.accordionName === 'textProps') {
        SF.activeFormatGroup = willOpen ? groupId : null;
      }
      container.querySelectorAll('.props-accordion-group').forEach((g) => {
        if (willOpen) g.classList.toggle('open', g.dataset.accordionGroup === groupId);
        else g.classList.remove('open');
      });
    });
    document.getElementById('autoAdvanceInput').addEventListener('input', () => {
      if (SF.editorViewMode === 'grid') return;
      scheduleSave();
    });
    initNotesEditor();   // 3.12.41: Eingabe, Einfügen, Leiste, Rechtschreibprüfung
    applySpellcheckAttrs(document.getElementById('edTitle'));

    /*
     * Tastenkürzel der Menüband-Befehle (3.12.0): Welche Taste, bestimmt die Person im Hub-Dialog «Ribbon anpassen»
     * (Vorgaben config/ribbon_commands.php); HubRibbon fragt hier zuerst nach der Bedeutung. true = erledigt,
     * 'native' = Taste weiterreichen (Browser bzw. die festen Bühnen-Kürzel unten), sonst klickt der Hub den Knopf.
     */
    const SFS = window.SFShortcuts = window.SFShortcuts || {
      handlers: {},
      register(id, fn) { this.handlers[id] = fn; },
      run(id, e) { const fn = this.handlers[id]; return fn ? fn(e) : undefined; },
    };
    const inField = (e) => !!(window.HubShortcuts && window.HubShortcuts.isEditable(e.target));
    SFS.register('undo', () => { undo(); return true; });
    SFS.register('tool:timeline', () => { if (!SF.canEdit) return 'native'; addShape('timeline'); return true; });
    SFS.register('tool:webseite', () => { if (!SF.canEdit) return 'native'; addShape('webseite'); return true; });
    SFS.register('tool:kalender', () => { if (!SF.canEdit || !window.SfKalender) return 'native'; addShape('kalender'); return true; });
    SFS.register('tool:datenfeld', () => { if (!SF.canEdit || !window.SfDatenfeld) return 'native'; addShape('datenfeld'); return true; });
    SFS.register('tool:dyntext', () => { if (!SF.canEdit || !window.SfDynText) return 'native'; addShape('dyntext'); return true; });
    SFS.register('redo', () => { redo(); return true; });
    /* Im Filmstreifen und im Raster beziehen sich Kopieren/Ausschneiden/Einfügen/Duplizieren auf ganze Folien. */
    SFS.register('copy', () => {
      if (slideShortcutContext()) { copySelectedToClipboard(); return true; }
      if (SF.selectedNode) { copySelected(); return true; }
      return 'native';
    });
    SFS.register('cut', () => {
      if (slideShortcutContext()) { cutSlidesToClipboard(); return true; }
      if (SF.selectedNode) { cutSelected(); return true; }
      return 'native';
    });
    SFS.register('paste', () => {
      if (slideShortcutContext()) { pasteSlidesShortcut(); return true; }
      if (SF.clipboard) { pasteClipboard(); return true; }
      return 'native';
    });
    SFS.register('duplicate', () => {
      if (slideShortcutContext()) { duplicateSlidesShortcut(); return true; }
      if (SF.selectedNode) { duplicateNode(SF.selectedNode); return true; }
      return 'native';
    });
    SFS.register('group', () => { groupSelectedNodes(); return true; });
    SFS.register('ungroup', () => { ungroupSelected(); return true; });
    SFS.register('find_replace', () => { openFindReplace(); return true; });
    /* Format übertragen (4.10.0): Kürzel des Pinsels = Format kopieren (wie Office Ctrl+Shift+C), «Format einfügen» wendet auf
       alle markierten Objekte an. In Eingabefeldern und beim Bearbeiten an Ort bleibt die Taste beim Browser. */
    const formatKey = (fn) => (e) => {
      if (!SF.canEdit || inField(e) || SF.inlineEdit || slideShortcutContext() || SF.editorViewMode === 'grid') return 'native';
      return fn() ? true : 'native';
    };
    SFS.register('format_painter', formatKey(() => formatAufnehmen()));
    /* 4.18.0: Video bearbeiten (ohne Vorgabe-Kürzel; in Feldern und ohne markiertes Video bleibt die Taste beim Browser). */
    const videoKey = (fn) => (e) => {
      if (!SF.canEdit || inField(e) || SF.inlineEdit || slideShortcutContext() || SF.editorViewMode === 'grid') return 'native';
      return fn() ? true : 'native';
    };
    SFS.register('video_ausschnitt', videoKey(() => videoAusschnittBefehl()));
    SFS.register('video_in', videoKey(() => vzHier(vzBefehlZiel(), 'in')));
    SFS.register('video_out', videoKey(() => vzHier(vzBefehlZiel(), 'out')));
    /* 4.19.0: «Ähnliche suchen …» (ohne Vorgabe-Kürzel; ohne Bild bzw. Hintergrundbild bleibt die Taste beim Browser). */
    SFS.register('bild_aehnlich', videoKey(() => (aehnlichZiel() ? (aehnlichSuchen(), true) : false)));
    /* 4.20.0: Spiegeln (Vorgaben Ctrl+Alt+H/V; ohne Bild/Video bzw. Hintergrundmedium bleibt die Taste beim Browser). */
    SFS.register('spiegeln_h', videoKey(() => spiegelUmschalten('h')));
    SFS.register('spiegeln_v', videoKey(() => spiegelUmschalten('v')));
    SFS.register('format_paste', formatKey(() => {
      if (!SF.formatClipboard) { setSaveStatus(I.formatNothing || 'Kein Format kopiert', true); return true; }
      return formatEinfuegen(SF.selectedNodes.length ? SF.selectedNodes.slice() : (SF.selectedNode ? [SF.selectedNode] : [])) || true;
    }));
    /* Texteditor T4 (3.12.37): Ctrl+B/I/U (Vorgaben im Katalog) — im Bearbeiten an Ort auf die Markierung
       (ohne Markierung aufs Objekt), auf der Folienfläche aufs gewählte Textobjekt; sonst dem Feld/Browser lassen. */
    const textFormatKey = (rbId) => (e) => {
      const ie = SF.inlineEdit;
      const inInline = !!(ie && e && e.target && ie.el.contains(e.target));
      /* 3.12.41: im Notizfeld auf die Markierung der Notizen */
      const notesEl = notesField();
      if (notesEl && notesRich() && e && e.target && notesEl.contains(e.target)) {
        notesToggle(RB_INLINE_KEY[rbId]);
        return true;
      }
      if (!inInline && (inField(e) || !ribbonStartTextNode() || !stagePlayContext())) return 'native';
      const btn = document.getElementById(rbId);
      if (!btn || btn.disabled) return 'native';
      btn.click();
      return true;
    };
    SFS.register('text_bold', textFormatKey('rb_bold'));
    SFS.register('text_italic', textFormatKey('rb_italic'));
    SFS.register('text_underline', textFormatKey('rb_underline'));
    /* 4.0: Durchgestrichen/GROSS/Kapitälchen sind eigene Menüband-Befehle mit einstellbarem Kürzel — gleicher Weg wie Fett. */
    SFS.register('text_strike', textFormatKey('rb_strikethrough'));
    SFS.register('text_uppercase', textFormatKey('rb_uppercase'));
    SFS.register('text_smallcaps', textFormatKey('rb_smallcaps'));
    /* 4.0: Kürzel eines Feld-Befehls (Schriftart, Grösse, Abstände, Farben, Deckkraft) setzt den Fokus ins Feld. */
    const fieldFocusKey = (id) => () => {
      const el = document.getElementById(id + 'In') || document.getElementById(id);   // Schriftart: Suchfeld von SfFontSelect
      if (!el || el.disabled || !el.getClientRects().length) return 'native';
      el.focus();
      return true;
    };
    [['text_font', 'rb_font'], ['text_fontsize', 'rb_fontsize'], ['text_lineheight', 'rb_lineheight'], ['text_letterspacing', 'rb_letterspacing'],
      ['text_color', 'rb_color'], ['text_mark_color', 'rb_mark'], ['text_opacity', 'rb_opacity'],
      ['slide_bg_color', 'bgColorInput'], ['slide_autoadvance', 'autoAdvanceInput'], ['settings_title', 'edTitle'], ['settings_width', 'edWidth'],
      ['settings_height', 'edHeight'], ['settings_margin', 'edSafeMargin'], ['settings_duration', 'edDuration'], ['settings_layout_set', 'edLayoutSet']].forEach(([cmd, id]) => SFS.register(cmd, fieldFocusKey(id)));
    /* 3.12.49: Markerfarbe anwenden / Kein Marker (Kürzel frei wählbar) — gleicher Weg wie die Knöpfe im Menüband. */
    const markKey = (clear) => (e) => {
      const notesEl = notesField();
      const inNotes = !!(notesEl && notesRich() && e && e.target && notesEl.contains(e.target));
      const ie = SF.inlineEdit;
      const inInline = !!(ie && e && e.target && ie.el.contains(e.target));
      if (!inNotes && !inInline && (inField(e) || !ribbonStartTextNode() || !stagePlayContext())) return 'native';
      const ctl = document.getElementById(clear ? 'rb_mark_clear' : 'rb_mark');
      if (!ctl || ctl.disabled) return 'native';
      if (clear) ctl.click();
      else ctl.dispatchEvent(new Event('input', { bubbles: true }));
      return true;
    };
    SFS.register('text_mark', markKey(false));
    SFS.register('text_mark_clear', markKey(true));
    /* 4.0: «Gewählte Schriftfarbe anwenden» als eigener Befehl — gleicher Zusammenhang wie der Marker (Notizen, Bearbeiten an Ort, Bühne). */
    SFS.register('text_color_apply', (e) => {
      const notesEl = notesField();
      const inNotes = !!(notesEl && notesRich() && e && e.target && notesEl.contains(e.target));
      const ie = SF.inlineEdit;
      const inInline = !!(ie && e && e.target && ie.el.contains(e.target));
      if (!inNotes && !inInline && (inField(e) || !ribbonStartTextNode() || !stagePlayContext())) return 'native';
      const btn = document.getElementById('rb_color_apply');
      if (!btn || btn.disabled) return 'native';
      btn.click();
      return true;
    });
    /* Entf: im Filmstreifen/Raster Folien löschen, sonst weiter an die Bühne (markierte Objekte löschen). */
    SFS.register('delete_slides', () => {
      if (SF.canEdit && slideShortcutContext()) { deleteSlides(shortcutSlideIndices()); return true; }
      return 'native';
    });
    /* Strg+Umschalt+↑/↓ (3.11.1): markierte Folien um eine Stelle verschieben. */
    const moveSlidesKey = (dir) => () => {
      if (SF.canEdit && slideShortcutContext() && !(document.activeElement && document.activeElement.isContentEditable)) {
        moveSelectedSlides(dir);
        return true;
      }
      return 'native';
    };
    SFS.register('slide_move_up', moveSlidesKey(-1));
    SFS.register('slide_move_down', moveSlidesKey(1));
    /* F5 startet die Präsentation ab der ersten Folie; «Ab aktueller Folie» (Umschalt+F5, Strg+P) ist ein Weiterer Befehl. */
    SFS.register('present_mode', (e) => {
      if (inField(e) || !presentLinkAvailable()) return 'native';
      startPresentation(0);
      return true;
    });

    /*
     * Weitere Befehle (3.12.1, Hub 2.36.3, Urs 27.11.): bisher fest abgefragte Tasten stehen im Katalog (config/ribbon_commands.php,
     * kuerzelOnly) und sind im Dialog «Ribbon anpassen» › «Weitere Befehle» umstellbar. Der Zusammenhang (nur im Filmstreifen, nicht
     * in Eingabefeldern …) wird hier geprüft; passt er nicht, 'native' = Taste weiterreichen. Fest bleiben nur die Pfeiltasten
     * (auch mit Umschalt) zum Verschieben markierter Objekte auf der Folienfläche (Bühnen-Standard) und Tab/Eingabe im Abspielen-Fenster.
     */
    const slideNav = (fn) => (e) => {
      if (inField(e) || SF.editorViewMode === 'grid' || !slideShortcutContext()) return 'native';
      const last = SF.slides.length - 1;
      const next = Math.max(0, Math.min(last, fn(SF.currentIndex, last)));
      if (next !== SF.currentIndex) {
        switchToSlide(next).then(() => {
          document.querySelector('#slideFilmstrip .filmstrip-item.active')?.focus({ preventScroll: true });
        });
      }
      return true;
    };
    /* Ctrl+A im Filmstreifen/Raster: alle Folien; sonst (Feld, Folienfläche) wie gewohnt. */
    SFS.register('slides_select_all', (e) => {
      if (inField(e) || !slideShortcutContext()) return 'native';
      selectAllSlides();
      return true;
    });
    SFS.register('slides_extend_prev', (e) => {
      if (inField(e) || !slideShortcutContext()) return 'native';
      extendSlideSelection(e, -1);
      return true;
    });
    SFS.register('slides_extend_next', (e) => {
      if (inField(e) || !slideShortcutContext()) return 'native';
      extendSlideSelection(e, 1);
      return true;
    });
    SFS.register('slide_prev', slideNav((i) => i - 1));
    SFS.register('slide_next', slideNav((i) => i + 1));
    SFS.register('slide_first', slideNav(() => 0));
    SFS.register('slide_last', slideNav((i, last) => last));
    /* Umschalt+F5 / Strg+P: ab der aktuellen Folie. Lässt sich hier nicht präsentieren, bleibt Strg+P beim Browser (Drucken). */
    SFS.register('present_current', (e) => {
      if (inField(e) || !presentLinkAvailable()) return 'native';
      startPresentation(SF.currentIndex);
      return true;
    });
    /* Zoom der Folie (Vorgabe ohne Kürzel; Strg+Mausrad bleibt). In der Rasteransicht die Grösse der Miniaturen. */
    SFS.register('zoom_in', () => {
      if (SF.editorViewMode === 'grid') applyGridThumbMin(gridThumbMinPx() + 16, { save: true });
      else zoomBy(10);
      return true;
    });
    SFS.register('zoom_out', () => {
      if (SF.editorViewMode === 'grid') applyGridThumbMin(gridThumbMinPx() - 16, { save: true });
      else zoomBy(-10);
      return true;
    });
    SFS.register('zoom_fit', () => {
      if (SF.editorViewMode === 'grid') applyGridThumbMin(168, { save: true });
      else zoomFit();
      return true;
    });
    /* Abspielen per Kürzel (3.12.8, Urs 27.11.: «Kann ich dem kein ShortCut verpassen?»), Vorgabe Ctrl+Enter, im Anpassen-Dialog änderbar. */
    SFS.register('stage_play', () => {
      if (!SF.canEdit || play.el || SF.masterSlideEditing || SF.editorViewMode === 'grid' || !SF.slides[SF.currentIndex]) return 'native';
      openPlayOverlay();
      return true;
    });
    SFS.register('notes_toggle', () => { toggleNotesPanel(); return true; });
    SFS.register('notes_focus', () => {
      const n = document.getElementById('slideNotesInput');
      if (!n || !n.getClientRects().length) return 'native';
      n.focus();
      return true;
    });

    /* Befehl eines eigenen Zusammenhangs (scope) aus dem Katalog: Rasteransicht, Folienfläche, Abspielen. */
    const scopeCmd = (e, scope) => {
      const h = window.SFRibbon && typeof window.SFRibbon.hub === 'function' ? window.SFRibbon.hub() : null;
      return h && typeof h.commandForEvent === 'function' ? h.commandForEvent(e, scope) : '';
    };
    window.SFScopeCmd = scopeCmd;

    /* Zuletzt angeklickter Bereich (3.12.3, Urs 27.11.: «↓↑ … scrollt der Filmstreifen, springt nicht von Folie zu Folie»):
       Nach Klick/Ziehen im Filmstreifen geht der Fokus oft verloren (Einträge werden neu gezeichnet), activeElement = body.
       Die Pfeiltasten wirken deshalb dort, wo zuletzt geklickt oder fokussiert wurde: Filmstreifen (Folienwechsel),
       Folienfläche (Abspielen bzw. Objekte verschieben), Rasteransicht. */
    const keyAreaOf = (t) => {
      if (!t || !t.closest) return 'other';
      if (t.closest('#slideFilmstrip')) return 'film';
      if (t.closest('#slideGridPanel')) return 'grid';
      if (t.closest('#canvasArea')) return 'stage';
      return 'other';
    };
    /* 4.20.9 (Urs 30.11.: «mit der Pfeiltaste durch die Slides navigieren im Filmstreifen … geht nicht mehr», Medien › Hintergrund
       offen): Den Bereich bestimmt nur, was die Person tut. Ein Klick setzt ihn beim pointerdown; der Fokus zählt nur, wenn er
       per Tab oder Tastentipps kam. Fokus, den der Code setzt (Seitenleiste neu gezeichnet, Folienwechsel), verschob ihn
       bisher auf «other» — danach galten ↑/↓ nicht mehr dem Filmstreifen. */
    let keyAreaTasteAt = -1e9;
    document.addEventListener('pointerdown', (e) => { keyAreaTasteAt = -1e9; SF.keyArea = keyAreaOf(e.target); }, true);
    document.addEventListener('keydown', (e) => {
      const tipps = window.HubShortcuts && window.HubShortcuts.keyTips && window.HubShortcuts.keyTips.isOpen && window.HubShortcuts.keyTips.isOpen();
      keyAreaTasteAt = e.key === 'Tab' || tipps ? performance.now() : -1e9;
    }, true);
    document.addEventListener('focusin', (e) => {
      if (!e.target || e.target === document.body || e.target === document.documentElement) return;
      if (performance.now() - keyAreaTasteAt > 1000) return;   // Fokus nicht per Tastatur: Klick hat den Bereich schon gesetzt
      SF.keyArea = keyAreaOf(e.target);
    }, true);

    document.addEventListener('keydown', (e) => {
      if (e.defaultPrevented) return;   // vom Menüband (HubRibbon) schon erledigt
      const tag = (document.activeElement && document.activeElement.tagName) || '';
      /* 3.12.36: auch contenteditable (Bearbeiten an Ort) zählt als Eingabefeld — sonst Entf/Pfeile auf die Objekte. */
      const inInput = ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || !!(document.activeElement && document.activeElement.isContentEditable);
      /* Rasteransicht (3.11.0, Kürzel seit 3.12.1 im Katalog, scope 'grid'): Esc schliesst (auch aus einem Feld),
         ←/→ eine Folie, ↑/↓ eine Zeile; wählt die Folie wie ein Klick ohne Zusatztaste. */
      if (SF.editorViewMode === 'grid') {
        const g = scopeCmd(e, 'grid');
        if (g === 'grid_close') { e.preventDefault(); closeSlideGridView(); return; }
        const dir = { grid_left: 'ArrowLeft', grid_right: 'ArrowRight', grid_up: 'ArrowUp', grid_down: 'ArrowDown' }[g];
        if (dir && !inInput) { e.preventDefault(); gridArrowMove(dir); return; }
      }
      if (inInput) return;
      /* Pinsel-Modus beenden (4.10.0, Vorgabe Esc, Katalog format_painter_end). */
      if (SF.formatPinsel && scopeCmd(e, 'stage') === 'format_painter_end') {
        e.preventDefault();
        formatPinselSetzen(null);
        setSaveStatus('');
        return;
      }
      /* Folienfläche (3.12.20, Urs 27.11.: «Wenn ich in der Folie bin macht ctrl+a die Markierung für alle Elemente»):
         alle Objekte wählen, Vorgabe Ctrl+A (scope 'stage'; im Filmstreifen/Raster wählt Ctrl+A die Folien). */
      if (stagePlayContext() && scopeCmd(e, 'stage') === 'objects_select_all') {
        e.preventDefault();
        const alle = getTopLevelNodes();
        if (alle.length) selectNodes(alle);
        return;
      }
      /* Ebenen per Kürzel (3.12.31, Urs 27.11.: «Gibt es für die Ebenen hoch und runter auch ein ShortCut?»): Vorgaben wie
         Google Slides Ctrl+↑/↓ eine Ebene, Ctrl+Umschalt+↑/↓ ganz nach vorne/hinten; vor dem Pfeil-Verschieben geprüft. */
      /* 3.12.39 (Urs 27.11.: «verschiebt einfach, da geht nix nach hinten und nach vorne»): nicht an stagePlayContext binden — stand
         der Fokus noch in der Seitenleiste, griff das Pfeil-Verschieben darunter. Gleiche Bedingung wie das Verschieben. */
      if (SF.selectedNodes.length && SF.canEdit && SF.editorViewMode !== 'grid' && !slideShortcutContext()) {
        const lc = scopeCmd(e, 'stage');
        const ebene = { stage_layer_up: 'up', stage_layer_down: 'down', stage_layer_front: 'front', stage_layer_back: 'back' }[lc];
        if (ebene) {
          e.preventDefault();
          const liste = SF.selectedNodes.filter((n) => n.getParent() === SF.layer).slice().sort((a, b) => a.zIndex() - b.zIndex());
          /* Nach oben/vorne von oben her, nach unten/hinten von unten her, damit sich die Auswahl nicht gegenseitig überholt. */
          (ebene === 'up' || ebene === 'back' ? liste.reverse() : liste).forEach((n) => nudgeContentLayer(n, ebene));
          if (SF.transformer) SF.transformer.moveToTop();
          refreshCanvas(); scheduleSave(); renderLayersPanel();
          return;
        }
      }
      /* Folienfläche (scope 'stage'): markierte Objekte löschen (Vorgabe Entf, Rücktaste). */
      if (SF.selectedNodes.length && scopeCmd(e, 'stage') === 'delete_objects') {
        e.preventDefault();
        SF.selectedNodes.slice().forEach((node) => {
          removeAnimationBadge(node);
          node.destroy();
        });
        deselect();
        refreshCanvas();
        scheduleSave();
        return;
      }
      /* Folienfläche ohne Markierung (3.12.3, scope 'stage'; 3.12.12 gleiche Vorgaben wie beim Vorführen: Leertaste/Eingabe/→/↓/Bild↓ weiter,
         ←/↑/Bild↑ zurück): Vorgaben spielen die Folie ab (Schritt 0, dann weiter
         über Effekte und Folienübergänge), ←/Bild↑ ab Endzustand einen Schritt zurück. Nicht mit Fokus im Filmstreifen, Menüband oder Panels. */
      if (!SF.selectedNodes.length && !play.el && stagePlayContext()) {
        const sc = scopeCmd(e, 'stage');
        if (sc === 'stage_play_next' || sc === 'stage_play_prev') {
          e.preventDefault();
          openPlayOverlay(sc === 'stage_play_prev' ? 'prev' : 'next');
          return;
        }
      }
      /* Fest (Bühnen-Standard, DESIGN.md Hub § Tastenkürzel 8): Pfeiltasten verschieben markierte Objekte, mit Umschalt um 10 px. */
      if (SF.selectedNodes.length && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
        e.preventDefault();
        const step = e.shiftKey ? 10 : 1;
        SF.selectedNodes.forEach((node) => {
          if (e.key === 'ArrowLeft') node.x(node.x() - step);
          else if (e.key === 'ArrowRight') node.x(node.x() + step);
          else if (e.key === 'ArrowUp') node.y(node.y() - step);
          else if (e.key === 'ArrowDown') node.y(node.y() + step);
          if (!isObjectGroup(node)) updateAnimationBadge(node);
          else node.getChildren().forEach((child) => updateAnimationBadge(child));
        });
        refreshCanvas();
        scheduleSave();
        refreshPropsPanel();
        return;
      }
    });
  }

  // ---------- Undo / Redo ----------
  SF.history = [];
  SF.historyIndex = -1;
  SF.restoringHistory = false;

  function snapshotCurrentSlide() {
    const objects = getTopLevelNodes().map(nodeToObject);
    const background = SF.currentBackground;
    const transitionEl = document.getElementById('transitionSelect');
    const transition = transitionEl ? getTransitionValue() : 'slide';
    const autoAdvanceEl = document.getElementById('autoAdvanceInput');
    const autoAdvance = autoAdvanceEl ? (parseInt(autoAdvanceEl.value, 10) || 0) : 0;
    const notes = getNotesText();
    const slide = SF.slides[SF.currentIndex] || {};
    return {
      background,
      objects,
      transition,
      autoAdvance,
      notes,
      layoutKey: slide.layoutKey ?? null,
      layoutSetSlideId: slide.layoutSetSlideId ?? null,
      label: slide.label ?? null,
      hasLayoutKey: Object.prototype.hasOwnProperty.call(slide, 'layoutKey'),
      hasLayoutSetSlideId: Object.prototype.hasOwnProperty.call(slide, 'layoutSetSlideId'),
      hasLabel: Object.prototype.hasOwnProperty.call(slide, 'label'),
    };
  }

  function updateUndoRedoButtons() {
    setRibbonCommandsDisabled('undo', SF.historyIndex <= 0 && !SF.deckUndo.length);
    setRibbonCommandsDisabled('redo', SF.historyIndex >= SF.history.length - 1 && !SF.deckRedo.length);
  }

  function resetHistoryForCurrentSlide() {
    if (!SF.canEdit) return;
    SF.history = [snapshotCurrentSlide()];
    SF.historyIndex = 0;
    updateUndoRedoButtons();
  }

  function pushHistory() {
    if (SF.restoringHistory || !SF.canEdit) return;
    const snap = snapshotCurrentSlide();
    const json = JSON.stringify(snap);
    if (SF.historyIndex >= 0 && JSON.stringify(SF.history[SF.historyIndex]) === json) return;
    SF.history = SF.history.slice(0, SF.historyIndex + 1);
    SF.history.push(snap);
    if (SF.history.length > 60) SF.history.shift();
    SF.historyIndex = SF.history.length - 1;
    /* Neue Änderung: was bei den Folien-Aktionen zum Wiederholen bereitlag, gilt nicht mehr. */
    SF.deckRedo = [];
    updateUndoRedoButtons();
  }

  function restoreHistorySnapshot(snap) {
    SF.restoringHistory = true;
    const slide = SF.slides[SF.currentIndex];
    slide.background = snap.background;
    slide.objects = JSON.parse(JSON.stringify(snap.objects));
    slide.transition = snap.transition;
    slide.autoAdvance = snap.autoAdvance;
    slide.notes = snap.notes;
    if (snap.hasLayoutKey) {
      if (snap.layoutKey) slide.layoutKey = snap.layoutKey;
      else delete slide.layoutKey;
    }
    if (snap.hasLayoutSetSlideId) {
      if (snap.layoutSetSlideId) slide.layoutSetSlideId = snap.layoutSetSlideId;
      else delete slide.layoutSetSlideId;
    }
    if (snap.hasLabel) {
      if (snap.label) slide.label = snap.label;
      else delete slide.label;
    }
    loadSlideIntoStage(SF.currentIndex, true);
    SF.restoringHistory = false;
    updateUndoRedoButtons();
    if (snap.hasLayoutKey || snap.hasLayoutSetSlideId || snap.hasLabel) renderSlideFilmstrip();
    scheduleSave();
  }

  /* Ein Verlauf für beides: Jede Folien-Aktion setzt den Folien-Inhaltsverlauf zurück
     (deckCommit), darum liegen Inhaltsschritte immer nach der letzten Folien-Aktion.
     Rückgängig nimmt zuerst die Inhaltsschritte, dann die Folien-Aktionen. */
  function undo() {
    if (!SF.canEdit) return;
    if (SF.historyIndex > 0) {
      SF.historyIndex--;
      restoreHistorySnapshot(SF.history[SF.historyIndex]);
      return;
    }
    /* Läuft ein Folien-Schritt noch, ist sein Eintrag noch nicht im Verlauf: trotzdem einreihen. */
    if (SF.deckUndo.length || SF.deckBusy) deckStep(-1);
  }

  function redo() {
    if (!SF.canEdit) return;
    if (SF.historyIndex < SF.history.length - 1) {
      SF.historyIndex++;
      restoreHistorySnapshot(SF.history[SF.historyIndex]);
      return;
    }
    if (SF.deckRedo.length || SF.deckBusy) deckStep(1);
  }

  // ---------- Verlauf der Folien-Aktionen (3.7.0) ----------
  /* Einfügen, Löschen, Ausschneiden, Duplizieren, Neue Folie, Verschieben und
     Präsentation einfügen legen vor und nach dem Schritt die Folienliste ab.
     Rückgängig stellt Reihenfolge und Bestand über `restore_slides` wieder her;
     Folien, die es noch gibt, behalten ihren heutigen Inhalt, damit spätere
     Bearbeitungen nicht verloren gehen. Medien in assets/ bleiben liegen. */
  const DECK_HISTORY_MAX = 30;

  function cloneSlides(list) {
    return JSON.parse(JSON.stringify(list || []));
  }

  function currentSlideId() {
    return SF.slides[SF.currentIndex] ? SF.slides[SF.currentIndex].id : null;
  }

  /** Vor einer Folien-Aktion: anstehende Änderung speichern, Stand merken. null = nicht aufzeichnen. */
  async function deckBegin() {
    if (!SF.canEdit) return null;
    if (SF.saveTimer) {
      clearTimeout(SF.saveTimer);
      SF.saveTimer = null;
      await saveCurrentSlide(true);
    }
    return { slides: cloneSlides(SF.slides), current: currentSlideId() };
  }

  /** Nach einer gelungenen Folien-Aktion: Schritt in den Verlauf legen. */
  function deckCommit(before) {
    if (!before) return;
    const afterIds = SF.slides.map((s) => s.id).join(',');
    if (afterIds === before.slides.map((s) => s.id).join(',')) return;
    SF.deckUndo.push({
      before: before.slides,
      beforeCurrent: before.current,
      after: cloneSlides(SF.slides),
      afterCurrent: currentSlideId(),
    });
    if (SF.deckUndo.length > DECK_HISTORY_MAX) SF.deckUndo.shift();
    SF.deckRedo = [];
    resetHistoryForCurrentSlide();
  }

  /** Änderung am Inhalt/den Einstellungen mehrerer Folien (ohne Änderung von Bestand oder Reihenfolge) als einen Schritt in den Verlauf legen.
      ids = betroffene Folien; fn führt die Änderung aus. */
  async function deckInhalt(ids, fn) {
    const vorher = await deckBegin();
    const r = await fn();
    /* Nur wenn sich an den betroffenen Folien etwas geändert hat (Abbruch oder Fehler legen keinen leeren Schritt ab). */
    const wurzel = (liste) => JSON.stringify((liste || []).filter((x) => x && ids.indexOf(x.id) !== -1));
    if (vorher && ids.length && wurzel(vorher.slides) !== wurzel(SF.slides)) {
      SF.deckUndo.push({ before: vorher.slides, beforeCurrent: vorher.current, after: cloneSlides(SF.slides), afterCurrent: currentSlideId(), inhalt: ids });
      if (SF.deckUndo.length > DECK_HISTORY_MAX) SF.deckUndo.shift();
      SF.deckRedo = [];
      resetHistoryForCurrentSlide();
    }
    return r;
  }

  /** Folienliste neu zeichnen nach einer Folien-Aktion; Auswahl = aktuelle Folie. */
  async function afterDeckChange(currentId) {
    let idx = currentId ? SF.slides.findIndex((s) => s.id === currentId) : -1;
    if (idx < 0) idx = Math.min(SF.currentIndex, SF.slides.length - 1);
    if (idx < 0) idx = 0;
    gridSelectedIndices.clear();
    gridSelectedIndices.add(idx);
    gridLastClickedIndex = idx;
    loadSlideIntoStage(idx);
    await renderSlideFilmstrip();
    if (SF.editorViewMode === 'grid') renderSlideGrid();
    mitlaufMelden(true);
  }

  /** dir -1 = Rückgängig, +1 = Wiederholen. Reiht sich hinter laufende Folien-Schritte ein,
      jeder Tastendruck ein Schritt; der Eintrag wird erst beim Ausführen gelesen. */
  function deckStep(dir) {
    return deckUi(null, () => deckStepNow(dir));
  }

  async function deckStepNow(dir) {
    const from = dir < 0 ? SF.deckUndo : SF.deckRedo;
    const to = dir < 0 ? SF.deckRedo : SF.deckUndo;
    const entry = from[from.length - 1];
    if (!entry) return;
    try {
      setSaveStatus('Speichere…');
      if (SF.saveTimer) {
        clearTimeout(SF.saveTimer);
        SF.saveTimer = null;
        await saveCurrentSlide(true);
      }
      const now = cloneSlides(SF.slides);
      const nowById = new Map(now.map((s) => [s.id, s]));
      const target = dir < 0 ? entry.before : entry.after;
      /* Hintergrund auf mehrere Folien (nurHg): nur der Hintergrund dieser Folien kommt aus dem Verlauf, der übrige Inhalt bleibt. */
      const list = target.map((s) => {
        const jetzt = nowById.get(s.id);
        if (entry.nurHg && jetzt && entry.nurHg.indexOf(s.id) !== -1) return Object.assign({}, jetzt, { background: s.background });
        /* Inhalt (entry.inhalt): Übergang, Überspringen, Name, Vorlage — diese Folien kommen ganz aus dem Verlauf, der Rest behält den heutigen Stand. */
        if (entry.inhalt && jetzt && entry.inhalt.indexOf(s.id) !== -1) return s;
        return jetzt || s;
      });
      const res = await api('restore_slides', { slides: list });
      /* Der heutige Stand wird zum Gegenstück, damit Wiederholen auch spätere
         Bearbeitungen zurückbringt. */
      if (dir < 0) entry.after = now;
      else entry.before = now;
      from.pop();
      to.push(entry);
      SF.slides = res.slides;
      await afterDeckChange(dir < 0 ? entry.beforeCurrent : entry.afterCurrent);
      setSaveStatus('Gespeichert');
    } catch (e) {
      setSaveStatus('Fehler', true);
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
    updateUndoRedoButtons();
  }

  // ---------- Saving ----------
  function scheduleSave() {
    setSaveStatus('Ungespeicherte Änderungen…');
    clearTimeout(SF.saveTimer);
    SF.saveTimer = setTimeout(() => saveCurrentSlide(false), 700);
  }
  /* Speichern in FileForge (sf-ff.js): zuerst die laufende Folienänderung zum Server bringen. */
  window.SFEditor = {
    flush: async function () {
      if (SF.saveTimer) {
        clearTimeout(SF.saveTimer);
        SF.saveTimer = null;
        await saveCurrentSlide(true);
      }
      /* Läuft gerade ein Speichern, auch darauf warten (Abspielen lädt sonst den alten Stand, 3.11.0). */
      if (SF.saveRun) await SF.saveRun;
    },
    /* Dialog «Auf Gerät (Mitlaufen)», Schalter «Animationen beim Folienwechsel abspielen» (3.11.0, sf-ff.js). */
    mitAnim: function () { return !!SF.mitAnim; },
    setMitAnim: function (on) {
      SF.mitAnim = !!on;
      persistEditorUi({});
      mitlaufMelden(false);
    },
  };

  async function saveCurrentSlide(immediate) {
    clearTimeout(SF.saveTimer);
    if (!SF.canEdit) return;
    pushHistory();
    const objects = getTopLevelNodes().map(nodeToObject);
    const background = SF.currentBackground;
    const slideMeta = SF.slides[SF.currentIndex] || {};
    const savedIndex = SF.currentIndex;   // 4.47.1: Ziel der Rückschreibung merken; während des Speicherns kann die Folie gewechselt werden
    /* Raster: Ribbon-Werte sind Entwurf für Mehrfach-Anwenden — nicht still auf die aktuelle Folie speichern. */
    const transition = SF.editorViewMode === 'grid'
      ? (slideMeta.transition || 'slide')
      : (document.getElementById('transitionSelect') ? getTransitionValue() : 'slide');
    const autoAdvance = SF.editorViewMode === 'grid'
      ? (Math.max(0, parseInt(slideMeta.autoAdvance, 10) || 0))
      : ribbonAutoAdvanceValue();
    const notes = getNotesText();
    const layoutKey = SF.layoutSetMode || Object.prototype.hasOwnProperty.call(slideMeta, 'layoutKey')
      ? (slideMeta.layoutKey || '')
      : null;
    const label = Object.prototype.hasOwnProperty.call(slideMeta, 'label')
      ? (slideMeta.label || '')
      : null;
    const layoutSetSlideId = Object.prototype.hasOwnProperty.call(slideMeta, 'layoutSetSlideId')
      ? (slideMeta.layoutSetSlideId || '')
      : null;

    setSaveStatus('Speichere…');
    try {
      /* Id ist massgeblich; index bleibt nur als Rückfall für alte Stände. */
      const payload = { index: SF.currentIndex, slide_id: (slideMeta && slideMeta.id) || '', background, objects, transition, autoAdvance, notes };
      if (layoutKey !== null) payload.layoutKey = layoutKey;
      if (label !== null) payload.label = label;
      if (layoutSetSlideId !== null) payload.layoutSetSlideId = layoutSetSlideId;
      const run = api('save_slide', payload);
      SF.saveRun = run.then(() => {}, () => {});
      await run;
      /* 4.47.1: in die Folie zurückschreiben, die gespeichert wurde (nach Id), nicht in die gerade offene. Sonst bekam die Folie, auf die man
         während des Speicherns wechselte, den Inhalt der vorigen (Urs 17.12.: «auf die leere Folie geklickt, plötzlich Inhalt drin»). */
      const ziel = slideMeta.id ? SF.slides.find((x) => x && x.id === slideMeta.id) : SF.slides[savedIndex];
      if (ziel) {
        ziel.background = background;
        ziel.objects = objects;
        ziel.transition = transition;
        ziel.autoAdvance = autoAdvance;
        ziel.notes = notes;
      }
      setSaveStatus('Gespeichert');
      updateCurrentTabSwatch();
      refreshCurrentFilmstripThumb();
      if (!SF.skipPreviewReload) mitlaufMelden(true);
    } catch (e) {
      setSaveStatus('Fehler beim Speichern', true);
      console.error(e);
    }
  }

  document.addEventListener('sf:ribbon-rendered', () => {
    if (!SF.canEdit) return;
    initRibbonEditorHooks();
    initRibbonTemplateGalleryObserver();
    requestAnimationFrame(() => renderRibbonTemplateGallery(true));
    updateGridSelectionUi();
    syncApplyTransitionSelectedVisibility();
    syncMasterSlidePresentCommands();
  });

  if (SF.canEdit) {
    initRibbonCommandDelegation();
    initExportModal();
    initFindReplace();
    initNotesOutline();
  }

  document.addEventListener('DOMContentLoaded', init);

  /* ---- Folien-Zwischenablage ------------------------------------------------
     Ganze Folien in eine andere Präsentation übernehmen. Die Ablage liegt
     benutzerbezogen auf dem Server, damit sie den Wechsel der Präsentation und
     des Geräts übersteht. Bilder werden erst beim Einfügen in die Zielpräsentation
     kopiert — siehe SlideClipboard::fetchFor(). */
  let clipEntries = [];

  async function clipUserApi(action, payload) {
    const res = await fetch('user_api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SF.csrfToken },
      body: JSON.stringify(payload || {})
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.ok === false) throw new Error(data.error || 'Fehler');
    return data;
  }

  function renderClipList() {
    const box = document.getElementById('slideClipList');
    if (!box) return;
    if (!clipEntries.length) {
      box.innerHTML = '<p class="slide-clip-empty">' + escapeHtml(I.clipEmpty || '') + '</p>';
      return;
    }
    box.innerHTML = clipEntries.map((e) => {
      const w = e.width || 1920;
      const h = e.height || 1080;
      /* Miniatur wie in der Import-Vorschau: das gerenderte Folien-HTML in einem
         foreignObject, damit es auf die Kachelgrösse skaliert. */
      const thumb = e.thumb
        ? '<span class="slide-clip-thumb">'
          + '<svg viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="xMidYMid slice" width="100%" height="100%">'
          + '<foreignObject width="' + w + '" height="' + h + '">'
          + '<div xmlns="http://www.w3.org/1999/xhtml" style="width:100%;height:100%;">' + e.thumb + '</div>'
          + '</foreignObject></svg></span>'
        : '';
      return '<label class="slide-clip-item">'
        + '<input type="checkbox" value="' + escapeHtml(e.id) + '" checked>'
        + thumb
        + '<span class="slide-clip-text">'
        + '<span class="slide-clip-title">' + escapeHtml(e.title || '') + '</span>'
        + '<span class="slide-clip-source">' + escapeHtml(I.clipFrom || '') + ' ' + escapeHtml(e.source_title || '') + '</span>'
        + '</span></label>';
    }).join('');
  }

  function clipCheckedIds() {
    const box = document.getElementById('slideClipList');
    if (!box) return [];
    return [...box.querySelectorAll('input[type=checkbox]:checked')].map((c) => c.value);
  }

  /* Liste nachladen — beim ersten Öffnen des Reiters und nach jedem Kopieren. */
  async function refreshClipboard() {
    try {
      const data = await clipUserApi('clip_list', {});
      clipEntries = data.clipboard || [];
      renderClipList();
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  async function copySelectedToClipboard() {
    /* Im Raster zählt die Mehrfachauswahl, sonst die Folie, an der gerade
       gearbeitet wird — so heisst „zum Clipboard hinzufügen" in beiden Ansichten
       dasselbe. */
    const indices = shortcutSlideIndices();
    if (!indices.length) {
      if (window.CfStatus) CfStatus.show('info', I.clipSelectNone || '');
      return;
    }
    try {
      const data = await api('clip_copy_slides', { indices });
      clipEntries = data.clipboard || [];
      renderClipList();
      if (window.CfStatus) {
        CfStatus.show('ok', (I.clipCopied || '{n}').replace('{n}', String(data.copied || indices.length)));
      }
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }


  /* ---- Suchen und Ersetzen -------------------------------------------------
     Gesucht wird auf dem Server über alle Folien, nicht nur über die geladene:
     der Editor hält immer nur die aktuelle Folie als Konva-Bühne. Das Ergebnis
     ist eine Liste von Folien; ein Klick darauf springt hin. */

  let findLastMatches = [];

  function findReplaceModal() {
    return document.getElementById('findReplaceModal');
  }

  function openFindReplace() {
    const modal = findReplaceModal();
    if (!modal) return;
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    const input = document.getElementById('findSearchInput');
    if (input) { input.focus(); input.select(); }
  }

  function closeFindReplace() {
    const modal = findReplaceModal();
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function findReplaceParams() {
    return {
      search: (document.getElementById('findSearchInput')?.value || ''),
      case_sensitive: !!document.getElementById('findCaseSensitive')?.checked,
      include_notes: !!document.getElementById('findIncludeNotes')?.checked,
    };
  }

  function renderFindResults(matches) {
    findLastMatches = matches || [];
    const box = document.getElementById('findReplaceResults');
    const status = document.getElementById('findReplaceStatus');
    if (!box) return;
    box.innerHTML = '';
    if (findLastMatches.length === 0) {
      if (status) status.textContent = I.findNoMatches || '';
      return;
    }
    if (status) {
      status.textContent = (I.findMatches || '{n}').replace('{n}', String(findLastMatches.length));
    }
    findLastMatches.forEach((m) => {
      const row = document.createElement('button');
      row.type = 'button';
      row.className = 'find-replace-hit';
      row.title = I.findGoto || '';
      row.innerHTML = '<span class="find-replace-hit-no">' + (m.index + 1) + '</span>'
        + '<span class="find-replace-hit-text"><span class="find-replace-hit-label"></span>'
        + '<span class="find-replace-hit-excerpt"></span></span>'
        + '<span class="find-replace-hit-count">' + (I.findHits || '{n}').replace('{n}', String(m.count)) + '</span>';
      row.querySelector('.find-replace-hit-label').textContent = m.label || '';
      row.querySelector('.find-replace-hit-excerpt').textContent = m.excerpt || '';
      row.addEventListener('click', async () => {
        await switchToSlide(m.index);
      });
      box.appendChild(row);
    });
  }

  function runFind() {
    return deckUi(null, () => runFindNow());
  }

  async function runFindNow() {
    const p = findReplaceParams();
    const status = document.getElementById('findReplaceStatus');
    if (p.search === '') {
      if (status) status.textContent = '';
      renderFindResults([]);
      return;
    }
    try {
      const data = await api('find_replace', p);
      renderFindResults(data.matches || []);
    } catch (e) {
      if (status) status.textContent = e.message;
    }
  }

  async function runReplace() {
    const p = findReplaceParams();
    if (p.search === '') return;
    const ok = await SFDialog.confirm(I.findConfirmReplace || '', { danger: true });
    if (!ok) return;
    p.replace = document.getElementById('findReplaceInput')?.value || '';
    await deckUi('find_replace', () => runReplaceNow(p));
  }

  async function runReplaceNow(p) {
    const status = document.getElementById('findReplaceStatus');
    try {
      const data = await api('find_replace', p);
      if (data.slides) {
        SF.slides = data.slides;
        loadSlideIntoStage(Math.min(SF.currentIndex, SF.slides.length - 1));
        await renderSlideFilmstrip();
        if (SF.editorViewMode === 'grid') renderSlideGrid();
        mitlaufMelden(true);
      }
      renderFindResults([]);
      const text = (I.findReplaced || '{n}').replace('{n}', String(data.replaced || 0));
      if (status) status.textContent = text;
      if (window.CfStatus) CfStatus.show('ok', text);
    } catch (e) {
      if (status) status.textContent = e.message;
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  /* Stellt die Gliederung am Anfang der Notizen zwischen den beiden Schreibweisen um —
     für Präsentationen, die vor dieser Wahlmöglichkeit importiert wurden, und um es sich
     nachträglich anders zu überlegen. Beide Richtungen, darum ein Dialog statt zweier
     Knöpfe im Menüband. */

  function notesOutlineModal() {
    return document.getElementById('notesOutlineModal');
  }

  function openNotesOutline() {
    const modal = notesOutlineModal();
    if (!modal) return;
    const status = document.getElementById('notesOutlineStatus');
    if (status) status.textContent = '';
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
  }

  function closeNotesOutline() {
    const modal = notesOutlineModal();
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function applyNotesOutlineStyle(style) {
    return deckUi('notes_outline_style', () => applyNotesOutlineStyleNow(style));
  }

  async function applyNotesOutlineStyleNow(style) {
    const status = document.getElementById('notesOutlineStatus');
    setSaveStatus('Stelle Notizen um…');
    try {
      const data = await api('notes_outline_style', { style });
      SF.slides = data.slides;
      loadSlideIntoStage(Math.min(SF.currentIndex, SF.slides.length - 1), true);
      await renderSlideFilmstrip();
      if (SF.editorViewMode === 'grid') renderSlideGrid();
      mitlaufMelden(true);
      setSaveStatus('Gespeichert');
      const text = (I.notesOutlineDone || '{n}').replace('{n}', String(data.changed || 0));
      if (status) status.textContent = text;
      if (window.CfStatus) CfStatus.show('ok', text);
    } catch (e) {
      setSaveStatus('Fehler beim Umstellen', true);
      if (status) status.textContent = e.message;
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  function initNotesOutline() {
    document.getElementById('notesOutlineClose')?.addEventListener('click', closeNotesOutline);
    document.getElementById('notesOutlineDone')?.addEventListener('click', closeNotesOutline);
    notesOutlineModal()?.addEventListener('click', (e) => {
      if (e.target === notesOutlineModal()) closeNotesOutline();
    });
    notesOutlineModal()?.querySelectorAll('[data-outline-style]').forEach((btn) => {
      btn.addEventListener('click', () => applyNotesOutlineStyle(btn.dataset.outlineStyle));
    });
    document.getElementById('notesToPathBtn')?.addEventListener('click', openNotesOutline);
  }

  function initFindReplace() {
    document.getElementById('findReplaceClose')?.addEventListener('click', closeFindReplace);
    document.getElementById('findReplaceDone')?.addEventListener('click', closeFindReplace);
    document.getElementById('findDoSearchBtn')?.addEventListener('click', runFind);
    document.getElementById('findDoReplaceBtn')?.addEventListener('click', runReplace);
    findReplaceModal()?.addEventListener('click', (e) => {
      if (e.target === findReplaceModal()) closeFindReplace();
    });
    document.getElementById('findSearchInput')?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); runFind(); }
    });
    document.getElementById('findReplaceBtn')?.addEventListener('click', openFindReplace);
  }


  /* ---- Tastenkürzel im Filmstreifen ---------------------------------------
     Dieselben Tasten wie auf der Folienfläche, aber auf ganze Folien bezogen:
     Strg+C/X/V/D. Massgeblich ist, wo die Eingabemarke steht — liegt sie im
     Filmstreifen (oder ist die Rasteransicht offen), gelten die Folien, sonst
     weiterhin das angewählte Objekt. Darum haben die Einträge `tabindex`. */

  /* Pfeiltasten in der Rasteransicht (3.11.0): Zeilenlänge aus der Lage der Karten (gleiche Oberkante = eine Zeile). */
  /* Auswahl mit Umschalt+Pfeil erweitern (3.12.27, Urs 27.11.): von der zuletzt angeklickten Folie (Anker) bis zum
     wandernden Ende, im Filmstreifen ±1, im Raster ←/→ ±1 und ↑/↓ je eine Zeile. Die offene Folie bleibt. */
  function gridPerRow() {
    const cards = [...document.querySelectorAll('#slideGrid .editor-slide-grid-item')];
    if (!cards.length) return 1;
    const top0 = cards[0].offsetTop;
    const n = cards.findIndex((c) => c.offsetTop !== top0);
    return n < 1 ? cards.length : n;
  }
  function extendSlideSelection(e, richtung) {
    const last = SF.slides.length - 1;
    if (last < 0) return;
    const anker = gridLastClickedIndex !== null ? gridLastClickedIndex : SF.currentIndex;
    if (SF.selEnd === undefined || SF.selEnd === null || !gridSelectedIndices.has(SF.selEnd)) SF.selEnd = anker;
    const zeile = SF.editorViewMode === 'grid' && (e.key === 'ArrowUp' || e.key === 'ArrowDown') ? gridPerRow() : 1;
    SF.selEnd = Math.max(0, Math.min(last, SF.selEnd + richtung * zeile));
    gridSelectedIndices.clear();
    for (let i = Math.min(anker, SF.selEnd); i <= Math.max(anker, SF.selEnd); i++) gridSelectedIndices.add(i);
    if (SF.editorViewMode === 'grid') {
      document.querySelectorAll('.editor-slide-grid-item').forEach((el) => {
        el.classList.toggle('selected', gridSelectedIndices.has(parseInt(el.dataset.index, 10)));
      });
      updateGridSelectionUi();
      const card = document.querySelector('#slideGrid .editor-slide-grid-item[data-index="' + SF.selEnd + '"]');
      if (card) { card.focus({ preventScroll: true }); card.scrollIntoView({ block: 'nearest' }); }
    } else {
      updateFilmstripSelection();
      const items = document.querySelectorAll('#slideFilmstrip .editor-filmstrip-item');
      const item = [...items].find((it) => SF.slides.findIndex((s) => s.id === it.dataset.id) === SF.selEnd);
      if (item) item.scrollIntoView({ block: 'nearest' });
    }
  }

  function gridArrowMove(key) {
    const cards = [...document.querySelectorAll('#slideGrid .editor-slide-grid-item')];
    if (!cards.length) return;
    const ae = document.activeElement && document.activeElement.closest && document.activeElement.closest('.editor-slide-grid-item');
    let from = ae ? parseInt(ae.dataset.index, 10) : (gridLastClickedIndex !== null ? gridLastClickedIndex : SF.currentIndex);
    if (!Number.isFinite(from)) from = 0;
    const top0 = cards[0].offsetTop;
    let perRow = cards.findIndex((c) => c.offsetTop !== top0);
    if (perRow < 1) perRow = cards.length;
    let to = from;
    if (key === 'ArrowLeft') to -= 1;
    else if (key === 'ArrowRight') to += 1;
    else if (key === 'ArrowUp') to -= perRow;
    else to += perRow;
    to = Math.max(0, Math.min(cards.length - 1, to));
    gridSelectedIndices.clear();
    gridSelectedIndices.add(to);
    gridLastClickedIndex = to;
    syncRibbonTransitionFieldsFromSlide(to);
    cards.forEach((el) => {
      el.classList.toggle('selected', parseInt(el.dataset.index, 10) === to);
    });
    updateGridSelectionUi();
    cards[to].focus({ preventScroll: true });
    cards[to].scrollIntoView({ block: 'nearest' });
  }

  /* Fokus auf der Folienfläche (oder nirgends), Folienansicht, kein Masterfolien-Bearbeiten, kein offener Dialog. */
  function stagePlayContext() {
    if (!SF.canEdit || SF.editorViewMode === 'grid' || SF.masterSlideEditing) return false;
    const ae = document.activeElement;
    if (ae && ae.isContentEditable) return false;
    const noFocus = !ae || ae === document.body || ae === document.documentElement;
    if (noFocus ? SF.keyArea !== 'stage' : !(ae.closest && ae.closest('#canvasArea'))) return false;
    if (document.querySelector('[aria-modal="true"]:not([hidden])')) return false;
    return !!SF.slides[SF.currentIndex];
  }

  function slideShortcutContext() {
    if (SF.editorViewMode === 'grid') return true;
    const ae = document.activeElement;
    if (ae && ae.closest && ae.closest('#slideFilmstrip')) return true;
    /* Fokus verloren (body), zuletzt im Filmstreifen geklickt: Folien-Kürzel wirken dort (3.12.3). */
    if (SF.keyArea !== 'film') return false;
    if (!ae || ae === document.body || ae === document.documentElement) return true;
    /* 4.20.9: Fokus ausserhalb, den der Code gesetzt hat (Seitenleiste neu gezeichnet): der zuletzt angeklickte Filmstreifen
       gilt, ausser das Element hat eigene Pfeil-Bedeutung (Feld, Regler, Zeitleiste, Reiter, Optionsgruppe, Bühne, Dialog). */
    return !fokusMitEigenenPfeilen(ae);
  }

  function fokusMitEigenenPfeilen(el) {
    if (!el || !el.closest) return false;
    if (el.isContentEditable || (window.HubShortcuts && window.HubShortcuts.isEditable(el))) return true;
    if (['INPUT', 'SELECT', 'TEXTAREA', 'VIDEO', 'AUDIO', 'IFRAME'].includes(el.tagName)) return true;
    return !!el.closest('#canvasArea, [role="slider"], [role="tab"], [role="tablist"], [role="radio"], [role="radiogroup"], '
      + '[role="option"], [role="listbox"], [role="menu"], [role="menuitem"], [role="grid"], [role="tree"], [role="application"], '
      + '[role="group"][tabindex], [aria-modal="true"], [data-hub-float]');
  }

  /** Folien, auf die sich ein Folien-Tastenkürzel bezieht. */
  /* Einfügen (Folie, Zwischenablage, Präsentation) nach der gewählten Folie, bei mehreren nach der letzten — im Raster
     wie im Filmstreifen (3.12.22, Urs 27.11.). */
  function einfuegeNach() {
    const ziel = shortcutSlideIndices();
    return ziel.length ? ziel[ziel.length - 1] : SF.currentIndex;
  }

  function shortcutSlideIndices() {
    /* Raster und Folienleiste teilen dieselbe Auswahl (3.7.0). */
    let indices = [...gridSelectedIndices].filter((i) => i >= 0 && i < SF.slides.length);
    if (!indices.length) indices = [SF.currentIndex];
    return indices.sort((a, b) => a - b);
  }

  function cutSlidesToClipboard() {
    return deckUi('cut_slides', () => cutSlidesToClipboardNow());
  }

  async function cutSlidesToClipboardNow() {
    const indices = shortcutSlideIndices();
    if (!indices.length) return;
    if (indices.length >= SF.slides.length) {
      await SFDialog.alert('Die letzte verbleibende Folie kann nicht ausgeschnitten werden.');
      return;
    }
    const before = await deckBegin();
    const currentId = currentSlideId();
    const removedIds = new Set(indices.map((i) => SF.slides[i].id));
    try {
      setSaveStatus('Speichere…');
      /* Erst in die Ablage, dann löschen — scheitert das Kopieren, bleibt alles
         stehen. Gelöscht wird von hinten nach vorn, sonst verschieben sich die
         Nummern der noch zu löschenden Folien. */
      const data = await api('clip_copy_slides', { indices });
      clipEntries = data.clipboard || [];
      let slides = null;
      for (const i of [...indices].reverse()) {
        const res = await api('delete_slide', { index: i });
        slides = res.slides;
      }
      if (slides) SF.slides = slides;
      if (SF.currentIndex >= SF.slides.length) SF.currentIndex = SF.slides.length - 1;
      await afterDeckChange(removedIds.has(currentId) ? null : currentId);
      deckCommit(before);
      renderClipList();
      setSaveStatus('Gespeichert');
      if (window.CfStatus) {
        CfStatus.show('ok', (I.clipCut || '{n}').replace('{n}', String(indices.length)));
      }
    } catch (e) {
      setSaveStatus('Fehler beim Ausschneiden', true);
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  /** Strg+V: die angehakten Einträge, sonst der zuletzt kopierte. */
  /** Ribbon «Präsentation einfügen»: .pptx/.odp/.xlsx/.chs/.zip/.html/.cfs ab der gewählten Folie einfügen.
      Datei im FileForge-Dialog des Hubs wählen (Urs 27.11.: «FF Piker verwenden»; Hochladen vom Rechner bietet der Dialog),
      api.php holt sie als die Person über AppCall. */
  const INSERT_PRES_ACCEPT = ['pptx', 'odp', 'xlsx', 'chs', 'zip', 'html', 'htm', 'cfs'];
  async function insertPresentationFile() {
    if (!SF.canEdit) return;
    if (!window.SfFf || !window.SfFf.pickMedia) {
      if (window.CfStatus) CfStatus.show('error', 'Der Dateidialog von FileForge ist nicht erreichbar.');
      return;
    }
    const src = await window.SfFf.pickMedia(INSERT_PRES_ACCEPT, I.insertPresTitle || 'Präsentation einfügen');
    if (!src) return;
    await deckUi('insert_presentation_file', () => insertPresentationFileNow(src));
  }

  async function insertPresentationFileNow(src) {
    const before = await deckBegin();
    try {
      if (window.CfStatus) CfStatus.show('info', I.insertPresBusy || '…');
      const data = await api('insert_presentation_file', { ref: src.ref, after_index: einfuegeNach() });
      SF.slides = data.slides;
      await afterDeckChange(currentSlideId());
      deckCommit(before);
      if (window.CfStatus) CfStatus.show('ok', (I.insertPresDone || '{n}').replace('{n}', String(data.inserted || 0)));
      (data.warnings || []).forEach((w) => { if (window.CfStatus) CfStatus.show('info', w); });
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  function pasteSlidesShortcut() {
    return deckUi('clip_paste_slides', () => pasteSlidesShortcutNow());
  }

  async function pasteSlidesShortcutNow() {
    let ids = clipCheckedIds();
    if (!ids.length && clipEntries.length) {
      ids = [clipEntries[0].id];
    }
    if (!ids.length) {
      if (window.CfStatus) CfStatus.show('info', I.clipEmpty || '');
      return;
    }
    try {
      const before = await deckBegin();
      const data = await api('clip_paste_slides', { clip_ids: ids, after_index: einfuegeNach() });
      SF.slides = data.slides;
      await afterDeckChange(currentSlideId());
      deckCommit(before);
      if (window.CfStatus) {
        CfStatus.show('ok', (I.clipPasted || '{n}').replace('{n}', String(ids.length)));
      }
      (data.warnings || []).forEach((w) => { if (window.CfStatus) CfStatus.show('info', w); });
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  async function duplicateSlidesShortcut() {
    await duplicateSlides(shortcutSlideIndices());
  }

  function pasteFromClipboard() {
    return deckUi('clip_paste_slides', () => pasteFromClipboardNow());
  }

  async function pasteFromClipboardNow() {
    const ids = clipCheckedIds();
    if (!ids.length) {
      if (window.CfStatus) CfStatus.show('info', I.clipSelectNone || '');
      return;
    }
    try {
      const before = await deckBegin();
      const data = await api('clip_paste_slides', { clip_ids: ids, after_index: einfuegeNach() });
      SF.slides = data.slides;
      await afterDeckChange(currentSlideId());
      deckCommit(before);
      if (window.CfStatus) {
        CfStatus.show('ok', (I.clipPasted || '{n}').replace('{n}', String(ids.length)));
      }
      (data.warnings || []).forEach((w) => { if (window.CfStatus) CfStatus.show('info', w); });
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  }

  document.getElementById('slideClipCopyBtn')?.addEventListener('click', copySelectedToClipboard);
  document.getElementById('slideClipPasteBtn')?.addEventListener('click', pasteFromClipboard);
  document.getElementById('slideClipClearBtn')?.addEventListener('click', async () => {
    try {
      await clipUserApi('clip_clear', { csrf_token: SF.csrfToken });
      clipEntries = [];
      renderClipList();
    } catch (e) {
      if (window.CfStatus) CfStatus.show('error', e.message);
    }
  });

  /* 4.55.0: Reiter «SignForge» (Anzeige-Regeln: Termine, Gruppen); erscheint nur, wenn SignForge im Hub antwortet. */
  if (window.SfSignForge) {
    window.SfSignForge.init({
      SF: SF,
      api: apiSend,
      kalenderListe: () => apiSend('datenfeld_kalender', {}),
      setSideTab: setSideTab,
      merkeSub: (name) => { SF.sgSubtab = name; persistEditorUi({ sgSubtab: name }); },
      gridNeu: () => { if (SF.editorViewMode === 'grid') { renderSlideGrid(); updateGridSelectionUi(); } renderSlideFilmstrip(); },
      auswahl: () => slideIdsAt(gridSelectedIndices.size > 0 ? [...gridSelectedIndices].sort((x, y) => x - y) : [SF.currentIndex]),
    });
  }

})();

