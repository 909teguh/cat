<?php

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamSession>
 */
class ExamSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'name' => 'Sesi '.fake()->unique()->numberBetween(1, 9999),
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHours(2),
            'pin' => '123456',
            'status' => SessionStatus::Draft,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SessionStatus::Active,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SessionStatus::Closed,
        ]);
    }
}
