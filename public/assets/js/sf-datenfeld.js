/**
 * SfDatenfeld — Datenfeld im Editor (4.15.0, SignForge G5): Modell normalisieren, Vorgaben, Uhr/Datum im Browser,
 * Eigenschaften (Reiter Format › Quelle | Format).
 *
 * normalize()/formatNormalize() sind GLEICH aufgebaut wie Datenfeld::normalize/formatNormalize (src/Datenfeld.php) — wer hier
 * ändert, ändert dort mit. Daten (Termine, Geburtstage, Wetter) holt nur der Server (api.php datenfeld_daten); hier nur Anzeige.
 * Alle Werte aus Nutzer/API gehen durch esc(); Listen von OfficeForge zeigen nur, was OfficeForge für die Person liefert.
 *
 *   SfDatenfeld.normalize(df)            → {quelle, termine, geburtstage, uhr, datum, wetter, leerText, takt}
 *   SfDatenfeld.formatNormalize(f)       → {schrift, groesse, farbe, fett, kursiv, ausrichtung, vertikal, zeilenabstand}
 *   SfDatenfeld.create()                 → {df, dfFormat} für ein neues Objekt
 *   SfDatenfeld.lokal(df)                → Zeilen für Uhr/Datum und die Beispiel-Vorschau der Quelle «termin» (sonst null)
 *
 * Quelle «termin» (4.16.0, «Termin dieses Eintrags»): Den Termin liefert auf dem Bildschirm SignForge (Gastgeber); hier nur Vorlage und
 * Beispiel (morgen 19:30 «BibleStudy»). terminZeilen() nimmt seit 4.17.0 SfZeitwort.termin() (sf-zeitwort.js), dieselbe Rechnung wie Datenfeld::runtimeJs.
 *   SfDatenfeld.panel(host, d, ctx)      → Eigenschaften zeichnen und verdrahten (d = {df, dfFormat})
 *   SfDatenfeld.status(host, status)     → nur die Statuszeile erneuern
 */
