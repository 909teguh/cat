<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_type_id' => ExamType::factory(),
            'name' => 'Ujian '.fake()->unique()->word(),
            'duration_minutes' => 60,
            'passing_grade' => 60,
        ];
    }
}
