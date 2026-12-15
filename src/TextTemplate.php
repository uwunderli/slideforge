<?php
/**
 * Globale Textvorlagen (Altbestand): seit 4.43.0 nur noch lesend, Quelle für den einmaligen Aufbau des Designs je Vorlage
 * (DesignMigration/Design::buildFromLegacy) und Rückfall für Sets ohne Design. Die Stile pflegt man je Vorlage unter «Design».
 */
class TextTemplate
{
    public const FALLBACK_ID = 'standard';

    public static function isFallback(string $id): bool
    {
        return $id === self::FALLBACK_ID;
    }

    /** Textvorlagen einer frischen Installation (config.php; Übernahme erkennt daran «noch nie geändert»). @return list<array<string,mixed>> */
    public static function seedDefaults(): array
    {
        return [
            ['id' => 'title', 'name' => 'Titel', 'fontFamily' => 'Open Sans', 'fontSize' => 120, 'fontWeight' => 'bold', 'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false, 'color' => '#ffffff', 'align' => 'center', 'w' => 1270, 'h' => 90],
            ['id' => 'subtitle', 'name' => 'Untertitel', 'fontFamily' => 'PT Sans', 'fontSize' => 68, 'fontWeight' => 'normal', 'italic' => true, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false, 'color' => '#94c2dc', 'align' => 'center', 'w' => 1270, 'h' => 80],
            ['id' => '0b3aec509d2e', 'name' => 'Überschrift 1', 'fontFamily' => 'Open Sans', 'fontSize' => 86, 'fontWeight' => 'bold', 'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => true, 'color' => '#ffffff', 'align' => 'left', 'w' => 1720, 'h' => 100],
            ['id' => '6ccca4e48029', 'name' => 'Überschrift 2', 'fontFamily' => 'Open Sans', 'fontSize' => 74, 'fontWeight' => 'normal', 'italic' => true, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => true, 'color' => '#ffffff', 'align' => 'left', 'w' => 1720, 'h' => 60],
            ['id' => '982874cf3eb0', 'name' => 'Überschrift 3', 'fontFamily' => 'Open Sans', 'fontSize' => 68, 'fontWeight' => 'normal', 'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => true, 'color' => '#ffffff', 'align' => 'left', 'w' => 1720, 'h' => 60],
            ['id' => 'standard', 'name' => 'Text', 'fontFamily' => 'Open Sans', 'fontSize' => 65, 'fontWeight' => 'normal', 'italic' => false, 'underline' => false, 'strikethrough' => false, 'uppercase' => false, 'smallCaps' => false, 'color' => '#ffffff', 'align' => 'left', 'w' => 599, 'h' => 70],
        ];
    }

    /** @return array<string, mixed> */
    public static function fallbackDefaults(): array
    {
        return [
            'id' => self::FALLBACK_ID,
            'name' => 'Text',
            'fontFamily' => 'Open Sans',
            'fontSize' => 65,
            'fontWeight' => 'normal',
            'italic' => false,
            'underline' => false,
            'strikethrough' => false,
            'uppercase' => false,
            'smallCaps' => false,
            'color' => '#ffffff',
            'align' => 'left',
            'w' => 599,
            'h' => 70,
            'isFallback' => true,
        ];
    }

    public static function ensureFallback(): void
    {
        Storage::update(TEXT_TEMPLATES_FILE, function ($list) {
            foreach ($list as &$t) {
                if (($t['id'] ?? '') === self::FALLBACK_ID) {
                    $t['isFallback'] = true;
                    return $list;
                }
            }
            array_unshift($list, self::fallbackDefaults());
            return $list;
        }, []);
    }

    public static function listAll(): array
    {
        return Storage::read(TEXT_TEMPLATES_FILE, []);
    }

    public static function find(string $id): ?array
    {
        foreach (Storage::read(TEXT_TEMPLATES_FILE, []) as $t) {
            if ($t['id'] === $id) {
                return $t;
            }
        }
        return null;
    }

    /** @return array<string, mixed>|null */
    public static function resolve(?string $id): ?array
    {
        if ($id !== null && $id !== '') {
            $tpl = self::find($id);
            if ($tpl) {
                return $tpl;
            }
        }
        return self::find(self::FALLBACK_ID);
    }
}
