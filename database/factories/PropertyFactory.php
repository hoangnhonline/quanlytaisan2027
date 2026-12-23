<?php

namespace Database\Factories;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Models\Owner;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Property> */
class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => Owner::factory(),
            'type' => PropertyType::Nha,
            'name' => 'Nhà phố 2 tầng',
            'address' => 'Dương Đông',
            'area_m2' => 120,
            'desired_term_months' => 36,
            'status' => PropertyStatus::DangQuanLy,
        ];
    }
}
