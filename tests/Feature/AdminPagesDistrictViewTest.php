<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPagesDistrictViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_index_lists_first_and_last_name_instead_of_display_name(): void
    {
        $admin = User::factory()->districtManager()->create();
        User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'display_name' => 'Pat Display Only',
            'email' => 'pat.lee@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Import/Export')
            ->assertSee('Add user')
            ->assertSee('Create task')
            ->assertSee('First name')
            ->assertSee('Last name')
            ->assertSee('Pat')
            ->assertSee('Lee')
            ->assertDontSee('Pat Display Only');
    }

    public function test_users_index_sorts_every_column(): void
    {
        $admin = User::factory()->districtManager()->create([
            'first_name' => 'Admin',
            'last_name' => 'Zed',
            'email' => 'admin.zed@example.com',
            'title' => null,
        ]);
        User::factory()->create([
            'first_name' => 'Dee',
            'last_name' => 'Cole',
            'email' => 'dee.cole@example.com',
            'title' => 'Zulu',
        ]);
        User::factory()->create([
            'first_name' => 'Bea',
            'last_name' => 'Able',
            'email' => 'bea.able@example.com',
            'title' => 'Alpha',
            'is_district_manager' => false,
            'is_district_view' => true,
            'is_disabled' => false,
        ]);
        User::factory()->disabled()->create([
            'first_name' => 'Cy',
            'last_name' => 'Baker',
            'email' => 'cy.baker@example.com',
            'title' => 'Mike',
        ]);

        $byFirst = $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'first_name', 'dir' => 'asc', 'show_inactive' => 1]))
            ->assertOk();
        $this->assertSame(
            ['Admin', 'Bea', 'Cy', 'Dee'],
            $this->namesInOrder($byFirst->getContent(), ['Admin', 'Bea', 'Cy', 'Dee']),
        );

        $byLastDesc = $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'last_name', 'dir' => 'desc', 'show_inactive' => 1]))
            ->assertOk();
        $this->assertSame(
            ['Zed', 'Cole', 'Baker', 'Able'],
            $this->namesInOrder($byLastDesc->getContent(), ['Zed', 'Cole', 'Baker', 'Able']),
        );

        $byEmail = $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'email', 'dir' => 'asc', 'show_inactive' => 1]))
            ->assertOk();
        $this->assertSame(
            ['admin.zed@example.com', 'bea.able@example.com', 'cy.baker@example.com', 'dee.cole@example.com'],
            $this->namesInOrder($byEmail->getContent(), [
                'admin.zed@example.com',
                'bea.able@example.com',
                'cy.baker@example.com',
                'dee.cole@example.com',
            ]),
        );

        $byTitle = $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'title', 'dir' => 'asc', 'show_inactive' => 1]))
            ->assertOk();
        $this->assertSame(
            ['Alpha', 'Mike', 'Zulu'],
            $this->namesInOrder($byTitle->getContent(), ['Alpha', 'Mike', 'Zulu']),
        );

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'is_district_view', 'dir' => 'desc', 'show_inactive' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['Bea', 'Admin']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'is_disabled', 'dir' => 'desc', 'show_inactive' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['Cy', 'Admin']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'is_district_manager', 'dir' => 'desc', 'show_inactive' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['Admin', 'Bea']);
    }

    public function test_users_index_ignores_unknown_sort_columns(): void
    {
        $admin = User::factory()->districtManager()->create([
            'first_name' => 'Ann',
            'last_name' => 'Young',
        ]);
        User::factory()->create([
            'first_name' => 'Bob',
            'last_name' => 'Adams',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['sort' => 'email;drop table dc_user', 'dir' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['Adams', 'Young']);
    }

    public function test_user_detail_page_replaces_edit_and_shows_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $user = User::factory()->create([
            'first_name' => 'Riley',
            'last_name' => 'Chen',
            'email' => 'riley.chen@example.com',
            'title' => 'Counselor',
        ]);
        $school = School::factory()->create(['name' => 'Harbor High']);
        $role = Role::factory()->create(['name' => 'Principal']);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $user))
            ->assertRedirect(route('admin.users.show', $user));

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Riley')
            ->assertSee('Chen')
            ->assertSee('riley.chen@example.com')
            ->assertSee('Counselor')
            ->assertSee('Principal')
            ->assertSee('Harbor High')
            ->assertSee('District Manager')
            ->assertSee('District View')
            ->assertSee('Disabled')
            ->assertDontSee('Edit user');
    }

    public function test_user_cannot_have_both_district_admin_and_district_view(): void
    {
        $admin = User::factory()->districtManager()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->from(route('admin.users.show', $user))
            ->put(route('admin.users.update', $user), [
                'is_district_manager' => '1',
                'is_district_view' => '1',
                'is_disabled' => '0',
            ])
            ->assertRedirect(route('admin.users.show', $user))
            ->assertSessionHasErrors('is_district_view');

        $this->assertFalse($user->fresh()->is_district_manager);
        $this->assertFalse($user->fresh()->is_district_view);

        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), [
                'first_name' => 'Dual',
                'last_name' => 'Flag',
                'email' => 'dual.flag@example.com',
                'is_district_manager' => '1',
                'is_district_view' => '1',
            ])
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('is_district_view');

        $this->assertDatabaseMissing('dc_user', ['email' => 'dual.flag@example.com']);
    }

    public function test_user_detail_can_set_district_view_without_district_admin(): void
    {
        $admin = User::factory()->districtManager()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), [
                'is_district_manager' => '0',
                'is_district_view' => '1',
                'is_disabled' => '0',
            ])
            ->assertRedirect(route('admin.users.show', $user));

        $user->refresh();
        $this->assertFalse($user->is_district_manager);
        $this->assertTrue($user->is_district_view);
    }

    public function test_district_view_can_read_admin_screens_and_cannot_mutate(): void
    {
        $viewer = User::factory()->districtView()->create();
        $school = School::factory()->create(['name' => 'Viewer High']);
        $user = User::factory()->create(['first_name' => 'Sam', 'last_name' => 'Ng']);
        $role = Role::factory()->create();
        $assignment = UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($viewer)->get(route('admin.dashboard'))->assertOk()->assertSee('Viewer High');
        $this->actingAs($viewer)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Sam')
            ->assertDontSee('Import/Export')
            ->assertDontSee('Create task')
            ->assertDontSee('Add user')
            ->assertDontSee('Disable</button>', false);
        $this->actingAs($viewer)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('View only')
            ->assertDontSee('Save')
            ->assertDontSee('Edit')
            ->assertDontSee('Disable</button>', false);
        $this->actingAs($viewer)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertSee('Viewer High')
            ->assertDontSee('Import/Export')
            ->assertDontSee('Add school')
            ->assertDontSee('Deactivate');
        $this->actingAs($viewer)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Sam')
            ->assertSee('View only')
            ->assertDontSee('Edit school')
            ->assertDontSee('Disable</button>', false);
        $this->actingAs($viewer)
            ->get(route('admin.tasks.index'))
            ->assertOk()
            ->assertDontSee('Import/Export')
            ->assertDontSee('Add district task');
        $this->actingAs($viewer)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertDontSee('Add role');
        $this->actingAs($viewer)
            ->get(route('admin.assignments.index'))
            ->assertOk()
            ->assertDontSee('Import/Export')
            ->assertDontSee('Assign role');
        $this->actingAs($viewer)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('Save settings');
        $this->actingAs($viewer)
            ->get(route('admin.import.index'))
            ->assertForbidden();
        $this->actingAs($viewer)
            ->get(route('admin.import.export', [
                'anchor_due_from' => '2026-01-01',
                'anchor_due_to' => '2026-12-31',
            ]))
            ->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.schools.print', $school))->assertOk();
        $this->actingAs($viewer)->get(route('school.status'))->assertOk();

        $this->actingAs($viewer)
            ->put(route('admin.users.update', $user), [
                'is_district_manager' => '0',
                'is_district_view' => '0',
                'is_disabled' => '1',
            ])
            ->assertForbidden();
        $this->assertFalse($user->fresh()->is_disabled);

        $this->actingAs($viewer)
            ->post(route('admin.schools.store'), ['name' => 'Blocked School', 'is_active' => '1'])
            ->assertForbidden();
        $this->assertDatabaseMissing('dc_school', ['name' => 'Blocked School']);

        $this->actingAs($viewer)
            ->delete(route('admin.assignments.destroy', $assignment))
            ->assertForbidden();
        $this->assertTrue($assignment->fresh()->is_active);

        $this->actingAs($viewer)
            ->put(route('admin.settings.update'), [
                'application_name' => 'Hacked',
                'school_district_term' => 'School district',
                'organization_name' => 'Hacked',
                'digest_send_time' => '07:00',
                'materialize_time' => '05:15',
                'digest_timezone' => 'America/New_York',
            ])
            ->assertForbidden();
    }

    public function test_district_view_cannot_create_a_school_task_even_with_a_creator_role(): void
    {
        $viewer = User::factory()->districtView()->create();
        $school = School::factory()->create();
        $creatorRole = Role::factory()->schoolTaskCreator()->create(['name' => 'Creator']);
        $targetRole = Role::factory()->create(['name' => 'Completer']);
        UserRoleAssignment::query()->create([
            'user_id' => $viewer->id,
            'role_id' => $creatorRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($viewer)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Create task');

        $this->actingAs($viewer)
            ->post(route('school.tasks.store'), [
                'title' => 'Blocked campus walkthrough',
                'description' => 'Should not save',
                'created_at_school_id' => $school->id,
                'target_role_id' => $targetRole->id,
                'completion_mode' => 'school',
                'anchor_due_date' => '2026-04-15',
                'recurrence' => 'none',
                'horizon_months' => 3,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('dc_task_definition', [
            'title' => 'Blocked campus walkthrough',
        ]);
    }

    public function test_school_name_opens_school_page_with_users_and_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create(['name' => 'Harbor High']);
        $user = User::factory()->create([
            'first_name' => 'Morgan',
            'last_name' => 'Diaz',
            'email' => 'morgan.diaz@example.com',
        ]);
        $role = Role::factory()->create(['name' => 'Bookkeeper']);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertSee(route('admin.schools.show', $school), false)
            ->assertSee('Harbor High');

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Harbor High')
            ->assertSee('Morgan')
            ->assertSee('Diaz')
            ->assertSee('morgan.diaz@example.com')
            ->assertSee('Bookkeeper');
    }

    public function test_admin_can_disable_a_role_from_user_and_school_pages(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $userAssignment = UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $schoolAssignment = UserRoleAssignment::query()->create([
            'user_id' => User::factory()->create()->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.assignments.destroy', $userAssignment), [
                'return_to' => route('admin.users.show', $user, false),
            ])
            ->assertRedirect(route('admin.users.show', $user));
        $this->assertFalse($userAssignment->fresh()->is_active);

        $this->actingAs($admin)
            ->delete(route('admin.assignments.destroy', $schoolAssignment), [
                'return_to' => route('admin.schools.show', $school, false),
            ])
            ->assertRedirect(route('admin.schools.show', $school));
        $this->assertFalse($schoolAssignment->fresh()->is_active);
    }

    public function test_user_and_school_pages_toggle_inactive_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create(['name' => 'Toggle High']);
        $user = User::factory()->create(['first_name' => 'Active', 'last_name' => 'Roleuser']);
        $inactiveUser = User::factory()->create(['first_name' => 'Inactive', 'last_name' => 'Roleuser']);
        $activeRole = Role::factory()->create(['name' => 'Active Principal']);
        $inactiveRole = Role::factory()->create(['name' => 'Retired Clerk']);

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $activeRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $inactiveRole->id,
            'school_id' => $school->id,
            'is_active' => false,
        ]);
        UserRoleAssignment::query()->create([
            'user_id' => $inactiveUser->id,
            'role_id' => $inactiveRole->id,
            'school_id' => $school->id,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Show inactive roles')
            ->assertSee('Active Principal')
            ->assertDontSee('Retired Clerk');

        $this->actingAs($admin)
            ->get(route('admin.users.show', ['user' => $user, 'show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active Principal')
            ->assertSee('Retired Clerk');

        $this->actingAs($admin)
            ->get(route('admin.schools.show', $school))
            ->assertOk()
            ->assertSee('Show inactive roles')
            ->assertSee('Active')
            ->assertDontSee('Inactive');

        $this->actingAs($admin)
            ->get(route('admin.schools.show', ['school' => $school, 'show_inactive' => 1]))
            ->assertOk()
            ->assertSee('Active')
            ->assertSee('Inactive');
    }

    /**
     * @param  list<string>  $needles
     * @return list<string>
     */
    private function namesInOrder(string $html, array $needles): array
    {
        $positions = [];
        foreach ($needles as $needle) {
            $positions[$needle] = strpos($html, $needle);
            $this->assertNotFalse($positions[$needle], "Missing {$needle} in users list.");
        }

        asort($positions);

        return array_keys($positions);
    }
}
