<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    protected $table = 'dc_school';

    protected $fillable = [
        'name',
        'code',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class, 'school_id');
    }

    public function taskInstances(): HasMany
    {
        return $this->hasMany(TaskInstance::class, 'school_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
