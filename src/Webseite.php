<?php
/**
 * Webseiten-Objekt (type 'webseite', SlideForge 4.13.0): eine Seite per URL in der Präsentation eingebunden.
 *
 * Felder (Gegenstück im Editor: editor.js `normWebseite`, gleiche Regeln):
 *   url         nur http/https (HubUrl richtiggestellt), sonst leer
 *   zoom        25–200 (%), Vorgabe 100
 *   ausschnitt  {x, y} Verschiebung in px der Seite (0–20000), Vorgabe 0/0
 *   takt        Neu laden in Minuten, 0 = nie, sonst 1–1440
 *   interaktiv  Maus in der Seite (Signage immer aus)
 *   sandbox     {formulare, popups} zusätzliche Rechte des iframes, Vorgabe aus
 *   pruefung    letzte Prüfung aus dem Editor {einbettbar ja|nein|unbekannt, grund} — nur Anzeige
 *
 * Wiedergabe: iframe mit `sandbox` (Skripte; eigener Ursprung nur, wenn die Seite nicht auf dem Host von SlideForge/Hub liegt —
 * sonst könnte sie mit Skripten + gleichem Ursprung SlideForge steuern), `referrerpolicy=no-referrer`. Das Laufzeit-Skript
 * (runtimeJs) setzt `src` erst nach einer zweiten Prüfung des Ursprungs im Browser, lädt die aktuelle Folie sofort, die übrigen
 * mit `loading=lazy`, und lädt im Takt neu. Zoom per transform:scale mit vergrössertem iframe; Ausschnitt per Verschiebung
 * (scrollTo geht über Ursprünge hinweg nicht). Kein Bild-Rückfall für gesperrte Seiten (Entscheid Urs offen).
 */
final class Webseite
{
    /** @return array{url: string, zoom: int, ausschnitt: array{x: int, y: int}, takt: int, interaktiv: bool, sandbox: array{formulare: bool, popups: bool}} */
    public static function normalize(array $obj): array
    {
        $url = HubUrl::normalize((string)($obj['url'] ?? ''));
        if (strlen($url) > 2048 || preg_match('#^https?://[^/?\#\s"\'<>`]+#i', $url) !== 1 || preg_match('/[\x00-\x20\x7f"\'<>`]/', $url) === 1
            || self::hostAus($url) === '') {
            $url = '';
        }
        $a = is_array($obj['ausschnitt'] ?? null) ? $obj['ausschnitt'] : [];
        $sb = is_array($obj['sandbox'] ?? null) ? $obj['sandbox'] : [];
        $takt = (int)($obj['takt'] ?? 0);
        return [
            'url' => $url,
            'zoom' => max(25, min(200, (int)round((float)($obj['zoom'] ?? 100)))),
            'ausschnitt' => [
                'x' => max(0, min(20000, (int)round((float)($a['x'] ?? 0)))),
                'y' => max(0, min(20000, (int)round((float)($a['y'] ?? 0)))),
            ],
            'takt' => $takt <= 0 ? 0 : min(1440, $takt),
            'interaktiv' => !empty($obj['interaktiv']),
            'sandbox' => ['formulare' => !empty($sb['formulare']), 'popups' => !empty($sb['popups'])],
        ];
    }

