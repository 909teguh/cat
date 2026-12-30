<?php

use App\Enums\QuestionDifficulty;
use App\Enums\SessionStatus;
use App\Models\Category;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamComposition;
use App\Models\ExamSession;
use App\Models\ExamType;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Services\Exam\ExamStarter;
use App\Services\Exam\SessionActivator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function makeXlsx(array $rows): string
{
    $directory = storage_path('framework/testing');

    if (! is_dir($directory)) {
        mkdir($directory, 0777, true);
    }

    $path = $directory.'/'.uniqid('xlsx-', true).'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);

    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return $path;
}

function makeQuestion(
    Category $category,
    ?QuestionDifficulty $difficulty = null,
    ?array $optionBodies = null,
    string $correctKey = 'A',
): Question {
    $question = Question::factory()->create([
        'category_id' => $category->getKey(),
        'difficulty' => $difficulty ?? QuestionDifficulty::Medium,
    ]);

    $optionBodies ??= ['Pilihan A', 'Pilihan B', 'Pilihan C', 'Pilihan D', 'Pilihan E'];

    foreach ($optionBodies as $index => $body) {
        $key = chr(65 + $index);
        QuestionOption::factory()->create([
            'question_id' => $question->getKey(),
            'body' => $body,
            'is_correct' => $key === strtoupper($correctKey),
        ]);
    }

    return $question->refresh()->load('options');
}

/**
 * @param  array<string, mixed>  $options
 * @return array<string, mixed>
 */
function makeExamScenario(array $options = []): array
{
    $questionCount = (int) ($options['question_count'] ?? 5);
    $difficulty = $options['difficulty'] ?? null;
    $settings = array_merge(config('exam.exam_type_defaults'), $options['settings'] ?? []);

    $examType = ExamType::factory()->create(['settings' => $settings]);
    $category = Category::factory()->create();
    $questions = collect();

    for ($i = 0; $i < $questionCount; $i++) {
        $questions->push(makeQuestion(
            $category,
            $difficulty,
            ["Opsi A {$i}", "Opsi B {$i}", "Opsi C {$i}", "Opsi D {$i}", "Opsi E {$i}"],
            $options['correct_key'] ?? 'A',
        ));
    }

    $exam = Exam::factory()->create([
        'exam_type_id' => $examType->getKey(),
        'duration_minutes' => $options['duration_minutes'] ?? 60,
        'passing_grade' => $options['passing_grade'] ?? 3,
    ]);

    $composition = ExamComposition::factory()->create([
        'exam_id' => $exam->getKey(),
        'category_id' => $category->getKey(),
        'difficulty' => $difficulty,
        'question_count' => $options['composition_count'] ?? $questionCount,
        'weight' => $options['weight'] ?? 1,
    ]);

    $session = ExamSession::factory()->create([
        'exam_id' => $exam->getKey(),
        'opens_at' => $options['opens_at'] ?? now()->subHour(),
        'closes_at' => $options['closes_at'] ?? now()->addHours(2),
        'pin' => $options['pin'] ?? '123456',
        'status' => SessionStatus::Draft,
    ]);

    if ($options['activate'] ?? true) {
        app(SessionActivator::class)->activate($session);
        $session->refresh();
    }

    return [
        'examType' => $examType,
        'category' => $category,
        'questions' => $questions,
        'exam' => $exam->refresh(),
        'composition' => $composition,
        'session' => $session,
    ];
}

function startEnrollment(
    ExamSession $session,
    string $deviceId = 'device-1',
    ?Participant $participant = null,
): Enrollment {
    $participant ??= Participant::factory()->create();

    $enrollment = Enrollment::factory()->create([
        'exam_session_id' => $session->getKey(),
        'participant_id' => $participant->getKey(),
        'device_id' => $deviceId,
    ]);

    return app(ExamStarter::class)->start($enrollment, $deviceId);
}

function actingAsParticipant(
    TestCase $test,
    Enrollment $enrollment,
    string $deviceId = 'device-1',
): void {
    if ($enrollment->device_id === null) {
        $enrollment->forceFill(['device_id' => $deviceId])->save();
    }

    $test->actingAs($enrollment->participant, 'participant')
        ->withCredentials()
        ->withCookie((string) config('exam.device_cookie'), $deviceId)
        ->withSession(['participant.enrollment_id' => $enrollment->getKey()]);
}
