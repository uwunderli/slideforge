<?php
/**
 * Pfade und Konstanten von SlideForge. Liegt unter src/, weil der Installer des Hubs nur die gelisteten Pfade (src/, config.php …) ausliefert; eine Datei im Root fehlte im Paket (4.42.6, Rauchprobe 500). Eine Quelle für config.php und den Update-Haken (scripts/update-haken.php),
 * der config.php (Sitzung, Hub-Anmeldung) nicht laden darf. Nur define(), keine Wirkung.
 */

// Basisverzeichnisse
define('BASE_PATH', dirname(__DIR__));
/* Modulwurzel fuer die Hub-Bibliothek: hub_asset() sucht im Alleinbetrieb die
   mitgefuehrte Kopie unter der Modulwurzel (shared/bootstrap.php).
   Ohne die Konstante faellt es auf DOCUMENT_ROOT zurueck - das stimmt hier, haengt
   aber am Webserver; mit der Konstante ist der Pfad eindeutig. */
define('SLIDEFORGE_ROOT', BASE_PATH);
define('DATA_PATH', BASE_PATH . '/data');
define('PRESENTATIONS_PATH', DATA_PATH . '/presentations');
define('USERS_FILE', DATA_PATH . '/users.json');
define('LANG_PATH', BASE_PATH . '/lang');
define('SITE_CONFIG_FILE', DATA_PATH . '/config.json');
define('TEXT_TEMPLATES_FILE', DATA_PATH . '/text_templates.json');
define('EXPORT_CACHE_PATH', DATA_PATH . '/cache');
// Logo liegt bewusst im Web-Root (öffentlich sichtbar, auch auf der Login-Seite)
define('PUBLIC_UPLOADS_PATH', BASE_PATH . '/public/uploads');
define('FONTS_UPLOAD_PATH', PUBLIC_UPLOADS_PATH . '/fonts');
define('MAX_LOGO_SIZE', 3 * 1024 * 1024); // 3 MB
define('MAX_FONT_SIZE', 10 * 1024 * 1024); // 10 MB

// Standard-Foliengrösse für neue Präsentationen
define('DEFAULT_SLIDE_WIDTH', 1920);
define('DEFAULT_SLIDE_HEIGHT', 1080);

// Maximale Upload-Grössen für Hintergrund-Bilder/Videos
define('MAX_IMAGE_SIZE', 15 * 1024 * 1024);  // 15 MB
define('MAX_VIDEO_SIZE', 500 * 1024 * 1024);  // 500 MB (4.28.4, Urs 30.11.: Hintergrund-Video aus MediaForge «zu gross (max. 60 MB)»; wie MediaForge, über 100 MB als FileForge-Verweis in der .cfs)
define('MAX_AUDIO_SIZE', 60 * 1024 * 1024);  // 60 MB (WAV ist unkomprimiert und wird schnell gross)

// App-Name (für Titel etc.)
define('APP_NAME', 'SlideForge');

// Demo-Instanz: Banner auf allen Seiten mit Header (Login, Dashboard, Editor …).
// Auf der öffentlichen Demo-Subdomain auf true setzen; Produktiv-Installation: false.
define('DEMO_MODE', false);

// Versionsnummer für CSS/JS-Cache-Busting: bei jedem Deployment mit
// geänderten assets/-Dateien hochzählen, damit Browser nicht die alte
// gecachte Version von style.css / editor.js weiterverwenden.
define('ASSET_VERSION', '888');

/** Seed-Ordnername des Standard-Folien-Sets (seed/layout-sets/<name>/). */
define('DEFAULT_LAYOUT_SET_SEED', 'schlicht');
