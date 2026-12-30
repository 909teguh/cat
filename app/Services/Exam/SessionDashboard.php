<?php

namespace App\Services\Exam;

use App\Models\Enrollment;
use App\Models\ExamSession;

class SessionDashboard
{
    public function __construct(
        private readonly ScoreCalculator $scoreCalculator,
    ) {}

    /**
     * @return array{session: ExamSession, rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function forSession(ExamSession $session): array
    {
        $session->loadMissing([
            'exam',
            'enrollments.participant',
            'enrollments.questions',
        ]);

        $summary = [
            'total' => $session->enrollments->count(),
            'not_logged_in' => 0,
            'logged_in_not_started' => 0,
            'in_progress' => 0,
            'submitted' => 0,
        ];

        $rows = $session->enrollments->map(function (Enrollment $enrollment) use (&$summary): array {
            $state = $this->state($enrollment);
            $summary[$state]++;

            $questions = $enrollment->questions;
            $answeredCount = $questions->filter(fn ($question): bool => $question->selected_option_id !== null)->count();
            $score = null;

            if ($enrollment->isSubmitted()) {
                $score = $enrollment->score;
            } elseif ($enrollment->hasStarted()) {
                $score = $this->scoreCalculator->calculate($enrollment, $questions)['score'];
            }

            return [
                'enrollment_id' => $enrollment->getKey(),
                'nip' => $enrollment->participant->nip,
                'name' => $enrollment->participant->name,
                'state' => $state,
                'state_label' => $this->stateLabel($state),
                'device_id' => $enrollment->device_id,
                'answered_count' => $answeredCount,
                'question_count' => $questions->count(),
                'remaining_seconds' => $enrollment->hasStarted() && ! $enrollment->isSubmitted()
                    ? $enrollment->remainingSeconds()
                    : null,
                'score' => $score,
                'passed' => $enrollment->isSubmitted() ? $enrollment->passed : null,
                'extra_minutes' => $enrollment->extra_minutes,
                'submitted_at' => $enrollment->submitted_at,
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            'session' => $session,
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    private function state(Enrollment $enrollment): string
    {
        if ($enrollment->isSubmitted()) {
            return 'submitted';
        }

        if ($enrollment->hasStarted()) {
            return 'in_progress';
        }

        return $enrollment->device_id === null ? 'not_logged_in' : 'logged_in_not_started';
    }

    private function stateLabel(string $state): string
    {
        return match ($state) {
            'submitted' => 'Selesai',
            'in_progress' => 'Sedang mengerjakan',
            'logged_in_not_started' => 'Sudah login, belum mulai',
            default => 'Belum login',
        };
    }
}
