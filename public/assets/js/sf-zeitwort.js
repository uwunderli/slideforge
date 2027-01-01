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
 *   {countdown:HH:MM[|fmt]} {countdown:termin[|fmt]}  Countdown bis täglich HH:MM bzw. Beginn des Termins;
 *                                      fmt = mm:ss (Vorgabe) | hh:mm:ss | tage | min; nach Ablauf 60 Min. 00:00, dann nächster Tag
 *
 *   SfZeitwort.teile(tz, d)      → {y,m,t,h,mi,s,w} in der Zone tz (leer = Ortszeit des Browsers); w = 0 Sonntag
 *   SfZeitwort.woerter(roh)      → Wörter mit Vorgaben {jetzt,heute,morgen,uebermorgen,tage[7 ab Mo],kurz[7 ab Mo]}
 *   SfZeitwort.datumText(p, fmt, w) → 'lang' | 'kurz' | 'mittel'/'wochentag'
 *   SfZeitwort.termin(t, tz, w, jetzt) → {wann,zeit,ende,titel,ort,datum} oder null
 *   SfZeitwort.ersetzen(text, k) → Marken im Text ersetzt; k = {tz, w, jetzt, termin}
 *   SfZeitwort.MARKE             → RegExp (global) der Marken
 *   SfZeitwort.cdNormalize(c)    → Countdown-Einstellungen {ziel, datum, zeit, tage[], halten, format, vorlage, ende, endeText}
 *   SfZeitwort.countdown(c, tz, jetzt, termin) → Text (null = Feld leer); Datenfeld-Quelle «countdown» und Marke {countdown:…}
 */
