<?php

namespace App\Models\Concerns;

use RuntimeException;

/**
 * A stable key on a department or role ("finance_manager", "hr"): what code refers to it by,
 * the same at every company's install, unchanged when people rename it on screen. It is set
 * by App\Support\Organisation (migration, seeder, php artisan roles:keys), never by a form.
 * docs/organisation.md
 */
trait HasStableKey
{
    /** @var array<class-string, array<string, int>> */
    private static array $keyIds = [];

    /** The ID of the row with this key at this install. Throws when no row has it. */
    public static function idOf(string $key): int
    {
        $id = self::idOrNull($key);
        if ($id === null) {
            throw new RuntimeException(class_basename(static::class) . " \"$key\" is missing at this install. Run: php artisan roles:keys");
        }

        return $id;
    }

    public static function idOrNull(string $key): ?int
    {
        if (! isset(self::$keyIds[static::class])) {
            self::$keyIds[static::class] = static::query()->whereNotNull('key')->pluck('id', 'key')->map(fn ($id) => (int) $id)->all();
        }

        return self::$keyIds[static::class][$key] ?? null;
    }

    /** @param string ...$keys @return list<int> IDs of those keys that exist */
    public static function idsOf(string ...$keys): array
    {
        return array_values(array_filter(array_map(fn ($k) => self::idOrNull($k), $keys)));
    }

    public static function flushKeys(): void
    {
        unset(self::$keyIds[static::class]);
    }

    /** Is this row one of these keys? */
    public function hasKey(string ...$keys): bool
    {
        return $this->key !== null && in_array($this->key, $keys, true);
    }

    protected static function bootHasStableKey(): void
    {
        // A new "Guard" (or other standard name) gets the standard key, if no row has it yet.
        // Renaming later never changes a key.
        static::creating(function ($model) {
            if ($model->key === null) {
                $model->key = \App\Support\Organisation::freeKeyForName($model);
            }
        });
        static::saved(fn () => static::flushKeys());
        static::deleted(fn () => static::flushKeys());
    }
}
