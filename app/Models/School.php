<?php

namespace App\Models;

use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    /** @use HasFactory<SchoolFactory> */
    use HasFactory;

    protected $table = 'dc_school';

    protected $fillable = [
        'name',
        'code',
        'is_active',
        'manager_user_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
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

    public function scopeOrderedByName(Builder $query): Builder
    {
        return $query->orderBy('name')->orderBy('id');
    }

    public function scopeWhenManagedOnly(Builder $query, bool $managedOnly, ?User $user): Builder
    {
        if (! $managedOnly || ! $user) {
            return $query;
        }

        return $query->where('manager_user_id', $user->id);
    }
}
