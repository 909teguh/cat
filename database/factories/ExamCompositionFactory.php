<?php

namespace Database\Factories;

use App\Enums\QuestionDifficulty;
use App\Models\Category;
use App\Models\Exam;
use App\Models\ExamComposition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamComposition>
 */
class ExamCompositionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'category_id' => Category::factory(),
            'difficulty' => null,
            'question_count' => 1,
            'weight' => 1,
        ];
    }

    public function forDifficulty(QuestionDifficulty $difficulty): static
    {
        return $this->state(fn (array $attributes): array => [
            'difficulty' => $difficulty,
        ]);
    }
}
