/**
 * Auto-Weiter für Fragment-/Folien-Zeiten (eigener Timer).
 * Nutzt data-sf-slide-autoslide / data-sf-fragment-autoslide — nicht reveal.js data-autoslide.
 * Referenten-Ansicht: gesperrt bis zum Ende des Starts (sf-present-boot-done); danach gibt present.js Auto-Weiter frei
 * (4.11.2: gleich beim Start, wenn diese Ansicht führt — vorher erst nach dem ersten Klick, darum lief Folie 1 nie von selbst).
 */
(function (global) {
  'use strict';

  let autoTimer = null;
  let autoSlidePaused = false;
  let allowAutoAdvance = false;
  let installedReveal = null;

  /* Angekündigter Folienwechsel (4.6.0): die Text-Animation (SlideRenderer::textAnimJs) startet ihr Ende so früh,
     dass es zum Wechsel fertig ist. Merker {slide, at} für Skripte, die später starten; Ereignisse auf window. */
  const api = { wechsel: null };

  function melden(name, detail) {
    try { global.dispatchEvent(new CustomEvent(name, { detail: detail })); } catch (e) { /* ignore */ }
  }

  function clearAutoTimer() {
    if (autoTimer) {
      clearTimeout(autoTimer);
      autoTimer = null;
    }
    if (api.wechsel) {
      const slide = api.wechsel.slide;
      api.wechsel = null;
      melden('sf-folienwechsel-ab', { slide: slide });
    }
  }

  function setPaused(paused) {
    autoSlidePaused = !!paused;
    if (autoSlidePaused) clearAutoTimer();
  }

  function enableAutoAdvance() {
    allowAutoAdvance = true;
    setPaused(false);
    if (installedReveal) planen(installedReveal, null);
  }

  function isLiveFragment(el) {
    return el && !el.closest('.sf-slide-ghost');
  }

  function liveFragments(slide) {
    return Array.from(slide.querySelectorAll('.fragment')).filter(isLiveFragment);
  }

  function fragmentAutoMs(el) {
    if (!el) return 0;
    const raw = el.getAttribute('data-sf-fragment-autoslide') || el.getAttribute('data-autoslide');
    if (raw == null || raw === '') return 0;
    return parseInt(raw, 10) || 0;
  }

  function slideAutoMs(slide) {
    if (!slide) return 0;
    return parseInt(slide.getAttribute('data-sf-slide-autoslide') || slide.getAttribute('data-autoslide') || '0', 10) || 0;
  }

  /* Dauer eines Effekt-Schritts (4.11.2): längste CSS-Übergangs-/Animationszeit (Verzögerung + Dauer) der gezeigten
     Fragmente und ihrer Teile (Text-Animation je Zeichen/Wort). Endlose Schleifen (Betonung) zählen nicht. Höchstens 60 s. */
  function zeitenMs(dauern, verz, anzahl) {
    const d = String(dauern || '').split(',');
    const v = String(verz || '').split(',');
    const n = String(anzahl || '').split(',');
    let max = 0;
    for (let i = 0; i < d.length; i++) {
      const anz = n.length ? n[i % n.length].trim() : '1';
      if (anz === 'infinite') continue;
      const ms = (parseFloat(d[i]) || 0) * (d[i].indexOf('ms') > 0 ? 1 : 1000) * (parseFloat(anz) || 1)
        + (parseFloat(v[i % v.length]) || 0) * ((v[i % v.length] || '').indexOf('ms') > 0 ? 1 : 1000);
      if (ms > max) max = ms;
    }
    return max;
  }

  function stepDauerMs(els) {
    let max = 0;
    let gezaehlt = 0;
    (els || []).forEach(function (el) {
      if (!el || !el.querySelectorAll) return;
      const alle = [el].concat(Array.from(el.querySelectorAll('*')));
      for (let i = 0; i < alle.length && gezaehlt < 2000; i++, gezaehlt++) {
        const cs = getComputedStyle(alle[i]);
        max = Math.max(max,
          zeitenMs(cs.transitionDuration, cs.transitionDelay, ''),
          cs.animationName && cs.animationName !== 'none' ? zeitenMs(cs.animationDuration, cs.animationDelay, cs.animationIterationCount) : 0);
      }
    });
    return Math.min(60000, Math.round(max));
  }

  function setTimer(Reveal, ms) {
    autoTimer = setTimeout(function () {
      autoTimer = null;
      if (autoSlidePaused || !allowAutoAdvance) return;
      if (!Reveal || typeof Reveal.next !== 'function') return;
      try { Reveal.next(); } catch (e) { /* ignore */ }
    }, Math.max(0, ms));
  }

  /* Folienwechsel in ms ankündigen (4.6.0) und auslösen. */
  function wechselIn(Reveal, slide, ms) {
    setTimer(Reveal, ms);
    api.wechsel = { slide: slide, at: Date.now() + ms };
    melden('sf-folienwechsel', { slide: slide, ms: ms });
  }

  /* Ende der Abfolge ohne Klick einer Gruppe (4.12.0): Texte «mit/nach vorherigem» samt Verzögerungen und Ausblenden ohne Klick,
     gerechnet von textAnimJs (SfTextAnim.ende; Gruppe 0 = Folienstart, sonst data-fragment-index des Klick-Schritts). Ohne Skript 0. */
  function gruppenEndeMs(slide, gruppe) {
    const T = global.SfTextAnim;
    if (!T || typeof T.ende !== 'function') return 0;
    try { return Math.min(60000, Math.max(0, Math.round(T.ende(slide, gruppe) || 0))); } catch (e) { return 0; }
  }

  /*
   * Nächsten Schritt planen. gezeigt = eben gezeigte Fragmente (null = Folienstart).
   * Ohne Auto-Weiter der Folie wie bisher: nur Schritte mit eigener Zeit (animAutoAdvance) laufen von selbst.
   * Mit Auto-Weiter (autoAdvance > 0, 4.11.2, wie PowerPoint «Nach: n s»): alle Schritte laufen ohne Klick nacheinander —
   * ein Schritt mit eigener Zeit nach dieser Zeit, sonst sobald der vorherige fertig ist; die Folie wechselt autoAdvance
   * nach dem Ende des letzten Schritts. Klick/Pfeil plant neu (überspringt), Pause löscht den Zeitgeber.
   * 4.12.0: «Ende» schliesst die Abfolge ohne Klick ein (gruppenEndeMs): ab Folienstart die Texte/Ausblenden ohne Klick,
   * nach einem Schritt die ohne Klick an ihm hängenden. Vorher zählte der Wechsel bei Folien ohne Klick-Schritte ab Folienstart
   * (3 s Auto-Weiter liefen ab, bevor die Texte fertig waren, und das Ende «zum Wechsel» setzte mitten im Anfang ein).
   */
  function planen(Reveal, gezeigt) {
    clearAutoTimer();
    if (autoSlidePaused || !allowAutoAdvance) return;
    const slide = Reveal.getCurrentSlide && Reveal.getCurrentSlide();
    if (!slide) return;
    const frags = liveFragments(slide);
    const folieMs = slideAutoMs(slide);
    if (!frags.length) {
      if (folieMs > 0) wechselIn(Reveal, slide, gruppenEndeMs(slide, 0) + folieMs);
      return;
    }
    const avail = Reveal.availableFragments && Reveal.availableFragments();
    const weiter = !!(avail && avail.next);
    let eigen = 0;
    let dauer = 0;
    if (gezeigt) {
      gezeigt.forEach(function (f) { eigen = Math.max(eigen, fragmentAutoMs(f)); });
      const idx = gezeigt[0].getAttribute('data-fragment-index');
      dauer = Math.max(stepDauerMs(gezeigt), idx != null ? gruppenEndeMs(slide, idx) : 0);
    } else {
      eigen = parseInt(slide.getAttribute('data-sf-first-autoadvance') || '0', 10) || 0;
      dauer = gruppenEndeMs(slide, 0);
    }
    if (weiter) {
      if (gezeigt === null && frags.some(function (f) { return f.classList.contains('visible'); })) {
        // Mitten in der Folie (zurück geblättert): nur mit Auto-Weiter fortsetzen.
        if (folieMs > 0) setTimer(Reveal, 0);
        return;
      }
      if (eigen > 0) setTimer(Reveal, eigen);
      else if (folieMs > 0) setTimer(Reveal, dauer);
      return;
    }
    if (folieMs > 0) wechselIn(Reveal, slide, dauer + folieMs);
  }

  function stripNativeAutoslideAttrs(root) {
    const scope = root || document;
    scope.querySelectorAll('.slides section[data-autoslide]').forEach(function (sec) {
      if (!sec.hasAttribute('data-sf-slide-autoslide')) {
        sec.setAttribute('data-sf-slide-autoslide', sec.getAttribute('data-autoslide'));
      }
      sec.removeAttribute('data-autoslide');
    });
    scope.querySelectorAll('.slides .fragment[data-autoslide]').forEach(function (frag) {
      if (!frag.hasAttribute('data-sf-fragment-autoslide')) {
        frag.setAttribute('data-sf-fragment-autoslide', frag.getAttribute('data-autoslide'));
      }
      frag.removeAttribute('data-autoslide');
    });
  }

  function install(Reveal, opts) {
    if (!Reveal || !Reveal.on) return;
    if (Reveal._sfAutoSlideInstalled) return;
    Reveal._sfAutoSlideInstalled = true;
    installedReveal = Reveal;
    Reveal.configure({ autoSlide: 0, autoSlideStoppable: true });
    stripNativeAutoslideAttrs(document);

    if (opts && opts.pausedUntilBoot) {
      autoSlidePaused = true;
      allowAutoAdvance = false;
    }

    const afterPaint = function (fn) {
      requestAnimationFrame(function () { requestAnimationFrame(fn); });
    };

    Reveal.on('fragmentshown', function (event) {
      afterPaint(function () {
        const liste = (event && (event.fragments || (event.fragment ? [event.fragment] : []))) || [];
        const live = Array.from(liste).filter(isLiveFragment);
        if (!live.length) return;
        planen(Reveal, live);
      });
    });
    Reveal.on('fragmenthidden', clearAutoTimer);
    Reveal.on('slidechanged', function () {
      clearAutoTimer();
      afterPaint(function () {
        // Kein allowAutoAdvance hier — Boot-/slide(0)-Events würden sonst Folie 1 wegschieben.
        planen(Reveal, null);
      });
    });
    Reveal.on('ready', function () {
      stripNativeAutoslideAttrs(document);
      afterPaint(function () { planen(Reveal, null); });
    });

    window.addEventListener('message', function (e) {
      if (!e.data) return;
      if (e.data.type === 'sf-present-boot-done') {
        // Nur entsperren — Auto-Weiter erst nach manueller Navigation.
        setPaused(false);
        clearAutoTimer();
        return;
      }
      if (e.data.type === 'sf-present-enable-auto') {
        enableAutoAdvance();
      }
      if (e.data.type === 'sf-present-disable-auto') {
        // 4.11.3 (Controller A1): Führung verloren — nicht mehr selbst blättern
        allowAutoAdvance = false;
        clearAutoTimer();
      }
    });
  }

  global.SlideForgeRevealAutoSlide = Object.assign(api, {
    install: install,
    setPaused: setPaused,
    clear: clearAutoTimer,
    enableAutoAdvance: enableAutoAdvance,
  });
})(window);
