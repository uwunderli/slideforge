<?php
declare(strict_types=1);

/**
 * Dynamisches Textfeld (SlideForge 4.17.0, Urs 29.11.): ein normales Textobjekt (`type: 'text'`) mit `dyn: true`, in dessen Text
 * (Feld `text`, gleiche Auszeichnung wie jedes Textobjekt) Marken stehen. Gespeichert wird die Marke als reiner Text, z. B.
 * «Gottesdienst {wann:+0} um {termin.zeit}»; der Editor zeigt sie beim Bearbeiten als Chip.
 *
 * Marken (Versatz N in Tagen, 0–999), gleiche Rechnung wie public/assets/js/sf-zeitwort.js (SfZeitwort) — wer hier ändert, ändert dort mit:
 *   {heute} {heute-1} {heute+1}         Kurzdatum TT.MM.JJJJ
 *   {datum[:lang|kurz|mittel][±N]}      «Sonntag, 29. November 2026» | «29.11.2026» | «So, 29.11.»
 *   {wochentag[:kurz][±N]}              «Sonntag» | «So»
 *   {wann:±N}                           Heute/Morgen/Übermorgen, 3–6 Tage Wochentag, sonst «Do 4.12.»
 *   {zeit} {jahr[±N]} {kw[±N]}          HH:MM | Jahr | ISO-Kalenderwoche
 *   {termin.wann|zeit|ende|titel|ort|datum}  4.66.0: nächster Termin aus dem Kalender der Folie (Reiter SignForge › Termine: Kalender + Muster,
 *                                       `anzeige.termin`; Abruf `dyn_termin.php`); in SignForge der Termin des Eintrags (SF_DATENFELD_URL?objekt=<id> → {termin})
 *   {countdown:HH:MM[|mm:ss|hh:mm:ss|tage|min]}  Countdown bis täglich HH:MM (nach Ablauf 60 Min. 00:00, dann nächster Tag)
 *   {countdown:termin[|…]}              Countdown bis Beginn des Termins (Server: leer, das Gerät rechnet)
 * Wörter: Einstellungen › Allgemein (Datenfeld::woerter, Config `datenfeld_woerter`). Zone: Datenfeld::zone().
 *
 * Präsentation/Signage: SlideRenderer setzt jede Marke als <span class="sf-dyn" data-sf-dyn="<Marke>"> mit dem Stand beim Darstellen;
 * runtimeJs() rechnet im Gerät jede Sekunde nach (Mitternacht ohne Neuladen) und holt Termine im Takt `dynTakt` (Minuten).
 * Export (PPTX/ODP): Marken als Text, Stand beim Export; Termin-Marken leer.
 */
final class DynText
{
    public const MARKE = '/\{(?:termin\.(wann|zeit|ende|titel|ort|datum|beschreibung|tags|f\.[A-Za-z0-9_]{1,40})|(heute|wochentag|datum|wann|zeit|jahr|kw)(?::(lang|kurz|mittel))?(?::?([+-]\d{1,3}))?|countdown:(termin|[01]?\d:[0-5]\d|2[0-3]:[0-5]\d)(?:\|(mm:ss|hh:mm:ss|tage|min))?)\}/';
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const OID_RE = '/^[A-Za-z0-9_-]{1,64}$/';

    public static function ist(array $obj): bool
    {
        return ($obj['type'] ?? '') === 'text' && !empty($obj['dyn']);
    }

    /** Takt für Termin-Marken in Minuten (1–1440, Vorgabe 5 wie Datenfeld). */
    public static function takt(array $obj): int
    {
        $t = is_numeric($obj['dynTakt'] ?? null) ? (int)$obj['dynTakt'] : 5;
        return max(1, min(1440, $t));
    }

