(function (global) {
  'use strict';

  const ICONS = {
    undo: '<path d="M9 14l-4-4 4-4"/><path d="M5 10h11a4 4 0 0 1 0 8h-1"/>',
    back_editor: {
      strokeWidth: 1.35,
      paths:
        /* Editor: Folienfläche + Stift — Pendant zu Present (Monitor+Play) */
        '<rect x="3.5" y="4" width="14.5" height="12" rx="1.5"/>' +
        '<path d="M6.5 7.5h8.5M6.5 10.5h6"/>' +
        '<path d="M13.2 14.8l5.9-5.9 2.1 2.1-5.9 5.9-2.7.6.6-2.7z" fill="currentColor" stroke="none"/>',
    },
    qr: {
      strokeWidth: 1.4,
      paths:
        '<rect x="4" y="4" width="7" height="7" rx="1"/>' +
        '<rect x="13" y="4" width="7" height="7" rx="1"/>' +
        '<rect x="4" y="13" width="7" height="7" rx="1"/>' +
        '<path d="M13 13h3v3h-3zM17 13h3v2M13 17h2v3M16 16h4v4"/>',
    },
    redo: '<path d="M15 14l4-4-4-4"/><path d="M19 10H8a4 4 0 0 0 0 8h1"/>',
    copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    cut: '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4L8.5 15.5M8.5 8.5L20 20"/>',
    paste: '<rect x="8" y="4" width="8" height="4" rx="1"/><path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>',
    duplicate: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M4 16V6a2 2 0 0 1 2-2h10"/><line x1="12" y1="14" x2="18" y2="14"/><line x1="15" y1="11" x2="15" y2="17"/>',
    group: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    ungroup: '<rect x="2" y="2" width="8" height="8" rx="1"/><rect x="14" y="2" width="8" height="8" rx="1"/><rect x="2" y="14" width="8" height="8" rx="1"/><rect x="14" y="14" width="8" height="8" rx="1"/><path d="M10 6h4M6 10v4M18 10v4M10 18h4"/>',
    spellcheck: '<path d="M4 20h16"/><path d="M6 16l6-10 6 10"/><path d="M8.5 13h7"/><path d="M16 18l2 2 4-4"/>',
    /* Format übertragen (4.10.0): Pinsel wie Office — Bürste oben, Stiel nach unten */
    format_painter: '<rect x="5" y="3" width="13" height="6" rx="1"/><path d="M18 6h2v5h-8v3"/><path d="M10.5 14h3v6a1.5 1.5 0 0 1-3 0z"/>',
    find_replace: '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5L21 21"/><path d="M4 21h7"/><path d="M8 18l-2.5 3"/>',
    notes_to_path: '<path d="M4 6h6"/><path d="M4 12h9"/><path d="M4 18h12"/><path d="M17 9l3 3-3 3"/>',
    slides: {
      strokeWidth: 1.5,
      paths:
        '<rect x="3.5" y="4.5" width="11" height="8.5" rx="1"/>' +
        '<rect x="6.5" y="8.5" width="11" height="8.5" rx="1"/>' +
        '<path d="M8.5 11.5h7M8.5 13.75h4.5"/>',
    },
    presentation: {
      strokeWidth: 1.5,
      paths:
        '<circle cx="12" cy="13" r="7"/>' +
        '<path d="M12 9.5v3.8l2.4 1.4"/>' +
        '<path d="M9 3.5h6"/>' +
        '<path d="M12 3.5v2"/>',
    },
    timebar: {
      strokeWidth: 1.5,
      paths:
        /* Vertikaler Fortschrittsbalken (Zeitleiste) */
        '<rect x="8" y="3" width="8" height="18" rx="2"/>' +
        '<path d="M10 17h4v2h-4z" fill="currentColor" stroke="none"/>' +
        '<path d="M10 12h4v4.5h-4z" fill="currentColor" stroke="none" opacity="0.45"/>',
    },
    navigation: {
      strokeWidth: 1.5,
      paths:
        '<path d="M5 7h11"/>' +
        '<path d="M5 12h8"/>' +
        '<path d="M5 17h11"/>' +
        '<circle cx="18.5" cy="7" r="1.6"/>' +
        '<circle cx="15.5" cy="12" r="1.6"/>' +
        '<circle cx="18.5" cy="17" r="1.6"/>',
    },
    progress_bar: {
      strokeWidth: 1.5,
      paths:
        '<rect x="3.5" y="7" width="17" height="10" rx="1.5"/>' +
        '<path d="M6 12h7" stroke-width="2.5"/>' +
        '<path d="M14.5 12h3.5" opacity="0.35" stroke-width="2.5"/>',
    },
    delete_slides: '<path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12"/><path d="M9 7V4h6v3"/>',
    add_slide: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8"/><path d="M8 12h8"/>',
    insert_presentation: '<rect x="3" y="5" width="14" height="11" rx="1.5"/><path d="M7 19h10"/><path d="M19 8v6"/><path d="M16 11h6"/>',
    text_field: '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 9h8"/><path d="M8 12h8"/><path d="M8 15h5"/>',
    line: '<path d="M5 19L19 5"/>',
    table: '<rect x="4" y="5" width="16" height="14" rx="1.5"/><path d="M4 10h16"/><path d="M4 14.5h16"/><path d="M9.5 10v9"/><path d="M15 10v9"/>',
    /* 4.13.0: Webseite — Pfade aus dem Hub-Sprite (hub-icons.svg #hub-i-globe). */
    webseite: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>',
    calendar: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.2"/><path d="M8 3.5v3M16 3.5v3M3.5 10h17"/>',   /* Hub-Sprite hub-i-calendar */
    datenfeld: '<rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="M6.5 12.5h3l1.5-3.5 2.5 7 1.5-3.5h2.5"/>',   /* 4.15.0: Datenfeld (Rahmen mit Puls) */
    dyntext: '<path d="M4 6h10M9 6v12"/><rect x="14" y="12" width="7" height="7" rx="1.5"/><path d="M14 14.5h7M16.5 11v2M18.5 11v2"/>',   /* 4.17.0: Dynamisches Textfeld (T mit Kalenderblatt) */
    timeline: '<path d="M3 12h16"/><path d="M17 9l3 3-3 3"/><circle cx="7" cy="12" r="1.6"/><circle cx="13" cy="12" r="1.6"/><path d="M7 10V5"/><path d="M13 14v5"/>',
    rect: '<rect x="5" y="6" width="14" height="12" rx="1.5"/>',
    triangle: '<path d="M12 5L20 19H4L12 5z"/>',
    ellipse: '<ellipse cx="12" cy="12" rx="8" ry="6"/>',
    bracket: '<path d="M15 4c0 0-5 1.5-5 5.5 0 2.5 2 3.5 2 5s-2 2.5-2 5C10 23.5 15 25 15 25"/>',
    arrow: '<path d="M5 12h12"/><path d="M13 6l6 6-6 6"/>',
    star: '<path d="M12 3.5l2.2 4.5 5 .7-3.6 3.5.9 5L12 15.4 7.5 17.2l.9-5L4.8 8.7l5-.7L12 3.5z"/>',
    speech_bubble: '<path d="M5 6.5A3.5 3.5 0 0 1 8.5 3h7A3.5 3.5 0 0 1 19 6.5v5a3.5 3.5 0 0 1-3.5 3.5H11l-4 3.5V15H8.5A3.5 3.5 0 0 1 5 11.5v-5z"/>',
    media_image: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="M21 16l-5.5-5.5L5 21"/>',
    media_audio: '<path d="M11 5L6 9H3v6h3l5 4V5z"/><path d="M16 9a4 4 0 0 1 0 6"/><path d="M18.5 6.5a7.5 7.5 0 0 1 0 11"/>',
    media_video: '<rect x="3" y="6" width="14" height="12" rx="2"/><path d="M17 10l4-2v8l-4-2"/>',
    video_ausschnitt: '<path d="M6 2v14a2 2 0 0 0 2 2h14"/><path d="M18 22V8a2 2 0 0 0-2-2H2"/>',
    video_in: '<path d="M6 4v16"/><path d="M10 12h10"/><path d="M16 8l4 4-4 4"/>',
    video_out: '<path d="M18 4v16"/><path d="M4 12h10"/><path d="M10 8l4 4-4 4"/>',
    mediathek: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M8 14l2.5-3 2 2.5L14 11l3 4"/><circle cx="16" cy="9" r="1.2" fill="currentColor" stroke="none"/>',
    spiegeln_h: '<path d="M12 3v18" stroke-dasharray="2 2"/><path d="M9 6L3 18h6z"/><path d="M15 6l6 12h-6z"/>',
    spiegeln_v: '<path d="M3 12h18" stroke-dasharray="2 2"/><path d="M6 9L18 3v6z"/><path d="M6 15l12 6v-6z"/>',
    bild_aehnlich: '<rect x="2" y="4" width="13" height="11" rx="2"/><path d="M5 12l2.5-3 2 2.5"/><circle cx="16.5" cy="16.5" r="3.5"/><path d="M19 19l3 3"/>',
    bible: '<path d="M5 19.5V5a2 2 0 0 1 2-2h12v16H7a2 2 0 0 0-2 2.5z"/><path d="M7 21h12M12 7v6M9.5 9.5h5"/>',
    qrcode: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v1M14 20h1M17 17h4v4h-4"/>',
    from_url: '<path d="M10.5 13.5a3.5 3.5 0 0 0 4.95 0l2.3-2.3a3.5 3.5 0 0 0-4.95-4.95l-1.3 1.3"/><path d="M13.5 10.5a3.5 3.5 0 0 0-4.95 0l-2.3 2.3a3.5 3.5 0 0 0 4.95 4.95l1.3-1.3"/>',
    present: {
      strokeWidth: 1.35,
      paths:
        /* Monitor + Stand, Play als Fläche — wirkt in Tall-Zellen nicht so klobig */
        '<rect x="3.5" y="4.5" width="17" height="10.5" rx="1.5"/>' +
        '<path d="M9.5 18.75h5"/>' +
        '<path d="M12 15v3.75"/>' +
        '<path d="M10.4 7.6v5.3l4.6-2.65-4.6-2.65z" fill="currentColor" stroke="none"/>',
    },
    preview: {
      strokeWidth: 1.5,
      paths:
        '<path d="M2.5 12s3.8-6.5 9.5-6.5S21.5 12 21.5 12s-3.8 6.5-9.5 6.5S2.5 12 2.5 12z"/>' +
        '<circle cx="12" cy="12" r="2.6"/>',
    },
    clock: {
      strokeWidth: 1.5,
      paths:
        '<circle cx="12" cy="12" r="9"/>' +
        '<path d="M12 7v5l3 2"/>',
    },
    laser: {
      strokeWidth: 1.5,
      paths:
        '<circle cx="12" cy="12" r="2.5" fill="currentColor" stroke="none"/>' +
        '<path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/>',
    },
    fullscreen: {
      strokeWidth: 1.5,
      paths:
        '<path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/>',
    },
    notes: {
      strokeWidth: 1.5,
      paths:
        /* Notizzettel mit Linien */
        '<path d="M6 3.5h9.5L18.5 6.5V20a1.5 1.5 0 0 1-1.5 1.5H6A1.5 1.5 0 0 1 4.5 20V5A1.5 1.5 0 0 1 6 3.5z"/>' +
        '<path d="M15 3.5V7h3.5"/>' +
        '<path d="M7.5 11h9M7.5 14.5h9M7.5 18h5.5"/>',
    },
    present_local: {
      strokeWidth: 1.5,
      paths:
        '<rect x="2.5" y="4.5" width="14" height="10.5" rx="1.4"/>' +
        '<path d="M7.5 19h9"/>' +
        '<path d="M12 15v4"/>' +
        '<path d="M18.5 9.5l3 2-3 2v-4z"/>',
    },
    ghost: {
      strokeWidth: 1.5,
      paths:
        /* Fertige Folie als Ghost hinter der Live-Folie */
        '<rect x="6" y="8" width="14" height="10" rx="1.5" opacity="0.4"/>' +
        '<rect x="3" y="5" width="14" height="10" rx="1.5"/>' +
        '<path d="M7 9h6" opacity="0.55"/>' +
        '<path d="M7 12h4" opacity="0.55"/>',
    },
    present_display: {
      strokeWidth: 1.5,
      paths:
        '<rect x="2.5" y="4" width="19" height="12.5" rx="1.8"/>' +
        '<path d="M8 20h8"/>' +
        '<path d="M12 16.5V20"/>' +
        '<path d="M7.5 8.5h9M7.5 11.5h6"/>',
    },
    share: {
      strokeWidth: 1.5,
      paths:
        '<circle cx="18" cy="5.5" r="2.2"/>' +
        '<circle cx="6" cy="12" r="2.2"/>' +
        '<circle cx="18" cy="18.5" r="2.2"/>' +
        '<path d="M8.1 10.9l7.4-4.2M8.1 13.1l7.4 4.2"/>',
    },
    export: {
      strokeWidth: 1.5,
      paths:
        '<path d="M12 3.5v11"/>' +
        '<path d="M7.5 10l4.5 4.5L16.5 10"/>' +
        '<path d="M4.5 18.5h15"/>',
    },
    save: '<path d="M5 3h11l3 3v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M7 3v5h8V3"/><rect x="7" y="13" width="10" height="6" rx="1"/>',
    /* Gerät registrieren: Scan-Rahmen mit Linie (QR von device.php abknipsen) */
    device_scan: '<path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16"/><path d="M4 12h16"/><rect x="8" y="8" width="3" height="3" rx=".5"/><rect x="13" y="13.5" width="3" height="3" rx=".5"/>',
    /* Bildschirme trennen (4.40.0): Bildschirm mit Schrägstrich */
    device_off: '<rect x="3" y="4.5" width="18" height="12" rx="1.8"/><path d="M9 20h6M12 16.5V20"/><path d="M4 3l16 18"/>',
    /* Abspielen (3.11.0): Kreis mit Play-Dreieck */
    play_slide: '<circle cx="12" cy="12" r="9"/><path d="M10 8.5v7l5.5-3.5z" fill="currentColor" stroke="none"/>',
    device: '<rect x="3" y="4.5" width="18" height="12" rx="1.8"/><path d="M9 20h6M12 16.5V20"/><path d="M10 8.5l4 2-4 2z"/>',
    save_copy: '<path d="M8 7V5a2 2 0 0 1 2-2h7l3 3v9a2 2 0 0 1-2 2h-2"/><rect x="4" y="7" width="12" height="14" rx="2"/><path d="M7 7v3h6V7"/>',
    save_copy_only: '<path d="M8 7V5a2 2 0 0 1 2-2h7l3 3v9a2 2 0 0 1-2 2h-2"/><rect x="4" y="7" width="12" height="14" rx="2"/><path d="M10 11v6M7 14h6"/>',
    save_template: '<rect x="3" y="4" width="18" height="14" rx="2"/><path d="M3 9h18"/><path d="M8 9v9"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    master_slide: '<rect x="4" y="5" width="14" height="10" rx="1.5"/><path d="M8 19h12"/><rect x="10" y="9" width="14" height="10" rx="1.5"/>',
    widget: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 12h8"/><path d="M12 8v8"/>',
    /* Ribbon-Leiste (Tabs + Befehls-Kacheln) + Stift — «Anpassen» Editor & Present */
    ribbon_customize: {
      strokeWidth: 1.5,
      paths:
        '<path d="M4 4.5h4.5M10.5 4.5h5"/>' +
        '<rect x="3" y="7" width="18" height="11.5" rx="1.5"/>' +
        '<rect x="5.5" y="9.5" width="3.8" height="6.5" rx="0.7"/>' +
        '<rect x="10.8" y="9.5" width="3.8" height="6.5" rx="0.7"/>' +
        '<path d="M15.4 18.2l5.5-5.5 2 2-5.5 5.5-2.55.55.55-2.55z" fill="currentColor" stroke="none"/>',
    },
    separator: '<path d="M12 4v16"/>',
    slide_move_up: '<rect x="5" y="10" width="14" height="10" rx="1.5"/><path d="M12 7V2.5M9.5 5L12 2.5 14.5 5"/>',
    slide_move_down: '<rect x="5" y="4" width="14" height="10" rx="1.5"/><path d="M12 17v4.5M9.5 19l2.5 2.5 2.5-2.5"/>',
    row_separator: '<path d="M19 5v6a3 3 0 0 1-3 3H7"/><path d="M10 10l-4 4 4 4"/>',
    bg_none: '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M7 17L17 7"/>',
    bg_gradient: '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 20L20 4"/><path d="M8 20h12V8"/>',
    bg_image: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.5" fill="currentColor" stroke="none"/><path d="M21 16l-5.5-5.5a1.5 1.5 0 0 0-2.12 0L7 17"/>',
    bg_video: '<rect x="3" y="6" width="14" height="12" rx="2"/><path d="M17 10l4-2v8l-4-2"/>',
    apply_all: {
      strokeWidth: 1.4,
      paths:
        /* Folie → Stapel: dünnere Rahmen, klarere Silhouette */
        '<rect x="3.5" y="4.5" width="9" height="11" rx="1"/>' +
        '<path d="M5.5 8h5M5.5 10.5h3.5"/>' +
        '<path d="M13.5 10h3"/>' +
        '<path d="M15 7.5L18.5 10.5 15 13.5"/>' +
        '<rect x="16.5" y="5" width="4.5" height="3" rx="0.6"/>' +
        '<rect x="16.5" y="10" width="4.5" height="3" rx="0.6"/>' +
        '<rect x="16.5" y="15" width="4.5" height="3" rx="0.6"/>',
    },
    apply_selected: {
      strokeWidth: 1.4,
      paths:
        '<rect x="4" y="4.5" width="10" height="12" rx="1"/>' +
        '<path d="M6.5 8h5M6.5 10.5h3.5M6.5 13h4"/>' +
        '<path d="M15.5 11.5h4"/>' +
        '<path d="M17.5 9.5L20 12l-2.5 2.5"/>',
    },
    /* 4.0: Einzelbefehle der Start-Gruppen (Zeichen, Absatz, Schriftfarbe) — Symbole für Katalog und «Ribbon anpassen». */
    font: '<path d="M4 19l5-14h1l5 14"/><path d="M6.2 13h6.6"/><path d="M17 9h4M19 9v10"/>',
    font_size: '<path d="M3 19l4.5-12h1L13 19"/><path d="M4.8 15h6.4"/><path d="M17 11l2-2 2 2M17 15l2 2 2-2M19 9v8"/>',
    bold: '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7z"/><path d="M7 12h7a3.5 3.5 0 0 1 0 7H7z"/>',
    italic: '<path d="M10 5h8M6 19h8M14 5l-4 14"/>',
    underline: '<path d="M7 4v7a5 5 0 0 0 10 0V4"/><path d="M5 20h14"/>',
    strikethrough: '<path d="M16.5 7.5A4 3 0 0 0 12 5c-2.5 0-4 1.3-4 3 0 1.4 1 2.3 2.5 2.8"/><path d="M8 16.5c.8 1.6 2.3 2.5 4.2 2.5 2.6 0 4.3-1.4 4.3-3.3 0-.7-.2-1.3-.6-1.7"/><path d="M4 12h16"/>',
    uppercase: '<path d="M2.5 18l4-12h1l4 12"/><path d="M4 14h5"/><path d="M12.5 18l4-12h1l4 12"/><path d="M14 14h5"/>',
    smallcaps: '<path d="M3 18l4.5-12h1L13 18"/><path d="M4.8 14h6.4"/><path d="M14.5 18l3-8h1l3 8"/><path d="M15.7 15.5h4.6"/>',
    bullet_list: '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1.25" fill="currentColor" stroke="none"/><circle cx="4" cy="12" r="1.25" fill="currentColor" stroke="none"/><circle cx="4" cy="18" r="1.25" fill="currentColor" stroke="none"/>',
    number_list: '<path d="M10 6h11M10 12h11M10 18h11"/><path d="M4 7.5h1.5M4.5 6v3"/><path d="M4 16.5c0-1 .8-1.5 1.5-1.5s1.5.6 1.5 1.5c0 .8-.7 1.2-1.5 1.8L4 20"/>',
    line_height: '<path d="M4 7h11"/><path d="M4 12h11"/><path d="M4 17h11"/><path d="M19 8v8"/><path d="M16.5 10.5L19 8l2.5 2.5"/><path d="M16.5 13.5L19 16l2.5-2.5"/>',
    letter_spacing: '<path d="M9 18V6l2.5 2.5L14 6v12"/><path d="M3 12h2.5"/><path d="M18.5 12H21"/><path d="M3 12l1.8-1.5"/><path d="M3 12l1.8 1.5"/><path d="M21 12l-1.8-1.5"/><path d="M21 12l-1.8 1.5"/>',
    align_left: '<path d="M4 6h16M4 12h10M4 18h14"/>',
    align_center: '<path d="M4 6h16M7 12h10M5 18h14"/>',
    align_right: '<path d="M4 6h16M10 12h10M6 18h14"/>',
    color_apply: '<path d="M6 16l5-12h2l5 12"/><path d="M8.2 11h7.6"/><path d="M4 20h16" stroke-width="3"/>',
    text_color: '<rect x="4" y="5" width="11" height="14" rx="1.5"/><path d="M18 10l2 2.5 2-2.5"/>',
    mark_apply: '<path d="M5 19h7"/><path d="M8 15l8-10 3 3-10 8z"/><path d="M4 21.5h16" stroke-width="2"/>',
    mark_color: '<path d="M8 15l8-10 3 3-10 8z"/><path d="M5 19h7"/><path d="M18 15l2 2.5 2-2.5"/>',
    mark_clear: '<path d="M5 19h7"/><path d="M8 15l8-10 3 3-10 8z"/><path d="M15 15l5 5M20 15l-5 5"/>',
    opacity: '<rect x="4" y="4" width="11" height="11" rx="1"/><rect x="9" y="9" width="11" height="11" rx="1" fill="currentColor" fill-opacity="0.28"/>',
    /* 4.0 Schritt 2: Übergänge, Einstellungen, Zoom */
    transition_none: '<rect x="7" y="7" width="10" height="10" rx="1.5"/><path d="M6 6l12 12M18 6L6 18"/>',
    transition_fade: '<rect x="5" y="7" width="9" height="10" rx="1.5" opacity="0.45"/><rect x="10" y="7" width="9" height="10" rx="1.5"/>',
    transition_slide: '<rect x="4" y="7" width="7" height="10" rx="1.5"/><rect x="13" y="7" width="7" height="10" rx="1.5"/><path d="M11 12h2"/><path d="M12.5 10.5L14 12l-1.5 1.5"/>',
    transition_convex: '<path d="M4 17V7c4 0 6-4 8-4s4 4 8 4v10"/><rect x="4" y="7" width="16" height="10" rx="1.5" opacity="0.25"/>',
    transition_concave: '<path d="M4 7h16v10c-4 0-6 4-8 4s-4-4-8-4V7z"/><rect x="4" y="7" width="16" height="10" rx="1.5" opacity="0.25"/>',
    transition_zoom: '<rect x="9" y="9" width="6" height="6" rx="1"/><path d="M15 15l3 3"/><circle cx="12" cy="12" r="7"/>',
    size_width: '<path d="M4 12h16"/><path d="M7 9L4 12l3 3"/><path d="M17 9l3 3-3 3"/><rect x="9" y="7" width="6" height="10" rx="1"/>',
    size_height: '<path d="M12 4v16"/><path d="M9 7l3-3 3 3"/><path d="M9 17l3 3 3-3"/><rect x="7" y="9" width="10" height="6" rx="1"/>',
    safe_margin: '<rect x="3" y="4" width="18" height="16" rx="1.5"/><rect x="7" y="8" width="10" height="8" rx="1" stroke-dasharray="2.5 2"/>',
    zoom_out: '<circle cx="11" cy="11" r="7"/><path d="M16 16l4 4"/><path d="M8 11h6"/>',
    zoom_in: '<circle cx="11" cy="11" r="7"/><path d="M16 16l4 4"/><path d="M8 11h6M11 8v6"/>',
    zoom_level: '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 12h1M11 12h2M16 12h1"/>',
    zoom_fit: '<path d="M4 9V5h4M20 9V5h-4M4 15v4h4M20 15v4h-4"/><rect x="8" y="8" width="8" height="8" rx="1"/>',
  };

  const commandIndex = {};
  let ribbonMeta = {};
  let renderState = null;
  let ribbonRoot = null;
  let widgetStoreId = 'ribbonWidgetTemplates';

  function getRibbonEl() {
    return ribbonRoot || document.getElementById('editorRibbon');
  }

  function getWidgetStore() {
    return document.getElementById(widgetStoreId);
  }

  function svgIcon(name) {
    const entry = ICONS[name];
    if (!entry) return '';
    const paths = typeof entry === 'string' ? entry : entry.paths;
    const strokeWidth = typeof entry === 'object' && entry.strokeWidth != null ? entry.strokeWidth : 1.5;  /* Hub-Standard (hub-ribbon): Strich 1.5 */
    if (!paths) return '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + strokeWidth + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
  }

  function catalogIconHtml(entry) {
    if (!entry) return '';
    const cmd = commandIndex[entry.id] || entry;
    if (cmd.kind === 'separator' || entry.id === 'separator') {
      return '<span class="ribbon-customize-icon" aria-hidden="true">' + svgIcon('separator') + '</span>';
    }
    if (cmd.kind === 'row_separator' || entry.id === 'row_separator') {
      return '<span class="ribbon-customize-icon" aria-hidden="true">' + svgIcon('row_separator') + '</span>';
    }
    const iconName = cmd.icon || entry.icon;
    if (iconName && ICONS[iconName]) {
      return '<span class="ribbon-customize-icon" aria-hidden="true">' + svgIcon(iconName) + '</span>';
    }
    return '<span class="ribbon-customize-icon ribbon-customize-icon-empty" aria-hidden="true"></span>';
  }

  function beginRenderState() {
    renderState = {
      usedDomIds: new Set(),
      usedWidgetTemplates: new Set(),
    };
  }

  function normalizeSpan(span) {
    const cols = Math.max(1, Math.min(16, parseInt(span?.cols ?? span?.[0] ?? 1, 10) || 1));
    const rows = Math.max(1, Math.min(2, parseInt(span?.rows ?? span?.[1] ?? 1, 10) || 1));
    return { cols, rows };
  }

  function defaultGridSpan(cmd) {
    if (cmd.gridSpan) return normalizeSpan(cmd.gridSpan);
    if (cmd.kind === 'separator') return { cols: 1, rows: 2 };
    if (cmd.kind === 'tool' || cmd.kind === 'media' || cmd.kind === 'trigger' || cmd.kind === 'bgtype') {
      return { cols: 1, rows: 2 };
    }
    if (cmd.kind === 'settings') return { cols: 1, rows: 2 };
    if (cmd.kind === 'link') return { cols: 2, rows: 2 };
    if (cmd.id === 'paste') return { cols: 2, rows: 2 };
    if (cmd.id === 'spellcheck') return { cols: 1, rows: 2 };
    return { cols: 1, rows: 1 };
  }

  /** small=1-zeilig (eine Reihe), large=2-zeilig (3+3). */
  function tileSpanFromSize(size, kind, cmdId) {
    if (kind === 'separator') {
      return { cols: 1, rows: size === 'small' ? 1 : 2 };
    }
    return size === 'large' ? { cols: 2, rows: 2 } : { cols: 1, rows: 1 };
  }

  function tileSizeFromSpan(span, kind, cmdId) {
    if (kind === 'separator') {
      return (span?.rows || 2) >= 2 ? 'large' : 'small';
    }
    if ((span?.cols || 1) >= 2 && (span?.rows || 1) >= 2) return 'large';
    return 'small';
  }

  function isTileable(cmd) {
    if (!cmd) return false;
    if (cmd.kind === 'row_separator') return false;
    if (cmd.kind === 'field') return false;   // 4.0: Feld/Knopf aus dem Vorrat hat seine natürliche Breite (gridSpan im Katalog)
    if (cmd.kind === 'widget') return !!cmd.tileable;
    return true;
  }

  function clampSpan(span, maxRows, cmd) {
    const rows = Math.min(span.rows, maxRows);
    if (cmd && cmd.kind === 'field') return { cols: span.cols, rows };   // 4.0: Feld behält seine Breite auch in 1-zeiligen Gruppen
    /* Grosses Symbol (2×2) in 1-zeiliger Gruppe nicht zu 2×1 verkümmern. */
    if (span.rows >= 2 && rows < 2 && span.cols >= 2) {
      return { cols: 1, rows };
    }
    return { cols: span.cols, rows };
  }

  function getGridSpan(cmd, item) {
    if (item && item.gridSpan) return normalizeSpan(item.gridSpan);
    return defaultGridSpan(cmd);
  }

  function extractWidgetBody(widget) {
    if (!widget) return null;
    if (
      widget.classList.contains('ribbon-widget-grid') ||
      widget.classList.contains('ribbon-widget-body') ||
      widget.classList.contains('ribbon-widget-wrap') ||
      widget.classList.contains('ribbon-slide-bg-preview-inner') ||
      widget.classList.contains('ribbon-present-display-inner') ||
      widget.classList.contains('present-ribbon-remote-inner') ||
      widget.classList.contains('present-ribbon-local-inner') ||
      widget.classList.contains('ribbon-settings-slides-inner') ||
      widget.classList.contains('ribbon-settings-presentation-inner')
    ) {
      return widget;
    }
    const widgetId = widget.dataset.widgetId || '';
    if (!widget.classList.contains('ribbon-group') && !widget.classList.contains('ribbon-widget-shell')) {
      return widget;
    }

    /* Layout-Shell liefert das Gruppenlabel — Widget-Label entfernen. */
    widget.querySelectorAll(':scope > .ribbon-group-label').forEach((el) => el.remove());

    const content = widget.querySelector(
      ':scope > .ribbon-widget-grid, ' +
      ':scope > .ribbon-slide-bg-grid, ' +
      ':scope > .ribbon-slide-bg-preview-inner, ' +
      ':scope > .ribbon-slide-timing-inner, ' +
      ':scope > .ribbon-present-display-inner, ' +
      ':scope > .present-ribbon-remote-inner, ' +
      ':scope > .present-ribbon-local-inner, ' +
      ':scope > .ribbon-settings-slides-inner, ' +
      ':scope > .ribbon-settings-presentation-inner, ' +
      ':scope > .ribbon-group-content, ' +
      ':scope > .ribbon-group-items, ' +
      ':scope > .present-config-wrap'
    );

    if (content) {
      if (widgetId && !content.dataset.widgetId) {
        content.dataset.widgetId = widgetId;
      }
      /* Leere Gruppenhülle entfernen, sonst greift takeWidget sie als Nächstes. */
      if (widget.parentNode) widget.remove();
      return content;
    }

    const body = document.createElement('div');
    body.className = 'ribbon-widget-body';
    if (widgetId) body.dataset.widgetId = widgetId;
    while (widget.firstChild) body.appendChild(widget.firstChild);
    if (widget.parentNode) widget.remove();
    return body;
  }

  function createWidgetDuplicatePlaceholder(cmd) {
    const el = document.createElement('div');
    el.className = 'ribbon-widget-dup-hint';
    el.title = cmd.label;
    el.innerHTML = svgIcon('widget') + '<span>' + escapeHtml(cmd.label) + '</span>';
    return el;
  }

  function buildCommandIndex(commands) {
    Object.keys(commandIndex).forEach((k) => delete commandIndex[k]);
    (commands || []).forEach((cmd) => {
      commandIndex[cmd.id] = cmd;
    });
  }

  function widgetHasContent(el) {
    if (!el) return false;
    if (el.children.length > 0) return true;
    return !!(el.textContent && el.textContent.trim());
  }

  function returnWidgetsToStore() {
    const store = getWidgetStore();
    if (!store) return;
    document.querySelectorAll('[data-widget-id]').forEach((el) => {
      if (el.closest('#' + widgetStoreId)) return;
      store.appendChild(el);
    });
    /* Leere Duplikat-Hüllen entfernen, Inhalt behalten. */
    const byId = new Map();
    [...store.querySelectorAll(':scope > [data-widget-id]')].forEach((el) => {
      const id = el.dataset.widgetId;
      if (!id) return;
      const prev = byId.get(id);
      if (!prev) {
        byId.set(id, el);
        return;
      }
      if (widgetHasContent(el) && !widgetHasContent(prev)) {
        prev.remove();
        byId.set(id, el);
      } else {
        el.remove();
      }
    });
  }

  function takeWidget(templateId) {
    const store = getWidgetStore();
    if (!store) return null;
    const nodes = [...store.querySelectorAll('[data-widget-id="' + templateId + '"]')];
    if (!nodes.length) return null;
    const withContent = nodes.find(widgetHasContent);
    const node = withContent || nodes[0];
    nodes.forEach((n) => {
      if (n !== node && !widgetHasContent(n)) n.remove();
    });
    return node;
  }

  function createSeparator(rows) {
    const el = document.createElement('div');
    el.className = 'ribbon-separator';
    el.setAttribute('role', 'separator');
    el.setAttribute('aria-hidden', 'true');
    el.dataset.gridRows = String(rows);
    return el;
  }

  function createCommandButton(cmd, span) {
    const kind = cmd.kind;
    const state = renderState || { usedDomIds: new Set(), usedWidgetTemplates: new Set() };
    const useTall = !span || span.rows >= 2;
    const tallClass = useTall ? ' ribbon-btn-tall' : '';

    if (kind === 'separator') {
      return createSeparator(span?.rows || 2);
    }

    if (kind === 'widget') {
      if (state.usedWidgetTemplates.has(cmd.templateId)) {
        return createWidgetDuplicatePlaceholder(cmd);
      }
      state.usedWidgetTemplates.add(cmd.templateId);
      return takeWidget(cmd.templateId);
    }

    if (kind === 'bgtype') {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ribbon-btn ribbon-grid-btn bg-type-btn' + tallClass;
      btn.dataset.bgtype = cmd.bgType || 'none';
      btn.dataset.ribbonCommand = cmd.id;
      btn.title = cmd.label;
      btn.innerHTML = svgIcon(cmd.icon || 'bg_none') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      return btn;
    }

    if (kind === 'tool') {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ribbon-btn ribbon-grid-btn' + tallClass;
      btn.dataset.tool = cmd.tool;
      btn.dataset.ribbonCommand = cmd.id;
      btn.title = cmd.label;
      btn.innerHTML = svgIcon(cmd.icon || 'text_field') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      return btn;
    }

    if (kind === 'media') {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ribbon-btn ribbon-grid-btn' + tallClass;
      btn.dataset.mediaAction = cmd.mediaAction;
      btn.dataset.ribbonCommand = cmd.id;
      btn.title = cmd.label;
      btn.innerHTML = svgIcon(cmd.icon || 'media_image') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      return btn;
    }

    if (kind === 'settings') {
      return null; /* Legacy — Katalog hat keine settings-Befehle mehr */
    }

    if (kind === 'trigger') {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ribbon-btn ribbon-grid-btn' + tallClass;
      if (cmd.domId && !state.usedDomIds.has(cmd.domId)) {
        btn.id = cmd.domId;
        state.usedDomIds.add(cmd.domId);
      }
      btn.dataset.ribbonCommand = cmd.id;
      if (cmd.triggerId) btn.dataset.ribbonTrigger = cmd.triggerId;
      btn.title = cmd.label;
      btn.innerHTML = svgIcon(cmd.icon || 'add_slide') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      return btn;
    }

    if (kind === 'link') {
      const a = document.createElement('a');
      a.className = 'ribbon-btn editor-topbar-link ribbon-grid-btn' + tallClass;
      if (cmd.domId && !state.usedDomIds.has(cmd.domId)) {
        a.id = cmd.domId;
        state.usedDomIds.add(cmd.domId);
      }
      a.dataset.ribbonCommand = cmd.id;
      const hrefKey = cmd.hrefKey || 'present';
      a.href = (ribbonMeta.urls && ribbonMeta.urls[hrefKey]) || ribbonMeta.urls?.present || '#';
      if (cmd.target) a.target = cmd.target;
      if (cmd.target === '_blank') a.rel = 'noopener noreferrer';
      a.title = cmd.title || cmd.label;
      a.innerHTML = svgIcon(cmd.icon || 'present') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      if (ribbonMeta.masterSlideEditing && (cmd.id === 'present_mode' || cmd.id === 'preview_tab')) {
        const tip = ribbonMeta.masterSlideCommandsDisabled || cmd.label;
        a.classList.add('is-disabled', 'is-master-disabled');
        a.setAttribute('aria-disabled', 'true');
        a.tabIndex = -1;
        a.title = tip;
        a.removeAttribute('href');
        a.setAttribute('role', 'link');
      }
      return a;
    }

    if (kind === 'command' && cmd.id === 'master_slide_nav') {
      const nav = ribbonMeta.masterSlideNav;
      if (!nav) return null;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ribbon-btn ribbon-grid-btn' + tallClass + (nav.active ? ' active' : '');
      btn.dataset.ribbonCommand = cmd.id;
      if (cmd.domId && !state.usedDomIds.has(cmd.domId)) {
        btn.id = cmd.domId;
        state.usedDomIds.add(cmd.domId);
      }
      btn.title = nav.title || cmd.label;
      btn.dataset.setId = nav.setId || '';
      btn.dataset.presentationId = nav.presentationId || '';
      btn.dataset.returnId = nav.returnId || '';
      btn.dataset.returnSlide = String(nav.returnSlide || 0);
      btn.setAttribute('aria-pressed', nav.active ? 'true' : 'false');
      btn.innerHTML = svgIcon(cmd.icon || 'master_slide') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
      return btn;
    }

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ribbon-btn ribbon-grid-btn' + tallClass;
    btn.dataset.ribbonCommand = cmd.id;
    if (cmd.settingsPanel) {
      btn.dataset.ribbonSettings = cmd.settingsPanel;
      btn.classList.add('ribbon-settings-btn', 'ribbon-btn-tall');
    }
    if (cmd.domId && !state.usedDomIds.has(cmd.domId)) {
      btn.id = cmd.domId;
      state.usedDomIds.add(cmd.domId);
    }
    if (cmd.disabled) btn.disabled = true;
    const sc0 = Array.isArray(cmd.shortcut) ? cmd.shortcut[0] : cmd.shortcut;   // Hub legt Zweitkürzel als eigene Einträge an
    const tipBase = cmd.title || cmd.label;   // 4.27.0: eigener Tooltip (titleKey), Kürzel bleibt dahinter
    const title = sc0 ? tipBase + ' (' + sc0 + ')' : tipBase;
    btn.title = title;
    btn.innerHTML = (cmd.icon ? svgIcon(cmd.icon) : '') + '<span class="ribbon-btn-label">' + escapeHtml(cmd.label) + '</span>';
    if (cmd.id === 'show_progress' || cmd.id === 'show_controls') {
      const opts = ribbonMeta.displayOptions || {};
      const on = cmd.id === 'show_progress'
        ? opts.show_progress !== false
        : opts.show_controls !== false;
      btn.classList.toggle('active', on);
      btn.setAttribute('role', 'switch');
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (cmd.id === 'show_progress' && ribbonMeta.displayProgressTitle) {
        btn.title = ribbonMeta.displayProgressTitle;
      } else if (cmd.id === 'show_controls' && ribbonMeta.displayControlsTitle) {
        btn.title = ribbonMeta.displayControlsTitle;
      }
    }
    if (ribbonMeta.masterSlideEditing && (cmd.id === 'share' || cmd.id === 'export' || cmd.id === 'preview_device' || cmd.id === 'show_progress' || cmd.id === 'show_controls')) {
      const tip = ribbonMeta.masterSlideCommandsDisabled || title;
      btn.setAttribute('aria-disabled', 'true');
      btn.title = tip;
      btn.classList.add('is-master-disabled');
      btn.addEventListener('click', (ev) => { ev.preventDefault(); ev.stopPropagation(); }, true);
    }
    return btn;
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  /**
   * Inhalt eines Menüband-Eintrags für HubRibbon.renderItem (3.12.0): Knöpfe aller Arten und Widgets aus dem Vorrat.
   * Das Raster (Gruppen, Zeilenstapel, Trenner) zeichnet der Hub; hier bleibt nur, was SlideForge-eigen ist.
   */
  function createItem(cmd, item, ctx) {
    if (!cmd || cmd.id === 'ribbon_customize') return null;
    const span = (ctx && ctx.span) || { cols: 1, rows: 2 };
    const sfCmd = Object.assign({}, cmd, { icon: cmd.iconName || '', shortcut: '' });  // Kürzel im Tooltip setzt der Hub
    if (cmd.kind === 'field') return takeField(cmd);
    if (cmd.kind === 'widget') {
      const state = renderState || (renderState = { usedDomIds: new Set(), usedWidgetTemplates: new Set() });
      if (state.usedWidgetTemplates.has(cmd.templateId)) return null;
      state.usedWidgetTemplates.add(cmd.templateId);
      const widget = takeWidget(cmd.templateId);
      if (!widget) return null;
      return extractWidgetBody(widget);
    }
    const el = createCommandButton(sfCmd, span);
    if (!el) return null;
    if (item && item.showLabel === false) el.classList.add('ribbon-no-label');
    return el;
  }

  /**
   * Einzelbefehl aus dem Vorrat (4.0, kind 'field'): ein Feld oder Knopf mit fester ID (z. B. rb_bold) wandert in die Zelle.
   * Das bedienbare Element trägt data-ribbon-command → der Hub setzt Tooltip mit Kürzel und Tastentipps; die Zuhörer bleiben.
   */
  function takeField(cmd) {
    const state = renderState || (renderState = { usedDomIds: new Set(), usedWidgetTemplates: new Set() });
    if (!cmd.templateId || state.usedWidgetTemplates.has(cmd.templateId)) return null;
    const node = takeWidget(cmd.templateId);
    if (!node) return null;
    state.usedWidgetTemplates.add(cmd.templateId);
    node.dataset.sfField = cmd.id;
    let ctl = node.querySelector('[data-field-control]');
    if (ctl && ctl.classList.contains('sf-fsel-native')) ctl = node.querySelector('.sf-fsel-input') || ctl;   // Schriftart: sichtbares Suchfeld
    if (ctl) ctl.setAttribute('data-ribbon-command', cmd.id);
    return node;
  }

  /** Vor jedem Zeichnen: Widgets zurück in den Vorrat, Merker für doppelte IDs leeren. */
  function beginRender(config) {
    if (config) {
      if (config.root) ribbonRoot = config.root;
      if (config.widgetStoreId) widgetStoreId = config.widgetStoreId;
      if (config.meta) ribbonMeta = config.meta;
      if (config.commands) buildCommandIndex(config.commands);
    }
    beginRenderState();
    returnWidgetsToStore();
  }

  /**
   * Nach dem Zeichnen: Zellen der Einzelbefehle (4.0) markieren. --widget dazu, damit die bisherigen Regeln der früheren Blöcke
   * (z. B. «.ribbon-grid-cell--widget > .ribbon-settings-title-inner») weiter greifen.
   */
  function afterRender(root) {
    (root || getRibbonEl())?.querySelectorAll('[data-sf-field]').forEach((el) => {
      const cell = el.parentElement;
      if (cell && cell.classList.contains('ribbon-grid-cell')) cell.classList.add('ribbon-grid-cell--field', 'ribbon-grid-cell--widget');
    });
  }

  /** Raster-Spanne: Spanne des Eintrags, sonst die natürliche Breite aus dem Katalog. */
  function spanOf(cmd, item, groupRows) {
    return clampSpan(getGridSpan(cmd, item), groupRows, cmd);
  }

  global.SFRibbonRenderer = {
    createItem,
    beginRender,
    afterRender,
    spanOf,
    returnWidgetsToStore,
    catalogIconHtml,
    svgIcon,
    commandIndex: () => commandIndex,
    getGridSpan,
    normalizeSpan,
    tileSpanFromSize,
    tileSizeFromSpan,
    defaultGridSpan,
    isTileable,
  };
})(window);
