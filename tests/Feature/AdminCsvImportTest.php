<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_csv_import(): void
    {
        $this->get(route('admin.import.index'))->assertRedirect();
    }

    public function test_non_admin_is_forbidden_from_csv_import(): void
    {
        $user = User::factory()->create(['is_district_manager' => false]);

        $this->actingAs($user)
            ->get(route('admin.import.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.import.store'), [
                'kind' => 'schools',
                'csv_file' => $this->csvFile("name,code\nHarbor High,HH\n"),
            ])
            ->assertForbidden();
    }

    public function test_admin_import_page_lists_csv_column_headers(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.import.index'))
            ->assertOk()
            ->assertSee('Import/Export')
            ->assertSee('Export district task definitions')
            ->assertSee('name, code, is_active, sort_order')
            ->assertSee('first_name, last_name, email, display_name, title, is_disabled, is_district_manager, is_district_view')
            ->assertSee('title, target_role, completion_mode, school_target_mode, anchor_due_date, recurrence')
            ->assertSee('email, role, school_code, is_active')
            ->assertSee('Do not include Entra object IDs');
    }

    public function test_valid_schools_csv_creates_schools(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'schools',
                'csv_file' => $this->csvFile(
                    "name,code,is_active,sort_order\nHarbor High,HH,1,10\nRiver Middle,RM,yes,20\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 2)
            ->assertSessionHas('import_result.skipped', 0);

        $this->assertDatabaseHas('dc_school', [
            'name' => 'Harbor High',
            'code' => 'HH',
            'is_active' => 1,
            'sort_order' => 10,
        ]);
        $this->assertDatabaseHas('dc_school', [
            'name' => 'River Middle',
            'code' => 'RM',
            'sort_order' => 20,
        ]);
    }

    public function test_valid_users_csv_creates_users_matched_by_email(): void
    {
        $admin = User::factory()->districtManager()->create();
        $existing = User::factory()->create([
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'email' => 'pat.lee@example.com',
            'display_name' => 'Pat Lee',
            'title' => 'Assistant Principal',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $this->csvFile(
                    "first_name,last_name,email,display_name,is_disabled,is_district_manager\n".
                    "Pat,Lee,PAT.LEE@example.com,Patricia Lee,0,1\n".
                    "Sam,Ng,sam.ng@example.com,,0,0\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 1)
            ->assertSessionHas('import_result.updated', 1)
            ->assertSessionHas('import_result.skipped', 0);

        $existing->refresh();
        $this->assertSame('pat.lee@example.com', $existing->email);
        $this->assertSame('Patricia Lee', $existing->display_name);
        $this->assertSame('Assistant Principal', $existing->title);
        $this->assertTrue($existing->is_district_manager);
        $this->assertTrue(Schema::hasColumn('dc_user', 'title'));
        $this->assertFalse(Schema::hasColumn('dc_user', 'entra_object_id'));

        $this->assertDatabaseHas('dc_user', [
            'email' => 'sam.ng@example.com',
            'first_name' => 'Sam',
            'last_name' => 'Ng',
            'display_name' => 'Sam Ng',
            'is_district_manager' => 0,
        ]);
    }

    public function test_valid_tasks_csv_creates_district_definitions_and_instances(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create(['name' => 'Harbor High', 'code' => 'HH']);
        $role = Role::factory()->create(['name' => 'Principal']);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'tasks',
                'csv_file' => $this->csvFile(
                    "title,target_role,completion_mode,school_target_mode,anchor_due_date,recurrence,description,school_codes,recurrence_end_date,horizon_months,is_active\n".
                    "Fire drill,Principal,school,selected_schools,2026-04-15,none,,HH,,3,1\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 1)
            ->assertSessionHas('import_result.skipped', 0);

        $definition = TaskDefinition::query()->where('title', 'Fire drill')->firstOrFail();
        $this->assertSame('district', $definition->origin);
        $this->assertSame($role->id, $definition->target_role_id);
        $this->assertTrue($definition->schools->contains('id', $school->id));
        $this->assertDatabaseHas('dc_task_instance', [
            'task_definition_id' => $definition->id,
            'school_id' => $school->id,
            'title_snapshot' => 'Fire drill',
        ]);
    }

    public function test_bad_school_row_is_skipped_and_reported(): void
    {
        $admin = User::factory()->districtManager()->create();

        $response = $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'schools',
                'csv_file' => $this->csvFile(
                    "name,code,is_active,sort_order\nHarbor High,HH,1,10\n,XX,1,20\n"
                ),
            ]);

        $response
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 1)
            ->assertSessionHas('import_result.skipped', 1);

        $this->assertDatabaseHas('dc_school', ['name' => 'Harbor High', 'code' => 'HH']);
        $this->assertDatabaseMissing('dc_school', ['code' => 'XX']);

        $this->actingAs($admin)
            ->get(route('admin.import.index'))
            ->assertOk()
            ->assertSee('Row')
            ->assertSee('3')
            ->assertSee('The name field is required.');
    }

    public function test_csv_with_entra_object_id_column_is_rejected(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->from(route('admin.import.index'))
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $this->csvFile(
                    "first_name,last_name,email,entra_object_id\nPat,Lee,pat.lee@example.com,aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHasErrors('csv_file');

        $this->assertDatabaseMissing('dc_user', ['email' => 'pat.lee@example.com']);
    }

    public function test_missing_required_header_is_rejected(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->from(route('admin.import.index'))
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $this->csvFile("first_name,last_name\nPat,Lee\n"),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHasErrors('csv_file');
    }

    public function test_valid_assignments_csv_creates_role_assignments_matched_by_email(): void
    {
        $admin = User::factory()->districtManager()->create();
        $user = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Pat',
            'last_name' => 'Lee',
        ]);
        $schoolRole = Role::factory()->create(['name' => 'Principal', 'scope' => 'school']);
        $districtRole = Role::factory()->district()->create(['name' => 'District Finance']);
        $school = School::factory()->create(['name' => 'Harbor High', 'code' => 'HH']);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'assignments',
                'csv_file' => $this->csvFile(
                    "email,role,school_code,is_active\n".
                    "PAT.LEE@example.com,Principal,HH,1\n".
                    "pat.lee@example.com,District Finance,,1\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 2)
            ->assertSessionHas('import_result.skipped', 0);

        $this->assertDatabaseHas('dc_user_role_assignment', [
            'user_id' => $user->id,
            'role_id' => $schoolRole->id,
            'school_id' => $school->id,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('dc_user_role_assignment', [
            'user_id' => $user->id,
            'role_id' => $districtRole->id,
            'school_id' => null,
            'is_active' => 1,
        ]);
    }

    public function test_bad_assignment_row_is_skipped_and_reported(): void
    {
        $admin = User::factory()->districtManager()->create();
        $user = User::factory()->create(['email' => 'pat.lee@example.com']);
        $role = Role::factory()->create(['name' => 'Principal', 'scope' => 'school']);
        $school = School::factory()->create(['code' => 'HH']);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'assignments',
                'csv_file' => $this->csvFile(
                    "email,role,school_code,is_active\n".
                    "pat.lee@example.com,Principal,HH,1\n".
                    "missing@example.com,Principal,HH,1\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 1)
            ->assertSessionHas('import_result.skipped', 1);

        $this->assertDatabaseHas('dc_user_role_assignment', [
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
        ]);
        $this->assertDatabaseMissing('dc_user', ['email' => 'missing@example.com']);
        $this->assertDatabaseCount('dc_user_role_assignment', 1);

        $this->actingAs($admin)
            ->get(route('admin.import.index'))
            ->assertOk()
            ->assertSee('Row')
            ->assertSee('3')
            ->assertSee('No user exists for missing@example.com.');
    }

    public function test_add_district_task_screen_hides_school_picker_for_all_schools(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['name' => 'Harbor High', 'code' => 'HH']);
        Role::factory()->create(['name' => 'Principal']);

        $this->actingAs($admin)
            ->get(route('admin.tasks.create'))
            ->assertOk()
            ->assertSee('Add district task')
            ->assertDontSee('Import district tasks from CSV')
            ->assertSee('id="school-picker"', false)
            ->assertSee('data-school-picker', false)
            ->assertSee('hidden', false)
            ->assertSee('Harbor High')
            ->assertSee('school-checks', false);
    }

    public function test_admin_can_download_csv_templates(): void
    {
        $admin = User::factory()->districtManager()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.import.template', 'users'));

        $response
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString(
            'first_name,last_name,email,display_name,title,is_disabled,is_district_manager,is_district_view',
            $response->streamedContent(),
        );
    }

    public function test_users_csv_title_column_updates_title_and_blank_clears_it(): void
    {
        $admin = User::factory()->districtManager()->create();
        $existing = User::factory()->create([
            'email' => 'pat.lee@example.com',
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'display_name' => 'Pat Lee',
            'title' => 'Teacher',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $this->csvFile(
                    "first_name,last_name,email,title\n".
                    "Pat,Lee,pat.lee@example.com,Principal\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.updated', 1);

        $this->assertSame('Principal', $existing->fresh()->title);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'users',
                'csv_file' => $this->csvFile(
                    "first_name,last_name,email,title\n".
                    "Pat,Lee,pat.lee@example.com,\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'));

        $this->assertNull($existing->fresh()->title);
    }

    private function csvFile(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('import.csv', $contents);
    }
}
