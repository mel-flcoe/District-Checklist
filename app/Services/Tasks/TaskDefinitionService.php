<?php

namespace App\Services\Tasks;

use App\Models\TaskDefinition;
use App\Models\User;
use App\Services\SafeHtml;
use App\Support\HttpsUrl;
use App\Support\TaskWeblinks;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskDefinitionService
{
    public function __construct(
        private UserAuthorization $auth,
        private TaskMaterializer $materializer,
        private SafeHtml $safeHtml,
    ) {}

    /**
     * Create a district- or school-origin task definition and materialize instances.
     *
     * @param  array{
     *     title: string,
     *     description?: ?string,
     *     weblink1_name?: ?string,
     *     weblink1_url?: ?string,
     *     weblink2_name?: ?string,
     *     weblink2_url?: ?string,
     *     origin: 'district'|'school',
     *     created_at_school_id?: ?int,
     *     target_role_id: int,
     *     completion_mode: 'school'|'individual',
     *     school_target_mode: 'all_schools'|'selected_schools',
     *     school_ids?: list<int>,
     *     anchor_due_date: string|\DateTimeInterface,
     *     recurrence?: 'none'|'monthly'|'yearly',
     *     recurrence_end_date?: ?string|\DateTimeInterface,
     *     horizon_months?: int,
     *     is_active?: bool
     * }  $data
     */
    public function create(array $data, User $actor): TaskDefinition
    {
        $payload = $this->normalizeAndValidate($data, $actor, existing: null);

        return DB::transaction(function () use ($payload) {
            $definition = TaskDefinition::query()->create([
                'title' => $payload['title'],
                'description' => $payload['description'],
                'weblink1_name' => $payload['weblink1_name'],
                'weblink1_url' => $payload['weblink1_url'],
                'weblink2_name' => $payload['weblink2_name'],
                'weblink2_url' => $payload['weblink2_url'],
                'origin' => $payload['origin'],
                'created_at_school_id' => $payload['created_at_school_id'],
                'target_role_id' => $payload['target_role_id'],
                'completion_mode' => $payload['completion_mode'],
                'school_target_mode' => $payload['school_target_mode'],
                'anchor_due_date' => $payload['anchor_due_date'],
                'recurrence' => $payload['recurrence'],
                'recurrence_end_date' => $payload['recurrence_end_date'],
                'horizon_months' => $payload['horizon_months'],
                'is_active' => $payload['is_active'],
            ]);

            if ($payload['school_target_mode'] === 'selected_schools') {
                $sync = [];
                foreach ($payload['school_ids'] as $schoolId) {
                    $sync[$schoolId] = ['created_at' => now()];
                }
                $definition->schools()->sync($sync);
            }

            $this->materializer->materializeDefinition($definition);

            return $definition->fresh(['schools', 'targetRole']);
        });
    }

    /**
     * Update a definition when the actor may mutate it (school creators: school-origin only).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(TaskDefinition $definition, array $data, User $actor): TaskDefinition
    {
        if (! $this->auth->canMutateDefinition($actor, $definition)) {
            throw ValidationException::withMessages([
                'origin' => 'You cannot edit district-origin tasks.',
            ]);
        }

        $merged = array_merge($definition->only([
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
        ]), $data);

        // Origin is immutable after create.
        $merged['origin'] = $definition->origin;
        $merged['created_at_school_id'] = $definition->created_at_school_id;

        if (! array_key_exists('school_ids', $data) && $definition->school_target_mode === 'selected_schools') {
            $merged['school_ids'] = $definition->schools()->pluck('dc_school.id')->all();
        }

        $payload = $this->normalizeAndValidate($merged, $actor, existing: $definition);

        return DB::transaction(function () use ($definition, $payload) {
            $definition->fill([
                'title' => $payload['title'],
                'description' => $payload['description'],
                'weblink1_name' => $payload['weblink1_name'],
                'weblink1_url' => $payload['weblink1_url'],
                'weblink2_name' => $payload['weblink2_name'],
                'weblink2_url' => $payload['weblink2_url'],
                'target_role_id' => $payload['target_role_id'],
                'completion_mode' => $payload['completion_mode'],
                'school_target_mode' => $payload['school_target_mode'],
                'anchor_due_date' => $payload['anchor_due_date'],
                'recurrence' => $payload['recurrence'],
                'recurrence_end_date' => $payload['recurrence_end_date'],
                'horizon_months' => $payload['horizon_months'],
                'is_active' => $payload['is_active'],
            ])->save();

            if ($payload['school_target_mode'] === 'selected_schools') {
                $sync = [];
                foreach ($payload['school_ids'] as $schoolId) {
                    $sync[$schoolId] = ['created_at' => now()];
                }
                $definition->schools()->sync($sync);
            } else {
                $definition->schools()->detach();
            }

            $this->materializer->materializeDefinition($definition->fresh());

            return $definition->fresh(['schools', 'targetRole']);
        });
    }

    /**
     * Soft-deactivate (and optionally refuse delete of district-origin for school creators).
     */
    public function deactivate(TaskDefinition $definition, User $actor): TaskDefinition
    {
        if (! $this->auth->canMutateDefinition($actor, $definition)) {
            throw ValidationException::withMessages([
                'origin' => 'You cannot delete or deactivate district-origin tasks.',
            ]);
        }

        $definition->is_active = false;
        $definition->save();

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAndValidate(array $data, User $actor, ?TaskDefinition $existing): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw ValidationException::withMessages(['title' => 'Title is required (max 200 characters).']);
        }

        $origin = (string) ($data['origin'] ?? '');
        if (! in_array($origin, ['district', 'school'], true)) {
            throw ValidationException::withMessages(['origin' => 'Origin must be district or school.']);
        }

        if ($origin === 'district' && ! $actor->is_district_manager) {
            throw ValidationException::withMessages(['origin' => 'Only District Managers may create district-origin tasks.']);
        }

        $schoolId = isset($data['created_at_school_id']) ? (int) $data['created_at_school_id'] : null;
        if ($origin === 'school') {
            if (! $schoolId) {
                throw ValidationException::withMessages(['created_at_school_id' => 'School is required for school-origin tasks.']);
            }
            if (! $this->auth->canCreateSchoolTasks($actor, $schoolId)) {
                throw ValidationException::withMessages(['created_at_school_id' => 'You may not create tasks for this school.']);
            }
        } else {
            $schoolId = null;
        }

        $completionMode = (string) ($data['completion_mode'] ?? '');
        if (! in_array($completionMode, ['school', 'individual'], true)) {
            throw ValidationException::withMessages(['completion_mode' => 'Completion mode must be school or individual.']);
        }

        $targetMode = (string) ($data['school_target_mode'] ?? '');
        if (! in_array($targetMode, ['all_schools', 'selected_schools'], true)) {
            throw ValidationException::withMessages(['school_target_mode' => 'Invalid school targeting mode.']);
        }

        if ($origin === 'school') {
            // School-origin tasks target the creator's school only.
            $targetMode = 'selected_schools';
            $schoolIds = [$schoolId];
        } else {
            $schoolIds = array_values(array_unique(array_map('intval', $data['school_ids'] ?? [])));
            if ($targetMode === 'selected_schools' && $schoolIds === []) {
                throw ValidationException::withMessages(['school_ids' => 'Select at least one school.']);
            }
            if ($targetMode === 'all_schools') {
                $schoolIds = [];
            }
        }

        $anchor = Carbon::parse($data['anchor_due_date'] ?? null, 'America/New_York')->startOfDay();
        $today = now('America/New_York')->startOfDay();

        // On create (and when anchor changes) due date must be in the future.
        $anchorChanged = $existing === null
            || $existing->anchor_due_date->toDateString() !== $anchor->toDateString();
        if ($anchorChanged && $anchor->lte($today)) {
            throw ValidationException::withMessages(['anchor_due_date' => 'Due date must be in the future.']);
        }

        $recurrence = (string) ($data['recurrence'] ?? 'none');
        if (! in_array($recurrence, ['none', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['recurrence' => 'Recurrence must be none, monthly, or yearly.']);
        }

        $recurrenceEnd = null;
        if (! empty($data['recurrence_end_date'])) {
            $recurrenceEnd = Carbon::parse($data['recurrence_end_date'], 'America/New_York')->startOfDay();
        }

        $horizon = (int) ($data['horizon_months'] ?? 3);
        if ($horizon < 1 || $horizon > 60) {
            throw ValidationException::withMessages(['horizon_months' => 'Horizon must be between 1 and 60 months.']);
        }

        $targetRoleId = (int) ($data['target_role_id'] ?? 0);
        if ($targetRoleId < 1) {
            throw ValidationException::withMessages(['target_role_id' => 'Target role is required.']);
        }

        $rawDescription = $data['description'] ?? null;
        $description = is_string($rawDescription) ? $this->safeHtml->sanitize($rawDescription) : '';
        $description = $description === '' ? null : $description;

        $weblinks = TaskWeblinks::normalizeInput($data);
        foreach ([1, 2] as $n) {
            $urlKey = "weblink{$n}_url";
            if (! HttpsUrl::isValid($weblinks[$urlKey])) {
                throw ValidationException::withMessages([
                    $urlKey => HttpsUrl::validationMessage(),
                ]);
            }
        }

        return [
            'title' => $title,
            'description' => $description,
            'weblink1_name' => $weblinks['weblink1_name'],
            'weblink1_url' => $weblinks['weblink1_url'],
            'weblink2_name' => $weblinks['weblink2_name'],
            'weblink2_url' => $weblinks['weblink2_url'],
            'origin' => $origin,
            'created_at_school_id' => $schoolId,
            'target_role_id' => $targetRoleId,
            'completion_mode' => $completionMode,
            'school_target_mode' => $targetMode,
            'school_ids' => $schoolIds,
            'anchor_due_date' => $anchor->toDateString(),
            'recurrence' => $recurrence,
            'recurrence_end_date' => $recurrenceEnd?->toDateString(),
            'horizon_months' => $horizon,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
