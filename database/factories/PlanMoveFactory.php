<?php

namespace Database\Factories;

use App\Models\PlanItem;
use App\Models\PlanMove;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanMoveFactory extends Factory
{
    protected $model = PlanMove::class;

    public function definition(): array
    {
        return [
            'plan_item_id' => PlanItem::factory(),
            'from_date' => today()->subDay()->toDateString(),
            'to_date' => today()->toDateString(),
            'from_period' => 'morning',
            'to_period' => 'evening',
            'move_type' => PlanMove::TYPE_MOVE,
            'reason' => null,
        ];
    }
}
