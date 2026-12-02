<?php

namespace App\Support\Imports;

use InvalidArgumentException;

/** The importer for a type listed in config/imports.php. */
final class Importers
{
    public static function make(string $type): Importer
    {
        $class = config('imports.' . $type);
        if (! $class) {
            throw new InvalidArgumentException("No importer for \"$type\" in config/imports.php.");
        }

        return app($class);
    }

    /**
     * The Company setup imports (Company setup › Import data), in order.
     *
     * @return array<string, SpreadsheetImporter>
     */
    public static function setup(): array
    {
        $out = [];
        foreach (self::types() as $type) {
            $importer = self::make($type);
            if ($importer instanceof SpreadsheetImporter) {
                $out[$type] = $importer;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys((array) config('imports', []));
    }
}
