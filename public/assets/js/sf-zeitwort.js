/*
 * SfZeitwort — gemeinsame Zeit- und Wort-Rechnung (SlideForge 4.17.0).
 *
 * Eine Quelle für: Datenfeld-Laufzeit (Datenfeld::runtimeJs bettet diese Datei ein), Datenfeld im Editor (sf-datenfeld.js),
 * Dynamisches Textfeld im Editor (sf-dyntext.js) und dessen Laufzeit (DynText::runtimeJs bettet diese Datei ein).
 * Die Server-Seite (Erststand, Export) rechnet in src/DynText.php gleich — wer hier ändert, ändert dort mit.
 *
 * Marken im Text eines Dynamischen Textfelds (Objekt type 'text' mit dyn:true), Versatz N in Tagen (0–999):
 *   {heute} {heute-1} {heute+1}        Kurzdatum des Tages (29.11.2026)
 *   {datum} {datum:lang|kurz|mittel±N} lang «Sonntag, 29. November 2026», kurz «29.11.2026», mittel «So, 29.11.»
 *   {wochentag±N} {wochentag:kurz±N}   «Sonntag» / «So» (Wörter aus den Einstellungen)
 *   {wann:+N}                          Heute/Morgen/Übermorgen, 3–6 Tage Wochentag, sonst «Do 4.12.» (wie {wann} des Datenfelds)
 *   {zeit} {jahr±N} {kw±N}             HH:MM · Jahr · Kalenderwoche nach ISO
 *   {termin.wann|zeit|ende|titel|ort|datum}  Termin des SignForge-Eintrags (leer ohne Termin)
 *
 *   SfZeitwort.teile(tz, d)      → {y,m,t,h,mi,s,w} in der Zone tz (leer = Ortszeit des Browsers); w = 0 Sonntag
 *   SfZeitwort.woerter(roh)      → Wörter mit Vorgaben {jetzt,heute,morgen,uebermorgen,tage[7 ab Mo],kurz[7 ab Mo]}
 *   SfZeitwort.datumText(p, fmt, w) → 'lang' | 'kurz' | 'mittel'/'wochentag'
 *   SfZeitwort.termin(t, tz, w, jetzt) → {wann,zeit,ende,titel,ort,datum} oder null
 *   SfZeitwort.ersetzen(text, k) → Marken im Text ersetzt; k = {tz, w, jetzt, termin}
 *   SfZeitwort.MARKE             → RegExp (global) der Marken
 */
