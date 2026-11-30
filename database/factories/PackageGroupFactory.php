<?php

namespace Database\Factories;

use App\Models\PackageCategory;
use App\Models\PackageGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackageGroup>
 */
class PackageGroupFactory extends Factory
{
    protected $model = PackageGroup::class;

    public function definition(): array
    {
        return [
            'package_category_id' => PackageCategory::factory(),
            'name' => 'Group '.fake()->unique()->words(2, true),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
