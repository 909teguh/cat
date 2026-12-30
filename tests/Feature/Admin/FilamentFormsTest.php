<?php

use App\Enums\SessionStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Filament\Resources\ExamSessions\ExamSessionResource;
use App\Filament\Resources\ExamSessions\Pages\CreateExamSession;
use App\Filament\Resources\ExamSessions\Pages\EditExamSession;
use App\Filament\Resources\Participants\Pages\CreateParticipant;
use App\Filament\Resources\Participants\ParticipantResource;
use App\Filament\Resources\Questions\Pages\CreateQuestion;
use App\Filament\Resources\Questions\Pages\EditQuestion;
use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Category;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\ExamType;
use App\Models\Participant;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('creating a participant redirects to participants index unless creating another', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateParticipant::class)
        ->fillForm([
            'nip' => '000000000000000021',
            'name' => 'Peserta Baru',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ParticipantResource::getUrl('index'));

    Livewire::actingAs($admin)
        ->test(CreateParticipant::class)
        ->fillForm([
            'nip' => '000000000000000022',
            'name' => 'Peserta Lain',
        ])
        ->call('createAnother')
        ->assertHasNoFormErrors()
        ->assertNoRedirect();

    expect(Participant::query()->where('nip', '000000000000000021')->exists())->toBeTrue()
        ->and(Participant::query()->where('nip', '000000000000000022')->exists())->toBeTrue();
});

test('admin can create a question with five options and exactly one correct key', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    Livewire::actingAs($admin)
        ->test(CreateQuestion::class)
        ->fillForm([
            'category_id' => $category->getKey(),
            'difficulty' => 'easy',
            'body' => '<p>Soal dari panel?</p>',
            'is_active' => true,
            'options' => [
                ['body' => 'A', 'is_correct' => true],
                ['body' => 'B', 'is_correct' => false],
                ['body' => 'C', 'is_correct' => false],
                ['body' => 'D', 'is_correct' => false],
                ['body' => 'E', 'is_correct' => false],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $question = Question::query()->with('options')->firstOrFail();

    expect($question->options)->toHaveCount(5)
        ->and($question->options->where('is_correct', true))->toHaveCount(1)
        ->and($question->options->firstWhere('is_correct', true)->body)->toBe('A');
});

test('editing a question shows the correct answer toggle and redirects to the questions list', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $question = makeQuestion($category, null, null, 'B');
    $correctOption = $question->options->firstWhere('is_correct', true);

    Livewire::actingAs($admin)
        ->test(EditQuestion::class, ['record' => $question->getRouteKey()])
        ->assertFormSet(function (array $state) use ($correctOption): bool {
            $options = collect($state['options'] ?? []);

            return $options->where('is_correct', true)->count() === 1
                && $options->firstWhere('is_correct', true)['id'] === $correctOption?->getKey();
        })
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(QuestionResource::getUrl('index'));

    expect($question->options()->where('is_correct', true)->count())->toBe(1);
});

test('selecting another correct answer option deactivates the previous one in the question form', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $question = makeQuestion($category, null, null, 'A');
    $secondOption = $question->options->firstWhere('is_correct', false);

    $component = Livewire::actingAs($admin)
        ->test(EditQuestion::class, ['record' => $question->getRouteKey()]);

    $optionsState = $component->get('data.options');
    $secondKey = collect($optionsState)->search(fn (array $option): bool => ($option['id'] ?? null) === $secondOption?->getKey());

    expect($secondKey)->not->toBeFalse();

    $component->set("data.options.{$secondKey}.is_correct", true);

    $options = collect($component->get('data.options'));

    expect($options->where('is_correct', true)->count())->toBe(1)
        ->and($options->firstWhere('is_correct', true)['id'] ?? null)->toBe($secondOption?->getKey());

    $component->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(QuestionResource::getUrl('index'));

    expect($question->options()->where('is_correct', true)->pluck('id')->all())
        ->toBe([$secondOption?->getKey()]);
});

