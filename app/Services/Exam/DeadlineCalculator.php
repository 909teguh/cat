<?php

namespace App\Services\Exam;

use App\Data\ExamTypeSettings;
use App\Models\Exam;
use App\Models\ExamSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class DeadlineCalculator
{
    public function initial(
        CarbonInterface $startedAt,
        ExamSession $session,
        Exam $exam,
        ExamTypeSettings $settings,
    ): CarbonImmutable {
        $start = CarbonImmutable::instance($startedAt);
        $deadline = $start->addMinutes($exam->duration_minutes);

        if (! $settings->lateFullDuration) {
            $closesAt = CarbonImmutable::instance($session->closes_at);

            if ($deadline->greaterThan($closesAt)) {
                $deadline = $closesAt;
            }
        }

        return $deadline;
    }
}
