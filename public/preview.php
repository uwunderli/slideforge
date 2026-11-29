<?php
require __DIR__ . '/../config.php';
Auth::requireLogin();
$me = Auth::currentUser();

$id = $_GET['id'] ?? '';
if (!Presentation::canView($id, $me['id'])) {
    http_response_code(403);
    die('Kein Zugriff auf diese Präsentation.');
}

$meta = Presentation::getMeta($id);
$slidesData = Presentation::getSlides($id);
$slideCount = count($slidesData['slides'] ?? []);
$startSlide = 0;
if (isset($_GET['slide'])) {
    $startSlide = max(0, min(max(0, $slideCount - 1), (int)$_GET['slide']));
}
/* Abspielen im Editor (3.11.0, ab 3.12.3 ganze Präsentation ab Start-Index): Effekte Schritt für Schritt, nach dem letzten
   Schritt mit dem Folienübergang zur nächsten Folie, am Folienanfang zurück auf die vorige (Endzustand) — wie die Präsentation.
   Der Editor steuert von aussen (gleiche Herkunft) über window.sfPlay. go=prev: Start im Endzustand, dann einen Schritt zurück. */
$playMode = ($_GET['play'] ?? '') === '1' && isset($_GET['slide']);
$playGoPrev = $playMode && ($_GET['go'] ?? '') === 'prev';
/* Vorschau einer Text-Animation im Effekte-Reiter (4.7.1, Urs 29.11.: «wenn ich einen Effekt anwähle, der gleich mal abspielt»):
   nur diese Folie, ruhig, nur die Text-Animation des Objekts ta (SlideRenderer::textAnimVorschauFolie). Der Editor speichert vorher
   (SFEditor.flush), darum zeigt die Vorschau den aktuellen Stand. auto=1: gleich abspielen, sonst ruhig bis window.sfTaVorschau.abspielen(). */
