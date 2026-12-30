<?php

use App\Enums\ActivityEvent;
use App\Enums\SessionStatus;
use App\Filament\Pages\ExamResults;
use App\Filament\Pages\SessionMonitor;
use App\Filament\Pages\SessionParticipants;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use App\Services\Exam\AnswerRecorder;
use App\Services\Exam\ExamResultService;
use App\Services\Exam\ExamSubmitter;
use App\Services\Exam\ResultExportService;
use App\Services\Exam\SessionActivator;
use App\Services\Exam\SessionDashboard;
use App\Services\Import\XlsxReader;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell\StringCell;

afterEach(function () {
    Date::setTestNow();
});

test('session dashboard shows statuses, answered counts, remaining time, and server computed live score', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario([
        'question_count' => 3,
        'composition_count' => 3,
        'duration_minutes' => 30,
        'weight' => 1,
        'passing_grade' => 2,
    ]);
    $session = $scenario['session'];

    Enrollment::factory()->create([
        'exam_session_id' => $session->getKey(),
        'participant_id' => Participant::factory()->create(['name' => 'A Belum Login'])->getKey(),
    ]);

    Enrollment::factory()->create([
        'exam_session_id' => $session->getKey(),
        'participant_id' => Participant::factory()->create(['name' => 'B Sudah Login'])->getKey(),
        'device_id' => 'device-b',
    ]);

    $inProgress = startEnrollment($session, 'device-c', Participant::factory()->create(['name' => 'C Mengerjakan']));
    $item = $inProgress->questions()->firstOrFail();
    app(AnswerRecorder::class)->record($inProgress, $item->getKey(), $item->correctOption()['key'], 1);

    $submitted = startEnrollment($session, 'device-d', Participant::factory()->create(['name' => 'D Selesai']));
    foreach ($submitted->questions()->get() as $question) {
        app(AnswerRecorder::class)->record($submitted, $question->getKey(), $question->correctOption()['key'], 1);
    }
    app(ExamSubmitter::class)->submit($submitted, 'manual');

    Date::setTestNow('2026-12-28 10:05:00');
    $dashboard = app(SessionDashboard::class)->forSession($session);

    expect($dashboard['summary'])->toMatchArray([
        'total' => 4,
        'not_logged_in' => 1,
        'logged_in_not_started' => 1,
        'in_progress' => 1,
        'submitted' => 1,
    ]);

    $rows = collect($dashboard['rows'])->keyBy('name');

    expect($rows['A Belum Login']['state_label'])->toBe('Belum login')
        ->and($rows['B Sudah Login']['state_label'])->toBe('Sudah login, belum mulai')
        ->and($rows['C Mengerjakan']['state_label'])->toBe('Sedang mengerjakan')
        ->and($rows['C Mengerjakan']['answered_count'])->toBe(1)
        ->and($rows['C Mengerjakan']['question_count'])->toBe(3)
        ->and((float) $rows['C Mengerjakan']['score'])->toBe(1.0)
        ->and($rows['C Mengerjakan']['remaining_seconds'])->toBe(1500)
        ->and($rows['D Selesai']['state_label'])->toBe('Selesai')
        ->and((float) $rows['D Selesai']['score'])->toBe(3.0);
});

test('supervisor monitor page renders PIN and live score and cannot access admin results', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'pin' => '654321']);
    $enrollment = startEnrollment($scenario['session']);
    $item = $enrollment->questions()->firstOrFail();
    app(AnswerRecorder::class)->record($enrollment, $item->getKey(), $item->correctOption()['key'], 1);

    $supervisor = User::factory()->supervisor()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($supervisor)
        ->get(SessionMonitor::getUrl(['session' => $scenario['session']->getKey()]))
        ->assertOk()
        ->assertSee('654321')
        ->assertSee('Live score')
        ->assertSee('Sedang mengerjakan');

    $this->actingAs($supervisor)->get(ExamResults::getUrl())->assertForbidden();
    $this->actingAs($admin)->get(ExamResults::getUrl())->assertOk();
});

