<?php

namespace App\Services\Exam;

use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;

class ExamPayloadBuilder
{
    /**
     * Build the participant-safe payload. Never include answer keys, weights, or scores.
     *
     * @return array<string, mixed>
     */
    public function forEnrollment(Enrollment $enrollment): array
    {
        $enrollment->loadMissing('questions');

        return [
            'enrollment_id' => $enrollment->getKey(),
            'storage_key' => 'cat-exam-'.$enrollment->getKey(),
            'server_now' => now()->toIso8601String(),
            'remaining_seconds' => $enrollment->remainingSeconds(),
            'deadline_at' => $enrollment->deadline_at?->toIso8601String(),
            'questions' => $enrollment->questions->map(function (EnrollmentQuestion $question): array {
                $snapshot = $question->snapshot ?? [];
                $imagePath = $snapshot['image_path'] ?? null;
                $options = $snapshot['options'] ?? [];
                $options = is_array($options) ? $options : [];

                return [
                    'id' => $question->getKey(),
                    'position' => $question->position,
                    'body' => (string) ($snapshot['body'] ?? ''),
                    'image_url' => filled($imagePath) ? asset('storage/'.ltrim((string) $imagePath, '/')) : null,
                    'options' => collect($options)
                        ->filter(fn (mixed $option): bool => is_array($option))
                        ->map(fn (array $option): array => [
                            'key' => (string) ($option['key'] ?? ''),
                            'body' => (string) ($option['body'] ?? ''),
                        ])->values()->all(),
                    'selected_key' => $question->selectedKey(),
                    'is_flagged' => (bool) $question->is_flagged,
                    'revision' => (int) $question->revision,
                ];
            })->values()->all(),
            'endpoints' => [
                'answer' => route('participant.exam.answer', absolute: false),
                'flag' => route('participant.exam.flag', absolute: false),
                'log' => route('participant.exam.log', absolute: false),
                'status' => route('participant.exam.status', absolute: false),
                'submit' => route('participant.exam.submit', absolute: false),
                'result' => route('participant.result', absolute: false),
                'login' => route('participant.login', absolute: false),
            ],
        ];
    }
}
