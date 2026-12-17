/**
 * Design eines Folien-Sets (E3): drei Reiter Farben / Schriftstile / Folienelemente.
 * Daten über design_api.php (POST action=get | save, CSRF im Körper). Alles wird mit DOM-Aufrufen gebaut (kein innerHTML mit Werten).
 * Änderungen werden nach kurzer Pause selbst gespeichert (Autosave, Anzeige oben); Farbfelder hüllt sf-color.js in den Hub-Baustein
 * (HubColorPicker, nach jedem Zeichnen ausdrücklich); Rückfragen über HubConfirm. Bearbeitbar ist, was die API als canEdit meldet.
 */
(function () {
  'use strict';
  var cfgEl = document.getElementById('sf-design-cfg');
  var body = document.getElementById('sfDesignBody');
  var tabsEl = document.getElementById('sfDesignTabs');
  var stateEl = document.getElementById('sfDesignState');
  if (!cfgEl || !body || !tabsEl) return;
  var cfg = JSON.parse(cfgEl.textContent);
  var T = cfg.tx;
  var RO = true;   // bis die API-Antwort «canEdit» liefert (einzige Quelle der Rechte)
  var roEl = document.getElementById('sfDesignReadOnly');
  var design = { palette: [], styles: [], elements: [] };
  var tab = 'colors';
  var fontData = null;
  try { fontData = JSON.parse(document.getElementById('sf-font-data').textContent); } catch (e) { fontData = null; }
  var HEX = /^#[0-9a-fA-F]{6}$/;

  function newId() {
    var a = new Uint8Array(6);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  function el(tag, attrs, kids) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (v === false || v === null || v === undefined) return;
      if (k === 'text') n.textContent = v;
      else if (k === 'class') n.className = v;
      else n.setAttribute(k, v === true ? '' : String(v));
    });
    (kids || []).forEach(function (c) { if (c) n.appendChild(c); });
    return n;
  }

  /* ---------- Speichern ---------- */
  var timer = null, saving = false, dirty = false;

  function setState(msg, isErr) {
    stateEl.textContent = msg || '';
    stateEl.classList.toggle('is-error', !!isErr);
  }

  function post(action, extra) {
    var data = { action: action, set_id: cfg.setId, csrf_token: cfg.csrf };
    Object.keys(extra || {}).forEach(function (k) { data[k] = extra[k]; });
    var fd = new FormData();
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch('design_api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  function changed() {
    if (RO) return;
    dirty = true;
    setState(T.saving);
    clearTimeout(timer);
    timer = setTimeout(flush, 700);
  }

  function flush() {
    if (saving || !dirty) return;
    saving = true;
    dirty = false;
    post('save', { design: JSON.stringify(design) }).then(function (res) {
      saving = false;
      if (!res || !res.ok) { dirty = true; setState((res && res.message) || T.save_failed, true); return; }
      if (res.ff && !res.ff.local && !res.ff.saved) setState(T.ff_not_saved, true);   // Arbeitskopie ok, FileForge-Datei nicht
      else setState(dirty ? T.saving : T.saved);
      if (dirty) flush();
    }).catch(function () {
      saving = false; dirty = true; setState(T.save_failed, true);
    });
  }
  window.addEventListener('beforeunload', function (e) { if (dirty || saving) { e.preventDefault(); e.returnValue = ''; } });

  /* ---------- Bausteine ---------- */
  function field(label, input) {
    return el('label', { class: 'hub-admin-field' }, [el('span', { text: label }), input]);
  }
  function text(value, onInput, label) {
    var i = el('input', { type: 'text', value: value, 'aria-label': label, disabled: RO });
    i.addEventListener('input', function () { onInput(i.value); });
    return i;
  }
  function num(value, step, min, onInput, label) {
    var i = el('input', { type: 'number', value: value, step: step, min: min, 'aria-label': label, disabled: RO });
    i.addEventListener('input', function () { var v = parseFloat(i.value); if (isFinite(v)) onInput(v); });
    return i;
  }
  function colorInput(value, onInput, label) {
    var i = el('input', { type: 'color', value: HEX.test(value) ? value : '#000000', 'aria-label': label, disabled: RO });
    var fn = function () { onInput(i.value); };
    i.addEventListener('input', fn);
    i.addEventListener('change', fn);
    return i;
  }
  function ask(message, okLabel) {
    return window.HubConfirm
      ? window.HubConfirm.ask({ message: message, okLabel: okLabel || T.remove, danger: true })
      : Promise.resolve(false);   // ohne Baustein nichts Unbestätigtes löschen
  }
  function btn(label, onClick, extra) {
    var b = el('button', { type: 'button', class: 'hub-btn hub-btn--ghost hub-btn--sm', disabled: RO || (extra && extra.disabled), 'aria-label': (extra && extra.aria) || label, text: label });
    b.addEventListener('click', onClick);
    return b;
  }
  function move(list, i, d) {
    var j = i + d;
    if (j < 0 || j >= list.length) return;
    var x = list.splice(i, 1)[0];
    list.splice(j, 0, x);
    changed(); render();
  }
  function rowTools(list, i, extraBtns) {
    var kids = [
      btn('↑', function () { move(list, i, -1); }, { aria: T.move_up, disabled: i === 0 }),
      btn('↓', function () { move(list, i, 1); }, { aria: T.move_down, disabled: i === list.length - 1 })
    ].concat(extraBtns || []);
    return el('div', { class: 'sf-design__tools' }, kids);
  }
  function addBar(label, onClick) {
    return RO ? null : el('div', { class: 'sf-design__add' }, [btn('+ ' + label, onClick)]);
  }
  function empty(msg) { return el('div', { class: 'empty-state', text: msg }); }
  function hint(msg) { return el('p', { class: 'muted small', text: msg }); }

  function colorOfRole(id) {
    for (var i = 0; i < design.palette.length; i++) if (design.palette[i].id === id) return design.palette[i].color;
    return null;
  }
  function styleColor(s) {
    var c = s.colorRole ? colorOfRole(s.colorRole) : null;
    if (!c && s.color) c = s.color;
    return HEX.test(c || '') ? c : '#111111';
  }

  /* ---------- Reiter Farben ---------- */
  function table(heads, rows) {
    var tr = el('tr', {}, heads.map(function (h) { return el('th', { scope: 'col', class: h[1] || '', text: h[0] }); }));
    return el('div', { class: 'sf-design__tblwrap' }, [el('table', { class: 'sf-design__tbl' }, [
      el('thead', {}, [tr]), el('tbody', {}, rows)])]);
  }
  function cell(node, cls) { return el('td', { class: cls || '' }, [node]); }

  /* Palette aus einem Hub-Set übernehmen (4.45.0): Rollen mit gleichem Namen (ohne Gross-/Kleinschreibung) bekommen die Farbe, neue werden
     angelegt, andere bleiben und werden nur gemeldet. Id bleibt, die Stile folgen. Keine dauernde Verbindung zum Hub-Set. */
  function fill(tpl, vars) {
    return String(tpl).replace(/\{(\w+)\}/g, function (m, k) { return vars[k] === undefined ? m : String(vars[k]); });
  }
  function applyHubSet(hs) {
    var byName = {};
    design.palette.forEach(function (p) { byName[String(p.name).trim().toLowerCase()] = p; });
    var updated = 0, added = 0, hit = {};
    hs.colors.forEach(function (c) {
      var key = c.name.trim().toLowerCase();
      var p = byName[key];
      if (p) { p.color = c.hex; updated++; }
      else { p = { id: newId(), name: c.name, color: c.hex }; design.palette.push(p); byName[key] = p; added++; }
      hit[key] = true;
    });
    var notIn = design.palette.filter(function (p) { return !hit[String(p.name).trim().toLowerCase()]; }).map(function (p) { return p.name; });
    changed(); render();
    setState(fill(T.hubset_done, { set: hs.name, updated: updated, added: added }) + (notIn.length ? ' ' + fill(T.hubset_notin, { names: notIn.join(', ') }) : ''));
  }
  function hubSetPicker() {
    var sets = (cfg.hubSets || []).filter(function (h) { return h && h.name && h.colors && h.colors.length; });
    if (RO || !sets.length) return null;
    var sel = el('select', { 'aria-label': T.hubset_label });
    sel.appendChild(el('option', { value: '', selected: true, text: T.hubset_choose }));
    sets.forEach(function (h, i) { sel.appendChild(el('option', { value: String(i), text: h.name })); });
    sel.addEventListener('change', function () {
      var hs = sets[parseInt(sel.value, 10)];
      sel.value = '';
      if (!hs) return;
      var go = function () { applyHubSet(hs); };
      if (!design.palette.length) { go(); return; }   // nichts zu überschreiben
      if (!window.HubConfirm) return;                  // ohne Baustein nichts Unbestätigtes überschreiben
      window.HubConfirm.ask({ message: fill(T.hubset_confirm, { set: hs.name }), okLabel: T.hubset_ok }).then(function (ok) { if (ok) go(); });
    });
    return el('div', { class: 'sf-design__hubset' }, [field(T.hubset_label, sel)]);
  }

  function viewColors() {
    var wrap = el('div', {}, [hint(T.colors_hint), hubSetPicker()]);
    if (!design.palette.length) { wrap.appendChild(empty(T.palette_empty)); }
    else {
      wrap.appendChild(table([[T.name], [T.color, 'sf-design__col-color'], ['', 'sf-design__col-act']], design.palette.map(function (p, i) {
        return el('tr', {}, [
          cell(text(p.name, function (v) { p.name = v; changed(); }, T.name)),
          cell(colorInput(p.color, function (v) { p.color = v; changed(); }, T.color), 'sf-design__col-color'),
          cell(rowTools(design.palette, i, [btn(T.remove, function () { removeColor(i); })]), 'sf-design__col-act')
        ]);
      })));
    }
    wrap.appendChild(addBar(T.add_color, function () {
      design.palette.push({ id: newId(), name: T.new_color, color: '#2563eb' });
      changed(); render();
    }));
    return wrap;
  }
  function removeColor(i) {
    var p = design.palette[i];
    var used = design.styles.some(function (s) { return s.colorRole === p.id; });
    var go = function () {
      if (used) {
        design.styles.forEach(function (s) {
          if (s.colorRole === p.id) { s.color = p.color; delete s.colorRole; }
        });
      }
      design.palette.splice(i, 1);
      changed(); render();
    };
    if (used) ask(T.palette_in_use).then(function (ok) { if (ok) go(); }); else go();
  }

  /* ---------- Reiter Schriftstile ---------- */
  function toggle(s, key, label, glyph, css, preview) {
    var on = !!s[key];
    var b = el('button', { type: 'button', class: 'hub-btn hub-btn--ghost hub-btn--sm sf-design__fmt' + (on ? ' is-active' : ''), 'aria-pressed': on ? 'true' : 'false', title: label, 'aria-label': label, disabled: RO, text: glyph, style: css });
    b.addEventListener('click', function () {
      s[key] = !s[key];
      b.classList.toggle('is-active', !!s[key]);
      b.setAttribute('aria-pressed', s[key] ? 'true' : 'false');
      preview(); changed();
    });
    return b;
  }

  function applyPreview(node, s) {
    var st = node.style;
    st.fontFamily = s.fontFamily ? '"' + String(s.fontFamily).replace(/["\\]/g, '') + '", sans-serif' : '';
    st.fontSize = Math.min(Math.max(s.fontSize || 18, 8), 56) + 'px';
    st.fontWeight = s.fontWeight === 'bold' ? '700' : '400';
    st.fontStyle = s.italic ? 'italic' : 'normal';
    st.textDecoration = [s.underline ? 'underline' : '', s.strikethrough ? 'line-through' : ''].join(' ').trim() || 'none';
    st.textTransform = s.uppercase ? 'uppercase' : 'none';
    st.fontVariant = s.smallCaps ? 'small-caps' : 'normal';
    st.textAlign = ['left', 'center', 'right', 'justify'].indexOf(s.align) >= 0 ? s.align : 'left';
    st.lineHeight = String(s.lineHeight || 1.2);
    st.letterSpacing = (s.letterSpacing || 0) + 'em';   // wie Editor und Präsentation: Bruchteil der Schrifthöhe (4.54.3, vorher px)
    st.color = styleColor(s);
    st.background = colorOfRole('background') || '#111111';   // Folienhintergrund aus der Palette (Rolle «background»), sonst dunkel wie die Folien
  }

  function styleCard(s, i) {
    var prev = el('div', { class: 'sf-design__preview', 'aria-label': T.preview, text: T.preview_text });
    var upd = function () { applyPreview(prev, s); };
    upd();

    var sel = el('select', { 'data-sf-font-select': '', 'aria-label': T.font, disabled: RO }, [el('option', { value: s.fontFamily || '', selected: true, text: s.fontFamily || '' })]);
    sel.addEventListener('change', function () { s.fontFamily = sel.value; upd(); changed(); });
    setTimeout(function () {
      if (window.SfFontSelect && fontData) window.SfFontSelect.attach(sel, fontData);
    }, 0);

    var align = el('select', { 'aria-label': T.align, disabled: RO });
    [['left', T.align_left], ['center', T.align_center], ['right', T.align_right], ['justify', T.align_justify]].forEach(function (o) {
      align.appendChild(el('option', { value: o[0], selected: (s.align || 'left') === o[0], text: o[1] }));
    });
    align.addEventListener('change', function () { s.align = align.value; upd(); changed(); });

    // Anführungszeichen (17.12.2026): kommen beim Anzeigen dazu, wenn der Text sie nicht schon hat
    var quotes = el('select', { 'aria-label': T.quotes, disabled: RO });
    [['', T.quotes_none], ['guillemets', T.quotes_guillemets], ['straight', T.quotes_straight], ['german', T.quotes_german]].forEach(function (o) {
      quotes.appendChild(el('option', { value: o[0], selected: (s.quotes || '') === o[0], text: o[1] }));
    });
    // Aufzählungszeichen (17.12.2026): für Listenpunkte mit «- » im Text
    var bullet = el('select', { 'aria-label': T.bullet, disabled: RO });
    [['', T.bullet_disc], ['dash', T.bullet_dash], ['square', T.bullet_square], ['circle', T.bullet_circle], ['check', T.bullet_check], ['arrow', T.bullet_arrow], ['none', T.bullet_none]].forEach(function (o) {
      bullet.appendChild(el('option', { value: o[0], selected: (s.bullet || '') === o[0], text: o[1] }));
    });
    bullet.addEventListener('change', function () { if (bullet.value) s.bullet = bullet.value; else delete s.bullet; changed(); });
    quotes.addEventListener('change', function () { if (quotes.value) s.quotes = quotes.value; else delete s.quotes; changed(); });

    // Farbe: Rolle der Palette oder freie Farbe
    var role = el('select', { 'aria-label': T.color_role, disabled: RO });
    role.appendChild(el('option', { value: '', selected: !s.colorRole, text: T.color_free }));
    design.palette.forEach(function (p) { role.appendChild(el('option', { value: p.id, selected: s.colorRole === p.id, text: p.name })); });
    var free = colorInput(s.color || styleColor(s), function (v) { s.color = v; upd(); changed(); }, T.color);
    var freeWrap = el('div', {}, [free]);
    freeWrap.hidden = !!s.colorRole;
    role.addEventListener('change', function () {
      if (role.value) { s.colorRole = role.value; delete s.color; }
      else { delete s.colorRole; s.color = free.value; }
      freeWrap.hidden = !!s.colorRole;
      upd(); changed();
    });

    var fmt = el('div', { class: 'sf-design__fmts', role: 'group', 'aria-label': T.format }, [
      toggle({ get fontWeight() { return s.fontWeight === 'bold'; }, set fontWeight(v) { s.fontWeight = v ? 'bold' : 'normal'; } }, 'fontWeight', T.bold, 'B', 'font-weight:700', upd),
      toggle(s, 'italic', T.italic, 'I', 'font-style:italic', upd),
      toggle(s, 'underline', T.underline, 'U', 'text-decoration:underline', upd),
      toggle(s, 'strikethrough', T.strikethrough, 'S', 'text-decoration:line-through', upd),
      toggle(s, 'uppercase', T.uppercase, 'AA', 'font-size:.8em', upd),
      toggle(s, 'smallCaps', T.smallcaps, 'Aa', 'font-variant:small-caps', upd)
    ]);

    var head = el('div', { class: 'sf-design__row' }, [
      field(T.name, text(s.name, function (v) { s.name = v; changed(); }, T.name)),
      rowTools(design.styles, i, [
        btn(T.duplicate, function () {
          var c = JSON.parse(JSON.stringify(s));
          c.id = newId(); c.name = s.name + ' ' + T.copy_suffix;
          design.styles.splice(i + 1, 0, c); changed(); render();
        }),
        btn(T.remove, function () { removeStyle(i); })
      ])
    ]);
    return el('div', { class: 'sf-design__card' }, [
      head,
      el('div', { class: 'sf-design__grid' }, [
        field(T.font, sel),
        field(T.size, num(s.fontSize || 18, 1, 6, function (v) { s.fontSize = v; upd(); changed(); }, T.size)),
        field(T.align, align),
        field(T.quotes, quotes),
        field(T.bullet, bullet),
        field(T.line_height, num(s.lineHeight || 1.2, 0.05, 0.5, function (v) { s.lineHeight = v; upd(); changed(); }, T.line_height)),
        field(T.letter_spacing, num(s.letterSpacing || 0, 0.01, -0.2, function (v) { s.letterSpacing = v; upd(); changed(); }, T.letter_spacing)),
        field(T.color_role, role),
        el('div', { class: 'hub-admin-field' }, [el('span', { text: T.color }), freeWrap]),
        el('div', { class: 'hub-admin-field' }, [el('span', { text: T.format }), fmt])
      ]),
      prev
    ]);
  }
  function removeStyle(i) {
    var s = design.styles[i];
    var used = design.elements.some(function (e) { return e.styleId === s.id; });
    var go = function () {
      design.elements.forEach(function (e) { if (e.styleId === s.id) e.styleId = ''; });
      design.styles.splice(i, 1);
      changed(); render();
    };
    if (used) ask(T.confirm_remove_style_used).then(function (ok) { if (ok) go(); }); else go();
  }
  function viewStyles() {
    var wrap = el('div', {}, [hint(T.styles_hint)]);
    if (!design.styles.length) wrap.appendChild(empty(T.styles_empty));
    design.styles.forEach(function (s, i) { wrap.appendChild(styleCard(s, i)); });
    wrap.appendChild(addBar(T.add_style, function () {
      design.styles.push({ id: newId(), name: T.new_style, fontFamily: 'Open Sans', fontSize: 32, fontWeight: 'normal', italic: false, underline: false, strikethrough: false, uppercase: false, smallCaps: false, align: 'left', lineHeight: 1.2, letterSpacing: 0, color: '#111111' });
      changed(); render();
    }));
    return wrap;
  }

  /* ---------- Reiter Folienelemente ---------- */
  function viewElements() {
    var wrap = el('div', {}, [hint(T.elements_hint)]);
    if (!design.elements.length) { wrap.appendChild(empty(T.elements_empty)); }
    else {
      // Doppelte Kennungen warnen (Urs 17.12.): sonst steht nur das erste Element als Set-Platzhalter zur Verfügung
      var dupWarn = el('p', { class: 'sf-design__dup', role: 'status', style: 'color:#d9534f;margin:8px 0;' });
      var checkDup = function () {
        var seen = {}, dups = [];
        design.elements.forEach(function (e) {
          var r = String(e.role || '').toLowerCase();
          if (r === '') return;
          if (seen[r] && dups.indexOf(r) === -1) dups.push(r);
          seen[r] = true;
        });
        dupWarn.textContent = dups.length ? T.role_dup.replace('{roles}', dups.join(', ')) : '';
      };
      wrap.appendChild(dupWarn);
      wrap.appendChild(table([[T.name], [T.role], [T.style], ['', 'sf-design__col-act']], design.elements.map(function (e, i) {
        var sel = el('select', { 'aria-label': T.style, disabled: RO });
        sel.appendChild(el('option', { value: '', selected: !e.styleId, text: T.style_none }));
        design.styles.forEach(function (s) { sel.appendChild(el('option', { value: s.id, selected: e.styleId === s.id, text: s.name })); });
        sel.addEventListener('change', function () { e.styleId = sel.value; changed(); });
        return el('tr', {}, [
          cell(text(e.name, function (v) { e.name = v; changed(); }, T.name)),
          cell(text(e.role, function (v) { e.role = v; checkDup(); changed(); }, T.role)),
          cell(sel),
          cell(rowTools(design.elements, i, [btn(T.remove, function () {
            ask(T.confirm_remove.replace('{name}', e.name)).then(function (ok) {
              if (!ok) return;
              design.elements.splice(i, 1); changed(); render();
            });
          })]), 'sf-design__col-act')
        ]);
      })));
      checkDup();
    }
    wrap.appendChild(addBar(T.add_element, function () {
      design.elements.push({ id: newId(), name: T.new_element, role: 'element_' + newId().slice(0, 6), styleId: '' });
      changed(); render();
    }));
    return wrap;
  }

  /* ---------- Rahmen ---------- */
  var TABS = [['colors', 'tab_colors', viewColors], ['styles', 'tab_styles', viewStyles], ['elements', 'tab_elements', viewElements]];

  function selectTab(key, focus) {
    tab = key;
    render();
    if (focus) { var cur = tabsEl.querySelector('[aria-selected="true"]'); if (cur) cur.focus(); }
  }

  function render() {
    tabsEl.textContent = '';
    TABS.forEach(function (t) {
      var on = t[0] === tab;
      var a = el('a', { href: '#' + t[0], role: 'tab', id: 'sfDesignTab-' + t[0], class: 'hub-list-tab' + (on ? ' is-active' : ''), 'aria-selected': on ? 'true' : 'false', 'aria-controls': 'sfDesignBody', tabindex: on ? '0' : '-1', text: T[t[1]] });
      a.addEventListener('click', function (ev) { ev.preventDefault(); selectTab(t[0], true); });
      a.addEventListener('keydown', function (ev) {
        var idx = TABS.findIndex(function (x) { return x[0] === tab; });
        var n = ev.key === 'ArrowRight' ? idx + 1 : ev.key === 'ArrowLeft' ? idx - 1 : ev.key === 'Home' ? 0 : ev.key === 'End' ? TABS.length - 1 : -1;
        if (n < 0) return;
        ev.preventDefault();
        selectTab(TABS[(n + TABS.length) % TABS.length][0], true);
      });
      tabsEl.appendChild(a);
    });
    body.textContent = '';
    body.setAttribute('role', 'tabpanel');
    body.setAttribute('aria-labelledby', 'sfDesignTab-' + tab);
    TABS.forEach(function (t) { if (t[0] === tab) body.appendChild(t[2]()); });
    body.setAttribute('aria-busy', 'false');
  }

  function load() {
    post('get').then(function (res) {
      if (!res || !res.ok || !res.design) throw new Error((res && res.message) || T.load_failed);
      RO = !res.canEdit;
      if (roEl) roEl.hidden = !RO;
      var d = res.design;
      design = { palette: d.palette || [], styles: d.styles || [], elements: d.elements || [] };
      render();
    }).catch(function (err) {
      body.textContent = '';
      body.setAttribute('aria-busy', 'false');
      body.appendChild(el('div', { class: 'alert alert-error', text: (err && err.message) || T.load_failed }));
    });
  }
  load();
})();