test('supervisor actions reset device and add time with required reason are logged', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 30]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    $supervisor = User::factory()->supervisor()->create();

    Livewire::actingAs($supervisor)
        ->test(SessionMonitor::class)
        ->set('sessionId', $scenario['session']->getKey())
        ->call('openExtend', $enrollment->getKey())
        ->set('minutes', 15)
        ->set('reason', '')
        ->call('confirmExtend')
        ->assertHasErrors('reason');

    expect($enrollment->fresh()->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 10:30:00');

    Livewire::actingAs($supervisor)
        ->test(SessionMonitor::class)
        ->set('sessionId', $scenario['session']->getKey())
        ->call('openExtend', $enrollment->getKey())
        ->set('minutes', 15)
        ->set('reason', 'Gangguan listrik')
        ->call('confirmExtend')
        ->assertHasNoErrors();

    expect($enrollment->fresh()->deadline_at->format('Y-m-d H:i:s'))->toBe('2026-12-28 10:45:00')
        ->and($enrollment->fresh()->extra_minutes)->toBe(15)
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::TimeAdded)->where('user_id', $supervisor->getKey())->count())->toBe(1);

    Livewire::actingAs($supervisor)
        ->test(SessionMonitor::class)
        ->set('sessionId', $scenario['session']->getKey())
        ->call('openReset', $enrollment->getKey())
        ->set('reason', 'Komputer diganti')
        ->call('confirmReset')
        ->assertHasNoErrors();

    expect($enrollment->fresh()->device_id)->toBeNull()
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::DeviceReset)->where('user_id', $supervisor->getKey())->count())->toBe(1);
});

test('results are ranked by score then earliest submit then NIP and include per-category scores', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario([
        'question_count' => 3,
        'composition_count' => 3,
        'weight' => 1,
        'passing_grade' => 2,
    ]);
    $session = $scenario['session'];

    $makeSubmitted = function (Participant $participant, int $correctCount, string $submittedAt) use ($session): Enrollment {
        $enrollment = startEnrollment($session, 'device-'.$participant->getKey(), $participant);
        $questions = $enrollment->questions()->get();

        foreach ($questions->take($correctCount) as $question) {
            app(AnswerRecorder::class)->record($enrollment, $question->getKey(), $question->correctOption()['key'], 1);
        }

        $result = app(ExamSubmitter::class)->submit($enrollment, 'manual');
        Enrollment::query()->whereKey($result->getKey())->update(['submitted_at' => $submittedAt]);

        return $result->refresh();
    };

    $makeSubmitted(Participant::factory()->create(['nip' => '000000000000000003', 'name' => 'Nilainya Tiga']), 3, '2026-12-28 10:30:00');
    $makeSubmitted(Participant::factory()->create(['nip' => '000000000000000002', 'name' => 'Dua Terlambat']), 2, '2026-12-28 10:25:00');
    $makeSubmitted(Participant::factory()->create(['nip' => '000000000000000001', 'name' => 'Dua Tercepat']), 2, '2026-12-28 10:20:00');
    $makeSubmitted(Participant::factory()->create(['nip' => '000000000000000000', 'name' => 'Dua NIP Kecil']), 2, '2026-12-28 10:25:00');

    $result = app(ExamResultService::class)->forSession($session);

    expect(collect($result['rows'])->pluck('name')->all())->toBe([
        'Nilainya Tiga',
        'Dua Tercepat',
        'Dua NIP Kecil',
        'Dua Terlambat',
    ])->and(collect($result['rows'])->pluck('rank')->all())->toBe([1, 2, 3, 4])
        ->and($result['rows'][0]['passed'])->toBeTrue()
        ->and($result['rows'][1]['passed'])->toBeTrue()
        ->and($result['categories'])->toHaveCount(1)
        ->and((float) $result['rows'][0]['category_scores'][$result['categories'][0]['id']])->toBe(3.0);
});

