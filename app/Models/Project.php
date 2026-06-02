<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'client_name', 'email', 'contact', 'address',
        'gst_no', 'quotation', 'type', 'deadline', 'is_active', 'created_by',
    ];

    protected $casts = [
        'quotation'  => 'decimal:2',
        'is_active'  => 'boolean',
        'deadline'   => 'date',
    ];

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
