<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingFaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_favicon_served_like_the_logo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtAdmin()->create();
        $file = UploadedFile::fake()->image('district-favicon.png', 32, 32);

        $this->actingAs($admin)
            ->put(route('admin.branding.update'), [
                'favicon_upload' => $file,
            ])
            ->assertRedirect(route('admin.branding.edit'));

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
            ->get(route('admin.branding.edit'))
            ->assertOk()
            ->assertSee('Upload favicon')
            ->assertSee($faviconUrl, false);
    }

    public function test_favicon_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtAdmin()->create();
        $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $this->actingAs($admin)
            ->from(route('admin.branding.edit'))
            ->put(route('admin.branding.update'), [
                'favicon_upload' => $file,
            ])
            ->assertRedirect(route('admin.branding.edit'))
            ->assertSessionHasErrors('favicon_upload');

        $this->assertNull(Setting::getValue('favicon_path'));
    }

    public function test_district_view_cannot_upload_favicon(): void
    {
        Storage::fake('public');
        $viewer = User::factory()->districtView()->create();
        $file = UploadedFile::fake()->image('blocked.png', 16, 16);

        $this->actingAs($viewer)
            ->put(route('admin.branding.update'), [
                'favicon_upload' => $file,
            ])
            ->assertForbidden();

        $this->assertNull(Setting::getValue('favicon_path'));
    }
}
