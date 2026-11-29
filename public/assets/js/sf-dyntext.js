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
  function kontext() {
    return { tz: '', w: woerter(), jetzt: new Date(), termin: beispielTermin() };
  }
  function vorschau(text) {
    return Z.ersetzen(text, kontext());
  }
  function stand(text) {
    var d = new Date();
    return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate() + ' ' + d.getHours() + ':' + d.getMinutes()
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

  function panel(host, ctx) {
    if (!host || !Z) return;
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
    h += gruppe('Termin (SignForge)', TERMIN.map(function (e) { return knopf('{termin.' + e[1] + '}', e[0], k); }).join(''),
      'Termin-Marken füllt der Termin des Ablauf-Eintrags auf dem SignForge-Bildschirm; sonst bleiben sie leer. Die Vorschau zeigt einen Beispieltermin (morgen 19:30 «BibleStudy»).');
    h += ctx.fieldNumber('sfDynTakt', esc('Termin neu laden alle … Minuten'), ctx.takt);
    host.innerHTML = '<div class="props-table-fields sf-dyn-panel">' + h + '</div>';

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

  window.SfDynText = { vorschau: vorschau, stand: stand, chipHtml: chipHtml, marke: marke, panel: panel };
})();
