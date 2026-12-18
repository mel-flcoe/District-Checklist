<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\Setting;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\DigestSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class HorizonDefaultsAndExportTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_new_district_task_form_defaults_horizon_to_twelve_and_hides_end_when_none(): void
    {
        $admin = User::factory()->districtManager()->create();
        Role::factory()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.tasks.create'))
            ->assertOk()
            ->assertSee('name="horizon_months"', false)
            ->assertSee('value="12"', false)
            ->assertSee('id="recurrence_end_date"', false)
            ->assertSee('hidden', false)
            ->assertSee('nudgeMonthlyHorizon', false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression(
            '/id="horizon_months"[^>]*value="12"/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/id="recurrence_end_date"[^>]*(hidden|style="display:none;")/',
            $html,
        );
    }

    public function test_new_school_task_form_defaults_horizon_to_twelve(): void
    {
        $school = School::factory()->create();
        $creatorRole = Role::factory()->schoolTaskCreator()->create();
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $creatorRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $html = $this->actingAs($user)
            ->get(route('school.tasks.create'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/id="horizon_months"[^>]*value="12"/',
            $html,
        );
    }

    public function test_creating_district_task_defaults_horizon_to_twelve_and_clears_end_when_none(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $admin = User::factory()->districtManager()->create();
        $role = Role::factory()->create();
        $school = School::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.tasks.store'), [
                'title' => 'Horizon default task',
                'target_role_id' => $role->id,
                'completion_mode' => 'school',
                'school_target_mode' => 'selected_schools',
                'school_ids' => [$school->id],
                'anchor_due_date' => '2026-04-15',
                'recurrence' => 'none',
                'recurrence_end_date' => '2026-12-31',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.tasks.index'));

        $definition = TaskDefinition::query()->where('title', 'Horizon default task')->firstOrFail();
        $this->assertSame(12, $definition->horizon_months);
        $this->assertNull($definition->recurrence_end_date);
    }

    public function test_updating_to_none_clears_recurrence_end_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));

        $admin = User::factory()->districtManager()->create();
        $role = Role::factory()->create();
        $school = School::factory()->create();

        $definition = TaskDefinition::query()->create([
            'title' => 'Monthly then none',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => '2026-04-15',
            'recurrence' => 'monthly',
            'recurrence_end_date' => '2026-12-31',
            'horizon_months' => 6,
            'is_active' => true,
        ]);
        $definition->schools()->sync([$school->id]);

        $this->actingAs($admin)
            ->put(route('admin.tasks.update', $definition), [
                'title' => 'Monthly then none',
                'target_role_id' => $role->id,
                'completion_mode' => 'school',
                'school_target_mode' => 'selected_schools',
                'school_ids' => [$school->id],
                'anchor_due_date' => '2026-04-15',
                'recurrence' => 'none',
                'recurrence_end_date' => '2026-12-31',
                'horizon_months' => 6,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.tasks.index'));

        $definition->refresh();
        $this->assertSame('none', $definition->recurrence);
        $this->assertNull($definition->recurrence_end_date);
        $this->assertSame(6, $definition->horizon_months);
    }

    public function test_import_export_page_is_district_manager_only(): void
    {
        $admin = User::factory()->districtManager()->create();
        $viewer = User::factory()->districtView()->create();
        $schoolUser = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.import.index'))
            ->assertOk()
            ->assertSee('Import/Export')
            ->assertSee('Anchor Due Date from')
            ->assertSee('Export CSV');

        $this->actingAs($viewer)
            ->get(route('admin.import.index'))
            ->assertForbidden();

        $this->actingAs($schoolUser)
            ->get(route('admin.import.index'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Import/Export');
    }

    public function test_export_tasks_by_anchor_due_date_range(): void
    {
        $admin = User::factory()->districtManager()->create();
        $role = Role::factory()->create(['name' => 'Principal']);
        $school = School::factory()->create(['code' => 'HH', 'name' => 'Harbor High']);

        $inRange = TaskDefinition::query()->create([
            'title' => 'In range task',
            'description' => '<p>Inside</p>',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-05-15',
            'recurrence' => 'none',
            'recurrence_end_date' => null,
            'horizon_months' => 12,
            'is_active' => true,
            'weblink1_name' => 'Form',
            'weblink1_url' => 'https://example.com/form',
        ]);
        $inRange->schools()->sync([$school->id]);

        TaskDefinition::query()->create([
            'title' => 'Out of range task',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'all_schools',
            'anchor_due_date' => '2026-08-01',
            'recurrence' => 'yearly',
            'horizon_months' => 18,
            'is_active' => true,
        ]);

        TaskDefinition::query()->create([
            'title' => 'School origin skipped',
            'origin' => 'school',
            'created_at_school_id' => $school->id,
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'anchor_due_date' => '2026-05-20',
            'recurrence' => 'none',
            'horizon_months' => 12,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.import.export', [
                'anchor_due_from' => '2026-05-01',
                'anchor_due_to' => '2026-05-31',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();
        $this->assertStringContainsString(
            'title,target_role,completion_mode,school_target_mode,anchor_due_date,recurrence',
            $csv,
        );
        $this->assertStringContainsString('In range task', $csv);
        $this->assertStringContainsString('Principal', $csv);
        $this->assertStringContainsString('HH', $csv);
        $this->assertStringContainsString('https://example.com/form', $csv);
        $this->assertStringNotContainsString('Out of range task', $csv);
        $this->assertStringNotContainsString('School origin skipped', $csv);
    }

    public function test_settings_persist_materialize_time_and_schedule_reads_it(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Materialize tasks time')
            ->assertSee('name="materialize_time"', false);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'materialize_time' => '06:45',
                'digest_timezone' => 'America/Chicago',
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $digest = app(DigestSettings::class);
        $this->assertSame('06:45', $digest->materializeTime());
        $this->assertSame('America/Chicago', $digest->timezone());
        $this->assertSame('06:45', Setting::getValue('materialize_time'));

        $this->assertTrue($digest->shouldMaterializeNow(
            Carbon::parse('2026-04-01 06:45:00', 'America/Chicago'),
        ));
        $this->assertFalse($digest->shouldMaterializeNow(
            Carbon::parse('2026-04-01 05:15:00', 'America/Chicago'),
        ));
    }

    public function test_materialize_time_defaults_to_five_fifteen_eastern_when_unset(): void
    {
        $digest = app(DigestSettings::class);

        $this->assertSame('05:15', $digest->materializeTime());
        $this->assertTrue($digest->shouldMaterializeNow(
            Carbon::parse('2026-04-01 05:15:00', 'America/New_York'),
        ));
    }
}
