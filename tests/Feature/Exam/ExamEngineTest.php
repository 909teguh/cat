<?php

use App\Enums\ActivityEvent;
use App\Enums\QuestionDifficulty;
use App\Enums\SessionStatus;
use App\Exceptions\AnswerRejectedException;
use App\Exceptions\InsufficientQuestionStockException;
use App\Models\Category;
use App\Models\Exam;
use App\Models\ExamComposition;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use App\Services\Exam\AnswerRecorder;
use App\Services\Exam\ExamStarter;
use App\Services\Exam\ExamSubmitter;
use App\Services\Exam\QuestionAllocator;
use App\Services\Exam\SessionActivator;
use App\Services\Exam\TimeExtender;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

afterEach(function () {
    Date::setTestNow();
});

test('rule 4: starting creates a random package once and refresh does not change it', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 8, 'composition_count' => 4]);
    $first = startEnrollment($scenario['session'], 'device-a');
    $second = startEnrollment($scenario['session'], 'device-b');

    $firstPackage = $first->questions()->get();
    $secondPackage = $second->questions()->get();

    expect($firstPackage)->toHaveCount(4)
        ->and($firstPackage->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($firstPackage->pluck('question_id')->unique())->toHaveCount(4);

    foreach ($firstPackage as $item) {
        expect($item->snapshot['options'])->toHaveCount(5)
            ->and(collect($item->snapshot['options'])->pluck('key')->all())->toBe(['A', 'B', 'C', 'D', 'E'])
            ->and(collect($item->snapshot['options'])->where('is_correct', true))->toHaveCount(1)
            ->and($item->selected_option_id)->toBeNull();
    }

    $before = $firstPackage->map(fn ($item) => [$item->getKey(), $item->question_id, $item->position, $item->snapshot])->all();

    $restarted = app(ExamStarter::class)->start($first, 'device-a');
    $after = $restarted->questions()->get()->map(fn ($item) => [$item->getKey(), $item->question_id, $item->position, $item->snapshot])->all();

    expect($after)->toBe($before);

    $firstIds = $firstPackage->pluck('question_id')->all();
    $secondIds = $secondPackage->pluck('question_id')->all();
    $firstOrder = $firstPackage->pluck('question_id')->all();
    $secondOrder = $secondPackage->pluck('question_id')->all();

    expect($firstIds !== $secondIds || $firstOrder !== $secondOrder)->toBeTrue();
});

test('rule 4: snapshot contains sanitized body and exact composition count', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 5, 'composition_count' => 2, 'weight' => 1.5]);
    $enrollment = startEnrollment($scenario['session']);
    $items = $enrollment->questions()->get();

    expect($items)->toHaveCount(2);

    foreach ($items as $item) {
        expect($item->snapshot['weight'])->toBe('1.50')
            ->and($item->snapshot['body'])->not->toContain('<script');
    }
});

test('rule 5: session activation fails when active stock cannot satisfy composition or overlapping composition', function () {
    $category = Category::factory()->create();

    foreach (range(1, 3) as $i) {
        makeQuestion($category, QuestionDifficulty::Easy);
    }

    makeQuestion($category, QuestionDifficulty::Hard);

    $exam = Exam::factory()->create();
    ExamComposition::factory()->create([
        'exam_id' => $exam->getKey(),
        'category_id' => $category->getKey(),
        'difficulty' => null,
        'question_count' => 3,
        'weight' => 1,
    ]);
    ExamComposition::factory()->create([
        'exam_id' => $exam->getKey(),
        'category_id' => $category->getKey(),
        'difficulty' => QuestionDifficulty::Easy,
        'question_count' => 2,
        'weight' => 1,
    ]);
    $session = ExamSession::factory()->create([
        'exam_id' => $exam->getKey(),
        'status' => SessionStatus::Draft,
        'opens_at' => now()->subHour(),
        'closes_at' => now()->addHour(),
    ]);

    expect(fn () => app(SessionActivator::class)->activate($session))
        ->toThrow(ValidationException::class);

    expect($session->fresh()->status)->toBe(SessionStatus::Draft);

    makeQuestion($category, QuestionDifficulty::Easy);

    $activated = app(SessionActivator::class)->activate($session);

    expect($activated->status)->toBe(SessionStatus::Active);
});