(function () {
  'use strict';

  var QUELLEN = [['termine', 'Termine (OfficeForge-Kalender)'], ['geburtstage', 'Geburtstage (Adressbuch)'], ['uhr', 'Uhr'], ['datum', 'Datum'], ['wetter', 'Wetter'], ['termin', 'Termin dieses Eintrags (SignForge)'], ['countdown', 'Countdown']];
  var TERMIN_VORLAGE = '{wann} {zeit} · {titel}';
  var PLATZHALTER = [['wann', 'Jetzt, Heute, Morgen, Übermorgen, Wochentag oder Kurzdatum'], ['zeit', 'Beginn HH:MM (ganztägig leer)'],
    ['ende', 'Ende HH:MM (ganztägig leer)'], ['titel', 'Titel des Termins'], ['ort', 'Ort des Termins'], ['datum', 'Kurzdatum, z. B. «Do 4.12.»']];
  var MIT_DATEN = ['termine', 'geburtstage', 'wetter'];
  var FORMAT_STANDARD = { schrift: 'Open Sans', groesse: 48, farbe: '#ffffff', fett: false, kursiv: false, ausrichtung: 'links', vertikal: 'oben', zeilenabstand: 120 };
  var SUBTABS = [['quelle', 'Quelle'], ['format', 'Format']];
  var subtab = 'quelle';
  try { if (localStorage.getItem('sf_df_subtab') === 'format') subtab = 'format'; } catch (e) { /* ohne Speicher */ }
  var kalenderCache = null;
  var buecherCache = null;
  var orteTreffer = null;

  /* ------------------------------------------------------------ Normalisieren (wie PHP) */

  function zahl(v, def, min, max) {
    var n = (v === '' || v === null || v === undefined || isNaN(Number(v))) ? def : Math.round(Number(v));
    return Math.max(min, Math.min(max, n));
  }
  function text(v, max) {
    return (typeof v === 'string' || typeof v === 'number') ? String(v).trim().slice(0, max) : '';
  }
  function wahl(v, erlaubt, def) {
    return erlaubt.indexOf(v) !== -1 ? v : def;
  }
  function idListe(v) {
    var aus = [];
    (Array.isArray(v) ? v : []).forEach(function (id) {
      if (typeof id === 'string' && /^[A-Za-z0-9._:@+-]{1,128}$/.test(id) && aus.indexOf(id) === -1 && aus.length < 30) aus.push(id);
    });
    return aus;
  }
  function koordinate(v, max) {
    if (v === null || v === undefined || v === '' || isNaN(Number(v))) return null;
    var f = Number(v);
    return f >= -max && f <= max ? Math.round(f * 10000) / 10000 : null;
  }

  function normalize(df) {
    var d = df && typeof df === 'object' ? df : {};
    var t = d.termine || {}, g = d.geburtstage || {}, u = d.uhr || {}, da = d.datum || {}, w = d.wetter || {}, te = d.termin || {};
    var vorlage = (typeof te.vorlage === 'string' || typeof te.vorlage === 'number') ? String(te.vorlage).replace(/\r/g, '').slice(0, 300) : '';
    var lat = koordinate(w.lat, 90), lon = koordinate(w.lon, 180);
    if (lat === null || lon === null) { lat = null; lon = null; }
    return {
      quelle: wahl(d.quelle, QUELLEN.map(function (q) { return q[0]; }), 'uhr'),
      termine: {
        kalender: idListe(t.kalender),
        zeitraum: wahl(t.zeitraum, ['heute', 'woche', 'tage'], 'heute'),
        tage: zahl(t.tage, 7, 1, 60),
        anzahl: zahl(t.anzahl, 5, 1, 30),
        darstellung: wahl(t.darstellung, ['liste', 'naechster'], 'liste'),
      },
      geburtstage: {
        buecher: idListe(g.buecher),
        zeitraum: wahl(g.zeitraum, ['heute', 'woche'], 'heute'),
        format: wahl(g.format, ['voll', 'vorname'], 'voll'),
      },
      uhr: { sekunden: !!u.sekunden, stil: wahl(u.stil, ['digital', 'analog', 'studio'], 'digital'), akzent: /^#[0-9a-f]{6}$/.test(String(u.akzent || '').trim().toLowerCase()) ? String(u.akzent).trim().toLowerCase() : '#e53935' },
      datum: { format: wahl(da.format, ['lang', 'kurz', 'wochentag'], 'lang') },
      wetter: {
        ort: text(w.ort, 120), lat: lat, lon: lon,
        tag: wahl(w.tag, ['heute', 'morgen'], 'heute'),
        symbol: Object.prototype.hasOwnProperty.call(w, 'symbol') ? !!w.symbol : true,
        ortZeigen: !!w.ortZeigen,
      },
      termin: { vorlage: vorlage.trim() !== '' ? vorlage : TERMIN_VORLAGE },
      countdown: Z.cdNormalize(d.countdown),   // 4.17.0, gleich wie Datenfeld::cdNormalize
      leerText: text(d.leerText, 120),
      takt: zahl(d.takt, 5, 1, 1440),
    };
  }

  function formatNormalize(f) {
    f = f && typeof f === 'object' ? f : {};
    var s = FORMAT_STANDARD;
    var schrift = text(f.schrift, 60);
    var farbe = typeof f.farbe === 'string' ? f.farbe.trim().toLowerCase() : '';
    return {
      schrift: /^[A-Za-z0-9 \-]{1,60}$/.test(schrift) ? schrift : s.schrift,
      groesse: zahl(f.groesse, s.groesse, 8, 400),
      farbe: /^#[0-9a-f]{6}$/.test(farbe) ? farbe : s.farbe,
      fett: !!f.fett,
      kursiv: !!f.kursiv,
      ausrichtung: wahl(f.ausrichtung, ['links', 'mitte', 'rechts'], 'links'),
      vertikal: wahl(f.vertikal, ['oben', 'mitte', 'unten'], 'oben'),
      zeilenabstand: zahl(f.zeilenabstand, s.zeilenabstand, 80, 300),
    };
  }

  function create() {
    return { df: normalize({ quelle: 'uhr' }), dfFormat: formatNormalize({}) };
  }

  /* ------------------------------------------------------------ Uhr/Datum im Browser (wie Datenfeld::runtimeJs) */

  /* 4.17.0: Rechnung aus der gemeinsamen Datei sf-zeitwort.js (SfZeitwort), gleich wie Datenfeld::runtimeJs und das Dynamische Textfeld. */
  var Z = window.SfZeitwort;
  /** Wörter aus den Einstellungen (editor.php → SF_BOOTSTRAP.dfWoerter), sonst Vorgabe. */
  function woerter() {
    return Z.woerter(window.SF_BOOTSTRAP && window.SF_BOOTSTRAP.dfWoerter);
  }
  /** Zeilen aus Termin {titel, beginn, ende, ort, ganztag} + Vorlage (Ortszeit des Browsers; auf dem Bildschirm: Zone des Servers). */
  function terminZeilen(t, vorlage, w, jetzt) {
    var v = Z.termin(t, '', w, jetzt);
    if (!v) return [];
    return String(vorlage || '').replace(/\{(wann|zeit|ende|titel|ort|datum)\}/g, function (m, k) { return v[k]; }).split('\n')
      .map(function (x) { return x.replace(/[ \t]{2,}/g, ' ').trim(); }).filter(function (x) { return x !== ''; }).slice(0, 60);
  }
  /** Beispieltermin für die Vorschau: morgen 19:30–21:00 «BibleStudy». */
  function beispielTermin() {
    var b = new Date(); b.setDate(b.getDate() + 1); b.setHours(19, 30, 0, 0);
    var e = new Date(b.getTime()); e.setHours(21, 0, 0, 0);
    return { titel: 'BibleStudy', beginn: b.toISOString(), ende: e.toISOString(), ort: 'Kirchgemeindehaus', ganztag: false };
  }

  function lokal(df) {
    var d = normalize(df), t = new Date(), p = Z.teile('', t);
    if (d.quelle === 'termin') return terminZeilen(beispielTermin(), d.termin.vorlage, woerter(), t);
    if (d.quelle === 'countdown') {
      var cv = Z.countdown(d.countdown, '', t, beispielTermin());
      return cv === null || cv === '' ? [] : [cv];
    }
    if (d.quelle === 'uhr') return [Z.zwei(p.h) + ':' + Z.zwei(p.mi) + (d.uhr.sekunden ? ':' + Z.zwei(p.s) : '')];
    if (d.quelle !== 'datum') return null;
    return [Z.datumText(p, d.datum.format)];
  }

  /* ------------------------------------------------------------ Bausteine (wie sf-kalender.js) */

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
  /** Feld mit Erklärung nur im Mouseover (Urs 29.11. «UI beachten!»). */
  function mitTitel(html, titel) {
    return titel ? html.replace('<label ', '<label title="' + esc(titel) + '" ') : html;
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
  function hinweis(inhalt, fehler) {
    return '<div class="props-video-note"' + (fehler ? ' style="color:var(--danger);"' : '') + '>' + esc(inhalt) + '</div>';
  }

  function statusHtml(st) {
    st = st || {};
    if (st.laedt) return '<span>Wird geladen …</span>';
    var html = st.stand ? '<span>' + esc('Stand ' + st.stand) + '</span>' : '';
    if (st.fehler) html += (html ? '<br>' : '') + '<span style="color:var(--danger);">' + esc(st.fehler) + '</span>';
    return html || '<span>Noch nicht geladen.</span>';
  }

  /** Auswahl-Liste (Kalender/Adressbücher) als Schalter; cache = {liste, fehler} oder null (lädt). */
  function auswahlHtml(cache, gewaehlt, attr, leerText, ctx, label) {
    var h = '<div role="group" aria-label="' + esc(label) + '">';
    if (!cache) {
      h += hinweis('Wird geladen …');
    } else if (cache.fehler && !cache.liste.length) {
      h += hinweis(cache.fehler, true);
    } else if (!cache.liste.length) {
      h += hinweis(leerText);
    } else {
      cache.liste.forEach(function (c, i) {
        h += ctx.toggleRow(attr + '="' + esc(c.id) + '" id="df_' + attr.replace(/^data-/, '').replace(/-/g, '_') + '_' + i + '"', gewaehlt.indexOf(c.id) !== -1, c.label);
      });
    }
    // Gewählte, die die Person (nicht mehr) sieht: bleiben im Objekt, werden als Hinweis genannt.
    if (cache && cache.liste) {
      var fehlt = gewaehlt.filter(function (id) { return !cache.liste.some(function (c) { return c.id === id; }); });
      if (fehlt.length) h += hinweis(fehlt.length === 1 ? '1 gewählter Eintrag ist für dich nicht sichtbar.' : fehlt.length + ' gewählte Einträge sind für dich nicht sichtbar.');
    }
    return h + '</div>';
  }

  function quelleHtml(d, ctx) {
    var df = d.df;
    var h = feldSelect('df_quelle', 'Quelle', QUELLEN, df.quelle);
    if (df.quelle === 'termine') {
      h += kopf('Kalender');
      h += auswahlHtml(kalenderCache, df.termine.kalender, 'data-df-kal', 'Keine Kalender in OfficeForge sichtbar.', ctx, 'Kalender');
      h += feldSelect('df_tZeitraum', 'Zeitraum', [['heute', 'Heute'], ['woche', 'Diese Woche'], ['tage', 'Nächste … Tage']], df.termine.zeitraum);
      if (df.termine.zeitraum === 'tage') h += feldZahl('df_tTage', 'Anzahl Tage', df.termine.tage, 1, 60);
      h += feldSelect('df_tDarstellung', 'Darstellung', [['liste', 'Liste («Mi 19:30 Titel»)'], ['naechster', 'Nächster Termin']], df.termine.darstellung);
      if (df.termine.darstellung === 'liste') h += feldZahl('df_tAnzahl', 'Höchstens … Termine', df.termine.anzahl, 1, 30);
    } else if (df.quelle === 'geburtstage') {
      h += kopf('Adressbücher');
      h += auswahlHtml(buecherCache, df.geburtstage.buecher, 'data-df-buch', 'Keine Adressbücher in OfficeForge sichtbar.', ctx, 'Adressbücher');
      h += feldSelect('df_gZeitraum', 'Zeitraum', [['heute', 'Heute'], ['woche', 'Diese Woche']], df.geburtstage.zeitraum);
      h += feldSelect('df_gFormat', 'Name', [['voll', 'Vorname Name'], ['vorname', 'Nur Vorname']], df.geburtstage.format);
      h += '<div class="props-video-note" role="note" style="color:var(--warning, var(--danger));">'
        + esc('Geburtstage werden auf Bildschirmen öffentlich gezeigt. Achte darauf, dass die Personen damit einverstanden sind.') + '</div>';
    } else if (df.quelle === 'uhr') {
      h += feldSelect('df_uStil', 'Darstellung', [['digital', 'Digital'], ['analog', 'Analog'], ['studio', 'Studiouhr']], df.uhr.stil);
      h += ctx.toggleRow('id="df_uSekunden"', df.uhr.sekunden, df.uhr.stil === 'analog' ? 'Sekundenzeiger' : 'Sekunden zeigen');
      if (df.uhr.stil !== 'digital') h += feldFarbe('df_uAkzent', df.uhr.stil === 'studio' ? 'Farbe Ring und Ziffern' : 'Farbe Sekundenzeiger', df.uhr.akzent);
      h += hinweis(df.uhr.stil === 'digital' ? '24-Stunden-Anzeige (HH:MM), läuft auf dem Bildschirm selbst weiter.'
        : (df.uhr.stil === 'analog' ? 'Zifferblatt, Striche und Zeiger in der Schriftfarbe (Reiter Format); läuft auf dem Bildschirm selbst weiter.'
          : 'Wie die Studiouhr der Referenten-Ansicht: Ring mit 60 Punkten, Zeit in der Mitte; läuft auf dem Bildschirm selbst weiter.'));
    } else if (df.quelle === 'datum') {
      h += feldSelect('df_dFormat', 'Format', [['lang', 'Lang (Sonntag, 29. November 2026)'], ['kurz', 'Kurz (29.11.2026)'], ['wochentag', 'Mit Wochentag (So, 29.11.)']], df.datum.format);
    } else if (df.quelle === 'termin') {
      h += '<div><label for="df_teVorlage" title="' + esc('Text kommt vom Termin des Ablauf-Eintrags in SignForge. Die Vorschau zeigt einen Beispieltermin (morgen 19:30 «BibleStudy»).') + '">Vorlage</label><textarea id="df_teVorlage" class="props-text-autoheight" rows="2" maxlength="300" spellcheck="false"'
        + ' placeholder="' + esc(TERMIN_VORLAGE) + '">' + esc(df.termin.vorlage) + '</textarea></div>';
      h += '<div role="group" aria-label="Platzhalter einfügen" title="' + esc('Die Wörter für {wann} und {datum} (Jetzt, Heute, Morgen, Wochentage) pflegt ein Admin unter Einstellungen › Allgemein.') + '" style="display:flex; flex-wrap:wrap; gap:4px; margin-top:6px;">';
      PLATZHALTER.forEach(function (p) {
        h += knopf('df_tePh_' + p[0], '{' + p[0] + '}', ' data-df-ph="' + esc(p[0]) + '" title="' + esc('{' + p[0] + '}: ' + p[1]) + '"');
      });
      h += '</div>';
      h += kopf('Wiedergabe');
      h += feldZahl('df_takt', 'Termin neu laden alle … Minuten', df.takt, 1, 1440);
    } else if (df.quelle === 'countdown') {
      h += cdHtml(df.countdown, df.takt);
    } else if (df.quelle === 'wetter') {
      h += kopf('Ort');
      h += hinweis(df.wetter.lat !== null ? 'Gewählt: ' + (df.wetter.ort || (df.wetter.lat + ', ' + df.wetter.lon)) : 'Noch kein Ort gewählt.', df.wetter.lat === null);
      h += '<div style="display:flex; gap:6px; align-items:flex-end;">'
        + '<div style="flex:1;"><label for="df_wOrt">Ort suchen</label><input type="text" id="df_wOrt" value="" placeholder="z. B. Biel" autocomplete="off" spellcheck="false"></div>'
        + knopf('df_wSuchen', 'Suchen') + '</div>';
      if (orteTreffer) {
        if (orteTreffer.fehler) h += hinweis(orteTreffer.fehler, true);
        else if (!orteTreffer.orte.length) h += hinweis('Kein Ort gefunden.');
        else {
          h += '<div role="group" aria-label="Gefundene Orte" style="display:flex; flex-direction:column; gap:4px; margin-top:6px;">';
          orteTreffer.orte.forEach(function (o, i) {
            h += knopf('df_wTreffer_' + i, o.name + (o.zusatz ? ' (' + o.zusatz + ')' : ''), ' data-df-ort="' + i + '" style="justify-content:flex-start;"');
          });
          h += '</div>';
        }
      }
      h += feldSelect('df_wTag', 'Tag', [['heute', 'Heute (jetzt)'], ['morgen', 'Morgen']], df.wetter.tag);
      h += ctx.toggleRow('id="df_wSymbol"', df.wetter.symbol, 'Wettersymbol zeigen');
      h += ctx.toggleRow('id="df_wOrtZeigen"', df.wetter.ortZeigen, 'Ort zeigen');
      h += hinweis('Wetterdaten: Open-Meteo (open-meteo.com), alle 30 Minuten.');
    }
    if (MIT_DATEN.indexOf(df.quelle) !== -1) {
      h += kopf('Wiedergabe');
      h += feldText('df_leerText', 'Text ohne Daten', df.leerText, ' placeholder="z. B. Heute keine Termine"');
      h += feldZahl('df_takt', 'Neu laden alle … Minuten', df.takt, 1, 1440);
      if (df.quelle !== 'wetter') {
        h += hinweis('Die Vorschau zeigt, was du sehen darfst. Auf Bildschirmen holt SignForge die Daten mit den Rechten, mit denen es die Präsentation liest.');
      }
      h += '<div style="display:flex; gap:6px; margin-top:8px;">' + knopf('df_aktualisieren', 'Aktualisieren', ' style="flex:1;"') + '</div>';
      h += '<div class="props-video-note" id="df_status" aria-live="polite">' + statusHtml(ctx.status) + '</div>';
    }
    return h;
  }

  /* ------------------------------------------------------------ Countdown (4.17.0) */
  var CD_ZIELE = [['taeglich', 'Täglich um …'], ['fest', 'Fester Zeitpunkt'], ['termin', 'Beginn des Termins']];
  var CD_FORMATE = [['hhmmss', 'hh:mm:ss'], ['mmss', 'mm:ss'], ['tage', 'T Tage hh:mm'], ['minuten', 'noch 5 Min.'], ['vorlage', 'Eigene Vorlage']];
  var CD_ENDE = [['null', '00:00 stehen lassen'], ['text', 'Text anzeigen'], ['aus', 'Feld ausblenden']];
  var WT_KURZ = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
  function datumAnzeige(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    return m ? m[3] + '.' + m[2] + '.' + m[1] : '';
  }
  function cdHtml(c, takt) {
    var h = mitTitel(feldSelect('df_cZiel', 'Ziel', CD_ZIELE, c.ziel),
      'Täglich: nach Ablauf und Haltezeit zählt es zum nächsten gewählten Tag. Termin: Beginn des Termins dieses Ablauf-Eintrags in SignForge (Vorschau: Beispieltermin morgen 19:30).');
    if (c.ziel === 'fest') {
      h += '<div class="sf-ws-paar">'
        + '<div><label for="df_cDatum">Datum</label><input type="text" id="df_cDatum" value="' + esc(datumAnzeige(c.datum)) + '" autocomplete="off" spellcheck="false" inputmode="numeric"></div>'
        + '<div><label for="df_cZeit" title="z. B. 800 → 08:00">Uhrzeit</label><input type="text" id="df_cZeit" value="' + esc(c.zeit) + '" placeholder="HH:MM" autocomplete="off" spellcheck="false" inputmode="numeric"></div>'
        + '</div>';
    } else if (c.ziel === 'taeglich') {
      h += '<div><label for="df_cZeit" title="z. B. 1000 → 10:00">Uhrzeit</label><input type="text" id="df_cZeit" value="' + esc(c.zeit) + '" placeholder="HH:MM" autocomplete="off" spellcheck="false" inputmode="numeric"></div>';
      h += '<div class="options-subtitle" title="Keiner gewählt = jeden Tag">Wochentage</div><div class="sf-dyn-knoepfe" role="group" aria-label="Wochentage">';
      WT_KURZ.forEach(function (n, i) {
        var an = c.tage.indexOf(i) !== -1;
        h += '<button type="button" class="format-toggle-btn' + (an ? ' active' : '') + '" data-df-tag="' + i + '" aria-pressed="' + (an ? 'true' : 'false') + '">' + esc(n) + '</button>';
      });
      h += '</div>';
      h += mitTitel(feldZahl('df_cHalten', 'Nach Ablauf halten (Min.)', c.halten, 0, 1440), 'So lange bleibt das Ende stehen, dann zählt es zum nächsten Tag.');
    } else {
      h += mitTitel(feldZahl('df_takt', 'Termin neu laden alle … Minuten', takt, 1, 1440), 'Der Termin kommt vom SignForge-Bildschirm.');
    }
    h += feldSelect('df_cFormat', 'Format', CD_FORMATE, c.format);
    if (c.format === 'vorlage') {
      h += mitTitel(feldText('df_cVorlage', 'Vorlage', c.vorlage, ' maxlength="120" placeholder="{t} Tage {hh}:{mm}:{ss}" spellcheck="false"'),
        'Platzhalter: {t} Tage, {h} {m} {s} Stunden/Minuten/Sekunden, {hh} {mm} {ss} zweistellig, {gesamtmin} alle Minuten. Ohne {t} zählen die Tage in die Stunden.');
    }
    h += feldSelect('df_cEnde', 'Bei 0', CD_ENDE, c.ende);
    if (c.ende === 'text') h += feldText('df_cEndeText', 'Text bei 0', c.endeText, ' maxlength="120" placeholder="Jetzt geht\'s los"');
    return h;
  }

  function formatHtml(d, ctx) {
    var f = d.dfFormat;
    var fonts = (ctx.fonts || ['Open Sans']).slice();
    if (fonts.indexOf(f.schrift) === -1) fonts.push(f.schrift);
    var h = kopf('Schrift');
    h += '<div><label for="df_schrift">Schrift</label><select id="df_schrift">' + fonts.map(function (n) { return opt(n, n, f.schrift); }).join('') + '</select></div>';
    h += feldZahl('df_groesse', 'Grösse', f.groesse, 8, 400);
    h += feldFarbe('df_farbe', 'Schriftfarbe', f.farbe);
    h += ctx.toggleRow('id="df_fett"', f.fett, 'Fett');
    h += ctx.toggleRow('id="df_kursiv"', f.kursiv, 'Kursiv');
    h += kopf('Absatz');
    h += feldSelect('df_ausrichtung', 'Ausrichtung', [['links', 'Links'], ['mitte', 'Mitte'], ['rechts', 'Rechts']], f.ausrichtung);
    h += feldSelect('df_vertikal', 'Vertikal', [['oben', 'Oben'], ['mitte', 'Mitte'], ['unten', 'Unten']], f.vertikal);
    h += feldZahl('df_zeilenabstand', 'Zeilenabstand (%)', f.zeilenabstand, 80, 300);
    return h;
  }

  function listeLaden(art, ctx, host, d) {
    var holen = art === 'kal' ? ctx.kalenderListe : ctx.buecherListe;
    if (!holen) return;
    holen().then(function (r) {
      var c = { liste: (art === 'kal' ? r.kalender : r.buecher) || [], fehler: r.fehler || '' };
      if (art === 'kal') kalenderCache = c; else buecherCache = c;
    }, function (e) {
      var c = { liste: [], fehler: (e && e.message) || 'OfficeForge ist nicht erreichbar.' };
      if (art === 'kal') kalenderCache = c; else buecherCache = c;
    }).then(function () { if (host.isConnected) panel(host, d, ctx); });
  }

  function panel(host, d0, ctx) {
    if (!host) return;
    var d = { df: normalize(d0 && d0.df), dfFormat: formatNormalize(d0 && d0.dfFormat) };
    var tabs = '<div class="props-pos-subtabs" role="tablist" aria-label="Datenfeld">'
      + SUBTABS.map(function (t) {
        var an = t[0] === subtab;
        return '<button type="button" class="props-pos-subtab' + (an ? ' active' : '') + '" role="tab" id="dfTab_' + t[0] + '" data-df-subtab="' + t[0]
          + '" aria-selected="' + (an ? 'true' : 'false') + '" aria-controls="dfTabPanel" tabindex="' + (an ? '0' : '-1') + '">' + esc(t[1]) + '</button>';
      }).join('') + '</div>';
    host.innerHTML = tabs + '<div class="props-table-fields" id="dfTabPanel" role="tabpanel" aria-labelledby="dfTab_' + subtab + '">'
      + (subtab === 'quelle' ? quelleHtml(d, ctx) : formatHtml(d, ctx)) + '</div>';

    if (subtab === 'quelle' && d.df.quelle === 'termine' && !kalenderCache) listeLaden('kal', ctx, host, d);
    if (subtab === 'quelle' && d.df.quelle === 'geburtstage' && !buecherCache) listeLaden('buch', ctx, host, d);
    if (subtab === 'format' && window.SfFontSelect && ctx.fontAttach) ctx.fontAttach(host.querySelector('#df_schrift'));
    var datumFeld = host.querySelector('#df_cDatum');
    if (datumFeld && window.HubDatePicker && window.HubDatePicker.bindField) {
      window.HubDatePicker.bindField(datumFeld, { onChange: function (iso) { setzeDf(function (n) { n.countdown.datum = iso; }, false); } });
    }

    function setzeDf(fn, neuAufbau) {
      var neu = normalize(JSON.parse(JSON.stringify(d.df)));
      fn(neu);
      d.df = normalize(neu);
      ctx.apply(d.df, d.dfFormat);
      if (neuAufbau) panel(host, d, ctx);
    }
    function setzeF(fn) {
      var neu = formatNormalize(JSON.parse(JSON.stringify(d.dfFormat)));
      fn(neu);
      d.dfFormat = formatNormalize(neu);
      ctx.apply(d.df, d.dfFormat);
    }
    function wert(id) { var el = host.querySelector('#' + id); return el ? el.value : ''; }

    var leiste = host.querySelector('[role="tablist"]');
    leiste.addEventListener('click', function (e) {
      var b = e.target.closest('[data-df-subtab]');
      if (!b) return;
      subtab = b.dataset.dfSubtab;
      try { localStorage.setItem('sf_df_subtab', subtab); } catch (err) { /* ohne Speicher */ }
      panel(host, d, ctx);
      var neu = host.querySelector('[data-df-subtab="' + subtab + '"]');
      if (neu) neu.focus();
    });
    leiste.addEventListener('keydown', function (e) {
      if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
      e.preventDefault();
      var ids = SUBTABS.map(function (t) { return t[0]; });
      var i = ids.indexOf(subtab);
      i = e.key === 'Home' ? 0 : e.key === 'End' ? ids.length - 1 : (i + (e.key === 'ArrowRight' ? 1 : ids.length - 1)) % ids.length;
      host.querySelector('[data-df-subtab="' + ids[i] + '"]').click();
    });

    var feld = host.querySelector('#dfTabPanel');
    var DF = {
      df_quelle: [function (n) { n.quelle = wert('df_quelle'); orteTreffer = null; }, true],
      df_tZeitraum: [function (n) { n.termine.zeitraum = wert('df_tZeitraum'); }, true],
      df_tTage: [function (n) { n.termine.tage = wert('df_tTage'); }, false],
      df_tDarstellung: [function (n) { n.termine.darstellung = wert('df_tDarstellung'); }, true],
      df_tAnzahl: [function (n) { n.termine.anzahl = wert('df_tAnzahl'); }, false],
      df_gZeitraum: [function (n) { n.geburtstage.zeitraum = wert('df_gZeitraum'); }, false],
      df_gFormat: [function (n) { n.geburtstage.format = wert('df_gFormat'); }, false],
      df_dFormat: [function (n) { n.datum.format = wert('df_dFormat'); }, false],
      df_uStil: [function (n) { n.uhr.stil = wert('df_uStil'); }, true],
      df_wTag: [function (n) { n.wetter.tag = wert('df_wTag'); }, false],
      df_leerText: [function (n) { n.leerText = wert('df_leerText'); }, false],
      df_takt: [function (n) { n.takt = wert('df_takt'); }, false],
      df_teVorlage: [function (n) { n.termin.vorlage = wert('df_teVorlage'); }, false],
      df_cZiel: [function (n) { n.countdown.ziel = wert('df_cZiel'); }, true],
      df_cHalten: [function (n) { n.countdown.halten = wert('df_cHalten'); }, false],
      df_cFormat: [function (n) { n.countdown.format = wert('df_cFormat'); }, true],
      df_cVorlage: [function (n) { n.countdown.vorlage = wert('df_cVorlage'); }, false],
      df_cEnde: [function (n) { n.countdown.ende = wert('df_cEnde'); }, true],
      df_cEndeText: [function (n) { n.countdown.endeText = wert('df_cEndeText'); }, false],
    };
    var DF_SCHALTER = {
      df_uSekunden: function (n, an) { n.uhr.sekunden = an; },
      df_wSymbol: function (n, an) { n.wetter.symbol = an; },
      df_wOrtZeigen: function (n, an) { n.wetter.ortZeigen = an; },
    };
    var F = {
      df_schrift: function (n) { n.schrift = wert('df_schrift'); },
      df_groesse: function (n) { n.groesse = wert('df_groesse'); },
      df_ausrichtung: function (n) { n.ausrichtung = wert('df_ausrichtung'); },
      df_vertikal: function (n) { n.vertikal = wert('df_vertikal'); },
      df_zeilenabstand: function (n) { n.zeilenabstand = wert('df_zeilenabstand'); },
    };

    feld.addEventListener('change', function (e) {
      var el = e.target, id = el.id || '';
      if (el.dataset.dfKal || el.dataset.dfBuch) {
        var kid = el.dataset.dfKal || el.dataset.dfBuch, kal = !!el.dataset.dfKal;
        return setzeDf(function (n) {
          var l = kal ? n.termine.kalender : n.geburtstage.buecher;
          l = l.filter(function (x) { return x !== kid; });
          if (el.checked) l.push(kid);
          if (kal) n.termine.kalender = l; else n.geburtstage.buecher = l;
        }, false);
      }
      if (DF_SCHALTER[id]) return setzeDf(function (n) { DF_SCHALTER[id](n, !!el.checked); }, false);
      if (id === 'df_cDatum') return;   // über HubDatePicker.bindField
      if (id === 'df_cZeit') {
        var z = Z.zeitLesen(el.value);
        el.classList.toggle('is-invalid', z === null || z === '');
        if (z === null || z === '') { el.setAttribute('aria-invalid', 'true'); return; }
        el.removeAttribute('aria-invalid');
        el.value = z;
        return setzeDf(function (n) { n.countdown.zeit = z; }, false);
      }
      if (id === 'df_fett' || id === 'df_kursiv') return setzeF(function (n) { n[id.slice(3)] = !!el.checked; });
      if (id === 'df_farbe' || id === 'df_uAkzent') return;   // über input
      if (DF[id]) return setzeDf(DF[id][0], DF[id][1]);
      if (F[id]) setzeF(F[id]);
    });
    feld.addEventListener('input', function (e) {
      var el = e.target;
      if (el.id === 'df_farbe' && /^#[0-9a-f]{6}$/i.test(el.value)) setzeF(function (n) { n.farbe = el.value.toLowerCase(); });
      if (el.id === 'df_uAkzent' && /^#[0-9a-f]{6}$/i.test(el.value)) setzeDf(function (n) { n.uhr.akzent = el.value.toLowerCase(); }, false);
    });
    feld.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target && e.target.id === 'df_wOrt') { e.preventDefault(); var b = host.querySelector('#df_wSuchen'); if (b) b.click(); }
    });
    feld.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b || b.disabled) return;
      if (b.id === 'df_aktualisieren') { ctx.aktualisieren(); return; }
      if (b.dataset.dfTag !== undefined) {
        var tag = Number(b.dataset.dfTag);
        setzeDf(function (n) {
          var l = n.countdown.tage.filter(function (x) { return x !== tag; });
          if (n.countdown.tage.indexOf(tag) === -1) l.push(tag);
          n.countdown.tage = l;
        }, true);
        return;
      }
      if (b.dataset.dfPh) {
        // Platzhalter an der Schreibmarke einfügen, dann wie eine Änderung übernehmen.
        var ta = host.querySelector('#df_teVorlage');
        if (!ta) return;
        var ph = '{' + b.dataset.dfPh + '}', a = ta.selectionStart, z = ta.selectionEnd;
        if (typeof a !== 'number') { a = z = ta.value.length; }
        ta.value = (ta.value.slice(0, a) + ph + ta.value.slice(z)).slice(0, 300);
        ta.focus();
        ta.setSelectionRange(a + ph.length, a + ph.length);
        setzeDf(DF.df_teVorlage[0], false);
        return;
      }
      if (b.id === 'df_wSuchen') {
        var name = wert('df_wOrt').trim();
        if (name.length < 2 || !ctx.orteSuchen) return;
        b.disabled = true;
        b.textContent = 'Sucht …';
        ctx.orteSuchen(name).then(function (r) { orteTreffer = { orte: r.orte || [], fehler: r.fehler || '' }; },
          function (err) { orteTreffer = { orte: [], fehler: (err && err.message) || 'Der Wetterdienst ist nicht erreichbar.' }; })
          .then(function () { if (host.isConnected) panel(host, d, ctx); });
        return;
      }
      if (b.dataset.dfOrt !== undefined && orteTreffer) {
        var o = orteTreffer.orte[Number(b.dataset.dfOrt)];
        if (!o) return;
        orteTreffer = null;
        setzeDf(function (n) { n.wetter.ort = o.name; n.wetter.lat = o.lat; n.wetter.lon = o.lon; }, true);
      }
    });
  }

  function status(host, st) {
    var el = host && host.querySelector('#df_status');
    if (el) el.innerHTML = statusHtml(st);
  }

  window.SfDatenfeld = {
    MIT_DATEN: MIT_DATEN,
    normalize: normalize,
    formatNormalize: formatNormalize,
    create: create,
    lokal: lokal,
    beispielTermin: beispielTermin,   // 4.17.0: auch für die Vorschau des Dynamischen Textfelds
    panel: panel,
    status: status,
  };
})();
