/**
 * SfDynText — Dynamisches Textfeld im Editor (SlideForge 4.17.0, Urs 29.11.).
 *
 * Ein normales Textobjekt (type 'text') mit dyn:true. Die Marken stehen als reiner Text im Feld `text`, z. B. «{wann:+1} {termin.zeit}»
 * (Liste und Rechnung: sf-zeitwort.js / src/DynText.php). Hier nur Editor:
 *   SfDynText.vorschau(text)     → Marken ersetzt (Ortszeit des Browsers, Wörter aus den Einstellungen, Beispieltermin)
 *   SfDynText.stand(text)        → Schlüssel, der sich jede Minute ändert, mit Countdown-Marke jede Sekunde (Bühne zeichnet dann neu)
 *   SfDynText.chipHtml(text)     → escaptes HTML, Marken als Chip (contenteditable=false, Wert im Mouseover) — für SfMarkup opts.marken
 *   SfDynText.panel(host, ctx)   → Knöpfe im Reiter Format; ctx = {takt, einfuegen(marke), taktSetzen(min), fieldNumber(id,label,wert)}
 * Alle Werte gehen durch esc(); Marken passen nur auf das feste Muster SfZeitwort.MARKE.
 */
(function () {
  'use strict';

  var Z = window.SfZeitwort;
  var KNOPF = 'button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm';
  var versatz = 0;
  var cdZeit = '10:00', cdFormat = 'mm:ss';

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
  function woerter() {
    return Z.woerter(window.SF_BOOTSTRAP && window.SF_BOOTSTRAP.dfWoerter);
  }
  function beispielTermin() {
    return window.SfDatenfeld && window.SfDatenfeld.beispielTermin ? window.SfDatenfeld.beispielTermin() : null;
  }
  var echtNr = 0;   // zählt jede Änderung des geholten Termins (Bühne rechnet nur bei geändertem stand() neu)
  var echtJe = {};   // 4.67.7: echter nächster Termin je Feld (Objekt-ID); fehlt der Eintrag, gilt der Beispieltermin
  function kontext(id) {
    return { tz: '', w: woerter(), jetzt: new Date(), termin: id && Object.prototype.hasOwnProperty.call(echtJe, id) ? echtJe[id] : beispielTermin() };
  }
  function echtSetzenFuer(id, t) {
    if (!id) return;
    if (t === undefined) delete echtJe[id]; else echtJe[id] = t;
    echtNr++;
  }
  function vorschau(text, id) {
    return Z.ersetzen(text, kontext(id));
  }
  function stand(text, id) {
    var d = new Date();
    return echtNr + '|' + (id || '') + '|' + d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate() + ' ' + d.getHours() + ':' + d.getMinutes()
      + (String(text || '').indexOf('{countdown:') !== -1 ? ':' + d.getSeconds() : '');
  }
  function wertVon(marke, k) {
    var v = Z.ersetzen(marke, k || kontext());
    return v === '' ? '(leer)' : v;
  }

  function chipHtml(text) {
    var s = String(text == null ? '' : text), k = null, out = '', last = 0, m;
    var re = new RegExp(Z.MARKE.source, 'g');
    while ((m = re.exec(s))) {
      k = k || kontext();
      out += esc(s.slice(last, m.index))
        + '<span class="sf-dyn-chip" contenteditable="false" title="' + esc(m[0] + ' → ' + wertVon(m[0], k)) + '">' + esc(m[0]) + '</span>';
      last = m.index + m[0].length;
    }
    return out + esc(s.slice(last));
  }

  /** Marke mit Versatz n (Tage) bauen: {heute+1}, {datum:lang-2}, {wann:+1}. */
  function marke(name, fmt, n) {
    var v = n ? (n > 0 ? '+' : '') + n : '';
    if (name === 'wann') return v ? '{wann:' + v + '}' : '{wann}';
    return '{' + name + (fmt ? ':' + fmt : '') + v + '}';
  }

  /* [Beschriftung, name, fmt, mitVersatz] */
  var MIT_VERSATZ = [
    ['Datum lang', 'datum', 'lang'], ['Datum kurz', 'datum', 'kurz'], ['Datum mit Wochentag', 'datum', 'mittel'],
    ['Wochentag', 'wochentag', ''], ['Wochentag kurz', 'wochentag', 'kurz'], ['Heute/Morgen …', 'wann', ''],
    ['Jahr', 'jahr', ''], ['Kalenderwoche', 'kw', ''],
  ];
  var TERMIN = [['Wann', 'wann'], ['Beginn', 'zeit'], ['Ende', 'ende'], ['Titel', 'titel'], ['Ort', 'ort'], ['Datum', 'datum']];

  function knopf(m, label, k) {
    return '<button type="button" class="' + KNOPF + '" data-dyn-marke="' + esc(m) + '" title="' + esc('Fügt ' + m + ' ein. Beispiel: ' + wertVon(m, k)) + '">'
      + esc(label) + '</button>';
  }
  function gruppe(label, inhalt, titel) {
    return '<div class="options-subtitle"' + (titel ? ' title="' + esc(titel) + '"' : '') + '>' + esc(label) + '</div>'
      + '<div class="sf-dyn-knoepfe" role="group" aria-label="' + esc(label) + '">' + inhalt + '</div>';
  }
  function cdMarke(ziel) {
    return '{countdown:' + ziel + (cdFormat !== 'mm:ss' ? '|' + cdFormat : '') + '}';
  }
  function cdKnoepfe(k) {
    return knopf(cdMarke(cdZeit), 'Bis ' + cdZeit, k) + knopf(cdMarke('termin'), 'Bis Termin', k);
  }

  function versatzKnoepfe(k) {
    return MIT_VERSATZ.map(function (e) { return knopf(marke(e[1], e[2], versatz), e[0], k); }).join('');
  }

  /* 4.67.0 (Urs 1.1.2027): drei Reiter — Datum (frei definierbar), Kalender (Termine aus dem Kalender), Countdown. Jede Auswahl setzt das ganze Feld
     auf genau eine Marke; mehrere Marken in einem Text weiterhin unter «Mehrere Angaben in einem Text». */
  var TERMIN_ANGABEN = [['Datum, lang', '{termin.datum}'], ['Wann (Heute/Morgen/Wochentag)', '{termin.wann}'], ['Beginn', '{termin.zeit}'], ['Ende', '{termin.ende}'],
    ['Titel', '{termin.titel}'], ['Ort', '{termin.ort}'], ['Beschreibung', '{termin.beschreibung}'], ['Tags', '{termin.tags}']];
  var kalListe = null;   // 4.69.0: OfficeForge-Kalender samt Feldern (einmal geladen)
  /** Angaben für den gewählten Kalender: Standardfelder und die eigenen Felder des Kalenders (z. B. Referent). */
  function angaben(ctx, aktMarke) {
    var l = TERMIN_ANGABEN.slice(), id = ctx.dynTermin && ctx.dynTermin.kalender;
    var k = id && kalListe ? kalListe.filter(function (x) { return x.id === id; })[0] : null;
    var bekannt = {};
    if (k && k.felder) k.felder.forEach(function (f) {
      var m = '{termin.f.' + f.name + '}';
      bekannt[m] = 1;
      l.push([f.label || f.name, m]);
    });
    if (aktMarke && /^\{termin\.f\./.test(aktMarke) && !bekannt[aktMarke]) l.push([aktMarke.slice(10, -1), aktMarke]);   // Feld noch unbekannt (Liste lädt)
    return l;
  }
  /* [Beschriftung, Name, Format, mitVersatz] */
  var DATUM_ANGABEN = [['Datum, lang (Sonntag, 10. Januar 2027)', 'datum', 'lang', 1], ['Datum, kurz (10.01.2027)', 'datum', 'kurz', 1], ['Datum mit Wochentag (So, 10.01.)', 'datum', 'mittel', 1],
    ['Kurzdatum (10.01.2027)', 'heute', '', 1], ['Wochentag', 'wochentag', '', 1], ['Wochentag, kurz', 'wochentag', 'kurz', 1], ['Heute/Morgen/Wochentag', 'wann', '', 1],
    ['Jahr', 'jahr', '', 1], ['Kalenderwoche', 'kw', '', 1], ['Uhrzeit', 'zeit', '', 0]];
  var tab = '';
  // Reiter beim Markieren eines anderen Feldes neu bestimmen

  function einzelMarke(text) {
    var t = String(text || '').trim();
    return new RegExp('^' + Z.MARKE.source + '$').test(t) ? t : '';
  }
  function tabVon(text) {
    var t = String(text || '');
    if (/\{countdown:/.test(t)) return 'countdown';
    if (/\{termin\./.test(t)) return 'kalender';
    return 'datum';
  }
  function datumParse(m) {
    var r = /^\{(heute|datum|wochentag|wann|zeit|jahr|kw)(?::(lang|kurz|mittel))?(?::?([+-]\d{1,3}))?\}$/.exec(m || '');
    if (!r) return { idx: 0, n: 0, fremd: !!m };
    for (var i = 0; i < DATUM_ANGABEN.length; i++) {
      var e = DATUM_ANGABEN[i];
      if (e[1] === r[1] && (e[2] || '') === (r[2] || '')) return { idx: i, n: r[3] ? parseInt(r[3], 10) : 0 };
    }
    return { idx: 0, n: 0, fremd: true };
  }
  function cdParse(m) {
    var r = /^\{countdown:(termin|[0-2]?\d:[0-5]\d)(?:\|(mm:ss|hh:mm:ss|tage|min))?\}$/.exec(m || '');
    return r ? { ziel: r[1] === 'termin' ? 'termin' : 'uhr', zeit: r[1] === 'termin' ? cdZeit : r[1], fmt: r[2] || 'mm:ss' } : { ziel: 'termin', zeit: cdZeit, fmt: cdFormat };
  }

  function optionen(liste, aktuell) {
    return liste.map(function (e, i) { return '<option value="' + i + '"' + (i === aktuell ? ' selected' : '') + '>' + esc(e[0]) + '</option>'; }).join('');
  }

  /* Kalender-Wahl (Urs 1.1.2027: zuerst der Kalender, dann die Angabe): OfficeForge-Kalender; «Termin der Folie» für Felder ohne eigenen Kalender. */
  function kalenderHtml(ctx) {
    var t = ctx.dynTermin || {}, folie = !ctx.dynTermin && /\{(termin\.|countdown:termin)/.test(String(ctx.text || ''));
    var opts = '<option value=""' + (!t.kalender && !folie ? ' selected' : '') + '>– Kalender wählen –</option>';
    var gefunden = false;
    (kalListe || []).forEach(function (k) {
      if (k.id === t.kalender) gefunden = true;
      opts += '<option value="' + esc(k.id) + '"' + (k.id === t.kalender ? ' selected' : '') + '>' + esc(k.label || k.name || k.id) + '</option>';
    });
    if (t.kalender && !gefunden) opts += '<option value="' + esc(t.kalender) + '" selected>' + esc(t.kalenderName || t.kalender) + '</option>';
    opts += '<option value="folie"' + (folie ? ' selected' : '') + '>Termin der Folie (Reiter «SignForge › Termine»)</option>';
    return '<label for="sfDynKal">Kalender</label><select id="sfDynKal">' + opts + '</select>';
  }
  function musterHtml(ctx) {
    var t = ctx.dynTermin || {}, hat = !!t.kalender;
    return '<label for="sfDynMuster">Muster im Titel</label><input type="text" id="sfDynMuster" value="' + esc(t.muster || '') + '" autocomplete="off" spellcheck="false"'
      + (hat ? '' : ' disabled title="Erst einen Kalender wählen"') + '>'
      + '<label class="sf-dyn-auch"><input type="checkbox" id="sfDynAuch"' + (t.auchText ? ' checked' : '') + (hat ? '' : ' disabled') + '> auch in Ort, Beschreibung und Tags suchen</label>';
  }
  function quelleHtml(ctx) {
    return kalenderHtml(ctx) + musterHtml(ctx);
  }

  function feldHtml(ctx) {
    var m = einzelMarke(ctx.text);
    if (tab === '') tab = tabVon(ctx.text);
    var h = '<div class="sf-dyn-tabs" role="tablist">'
      + [['datum', 'Datum'], ['kalender', 'Kalender'], ['countdown', 'Countdown']].map(function (x) {
        return '<button type="button" role="tab" class="sf-dyn-tab' + (tab === x[0] ? ' is-active' : '') + '" data-dyn-tab="' + x[0] + '" aria-selected="' + (tab === x[0]) + '">' + x[1] + '</button>';
      }).join('') + '</div>';
    if (tab === 'datum') {
      var d = datumParse(tabVon(ctx.text) === 'datum' ? m : ''), e = DATUM_ANGABEN[d.idx];
      h += '<label for="sfDynDFormat">Anzeigen</label><select id="sfDynDFormat">' + optionen(DATUM_ANGABEN, d.idx) + '</select>'
        + (e[3] ? ctx.fieldNumber('sfDynDVers', esc('Versatz in Tagen (0 = heute, 1 = morgen, −1 = gestern)'), d.n) : '');
    } else if (tab === 'kalender') {
      var idx = -1, liste = angaben(ctx, m), wahl = !!(ctx.dynTermin && ctx.dynTermin.kalender) || !ctx.dynTermin && /\{(termin\.|countdown:termin)/.test(String(ctx.text || ''));
      for (var i = 0; i < liste.length; i++) if (liste[i][1] === m) idx = i;
      h += kalenderHtml(ctx)
        + '<label for="sfDynAngabe">Anzeigen</label><select id="sfDynAngabe"' + (wahl ? '' : ' disabled title="Erst einen Kalender wählen"') + '>'
        + (idx < 0 ? '<option value="" selected>– wählen –</option>' : '') + optionen(liste, idx) + '</select>'
        + musterHtml(ctx);
    } else {
      var c = cdParse(tabVon(ctx.text) === 'countdown' ? m : '');
      h += '<label for="sfDynCZiel">Zählt bis</label><select id="sfDynCZiel"><option value="termin"' + (c.ziel === 'termin' ? ' selected' : '') + '>Beginn des Termins</option>'
        + '<option value="uhr"' + (c.ziel === 'uhr' ? ' selected' : '') + '>Uhrzeit (täglich)</option></select>'
        + (c.ziel === 'uhr' ? '<label for="sfDynCZeit">Uhrzeit</label><input type="text" id="sfDynCZeit" value="' + esc(c.zeit) + '" placeholder="HH:MM" autocomplete="off" spellcheck="false" inputmode="numeric">' : '')
        + '<label for="sfDynCFormat">Format</label><select id="sfDynCFormat">'
        + [['mm:ss', 'mm:ss'], ['hh:mm:ss', 'hh:mm:ss'], ['tage', 'T Tage hh:mm'], ['min', 'noch 5 Min.']].map(function (o) {
          return '<option value="' + esc(o[0]) + '"' + (o[0] === c.fmt ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
        }).join('') + '</select>'
        + (c.ziel === 'termin' ? quelleHtml(ctx) : '');
    }
    h += '<div class="options-subtitle">Vorschau</div><div class="sf-dyn-vorschau" id="sfDynVorschau">' + esc(vorschauText(ctx)) + '</div>'
      + '<div class="field-hint" id="sfDynHinweis"></div>'
      + '<div class="field-hint">Schriftart, Grösse und Farbe stellst du im Menüband ein.</div>';
    return h;
  }
  function vorschauText(ctx) {
    var m = einzelMarke(ctx.text);
    return (m ? vorschau(m, ctx.objId) : vorschau(ctx.text || '', ctx.objId)) || '(leer)';
  }

  /* Echten nächsten Termin holen (Kalender des Feldes oder der Folie) und in Bühne und Vorschau zeigen. */
  var holNr = 0;
  function terminHolen(box, ctx) {
    var nr = ++holNr;
    var brauchtTermin = /\{(termin\.|countdown:termin)/.test(String(ctx.text || ''));
    var hint = box.querySelector('#sfDynHinweis'), vor = box.querySelector('#sfDynVorschau');
    if (!brauchtTermin || !ctx.terminHolen) { echtSetzenFuer(ctx.objId, undefined); if (hint) hint.textContent = ''; return; }
    if (ctx.dynTermin && !ctx.dynTermin.kalender) { echtSetzenFuer(ctx.objId, undefined); if (hint) hint.textContent = 'Bitte einen Kalender wählen. Bis dahin zeigt die Vorschau einen Beispieltermin.'; return; }
    if (hint) hint.textContent = 'Holt den nächsten Termin …';
    ctx.terminHolen(ctx.dynTermin || null).then(function (r) {
      if (nr !== holNr) return;
      if (!r || !r.hat) {
        echtSetzenFuer(ctx.objId, undefined);
        if (hint) hint.textContent = 'Die Folie hat keinen Termin (Reiter «SignForge › Termine»). Die Vorschau zeigt einen Beispieltermin.';
      } else if (r.fehler) {
        echtSetzenFuer(ctx.objId, undefined);
        if (hint) hint.textContent = 'Der Kalender ist nicht erreichbar. Die Vorschau zeigt einen Beispieltermin.';
      } else {
        echtSetzenFuer(ctx.objId, r.termin || null);
        if (hint) hint.textContent = r.termin ? '' : 'Kein passender kommender Termin gefunden: das Feld bleibt leer.';
      }
      if (vor) vor.textContent = vorschauText(ctx);
      if (ctx.neuZeichnen) ctx.neuZeichnen();
    }).catch(function () { if (nr === holNr && hint) hint.textContent = 'Der Termin konnte nicht geholt werden.'; });
  }

  function feldZeichnen(box, ctx) {
    box.innerHTML = feldHtml(ctx);
    var neuText = function (t) { ctx.text = t; ctx.textSetzen(t); feldZeichnen(box, ctx); };
    Array.prototype.forEach.call(box.querySelectorAll('[data-dyn-tab]'), function (b) {
      b.addEventListener('click', function () { tab = b.getAttribute('data-dyn-tab'); feldZeichnen(box, ctx); });
    });
    /* Reiter Datum */
    var df = box.querySelector('#sfDynDFormat'), dv = box.querySelector('#sfDynDVers');
    var datumSetzen = function () {
      var e = DATUM_ANGABEN[parseInt(df.value, 10)] || DATUM_ANGABEN[0], n = e[3] && dv ? parseInt(dv.value, 10) : 0;
      neuTextOhneNeuzeichnen(marke(e[1], e[2], isNaN(n) ? 0 : Math.max(-999, Math.min(999, n))), e[3] !== (dv ? 1 : 0));
    };
    var neuTextOhneNeuzeichnen = function (t, neu) {
      ctx.text = t; ctx.textSetzen(t);
      if (neu) feldZeichnen(box, ctx);
      else { var vor = box.querySelector('#sfDynVorschau'); if (vor) vor.textContent = vorschauText(ctx); }
    };
    if (df) df.addEventListener('change', datumSetzen);
    if (dv) { dv.setAttribute('min', '-999'); dv.setAttribute('max', '999'); dv.addEventListener('change', datumSetzen); }
    /* Reiter Kalender */
    var ag = box.querySelector('#sfDynAngabe');
    if (ag) ag.addEventListener('change', function () {
      var e = angaben(ctx, einzelMarke(ctx.text))[parseInt(ag.value, 10)];
      if (e) neuText(e[1]);
    });
    /* Reiter Countdown */
    var cz = box.querySelector('#sfDynCZiel'), cu = box.querySelector('#sfDynCZeit'), cf = box.querySelector('#sfDynCFormat');
    var cdSetzen = function () {
      var ziel = cz ? cz.value : 'termin', fmt = cf ? cf.value : 'mm:ss';
      var z = ziel === 'uhr' ? (cu ? Z.zeitLesen(cu.value) : cdZeit) : 'termin';
      if (ziel === 'uhr' && (z === null || z === '')) { if (cu) cu.classList.add('is-invalid'); return; }
      if (ziel === 'uhr') cdZeit = z;
      cdFormat = fmt;
      neuText('{countdown:' + z + (fmt !== 'mm:ss' ? '|' + fmt : '') + '}');
    };
    [cz, cu, cf].forEach(function (x) { if (x) x.addEventListener('change', cdSetzen); });
    /* Termin-Quelle (Kalender und Countdown bis Termin) */
    var ks = box.querySelector('#sfDynKal'), mu = box.querySelector('#sfDynMuster'), au = box.querySelector('#sfDynAuch');
    if (ks) {
      var kalSchluessel = ks.value;   // Stand beim Zeichnen: «» / «folie» / Kalender-ID
      var aendern = function () {
        var o = ks.selectedOptions[0];
        ctx.dynTermin = ks.value && ks.value !== 'folie' ? { quelle: 'of', kalender: ks.value, kalenderName: o ? o.text : '', muster: mu ? mu.value.trim() : '', auchText: !!(au && au.checked) } : null;
        ctx.dynTerminSetzen(ctx.dynTermin);
        if (ks.value !== kalSchluessel) { feldZeichnen(box, ctx); return; }   // Anzeigen/Muster frei- bzw. sperren, Felder des Kalenders laden
        terminHolen(box, ctx);
      };
      ks.addEventListener('change', aendern);
      if (mu) mu.addEventListener('change', aendern);
      if (au) au.addEventListener('change', aendern);
    }
    if (kalListe === null && ctx.kalenderListe) {
      kalListe = [];
      ctx.kalenderListe().then(function (r) {
        kalListe = (r && r.kalender) || [];
        feldZeichnen(box, ctx);   // Kalender und ihre Felder sind da: Auswahl neu aufbauen
      }).catch(function () { kalListe = null; });
    }
    terminHolen(box, ctx);
  }

  function panel(host, ctx) {
    if (!host || !Z) return;
    tab = '';
    var k = kontext();
    /* Erklärungen nur im Mouseover (Urs 29.11. «UI beachten!», Controller U1). */
    var h = gruppe('Datum', knopf('{heute-1}', 'Heute −1', k) + knopf('{heute}', 'Heute', k) + knopf('{heute+1}', 'Heute +1', k) + knopf('{zeit}', 'Zeit', k),
      'Klick fügt die Marke an der Schreibmarke ein. Beim Bearbeiten erscheinen Marken als Chips, auf der Folie mit dem aktuellen Wert. Die Wörter (Heute, Morgen, Wochentage) pflegt ein Admin unter Einstellungen › Allgemein.');
    h += '<div class="options-subtitle">' + esc('Mit Versatz') + '</div>';
    h += ctx.fieldNumber('sfDynVersatz', esc('Versatz (Tage)'), versatz).replace('<label ', '<label title="' + esc('Negativ = früher, z. B. −1 = gestern') + '" ');
    h += '<div class="sf-dyn-knoepfe" role="group" aria-label="' + esc('Mit Versatz') + '" id="sfDynVersatzKnoepfe">' + versatzKnoepfe(k) + '</div>';
    h += '<div class="options-subtitle">' + esc('Countdown') + '</div>';
    h += '<div class="sf-ws-paar">'
      + '<div><label for="sfDynCdZeit" title="' + esc('Täglich um diese Uhrzeit, z. B. 1000 → 10:00. Nach Ablauf 60 Min. 00:00, dann nächster Tag.') + '">Uhrzeit</label>'
      + '<input type="text" id="sfDynCdZeit" value="' + esc(cdZeit) + '" placeholder="HH:MM" autocomplete="off" spellcheck="false" inputmode="numeric"></div>'
      + '<div><label for="sfDynCdFormat">Format</label><select id="sfDynCdFormat">'
      + [['mm:ss', 'mm:ss'], ['hh:mm:ss', 'hh:mm:ss'], ['tage', 'T Tage hh:mm'], ['min', 'noch 5 Min.']].map(function (o) {
        return '<option value="' + esc(o[0]) + '"' + (o[0] === cdFormat ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
      }).join('') + '</select></div></div>';
    h += '<div class="sf-dyn-knoepfe" role="group" aria-label="' + esc('Countdown') + '" id="sfDynCdKnoepfe">' + cdKnoepfe(k) + '</div>';
    h += gruppe('Termin (Kalender)', TERMIN.map(function (e) { return knopf('{termin.' + e[1] + '}', e[0], k); }).join(''),
      'Termin-Marken füllt der Termin des Ablauf-Eintrags auf dem SignForge-Bildschirm; sonst bleiben sie leer. Die Vorschau zeigt einen Beispieltermin (morgen 19:30 «BibleStudy»).');
    h += ctx.fieldNumber('sfDynTakt', esc('Termin neu laden alle … Minuten'), ctx.takt);
    host.innerHTML = '<div class="props-table-fields sf-dyn-panel"><div id="sfDynFeld"></div>'
      + '<details class="sf-dyn-eigen"><summary>Mehrere Angaben in einem Text</summary>' + h + '</details></div>';
    feldZeichnen(host.querySelector('#sfDynFeld'), ctx);

    host.addEventListener('click', function (e) {
      var b = e.target.closest('[data-dyn-marke]');
      if (!b || !host.contains(b)) return;
      e.preventDefault();
      var m = b.getAttribute('data-dyn-marke') || '';
      if (new RegExp('^' + Z.MARKE.source + '$').test(m)) ctx.einfuegen(m);
    });
    /* Knöpfe nehmen den Fokus nicht: Schreibmarke und Markierung bleiben im Text (wie Menüband «Zeichen»). */
    host.addEventListener('mousedown', function (e) {
      if (e.target.closest('[data-dyn-marke]')) e.preventDefault();
    });
    var vf = host.querySelector('#sfDynVersatz');
    if (vf) {
      vf.setAttribute('min', '-999');
      vf.setAttribute('max', '999');
      var neu = function () {
        var n = parseInt(vf.value, 10);
        versatz = isNaN(n) ? 0 : Math.max(-999, Math.min(999, n));
        var box = host.querySelector('#sfDynVersatzKnoepfe');
        if (box) box.innerHTML = versatzKnoepfe(kontext());
      };
      vf.addEventListener('input', neu);
      vf.addEventListener('change', neu);
    }
    var zf = host.querySelector('#sfDynCdZeit'), ff = host.querySelector('#sfDynCdFormat');
    var cdNeu = function () {
      var box = host.querySelector('#sfDynCdKnoepfe');
      if (box) box.innerHTML = cdKnoepfe(kontext());
    };
    if (zf) {
      zf.addEventListener('change', function () {
        var z = Z.zeitLesen(zf.value);
        var gut = z !== null && z !== '';
        zf.classList.toggle('is-invalid', !gut);
        if (!gut) { zf.setAttribute('aria-invalid', 'true'); return; }
        zf.removeAttribute('aria-invalid');
        zf.value = cdZeit = z;
        cdNeu();
      });
    }
    if (ff) ff.addEventListener('change', function () { cdFormat = ff.value; cdNeu(); });
    var tf = host.querySelector('#sfDynTakt');
    if (tf) {
      tf.setAttribute('min', '1');
      tf.setAttribute('max', '1440');
      tf.addEventListener('change', function () {
        var n = parseInt(tf.value, 10);
        ctx.taktSetzen(isNaN(n) ? 5 : Math.max(1, Math.min(1440, n)));
      });
    }
  }

  window.SfDynText = { echtSetzenFuer: echtSetzenFuer, vorschau: vorschau, stand: stand, chipHtml: chipHtml, marke: marke, panel: panel };
})();
