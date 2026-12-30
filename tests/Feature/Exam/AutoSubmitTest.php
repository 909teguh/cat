<?php

use App\Enums\ActivityEvent;
use App\Enums\EnrollmentStatus;
use App\Services\Exam\AnswerRecorder;
use App\Services\Exam\ExamSubmitter;
use Illuminate\Support\Facades\Date;

afterEach(function () {
    Date::setTestNow();
});

test('rule 8: scheduler auto-submits expired enrollments without any browser request', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario([
        'question_count' => 2,
        'composition_count' => 2,
        'duration_minutes' => 10,
        'weight' => 1,
        'passing_grade' => 1,
    ]);
    $enrollment = startEnrollment($scenario['session']);
    $item = $enrollment->questions()->firstOrFail();
    app(AnswerRecorder::class)->record($enrollment, $item->getKey(), $item->correctOption()['key'], 1);

    Date::setTestNow('2026-12-28 10:10:00');
    $this->artisan('exams:auto-submit')->assertSuccessful();

    $fresh = $enrollment->fresh();

    expect($fresh->status)->toBe(EnrollmentStatus::Submitted)
        ->and($fresh->submitted_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 10:10:00')
        ->and((float) $fresh->score)->toBe(1.0)
        ->and($fresh->passed)->toBeTrue()
        ->and($fresh->activityLogs()->where('event', ActivityEvent::AutoSubmitted)->count())->toBe(1);
});

test('rule 8 and 9: scheduler ignores enrollments not yet due and does not duplicate manual submission', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 10]);
    $enrollment = startEnrollment($scenario['session']);

    Date::setTestNow('2026-12-28 10:09:59');
    $this->artisan('exams:auto-submit')->assertSuccessful();

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::InProgress);

    Date::setTestNow('2026-12-28 10:10:00');
    app(ExamSubmitter::class)->submit($enrollment, 'manual');
    $this->artisan('exams:auto-submit')->assertSuccessful();

    $fresh = $enrollment->fresh();

    expect($fresh->status)->toBe(EnrollmentStatus::Submitted)
        ->and($fresh->activityLogs()->where('event', ActivityEvent::Submitted)->count())->toBe(1)
        ->and($fresh->activityLogs()->where('event', ActivityEvent::AutoSubmitted)->count())->toBe(0);
});
