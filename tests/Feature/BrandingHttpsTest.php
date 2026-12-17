<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class BrandingHttpsTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://district-checklist.test',
            'filesystems.disks.public.url' => 'http://district-checklist.test/storage',
        ]);
    }

    public function test_stored_http_logo_url_is_served_as_https(): void
    {
        Setting::setValue('logo_path', 'http://cdn.example.org/logos/district.png');

        $branding = app(Branding::class);

        $this->assertSame('https://cdn.example.org/logos/district.png', $branding->logoPath());
        $this->assertSame('https://cdn.example.org/logos/district.png', $branding->logoUrl());
        $this->assertSame('https://cdn.example.org/logos/district.png', Setting::getValue('logo_path'));
    }

    public function test_admin_branding_page_shows_https_paths_and_urls(): void
    {
        Setting::setValue('logo_path', 'http://cdn.example.org/district-logo.png');
        Setting::setValue('favicon_path', 'http://cdn.example.org/favicon.ico');

        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('https://cdn.example.org/district-logo.png', false)
            ->assertSee('https://cdn.example.org/favicon.ico', false)
            ->assertDontSee('http://cdn.example.org/', false);
    }

    public function test_generated_storage_logo_url_uses_https_when_app_url_is_http(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/logo.png', 'bytes');
        Setting::setValue('logo_path', 'storage/branding/logo.png');

        $logoUrl = app(Branding::class)->logoUrl();

        $this->assertStringStartsWith('https://', $logoUrl);
        $this->assertStringContainsString('/storage/branding/logo.png', $logoUrl);
        $this->assertStringNotContainsString('http://', $logoUrl);
    }

    public function test_saving_http_logo_path_persists_https(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'logo_path' => 'http://assets.example.net/logo.svg',
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame(
            'https://assets.example.net/logo.svg',
            Setting::getValue('logo_path'),
        );
    }

    public function test_digest_email_logo_src_uses_https(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/digest-logo.png', 'fake-png-bytes');
        Setting::setValue('logo_path', 'storage/branding/digest-logo.png');

        $user = User::factory()->create();
        $role = Role::factory()->create();
        $task = new TaskInstance(['title_snapshot' => 'T', 'due_date' => now()]);
        $task->id = 1;
        $task->setRelation('targetRole', $role);
        $html = (new ReminderDigestMail($user, 'School', [$task], '2026-03-10', false))->render();

        $logoUrl = app(Branding::class)->logoUrl();
        $this->assertStringStartsWith('https://', $logoUrl);
        $this->assertStringContainsString($logoUrl, $html);
    }
}
