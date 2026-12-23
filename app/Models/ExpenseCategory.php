<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a group of expense types is about: Staff, Vehicles, Premises… */
class ExpenseCategory extends Model
{
    protected $fillable = ['name', 'position'];

    public function types()
    {
        return $this->hasMany(ExpenseType::class, 'category_id');
    }
}
