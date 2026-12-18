<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class BrandingDashboardRolesTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_add_district_task_page_has_no_import_ui(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.tasks.create'))
            ->assertOk()
            ->assertSee('Add district task')
            ->assertDontSee('Import district tasks from CSV')
            ->assertDontSee('Import district tasks')
            ->assertDontSee('Open Import/Export');
    }

    public function test_dashboard_layout_persists_tiles_and_rows(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-layout="tiles"', false)
            ->assertSee('>Tiles</a>', false)
            ->assertSee('>Rows</a>', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['layout' => 'rows']))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-layout="rows"', false)
            ->assertSee('layout-rows', false);
    }

    public function test_settings_application_name_and_school_district_term(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'application_name' => 'Checklist Pro',
                'school_district_term' => 'County schools',
                'organization_name' => 'Org Digest Name',
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $branding = app(Branding::class);
        $this->assertSame('Checklist Pro', $branding->applicationName());
        $this->assertSame('County schools', $branding->schoolDistrictTerm());
        $this->assertSame('Org Digest Name', $branding->organizationName());

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('County schools task checklist')
            ->assertSee('Checklist Pro', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<title>Admin dashboard — Checklist Pro</title>', false)
            ->assertSee('>Checklist Pro</span>', false);
    }

    public function test_existing_district_admins_migrate_to_managers(): void
    {
        $this->assertTrue(
            Schema::hasColumn('dc_user', 'is_district_manager')
        );
        $this->assertTrue(
            Schema::hasColumn('dc_user', 'is_district_admin')
        );

        $manager = User::factory()->districtManager()->create();
        $this->assertTrue($manager->is_district_manager);
        $this->assertFalse($manager->is_district_admin);
    }

    public function test_district_admin_control_visible_only_to_district_admins(): void
    {
        $managerOnly = User::factory()->districtManager()->create();
        $elevated = User::factory()->districtManager()->districtAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($managerOnly)
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertSee('District Manager (app-managed)')
            ->assertDontSee('District Admin (elevated, app-managed)');

        $this->actingAs($elevated)
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertSee('District Admin (elevated, app-managed)');
    }

    public function test_manager_and_admin_can_both_be_true_but_not_with_view(): void
    {
        $elevated = User::factory()->districtManager()->districtAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($elevated)
            ->put(route('admin.users.update', $target), [
                'is_district_manager' => '1',
                'is_district_admin' => '1',
                'is_district_view' => '0',
                'is_disabled' => '0',
            ])
            ->assertRedirect(route('admin.users.show', $target));

        $target->refresh();
        $this->assertTrue($target->is_district_manager);
        $this->assertTrue($target->is_district_admin);
        $this->assertFalse($target->is_district_view);

        $this->actingAs($elevated)
            ->from(route('admin.users.show', $target))
            ->put(route('admin.users.update', $target), [
                'is_district_manager' => '1',
                'is_district_admin' => '1',
                'is_district_view' => '1',
                'is_disabled' => '0',
            ])
            ->assertRedirect(route('admin.users.show', $target))
            ->assertSessionHasErrors('is_district_view');
    }

    public function test_manager_without_admin_cannot_assign_district_admin(): void
    {
        $managerOnly = User::factory()->districtManager()->create();
        $target = User::factory()->create(['is_district_admin' => false]);

        $this->actingAs($managerOnly)
            ->put(route('admin.users.update', $target), [
                'is_district_manager' => '0',
                'is_district_admin' => '1',
                'is_district_view' => '0',
                'is_disabled' => '0',
            ])
            ->assertRedirect(route('admin.users.show', $target));

        $this->assertFalse($target->fresh()->is_district_admin);
    }

    public function test_user_csv_rejects_is_district_admin_column(): void
    {
        $admin = User::factory()->districtManager()->create();

        $file = UploadedFile::fake()->createWithContent(
            'users.csv',
            "first_name,last_name,email,is_district_admin\nPat,Lee,pat.lee@example.com,1\n"
        );

        $this->actingAs($admin)
            ->from(route('admin.import.index'))
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $file,
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHasErrors('csv_file');
    }

    public function test_grant_district_admin_command(): void
    {
        $user = User::factory()->create([
            'email' => 'mel@example.com',
            'is_district_manager' => false,
            'is_district_admin' => false,
        ]);

        $this->artisan('dc:grant-district-admin', [
            'email' => 'mel@example.com',
            '--also-manager' => true,
        ])->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->is_district_admin);
        $this->assertTrue($user->is_district_manager);
    }
}
