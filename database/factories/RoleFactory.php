<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'scope' => 'school',
            'can_complete_own' => true,
            'can_view_school_status' => false,
            'can_create_school_tasks' => false,
            'description' => null,
            'is_active' => true,
        ];
    }

    public function schoolViewer(): static
    {
        return $this->state(fn () => [
            'can_view_school_status' => true,
        ]);
    }

    public function schoolTaskCreator(): static
    {
        return $this->state(fn () => [
            'can_view_school_status' => true,
            'can_create_school_tasks' => true,
        ]);
    }

    public function district(): static
    {
        return $this->state(fn () => [
            'scope' => 'district',
        ]);
    }
}