test('rule 5: inactive questions do not count toward stock', function () {
    $category = Category::factory()->create();

    foreach (range(1, 3) as $i) {
        $question = makeQuestion($category);
        $question->update(['is_active' => false]);
    }

    $exam = Exam::factory()->create();
    ExamComposition::factory()->create([
        'exam_id' => $exam->getKey(),
        'category_id' => $category->getKey(),
        'question_count' => 2,
        'weight' => 1,
    ]);
    $session = ExamSession::factory()->create([
        'exam_id' => $exam->getKey(),
        'status' => SessionStatus::Draft,
        'opens_at' => now()->subHour(),
        'closes_at' => now()->addHour(),
    ]);

    expect(fn () => app(SessionActivator::class)->activate($session))->toThrow(ValidationException::class);
    expect(fn () => app(QuestionAllocator::class)->allocate($exam->compositions, collect()))
        ->toThrow(InsufficientQuestionStockException::class);
});

test('rule 6: deadline is start plus duration plus extra minutes and late participants get full duration', function () {
    Date::setTestNow('2026-12-28 10:04:00');
    $scenario = makeExamScenario([
        'duration_minutes' => 60,
        'opens_at' => now()->subHour(),
        'closes_at' => now()->addMinute(),
        'settings' => ['late_full_duration' => true],
    ]);

    $enrollment = startEnrollment($scenario['session']);
    $admin = User::factory()->admin()->create();

    expect($enrollment->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 11:04:00');

    $extended = app(TimeExtender::class)->extend($enrollment, 15, 'Gangguan listrik', $admin);

    expect($extended->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 11:19:00')
        ->and($extended->extra_minutes)->toBe(15)
        ->and($extended->activityLogs()->where('event', ActivityEvent::TimeAdded)->count())->toBe(1);
});

test('rule 6: late policy can cap deadline at session close when configured', function () {
    Date::setTestNow('2026-12-28 10:04:00');
    $scenario = makeExamScenario([
        'duration_minutes' => 60,
        'opens_at' => now()->subHour(),
        'closes_at' => now()->addMinute(),
        'settings' => ['late_full_duration' => false],
    ]);
    $enrollment = startEnrollment($scenario['session']);
    $admin = User::factory()->admin()->create();

    expect($enrollment->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 10:05:00');

    $extended = app(TimeExtender::class)->extend($enrollment, 15, 'Kompensasi', $admin);
    expect($extended->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 10:20:00');
});

test('rule 6: extension requires a reason', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario();
    $enrollment = startEnrollment($scenario['session']);
    $admin = User::factory()->admin()->create();

    expect(fn () => app(TimeExtender::class)->extend($enrollment, 5, '   ', $admin))
        ->toThrow(ValidationException::class);
});

test('rule 7: answers persist, stale revisions are ignored, and later revisions replace them', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $enrollment = startEnrollment($scenario['session']);
    $recorder = app(AnswerRecorder::class);
    $item = $enrollment->questions()->firstOrFail();
    $correct = $item->correctOption();
    $wrong = collect($item->snapshot['options'])->firstWhere('key', '!=', $correct['key']);

    $first = $recorder->record($enrollment, $item->getKey(), $correct['key'], 1);

    expect($first->accepted)->toBeTrue()
        ->and($item->fresh()->selectedKey())->toBe($correct['key'])
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::AnswerChanged)->count())->toBe(1);

    $stale = $recorder->record($enrollment, $item->getKey(), $wrong['key'], 1);

    expect($stale->accepted)->toBeFalse()
        ->and($stale->stale)->toBeTrue()
        ->and($stale->selectedOptionKey)->toBe($correct['key'])
        ->and($item->fresh()->selectedKey())->toBe($correct['key']);

    $second = $recorder->record($enrollment, $item->getKey(), $wrong['key'], 2);

    expect($second->accepted)->toBeTrue()
        ->and($item->fresh()->selectedKey())->toBe($wrong['key'])
        ->and($item->fresh()->revision)->toBe(2)
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::AnswerChanged)->count())->toBe(2);
});

