<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => Role::VanHanh,
            'is_active' => true,
            'password' => 'mat-khau-test-1',
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(fn () => [
            'role' => $role,
            'owner_id' => $role === Role::ChuNha ? Owner::factory() : null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
