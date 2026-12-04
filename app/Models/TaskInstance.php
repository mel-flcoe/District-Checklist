<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskInstance extends Model
{
    protected $table = 'dc_task_instance';

    protected $fillable = [
        'task_definition_id',
        'school_id',
        'due_date',
        'period_key',
        'origin',
        'completion_mode',
        'target_role_id',
        'title_snapshot',
        'instance_status',
        'completed_on',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_on' => 'datetime',
        ];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(TaskDefinition::class, 'task_definition_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function targetRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'target_role_id');
    }

    public function completions(): HasMany
    {
        return $this->hasMany(TaskCompletion::class, 'task_instance_id');
    }
}
