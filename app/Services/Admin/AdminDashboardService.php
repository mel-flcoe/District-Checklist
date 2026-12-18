<?php

namespace App\Services\Admin;

use App\Models\School;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Tasks\TaskDisplayStatus;
use App\Support\DateDisplay;
use App\Support\TaskDescriptionTeaser;
use App\Support\TaskWeblinks;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * District Admin dashboard aggregates: school tiles and schools × tasks grid.
 */
class AdminDashboardService
{
    /**
     * One tile per (active) school with due-soon / past-due counts.
     * Tile is red when any past-due open instance exists; otherwise green.
     *
     * @return Collection<int, array{
     *     school: School,
     *     due_soon_count: int,
     *     past_due_count: int,
     *     tile_color: 'red'|'green'
     * }>
     */
    public function schoolTiles(?CarbonInterface $today = null, ?User $user = null, bool $managedOnly = false): Collection
    {
        $today = ($today ?? now('America/New_York'))->copy()->startOfDay();
        $dueSoonEnd = $today->copy()->addDays(TaskDisplayStatus::DUE_SOON_DAYS);

        $schools = School::query()
            ->active()
            ->whenManagedOnly($managedOnly, $user)
            ->orderedByName()
            ->get();

        $open = TaskInstance::query()
            ->where('instance_status', 'open')
            ->whereIn('school_id', $schools->pluck('id'))
            ->get()
            ->groupBy('school_id');

        return $schools->map(function (School $school) use ($open, $today, $dueSoonEnd) {
            $instances = $open->get($school->id, collect());

            $pastDue = 0;
            $dueSoon = 0;

            foreach ($instances as $instance) {
                $due = $instance->due_date->copy()->startOfDay();
                if ($due->lt($today)) {
                    $pastDue++;
                } elseif ($due->lte($dueSoonEnd)) {
                    $dueSoon++;
                }
            }

            return [
                'school' => $school,
                'due_soon_count' => $dueSoon,
                'past_due_count' => $pastDue,
                'tile_color' => $pastDue > 0 ? 'red' : 'green',
            ];
        })->values();
    }

    /**
     * Schools × open/completed instances with derived display status.
     *
     * @return array{
     *     schools: Collection<int, School>,
     *     task_titles: list<string>,
     *     cells: array<string, array<int, array{status: string, due_date: string, instance_id: int}>>
     * }
     */
    public function statusGrid(?CarbonInterface $today = null, ?User $user = null, bool $managedOnly = false): array
    {
        $today = $today ?? now('America/New_York');

        $schools = School::query()
            ->active()
            ->whenManagedOnly($managedOnly, $user)
            ->orderedByName()
            ->get();

        $instances = TaskInstance::query()
            ->with('school')
            ->whereIn('school_id', $schools->pluck('id'))
            ->whereIn('instance_status', ['open', 'completed'])
            ->orderBy('title_snapshot')
            ->orderBy('due_date')
            ->get();

        $titles = $instances
            ->pluck('title_snapshot')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $cells = [];
        foreach ($instances as $instance) {
            $key = $instance->title_snapshot;
            $schoolId = (int) $instance->school_id;
            $status = TaskDisplayStatus::for($instance, $today);

            // Prefer past_due over other statuses when multiple periods share a title.
            if (isset($cells[$key][$schoolId])) {
                $existing = $cells[$key][$schoolId]['status'];
                $rank = [
                    TaskDisplayStatus::PAST_DUE => 4,
                    TaskDisplayStatus::DUE_SOON => 3,
                    TaskDisplayStatus::PENDING => 2,
                    TaskDisplayStatus::COMPLETED => 1,
                    TaskDisplayStatus::CANCELLED => 0,
                ];
                if (($rank[$status] ?? 0) <= ($rank[$existing] ?? 0)) {
                    continue;
                }
            }

            $cells[$key][$schoolId] = [
                'status' => $status,
                'due_date' => DateDisplay::format($instance->due_date) !== '—'
                    ? DateDisplay::format($instance->due_date)
                    : '',
                'instance_id' => (int) $instance->id,
            ];
        }

        return [
            'schools' => $schools,
            'task_titles' => $titles,
            'cells' => $cells,
        ];
    }

    /**
     * Open pending, due soon, and past due tasks for one school (due date ascending).
     *
     * @return Collection<int, array{
     *     title: string,
     *     due_date: string,
     *     due_date_is_past_due: bool,
     *     display_status: string,
     *     origin: string,
     *     completion_mode: string,
     *     description_teaser: string,
     *     weblinks: list<array{name: string, url: string}>
     * }>
     */
    public function schoolOpenTasks(School $school, ?CarbonInterface $today = null): Collection
    {
        $today = $today ?? now('America/New_York');

        return TaskInstance::query()
            ->with('definition')
            ->where('school_id', $school->id)
            ->where('instance_status', 'open')
            ->orderBy('due_date')
            ->orderBy('title_snapshot')
            ->get()
            ->map(function (TaskInstance $instance) use ($today) {
                $status = TaskDisplayStatus::for($instance, $today);

                return [
                    'title' => $instance->title_snapshot,
                    'due_date' => DateDisplay::format($instance->due_date) !== '—'
                    ? DateDisplay::format($instance->due_date)
                    : '',
                    'due_date_is_past_due' => $status === TaskDisplayStatus::PAST_DUE,
                    'display_status' => $status,
                    'origin' => $instance->origin,
                    'completion_mode' => $instance->completion_mode,
                    'description_teaser' => TaskDescriptionTeaser::fromHtml($instance->definition?->description),
                    'weblinks' => TaskWeblinks::forDisplay($instance->definition),
                ];
            })
            ->filter(fn (array $row) => in_array($row['display_status'], [
                TaskDisplayStatus::PENDING,
                TaskDisplayStatus::DUE_SOON,
                TaskDisplayStatus::PAST_DUE,
            ], true))
            ->values();
    }
}
