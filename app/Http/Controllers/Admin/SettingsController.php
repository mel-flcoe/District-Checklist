<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Branding;
use App\Services\DigestSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Branding $branding, DigestSettings $digest): View
    {
        return view('admin.settings.edit', [
            'branding' => $branding,
            'digest' => $digest,
            'logoPath' => $branding->logoPath(),
            'logoUrl' => $branding->logoUrl(),
            'faviconPath' => $branding->faviconPath(),
            'faviconUrl' => $branding->faviconUrl(),
            'organizationName' => $digest->organizationName(),
            'introHtml' => $digest->introHtml(),
            'sendTime' => $digest->sendTime(),
            'timezone' => $digest->timezone(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request, Branding $branding, DigestSettings $digest): RedirectResponse
    {
        $validated = $request->validate([
            'organization_name' => ['required', 'string', 'max:200'],
            'digest_intro_html' => ['nullable', 'string', 'max:20000'],
            'digest_send_time' => ['required', 'date_format:H:i'],
            'digest_timezone' => ['required', 'timezone:all'],
            'logo_path' => ['nullable', 'string', 'max:500'],
            'logo_upload' => ['nullable', 'file', 'image', 'max:2048'],
            'favicon_path' => ['nullable', 'string', 'max:500'],
            'favicon_upload' => [
                'nullable',
                'file',
                'max:1024',
                'mimetypes:image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon,image/vnd.microsoft.icon',
            ],
        ]);

        $digest->persistOrganizationName($validated['organization_name']);
        $digest->persistIntroHtml($validated['digest_intro_html'] ?? '');
        $digest->persistSchedule($validated['digest_send_time'], $validated['digest_timezone']);

        if ($request->hasFile('logo_upload')) {
            $stored = $request->file('logo_upload')->store('branding', 'public');
            \App\Models\Setting::setValue('logo_path', 'storage/'.$stored);
        } elseif (array_key_exists('logo_path', $validated) && filled($validated['logo_path'])) {
            \App\Models\Setting::setValue('logo_path', $branding->normalizeStoredPath($validated['logo_path']));
        }

        if ($request->hasFile('favicon_upload')) {
            $stored = $request->file('favicon_upload')->store('branding', 'public');
            \App\Models\Setting::setValue('favicon_path', 'storage/'.$stored);
        } elseif (array_key_exists('favicon_path', $validated) && filled($validated['favicon_path'])) {
            \App\Models\Setting::setValue('favicon_path', $branding->normalizeStoredPath($validated['favicon_path']));
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('status', 'Settings saved. Logo URL: '.$branding->logoUrl());
    }

    public function digestPreview(DigestSettings $digest, Branding $branding): Response
    {
        $sampleUser = new User([
            'first_name' => 'Alex',
            'display_name' => 'Alex Sample',
            'email' => 'alex@example.org',
        ]);

        $sampleRole = new Role(['name' => 'Principal']);

        $tasks = [
            tap(new TaskInstance([
                'title_snapshot' => 'Review safety checklist',
                'due_date' => now()->addDays(3),
            ]), function (TaskInstance $t) use ($sampleRole): void {
                $t->id = 1001;
                $t->setRelation('targetRole', $sampleRole);
            }),
            tap(new TaskInstance([
                'title_snapshot' => 'Submit attendance report',
                'due_date' => now()->subDay(),
            ]), function (TaskInstance $t) use ($sampleRole): void {
                $t->id = 1002;
                $t->setRelation('targetRole', $sampleRole);
            }),
        ];

        $html = (new \App\Mail\ReminderDigestMail(
            recipient: $sampleUser,
            schoolName: $digest->organizationName(),
            tasks: $tasks,
            digestDate: now($digest->timezone())->toDateString(),
            hasPastDue: true,
        ))->render();

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}