<?php

namespace App\Http\Controllers\Participant;

use App\Exceptions\AnswerRejectedException;
use App\Http\Controllers\Controller;
use App\Services\Exam\CurrentEnrollment;
use App\Services\Exam\ExamSubmitter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExamAttemptController extends Controller
{
    public function __construct(
        private readonly CurrentEnrollment $currentEnrollment,
    ) {}

    public function submit(Request $request, ExamSubmitter $submitter): JsonResponse
    {
        $enrollment = $this->currentEnrollment->resolve();
        $enrollment->refresh();

        $data = $request->validate([
            'trigger' => ['required', Rule::in(['manual', 'auto'])],
        ]);

        if ($enrollment->isSubmitted()) {
            return response()->json([
                'redirect' => route('participant.result', absolute: false),
            ]);
        }

        $trigger = (string) $data['trigger'];

        if ($trigger === 'auto' && ! $enrollment->isExpired()) {
            return response()->json([
                'message' => 'Waktu ujian belum habis.',
                'not_due' => true,
                'remaining_seconds' => $enrollment->remainingSeconds(),
                'server_now' => now()->toIso8601String(),
            ], 409);
        }

        try {
            $submitter->submit($enrollment, $trigger);
        } catch (AnswerRejectedException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'redirect' => route('participant.result', absolute: false),
        ]);
    }
}