    /** Hat die Objektliste ein Dynamisches Textfeld (auch in Gruppen)? */
    public static function inObjekten(array $objekte, int $tiefe = 0): bool
    {
        if ($tiefe > 8) {
            return false;
        }
        foreach ($objekte as $o) {
            if (!is_array($o)) {
                continue;
            }
            if (self::ist($o) || (($o['type'] ?? '') === 'group' && self::inObjekten(is_array($o['children'] ?? null) ? $o['children'] : [], $tiefe + 1))) {
                return true;
            }
        }
        return false;
    }

    private static function jetzt(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', Datenfeld::zone());
    }

    /** Termin-Bedingung der Folie, die gerade gezeichnet wird (4.68.0); gesetzt von SlideRenderer vor den Objekten. @var array<string,mixed>|null */
    private static ?array $folieQuelle = null;

    public static function folie($anzeigeTermin): void
    {
        self::$folieQuelle = SignForgeAnzeige::termin($anzeigeTermin);
    }

    /**
     * Wert einer Termin-Marke aus einem Termin {titel, beginn, ende, ort, ganztag} (gleiche Rechnung wie SfZeitwort.termin); ohne Termin ''.
     * @param array<string,mixed>|null $t
     */
    public static function terminWert(string $feld, ?array $t, DateTimeImmutable $jetzt, array $w): string
    {
        if (!is_array($t)) {
            return '';
        }
        try {
            $z = Datenfeld::zone();
            $b = (new DateTimeImmutable((string)($t['beginn'] ?? '')))->setTimezone($z);
            $e = (string)($t['ende'] ?? '') !== '' ? (new DateTimeImmutable((string)$t['ende']))->setTimezone($z) : null;
        } catch (Throwable) {
            return '';
        }
        $ga = !empty($t['ganztag']);
        $tag = static fn(DateTimeImmutable $d): int => (int)floor(((int)$d->setTime(0, 0)->format('U') + (int)$d->setTime(0, 0)->getOffset()) / 86400);
        $diff = $tag($b) - $tag($jetzt);
        $wd = (int)$b->format('N') - 1;
        switch ($feld) {
            case 'wann':
                if (!$ga && $e !== null && $jetzt >= $b && $jetzt < $e) {
                    return (string)($w['jetzt'] ?? '');
                }
                return match (true) {
                    $diff === 0 => $w['heute'],
                    $diff === 1 => $w['morgen'],
                    $diff === 2 => $w['uebermorgen'],
                    $diff >= 3 && $diff <= 6 => $w['tage'][$wd],
                    default => $w['kurz'][$wd] . ' ' . $b->format('j') . '.' . $b->format('n') . '.',
                };
            case 'zeit':
                return $ga ? '' : $b->format('H:i');
            case 'ende':
                return $ga || $e === null ? '' : $e->format('H:i');
            case 'titel':
                return mb_substr((string)($t['titel'] ?? ''), 0, 300);
            case 'ort':
                return mb_substr((string)($t['ort'] ?? ''), 0, 300);
            case 'datum':
                return self::datum($b, 'lang', $w);
            case 'beschreibung':
                return mb_substr((string)($t['beschreibung'] ?? ''), 0, 1000);
            case 'tags':
                return mb_substr((string)($t['tags'] ?? ''), 0, 400);
        }
        if (str_starts_with($feld, 'f.') && is_array($t['felder'] ?? null)) {
            $v = $t['felder'][strtoupper(substr($feld, 2))] ?? '';
            return is_scalar($v) ? mb_substr((string)$v, 0, 500) : '';
        }
        return '';
    }

