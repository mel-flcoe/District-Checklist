<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleRead;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskDefinitionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepageDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_sign_in_landing_not_dashboard(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Sign in with Microsoft', false)
            ->assertDontSee('Unread articles', false)
            ->assertDontSee('dc-home-counts', false);
    }

    public function test_signed_in_homepage_shows_unread_articles_and_counts_bar(): void
    {
        $user = User::factory()->create();
        Article::factory()->create([
            'title' => 'Fresh news',
            'body_html' => '<p>Hello readers</p>',
        ]);
        Article::factory()->create([
            'title' => 'Already read',
            'body_html' => '<p>Old</p>',
        ]);
        ArticleRead::query()->create([
            'article_id' => Article::query()->where('title', 'Already read')->value('id'),
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dc-home-counts', false)
            ->assertSee('Unread articles', false)
            ->assertSee('Fresh news', false)
            ->assertDontSee('Already read', false)
            ->assertSee('All articles', false)
            ->assertSee('Task history', false)
            ->assertSee('#dc-home-articles', false);
    }

    public function test_tasks_section_omitted_when_user_has_no_tasks(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Unread articles', $html);
        $this->assertStringNotContainsString('id="dc-home-tasks"', $html);
        $this->assertStringContainsString('dc-home-grid--articles-only', $html);
    }

    public function test_tasks_appear_on_left_with_past_due_warning_and_complete_action(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-10', 'America/New_York'));

        $school = School::factory()->create(['name' => 'North High']);
        $role = Role::factory()->create();
        $user = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $admin = User::factory()->districtAdmin()->create();
        app(TaskDefinitionService::class)->create([
            'title' => 'Late checklist',
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => 'school',
            'school_target_mode' => 'selected_schools',
            'school_ids' => [$school->id],
            'anchor_due_date' => '2026-03-20',
            'recurrence' => 'none',
        ], $admin);

        // Force past due for the materialized instance.
        $instance = TaskInstance::query()->firstOrFail();
        $instance->update(['due_date' => '2026-03-01']);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('My tasks', false)
            ->assertSee('Late checklist', false)
            ->assertSee('Past due tasks need attention', false)
            ->assertSee('#dc-home-tasks', false)
            ->assertSee('Complete', false)
            ->assertSee('dc-home-grid', false);
    }

    public function test_homepage_unread_articles_have_no_mark_read_control(): void
    {
        $user = User::factory()->create();
        Article::factory()->create(['title' => 'Homepage unread']);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Homepage unread', false)
            ->assertSee('Open an article to read it.', false)
            ->assertDontSee('Mark read', false)
            ->assertDontSee('Mark as read', false)
            ->assertDontSee('or mark it read', false);
    }

    public function test_homepage_unread_articles_have_no_open_button_and_title_and_thumbnail_link_to_article(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create([
            'title' => 'Homepage linked',
            'thumbnail_path' => 'images/logo-placeholder.svg',
        ]);
        $articleUrl = route('articles.show', $article);

        $html = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Homepage linked', false)
            ->assertDontSee('>Open</a>', false)
            ->getContent();

        $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="'.$articleUrl.'"'));
        $this->assertMatchesRegularExpression(
            '/<a[^>]*class="[^"]*dc-home-thumb-link[^"]*"[^>]*href="'.preg_quote($articleUrl, '/').'"/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/<a[^>]*class="[^"]*dc-link[^"]*"[^>]*href="'.preg_quote($articleUrl, '/').'"[^>]*><strong>Homepage linked<\/strong><\/a>/',
            $html,
        );
    }

    public function test_opening_article_from_homepage_marks_it_read_and_clears_unread_list(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create(['title' => 'Dismiss me']);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Dismiss me', false);

        $this->actingAs($user)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Dismiss me', false);

        $this->assertDatabaseHas('dc_article_read', [
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Dismiss me', false);
    }

    public function test_post_login_route_is_admin_dashboard_for_district_admin(): void
    {
        $admin = User::factory()->districtAdmin()->create();

        $this->assertSame('admin.dashboard', $admin->postLoginRouteName());
    }

    public function test_homepage_is_mobile_friendly_with_single_column_breakpoint(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('max-width: 860px', false)
            ->assertSee('grid-template-columns: 1fr', false);
    }
}