test('question form rejects zero correct options', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    Livewire::actingAs($admin)
        ->test(CreateQuestion::class)
        ->fillForm([
            'category_id' => $category->getKey(),
            'difficulty' => 'easy',
            'body' => '<p>Soal salah?</p>',
            'is_active' => true,
            'options' => [
                ['body' => 'A', 'is_correct' => false],
                ['body' => 'B', 'is_correct' => false],
                ['body' => 'C', 'is_correct' => false],
                ['body' => 'D', 'is_correct' => false],
                ['body' => 'E', 'is_correct' => false],
            ],
        ])
        ->call('create')
        ->assertHasErrors(['data.options']);

    expect(Question::query()->count())->toBe(0);
});

test('admin can create an exam with compositions from panel using exam type defaults', function () {
    $admin = User::factory()->admin()->create();
    $examType = ExamType::factory()->create([
        'settings' => array_merge(config('exam.exam_type_defaults'), [
            'default_duration_minutes' => 45,
            'default_passing_grade' => 70,
        ]),
    ]);
    $category = Category::factory()->create();

    Livewire::actingAs($admin)
        ->test(CreateExam::class)
        ->fillForm([
            'exam_type_id' => $examType->getKey(),
            'name' => 'Ujian Panel',
            'duration_minutes' => 45,
            'passing_grade' => 70,
            'compositions' => [
                [
                    'category_id' => $category->getKey(),
                    'difficulty' => null,
                    'question_count' => 2,
                    'weight' => 1.5,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $exam = Exam::query()->with('compositions')->firstOrFail();

    expect($exam->name)->toBe('Ujian Panel')
        ->and($exam->duration_minutes)->toBe(45)
        ->and((float) $exam->passing_grade)->toBe(70.0)
        ->and($exam->compositions)->toHaveCount(1)
        ->and($exam->compositions->first()->question_count)->toBe(2)
        ->and((float) $exam->compositions->first()->weight)->toBe(1.5);
});

test('admin can create session and enrollment from panel with generated PIN and token', function () {
    $admin = User::factory()->admin()->create();
    $exam = Exam::factory()->create();
    $participant = Participant::factory()->create();

    Livewire::actingAs($admin)
        ->test(CreateExamSession::class)
        ->fillForm([
            'exam_id' => $exam->getKey(),
            'name' => 'Sesi Panel',
            'opens_at' => now()->addHour()->format('Y-m-d H:i:s'),
            'closes_at' => now()->addHours(2)->format('Y-m-d H:i:s'),
            'pin' => '135790',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $session = ExamSession::query()->firstOrFail();

    expect($session->status)->toBe(SessionStatus::Draft)
        ->and($session->pin)->toBe('135790');

    Livewire::actingAs($admin)
        ->test(CreateEnrollment::class)
        ->fillForm([
            'exam_session_id' => $session->getKey(),
            'participant_id' => $participant->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $enrollment = Enrollment::query()->firstOrFail();

    expect($enrollment->token)->toHaveLength(8)
        ->and($enrollment->device_id)->toBeNull();
});

test('editing an exam session redirects to the sessions list', function () {
    $admin = User::factory()->admin()->create();
    $session = ExamSession::factory()->create();

    Livewire::actingAs($admin)
        ->test(EditExamSession::class, ['record' => $session->getRouteKey()])
        ->fillForm(['pin' => '123456'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(ExamSessionResource::getUrl('index'));
});

test('admin can create staff user from panel with role and hashed password', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(CreateUser::class)
        ->fillForm([
            'name' => 'Pengawas Baru',
            'email' => 'pengawas.baru@example.test',
            'role' => UserRole::Supervisor->value,
            'password' => 'rahasia123',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'pengawas.baru@example.test')->firstOrFail();

    expect($user->role)->toBe(UserRole::Supervisor)
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
});
