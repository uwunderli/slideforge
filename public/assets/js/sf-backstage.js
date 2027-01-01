/*
 * SfBackstage — seitliche Reiter der Startseite (4.56.0, Urs 1.1.2027, «ähnlich wie im Office»): «Zuletzt geöffnet», «Vorlagen» (4.65.0) und «Öffnen».
 * Im Reiter «Öffnen» steht die FileForge-Dateistruktur gleich eingebettet (HubFiles mount, Hub ≥ 3.0.6); ältere Hubs: Knopf → Dialog.
 */
(function (global) {
  'use strict';
  var act = null, geladen = false;

  function zeigen(name) {
    var tabs = document.querySelectorAll('#sfBack [data-sf-back]');
    var ok = false;
    tabs.forEach(function (t) {
      var an = t.getAttribute('data-sf-back') === name;
      ok = ok || an;
      t.classList.toggle('is-active', an);
      t.setAttribute('aria-selected', an ? 'true' : 'false');
      t.tabIndex = an ? 0 : -1;
    });
    if (!ok) return false;
    document.querySelectorAll('#sfBack [data-sf-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-sf-panel') !== name; });
    if (name === 'open') oeffnen();
    if (name === 'vorlagen' && act && act.vorlagen) act.vorlagen(document.getElementById('sfVorlagen'));
    try { sessionStorage.setItem('sf_back_tab', name); } catch (e) { /* egal */ }
    return true;
  }

  function oeffnen() {
    var mount = document.getElementById('sfOpenMount');
    if (!mount || !act || geladen) return;
    geladen = true;
    Promise.resolve(act.openInline(mount)).then(function (eingebettet) {
      if (eingebettet !== false) { geladen = false; return; }   // Auswahl beendet (Neuladen beim Öffnen): beim nächsten Besuch neu zeichnen
      var p = document.createElement('p');
      p.className = 'muted';
      p.textContent = 'Die eingebettete Dateiansicht braucht einen neueren Hub. ';
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'hub-btn hub-btn--primary';
      b.textContent = 'Öffnen …';
      b.addEventListener('click', function () { act.open(); });
      p.appendChild(b);
      mount.replaceChildren(p);
    });
  }

  function init(a) {
    act = a;
    var nav = document.querySelector('#sfBack .sf-back__nav');
    if (!nav) return;
    nav.addEventListener('click', function (e) {
      var b = e.target.closest('[data-sf-back]');
      if (b) zeigen(b.getAttribute('data-sf-back'));
    });
    nav.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      var t = Array.prototype.slice.call(nav.querySelectorAll('[data-sf-back]'));
      var i = t.findIndex(function (x) { return x.classList.contains('is-active'); });
      var n = t[(i + (e.key === 'ArrowDown' ? 1 : t.length - 1)) % t.length];
      e.preventDefault();
      zeigen(n.getAttribute('data-sf-back'));
      n.focus();
    });
    var vorher = '';
    try { vorher = sessionStorage.getItem('sf_back_tab') || ''; } catch (e) { /* egal */ }
    if (vorher === 'open' || vorher === 'vorlagen') zeigen(vorher);
  }

  global.SfBackstage = { init: init, zeigen: zeigen };
})(window);
