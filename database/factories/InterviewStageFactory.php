<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AdmissionPeriod;
use App\Models\InterviewStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewStage> */
class InterviewStageFactory extends Factory
{
    protected $model = InterviewStage::class;

    public function definition(): array
    {
        return [
            'admission_period_id' => AdmissionPeriod::factory(),
            'code' => fake()->unique()->lexify('STAGE_?'),
            'title' => fake()->words(2, true),
            'stage_order' => fake()->numberBetween(1, 3),
            'program_scope' => 'ALL',
            'required_role' => 'interviewer_stage_1',
            'is_active' => true,
        ];
    }
}