test('exam-wide recap combines sessions while session filter stays scoped', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'weight' => 1, 'passing_grade' => 1]);
    $exam = $scenario['exam'];
    $sessionOne = $scenario['session'];

    $sessionTwo = ExamSession::factory()->create([
        'exam_id' => $exam->getKey(),
        'name' => 'Sesi Kedua',
        'opens_at' => now()->subHour(),
        'closes_at' => now()->addHours(2),
        'pin' => '222222',
        'status' => SessionStatus::Draft,
    ]);
    app(SessionActivator::class)->activate($sessionTwo);
    $sessionTwo->refresh();

    $one = startEnrollment($sessionOne, 'device-1', Participant::factory()->create(['name' => 'Sesi Satu']));
    app(ExamSubmitter::class)->submit($one, 'manual');

    $two = startEnrollment($sessionTwo, 'device-2', Participant::factory()->create(['name' => 'Sesi Dua']));
    foreach ($two->questions()->get() as $question) {
        app(AnswerRecorder::class)->record($two, $question->getKey(), $question->correctOption()['key'], 1);
    }
    app(ExamSubmitter::class)->submit($two, 'manual');

    $service = app(ExamResultService::class);
    $all = $service->forExam($exam, null);
    $onlyOne = $service->forExam($exam, $sessionOne->getKey());

    expect(collect($all['rows'])->pluck('name')->all())->toBe(['Sesi Dua', 'Sesi Satu'])
        ->and($all['submitted'])->toBe(2)
        ->and(collect($onlyOne['rows'])->pluck('name')->all())->toBe(['Sesi Satu'])
        ->and($onlyOne['submitted'])->toBe(1);
});

