<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One change made in the System console (see App\Support\System\DataEditor). */
class DataChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'table_name', 'row_key', 'before', 'after', 'reason', 'reverts_id', 'reverted_by_id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Column => [before, after] for the columns that changed. */
    public function diff(): array
    {
        $before = $this->before ?? [];
        $after = $this->after ?? [];
        $out = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $col) {
            $b = $before[$col] ?? null;
            $a = $after[$col] ?? null;
            if ($b !== $a) {
                $out[$col] = [$b, $a];
            }
        }

        return $out;
    }
}
