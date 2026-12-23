<?php

namespace Database\Factories;

use App\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Owner> */
class OwnerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'residence' => 'Hà Nội',
            'phone' => '0900000000',
        ];
    }
}