test('admin can export results to Excel with text-safe NIP and download berita acara and cards PDF', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'pin' => '123456']);
    $participant = Participant::factory()->create(['nip' => '001234567890123456', 'name' => '=Nama Aman']);
    $enrollment = startEnrollment($scenario['session'], 'device-a', $participant);
    $item = $enrollment->questions()->firstOrFail();
    app(AnswerRecorder::class)->record($enrollment, $item->getKey(), $item->correctOption()['key'], 1);
    app(ExamSubmitter::class)->submit($enrollment, 'manual');

    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();

    $this->actingAs($admin)
        ->get(route('admin.downloads.results', ['exam' => $scenario['exam']->getKey(), 'session' => $scenario['session']->getKey()]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $this->actingAs($admin)
        ->get(route('admin.downloads.berita-acara', ['session' => $scenario['session']->getKey()]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($supervisor)
        ->get(route('admin.downloads.session-cards', ['session' => $scenario['session']->getKey()]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($supervisor)
        ->get(route('admin.downloads.berita-acara', ['session' => $scenario['session']->getKey()]))
        ->assertForbidden();

    $path = storage_path('framework/testing/results-export-'.uniqid().'.xlsx');
    $result = app(ExamResultService::class)->forSession($scenario['session']);
    app(ResultExportService::class)->write($path, $result, false);
    $rows = app(XlsxReader::class)->rows($path);

    $firstCell = $rows[1]->getCells()[1];

    expect($firstCell)->toBeInstanceOf(StringCell::class)
        ->and($firstCell->getValue())->toBe('001234567890123456');

    $zip = new ZipArchive;
    $zip->open($path);
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    expect($sheetXml)->not->toContain('<f>')
        ->and($sheetXml)->toContain('=Nama Aman');

    @unlink($path);
});

test('berita acara header has the Padang logo and official letterhead text', function () {
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $result = app(ExamResultService::class)->forSession($scenario['session']);

    $html = view('pdf.berita-acara', [
        'session' => $scenario['session']->load('exam.examType'),
        'result' => $result,
        'generatedAt' => now(),
    ])->render();

    expect($html)
        ->toContain('class="kop"')
        ->toContain('class="kop-logo"')
        ->toContain('width: 20%')
        ->toContain('PEMERINTAH KOTA PADANG')
        ->toContain('BADAN KEPEGAWAIAN DAN PENGEMBANGAN SUMBER DAYA MANUSIA')
        ->toContain('Jl. Bagindo Aziz Chan No. I Aie Pacah Padang.')
        ->toContain('data:image/png;base64,');
});

test('admin can add participants to a session with unique tokens and supervisor cannot access page', function () {
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();
    $participants = Participant::factory()->count(3)->create();

    $this->actingAs($supervisor)->get(SessionParticipants::getUrl())->assertForbidden();

    $component = Livewire::withQueryParams(['session' => $scenario['session']->getKey()])
        ->actingAs($admin)
        ->test(SessionParticipants::class);

    expect($component->viewData('availableParticipants')->getCollection()->pluck('id')->all())
        ->toEqualCanonicalizing($participants->pluck('id')->all());

    $component->call('addParticipant', $participants[0]->getKey())
        ->assertHasNoErrors();

    expect($component->viewData('availableParticipants')->getCollection()->pluck('id')->all())
        ->not->toContain($participants[0]->getKey());

    $component->call('addParticipant', $participants[1]->getKey())->assertHasNoErrors();
    $component->call('addParticipant', $participants[2]->getKey())->assertHasNoErrors();

    $enrollments = Enrollment::query()->where('exam_session_id', $scenario['session']->getKey())->get();

    expect($enrollments)->toHaveCount(3)
        ->and($enrollments->pluck('token')->unique()->count())->toBe(3);

    foreach ($enrollments as $enrollment) {
        expect($enrollment->token)->toHaveLength(8)
            ->and($enrollment->token)->not->toMatch('/[0O1I]/');
    }

    $component->call('addParticipant', $participants[0]->getKey())
        ->assertHasErrors('participants');

    expect(Enrollment::query()->where('exam_session_id', $scenario['session']->getKey())->count())->toBe(3);

    $remaining = Participant::factory()->create(['nip' => '000000000000000099', 'name' => 'Peserta Filter']);

    $component->set('participantFilter', '000000000000000099')
        ->assertSee('Peserta Filter');

    expect($component->viewData('availableParticipants')->getCollection()->pluck('id')->all())
        ->toBe([$remaining->getKey()]);
});

test('session participant tables are paginated', function () {
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $admin = User::factory()->admin()->create();
    $session = $scenario['session'];

    Participant::factory()->count(15)->create();
    Enrollment::factory()->count(12)->create(['exam_session_id' => $session->getKey()]);

    $component = Livewire::withQueryParams(['session' => $session->getKey()])
        ->actingAs($admin)
        ->test(SessionParticipants::class);

    $available = $component->viewData('availableParticipants');
    $enrollments = $component->viewData('enrollments');

    expect($available->total())->toBe(15)
        ->and($available->perPage())->toBe(10)
        ->and($available->lastPage())->toBe(2)
        ->and($available->count())->toBe(10)
        ->and($enrollments->total())->toBe(12)
        ->and($enrollments->lastPage())->toBe(2)
        ->and($enrollments->count())->toBe(10);

    $component->call('nextAvailablePage')->call('nextEnrolledPage');

    expect($component->viewData('availableParticipants')->currentPage())->toBe(2)
        ->and($component->viewData('availableParticipants')->count())->toBe(5)
        ->and($component->viewData('enrollments')->currentPage())->toBe(2)
        ->and($component->viewData('enrollments')->count())->toBe(2);

    $component->set('participantFilter', Participant::query()->firstOrFail()->nip);

    expect($component->viewData('availableParticipants')->currentPage())->toBe(1)
        ->and($component->viewData('availableParticipants')->total())->toBe(1);
});
