<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashBook extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'description', 'cash_in', 'cash_out', 'balance', 'created_by',
    ];

    protected $casts = [
        'cash_in'  => 'decimal:2',
        'cash_out' => 'decimal:2',
        'balance'  => 'decimal:2',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(CashEntry::class);
    }
}
