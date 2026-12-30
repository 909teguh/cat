<?php

namespace App\Http\Controllers\Participant;

use App\Enums\ActivityEvent;
use App\Exceptions\AnswerRejectedException;
use App\Http\Controllers\Controller;
use App\Services\Exam\ActivityLogger;
use App\Services\Exam\AnswerRecorder;
use App\Services\Exam\CurrentEnrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ExamAnswerController extends Controller
{
    public function __construct(
        private readonly CurrentEnrollment $currentEnrollment,
    ) {}

    public function answer(Request $request, AnswerRecorder $recorder): JsonResponse
    {
        $enrollment = $this->currentEnrollment->resolve();

        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'option_key' => ['nullable', 'string', Rule::in(['A', 'B', 'C', 'D', 'E'])],
            'revision' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $result = $recorder->record(
                $enrollment,
                (int) $data['question_id'],
                $data['option_key'] ?? null,
                (int) $data['revision'],
            );
        } catch (AnswerRejectedException $exception) {
            return $this->rejection($exception);
        }

        return response()->json($result->toArray());
    }

    public function flag(Request $request, AnswerRecorder $recorder): JsonResponse
    {
        $enrollment = $this->currentEnrollment->resolve();

        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'is_flagged' => ['required', 'boolean'],
        ]);

        try {
            $flagged = $recorder->setFlag(
                $enrollment,
                (int) $data['question_id'],
                (bool) $data['is_flagged'],
            );
        } catch (AnswerRejectedException $exception) {
            return $this->rejection($exception);
        }

        return response()->json(['is_flagged' => $flagged]);
    }

    public function log(Request $request, ActivityLogger $logger): Response
    {
        $enrollment = $this->currentEnrollment->resolve();

        $data = $request->validate([
            'event' => ['required', Rule::in(['tab_switch'])],
            'question_id' => ['nullable', 'integer'],
            'position' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! $enrollment->isSubmitted()) {
            $logger->log($enrollment, ActivityEvent::TabSwitch, array_filter([
                'question_id' => $data['question_id'] ?? null,
                'position' => $data['position'] ?? null,
            ]));
        }

        return response()->noContent();
    }

    public function status(): JsonResponse
    {
        $enrollment = $this->currentEnrollment->resolve();
        $enrollment->refresh();
        $enrollment->load('questions');

        return response()->json([
            'remaining_seconds' => $enrollment->remainingSeconds(),
            'server_now' => now()->toIso8601String(),
            'deadline_at' => $enrollment->deadline_at?->toIso8601String(),
            'submitted' => $enrollment->isSubmitted(),
            'started' => $enrollment->hasStarted(),
            'redirect' => $enrollment->isSubmitted() ? route('participant.result', absolute: false) : null,
            'questions' => $enrollment->questions->map(fn ($question): array => [
                'id' => $question->getKey(),
                'position' => $question->position,
                'revision' => $question->revision,
                'answered' => $question->selected_option_id !== null,
            ])->values()->all(),
        ]);
    }

    private function rejection(AnswerRejectedException $exception): JsonResponse
    {
        $status = in_array($exception->reason, ['deadline_passed', 'submitted'], true) ? 409 : 422;

        return response()->json([
            'message' => $exception->getMessage(),
            'reason' => $exception->reason,
            'submitted' => $exception->reason === 'submitted',
            'redirect' => $exception->reason === 'submitted' ? route('participant.result', absolute: false) : null,
        ], $status);
    }
}
