<?php

namespace App\Models;

use App\Support\UserDisplayName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskCompletion extends Model
{
    public $timestamps = false;

    protected $table = 'dc_task_completion';

    protected $fillable = [
        'task_instance_id',
        'completion_mode',
        'assignee_id',
        'completed_by_id',
        'completed_on',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'completed_on' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $completion): void {
            $completion->created_at ??= now();
        });
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(TaskInstance::class, 'task_instance_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    public function completedByDisplayName(): string
    {
        $user = $this->relationLoaded('completedBy')
            ? $this->completedBy
            : $this->completedBy()->first();

        return UserDisplayName::for($user);
    }
}
