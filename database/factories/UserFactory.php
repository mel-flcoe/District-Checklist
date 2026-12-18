<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => strtolower(fake()->unique()->safeEmail()),
            'display_name' => "{$first} {$last}",
            'title' => null,
            'is_disabled' => false,
            'is_district_manager' => false,
            'is_district_admin' => false,
            'is_district_view' => false,
        ];
    }

    public function districtManager(): static
    {
        return $this->state(fn () => [
            'is_district_manager' => true,
            'is_district_view' => false,
        ]);
    }

    public function districtAdmin(): static
    {
        return $this->state(fn () => [
            'is_district_admin' => true,
            'is_district_view' => false,
        ]);
    }

    public function districtView(): static
    {
        return $this->state(fn () => [
            'is_district_manager' => false,
            'is_district_admin' => false,
            'is_district_view' => true,
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn () => [
            'is_disabled' => true,
        ]);
    }
}
