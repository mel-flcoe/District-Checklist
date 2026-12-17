<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\TaskInstance;
use App\Services\Branding;
use App\Services\Tasks\TaskQueryService;
use App\Services\Tasks\UserAuthorization;
use App\Support\ManagedSchoolFilter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SchoolStatusController extends Controller
{
    public function __invoke(
        Request $request,
        Branding $branding,
        TaskQueryService $tasks,
        UserAuthorization $auth,
    ): View {
        $user = $request->user();
        $caps = $auth->capabilities($user);

        if (! $caps['can_view_school_status'] && ! $user->seesAllSchools()) {
            throw new HttpException(403, 'Your role cannot view school status.');
        }

        $schoolId = $request->integer('school_id') ?: null;
        if ($schoolId === 0) {
            $schoolId = null;
        }

        if (! $auth->canViewSchoolStatus($user, $schoolId)) {
            throw new HttpException(403, 'You cannot view status for that school.');
        }

        $managedOnly = ManagedSchoolFilter::fromRequest($request, $user);

        $allowedSchoolIds = $user->seesAllSchools()
            ? School::query()
                ->active()
                ->whenManagedOnly($managedOnly, $user)
                ->orderedByName()
                ->pluck('id')
                ->all()
            : $caps['school_ids_view'];

        $schools = School::query()
            ->whereIn('id', $allowedSchoolIds)
            ->orderedByName()
            ->get();

        if ($managedOnly && $schoolId !== null && ! in_array($schoolId, $allowedSchoolIds, true)) {
            $schoolId = null;
        }

        if ($schoolId === null && $schools->count() === 1) {
            $schoolId = (int) $schools->first()->id;
        }

        $rows = $tasks->schoolStatusTasks($user, $schoolId)
            ->when(
                $managedOnly && $schoolId === null,
                fn ($instances) => $instances->whereIn('school_id', $allowedSchoolIds),
            )
            ->map(fn (TaskInstance $instance) => $tasks->serializeForUser($instance, $user));

        return view('school.status', [
            'branding' => $branding,
            'tasks' => $rows,
            'schools' => $schools,
            'selectedSchoolId' => $schoolId,
            'capabilities' => $caps,
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $user->seesAllSchools() && $user->managesSchools(),
        ]);
    }
}