(function (root) {
  'use strict';
  if (root.SfZeitwort) return;

  var WS = { jetzt: 'Jetzt', heute: 'Heute', morgen: 'Morgen', uebermorgen: 'Übermorgen',
    tage: ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'], kurz: ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] };
  var MO = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  var MARKE = /\{(?:termin\.(wann|zeit|ende|titel|ort|datum)|(heute|wochentag|datum|wann|zeit|jahr|kw)(?::(lang|kurz|mittel))?(?::?([+-]\d{1,3}))?)\}/g;

  function zwei(n) { return (n < 10 ? '0' : '') + n; }

  function teile(tz, d0) {
    var d = d0 || new Date();
    var p = { y: d.getFullYear(), m: d.getMonth() + 1, t: d.getDate(), h: d.getHours(), mi: d.getMinutes(), s: d.getSeconds() };
    try {
      if (tz) {
        new Intl.DateTimeFormat('de-CH', { timeZone: tz, year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric', hourCycle: 'h23' })
          .formatToParts(d).forEach(function (x) {
            var v = parseInt(x.value, 10);
            if (x.type === 'year') p.y = v; else if (x.type === 'month') p.m = v; else if (x.type === 'day') p.t = v;
            else if (x.type === 'hour') p.h = v % 24; else if (x.type === 'minute') p.mi = v; else if (x.type === 'second') p.s = v;
          });
      }
    } catch (e) { /* unbekannte Zone: Ortszeit */ }
    p.w = new Date(Date.UTC(p.y, p.m - 1, p.t)).getUTCDay();
    return p;
  }

  function tagNr(p) { return Math.round(Date.UTC(p.y, p.m - 1, p.t) / 864e5); }

  /** Kalendertag um n Tage verschoben (Uhrzeit bleibt). */
  function versetzt(p, n) {
    if (!n) return p;
    var d = new Date(Date.UTC(p.y, p.m - 1, p.t + n));
    return { y: d.getUTCFullYear(), m: d.getUTCMonth() + 1, t: d.getUTCDate(), h: p.h, mi: p.mi, s: p.s, w: d.getUTCDay() };
  }

  function woerter(roh) {
    var w = roh && typeof roh === 'object' ? roh : {}, r = {};
    Object.keys(WS).forEach(function (k) {
      var s = WS[k];
      r[k] = Array.isArray(s)
        ? s.map(function (x, i) { var v = Array.isArray(w[k]) ? w[k][i] : ''; return typeof v === 'string' && v.trim() ? v.trim() : x; })
        : (typeof w[k] === 'string' && w[k].trim() ? w[k].trim() : s);
    });
    return r;
  }

  function wd(p) { return (p.w + 6) % 7; }   // 0 = Montag
  function kurzDatum(p, w) { return w.kurz[wd(p)] + ' ' + p.t + '.' + p.m + '.'; }
  /** Wort für einen Tagesabstand: 0 heute, 1 morgen, 2 übermorgen, 3–6 Wochentag, sonst Kurzdatum «Do 4.12.». */
  function wannWort(diff, p, w) {
    return diff === 0 ? w.heute : diff === 1 ? w.morgen : diff === 2 ? w.uebermorgen : (diff >= 3 && diff <= 6) ? w.tage[wd(p)] : kurzDatum(p, w);
  }

  function datumText(p, fmt, w) {
    w = w || WS;
    if (fmt === 'kurz') return zwei(p.t) + '.' + zwei(p.m) + '.' + p.y;
    if (fmt === 'mittel' || fmt === 'wochentag') return w.kurz[wd(p)] + ', ' + zwei(p.t) + '.' + zwei(p.m) + '.';
    return w.tage[wd(p)] + ', ' + p.t + '. ' + MO[p.m - 1] + ' ' + p.y;
  }

  /** Kalenderwoche nach ISO 8601. */
  function kw(p) {
    var d = new Date(Date.UTC(p.y, p.m - 1, p.t));
    var tag = d.getUTCDay() || 7;
    d.setUTCDate(d.getUTCDate() + 4 - tag);
    var jahr1 = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
    return Math.ceil(((d - jahr1) / 864e5 + 1) / 7);
  }

  /** Werte eines Termins {titel, beginn (ISO), ende, ort, ganztag}; Rechnung wie {wann} des Datenfelds (4.16.0). */
  function termin(t, tz, w, jetzt) {
    if (!t || typeof t !== 'object') return null;
    var b = new Date(String(t.beginn || '')), e = t.ende ? new Date(String(t.ende)) : null;
    if (isNaN(b.getTime())) return null;
    if (e && isNaN(e.getTime())) e = null;
    jetzt = jetzt || new Date();
    var pn = teile(tz, jetzt), pb = teile(tz, b), pe = e ? teile(tz, e) : null, ga = t.ganztag === true;
    var heute = tagNr(pn), tb = tagNr(pb), diff = tb - heute, wann = '';
    if (ga) {
      var te = pe ? tagNr(pe) : tb;
      if (pe && te > tb && pe.h === 0 && pe.mi === 0) te--;
      if (tb <= heute && heute <= te) diff = 0;
    } else if (e && jetzt >= b && jetzt < e) wann = w.jetzt;
    if (!wann) wann = wannWort(diff, pb, w);
    return { wann: wann, zeit: ga ? '' : zwei(pb.h) + ':' + zwei(pb.mi), ende: ga || !pe ? '' : zwei(pe.h) + ':' + zwei(pe.mi),
      titel: String(t.titel || '').slice(0, 300), ort: String(t.ort || '').slice(0, 300), datum: kurzDatum(pb, w) };
  }

  /** Wert einer Marke (Treffer von MARKE). k = {tz, w (aus woerter()), jetzt, termin}. */
  function wert(m, k) {
    k = k || {};
    var w = k.w || WS;
    if (m[1]) {
      var tw = termin(k.termin, k.tz, w, k.jetzt);
      return tw ? tw[m[1]] : '';
    }
    var name = m[2], fmt = m[3] || '', n = m[4] ? parseInt(m[4], 10) : 0;
    var p0 = teile(k.tz, k.jetzt || new Date()), p = versetzt(p0, n);
    switch (name) {
      case 'heute': return datumText(p, fmt || 'kurz', w);
      case 'datum': return datumText(p, fmt || 'lang', w);
      case 'wochentag': return fmt === 'kurz' ? w.kurz[wd(p)] : w.tage[wd(p)];
      case 'wann': return wannWort(n, p, w);
      case 'zeit': return zwei(p0.h) + ':' + zwei(p0.mi);
      case 'jahr': return String(p.y);
      case 'kw': return String(kw(p));
    }
    return m[0];
  }

  function ersetzen(text, k) {
    return String(text == null ? '' : text).replace(MARKE, function () { return wert(arguments, k); });
  }

  root.SfZeitwort = {
    WOERTER: WS, MARKE: MARKE, zwei: zwei, teile: teile, tagNr: tagNr, versetzt: versetzt, woerter: woerter,
    kurzDatum: kurzDatum, wannWort: wannWort, datumText: datumText, kw: kw, termin: termin, wert: wert, ersetzen: ersetzen,
  };
})(typeof window !== 'undefined' ? window : this);
