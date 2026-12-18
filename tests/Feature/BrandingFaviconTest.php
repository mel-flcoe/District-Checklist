<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class BrandingFaviconTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_admin_can_upload_favicon_served_like_the_logo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtManager()->create();
        $file = UploadedFile::fake()->image('district-favicon.png', 32, 32);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'favicon_upload' => $file,
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $stored = Setting::getValue('favicon_path');
        $this->assertNotNull($stored);
        $this->assertStringStartsWith('storage/branding/', $stored);

        $relative = substr($stored, strlen('storage/'));
        Storage::disk('public')->assertExists($relative);

        $faviconUrl = app(Branding::class)->faviconUrl();
        $this->assertStringContainsString('/storage/'.$relative, $faviconUrl);

        $this->get('/storage/'.$relative)
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee($faviconUrl, false);

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Upload logo image')
            ->assertSee('Upload favicon')
            ->assertDontSee('Or set logo path / URL', false)
            ->assertDontSee('Or set favicon path / URL', false)
            ->assertSee($faviconUrl, false);
    }

    public function test_settings_form_ignores_manual_logo_path_submission(): void
    {
        Setting::setValue('logo_path', 'images/custom-logo.svg');
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'logo_path' => 'images/hacked.svg',
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('images/custom-logo.svg', Setting::getValue('logo_path'));
    }

    public function test_favicon_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtManager()->create();
        $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $this->actingAs($admin)
            ->from(route('admin.settings.edit'))
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'favicon_upload' => $file,
            ]))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHasErrors('favicon_upload');

        $this->assertNull(Setting::getValue('favicon_path'));
    }

    public function test_district_view_cannot_upload_favicon(): void
    {
        Storage::fake('public');
        $viewer = User::factory()->districtView()->create();
        $file = UploadedFile::fake()->image('blocked.png', 16, 16);

        $this->actingAs($viewer)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'favicon_upload' => $file,
            ]))
            ->assertForbidden();

        $this->assertNull(Setting::getValue('favicon_path'));
    }
}
