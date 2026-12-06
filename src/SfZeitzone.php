<?php
declare(strict_types=1);

/**
 * PHP-Zeitzone aus dem Hub (4.40.2; Urs 06.12.2026: nichts fest verdrahten ausser dem Rückfall). Der Container hat UTC; Datenfeld/DynText,
 * Kalender und Haken lesen `date_default_timezone_get()`. Muster `SfPalette`: signierter Aufruf `GET api/zeitzone.php` (HubApp::hubGet),
 * 10 Minuten in `data/cache/hub-zeitzone.json`, nach einem Fehlversuch 2 Minuten Ruhe, bei Hub-Ausfall die alte Kopie.
 * Angenommen wird nur ein Name aus `timezone_identifiers_list()`; sonst `Europe/Zurich`.
 */
final class SfZeitzone
{
    public const RUECKFALL = 'Europe/Zurich';

    public static function anwenden(): string
    {
        static $gesetzt = null;
        if ($gesetzt !== null) {
            return $gesetzt;
        }
        $zone = self::gueltig(self::vomHub()) ?? self::RUECKFALL;
        date_default_timezone_set($zone);
        return $gesetzt = $zone;
    }

    private static function gueltig(string $z): ?string
    {
        $z = trim($z);
        return ($z !== '' && in_array($z, timezone_identifiers_list(), true)) ? $z : null;
    }

    private static function vomHub(): string
    {
        $dir = EXPORT_CACHE_PATH;
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $file = $dir . '/hub-zeitzone.json';
        $fail = $dir . '/hub-zeitzone.fail';
        $j = is_readable($file) ? json_decode((string)@file_get_contents($file), true) : null;
        $cached = is_array($j) ? (string)($j['timezone'] ?? '') : '';
        $fresh = self::gueltig($cached) !== null && (time() - (int)@filemtime($file)) < 600;
        $pause = is_file($fail) && (time() - (int)@filemtime($fail)) < 120;
        if (!$fresh && !$pause) {
            $r = HubApp::hubGet('/api/zeitzone.php', 4);
            $p = is_array($r['json'] ?? null) ? $r['json'] : [];
            $neu = self::gueltig((string)($p['timezone'] ?? ''));
            if (!empty($r['ok']) && $neu !== null) {
                $cached = $neu;
                if (@file_put_contents($file . '.tmp', json_encode(['timezone' => $neu])) !== false) {
                    @rename($file . '.tmp', $file);
                }
                @unlink($fail);
            } else {
                @touch($fail);
            }
        }
        return $cached;
    }
}
