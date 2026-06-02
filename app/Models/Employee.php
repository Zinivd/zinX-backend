<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'designation', 'email', 'contact', 'address',
        'pay_type', 'salary', 'aadhar_card', 'profile_image',
        'is_active', 'created_by',
    ];

    protected $casts = [
        'salary'    => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_employee');
    }
}
