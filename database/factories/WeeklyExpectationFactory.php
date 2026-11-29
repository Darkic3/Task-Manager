<?php

namespace Database\Factories;

use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class WeeklyExpectationFactory extends Factory
{
    protected $model = WeeklyExpectation::class;

    public function definition(): array
    {
        return [
            'weekly_plan_id' => WeeklyPlan::factory(),
            'title' => 'Study',
            'category' => null,
            'metric_type' => WeeklyExpectation::METRIC_DURATION,
            'target_value' => 1260,
            'unit' => 'minutes',
            'sort_order' => 0,
        ];
    }
}
