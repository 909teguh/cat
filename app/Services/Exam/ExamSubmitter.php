<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;
use Illuminate\Support\Facades\DB;

class ExamSubmitter
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly ScoreCalculator $scoreCalculator,
    ) {}

    public function submit(Enrollment $enrollment, string $trigger = 'manual'): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $trigger): Enrollment {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isSubmitted()) {
                return $locked->refresh()->load(['examSession.exam', 'participant']);
            }

            $questions = EnrollmentQuestion::query()
                ->where('enrollment_id', $locked->getKey())
                ->orderBy('position')
                ->get();

            $result = $this->scoreCalculator->calculate($locked, $questions);
            $submittedAt = now();

            $locked->forceFill([
                'submitted_at' => $submittedAt,
                'score' => $result['score'],
                'category_scores' => $result['category_scores'],
                'passed' => $result['passed'],
                'status' => EnrollmentStatus::Submitted,
            ])->save();

            $this->activityLogger->log(
                $locked,
                $trigger === 'auto' ? ActivityEvent::AutoSubmitted : ActivityEvent::Submitted,
                [
                    'trigger' => $trigger,
                    'score' => $result['score'],
                    'passed' => $result['passed'],
                ],
            );

            return $locked->refresh()->load(['examSession.exam', 'participant']);
        });
    }
}
