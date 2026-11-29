<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class WeeklyPlanFactory extends Factory
{
    protected $model = WeeklyPlan::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(),
            'status' => WeeklyPlan::STATUS_DRAFT,
        ];
    }
}
