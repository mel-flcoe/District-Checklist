<?php

namespace App\Services\Tasks;

use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Fixed-calendar materialization of dc_task_instance from active definitions.
 */
class TaskMaterializer
{
    /**
     * Materialize all active definitions. Returns total instances created.
     */
    public function materializeAll(?CarbonInterface $asOf = null): int
    {
        $created = 0;

        TaskDefinition::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->each(function (TaskDefinition $definition) use (&$created, $asOf): void {
                $created += $this->materializeDefinition($definition, $asOf);
            });

        return $created;
    }

    /**
     * Upsert missing instances for one definition within its horizon.
     */
    public function materializeDefinition(TaskDefinition $definition, ?CarbonInterface $asOf = null): int
    {
        if (! $definition->is_active) {
            return 0;
        }

        $schools = $this->resolveTargetSchools($definition);
        if ($schools->isEmpty()) {
            return 0;
        }

        $periods = $this->candidatePeriods($definition, $asOf);
        if ($periods === []) {
            return 0;
        }

        $created = 0;

        foreach ($schools as $school) {
            foreach ($periods as $period) {
                $instance = TaskInstance::query()->firstOrCreate(
                    [
                        'task_definition_id' => $definition->id,
                        'school_id' => $school->id,
                        'period_key' => $period['period_key'],
                    ],
                    [
                        'due_date' => $period['due_date'],
                        'origin' => $definition->origin,
                        'completion_mode' => $definition->completion_mode,
                        'target_role_id' => $definition->target_role_id,
                        'title_snapshot' => $definition->title,
                        'instance_status' => 'open',
                        'completed_on' => null,
                    ]
                );

                if ($instance->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * @return Collection<int, School>
     */
    public function resolveTargetSchools(TaskDefinition $definition): Collection
    {
        if ($definition->school_target_mode === 'all_schools') {
            return School::query()->active()->orderBy('id')->get();
        }

        return $definition->schools()
            ->where('dc_school.is_active', true)
            ->orderBy('dc_school.id')
            ->get();
    }

    /**
     * @return list<array{period_key: string, due_date: Carbon}>
     */
    public function candidatePeriods(TaskDefinition $definition, ?CarbonInterface $asOf = null): array
    {
        $asOf = ($asOf ?? now('America/New_York'))->copy()->startOfDay();
        $anchor = $definition->anchor_due_date->copy()->startOfDay();
        $horizonEnd = $asOf->copy()->addMonthsNoOverflow((int) $definition->horizon_months)->endOfDay();

        if ($definition->recurrence_end_date) {
            $endCap = $definition->recurrence_end_date->copy()->endOfDay();
            if ($endCap->lt($horizonEnd)) {
                $horizonEnd = $endCap;
            }
        }

        return match ($definition->recurrence) {
            'none' => $this->oncePeriods($anchor, $horizonEnd),
            'monthly' => $this->monthlyPeriods($anchor, $horizonEnd),
            'yearly' => $this->yearlyPeriods($anchor, $horizonEnd),
            default => [],
        };
    }

    /**
     * @return list<array{period_key: string, due_date: Carbon}>
     */
    private function oncePeriods(Carbon $anchor, Carbon $horizonEnd): array
    {
        if ($anchor->gt($horizonEnd)) {
            return [];
        }

        return [[
            'period_key' => 'ONCE',
            'due_date' => $anchor->copy(),
        ]];
    }

    /**
     * Same day-of-month as anchor; clamp to last day when month is shorter.
     *
     * @return list<array{period_key: string, due_date: Carbon}>
     */
    private function monthlyPeriods(Carbon $anchor, Carbon $horizonEnd): array
    {
        $periods = [];
        $day = (int) $anchor->day;
        $cursor = $anchor->copy()->startOfMonth();

        while ($cursor->lte($horizonEnd)) {
            $due = $this->dateInMonth($cursor->year, $cursor->month, $day);
            if ($due->gte($anchor) && $due->lte($horizonEnd)) {
                $periods[] = [
                    'period_key' => $due->format('Y-m'),
                    'due_date' => $due,
                ];
            }
            $cursor->addMonthNoOverflow();
        }

        return $periods;
    }

    /**
     * Same month/day as anchor; Feb 29 → Feb 28 in non-leap years.
     *
     * @return list<array{period_key: string, due_date: Carbon}>
     */
    private function yearlyPeriods(Carbon $anchor, Carbon $horizonEnd): array
    {
        $periods = [];
        $month = (int) $anchor->month;
        $day = (int) $anchor->day;

        for ($year = (int) $anchor->year; $year <= (int) $horizonEnd->year; $year++) {
            $due = $this->dateInMonth($year, $month, $day);
            if ($due->gte($anchor) && $due->lte($horizonEnd)) {
                $periods[] = [
                    'period_key' => (string) $year,
                    'due_date' => $due,
                ];
            }
        }

        return $periods;
    }

    private function dateInMonth(int $year, int $month, int $day): Carbon
    {
        $lastDay = (int) Carbon::create($year, $month, 1, 0, 0, 0, 'America/New_York')->endOfMonth()->day;
        $clamped = min($day, $lastDay);

        return Carbon::create($year, $month, $clamped, 0, 0, 0, 'America/New_York')->startOfDay();
    }
}
