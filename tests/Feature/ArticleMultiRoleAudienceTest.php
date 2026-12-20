<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleMultiRoleAudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_form_shows_all_users_and_role_checkboxes(): void
    {
        $admin = User::factory()->districtManager()->create();
        Role::factory()->create(['name' => 'Principal Form']);
        Role::factory()->create(['name' => 'Counselor Form']);

        $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('All users', false)
            ->assertSee('Specific roles', false)
            ->assertSee('name="audience_role_ids[]"', false)
            ->assertSee('Principal Form', false)
            ->assertSee('Counselor Form', false)
            ->assertSee('role-checks', false);
    }

    public function test_manager_can_create_article_for_multiple_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $principal = Role::factory()->create(['name' => 'Principal']);
        $counselor = Role::factory()->create(['name' => 'Counselor']);

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Campus leadership',
                'body_html' => '<p>Shared update</p>',
                'audience' => 'role',
                'audience_role_ids' => [$principal->id, $counselor->id],
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article = Article::query()->where('title', 'Campus leadership')->firstOrFail();
        $this->assertSame('role', $article->audience);
        $savedRoleIds = $article->audienceRoles()->pluck('dc_role.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $expectedRoleIds = [$principal->id, $counselor->id];
        sort($expectedRoleIds);
        $this->assertSame($expectedRoleIds, $savedRoleIds);
        $this->assertDatabaseHas('dc_article_role', [
            'article_id' => $article->id,
            'role_id' => $principal->id,
        ]);
        $this->assertDatabaseHas('dc_article_role', [
            'article_id' => $article->id,
            'role_id' => $counselor->id,
        ]);
    }

    public function test_role_audience_requires_at_least_one_role(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->from(route('admin.articles.create'))
            ->post(route('admin.articles.store'), [
                'title' => 'Missing roles',
                'body_html' => '<p>No roles</p>',
                'audience' => 'role',
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.articles.create'))
            ->assertSessionHasErrors(['audience_role_ids' => 'Select at least one role.']);

        $this->assertDatabaseMissing('dc_article', ['title' => 'Missing roles']);
    }

    public function test_all_users_article_is_visible_without_role_assignments(): void
    {
        $reader = User::factory()->create();
        $article = Article::factory()->create([
            'title' => 'Everyone welcome',
        ]);

        $this->actingAs($reader)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Everyone welcome', false)
            ->assertSee('All users', false);

        $this->actingAs($reader)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Everyone welcome', false)
            ->assertSee('Unread articles', false);

        $this->actingAs($reader)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Everyone welcome', false);
    }

    public function test_user_sees_multi_role_article_when_any_selected_role_matches(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $principalRole = Role::factory()->create(['name' => 'Principal']);
        $counselorRole = Role::factory()->create(['name' => 'Counselor']);
        $teacherRole = Role::factory()->create(['name' => 'Teacher']);

        $principal = $this->userWithRole($principalRole, $school);
        $counselor = $this->userWithRole($counselorRole, $school);
        $teacher = $this->userWithRole($teacherRole, $school);

        $article = Article::factory()->forRoles($principalRole, $counselorRole)->create([
            'title' => 'Leadership only',
            'created_by_id' => $admin->id,
        ]);
        Article::factory()->create([
            'title' => 'Campus bulletin',
            'created_by_id' => $admin->id,
        ]);

        $this->actingAs($principal)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Leadership only', false)
            ->assertSee('Campus bulletin', false)
            ->assertSee('You have 2 unread articles.', false);

        $this->actingAs($counselor)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Leadership only', false);

        $this->actingAs($principal)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Leadership only', false)
            ->assertSee('Campus bulletin', false);

        $this->actingAs($teacher)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertDontSee('Leadership only', false)
            ->assertSee('Campus bulletin', false)
            ->assertSee('You have 1 unread article.', false);

        $this->actingAs($teacher)
            ->get(route('articles.show', $article))
            ->assertNotFound();

        $this->actingAs($teacher)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Leadership only', false)
            ->assertSee('Campus bulletin', false);
    }

    public function test_updating_article_replaces_selected_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $principal = Role::factory()->create(['name' => 'Principal']);
        $counselor = Role::factory()->create(['name' => 'Counselor']);
        $article = Article::factory()->forRole($principal)->create([
            'title' => 'Role switch',
            'created_by_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => 'Role switch',
                'body_html' => '<p>Updated</p>',
                'audience' => 'role',
                'audience_role_ids' => [$counselor->id],
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article->refresh();
        $this->assertSame('role', $article->audience);
        $this->assertSame(
            [$counselor->id],
            $article->audienceRoles()->pluck('dc_role.id')->map(fn ($id) => (int) $id)->all()
        );

        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => 'Role switch',
                'body_html' => '<p>Updated</p>',
                'audience' => 'all',
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article->refresh();
        $this->assertSame('all', $article->audience);
        $this->assertSame(0, $article->audienceRoles()->count());
    }

    private function userWithRole(Role $role, School $school): User
    {
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        return $user;
    }
}