    /**
     * 4.13.2 (Controller Befund 1): Host streng aus der Adresse — die Autorität (zwischen «://» und / ? #) darf weder Zugangsdaten
     * («@») noch «\» oder «%» enthalten, der Host nur a–z 0–9 . - (bzw. [IPv6]), Port nur Ziffern. So lesen PHP und Browser
     * denselben Host. '' = ungültig. Gleiche Regel im Editor (wsUrlRichtig).
     */
    public static function hostAus(string $url): string
    {
        if (preg_match('#^https?://([^/?\#]*)#i', $url, $m) !== 1) {
            return '';
        }
        $aut = strtolower($m[1]);
        if ($aut === '' || strpbrk($aut, '@\\%') !== false) {
            return '';
        }
        if (preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::\d{1,5})?$/', $aut, $h) !== 1) {
            return '';
        }
        return trim($h[1], '[]');
    }

    /** Hosts von SlideForge und Hub (klein, ohne Port): eine Seite dort bekommt nie `allow-same-origin`. @return list<string> */
    public static function eigeneHosts(): array
    {
        $hosts = [];
        $kandidaten = [(string)($_SERVER['HTTP_HOST'] ?? ''), (string)($_SERVER['SERVER_NAME'] ?? '')];
        foreach ([HubApp::selfOrigin(), function_exists('churchforge_hub_url') ? (string)churchforge_hub_url() : ''] as $u) {
            $kandidaten[] = (string)parse_url($u, PHP_URL_HOST);
        }
        foreach ($kandidaten as $k) {
            $k = strtolower(trim(preg_replace('/:\d+$/', '', trim($k)) ?? '', '[]'));
            if ($k !== '' && !in_array($k, $hosts, true)) {
                $hosts[] = $k;
            }
        }
        return $hosts;
    }

    /** @return list<string> Ursprünge (schema://host[:port]), unter denen SlideForge läuft — für frame-ancestors */
    private static function eigeneUrspruenge(): array
    {
        $schema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' ? 'https' : 'http';
        $liste = [];
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '') {
            $liste[] = $schema . '://' . $host;
        }
        foreach ([HubApp::selfOrigin(), function_exists('churchforge_hub_url') ? (string)churchforge_hub_url() : ''] as $u) {
            $p = parse_url($u);
            if (is_array($p) && !empty($p['host']) && !empty($p['scheme'])) {
                $o = strtolower($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . (int)$p['port'] : ''));
                if (!in_array($o, $liste, true)) {
                    $liste[] = $o;
                }
            }
        }
        return $liste;
    }

    public static function istEigenerHost(string $url): bool
    {
        $host = self::hostAus($url);
        return $host === '' || in_array($host, self::eigeneHosts(), true);   // unklarer Host: wie eigener behandeln (kein allow-same-origin)
    }

    /** sandbox-Rechte des iframes */
    public static function sandboxWert(array $ws): string
    {
        $t = ['allow-scripts'];
        if (!self::istEigenerHost($ws['url'])) {
            $t[] = 'allow-same-origin';
        }
        if ($ws['sandbox']['formulare']) {
            $t[] = 'allow-forms';
        }
        if ($ws['sandbox']['popups']) {
            $t[] = 'allow-popups';
            $t[] = 'allow-popups-to-escape-sandbox';
        }
        return implode(' ', $t);
    }

    /** iframe für Präsentation, Zuschauer, Abspielen und Signage; `$nieInteraktiv` für Signage. */
    public static function render(array $obj, float $w, float $h, bool $nieInteraktiv): string
    {
        $ws = self::normalize($obj);
        if ($ws['url'] === '') {
            return self::platzhalter($ws, '');
        }
        $z = $ws['zoom'] / 100;
        $iw = (int)ceil($w / $z + $ws['ausschnitt']['x']);
        $ih = (int)ceil($h / $z + $ws['ausschnitt']['y']);
        $interaktiv = $ws['interaktiv'] && !$nieInteraktiv;
        $style = sprintf(
            'position:absolute;left:0;top:0;border:0;margin:0;width:%dpx;height:%dpx;transform-origin:0 0;transform:scale(%s) translate(%dpx,%dpx);%s',
            $iw, $ih, rtrim(rtrim(number_format($z, 4, '.', ''), '0'), '.'), -$ws['ausschnitt']['x'], -$ws['ausschnitt']['y'],
            $interaktiv ? '' : 'pointer-events:none;'
        );
        $host = (string)parse_url($ws['url'], PHP_URL_HOST);
        return '<div class="sf-ws" style="position:relative;width:100%;height:100%;overflow:hidden;">'
            . '<iframe class="sf-ws-frame" data-sf-ws-src="' . h($ws['url']) . '" data-sf-ws-host="' . h(self::hostAus($ws['url'])) . '" data-sf-ws-eigen="'
            . h(implode(' ', self::eigeneHosts())) . '" data-sf-ws-takt="' . ($ws['takt'] * 60) . '"'
            . ' sandbox="' . h(self::sandboxWert($ws)) . '" referrerpolicy="no-referrer" loading="lazy" title="' . h($host) . '"'
            . ($interaktiv ? '' : ' tabindex="-1" aria-hidden="true"')
            . ' style="' . $style . '"></iframe></div>';
    }

    /** Ruhiges Feld statt iframe (Vorschaubilder, Geister-Folie, leere Adresse). */
    public static function platzhalter(array $ws, string $zusatz): string
    {
        $host = $ws['url'] !== '' ? (string)parse_url($ws['url'], PHP_URL_HOST) : 'Webseite';
        return '<div class="sf-ws sf-ws--platzhalter" style="width:100%;height:100%;box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4%;'
            . 'border:2px solid rgba(186,220,240,0.7);background:rgba(20,28,36,0.85);color:#dce8f2;font:600 28px/1.2 \'Open Sans\',sans-serif;overflow:hidden;' . $zusatz . '">'
            . '<svg viewBox="0 0 24 24" style="width:18%;max-width:120px;height:auto;" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>'
            . '<span style="max-width:90%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' . h($host) . '</span></div>';
    }

    /** Schematisches Vorschaubild: Rahmen mit Kopfleiste. */
    public static function schema(string $box): string
    {
        return '<div style="' . $box . 'border:1.5px solid rgba(186,220,240,0.95);background:rgba(148,194,220,0.18);border-radius:2px;box-shadow:0 0 3px rgba(0,0,0,0.45);">'
            . '<div style="height:18%;max-height:8px;background:rgba(186,220,240,0.7);"></div></div>';
    }

    /**
     * Prüfung auf Einbettbarkeit (api.php `webseite_pruefen`): Kopfzeilen über AussenAbruf, Auswertung X-Frame-Options und
     * CSP frame-ancestors (CSP geht vor). @return array{einbettbar: string, grund: string, endUrl: string, status: int}
     */
    public static function pruefen(string $eingabe): array
    {
        $url = self::normalize(['url' => $eingabe])['url'];
        if ($url === '') {
            return ['einbettbar' => 'nein', 'grund' => 'ungueltig', 'endUrl' => '', 'status' => 0];
        }
        $r = AussenAbruf::kopf($url);
        $end = (string)$r['endUrl'];
        if (!$r['ok']) {
            $grund = $r['fehler'] === '' ? 'nicht_erreichbar' : $r['fehler'];
            return ['einbettbar' => $grund === 'ungueltig' ? 'nein' : 'unbekannt', 'grund' => $grund, 'endUrl' => $end, 'status' => (int)$r['status']];
        }
        $out = ['einbettbar' => 'ja', 'grund' => 'ok', 'endUrl' => $end, 'status' => (int)$r['status']];
        $eigene = self::eigeneUrspruenge();
        $eigenHttps = $eigene !== [] && str_starts_with($eigene[0], 'https://');
        if ($eigenHttps && str_starts_with(strtolower($end), 'http://')) {
            return ['einbettbar' => 'nein', 'grund' => 'gemischt'] + $out;
        }
        if ($r['status'] >= 400) {
            return ['einbettbar' => 'unbekannt', 'grund' => 'http_status'] + $out;
        }
        $kopf = $r['kopf'];
        $fa = [];
        foreach ($kopf['content-security-policy'] ?? [] as $policy) {
            foreach (explode(';', $policy) as $dir) {
                $teile = preg_split('/\s+/', trim($dir)) ?: [];
                if (strtolower((string)($teile[0] ?? '')) === 'frame-ancestors') {
                    $fa[] = array_slice($teile, 1);
                    break;
                }
            }
        }
        if ($fa !== []) {
            // Mehrere Richtlinien gelten alle; frame-ancestors geht X-Frame-Options vor.
            foreach ($fa as $quellen) {
                $g = self::frameAncestorsGrund($quellen, $end, $eigene);
                if ($g !== null) {
                    return ['einbettbar' => 'nein', 'grund' => $g] + $out;
                }
            }
            return $out;
        }
        $xfo = strtolower(trim((string)($kopf['x-frame-options'][0] ?? '')));
        if ($xfo === 'deny') {
            return ['einbettbar' => 'nein', 'grund' => 'xfo_deny'] + $out;
        }
        if ($xfo === 'sameorigin' && !self::istEigenerHost($end)) {
            return ['einbettbar' => 'nein', 'grund' => 'xfo_sameorigin'] + $out;
        }
        return $out;
    }

    /** null = erlaubt, sonst Grund */
    private static function frameAncestorsGrund(array $quellen, string $seite, array $eigene): ?string
    {
        $quellen = array_values(array_filter(array_map('strtolower', $quellen), static fn ($q) => $q !== ''));
        if ($quellen === [] || in_array("'none'", $quellen, true)) {
            return 'csp_none';
        }
        $seitenUrsprung = strtolower((string)parse_url($seite, PHP_URL_SCHEME) . '://' . (string)parse_url($seite, PHP_URL_HOST)
            . (parse_url($seite, PHP_URL_PORT) ? ':' . (int)parse_url($seite, PHP_URL_PORT) : ''));
        foreach ($eigene as $o) {
            $schema = (string)parse_url($o, PHP_URL_SCHEME);
            $host = (string)parse_url($o, PHP_URL_HOST);
            $port = (int)(parse_url($o, PHP_URL_PORT) ?: ($schema === 'https' ? 443 : 80));
            foreach ($quellen as $q) {
                if ($q === '*' || $q === $schema . ':' || ($q === 'https:' && $schema === 'https')) {
                    return null;
                }
                if ($q === "'self'") {
                    if ($o === $seitenUrsprung) {
                        return null;
                    }
                    continue;
                }
                if (preg_match('#^(?:([a-z][a-z0-9+.-]*)://)?(\*\.)?([a-z0-9.-]+|\*)(?::(\d+|\*))?(?:/.*)?$#', $q, $m) !== 1) {
                    continue;
                }
                if ($m[1] !== '' && $m[1] !== $schema && !($m[1] === 'http' && $schema === 'https')) {
                    continue;
                }
                $qPort = $m[4] ?? '';
                if ($qPort !== '' && $qPort !== '*' && (int)$qPort !== $port) {
                    continue;
                }
                if ($qPort === '' && $port !== ($schema === 'https' ? 443 : 80)) {
                    continue;
                }
                if ($m[3] === '*' || ($m[2] !== '' ? str_ends_with($host, '.' . $m[3]) : $host === $m[3])) {
                    return null;
                }
            }
        }
        return in_array("'self'", $quellen, true) && count($quellen) === 1 ? 'csp_self' : 'csp_liste';
    }

    /** Laufzeit-Skript: Ursprung im Browser nochmals prüfen, src setzen (aktuelle Folie sofort, sonst lazy), Neu laden im Takt. */
    public static function runtimeJs(): string
    {
        return <<<'JS'
(function(){if(window.__sfWsLauf)return;window.__sfWsLauf=1;
function aktuell(){var R=window.Reveal;try{return R&&R.getCurrentSlide?R.getCurrentSlide():null;}catch(e){return null;}}
function start(f,sofort){if(f.getAttribute("src")){if(sofort)f.removeAttribute("loading");return;}
var u=f.getAttribute("data-sf-ws-src"),a;if(!u)return;try{a=new URL(u,location.href);}catch(e){return;}
if(a.protocol!=="https:"&&a.protocol!=="http:")return;
var eig=(f.getAttribute("data-sf-ws-eigen")||"").split(/\s+/),hn=a.hostname.replace(/^\[|\]$/g,"");
if(hn===location.hostname||eig.indexOf(hn)>=0||hn!==(f.getAttribute("data-sf-ws-host")||"")){f.setAttribute("sandbox",(f.getAttribute("sandbox")||"").split(/\s+/).filter(function(t){return t&&t!=="allow-same-origin";}).join(" "));}
if(sofort)f.removeAttribute("loading");else f.setAttribute("loading","lazy");
f.setAttribute("src",a.href);
var takt=parseInt(f.getAttribute("data-sf-ws-takt")||"0",10);
if(takt>=60)setInterval(function(){f.setAttribute("src",a.href);},takt*1000);}
function boot(){var R=window.Reveal;
if(R&&R.isReady&&!R.isReady()){if(R.on&&!boot.w){boot.w=1;R.on("ready",boot);}return;}
var cur=aktuell();
Array.prototype.forEach.call(document.querySelectorAll("iframe.sf-ws-frame"),function(f){start(f,!cur||cur.contains(f));});
if(R&&R.on&&!boot.s){boot.s=1;R.on("slidechanged",function(){var c=aktuell();if(c)Array.prototype.forEach.call(c.querySelectorAll("iframe.sf-ws-frame"),function(f){start(f,true);});});}}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",function(){setTimeout(boot,0);});else setTimeout(boot,0);})();
JS;
    }

    /** Hat eine der Folien (auch in Gruppen) ein Webseiten-Objekt? */
    public static function inFolien(array $slides): bool
    {
        $suche = static function (array $objs) use (&$suche): bool {
            foreach ($objs as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (($o['type'] ?? '') === 'webseite' || (($o['type'] ?? '') === 'group' && $suche($o['children'] ?? []))) {
                    return true;
                }
            }
            return false;
        };
        foreach ($slides as $s) {
            if (is_array($s) && $suche($s['objects'] ?? [])) {
                return true;
            }
        }
        return false;
    }
}
