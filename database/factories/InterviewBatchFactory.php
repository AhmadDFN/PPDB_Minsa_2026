<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewBatch> */
class InterviewBatchFactory extends Factory
{
    protected $model = InterviewBatch::class;

    public function definition(): array
    {
        return [
            'admission_period_id' => AdmissionPeriod::factory(),
            'batch_number' => fake()->numberBetween(1, 10),
            'title' => 'Gelombang '.fake()->numberBetween(1, 10),
            'interview_date' => fake()->dateTimeBetween('+1 day', '+30 days'),
            'start_time' => '08:00',
            'end_time' => '12:00',
            'quota' => 70,
            'sequence_start' => 1,
            'sequence_end' => 70,
            'is_active' => true,
        ];
    }
}