test('rule 7: server rejects answers at or after deadline and after submit', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 10]);
    $enrollment = startEnrollment($scenario['session']);
    $item = $enrollment->questions()->firstOrFail();
    $correct = $item->correctOption();

    Date::setTestNow('2026-12-28 10:10:00');

    expect(fn () => app(AnswerRecorder::class)->record($enrollment, $item->getKey(), $correct['key'], 1))
        ->toThrow(AnswerRejectedException::class);

    Date::setTestNow('2026-12-28 10:05:00');
    $enrollment = startEnrollment($scenario['session'], 'device-2');
    $item = $enrollment->questions()->firstOrFail();
    app(ExamSubmitter::class)->submit($enrollment, 'manual');

    expect(fn () => app(AnswerRecorder::class)->record($enrollment, $item->getKey(), $item->correctOption()['key'], 1))
        ->toThrow(AnswerRejectedException::class);
});

test('rule 9: submit is idempotent and logs only once', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $enrollment = startEnrollment($scenario['session']);
    $submitter = app(ExamSubmitter::class);

    $first = $submitter->submit($enrollment, 'manual');
    $submittedAt = $first->submitted_at;
    $second = $submitter->submit($enrollment, 'manual');
    $auto = $submitter->submit($enrollment, 'auto');

    expect($second->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and($auto->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and($enrollment->activityLogs()->whereIn('event', [ActivityEvent::Submitted, ActivityEvent::AutoSubmitted])->count())->toBe(1);
});

test('rule 10: score equals sum of correct weights, wrong and empty score zero, passing uses threshold', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario([
        'question_count' => 3,
        'composition_count' => 3,
        'weight' => 2,
        'passing_grade' => 4,
    ]);

    $recorder = app(AnswerRecorder::class);
    $first = startEnrollment($scenario['session'], 'device-a');
    $items = $first->questions()->get();
    $q0 = $items[0];
    $q1 = $items[1];
    $q2 = $items[2];
    $record = function ($enrollment, $item, string $key) use ($recorder) {
        $recorder->record($enrollment, $item->getKey(), $key, 1);
    };

    $record($first, $q0, $q0->correctOption()['key']);
    $record($first, $q1, collect($q1->snapshot['options'])->firstWhere('key', '!=', $q1->correctOption()['key'])['key']);
    // q2 remains empty

    $result = app(ExamSubmitter::class)->submit($first, 'manual');

    expect((float) $result->score)->toBe(2.0)
        ->and($result->passed)->toBeFalse()
        ->and($result->category_scores)->toHaveCount(1)
        ->and((float) $result->category_scores[0]['score'])->toBe(2.0);

    $second = startEnrollment($scenario['session'], 'device-b');
    $secondItems = $second->questions()->get();
    $record($second, $secondItems[0], $secondItems[0]->correctOption()['key']);
    $record($second, $secondItems[1], $secondItems[1]->correctOption()['key']);

    $result = app(ExamSubmitter::class)->submit($second, 'manual');

    expect((float) $result->score)->toBe(4.0)
        ->and($result->passed)->toBeTrue();
});

test('rule 11: editing or deactivating bank questions does not change package or result', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'weight' => 1]);
    $enrollment = startEnrollment($scenario['session']);
    $item = $enrollment->questions()->firstOrFail();
    $originalSnapshot = $item->snapshot;
    $originalCorrectKey = $item->correctOption()['key'];

    $question = Question::query()->with('options')->findOrFail($item->question_id);
    $question->update(['body' => '<p>Soal telah dikoreksi</p>', 'is_active' => false]);
    $question->options()->update(['is_correct' => false]);

    foreach (collect($originalSnapshot['options']) as $option) {
        if ($option['is_correct']) {
            $question->options()->whereKey($option['bank_option_id'])->update(['is_correct' => true]);
        }
    }

    $scenario['composition']->update(['weight' => 99]);

    $recorder = app(AnswerRecorder::class);
    $recorder->record($enrollment, $item->getKey(), $originalCorrectKey, 1);

    $freshItem = $item->fresh();
    $result = app(ExamSubmitter::class)->submit($enrollment, 'manual');

    expect($freshItem->snapshot)->toBe($originalSnapshot)
        ->and((float) $result->score)->toBe(1.0);

    $question->update(['body' => '<p>Koreksi lain setelah submit</p>']);
    expect((float) $result->fresh()->score)->toBe(1.0);
});
