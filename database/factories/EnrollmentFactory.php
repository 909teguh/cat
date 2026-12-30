<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Support\TokenGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $token = app(TokenGenerator::class)->token();

        return [
            'exam_session_id' => ExamSession::factory(),
            'participant_id' => Participant::factory(),
            'token' => $token,
            'token_hash' => app(TokenGenerator::class)->hashToken($token),
            'device_id' => null,
            'started_at' => null,
            'extra_minutes' => 0,
            'deadline_at' => null,
            'exam_snapshot' => null,
            'submitted_at' => null,
            'score' => null,
            'category_scores' => null,
            'passed' => null,
            'status' => EnrollmentStatus::NotStarted,
        ];
    }
}
