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
    if (st) st.addEventListener('click', function (e) {
      var b = e.target.closest('[data-sg-subtab]');
      if (!b) return;
      sub = b.dataset.sgSubtab;
      st.querySelectorAll('[data-sg-subtab]').forEach(function (x) {
        var on = x === b;
        x.classList.toggle('active', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
        x.tabIndex = on ? 0 : -1;
      });
      render();
    });
  }
  /** Gruppenmarke einer Folie für die Rasteransicht: {name, farbe} oder null (Farbe je Gruppe, in der Reihenfolge der Gruppenliste). */
  function marke(slide) {
    var id = slide && slide.anzeige && slide.anzeige.gruppe;
    if (!da || !id) return null;
    for (var i = 0; i < gruppen.length; i++) {
      if (gruppen[i].id === id) return { name: gruppen[i].name, farbe: 'hsl(' + ((i * 67 + 200) % 360) + ' 60% 42%)', modus: gruppen[i].modus };
    }
    return null;
  }
  /** «Gruppe bilden» in der Rasteransicht: die markierten Folien zu einer neuen Gruppe zusammenfassen (Name «Gruppe N», «eine zufällig»). */
  function gruppeAusAuswahl() {
    var ids = C && C.auswahl ? C.auswahl() : [];
    if (!da || ids.length < 2) return;
    C.api('signforge_gruppe_zuordnen', { slide_ids: ids, gruppe: '', neu: { name: 'Gruppe ' + (gruppen.length + 1), modus: 'eine' } }).then(function (r) {
      if (r && r.slides) C.SF.slides = r.slides;
      if (r && r.gruppen) gruppen = r.gruppen;
      meld('success', ids.length + ' Folien zu einer Gruppe zusammengefasst. Name und Art ändern: Reiter «SignForge» › «Gruppen».');
      gridNeu();
      refresh();
    }).catch(fehler);
  }
  /** Auswahlleiste der Rasteransicht: «Zu Gruppe …» mit den vorhandenen Gruppen (nur bei mehreren markierten Folien und vorhandener Gruppe). */
  function gridLeiste(btn, sel, n) {
    if (!sel) return;
    var zeigen = da && n > 1 && gruppen.length > 0 && C && C.SF.canEdit;
    sel.hidden = !zeigen;
    if (!zeigen) return;
    sel.textContent = '';
    sel.appendChild(el('option', { value: '#', text: 'Zu Gruppe …' }));
    gruppen.forEach(function (g) { sel.appendChild(el('option', { value: g.id, text: g.name })); });
    sel.appendChild(el('option', { value: '-', text: '– aus der Gruppe nehmen –' }));
    sel.value = '#';
  }
  /** Markierte Folien einer vorhandenen Gruppe zuordnen ('' = aus der Gruppe nehmen). */
  function zuGruppe(gid) {
    var ids = C && C.auswahl ? C.auswahl() : [];
    if (!da || ids.length < 2) return;
    C.api('signforge_gruppe_zuordnen', { slide_ids: ids, gruppe: gid }).then(function (r) {
      if (r && r.slides) C.SF.slides = r.slides;
      if (r && r.gruppen) gruppen = r.gruppen;
      gridNeu();
      refresh();
    }).catch(fehler);
  }
  function gridNeu() { if (C && C.gridNeu) C.gridNeu(); }
  function open() { if (da) render(); }
  function refresh() {
    var p = document.getElementById('propsSidePanelSignforge');
    if (da && p && !p.hidden) render();
  }

  /* ---- Termine ---- */
  /** Regeln der Folie ändern: `patch` wird über die gespeicherten gelegt (null/'' = Feld entfernen), dann alles gespeichert. */
  function aendern(patch) {
    var f = folie();
    if (!f) return Promise.resolve();
    var anz = Object.assign({}, f.anzeige || {}, patch);
    Object.keys(anz).forEach(function (k) {
      var v = anz[k];
      if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) delete anz[k];
    });
    return C.api('signforge_folie', { slide_id: f.id || '', index: C.SF.currentIndex, anzeige: anz })
      .then(function (r) { if (r && r.slides) C.SF.slides = r.slides; render(); gridNeu(); })
      .catch(function (e) { meld('error', FEHLER[e && e.message] || (e && e.message) || 'Fehler'); });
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
    var a = f.anzeige || {};
    var t = a.termin || (neuFuer === (f.id || '#') ? { quelle: 'of', kalender: '', stufen: [] } : null);
    root.appendChild(el('p', { class: 'props-hint', text: 'Ohne Bedingung läuft die Folie immer, in der Reihe der Präsentation. Mit Bedingung zeigt SignForge sie nur, solange ein passender Termin im Fenster liegt.' }));
    var an = el('input', { type: 'checkbox', id: 'sgTerminAn' });
    an.checked = !!t;
    root.appendChild(el('label', { class: 'sf-sg-row' }, [an, el('span', { text: 'Folie nur bei einem Termin zeigen' })]));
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
        var o = el('option', { value: k.id, text: k.name || k.id });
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
    root.appendChild(el('label', { class: 'sf-sg-row' }, [auch, el('span', { text: 'auch in Ort und Beschreibung suchen' })]));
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
  function zeitZeile(art, iso, extra) {
    var tag = /^\d{2}:\d{2}$/.test(iso || '');
    var di = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: 'leer = täglich', 'data-art': art + '-d' });
    var ti = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: 'HH:MM', 'data-art': art + '-t' });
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
    var a = f.anzeige || {};
    root.appendChild(el('p', { class: 'props-hint', text: 'Wann SignForge diese Folie zeigt. Leer = immer. Alle Angaben zusammen müssen passen.' }));
    var speichern = function () {
      var s = zeitAus(zs, 'start'), e = zeitAus(ze, 'ende');
      if (s === null || e === null) { meld('error', FEHLER.ungueltig); return; }
      var jv = parseJahr(von.value), jb = parseJahr(bis.value);
      if (jv === null || jb === null) { meld('error', FEHLER.jahr_ungueltig); return; }
      if ((jv === '') !== (jb === '')) { return; }   // erst speichern, wenn beide stehen
      var tage = [];
      root.querySelectorAll('[data-wtag]').forEach(function (b) { if (b.getAttribute('aria-pressed') === 'true') tage.push(parseInt(b.getAttribute('data-wtag'), 10)); });
      aendern({ start: s, ende: e, tage: tage, jahr_von: jv, jahr_bis: jb });
    };
    var zs = zeitZeile('start', a.start, function () { speichern(); });
    var ze = zeitZeile('ende', a.ende, function () { speichern(); });
    root.appendChild(zs.zeile);
    root.appendChild(ze.zeile);
    root.appendChild(el('p', { class: 'props-hint', text: 'Datum leer lassen = täglich zur angegebenen Uhrzeit (z. B. Start 06:00, Ende 11:00; über Mitternacht möglich). Start und Ende beide mit oder beide ohne Datum.' }));

    var seg = el('div', { class: 'sf-sg-tage', role: 'group', 'aria-label': 'Wochentage' });
    WT.forEach(function (n, k) {
      var an = (a.tage || []).indexOf(k + 1) >= 0;
      var b = el('button', { type: 'button', class: 'sf-sg-tag' + (an ? ' is-on' : ''), 'data-wtag': String(k + 1), 'aria-pressed': String(an), text: n });
      b.addEventListener('click', function () {
        var on = b.getAttribute('aria-pressed') !== 'true';
        b.setAttribute('aria-pressed', String(on));
        b.classList.toggle('is-on', on);
        speichern();
      });
      seg.appendChild(b);
    });
    root.appendChild(el('div', { class: 'hub-admin-field sf-sg-feld', title: 'Keiner gewählt = alle Tage. Bei einem Fenster über Mitternacht zählt der Tag des Beginns.' }, [el('span', { text: 'Wochentage' }), seg]));

    var von = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: 'TT.MM.', value: jahrText(a.jahr_von) });
    var bis = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: 'TT.MM.', value: jahrText(a.jahr_bis) });
    [von, bis].forEach(function (inp) {
      var fertig = function () { var v = parseJahr(inp.value); if (v) inp.value = jahrText(v); speichern(); };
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
      speichern();
    });
    root.appendChild(feld('Jahreszeit', jz));
    root.appendChild(el('p', { class: 'props-hint', text: 'Gilt jedes Jahr; leer = ganzes Jahr, z. B. 01.12.–28.02. = Winter.' }));

  }

  /* ---- Gruppen ---- */
  function gruppenSpeichern() {
    return C.api('signforge_gruppen', { gruppen: gruppen })
      .then(function (r) { if (r) { if (r.slides) C.SF.slides = r.slides; if (r.gruppen) gruppen = r.gruppen; } render(); gridNeu(); })
      .catch(fehler);
  }
  function renderGruppen(root) {
    var ids = C.auswahl ? C.auswahl() : [];
    if (ids.length > 1) {
      /* Mehrere Folien markiert: alle auf einmal einer Gruppe zuordnen oder zu einer neuen Gruppe zusammenfassen */
      var zuord = function (body) {
        return C.api('signforge_gruppe_zuordnen', Object.assign({ slide_ids: ids }, body)).then(function (r) {
          if (r && r.slides) C.SF.slides = r.slides;
          if (r && r.gruppen) gruppen = r.gruppen;
          render();
          gridNeu();
        }).catch(fehler);
      };
      var box = el('div', { class: 'sf-sg-auswahl' });
      box.appendChild(el('p', { class: 'props-hint', text: ids.length + ' Folien markiert.' }));
      var neuB = el('button', { type: 'button', class: 'btn btn-primary btn-small', text: '+ Neue Gruppe aus diesen ' + ids.length + ' Folien' });
      neuB.addEventListener('click', function () { zuord({ gruppe: '', neu: { name: 'Gruppe ' + (gruppen.length + 1), modus: 'eine' } }); });
      var gs = el('select', { 'aria-label': 'Markierte Folien einer Gruppe zuordnen' }, [el('option', { value: '#', text: 'Markierte einer Gruppe zuordnen …' }), el('option', { value: '', text: '– aus der Gruppe nehmen –' })].concat(
        gruppen.map(function (g) { return el('option', { value: g.id, text: g.name }); })));
      gs.addEventListener('change', function () { if (gs.value !== '#') zuord({ gruppe: gs.value }); });
      box.appendChild(neuB);
      box.appendChild(feld('Vorhandene Gruppe', gs));
      box.appendChild(el('hr', {}));
      root.appendChild(box);
    }
    root.appendChild(el('p', { class: 'props-hint', text: '«Eine»: bei jedem Durchlauf kommt zufällig eine Folie der Gruppe. «Mischen»: alle Folien der Gruppe, in zufälliger Reihenfolge. Die Gruppe steht dort, wo ihre erste Folie in der Präsentation liegt.' }));
    gruppen.forEach(function (g, i) {
      var name = el('input', { type: 'text', maxlength: '60', value: g.name });
      name.addEventListener('change', function () { g.name = name.value.trim() || 'Gruppe'; gruppenSpeichern(); });
      var modus = el('select', {}, [el('option', { value: 'eine', text: 'Eine zufällig' }), el('option', { value: 'mischen', text: 'Alle mischen' })]);
      modus.value = g.modus;
      modus.addEventListener('change', function () { g.modus = modus.value; gruppenSpeichern(); });
      var n = C.SF.slides.filter(function (s) { return s.anzeige && s.anzeige.gruppe === g.id; }).length;
      var weg = el('button', { type: 'button', class: 'btn btn-small', title: 'Gruppe löschen', text: '×' });
      weg.addEventListener('click', function () { gruppen.splice(i, 1); gruppenSpeichern(); });
      root.appendChild(el('div', { class: 'sf-sg-gruppe' }, [name, modus, el('span', { class: 'props-hint', text: n + (n === 1 ? ' Folie' : ' Folien') }), weg]));
    });
    var neu = el('button', { type: 'button', class: 'btn btn-small', text: '+ Gruppe' });
    neu.addEventListener('click', function () {
      gruppen.push({ id: uid(), name: 'Gruppe ' + (gruppen.length + 1), modus: 'eine' });
      gruppenSpeichern();
    });
    root.appendChild(neu);

    var f = folie();
    if (f) {
      var a = f.anzeige || {};
      var sel = el('select', { id: 'sgFolieGruppe' }, [el('option', { value: '', text: '– keine (läuft immer) –' })].concat(
        gruppen.map(function (g) { return el('option', { value: g.id, text: g.name }); })));
      sel.value = a.gruppe || '';
      sel.addEventListener('change', function () { aendern({ gruppe: sel.value }); });
      root.appendChild(el('hr', {}));
      root.appendChild(el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Diese Folie gehört zur Gruppe' }), sel]));
    }
  }

  function render() {
    var root = body();
    if (!root || !C) return;
    root.textContent = '';
    if (sub === 'gruppen') renderGruppen(root); else if (sub === 'zeit') renderZeit(root); else renderTermine(root);
  }

  window.SfSignForge = { init: init, open: open, refresh: refresh, marke: marke, verfuegbar: function () { return da; }, gruppeAusAuswahl: gruppeAusAuswahl, gridLeiste: gridLeiste, zuGruppe: zuGruppe };
})();
