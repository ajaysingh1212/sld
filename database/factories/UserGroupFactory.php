<?php

namespace Database\Factories;

use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserGroup> */
class UserGroupFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->company()];
    }
}
