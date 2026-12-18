<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_form_allows_an_empty_manager_choice(): void
    {
        $admin = User::factory()->districtManager()->create([
            'display_name' => 'District Manager',
        ]);
        User::factory()->create(['display_name' => 'Campus Staff']);

        $this->actingAs($admin)
            ->get(route('admin.schools.create'))
            ->assertOk()
            ->assertSee('Manager')
            ->assertSee('No manager')
            ->assertSee('District Manager')
            ->assertDontSee('Campus Staff');
    }

    public function test_school_can_be_created_without_a_manager(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->post(route('admin.schools.store'), [
                'name' => 'Harbor High',
                'code' => 'HH',
                'is_active' => '1',
                'manager_user_id' => '',
            ])
            ->assertRedirect(route('admin.schools.index'));

        $this->assertDatabaseHas('dc_school', [
            'name' => 'Harbor High',
            'code' => 'HH',
            'manager_user_id' => null,
        ]);

        $school = School::query()->where('code', 'HH')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Harbor High')
            ->assertSee('Manager');
    }

    public function test_school_manager_must_be_district_admin_or_district_view(): void
    {
        $admin = User::factory()->districtManager()->create();
        $viewer = User::factory()->districtView()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('admin.schools.create'))
            ->post(route('admin.schools.store'), [
                'name' => 'Staff Managed',
                'is_active' => '1',
                'manager_user_id' => $staff->id,
            ])
            ->assertRedirect(route('admin.schools.create'))
            ->assertSessionHasErrors([
                'manager_user_id' => 'The manager must be a District Manager or District View user.',
            ]);

        $this->assertDatabaseMissing('dc_school', ['name' => 'Staff Managed']);

        $this->actingAs($admin)
            ->post(route('admin.schools.store'), [
                'name' => 'Viewer Managed',
                'is_active' => '1',
                'manager_user_id' => $viewer->id,
            ])
            ->assertRedirect(route('admin.schools.index'));

        $this->assertDatabaseHas('dc_school', [
            'name' => 'Viewer Managed',
            'manager_user_id' => $viewer->id,
        ]);
    }

    public function test_existing_school_without_a_manager_stays_usable(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create([
            'name' => 'Open Campus',
            'manager_user_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Open Campus');

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Open Campus');

        $this->actingAs($admin)
            ->get(route('school.status', ['school_id' => $school->id]))
            ->assertOk();
    }

    public function test_school_manager_can_be_cleared(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create([
            'name' => 'Harbor High',
            'manager_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.schools.update', $school), [
                'name' => 'Harbor High',
                'is_active' => '1',
                'manager_user_id' => '',
            ])
            ->assertRedirect(route('admin.schools.index'));

        $this->assertNull($school->fresh()->manager_user_id);
    }
}
