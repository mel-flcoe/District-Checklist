<?php

namespace Tests\Feature;

use App\Mail\ReminderDigestMail;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_includes_viewport_and_responsive_css_hooks(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="viewport"', $html);
        $this->assertStringContainsString('width=device-width', $html);
        $this->assertStringContainsString('.dc-table-wrap', $html);
        $this->assertStringContainsString('.dc-table--stack', $html);
        $this->assertStringContainsString('overflow-x: clip', $html);
        $this->assertStringContainsString('min-height: 2.75rem', $html);
    }

    public function test_my_tasks_uses_stackable_table_markup(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'Mobile High']);
        $role = Role::factory()->create(['name' => 'Completer Mobile']);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        app(TaskDefinitionService::class)->create([
            'title' => 'Phone-friendly task',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], User::factory()->districtManager()->create());

        $html = $this->actingAs($user)
            ->get(route('school.my-tasks'))
            ->assertOk()
            ->assertSee('Phone-friendly task')
            ->getContent();

        $this->assertStringContainsString('dc-table-wrap', $html);
        $this->assertStringContainsString('dc-table--stack', $html);
        $this->assertStringContainsString('data-label="Task"', $html);
        $this->assertStringContainsString('data-label="School"', $html);
        $this->assertStringContainsString('data-label="Due"', $html);
    }

    public function test_digest_email_is_outlook_and_mobile_friendly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'America/New_York'));

        $school = School::factory()->create(['code' => 'MH']);
        $role = Role::factory()->create();
        $user = User::factory()->create(['display_name' => 'Mel Mobile']);
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Digest row',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-12',
            'recurrence' => 'none',
        ], User::factory()->districtManager()->create());

        $task = $definition->instances()->with(['targetRole', 'school'])->firstOrFail();

        $html = (new ReminderDigestMail($user, [$task], [], '2026-03-10', false))->render();

        $this->assertStringContainsString('name="viewport"', $html);
        $this->assertStringContainsString('width=device-width', $html);
        $this->assertStringContainsString('role="presentation"', $html);
        $this->assertStringContainsString('dc-email-shell', $html);
        $this->assertStringContainsString('dc-task-table', $html);
        $this->assertStringContainsString('dc-stack-label', $html);
        $this->assertStringContainsString('max-width:640px', $html);
        $this->assertStringContainsString('@media only screen and (max-width: 620px)', $html);
        $this->assertStringContainsString('<!--[if mso]>', $html);
    }
}
