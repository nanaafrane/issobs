<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;

/** A stretch of time a guard was posted to a client on a shift (see PostingHistory). */
class GuardPosting extends Model
{
    protected $fillable = ['employee_id', 'client_id', 'shift', 'started_on', 'ended_on', 'source', 'user_id'];

    protected $casts = [
        'started_on' => DateOnly::class,
        'ended_on' => DateOnly::class,
    ];

    public function employee()
    {
        return $this->belongsTo(employee::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