$taObj = (string)($_GET['ta'] ?? '');
$taMode = !$playMode && isset($_GET['slide']) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $taObj) === 1;
$taAuto = $taMode && ($_GET['auto'] ?? '') === '1';
if ($taMode) {
    $slidesList = array_values($slidesData['slides'] ?? []);
    $slidesData['slides'] = isset($slidesList[$startSlide]) && is_array($slidesList[$startSlide])
        ? [SlideRenderer::textAnimVorschauFolie($slidesList[$startSlide], $taObj)] : [];
    $startSlide = 0;
}
SlideRenderer::setKalenderPraesentation((string)$id);   // Kalender laden im Takt nach (kalender.php, Rechte wie asset.php)
$sections = SlideRenderer::renderSections($slidesData);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($meta['title']) ?></title>
<?= FontLibrary::headMarkup('fonts.css.php') ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/reveal.js@5.1.0/dist/reveal.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/reveal.js@5.1.0/dist/theme/black.css">
<style>html,body{margin:0;height:100%;background:#000;}</style>
<?php if ($taMode): ?>
<style>
html.sf-tav-ruhe .sf-ta-u{animation:none!important;opacity:1!important;}
html.sf-tav-ruhe .sf-ta-bw{animation:none!important;}
html.sf-tav-laden .reveal .slides{visibility:hidden;}
</style>
<?php else: ?>
<?= Exporter::mediaStatusMarkup() ?>
<?php endif; ?>
</head>
<body>
<?php if ($taMode): ?>
<script>document.documentElement.classList.add('sf-tav-laden'<?= $taAuto ? '' : ", 'sf-tav-ruhe'" ?>);</script>
<?php endif; ?>
<div class="reveal">
  <div class="slides">
    <?= $sections ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/reveal.js@5.1.0/dist/reveal.js"></script>
<?php if (!$taMode): ?>
<script src="assets/js/reveal-autoslide.js?v=<?= ASSET_VERSION ?>"></script>
<?php endif; ?>
<script>
  Reveal.initialize({
    width: <?= (int)$meta['width'] ?>,
    height: <?= (int)$meta['height'] ?>,
<?php if ($taMode): ?>
    hash: false,
    controls: false,
    progress: false,
    keyboard: false,
    touch: false,
    overview: false,
    loop: false,
    minScale: 0.01,
<?php elseif ($playMode): ?>
    hash: false,
    controls: false,
    progress: false,
    keyboard: false,
    touch: false,
    overview: false,
    loop: false,
<?php else: ?>
    hash: true,
    controls: <?= ($meta['show_controls'] ?? true) ? 'true' : 'false' ?>,
    progress: <?= ($meta['show_progress'] ?? true) ? 'true' : 'false' ?>,
<?php endif; ?>
    center: false, // unsere Objekte sind absolut positioniert (x/y) - reveal.js soll nichts selbst verschieben
    margin: 0
  });

<?php if ($taMode): ?>
  /* Text-Vorschau (4.7.1): Anfang, ~1,5 s stehen (Betonung läuft), dann Ende (bei «Beide»/«Ende»). Neu abspielen: die Textbox
     wird durch eine Kopie ersetzt, das startet die CSS-Animationen von vorn (Zeilennummern bleiben als Inline-Stil erhalten).
     Medien spielen hier nicht ab. Wer darf: wie Abspielen (canView oben). */
  (function () {
    var PAUSE = 1500;
    var uhr = 0;
    function ms(el, n) { var v = parseFloat(getComputedStyle(el).getPropertyValue(n)); return isFinite(v) ? v : 0; }
    function laenge(box) {
      if (!box.querySelector('.sf-ta-u') || !box.classList.contains('sf-ta-in')) return 0;
      return (parseFloat(box.style.getPropertyValue('--sf-ta-n')) || 0) * ms(box, '--sf-ta-step') + ms(box, '--sf-ta-dur');
    }
    function abspielen() {
      clearTimeout(uhr);
      document.documentElement.classList.remove('sf-tav-ruhe');
      var alt = document.querySelector('.reveal .slides section .sf-ta');
      if (!alt) return;
      var box = alt.cloneNode(true);
      box.classList.remove('sf-ta-gehen');
      alt.parentNode.replaceChild(box, alt);
      if (box.classList.contains('sf-ta-out')) {
        uhr = setTimeout(function () { box.classList.add('sf-ta-gehen'); }, laenge(box) + (box.classList.contains('sf-ta-in') ? PAUSE : 800));
      }
    }
    window.sfTaVorschau = { abspielen: abspielen };
    function bereit() {
      document.documentElement.classList.remove('sf-tav-laden');
      if (<?= $taAuto ? 'true' : 'false' ?>) abspielen();
      try { window.parent.postMessage({ type: 'sf-ta-vorschau-bereit' }, window.location.origin); } catch (e) {}
    }
    /* Erst nach Reveal, Seite und Schriften (Umbruch der Zeilen; textAnimJs nummeriert beim Laden). */
    var geladen = new Promise(function (ok) {
      if (document.readyState === 'complete') ok(); else window.addEventListener('load', function () { ok(); });
    });
    var revealBereit = new Promise(function (ok) { Reveal.on('ready', function () { Reveal.slide(0, 0); ok(); }); });
    Promise.all([geladen, revealBereit, document.fonts && document.fonts.ready ? document.fonts.ready : null])
      .then(function () { setTimeout(bereit, 30); });
  })();
<?php else: ?>
  // Medien: Ladehinweis, automatische Wiedergabe nach Verzögerung.
<?= Exporter::mediaRuntimeJs(false) ?>
<?= Exporter::mediaSlideBootJs(false) ?>
<?php endif; ?>
<?php if ($taMode): ?>
<?php elseif ($playMode): ?>
  /* Abspielen (3.11.0/3.12.3): Schritt 0 = Folie vor dem ersten Klick. Weiter/zurück über Schritte und Folien;
     am Ende der letzten Folie bleibt sie stehen. Jeder Schrittwechsel geht als Nachricht an den Editor (Anzeige «Schritt x von y»,
     Mitlaufen). Tasten und Klicks hier gehen ebenfalls an den Editor, damit nur eine Stelle steuert. */
  (function () {
    function total(target) {
      var slide = target || (Reveal.getCurrentSlide && Reveal.getCurrentSlide());
      if (!slide) return 0;
      var seen = {};
      slide.querySelectorAll('.fragment[data-fragment-index]').forEach(function (el) { seen[el.getAttribute('data-fragment-index')] = 1; });
      return Object.keys(seen).length;
    }
    function step() {
      var f = Reveal.getIndices().f;
      return typeof f === 'number' ? f + 1 : 0;
    }
    /* Reveal.next/prev: erst die Schritte der Folie, dann Folienwechsel mit dem eingestellten Übergang;
       rückwärts steht die vorige Folie im Endzustand (reveal.js zeigt Fragmente vergangener Folien). */
    window.sfPlay = {
      next: function () { Reveal.next(); },
      prev: function () { Reveal.prev(); },
      state: function () { return { slide: Reveal.getIndices().h, step: step(), total: total() }; }
    };
    function melden() {
      try { window.parent.postMessage({ type: 'sf-play-step', slide: Reveal.getIndices().h, step: step(), total: total() }, window.location.origin); } catch (e) {}
    }
    Reveal.on('ready', function () {
      window.SlideForgeRevealAutoSlide?.install(Reveal);
      /* Sprung zur Startfolie ohne sichtbaren Übergang (reveal.css: .no-transition). */
      var slidesEl = document.querySelector('.reveal .slides');
      if (slidesEl) slidesEl.classList.add('no-transition');
<?php if ($playGoPrev): ?>
      Reveal.slide(<?= (int)$startSlide ?>, 0, total(Reveal.getSlide(<?= (int)$startSlide ?>)) - 1);
      Reveal.prev();
<?php else: ?>
      Reveal.slide(<?= (int)$startSlide ?>, 0, -1);
<?php endif; ?>
      /* 3.12.12 (Urs 27.11.: «Automatische Animationen laufen auch»): Abspielen ist schon ein Start von Hand,
         darum Zeitsteuerung (Automatisch starten nach, Folie automatisch weiter) nach dem Sprung zur Startfolie freischalten. */
      if (slidesEl) setTimeout(function () {
        slidesEl.classList.remove('no-transition');
        window.SlideForgeRevealAutoSlide?.enableAutoAdvance();
      }, 60);
      else setTimeout(function () { window.SlideForgeRevealAutoSlide?.enableAutoAdvance(); }, 60);
      melden();
    });
    Reveal.on('fragmentshown', melden);
    Reveal.on('fragmenthidden', melden);
    Reveal.on('slidechanged', melden);
    /* 3.12.1: jede Taste an den Editor; welche Taste was tut, bestimmt dort der Katalog (Weitere Befehle, scope «play»). */
    document.addEventListener('keydown', function (e) {
      if (['Control', 'Shift', 'Alt', 'Meta', 'AltGraph'].indexOf(e.key) !== -1) return;
      if (!e.ctrlKey && !e.metaKey && !e.altKey
          && [' ', 'ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Escape', 'Enter', 'Home', 'End'].indexOf(e.key) !== -1) {
        e.preventDefault();
      }
      try {
        window.parent.postMessage({ type: 'sf-play-key', key: e.key, code: e.code, ctrlKey: e.ctrlKey, metaKey: e.metaKey, altKey: e.altKey, shiftKey: e.shiftKey }, window.location.origin);
      } catch (err) {}
    });
    /* 3.12.3: Das Abspiel-Bild lässt Klicks zur Bühne durch (pointer-events: none im Editor); ein Klick beendet dort das Abspielen. */
  })();
<?php else: ?>
  /* In der Vorschau alle Einblendungen sofort zeigen.
     Die Vorschau dient dem Prüfen der Gestaltung, nicht dem Vorführen: Der Editor
     zeigt immer die fertige Folie, reveal.js dagegen baut Fragmente nacheinander auf.
     Dadurch fehlten in der Vorschau Objekte, die im Editor sichtbar waren — was wie
     ein Darstellungsfehler aussah, aber der Animationsstand war. Präsentation und
     Export bleiben unberührt. */
  function sfShowAllFragments() {
    var slide = Reveal.getCurrentSlide && Reveal.getCurrentSlide();
    if (!slide) return;
    slide.querySelectorAll('.fragment').forEach(function (el) {
      // Ausblende-Hüllen (sf-exit) bleiben unsichtbar geschaltet = Objekt sichtbar.
      el.classList.toggle('visible', !el.classList.contains('sf-exit'));
      el.classList.remove('current-fragment');
    });
  }

  Reveal.on('ready', function () {
    window.SlideForgeRevealAutoSlide?.install(Reveal);
    sfShowAllFragments();
  });
  Reveal.on('slidechanged', sfShowAllFragments);
  Reveal.on('fragmentshown', sfShowAllFragments);
  Reveal.on('fragmenthidden', sfShowAllFragments);
  <?php if (isset($_GET['slide'])): ?>
  Reveal.on('ready', function () { Reveal.slide(<?= (int)$startSlide ?>, 0); });
  <?php endif; ?>
<?php endif; ?>
</script>
</body>
</html>
