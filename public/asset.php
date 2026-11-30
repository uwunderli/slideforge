<?php
require __DIR__ . '/../config.php';

$id = $_GET['id'] ?? '';
$file = $_GET['file'] ?? '';

if (!Presentation::exists($id) || $file === '' || basename($file) !== $file) {
    http_response_code(404);
    exit;
}

// Zugriff: entweder angemeldet mit View-Recht, oder gültiger öffentlicher Token
$allowed = Geraete::darf((string)$id);   // Anzeige-Gerät: nur diese Präsentation (27.11.2026)
if (!$allowed && Auth::isLoggedIn()) {
    $me = Auth::currentUser();
    if ($me && Presentation::canView($id, $me['id'])) {
        $allowed = true;
    }
}
if (!$allowed) {
    http_response_code(403);
    exit;
}
/* 4.20.1 (Urs 30.11., Hintergrund-Video mit In/Out schwarz, «Medien werden geladen (0/1)» hängt): Sitzung sofort freigeben.
   Sonst hält die Anfrage, die das Video ausliefert (bytes=0-, grosse Datei, der Browser liest gedrosselt), die Sperre der
   Sitzungsdatei bis zum Schluss, und die Bereichs-Anfrage für den Sprung auf In wartet in session_start() (config.php) — das
   Video bleibt ohne Bild bei In stehen. Ohne In braucht es keinen zweiten Bereich, darum lief es da. */
session_write_close();

$path = Presentation::dir($id) . '/assets/' . $file;
$realAssets = realpath(Presentation::dir($id) . '/assets');
$realPath = realpath($path);
if (!$realPath || !$realAssets || strpos($realPath, $realAssets) !== 0 || !is_file($realPath)) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
$mimeMap = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
    'mp4' => 'video/mp4', 'webm' => 'video/webm',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';
header('X-Content-Type-Options: nosniff');
if ($ext === 'svg') {
    // 4.9.1 (Controller V1): direkt geöffnete SVG führt nichts aus, auch ältere, nicht bereinigte Dateien
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox");
}

$tintColor = SvgHelper::normalizeHex((string)($_GET['color'] ?? ''));
if ($ext === 'svg' && $tintColor !== null) {
    $body = SvgHelper::tintSvg((string)file_get_contents($realPath), $tintColor);
    header('Content-Type: image/svg+xml');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: private, max-age=86400');
    echo $body;
    exit;
}

/* 4.19.1 (Urs 30.11., Hintergrund-Video mit In/Out schwarz): Byte-Bereiche (Range) wirklich liefern. Vorher stand
   «Accept-Ranges: bytes» im Kopf, geliefert wurde aber immer die ganze Datei mit 200; Chrome hält das Video dann für nicht
   springbar, und das Springen auf In (Bühne, Präsentation, Schleife Out → In) blieb schwarz hängen. Ein Bereich je Anfrage. */
$groesse = (int)filesize($realPath);
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=86400');
header('Accept-Ranges: bytes');
$range = (string)($_SERVER['HTTP_RANGE'] ?? '');
if ($range !== '' && $groesse > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') {   // letzte n Bytes
        $von = max(0, $groesse - (int)$m[2]);
        $bis = $groesse - 1;
    } else {
        $von = (int)$m[1];
        $bis = $m[2] === '' ? $groesse - 1 : min((int)$m[2], $groesse - 1);
    }
    if ($von > $bis || $von >= $groesse) {
        http_response_code(416);
        header('Content-Range: bytes */' . $groesse);
        exit;
    }
    $laenge = $bis - $von + 1;
    http_response_code(206);
    header('Content-Range: bytes ' . $von . '-' . $bis . '/' . $groesse);
    header('Content-Length: ' . $laenge);
    $fh = fopen($realPath, 'rb');
    if ($fh === false) {
        exit;
    }
    fseek($fh, $von);
    while ($laenge > 0 && !feof($fh)) {
        $stueck = fread($fh, (int)min(1048576, $laenge));
        if ($stueck === false || $stueck === '') {
            break;
        }
        echo $stueck;
        $laenge -= strlen($stueck);
        flush();
    }
    fclose($fh);
    exit;
}
header('Content-Length: ' . $groesse);
readfile($realPath);
