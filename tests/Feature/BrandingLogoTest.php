<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\Role;
use App\Models\TaskInstance;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class BrandingLogoTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_uploaded_logo_is_served_without_public_storage_symlink(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtAdmin()->create();
        $file = UploadedFile::fake()->image('district-logo.png', 120, 40);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'logo_upload' => $file,
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $stored = Setting::getValue('logo_path');
        $this->assertNotNull($stored);
        $this->assertStringStartsWith('storage/branding/', $stored);

        $relative = substr($stored, strlen('storage/'));
        Storage::disk('public')->assertExists($relative);

        $logoUrl = app(Branding::class)->logoUrl();
        $this->assertStringContainsString('/storage/'.$relative, $logoUrl);

        $this->get('/storage/'.$relative)
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee($logoUrl, false);

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee($logoUrl, false);
    }

    public function test_digest_email_includes_uploaded_logo_url(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/digest-logo.png', 'fake-png-bytes');
        Setting::setValue('logo_path', 'storage/branding/digest-logo.png');

        $user = User::factory()->create(['display_name' => 'Pat Principal']);
        $role = Role::factory()->create(['name' => 'Principal']);
        $task = new TaskInstance([
            'title_snapshot' => 'Sample',
            'due_date' => now()->addDay(),
        ]);
        $task->id = 42;
        $task->setRelation('targetRole', $role);

        $html = (new ReminderDigestMail($user, 'North High', [$task], '2026-03-10', false))->render();

        $this->assertStringContainsString(app(Branding::class)->logoUrl(), $html);
        $this->assertStringContainsString('/storage/branding/digest-logo.png', $html);
    }

    public function test_missing_branding_logo_returns_404(): void
    {
        Storage::fake('public');

        $this->get('/storage/branding/missing-logo.png')->assertNotFound();
    }

    public function test_storage_route_does_not_serve_non_branding_or_traversal_paths(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('secret.txt', 'not-a-logo');
        Storage::disk('public')->put('branding/ok.png', UploadedFile::fake()->image('ok.png')->getContent());

        $this->get('/storage/secret.txt')->assertNotFound();
        $this->get('/storage/branding/../secret.txt')->assertNotFound();
        $this->get('/storage/branding/ok.png')->assertOk();
    }

    public function test_non_image_file_under_branding_returns_404(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/notes.txt', 'not an image');

        $this->get('/storage/branding/notes.txt')->assertNotFound();
    }
}
