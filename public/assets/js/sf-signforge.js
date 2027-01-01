/*
 * SfSignForge — Reiter «SignForge» im Editor (4.55.0, Urs 1.1.2027): Anzeige-Regeln der Folie für SignForge.
 * Unterreiter «Termine» (Bedingung je Folie: Kalender + Muster + Stufen) und «Gruppen» (Zufall: «eine» je Durchlauf / «mischen»).
 * Gespeichert in der Präsentation (slides.json → .cfs): Folie `anzeige` {termin, gruppe}, Datei `sfGruppen`. Server: SignForgeAnzeige.
 * Der Reiter bleibt versteckt, solange SignForge im selben Hub nicht antwortet (api signforge_info).
 */
(function () {
  'use strict';
  var C = null, gruppen = [], sub = 'termine', da = false, kal = null, kalFehler = '', neuFuer = '';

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
  function open() { if (da) render(); }
  function refresh() {
    var p = document.getElementById('propsSidePanelSignforge');
    if (da && p && !p.hidden) render();
  }

  /* ---- Termine ---- */
  function speichernFolie(anz) {
    var f = folie();
    if (!f) return Promise.resolve();
    return C.api('signforge_folie', { slide_id: f.id || '', index: C.SF.currentIndex, termin: anz.termin || null, gruppe: anz.gruppe || '' })
      .then(function (r) { if (r && r.slides) C.SF.slides = r.slides; render(); })
      .catch(fehler);
  }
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
    an.addEventListener('change', function () { neuFuer = ''; speichernFolie({ gruppe: a.gruppe }); });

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
    var stufen = (t.stufen && t.stufen.length ? t.stufen : [{ n: 1, einheit: 'tage', bis: 'beginn' }]).map(function (s) { return { n: s.n, einheit: s.einheit, bis: s.bis }; });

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
        ein.addEventListener('change', function () { s.einheit = ein.value; });
        var bis = el('select', {}, [el('option', { value: 'beginn', text: 'Beginn' }), el('option', { value: 'ende', text: 'Ende' })]);
        bis.value = s.bis;
        bis.addEventListener('change', function () { s.bis = bis.value; });
        var weg = el('button', { type: 'button', class: 'btn btn-small', title: 'Stufe entfernen', text: '×' });
        weg.disabled = stufen.length < 2;
        weg.addEventListener('click', function () { stufen.splice(i, 1); stufenZeichnen(); });
        stufenBox.appendChild(el('div', { class: 'sf-sg-stufe' }, [el('span', { text: 'ab' }), n, ein, el('span', { text: 'vorher bis' }), bis, weg]));
      });
      if (stufen.length < 5) {
        var plus = el('button', { type: 'button', class: 'btn btn-small', text: '+ Stufe' });
        plus.addEventListener('click', function () { stufen.push({ n: 1, einheit: 'tage', bis: 'beginn' }); stufenZeichnen(); });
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
      speichernFolie({ termin: neu, gruppe: a.gruppe });
    });
    root.appendChild(ok);
  }

  /* ---- Gruppen ---- */
  function gruppenSpeichern() {
    return C.api('signforge_gruppen', { gruppen: gruppen })
      .then(function (r) { if (r) { if (r.slides) C.SF.slides = r.slides; if (r.gruppen) gruppen = r.gruppen; } render(); })
      .catch(fehler);
  }
  function renderGruppen(root) {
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
      sel.addEventListener('change', function () { speichernFolie({ termin: a.termin, gruppe: sel.value }); });
      root.appendChild(el('hr', {}));
      root.appendChild(el('label', { class: 'sf-sg-feld' }, [el('span', { text: 'Diese Folie gehört zur Gruppe' }), sel]));
    }
  }

  function render() {
    var root = body();
    if (!root || !C) return;
    root.textContent = '';
    if (sub === 'gruppen') renderGruppen(root); else renderTermine(root);
  }

  window.SfSignForge = { init: init, open: open, refresh: refresh };
})();
