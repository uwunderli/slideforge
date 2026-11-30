/**
 * SfKalender — Kalender-Objekt im Editor (4.13): Modell normalisieren, Vorgaben, Eigenschaften (Reiter Format › Quelle | Darstellung | Format).
 *
 * normalize() ist GLEICH aufgebaut wie KalenderRenderer::normalize (src/KalenderRenderer.php) — wer hier ändert, ändert dort mit.
 * Gezeichnet wird nur auf dem Server (SVG, api.php kalender_daten); der Editor zeigt das Bild. Daten holt nie der Browser.
 * Texte deutsch mit Rückfall; alle Werte aus Nutzer/API gehen durch esc().
 *
 *   SfKalender.normalize(obj)            → {quelle, darstellung, spalten, zeitraum, maxEintraege, filter, kalFormat, takt}
 *   SfKalender.create(markenfarben)      → Vorgabe für ein neues Objekt
 *   SfKalender.panel(host, k, ctx)       → Eigenschaften zeichnen und verdrahten
 *   SfKalender.status(host, status)      → nur die Statuszeile («Stand HH:MM», Fehler) erneuern
 */
(function () {
  'use strict';

  var FELDER = ['datum', 'zeit', 'ende', 'titel', 'ort', 'beschreibung', 'kategorie', 'kalender'];
  var DARSTELLUNGEN = ['tabelle', 'liste', 'monat'];
  var ZEITRAEUME = ['heute', 'woche', 'tage', 'monat', 'naechster_monat'];
  var DATUM_FORMATE = ['TTT, TT.MM.', 'TT.MM.JJJJ', 'TT.MM.', 'TT.MM.JJ', 'TTTT, TT. MMMM'];
  var ZEIT_FORMATE = ['HH:MM', 'HH:MM–HH:MM'];
  var TITEL = { datum: 'Datum', zeit: 'Zeit', ende: 'Ende', titel: 'Titel', ort: 'Ort', beschreibung: 'Beschreibung', kategorie: 'Kategorie', kalender: 'Kalender' };
  var FORMAT_STANDARD = {
    datum: 'TTT, TT.MM.', zeit: 'HH:MM',
    schrift: 'Open Sans', groesse: 30, farbe: '#ffffff',
    kopfzeile: true, kopfGroesse: 30, kopfFarbe: '#ffffff', kopfHg: '#3a6c8d', kopfFett: true,
    hg: '#000000', hgDeckkraft: 0,
    abwechselnd: true, abwechselndFarbe: '#ffffff',
    linien: true, linienFarbe: '#ffffff',
    heute: true, heuteFarbe: '#87b42b',
    wochenende: false, wochenendeFarbe: '#3a6c8d',
    rahmenFarbe: '#ffffff', rahmenStaerke: 0, rahmenRundung: 8,
    kategorieFarben: true, leerText: '',
  };
  var DATUM_BEISPIEL = { 'TTT, TT.MM.': 'Mo, 07.12.', 'TT.MM.JJJJ': '07.12.2026', 'TT.MM.': '07.12.', 'TT.MM.JJ': '07.12.26', 'TTTT, TT. MMMM': 'Montag, 7. Dezember' };
  var ZEIT_BEISPIEL = { 'HH:MM': '10:00', 'HH:MM–HH:MM': '10:00–11:30' };

  /* ------------------------------------------------------------ Normalisieren (wie PHP) */

  function istZahl(v) {
    return (typeof v === 'number' && isFinite(v)) || (typeof v === 'string' && v.trim() !== '' && isFinite(Number(v)));
  }
  function zahl(v, def, min, max) {
    var n = istZahl(v) ? Math.round(Number(v)) : def;
    return Math.max(min, Math.min(max, n));
  }
  function text(v, max) {
    if (typeof v === 'boolean') v = v ? '1' : '';
    if (typeof v !== 'string' && typeof v !== 'number') return '';
    return Array.from(String(v).trim()).slice(0, max).join('');
  }
  function farbe(v, def) {
    var s = typeof v === 'string' ? v.trim().toLowerCase() : '';
    return /^#[0-9a-f]{6}$/.test(s) ? s : def;
  }
  function bool(v, def) {
    return v === undefined || v === null ? def : !!v;
  }
  function feldGueltig(f) {
    return FELDER.indexOf(f) !== -1 || /^f:[A-Z0-9_]{1,40}$/.test(f);
  }
  function urlRichtig(u) {
    return window.HubUrl && typeof window.HubUrl.normalize === 'function' ? window.HubUrl.normalize(u) : u;
  }

  function quelleNorm(q, kal, alt, artAlt) {
    var roh = alt ? (artAlt === 'ical' && q.url ? [{ url: q.url }] : []) : q.icals;
    var icals = [];
    roh.forEach(function (i) {
      if (!i || typeof i !== 'object' || icals.length >= 20) return;
      icals.push({ url: text(urlRichtig(text(i.url, 2000)), 2000), name: text(i.name, 60), farbe: farbe(i.farbe, '') });
    });
    var farben = {};
    var qf = q.farben && typeof q.farben === 'object' ? q.farben : {};
    kal.forEach(function (id) { var f = farbe(qf[id], ''); if (f) farben[id] = f; });
    return { kalender: kal, icals: icals, farben: farben };
  }

  function normalize(o) {
    o = o && typeof o === 'object' ? o : {};
    var q = o.quelle && typeof o.quelle === 'object' ? o.quelle : {};
    /* 4.22.0 (Urs 30.11.): mehrere Kalender gemischt, je mit Farbe. Alte Form {art, url, kalender}: nur die gewählte Art. */
    var alt = !Array.isArray(q.icals);
    var artAlt = q.art === 'of' ? 'of' : 'ical';
    var kal = [];
    (Array.isArray(q.kalender) ? q.kalender : []).forEach(function (id) {
      if (kal.length < 20 && typeof id === 'string' && /^[A-Za-z0-9._:@-]{1,128}$/.test(id) && kal.indexOf(id) === -1) kal.push(id);
    });
    var spalten = [];
    (Array.isArray(o.spalten) ? o.spalten : []).forEach(function (s) {
      if (spalten.length >= 8) return;
      var f = s && typeof s === 'object' ? String(s.feld || '') : (typeof s === 'string' ? s : '');
      if (!feldGueltig(f)) return;
      spalten.push({ feld: f, titel: s && typeof s === 'object' ? text(s.titel, 60) : '', breite: s && typeof s === 'object' ? zahl(s.breite, 0, 0, 90) : 0, mitName: !!(s && typeof s === 'object' && s.mitName) });
    });
    if (!spalten.length) spalten = ['datum', 'zeit', 'titel', 'ort'].map(function (f) { return { feld: f, titel: '', breite: 0 }; });
    var z = o.zeitraum && typeof o.zeitraum === 'object' ? o.zeitraum : {};
    var fi = o.filter && typeof o.filter === 'object' ? o.filter : {};
    var f = o.kalFormat && typeof o.kalFormat === 'object' ? o.kalFormat : {};
    var d = FORMAT_STANDARD;
    var schrift = text(f.schrift, 60);
    return {
      quelle: quelleNorm(q, alt && artAlt === 'ical' ? [] : kal, alt, artAlt),
      darstellung: DARSTELLUNGEN.indexOf(o.darstellung) !== -1 ? o.darstellung : 'tabelle',
      spalten: spalten,
      zeitraum: { art: ZEITRAEUME.indexOf(z.art) !== -1 ? z.art : 'tage', tage: zahl(z.tage, 14, 1, 366) },
      maxEintraege: zahl(o.maxEintraege, 10, 1, 100),
      filter: { kategorie: text(fi.kategorie, 100), stichwort: text(fi.stichwort, 100) },
      kalFormat: {
        datum: DATUM_FORMATE.indexOf(f.datum) !== -1 ? f.datum : d.datum,
        zeit: ZEIT_FORMATE.indexOf(f.zeit) !== -1 ? f.zeit : d.zeit,
        schrift: /^[A-Za-z0-9 \-]{1,60}$/.test(schrift) ? schrift : d.schrift,
        groesse: zahl(f.groesse, d.groesse, 8, 200),
        farbe: farbe(f.farbe, d.farbe),
        kopfzeile: bool(f.kopfzeile, d.kopfzeile),
        kopfGroesse: zahl(f.kopfGroesse, d.kopfGroesse, 8, 200),
        kopfFarbe: farbe(f.kopfFarbe, d.kopfFarbe),
        kopfHg: farbe(f.kopfHg, d.kopfHg),
        kopfFett: bool(f.kopfFett, d.kopfFett),
        hg: farbe(f.hg, d.hg),
        hgDeckkraft: zahl(f.hgDeckkraft, d.hgDeckkraft, 0, 100),
        abwechselnd: bool(f.abwechselnd, d.abwechselnd),
        abwechselndFarbe: farbe(f.abwechselndFarbe, d.abwechselndFarbe),
        linien: bool(f.linien, d.linien),
        linienFarbe: farbe(f.linienFarbe, d.linienFarbe),
        heute: bool(f.heute, d.heute),
        heuteFarbe: farbe(f.heuteFarbe, d.heuteFarbe),
        wochenende: bool(f.wochenende, d.wochenende),
        wochenendeFarbe: farbe(f.wochenendeFarbe, d.wochenendeFarbe),
        rahmenFarbe: farbe(f.rahmenFarbe, d.rahmenFarbe),
        rahmenStaerke: zahl(f.rahmenStaerke, d.rahmenStaerke, 0, 20),
        rahmenRundung: zahl(f.rahmenRundung, d.rahmenRundung, 0, 60),
        kategorieFarben: bool(f.kategorieFarben, d.kategorieFarben),
        leerText: text(f.leerText, 120),
      },
      takt: zahl(o.takt, 5, 1, 1440),
    };
  }

  function create(marken) {
    var m = (Array.isArray(marken) ? marken : []).filter(function (c) { return /^#[0-9a-f]{6}$/i.test(String(c || '')); });
    var k = normalize({});
    if (m[0]) k.kalFormat.kopfHg = m[0].toLowerCase();
    if (m[1]) k.kalFormat.heuteFarbe = m[1].toLowerCase();
    return k;
  }

  /* ------------------------------------------------------------ Eigenschaften */

  var SUBTABS = [['quelle', 'Quelle'], ['darstellung', 'Darstellung'], ['format', 'Format']];
  var subtab = 'quelle';
  try { var gemerkt = localStorage.getItem('sf_kal_subtab'); if (gemerkt && /^(quelle|darstellung|format)$/.test(gemerkt)) subtab = gemerkt; } catch (e) { /* ohne Speicher */ }

  var ofCache = null;   // {kalender, fehler} der letzten Abfrage (gilt für die Seite)

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function opt(wert, label, aktiv) {
    return '<option value="' + esc(wert) + '"' + (wert === aktiv ? ' selected' : '') + '>' + esc(label) + '</option>';
  }
  function feldSelect(id, label, optionen, aktiv) {
    return '<div><label for="' + id + '">' + esc(label) + '</label><select id="' + id + '">'
      + optionen.map(function (o) { return opt(o[0], o[1], aktiv); }).join('') + '</select></div>';
  }
  function feldZahl(id, label, wert, min, max) {
    return '<div><label for="' + id + '">' + esc(label) + '</label><input type="number" id="' + id + '" value="' + esc(wert) + '" min="' + min + '" max="' + max + '" data-hub-step></div>';
  }
  function feldText(id, label, wert, extra) {
    return '<div><label for="' + id + '">' + esc(label) + '</label><input type="text" id="' + id + '" value="' + esc(wert) + '"' + (extra || '') + '></div>';
  }
  function feldFarbe(id, label, wert) {
    // HubColorPicker (Farbfeld + «Marken ▾») legt sf-color.js um jedes <input type="color">.
    return '<div><label for="' + id + '">' + esc(label) + '</label><input type="color" id="' + id + '" value="' + esc(wert) + '"></div>';
  }
  function kopf(label) {
    return '<div class="options-subtitle">' + esc(label) + '</div>';
  }
  function knopf(id, label, extra) {
    return '<button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="' + id + '"' + (extra || '') + '>' + esc(label) + '</button>';
  }

  function feldOptionen(k, ofFelder) {
    var liste = FELDER.map(function (f) { return [f, TITEL[f]]; });
    if (k.quelle.kalender.length) {
      (ofFelder || []).forEach(function (f) { liste.push(['f:' + f.name, f.label + ' (OF)']); });
    }
    return liste;
  }

  /** Felder aller gewählten OF-Kalender (ohne Doppel). */
  function ofFelderVon(k) {
    var aus = [], gesehen = {};
    ((ofCache && ofCache.kalender) || []).forEach(function (c) {
      if (k.quelle.kalender.indexOf(c.id) === -1) return;
      (c.felder || []).forEach(function (f) {
        if (!gesehen[f.name]) { gesehen[f.name] = 1; aus.push(f); }
      });
    });
    return aus;
  }

  function statusHtml(st) {
    st = st || {};
    if (st.laedt) return '<span class="sf-kal-status-text">Wird geladen …</span>';
    var teile = [];
    if (st.stand) teile.push('Stand ' + st.stand);
    if (typeof st.anzahl === 'number' && !(st.fehler && !st.anzahl)) teile.push(st.anzahl === 1 ? '1 Eintrag gefunden' : st.anzahl + ' Einträge gefunden');
    var html = teile.length ? '<span class="sf-kal-status-text">' + esc(teile.join(' · ')) + '</span>' : '';
    if (st.fehler) html += (html ? '<br>' : '') + '<span class="sf-kal-status-fehler" style="color:var(--danger);">' + esc(st.fehler) + '</span>';
    return html || '<span class="sf-kal-status-text">Noch nicht geladen.</span>';
  }

  var FARBE_LEER = '#808080';
  function quelleHtml(k, ctx) {
    var h = kopf('OfficeForge-Kalender');
    h += '<div class="sf-kal-of" id="kal_ofListe" role="group" aria-label="OfficeForge-Kalender">';
    if (!ofCache) {
      h += '<div class="props-video-note">Kalender werden geladen …</div>';
    } else if (ofCache.fehler && !(ofCache.kalender || []).length) {
      h += '<div class="props-video-note" style="color:var(--danger);">' + esc(ofCache.fehler) + '</div>';
    } else if (!(ofCache.kalender || []).length) {
      h += '<div class="props-video-note">Keine Kalender für SlideForge freigegeben.</div>';
    } else {
      ofCache.kalender.forEach(function (c, i) {
        var an = k.quelle.kalender.indexOf(c.id) !== -1;
        h += ctx.toggleRow('data-kal-of="' + esc(c.id) + '" id="kal_of_' + i + '"', an, c.label);
        if (an) {
          h += '<div class="sf-kal-farbe"><label for="kal_ofFarbe_' + i + '">Farbe «' + esc(c.label) + '»</label><input type="color" id="kal_ofFarbe_' + i
            + '" data-kal-of-farbe="' + esc(c.id) + '" value="' + esc(k.quelle.farben[c.id] || c.farbe || FARBE_LEER) + '"></div>';
        }
      });
    }
    h += '</div><div class="props-video-note">Es erscheinen die Kalender, die in OfficeForge für SlideForge freigegeben sind.</div>';
    h += kopf('iCal-Adressen');
    k.quelle.icals.forEach(function (ic, i) {
      var n = i + 1;
      h += '<div class="sf-kal-ical" data-kal-ical="' + i + '">'
        + '<div><label for="kal_icUrl_' + i + '">Adresse ' + n + '</label><input type="url" id="kal_icUrl_' + i + '" data-kal-ic-url="' + i + '" value="' + esc(ic.url)
        + '" placeholder="https://…/kalender.ics" autocomplete="off" spellcheck="false" inputmode="url"></div>'
        + '<div><label for="kal_icName_' + i + '">Name ' + n + '</label><input type="text" id="kal_icName_' + i + '" data-kal-ic-name="' + i + '" value="' + esc(ic.name)
        + '" placeholder="leer = Adresse" maxlength="60"></div>'
        + '<div><label for="kal_icFarbe_' + i + '">Farbe ' + n + '</label><input type="color" id="kal_icFarbe_' + i + '" data-kal-ic-farbe="' + i + '" value="' + esc(ic.farbe || FARBE_LEER) + '"></div>'
        + '<div style="margin-top:6px;">' + knopf('kal_icWeg_' + i, 'Adresse ' + n + ' entfernen', ' data-kal-ic-weg="' + i + '" style="width:100%;"') + '</div>'
        + '</div>';
    });
    h += '<div style="margin-top:8px;">' + knopf('kal_icAdd', '+ iCal-Adresse', (k.quelle.icals.length >= 20 ? ' disabled' : '') + ' style="width:100%;"') + '</div>';
    if (k.quelle.icals.length) h += '<div class="props-video-note">Ohne gewählte Farbe gilt die Farbe aus der iCal-Datei.</div>';
    h += feldZahl('kal_takt', 'Neu laden alle … Minuten (Wiedergabe)', k.takt, 1, 1440);
    h += '<div style="display:flex; gap:6px; margin-top:8px;">' + knopf('kal_pruefen', 'Prüfen', ' style="flex:1;"') + knopf('kal_aktualisieren', 'Aktualisieren', ' style="flex:1;"') + '</div>';
    h += '<div class="props-video-note sf-kal-status" id="kal_status" aria-live="polite">' + statusHtml(ctx.status) + '</div>';
    return h;
  }

  function darstellungHtml(k, ctx) {
    var h = feldSelect('kal_darstellung', 'Darstellung', [['tabelle', 'Tabelle'], ['liste', 'Agenda (Liste)'], ['monat', 'Monatsansicht']], k.darstellung);
    h += feldSelect('kal_zeitraum', 'Zeitraum', [['heute', 'Heute'], ['woche', 'Diese Woche'], ['tage', 'Nächste … Tage'], ['monat', 'Dieser Monat'], ['naechster_monat', 'Nächster Monat']], k.zeitraum.art);
    if (k.zeitraum.art === 'tage') h += feldZahl('kal_tage', 'Anzahl Tage', k.zeitraum.tage, 1, 366);
    if (k.darstellung !== 'monat') h += feldZahl('kal_max', 'Höchstens … Einträge', k.maxEintraege, 1, 100);
    h += feldText('kal_filterKat', 'Filter Kalender oder Kategorie', k.filter.kategorie, ' placeholder="leer = alle"');
    h += feldText('kal_filterWort', 'Filter Stichwort', k.filter.stichwort, ' placeholder="leer = alle"');
    h += feldSelect('kal_datumFmt', 'Datumsformat', DATUM_FORMATE.map(function (f) { return [f, f + '  (' + DATUM_BEISPIEL[f] + ')']; }), k.kalFormat.datum);
    h += feldSelect('kal_zeitFmt', 'Zeitformat', ZEIT_FORMATE.map(function (f) { return [f, f + '  (' + ZEIT_BEISPIEL[f] + ')']; }), k.kalFormat.zeit);
    if (k.darstellung !== 'monat') {
      var optionen = feldOptionen(k, ofFelderVon(k));
      h += kopf(k.darstellung === 'liste' ? 'Felder je Zeile (Datum steht im Tageskopf)' : 'Spalten');
      k.spalten.forEach(function (s, i) {
        var opts = optionen.slice();
        if (!opts.some(function (o) { return o[0] === s.feld; })) opts.push([s.feld, s.feld.replace(/^f:/, '') + ' (OF)']);
        h += '<div class="sf-kal-spalte" data-kal-spalte="' + i + '" style="display:flex; gap:4px; align-items:flex-end; margin-top:6px;">'
          + '<div style="flex:1; min-width:0;"><label for="kal_sp_feld_' + i + '" class="sr-only">Feld ' + (i + 1) + '</label><select id="kal_sp_feld_' + i + '" data-kal-sp-feld="' + i + '">'
          + opts.map(function (o) { return opt(o[0], o[1], s.feld); }).join('') + '</select></div>'
          + '<div style="flex:1; min-width:0;"><label for="kal_sp_titel_' + i + '" class="sr-only">Überschrift ' + (i + 1) + '</label><input type="text" id="kal_sp_titel_' + i + '" data-kal-sp-titel="' + i + '" value="' + esc(s.titel) + '" placeholder="' + esc(TITEL[s.feld] || s.feld.replace(/^f:/, '')) + '"></div>'
          + '<div style="flex:0 0 64px; min-width:0;"><label for="kal_sp_breite_' + i + '" class="sr-only">Breite ' + (i + 1) + ' in %</label><input type="number" id="kal_sp_breite_' + i + '" data-kal-sp-breite="' + i + '" value="' + (s.breite || '') + '" min="0" max="90" step="1" placeholder="auto" title="Breite in % (leer = automatisch)"></div>'
          + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" data-kal-sp-hoch="' + i + '" title="Nach vorne" aria-label="Spalte ' + (i + 1) + ' nach vorne"' + (i === 0 ? ' disabled' : '') + '>↑</button>'
          + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" data-kal-sp-runter="' + i + '" title="Nach hinten" aria-label="Spalte ' + (i + 1) + ' nach hinten"' + (i === k.spalten.length - 1 ? ' disabled' : '') + '>↓</button>'
          + '<button type="button" class="hub-btn hub-btn--ghost hub-btn--sm" data-kal-sp-weg="' + i + '" title="Entfernen" aria-label="Spalte ' + (i + 1) + ' entfernen"' + (k.spalten.length <= 1 ? ' disabled' : '') + '>✕</button>'
          + '</div>'
          + ctx.toggleRow('data-kal-sp-name="' + i + '" id="kal_sp_name_' + i + '"', s.mitName, 'Feldname vor dem Wert', 'sf-kal-sp-name');
      });
      h += '<div style="margin-top:8px;">' + knopf('kal_spAdd', '+ Spalte', (k.spalten.length >= 8 ? ' disabled' : '') + ' style="width:100%;"') + '</div>';
      h += '<div class="props-video-note">Leere Überschrift = Name des Felds; «Feldname vor dem Wert» zeigt z. B. «Thema: Josia». Breite in % der Fläche, leer = automatisch (passt sich dem Inhalt an).</div>';
    }
    return h;
  }

  /* 4.24.1 (Urs 30.11. «kompakter, mehrere Einträge auf eine Zeile»): Felder nebeneinander, Schalter mit ihrer Farbe in einer Zeile. */
  function reihe(n, inhalt) {
    return '<div class="sf-kal-reihe" style="--sf-kal-spalten:' + n + ';">' + inhalt + '</div>';
  }
  function schalterFarbe(ctx, id, an, label, farbId, farbWert) {
    return '<div class="sf-kal-sf">' + ctx.toggleRow('id="' + id + '"', an, label)
      + '<label for="' + farbId + '" class="sr-only">Farbe: ' + esc(label) + '</label><input type="color" id="' + farbId + '" value="' + esc(farbWert) + '"></div>';
  }
  function formatHtml(k, ctx) {
    var f = k.kalFormat;
    var h = kopf('Schrift');
    h += '<div><label for="kal_schrift">Schrift</label><select id="kal_schrift">'
      + (ctx.fonts || ['Open Sans']).concat(ctx.fonts && ctx.fonts.indexOf(f.schrift) === -1 ? [f.schrift] : []).map(function (n) { return opt(n, n, f.schrift); }).join('')
      + '</select></div>';
    h += reihe(2, feldZahl('kal_groesse', 'Grösse', f.groesse, 8, 200) + feldFarbe('kal_farbe', 'Farbe', f.farbe));
    h += kopf('Kopfzeile');
    h += reihe(2, ctx.toggleRow('id="kal_kopfzeile"', f.kopfzeile, 'Zeigen') + ctx.toggleRow('id="kal_kopfFett"', f.kopfFett, 'Fett'));
    h += reihe(3, feldZahl('kal_kopfGroesse', 'Grösse', f.kopfGroesse, 8, 200) + feldFarbe('kal_kopfFarbe', 'Schrift', f.kopfFarbe) + feldFarbe('kal_kopfHg', 'Hintergrund', f.kopfHg));
    h += kopf('Zeilen');
    h += reihe(2, feldFarbe('kal_hg', 'Hintergrund', f.hg)
      + '<div><label for="kal_hgDeckkraft">Deckkraft</label><input type="range" id="kal_hgDeckkraft" min="0" max="100" step="1" value="' + f.hgDeckkraft + '" data-hub-range data-hub-range-unit="%"></div>');
    h += schalterFarbe(ctx, 'kal_abwechselnd', f.abwechselnd, 'Abwechselnd hinterlegen', 'kal_abwechselndFarbe', f.abwechselndFarbe);
    h += schalterFarbe(ctx, 'kal_linien', f.linien, 'Trennlinien', 'kal_linienFarbe', f.linienFarbe);
    h += schalterFarbe(ctx, 'kal_heute', f.heute, 'Heute hervorheben', 'kal_heuteFarbe', f.heuteFarbe);
    h += schalterFarbe(ctx, 'kal_wochenende', f.wochenende, 'Wochenende einfärben', 'kal_wochenendeFarbe', f.wochenendeFarbe);
    h += ctx.toggleRow('id="kal_kategorieFarben"', f.kategorieFarben, 'Kalenderfarben zeigen');
    h += kopf('Rahmen');
    h += reihe(3, feldFarbe('kal_rahmenFarbe', 'Farbe', f.rahmenFarbe) + feldZahl('kal_rahmenStaerke', 'Stärke', f.rahmenStaerke, 0, 20) + feldZahl('kal_rahmenRundung', 'Rundung', f.rahmenRundung, 0, 60));
    h += kopf('Ohne Termine');
    h += feldText('kal_leerText', 'Text', f.leerText, ' placeholder="Keine Termine"');
    return h;
  }

  function panel(host, k0, ctx) {
    if (!host) return;
    var k = normalize(k0);
    var tabs = '<div class="props-pos-subtabs" role="tablist" aria-label="Kalender">'
      + SUBTABS.map(function (t) {
        var an = t[0] === subtab;
        return '<button type="button" class="props-pos-subtab' + (an ? ' active' : '') + '" role="tab" id="kalTab_' + t[0] + '" data-kal-subtab="' + t[0]
          + '" aria-selected="' + (an ? 'true' : 'false') + '" aria-controls="kalTabPanel" tabindex="' + (an ? '0' : '-1') + '">' + esc(t[1]) + '</button>';
      }).join('') + '</div>';
    var inhalt = subtab === 'quelle' ? quelleHtml(k, ctx) : (subtab === 'darstellung' ? darstellungHtml(k, ctx) : formatHtml(k, ctx));
    host.innerHTML = tabs + '<div class="props-table-fields sf-kal-felder" id="kalTabPanel" role="tabpanel" aria-labelledby="kalTab_' + subtab + '">' + inhalt + '</div>';

    if (!ofCache && ctx.ofListe && (subtab === 'quelle' || k.quelle.kalender.length)) {
      ctx.ofListe().then(function (r) { ofCache = { kalender: r.kalender || [], fehler: r.fehler || '' }; }, function (e) { ofCache = { kalender: [], fehler: e && e.message ? e.message : 'OfficeForge ist nicht erreichbar.' }; })
        .then(function () { if (host.isConnected) panel(host, k, ctx); });
    }
    if (subtab === 'format' && window.SfFontSelect && ctx.fontAttach) ctx.fontAttach(host.querySelector('#kal_schrift'));

    function setze(fn, neuAufbau) {
      var neu = normalize(JSON.parse(JSON.stringify(k)));
      fn(neu);
      k = normalize(neu);
      ctx.apply(k);
      if (neuAufbau) panel(host, k, ctx);
    }
    function wert(id) { var el = host.querySelector('#' + id); return el ? el.value : ''; }

    var leiste = host.querySelector('[role="tablist"]');
    leiste.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kal-subtab]');
      if (!b) return;
      subtab = b.dataset.kalSubtab;
      try { localStorage.setItem('sf_kal_subtab', subtab); } catch (err) { /* ohne Speicher */ }
      panel(host, k, ctx);
      var neu = host.querySelector('[data-kal-subtab="' + subtab + '"]');
      if (neu) neu.focus();
    });
    leiste.addEventListener('keydown', function (e) {
      if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
      e.preventDefault();
      var ids = SUBTABS.map(function (t) { return t[0]; });
      var i = ids.indexOf(subtab);
      i = e.key === 'Home' ? 0 : e.key === 'End' ? ids.length - 1 : (i + (e.key === 'ArrowRight' ? 1 : ids.length - 1)) % ids.length;
      host.querySelector('[data-kal-subtab="' + ids[i] + '"]').click();
    });

    var feld = host.querySelector('#kalTabPanel');
    var EINFACH = {
      kal_takt: function (n) { n.takt = wert('kal_takt'); },
      kal_tage: function (n) { n.zeitraum.tage = wert('kal_tage'); },
      kal_max: function (n) { n.maxEintraege = wert('kal_max'); },
      kal_filterKat: function (n) { n.filter.kategorie = wert('kal_filterKat'); },
      kal_filterWort: function (n) { n.filter.stichwort = wert('kal_filterWort'); },
      kal_datumFmt: function (n) { n.kalFormat.datum = wert('kal_datumFmt'); },
      kal_zeitFmt: function (n) { n.kalFormat.zeit = wert('kal_zeitFmt'); },
      kal_schrift: function (n) { n.kalFormat.schrift = wert('kal_schrift'); },
      kal_leerText: function (n) { n.kalFormat.leerText = wert('kal_leerText'); },
    };
    ['groesse', 'kopfGroesse', 'rahmenStaerke', 'rahmenRundung'].forEach(function (s) {
      EINFACH['kal_' + s] = function (n) { n.kalFormat[s] = wert('kal_' + s); };
    });
    var FARBEN = ['farbe', 'kopfFarbe', 'kopfHg', 'hg', 'abwechselndFarbe', 'linienFarbe', 'heuteFarbe', 'wochenendeFarbe', 'rahmenFarbe'];
    var SCHALTER = ['kopfzeile', 'kopfFett', 'abwechselnd', 'linien', 'heute', 'wochenende', 'kategorieFarben'];
    var NEUAUFBAU = { kal_darstellung: 1, kal_zeitraum: 1 };

    feld.addEventListener('change', function (e) {
      var el = e.target;
      var id = el.id || '';
      if (el.dataset.kalIcUrl !== undefined) {
        var iu = Number(el.dataset.kalIcUrl), u = urlRichtig(el.value);
        el.value = u;
        return setze(function (n) { if (n.quelle.icals[iu]) n.quelle.icals[iu].url = u; }, false);
      }
      if (el.dataset.kalIcName !== undefined) {
        var inm = Number(el.dataset.kalIcName);
        return setze(function (n) { if (n.quelle.icals[inm]) n.quelle.icals[inm].name = el.value; }, false);
      }
      if (id === 'kal_darstellung') return setze(function (n) { n.darstellung = el.value; }, true);
      if (id === 'kal_zeitraum') return setze(function (n) { n.zeitraum.art = el.value; }, true);
      if (el.dataset.kalOf) {
        var kid = el.dataset.kalOf;
        return setze(function (n) {
          n.quelle.kalender = n.quelle.kalender.filter(function (x) { return x !== kid; });
          if (el.checked) n.quelle.kalender.push(kid);
        }, true);
      }
      if (el.dataset.kalSpFeld !== undefined) {
        var i = Number(el.dataset.kalSpFeld);
        return setze(function (n) { if (n.spalten[i]) n.spalten[i].feld = el.value; }, true);
      }
      if (el.dataset.kalSpName !== undefined) {
        var inn = Number(el.dataset.kalSpName);
        return setze(function (n) { if (n.spalten[inn]) n.spalten[inn].mitName = !!el.checked; }, false);
      }
      if (el.dataset.kalSpBreite !== undefined) {
        var ib = Number(el.dataset.kalSpBreite);
        return setze(function (n) { if (n.spalten[ib]) n.spalten[ib].breite = el.value; }, false);
      }
      if (el.dataset.kalSpTitel !== undefined) {
        var j = Number(el.dataset.kalSpTitel);
        return setze(function (n) { if (n.spalten[j]) n.spalten[j].titel = el.value; }, false);
      }
      var sid = id.replace(/^kal_/, '');
      if (SCHALTER.indexOf(sid) !== -1) return setze(function (n) { n.kalFormat[sid] = !!el.checked; }, false);
      if (FARBEN.indexOf(sid) !== -1 || id === 'kal_hgDeckkraft') return;   // über input
      if (EINFACH[id]) setze(EINFACH[id], !!NEUAUFBAU[id]);
    });
    feld.addEventListener('input', function (e) {
      var el = e.target;
      var sid = (el.id || '').replace(/^kal_/, '');
      if (FARBEN.indexOf(sid) !== -1 && /^#[0-9a-f]{6}$/i.test(el.value)) return setze(function (n) { n.kalFormat[sid] = el.value.toLowerCase(); }, false);
      var hex = /^#[0-9a-f]{6}$/i.test(el.value) ? el.value.toLowerCase() : '';
      if (hex && el.dataset.kalOfFarbe) { var oid = el.dataset.kalOfFarbe; return setze(function (n) { n.quelle.farben[oid] = hex; }, false); }
      if (hex && el.dataset.kalIcFarbe !== undefined) { var ifb = Number(el.dataset.kalIcFarbe); return setze(function (n) { if (n.quelle.icals[ifb]) n.quelle.icals[ifb].farbe = hex; }, false); }
      if (el.id === 'kal_hgDeckkraft') setze(function (n) { n.kalFormat.hgDeckkraft = el.value; }, false);
    });
    feld.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b || b.disabled) return;
      if (b.id === 'kal_pruefen' || b.id === 'kal_aktualisieren') {
        var offen = [];   // Adresse geändert, Feld noch nicht verlassen
        host.querySelectorAll('[data-kal-ic-url]').forEach(function (f) {
          var i = Number(f.dataset.kalIcUrl), u = urlRichtig(f.value);
          if (k.quelle.icals[i] && u !== k.quelle.icals[i].url) { f.value = u; offen.push([i, u]); }
        });
        if (offen.length) setze(function (n) { offen.forEach(function (o) { if (n.quelle.icals[o[0]]) n.quelle.icals[o[0]].url = o[1]; }); }, false);
        ctx.aktualisieren();
        return;
      }
      if (b.id === 'kal_icAdd') {
        return setze(function (n) { if (n.quelle.icals.length < 20) n.quelle.icals.push({ url: '', name: '', farbe: '' }); }, true);
      }
      if (b.dataset.kalIcWeg !== undefined) {
        var iw = Number(b.dataset.kalIcWeg);
        return setze(function (n) { n.quelle.icals.splice(iw, 1); }, true);
      }
      if (b.id === 'kal_spAdd') {
        return setze(function (n) {
          var frei = FELDER.filter(function (f) { return !n.spalten.some(function (s) { return s.feld === f; }); });
          n.spalten.push({ feld: frei[0] || 'titel', titel: '', breite: 0 });
        }, true);
      }
      var hoch = b.dataset.kalSpHoch, runter = b.dataset.kalSpRunter, weg = b.dataset.kalSpWeg;
      if (hoch !== undefined || runter !== undefined) {
        var i = Number(hoch !== undefined ? hoch : runter), z = hoch !== undefined ? i - 1 : i + 1;
        return setze(function (n) {
          if (n.spalten[i] && n.spalten[z]) { var t = n.spalten[i]; n.spalten[i] = n.spalten[z]; n.spalten[z] = t; }
        }, true);
      }
      if (weg !== undefined) {
        var w = Number(weg);
        setze(function (n) { if (n.spalten.length > 1) n.spalten.splice(w, 1); }, true);
      }
    });
  }

  function status(host, st) {
    var el = host && host.querySelector('#kal_status');
    if (el) el.innerHTML = statusHtml(st);
  }

  window.SfKalender = {
    FELDER: FELDER,
    normalize: normalize,
    create: create,
    panel: panel,
    status: status,
  };
})();
