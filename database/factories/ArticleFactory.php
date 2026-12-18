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
            'audience_role_id' => null,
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
        return $this->state(function () use ($role) {
            $role ??= Role::factory()->create();

            return [
                'audience' => Article::AUDIENCE_ROLE,
                'audience_role_id' => $role->id,
            ];
        });
    }
}
