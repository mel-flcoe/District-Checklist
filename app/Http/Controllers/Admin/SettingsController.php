<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\School;
use App\Models\Setting;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\ArticleSettings;
use App\Services\Branding;
use App\Services\DigestSettings;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Branding $branding, DigestSettings $digest, ArticleSettings $articleSettings): View
    {
        return view('admin.settings.edit', [
            'branding' => $branding,
            'digest' => $digest,
            'logoPath' => $branding->logoPath(),
            'logoUrl' => $branding->logoUrl(),
            'faviconPath' => $branding->faviconPath(),
            'faviconUrl' => $branding->faviconUrl(),
            'applicationName' => $branding->applicationName(),
            'schoolDistrictTerm' => $branding->schoolDistrictTerm(),
            'organizationName' => $digest->organizationName(),
            'introHtml' => $digest->introHtml(),
            'sendTime' => $digest->sendTime(),
            'materializeTime' => $digest->materializeTime(),
            'timezone' => $digest->timezone(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'articleDefaultThumbnailPath' => $articleSettings->defaultThumbnailPath(),
            'articleDefaultThumbnailUrl' => $articleSettings->defaultThumbnailUrl(),
        ]);
    }

    public function update(
        Request $request,
        Branding $branding,
        DigestSettings $digest,
        ArticleSettings $articleSettings,
    ): RedirectResponse {
        $validated = $request->validate([
            'application_name' => ['required', 'string', 'max:200'],
            'school_district_term' => ['required', 'string', 'max:100'],
            'organization_name' => ['required', 'string', 'max:200'],
            'digest_intro_html' => ['nullable', 'string', 'max:20000'],
            'digest_send_time' => ['required', 'date_format:H:i'],
            'materialize_time' => ['required', 'date_format:H:i'],
            'digest_timezone' => ['required', 'timezone:all'],
            'logo_upload' => ['nullable', 'file', 'image', 'max:2048'],
            'favicon_upload' => [
                'nullable',
                'file',
                'max:1024',
                'mimetypes:image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon,image/vnd.microsoft.icon',
            ],
            'article_default_thumbnail_upload' => ['nullable', 'file', 'image', 'max:5120'],
            'clear_article_default_thumbnail' => ['sometimes', 'boolean'],
        ]);

        $branding->persistApplicationName($validated['application_name']);
        $branding->persistSchoolDistrictTerm($validated['school_district_term']);
        $digest->persistOrganizationName($validated['organization_name']);
        $digest->persistIntroHtml($validated['digest_intro_html'] ?? '');
        $digest->persistSchedule($validated['digest_send_time'], $validated['digest_timezone']);
        $digest->persistMaterializeTime($validated['materialize_time']);

        if ($request->hasFile('logo_upload')) {
            $stored = $request->file('logo_upload')->store('branding', 'public');
            Setting::setValue('logo_path', 'storage/'.$stored);
        }

        if ($request->hasFile('favicon_upload')) {
            $stored = $request->file('favicon_upload')->store('branding', 'public');
            Setting::setValue('favicon_path', 'storage/'.$stored);
        }

        if ($request->boolean('clear_article_default_thumbnail')) {
            $articleSettings->persistDefaultThumbnailPath(null);
        }

        if ($request->hasFile('article_default_thumbnail_upload')) {
            $stored = $request->file('article_default_thumbnail_upload')->store('articles/thumbnails', 'public');
            $articleSettings->persistDefaultThumbnailPath('storage/'.$stored);
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('status', 'Settings saved. Logo URL: '.$branding->logoUrl());
    }

    /**
     * Query `scenario`: `upcoming`, `past-due`, `school-status`, or `combined`.
     */
    public function digestPreview(Request $request, DigestSettings $digest): Response
    {
        $scenario = $request->query('scenario', 'past-due');
        if (! in_array($scenario, ['upcoming', 'past-due', 'school-status', 'combined'], true)) {
            $scenario = 'past-due';
        }

        $digestDate = '2026-12-17';
        $sampleUser = new User([
            'first_name' => 'Alex',
            'display_name' => 'Alex Sample',
            'email' => 'alex@example.org',
        ]);

        $sampleRole = new Role(['name' => 'Principal']);
        $otherRole = new Role(['name' => 'Counselor']);

        [$ownTasks, $schoolStatusTasks] = match ($scenario) {
            'upcoming' => [
                [
                    $this->previewTask(1001, 'Review safety checklist', '2026-12-18', $sampleRole),
                    $this->previewTask(1002, 'Plan professional development', '2026-12-20', $sampleRole),
                ],
                [],
            ],
            'school-status' => [
                [],
                [
                    $this->previewTask(2001, 'Counselor caseload review', '2026-12-19', $otherRole),
                ],
            ],
            'combined' => [
                [
                    $this->previewTask(1001, 'Submit attendance report', '2026-12-16', $sampleRole),
                    $this->previewTask(1002, 'Review safety checklist', '2026-12-20', $sampleRole),
                ],
                [
                    $this->previewTask(2001, 'Counselor caseload review', '2026-12-19', $otherRole),
                ],
            ],
            default => [
                [
                    $this->previewTask(1001, 'Submit attendance report', '2026-12-16', $sampleRole),
                    $this->previewTask(1002, 'Review safety checklist', '2026-12-20', $sampleRole),
                ],
                [],
            ],
        };

        $hasPastDue = ReminderDigestMail::tasksIncludePastDue(
            array_merge($ownTasks, $schoolStatusTasks),
            $digestDate,
        );

        $html = (new ReminderDigestMail(
            recipient: $sampleUser,
            ownTasks: $ownTasks,
            schoolStatusTasks: $schoolStatusTasks,
            digestDate: $digestDate,
            hasPastDue: $hasPastDue,
        ))->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function previewTask(
        int $id,
        string $title,
        string $dueDate,
        Role $role,
        string $schoolCode = 'NH',
        string $schoolName = 'North High',
    ): TaskInstance {
        $school = new School([
            'code' => $schoolCode,
            'name' => $schoolName,
        ]);
        $school->id = 1;

        return tap(new TaskInstance([
            'title_snapshot' => $title,
            'due_date' => Carbon::parse($dueDate),
            'school_id' => $school->id,
        ]), function (TaskInstance $task) use ($id, $role, $school): void {
            $task->id = $id;
            $task->setRelation('targetRole', $role);
            $task->setRelation('school', $school);
        });
    }
}