    /** @param array<int,string|null> $m Treffer von MARKE; Termin-Marken ohne Termin → ''. */
    public static function wert(array $m, ?DateTimeImmutable $jetzt = null, ?array $w = null): string
    {
        if (($m[1] ?? '') !== '' || ($m[5] ?? '') === 'termin') {
            return '';   // Termin kennt nur der Gastgeber (SignForge), das Gerät füllt ihn
        }
        $w ??= Datenfeld::woerter();
        $jetzt ??= self::jetzt();
        if (($m[5] ?? '') !== '') {
            return self::countdown((string)$m[5], (string)($m[6] ?? ''), $jetzt);
        }
        $name = (string)($m[2] ?? '');
        $fmt = (string)($m[3] ?? '');
        $n = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : 0;
        $t = $n === 0 ? $jetzt : $jetzt->modify(($n > 0 ? '+' : '') . $n . ' days');
        $wd = (int)$t->format('N') - 1;   // 0 = Montag
        $kurzDatum = $w['kurz'][$wd] . ' ' . $t->format('j') . '.' . $t->format('n') . '.';
        return match ($name) {
            'heute' => self::datum($t, $fmt !== '' ? $fmt : 'kurz', $w),
            'datum' => self::datum($t, $fmt !== '' ? $fmt : 'lang', $w),
            'wochentag' => $fmt === 'kurz' ? $w['kurz'][$wd] : $w['tage'][$wd],
            'wann' => match (true) {
                $n === 0 => $w['heute'],
                $n === 1 => $w['morgen'],
                $n === 2 => $w['uebermorgen'],
                $n >= 3 && $n <= 6 => $w['tage'][$wd],
                default => $kurzDatum,
            },
            'zeit' => $jetzt->format('H:i'),
            'jahr' => $t->format('Y'),
            'kw' => (string)(int)$t->format('W'),
            default => (string)($m[0] ?? ''),
        };
    }

    /** Countdown bis täglich HH:MM (gleich wie SfZeitwort.countdown mit ziel täglich, halten 60, Ende «00:00»). */
    private static function countdown(string $hm, string $fmt, DateTimeImmutable $jetzt): string
    {
        [$h, $mi] = array_map('intval', explode(':', $hm));
        $ziel = null;
        for ($k = -1; $k <= 1; $k++) {
            $z = $jetzt->modify(($k >= 0 ? '+' : '') . $k . ' days')->setTime($h, $mi, 0);
            if ($z->getTimestamp() + 3600 > $jetzt->getTimestamp()) {
                $ziel = $z;
                break;
            }
        }
        $s = $ziel === null ? 0 : max(0, $ziel->getTimestamp() - $jetzt->getTimestamp());
        $zwei = static fn(int $n): string => str_pad((string)$n, 2, '0', STR_PAD_LEFT);
        $t = intdiv($s, 86400);
        return match ($fmt) {
            'hh:mm:ss' => $zwei(intdiv($s, 3600)) . ':' . $zwei(intdiv($s % 3600, 60)) . ':' . $zwei($s % 60),
            'tage' => ($t > 0 ? $t . ($t === 1 ? ' Tag ' : ' Tage ') : '') . $zwei(intdiv($s % 86400, 3600)) . ':' . $zwei(intdiv($s % 3600, 60)),
            'min' => 'noch ' . (int)ceil($s / 60) . ' Min.',
            default => $zwei(intdiv($s, 60)) . ':' . $zwei($s % 60),
        };
    }

    private static function datum(DateTimeImmutable $t, string $fmt, array $w): string
    {
        $wd = (int)$t->format('N') - 1;
        return match ($fmt) {
            'kurz' => $t->format('d.m.Y'),
            'mittel' => $w['kurz'][$wd] . ', ' . $t->format('d.m.'),
            default => $w['tage'][$wd] . ', ' . $t->format('j') . '. ' . self::MONATE[(int)$t->format('n')] . ' ' . $t->format('Y'),
        };
    }

