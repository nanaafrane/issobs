<?php

namespace App\Models;

use App\Support\ExpenseTypeBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/**
 * What an expense was for. One type per name, for every office.
 *
 *  category_id     the group it is reported under
 *  treatment       ExpenseTypeBook::TREATMENTS; only "cost" is spend on the dashboards
 *  is_active       offered on the expense form
 *  merged_into_id  replaced by that type (ExpenseTypeBook::merge)
 *  scope           not used any more (it split head office's types from the offices')
 */
class ExpenseType extends Model
{
    protected $fillable = ['name', 'scope', 'is_accommodation', 'created_by', 'category_id', 'treatment', 'is_active'];

    protected $casts = [
        'is_accommodation' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $t) {
            [$category, $treatment] = ExpenseTypeBook::guess($t->name);
            $t->category_id ??= ExpenseTypeBook::categoryId($category);
            $t->treatment ??= $treatment;
        });
    }

    /** The type with this name (or the one it was merged into); added if there is none. */
    public static function named(string $name): self
    {
        $type = static::whereRaw('LOWER(TRIM(name)) = ?', [ExpenseTypeBook::key($name)])
            ->orderByRaw('CASE WHEN merged_into_id IS NULL THEN 0 ELSE 1 END')->orderBy('id')->first();

        return $type?->successor() ?? static::create(['name' => $name, 'scope' => 'field', 'created_by' => Auth::id()]);
    }

    /** This type, or the one that replaced it. */
    public function successor(): self
    {
        return $this->merged_into_id ? (static::find($this->merged_into_id) ?? $this) : $this;
    }

    public function isSystem(): bool
    {
        return in_array(ExpenseTypeBook::key($this->name), ExpenseTypeBook::SYSTEM, true);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Offices that typically use this type: a hint on the form, never a restriction. */
    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(Field::class, 'field_expense_type');
    }

    /** Types that have not been merged into another. */
    public function scopeCurrent($query)
    {
        return $query->whereNull('merged_into_id');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('merged_into_id')->where('is_active', true);
    }

    /** category name => its types, in category order, for a grouped select. */
    public static function grouped(bool $activeOnly = true, ?int $alsoId = null)
    {
        return static::query()->with('category')->current()
            ->when($activeOnly, fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->when($alsoId, fn ($q) => $q->orWhere('id', $alsoId))))
            ->orderBy('name')->get()
            ->sortBy(fn ($t) => $t->category?->position ?? 999)
            ->groupBy(fn ($t) => $t->category?->name ?? 'No category');
    }
}
