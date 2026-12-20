<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\ArticleSettings;
use App\Services\SafeHtml;
use App\Support\HtmlPasteCleaner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SettingsFormDefaults;
use Tests\TestCase;

class ArticleFeatureTest extends TestCase
{
    use RefreshDatabase;
    use SettingsFormDefaults;

    public function test_district_manager_can_create_published_article_for_all_users(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Welcome back',
                'body_html' => '<p><strong>Hello</strong> district</p>',
                'audience' => 'all',
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article = Article::query()->first();
        $this->assertNotNull($article);
        $this->assertSame('Welcome back', $article->title);
        $this->assertTrue($article->is_published);
        $this->assertSame('all', $article->audience);
        $this->assertStringContainsString('<strong>Hello</strong>', $article->body_html);
    }

    public function test_save_and_publish_creates_published_article_without_toggle(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Publish in one step',
                'body_html' => '<p>Ready</p>',
                'audience' => 'all',
                'publish' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article = Article::query()->where('title', 'Publish in one step')->firstOrFail();
        $this->assertTrue($article->is_published);
        $this->assertNotNull($article->published_at);
    }

    public function test_save_and_publish_updates_draft_and_toggle_can_unpublish(): void
    {
        $admin = User::factory()->districtManager()->create();
        $article = Article::factory()->draft()->create([
            'title' => 'Draft news',
            'created_by_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => 'Draft news',
                'body_html' => '<p>Now live</p>',
                'audience' => 'all',
                'publish' => '1',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article->refresh();
        $this->assertTrue($article->is_published);
        $this->assertNotNull($article->published_at);

        $this->actingAs($admin)
            ->put(route('admin.articles.update', $article), [
                'title' => 'Draft news',
                'body_html' => '<p>Now live</p>',
                'audience' => 'all',
            ])
            ->assertRedirect(route('admin.articles.index'));

        $article->refresh();
        $this->assertFalse($article->is_published);
        $this->assertNull($article->published_at);
    }

    public function test_article_form_shows_save_and_publish_button(): void
    {
        $admin = User::factory()->districtManager()->create();

        $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('Save article', false)
            ->assertSee('Save and Publish', false)
            ->assertSee('name="publish"', false)
            ->assertSee('Published', false);
    }

    public function test_paste_cleaner_runs_on_save_and_strips_hotlinked_images(): void
    {
        $admin = User::factory()->districtManager()->create();

        $dirty = '<!--[if gte mso 9]><xml></xml><![endif]-->'
            .'<p class="MsoNormal">Keep <strong>this</strong></p>'
            .'<img src="https://evil.example/hotlink.png" alt="no">'
            .'<img src="/storage/articles/body/ok.jpg" class="dc-img-left" alt="yes">';

        $this->actingAs($admin)
            ->post(route('admin.articles.store'), [
                'title' => 'Clean me',
                'body_html' => $dirty,
                'audience' => 'all',
                'is_published' => '1',
            ])
            ->assertRedirect();

        $body = Article::query()->firstOrFail()->body_html;
        $this->assertStringNotContainsString('MsoNormal', $body);
        $this->assertStringNotContainsString('evil.example', $body);
        $this->assertStringContainsString('/storage/articles/body/ok.jpg', $body);
        $this->assertStringContainsString('dc-img-left', $body);
        $this->assertStringContainsString('<strong>this</strong>', $body);
    }

    public function test_role_audience_hides_article_from_other_roles(): void
    {
        $admin = User::factory()->districtManager()->create();
        $school = School::factory()->create();
        $principalRole = Role::factory()->create(['name' => 'Principal']);
        $counselorRole = Role::factory()->create(['name' => 'Counselor']);

        $principal = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $principal->id,
            'role_id' => $principalRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $counselor = User::factory()->create();
        UserRoleAssignment::query()->create([
            'user_id' => $counselor->id,
            'role_id' => $counselorRole->id,
            'school_id' => $school->id,
            'is_active' => true,
        ]);

        $article = Article::factory()->forRole($principalRole)->create([
            'title' => 'Principals only',
            'created_by_id' => $admin->id,
        ]);

        $this->actingAs($principal)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Principals only', false);

        $this->actingAs($counselor)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertDontSee('Principals only', false);

        $this->actingAs($counselor)
            ->get(route('articles.show', $article))
            ->assertNotFound();
    }

    public function test_viewing_article_marks_it_read_and_unread_can_be_restored(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create([
            'title' => 'Read tracking',
            'body_html' => '<p>Body</p>',
        ]);

        $this->assertDatabaseMissing('dc_article_read', [
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Read tracking', false);

        $this->assertDatabaseHas('dc_article_read', [
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('articles.show', $article))
            ->post(route('articles.unread', $article))
            ->assertRedirect(route('articles.index'));

        $this->assertDatabaseMissing('dc_article_read', [
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Read tracking', false)
            ->assertSee('Unread', false);
    }

    public function test_article_list_shows_twenty_word_teaser(): void
    {
        $words = [];
        for ($i = 1; $i <= 25; $i++) {
            $words[] = 'alpha'.$i;
        }

        $user = User::factory()->create();
        Article::factory()->create([
            'title' => 'Teaser article',
            'body_html' => '<p>'.implode(' ', $words).'</p>',
        ]);

        $expected = implode(' ', array_slice($words, 0, 20)).'...';

        $this->actingAs($user)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee($expected, false)
            ->assertDontSee('alpha21', false);
    }

    public function test_default_thumbnail_setting_is_used_when_article_has_none(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtManager()->create();

        $file = UploadedFile::fake()->image('default-thumb.jpg', 120, 120);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsFormPayload([
                'article_default_thumbnail_upload' => $file,
            ]))
            ->assertRedirect(route('admin.settings.edit'));

        $path = app(ArticleSettings::class)->defaultThumbnailPath();
        $this->assertNotNull($path);
        $this->assertStringContainsString('articles/thumbnails/', $path);

        $user = User::factory()->create();
        Article::factory()->create([
            'title' => 'No thumb',
            'thumbnail_path' => null,
            'body_html' => '<p>Hi</p>',
        ]);

        $this->actingAs($user)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('No thumb', false)
            ->assertSee('/storage/articles/thumbnails/', false);
    }

    public function test_body_image_upload_rejects_files_over_five_mb(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtManager()->create();
        $tooBig = UploadedFile::fake()->create('huge.jpg', 5121, 'image/jpeg');

        $this->actingAs($admin)
            ->postJson(route('admin.articles.images.store'), ['file' => $tooBig])
            ->assertStatus(422);
    }

    public function test_body_image_upload_accepts_image_under_five_mb(): void
    {
        Storage::fake('public');
        $admin = User::factory()->districtManager()->create();
        $ok = UploadedFile::fake()->image('pic.png', 40, 40);

        $response = $this->actingAs($admin)
            ->postJson(route('admin.articles.images.store'), ['file' => $ok])
            ->assertOk()
            ->assertJsonStructure(['location', 'path']);

        $this->assertStringContainsString('/storage/articles/body/', $response->json('location'));
    }

    public function test_drafts_are_hidden_from_readers(): void
    {
        $user = User::factory()->create();
        Article::factory()->draft()->create(['title' => 'Hidden draft']);

        $this->actingAs($user)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertDontSee('Hidden draft', false);
    }

    public function test_admin_articles_index_requires_district_access(): void
    {
        $user = User::factory()->create(['is_district_admin' => false]);

        $this->actingAs($user)
            ->get(route('admin.articles.index'))
            ->assertForbidden();
    }

    public function test_safe_html_allows_uploaded_article_images_only(): void
    {
        $safe = app(SafeHtml::class);
        $html = $safe->sanitizeArticle(
            '<p>x</p><img src="/storage/articles/body/a.jpg" class="dc-img-center" alt="a">'
            .'<img src="https://cdn.example/x.png" alt="bad">',
        );

        $this->assertStringContainsString('/storage/articles/body/a.jpg', $html);
        $this->assertStringNotContainsString('cdn.example', $html);
    }

    public function test_paste_cleaner_service_matches_unit_expectations(): void
    {
        $clean = app(HtmlPasteCleaner::class)->clean('<p class="MsoNormal">Hi</p>');
        $this->assertStringContainsString('Hi', $clean);
        $this->assertStringNotContainsString('MsoNormal', $clean);
    }

    public function test_admin_form_includes_paste_cleanup_and_image_upload_hooks(): void
    {
        $admin = User::factory()->districtManager()->create();

        $html = $this->actingAs($admin)
            ->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('dc-clean-paste', false)
            ->assertSee('paste_preprocess', false)
            ->assertSee('images_upload_handler', false)
            ->assertSee('All users', false)
            ->assertSee('Specific roles', false)
            ->getContent();

        $this->assertStringContainsString('admin/articles/images', str_replace('\\/', '/', $html));
    }
}
