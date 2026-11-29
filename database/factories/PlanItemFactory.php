<?php

namespace Database\Factories;

use App\Models\PlanItem;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanItemFactory extends Factory
{
    protected $model = PlanItem::class;

    public function definition(): array
    {
        return [
            'weekly_plan_id' => WeeklyPlan::factory(),
            'user_id' => User::factory(),
            'task_id' => null,
            'title' => $this->faker->sentence(4),
            'date' => today()->toDateString(),
            'period' => null,
            'expected_minutes' => null,
            'expected_quantity' => null,
            'quantity_unit' => null,
            'sort_order' => 0,
            'decision_status' => PlanItem::DECISION_PENDING,
        ];
    }
}