    /**
     * Marken im fertigen HTML eines Textobjekts ersetzen, nur in Text zwischen Tags (nie in Attributen).
     * $live: <span class="sf-dyn" data-sf-dyn="…"> für die Laufzeit (Termin-Marken mit Objekt-ID und Takt); sonst nur der Text
     * (Text in Kurve als SVG, Text-Animation mit Teilen: Stand beim Darstellen).
     */
    public static function html(string $html, array $obj, bool $live, ?string $praesentation = null): string
    {
        $oid = (string)($obj['id'] ?? '');
        $oid = preg_match(self::OID_RE, $oid) === 1 ? $oid : '';
        $takt = self::takt($obj);
        $eigen = self::eigeneQuelle($obj);
        $quelle = $eigen ?? self::$folieQuelle;
        $hatTermin = (bool)preg_match('/\{(termin\.|countdown:termin)/', $html);
        $terminStand = null;   // Termin dieses Feldes für den Stand beim Darstellen (Vorschaubilder, Bogen, Präsentation vor dem ersten Abruf)
        if ($hatTermin && $quelle !== null) {
            try {
                $metaP = $praesentation !== null ? Presentation::getMeta($praesentation) : null;
                $terminStand = self::naechster($quelle, (string)($metaP['owner_id'] ?? ''), true);
            } catch (Throwable) {
                $terminStand = null;
            }
        }
        $eigen = $live ? $eigen : null;
        $tJson = null;   // Termin aus eigenem Kalender des Feldes: beim Darstellen geholt und eingebettet (kein Abruf vom Gerät)
        $src = $praesentation !== null && $praesentation !== '' && $oid !== '' ? 'dyn_termin.php?id=' . rawurlencode($praesentation) . '&obj=' . rawurlencode($oid) : '';
        $w = Datenfeld::woerter();
        $jetzt = self::jetzt();
        $teile = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($teile)) {
            return $html;
        }
        foreach ($teile as $i => $t) {
            if ($t === '' || $t[0] === '<' || !str_contains($t, '{')) {
                continue;
            }
            $teile[$i] = (string)preg_replace_callback(self::MARKE, static function (array $m) use ($live, $oid, $takt, $w, $jetzt, $src, $eigen, $praesentation, &$tJson, $terminStand): string {
                $v = h(($m[1] ?? '') !== '' ? self::terminWert((string)$m[1], $terminStand, $jetzt, $w) : self::wert($m, $jetzt, $w));
                if (!$live) {
                    return $v;
                }
                $attr = ' data-sf-dyn="' . h(substr($m[0], 1, -1)) . '"';
                if ((($m[1] ?? '') !== '' || ($m[5] ?? '') === 'termin') && $oid !== '') {
                    $attr .= ' data-sf-dyn-id="' . h($oid) . '" data-sf-dyn-takt="' . $takt . '"' . ($src !== '' ? ' data-sf-dyn-src="' . h($src) . '"' : '');
                    if ($eigen !== null) {
                        if ($tJson === null) {
                            try {
                                $meta = $praesentation !== null ? Presentation::getMeta($praesentation) : null;
                                $tJson = json_encode(self::naechster($eigen, (string)($meta['owner_id'] ?? ''), true), JSON_UNESCAPED_UNICODE) ?: 'null';
                            } catch (Throwable) {
                                $tJson = 'null';
                            }
                        }
                        $attr .= ' data-sf-dyn-t="' . h($tJson) . '"';
                    }
                }
                return '<span class="sf-dyn"' . $attr . '>' . $v . '</span>';
            }, $t);
        }
        return implode('', $teile);
    }

    /**
     * Marken als Text in der Auszeichnung, Stand jetzt (Export PPTX/ODP, Text im Bogen); Zeichen der Auszeichnung im Wert fallen weg.
     * Gruppen werden durchlaufen.
     */
    public static function mitStand(array $obj, int $tiefe = 0): array
    {
        if (self::ist($obj) && is_string($obj['text'] ?? null)) {
            $w = Datenfeld::woerter();
            $jetzt = self::jetzt();
            $obj['text'] = (string)preg_replace_callback(self::MARKE, static fn(array $m): string => str_replace(['*', '~', '+', '[', ']', '`'], '', self::wert($m, $jetzt, $w)), $obj['text']);
        } elseif (($obj['type'] ?? '') === 'group' && is_array($obj['children'] ?? null) && $tiefe < 8) {
            $obj['children'] = array_map(static fn($c) => is_array($c) ? self::mitStand($c, $tiefe + 1) : $c, $obj['children']);
        }
        return $obj;
    }

    /**
     * Termin-Quelle zu einer Objekt-ID: die eigene des Feldes (`dynTermin`, 4.67.0), sonst die Termin-Bedingung der Folie (`anzeige.termin`).
     * @return array<string,mixed>|null geprüft (SignForgeAnzeige::termin)
     */
    public static function folienTermin(array $slidesData, string $objId): ?array
    {
        $suche = static function (array $objekte, int $tiefe) use (&$suche, $objId): ?array {
            foreach ($objekte as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (($o['id'] ?? null) === $objId && self::ist($o)) {
                    return $o;
                }
                if ($tiefe < 8 && ($o['type'] ?? '') === 'group' && is_array($o['children'] ?? null)) {
                    $x = $suche($o['children'], $tiefe + 1);
                    if ($x !== null) {
                        return $x;
                    }
                }
            }
            return null;
        };
        foreach ($slidesData['slides'] ?? [] as $slide) {
            $o = is_array($slide) ? $suche(is_array($slide['objects'] ?? null) ? $slide['objects'] : [], 0) : null;
            if ($o !== null) {
                return self::eigeneQuelle($o) ?? SignForgeAnzeige::termin($slide['anzeige']['termin'] ?? null);
            }
        }
        return null;
    }

    /**
     * Nächster Termin (4.66.0) zur Termin-Bedingung (Kalender/iCal + Muster, wie in SignForge: Teil des Titels, mit `auchText`
     * auch Ort, Beschreibung und Tags): der laufende oder der erste, der noch kommt. OfficeForge-Kalender mit den Rechten von `$person`
     * (4.67.0: Eigentümer der Präsentation bzw. angemeldete Person), ohne Person über den Systembenutzer.
     * @param array<string,mixed> $t Ergebnis von SignForgeAnzeige::termin
     * @return array{titel:string,beginn:string,ende:string,ort:string,ganztag:bool,beschreibung:string,tags:string,felder:array<string,string>}|null
     */
    public static function naechster(array $t, string $person = '', bool $netz = true): ?array
    {
        $jetzt = self::jetzt();
        $von = $jetzt->modify('-1 day')->getTimestamp();
        $bis = $jetzt->modify('+400 days')->getTimestamp();
        $liste = [];
        if (($t['quelle'] ?? '') === 'of' && $person !== '') {
            foreach (Datenfeld::ofTermine([(string)$t['kalender']], $von, $bis, $person, $netz) as $e) {
                $liste[] = ['titel' => $e['t'], 'start' => $e['s'], 'ende' => $e['e'], 'ganztag' => $e['g'], 'ort' => $e['o'], 'beschreibung' => $e['d'], 'tags' => $e['k'], 'felder' => $e['f'] ?? []];
            }
        } else {
            $q = ($t['quelle'] ?? '') === 'of' ? ['kalender' => [(string)$t['kalender']]] : ['icals' => [['url' => (string)($t['url'] ?? '')]]];
            $liste = KalenderQuelle::eintraege(['quelle' => $q], $von, $bis, $netz)['eintraege'];
        }
        $m = (string)($t['muster'] ?? '');
        foreach ($liste as $e) {
            if ((int)$e['ende'] <= $jetzt->getTimestamp()) {
                continue;   // vorbei
            }
            if ($m !== '') {
                $treffer = mb_stripos((string)$e['titel'], $m) !== false;
                if (!$treffer && !empty($t['auchText'])) {
                    $treffer = mb_stripos((string)$e['ort'], $m) !== false || mb_stripos((string)($e['beschreibung'] ?? ''), $m) !== false
                        || mb_stripos((string)($e['tags'] ?? ''), $m) !== false;
                }
                if (!$treffer) {
                    continue;
                }
            }
            $z = Datenfeld::zone();
            return [
                'titel' => (string)$e['titel'],
                'beginn' => (new DateTimeImmutable('@' . (int)$e['start']))->setTimezone($z)->format(DATE_ATOM),
                'ende' => (new DateTimeImmutable('@' . (int)$e['ende']))->setTimezone($z)->format(DATE_ATOM),
                'ort' => (string)$e['ort'],
                'ganztag' => !empty($e['ganztag']),
                'beschreibung' => mb_substr((string)($e['beschreibung'] ?? ''), 0, 1000),
                'tags' => mb_substr((string)($e['tags'] ?? ''), 0, 400),
                'felder' => is_array($e['felder'] ?? null) ? $e['felder'] : [],
            ];
        }
        return null;
    }

    /** Eigene Termin-Quelle des Feldes (4.67.0, `dynTermin` am Objekt: Kalender + Muster), geprüft; null = Termin der Folie. */
    public static function eigeneQuelle(array $obj): ?array
    {
        return is_array($obj['dynTermin'] ?? null) ? SignForgeAnzeige::termin($obj['dynTermin']) : null;
    }

    /**
     * Laufzeit (ohne Inline-Handler, mit Nonce einsetzbar): rechnet jede Sekunde alle [data-sf-dyn] nach (Zone und Wörter beim
     * Darstellen eingesetzt). Termin-Marken: nur wenn die Gastgeber-Seite `window.SF_DATENFELD_URL` setzt; GET <URL>[?|&]objekt=<id>
     * beim Erscheinen (0–3 s gestreut) und im Takt (Minuten), erwartet {termin:{titel, beginn, ende, ort, ganztag}|null, fehler}
     * wie das Datenfeld «termin»; termin:null ohne fehler → leer, bei fehler bleibt der alte Stand.
     */
    public static function runtimeJs(): string
    {
        $k = json_encode(['tz' => Datenfeld::zone()->getName(), 'w' => Datenfeld::woerter()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return Datenfeld::zeitwortJs() . "\n" . '(function(){if(window.__sfDyn)return;window.__sfDyn=1;var Z=window.SfZeitwort;if(!Z)return;var K=' . ($k ?: '{}') . ';' . <<<'JS'
var W=Z.woerter(K.w),T={},L={};
function lade(id,src){var b=window.SF_DATENFELD_URL,u;if(typeof b==="string"&&b)u=b+(b.indexOf("?")===-1?"?":"&")+"objekt="+encodeURIComponent(id);else if(src)u=src+"&_="+Date.now();else return;
fetch(u,{credentials:"same-origin",cache:"no-store"}).then(function(r){if(!r.ok)throw 0;return r.json();}).then(function(j){
if(!j)return;if((j.termin&&typeof j.termin==="object")||(j.termin===null&&!j.fehler))T[id]=j.termin;}).catch(function(){});}
function takt(){var jetzt=new Date(),url=typeof window.SF_DATENFELD_URL==="string"&&window.SF_DATENFELD_URL;
Array.prototype.forEach.call(document.querySelectorAll("[data-sf-dyn]"),function(el){var k=el.getAttribute("data-sf-dyn")||"",id=el.getAttribute("data-sf-dyn-id")||"";
if(/^(termin\.|countdown:termin)/.test(k)){if(!id)return;var et=el.getAttribute("data-sf-dyn-t");if(et!==null&&T[id]===undefined&&!L[id]){L[id]=1;try{T[id]=JSON.parse(et);}catch(x){T[id]=null;}}var sr=el.getAttribute("data-sf-dyn-src")||"";if((url||sr)&&!L[id]&&et===null){L[id]=1;var m=Math.max(1,parseInt(el.getAttribute("data-sf-dyn-takt"),10)||5);
setTimeout(function(){lade(id,sr);},Math.random()*3000);setInterval(function(){lade(id,sr);},m*60000);}}
var v=Z.ersetzen("{"+k+"}",{tz:K.tz,w:W,jetzt:jetzt,termin:T[id]});if(el.textContent!==v)el.textContent=v;});}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",takt);else takt();setInterval(takt,1000);})();
JS;
    }
}
