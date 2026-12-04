<?php

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    protected $table = 'dc_role';

    protected $fillable = [
        'name',
        'scope',
        'can_complete_own',
        'can_view_school_status',
        'can_create_school_tasks',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'can_complete_own' => 'boolean',
            'can_view_school_status' => 'boolean',
            'can_create_school_tasks' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class, 'role_id');
    }
}
