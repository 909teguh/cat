<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;
use App\Models\Question;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnrollmentQuestion>
 */
class EnrollmentQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'question_id' => Question::factory(),
            'position' => 1,
            'snapshot' => [
                'category' => ['id' => 0, 'name' => 'Umum'],
                'difficulty' => 'medium',
                'body' => '<p>Contoh soal</p>',
                'image_path' => null,
                'weight' => '1.00',
                'options' => [
                    ['key' => 'A', 'bank_option_id' => 1, 'body' => 'Opsi A', 'is_correct' => true],
                    ['key' => 'B', 'bank_option_id' => 2, 'body' => 'Opsi B', 'is_correct' => false],
                ],
            ],
            'selected_option_id' => null,
            'is_flagged' => false,
            'revision' => 0,
            'answered_at' => null,
        ];
    }
}
