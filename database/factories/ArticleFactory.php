<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    protected $model = Article::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body_html' => '<p>'.fake()->paragraph().'</p>',
            'thumbnail_path' => null,
            'audience' => Article::AUDIENCE_ALL,
            'is_published' => true,
            'published_at' => now()->subHour(),
            'created_by_id' => User::factory()->districtAdmin(),
            'updated_by_id' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'is_published' => false,
            'published_at' => null,
        ]);
    }

    public function forRole(?Role $role = null): static
    {
        if ($role !== null) {
            return $this->forRoles($role);
        }

        return $this->state(fn () => [
            'audience' => Article::AUDIENCE_ROLE,
        ])->afterCreating(function (Article $article): void {
            $article->audienceRoles()->sync([Role::factory()->create()->id]);
        });
    }

    public function forRoles(Role ...$roles): static
    {
        return $this->state(fn () => [
            'audience' => Article::AUDIENCE_ROLE,
        ])->afterCreating(function (Article $article) use ($roles): void {
            $article->audienceRoles()->sync(
                collect($roles)->map(fn (Role $role) => $role->id)->all()
            );
        });
    }
}
