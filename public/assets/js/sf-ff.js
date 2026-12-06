/**
 * FolienSchmiede als Editor für FileForge-Dateien (27.11.2026).
 *   SfFf.editor({ id, csrf, status })   Speichern im Editor: Menüband, Ctrl+S, alle 30 s, beim Schliessen; 409 → «Speichern unter …»
 *   SfFf.present({ id, csrf })          Presenter: Gruppe «Geräte» (Registrieren per QR/Code, Geräte inkl. «Web» wählen und senden)
 *   SfFf.home({ csrf })                 Startseite: Zuletzt geöffnet, Für mich freigegeben, Neu / Öffnen / Übernehmen, Vorlagen-Ordner
 *   [data-sf-ff-field]                  Dateifeld in Formularen (FfFile::fieldHtml), bindet sich selbst
 * Dateiwahl: HubFiles (FileForge-Dialog vom Hub). Das Recht prüft immer FileForge als die angemeldete Person.
 */
(function (global) {
  'use strict';

  var API = 'ff_api.php';
  var csrf = '';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  // Statusleiste unten (links Aktionen, Mitte Datei, rechts Version; includes/statusbar.php). Fehler zusätzlich als Hub-Meldung oben.
  function say(text, kind) {
    var el = document.getElementById('sfStatusMsg');
    if (!el) return false;
    var d = new Date(), hm = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    el.textContent = text ? (kind === 'busy' ? text : hm + ' · ' + text) : '';
    el.setAttribute('data-state', kind || '');
    return true;
  }
  function fileName(name) { var el = document.getElementById('sfStatusFile'); if (el) el.textContent = name || ''; }
  function toast(kind, text) {
    var inBar = say(text, kind === 'error' ? 'error' : '');
    if (kind === 'error' || !inBar) {
      if (global.CfStatus && global.CfStatus.show) { global.CfStatus.show(kind, text); }
    }
  }
  function post(data) {
    return fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(Object.assign({ csrf_token: csrf }, data)) })
      // 4.20.4: Antwort ohne JSON (z. B. Zeitgrenze des Webservers 504, 413) mit Status melden statt «Nicht gespeichert.»
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'http_' + r.status, message: r.status === 504 || r.status === 502 ? 'Der Server der FolienSchmiede hat nicht rechtzeitig geantwortet (HTTP ' + r.status + '). Die Präsentation ist vermutlich zu gross.' : 'Der Server antwortet mit Fehler ' + r.status + '.' }; }); })
      .catch(function () { return { ok: false, message: 'Keine Verbindung.' }; });
  }
  // ------------------------------------------------- Anzeige-Geräte (27.11.2026; Gruppe «Geräte» im Presenter 3.4.0)
  // Wer ein Gerät koppeln oder bespielen darf, entscheidet der Hub (api/anzeige.php); hier nur zeigen, was er liefert.
  var DEV = 'geraet_api.php';
  function devSend(data) {
    return fetch(DEV, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(Object.assign({ csrf_token: csrf }, data)) })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .catch(function () { return { ok: false, message: 'Keine Verbindung.' }; });
  }
  // Meldung im Dialog als Hub-Hinweiskasten (hub-status, Lab › Status: lab/status.php:136–150); «busy» als leise Zeile.
  function devMsg(el, text, kind) {
    if (!el) return;
    if (!text) { el.hidden = true; el.className = 'sf-dev__msg'; el.innerHTML = ''; return; }
    el.hidden = false;
    if (kind === 'busy') {
      el.className = 'sf-dev__msg sf-dev__msg--busy';
      el.textContent = text;
      return;
    }
    var k = kind === 'error' ? 'error' : (kind === 'ok' ? 'ok' : 'info');
    el.className = 'sf-dev__msg hub-status hub-status--' + k;
    el.setAttribute('role', k === 'error' ? 'alert' : 'status');
    el.innerHTML = '<span class="hub-status__icon" aria-hidden="true">' + (k === 'error' ? '!' : (k === 'ok' ? '✓' : 'i')) + '</span>' +
      '<div class="hub-status__body"><span>' + esc(text) + '</span></div>';
  }
  /** Gerät-Icon aus dem Hub-Sprite (`hub-icons.svg`, Hub ≥ 2.33.10 liefert `symbol`); unbekannt → Bildschirm. */
  function devIcon(symbol, cls) {
    var s = /^[a-z-]{1,24}$/.test(String(symbol || '')) ? String(symbol) : 'monitor';
    return '<svg class="' + (cls === 'small' ? 'sf-dev__icon sf-dev__icon--small' : 'sf-dev__icon') + '" viewBox="0 0 24 24" aria-hidden="true"><use href="' + esc(location.origin + '/assets/icons/hub-icons.svg#hub-i-' + s) + '"></use></svg>';
  }
  /** Zuschauer-Ansicht als Adresse («Web»): dieselbe Seite wie «Präsentieren» im eigenen Fenster; `mit`: folgt dem Editor (3.8.0). */
  function webUrl(id, mit) {
    return new URL('present_audience.php?id=' + encodeURIComponent(id) + (mit ? '&mit=1' : ''), location.href).href;
  }
  /**
   * Dialog «Geräte»: «Web» (Zuschauer-Adresse kopieren/öffnen) und die Geräte des Hubs; mehrere wählen → «Senden»,
   * je Gerät «Leeren». Aus dem Editor («Auf Gerät zeigen»), aus dem Presenter (Gruppe «Geräte») und mit `opts.mit` aus Ansicht ›
   * Vorschau «Auf Gerät» (3.8.0, Mitlaufen): das Gerät zeigt laufend die Folie, die im Editor bearbeitet wird; «Web» öffnet dieselbe
   * Mitlauf-Ansicht in einem eigenen Fenster dieses Browsers.
   * Aufbau wie Lab › Dialoge (lab/dialogs.php:401–421): Inhalt, Fusszeile `hub-dialog-actions` mit data-hub-dialog-footer.
   */
  /**
   * Unterdialog «Gerät bearbeiten» (3.9.9, Urs 27.11.: «dass ich das hier umbenennen und ein anderes Icon wählen kann»):
   * Name speichert beim Verlassen/Enter, Icon sofort beim Wählen (Raster wie Hub › Einstellungen › Geräte, `hub-icon-picker`).
   * Über `geraet_api.php` → Hub AppCall `umbenennen`/`icon`; das Recht (Besitzer oder Admin) prüft der Hub. `done` lädt die Liste neu.
   */
  function editDevice(g, icons, done) {
    var cur = String(g.icon || 'bildschirm'), changed = false;
    var opts = (icons.length ? icons : [{ key: cur, symbol: g.symbol, label: 'Aktuell' }]).map(function (ic) {
      var k = /^[a-z]{1,24}$/.test(String(ic.key || '')) ? String(ic.key) : '';
      if (!k) return '';
      return '<label class="sf-icon-picker__opt" title="' + esc(ic.label) + '"><input type="radio" name="sfDevIcon" value="' + k + '"' + (k === cur ? ' checked' : '') + '>' +
        '<span class="sf-icon-picker__face">' + devIcon(ic.symbol) + '</span><span class="sr-only">' + esc(ic.label) + '</span></label>';
    }).join('');
    var html = '<form class="sf-dev sf-dev--edit" novalidate>' +
      '<label class="hub-admin-field"><span>Name</span><input type="text" name="name" maxlength="60" autocomplete="off" value="' + esc(g.name) + '" required></label>' +
      '<fieldset class="sf-dev__iconset"><legend>Icon</legend><div class="sf-icon-picker" role="radiogroup" aria-label="Icon">' + opts + '</div></fieldset>' +
      '<p class="sf-dev__save small" role="status" aria-live="polite"></p>' +
      '<div class="sf-dev__msg" hidden></div></form>' +
      '<div class="hub-dialog-actions" data-hub-dialog-footer><button type="button" class="hub-btn hub-btn--primary sf-dev__done" data-hub-primary>Fertig</button></div>';
    global.HubFloatDialog.open('Gerät bearbeiten', html, { id: 'sfDeviceEdit', width: 360, onClose: function () { if (changed && done) done(); }, bind: function (body, dlg) {
      var host = dlg || body, form = body.querySelector('form'), nameIn = form.elements.name;
      var save = form.querySelector('.sf-dev__save'), msg = form.querySelector('.sf-dev__msg');
      var last = String(g.name), pending = Promise.resolve();
      function put(data) {
        save.textContent = 'speichert…';
        devMsg(msg, '');
        return devSend(Object.assign({ geraet: g.id }, data)).then(function (r) {
          save.textContent = r.ok ? 'gespeichert' : '';
          if (r.ok) changed = true; else devMsg(msg, r.message || 'Nicht gespeichert.', 'error');
          return r.ok;
        });
      }
      function saveName() {
        var v = String(nameIn.value).trim();
        if (v === last) return;
        if (v === '') { nameIn.setAttribute('aria-invalid', 'true'); devMsg(msg, 'Der Name darf nicht leer sein.', 'error'); return; }
        nameIn.removeAttribute('aria-invalid');
        last = v;
        pending = put({ action: 'umbenennen', name: v }).then(function (ok) { if (!ok) last = ''; });
      }
      nameIn.addEventListener('change', saveName);
      nameIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); saveName(); } });
      form.addEventListener('submit', function (e) { e.preventDefault(); saveName(); });
      form.addEventListener('change', function (e) {
        if (!e.target.matches('input[name="sfDevIcon"]')) return;
        var k = e.target.value, vorher = cur;
        put({ action: 'icon', icon: k }).then(function (ok) {
          if (ok) { cur = k; return; }
          var back = form.querySelector('input[name="sfDevIcon"][value="' + vorher + '"]');
          if (back) back.checked = true;
        });
      });
      var fertig = host.querySelector('.sf-dev__done');
      if (fertig) fertig.addEventListener('click', function () {
        saveName();
        pending.then(function () { if (!msg.hidden) return; global.HubFloatDialog.close('sfDeviceEdit'); });
      });
      nameIn.focus();
    } });
  }
  function devices(id, opts) {
    opts = opts || {};
    if (!global.HubFloatDialog) { toast('error', 'Dialog nicht verfügbar.'); return; }
    var mit = !!opts.mit;
    var web = webUrl(id, mit);
    var html = '<div class="sf-dev" aria-busy="true">' +
      (mit ? '<p class="muted small">Das Gerät zeigt laufend die Folie, die du bearbeitest, und jede gespeicherte Änderung. ' +
        'Leeren oder eine Präsentation senden beendet das Mitlaufen.</p>' +
        // 3.11.0 (Urs 27.11.): beim Folienwechsel spielt das Gerät die Effekte der neuen Folie ab; gemerkt je Person (editor_ui.mitAnim).
        '<label class="hub-toggle sf-dev__anim"><input type="checkbox" role="switch" class="sf-dev__anim-input"' +
        (global.SFEditor && global.SFEditor.mitAnim && global.SFEditor.mitAnim() ? ' checked' : '') +
        (global.SFEditor && global.SFEditor.setMitAnim ? '' : ' disabled') + '>' +
        '<span class="hub-toggle-track" aria-hidden="true"></span>' +
        '<span class="hub-toggle-label">Animationen beim Folienwechsel abspielen</span></label>' : '') +
      '<div class="sf-dev__list-wrap"><p class="muted small" role="status">Geräte werden geladen …</p></div>' +
      '<div class="sf-dev__msg" hidden></div></div>' +
      '<div class="hub-dialog-actions" data-hub-dialog-footer>' +
      (opts.onRegister ? '<button type="button" class="hub-btn hub-btn--ghost hub-dialog-actions__start sf-dev__register">Registrieren …</button>' : '') +
      '<button type="button" class="hub-btn hub-btn--ghost sf-dev__cancel">Schliessen</button>' +
      '<button type="button" class="hub-btn hub-btn--primary sf-dev__send" data-hub-primary disabled>Senden</button></div>';
    global.HubFloatDialog.open(opts.title || 'Geräte', html, { id: 'sfDevices', width: 480, bind: function (body, dlg) {
      var host = dlg || body;
      var root = body.querySelector('.sf-dev'), wrap = root.querySelector('.sf-dev__list-wrap'), msg = root.querySelector('.sf-dev__msg');
      var list = [], icons = [];
      function sendBtn() { return host.querySelector('.sf-dev__send'); }
      function sync() { var s = sendBtn(); if (s) s.disabled = !wrap.querySelector('.sf-dev__pick[aria-pressed="true"]'); }
      function render(j) {
        root.removeAttribute('aria-busy');
        if (!j || !j.ok) {
          wrap.innerHTML = '<button type="button" class="hub-btn hub-btn--sm sf-dev__reload">Nochmals laden</button>';
          devMsg(msg, (j && j.message) || 'Die Geräte liessen sich nicht laden.', 'error');
          sync();
          return;
        }
        list = j.geraete || [];
        icons = Array.isArray(j.icons) ? j.icons : [];
        // Raster aus Kacheln (Urs 27.11.: «pro Gerät ein Icon … ein Grid mit den Icons»): Icon gross, Name, «zeigt …» klein.
        // Kachel antippen = wählen (mehrfach, aria-pressed). «Web» ist auch eine Kachel: Zuschauer-Adresse kopieren/öffnen.
        // Alle Kacheln gleich gross (3.11.0, Urs 27.11.: «Mach die Kacheln immer gleich gross»): Name und Status je höchstens
        // zwei Zeilen (ganz im title), Aktionen als kleine Icon-Knöpfe in einer festen Fusszeile der Kachel.
        var webState = mit ? 'Mitlaufen im eigenen Fenster' : 'Zuschauer-Ansicht öffnen';
        var tiles = '<li class="sf-dev__tile sf-dev__tile--web"><a class="sf-dev__pick" href="' + esc(web) + '" target="_blank" rel="noopener" title="Web – ' + esc(webState) + '">' +
          devIcon('globe') + '<span class="sf-dev__name">Web</span><span class="sf-dev__state">' + esc(webState) + '</span></a>' +
          '<div class="sf-dev__tile-act">' +
          '<button type="button" class="hub-icon-btn sf-dev__copy" title="Adresse kopieren" aria-label="Adresse kopieren">' + devIcon('link', 'small') + '</button>' +
          '<a class="hub-icon-btn sf-dev__open" href="' + esc(web) + '" target="_blank" rel="noopener" title="Öffnen" aria-label="Web-Ansicht öffnen">' + devIcon('ext', 'small') + '</a>' +
          '</div></li>';
        tiles += list.map(function (g, i) {
          var zeigt = g.zeigt ? 'zeigt ' + (g.zeigt.titel || g.zeigt.app) : 'zeigt nichts';
          // Stift nur, wenn der Hub `darf_aendern` meldet (nur Darstellung; das Recht prüft der Hub beim Speichern).
          return '<li class="sf-dev__tile">' + (g.darf_aendern ? '<button type="button" class="hub-icon-btn sf-dev__edit" data-i="' + i + '" title="Bearbeiten" aria-label="' + esc(g.name) + ' bearbeiten">' + devIcon('pencil', 'small') + '</button>' : '') +
            '<button type="button" class="sf-dev__pick" aria-pressed="false" data-i="' + i + '" title="' + esc(g.name + ' – ' + zeigt) + '">' +
            devIcon(g.symbol) + '<span class="sf-dev__name">' + esc(g.name) + '</span><span class="sf-dev__state">' + esc(zeigt) + '</span></button>' +
            '<div class="sf-dev__tile-act">' +
            (g.zeigt ? '<button type="button" class="hub-icon-btn sf-dev__clear" data-i="' + i + '" title="Leeren" aria-label="' + esc(g.name) + ' leeren">' + devIcon('power', 'small') + '</button>' : '') +
            '<button type="button" class="hub-icon-btn sf-dev__reloaddev" data-i="' + i + '" title="Neu laden" aria-label="' + esc(g.name) + ' neu laden">' + devIcon('refresh', 'small') + '</button></div></li>';
        }).join('');
        wrap.innerHTML = '<ul class="sf-dev__grid" aria-label="Geräte">' + tiles + '</ul>' +
          (list.length ? '' : '<p class="muted small">Noch kein Gerät registriert' + (opts.onRegister ? ' – mit «Registrieren …» eines hinzufügen.' : '.') + '</p>');
        sync();
        // Höhe nach dem Laden an den Inhalt anpassen (Kachelzeile «Leeren / Neu laden» war unten abgeschnitten, 3.9.9).
        if (global.HubFloatDialog.fit) global.HubFloatDialog.fit('sfDevices');
      }
      function load() {
        root.setAttribute('aria-busy', 'true');
        fetch(DEV, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).catch(function () { return { ok: false }; }).then(render);
      }
      var animIn = root.querySelector('.sf-dev__anim-input');
      if (animIn) animIn.addEventListener('change', function () {
        if (global.SFEditor && global.SFEditor.setMitAnim) global.SFEditor.setMitAnim(animIn.checked);
      });
      host.addEventListener('click', function (e) {
        if (e.target.closest('.sf-dev__cancel')) { global.HubFloatDialog.close('sfDevices'); return; }
        if (e.target.closest('.sf-dev__reload')) { devMsg(msg, ''); load(); return; }
        if (e.target.closest('.sf-dev__register')) { global.HubFloatDialog.close('sfDevices'); opts.onRegister(); return; }
        if (e.target.closest('.sf-dev__copy')) {
          var done = function (ok) { devMsg(msg, ok ? 'Adresse kopiert.' : 'Kopieren ging nicht – Link mit der rechten Maustaste kopieren.', ok ? 'ok' : 'error'); };
          if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(web).then(function () { done(true); }, function () { done(false); });
          else done(false);
          return;
        }
        if (mit && e.target.closest('a.sf-dev__pick, a.sf-dev__open')) {
          // «Web» im Modus Mitlaufen: eigenes Fenster dieses Browsers (ersetzt das frühere «Fenster»), Grösse nach Folienformat.
          e.preventDefault();
          var w = Math.min(1280, Math.round(screen.availWidth * 0.6)), h = Math.round(w * 9 / 16) + 40;
          var win = global.open(web, 'sf_mit_' + id, 'popup=1,width=' + w + ',height=' + h);
          if (win) { win.focus(); global.HubFloatDialog.close('sfDevices'); } else devMsg(msg, 'Das Fenster wurde blockiert – Pop-ups für diese Seite erlauben.', 'error');
          return;
        }
        var ed = e.target.closest('.sf-dev__edit');
        if (ed) { var ge = list[+ed.getAttribute('data-i')]; if (ge) editDevice(ge, icons, load); return; }
        var pk = e.target.closest('button.sf-dev__pick');
        if (pk) { pk.setAttribute('aria-pressed', pk.getAttribute('aria-pressed') === 'true' ? 'false' : 'true'); sync(); return; }
        var nl = e.target.closest('.sf-dev__reloaddev');
        if (nl) {
          var gn = list[+nl.getAttribute('data-i')];
          if (!gn) return;
          nl.disabled = true;
          devMsg(msg, 'Lädt ' + gn.name + ' neu …', 'busy');
          devSend({ action: 'neuladen', geraet: gn.id }).then(function (r) {
            nl.disabled = false;
            devMsg(msg, r.ok ? gn.name + ' lädt in wenigen Sekunden neu.' : (r.message || 'Das ging nicht.'), r.ok ? 'ok' : 'error');
          });
          return;
        }
        var c = e.target.closest('.sf-dev__clear');
        if (c) {
          var g = list[+c.getAttribute('data-i')];
          if (!g) return;
          c.disabled = true;
          devMsg(msg, 'Leert ' + g.name + ' …', 'busy');
          devSend({ action: 'leeren', geraet: g.id }).then(function (r) {
            c.disabled = false;
            if (r.ok) { devMsg(msg, g.name + ' geleert.', 'ok'); load(); } else devMsg(msg, r.message || 'Das ging nicht.', 'error');
          });
          return;
        }
        var s = e.target.closest('.sf-dev__send');
        if (!s || s.disabled) return;
        var picked = Array.prototype.map.call(wrap.querySelectorAll('.sf-dev__pick[aria-pressed="true"]'), function (cb) { return list[+cb.getAttribute('data-i')]; })
          .filter(Boolean);
        if (!picked.length) return;
        s.disabled = true;
        devMsg(msg, 'Schickt an ' + picked.map(function (g) { return g.name; }).join(', ') + ' …', 'busy');
        Promise.all(picked.map(function (g) {
          return devSend({ action: 'zeigen', geraet: g.id, id: id, mit: mit ? 1 : 0 }).then(function (r) { return { g: g, r: r }; });
        })).then(function (res) {
          var bad = res.filter(function (x) { return !x.r.ok; });
          if (!bad.length) {
            toast('success', (mit ? 'Läuft mit auf ' : 'Läuft auf ') + picked.map(function (g) { return g.name; }).join(', ') + '.');
            global.HubFloatDialog.close('sfDevices');
            return;
          }
          devMsg(msg, bad.map(function (x) { return x.g.name + ': ' + (x.r.message || 'Das ging nicht.'); }).join(' · '), 'error');
          load();
        });
      });
      load();
    } });
  }

  // QR-Leser: BarcodeDetector des Browsers, sonst jsQR (lokal, Apache-2.0; erst bei Bedarf geladen, kein CDN).
  var JSQR = 'assets/js/jsqr-1.4.0.js';
  function qrReader() {
    if (global.BarcodeDetector) {
      return Promise.resolve(global.BarcodeDetector.getSupportedFormats ? global.BarcodeDetector.getSupportedFormats() : ['qr_code']).then(function (f) {
        if (f.indexOf('qr_code') < 0) throw new Error('no_qr');
        var det = new global.BarcodeDetector({ formats: ['qr_code'] });
        return function (video) { return det.detect(video).then(function (r) { return r && r[0] ? String(r[0].rawValue || '') : ''; }); };
      }).catch(jsqrReader);
    }
    return jsqrReader();
  }
  function jsqrReader() {
    var ready = global.jsQR ? Promise.resolve() : new Promise(function (resolve, reject) {
      var sc = document.createElement('script');
      sc.src = JSQR;
      sc.onload = function () { global.jsQR ? resolve() : reject(new Error('no_qr')); };
      sc.onerror = function () { reject(new Error('no_qr')); };
      document.head.appendChild(sc);
    });
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
    return ready.then(function () {
      return function (video) {
        var w = video.videoWidth, h = video.videoHeight;
        if (!w || !h) return Promise.resolve('');
        var scale = Math.min(1, 640 / Math.max(w, h));
        canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var r = global.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
        return Promise.resolve(r ? String(r.data || '') : '');
      };
    });
  }
  /** Code aus dem QR von device.php (`…/admin/settings.php?tab=geraete&code=123456`) oder sechs Ziffern. */
  function codeFromQr(text) {
    var t = String(text || '').trim();
    try {
      var u = new URL(t);
      var c = (u.searchParams.get('code') || '').replace(/\D/g, '');
      if (c.length === 6) return c;
    } catch (_) { /* kein URL */ }
    t = t.replace(/\D/g, '');
    return t.length === 6 ? t : '';
  }
  /** Code-Feld: nur Ziffern, höchstens sechs, angezeigt als «123 456». */
  function fmtCode(v) {
    var d = String(v || '').replace(/\D/g, '').slice(0, 6);
    return d.length > 3 ? d.slice(0, 3) + ' ' + d.slice(3) : d;
  }
  /**
   * Dialog «Gerät registrieren»: Kamera scannt den QR von device.php (oder Code tippen), Name und Dauer wählen, koppeln.
   * Danach steht das Gerät im Dialog «Geräte» (opts.after). Aufbau wie Lab › Dialoge (lab/dialogs.php:401–421):
   * Felder untereinander (lab-fields-stack), Fusszeile Abbrechen + Registrieren.
   */
  function register(opts) {
    opts = opts || {};
    if (!global.HubFloatDialog) { toast('error', 'Dialog nicht verfügbar.'); return; }
    var stream = null, timer = 0, stopped = false;
    function stop() {
      stopped = true;
      if (timer) { clearTimeout(timer); timer = 0; }
      if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    }
    var dev = location.origin + '/device.php';
    var html = '<form class="sf-dev sf-dev--reg" id="sfDevRegForm" novalidate>' +
      '<div class="sf-dev__cam"><video class="sf-dev__video" muted playsinline aria-label="Kamerabild für den QR-Code"></video></div>' +
      '<div class="sf-dev__msg" hidden></div>' +
      '<p class="sf-dev__lead small">Auf dem Gerät <a class="sf-dev__link" href="' + esc(dev) + '" target="_blank" rel="noopener">' + esc(location.host) + '/device.php</a> öffnen, dann den QR-Code vor die Kamera halten oder den Code eintippen.</p>' +
      '<div class="sf-dev__stack">' +
      '<label class="hub-admin-field sf-dev__code"><span>Code vom Gerät</span><input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" aria-describedby="sfDevCodeHint" required>' +
      '<small class="hub-admin-field-hint" id="sfDevCodeHint">6 Ziffern, steht unter dem QR-Code.</small></label>' +
      '<label class="hub-admin-field"><span>Name</span><input type="text" name="name" maxlength="60" autocomplete="off" placeholder="z. B. Beamer Saal"></label>' +
      '<label class="hub-admin-field"><span>Freigegeben</span><select name="dauer"><option value="heute">für heute (bis Mitternacht)</option><option value="dauerhaft">dauerhaft</option></select></label>' +
      '</div></form>' +
      '<div class="hub-dialog-actions" data-hub-dialog-footer>' +
      '<button type="button" class="hub-btn hub-btn--ghost sf-dev__cancel">Abbrechen</button>' +
      '<button type="submit" form="sfDevRegForm" class="hub-btn hub-btn--primary" data-hub-primary>Registrieren</button></div>';
    global.HubFloatDialog.open('Gerät registrieren', html, { id: 'sfDeviceRegister', width: 420, onClose: stop, bind: function (body, dlg) {
      var host = dlg || body;
      var form = body.querySelector('form'), video = form.querySelector('video'), msg = form.querySelector('.sf-dev__msg');
      var cam = form.querySelector('.sf-dev__cam');
      var codeIn = form.elements.code, nameIn = form.elements.name, btn = host.querySelector('button[form="sfDevRegForm"]');
      var cancel = host.querySelector('.sf-dev__cancel');
      if (cancel) cancel.addEventListener('click', function () { stop(); global.HubFloatDialog.close('sfDeviceRegister'); });
      codeIn.addEventListener('input', function () {
        var f = fmtCode(codeIn.value);
        if (f !== codeIn.value) codeIn.value = f;
        codeIn.removeAttribute('aria-invalid');
        codeIn.closest('.hub-admin-field').classList.remove('is-error');
      });
      function noCam(text) { stop(); cam.hidden = true; devMsg(msg, text, 'info'); codeIn.focus(); }
      function found(code) {
        stop();
        codeIn.value = fmtCode(code);
        cam.hidden = true;
        devMsg(msg, 'Code erkannt. Name wählen und registrieren.', 'ok');
        nameIn.focus();
      }
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !global.isSecureContext) {
        noCam('Keine Kamera verfügbar – bitte den Code eintippen.');
      } else {
        devMsg(msg, 'Kamera wird gestartet …', 'busy');
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
          if (stopped) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
          stream = s;
          video.srcObject = s;
          return video.play().then(qrReader).then(function (read) {
            devMsg(msg, 'QR-Code vor die Kamera halten …', 'busy');
            (function tick() {
              if (stopped) return;
              read(video).then(function (text) {
                var code = codeFromQr(text);
                if (code) found(code); else if (!stopped) timer = setTimeout(tick, 250);
              }, function () { if (!stopped) timer = setTimeout(tick, 500); });
            })();
          }, function () { noCam('QR-Leser nicht verfügbar – bitte den Code eintippen.'); });
        }, function (err) {
          noCam(err && err.name === 'NotAllowedError' ? 'Kamera nicht erlaubt – bitte den Code eintippen.' : 'Keine Kamera gefunden – bitte den Code eintippen.');
        });
      }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var code = String(codeIn.value).replace(/\D/g, '');
        if (code.length !== 6) {
          codeIn.setAttribute('aria-invalid', 'true');
          codeIn.closest('.hub-admin-field').classList.add('is-error');
          devMsg(msg, 'Der Code hat sechs Ziffern.', 'error');
          codeIn.focus();
          return;
        }
        if (btn) btn.disabled = true;
        devMsg(msg, 'Registriert …', 'busy');
        devSend({ action: 'koppeln', code: code, name: String(nameIn.value).trim(), dauer: form.elements.dauer.value }).then(function (r) {
          if (btn) btn.disabled = false;
          if (!r.ok) {
            if (r.error === 'code') { codeIn.setAttribute('aria-invalid', 'true'); codeIn.closest('.hub-admin-field').classList.add('is-error'); }
            devMsg(msg, r.message || 'Das ging nicht.', 'error');
            return;
          }
          stop();
          global.HubFloatDialog.close('sfDeviceRegister');
          toast('success', ((r.geraet && r.geraet.name) || 'Gerät') + ' registriert.');
          if (opts.after) opts.after();
        });
      });
    } });
  }
  // ------------------------------------------------- Bildschirme trennen (4.40.0)
  // Trennt alle Bildschirme dieser Präsentation (Hub-Geräte, die wir bespielt haben, und die SignForge-Bildschirme «SlideForge live»).
  // Recht (Bearbeiten) prüft der Server; hier nur Zahl, Rückfrage und Meldung. Knopf inaktiv, solange nichts verbunden ist.
  function bildschirmeTrennen(id, canEdit) {
    var zahl = { geraete: 0, live: false };
    function knoepfe() { return document.querySelectorAll('[data-ribbon-command="bildschirme_trennen"]'); }
    function zeige() {
      var aktiv = zahl.geraete > 0 || zahl.live;
      var info = zahl.geraete > 0 ? zahl.geraete + (zahl.geraete === 1 ? ' Bildschirm verbunden' : ' Bildschirme verbunden') + (zahl.live ? ' + SignForge-Bildschirme' : '')
        : (zahl.live ? 'SignForge-Bildschirme verbunden' : 'Keine Bildschirme verbunden');
      knoepfe().forEach(function (b) {
        if (b.dataset.sfTitel === undefined) b.dataset.sfTitel = b.getAttribute('title') || '';
        var basis = b.dataset.sfTitel;
        b.disabled = !aktiv;
        b.setAttribute('aria-disabled', aktiv ? 'false' : 'true');
        b.setAttribute('title', (basis ? basis + '\n' : '') + info);
      });
    }
    function holen() {
      return fetch(DEV + '?action=trennen_zahl&id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
        .catch(function () { return { ok: false }; })
        .then(function (j) {
          zahl = j && j.ok ? { geraete: Number(j.geraete) || 0, live: !!j.live } : { geraete: 0, live: false };
          zeige();
          return zahl;
        });
    }
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ribbon-command="bildschirme_trennen"]');
      if (!b) return;
      e.preventDefault();
      e.stopPropagation();
      holen().then(function (z) {
        if (z.geraete === 0 && !z.live) { toast('success', 'Keine Bildschirme verbunden.'); return; }
        var was = z.geraete > 0 ? z.geraete + (z.geraete === 1 ? ' Bildschirm' : ' Bildschirme') + (z.live ? ' und die SignForge-Bildschirme' : '') : 'Die SignForge-Bildschirme';
        return confirmAsk('Bildschirme trennen', was + ' von dieser Präsentation trennen? Der Editor bleibt offen.', 'Trennen').then(function (ja) {
          if (!ja) return;
          return devSend({ action: 'trennen', id: id }).then(function (r) {
            if (!r || !r.ok) { toast('error', (r && r.message) || 'Das Trennen ging nicht.'); return; }
            var n = Number(r.getrennt) || 0;
            var text = n + (n === 1 ? ' Bildschirm getrennt' : ' Bildschirme getrennt') + (r.live ? ', SignForge-Bildschirme abgeschaltet' : '') + '.';
            if (r.abgelehnt) text += ' ' + r.abgelehnt + ' ohne Recht nicht getrennt.';
            toast(r.abgelehnt ? 'error' : 'success', text);
            return holen();
          });
        });
      });
    }, true);
    document.addEventListener('sf:ribbon-rendered', zeige);
    // ohne Bearbeiten-Recht antwortet der Server mit 403: dann weder abfragen noch im Takt wiederholen (4.40.1)
    if (!canEdit) { zeige(); return; }
    setInterval(function () { if (!document.hidden) holen(); }, 15000);
    holen();
    // Ribbon wird erst nach dem Laden gezeichnet: kurz danach noch einmal anwenden.
    setTimeout(zeige, 1500);
  }
  /** Presenter (present.php): Gruppe «Geräte» im Menüband – Registrieren und Geräte. */
  function present(cfg) {
    csrf = cfg.csrf;
    bildschirmeTrennen(cfg.id, !!cfg.canEdit);
    var openDevices = function () { devices(cfg.id, { onRegister: openRegister }); };
    var openRegister = function () { register({ after: openDevices }); };
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ribbon-command="device_register"], [data-ribbon-command="device_pick"]');
      if (!b || b.disabled) return;
      e.preventDefault();
      b.getAttribute('data-ribbon-command') === 'device_register' ? openRegister() : openDevices();
    }, true);
  }
  function loadHubFiles() {
    if (global.HubFiles) return Promise.resolve();
    return new Promise(function (resolve, reject) {
      var sc = document.createElement('script');
      // versionierte Hub-Adresse wie die anderen Hub-Bausteine (sf_hub_asset im Kopf); ohne Version blieb ein altes hub-files.js im Zwischenspeicher (4.38.3)
      sc.src = global.SF_HUB_FILES_SRC || (location.origin + '/assets/js/hub-files.js');
      sc.onload = function () { global.HubFiles ? resolve() : reject(new Error('not_available')); };
      sc.onerror = function () { reject(new Error('not_available')); };
      document.head.appendChild(sc);
    });
  }
  function pickError(e) {
    var code = String((e && (e.code || e.message)) || '');
    toast('error', code === 'busy' ? 'Der Dateidialog ist schon offen.' : 'Der Dateidialog von FileForge ist nicht erreichbar.');
  }
  /** FileForge-Dialog: Datei oder Ordner wählen → {ref, name, label} oder null */
  function choose(kinds, accept, title) {
    return loadHubFiles().then(function () {
      return global.HubFiles.choose({ app: 'slideforge', kinds: kinds, accept: accept || [], title: title });
    });
  }
  // Eingaben und Rückfragen über die Hub-Bausteine (HubConfirm, Lab › Dialoge), nie die nackten Browser-Dialoge (Liste UI 3).
  function ask(label, value) {
    if (global.HubConfirm && global.HubConfirm.prompt) return global.HubConfirm.prompt({ title: label, value: value || '' });
    if (global.SFDialog && global.SFDialog.prompt) return global.SFDialog.prompt(label, value || '');
    toast('error', 'Eingabedialog fehlt.');
    return Promise.resolve(null);
  }
  function confirmAsk(title, message, okLabel) {
    if (global.HubConfirm && global.HubConfirm.ask) return global.HubConfirm.ask({ title: title, message: message, okLabel: okLabel });
    if (global.SFDialog && global.SFDialog.confirm) return global.SFDialog.confirm(message);
    toast('error', 'Bestätigungsdialog fehlt.');
    return Promise.resolve(false);
  }
  function stem(name) { return String(name || '').replace(/\.(cfs|pptx?|odp)$/i, ''); }
  /**
   * Ordner und Name für eine neue .cfs (4.28.0): Hub ≥ 2.46.0 fragt beides in einem Dialog (Namensfeld in der Fusszeile, Rückfrage
   * vor dem Ersetzen, Urs 30.11.) → {dir, name, ueberschreiben}. Älterer Hub oder Dialog im iframe: Ordner wählen, dann Namensabfrage.
   */
  function speicherOrt(titel, titelAlt, frage, vorschlag) {
    return loadHubFiles().then(function () {
      var neu = global.HubFiles.SPEICHERN === true;
      var o = { app: 'slideforge', kinds: ['dir'], title: neu ? titel : titelAlt };
      if (neu) o.speichern = { name: vorschlag, endung: 'cfs' };
      return global.HubFiles.choose(o);
    }).then(function (r) {
      if (!r || !r.ref) return null;
      if (typeof r.ueberschreiben === 'boolean') {
        var n = stem(r.name).trim();
        return n ? { dir: r.ref, name: n, ueberschreiben: r.ueberschreiben } : null;
      }
      return ask(frage, vorschlag).then(function (name) {
        return name == null || String(name).trim() === '' ? null : { dir: r.ref, name: String(name).trim(), ueberschreiben: false };
      });
    });
  }

  // ---------------------------------------------------------------- Editor
  function editor(cfg) {
    csrf = cfg.csrf;
    bildschirmeTrennen(cfg.id, !!cfg.canEdit);
    var st = cfg.status || {};
    var busy = false, again = false, blocked = '';
    function show(text, kind) {
      say(text, kind);
      fileName(st.name);
    }
    function idle() {
      if (st.source === 'local') { show('Noch nicht in FileForge · Speichern unter …', 'dirty'); return; }
      if (blocked) { show('Nicht gespeichert – Kopie nötig', 'error'); return; }
      if (!st.canWrite && st.source !== 'import') { show('Nur lesen', ''); return; }
      show(st.dirty ? 'Ungespeichert' : 'Gespeichert', st.dirty ? 'dirty' : 'ok');
    }
    idle();

    function save(manual) {
      if (busy) { again = again || manual; return Promise.resolve(); }
      if (st.source === 'local' || (!st.canWrite && st.source !== 'import')) { if (manual) saveCopy(); return Promise.resolve(); }
      if (blocked && !manual) return Promise.resolve();
      busy = true;
      show('Speichert …', 'busy');
      var flush = global.SFEditor && global.SFEditor.flush ? global.SFEditor.flush() : Promise.resolve();
      return Promise.resolve(flush).then(function () { return post({ action: 'save', id: cfg.id }); }).then(function (j) {
        busy = false;
        if (j.ok) {
          blocked = '';
          if (j.status) st = j.status;
          idle();
          if (manual && j.saved) toast('success', 'Gespeichert.');
        } else if (j.error === 'changed' || j.error === 'read_only' || j.error === 'need_copy') {
          blocked = j.error;
          idle();
          if (manual || j.error !== 'need_copy') {
            confirmAsk('Nicht gespeichert', (j.message || '') + ' Jetzt «Speichern unter …»?', 'Speichern unter …').then(function (yes) { if (yes) saveCopy(); });
          }
        } else {
          idle();
          if (manual) toast('error', j.message || 'Nicht gespeichert.');
        }
        if (again) { again = false; save(true); }
      });
    }
    function saveCopy() {
      var lokal = st.source === 'local';
      speicherOrt(lokal ? 'In FileForge speichern' : 'Speichern unter', lokal ? 'Speicherort in FileForge wählen' : 'Speichern unter: Ordner wählen',
        'Name der Datei', stem(st.name)).then(function (w) {
        if (!w) return;
        show('Speichert …', 'busy');
        var flush = global.SFEditor && global.SFEditor.flush ? global.SFEditor.flush() : Promise.resolve();
        var daten = { action: 'save_copy', id: cfg.id, dir: w.dir, name: w.name };
        if (w.ueberschreiben) daten.ueberschreiben = 1;
        return Promise.resolve(flush).then(function () { return post(daten); }).then(function (j) {
          if (j.ok) { blocked = ''; if (j.status) st = j.status; idle(); toast('success', 'Gespeichert als ' + j.name + '.'); } else { idle(); toast('error', j.message || 'Nicht gespeichert.'); }
        });
      }).catch(pickError);
    }
    // «Kopie speichern» (Urs 29.11.2026): neue Datei im gewählten Ordner, weitergearbeitet wird in der bisherigen.
    function saveCopyOnly() {
      speicherOrt('Kopie speichern', 'Kopie speichern: Ordner wählen', 'Name der Kopie', stem(st.name) + ' (Kopie)').then(function (w) {
        if (!w) return;
        show('Speichert Kopie …', 'busy');
        var flush = global.SFEditor && global.SFEditor.flush ? global.SFEditor.flush() : Promise.resolve();
        var daten = { action: 'save_copy_only', id: cfg.id, dir: w.dir, name: w.name };
        if (w.ueberschreiben) daten.ueberschreiben = 1;
        return Promise.resolve(flush).then(function () { return post(daten); }).then(function (j) {
          idle();
          j.ok ? toast('success', 'Kopie gespeichert: ' + j.name) : toast('error', j.message || 'Kopie nicht gespeichert.');
        });
      }).catch(pickError);
    }
    function saveTemplate() {
      ask('Name der Vorlage', stem(st.name)).then(function (name) {
        if (name == null || String(name).trim() === '') return;
        var flush = global.SFEditor && global.SFEditor.flush ? global.SFEditor.flush() : Promise.resolve();
        return Promise.resolve(flush).then(function () { return post({ action: 'save_template', id: cfg.id, name: String(name).trim() }); }).then(function (j) {
          j.ok ? toast('success', 'Vorlage ' + j.name + ' abgelegt.') : toast('error', j.message || 'Nicht abgelegt.');
        });
      });
    }

    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ribbon-command="ff_save"], [data-ribbon-command="ff_save_copy"], [data-ribbon-command="ff_save_copy_only"], [data-ribbon-command="ff_save_template"]');
      if (!b || b.disabled) return;
      e.preventDefault();
      var c = b.getAttribute('data-ribbon-command');
      if (c === 'ff_save') save(true); else if (c === 'ff_save_copy') saveCopy(); else if (c === 'ff_save_copy_only') saveCopyOnly(); else saveTemplate();
    }, true);
    // Auf Gerät zeigen (27.11.2026): Anzeige-Geräte des Hubs; das Gerät folgt dem Presenter/Tablet (Zuschauer-Ansicht).
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ribbon-command="show_on_device"]');
      if (!b || b.disabled) return;
      e.preventDefault();
      var openDevices = function () { devices(cfg.id, { title: 'Auf Gerät zeigen', onRegister: function () { register({ after: openDevices }); } }); };
      openDevices();
    }, true);
    // Ansicht › Vorschau › «Auf Gerät» (3.8.0, Mitlaufen): dasselbe Raster, das Gerät folgt dem Editor.
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ribbon-command="preview_device"]');
      if (!b || b.disabled || b.getAttribute('aria-disabled') === 'true') return;
      e.preventDefault();
      var openFollow = function () { devices(cfg.id, { title: 'Auf Gerät (Mitlaufen)', mit: true, onRegister: function () { register({ after: openFollow }); } }); };
      openFollow();
    }, true);
    // Strg+S = Menüband-Befehl «Speichern» (ff_save); die Taste stellt die Person im Hub-Dialog «Ribbon anpassen» ein (3.12.0).
    var sfs = global.SFShortcuts = global.SFShortcuts || {
      handlers: {},
      register: function (id, fn) { this.handlers[id] = fn; },
      run: function (id, e) { var fn = this.handlers[id]; return fn ? fn(e) : undefined; }
    };
    sfs.register('ff_save', function () { save(true); return true; });
    // alle 30 s (der Server speichert nur, wenn sich etwas geändert hat)
    setInterval(function () { if (!document.hidden && st.source !== 'import') save(false); }, 30000);
    // beim Schliessen oder Wegwechseln
    function beacon() {
      if (blocked || (!st.canWrite) || st.source === 'import' || !navigator.sendBeacon) return;
      try { navigator.sendBeacon(API, new Blob([JSON.stringify({ action: 'save', id: cfg.id, csrf_token: csrf })], { type: 'application/json' })); } catch (e) { /* still */ }
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden) { Promise.resolve(global.SFEditor && global.SFEditor.flush && global.SFEditor.flush()).then(beacon); } });
    global.addEventListener('pagehide', beacon);
  }

  // ---------------------------------------------------------------- Startseite
  function dateShort(ts) {
    var d = new Date((Number(ts) || 0) * 1000);
    if (!ts || isNaN(d)) return '';
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return p(d.getDate()) + '.' + p(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
  }
  function isoShort(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(String(iso || ''));
    return m ? m[3] + '.' + m[2] + '.' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '') : '';
  }
  function home(cfg) {
    csrf = cfg.csrf;
    var recentEl = document.getElementById('sfRecent');
    var formeEl = document.getElementById('sfForMe');
    var tplEl = document.getElementById('sfTemplateDir');
    var state = { templateDir: null };

    /* folie (4.14.2, SignForge «Folie bearbeiten»): Kennung der Folie (`id` aus der .cfs, sonst `i<Position>`), geht an editor.php. */
    function openTarget(ref, share, folie) {
      if (global.HubPageBusy && global.HubPageBusy.show) global.HubPageBusy.show({ title: 'Öffnet …' });
      post({ action: 'open', ref: ref || '', share: share || '' }).then(function (j) {
        if (j.ok) {
          var go = function () { location.href = 'editor.php?id=' + encodeURIComponent(j.id) + (folie ? '&folie=' + encodeURIComponent(folie) : ''); };
          // Hinweise beim Öffnen (z. B. Layout/Vorlage nicht angewendet): kurz anzeigen, dann weiter (HubConfirm, Lab-Dialog)
          if (j.hinweise && j.hinweise.length && global.HubConfirm && global.HubConfirm.ask) {
            if (global.HubPageBusy && global.HubPageBusy.hide) global.HubPageBusy.hide();
            global.HubConfirm.ask({ title: 'Hinweis', message: j.hinweise.join('\n'), okLabel: 'Weiter' }).then(go, go);
          } else { go(); }
          return;
        }
        if (global.HubPageBusy && global.HubPageBusy.hide) global.HubPageBusy.hide();
        toast('error', j.message || 'Nicht geöffnet.');
        if (j.error === 'gone') reload();   // 4.9.2: Eintrag serverseitig vorgemerkt (ausgegraut) oder beim 2. Befund entfernt
      });
    }
    function row(it, kind) {
      var name = esc(it.name || '(ohne Name)');
      var weg = kind === 'recent' && it.wegSeit;   // 4.9.2: FileForge meldete «weg», erst vorgemerkt
      var sub = kind === 'recent' ? esc(dateShort(it.at)) + (weg ? ' · nicht erreichbar' : '') : esc((it.from || '') + (it.changed ? ' · ' + isoShort(it.changed) : '') + (it.perm === 'r' || it.perm === 'read' ? ' · nur lesen' : ''));
      var data = ' data-ref="' + esc(it.ref || '') + '" data-share="' + esc(it.share || '') + '"';
      return '<tr' + (weg ? ' class="sf-home__weg" title="FileForge erreicht diese Datei zurzeit nicht"' : '') + '><td class="hub-list__zelle"><a href="#" class="hub-list__sprung sf-home__open"' + data + '><span>' + name + '</span></a></td>' +
        '<td class="muted small">' + sub + '</td>' +
        '<td class="sf-home__act">' + (kind === 'recent' ? '<button type="button" class="hub-icon-btn sf-home__forget" title="Aus der Liste nehmen" aria-label="Aus der Liste nehmen"' + data + '>' +
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>' : '') + '</td></tr>';
    }
    function table(list, kind, head) {
      return '<table class="hub-list"><thead><tr><th>Name</th><th>' + head + '</th><th></th></tr></thead><tbody>' +
        list.map(function (it) { return row(it, kind); }).join('') + '</tbody></table>';
    }
    function draw(j) {
      var rec = j.recent || [], fm = j.forme || [];
      recentEl.innerHTML = rec.length ? table(rec, 'recent', 'Geöffnet')
        : '<p class="muted small">Noch nichts geöffnet. Öffne eine Präsentation aus FileForge oder lege eine neue an.</p>';
      formeEl.innerHTML = fm.length ? table(fm, 'forme', 'Von')
        : '<p class="muted small">Niemand hat dir eine Präsentation freigegeben.</p>';
      state.templateDir = j.templateDir || null;
      if (tplEl) tplEl.textContent = state.templateDir ? (state.templateDir.label || 'gewählt') : 'kein Ordner gewählt';
    }
    function reload() {
      fetch(API + '?action=home', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.ok) { draw(j); return; }
        recentEl.innerHTML = formeEl.innerHTML = '<p class="muted small" role="alert">FileForge ist nicht erreichbar.</p>';
      }).catch(function () { recentEl.innerHTML = formeEl.innerHTML = '<p class="muted small" role="alert">Keine Verbindung zum Hub.</p>'; });
    }
    document.addEventListener('click', function (e) {
      var f = e.target.closest('.sf-home__forget');
      if (f) { post({ action: 'forget', ref: f.getAttribute('data-ref'), share: f.getAttribute('data-share') }).then(reload); return; }
      var o = e.target.closest('.sf-home__open');
      if (o) e.preventDefault();
      if (o) openTarget(o.getAttribute('data-ref'), o.getAttribute('data-share'));
    });

    var actions = {
      newBlank: function () { create(''); },
      newFromTemplate: function () {
        var other = function () {
          choose(['file'], ['cfs'], 'Vorlage wählen').then(function (r) { if (r && r.ref) create(r.ref, stem(r.name)); }).catch(pickError);
        };
        if (!state.templateDir || !global.HubFloatDialog) { other(); return; }
        fetch(API + '?action=templates', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
          var list = j && j.ok ? (j.items || []) : [];
          if (!j || !j.ok) toast('error', (j && j.message) || 'Vorlagen nicht lesbar.');
          var html = '<div class="sf-tpl">' + (list.length
            ? '<table class="hub-list sf-tpl__list"><thead><tr><th>Vorlage</th></tr></thead><tbody>' + list.map(function (it, i) {
                return '<tr><td class="hub-list__zelle"><a href="#" class="hub-list__sprung sf-tpl__pick" data-i="' + i + '">' + esc(stem(it.name)) + '</a></td></tr>';
              }).join('') + '</tbody></table>'
            : '<p class="muted small">Im Vorlagen-Ordner «' + esc(state.templateDir.label || '') + '» liegen keine Vorlagen (.cfs).</p>') +
            '<p><button type="button" class="hub-btn sf-tpl__other">Andere Vorlage aus FileForge …</button></p></div>';
          global.HubFloatDialog.open('Neu aus Vorlage', html, { id: 'sfTemplates', width: 420, bind: function (body) {
            body.addEventListener('click', function (e) {
              var b = e.target.closest('.sf-tpl__pick');
              if (b) { e.preventDefault(); var it = list[+b.getAttribute('data-i')]; global.HubFloatDialog.close('sfTemplates'); if (it) create(it.ref, stem(it.name)); return; }
              if (e.target.closest('.sf-tpl__other')) { global.HubFloatDialog.close('sfTemplates'); other(); }
            });
          } });
        }).catch(other);
      },
      open: function () {
        choose(['file'], ['cfs', 'cft'], 'Präsentation öffnen').then(function (r) { if (r && r.ref) openTarget(r.ref, ''); }).catch(pickError);
      },
      /* Logos-Predigt (HTML-Export) aus FileForge wählen, dann Import-Seite mit Vorschau/Optionen (Urs 27.11.). */
      importLogos: function () {
        choose(['file'], ['html', 'htm'], 'Logos-Predigt übernehmen').then(function (r) {
          if (r && r.ref) location.href = 'import.php?ref=' + encodeURIComponent(r.ref);
        }).catch(pickError);
      },
      importPpt: function () {
        choose(['file'], ['pptx', 'odp'], 'PowerPoint oder ODP übernehmen').then(function (r) { if (r && r.ref) openTarget(r.ref, ''); }).catch(pickError);
      },
      templateDir: function () {
        choose(['dir'], [], 'Ordner für Vorlagen wählen').then(function (r) {
          if (!r || !r.ref) return;
          return post({ action: 'template_dir', ref: r.ref, label: r.label || r.name || '' }).then(function (j) {
            j.ok ? (toast('success', 'Vorlagen-Ordner gespeichert.'), reload()) : toast('error', j.message || 'Nicht gespeichert.');
          });
        }).catch(pickError);
      }
    };
    function create(templateRef, suggested) {
      var name;
      ask('Name der neuen Präsentation', suggested || 'Neue Präsentation').then(function (n) {
        if (n == null || String(n).trim() === '') return null;
        name = String(n).trim();
        return choose(['dir'], [], 'Speicherort für «' + name + '» wählen');
      }).then(function (r) {
        if (!r || !r.ref) return;
        if (global.HubPageBusy && global.HubPageBusy.show) global.HubPageBusy.show({ title: 'Legt an …' });
        return post({ action: 'create', dir: r.ref, name: name, template: templateRef || '' }).then(function (j) {
          if (j.ok) { location.href = 'editor.php?id=' + encodeURIComponent(j.id); return; }
          if (global.HubPageBusy && global.HubPageBusy.hide) global.HubPageBusy.hide();
          toast('error', j.message || 'Nicht angelegt.');
        });
      }).catch(pickError);
    }
    reload();
    // Aus FileForge «Öffnen mit» (hooks/open.php → index.php?open=<ref>): hier im Browser laden, ohne Zeitfenster des App-Aufrufs.
    // SignForge «Folie bearbeiten» hängt &folie=<Kennung> an; Rechte prüft «open» wie immer (FileForge entscheidet).
    var q = new URLSearchParams(location.search);
    if (q.get('open')) {
      var ref = q.get('open'), folie = q.get('folie') || '';
      if (global.history && global.history.replaceState) global.history.replaceState(null, '', location.pathname);
      openTarget(ref, '', /^[A-Za-z0-9_-]{1,64}$/.test(folie) ? folie : '');
    }
    return actions;
  }

  /** Vorlagen-Ordner der Person in den Modul-Einstellungen (Urs 27.11.: gehört in die Hub-Einstellungen, nicht ins Menüband). */
  function templateSetting(cfg) {
    csrf = cfg.csrf;
    var label = document.getElementById(cfg.labelId), pick = document.getElementById(cfg.pickId), clear = document.getElementById(cfg.clearId);
    function show() {
      fetch(API + '?action=home', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
        var t = j && j.templateDir; label.textContent = t ? (t.label || 'gewählt') : 'kein Ordner gewählt';
        if (clear) clear.hidden = !t;
      }).catch(function () { label.textContent = 'nicht lesbar (keine Verbindung)'; });
    }
    function save(ref, lbl) {
      return post({ action: 'template_dir', ref: ref, label: lbl }).then(function (j) {
        j.ok ? (toast('success', ref ? 'Vorlagen-Ordner gespeichert.' : 'Vorlagen-Ordner entfernt.'), show()) : toast('error', j.message || 'Nicht gespeichert.');
      });
    }
    // 4.36.0: Dateien des Vorlagen-Ordners (Quelle der Wahrheit), Zuordnung je Datei, Übernahme aus dem SlideForge-Speicher
    var box = document.getElementById('sfTplFolder'), listEl = document.getElementById('sfTplFolderList'),
      stateEl = document.getElementById('sfTplFolderState'), migrate = document.getElementById('sfTplMigrate');
    var KIND = { set: 'Folien-Set', template: 'Einzelvorlage', off: 'nicht verwenden' };
    function setState(t) { if (stateEl) stateEl.textContent = t || ''; }
    function rowHtml(it, i) {
      var mb = it.size ? (it.size >= 1048576 ? (it.size / 1048576).toFixed(it.size >= 10485760 ? 0 : 1) + ' MB' : Math.max(1, Math.round(it.size / 1024)) + ' KB') : '';
      var info = [it.slides > 0 ? it.slides + (it.slides === 1 ? ' Folie' : ' Folien') : (it.slides < 0 ? '? Folien' : ''), mb].filter(Boolean).join(' · ');
      return '<tr data-i="' + i + '"><td class="hub-list__zelle">' + esc(it.name) + (it.readOnly ? ' <span class="muted small">(nur lesen)</span>' : '') +
        (info ? ' <span class="sf-tplf__info">' + esc(info) + '</span>' : '') + '</td>' +
        '<td><label class="hub-admin-field sf-tplf__feld"><span class="sr-only">Anzeigename</span><input type="text" class="sf-tplf__name" value="' + esc(it.title) + '" maxlength="200" autocomplete="off"></label></td>' +
        '<td><label class="hub-admin-field sf-tplf__feld"><span class="sr-only">Art</span><select class="sf-tplf__kind">' + ['set', 'template', 'off'].map(function (k) {
          return '<option value="' + k + '"' + (k === it.kind ? ' selected' : '') + '>' + KIND[k] + '</option>';
        }).join('') + '</select></label></td>' +
        '<td class="sf-tplf__akt"><span class="muted small sf-tplf__st" aria-live="polite"></span> <a class="hub-btn hub-btn--ghost hub-btn--sm" href="editor.php?id=' + encodeURIComponent(it.id) + '">Bearbeiten</a></td></tr>';
    }
    function folder(force) {
      if (!box) return;
      listEl.setAttribute('aria-busy', 'true');
      listEl.classList.add('is-busy');
      if (!listEl.firstChild) listEl.innerHTML = '<p class="muted small">Lädt …</p>';
      fetch(API + '?action=template_items' + (force ? '&force=1' : ''), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
        listEl.removeAttribute('aria-busy'); listEl.classList.remove('is-busy');
        if (!j || !j.ok) {
          box.hidden = !!(j && j.error === 'no_template_dir');
          if (!box.hidden) listEl.innerHTML = '<p class="muted small">' + esc((j && j.message) || 'Vorlagen-Ordner nicht lesbar.') + '</p>';
          return;
        }
        box.hidden = false;
        var items = j.items || [];
        listEl.innerHTML = items.length
          ? '<table class="hub-list sf-tplf"><thead><tr><th>Datei</th><th>Anzeigename</th><th>Art</th><th></th></tr></thead><tbody>' +
            [['set', 'Folien-Sets (Unterordner «Folien-Sets» und Dateien mit mehreren Folien)'], ['template', 'Einzelvorlagen']].map(function (g) {
              var rows = items.map(function (it, i) { return it.kind === g[0] ? rowHtml(it, i) : ''; }).join('');
              return rows ? '<tr class="sf-tplf__gruppe"><th colspan="4">' + esc(g[1]) + '</th></tr>' + rows : '';
            }).join('') + '</tbody></table>'
          : '<p class="muted small">Im Ordner liegen noch keine Vorlagen (.cfs). «In Vorlagen-Ordner übernehmen …» legt deine bisherigen aus der FolienSchmiede dort ab.</p>';
        listEl.onchange = function (e) {
          var tr = e.target.closest('tr[data-i]'); if (!tr) return;
          var it = items[+tr.getAttribute('data-i')], st = tr.querySelector('.sf-tplf__st');
          var kind = tr.querySelector('.sf-tplf__kind').value, name = tr.querySelector('.sf-tplf__name').value.trim();
          st.textContent = 'speichert …';
          post({ action: 'template_assign', ref: it.ref, kind: kind, name: name }).then(function (r) {
            if (r.ok) { it.kind = kind; it.title = name || it.title; st.textContent = 'gespeichert'; }
            else { st.textContent = ''; toast('error', r.message || 'Nicht gespeichert.'); }
          });
        };
      }).catch(function () {
        listEl.removeAttribute('aria-busy'); listEl.classList.remove('is-busy');
        box.hidden = false; listEl.innerHTML = '<p class="muted small">Keine Verbindung.</p>';
      });
    }
    if (migrate) migrate.addEventListener('click', function () {
      setState('prüft …');
      post({ action: 'template_plan' }).then(function (j) {
        setState('');
        if (!j.ok) { toast('error', j.message || 'Vorschau nicht möglich.'); return; }
        var items = j.items || [], EFF = { neu: 'neu', ueberschreibt: 'überschreibt die Datei im Ordner (alte Fassung kommt nach «_vorher»)', schon: 'schon übernommen' };
        if (!items.length || !global.HubFloatDialog) { toast('success', 'Es gibt nichts zu übernehmen.'); return; }
        var todo = items.filter(function (it) { return it.effect !== 'schon'; });
        var html = '<div class="sf-tplmig"><p class="muted small">Der Stand aus der FolienSchmiede gilt als Master und wird in den Vorlagen-Ordner geschrieben. Danach wird jede Änderung dort gespeichert. Gleichnamige Dateien werden nur ersetzt, wenn du sie ankreuzt; die alte Fassung kommt vorher nach «_vorher». Es wird nichts gelöscht.</p>' +
          '<table class="hub-list sf-tplmig__liste"><thead><tr><th></th><th>Vorlage</th><th>Ziel</th><th>Wirkung</th></tr></thead><tbody>' + items.map(function (it, i) {
            return '<tr class="' + (it.effect === 'ueberschreibt' ? 'sf-tplmig__ueber' : '') + '"><td><label class="hub-admin-check"><input type="checkbox" class="sf-tplmig__sel" data-i="' + i + '"' +
              (it.effect === 'schon' ? ' disabled' : (it.effect === 'neu' ? ' checked' : '')) + '><span class="sr-only">übernehmen</span></label></td><td class="hub-list__zelle">' + esc(it.title) +
              '</td><td>' + esc(it.target) + '</td><td>' + esc(EFF[it.effect] || it.effect) + '</td></tr>';
          }).join('') + '</tbody></table>' +
          '<p class="sf-set__row"><button type="button" class="hub-btn hub-btn--primary sf-tplmig__go"' + (todo.length ? '' : ' disabled') + '>Übernehmen</button> <span class="muted small sf-tplmig__state" aria-live="polite"></span></p>' +
          '<ul class="sf-tplmig__fehler"></ul></div>';
        global.HubFloatDialog.open('In Vorlagen-Ordner übernehmen', html, { id: 'sfTplMigrate', width: 640, bind: function (body) {
          body.addEventListener('click', function (e) {
            var go = e.target.closest('.sf-tplmig__go'); if (!go) return;
            var ids = [].slice.call(body.querySelectorAll('.sf-tplmig__sel:checked')).map(function (c) { return items[+c.getAttribute('data-i')].id; });
            if (!ids.length) { return; }
            var st = body.querySelector('.sf-tplmig__state'), fl = body.querySelector('.sf-tplmig__fehler');
            go.disabled = true; st.textContent = 'übernimmt … (kann dauern)'; fl.innerHTML = '';
            post({ action: 'template_migrate', ids: ids }).then(function (r) {
              go.disabled = false;
              if (!r.ok) { st.textContent = r.message || 'Fehlgeschlagen.'; return; }
              var res = r.results || [], bad = res.filter(function (x) { return x.status !== 'ok'; });
              st.textContent = (res.length - bad.length) + ' übernommen' + (bad.length ? ', ' + bad.length + ' nicht' : '') + '.';
              fl.innerHTML = bad.map(function (x) { return '<li>' + esc(x.title) + ': ' + esc(x.message || 'Fehler') + '</li>'; }).join('');
              folder(true);
            });
          });
        } });
      });
    });
    if (pick) pick.addEventListener('click', function () {
      choose(['dir'], [], 'Ordner für Vorlagen wählen').then(function (r) { if (r && r.ref) return save(r.ref, r.label || r.name || '').then(function () { folder(true); }); }).catch(pickError);
    });
    if (clear) clear.addEventListener('click', function () { save('', '').then(function () { if (box) box.hidden = true; }); });
    show();
    folder(false);
  }

  /** Medien im Editor (Bild, Audio, Video): Datei im FileForge-Dialog wählen, Hochladen vom Rechner bietet der Dialog selbst an.
   *  → {ref, name} oder null (Abbruch/Fehler, Fehler schon gemeldet). Urs 27.11.: «FF Piker verwenden, bei Bilder, Audio Video auch». */
  function pickMedia(accept, title) {
    return choose(['file'], accept, title).then(function (r) { return r && r.ref ? r : null; }).catch(function (e) { pickError(e); return null; });
  }

  /** Dateifeld in Formularen (Import, Traktanden, Folien-Set, Logo): Knopf öffnet den FileForge-Dialog, der `ref` landet im
   *  versteckten Feld, der Server holt die Datei als die Person (FfFile::fetchTemp). Markup: FfFile::fieldHtml(). */
  function bindField(box) {
    if (box.getAttribute('data-sf-ff-bound')) return;
    box.setAttribute('data-sf-ff-bound', '1');
    var input = box.querySelector('input[type="hidden"]');
    var pick = box.querySelector('[data-sf-ff-pick]');
    var clear = box.querySelector('[data-sf-ff-clear]');
    var label = box.querySelector('[data-sf-ff-name]');
    if (!input || !pick || !label) return;
    var empty = label.getAttribute('data-empty') || '';
    var accept = String(box.getAttribute('data-accept') || '').split(',').filter(Boolean);
    function show(name) {
      label.textContent = name || empty;
      label.classList.toggle('is-empty', !name);
      if (clear) clear.hidden = !name;
    }
    pick.addEventListener('click', function () {
      pickMedia(accept, box.getAttribute('data-title') || pick.textContent).then(function (r) {
        if (!r) return;
        input.value = r.ref;
        input.setAttribute('data-name', r.name || '');
        show(r.name || r.label || '');
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
    if (clear) clear.addEventListener('click', function () {
      input.value = '';
      input.setAttribute('data-name', '');
      show('');
      input.dispatchEvent(new Event('change', { bubbles: true }));
      pick.focus();
    });
    show(input.value ? (input.getAttribute('data-name') || '') : '');
  }
  function bindFields() { Array.prototype.forEach.call(document.querySelectorAll('[data-sf-ff-field]'), bindField); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindFields); else bindFields();

  global.SfFf = { editor: editor, home: home, templateSetting: templateSetting, pickMedia: pickMedia, present: present, devices: devices, register: register, bindFields: bindFields };
})(window);
