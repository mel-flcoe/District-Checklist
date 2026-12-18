<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskDefinition extends Model
{
    protected $table = 'dc_task_definition';

    protected $fillable = [
        'title',
        'description',
        'weblink1_name',
        'weblink1_url',
        'weblink2_name',
        'weblink2_url',
        'origin',
        'created_at_school_id',
        'target_role_id',
        'completion_mode',
        'school_target_mode',
        'anchor_due_date',
        'recurrence',
        'recurrence_end_date',
        'horizon_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'anchor_due_date' => 'date',
            'recurrence_end_date' => 'date',
            'horizon_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function targetRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'target_role_id');
    }

    public function createdAtSchool(): BelongsTo
    {
        return $this->belongsTo(School::class, 'created_at_school_id');
    }

    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(
            School::class,
            'dc_task_definition_school',
            'task_definition_id',
            'school_id'
        )->withPivot('created_at');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(TaskInstance::class, 'task_definition_id');
    }
}
