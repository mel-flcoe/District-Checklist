<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagedSchoolFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_manager_sees_all_schools_until_the_managed_toggle_is_on(): void
    {
        $manager = User::factory()->districtManager()->create([
            'display_name' => 'Casey Manager',
        ]);
        $managed = School::factory()->create([
            'name' => 'Managed High',
            'manager_user_id' => $manager->id,
        ]);
        School::factory()->create([
            'name' => 'Managed Middle',
            'manager_user_id' => $manager->id,
        ]);
        School::factory()->create([
            'name' => 'Other High',
            'manager_user_id' => null,
        ]);

        $this->actingAs($manager)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Managed High')
            ->assertSee('Other High');

        $this->actingAs($manager)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Managed High')
            ->assertSee('Other High');

        $this->actingAs($manager)
            ->get(route('admin.schools.index', ['managed_only' => 1]))
            ->assertOk()
            ->assertSee('Managed High')
            ->assertSee('Managed Middle')
            ->assertDontSee('Other High');

        $this->actingAs($manager)
            ->get(route('admin.dashboard', ['managed_only' => 1]))
            ->assertOk()
            ->assertSee('Managed High')
            ->assertSee('Managed Middle')
            ->assertDontSee('Other High');

        $this->actingAs($manager)
            ->get(route('admin.tasks.create'))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Managed High')
            ->assertSee('Other High')
            ->assertSee('data-school-managed="1"', false)
            ->assertSee('window.dcFilterManagedSchools', false);

        $this->actingAs($manager)
            ->get(route('admin.assignments.create'))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Managed High')
            ->assertSee('Other High')
            ->assertSee('data-school-managed="1"', false);

        $this->actingAs($manager)
            ->get(route('school.status', ['managed_only' => 1]))
            ->assertOk()
            ->assertSee('Managed High')
            ->assertSee('Managed Middle')
            ->assertDontSee('Other High');

        $this->actingAs($manager)
            ->get(route('school.tasks.create'))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Managed High')
            ->assertSee('Other High')
            ->assertSee('data-school-managed="1"', false);

        $this->assertSame($manager->id, $managed->fresh()->manager_user_id);
    }

    public function test_district_user_who_manages_no_school_does_not_see_the_manager_toggle(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High']);

        $this->actingAs($admin)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertDontSee('Only schools I manage');
    }

    public function test_district_view_manager_can_filter_to_managed_schools(): void
    {
        $viewer = User::factory()->districtView()->create();
        School::factory()->create([
            'name' => 'Viewer Campus',
            'manager_user_id' => $viewer->id,
        ]);
        School::factory()->create(['name' => 'Other Campus']);

        $this->actingAs($viewer)
            ->get(route('admin.dashboard', ['managed_only' => 1]))
            ->assertOk()
            ->assertSee('Only schools I manage')
            ->assertSee('Viewer Campus')
            ->assertDontSee('Other Campus');
    }
}
