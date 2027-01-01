/*
 * SfSignForge — Reiter «SignForge» im Editor (4.55.0, Urs 1.1.2027): Anzeige-Regeln der Folie für SignForge.
 * Unterreiter «Termine» (Bedingung je Folie: Kalender + Muster + Stufen), «Datum & Zeit» (Start/Ende, Wochentage, jährlich wie in
 * SignForge) und «Gruppen» (Zufall: «eine» je Durchlauf / «mischen»).
 * Gespeichert in der Präsentation (slides.json → .cfs): Folie `anzeige` {termin, gruppe}, Datei `sfGruppen`. Server: SignForgeAnzeige.
 * Der Reiter bleibt versteckt, solange SignForge im selben Hub nicht antwortet (api signforge_info).
 */
(function () {
  'use strict';
  var C = null, gruppen = [], sub = 'zeit', da = false, kal = null, kalFehler = '', neuFuer = '';

  function el(tag, attrs, kids) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') e.textContent = attrs[k];
      else if (k === 'class') e.className = attrs[k];
      else e.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c) e.appendChild(c); });
    return e;
  }
  function body() { return document.getElementById('propsSgBody'); }
  function folie() { return (C && C.SF.slides[C.SF.currentIndex]) || null; }
  function meld(art, t) { if (window.CfStatus) window.CfStatus.show(art, t); }
  function fehler(e) { meld('error', (e && e.message) || 'Fehler'); }
  function uid() { return 'g' + Math.random().toString(36).slice(2, 8); }

  function init(ctx) {
    C = ctx;
    C.api('signforge_info', {}).then(function (r) {
      da = !!(r && r.verfuegbar);
      gruppen = (r && r.gruppen) || [];
      var tab = document.getElementById('propsSideTabSignforge');
      if (tab) tab.hidden = !da;
      if (!da && C.SF.activeSideTab === 'signforge') C.setSideTab('templates', { persist: false });
      else if (da && C.SF.activeSideTab === 'signforge') open();
      gridNeu();
    }).catch(function () { /* ohne SignForge bleibt der Reiter weg */ });
    var st = document.getElementById('propsSgSubtabs');
    /* Unterreiter anzeigen (zuletzt gewählter wird gemerkt: editor_ui.sgSubtab) */
    var zeigeSub = function (name) {
      if (!st) return;
      sub = name;
      st.querySelectorAll('[data-sg-subtab]').forEach(function (x) {
        var on = x.dataset.sgSubtab === name;
        x.classList.toggle('active', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
        x.tabIndex = on ? 0 : -1;
      });
    };
    if (['zeit', 'termine', 'gruppen'].indexOf(C.SF.sgSubtab) !== -1) zeigeSub(C.SF.sgSubtab);
    if (st) st.addEventListener('click', function (e) {
      var b = e.target.closest('[data-sg-subtab]');
      if (!b) return;
      zeigeSub(b.dataset.sgSubtab);
      if (C.merkeSub) C.merkeSub(sub);
      render();
    });
  }
  /** Gruppenmarke einer Folie für die Rasteransicht: {name, farbe} oder null (Farbe je Gruppe, in der Reihenfolge der Gruppenliste). */
  function marke(slide) {
    var id = slide && slide.anzeige && slide.anzeige.gruppe;
    if (!da || !id) return null;
    for (var i = 0; i < gruppen.length; i++) {
      if (gruppen[i].id === id) return { name: gruppen[i].name, farbe: farbeVon(i), art: artText(gruppen[i]), nr: i + 1 };
    }
    return null;
  }
  /* ---- Gruppen-Symbole (Raster-Auswahlleiste und Reiter «Gruppen»): Gruppe bilden, Folien in eine Gruppe legen, Gruppe auflösen ---- */
  var SVG_A = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
  var IC_GRUPPE = SVG_A + '<rect x="3" y="3" width="18" height="18" rx="2" stroke-dasharray="3 2.2"/><rect x="6.5" y="6.5" width="5" height="5" rx="1"/><rect x="12.5" y="12.5" width="5" height="5" rx="1"/></svg>';
  var IC_GRUPPE_PLUS = SVG_A + '<rect x="3" y="3" width="18" height="18" rx="2" stroke-dasharray="3 2.2"/><rect x="6.5" y="6.5" width="5" height="5" rx="1"/><path d="M15 12.5v6M12 15.5h6"/></svg>';
  /* 4.70.0: Start-Übergang der Gruppe — Hart (Schnitt) und Überblenden (Weich), je ein Symbol */
  var IC_HART = SVG_A + '<path d="M4 5v14M20 5v14M8 12h8M13 9l3 3-3 3"/></svg>';
  var IC_WEICH = SVG_A + '<circle cx="9.5" cy="12" r="5.5"/><circle cx="14.5" cy="12" r="5.5"/></svg>';
  var IC_AUFLOESEN = SVG_A + '<rect x="3" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.2"/><path d="M14 10l4-4M15 6h3v3"/></svg>';
  /** Kurztext zur Anzeigefolge einer Gruppe (Tooltip). */
  function artText(g) {
    if (g.reihenfolge === 'fest') return 'in der Reihenfolge der Präsentation';
    return g.anzahl > 0 ? 'je Durchlauf ' + g.anzahl + (g.anzahl === 1 ? ' zufällige Folie' : ' zufällige Folien') : 'alle in zufälliger Reihenfolge';
  }
  function farbeVon(i) { return 'hsl(' + ((i * 67 + 200) % 360) + ' 60% 42%)'; }
  function ikonKnopf(html, titel, klasse, onClick) {
    var b = el('button', { type: 'button', class: 'sf-sg-ikon ' + (klasse || ''), title: titel, 'aria-label': titel });
    b.innerHTML = html;
    b.addEventListener('click', onClick);
    return b;
  }
  function ids() { return C && C.auswahl ? C.auswahl() : []; }
  function nachAenderung(r) {
    if (r && r.slides) C.SF.slides = r.slides;
    if (r && r.gruppen) gruppen = r.gruppen;
    render();
    gridNeu();
  }
  /** Eine oder mehrere markierte Folien: zu einer neuen Gruppe zusammenfassen oder einer vorhandenen zuordnen. */
  function zuordnen(body) {
    var sel = ids();
    if (!da || !sel.length) return;
    C.api('signforge_gruppe_zuordnen', Object.assign({ slide_ids: sel }, body)).then(nachAenderung).catch(fehler);
  }
  /** Gruppen auflösen: die Folien bleiben, nur die Gruppe fällt weg. */
  function aufloesen(gids, text) {
    var weg = {};
    gids.forEach(function (g) { weg[g] = true; });
    var los = function () {
      C.api('signforge_gruppen', { gruppen: gruppen.filter(function (g) { return !weg[g.id]; }) }).then(nachAenderung).catch(fehler);
    };
    if (window.HubConfirm && window.HubConfirm.ask) {
      window.HubConfirm.ask({ title: 'Gruppe auflösen', message: text, okLabel: 'Auflösen' }).then(function (ok) { if (ok) los(); });
    } else {
      los();
    }
  }
  function gruppenDerAuswahl() {
    var w = {}, out = [];
    ids().forEach(function (id) {
      var sl = C.SF.slides.filter(function (x) { return x.id === id; })[0];
      var g = sl && sl.anzeige && sl.anzeige.gruppe;
      if (g && !w[g]) { w[g] = true; out.push(g); }
    });
    return out;
  }
  /** Symbolleiste: [Gruppe bilden] [Gruppe 1] [Gruppe 2] … [Gruppe auflösen] — gilt für die markierten Folien (ohne Markierung: die offene Folie). */
  function leiste(host) {
    var n = ids().length;
    host.appendChild(ikonKnopf(IC_GRUPPE_PLUS, n > 1 ? 'Aus den ' + n + ' markierten Folien eine neue Gruppe bilden' : 'Aus der Folie eine neue Gruppe bilden', 'sf-sg-ikon--neu', function () {
      zuordnen({ gruppe: '', neu: { name: 'Gruppe ' + (gruppen.length + 1), modus: 'eine' } });
    }));
    gruppen.forEach(function (g, i) {
      var b = ikonKnopf(IC_GRUPPE + '<span>' + (i + 1) + '</span>', (n > 1 ? 'Die ' + n + ' markierten Folien' : 'Die Folie') + ' in «' + g.name + '» legen', 'sf-sg-ikon--gruppe', function () { zuordnen({ gruppe: g.id }); });
      b.style.setProperty('--sg-grp', farbeVon(i));
      host.appendChild(b);
    });
    var gd = gruppenDerAuswahl();
    var ab = ikonKnopf(IC_AUFLOESEN, gd.length ? 'Die Gruppe der markierten Folien auflösen (die Folien bleiben)' : 'Keine der markierten Folien liegt in einer Gruppe', 'sf-sg-ikon--auf', function () {
      aufloesen(gd, gd.length === 1 ? 'Die Gruppe «' + ((gruppen.filter(function (g) { return g.id === gd[0]; })[0] || {}).name || '') + '» auflösen? Die Folien bleiben bestehen.' : gd.length + ' Gruppen auflösen? Die Folien bleiben bestehen.');
    });
    ab.disabled = !gd.length;
    host.appendChild(ab);
  }
  /** Auswahlleiste der Rasteransicht (editor.js updateGridSelectionUi): Symbole zeigen, wenn SignForge da ist und etwas markiert ist. */
  function gridLeiste(host) {
    if (!host) return;
    host.textContent = '';
    var zeigen = !!(da && C && C.SF.canEdit && ids().length >= 1);
    host.hidden = !zeigen;
    if (zeigen) leiste(host);
  }
  function gridNeu() { if (C && C.gridNeu) C.gridNeu(); }
  function open() { if (da) render(); }
  function refresh() {
    var p = document.getElementById('propsSidePanelSignforge');
    if (da && p && !p.hidden) render();
  }

  /* ---- Termine ---- */
  /** Regeln der Folie ändern: `patch` wird über die gespeicherten gelegt (null/'' = Feld entfernen), dann alles gespeichert. */
  function aendern(patch, einzeln) {
    var sel = ids();
    var fertig = function (r) { if (r && r.slides) C.SF.slides = r.slides; render(); gridNeu(); };
    var fehl = function (e) { meld('error', FEHLER[e && e.message] || (e && e.message) || 'Fehler'); };
    if (!einzeln && sel.length > 1) {   // mehrere markierte Folien: nur die mitgeschickten Felder, für alle
      return C.api('signforge_folien', { slide_ids: sel, patch: patch }).then(fertig).catch(fehl);
    }
    var f = folie();
    if (!f) return Promise.resolve();
    var anz = Object.assign({}, f.anzeige || {}, patch);
    Object.keys(anz).forEach(function (k) {
      var v = anz[k];
      if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) delete anz[k];
    });
    return C.api('signforge_folie', { slide_id: f.id || '', index: C.SF.currentIndex, anzeige: anz }).then(fertig).catch(fehl);
  }
  /** Mehrere markierte Folien? */
  function mehrere() { return ids().length > 1; }
  /** Ein Feld von `anzeige` über die markierten Folien: {gleich, v}; gleich = false → «verschieden». */
  function wert(key) {
    var fs = mehrere() ? ids().map(function (id) { return C.SF.slides.filter(function (x) { return x.id === id; })[0]; }).filter(Boolean) : [folie()].filter(Boolean);
    if (!fs.length) return { gleich: true, v: undefined };
    var v0 = (fs[0].anzeige || {})[key], j0 = JSON.stringify(v0 === undefined ? null : v0);
    var gleich = fs.every(function (f) { var v = (f.anzeige || {})[key]; return JSON.stringify(v === undefined ? null : v) === j0; });
    return { gleich: gleich, v: gleich ? v0 : undefined };
  }
  var FEHLER = {
    ungueltig: 'Datum oder Uhrzeit ist ungültig.', zeit_mischform: 'Start und Ende beide mit oder beide ohne Datum.',
    ende_vor_start: 'Das Ende liegt nicht nach dem Start.', zeit_gleich: 'Start und Ende sind gleich.',
    jahr_ungueltig: 'Der jährliche Bereich ist ungültig (TT.MM.).', jahr_unvollstaendig: 'Jährlich: «von» und «bis» ausfüllen.',
    tage_ungueltig: 'Wochentage ungültig.'
  };
  function renderTermine(root) {
    var f = folie();
    if (!f) { root.appendChild(el('p', { class: 'props-hint', text: 'Keine Folie gewählt.' })); return; }
    var n = ids().length;
    var W = wert('termin');
    var t = (W.gleich && W.v) || (neuFuer === (f.id || '#') ? { quelle: 'of', kalender: '', stufen: [] } : null);
    root.appendChild(el('p', { class: 'props-hint', text: (n > 1 ? 'Gilt für alle ' + n + ' markierten Folien. ' : '') + 'Ohne Bedingung läuft die Folie immer, in der Reihe der Präsentation. Mit Bedingung zeigt SignForge sie nur, solange ein passender Termin im Fenster liegt.' }));
    if (!W.gleich) root.appendChild(el('p', { class: 'props-hint', text: 'Die markierten Folien haben verschiedene Bedingungen. «Übernehmen» setzt für alle dieselbe.' }));
    var an = el('input', { type: 'checkbox', id: 'sgTerminAn' });
    an.checked = !!t;
    root.appendChild(el('label', { class: 'sf-sg-row' }, [an, el('span', { text: n > 1 ? 'Folien nur bei einem Termin zeigen' : 'Folie nur bei einem Termin zeigen' })]));
    if (!t) {
      an.addEventListener('change', function () {
        neuFuer = f.id || '#';   // erst mit «Übernehmen» (Kalender gewählt) wird die Bedingung gespeichert
        render();
      });
      return;
    }
    an.addEventListener('change', function () { neuFuer = ''; aendern({ termin: null }); });

    var quelle = el('select', { id: 'sgQuelle' }, [
      el('option', { value: 'of', text: 'OfficeForge-Kalender' }),
      el('option', { value: 'ical', text: 'iCal-Adresse' }),
    ]);
    quelle.value = t.quelle === 'ical' ? 'ical' : 'of';
    root.appendChild(el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Quelle' }), quelle]));

    var kalSel = el('select', { id: 'sgKalender' });
    var url = el('input', { type: 'url', id: 'sgUrl', placeholder: 'https://…', value: t.url || '' });
    var muster = el('input', { type: 'text', id: 'sgMuster', maxlength: '120', placeholder: 'z. B. BibleStudy (leer = jeder Termin)', value: t.muster || '' });
    var auch = el('input', { type: 'checkbox', id: 'sgAuch' });
    auch.checked = !!t.auchText;
    var stufenBox = el('div', { class: 'sf-sg-stufen' });
    var stufen = (t.stufen && t.stufen.length ? t.stufen : [{ n: 1, einheit: 'tage', bis: 'ende' }]).map(function (s) {
      return { n: s.n, einheit: s.einheit, bis: s.bis, bisN: s.bisN || 1, bisEinheit: s.bisEinheit || 'tage' };
    });

    function kalFuellen() {
      kalSel.textContent = '';
      kalSel.appendChild(el('option', { value: '', text: '– Kalender wählen –' }));
      (kal || []).forEach(function (k) {
        var o = el('option', { value: k.id, text: k.label || k.name || k.id });
        kalSel.appendChild(o);
      });
      if (t.kalender && !(kal || []).some(function (k) { return k.id === t.kalender; })) {
        kalSel.appendChild(el('option', { value: t.kalender, text: t.kalenderName || t.kalender }));
      }
      kalSel.value = t.kalender || '';
    }
    kalFuellen();
    if (kal === null) {
      C.kalenderListe().then(function (r) {
        kal = (r && r.kalender) || [];
        kalFehler = (r && r.fehler) || '';
        kalFuellen();
      }).catch(function () { kal = []; });
    }

    function stufenZeichnen() {
      stufenBox.textContent = '';
      stufen.forEach(function (s, i) {
        var n = el('input', { type: 'number', min: '0', max: s.einheit === 'tage' ? '60' : '720', value: String(s.n) });
        n.addEventListener('input', function () { s.n = Math.max(0, parseInt(n.value || '0', 10)); });
        var ein = el('select', {}, [el('option', { value: 'tage', text: 'Tage' }), el('option', { value: 'stunden', text: 'Stunden' })]);
        ein.value = s.einheit;
        ein.addEventListener('change', function () { s.einheit = ein.value; stufenZeichnen(); });
        var bis = el('select', {}, [el('option', { value: 'ende', text: 'Ende' }), el('option', { value: 'beginn', text: 'Beginn' }), el('option', { value: 'vor', text: 'bis … vor Beginn' })]);
        bis.value = s.bis;
        bis.addEventListener('change', function () { s.bis = bis.value; stufenZeichnen(); });
        var zeile = [el('span', { text: 'ab' }), n, ein, el('span', { text: 'vorher bis' }), bis];
        if (s.bis === 'vor') {
          var bn = el('input', { type: 'number', min: '1', max: '43200', value: String(s.bisN) });
          bn.addEventListener('input', function () { s.bisN = Math.max(1, parseInt(bn.value || '1', 10)); });
          var be = el('select', {}, [el('option', { value: 'minuten', text: 'Minuten' }), el('option', { value: 'stunden', text: 'Stunden' }), el('option', { value: 'tage', text: 'Tage' })]);
          be.value = s.bisEinheit;
          be.addEventListener('change', function () { s.bisEinheit = be.value; });
          zeile.push(bn, be, el('span', { text: 'vor Beginn' }));
        }
        var weg = el('button', { type: 'button', class: 'btn btn-small', title: 'Stufe entfernen', text: '×' });
        weg.disabled = stufen.length < 2;
        weg.addEventListener('click', function () { stufen.splice(i, 1); stufenZeichnen(); });
        zeile.push(weg);
        stufenBox.appendChild(el('div', { class: 'sf-sg-stufe' }, zeile));
      });
      if (stufen.length < 5) {
        var plus = el('button', { type: 'button', class: 'btn btn-small', text: '+ Stufe' });
        plus.addEventListener('click', function () { stufen.push({ n: 1, einheit: 'tage', bis: 'ende', bisN: 1, bisEinheit: 'tage' }); stufenZeichnen(); });
        stufenBox.appendChild(plus);
      }
    }
    stufenZeichnen();

    function sichtbar() {
      var of = quelle.value === 'of';
      kalWrap.hidden = !of;
      urlWrap.hidden = of;
    }
    var kalWrap = el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Kalender' }), kalSel]);
    var urlWrap = el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Adresse' }), url]);
    root.appendChild(kalWrap);
    root.appendChild(urlWrap);
    if (kalFehler) root.appendChild(el('p', { class: 'props-hint', text: kalFehler }));
    sichtbar();
    quelle.addEventListener('change', sichtbar);
    root.appendChild(el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Muster im Titel' }), muster]));
    root.appendChild(el('label', { class: 'sf-sg-row' }, [auch, el('span', { text: 'auch in Ort, Beschreibung und Tags suchen' })]));
    root.appendChild(el('div', { class: 'sf-sg-feld' }, [el('span', { text: 'Anzeigen' }), stufenBox]));
    var ok = el('button', { type: 'button', class: 'btn btn-primary btn-small', text: 'Übernehmen' });
    ok.addEventListener('click', function () {
      var of = quelle.value === 'of';
      var neu = of ? { quelle: 'of', kalender: kalSel.value, kalenderName: (kalSel.selectedOptions[0] || {}).text || '' } : { quelle: 'ical', url: url.value.trim() };
      if (of ? !neu.kalender : !neu.url) { meld('error', of ? 'Bitte einen Kalender wählen.' : 'Bitte eine Adresse eingeben.'); return; }
      neu.muster = muster.value.trim();
      neu.auchText = auch.checked;
      neu.stufen = stufen;
      neuFuer = '';
      aendern({ termin: neu });
    });
    root.appendChild(ok);
  }

  /* ---- Datum & Zeit (wie «Folie» in SignForge: Start/Ende, Wochentage, jährlich, Dauer) ---- */
  var JAHRESZEITEN = { fruehling: ['Frühling', '03-21', '06-20'], sommer: ['Sommer', '06-21', '09-22'], herbst: ['Herbst', '09-23', '12-20'], winter: ['Winter', '12-21', '03-20'] };
  var WT = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
  function jahrText(v) { return /^\d{2}-\d{2}$/.test(v || '') ? v.slice(3) + '.' + v.slice(0, 2) + '.' : ''; }
  function parseJahr(raw) {
    var t = String(raw || '').trim().replace(/\s+/g, '');
    if (!t) return '';
    var m = /^(\d{1,2})[.\/-](\d{1,2})\.?$/.exec(t);
    if (!m) return null;
    var d = parseInt(m[1], 10), mo = parseInt(m[2], 10);
    if (mo < 1 || mo > 12 || d < 1 || d > new Date(2024, mo, 0).getDate()) return null;
    return (mo < 10 ? '0' : '') + mo + '-' + (d < 10 ? '0' : '') + d;
  }
  /** `800`, `8:00`, `08.00` → `08:00`; '' leer, null ungültig */
  function parseZeit(raw) {
    var t = String(raw || '').trim();
    if (!t) return '';
    var m = /^(\d{1,2})[:.]?(\d{2})$/.exec(t) || /^(\d{1,2})$/.exec(t);
    if (!m) return null;
    var h = parseInt(m[1], 10), mi = m[2] === undefined ? 0 : parseInt(m[2], 10);
    return h > 23 || mi > 59 ? null : (h < 10 ? '0' : '') + h + ':' + (mi < 10 ? '0' : '') + mi;
  }
  function feld(label, input) { return el('label', { class: 'hub-admin-field sf-sg-feld' }, [el('span', { text: label }), input]); }
  function zeitZeile(art, iso, extra, verschieden) {
    var tag = /^\d{2}:\d{2}$/.test(iso || '');
    var di = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: verschieden ? 'verschieden' : 'leer = täglich', 'data-art': art + '-d' });
    var ti = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: verschieden ? 'verschieden' : 'HH:MM', 'data-art': art + '-t' });
    if (iso && !tag) { di.value = window.HubDatePicker ? window.HubDatePicker.formatDate(iso.slice(0, 10)) : iso.slice(0, 10); di.setAttribute('data-iso', iso.slice(0, 10)); }
    ti.value = iso ? (tag ? iso : iso.slice(11, 16)) : '';
    if (window.HubDatePicker && window.HubDatePicker.bindField) window.HubDatePicker.bindField(di, { onChange: extra });
    ti.addEventListener('blur', extra);
    ti.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); extra(); } });
    return { zeile: el('div', { class: 'sf-sg-zeit' }, [feld((art === 'start' ? 'Start' : 'Ende') + ' Datum', di), feld('Zeit', ti)]), d: di, t: ti };
  }
  function zeitAus(z, art) {
    var dLeer = z.d.value.trim() === '', t = parseZeit(z.t.value), d = dLeer ? '' : (z.d.getAttribute('data-iso') || '');
    if (t === null || (!dLeer && !d)) return null;
    if (dLeer) return t;
    return d + 'T' + (t || (art === 'ende' ? '23:59' : '00:00'));
  }
  function renderZeit(root) {
    var f = folie();
    if (!f) { root.appendChild(el('p', { class: 'props-hint', text: 'Keine Folie gewählt.' })); return; }
    var W = { start: wert('start'), ende: wert('ende'), tage: wert('tage'), jahr_von: wert('jahr_von'), jahr_bis: wert('jahr_bis') };
    var n = ids().length;
    root.appendChild(el('p', { class: 'props-hint', text: n > 1
      ? 'Gilt für alle ' + n + ' markierten Folien. Felder mit «verschieden» bleiben unverändert, bis du sie änderst. Leer = immer.'
      : 'Wann SignForge diese Folie zeigt. Leer = immer. Alle Angaben zusammen müssen passen.' }));
    var stand = {};   // angezeigter Stand je Feldgruppe: nur speichern, was sich geändert hat
    var snap = function (k) {
      if (k === 'start') return zs.d.value + '|' + zs.t.value;
      if (k === 'ende') return ze.d.value + '|' + ze.t.value;
      if (k === 'tage') return tageLesen().join(',');
      return von.value + '|' + bis.value;
    };
    var tageLesen = function () {
      var tage = [];
      root.querySelectorAll('[data-wtag]').forEach(function (b) { if (b.getAttribute('aria-pressed') === 'true') tage.push(parseInt(b.getAttribute('data-wtag'), 10)); });
      return tage;
    };
    var speichern = function (k) {
      if (snap(k) === stand[k]) return;   // nichts geändert
      var patch = {};
      if (k === 'start') { var s1 = zeitAus(zs, 'start'); if (s1 === null) { meld('error', FEHLER.ungueltig); return; } patch.start = s1; }
      else if (k === 'ende') { var e1 = zeitAus(ze, 'ende'); if (e1 === null) { meld('error', FEHLER.ungueltig); return; } patch.ende = e1; }
      else if (k === 'tage') { patch.tage = tageLesen(); }
      else {
        var jv = parseJahr(von.value), jb = parseJahr(bis.value);
        if (jv === null || jb === null) { meld('error', FEHLER.jahr_ungueltig); return; }
        if ((jv === '') !== (jb === '')) { return; }   // erst speichern, wenn beide stehen
        patch.jahr_von = jv; patch.jahr_bis = jb;
      }
      stand[k] = snap(k);
      aendern(patch);
    };
    var zs = zeitZeile('start', W.start.v, function () { speichern('start'); }, !W.start.gleich);
    var ze = zeitZeile('ende', W.ende.v, function () { speichern('ende'); }, !W.ende.gleich);
    root.appendChild(zs.zeile);
    root.appendChild(ze.zeile);
    root.appendChild(el('p', { class: 'props-hint', text: 'Datum leer lassen = täglich zur angegebenen Uhrzeit (z. B. Start 06:00, Ende 11:00; über Mitternacht möglich). Start und Ende beide mit oder beide ohne Datum.' }));

    var seg = el('div', { class: 'sf-sg-tage', role: 'group', 'aria-label': 'Wochentage' });
    WT.forEach(function (n, k) {
      var an = W.tage.gleich && (W.tage.v || []).indexOf(k + 1) >= 0;
      var b = el('button', { type: 'button', class: 'sf-sg-tag' + (an ? ' is-on' : ''), 'data-wtag': String(k + 1), 'aria-pressed': String(an), text: n });
      b.addEventListener('click', function () {
        var on = b.getAttribute('aria-pressed') !== 'true';
        b.setAttribute('aria-pressed', String(on));
        b.classList.toggle('is-on', on);
        speichern('tage');
      });
      seg.appendChild(b);
    });
    root.appendChild(el('div', { class: 'hub-admin-field sf-sg-feld', title: 'Keiner gewählt = alle Tage. Bei einem Fenster über Mitternacht zählt der Tag des Beginns.' }, [el('span', { text: 'Wochentage' + (W.tage.gleich ? '' : ' (verschieden)') }), seg]));

    var von = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: W.jahr_von.gleich ? 'TT.MM.' : 'verschieden', value: W.jahr_von.gleich ? jahrText(W.jahr_von.v) : '' });
    var bis = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: W.jahr_bis.gleich ? 'TT.MM.' : 'verschieden', value: W.jahr_bis.gleich ? jahrText(W.jahr_bis.v) : '' });
    [von, bis].forEach(function (inp) {
      var fertig = function () { var v = parseJahr(inp.value); if (v) inp.value = jahrText(v); speichern('jahr'); };
      inp.addEventListener('blur', fertig);
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); fertig(); } });
    });
    root.appendChild(el('div', { class: 'sf-sg-zeit' }, [feld('Jährlich von', von), feld('bis', bis)]));
    var jz = el('select', { 'aria-label': 'Jahreszeit einsetzen' }, [el('option', { value: '', text: 'wählen …' })].concat(
      Object.keys(JAHRESZEITEN).map(function (k) { var z = JAHRESZEITEN[k]; return el('option', { value: k, text: z[0] + ' ' + jahrText(z[1]) + '–' + jahrText(z[2]) }); }),
      [el('option', { value: '-', text: 'Ganzes Jahr (leeren)' })]));
    jz.addEventListener('change', function () {
      var z = JAHRESZEITEN[jz.value];
      von.value = z ? jahrText(z[1]) : ''; bis.value = z ? jahrText(z[2]) : '';
      jz.value = '';
      speichern('jahr');
    });
    root.appendChild(feld('Jahreszeit', jz));
    root.appendChild(el('p', { class: 'props-hint', text: 'Gilt jedes Jahr; leer = ganzes Jahr, z. B. 01.12.–28.02. = Winter.' }));
    ['start', 'ende', 'tage', 'jahr'].forEach(function (x) { stand[x] = snap(x); });

  }

  /* ---- Gruppen ---- */
  function gruppenSpeichern() {
    return C.api('signforge_gruppen', { gruppen: gruppen })
      .then(function (r) { if (r) { if (r.slides) C.SF.slides = r.slides; if (r.gruppen) gruppen = r.gruppen; } render(); gridNeu(); })
      .catch(fehler);
  }
  function renderGruppen(root) {
    var n = ids().length;
    root.appendChild(el('p', { class: 'props-hint', text: n > 1 ? n + ' Folien markiert.' : (n === 1 ? 'Eine Folie gewählt.' : 'Keine Folie gewählt.') }));
    var lh = el('div', { class: 'sf-sg-leiste' });
    leiste(lh);
    root.appendChild(lh);
    gruppen.forEach(function (g, i) {
      var anz = C.SF.slides.filter(function (x) { return x.anzeige && x.anzeige.gruppe === g.id; }).length;
      var box = el('div', { class: 'sf-sg-gruppenbox' });
      box.style.setProperty('--sg-grp', farbeVon(i));
      /* Zeile 1: Nummer, Name, Auflösen */
      var nr = el('span', { class: 'sf-sg-nr', title: 'Gruppe ' + (i + 1) }); nr.innerHTML = IC_GRUPPE + '<span>' + (i + 1) + '</span>';
      var name = el('input', { type: 'text', maxlength: '60', value: g.name, 'aria-label': 'Name der Gruppe ' + (i + 1) });
      name.addEventListener('change', function () { g.name = name.value.trim() || 'Gruppe'; gruppenSpeichern(); });
      var weg = ikonKnopf(IC_AUFLOESEN, 'Gruppe «' + g.name + '» auflösen (die Folien bleiben)', 'sf-sg-ikon--auf', function () {
        aufloesen([g.id], 'Die Gruppe «' + g.name + '» mit ' + anz + (anz === 1 ? ' Folie' : ' Folien') + ' auflösen? Die Folien bleiben bestehen.');
      });
      /* Start-Übergang (zwischen Titel und Auflösen): Hart = Schnitt, Überblenden = weich; nochmal klicken = Vorgabe der Playlist/des Geräts */
      var ueWahl = function (art, ic, titel) {
        var an = g.uebergang === art;
        var b = ikonKnopf(ic, titel + (an ? ' (gewählt; nochmal klicken = wie die Playlist)' : ''), 'sf-sg-ikon--ueb' + (an ? ' is-an' : ''), function () {
          g.uebergang = g.uebergang === art ? '' : art;
          gruppenSpeichern();
        });
        b.setAttribute('aria-pressed', an ? 'true' : 'false');
        return b;
      };
      var hart = ueWahl('hart', IC_HART, 'Beim Einblenden der Gruppe: Hart (Schnitt ohne Überblendung)');
      var weich = ueWahl('weich', IC_WEICH, 'Beim Einblenden der Gruppe: Überblenden');
      box.appendChild(el('div', { class: 'sf-sg-zeile' }, [nr, name, hart, weich, weg]));
      /* Zeile 2: Anzeigefolge (Reihenfolge wie in der Präsentation / zufällig) und, nur bei zufällig, die Anzahl Folien */
      var rf = el('select', { 'aria-label': 'Anzeigefolge' }, [el('option', { value: 'fest', text: 'Reihenfolge (wie in der Präsentation)' }), el('option', { value: 'zufall', text: 'Zufällig' })]);
      rf.value = g.reihenfolge === 'fest' ? 'fest' : 'zufall';
      rf.addEventListener('change', function () { g.reihenfolge = rf.value; if (rf.value === 'zufall' && !(g.anzahl >= 0)) g.anzahl = 1; gruppenSpeichern(); });
      var zeile2 = [feld('Anzeigefolge', rf)];
      if (g.reihenfolge !== 'fest') {
        var hoechst = Math.max(anz, 1);
        var an = el('input', { type: 'number', min: '0', max: String(hoechst), step: '1', placeholder: 'alle', value: g.anzahl > 0 ? String(Math.min(g.anzahl, hoechst)) : '', title: 'Höchstens ' + hoechst + ' (so viele Folien hat die Gruppe); leer = alle', 'aria-label': 'Anzahl Folien der Gruppe' });
        /* nur so viele eintragbar, wie die Gruppe Folien hat */
        an.addEventListener('input', function () { var v = parseInt(an.value || '0', 10); if (v > hoechst) an.value = String(hoechst); if (v < 0) an.value = ''; });
        an.addEventListener('change', function () { var v = parseInt(an.value || '0', 10); g.anzahl = v > 0 ? Math.min(v, hoechst) : 0; gruppenSpeichern(); });
        zeile2.push(feld('Anzahl Folien', an));
      }
      box.appendChild(el('div', { class: 'sf-sg-zeile sf-sg-zeile--2' }, zeile2));
      root.appendChild(box);
    });
  }

  function render() {
    var root = body();
    if (!root || !C) return;
    root.textContent = '';
    if (sub === 'gruppen') renderGruppen(root); else if (sub === 'zeit') renderZeit(root); else renderTermine(root);
  }

  window.SfSignForge = { init: init, open: open, refresh: refresh, marke: marke, verfuegbar: function () { return da; }, gridLeiste: gridLeiste };
})();