(function (root) {
  'use strict';
  if (root.SfZeitwort) return;

  var WS = { jetzt: 'Jetzt', heute: 'Heute', morgen: 'Morgen', uebermorgen: 'Übermorgen',
    tage: ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'], kurz: ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] };
  var MO = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  var MARKE = /\{(?:termin\.(wann|zeit|ende|titel|ort|datum|beschreibung|tags|f\.[A-Za-z0-9_]{1,40})|(heute|wochentag|datum|wann|zeit|jahr|kw)(?::(lang|kurz|mittel))?(?::?([+-]\d{1,3}))?|countdown:(termin|[01]?\d:[0-5]\d|2[0-3]:[0-5]\d)(?:\|(mm:ss|hh:mm:ss|tage|min))?)\}/g;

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
      titel: String(t.titel || '').slice(0, 300), ort: String(t.ort || '').slice(0, 300), datum: datumText(pb, 'lang', w),
      beschreibung: String(t.beschreibung || '').slice(0, 1000), tags: String(t.tags || '').slice(0, 400), felder: t.felder && typeof t.felder === 'object' ? t.felder : {} };   // 4.67.3: «Sonntag, 10. Januar 2027» (vorher Kurzform «So 10.1.»)
  }

  /* ---------------------------------------------------------------- Countdown (4.17.0) */

  /** Uhrzeit nach Lab-Standard lesen: «800» → 08:00, «8» → 08:00, «8.5» / «8:05» → 08:05; '' = leer, null = ungültig. */
  function zeitLesen(roh) {
    var s = String(roh == null ? '' : roh).trim().replace(/[.,h ]/g, ':');
    if (s === '') return '';
    var m = /^(\d{1,2})(?::(\d{1,2}))?$/.exec(s) || /^(\d{1,2})(\d{2})$/.exec(s);
    if (!m) return null;
    var h = parseInt(m[1], 10), mi = m[2] ? parseInt(m[2], 10) : 0;
    if (h > 23 || mi > 59) return null;
    return zwei(h) + ':' + zwei(mi);
  }

  var CD_FORMATE = ['mmss', 'hhmmss', 'tage', 'minuten', 'vorlage'];
  function cdNormalize(c) {
    c = c && typeof c === 'object' ? c : {};
    var tage = [];
    (Array.isArray(c.tage) ? c.tage : []).forEach(function (t) { t = parseInt(t, 10); if (t >= 0 && t <= 6 && tage.indexOf(t) === -1) tage.push(t); });
    tage.sort();
    var halten = parseInt(c.halten, 10);
    var str = function (v, max) { return (typeof v === 'string' || typeof v === 'number') ? String(v).replace(/\r/g, '').slice(0, max) : ''; };
    return {
      ziel: ['fest', 'termin', 'taeglich'].indexOf(c.ziel) !== -1 ? c.ziel : 'taeglich',
      datum: /^\d{4}-\d{2}-\d{2}$/.test(String(c.datum || '')) ? String(c.datum) : '',
      zeit: zeitLesen(c.zeit) || '10:00',
      tage: tage,
      halten: isNaN(halten) ? 60 : Math.max(0, Math.min(1440, halten)),
      format: CD_FORMATE.indexOf(c.format) !== -1 ? c.format : 'hhmmss',
      vorlage: str(c.vorlage, 120),
      ende: ['text', 'null', 'aus'].indexOf(c.ende) !== -1 ? c.ende : 'null',
      endeText: str(c.endeText, 120),
    };
  }

  /** Wandzeit in der Zone tz → Millisekunden (zwei Annäherungen, sicher bei Sommerzeit). */
  function epoch(tz, y, m, t, h, mi) {
    var soll = Date.UTC(y, m - 1, t, h, mi), g = soll;
    for (var i = 0; i < 2; i++) {
      var p = teile(tz, new Date(g));
      g -= Date.UTC(p.y, p.m - 1, p.t, p.h, p.mi) - soll;
    }
    return g;
  }

  /** Ziel in ms oder null (fester Zeitpunkt ohne Datum, Termin fehlt). Täglich: nächster passender Tag, nach Ablauf `halten` Minuten noch dieser. */
  function cdZiel(c, tz, jetzt, termin) {
    var ms = jetzt.getTime();
    if (c.ziel === 'termin') {
      var b = termin && typeof termin === 'object' ? new Date(String(termin.beginn || '')) : null;
      return b && !isNaN(b.getTime()) ? b.getTime() : null;
    }
    var hm = c.zeit.split(':'), h = parseInt(hm[0], 10), mi = parseInt(hm[1], 10);
    if (c.ziel === 'fest') {
      var d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(c.datum);
      return d ? epoch(tz, +d[1], +d[2], +d[3], h, mi) : null;
    }
    var p0 = teile(tz, jetzt);
    for (var k = -1; k <= 8; k++) {
      var p = versetzt(p0, k);
      if (c.tage.length && c.tage.indexOf(wd(p)) === -1) continue;
      var z = epoch(tz, p.y, p.m, p.t, h, mi);
      if (z + c.halten * 60000 > ms) return z;
    }
    return null;
  }

  function cdText(c, s) {
    var t = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), sek = s % 60;
    if (c.format === 'mmss') return zwei(Math.floor(s / 60)) + ':' + zwei(sek);
    if (c.format === 'hhmmss') return zwei(Math.floor(s / 3600)) + ':' + zwei(m) + ':' + zwei(sek);
    if (c.format === 'tage') return (t ? t + (t === 1 ? ' Tag ' : ' Tage ') : '') + zwei(h) + ':' + zwei(m);
    if (c.format === 'minuten') return 'noch ' + Math.ceil(s / 60) + ' Min.';
    var v = c.vorlage || '{hh}:{mm}:{ss}';
    if (!/\{t\}/.test(v)) { h += t * 24; t = 0; }
    if (!/\{hh?\}/.test(v)) { m += h * 60; h = 0; }
    var w = { t: t, h: h, m: m, s: sek, hh: zwei(h), mm: zwei(m), ss: zwei(sek), gesamtmin: Math.ceil(s / 60) };
    return v.replace(/\{(t|h|m|s|hh|mm|ss|gesamtmin)\}/g, function (x, k) { return String(w[k]); });
  }

  /** Text des Countdowns; null = nichts zeigen (Ende «ausblenden» oder kein Ziel). Ende: «text» → endeText, «null» → Format mit 0. */
  function countdown(c, tz, jetzt, termin) {
    c = cdNormalize(c);
    jetzt = jetzt || new Date();
    var z = cdZiel(c, tz, jetzt, termin);
    if (z === null) return null;
    var s = Math.max(0, Math.ceil((z - jetzt.getTime()) / 1000));
    if (s > 0) return cdText(c, s);
    if (c.ende === 'aus') return null;
    if (c.ende === 'text') return c.endeText;
    return cdText(c, 0);
  }

  /** Wert einer Marke (Treffer von MARKE). k = {tz, w (aus woerter()), jetzt, termin}. */
  function wert(m, k) {
    k = k || {};
    var w = k.w || WS;
    if (m[5]) {
      var cf = { 'mm:ss': 'mmss', 'hh:mm:ss': 'hhmmss', tage: 'tage', min: 'minuten' }[m[6] || 'mm:ss'];
      var cv = countdown({ ziel: m[5] === 'termin' ? 'termin' : 'taeglich', zeit: m[5] === 'termin' ? '' : m[5], format: cf, ende: 'null', halten: 60 }, k.tz, k.jetzt, k.termin);
      return cv === null ? '' : cv;
    }
    if (m[1]) {
      var tw = termin(k.termin, k.tz, w, k.jetzt);
      if (!tw) return '';
      if (m[1].slice(0, 2) === 'f.') { var fv = tw.felder[m[1].slice(2).toUpperCase()]; return fv == null ? '' : String(fv).slice(0, 500); }
      return tw[m[1]] == null ? '' : tw[m[1]];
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

  /**
   * 4.26.0: Uhr zeichnen (Datenfeld «Uhr», Stil analog/studio) auf ein 2D-Canvas, mittig im Feld w×h (quadratisch, kleinere Seite).
   * Gleiche Geometrie wie die Uhren der Referenten-Ansicht (present.js/present.php): Studio = 60 Punkte im Ring (gerade Minute füllt,
   * ungerade leert im Uhrzeigersinn), Dreier-Marken bei 0/15/30/45, HH:MM in der Mitte; Analog = Ring, 12 Striche, Ziffern 1–12,
   * Stunden-/Minuten-/Sekundenzeiger. o = {stil, sek, farbe, akzent, schrift | schriftCss}; p = {h, mi, s} (SfZeitwort.teile).
   */
  function uhrZeichnen(c, w, h, p, o) {
    var gr = Math.min(w, h), x0 = (w - gr) / 2, y0 = (h - gr) / 2, farbe = o.farbe || '#ffffff', akz = o.akzent || '#e53935';
    var schrift = o.schriftCss || ("'" + (o.schrift || 'sans-serif') + "', sans-serif");
    c.save();
    c.translate(x0, y0);
    var i, a;
    if (o.stil === 'studio') {
      var k = gr / 200;
      c.scale(k, k);
      var fuellt = (p.mi % 2) === 0;
      for (i = 0; i < 60; i++) {
        a = (i / 60) * 2 * Math.PI - Math.PI / 2;
        var an = fuellt ? i < p.s : i >= p.s;
        c.beginPath();
        c.arc(100 + 79 * Math.cos(a), 100 + 79 * Math.sin(a), 2.35, 0, 2 * Math.PI);
        c.globalAlpha = an ? 1 : 0.22;
        c.fillStyle = akz;
        c.fill();
      }
      c.globalAlpha = 1;
      [0, 15, 30, 45].forEach(function (t) {
        var b = (t / 60) * 2 * Math.PI - Math.PI / 2, bx = 100 + 90 * Math.cos(b), by = 100 + 90 * Math.sin(b), tg = b + Math.PI / 2;
        [-3.2, 0, 3.2].forEach(function (sp) {
          c.beginPath();
          c.arc(bx + Math.cos(tg) * sp, by + Math.sin(tg) * sp, 2.55, 0, 2 * Math.PI);
          c.fillStyle = akz;
          c.fill();
        });
      });
      c.fillStyle = akz;
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      var txt = zwei(p.h) + ':' + zwei(p.mi) + (o.sek ? ':' + zwei(p.s) : '');
      c.font = '700 ' + (o.sek ? 30 : 42) + 'px ' + schrift;
      c.fillText(txt, 100, 101);
    } else {
      var q = gr / 100;
      c.scale(q, q);
      c.strokeStyle = farbe;
      c.lineWidth = 2;
      c.beginPath(); c.arc(50, 50, 46, 0, 2 * Math.PI); c.stroke();
      c.lineCap = 'round';
      for (i = 0; i < 12; i++) {
        a = (i / 12) * 2 * Math.PI - Math.PI / 2;
        c.lineWidth = 1.5;
        c.beginPath(); c.moveTo(50 + 40 * Math.cos(a), 50 + 40 * Math.sin(a)); c.lineTo(50 + 44 * Math.cos(a), 50 + 44 * Math.sin(a)); c.stroke();
      }
      c.fillStyle = farbe;
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.font = '600 7.5px ' + schrift;
      for (i = 1; i <= 12; i++) {
        a = (i / 12) * 2 * Math.PI - Math.PI / 2;
        c.fillText(String(i), 50 + 34 * Math.cos(a), 50 + 34 * Math.sin(a));
      }
      var zeiger = function (grad, laenge, hinten, breite, f) {
        var r = (grad - 90) * Math.PI / 180;
        c.strokeStyle = f; c.lineWidth = breite;
        c.beginPath(); c.moveTo(50 - hinten * Math.cos(r), 50 - hinten * Math.sin(r)); c.lineTo(50 + laenge * Math.cos(r), 50 + laenge * Math.sin(r)); c.stroke();
      };
      zeiger(((p.h % 12) + p.mi / 60) * 30, 20, 0, 3.5, farbe);
      zeiger((p.mi + p.s / 60) * 6, 28, 0, 2.5, farbe);
      if (o.sek) zeiger(p.s * 6, 36, 4, 1.2, akz);
      c.beginPath(); c.arc(50, 50, 2.5, 0, 2 * Math.PI); c.fillStyle = o.sek ? akz : farbe; c.fill();
    }
    c.restore();
  }

  root.SfZeitwort = {
    WOERTER: WS, MARKE: MARKE, zwei: zwei, teile: teile, tagNr: tagNr, versetzt: versetzt, woerter: woerter,
    kurzDatum: kurzDatum, wannWort: wannWort, datumText: datumText, kw: kw, termin: termin, wert: wert, ersetzen: ersetzen,
    zeitLesen: zeitLesen, cdNormalize: cdNormalize, countdown: countdown, uhrZeichnen: uhrZeichnen,
  };
})(typeof window !== 'undefined' ? window : this);
