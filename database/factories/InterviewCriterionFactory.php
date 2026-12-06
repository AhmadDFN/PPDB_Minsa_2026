<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InterviewCriterion;
use App\Models\InterviewStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewCriterion> */
class InterviewCriterionFactory extends Factory
{
    protected $model = InterviewCriterion::class;

    public function definition(): array
    {
        return [
            'interview_stage_id' => InterviewStage::factory(),
            'title' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'max_score' => 100,
            'sort_order' => fake()->numberBetween(1, 10),
            'is_active' => true,
        ];
    }
}
