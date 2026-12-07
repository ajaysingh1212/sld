<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return ['actor_id' => User::factory(), 'action' => 'Created', 'subject_type' => User::class, 'subject_id' => 1, 'description' => 'Created user', 'before' => null, 'after' => ['name' => 'Example']];
    }
}
