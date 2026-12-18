<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskDefinitionService;
use App\Support\TaskWeblinks;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaskHtmlDescriptionWeblinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-03-01', 'America/New_York'));
    }

    public function test_admin_task_form_shows_html_editor_and_weblink_fields(): void
    {
        $admin = User::factory()->districtManager()->create();
        Role::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.tasks.create'))
            ->assertOk()
            ->assertSee('Description (HTML)')
            ->assertSee('Weblink 1 name')
            ->assertSee('Weblink 1 URL')
            ->assertSee('Weblink 2 name')
            ->assertSee('Weblink 2 URL')
            ->assertSee('tinymce', false)
            ->assertSee('name="weblink1_name"', false)
            ->assertSee('name="weblink1_url"', false)
            ->assertSee('name="weblink2_name"', false)
            ->assertSee('name="weblink2_url"', false);
    }

    public function test_description_html_is_sanitized_on_save(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.tasks.store'), $this->districtTaskPayload($role, $school, [
                'description' => '<p>Safe</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>',
                'weblink1_url' => 'https://example.com/resource',
                'weblink1_name' => 'Safety form',
            ]))
            ->assertRedirect(route('admin.tasks.index'));

        $definition = TaskDefinition::query()->where('title', 'District fire drill')->firstOrFail();
        $this->assertStringContainsString('<p>Safe</p>', (string) $definition->description);
        $this->assertStringNotContainsString('<script', (string) $definition->description);
        $this->assertStringNotContainsString('javascript:', (string) $definition->description);
        $this->assertSame('Safety form', $definition->weblink1_name);
        $this->assertSame('https://example.com/resource', $definition->weblink1_url);
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function invalidWeblinkUrlProvider(): array
    {
        return [
            'http' => ['http://example.com/insecure'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=='],
            'ftp' => ['ftp://example.com/file'],
            'credentials' => ['https://user:pass@example.com/secret'],
        ];
    }

    #[DataProvider('invalidWeblinkUrlProvider')]
    public function test_invalid_weblink_schemes_are_rejected(string $url): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $this->actingAs($admin)
            ->from(route('admin.tasks.create'))
            ->post(route('admin.tasks.store'), $this->districtTaskPayload($role, $school, [
                'weblink1_url' => $url,
                'weblink1_name' => 'Bad link',
            ]))
            ->assertRedirect(route('admin.tasks.create'))
            ->assertSessionHasErrors('weblink1_url');

        $this->assertDatabaseMissing('dc_task_definition', [
            'title' => 'District fire drill',
        ]);
    }

    public function test_http_weblink_is_not_auto_upgraded_to_https(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.tasks.store'), $this->districtTaskPayload($role, $school, [
                'weblink1_url' => 'http://example.com/page',
            ]))
            ->assertSessionHasErrors('weblink1_url');

        $this->assertDatabaseMissing('dc_task_definition', [
            'weblink1_url' => 'https://example.com/page',
        ]);
    }

    public function test_empty_and_partial_weblinks_are_accepted(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.tasks.store'), $this->districtTaskPayload($role, $school, [
                'weblink1_url' => 'https://example.com/only-url',
                'weblink1_name' => '',
                'weblink2_name' => 'Orphan name without url',
                'weblink2_url' => '',
            ]))
            ->assertRedirect(route('admin.tasks.index'));

        $definition = TaskDefinition::query()->where('title', 'District fire drill')->firstOrFail();
        $this->assertNull($definition->weblink1_name);
        $this->assertSame('https://example.com/only-url', $definition->weblink1_url);
        $this->assertNull($definition->weblink2_name);
        $this->assertNull($definition->weblink2_url);

        $links = TaskWeblinks::forDisplay($definition);
        $this->assertCount(1, $links);
        $this->assertSame(TaskWeblinks::DEFAULT_LINK_TEXT, $links[0]['name']);
        $this->assertSame('https://example.com/only-url', $links[0]['url']);
    }

    public function test_task_detail_renders_sanitized_description_and_noopener_weblinks(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create(['name' => 'Completer']);
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Walkthrough',
            'description' => '<p>Check <strong>exits</strong></p><script>bad()</script>',
            'weblink1_name' => 'Form A',
            'weblink1_url' => 'https://example.com/a',
            'weblink2_url' => 'https://example.com/b',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-04-15',
            'recurrence' => 'none',
        ], $admin);

        $instance = $definition->instances()->firstOrFail();

        $response = $this->actingAs($user)
            ->get(route('school.tasks.show', $instance))
            ->assertOk()
            ->assertSee('Check', false)
            ->assertSee('exits', false)
            ->assertDontSee('<script>', false)
            ->assertSee('Form A')
            ->assertSee('Open resource')
            ->assertSee('https://example.com/a', false)
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener"', false);

        $this->assertStringNotContainsString('noreferrer', $response->getContent());
    }

    public function test_csv_round_trip_imports_weblink_columns(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create(['name' => 'Harbor High', 'code' => 'HH']);
        Role::factory()->create(['name' => 'Principal']);

        $headers = implode(',', [
            'title',
            'target_role',
            'completion_mode',
            'school_target_mode',
            'anchor_due_date',
            'recurrence',
            'description',
            'weblink1_name',
            'weblink1_url',
            'weblink2_name',
            'weblink2_url',
            'school_codes',
            'recurrence_end_date',
            'horizon_months',
            'is_active',
        ]);

        $row = implode(',', [
            'CSV drill',
            'Principal',
            'school',
            'selected_schools',
            '2026-04-15',
            'none',
            '"<p>Intro</p>"',
            'Packet',
            'https://example.com/packet',
            '',
            'https://example.com/second',
            'HH',
            '',
            '3',
            '1',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'tasks',
                'csv_file' => UploadedFile::fake()->createWithContent('tasks.csv', $headers."\n".$row."\n"),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 1)
            ->assertSessionHas('import_result.skipped', 0);

        $definition = TaskDefinition::query()->where('title', 'CSV drill')->firstOrFail();
        $this->assertStringContainsString('<p>Intro</p>', (string) $definition->description);
        $this->assertSame('Packet', $definition->weblink1_name);
        $this->assertSame('https://example.com/packet', $definition->weblink1_url);
        $this->assertNull($definition->weblink2_name);
        $this->assertSame('https://example.com/second', $definition->weblink2_url);

        $template = $this->actingAs($admin)
            ->get(route('admin.import.template', 'tasks'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('weblink1_name,weblink1_url,weblink2_name,weblink2_url', $template);
    }

    public function test_csv_rejects_http_weblink_url(): void
    {
        $admin = User::factory()->districtManager()->create();
        School::factory()->create(['code' => 'HH']);
        Role::factory()->create(['name' => 'Principal']);

        $this->actingAs($admin)
            ->post(route('admin.import.store'), [
                'kind' => 'tasks',
                'csv_file' => UploadedFile::fake()->createWithContent(
                    'tasks.csv',
                    "title,target_role,completion_mode,school_target_mode,anchor_due_date,recurrence,weblink1_url,school_codes\n".
                    "Bad link task,Principal,school,selected_schools,2026-04-15,none,http://example.com,HH\n"
                ),
            ])
            ->assertRedirect(route('admin.import.index'))
            ->assertSessionHas('import_result.created', 0)
            ->assertSessionHas('import_result.skipped', 1);

        $this->assertDatabaseMissing('dc_task_definition', [
            'title' => 'Bad link task',
        ]);
    }

    public function test_district_view_can_see_task_form_but_cannot_save(): void
    {
        $viewer = User::factory()->districtView()->create();
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $role = Role::factory()->create();

        $definition = app(TaskDefinitionService::class)->create([
            'title' => 'Existing task',
            'description' => '<p>Visible</p>',
            'weblink1_name' => 'Resource',
            'weblink1_url' => 'https://example.com/r',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-04-15',
            'recurrence' => 'none',
        ], $admin);

        $this->actingAs($viewer)
            ->get(route('admin.tasks.edit', $definition))
            ->assertOk()
            ->assertSee('Weblink 1 name')
            ->assertSee('https://example.com/r')
            ->assertDontSee('>Save</button>', false);

        $this->actingAs($viewer)
            ->put(route('admin.tasks.update', $definition), $this->districtTaskPayload($role, $school, [
                'title' => 'Hacked title',
                'weblink1_url' => 'https://evil.example/hack',
            ]))
            ->assertForbidden();

        $this->assertSame('Existing task', $definition->fresh()->title);
        $this->assertSame('https://example.com/r', $definition->fresh()->weblink1_url);
    }

    public function test_import_page_documents_weblink_columns(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.import.index'))
            ->assertOk()
            ->assertSee('weblink1_name, weblink1_url, weblink2_name, weblink2_url')
            ->assertSee('Weblink URLs must be https:// only');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function districtTaskPayload(Role $role, School $school, array $overrides = []): array
    {
        return array_merge([
            'title' => 'District fire drill',
            'description' => '',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-04-15',
            'recurrence' => 'none',
            'horizon_months' => 3,
            'is_active' => '1',
        ], $overrides);
    }
}
