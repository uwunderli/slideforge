<?php
/**
 * Site-weite Konfiguration (Titel, Logo, Rechtschreibung, Medienquellen), gespeichert in data/config.json. SMTP entfällt (3.8.3):
 * die FolienSchmiede verschickt keine Mails mehr.
 * Nur für Administratoren änderbar (siehe admin_settings.php).
 */
class Config
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = Storage::read(SITE_CONFIG_FILE, [
                'site_title' => APP_NAME,
                'logo' => '',
                'languagetool' => [
                    'enabled' => true,
                    'api_url' => 'https://api.languagetool.org/v2/check',
                    'api_username' => '',
                    'api_key' => '',
                ],
            ]);
            // 4.2.0 (Controller S1): alter Pixabay-Abschnitt samt Schlüssel einmalig entfernen (Stock-Suche nur noch in MediaForge).
            if (is_array(self::$cache) && array_key_exists('pixabay', self::$cache)) {
                Storage::update(SITE_CONFIG_FILE, static function ($cfg) {
                    if (is_array($cfg)) {
                        unset($cfg['pixabay']);
                    }
                    return $cfg;
                });
                self::$cache = null;
                return self::all();   // neu lesen mit den Vorgaben; der Abschnitt ist jetzt weg
            }
        }
        return self::$cache;
    }

    public static function get(string $key, $default = null)
    {
        $all = self::all();
        return $all[$key] ?? $default;
    }

    public static function update(array $fields): array
    {
        $result = Storage::update(SITE_CONFIG_FILE, function ($cfg) use ($fields) {
            foreach ($fields as $k => $v) {
                $cfg[$k] = $v;
            }
            return $cfg;
        });
        self::$cache = $result;
        return $result;
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    public static function siteTitle(): string
    {
        $t = trim((string)self::get('site_title', APP_NAME));
        return $t !== '' ? $t : APP_NAME;
    }

    public static function logoUrl(): ?string
    {
        $logo = self::get('logo', '');
        if (!$logo) {
            return null;
        }
        return 'uploads/' . $logo;
    }

    public static function demoMode(): bool
    {
        return Demo::isActive();
    }

    /** Markenfarben: nur aus der Palette des Hubs (3.9.2, Regel Urs 09.11.: eine Quelle); `brand_colors` in config.json gilt nicht mehr. */
    public static function brandColors(): array
    {
        return SfPalette::brandColors();
    }

    public static function languageTool(): array
    {
        $defaults = [
            'enabled' => true,
            'api_url' => 'https://api.languagetool.org/v2/check',
            'api_username' => '',
            'api_key' => '',
        ];
        return array_merge($defaults, self::get('languagetool', []));
    }

    public static function languageToolEnabled(): bool
    {
        return (bool)(self::languageTool()['enabled'] ?? true);
    }

    /** Optionale LAN-IP/Hostname für Remote-QR bei localhost-Zugriff (data/config.json). */
    public static function presentReachableHost(): string
    {
        return trim((string)self::get('present_reachable_host', ''));
    }

    public static function iconify(): array
    {
        $defaults = ['enabled' => true];
        return array_merge($defaults, self::get('iconify', []));
    }

    public static function iconifyEnabled(): bool
    {
        return !empty(self::iconify()['enabled']);
    }

    public static function openclipart(): array
    {
        $defaults = ['enabled' => true];
        return array_merge($defaults, self::get('openclipart', []));
    }

    public static function openclipartEnabled(): bool
    {
        return !empty(self::openclipart()['enabled']);
    }
}
