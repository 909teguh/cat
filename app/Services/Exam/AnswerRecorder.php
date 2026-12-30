<?php

namespace App\Services\Exam;

use App\Data\AnswerResult;
use App\Enums\ActivityEvent;
use App\Exceptions\AnswerRejectedException;
use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;
use Illuminate\Support\Facades\DB;

class AnswerRecorder
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function record(
        Enrollment $enrollment,
        int $enrollmentQuestionId,
        ?string $optionKey,
        int $revision,
    ): AnswerResult {
        if ($revision < 1) {
            throw AnswerRejectedException::invalidOption();
        }

        return DB::transaction(function () use ($enrollment, $enrollmentQuestionId, $optionKey, $revision): AnswerResult {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            $this->assertAcceptingAnswers($locked);

            $question = EnrollmentQuestion::query()
                ->where('enrollment_id', $locked->getKey())
                ->whereKey($enrollmentQuestionId)
                ->lockForUpdate()
                ->first();

            if (! $question instanceof EnrollmentQuestion) {
                throw AnswerRejectedException::invalidQuestion();
            }

            $now = now();
            $remaining = $locked->remainingSeconds($now);

            if ($revision <= $question->revision) {
                return new AnswerResult(
                    accepted: false,
                    stale: true,
                    selectedOptionKey: $question->selectedKey(),
                    revision: $question->revision,
                    remainingSeconds: $remaining,
                    serverNow: $now->toIso8601String(),
                );
            }

            $option = $question->optionByKey($optionKey);

            if ($optionKey !== null && $option === null) {
                throw AnswerRejectedException::invalidOption();
            }

            $previousKey = $question->selectedKey();

            $question->forceFill([
                'selected_option_id' => $option['bank_option_id'] ?? null,
                'revision' => $revision,
                'answered_at' => $option === null ? null : $now,
            ])->save();

            $this->activityLogger->log($locked, ActivityEvent::AnswerChanged, [
                'enrollment_question_id' => $question->getKey(),
                'question_id' => $question->question_id,
                'from' => $previousKey,
                'to' => $optionKey,
                'revision' => $revision,
            ]);

            return new AnswerResult(
                accepted: true,
                stale: false,
                selectedOptionKey: $optionKey,
                revision: $revision,
                remainingSeconds: $remaining,
                serverNow: $now->toIso8601String(),
            );
        });
    }

    public function setFlag(Enrollment $enrollment, int $enrollmentQuestionId, bool $flagged): bool
    {
        return DB::transaction(function () use ($enrollment, $enrollmentQuestionId, $flagged): bool {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            $this->assertAcceptingAnswers($locked);

            $question = EnrollmentQuestion::query()
                ->where('enrollment_id', $locked->getKey())
                ->whereKey($enrollmentQuestionId)
                ->lockForUpdate()
                ->first();

            if (! $question instanceof EnrollmentQuestion) {
                throw AnswerRejectedException::invalidQuestion();
            }

            $question->update(['is_flagged' => $flagged]);

            return $flagged;
        });
    }

    private function assertAcceptingAnswers(Enrollment $enrollment): void
    {
        if ($enrollment->isSubmitted()) {
            throw AnswerRejectedException::alreadySubmitted();
        }

        if ($enrollment->deadline_at === null || $enrollment->isExpired()) {
            throw AnswerRejectedException::deadlinePassed();
        }
    }
}
